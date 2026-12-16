<?php

namespace App\ValiantShade\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GazetteSubmissionImageStore
{
    public const OUTSOURCE_RELATIVE_DIR = 'static/valiant-shade/assets/img/gazete/outsource';

    public const SAVED_RELATIVE_DIR = 'static/valiant-shade/assets/img/gazete/saved';

    /**
     * Returns a site-relative path suitable for {@see News::$image_url} (via asset()).
     */
    public static function store(UploadedFile $file, string $prefix = 'sub'): string
    {
        self::ensureDirectoryExists();

        $bytes = WebpImage::fromUpload($file, 'custom_image');

        $filename = sprintf(
            '%s_%s_%s.webp',
            preg_replace('/[^a-z0-9_-]+/i', '', $prefix) ?: 'sub',
            now()->format('Ymd_His'),
            Str::lower(Str::random(10)),
        );

        if (@file_put_contents(public_path(self::OUTSOURCE_RELATIVE_DIR.'/'.$filename), $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Görsel sunucuya yazılamadı. Klasör yazma izinlerini kontrol edin.');
        }

        return self::OUTSOURCE_RELATIVE_DIR.'/'.$filename;
    }

    public static function resolveUploadedOrPreset(
        ?UploadedFile $customFile,
        ?string $imagePreset,
        string $defaultRelativePath,
        string $prefix = 'sub',
    ): string {
        if ($customFile) {
            return self::store($customFile, $prefix);
        }

        $preset = trim((string) $imagePreset);
        if ($preset !== '' && $preset !== '__gazette_auto__') {
            return ltrim($preset, '/');
        }

        return ltrim($defaultRelativePath, '/');
    }

    public static function ensureDirectoryExists(): void
    {
        $destination = public_path(self::OUTSOURCE_RELATIVE_DIR);
        if (! is_dir($destination)) {
            File::makeDirectory($destination, 0755, true);
        }
    }

    /**
     * Save a separate named copy without changing the original news image.
     *
     * @return array{path: string, label: string}
     */
    public static function savePreset(string $source, ?UploadedFile $file, string $name): array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 180 || ! preg_match('/^[\pL\pN _-]+$/u', $name)) {
            throw ValidationException::withMessages([
                'name' => __('Use a name with letters, numbers, spaces, hyphens or underscores.'),
            ]);
        }

        $sourcePath = $file ? $file->getRealPath() : self::uploadedImagePath($source);
        $bytes = $sourcePath ? WebpImage::encodeFile($sourcePath, 2560) : null;
        if ($bytes === null) {
            throw ValidationException::withMessages([
                'image' => __('The uploaded news image could not be found or is not a supported image.'),
            ]);
        }

        $directory = public_path(self::SAVED_RELATIVE_DIR);
        if (! is_dir($directory)) {
            File::makeDirectory($directory, 0755, true, true);
        }
        $relativePath = self::SAVED_RELATIVE_DIR.'/'.$name.'--'.Str::lower(Str::random(10)).'.webp';
        $destination = public_path($relativePath);
        if (@file_put_contents($destination, $bytes, LOCK_EX) !== strlen($bytes)) {
            File::delete($destination);
            throw new RuntimeException('Unable to save the complete news image.');
        }

        return ['path' => $relativePath, 'label' => $name];
    }

    private static function uploadedImagePath(string $source): ?string
    {
        $parts = parse_url(trim($source));
        if ($parts === false) {
            return null;
        }
        if (isset($parts['host'])) {
            $hosts = [
                parse_url((string) config('app.url'), PHP_URL_HOST),
                config('gazette.domain'),
                ...(array) config('gazette.alias_domains', []),
            ];
            if (! in_array(strtolower($parts['host']), array_map('strtolower', array_filter($hosts)), true)) {
                return null;
            }
        }
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $path = ltrim(str_replace('\\', '/', rawurldecode($parts['path'] ?? '')), '/');
        if (str_starts_with($path, 'storage/app/public/')) {
            $path = 'storage/'.substr($path, strlen('storage/app/public/'));
        } elseif (str_starts_with($path, 'public/')) {
            $path = substr($path, strlen('public/'));
        }
        if (preg_match('#(^|/)\.\.?(/|$)#', $path)) {
            return null;
        }

        if (str_starts_with($path, 'storage/')) {
            $base = realpath(storage_path('app/public'));
            $resolved = realpath(storage_path('app/public/'.substr($path, strlen('storage/'))));
        } elseif (str_starts_with($path, 'static/valiant-shade/assets/img/gazete/')) {
            $base = realpath(public_path('static/valiant-shade/assets/img/gazete'));
            $resolved = realpath(public_path($path));
        } else {
            return null;
        }

        return $base && $resolved && is_file($resolved)
            && str_starts_with($resolved, $base.DIRECTORY_SEPARATOR) ? $resolved : null;
    }
}
