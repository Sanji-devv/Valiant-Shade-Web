<?php

namespace Database\Seeders;

use App\Models\Character;
use App\Models\CharacterGraveyard;
use App\Models\PlayerXp;
use App\Models\User;
use App\Models\UserXp;
use App\ValiantShade\Services\CharacterAssignmentService;
use App\ValiantShade\Services\ExcelXpCalculator;
use App\ValiantShade\Services\ExpertPoolService;
use App\ValiantShade\Services\NewCharacterService;
use App\ValiantShade\Services\PlayerXpImportService;
use App\ValiantShade\Services\SeedPlaceholderCleanupService;
use Database\Seeders\Concerns\ReadsSheetData;
use Illuminate\Database\Seeder;

/**
 * Adds the characters of "Player XP Tracker" that are not registered yet, with the XP, rank and level of the
 * sheet. A character or player that already exists is never changed. New player accounts cannot sign in until
 * an administrator sets an e-mail and password.
 */
class PlayerTrackerSeeder extends Seeder
{
    use ReadsSheetData;

    public function run(): void
    {
        $sheet = $this->sheet('Player XP Tracker');
        if ($sheet === null) {
            return;
        }
        $active = $this->section($sheet, 'Aktif');
        $fallen = $this->section($sheet, 'KIA_MIA');
        $allowances = $this->allowances();

        app(ExpertPoolService::class)->transaction(function () use ($active, $fallen, $allowances): void {
            $key = ExcelXpCalculator::nameKey(...);
            $known = PlayerXp::withTrashed()->pluck('character_name')
                ->concat(Character::withTrashed()->pluck('name'))->map($key)->flip();
            // The balance of these players is managed on their account, so the sheet may not add to it.
            $managed = UserXp::whereNotNull('bailiff_xp')->with('user')->get()
                ->map(fn (UserXp $row) => $key($row->user?->display_name))->filter()->flip();
            $skipped = [];
            $isNew = function (array $row) use ($known, $managed, $key, &$skipped): bool {
                $name = $key($row['İsim'] ?? '');
                if ($name === '' || $known->has($name)) {
                    return false;
                }
                if ($managed->has($key($row['Oyuncu'] ?? ''))) {
                    $skipped[] = $row['İsim'];

                    return false;
                }

                return true;
            };
            $active = array_values(array_filter($active, $isNew));
            $fallen = array_values(array_filter($fallen, $isNew));
            if ($skipped !== []) {
                $this->command?->warn('Skipped, add these on the site: '.implode(', ', $skipped));
            }
            if ($active !== [] || $fallen !== []) {
                $this->addPlayers(array_merge($active, $fallen));
                $this->addCharacters($active, $fallen, $allowances);
            }
            $this->command?->info(count($active).' active and '.count($fallen).' fallen characters added.');
        });

        // Do not leave placeholders of earlier seeders behind.
        app(SeedPlaceholderCleanupService::class)->clean(true);
    }

    private function addPlayers(array $rows): void
    {
        $key = ExcelXpCalculator::nameKey(...);
        $known = User::withTrashed()->get()->map(fn (User $user) => $key($user->display_name ?: $user->name))->flip();
        foreach ($rows as $row) {
            $name = $this->text($row['Oyuncu'] ?? '');
            // Without a player the character stays unclaimed, as in the report form.
            if (in_array($name, ['', '-', '?'], true) || $known->has($key($name))) {
                continue;
            }
            app(NewCharacterService::class)->createPlayer($name);
            $known->put($key($name), true);
        }
    }

    private function addCharacters(array $active, array $fallen, array $allowances): void
    {
        $lastId = (int) PlayerXp::withTrashed()->max('id');
        $path = tempnam(sys_get_temp_dir(), 'tracker-');
        try {
            file_put_contents($path, json_encode(['Aktif' => $active, 'KIA_MIA' => $fallen], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            app(PlayerXpImportService::class)->import($path);
        } finally {
            @unlink($path);
        }

        $added = PlayerXp::where('id', '>', $lastId)->orderBy('id')->get();
        $names = $added->countBy(fn (PlayerXp $row) => ExcelXpCalculator::nameKey($row->character_name));
        foreach ($added as $tracker) {
            $key = ExcelXpCalculator::nameKey($tracker->character_name);
            $allowance = $allowances[$key] ?? 0;
            if ($allowance > 0) {
                $tracker->update(['allowance_sp' => $allowance]);
            }
            if (! $tracker->user_id) {
                continue;
            }
            if ($names[$key] > 1) {
                $this->command?->warn("{$tracker->character_name} is in the sheet more than once; only its XP records were added.");

                continue;
            }
            app(CharacterAssignmentService::class)->assign($tracker->id, null);
            $character = Character::where('name', $tracker->character_name)->where('user_id', $tracker->user_id)->firstOrFail();
            if ($allowance > 0) {
                $character->allowance_sp = $allowance;
                $character->saveQuietly();
            }
            if (in_array($tracker->status, [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA], true)) {
                CharacterGraveyard::create([
                    'user_id' => $tracker->user_id,
                    'character_id' => $character->id,
                    'cause' => strtoupper($tracker->status),
                    'quest_count_at_death' => $tracker->sessions_count,
                    'quest_xp_at_death' => $tracker->mission_xp,
                    'report_xp_at_death' => $tracker->report_xp,
                    'transferred_xp' => $tracker->total_xp,
                    'recorded_at' => now(),
                ]);
            }
        }
    }

    /** @return array<string, float> name key => allowance in SP */
    private function allowances(): array
    {
        $allowances = [];
        foreach ($this->section($this->sheet('Envanter'), 'Ödenekler') as $row) {
            if (is_numeric($row['Ödenek (SP)'] ?? null)) {
                $allowances[ExcelXpCalculator::nameKey($row['Karakter'] ?? '')] = (float) $row['Ödenek (SP)'];
            }
        }

        return $allowances;
    }
}
