<?php

namespace App\Chat;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class Realtime
{
    public static function eventUrl(User $viewer, bool $direct = false): ?string
    {
        $url = config('chat.relay_url');
        $key = config('chat.relay_signing_key');
        if (!is_string($url) || $url === '' || !is_string($key) || $key === '') {
            return null;
        }

        $channel = 'member:'.$viewer->getKey();
        if ($viewer->is_admin) {
            $channel = 'admin';
        } elseif (!$direct && $viewer->isChatStaff()) {
            $channel = 'staff';
        }

        $payload = self::base64Url(json_encode([
            'v' => 1,
            'channel' => $channel,
            'exp' => now()->getTimestamp() + 110,
        ], JSON_THROW_ON_ERROR));
        $signature = self::base64Url(hash_hmac('sha256', $payload, $key, true));

        return rtrim($url, '/').'/v1/events?token='.$payload.'.'.$signature;
    }

    public static function publish(int $memberId, bool $direct = false): void
    {
        $url = config('chat.relay_url');
        $key = config('chat.relay_publish_key');
        if (!is_string($url) || $url === '' || !is_string($key) || $key === '') {
            return;
        }

        $channels = ['member:'.$memberId, 'admin'];
        if (!$direct) {
            $channels[] = 'staff';
        }

        try {
            Http::withToken($key)->withoutRedirecting()
                ->connectTimeout(1)->timeout(2)
                ->post(rtrim($url, '/').'/v1/publish', ['channels' => $channels])
                ->throw();
        } catch (Throwable $exception) {
            Log::notice('Le signal de mise à jour du tchat n’a pas pu être transmis.', ['error_type' => $exception::class]);
        }
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
