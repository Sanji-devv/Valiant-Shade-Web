<?php

namespace Database\Seeders\Concerns;

use App\Models\GuildVaultItem;
use RuntimeException;

/** Reads the JSON exports of the guild workbook. */
trait ReadsSheetData
{
    protected function sheet(string $name): ?array
    {
        $directories = config('seeding.sheet_directory') ? [config('seeding.sheet_directory')] : [
            database_path('data/jsons'),
            database_path('data/excel_jsons'),
            'C:/Users/erdem/Desktop/PROJECTS/Utility/JSONS',
            'C:/Users/erdem/Desktop/PROJECTS/Utility/EXCEL_JSONS',
        ];
        foreach ($directories as $directory) {
            $path = "{$directory}/{$name}.json";
            if (! is_file($path)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($path), true);
            if (! is_array($data)) {
                throw new RuntimeException("{$path} is not valid JSON.");
            }

            return $data;
        }
        $this->command?->warn("{$name}.json was not found; that part is skipped.");

        return null;
    }

    /** A named section of a sheet that is exported as an object of lists. */
    protected function section(?array $sheet, string $name): array
    {
        if ($sheet === null) {
            return [];
        }
        if (! isset($sheet[$name]) || ! is_array($sheet[$name])) {
            throw new RuntimeException("The export has no \"{$name}\" section. Export the workbook again.");
        }

        return $sheet[$name];
    }

    protected function text(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    /** The live vault is authoritative: its items are added only while the vault has none. */
    protected function fillEmptyVault(): void
    {
        if (GuildVaultItem::whereNotIn('item_type', ['Shadow', 'Scroll'])->exists()) {
            return;
        }
        foreach ($this->section($this->sheet('Envanter'), 'Envanter') as $row) {
            if ($this->text($row['Eşya'] ?? '') === '') {
                continue;
            }
            $quantity = max(1, (int) ($row['Adet'] ?? 1));
            $unitPrice = (float) ($row['Birim Fiyatı'] ?? 0);
            $total = (float) ($row['Tutarı'] ?? $quantity * $unitPrice);
            GuildVaultItem::create([
                'item_name' => $this->text($row['Eşya']),
                'quality' => $this->text($row['Quality'] ?? '') ?: null,
                'item_type' => $this->text($row['Tip'] ?? '') ?: 'Misc',
                'quantity' => $quantity,
                'unit_price_sp' => $unitPrice,
                'total_price_sp' => $total,
                'market_value_sp' => (float) ($row['Ederi'] ?? round($total * 0.55, 2)),
                'purchase_cost_sp' => (float) ($row['Alım'] ?? 0),
                'is_in_vault' => true,
            ]);
        }
    }
}
