<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterProfile;
use App\Models\CharacterXp;
use App\Models\GuildSetting;
use App\Models\PlayerXp;
use App\Models\Rank;
use App\Models\User;
use App\Services\CharacterXpService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HistoricalCharacterReconciliationService
{
    private const MARKER = 'historical_character_reconciliation_sha256';

    public function reconcile(string $path, bool $apply = false): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('XP snapshot could not be read.');
        }

        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new RuntimeException('XP snapshot could not be hashed.');
        }
        foreach (['characters', 'player_xps'] as $table) {
            if (! Schema::hasColumn($table, 'xp_rounding_adjustment')) {
                throw new RuntimeException('The XP rounding adjustment migration is required.');
            }
        }

        DB::beginTransaction();
        try {
            $this->lockExpertPool();
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(?)', [60412181]);
                DB::statement("SET LOCAL lock_timeout = '10s'");
                DB::statement('LOCK TABLE characters, player_xps, quest_report_xp_entries, quest_report_xp_distributions, quest_participants, guild_settings IN SHARE ROW EXCLUSIVE MODE');
            }
            $previous = GuildSetting::get(self::MARKER);
            if ($previous === $hash) {
                $saved = GuildSetting::get(self::MARKER.'_result');
                $result = $saved ? json_decode($saved, true, 512, JSON_THROW_ON_ERROR) : [];
                DB::rollBack();

                return $result + ['already_applied' => true];
            }
            if ($previous || PlayerXp::query()->exists()) {
                throw new RuntimeException('Existing active XP records require manual reconciliation; no records were changed.');
            }
            if (DB::table('quest_report_xp_distributions')->exists()
                || DB::table('quest_report_xp_entries')->where('state', '<>', 'historical')->exists()) {
                throw new RuntimeException('Distributed report XP requires manual reconciliation; no records were changed.');
            }
            $result = $this->reconcileLocked($path);
            if (hash_file('sha256', $path) !== $hash) {
                throw new RuntimeException('The XP snapshot changed during reconciliation; no records were changed.');
            }
            GuildSetting::set(self::MARKER, $hash);
            GuildSetting::set(self::MARKER.'_result', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if ($apply) {
                $this->recalculateExpertPool();
                DB::commit();
            } else {
                DB::rollBack();
            }

            return $result + ['already_applied' => false, 'applied' => $apply];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function reconcileLegacyUnknowns(bool $apply = false): array
    {
        DB::beginTransaction();
        try {
            $this->lockExpertPool();
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(?)', [60412181]);
                DB::statement("SET LOCAL lock_timeout = '10s'");
                DB::statement('LOCK TABLE users, characters, character_profiles, player_xps, quest_report_xp_entries, quest_report_xp_distributions, quest_participants, guild_settings IN SHARE ROW EXCLUSIVE MODE');
            }
            if (! GuildSetting::get(self::MARKER)) {
                throw new RuntimeException('Run the historical reconciliation first.');
            }
            $saved = GuildSetting::get(self::MARKER.'_result');
            $result = $saved ? json_decode($saved, true, 512, JSON_THROW_ON_ERROR) : null;
            if (! is_array($result) || ! isset($result['conflicts'], $result['characters_updated'], $result['report_entries_linked']) || ! is_array($result['conflicts'])) {
                throw new RuntimeException('The historical reconciliation result is missing or invalid.');
            }
            if (DB::table('quest_report_xp_distributions')->exists()) {
                throw new RuntimeException('Distributed report XP requires manual reconciliation; no records were changed.');
            }

            $conflictKeys = array_map(fn ($name) => $this->key($name), $result['conflicts']);
            $characters = Character::with('user')->lockForUpdate()->get()->groupBy(fn (Character $character) => $this->key($character->name));
            $players = PlayerXp::query()->lockForUpdate()->get()->groupBy(fn (PlayerXp $player) => $this->key($player->character_name));
            $entries = DB::table('quest_report_xp_entries')->lockForUpdate()->get()->groupBy(fn ($entry) => $this->key($entry->participant_name));
            $rankIds = Rank::query()->pluck('id', 'name');
            $resolved = [];
            $linked = 0;
            foreach ($players as $key => $group) {
                $candidates = $characters->get($key, collect());
                if (! in_array($key, $conflictKeys, true) || $group->count() !== 1 || $candidates->count() !== 1) {
                    continue;
                }
                $player = $group->first();
                $character = $candidates->first();
                $owner = $character->user;
                if ($player->user_id !== null || $player->player_name !== 'Unknown'
                    || ! str_contains("\n".(string) $player->notes, "\nSource player: ")
                    || $owner?->username !== 'valiant_adventurer'
                    || $owner?->email !== 'adventurers@valiantshade.com'
                    || CharacterProfile::withTrashed()->where('character_id', (string) $character->id)->exists()
                    || ! $this->hasEmptyCharacterXp($character)) {
                    continue;
                }
                $reportEntries = $entries->get($key, collect());
                if ($reportEntries->contains(fn ($entry) => $entry->state !== 'historical'
                    || ($entry->character_id && (int) $entry->character_id !== (int) $character->id)
                    || ($entry->player_xp_id && (int) $entry->player_xp_id !== (int) $player->id))) {
                    continue;
                }

                $placeholder = $this->createUnknownOwner();
                $character->user_id = $placeholder->id;
                $character->setRelation('user', $placeholder);
                $character->status = match ($player->status) {
                    'kia' => 'KIA',
                    'mia' => 'MIA',
                    'inactive' => 'INACTIVE',
                    'traveler' => 'TRAVELER',
                    default => 'PENDING',
                };
                $this->copyTrackerToCharacter($player, $character, $rankIds);
                $player->user_id = $placeholder->id;
                $player->save();
                foreach ($reportEntries as $entry) {
                    DB::table('quest_report_xp_entries')->where('id', $entry->id)->update([
                        'character_id' => $character->id,
                        'player_xp_id' => $player->id,
                        'updated_at' => now(),
                    ]);
                    DB::table('quest_participants')->insertOrIgnore([
                        'quest_id' => $entry->quest_id,
                        'character_id' => $character->id,
                        'earned_quest_xp' => (int) floor((float) $entry->quest_xp),
                        'earned_report_xp' => (int) floor((float) $entry->report_xp),
                        'is_kia' => false,
                        'is_mia' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $linked++;
                }
                $resolved[] = $key;
            }
            $result['conflicts'] = array_values(array_filter($result['conflicts'], fn ($name) => ! in_array($this->key($name), $resolved, true)));
            $result['legacy_characters_reassigned'] = ($result['legacy_characters_reassigned'] ?? 0) + count($resolved);
            $result['characters_updated'] += count($resolved);
            $result['report_entries_linked'] += $linked;
            GuildSetting::set(self::MARKER.'_result', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if ($apply) {
                $this->recalculateExpertPool();
                DB::commit();
            } else {
                DB::rollBack();
            }

            return ['resolved' => count($resolved), 'entries_linked' => $linked, 'remaining_conflicts' => $result['conflicts'], 'applied' => $apply];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function reconcileCleared(string $path, bool $apply = false): array
    {
        if (! is_file($path) || ! is_readable($path) || ($hash = hash_file('sha256', $path)) === false) {
            throw new RuntimeException('XP snapshot could not be read or hashed.');
        }
        foreach (['characters', 'player_xps'] as $table) {
            if (! Schema::hasColumn($table, 'xp_rounding_adjustment')) {
                throw new RuntimeException('The XP rounding adjustment migration is required.');
            }
        }

        DB::beginTransaction();
        try {
            $this->lockExpertPool();
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(?)', [60412181]);
                DB::statement("SET LOCAL lock_timeout = '10s'");
                DB::statement('LOCK TABLE users, user_xp, characters, character_profiles, player_xps, quest_report_xp_entries, quest_report_xp_distributions, quest_participants, guild_settings IN SHARE ROW EXCLUSIVE MODE');
            }
            if (DB::table('quest_report_xp_distributions')->exists()
                || DB::table('quest_report_xp_entries')->where('state', '<>', 'historical')->exists()
                || DB::table('user_xp')->exists()
                || DB::table('character_graveyard')->exists()
                || Character::withTrashed()->whereNotNull('inheritance_predecessor_id')->exists()
                || (Schema::hasTable('character_xp') && CharacterXp::withTrashed()->exists())) {
                throw new RuntimeException('Existing distributions, balances or inheritance require manual reconciliation.');
            }
            foreach ([
                'player_xps' => ['total_xp', 'rank_xp', 'mission_xp', 'report_xp', 'bailiff_xp', 'extra_xp', 'bonus_xp'],
                'characters' => ['total_xp', 'rank_floor_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'],
            ] as $table => $fields) {
                $hasXp = DB::table($table)->whereNull('deleted_at')->where(function ($query) use ($fields): void {
                    foreach ($fields as $field) {
                        $query->orWhere($field, '<>', 0);
                    }
                })->exists();
                if ($hasXp) {
                    throw new RuntimeException('Existing XP must be reconciled before restoring a cleared snapshot.');
                }
            }
            DB::table('characters')->whereNull('deleted_at')->update(['xp_rounding_adjustment' => 0]);
            DB::table('player_xps')->whereNull('deleted_at')->update(['xp_rounding_adjustment' => 0]);
            $result = $this->reconcileLocked($path, true);
            $result['report_only_characters'] += $this->restoreExistingReportOnlyCharacters($path);
            if (hash_file('sha256', $path) !== $hash) {
                throw new RuntimeException('The XP snapshot changed during reconciliation; no records were changed.');
            }
            GuildSetting::set(self::MARKER, $hash);
            GuildSetting::set(self::MARKER.'_result', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if ($apply) {
                $this->recalculateExpertPool();
                DB::commit();
            } else {
                DB::rollBack();
            }

            return $result + ['applied' => $apply];
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    private function lockExpertPool(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(?)', [82735481]);
        }
    }

    private function recalculateExpertPool(): void
    {
        $pool = app(ExpertPoolService::class);
        if ($pool->enabled()) {
            $pool->recalculate(app(QuestReportService::class)->getAllReportsData());
        }
    }

    private function restoreExistingReportOnlyCharacters(string $path): int
    {
        $source = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($source) || ! isset($source['Aktif'], $source['KIA_MIA'])) {
            return 0;
        }
        $names = [];
        foreach (array_merge($source['Aktif'], $source['KIA_MIA']) as $row) {
            if (is_array($row) && isset($row['İsim'])) {
                $names[$this->key((string) $row['İsim'])] = true;
            }
        }
        $rankIds = Rank::query()->pluck('id', 'name');
        $count = 0;
        foreach (PlayerXp::query()->lockForUpdate()->get() as $player) {
            if (isset($names[$this->key($player->character_name)])) {
                continue;
            }
            $characters = Character::where('name', $player->character_name)->lockForUpdate()->get();
            $entries = DB::table('quest_report_xp_entries')->where('player_xp_id', $player->id)->lockForUpdate()->get();
            if ($characters->count() !== 1 || $entries->isEmpty() || $player->status !== 'active') {
                continue;
            }
            $character = $characters->first();
            if ((int) $character->user_id !== (int) $player->user_id || ! $this->hasEmptyCharacterXp($character)
                || $entries->contains(fn ($entry) => $entry->state !== 'historical'
                    || (int) $entry->character_id !== (int) $character->id
                    || $this->key($entry->participant_name) !== $this->key($player->character_name))) {
                continue;
            }
            $quest = $entries->sum(fn ($entry) => (float) $entry->quest_xp);
            $report = $entries->sum(fn ($entry) => (float) $entry->report_xp);
            $player->mission_xp = (int) floor($quest);
            $player->report_xp = (int) floor($report);
            $player->total_xp = (int) floor($quest + $report);
            $player->xp_rounding_adjustment = $player->total_xp - $player->mission_xp - $player->report_xp;
            $player->sessions_count = $entries->count();
            $player->level = PlayerXp::calculateLevelFromXp($player->total_xp);
            $player->save();
            $this->copyTrackerToCharacter($player, $character, $rankIds);
            $count++;
        }

        return $count;
    }

    private function reconcileLocked(string $path, bool $reconcileExisting = false): array
    {
        $imported = app(PlayerXpImportService::class)->import($path);
        $characters = Character::with('user')->lockForUpdate()->get()->groupBy(fn (Character $c) => $this->key($c->name));
        $players = PlayerXp::query()->lockForUpdate()->get()->groupBy(fn (PlayerXp $p) => $this->key($p->character_name));
        $entries = DB::table('quest_report_xp_entries')->orderBy('id')->lockForUpdate()->get()
            ->groupBy(fn ($entry) => $this->key($entry->participant_name));
        $rankIds = Rank::query()->pluck('id', 'name');
        $links = [];
        $conflicts = [];
        $created = 0;
        $updated = 0;
        $linked = 0;
        $reportOnly = 0;

        foreach ($players as $key => $group) {
            foreach ($group as $player) {
                $candidates = $characters->get($key, collect());
                $ownerName = $this->key($player->player_name ?? '');
                $matches = $candidates->filter(fn (Character $c) => $ownerName !== '' && in_array($ownerName, [
                    $this->key($c->user?->name ?? ''),
                    $this->key($c->user?->display_name ?? ''),
                ], true));
                if ($reconcileExisting && $matches->isEmpty() && $player->user_id !== null) {
                    $matches = $candidates->filter(fn (Character $c) => (int) $c->user_id === (int) $player->user_id);
                }
                $character = $matches->count() === 1 ? $matches->first() : null;
                if (! $character && $candidates->isEmpty() && $group->count() === 1) {
                    $player->notes = trim(($player->notes ? $player->notes."\n" : '').'Source player: '.($player->player_name ?? 'Unknown'));
                    $character = $this->createUnknownCharacter($player);
                    $created++;
                    $characters->put($key, collect([$character]));
                } elseif (! $character) {
                    $conflicts[] = $player->character_name;
                    if ($reconcileExisting && $player->user_id !== null) {
                        continue;
                    }
                    $player->user_id = null;
                    $player->notes = trim(($player->notes ? $player->notes."\n" : '').'Source player: '.($player->player_name ?? 'Unknown'));
                    $player->player_name = 'Unknown';
                    $player->save();

                    continue;
                }

                $expectedFallen = in_array($player->status, ['kia', 'mia'], true);
                $existingFallen = in_array($character->status, ['KIA', 'MIA'], true);
                $statusConflict = ($expectedFallen !== $existingFallen)
                    || ($expectedFallen && strtoupper($player->status) !== $character->status);
                $activeProfile = $statusConflict && CharacterProfile::where('character_id', (string) $character->id)->exists();
                $profiles = CharacterProfile::where(function ($query) use ($character): void {
                    $query->where('character_id', (string) $character->id)->orWhere('character_name', $character->name);
                })->lockForUpdate()->get();
                $profileConflict = $profiles->count() > 1 || $profiles->contains(
                    fn (CharacterProfile $profile) => (int) $profile->user_id !== (int) $character->user_id
                        || (string) $profile->getRawOriginal('character_id') !== (string) $character->id
                        || $profile->character_name !== $character->name
                );
                if (($statusConflict && (! $expectedFallen || $activeProfile))
                    || $profileConflict || ! $this->hasEmptyCharacterXp($character)) {
                    $conflicts[] = $player->character_name;
                    if (! $reconcileExisting || $player->user_id === null) {
                        $player->user_id = null;
                        $player->notes = trim(($player->notes ? $player->notes."\n" : '').'Source player: '.($player->player_name ?? 'Unknown'));
                        $player->player_name = 'Unknown';
                        $player->save();
                    }

                    continue;
                }
                if ($statusConflict) {
                    $character->status = strtoupper($player->status);
                }

                $this->copyTrackerToCharacter($player, $character, $rankIds);
                $player->user_id = $character->user_id;
                if ($reconcileExisting && $this->key($character->user?->name ?? '') === 'unknown'
                    && $this->key($player->player_name ?? '') !== 'unknown'
                    && ! str_contains((string) $player->notes, 'Source player: ')) {
                    $player->notes = trim(($player->notes ? $player->notes."\n" : '').'Source player: '.$player->player_name);
                }
                $player->player_name = $character->user?->name ?? 'Unknown';
                $player->save();
                $links[$key][] = [$character, $player];
                $updated++;
            }
        }

        foreach ($entries as $key => $group) {
            $matches = $links[$key] ?? [];
            if ($players->has($key) && $players[$key]->count() > 1) {
                $conflicts[] = $group->first()->participant_name;

                continue;
            }
            if ($matches === [] && ! $players->has($key)) {
                $candidates = $characters->get($key, collect());
                if ($candidates->count() > 1 || ($candidates->count() === 1 && ! $this->hasEmptyCharacterXp($candidates->first()))) {
                    $conflicts[] = $group->first()->participant_name;

                    continue;
                }
                $mission = (int) floor($group->sum(fn ($e) => (float) $e->quest_xp));
                $report = (int) floor($group->sum(fn ($e) => (float) $e->report_xp));
                $total = (int) floor($group->sum(fn ($e) => (float) $e->quest_xp + (float) $e->report_xp));
                $player = PlayerXp::create([
                    'character_name' => $group->first()->participant_name,
                    'player_name' => 'Unknown',
                    'status' => 'active',
                    'level' => PlayerXp::calculateLevelFromXp($total),
                    'sessions_count' => $group->count(),
                    'mission_xp' => $mission,
                    'report_xp' => $report,
                    'total_xp' => $total,
                    'xp_rounding_adjustment' => $total - $mission - $report,
                ]);
                $character = $candidates->first();
                if (! $character) {
                    $character = $this->createUnknownCharacter($player);
                    $created++;
                    $characters->put($key, collect([$character]));
                }
                $this->copyTrackerToCharacter($player, $character, $rankIds);
                $player->user_id = $character->user_id;
                $player->player_name = $character->user?->name ?? 'Unknown';
                $player->save();
                $links[$key][] = [$character, $player];
                $matches = $links[$key];
                $reportOnly++;
            }
            if (count($matches) !== 1) {
                $conflicts[] = $group->first()->participant_name;

                continue;
            }
            [$character, $player] = $matches[0];
            foreach ($group as $entry) {
                if (($entry->character_id && (int) $entry->character_id !== $character->id)
                    || ($entry->player_xp_id && (int) $entry->player_xp_id !== $player->id)) {
                    $conflicts[] = $entry->participant_name;

                    continue;
                }
                DB::table('quest_report_xp_entries')->where('id', $entry->id)->update([
                    'character_id' => $character->id,
                    'player_xp_id' => $player->id,
                    'updated_at' => now(),
                ]);
                DB::table('quest_participants')->insertOrIgnore([
                    'quest_id' => $entry->quest_id,
                    'character_id' => $character->id,
                    'earned_quest_xp' => (int) floor((float) $entry->quest_xp),
                    'earned_report_xp' => (int) floor((float) $entry->report_xp),
                    'is_kia' => false,
                    'is_mia' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $linked++;
            }
        }

        return [
            'tracker_records' => $imported['imported'],
            'characters_created' => $created,
            'characters_updated' => $updated,
            'report_only_characters' => $reportOnly,
            'report_entries_linked' => $linked,
            'conflicts' => array_values(array_unique($conflicts)),
        ];
    }

    private function createUnknownCharacter(PlayerXp $player): Character
    {
        $owner = $this->createUnknownOwner();
        $character = new Character([
            'user_id' => $owner->id,
            'name' => $player->character_name,
            'character_type' => $player->rank === 'Clerk' ? 'CLERK' : 'MAIN',
            'status' => match ($player->status) {
                'kia' => 'KIA',
                'mia' => 'MIA',
                'inactive' => 'INACTIVE',
                'traveler' => 'TRAVELER',
                default => 'PENDING',
            },
        ]);
        $character->saveQuietly();
        $character->setRelation('user', $owner);

        return $character;
    }

    private function createUnknownOwner(): User
    {
        $id = (string) Str::uuid();

        return User::create([
            'username' => 'unknown_xp_'.str_replace('-', '', $id),
            'email' => 'unknown_xp_'.$id.'@example.invalid',
            'name' => 'Unknown',
            'password' => Str::random(64),
            'role' => 'PLAYER',
            'status' => 0,
        ]);
    }

    private function hasEmptyCharacterXp(Character $character): bool
    {
        foreach (['total_xp', 'rank_floor_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp', 'xp_rounding_adjustment'] as $field) {
            if ((float) $character->$field !== 0.0) {
                return false;
            }
        }
        if (Schema::hasTable('character_xp') && CharacterXp::withTrashed()->where('character_id', $character->id)
            ->where(function ($query) {
                foreach (['total_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'] as $field) {
                    $query->orWhere($field, '<>', 0);
                }
            })->exists()) {
            return false;
        }

        return true;
    }

    private function copyTrackerToCharacter(PlayerXp $player, Character $character, Collection $rankIds): void
    {
        $fallen = in_array($player->status, ['kia', 'mia'], true);
        $character->rank_floor_xp = $player->rank_xp ?? 0;
        $character->quest_xp = $player->mission_xp ?? 0;
        $character->report_xp = $player->report_xp ?? 0;
        $character->bailiff_xp = $player->bailiff_xp ?? 0;
        $character->ex_char_xp = $player->extra_xp ?? 0;
        $character->wiki_xp = $player->bonus_xp ?? 0;
        $character->xp_rounding_adjustment = $fallen ? 0 : ($player->xp_rounding_adjustment ?? 0);
        $character->total_xp = $fallen ? $player->mission_xp + $player->report_xp : $player->total_xp;
        $character->current_level = $fallen ? PlayerXp::calculateLevelFromXp((int) $character->total_xp) : $player->level;
        $character->rank_id = $rankIds->get($player->rank) ?? $character->rank_id;
        $character->saveQuietly();

        if (Schema::hasTable('character_xp')) {
            CharacterXp::updateOrCreate(['character_id' => $character->id], [
                'current_level' => $character->current_level,
                'total_xp' => $character->total_xp,
                'quest_xp' => $character->quest_xp,
                'report_xp' => $character->report_xp,
                'bailiff_xp' => $character->bailiff_xp,
                'ex_char_xp' => $character->ex_char_xp,
                'wiki_xp' => $character->wiki_xp,
            ]);
        }
        $profile = CharacterProfile::where('character_id', (string) $character->id)
            ->where('user_id', $character->user_id)->first();
        if ($profile) {
            $sheet = $profile->sheet_data ?? [];
            if (! is_array($sheet)) {
                throw new RuntimeException('The character profile contains invalid sheet data.');
            }
            $next = app(CharacterXpService::class)->nextLevelThreshold($character->total_xp, $player->rank)
                ?? $character->total_xp;
            $values = [
                'currentXp' => $character->total_xp,
                'level' => $character->current_level,
                'nextLevelXp' => $next,
                'guild_rank' => $player->rank,
            ];
            $sheet = array_merge($sheet, $values);
            if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
                $sheet['sheetData'] = array_merge($sheet['sheetData'], $values);
            }
            $profile->level = $character->current_level;
            $profile->sheet_data = $sheet;
            $profile->save();
        }
    }

    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
