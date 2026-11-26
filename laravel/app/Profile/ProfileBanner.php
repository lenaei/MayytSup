<?php

namespace App\Profile;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfileBanner
{
    public static function path(int|string $userId, string $version, bool $avatar = false): string
    {
        $directory = $avatar ? 'profile-avatars' : 'profile-banners';

        return $directory.'/'.$userId.'/'.$version.'.webp';
    }

    public static function deleteAvatar(int|string $userId, ?string $path): void
    {
        self::delete($userId, $path, avatar: true);
    }

    public static function delete(int|string $userId, ?string $path, bool $avatar = false): void
    {
        if ($path === null) {
            return;
        }

        $version = pathinfo($path, PATHINFO_FILENAME);
        if (!preg_match('/\A[0-9a-f]{32}\z/', $version) || $path !== self::path($userId, $version, $avatar)) {
            report(new RuntimeException('Chemin d’image du profil inattendu.'));
            return;
        }

        try {
            if (!Storage::disk('local')->delete($path)) {
                throw new RuntimeException('Suppression du fichier image du profil impossible.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
