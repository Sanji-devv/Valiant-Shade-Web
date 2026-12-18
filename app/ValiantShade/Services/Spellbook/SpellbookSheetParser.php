<?php

namespace App\ValiantShade\Services\Spellbook;

/**
 * Reads the CSV export of the "Lonca Spellbook" sheet: row 1 holds the copy cost of each level,
 * row 2 "Level 0" … "Level 9", and below them one spell per cell, every other column.
 */
class SpellbookSheetParser
{
    /**
     * @return array{spells: list<array{name: string, level: int}>, costs: array<int, int>}
     */
    public function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = array_map(fn ($cell) => trim((string) $cell), $row);
        }
        fclose($handle);

        $levels = [];
        $costs = [];
        foreach ($rows[1] ?? [] as $column => $cell) {
            if (preg_match('/^level\s*(\d)$/i', $cell, $m)) {
                $level = (int) $m[1];
                $levels[$column] = $level;
                if (preg_match('/([\d.,]+)/', $rows[0][$column] ?? '', $cost)) {
                    $costs[$level] = (int) str_replace([',', '.'], '', $cost[1]);
                }
            }
        }

        $spells = [];
        $seen = [];
        foreach (array_slice($rows, 2) as $row) {
            foreach ($levels as $column => $level) {
                $name = preg_replace('/\s+/u', ' ', $row[$column] ?? '') ?? '';
                if ($name === '') {
                    continue;
                }
                $key = $level.'|'.mb_strtolower($name, 'UTF-8');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $spells[] = ['name' => $name, 'level' => $level];
            }
        }

        return ['spells' => $spells, 'costs' => $costs];
    }
}
