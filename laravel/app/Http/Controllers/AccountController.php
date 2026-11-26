<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Profile\ProfileBanner;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController
{
    public function showRegistration(): Response
    {
        return response()->view('account', ['mode' => 'register']);
    }

    public function showProfile(): Response
    {
        return response()->view('account', ['mode' => 'profile'])->header('Cache-Control', 'private, no-store');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $userId = $request->user()->getKey();
        $this->normalizeEmail($request);

        $emailUnavailable = 'Cette adresse e-mail est déjà utilisée.';
        $fields = $request->validateWithBag('profileUpdate', [
            'name' => ['required', 'string', 'alpha_dash:ascii', 'min:3', 'max:32', Rule::unique('users')->ignore($userId)],
            'email' => ['sometimes', 'bail', 'required', 'string', 'max:254', 'email:rfc', Rule::unique('users')->ignore($userId)],
            'current_password' => ['bail', 'required', 'string', $this->passwordLengthRule('Mot de passe actuel incorrect.')],
            'password' => ['nullable', 'required_with:password_confirmation', 'string', 'min:12', 'confirmed', $this->passwordLengthRule()],
        ], [
            'name.unique' => 'Ce pseudo est déjà utilisé.',
            'name.*' => 'Choisis un pseudo disponible de 3 à 32 caractères (lettres sans accent, chiffres, tirets ou tirets bas).',
            'email.required' => 'Renseigne ton adresse e-mail pour pouvoir te connecter.',
            'email.string' => 'Saisis une adresse e-mail valide.',
            'email.email' => 'Saisis une adresse e-mail valide.',
            'email.max' => 'L’adresse e-mail ne doit pas dépasser 254 caractères.',
            'email.unique' => $emailUnavailable,
            'current_password.required' => 'Saisis ton mot de passe actuel.',
            'password.required_with' => 'Saisis le nouveau mot de passe.',
            'password.min' => 'Utilise au moins 12 caractères.',
            'password.confirmed' => 'Les deux nouveaux mots de passe doivent correspondre.',
        ]);
        $passwordChanged = isset($fields['password']);

        try {
            $user = DB::transaction(function () use ($userId, $fields, $passwordChanged): User {
                $user = User::query()->lockForUpdate()->findOrFail($userId);
                $this->verifyCurrentPassword($user, $fields['current_password'], 'profileUpdate');
                $user->name = $fields['name'];
                if (array_key_exists('email', $fields)) {
                    $user->email = $fields['email'];
                }
                if ($passwordChanged) {
                    $user->password = $fields['password'];
                }
                $user->save();
                if ($passwordChanged) {
                    $this->revokeDatabaseSessions($user);
                }

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $emailInUse = isset($fields['email'])
                && User::query()->whereKeyNot($userId)->where('email', $fields['email'])->exists();
            $messages = $emailInUse
                ? ['email' => $emailUnavailable]
                : ['name' => 'Ce pseudo est déjà utilisé.'];

            throw ValidationException::withMessages($messages)->errorBag('profileUpdate');
        }

        Auth::setUser($user);
        if ($passwordChanged) {
            $request->session()->regenerate(true);
        }

        return redirect()->route('profile')->with('status', 'Ton profil a été mis à jour.');
    }

    public function deleteProfile(Request $request): RedirectResponse
    {
        $userId = $request->user()->getKey();
        $fields = $request->validateWithBag('profileDeletion', [
            'current_password' => ['bail', 'required', 'string', $this->passwordLengthRule('Mot de passe actuel incorrect.')],
            'confirm_deletion' => ['accepted'],
        ], [
            'current_password.required' => 'Saisis ton mot de passe actuel.',
            'confirm_deletion.accepted' => 'Confirme que tu souhaites supprimer définitivement ton compte.',
        ]);

        [$bannerPath, $avatarPath] = DB::transaction(function () use ($userId, $fields): array {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            $this->verifyCurrentPassword($user, $fields['current_password'], 'profileDeletion');
            $bannerPath = $user->profile_banner_path;
            $avatarPath = $user->profile_avatar_path;
            $this->revokeDatabaseSessions($user);
            $user->delete();

            return [$bannerPath, $avatarPath];
        }, 3);

        ProfileBanner::delete($userId, $bannerPath);
        ProfileBanner::deleteAvatar($userId, $avatarPath);
        $this->endSession($request);

        return redirect()->route('login')->with('status', 'Ton compte et ton suivi ont été supprimés.');
    }

    public function register(Request $request): RedirectResponse
    {
        abort_unless(config('mayytsup.registration_open'), 403);

        $termsVersion = config('mayytsup.terms_version');
        $this->normalizeEmail($request);
        $fields = $request->validate([
            'name' => ['required', 'string', 'alpha_dash:ascii', 'min:3', 'max:32', 'unique:users,name'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed', $this->passwordLengthRule()],
            'terms' => ['accepted'],
            'terms_version' => ['required', 'string', Rule::in([$termsVersion])],
        ], [
            'name.*' => 'Choisis un pseudo disponible de 3 à 32 caractères (lettres sans accent, chiffres, tirets ou tirets bas).',
            'email.required' => 'Renseigne ton adresse e-mail.',
            'email.*' => 'Saisis une adresse e-mail valide.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'password.min' => 'Utilise au moins 12 caractères.',
            'password.confirmed' => 'Les deux mots de passe doivent correspondre.',
            'password.required' => 'Saisis un mot de passe.',
            'terms.accepted' => 'Accepte les conditions d’utilisation pour t’inscrire.',
            'terms_version.*' => 'Les conditions d’utilisation ont changé. Relis-les avant de valider ton inscription.',
        ]);

        try {
            $user = new User(['name' => $fields['name'], 'password' => $fields['password']]);
            $user->email = $fields['email'];
            $user->terms_version = $termsVersion;
            $user->terms_accepted_at = now();
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $emailInUse = User::query()->where('email', $fields['email'])->exists();
            throw ValidationException::withMessages($emailInUse
                ? ['email' => 'Cette adresse e-mail est déjà utilisée.']
                : ['name' => 'Ce pseudo est déjà utilisé.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->intended(route('tracking'));
    }

    public function login(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $legacy = $request->exists('legacy_name');
        $identity = $legacy ? 'legacy_name' : 'email';
        $badCredentials = $legacy ? 'Pseudo ou mot de passe incorrect.' : 'Adresse e-mail ou mot de passe incorrect.';
        $fields = $request->validate([
            $identity => $legacy
                ? ['required', 'string', 'max:32']
                : ['required', 'string', 'max:254', 'email:rfc'],
            'password' => ['required', 'string', 'max:72', $this->passwordLengthRule($badCredentials)],
        ], [
            'legacy_name.*' => 'Renseigne ton ancien pseudo.',
            'email.*' => 'Renseigne une adresse e-mail valide.',
            'password.required' => 'Renseigne ton mot de passe.',
        ]);
        $credentials = $legacy
            ? ['name' => $fields[$identity], 'email' => null, 'password' => $fields['password']]
            : ['email' => $fields[$identity], 'password' => $fields['password']];
        $suspended = false;
        $authenticated = Auth::attemptWhen($credentials, function (User $user) use ($credentials, &$suspended): bool {
            if ($user->email !== $credentials['email']) {
                return false;
            }

            $suspended = $user->suspended_at !== null;

            return !$suspended;
        });
        if (!$authenticated) {
            throw ValidationException::withMessages([
                $identity => $suspended ? 'Ce compte est suspendu.' : $badCredentials,
            ]);
        }
        $request->session()->regenerate();

        if ($legacy) {
            return redirect()->route('profile')->with('complete_email', true);
        }

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->endSession($request);

        return redirect()->route('home');
    }

    private function endSession(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $email = mb_strtolower(trim($email), 'UTF-8');
            $request->merge(['email' => $email !== '' ? $email : null]);
        }
    }

    private function passwordLengthRule(string $message = 'Choisis un mot de passe de 72 octets maximum.'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message): void {
            if (is_string($value) && strlen($value) > 72) {
                $fail($message);
            }
        };
    }

    private function verifyCurrentPassword(User $user, string $password, string $errorBag): void
    {
        if (!Hash::check($password, $user->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => 'Mot de passe actuel incorrect.'])->errorBag($errorBag);
        }
    }

    private function revokeDatabaseSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }
}
