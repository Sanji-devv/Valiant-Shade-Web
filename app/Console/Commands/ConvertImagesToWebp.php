<?php

namespace App\Console\Commands;

use App\ValiantShade\Support\WebpImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ConvertImagesToWebp extends Command
{
    protected $signature = 'images:webp {--force : Aynı adlı .webp dosyalarının üzerine yazarak yeniden üret}';

    protected $description = 'Sitedeki ve daha önce yüklenmiş JPG/PNG görsellerin yanına WebP kopyası üretir (asıl dosyalar silinmez)';

    public function handle(): int
    {
        if (! WebpImage::isSupported()) {
            $this->error('PHP GD eklentisinde WebP desteği yok. php-gd paketini kurun.');

            return self::FAILURE;
        }

        $directories = array_filter([
            public_path('static/valiant-shade/assets/img'),
            public_path('static/valiant-shade/world'),
            public_path('static/admin/assets/img'),
            storage_path('app/public'),
        ], 'is_dir');
        $created = $skipped = $larger = $before = $after = 0;
        $failed = $conflicts = [];

        foreach ($directories as $directory) {
            $files = File::allFiles($directory);
            $sourcesPerCopy = array_count_values(array_map(
                static fn ($file): string => mb_strtolower((string) WebpImage::copyPath($file->getPathname())),
                $files,
            ));
            foreach ($files as $file) {
                $path = $file->getPathname();
                $copy = WebpImage::copyPath($path);
                // Tarayıcı sekmesi simgeleri PNG kalır.
                if ($copy === null || basename(dirname($path)) === 'favicon') {
                    continue;
                }
                // "logo.jpg" ve "logo.png" aynı "logo.webp" adını paylaşamaz; ikisi de özgün haliyle gösterilir.
                if ($sourcesPerCopy[mb_strtolower($copy)] > 1) {
                    $conflicts[] = $path;

                    continue;
                }
                if (is_file($copy) && ! $this->option('force')) {
                    $skipped++;

                    continue;
                }

                $bytes = WebpImage::encodeFile($path);
                if ($bytes === null) {
                    $failed[] = $path;

                    continue;
                }
                if (strlen($bytes) >= $file->getSize()) {
                    $larger++;

                    continue;
                }
                if (File::put($copy, $bytes) !== strlen($bytes)) {
                    File::delete($copy);
                    $failed[] = $path;

                    continue;
                }
                $created++;
                $before += $file->getSize();
                $after += strlen($bytes);
            }
        }

        $this->info(sprintf(
            '%d görsel çevrildi (%.1f MB → %.1f MB), %d zaten hazırdı, %d WebP olunca büyüdüğü için atlandı.',
            $created, $before / 1048576, $after / 1048576, $skipped, $larger,
        ));
        foreach ($conflicts as $path) {
            $this->warn("Aynı adda başka bir görsel olduğu için atlandı: {$path}");
        }
        foreach ($failed as $path) {
            $this->warn("Çevrilemedi: {$path}");
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
