<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

class GrantCalendarAdmin extends Command
{
    protected $signature = 'mayytsup:grant-calendar-admin {name : Pseudo du compte}
                            {--create : Crée un compte administrateur en mode interactif}
                            {--revoke : Retire le rôle}';
    protected $description = 'Crée un administrateur ou modifie le rôle d’un compte existant';

    public function handle(): int
    {
        $name = $this->argument('name');
        if ($this->option('create')) {
            return $this->createAdministrator($name);
        }

        $user = User::query()->where('name', $name)->first();

        if ($user === null) {
            $this->error('Aucun compte ne correspond à cet identifiant.');

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('revoke');
        $user->save();

        $this->info($user->is_admin ? 'Accès au calendrier accordé.' : 'Accès au calendrier retiré.');

        return self::SUCCESS;
    }

    private function createAdministrator(string $name): int
    {
        if ($this->option('revoke')) {
            $this->error('Choisis une seule option parmi --create et --revoke.');

            return self::INVALID;
        }

        if (! $this->input->isInteractive()) {
            $this->error('La création demande de saisir le mot de passe dans un terminal interactif.');

            return self::INVALID;
        }

        if (preg_match('/\A[A-Za-z0-9_-]{3,32}\z/', $name) !== 1) {
            $this->error('Choisis un pseudo de 3 à 32 caractères (lettres sans accent, chiffres, tirets ou tirets bas).');

            return self::INVALID;
        }

        if (User::query()->where('name', $name)->exists()) {
            $this->error('Ce pseudo est déjà utilisé.');

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe (12 caractères minimum, 72 octets maximum)', false);
        if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            $this->error('Utilise au moins 12 caractères et au plus 72 octets.');

            return self::INVALID;
        }

        if ($password !== $this->secret('Confirme le mot de passe', false)) {
            $this->error('Les deux mots de passe doivent correspondre.');

            return self::INVALID;
        }

        $user = new User;
        $user->name = $name;
        $user->password = $password;
        $user->is_admin = true;

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('Ce pseudo est déjà utilisé.');

            return self::FAILURE;
        }

        $this->info('Compte administrateur créé.');

        return self::SUCCESS;
    }
}
