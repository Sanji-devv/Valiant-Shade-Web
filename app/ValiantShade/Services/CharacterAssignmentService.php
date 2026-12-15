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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Administrator operation: gives a Tracker character to a player and/or moves it between the Main and
 * Clerk slots, keeping the Tracker, character, XP record, profile and owner in step.
 *
 * Own XP always stays with the character. Bailiff and Wiki XP belong to the player: they stay with a real
 * previous player, and move to the new player when the character had no known player. A player may end up
 * with more than one living Main or Clerk; slotConflicts() reports that so an administrator can decide.
 */
class CharacterAssignmentService
{
    private const XP_FIELDS = ['sessions_count', 'rank_xp', 'mission_xp', 'report_xp', 'bailiff_xp', 'extra_xp', 'bonus_xp', 'total_xp'];

    public static function isPlaceholder(?User $user): bool
    {
        return ! $user || ((int) $user->status === 0
            && str_starts_with(mb_strtolower(trim((string) $user->display_name)), 'unknown'));
    }

    /** Names of the characters that have a Tracker record but no known player. */
    public function unclaimedNames(): Collection
    {
        return PlayerXp::with('user')->get()
            ->filter(fn (PlayerXp $row) => self::isPlaceholder($row->user) && $this->playerKey($row) === null)
            ->pluck('character_name')->values();
    }

    /**
     * Players with more than one living Main or more than one living Clerk.
     *
     * @return array<int, array{player:string, slot:string, characters:array<int, array>}>
     */
    public function slotConflicts(): array
    {
        return PlayerXp::with('user')->where('status', PlayerXp::STATUS_ACTIVE)->orderBy('id')->get()
            ->filter(fn (PlayerXp $row) => self::occupiesSlot($row) && $this->playerKey($row) !== null)
            ->groupBy(fn (PlayerXp $row) => $this->playerKey($row).'|'.($row->rank === 'Clerk' ? 'Clerk' : 'Main'))
            ->filter(fn (Collection $rows) => $rows->count() > 1)
            ->map(fn (Collection $rows) => [
                'player' => $this->playerName($rows->first()),
                'slot' => $rows->first()->rank === 'Clerk' ? 'Clerk' : 'Main',
                'characters' => $rows->map(fn (PlayerXp $row) => [
                    'id' => $row->id, 'name' => $row->character_name, 'rank' => $row->rank, 'level' => $row->level,
                ])->values()->all(),
            ])->sortBy('player')->values()->all();
    }

    /** Inactive and travelling characters do not use up the player's Main or Clerk slot. */
    public static function occupiesSlot(PlayerXp $row): bool
    {
        return $row->status === PlayerXp::STATUS_ACTIVE && ! in_array($row->rank, ['Inaktif', 'Gezgin'], true);
    }

    /**
     * Handles a Tracker edit that changes the player or crosses the Main/Clerk boundary.
     * Must run inside a transaction. Returns null when the edit does neither.
     */
    public function applyEdit(int $trackerId, array $data): ?PlayerXp
    {
        $tracker = PlayerXp::findOrFail($trackerId);
        $character = $this->characterOf($tracker);
        $name = trim((string) ($data['player_name'] ?? ''));
        $rank = $data['rank'] ?? null;
        $nameChanged = $name !== '' && ExcelXpCalculator::nameKey($name) !== ExcelXpCalculator::nameKey($tracker->player_name);
        $brokenLink = $character && (int) $character->user_id !== (int) $tracker->user_id;

        $player = null;
        $create = false;
        if ($nameChanged || ($name !== '' && $brokenLink)) {
            $player = app(NewCharacterService::class)->findPlayer($name);
            if (! $player && $nameChanged) {
                $create = ! empty($data['create_player']);
                if (! $create && ! $character && ! $tracker->user_id) {
                    // A free-standing Tracker row may keep a plain player name without an account.
                    return null;
                }
                if (! $create) {
                    throw ValidationException::withMessages(['player_name' => __(
                        'No account is named :name. Pick a registered player, or tick "Create an account if there is none".',
                        ['name' => $name]
                    )]);
                }
            }
        }
        $typeChanged = $character && $rank !== null && $this->typeFor($rank, $character) !== strtoupper((string) $character->character_type);
        if (! $player && ! $create && ! $typeChanged) {
            return null;
        }

        $this->assertNothingElseChanged($tracker, $data);
        if ($create) {
            $player = app(NewCharacterService::class)->createPlayer($name);
        }
        $tracker = $this->assign($trackerId, $player, $rank);

        if (array_key_exists('notes', $data)) {
            $tracker->notes = $data['notes'];
            $tracker->save();
        }
        $status = $data['status'] ?? $tracker->status;
        if ($status !== $tracker->status) {
            $tracker = app(CharacterLifecycleService::class)->changeStatus($trackerId, $status, $data['reason'] ?? null);
        }

        return $tracker;
    }

