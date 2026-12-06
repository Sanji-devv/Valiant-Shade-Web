<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterGraveyard;
use App\Models\CharacterProfile;
use App\Models\CharacterXp;
use App\Models\PlayerXp;
use App\Models\Rank;
use App\Models\User;
use App\Models\UserXp;
use App\Services\CharacterXpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ActiveCharacterXpService
{
    /** Must be called inside a transaction. Returns null when this is not a rank-only edit. */
    public function setRankOnly(int $id, array $data): ?PlayerXp
    {
        $targetRank = $data['rank'] ?? null;
        if (! in_array($targetRank, ['Inaktif', 'Gezgin', 'Aday', 'Üye', 'Kıdemli', 'Uzman', 'Clerk'], true)) {
            return null;
        }
        $candidate = PlayerXp::findOrFail($id);
        if ($candidate->user_id) {
            User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
        }
        $characters = Character::withTrashed()->where('name', $candidate->character_name)->lockForUpdate()->get();
        $players = PlayerXp::where('character_name', $candidate->character_name)->lockForUpdate()->get();
        $player = $players->firstWhere('id', $id);
        if (! $player || $player->character_name !== $candidate->character_name
            || (int) $player->user_id !== (int) $candidate->user_id) {
            $this->conflict();
        }
        if ($player->rank === $targetRank || in_array($player->rank, ['Margrave', 'Margrave (U)', 'Temsilci'], true)) {
            return null;
        }
        foreach (['character_name', 'player_name', 'status', 'sessions_count', 'rank_xp', 'mission_xp',
            'report_xp', 'bailiff_xp', 'extra_xp', 'bonus_xp', 'total_xp', 'reason', 'notes'] as $field) {
            if (array_key_exists($field, $data) && (string) ($data[$field] ?? '') !== (string) ($player->$field ?? '')) {
                return null;
            }
        }
        $rankLevel = app(CharacterXpService::class)->calculateLevel($player->total_xp, $targetRank);
        if (isset($data['level']) && ! in_array((int) $data['level'], [$player->level, $rankLevel], true)) {
            return null;
        }
        $profiles = CharacterProfile::withTrashed()->where(function ($query) use ($characters, $player) {
            $query->where('character_name', $player->character_name);
            if ($characters->count() === 1) {
                $query->orWhere('character_id', (string) $characters->first()->id);
            }
        })->lockForUpdate()->get();
        if ($characters->isEmpty()) {
            if ($profiles->isNotEmpty() || $players->count() !== 1) {
                $this->conflict();
            }
            $player->rank = $targetRank;
            $player->save();

            return $player;
        }
        if ($characters->count() !== 1 || $characters->first()->trashed() || $players->count() !== 1) {
            $this->conflict();
        }
        $character = $characters->first();
        if (! $player->user_id || (int) $character->user_id !== (int) $player->user_id
            || $profiles->count() > 1 || $profiles->contains(fn ($profile) => $profile->trashed()
                || (int) $profile->user_id !== (int) $character->user_id
                || (string) $profile->getRawOriginal('character_id') !== (string) $character->id
                || $profile->character_name !== $character->name)) {
            $this->conflict();
        }
        $this->validateCharacterRank($character, $targetRank);
        $character->rank_id = $this->rankForName($targetRank)->id;
        $character->saveQuietly();
        $player->rank = $targetRank;
        $player->save();
        if ($profile = $profiles->first()) {
            $sheet = $profile->sheet_data ?? [];
            $sheet['guild_rank'] = $targetRank;
            if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
                $sheet['sheetData']['guild_rank'] = $targetRank;
            }
            $profile->sheet_data = $sheet;
            $profile->save();
        }

        return $player;
    }

    /** Must be called inside a transaction. */
    public function lockLinkedTracker(int $id, bool $allowInheritedRankOrBalanceEdit = false): ?array
    {
        $candidate = PlayerXp::find($id);
        if (! $candidate || ! Character::withTrashed()->where('name', $candidate->character_name)->exists()) {
            return null;
        }
        if (! $candidate->user_id) {
            $this->conflict();
        }
        $owner = User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
        $characters = Character::withTrashed()->where('name', $candidate->character_name)->lockForUpdate()->get();
        if ($characters->count() !== 1 || $characters->first()->trashed()) {
            $this->conflict();
        }
        $character = $characters->first();
        $inherited = Schema::hasColumn('characters', 'inheritance_predecessor_id')
            && ($character->inheritance_predecessor_id !== null
                || Character::withTrashed()->where('inheritance_predecessor_id', $character->id)->exists());
        if ($inherited && ! $allowInheritedRankOrBalanceEdit) {
            throw ValidationException::withMessages(['xp' => __('An inheritance link requires manual reconciliation before changing this XP record.')]);
        }
        if ((int) $owner->status === 0 && str_starts_with(mb_strtolower(trim((string) $owner->name)), 'unknown')) {
            return $this->lockPlaceholderTracker($owner, $character, $id) + ['inherited' => $inherited];
        }
        if (! Schema::hasColumn('user_xp', 'bailiff_xp')) {
            $this->conflict();
        }
        $records = $this->resolve($owner, $candidate->character_name, true);
        if (! $records['player'] || $records['player']->id !== $id || ! $records['editable']) {
            $this->conflict();
        }
        if ($character->current_level !== $records['player']->level
            || $character->current_level !== $records['profile']->level
            || ($records['xp'] && $character->current_level !== (int) $records['xp']->current_level)) {
            $this->conflict();
        }
        if ($character->rank_id && Rank::whereKey($character->rank_id)->value('name') !== $records['player']->rank) {
            $this->conflict();
        }
        if (Schema::hasTable('character_xp')
            && CharacterXp::onlyTrashed()->where('character_id', $character->id)->lockForUpdate()->exists()) {
            $this->conflict();
        }
        $balances = UserXp::withTrashed()->where('user_id', $owner->id)->lockForUpdate()->get();
        if ($owner->current_character === $character->name && $balances->count() <= 1
            && (! $balances->first() || (! $balances->first()->trashed() && $balances->first()->bailiff_xp === null))) {
            $this->switch($owner, $owner->current_character);
            $records = $this->resolve($owner, $candidate->character_name, true);
            $balances = UserXp::withTrashed()->where('user_id', $owner->id)->lockForUpdate()->get();
        }
        if ($balances->count() !== 1 || $balances->first()->trashed() || $balances->first()->bailiff_xp === null) {
            $this->conflict();
        }
        $balance = $balances->first();
        $wiki = (float) $balance->wiki_xp;
        $bailiff = (float) $balance->bailiff_xp;
        if ($wiki < 0 || $bailiff < 0 || floor($wiki) !== $wiki || floor($bailiff) !== $bailiff) {
            $this->conflict();
        }
        if ($owner->current_character && $owner->current_character !== $character->name) {
            $selected = $this->resolve($owner, $owner->current_character, true);
            if (! $selected['editable'] || (float) $selected['character']->wiki_xp !== $wiki
                || (float) $selected['character']->bailiff_xp !== $bailiff) {
                $this->conflict();
            }
        }
        $isSelected = $owner->current_character === $character->name;
        if ((float) $character->wiki_xp !== ($isSelected ? $wiki : 0.0)
            || (float) $character->bailiff_xp !== ($isSelected ? $bailiff : 0.0)) {
            $this->conflict();
        }

        return $records + ['owner' => $owner, 'balance' => $balance, 'inherited' => $inherited];
    }

    private function lockPlaceholderTracker(User $owner, Character $character, int $id): array
    {
        if ((int) $character->user_id !== (int) $owner->id
            || $owner->current_character || $owner->active_main_character_id || $owner->active_clerk_character_id
            || CharacterProfile::withTrashed()->where(function ($query) use ($character) {
                $query->where('character_id', (string) $character->id)->orWhere('character_name', $character->name);
            })->lockForUpdate()->exists()) {
            $this->conflict();
        }
        $players = PlayerXp::where('character_name', $character->name)->lockForUpdate()->get();
        if ($players->count() !== 1 || $players->first()->id !== $id || (int) $players->first()->user_id !== (int) $owner->id) {
            $this->conflict();
        }
        $player = $players->first();
        $status = strtoupper((string) $character->status);
        $expectedStatus = match ($status) {
            'PENDING', 'ACTIVE' => 'active',
            'INACTIVE' => 'inactive',
            'TRAVELER' => 'traveler',
            'KIA' => 'kia',
            'MIA' => 'mia',
            default => null,
        };
        if ($expectedStatus === null || $player->status !== $expectedStatus
            || ($character->rank_id && Rank::whereKey($character->rank_id)->value('name') !== $player->rank)) {
            $this->conflict();
        }
        foreach (['rank_floor_xp' => 'rank_xp', 'quest_xp' => 'mission_xp', 'report_xp' => 'report_xp',
            'bailiff_xp' => 'bailiff_xp', 'ex_char_xp' => 'extra_xp', 'wiki_xp' => 'bonus_xp',
            'xp_rounding_adjustment' => 'xp_rounding_adjustment'] as $c => $p) {
            if ((float) $character->$c !== (float) $player->$p) {
                $this->conflict();
            }
        }
        $sum = $character->rank_floor_xp + $character->quest_xp + $character->report_xp
            + $character->bailiff_xp + $character->ex_char_xp + $character->wiki_xp
            + $character->xp_rounding_adjustment;
        $fallen = in_array($status, ['KIA', 'MIA'], true);
        if (abs($sum - $character->total_xp) > 0.001
            || (! $fallen && ((float) $character->total_xp !== (float) $player->total_xp
                || $character->current_level !== $player->level))) {
            $this->conflict();
        }
        $balances = UserXp::withTrashed()->where('user_id', $owner->id)->lockForUpdate()->get();
        if ($balances->count() > 1 || $balances->contains(fn ($balance) => $balance->trashed()
            || (float) $balance->wiki_xp !== 0.0 || (float) $balance->bailiff_xp !== 0.0)) {
            $this->conflict();
        }
        $xp = null;
        if (Schema::hasTable('character_xp')) {
            $rows = CharacterXp::withTrashed()->where('character_id', $character->id)->lockForUpdate()->get();
            if ($rows->count() > 1 || $rows->contains(fn ($row) => $row->trashed())) {
                $this->conflict();
            }
            $xp = $rows->first();
            if ($xp) {
                foreach (['total_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'] as $field) {
                    if ((float) $xp->$field !== (float) $character->$field) {
                        $this->conflict();
                    }
                }
                if ((int) $xp->current_level !== $character->current_level) {
                    $this->conflict();
                }
            }
        }
        if (Schema::hasTable('quest_report_xp_entries')) {
            $entries = DB::table('quest_report_xp_entries')->where(function ($query) use ($character, $player) {
                $query->where('character_id', $character->id)->orWhere('player_xp_id', $player->id)
                    ->orWhere('participant_name', $character->name);
            })->lockForUpdate()->get();
            if ($entries->contains(fn ($entry) => ($entry->character_id !== null && (int) $entry->character_id !== (int) $character->id)
                || ($entry->player_xp_id !== null && (int) $entry->player_xp_id !== (int) $player->id))) {
                $this->conflict();
            }
        }
        $deathSnapshot = Schema::hasTable('character_graveyard')
            && CharacterGraveyard::withTrashed()->where('character_id', $character->id)->lockForUpdate()->exists();

        return [
            'character' => $character, 'player' => $player, 'profile' => null, 'xp' => $xp,
            'owner' => $owner, 'balance' => null, 'placeholder' => true,
            'fallen' => $fallen, 'opaque_snapshot' => $fallen && (float) $character->total_xp !== (float) $player->total_xp,
            'death_snapshot' => $deathSnapshot,
        ];
    }

    public function saveLinkedTracker(array $records, ?int $requestedTotal = null): PlayerXp
    {
        if ($records['placeholder'] ?? false) {
            return $this->savePlaceholderTracker($records, $requestedTotal);
        }
        ['character' => $character, 'player' => $player, 'profile' => $profile, 'xp' => $xp] = $records;
        foreach (['rank_xp', 'mission_xp', 'report_xp', 'extra_xp', 'bailiff_xp', 'bonus_xp', 'sessions_count'] as $field) {
            if ($player->$field < 0) {
                $this->conflict();
            }
        }
        $total = $player->rank_xp + $player->mission_xp + $player->report_xp + $player->extra_xp
            + $player->bailiff_xp + $player->bonus_xp + $player->xp_rounding_adjustment;
        if ($total < 0 || ($requestedTotal !== null && $requestedTotal !== $total)) {
            throw ValidationException::withMessages(['total_xp' => __('Total XP must equal the components plus the existing rounding adjustment.')]);
        }
        if ($player->mission_xp < $player->getOriginal('mission_xp')
            || $player->report_xp < $player->getOriginal('report_xp')
            || $player->sessions_count < $player->getOriginal('sessions_count')) {
            $this->ensureDistributedAwardsPreserved($player);
        }
        $rank = $player->rank;
        if ($rank !== $player->getOriginal('rank') || ! $character->rank_id) {
            $this->validateCharacterRank($character, $rank);
            $character->rank_id = $this->rankForName($rank)->id;
        }
        $level = app(CharacterXpService::class)->calculateLevel($total, $rank);
        $player->total_xp = $total;
        $player->level = $level;
        $character->rank_floor_xp = $player->rank_xp;
        $character->quest_xp = $player->mission_xp;
        $character->report_xp = $player->report_xp;
        $character->ex_char_xp = $player->extra_xp;
        $character->bailiff_xp = $player->bailiff_xp;
        $character->total_xp = $total;
        $character->current_level = $level;
        $character->saveQuietly();
        $player->save();
        if (! $xp && Schema::hasTable('character_xp')) {
            $xp = new CharacterXp(['character_id' => $character->id]);
        }
        if ($xp) {
            $xp->fill([
                'current_level' => $level, 'total_xp' => $total,
                'quest_xp' => $player->mission_xp, 'report_xp' => $player->report_xp,
                'ex_char_xp' => $player->extra_xp, 'wiki_xp' => $player->bonus_xp,
                'bailiff_xp' => $player->bailiff_xp,
            ])->save();
        }
        $sheet = $profile->sheet_data ?? [];
        $next = app(CharacterXpService::class)->nextLevelThreshold($total, $rank) ?? $total;
        $sheet['currentXp'] = $total;
        $sheet['level'] = $level;
        $sheet['nextLevelXp'] = (float) $next;
        $sheet['guild_rank'] = $rank;
        if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
            $sheet['sheetData']['currentXp'] = $total;
            $sheet['sheetData']['level'] = $level;
            $sheet['sheetData']['nextLevelXp'] = (float) $next;
            $sheet['sheetData']['guild_rank'] = $rank;
        }
        $profile->level = $level;
        $profile->sheet_data = $sheet;
        $profile->save();

        return $player;
    }

    private function savePlaceholderTracker(array $records, ?int $requestedTotal): PlayerXp
    {
        ['character' => $character, 'player' => $player, 'xp' => $xp] = $records;
        foreach (['rank_xp', 'mission_xp', 'report_xp', 'extra_xp', 'bailiff_xp', 'bonus_xp', 'sessions_count'] as $field) {
            if ($player->$field < 0) {
                $this->conflict();
            }
        }
        $componentsChanged = $player->isDirty(['rank_xp', 'mission_xp', 'report_xp', 'extra_xp', 'bailiff_xp']);
        if (($records['opaque_snapshot'] && $componentsChanged)
            || ($records['death_snapshot'] && $player->isDirty(['mission_xp', 'report_xp', 'extra_xp', 'sessions_count']))
            || ($records['fallen'] && $player->isDirty('reason'))) {
            throw ValidationException::withMessages(['xp' => __('This historical snapshot requires manual reconciliation before changing its XP.')]);
        }
        $total = $player->rank_xp + $player->mission_xp + $player->report_xp + $player->extra_xp
            + $player->bailiff_xp + $player->bonus_xp + $player->xp_rounding_adjustment;
        $playerTotal = $records['opaque_snapshot'] ? $player->getOriginal('total_xp') : $total;
        if ($total < 0 || ($requestedTotal !== null && $requestedTotal !== (int) $playerTotal)) {
            throw ValidationException::withMessages(['total_xp' => __('Total XP conflicts with the preserved snapshot or components.')]);
        }
        if ($player->mission_xp < $player->getOriginal('mission_xp')
            || $player->report_xp < $player->getOriginal('report_xp')
            || $player->sessions_count < $player->getOriginal('sessions_count')) {
            $this->ensureDistributedAwardsPreserved($player);
        }
        $rankChanged = $player->isDirty('rank');
        if ($rankChanged) {
            $this->validateCharacterRank($character, $player->rank);
            $character->rank_id = $this->rankForName($player->rank)->id;
        }
        $rankLevel = app(CharacterXpService::class)->calculateLevel($total, $player->rank);
        $rankChangesLevel = $rankChanged && $rankLevel !== $character->current_level;
        if ($records['opaque_snapshot'] && $rankChangesLevel) {
            throw ValidationException::withMessages(['rank' => __('This historical snapshot requires manual reconciliation before changing its XP.')]);
        }
        $progressChanged = $componentsChanged || $rankChangesLevel;
        if ($progressChanged) {
            $character->rank_floor_xp = $player->rank_xp;
            $character->quest_xp = $player->mission_xp;
            $character->report_xp = $player->report_xp;
            $character->ex_char_xp = $player->extra_xp;
            $character->bailiff_xp = $player->bailiff_xp;
            $character->total_xp = $total;
            $character->current_level = $rankLevel;
            $player->total_xp = $total;
            $player->level = $character->current_level;
        }
        if ($character->isDirty()) {
            $character->saveQuietly();
        }
        $player->save();
        if (! $xp && Schema::hasTable('character_xp') && $progressChanged) {
            $xp = new CharacterXp(['character_id' => $character->id]);
        }
        if ($xp && $progressChanged) {
            $xp->fill([
                'current_level' => $character->current_level, 'total_xp' => $character->total_xp,
                'quest_xp' => $character->quest_xp, 'report_xp' => $character->report_xp,
                'ex_char_xp' => $character->ex_char_xp, 'wiki_xp' => $character->wiki_xp,
                'bailiff_xp' => $character->bailiff_xp,
            ])->save();
        }

        return $player;
    }

    private function ensureDistributedAwardsPreserved(PlayerXp $player): void
    {
        if (! Schema::hasTable('quest_report_xp_distributions')) {
            throw ValidationException::withMessages(['xp' => __('Report XP distribution records are required before reducing XP or sessions.')]);
        }
        $quest = 0;
        $report = 0;
        $sessions = 0;
        foreach (DB::table('quest_report_xp_distributions')->lockForUpdate()->pluck('awards') as $json) {
            try {
                $awards = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->conflict();
            }
            if (! is_array($awards) || ! array_is_list($awards)) {
                $this->conflict();
            }
            $seen = [];
            foreach ($awards as $award) {
                if (! is_array($award) || ! isset($award['player_xp_id'])
                    || filter_var($award['player_xp_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
                    || ! is_numeric($award['quest_xp'] ?? null) || ! is_numeric($award['report_xp'] ?? null)
                    || $award['quest_xp'] < 0 || $award['report_xp'] < 0) {
                    $this->conflict();
                }
                if ((int) $award['player_xp_id'] === $player->id) {
                    if (isset($seen[$player->id])) {
                        $this->conflict();
                    }
                    $seen[$player->id] = true;
                    $quest += $award['quest_xp'];
                    $report += $award['report_xp'];
                    $sessions++;
                }
            }
        }
        if ($player->mission_xp < $quest || $player->report_xp < $report || $player->sessions_count < $sessions) {
            throw ValidationException::withMessages(['xp' => __('Distributed report XP cannot be removed through a tracker edit.')]);
        }
    }

    public function switch(User $user, ?string $name): void
    {
        if (! Schema::hasColumn('user_xp', 'bailiff_xp')) {
            throw ValidationException::withMessages(['character' => __('The user XP balance migration must be deployed before switching characters.')]);
        }
        app(ExpertPoolService::class)->transaction(function () use ($user, $name) {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $name = $name !== null && trim($name) !== '' ? trim($name) : null;
            $old = $owner->current_character ? $this->resolve($owner, $owner->current_character, false) : null;
            $new = $name ? $this->resolve($owner, $name, true) : null;
            $balances = UserXp::withTrashed()->where('user_id', $owner->id)->lockForUpdate()->get();
            if ($balances->count() > 1 || $balances->contains(fn ($row) => $row->trashed())) {
                $this->conflict();
            }
            $balance = $balances->first();
            if (! $balance) {
                $balance = new UserXp(['user_id' => $owner->id]);
            }
            $seedFromTarget = false;
            if ($balance->bailiff_xp === null) {
                $source = $old;
                if (! $source && $new) {
                    if (Character::where('user_id', $owner->id)->whereKeyNot($new['character']->id)
                        ->where(fn ($query) => $query->where('wiki_xp', '!=', 0)->orWhere('bailiff_xp', '!=', 0))->exists()) {
                        $this->conflict();
                    }
                    $source = $new;
                    $seedFromTarget = true;
                }
                if (! $source && Character::where('user_id', $owner->id)
                    ->where(fn ($query) => $query->where('wiki_xp', '!=', 0)->orWhere('bailiff_xp', '!=', 0))->exists()) {
                    $this->conflict();
                }
                $wiki = $source ? $source['character']->wiki_xp : 0;
                $bailiff = $source ? $source['character']->bailiff_xp : 0;
                if ((float) $balance->wiki_xp !== 0.0 && (float) $balance->wiki_xp !== (float) $wiki) {
                    $this->conflict();
                }
                $balance->wiki_xp = $wiki;
                $balance->bailiff_xp = $bailiff;
                $balance->save();
            }
            $wiki = (float) $balance->wiki_xp;
            $bailiff = (float) $balance->bailiff_xp;
            if ($wiki < 0 || $bailiff < 0 || floor($wiki) !== $wiki || floor($bailiff) !== $bailiff) {
                $this->conflict();
            }
            if ($old && ((float) $old['character']->wiki_xp !== $wiki || (float) $old['character']->bailiff_xp !== $bailiff)) {
                $this->conflict();
            }
            if ($old && $new && $old['character']->id === $new['character']->id) {
                $this->apply($new, $wiki, $bailiff);

                return;
            }
            if ($new && ! $seedFromTarget && ((float) $new['character']->wiki_xp !== 0.0 || (float) $new['character']->bailiff_xp !== 0.0)) {
                $this->conflict();
            }
            if ($old) {
                $this->apply($old, 0, 0);
            }
            if ($new) {
                $this->apply($new, $wiki, $bailiff);
            }
            $owner->current_character = $name;
            $owner->save();
            $user->current_character = $name;
        });
    }

    public function setBalance(User $user, int $wiki, int $bailiff): void
    {
        if ($wiki < 0 || $bailiff < 0) {
            $this->conflict();
        }
        app(ExpertPoolService::class)->transaction(function () use ($user, $wiki, $bailiff) {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->switch($owner, $owner->current_character);
            $balance = UserXp::where('user_id', $owner->id)->lockForUpdate()->firstOrFail();
            $active = $owner->current_character ? $this->resolve($owner, $owner->current_character, true) : null;
            if ($active) {
                $this->apply($active, $wiki, $bailiff);
            }
            $balance->wiki_xp = $wiki;
            $balance->bailiff_xp = $bailiff;
            $balance->save();
        });
    }

    private function resolve(User $user, string $name, bool $mustBeActive): array
    {
        $profiles = CharacterProfile::where('user_id', $user->id)->where('character_name', $name)->lockForUpdate()->get();
        $characters = Character::where('name', $name)->lockForUpdate()->get();
        $players = PlayerXp::where('character_name', $name)->lockForUpdate()->get();
        if ($profiles->count() !== 1 || $characters->count() !== 1 || $players->count() > 1) {
            $this->conflict();
        }
        $profile = $profiles->first();
        $character = $characters->first();
        $player = $players->first();
        if ((int) $character->user_id !== (int) $user->id
            || ($player && (int) $player->user_id !== (int) $user->id)
            || (string) $profile->getRawOriginal('character_id') !== (string) $character->id
            || ($mustBeActive && (strtoupper($character->status) !== 'ACTIVE' || ($player && strtolower($player->status) !== 'active')))) {
            $this->conflict();
        }
        $editable = $player !== null;
        foreach (['rank_floor_xp' => 'rank_xp', 'quest_xp' => 'mission_xp', 'report_xp' => 'report_xp',
            'bailiff_xp' => 'bailiff_xp', 'ex_char_xp' => 'extra_xp', 'wiki_xp' => 'bonus_xp',
            'xp_rounding_adjustment' => 'xp_rounding_adjustment', 'total_xp' => 'total_xp'] as $c => $p) {
            if ($player && (float) $character->$c !== (float) $player->$p) {
                if (in_array($c, ['wiki_xp', 'bailiff_xp'], true)) {
                    $this->conflict();
                }
                $editable = false;
            }
        }
        $sum = $character->rank_floor_xp + $character->quest_xp + $character->report_xp
            + $character->bailiff_xp + $character->ex_char_xp + $character->wiki_xp
            + $character->xp_rounding_adjustment;
        if (abs($sum - $character->total_xp) > 0.001) {
            $editable = false;
        }
        $xp = null;
        if (Schema::hasTable('character_xp')) {
            $records = CharacterXp::where('character_id', $character->id)->lockForUpdate()->get();
            if ($records->count() > 1) {
                $this->conflict();
            }
            $xp = $records->first();
            if ($xp) {
                foreach (['total_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'] as $field) {
                    if ((float) $xp->$field !== (float) $character->$field) {
                        if (in_array($field, ['wiki_xp', 'bailiff_xp'], true)) {
                            $this->conflict();
                        }
                        $editable = false;
                    }
                }
            }
        }

        return compact('character', 'player', 'profile', 'xp', 'editable');
    }

    private function apply(array $records, float $wiki, float $bailiff): void
    {
        ['character' => $character, 'player' => $player, 'profile' => $profile, 'xp' => $xp] = $records;
        if (! $records['editable']) {
            if ($wiki !== 0.0 || $bailiff !== 0.0
                || (float) $character->wiki_xp !== 0.0 || (float) $character->bailiff_xp !== 0.0) {
                $this->conflict();
            }

            return;
        }
        $total = $character->total_xp - $character->wiki_xp - $character->bailiff_xp + $wiki + $bailiff;
        $level = app(CharacterXpService::class)->calculateLevel($total, $player->rank);
        $standardRanks = ['Aday', 'Üye', 'Kıdemli', 'Uzman'];
        $characterRank = $character->rank_id ? Rank::whereKey($character->rank_id)->value('name') : null;
        if ($characterRank !== null && $characterRank !== $player->rank
            && (! in_array($characterRank, $standardRanks, true) || ! in_array($player->rank, $standardRanks, true))) {
            $this->conflict();
        }
        if ($level !== $character->current_level && strtoupper($character->character_type) !== 'CLERK'
            && in_array($player->rank, $standardRanks, true)
            && ($characterRank === null || in_array($characterRank, $standardRanks, true))) {
            $player->rank = Character::calculateRankFromLevelAndSessions($level, (int) $player->sessions_count);
            $character->rank_id = $this->rankForName($player->rank)->id;
        }
        $character->wiki_xp = $wiki;
        $character->bailiff_xp = $bailiff;
        $character->total_xp = $total;
        $character->current_level = $level;
        $character->saveQuietly();
        $player->bonus_xp = $wiki;
        $player->bailiff_xp = $bailiff;
        $player->total_xp = $total;
        $player->level = $level;
        if (app(ExpertPoolService::class)->enabled()) {
            $newRank = app(ExpertPoolService::class)->advanceRank($player);
            if ($newRank !== $player->rank) {
                $player->rank = $newRank;
                $character->rank_id = $this->rankForName($newRank)->id;
                $character->saveQuietly();
            }
        }
        $player->save();
        if ($xp) {
            $xp->wiki_xp = $wiki;
            $xp->bailiff_xp = $bailiff;
            $xp->total_xp = $total;
            $xp->current_level = $level;
            $xp->save();
        }
        $sheet = $profile->sheet_data ?? [];
        $next = app(CharacterXpService::class)->nextLevelThreshold($total, $player->rank) ?? $total;
        $sheet['currentXp'] = $total;
        $sheet['level'] = $level;
        $sheet['guild_rank'] = $player->rank;
        $sheet['nextLevelXp'] = (float) $next;
        if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
            $sheet['sheetData']['currentXp'] = $total;
            $sheet['sheetData']['level'] = $level;
            $sheet['sheetData']['guild_rank'] = $player->rank;
            $sheet['sheetData']['nextLevelXp'] = (float) $next;
        }
        $profile->level = $level;
        $profile->sheet_data = $sheet;
        $profile->save();
    }

    private function validateCharacterRank(Character $character, string $rank): void
    {
        $isClerk = strtoupper($character->character_type) === 'CLERK';
        if (($rank === 'Clerk' && ! $isClerk)
            || ($isClerk && ! in_array($rank, ['Clerk', 'Inaktif', 'Gezgin'], true))) {
            $this->conflict();
        }
    }

    public function rankForName(string $name): Rank
    {
        // Match RankSeeder's standard defaults without replacing existing rank records.
        $standard = [
            'Inaktif' => [0, 0],
            'Gezgin' => [0, 0],
            'Aday' => [0, 1],
            'Üye' => [1500, 3],
            'Kıdemli' => [20067.50, 4],
            'Uzman' => [98295, 5],
        ];
        if (isset($standard[$name])) {
            [$floor, $hierarchy] = $standard[$name];

            return Rank::firstOrCreate(['name' => $name], ['base_floor_xp' => $floor, 'hierarchy_order' => $hierarchy]);
        }
        $ranks = Rank::where('name', $name)->lockForUpdate()->get();
        if ($ranks->count() !== 1) {
            throw ValidationException::withMessages(['rank' => __('The selected rank must have one configured rank record.')]);
        }

        return $ranks->first();
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['character' => __('XP snapshots or ownership conflict; manual reconciliation is required before switching characters.')]);
    }
}
