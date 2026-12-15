<?php

namespace Database\Seeders;

use App\Models\Quest;
use App\ValiantShade\Services\ExcelXpCalculator;
use App\ValiantShade\Services\QuestReportService;
use App\ValiantShade\Services\SeedPlaceholderCleanupService;
use Database\Seeders\Concerns\ReadsSheetData;
use Illuminate\Database\Seeder;

/**
 * Adds the reports of the master sheet that are not registered yet, through the same import as the site:
 * cuts, shares and dates come from the sheet, an empty reporter stays empty and no character is invented.
 * Existing quests, participants and archive entries are never deleted or changed.
 */
class QuestReportsSeeder extends Seeder
{
    use ReadsSheetData;

    public function run(): void
    {
        $rows = $this->sheet('Görev Raporları');
        if ($rows !== null) {
            $service = app(QuestReportService::class);
            $missing = $this->missingReports($rows, $service->getAllReportsData());
            $result = $missing === [] ? ['imported' => 0] : $service->importReports($missing);
            $this->command?->info("{$result['imported']} new reports added.");
        }

        // Do not leave placeholders of earlier seeders behind.
        app(SeedPlaceholderCleanupService::class)->clean(true);
    }

    /**
     * Reports may share a title and date, and the party of a registered report may have been corrected on the
     * site. So for each title and date only as many rows are added as are missing, preferring unknown parties.
     */
    private function missingReports(array $rows, array $archive): array
    {
        $registered = [];
        $parties = [];
        foreach ($archive as $report) {
            if (empty($report['quest_id'])) {
                continue; // The import links these to a quest itself.
            }
            $key = $this->identity($report['title'] ?? '', $report['date'] ?? '');
            $registered[$key] = ($registered[$key] ?? 0) + 1;
            $parties[$key][] = $this->party([$report['reporter'] ?? '', ...($report['other_players'] ?? [])]);
        }
        // Quests without an archive entry count too, and a report deleted on the site must not come back.
        $quests = Quest::withTrashed()->get(['title', 'quest_date'])
            ->countBy(fn (Quest $quest) => $this->identity($quest->title, $quest->quest_date?->format('Y-m-d')));
        foreach ($quests as $key => $count) {
            $registered[$key] = max($registered[$key] ?? 0, $count);
        }

        $groups = [];
        foreach ($rows as $row) {
            if (is_array($row) && $this->text($row['Görev adı'] ?? '') !== '') {
                $groups[$this->identity($row['Görev adı'], $row['Tarih'] ?? '')][] = $row;
            }
        }
        $missing = [];
        foreach ($groups as $key => $group) {
            $count = count($group) - ($registered[$key] ?? 0);
            if ($count <= 0) {
                continue;
            }
            $known = $parties[$key] ?? [];
            $unknown = array_filter($group, function (array $row) use (&$known): bool {
                $others = $row['Diğer Oyuncular'] ?? [];
                $others = is_array($others) ? $others : explode(',', (string) $others);
                $match = array_search($this->party([$row['Raporlayan'] ?? '', ...$others]), $known, true);
                if ($match !== false) {
                    unset($known[$match]);
                }

                return $match === false;
            });
            array_push($missing, ...array_slice(array_values($unknown), 0, $count));
        }

        return $missing;
    }

    private function identity(mixed $title, mixed $date): string
    {
        $date = $this->text($date);
        if (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $date, $m)) {
            $date = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return ExcelXpCalculator::nameKey($this->text($title)).'|'.$date;
    }

    private function party(array $names): array
    {
        $names = array_unique(array_filter(array_map(ExcelXpCalculator::nameKey(...), $names)));
        sort($names, SORT_STRING);

        return $names;
    }
}
