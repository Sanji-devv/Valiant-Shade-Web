<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Testler gerçek verilere dokunamaz: storage klasörünün geçici bir kopyasında ve bellek içi
 * veritabanında çalışır, dışarıya HTTP isteği gönderemez. Kopya, çalışma bitince silinir.
 */
abstract class TestCase extends BaseTestCase
{
    private static ?string $storagePath = null;

    public function createApplication()
    {
        $_ENV['LARAVEL_STORAGE_PATH'] = $_SERVER['LARAVEL_STORAGE_PATH'] = self::isolatedStoragePath();

        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");
        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Testler durduruldu: gerçek veritabanına bağlanacaktı ({$connection}). Önce \"php artisan config:clear\" çalıştırın."
            );
        }
        if ($app->storagePath() !== self::$storagePath) {
            throw new RuntimeException('Testler durduruldu: gerçek storage klasörünü kullanacaktı.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private static function isolatedStoragePath(): string
    {
        if (self::$storagePath !== null) {
            return self::$storagePath;
        }

        $files = new Filesystem;
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'valiant-shade-test-'.getmypid().'-'.bin2hex(random_bytes(4));
        foreach (['app/public', 'app/private', 'framework/views', 'framework/cache/data', 'framework/sessions', 'logs'] as $directory) {
            $files->ensureDirectoryExists($path.'/'.$directory);
        }
        foreach (glob(dirname(__DIR__).'/storage/app/*.json') ?: [] as $file) {
            copy($file, $path.'/app/'.basename($file));
        }
        register_shutdown_function(static fn () => $files->deleteDirectory($path));

        return self::$storagePath = $path;
    }
}
