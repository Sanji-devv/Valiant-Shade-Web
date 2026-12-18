<?php

namespace App\ValiantShade\Services\Treasury;

use App\Models\GuildTreasuryEntry;

/**
 * Reads the CSV export of the "Muhasebe Track" sheet.
 *
 * Layout (0-based columns):
 *   0 date (d/m) | 1 quest | 2 quest income | 3 quest expense
 *   5 guild income | 6 description | 8 guild expense | 9 description
 *   11 hero cashout | 12 amount | 13 ✓ (paid)
 *   14-17 daily upkeep table (label, count, rate, total) | 19-21 "Kayıtsız" (character, player, amount)
 *
 * Row 1 holds the totals, row 3 the balances carried over from before the first month ("... Sonuna Kadar")
 * and the daily upkeep. Each month starts with a header row whose column 5 is the month name; column 0 or 1
 * may add the year ("OCAK 2025"). The first months have no year: they are counted back from the first dated one.
 */
class TreasurySheetParser
{
    /** The sheet adds this many days of upkeep since this date: DAYS(TODAY(), "25/9/2021") × R3. */
    public const UPKEEP_START = '2021-09-25';

    /** R3 = SUM(R4:R8) × 0.8 */
    public const UPKEEP_MULTIPLIER = 0.8;

    /**
     * Upkeep lines whose count the sheet takes from "Görev Raporları"!BW10-BW16, i.e. COUNTIF over the ranks
     * in "Player XP Tracker". Yem has no formula and stays a typed number.
     */
    public const AUTO_COUNT_RANKS = [
        'BAILIFF' => ['Bailiff'],
        'İNAKTIF' => ['Inaktif', 'Gezgin'],
        'INAKTIF' => ['Inaktif', 'Gezgin'],
        'UZMAN' => ['Uzman'],
        'KIDEMLİ' => ['Kıdemli'],
        'KIDEMLI' => ['Kıdemli'],
    ];

    private const MONTHS = [
        'OCAK' => 1, 'ŞUBAT' => 2, 'MART' => 3, 'NİSAN' => 4, 'MAYIS' => 5, 'HAZİRAN' => 6,
        'TEMMUZ' => 7, 'AĞUSTOS' => 8, 'EYLÜL' => 9, 'EKİM' => 10, 'KASIM' => 11, 'ARALIK' => 12,
    ];

    private const PAID_MARKS = ['🗸', '✓', '✔', '✅', 'x', 'X', 'TRUE', 'true'];