    /** Level an unclaimed character gets when a report completes it with this rank, without writing anything. */
    public function previewUnclaimed(string $name, ?string $rank = null): ?array
    {
        $key = ExcelXpCalculator::nameKey($name);
        $rows = PlayerXp::with('user')->get()->filter(fn (PlayerXp $row) => ExcelXpCalculator::nameKey($row->character_name) === $key);
        $tracker = $rows->first();
        if ($rows->count() !== 1 || ! self::isPlaceholder($tracker->user) || $this->playerKey($tracker) !== null) {
            return null;
        }
        $rank ??= (string) $tracker->rank;
        $live = ! in_array($tracker->status, CharacterLifecycleService::FALLEN_STATUSES, true);
        $rankXp = $live ? $this->rankXpFor($tracker, $rank) : (int) $tracker->rank_xp;
        $total = $tracker->total_xp - $tracker->rank_xp + $rankXp;

        return [
            'rank' => $rank,
            'level' => $live ? app(CharacterXpService::class)->calculateLevel($total, $rank) : $tracker->level,
            'total_xp' => $total,
            'rank_xp' => $rankXp,
        ];
    }

    /** Rank XP the character holds at this rank; XP it already has is never reduced. */
    private function rankXpFor(PlayerXp $tracker, string $rank): int
    {
        if ($rank === (string) $tracker->rank) {
            return (int) $tracker->rank_xp;
        }
        $rankXp = match ($rank) {
            'Clerk' => ExcelXpCalculator::CLERK_RANK_XP,
            'Üye', 'Kıdemli' => app(ExpertPoolService::class)->calculator()->rankXp([
                'rank' => $rank,
                'sessions' => (int) $tracker->sessions_count,
                'mission' => (int) $tracker->mission_xp,
                'report' => (int) $tracker->report_xp,
                'bailiff' => (int) $tracker->bailiff_xp,
                'inherited' => (int) $tracker->extra_xp,
                'wiki' => (int) $tracker->bonus_xp,
                'starting_floor' => (int) ($tracker->starting_xp_floor ?? 0),
            ]),
            'Uzman' => app(NewCharacterService::class)->expertShare(),
            default => 0,
        };

        return max((int) $tracker->rank_xp, (int) round($rankXp));
    }

