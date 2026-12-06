<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\ExpertPoolService;
use App\ValiantShade\Services\QuestReportService;
use Illuminate\Console\Command;

class PreviewExpertPool extends Command
{
    protected $signature = 'xp:preview-expert-pool {--recalculate : Preview formula-based rank changes}';

    protected $description = 'Calculate the expert pool from current report and tracker records without changing XP.';

    public function handle(ExpertPoolService $pool, QuestReportService $reports): int
    {
        $data = $reports->getAllReportsData();
        $result = $this->option('recalculate') ? $pool->previewRecalculation($data) : $pool->preview($data);
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