    /**
     * @return array{
     *   entries: list<array<string, mixed>>,
     *   upkeep: array{starts_on: string, multiplier: float, lines: list<array{label: string, count: float, rate: float, ranks: list<string>}>},
     *   dues: list<array{character_name: string, player_name: ?string, amount_sp: float}>,
     *   sheet_totals: array{balance: ?float, quest_net: ?float, income: ?float, expense: ?float, heroes: ?float, daily_upkeep: ?float},
     *   warnings: list<string>
     * }
     */
    public function parse(string $csv): array
    {
        $rows = $this->rows($csv);
        $warnings = [];

        $entries = [];
        $position = 0;

        // Row 3: balances carried over from before the first month. Its quest columns are totals, not openings.
        $opening = $rows[2] ?? [];
        foreach ([
            [5, 6, GuildTreasuryEntry::KIND_GUILD_INCOME],
            [8, 9, GuildTreasuryEntry::KIND_GUILD_EXPENSE],
            [12, 11, GuildTreasuryEntry::KIND_HERO_CASHOUT],
        ] as [$amountCol, $labelCol, $kind]) {
            $amount = $this->number($opening[$amountCol] ?? '');
            if ($amount !== null && $amount != 0.0) {
                $entries[] = [
                    'period' => GuildTreasuryEntry::OPENING_PERIOD,
                    'entry_date' => null,
                    'kind' => $kind,
                    'amount_sp' => $amount,
                    'expense_sp' => 0.0,
                    'description' => $this->text($opening[$labelCol] ?? '') ?? 'Devir',
                    'is_paid' => true,
                    'source_ref' => $this->ref(3, $kind),
                    'position' => $position++,
                ];
            }
        }

        $periods = $this->periods($rows, $warnings);
        $firstPaidMark = $this->firstPeriodWithPaidMarks($rows, $periods);

        $period = null;
        foreach ($rows as $index => $row) {
            if (isset($periods[$index])) {
                $period = $periods[$index];
                continue;
            }
            if ($period === null) {
                continue;
            }

            $line = $index + 1;
            [$year, $month] = array_map('intval', explode('-', $period));
            $date = $this->date($row[0] ?? '', $year, $month);

            $questName = $this->text($row[1] ?? '');
            $questIncome = $this->number($row[2] ?? '') ?? 0.0;
            $questExpense = $this->number($row[3] ?? '') ?? 0.0;
            if ($questName !== null || $questIncome != 0.0 || $questExpense != 0.0) {
                $entries[] = $this->entry($period, $date, GuildTreasuryEntry::KIND_QUEST, $questIncome, $questName, $line, $position++, expense: $questExpense);
            }

            $income = $this->number($row[5] ?? '');
            if ($income !== null) {
                $entries[] = $this->entry($period, $date, GuildTreasuryEntry::KIND_GUILD_INCOME, $income, $this->text($row[6] ?? ''), $line, $position++);
            }

            $expense = $this->number($row[8] ?? '');
            if ($expense !== null) {
                $entries[] = $this->entry($period, $date, GuildTreasuryEntry::KIND_GUILD_EXPENSE, $expense, $this->text($row[9] ?? ''), $line, $position++);
            }

            $cashout = $this->number($row[12] ?? '');
            if ($cashout !== null) {
                // The ✓ column was introduced later; everything before it counts as paid.
                $marked = in_array(trim($row[13] ?? ''), self::PAID_MARKS, true);
                $paid = $marked || $firstPaidMark === null || $period < $firstPaidMark;
                $entries[] = $this->entry($period, $date, GuildTreasuryEntry::KIND_HERO_CASHOUT, $cashout, $this->text($row[11] ?? ''), $line, $position++, paid: $paid);
            } elseif ($this->text($row[11] ?? '') !== null) {
                $warnings[] = "Satır {$line}: \"{$row[11]}\" cashout'unun tutarı yok, atlandı.";
            }
        }

        return [
            'entries' => $entries,
            'upkeep' => $this->upkeep($rows),
            'dues' => $this->dues($rows),
            'sheet_totals' => [
                'balance' => $this->number($rows[0][1] ?? ''),
                'quest_net' => $this->number($rows[0][3] ?? ''),
                'income' => $this->number($rows[0][5] ?? ''),
                'expense' => $this->number($rows[0][8] ?? ''),
                'heroes' => $this->number($rows[0][12] ?? ''),
                'daily_upkeep' => $this->number($rows[2][17] ?? ''),
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * Header row index => "YYYY-MM".
     *
     * @param  list<list<string>>  $rows
     * @param  list<string>  $warnings
     * @return array<int, string>
     */
    private function periods(array $rows, array &$warnings): array
    {
        $headers = [];
        foreach ($rows as $index => $row) {
            if ($index < 3) {
                continue;
            }
            $month = self::MONTHS[$this->upper($row[5] ?? '')] ?? null;
            if ($month === null) {
                continue;
            }
            $label = trim(($row[0] ?? '') !== '' ? $row[0] : ($row[1] ?? ''));
            $year = preg_match('/(\d{4})/', $label, $m) ? (int) $m[1] : null;
            $headers[$index] = ['month' => $month, 'year' => $year, 'label' => $label];
        }

        $indexes = array_keys($headers);

        // Months before the first dated header: count back from it.
        $firstDated = null;
        foreach ($indexes as $position => $index) {
            if ($headers[$index]['year'] !== null) {
                $firstDated = $position;
                break;
            }
        }
        if ($firstDated !== null) {
            $year = $headers[$indexes[$firstDated]]['year'];
            $nextMonth = $headers[$indexes[$firstDated]]['month'];
            for ($p = $firstDated - 1; $p >= 0; $p--) {
                $header = &$headers[$indexes[$p]];
                if ($header['month'] >= $nextMonth) {
                    $year--;
                }
                $header['year'] = $year;
                $nextMonth = $header['month'];
                unset($header);
            }
        }

        $periods = [];
        $previous = null;
        foreach ($indexes as $index) {
            $header = $headers[$index];
            $year = $header['year'];
            $month = $header['month'];
            if ($year === null && $previous !== null) {
                [$py, $pm] = $previous;
                $year = $month > $pm ? $py : $py + 1;
            }
            $year ??= (int) date('Y');

            // The same month written twice in a row (e.g. "KASIM 2026" twice) is the next month.
            if ($previous !== null && [$year, $month] <= $previous) {
                [$py, $pm] = $previous;
                $fixed = $pm === 12 ? [$py + 1, 1] : [$py, $pm + 1];
                $warnings[] = sprintf(
                    'Satır %d: "%s" başlığı önceki ayla aynı ya da ondan önce; %04d-%02d olarak alındı.',
                    $index + 1,
                    $header['label'] ?: $rows[$index][5],
                    $fixed[0],
                    $fixed[1]
                );
                [$year, $month] = $fixed;
            }

            $periods[$index] = sprintf('%04d-%02d', $year, $month);
            $previous = [$year, $month];
        }

        return $periods;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<int, string>  $periods
     */
    private function firstPeriodWithPaidMarks(array $rows, array $periods): ?string
    {
        $period = null;
        foreach ($rows as $index => $row) {
            if (isset($periods[$index])) {
                $period = $periods[$index];
                continue;
            }
            if ($period !== null && in_array(trim($row[13] ?? ''), self::PAID_MARKS, true)) {
                return $period;
            }
        }

        return null;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array{starts_on: string, multiplier: float, lines: list<array{label: string, count: float, rate: float, ranks: list<string>}>}
     */
    private function upkeep(array $rows): array
    {
        $lines = [];
        for ($i = 3; $i < count($rows); $i++) {
            $label = $this->text($rows[$i][14] ?? '');
            if ($label === null || $this->upper($label) === 'TOTAL') {
                break;
            }
            $lines[] = [
                'label' => $label,
                'count' => $this->number($rows[$i][15] ?? '') ?? 0.0,
                'rate' => $this->number($rows[$i][16] ?? '') ?? 0.0,
                'ranks' => self::AUTO_COUNT_RANKS[$this->upper($label)] ?? [],
            ];
        }

        return [
            'starts_on' => self::UPKEEP_START,
            'multiplier' => self::UPKEEP_MULTIPLIER,
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<array{character_name: string, player_name: ?string, amount_sp: float}>
     */
    private function dues(array $rows): array
    {
        $dues = [];
        for ($i = 3; $i < count($rows); $i++) {
            $character = $this->text($rows[$i][19] ?? '');
            if ($character === null) {
                continue;
            }
            $dues[] = [
                'character_name' => $character,
                'player_name' => $this->text($rows[$i][20] ?? ''),
                'amount_sp' => $this->number($rows[$i][21] ?? '') ?? 0.0,
            ];
        }

        return $dues;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(
        string $period,
        ?string $date,
        string $kind,
        float $amount,
        ?string $description,
        int $line,
        int $position,
        float $expense = 0.0,
        bool $paid = true,
    ): array {
        return [
            'period' => $period,
            'entry_date' => $date,
            'kind' => $kind,
            'amount_sp' => $amount,
            'expense_sp' => $expense,
            'description' => $description,
            'is_paid' => $paid,
            'source_ref' => $this->ref($line, $kind),
            'position' => $position,
        ];
    }

    /** Sheet row and column group the entry came from, shown in the import report. */
    private function ref(int $line, string $kind): string
    {
        return "sheet:{$line}:{$kind}";
    }

    private function date(string $value, int $year, int $month): ?string
    {
        if (! preg_match('/^\s*(\d{1,2})\s*[\/.]\s*(\d{1,2})\s*$/', $value, $m)) {
            return null;
        }
        $day = (int) $m[1];
        $dateMonth = (int) $m[2];
        // A December header can contain early-January lines and vice versa.
        $dateYear = $year;
        if ($month === 12 && $dateMonth === 1) {
            $dateYear++;
        } elseif ($month === 1 && $dateMonth === 12) {
            $dateYear--;
        }

        return checkdate($dateMonth, $day, $dateYear) ? sprintf('%04d-%02d-%02d', $dateYear, $dateMonth, $day) : null;
    }

    /** "22,796,474.00" => 22796474.0; text or empty => null. */
    private function number(string $value): ?float
    {
        $value = str_replace([',', ' ', "\u{00A0}"], '', trim($value));
        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private function text(string $value): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : $value;
    }

    private function upper(string $value): string
    {
        return mb_strtoupper(trim($value), 'UTF-8');
    }

    /**
     * @return list<list<string>>
     */
    private function rows(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = array_map(fn ($cell) => (string) $cell, $row);
        }
        fclose($handle);

        return $rows;
    }
}