    /**
     * Null keeps the current player or rank. $grantRankXp also gives the XP of the chosen rank, as for a
     * new character; otherwise only a new Clerk receives it.
     */
    public function assign(int $trackerId, ?User $player, ?string $rank = null, bool $grantRankXp = false): PlayerXp
    {
        return app(ExpertPoolService::class)->transaction(function () use ($trackerId, $player, $rank, $grantRankXp) {
            $candidate = PlayerXp::findOrFail($trackerId);
            $character = $this->characterOf($candidate);
            $userIds = array_filter(array_unique([
                (int) $candidate->user_id, (int) $character?->user_id, (int) $player?->id,
            ]));
            $users = User::whereIn('id', $userIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $character = $character ? Character::whereKey($character->id)->lockForUpdate()->firstOrFail() : null;
            $tracker = PlayerXp::whereKey($trackerId)->lockForUpdate()->firstOrFail();
            if ((int) $tracker->user_id !== (int) $candidate->user_id) {
                throw ValidationException::withMessages(['xp' => __('The XP owner changed; retry the operation.')]);
            }

            // The character record decides who the previous player was; the Tracker may have lost its link.
            $owner = $users->get((int) ($character?->user_id ?: $tracker->user_id));
            $target = $player ? $users->get($player->id) : $owner;
            $rank = $rank ?? (string) $tracker->rank;
            $type = $this->typeFor($rank, $character);
            $ownerChanged = (int) $owner?->id !== (int) $target?->id;
            $typeChanged = $character && $type !== strtoupper((string) $character->character_type);

            if ($character && ($ownerChanged || $typeChanged)) {
                $this->assertNoInheritance($character);
            }
            $profile = $character ? $this->profileOf($character) : null;
            $balance = null;
            if ($ownerChanged) {
                $balance = $this->releaseFrom($owner, $target, $tracker, $character);
            } elseif ($typeChanged && $owner) {
                $this->clearSlots($owner, $character);
            }

            $live = ! in_array($tracker->status, CharacterLifecycleService::FALLEN_STATUSES, true);
            if ($live && ($rank === 'Clerk' || $grantRankXp)) {
                $rankXp = $this->rankXpFor($tracker, $rank);
                $tracker->total_xp += $rankXp - $tracker->rank_xp;
                $tracker->rank_xp = $rankXp;
            }
            $tracker->rank = $rank;
            if ($target) {
                $tracker->user_id = $target->id;
                if ($ownerChanged || $player) {
                    $tracker->player_name = $target->display_name;
                }
            }
            if ($live) {
                $tracker->level = app(CharacterXpService::class)->calculateLevel($tracker->total_xp, $rank);
            }
            $tracker->save();

            if (! $character && $target) {
                $character = new Character(['name' => $tracker->character_name]);
                $character->status = app(CharacterLifecycleService::class)->characterStatus((string) $tracker->status, 'PENDING');
            }
            if ($character) {
                $this->syncCharacter($character, $tracker, $type, $live);
                if ($profile) {
                    $this->syncProfile($profile, $character, $tracker, $target, $typeChanged, $live);
                }
                if ($ownerChanged) {
                    $this->moveOwnedRecords($character, $target);
                }
            }
            if ($balance) {
                $this->giveBalance(...$balance);
            }

            return $tracker;
        });
    }

    /** Clerk always means the Clerk slot; Inaktif, Gezgin and special ranks keep the current slot. */
    private function typeFor(string $rank, ?Character $character): string
    {
        return match (true) {
            $rank === 'Clerk' => 'CLERK',
            in_array($rank, ExcelXpCalculator::PROMOTABLE_RANKS, true) => 'MAIN',
            default => strtoupper((string) $character?->character_type) === 'CLERK' ? 'CLERK' : 'MAIN',
        };
    }

    private function characterOf(PlayerXp $tracker): ?Character
    {
        $characters = Character::withTrashed()->where('name', $tracker->character_name)->get();
        $owned = $characters->where('user_id', $tracker->user_id);
        $matches = $owned->count() === 1 ? $owned : $characters;
        // A differently owned character may only be taken over when nothing else could claim it.
        $sameName = PlayerXp::where('character_name', $tracker->character_name)->count();
        if ($matches->count() > 1 || ($matches->isNotEmpty() && $owned->count() !== 1 && $sameName > 1)) {
            return $this->fail('There is more than one record named :name. Rename or delete the extra record first.', $tracker);
        }
        if ($matches->first()?->trashed()) {
            return $this->fail('The character record of :name was deleted. Restore it before changing its player.', $tracker);
        }

        return $matches->first();
    }

    private function profileOf(Character $character): ?CharacterProfile
    {
        $profiles = CharacterProfile::withTrashed()->where(fn ($query) => $query
            ->where('character_id', (string) $character->id)->orWhere('character_name', $character->name))->lockForUpdate()->get();
        $linkedId = (int) $profiles->first()?->getRawOriginal('character_id');
        if ($profiles->count() > 1 || ($linkedId && $linkedId !== (int) $character->id
            && Character::withTrashed()->whereKey($linkedId)->exists())) {
            throw ValidationException::withMessages(['character' => __(
                'The character sheet of :name belongs to another character record.', ['name' => $character->name]
            )]);
        }

        return $profiles->first();
    }

    private function assertNoInheritance(Character $character): void
    {
        if (Schema::hasColumn('characters', 'inheritance_predecessor_id')
            && ($character->inheritance_predecessor_id !== null
                || Character::withTrashed()->where('inheritance_predecessor_id', $character->id)->exists())) {
            throw ValidationException::withMessages(['character' => __(
                ':name has an inheritance link, so its player and Main/Clerk type cannot be changed.', ['name' => $character->name]
            )]);
        }
    }

    private function assertNothingElseChanged(PlayerXp $tracker, array $data): void
    {
        $changed = isset($data['character_name']) && trim($data['character_name']) !== $tracker->character_name;
        foreach (self::XP_FIELDS as $field) {
            $changed = $changed || (isset($data[$field]) && (int) $data[$field] !== (int) $tracker->$field);
        }
        if ($changed) {
            throw ValidationException::withMessages(['player_name' => __(
                'Save the player or Main/Clerk change first, then edit the name or XP separately.'
            )]);
        }
    }

    /**
     * Detaches the character and takes its Bailiff/Wiki XP off it.
     *
     * @return array{0:User, 1:int, 2:int}|null Account that must receive the Wiki and Bailiff XP
     */
    private function releaseFrom(?User $owner, User $target, PlayerXp $tracker, ?Character $character): ?array
    {
        if ($owner && $character && $owner->current_character !== null
            && ExcelXpCalculator::nameKey($owner->current_character) === ExcelXpCalculator::nameKey($character->name)) {
            $owner->current_character = null;
            $owner->save();
        }
        if ($owner && $character) {
            $this->clearSlots($owner, $character);
        }

        $wiki = (int) $tracker->bonus_xp;
        $bailiff = (int) $tracker->bailiff_xp;
        if (! $wiki && ! $bailiff) {
            return null;
        }
        $placeholder = self::isPlaceholder($owner);
        if ($placeholder && ! $target->current_character
            && ! UserXp::where('user_id', $target->id)->whereNotNull('bailiff_xp')->exists()
            && ! PlayerXp::where('user_id', $target->id)
                ->where(fn ($query) => $query->where('bonus_xp', '>', 0)->orWhere('bailiff_xp', '>', 0))->exists()) {
            // The new player has no balance yet: it stays on the character until they select it.
            return null;
        }
        $tracker->bonus_xp = 0;
        $tracker->bailiff_xp = 0;
        $tracker->total_xp = max(0, $tracker->total_xp - $wiki - $bailiff);
        if ($placeholder) {
            return [$target, $wiki, $bailiff];
        }

        // A legacy player's balance was only kept on the character; otherwise the account already has it.
        return UserXp::where('user_id', $owner->id)->whereNotNull('bailiff_xp')->exists() ? null : [$owner, $wiki, $bailiff];
    }

    private function clearSlots(User $owner, Character $character): void
    {
        foreach (['active_main_character_id', 'active_clerk_character_id'] as $slot) {
            if (Schema::hasColumn('users', $slot) && (int) $owner->$slot === (int) $character->id) {
                $owner->$slot = null;
            }
        }
        if ($owner->isDirty()) {
            $owner->save();
        }
    }

    private function giveBalance(User $player, int $wiki, int $bailiff): void
    {
        $service = app(ActiveCharacterXpService::class);
        try {
            $player = $player->fresh();
            $service->switch($player, $player->current_character);
            $account = UserXp::where('user_id', $player->id)->firstOrFail();
            $service->setBalance($player, (int) $account->wiki_xp + $wiki, (int) $account->bailiff_xp + $bailiff);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['player_name' => __(
                'The Bailiff/Wiki balance of :player does not match their active character. Fix that player first.',
                ['player' => $player->display_name]
            )]);
        }
    }

