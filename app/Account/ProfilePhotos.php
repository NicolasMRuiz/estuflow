<?php

namespace App\Account;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfilePhotos
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_DIMENSION = 4096;

    public const MAX_PIXELS = 12_000_000;

    public function replace(User $user, UploadedFile $photo): void
    {
        $bytes = $this->normalize($photo);
        $path = 'profile-photos/'.Str::uuid().'.jpg';
        $disk = Storage::disk('local');
        try {
            $stored = $disk->put($path, $bytes, ['visibility' => 'private']);
        } catch (Throwable) {
            $stored = false;
        }
        if (! $stored) {
            $this->discard($path);
            throw ValidationException::withMessages(['photo' => 'No pudimos guardar la foto. Probá nuevamente.']);
        }

        try {
            DB::transaction(function () use ($user, $path): void {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $previous = $locked->profile_photo_path;
                if (! $locked->forceFill(['profile_photo_path' => $path])->saveOrFail()) {
                    throw new RuntimeException('No se pudo actualizar la foto de perfil.');
                }
                DB::afterCommit(fn () => $this->discard($previous));
            });
        } catch (Throwable $exception) {
            $this->discard($path);
            throw $exception;
        }
        $user->refresh();
    }

    public function remove(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->profile_photo_path;
            if (! $locked->forceFill(['profile_photo_path' => null])->saveOrFail()) {
                throw new RuntimeException('No se pudo quitar la foto de perfil.');
            }
            DB::afterCommit(fn () => $this->discard($previous));
        });
        $user->refresh();
    }

    private function discard(?string $path): void
    {
        if ($path === null) {
            return;
        }
        try {
            if (! Storage::disk('local')->delete($path)) {
                Log::warning('No se pudo limpiar una foto de perfil reemplazada.');
            }
        } catch (Throwable) {
            // A cleanup failure must never invalidate the newly committed photo.
            Log::warning('No se pudo limpiar una foto de perfil reemplazada.');
        }
    }

    private function normalize(UploadedFile $photo): string
    {
        $dimensions = $photo->isValid() ? @getimagesize($photo->getPathname()) : false;
        if ($photo->getSize() > self::MAX_BYTES || $dimensions === false ||
            ! in_array($dimensions[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ||
            $dimensions[0] > self::MAX_DIMENSION || $dimensions[1] > self::MAX_DIMENSION ||
            $dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['photo' => 'Elegí una imagen JPEG, PNG o WebP de hasta 2 MB y 4096 px por lado (máximo 12 megapíxeles).']);
        }

        $source = match ($dimensions[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($photo->getPathname()),
            IMAGETYPE_PNG => @imagecreatefrompng($photo->getPathname()),
            IMAGETYPE_WEBP => @imagecreatefromwebp($photo->getPathname()),
        };
        if ($source === false) {
            throw ValidationException::withMessages(['photo' => 'No pudimos leer la imagen. Exportala como JPEG o PNG e intentá nuevamente.']);
        }
        if ($dimensions[2] === IMAGETYPE_JPEG) {
            $source = $this->orient($source, $photo);
        }
        $target = imagecreatetruecolor(256, 256);
        if ($target === false) {
            imagedestroy($source);
            throw ValidationException::withMessages(['photo' => 'No pudimos procesar la foto. Intentá con otra imagen.']);
        }
        imagefill($target, 0, 0, 0xF7F5EF);
        $side = min(imagesx($source), imagesy($source));
        imagecopyresampled($target, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2), 256, 256, $side, $side);
        ob_start();
        try {
            $encoded = imagejpeg($target, null, 88);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($source);
            imagedestroy($target);
        }
        if (! $encoded || ! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['photo' => 'No pudimos procesar la foto. Intentá con otra imagen.']);
        }

        return $bytes;
    }

    private function orient(GdImage $source, UploadedFile $photo): GdImage
    {
        $metadata = @exif_read_data($photo->getPathname(), 'IFD0', true, false);
        $orientation = is_array($metadata) ? ($metadata['IFD0']['Orientation'] ?? 1) : 1;
        $angle = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($source, $angle, 0xF7F5EF);
            imagedestroy($source);
            if ($rotated === false) {
                throw ValidationException::withMessages(['photo' => 'No pudimos orientar la foto. Exportala como JPEG o PNG e intentá nuevamente.']);
            }
            $source = $rotated;
        }
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($source, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($source, IMG_FLIP_VERTICAL);
        }

        return $source;
    }
}
