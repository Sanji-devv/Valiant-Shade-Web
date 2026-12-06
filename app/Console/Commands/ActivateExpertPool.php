<?php

namespace App\Console\Commands;

use App\Models\GuildSetting;
use App\ValiantShade\Services\ExpertPoolService;
use App\ValiantShade\Services\QuestReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ActivateExpertPool extends Command
{
    protected $signature = 'xp:activate-expert-pool {--apply : Enable automatic recalculation and apply the current preview}';

    protected $description = 'Preview or enable transactional expert-pool and rank XP recalculation.';

    public function handle(ExpertPoolService $pool, QuestReportService $reports): int
    {
        $preview = $pool->previewRecalculation($reports->getAllReportsData());
        $this->line(json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if (! $this->option('apply')) {
            $this->info('Preview only; no XP or settings were changed.');

            return self::SUCCESS;
        }
        if (! Schema::hasColumn('player_xps', 'starting_xp_floor')) {
            throw new RuntimeException('The starting XP floor migration is required before enabling the expert pool.');
        }
        $pool->transaction(function (): void {
            GuildSetting::set('dynamic_expert_pool_enabled', '1');
        });
        $this->info('Automatic expert pool recalculation is enabled.');

        return self::SUCCESS;
    }
}
