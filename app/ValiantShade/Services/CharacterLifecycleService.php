<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterGraveyard;
use App\Models\PlayerXp;
use App\Models\User;
use App\Services\GraveyardService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a character's life cycle in step with the XP Tracker.
 *
 * The XP Tracker (player_xps.status) is the source of truth. When a character is marked
 * KIA, MIA or retired there, this service:
 *  - mirrors the status onto the characters row, so the profile lists it under
 *    "Fallen & Retired" and no longer as an active hero;
 *  - removes it from the owner's active character and Main/Clerk slots (the owner's
 *    Wiki/Bailiff balance stays on the account and moves to the next active character,
 *    as in the Excel tracker);
 *  - records a graveyard snapshot for KIA/MIA so the death can be used for inheritance.
 */
class CharacterLifecycleService
{
    public const FALLEN_STATUSES = [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA, PlayerXp::STATUS_RETIRED];

    public function changeStatus(int $trackerId, string $status, ?string $reason = null): PlayerXp
    {
        return app(ExpertPoolService::class)->transaction(function () use ($trackerId, $status, $reason) {
            $candidate = PlayerXp::find($trackerId);
            if (! $candidate) {
                throw new \InvalidArgumentException("Adventurer with ID {$trackerId} not found.");
            }
            $owner = $candidate->user_id ? User::whereKey($candidate->user_id)->lockForUpdate()->first() : null;
            $tracker = PlayerXp::whereKey($trackerId)->lockForUpdate()->firstOrFail();
            if ((int) $candidate->user_id !== (int) $tracker->user_id) {
                throw ValidationException::withMessages(['xp' => __('The XP owner changed; retry the operation.')]);
            }

            $status = strtolower(trim($status));
            $fallen = in_array($status, self::FALLEN_STATUSES, true);
            $character = $this->characterFor($tracker);

            if ($fallen && $owner) {
                $this->releaseFromOwner($owner, $tracker, $character);
            }

            $tracker->status = $status;
            if ($reason !== null) {
                $tracker->reason = $reason;
            }
            if ($status === PlayerXp::STATUS_ACTIVE && in_array($tracker->reason, ['KIA', 'MIA'], true)) {
                $tracker->reason = null;
            }
            $tracker->save();

            if ($character) {
                $character = Character::whereKey($character->id)->lockForUpdate()->firstOrFail();
                $character->status = $this->characterStatus($status, (string) $character->status);
                $character->saveQuietly();
                if (in_array($status, [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA], true)) {
                    $this->recordSnapshot($character, $status);
                }
            }

            return $tracker;
        });
    }

    /**
     * Moves a living character to the Inaktif rank and status and frees its player's active slots.
     * Throws a ValidationException, changing nothing, when the linked records conflict.
     */
    public function markInactive(int $trackerId): PlayerXp
    {
        return app(ExpertPoolService::class)->transaction(function () use ($trackerId) {
            $tracker = PlayerXp::findOrFail($trackerId);
            $owner = $tracker->user_id ? User::whereKey($tracker->user_id)->lockForUpdate()->first() : null;
            if ($owner) {
                $this->releaseFromOwner($owner, $tracker, $this->characterFor($tracker));
            }
            if (! app(ActiveCharacterXpService::class)->setRankOnly($trackerId, ['rank' => 'Inaktif'])) {
                throw ValidationException::withMessages(['rank' => __('The rank of this character cannot be changed automatically.')]);
            }

            return $this->changeStatus($trackerId, 'inactive');
        });
    }

    /**
     * The characters row that belongs to this tracker entry, if exactly one matches.
     */
    public function characterFor(PlayerXp $tracker): ?Character
    {
        $query = Character::where('name', $tracker->character_name);
        if ($tracker->user_id) {
            $query->where('user_id', $tracker->user_id);
        }
        $matches = $query->lockForUpdate()->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function characterStatus(string $trackerStatus, string $current = ''): string
    {
        return match ($trackerStatus) {
            PlayerXp::STATUS_KIA => 'KIA',
            PlayerXp::STATUS_MIA => 'MIA',
            PlayerXp::STATUS_RETIRED, 'inactive' => 'INACTIVE',
            'traveler' => 'TRAVELER',
            // An unclaimed character stays pending until a player claims it.
            default => strtoupper($current) === 'PENDING' ? 'PENDING' : 'ACTIVE',
        };
    }

    private function releaseFromOwner(User $owner, PlayerXp $tracker, ?Character $character): void
    {
        $name = mb_strtolower(trim($tracker->character_name));
        if ($owner->current_character !== null && mb_strtolower(trim($owner->current_character)) === $name) {
            try {
                // Moves the Wiki/Bailiff balance off the fallen character back to the account.
                app(ActiveCharacterXpService::class)->switch($owner, null);
            } catch (ValidationException $exception) {
                Log::warning('Active character could not be released cleanly; clearing the pointer only.', [
                    'user_id' => $owner->id,
                    'character' => $tracker->character_name,
                    'errors' => $exception->errors(),
                ]);
            }
            $owner->refresh();
            $owner->current_character = null;
        }
        if ($character) {
            foreach (['active_main_character_id', 'active_clerk_character_id'] as $slot) {
                if (Schema::hasColumn('users', $slot) && (int) $owner->$slot === (int) $character->id) {
                    $owner->$slot = null;
                }
            }
        }
        if ($owner->isDirty()) {
            $owner->save();
        }
    }

    private function recordSnapshot(Character $character, string $status): void
    {
        if (! Schema::hasTable('character_graveyard')
            || CharacterGraveyard::where('character_id', $character->id)->exists()) {
            return;
        }
        try {
            app(GraveyardService::class)->recordDeathSnapshot($character, strtoupper($status));
        } catch (\RuntimeException $exception) {
            Log::warning('Death snapshot was not recorded.', [
                'character_id' => $character->id,
                'reason' => $exception->getMessage(),
            ]);
        }
    }
}
