<?php

namespace App\Console\Commands;

use App\ValiantShade\Support\WebpImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SyncOutsourceGazetteImages extends Command
{
    protected $signature = 'gazette:sync-outsource-images {--move : Dosyaları gazete/image klasörüne taşıyarak ekle}';

    protected $description = 'outsource klasöründeki gazete görsellerini config/gazette/image_library.php havuzuna ekler';

    public function handle(): int
    {
        $outsourceDir = public_path('static/valiant-shade/assets/img/gazete/outsource');
        if (! is_dir($outsourceDir)) {
            $this->info('outsource klasörü bulunamadı veya boş.');

            return self::SUCCESS;
        }

        $files = array_filter(
            glob($outsourceDir.'/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [],
            static fn (string $path): bool => ! WebpImage::isGeneratedCopy($path),
        );
        if ($files === []) {
            $this->info('outsource klasöründe eklenecek görsel bulunamadı.');

            return self::SUCCESS;
        }

        $libraryPath = config_path('gazette/image_library.php');
        $existing = is_file($libraryPath) ? (array) require $libraryPath : [];
        $knownPaths = array_flip(array_column($existing, 'path'));

        $moveToImage = (bool) $this->option('move');
        $imageDir = public_path('static/valiant-shade/assets/img/gazete/image');
        $added = [];

        foreach ($files as $fullPath) {
            $filename = basename($fullPath);
            $targetRel = $moveToImage
                ? "static/valiant-shade/assets/img/gazete/image/{$filename}"
                : "static/valiant-shade/assets/img/gazete/outsource/{$filename}";

            if ($moveToImage) {
                File::ensureDirectoryExists($imageDir);
                $dest = $imageDir.DIRECTORY_SEPARATOR.$filename;
                if (! is_file($dest)) {
                    File::move($fullPath, $dest);
                    $copy = WebpImage::copyPath($fullPath);
                    if ($copy !== null && is_file($copy) && ! is_file($imageDir.DIRECTORY_SEPARATOR.basename($copy))) {
                        File::move($copy, $imageDir.DIRECTORY_SEPARATOR.basename($copy));
                    }
                }
            }

            if (isset($knownPaths[$targetRel])) {
                continue;
            }

            $base = pathinfo($filename, PATHINFO_FILENAME);
            $label = ucwords(str_replace(['_', '-'], ' ', $base));
            $tags = array_values(array_unique(array_filter(preg_split('/[_\-\W]+/u', mb_strtolower($base)) ?: [])));

            $added[] = [
                'path' => $targetRel,
                'label' => $label,
                'tags' => $tags !== [] ? $tags : [mb_strtolower($base)],
            ];
            $knownPaths[$targetRel] = true;
        }

        if ($added === []) {
            $this->info('Tüm outsource görselleri zaten image_library.php içinde kayıtlı.');

            return self::SUCCESS;
        }

        $content = File::get($libraryPath);
        $insertLines = [];
        foreach ($added as $entry) {
            $relVar = str_starts_with($entry['path'], 'static/valiant-shade/assets/img/gazete/image/')
                ? '"{$img}/'.basename($entry['path']).'"'
                : "'".addslashes($entry['path'])."'";
            $tagsPhp = implode(', ', array_map(fn (string $t) => "'".addslashes($t)."'", $entry['tags']));
            $labelPhp = addslashes($entry['label']);
            $insertLines[] = "    ['path' => {$relVar}, 'label' => '{$labelPhp}', 'tags' => [{$tagsPhp}]],";
        }

        $pos = strrpos($content, '];');
        if ($pos === false) {
            $this->error('config/gazette/image_library.php formatı beklenen şekilde değil.');

            return self::FAILURE;
        }

        $updated = substr($content, 0, $pos).implode(PHP_EOL, $insertLines).PHP_EOL.substr($content, $pos);
        File::put($libraryPath, $updated);

        $this->info(count($added).' görsel config/gazette/image_library.php dosyasına eklendi.');

        return self::SUCCESS;
    }
}
