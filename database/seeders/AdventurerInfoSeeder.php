<?php

namespace Database\Seeders;

use App\Models\GuildBailiff;
use App\Models\GuildSetting;
use Carbon\Carbon;
use Database\Seeders\Concerns\ReadsSheetData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fills the guild level, the Bailiff council and the vault from "Maceracı İnfo" and "Envanter".
 * Each part is filled only while it is empty; existing values are never changed.
 */
class AdventurerInfoSeeder extends Seeder
{
    use ReadsSheetData;

    private const COUNCIL_ROLES = [
        'Kahraman Kaynakları', 'Envanter', 'Lonca Temsilcisi', 'Questmaster', 'Arşivci', 'Disiplin', 'Oathkeeper',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $rows = $this->sheet('Maceracı İnfo') ?? [];
            $this->fillGuildLevel($rows);
            $this->fillCouncil($rows);
            $this->fillEmptyVault();
        });
    }

    private function fillGuildLevel(array $rows): void
    {
        $values = [];
        foreach ($rows as $row) {
            $values[$this->text($row['Bailiff Adı'] ?? '')] = $row['Görevler'] ?? null;
        }
        $level = $values['Lonca Seviye:'] ?? null;
        $next = $values['Sonraki Seviye:'] ?? null;
        if (! is_numeric($level) || ! is_numeric($next)) {
            return;
        }
        foreach (['guild_level' => (int) $level, 'next_level_points' => (int) round((float) $next)] as $key => $value) {
            GuildSetting::firstOrCreate(['key' => $key], ['value' => (string) $value]);
        }
    }

    private function fillCouncil(array $rows): void
    {
        if (GuildBailiff::exists()) {
            return;
        }
        $order = 0;
        foreach ($rows as $row) {
            $name = $this->text($row['Bailiff Adı'] ?? '');
            $role = $this->text($row['Görevler'] ?? '');
            // The same columns continue below with the guild level and the rank pool table.
            if ($name === '' || ! in_array($role, self::COUNCIL_ROLES, true)) {
                continue;
            }
            $date = $this->text($row['Görev Başlangıcı'] ?? '');
            GuildBailiff::create([
                'character_name' => $name,
                'role' => $role,
                'assigned_date' => preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? Carbon::parse($date)->format('d/m/Y') : ($date ?: null),
                'status' => GuildBailiff::STATUS_ACTIVE,
                'order_index' => ++$order,
            ]);
        }
    }
}
