<?php

namespace App\Console\Commands;

use App\Models\GuildSpell;
use App\ValiantShade\Services\Spellbook\SpellbookService;
use App\ValiantShade\Services\Spellbook\SpellbookSheetParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Imports the spells of the "Lonca Spellbook" sheet as approved spells. Safe to run again:
 * spells that are already in the book are skipped.
 */
class ImportSpellbookSheet extends Command
{
    public const SHEET_CSV_URL = 'https://docs.google.com/spreadsheets/d/1qKwtaT_9FOnwiCk5BtCKFJSslYUFdspL0R03AMM34vI/export?format=csv&gid=370515472';

    protected $signature = 'spellbook:import-sheet
        {--file= : CSV file to read instead of downloading the sheet}
        {--dry-run : Only show what would be imported}';

    protected $description = 'Import the guild spellbook from the Lonca Spellbook sheet';

    public function handle(SpellbookSheetParser $parser, SpellbookService $spellbook): int
    {
        $file = $this->option('file');
        if ($file) {
            if (! is_readable($file)) {
                $this->error("Dosya okunamadı: {$file}");

                return self::FAILURE;
            }
            $csv = (string) file_get_contents($file);
        } else {
            $response = Http::timeout(60)->get(self::SHEET_CSV_URL);
            if (! $response->successful() || str_contains((string) $response->header('Content-Type'), 'text/html')) {
                $this->error('Sheet indirilemedi (HTTP '.$response->status().'). --file ile CSV verilebilir.');

                return self::FAILURE;
            }
            $csv = $response->body();
        }

        $parsed = $parser->parse($csv);
        $byLevel = collect($parsed['spells'])->countBy('level')->sortKeys();
        $this->info(count($parsed['spells']).' büyü okundu: '.$byLevel->map(fn ($count, $level) => "Lv{$level}: {$count}")->implode(', '));

        foreach ($parsed['costs'] as $level => $cost) {
            $expected = GuildSpell::costForLevel($level);
            if ($cost !== $expected) {
                $this->warn("Level {$level} ücreti sheet'te {$cost} gold, sitede {$expected} gold. GuildSpell::GOLD_COST_BY_LEVEL güncellenmeli.");
            }
        }

        if ($this->option('dry-run')) {
            $this->info('Deneme çalıştırması: hiçbir şey yazılmadı.');

            return self::SUCCESS;
        }

        $result = $spellbook->importSpells($parsed['spells']);
        $this->info("{$result['added']} büyü eklendi, {$result['existing']} büyü zaten kitaptaydı.");

        return self::SUCCESS;
    }
}