    private function syncCharacter(Character $character, PlayerXp $tracker, string $type, bool $live): void
    {
        $character->user_id = $tracker->user_id ?: $character->user_id;
        $character->character_type = $type;
        $character->rank_id = in_array($tracker->rank, ['Clerk', 'Margrave', 'Margrave (U)', 'Temsilci'], true)
            ? Rank::where('name', $tracker->rank)->value('id')
            : app(ActiveCharacterXpService::class)->rankForName((string) $tracker->rank)->id;
        if ($live || ! $character->exists) {
            $character->fill([
                'rank_floor_xp' => $tracker->rank_xp, 'quest_xp' => $tracker->mission_xp, 'report_xp' => $tracker->report_xp,
                'bailiff_xp' => $tracker->bailiff_xp, 'ex_char_xp' => $tracker->extra_xp, 'wiki_xp' => $tracker->bonus_xp,
                'xp_rounding_adjustment' => $tracker->xp_rounding_adjustment ?? 0,
                'total_xp' => $tracker->total_xp, 'current_level' => $tracker->level,
            ]);
        } else {
            // A fallen character keeps its historical snapshot apart from the balance that was moved.
            $character->total_xp = max(0, $character->total_xp
                - ($character->bailiff_xp - $tracker->bailiff_xp) - ($character->wiki_xp - $tracker->bonus_xp));
            $character->bailiff_xp = $tracker->bailiff_xp;
            $character->wiki_xp = $tracker->bonus_xp;
        }
        $character->saveQuietly();

        if (Schema::hasTable('character_xp')) {
            CharacterXp::where('character_id', $character->id)->first()?->fill([
                'current_level' => $character->current_level, 'total_xp' => $character->total_xp,
                'quest_xp' => $character->quest_xp, 'report_xp' => $character->report_xp,
                'bailiff_xp' => $character->bailiff_xp, 'ex_char_xp' => $character->ex_char_xp, 'wiki_xp' => $character->wiki_xp,
            ])->save();
        }
    }

