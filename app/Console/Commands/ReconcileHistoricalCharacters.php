<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\HistoricalCharacterReconciliationService;
use Illuminate\Console\Command;
use Throwable;

class ReconcileHistoricalCharacters extends Command
{
    protected $signature = 'xp:reconcile-historical {snapshot : Path to the Player XP Tracker JSON} {--apply : Persist the reconciliation} {--cleared : Reconcile an existing, completely cleared XP registry}';

    protected $description = 'Preview or apply a one-time reconciliation of historical characters and report XP.';

    public function handle(HistoricalCharacterReconciliationService $service): int
    {
        try {
            $result = $this->option('cleared')
                ? $service->reconcileCleared($this->argument('snapshot'), (bool) $this->option('apply'))
                : $service->reconcile($this->argument('snapshot'), (bool) $this->option('apply'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
