<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\Treasury\TreasuryService;
use Illuminate\Console\Command;

/**
 * Recounts the daily-upkeep lines that follow Player XP Tracker ranks (Uzman, Kıdemli, İnaktif, Bailiff),
 * the way the sheet's COUNTIF does. Runs every night, see routes/console.php.
 */
class SyncTreasuryUpkeep extends Command
{
    protected $signature = 'treasury:sync-upkeep';

    protected $description = 'Recount the daily upkeep lines that follow Player XP Tracker ranks';

    public function handle(TreasuryService $treasury): int
    {
        $result = $treasury->syncUpkeepCounts();

        $this->info($result['changed']
            ? sprintf('Günlük gider %s SP → %s SP olarak güncellendi.', number_format($result['daily_before'], 2), number_format($result['daily_after'], 2))
            : 'Rütbe sayıları değişmemiş; günlük gider aynı.');

        return self::SUCCESS;
    }
}
