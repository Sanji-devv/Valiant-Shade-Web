<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\QuestReportService;
use Illuminate\Console\Command;

class ReconcileQuestReportCuts extends Command
{
    protected $signature = 'xp:reconcile-report-cuts {--apply : Persist verified corrections}';

    protected $description = 'Preview or correct historical report cuts that were overwritten by defaults.';

    public function handle(QuestReportService $service): int
    {
        $result = $service->reconcileExplicitZeroCuts((bool) $this->option('apply'));
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $result['conflicts'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
