<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

    public const THUMB_SIDE = 640;

    public const IMAGE_QUALITY = 82;

    /** Covers are shown as a wide band, so uploads are cropped to this ratio. */
    public const COVER_RATIO = 16 / 9;

    public static function driver(): string
    {
        $driver = strtolower((string) config('wasal.media_driver', 'database'));

        return in_array($driver, ['database', 'disk'], true) ? $driver : 'database';
    }

    public function store(?UploadedFile $file, string $folder, ?float $aspect = null): ?string
    {
        if (! $file) {
            return null;
        }

        [$bytes, $mime, $extension] = $this->prepare($file, $aspect);

        $this->guardQuota(strlen($bytes));

        if (self::driver() === 'disk') {
            $path = trim($folder, '/').'/'.Str::random(32).'.'.$extension;
            Storage::disk('public')->put($path, $bytes);

            return $path;
        }

        $media = Media::create([
            'user_id' => auth()->id(),
            'folder' => $folder,
            'mime' => $mime,
            'byte_size' => strlen($bytes),
            'data' => $bytes,
        ]);

        // Images also get a small copy: the feed should not download 1600px.
        if (str_starts_with($mime, 'image/') && ! str_contains($mime, 'gif')) {
            $thumbBytes = $this->shrink($bytes, self::THUMB_SIDE);

            if ($thumbBytes !== null && strlen($thumbBytes) < strlen($bytes)) {
                $thumb = Media::create([
                    'user_id' => auth()->id(),
                    'folder' => $folder,
                    'mime' => $mime,
                    'byte_size' => strlen($thumbBytes),
                    'data' => $thumbBytes,
                ]);

                $media->forceFill(['thumb_id' => $thumb->id])->save();
            }
        }

        return 'media:'.$media->id;
    }

    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        if ($id = self::idFrom($path)) {
            $media = Media::find($id);

            if ($media && $media->thumb_id) {
                Media::whereKey($media->thumb_id)->delete();
            }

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

    /**
     * A link the phone app can open without a session cookie. It expires, so a
     * leaked URL stops working on its own.
     */
    public static function signedUrlFor(?string $path, int $hours = 72): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if (! $id = self::idFrom($path)) {
            return self::urlFor($path);
        }

        return \Illuminate\Support\Facades\URL::temporarySignedRoute('media.show', now()->addHours($hours), ['media' => $id]);
    }

    /** The small copy of an image upload, falling back to the original. */
    /** The same thumbnail, signed so a page a guest can open still shows it. */
    public static function signedThumbUrlFor(?string $path, int $hours = 72): ?string
    {
        if (! $id = self::idFrom($path)) {
            return self::signedUrlFor($path, $hours);
        }

        $media = Media::find($id);
        $thumbId = $media && $media->thumb_id ? $media->thumb_id : $id;

        return \Illuminate\Support\Facades\URL::temporarySignedRoute('media.show', now()->addHours($hours), ['media' => $thumbId]);
    }

    public static function thumbUrlFor(?string $path): ?string
    {
        if (! $id = self::idFrom($path)) {
            return self::urlFor($path);
        }

        $media = Media::find($id);

        if ($media && $media->thumb_id) {
            return route('media.show', $media->thumb_id);
        }

        return route('media.show', $id);
    }

    public static function idFrom(?string $path): ?int
    {
        if ($path && str_starts_with($path, 'media:')) {
            return (int) substr($path, 6);
        }

        return null;
    }

    /**
     * Uploads live in the free database, so one account cannot fill it up:
     * every user gets a cap, and the whole table has a bigger one.
     */
    private function guardQuota(int $incoming): void
    {
        $perUser = (int) config('wasal.media_user_cap_bytes', 50 * 1024 * 1024);
        $total = (int) config('wasal.media_total_cap_bytes', 400 * 1024 * 1024);

        if ($total > 0 && (int) Media::sum('byte_size') + $incoming > $total) {
            throw ValidationException::withMessages([
                'image' => __('مساحة المرفقات على السيرفر خلصت، جرّب تاني بعد شوية.'),
            ]);
        }

        $userId = auth()->id();

        if ($perUser > 0 && $userId) {
            $used = (int) Media::where('user_id', $userId)->sum('byte_size');

            if ($used + $incoming > $perUser) {
                throw ValidationException::withMessages([
                    'image' => __('وصلت للحد الأقصى لحجم المرفقات بتاعتك (:mb ميجا). امسح حاجة قديمة وجرّب تاني.', ['mb' => round($perUser / 1048576)]),
                ]);
            }
        }
    }

    /** Re-encode an image so its longest side is at most $side pixels. */
    private function shrink(string $bytes, int $side): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest > $side) {
            $scale = $side / $longest;
            $small = imagescale($image, (int) round($width * $scale), (int) round($height * $scale), IMG_BICUBIC);

            if ($small) {
                $image = $small;
            }
        }

        if (! function_exists('imagejpeg')) {
            return null;                       // GD without JPEG: keep the original bytes
        }

        ob_start();
        $ok = imagejpeg($image, null, 74);
        $encoded = (string) ob_get_clean();

        return $ok && $encoded !== '' ? $encoded : null;
    }

    /** Cut the middle of the image to the given width/height ratio. */
    private function cropToRatio(\GdImage $image, float $aspect): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 1 || $height < 1) {
            return $image;
        }

        $current = $width / $height;

        if (abs($current - $aspect) < 0.01) {
            return $image;
        }

        if ($current > $aspect) {
            // Too wide: keep full height, trim the sides.
            $cropWidth = (int) max(1, round($height * $aspect));
            $cropHeight = $height;
        } else {
            // Too tall: keep full width, trim top and bottom.
            $cropWidth = $width;
            $cropHeight = (int) max(1, round($width / $aspect));
        }

        $cropped = imagecrop($image, [
            'x' => (int) (($width - $cropWidth) / 2),
            'y' => (int) (($height - $cropHeight) / 2),
            'width' => $cropWidth,
            'height' => $cropHeight,
        ]);

        return $cropped ?: $image;
    }

    /** @return array{0: string, 1: string, 2: string} bytes, mime, extension */
    private function prepare(UploadedFile $file, ?float $aspect = null): array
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

        // A cover is a wide band on the page: a tall phone photo would show a
        // random middle strip, so cut the middle to the band's ratio first and
        // then downscale. Center crop only - nobody can drag it yet.
        if ($aspect !== null && $aspect > 0) {
            $image = $this->cropToRatio($image, $aspect);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest > self::MAX_IMAGE_SIDE) {
            $scale = self::MAX_IMAGE_SIDE / $longest;
            $small = imagescale($image, (int) round($width * $scale), (int) round($height * $scale), IMG_BICUBIC);

            if ($small) {
                $image = $small;
            }
        }

        $encoder = ['jpeg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'][$format];

        if (! function_exists($encoder)) {
            return [$bytes, $mime, $extension];   // this GD cannot write the format: store the original
        }

        ob_start();

        $ok = match ($format) {
            'jpeg' => imagejpeg($image, null, self::IMAGE_QUALITY),
            'png' => imagepng($image, null, 9),
            'webp' => imagewebp($image, null, self::IMAGE_QUALITY),
        };

        $encoded = (string) ob_get_clean();

        if (! $ok || $encoded === '') {
            return [$bytes, $mime, $extension];
        }

        return [$encoded, $mime, $extension];
    }
}
