<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores a user's profile photo: centre-cropped to a 512x512 square and
 * re-encoded through GD (which drops EXIF/metadata). GD only — the server has
 * no imagick. The previous file is deleted on replace.
 */
class StoreAvatar
{
    public const SIZE = 512;

    public function __invoke(User $user, UploadedFile $file): User
    {
        $bytes = $this->render($file);
        $path = 'avatars/'.Str::random(40).'.jpg';

        Storage::disk('public')->put($path, $bytes);

        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        return $user;
    }

    public function remove(User $user): User
    {
        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => null])->save();

        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        return $user;
    }

    private function render(UploadedFile $file): string
    {
        $real = (string) $file->getRealPath();
        $info = @getimagesize($real);
        $src = false;

        if ($info !== false) {
            $src = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($real),
                IMAGETYPE_PNG => @imagecreatefrompng($real),
                IMAGETYPE_WEBP => @imagecreatefromwebp($real),
                default => false,
            };
        }

        if (! $src) {
            throw ValidationException::withMessages(['avatar' => __('The image could not be processed.')]);
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);

        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        // Flatten transparency onto white: output is JPEG.
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagejpeg($dst, null, 85);

        return (string) ob_get_clean();
    }
}
