<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Profile\ProfileBanner;
use GdImage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ProfileBannerController
{
    public function show(Request $request, string $version): StreamedResponse
    {
        return $this->showImage($request->user(), $version);
    }

    public function showAvatar(Request $request, string $version): StreamedResponse
    {
        return $this->showImage($request->user(), $version, avatar: true);
    }

    public function update(Request $request): RedirectResponse
    {
        return $this->updateImage($request);
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        return $this->updateImage($request, avatar: true);
    }

    public function destroy(Request $request): RedirectResponse
    {
        return $this->destroyImage($request);
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        return $this->destroyImage($request, avatar: true);
    }

    public function showMemberImage(Request $request, User $member, string $type, string $version): StreamedResponse
    {
        return $this->showImage($member, $version, $type === 'avatar');
    }

    public function updateMemberImage(Request $request, User $member, string $type): RedirectResponse
    {
        return $this->updateImage($request, $type === 'avatar', $member);
    }

    public function destroyMemberImage(Request $request, User $member, string $type): RedirectResponse
    {
        return $this->destroyImage($request, $type === 'avatar', $member);
    }

    private function showImage(User $user, string $version, bool $avatar = false): StreamedResponse
    {
        $path = ProfileBanner::path($user->getKey(), $version, $avatar);
        abort_unless($user->getAttribute($this->imageAttribute($avatar)) === $path, 404);

        $stream = Storage::disk('local')->readStream($path);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function updateImage(Request $request, bool $avatar = false, ?User $member = null): RedirectResponse
    {
        abort_if($member?->is_admin, 403);
        $type = $avatar ? 'avatar' : 'banner';
        $field = $member === null ? $type : 'image';
        $bag = ($member === null ? 'profile' : 'member').ucfirst($type);
        $requiredMessage = match (true) {
            $member !== null => 'Choisis une image.',
            $avatar => 'Choisis une image pour ton avatar.',
            default => 'Choisis une image pour ta bannière.',
        };
        $fields = $request->validateWithBag($bag, [
            $field => ['bail', 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ], [
            $field.'.required' => $requiredMessage,
            $field.'.file' => 'Choisis un fichier image valide.',
            $field.'.uploaded' => 'L’image n’a pas pu être envoyée.',
            $field.'.mimetypes' => 'Choisis une image JPEG, PNG ou WebP.',
            $field.'.max' => 'Le fichier doit peser au maximum 4 Mio.',
        ]);
        $contents = $this->normalize($fields[$field], $avatar, $field, $bag);
        $userId = ($member ?? $request->user())->getKey();
        $path = ProfileBanner::path($userId, bin2hex(random_bytes(16)), $avatar);

        try {
            if (!Storage::disk('local')->put($path, $contents)) {
                throw new RuntimeException('Écriture de l’image du profil impossible.');
            }
            $previousPath = $this->replace($userId, $this->imageAttribute($avatar), $path, $member !== null);
        } catch (Throwable $exception) {
            ProfileBanner::delete($userId, $path, $avatar);
            if ($member !== null && ($exception instanceof HttpExceptionInterface || $exception instanceof ModelNotFoundException)) {
                throw $exception;
            }
            report($exception);
            $this->invalidImage($field, $bag, $avatar
                ? 'L’avatar n’a pas pu être enregistré. Réessaie dans un instant.'
                : 'La bannière n’a pas pu être enregistrée. Réessaie dans un instant.');
        }

        ProfileBanner::delete($userId, $previousPath, $avatar);

        if ($member !== null) {
            return redirect()->route('admin.members.edit', $member)
                ->with('status', $avatar ? 'Le logo du membre a été mis à jour.' : 'La bannière du membre a été mise à jour.');
        }

        return redirect()->route('profile')->with('status', $avatar ? 'Ton avatar a été mis à jour.' : 'Ta bannière a été mise à jour.');
    }

    private function destroyImage(Request $request, bool $avatar = false, ?User $member = null): RedirectResponse
    {
        $userId = ($member ?? $request->user())->getKey();
        $path = $this->replace($userId, $this->imageAttribute($avatar), null, $member !== null);
        ProfileBanner::delete($userId, $path, $avatar);

        if ($member !== null) {
            return redirect()->route('admin.members.edit', $member)
                ->with('status', $avatar ? 'Le logo du membre a été supprimé.' : 'La bannière du membre a été supprimée.');
        }

        return redirect()->route('profile')->with('status', $avatar ? 'Ton avatar a été supprimé.' : 'Ta bannière a été supprimée.');
    }

    private function imageAttribute(bool $avatar): string
    {
        return $avatar ? 'profile_avatar_path' : 'profile_banner_path';
    }

    private function replace(int|string $userId, string $attribute, ?string $path, bool $protectAdmin): ?string
    {
        return DB::transaction(function () use ($userId, $attribute, $path, $protectAdmin): ?string {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            abort_if($protectAdmin && $user->is_admin, 403);
            $previousPath = $user->getAttribute($attribute);
            $user->setAttribute($attribute, $path);
            $user->save();

            return $previousPath;
        }, 3);
    }

    private function normalize(UploadedFile $file, bool $avatar, string $field, string $bag): string
    {
        if (!function_exists('imagewebp')) {
            $this->invalidImage($field, $bag, 'Le traitement des images est momentanément indisponible.');
        }

        $path = $file->getPathname();
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $this->invalidImage($field, $bag, 'Ce fichier ne contient pas une image JPEG, PNG ou WebP lisible.');
        }
        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width > 4096 || $height > 4096 || $width * $height > 8_388_608) {
            $this->invalidImage($field, $bag, 'L’image dépasse la taille maximale de 4 096 pixels par côté ou de 8 mégapixels.');
        }

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (!$source) {
            $this->invalidImage($field, $bag, 'L’image n’a pas pu être lue. Essaie un autre fichier.');
        }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $metadata = @exif_read_data($path);
            $source = $this->orient($source, (int) ($metadata['Orientation'] ?? 1));
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $startX = $startY = 0;
        if ($avatar) {
            $side = min($width, $height);
            $startX = intdiv($width - $side, 2);
            $startY = intdiv($height - $side, 2);
            $width = $height = $side;
            $targetWidth = $targetHeight = min(512, $side);
        } else {
            $scale = min(1, 1600 / $width, 900 / $height);
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
        }
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if (!$target) {
            $this->invalidImage($field, $bag, 'Le traitement de l’image a échoué. Réessaie avec une image plus petite.');
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, $startX, $startY, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        try {
            $encoded = imagewebp($target, null, 86);
        } finally {
            $contents = ob_get_clean();
        }
        if (!$encoded || !is_string($contents) || substr($contents, 8, 4) !== 'WEBP') {
            $this->invalidImage($field, $bag, 'L’image n’a pas pu être convertie. Essaie un autre fichier.');
        }

        return $contents;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        $rotation = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($rotation !== 0) {
            $image = imagerotate($image, $rotation, 0) ?: $image;
        }
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    private function invalidImage(string $field, string $bag, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->errorBag($bag);
    }
}
