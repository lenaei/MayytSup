"""Forward chat refresh signals between Laravel and authenticated SSE clients."""

import base64
import binascii
import hashlib
import hmac
import json
import os
import queue
import re
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit


CHANNEL = re.compile(r"(?:admin|staff|member:[1-9][0-9]{0,19})")
SIGNED_TOKEN = re.compile(r"([A-Za-z0-9_-]{1,350})\.([A-Za-z0-9_-]{43})")
MAX_TOKEN_AGE = 120
MAX_STREAMS = 128
MAX_STREAMS_PER_CHANNEL = 16
MAX_REQUEST_BYTES = 1024
HEARTBEAT_SECONDS = 12
UPDATE_EVENT = b"event: update\ndata: {}\n\n"


def decode_base64url(encoded):
    return base64.urlsafe_b64decode(encoded + "=" * (-len(encoded) % 4))


def valid_channel(channel):
    return isinstance(channel, str) and CHANNEL.fullmatch(channel) is not None


def verify_token(query, signing_key):
    if not query.startswith("token="):
        return None

    token = SIGNED_TOKEN.fullmatch(query[6:])
    if token is None:
        return None

    payload, signature = token.groups()
    expected = base64.urlsafe_b64encode(
        hmac.digest(signing_key, payload.encode("ascii"), hashlib.sha256)
    ).rstrip(b"=")
    if not hmac.compare_digest(signature.encode("ascii"), expected):
        return None

    try:
        claims = json.loads(decode_base64url(payload))
    except (ValueError, UnicodeError, binascii.Error):
        return None

    if not isinstance(claims, dict) or claims.keys() != {"v", "channel", "exp"}:
        return None

    version, channel, expiry = claims["v"], claims["channel"], claims["exp"]
    if (
        type(version) is not int
        or version != 1
        or not valid_channel(channel)
        or type(expiry) is not int
        or not 0 < expiry - time.time() <= MAX_TOKEN_AGE
    ):
        return None

    return channel, expiry


class RelayServer(ThreadingHTTPServer):
    request_queue_size = 128

    def __init__(self, address, origin, signing_key, publish_key):
        super().__init__(address, RelayHandler)
        self.origin = origin
        self.signing_key = signing_key
        self.publication_header = b"Bearer " + publish_key
        self.workers = threading.BoundedSemaphore(MAX_STREAMS + 48)
        self.streams = {}
        self.stream_lock = threading.Lock()
        self.stream_count = 0

    def process_request(self, request, client_address):
        if not self.workers.acquire(blocking=False):
            self.shutdown_request(request)
            return
        try:
            super().process_request(request, client_address)
        except BaseException:
            self.workers.release()
            raise

    def process_request_thread(self, request, client_address):
        try:
            super().process_request_thread(request, client_address)
        finally:
            self.workers.release()

    def handle_error(self, request, client_address):
        # Avoid printing requests or signed URLs to stderr.
        print("The relay could not handle a request.", flush=True)

    def subscribe(self, channel):
        with self.stream_lock:
            if self.stream_count >= MAX_STREAMS:
                return None
            listeners = self.streams.setdefault(channel, set())
            if len(listeners) >= MAX_STREAMS_PER_CHANNEL:
                return None
            listener = queue.Queue(maxsize=1)
            listeners.add(listener)
            self.stream_count += 1
            return listener

    def unsubscribe(self, channel, listener):
        with self.stream_lock:
            listeners = self.streams[channel]
            listeners.remove(listener)
            self.stream_count -= 1
            if not listeners:
                del self.streams[channel]

    def publish(self, channels):
        with self.stream_lock:
            for channel in channels:
                for listener in self.streams.get(channel, ()):
                    try:
                        listener.put_nowait(UPDATE_EVENT)
                    except queue.Full:
                        # One pending refresh covers a burst of changes.
                        pass


