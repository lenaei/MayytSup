<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PasswordResetLink;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Throwable;

class PasswordResetController
{
    private const EXPIRES_IN_MINUTES = 30;
    private const EMAIL_RULES = ['bail', 'required', 'string', 'max:254', 'email:rfc'];
    private const INVALID_LINK = 'Ce lien de réinitialisation est invalide ou a expiré. Demande un nouveau lien.';
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function showRequest(): Response
    {
        return response()->view('account', ['mode' => 'forgot-password'], headers: self::PRIVATE_HEADERS);
    }

    public function send(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $fields = $request->validate(['email' => self::EMAIL_RULES], [
            'email.*' => 'Saisis une adresse e-mail valide.',
        ]);
        $email = $fields['email'];

        $issued = app(Timebox::class)->call(function () use ($email): ?array {
            return DB::transaction(function () use ($email): ?array {
                $user = User::query()->where('email', $email)->lockForUpdate()->first();
                if (!$user || $user->email !== $email) {
                    return null;
                }

                $userId = $user->getKey();
                $now = now();
                $requestedRecently = DB::table('password_reset_tokens')->where('user_id', $userId)
                    ->where('created_at', '>', $now->copy()->subMinute())->exists();
                if ($requestedRecently) {
                    return null;
                }

                $token = bin2hex(random_bytes(32));
                $expiresAt = $now->copy()->addMinutes(self::EXPIRES_IN_MINUTES);
                DB::table('password_reset_tokens')->updateOrInsert(['user_id' => $userId], [
                    'token_hash' => hash('sha256', $token),
                    'email' => $email,
                    'created_at' => $now,
                    'expires_at' => $expiresAt,
                ]);

                return [$userId, $token];
            }, 3);
        }, 200_000);

        if ($issued !== null) {
            [$userId, $token] = $issued;
            defer(function () use ($userId, $email, $token): void {
                $this->sendLink($userId, $email, $token);
            });
        }

        return redirect()->route('password.request')
            ->with('status', 'Si cette adresse est associée à un compte MayttSup, tu recevras un lien de réinitialisation.')
            ->withHeaders(self::PRIVATE_HEADERS);
    }

    public function showReset(string $token): Response|RedirectResponse
    {
        if (!$this->validToken($token) || !$this->activeToken(hash('sha256', $token))->exists()) {
            return redirect()->route('password.request')->withErrors(['token' => self::INVALID_LINK])
                ->withHeaders(self::PRIVATE_HEADERS);
        }

        return response()->view('account', [
            'mode' => 'reset-password',
            'token' => $token,
            'email' => '',
        ], headers: self::PRIVATE_HEADERS);
    }

    public function update(Request $request): RedirectResponse
    {
        $token = $request->input('token');
        unset($request['token']);
        $request->query->remove('token');

        if (!is_string($token) || !$this->validToken($token)) {
            throw ValidationException::withMessages(['token' => self::INVALID_LINK])
                ->redirectTo(route('password.request'));
        }

        $this->normalizeEmail($request);
        $validator = Validator::make($request->only(['email', 'password', 'password_confirmation']), [
            'email' => self::EMAIL_RULES,
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed', static function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72) {
                    $fail('Choisis un mot de passe de 72 octets maximum.');
                }
            }],
        ], [
            'email.*' => 'Saisis une adresse e-mail valide.',
            'password.required' => 'Saisis ton nouveau mot de passe.',
            'password.min' => 'Utilise au moins 12 caractères.',
            'password.max' => 'Choisis un mot de passe de 72 octets maximum.',
            'password.confirmed' => 'Les deux mots de passe doivent correspondre.',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(route('password.reset', ['token' => $token]));
        }

        $fields = $validator->validated();
        $tokenHash = hash('sha256', $token);
        $userId = $this->activeToken($tokenHash)->value('user_id');
        $email = $fields['email'];
        $reset = $userId !== null && DB::transaction(function () use ($userId, $tokenHash, $email, $fields): bool {
            $user = User::query()->lockForUpdate()->find($userId);
            if (!$user || $user->email !== $email) {
                return false;
            }

            $consumed = $this->activeToken($tokenHash)->where('user_id', $userId)->where('email', $email)->delete();
            if ($consumed !== 1) {
                return false;
            }

            $user->password = $fields['password'];
            $user->save();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                    ->where('user_id', $userId)->delete();
            }

            return true;
        }, 3);

        if (!$reset) {
            throw ValidationException::withMessages(['token' => self::INVALID_LINK])
                ->redirectTo(route('password.request'));
        }

        $request->session()->regenerate(true);

        return redirect()->route('login')->with('status', 'Ton mot de passe a été réinitialisé. Tu peux te connecter.')
            ->withHeaders(self::PRIVATE_HEADERS);
    }

    private function activeToken(string $tokenHash): Builder
    {
        return DB::table('password_reset_tokens')->where('token_hash', $tokenHash)->where('expires_at', '>', now());
    }

    private function validToken(string $token): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $token) === 1;
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email), 'UTF-8')]);
        }
    }

    private function sendLink(int|string $userId, string $email, string $token): void
    {
        try {
            $active = $this->activeToken(hash('sha256', $token))->where('user_id', $userId)->where('email', $email)->exists();
            if (!$active) {
                return;
            }

            $path = route('password.reset', ['token' => $token], false);
            $url = rtrim(config('app.url'), '/').$path;
            Notification::route('mail', $email)->notify(new PasswordResetLink($url, self::EXPIRES_IN_MINUTES));
        } catch (Throwable $exception) {
            Log::warning('Envoi de la réinitialisation du mot de passe impossible.', ['exception_type' => $exception::class]);
        }
    }
}