    private function syncProfile(CharacterProfile $profile, Character $character, PlayerXp $tracker, ?User $target, bool $typeChanged, bool $live): void
    {
        $values = ['guild_rank' => $tracker->rank];
        if ($target) {
            $profile->user_id = $target->id;
            $profile->player_name = $target->display_name;
            $values['player'] = $target->display_name;
        }
        $profile->character_id = $character->id;
        if ($typeChanged) {
            $slot = $character->character_type === 'CLERK' ? 'Clerk' : 'Main';
            $profile->character_type = $slot;
            $profile->rank = $slot;
            $values += ['rank' => $slot, 'character_type' => $slot];
        }
        if ($live) {
            $profile->level = $tracker->level;
            $values += [
                'level' => $tracker->level,
                'currentXp' => $tracker->total_xp,
                'nextLevelXp' => (float) (app(CharacterXpService::class)->nextLevelThreshold($tracker->total_xp, $tracker->rank) ?? $tracker->total_xp),
            ];
        }
        $sheet = $profile->sheet_data ?? [];
        if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
            $sheet['sheetData'] = $values + $sheet['sheetData'];
        }
        $profile->sheet_data = $values + $sheet;
        $profile->save();
    }

    private function moveOwnedRecords(Character $character, User $target): void
    {
        if (Schema::hasTable('character_graveyard')) {
            CharacterGraveyard::withTrashed()->where('character_id', $character->id)->update(['user_id' => $target->id]);
        }
    }

    private function playerName(PlayerXp $row): string
    {
        return self::isPlaceholder($row->user) ? trim((string) $row->player_name) : $row->user->display_name;
    }

    /** Same identity rule as the workbook: the player name. Null when the player is unknown. */
    private function playerKey(PlayerXp $row): ?string
    {
        $key = ExcelXpCalculator::nameKey($this->playerName($row));

        return $key === '' || $key === '-' || str_starts_with($key, 'unknown') ? null : $key;
    }

    private function fail(string $message, PlayerXp $tracker): never
    {
        throw ValidationException::withMessages(['character' => __($message, ['name' => $tracker->character_name])]);
    }
}
