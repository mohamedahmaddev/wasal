<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The single place that talks to user uploads.
 *
 * MEDIA_DRIVER decides where the bytes go:
 *   database - a row in the media table (default: the free host has no disk)
 *   disk     - storage/app/public (a normal server, served by the symlink)
 *
 * Images are downscaled before they are written, so a phone photo does not
 * eat the quota. Database-backed files are referenced as "media:<id>";
 * disk-backed files keep their ordinary relative path.
 */
class MediaService
{
    public const MAX_IMAGE_SIDE = 1600;

    public const IMAGE_QUALITY = 82;

    public static function driver(): string
    {
        $driver = strtolower((string) config('wasal.media_driver', 'database'));

        return in_array($driver, ['database', 'disk'], true) ? $driver : 'database';
    }

    public function store(?UploadedFile $file, string $folder): ?string
    {
        if (! $file) {
            return null;
        }

        [$bytes, $mime, $extension] = $this->prepare($file);

        if (self::driver() === 'disk') {
            $path = trim($folder, '/').'/'.Str::random(32).'.'.$extension;
            Storage::disk('public')->put($path, $bytes);

            return $path;
        }

        $media = Media::create([
            'folder' => $folder,
            'mime' => $mime,
            'byte_size' => strlen($bytes),
            'data' => $bytes,
        ]);

        return 'media:'.$media->id;
    }

    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        if ($id = self::idFrom($path)) {
            Media::whereKey($id)->delete();

            return;
        }

        Storage::disk('public')->delete($path);
    }

    public function url(?string $path): ?string
    {
        return self::urlFor($path);
    }

    public static function urlFor(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if ($id = self::idFrom($path)) {
            return route('media.show', $id);
        }

        return Storage::disk('public')->url($path);
    }

    public static function idFrom(?string $path): ?int
    {
        if ($path && str_starts_with($path, 'media:')) {
            return (int) substr($path, 6);
        }

        return null;
    }

    /** @return array{0: string, 1: string, 2: string} bytes, mime, extension */
    private function prepare(UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();
        $bytes = (string) file_get_contents($file->getRealPath());
        $extension = $file->getClientOriginalExtension() ?: $file->extension() ?: 'bin';

        if (! str_starts_with($mime, 'image/') || ! function_exists('imagecreatefromstring')) {
            return [$bytes, $mime, $extension];
        }

        // GIFs stay untouched so animated ones keep moving.
        $format = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpeg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if (! $format) {
            return [$bytes, $mime, $extension];
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image) {
            return [$bytes, $mime, $extension];
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest > self::MAX_IMAGE_SIDE) {
            $scale = self::MAX_IMAGE_SIDE / $longest;
            $small = imagescale($image, (int) round($width * $scale), (int) round($height * $scale), IMG_BICUBIC);

            if ($small) {
                imagedestroy($image);
                $image = $small;
            }
        }

        ob_start();

        $ok = match ($format) {
            'jpeg' => imagejpeg($image, null, self::IMAGE_QUALITY),
            'png' => imagepng($image, null, 9),
            'webp' => imagewebp($image, null, self::IMAGE_QUALITY),
        };

        $encoded = (string) ob_get_clean();
        imagedestroy($image);

        if (! $ok || $encoded === '') {
            return [$bytes, $mime, $extension];
        }

        return [$encoded, $mime, $extension];
    }
}
