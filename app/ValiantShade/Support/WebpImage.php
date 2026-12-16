<?php

namespace App\ValiantShade\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Görsellerin WebP'ye çevrildiği tek yer.
 *
 * Yeni yüklemeler doğrudan .webp olarak kaydedilir. Önceden var olan dosyaların yanına
 * "resim.webp" kopyası üretilir (php artisan images:webp); kayıtlı yollar değişmez,
 * gösterirken kopya tercih edilir.
 */
final class WebpImage
{
    private const QUALITY = 82;

    private const UPLOAD_MAX_SIDE = 2560;

    private const MAX_PIXELS = 40_000_000;

    private const SOURCE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'bmp'];

    public static function isSupported(): bool
    {
        return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
    }

    /** Yüklenen görselin WebP içeriği; çevrilemiyorsa doğrulama hatası verir. */
    public static function fromUpload(UploadedFile $file, string $field = 'image'): string
    {
        $bytes = self::encodeFile((string) $file->getRealPath(), self::UPLOAD_MAX_SIDE);
        if ($bytes === null) {
            throw ValidationException::withMessages([
                $field => __('The image could not be processed. It may be damaged or too large.'),
            ]);
        }

        return $bytes;
    }

    /** Yüklenen görseli public diske WebP olarak yazar ve disk yolunu döndürür. */
    public static function storeUpload(UploadedFile $file, string $directory, string $field = 'image', ?string $name = null): string
    {
        $path = trim($directory, '/').'/'.($name ?? Str::random(40)).'.webp';
        if (! Storage::disk('public')->put($path, self::fromUpload($file, $field))) {
            throw new RuntimeException('Görsel kaydedilemedi. Depolama izinlerini kontrol edin.');
        }

        return $path;
    }

    /** "resim.jpg" için "resim.webp"; çevrilecek türde bir görsel değilse null. */
    public static function copyPath(string $path): ?string
    {
        $copy = preg_replace('/\.('.implode('|', self::SOURCE_EXTENSIONS).')$/i', '.webp', $path, 1, $count);

        return $count === 1 ? $copy : null;
    }

    /** Public diskteki görseli, varsa WebP kopyasıyla birlikte siler. */
    public static function deleteStored(string $path): bool
    {
        $disk = Storage::disk('public');
        $copy = self::copyPath($path);
        if ($copy !== null && $disk->exists($copy)) {
            $disk->delete($copy);
        }

        return $disk->delete($path);
    }

    /** Site köküne göre verilen yolun WebP kopyası varsa onu, yoksa yolun kendisini döndürür. */
    public static function prefer(string $path): string
    {
        $copy = self::copyPath($path);
        if ($copy === null) {
            return $path;
        }

        $relative = ltrim($copy, '/');
        $exists = str_starts_with($relative, 'storage/')
            ? Storage::disk('public')->exists(substr($relative, strlen('storage/')))
            : is_file(public_path($relative));

        return $exists ? $copy : $path;
    }

    public static function asset(string $path): string
    {
        return asset(self::prefer($path));
    }

    /** Tam yolu verilen .webp dosyasının yanında aslı da var mı? (Görsel listelerinde iki kez çıkmasın.) */
    public static function isGeneratedCopy(string $fullPath): bool
    {
        if (! preg_match('/\.webp$/i', $fullPath)) {
            return false;
        }

        $base = substr($fullPath, 0, -strlen('webp'));
        foreach (self::SOURCE_EXTENSIONS as $extension) {
            if (is_file($base.$extension) || is_file($base.strtoupper($extension))) {
                return true;
            }
        }

        return false;
    }

    /** Dosyanın WebP içeriği. Zaten WebP ise olduğu gibi döner; çevrilemezse null. */
    public static function encodeFile(string $path, ?int $maxSide = null): ?string
    {
        $info = is_file($path) ? @getimagesize($path) : false;
        if ($info === false) {
            return null;
        }
        if ($info[2] === IMAGETYPE_WEBP) {
            return file_get_contents($path) ?: null;
        }
        if (! self::isSupported()) {
            Log::error('PHP GD eklentisinde WebP desteği yok; görsel çevrilemedi.');

            return null;
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $previousLimit = self::raiseMemoryLimit();
        try {
            $source = (string) file_get_contents($path);
            $image = @imagecreatefromstring($source);
            if ($image === false) {
                return null;
            }
            imagepalettetotruecolor($image);
            $image = self::fit($image, $maxSide);
            if ($info[2] === IMAGETYPE_JPEG) {
                $image = self::orient($image, self::jpegOrientation($source));
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            $written = imagewebp($image, null, self::QUALITY);
            $bytes = (string) ob_get_clean();

            return $written && $bytes !== '' ? $bytes : null;
        } finally {
            unset($image, $source);
            if ($previousLimit !== null) {
                @ini_set('memory_limit', $previousLimit);
            }
        }
    }

    private static function fit(GdImage $image, ?int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if ($maxSide === null || max($width, $height) <= $maxSide) {
            return $image;
        }

        $scale = $maxSide / max($width, $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $resized;
    }

    private static function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /** GD yön bilgisini yok sayar ve exif eklentisi her sunucuda yoktur; etiketi doğrudan okuruz. */
    private static function jpegOrientation(string $jpeg): int
    {
        $offset = 2;
        while ($offset + 4 <= strlen($jpeg) && $jpeg[$offset] === "\xFF") {
            $marker = ord($jpeg[$offset + 1]);
            if ($marker === 0xDA) {
                break;
            }
            $length = unpack('n', $jpeg, $offset + 2)[1];
            if ($marker === 0xE1 && substr($jpeg, $offset + 4, 6) === "Exif\0\0") {
                $tiff = substr($jpeg, $offset + 10, max(0, $length - 8));
                if (strlen($tiff) < 10) {
                    return 1;
                }
                [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
                $directory = unpack($long, $tiff, 4)[1];
                if ($directory + 2 > strlen($tiff)) {
                    return 1;
                }
                $count = unpack($short, $tiff, $directory)[1];
                for ($i = 0; $i < $count; $i++) {
                    $entry = $directory + 2 + $i * 12;
                    if ($entry + 12 > strlen($tiff)) {
                        break;
                    }
                    if (unpack($short, $tiff, $entry)[1] === 0x0112) {
                        return unpack($short, $tiff, $entry + 8)[1];
                    }
                }

                return 1;
            }
            $offset += 2 + $length;
        }

        return 1;
    }

    private static function raiseMemoryLimit(): ?string
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1' || ini_parse_quantity($limit) >= 512 * 1024 * 1024) {
            return null;
        }

        return @ini_set('memory_limit', '512M') === false ? null : $limit;
    }
}
