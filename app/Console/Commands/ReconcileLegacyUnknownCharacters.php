<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\HistoricalCharacterReconciliationService;
use Illuminate\Console\Command;
use Throwable;

class ReconcileLegacyUnknownCharacters extends Command
{
    protected $signature = 'xp:reconcile-legacy-unknowns {--apply : Persist the reconciliation}';

    protected $description = 'Resolve unambiguous legacy placeholder characters from the historical reconciliation.';

    public function handle(HistoricalCharacterReconciliationService $service): int
    {
        try {
            $result = $service->reconcileLegacyUnknowns((bool) $this->option('apply'));
            $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
