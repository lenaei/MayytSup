<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountController
{
    public function register(Request $request)
    {
        $fields = $request->validate([
            'name' => ['required', 'string', 'alpha_dash:ascii', 'min:3', 'max:32', 'unique:users,name'],
            'password' => ['required', 'string', 'min:12', 'confirmed', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Choisis un mot de passe de 72 octets maximum.');
                }
            }],
        ], [
            'name.*' => 'Choisis un pseudo disponible de 3 à 32 caractères (lettres sans accent, chiffres, tirets ou tirets bas).',
            'password.min' => 'Utilise au moins 12 caractères.',
            'password.confirmed' => 'Les deux mots de passe doivent correspondre.',
            'password.required' => 'Saisis un mot de passe.',
        ]);

        try {
            $user = User::create($fields);
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['name' => 'Ce pseudo est déjà utilisé.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('home');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'name' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string'],
        ], ['required' => 'Renseigne ton pseudo et ton mot de passe.']);
        if (!Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['name' => 'Pseudo ou mot de passe incorrect.']);
        }
        $request->session()->regenerate();
        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }
}
