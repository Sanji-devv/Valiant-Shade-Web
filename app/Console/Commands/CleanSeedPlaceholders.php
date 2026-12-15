<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\ExpertPoolService;
use App\ValiantShade\Services\SeedPlaceholderCleanupService;
use Illuminate\Console\Command;
use Throwable;

class CleanSeedPlaceholders extends Command
{
    protected $signature = 'seed:clean-placeholders {--apply : Persist the cleanup}';

    protected $description = 'Preview or remove the "unknown candidate" characters and the seeded Valiant Adventurer account.';

    public function handle(SeedPlaceholderCleanupService $service, ExpertPoolService $pool): int
    {
        try {
            $result = $this->option('apply')
                ? $pool->transaction(fn () => $service->clean(true))
                : $service->clean();
            $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if (! $result['applied']) {
                $this->info('Preview only. Nothing was changed; run again with --apply to save.');
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