class RelayHandler(BaseHTTPRequestHandler):
    timeout = 5

    def log_message(self, format, *args):
        # The URL contains a short-lived credential, so requests are not logged.
        pass

    def begin_response(self, status, *, cors=False):
        self.send_response(status)
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        if cors:
            self.send_header("Vary", "Origin")
            if self.headers.get_all("Origin") == [self.server.origin]:
                self.send_header("Access-Control-Allow-Origin", self.server.origin)

    def reply(self, status, *, cors=False, body=b""):
        self.begin_response(status, cors=cors)
        if status != 204:
            self.send_header("Content-Length", str(len(body)))
        if body:
            self.send_header("Content-Type", "text/plain; charset=utf-8")
        self.end_headers()
        if body:
            self.wfile.write(body)

    def do_GET(self):
        try:
            target = urlsplit(self.path)
        except ValueError:
            self.reply(400)
            return
        if target.scheme or target.netloc or target.fragment:
            self.reply(400)
            return
        if target.path == "/healthz" and not target.query:
            self.reply(200, body=b"ok\n")
            return
        if target.path != "/v1/events":
            self.reply(404)
            return
        if self.headers.get_all("Origin") != [self.server.origin]:
            self.reply(403, cors=True)
            return

        subscription = verify_token(target.query, self.server.signing_key)
        if subscription is None:
            self.reply(401, cors=True)
            return

        channel, expiry = subscription
        listener = self.server.subscribe(channel)
        if listener is None:
            self.reply(503, cors=True)
            return
        try:
            self.stream(listener, expiry)
        except OSError:
            # The client can close the stream at any time.
            pass
        finally:
            self.server.unsubscribe(channel, listener)

    def stream(self, listener, expiry):
        self.begin_response(200, cors=True)
        self.send_header("Content-Type", "text/event-stream; charset=utf-8")
        self.end_headers()
        self.wfile.write(b": connected\n\n")
        self.wfile.flush()

        while (seconds_left := expiry - time.time()) > 0:
            try:
                message = listener.get(timeout=min(seconds_left, HEARTBEAT_SECONDS))
            except queue.Empty:
                message = b": ping\n\n"
            if time.time() >= expiry:
                return
            self.wfile.write(message)
            self.wfile.flush()

    def do_POST(self):
        if self.path != "/v1/publish":
            self.reply(404)
            return
        if self.headers.get_all("Origin") is not None:
            self.reply(403)
            return

        authorization = self.headers.get_all("Authorization")
        if (
            authorization is None
            or len(authorization) != 1
            or not hmac.compare_digest(
                authorization[0].encode("latin-1"), self.server.publication_header
            )
        ):
            self.reply(401)
            return

        content_type = self.headers.get_all("Content-Type", [])
        content_length = self.headers.get_all("Content-Length", [])
        if len(content_type) != 1 or content_type[0].partition(";")[0].strip() != "application/json":
            self.reply(415)
            return
        if (
            self.headers.get_all("Transfer-Encoding") is not None
            or len(content_length) != 1
            or re.fullmatch(r"[0-9]{1,10}", content_length[0]) is None
        ):
            self.reply(400)
            return

        length = int(content_length[0])
        if length > MAX_REQUEST_BYTES:
            self.reply(413)
            return
        try:
            body = self.rfile.read(length)
            request = json.loads(body)
        except (ValueError, UnicodeError):
            self.reply(400)
            return
        except TimeoutError:
            self.reply(408)
            return

        channels = request.get("channels") if isinstance(request, dict) else None
        if (
            len(body) != length
            or not isinstance(channels, list)
            or request.keys() != {"channels"}
            or not 1 <= len(channels) <= 16
            or not all(valid_channel(channel) for channel in channels)
        ):
            self.reply(400)
            return

        self.server.publish(set(channels))
        self.reply(204)


def main():
    signing_key = os.environ.get("CHAT_RELAY_SIGNING_KEY", "")
    publish_key = os.environ.get("CHAT_RELAY_PUBLISH_KEY", "")
    if signing_key == publish_key or not all(
        re.fullmatch(r"[0-9a-f]{64}", key) for key in (signing_key, publish_key)
    ):
        raise SystemExit("Configure two distinct 64-digit hexadecimal relay keys.")

    origin = os.environ.get("CHAT_RELAY_ORIGIN", "https://mayytsup.summumlauncher.com")
    port = int(os.environ.get("CHAT_RELAY_PORT", "18781"))
    with RelayServer(
        ("127.0.0.1", port), origin, signing_key.encode("ascii"), publish_key.encode("ascii")
    ) as relay:
        relay.serve_forever()


if __name__ == "__main__":
    main()
