<?php

namespace App\Console\Commands;

use App\ValiantShade\Services\Treasury\TreasurySheetParser;
use App\ValiantShade\Services\Treasury\TreasuryService;
use App\ValiantShade\Services\Treasury\TreasuryWorkbookNotes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Imports the "Muhasebe Track" sheet (treasury history) into the guild treasury book.
 *
 *   php artisan treasury:import-sheet --dry-run    compare the totals without writing anything
 *   php artisan treasury:import-sheet              first import
 *   php artisan treasury:import-sheet --replace    replace an earlier sheet import (manual entries stay)
 */
class ImportTreasurySheet extends Command
{
    public const SHEET_CSV_URL = 'https://docs.google.com/spreadsheets/d/1qKwtaT_9FOnwiCk5BtCKFJSslYUFdspL0R03AMM34vI/export?format=csv&gid=1775697040';

    /** The whole workbook as .xlsx: the CSV export has no cell notes. */
    public const WORKBOOK_XLSX_URL = 'https://docs.google.com/spreadsheets/d/1qKwtaT_9FOnwiCk5BtCKFJSslYUFdspL0R03AMM34vI/export?format=xlsx';

    public const SHEET_NAME = 'Muhasebe Track';

    protected $signature = 'treasury:import-sheet
        {--file= : CSV file to read instead of downloading the sheet}
        {--xlsx= : .xlsx export to read the cell notes from (downloaded when --file is not given)}
        {--replace : Replace entries from an earlier sheet import}
        {--dry-run : Only show what would be imported and compare the totals}';

    protected $description = 'Import the guild treasury history from the Muhasebe Track sheet';

    public function handle(TreasurySheetParser $parser, TreasuryService $treasury, TreasuryWorkbookNotes $workbookNotes): int
    {
        try {
            $csv = $this->readCsv();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $parsed = $parser->parse($csv);
        $this->attachNotes($parsed, $workbookNotes);
        $totals = $treasury->totalsOf($parsed, now());
        $sheet = $parsed['sheet_totals'];

        $periods = collect($parsed['entries'])->pluck('period')->unique()->sort()->values();
        $this->info(sprintf(
            '%d satır okundu: %s → %s, %d ay.',
            count($parsed['entries']),
            $periods->first(),
            $periods->last(),
            $periods->count()
        ));

        $this->table(['', 'Sheet', 'Aktarılan', 'Fark'], collect([
            'Görev kârı' => ['quest_net', 'quest_net'],
            'Gelirler' => ['income', 'income'],
            'Giderler (günlük dahil)' => ['expense', 'expense'],
            'Kahramanlar' => ['heroes', 'heroes'],
            'Günlük gider' => ['daily_upkeep', 'daily_upkeep'],
            'Kasa' => ['balance', 'balance'],
        ])->map(function (array $keys, string $label) use ($sheet, $totals) {
            $expected = $sheet[$keys[0]];
            $actual = $totals[$keys[1]];

            return [
                $label,
                $expected === null ? '-' : number_format($expected, 2),
                number_format($actual, 2),
                $expected === null ? '-' : number_format($actual - $expected, 2),
            ];
        })->values()->all());
        $this->line(sprintf(
            'Günlük gider %s gündür işliyor (%s), toplam %s.',
            number_format($totals['upkeep'] / max($totals['daily_upkeep'], 0.01)),
            TreasurySheetParser::UPKEEP_START,
            number_format($totals['upkeep'], 2)
        ));
        $this->line('Sheet "Giderler" ve "Kasa" toplamlarını açıldığı gün hesaplar; bir günlük fark günlük gider kadar olabilir.');

        foreach ($parsed['warnings'] as $warning) {
            $this->warn($warning);
        }

        if ($this->option('dry-run')) {
            $this->info('Deneme çalıştırması: hiçbir şey yazılmadı.');

            return self::SUCCESS;
        }

        try {
            $result = $treasury->importSheet($parsed, (bool) $this->option('replace'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%d kayıt aktarıldı. %d görev sitedeki görevlerle, %d cashout karakterlerle eşleşti. %d kayıtsız ödeme, günlük gider %s.',
            $result['entries'],
            $result['quests_linked'],
            $result['characters_linked'],
            $result['dues'],
            number_format($result['upkeep_daily'], 2)
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function attachNotes(array &$parsed, TreasuryWorkbookNotes $workbookNotes): void
    {
        $xlsx = $this->option('xlsx');
        $downloaded = null;
        try {
            if (! $xlsx) {
                if ($this->option('file')) {
                    $this->line('Hücre notları atlandı: --file ile CSV verildi, --xlsx verilmedi.');

                    return;
                }
                $response = Http::timeout(120)->get(self::WORKBOOK_XLSX_URL);
                if (! $response->successful() || str_contains((string) $response->header('Content-Type'), 'text/html')) {
                    $this->warn('Hücre notları için Excel dosyası indirilemedi (HTTP '.$response->status().'); notlar aktarılmadı.');

                    return;
                }
                $downloaded = tempnam(sys_get_temp_dir(), 'treasury');
                file_put_contents($downloaded, $response->body());
                $xlsx = $downloaded;
            }

            $notes = $workbookNotes->read($xlsx, self::SHEET_NAME);
        } catch (RuntimeException $exception) {
            $this->warn('Hücre notları okunamadı: '.$exception->getMessage());

            return;
        } finally {
            if ($downloaded) {
                @unlink($downloaded);
            }
        }

        $matched = 0;
        foreach ($parsed['entries'] as &$entry) {
            if (isset($notes[$entry['source_ref']])) {
                $entry['notes'] = $notes[$entry['source_ref']];
                $matched++;
            }
        }
        unset($entry);

        $this->line(sprintf('%d hücre notu okundu, %d tanesi kayıtlara eklendi.', count($notes), $matched));
        if ($matched < count($notes)) {
            $this->warn(sprintf('%d not boş bir satırdaydı ya da kayıt olmayan bir sütundaydı; aktarılmadı.', count($notes) - $matched));
        }
    }

    private function readCsv(): string
    {
        $file = $this->option('file');
        if ($file) {
            if (! is_readable($file)) {
                throw new RuntimeException("Dosya okunamadı: {$file}");
            }

            return (string) file_get_contents($file);
        }

        $response = Http::timeout(60)->get(self::SHEET_CSV_URL);
        if (! $response->successful() || str_contains((string) $response->header('Content-Type'), 'text/html')) {
            throw new RuntimeException('Sheet indirilemedi (HTTP '.$response->status().'). Sheet herkese açık mı? --file ile CSV verilebilir.');
        }

        return $response->body();
    }
}
