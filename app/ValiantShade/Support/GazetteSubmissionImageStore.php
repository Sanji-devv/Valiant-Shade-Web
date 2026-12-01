<?php

namespace App\ValiantShade\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class GazetteSubmissionImageStore
{
    public const OUTSOURCE_RELATIVE_DIR = 'static/valiant-shade/assets/img/gazete/outsource';

    /**
     * Returns a site-relative path suitable for {@see News::$image_url} (via asset()).
     */
    public static function store(UploadedFile $file, string $prefix = 'sub'): string
    {
        self::ensureDirectoryExists();

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $filename = sprintf(
            '%s_%s_%s.%s',
            preg_replace('/[^a-z0-9_-]+/i', '', $prefix) ?: 'sub',
            now()->format('Ymd_His'),
            Str::lower(Str::random(10)),
            $ext,
        );

        $destination = public_path(self::OUTSOURCE_RELATIVE_DIR);

        try {
            $file->move($destination, $filename);
        } catch (\Throwable $e) {
            throw new RuntimeException('Görsel sunucuya yazılamadı. Klasör yazma izinlerini kontrol edin.', 0, $e);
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
}
