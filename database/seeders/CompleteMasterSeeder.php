<?php

namespace Database\Seeders;

use App\Models\Character;
use App\Models\CharacterFeat;
use App\Models\CharacterInfo;
use App\Models\CharacterProfile;
use App\Models\FinancialLedger;
use App\Models\GuildPermanentAsset;
use App\Models\GuildSetting;
use App\Models\GuildVault;
use App\Models\GuildVaultItem;
use App\Models\Quest;
use App\ValiantShade\Services\ExcelXpCalculator;
use App\ValiantShade\Services\SeedPlaceholderCleanupService;
use Database\Seeders\Concerns\ReadsSheetData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills the vault, assets, allowances, feats, quest list and reference sheets from the workbook exports.
 *
 * Only empty places are filled: existing records are never changed or deleted, and the export files are kept.
 * Characters that are not registered are skipped; run PlayerTrackerSeeder first to add them.
 */
class CompleteMasterSeeder extends Seeder
{
    use ReadsSheetData;

    private const SCROLL_PRICES = [
        '5 Gold' => 50, '10 Gold' => 100, '40 Gold' => 400, '90 Gold' => 900, '160 Gold' => 1600,
        '250 Gold' => 2500, '360 Gold' => 3600, '490 Gold' => 4900, '640 Gold' => 6400, '810 Gold' => 8100,
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $characters = Character::orderBy('id')->get()->groupBy(fn (Character $row) => ExcelXpCalculator::nameKey($row->name));

            GuildVault::firstOrCreate(['id' => 1], [
                'name' => 'Valiant Shade Lonca Kasası',
                'balance_sp' => 30000.00,
                'notes' => 'Parti ve loncanın fiziki nakit kasası.',
            ]);
            $this->fillEmptyVault();
            $this->fillShadowItems();
            $this->fillAssets();
            $this->fillScrolls();
            $this->fillAllowances($characters);
            $this->fillFeats($characters);
            $this->fillQuestList();
            $this->fillNarratives();
            $this->fillReferenceSheets();
        });

        // Do not leave placeholders of earlier seeders behind.
        app(SeedPlaceholderCleanupService::class)->clean(true);
    }

    private function fillShadowItems(): void
    {
        if (GuildVaultItem::where('item_type', 'Shadow')->exists()) {
            return;
        }
        foreach ($this->section($this->sheet('Envanter'), 'Shadow Envanter') as $row) {
            if ($this->text($row['Eşya'] ?? '') !== '') {
                GuildVaultItem::create([
                    'item_name' => $this->text($row['Eşya']),
                    'item_type' => 'Shadow',
                    'quality' => $this->text($row['Büyüklük'] ?? '') ?: null,
                    'quantity' => max(1, (int) ($row['Adet'] ?? 1)),
                    'is_in_vault' => true,
                ]);
            }
        }
    }

    private function fillAssets(): void
    {
        if (GuildPermanentAsset::exists()) {
            return;
        }
        foreach ($this->section($this->sheet('Envanter'), 'Kalıcı Envanter') as $row) {
            $name = $this->text($row['Eşya'] ?? '');
            if ($name === '') {
                continue;
            }
            $quantity = max(1, (int) ($row['Adet'] ?? 1));
            $unitPrice = (float) ($row['Birim Fiyatı'] ?? 0);
            $total = (float) ($row['Tutarı'] ?? $quantity * $unitPrice);
            $value = (float) ($row['Ederi'] ?? 0);
            GuildPermanentAsset::create([
                'asset_name' => $name,
                'quantity' => $quantity,
                'unit_price_sp' => $unitPrice,
                'total_price_sp' => $total,
                'asset_category' => $this->assetCategory($name),
                'notes_and_lore' => "Adet: {$quantity}, Birim: {$unitPrice} SP, Tutar: {$total} SP, Ederi: {$value} SP",
            ]);
        }
    }

    private function assetCategory(string $name): string
    {
        $words = [
            'MOUNT' => ['horse', 'dog', 'dizgin', 'pony'],
            'VEHICLE' => ['araba', 'cart', 'wagon', 'gemi', 'tekne'],
            'PROPERTY' => ['dükkan', 'altar', 'tarla', 'oda'],
            'DEED_CONTRACT' => ['sözleşme', 'kontrat'],
        ];
        foreach ($words as $category => $needles) {
            foreach ($needles as $needle) {
                if (preg_match('/(?<!\p{L})'.$needle.'/ui', $name) === 1) {
                    return $category;
                }
            }
        }

        return 'RELIC';
    }

    private function fillScrolls(): void
    {
        if (GuildVaultItem::where('item_type', 'Scroll')->exists()) {
            return;
        }
        $added = [];
        foreach ($this->sheet('Lonca Spellbook') ?? [] as $row) {
            foreach (self::SCROLL_PRICES as $column => $price) {
                $spell = $this->text($row[$column] ?? '');
                if ($spell === '' || str_starts_with($spell, 'Level') || isset($added[$spell])) {
                    continue;
                }
                $added[$spell] = true;
                GuildVaultItem::create([
                    'item_name' => "Scroll: {$spell}",
                    'item_type' => 'Scroll',
                    'quality' => $column,
                    'quantity' => 1,
                    'unit_price_sp' => $price,
                    'total_price_sp' => $price,
                    'market_value_sp' => round($price * 0.55, 2),
                    'purchase_cost_sp' => $price,
                    'is_in_vault' => true,
                ]);
            }
        }
    }

    /** Opening balance of characters whose allowance was never used. */
    private function fillAllowances(Collection $characters): void
    {
        foreach ($this->section($this->sheet('Envanter'), 'Ödenekler') as $row) {
            $character = $this->find($characters, $row['Karakter'] ?? '');
            $allowance = (float) ($row['Ödenek (SP)'] ?? 0);
            if (! $character || $allowance <= 0 || FinancialLedger::where('character_id', $character->id)->exists()
                || ! in_array((float) $character->allowance_sp, [0.0, $allowance], true)) {
                continue;
            }
            $character->allowance_sp = $allowance;
            $character->saveQuietly();
            FinancialLedger::create([
                'character_id' => $character->id,
                'description' => 'Envanter Master Sheet Başlangıç Ödenek Bakiyesi',
                'amount_sp' => $allowance,
                'balance_after_sp' => $allowance,
                'transaction_type' => 'DEPOSIT',
            ]);
        }
    }

    /** Only characters without any sheet or feats; a build edited on the site is never mixed with the workbook. */
    private function fillFeats(Collection $characters): void
    {
        $unregistered = 0;
        foreach ($this->sheet('Feats List') ?? [] as $row) {
            $name = $this->text($row['Character Name'] ?? '');
            if ($name === '' || $name === 'Character Name') {
                continue;
            }
            $character = $this->find($characters, $name);
            if (! $character) {
                $unregistered++;

                continue;
            }
            if (CharacterFeat::where('character_name', $character->name)->exists()
                || CharacterInfo::where('character_id', $character->id)->exists()
                || CharacterProfile::withTrashed()->where(fn ($query) => $query->where('character_id', (string) $character->id)
                    ->orWhere('character_name', $character->name))->exists()) {
                continue;
            }
            $feats = [];
            $gear = [];
            foreach ($row as $column => $value) {
                $value = $this->text($value);
                if ($value === '' || $value === '-' || is_numeric($value)) {
                    continue;
                }
                if (str_contains($column, 'Isonburg')) {
                    $gear[] = ['slot' => 'Kingdom Reward', 'item' => $value, 'tier' => $column];
                } elseif (str_contains($column, 'Level') || str_contains($column, 'Feat')) {
                    $feats[] = $value;
                    CharacterFeat::firstOrCreate([
                        'character_name' => $character->name,
                        'feat_name' => $value,
                        'level' => preg_match('/\d+/', $column, $match) ? (int) $match[0] : 1,
                    ], [
                        'slot_type' => str_contains(mb_strtolower($column), 'bonus') ? 'class_bonus' : 'standard',
                        'notes' => "Seviye Edinimi: {$column}",
                    ]);
                }
            }
            CharacterProfile::create([
                'character_id' => $character->id,
                'character_name' => $character->name,
                'user_id' => $character->user_id,
                'level' => $character->current_level,
                'character_type' => $character->character_type,
            ]);
            $info = new CharacterInfo(['character_id' => $character->id]);
            $info->class_and_level = $this->text($row['Class (Archetype)'] ?? '') ?: null;
            $info->feats_and_traits = array_values(array_unique($feats));
            $info->equipped_gear = $gear;
            $info->save();
        }
        if ($unregistered > 0) {
            $this->command?->warn("{$unregistered} characters of the Feats List are not registered and were skipped.");
        }
    }

    private function fillQuestList(): void
    {
        $columns = [
            ['Main Quests', 'Uygunluk', true, 1000, 'PENDING', 'Görev Panosu Uygunluk: ', 'Kıdemli/Uzman'],
            ['Side Quests', 'Uygunluk_2', false, 750, 'PENDING', 'Görev Panosu Uygunluk: ', 'Aday/Üye'],
            ['Sürekli Görev', 'Uygunluk_3', false, 750, 'PENDING', 'Sürekli Görev Uygunluk: ', 'Kıdemli/Uzman'],
            ['Yürürlük Dışı Görev', 'Uygunluk_4', false, 750, 'DRAFT', 'Arşivlenmiş Görev Uygunluk: ', 'Kıdemli/Uzman'],
        ];
        $known = Quest::withTrashed()->pluck('title')->map(ExcelXpCalculator::nameKey(...))->flip();
        foreach ($this->sheet('Görev Listesi') ?? [] as $row) {
            foreach ($columns as [$column, $rankColumn, $main, $xp, $status, $label, $default]) {
                $title = $this->text($row[$column] ?? '');
                $key = ExcelXpCalculator::nameKey($title);
                if ($title === '' || $title === $column || $known->has($key)) {
                    continue;
                }
                $known->put($key, true);
                Quest::create([
                    'title' => $title,
                    'is_main_quest' => $main,
                    'level' => 1,
                    'base_xp' => $xp,
                    'status' => $status,
                    'report_summary' => $label.($this->text($row[$rankColumn] ?? '') ?: $default),
                ]);
            }
        }
    }

    /** Report texts are added only to the one quest with the same title and date that has no text yet. */
    private function fillNarratives(): void
    {
        $quests = Quest::whereNotNull('quest_date')->get()
            ->groupBy(fn (Quest $quest) => ExcelXpCalculator::nameKey($quest->title).'|'.$quest->quest_date->format('Y-m-d'));
        foreach ($this->sheet('Rapor Alıcı Tab') ?? [] as $row) {
            $text = $this->text($row['Rapor Metni'] ?? '');
            $key = ExcelXpCalculator::nameKey($this->text($row['column_B'] ?? $row['Görev Adı'] ?? ''))
                .'|'.substr($this->text($row['Tarih'] ?? ''), 0, 10);
            $matches = $quests->get($key, collect());
            $quest = $matches->first();
            if ($text === '' || $matches->count() !== 1
                || ! in_array($this->text($quest->full_report), ['', "{$quest->title} görevi için kaynak rapor verileri içe aktarıldı."], true)) {
                continue;
            }
            $quest->full_report = $text;
            $quest->save();
        }
    }

    private function fillReferenceSheets(): void
    {
        $activity = array_filter([
            'last_game_tracking' => $this->sheet('Son Oyun Track'),
            'inactivity_finder' => $this->sheet('InaktifFinder'),
            'game_counter' => $this->sheet('OyunSayacı'),
        ]);
        $sheets = array_filter([
            'guild_suggestions_and_complaints' => $this->sheet('Öneri Şikayet'),
            'gm_tools_config' => $this->sheet('GM Araçları'),
            'guild_activity_and_session_tracking' => $activity,
        ]);
        foreach ($sheets as $key => $value) {
            GuildSetting::firstOrCreate(['key' => $key], ['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        }
    }

    private function find(Collection $characters, mixed $name): ?Character
    {
        $matches = $characters->get(ExcelXpCalculator::nameKey($this->text($name)), collect());

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
