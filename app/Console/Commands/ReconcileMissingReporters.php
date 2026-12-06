<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\QuestReportService;
use Illuminate\Console\Command;
use RuntimeException;

class ReconcileMissingReporters extends Command
{
    protected $signature = 'xp:reconcile-missing-reporters {path : Path to the historical reports JSON} {--apply : Persist verified corrections}';

    protected $description = 'Preview or correct invented reporters in historical quest reports.';

    public function handle(QuestReportService $service): int
    {
        $path = $this->argument('path');
        if (! is_file($path) || ! is_readable($path) || ($json = file_get_contents($path)) === false) {
            throw new RuntimeException('The report source file could not be read.');
        }
        $rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            throw new RuntimeException('The report source must contain a nonempty list.');
        }
        $result = $service->reconcileMissingHistoricalReporters($rows, (bool) $this->option('apply'));
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $result['conflicts'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
