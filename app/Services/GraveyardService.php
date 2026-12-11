<?php

namespace App\Services;

use App\Models\Character;
use App\Models\CharacterGraveyard;
use App\Models\CharacterProfile;
use App\Models\CharacterXp;
use App\Models\PlayerXp;
use App\Models\Rank;
use App\Models\User;
use App\ValiantShade\Services\ExpertPoolService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class GraveyardService
{
    public const KIA_RATE = 0.50;

    public const MIA_RATE = 0.90;

    /**
     * Workbook rule (Player XP Tracker column L = SUMIF of every carry-over of the player): only the
     * fallen character's own mission and report XP are reduced by the KIA/MIA rate; XP it had already
     * inherited is passed on in full. Wiki and Bailiff XP belong to the player and are not inherited.
     */
    public function calculateTransferredXp(
        string $cause,
        float $questXp,
        float $reportXp,
        float $wikiXp,
        float $exCharXp,
        float $bailiffXp
    ): array {
        $causeUpper = strtoupper($cause);
        if (! in_array($causeUpper, ['KIA', 'MIA'], true)) {
            throw new InvalidArgumentException('Inheritance cause must be KIA or MIA.');
        }
        foreach ([$questXp, $reportXp, $wikiXp, $exCharXp, $bailiffXp] as $xp) {
            if (! is_finite($xp) || $xp < 0) {
                throw new InvalidArgumentException('XP values must be finite and non-negative.');
            }
        }
        $rate = $causeUpper === 'MIA' ? self::MIA_RATE : self::KIA_RATE;

        $regularPool = $questXp + $reportXp;
        $regularTransferred = floor($regularPool * $rate + 1e-9) + floor($exCharXp);

        return [
            'cause' => $causeUpper,
            'regular_pool' => $regularPool,
            'rate' => $rate,
            'inherited_carried' => floor($exCharXp),
            'regular_transferred' => $regularTransferred,
            'bailiff_xp' => round($bailiffXp, 2),
            'bailiff_rate' => 0.0,
            'bailiff_transferred' => 0.0,
            'transferred_xp' => $regularTransferred,
        ];
    }

    /**
     * Record character death snapshot into character_graveyard table.
     */
    public function recordDeathSnapshot(
        Character $character,
        string $cause,
        ?int $deathQuestId = null
    ): CharacterGraveyard {
        return app(ExpertPoolService::class)->transaction(function () use ($character, $cause, $deathQuestId) {
            $character = Character::whereKey($character->id)->lockForUpdate()->firstOrFail();
            $causeUpper = strtoupper($cause);
            if (CharacterGraveyard::where('character_id', $character->id)->exists()) {
                throw new RuntimeException('This character already has a death snapshot.');
            }

            $calculation = $this->calculateTransferredXp(
                $causeUpper,
                (float) ($character->quest_xp ?? 0.0),
                (float) ($character->report_xp ?? 0.0),
                (float) ($character->wiki_xp ?? 0.0),
                (float) ($character->ex_char_xp ?? 0.0),
                (float) ($character->bailiff_xp ?? 0.0)
            );

            // Update character status
            $character->status = $causeUpper;
            $character->saveQuietly();
            $trackers = PlayerXp::where('character_name', $character->name)->lockForUpdate()->get();
            if ($trackers->count() > 1 || ($trackers->isNotEmpty()
                && (int) $trackers->first()->user_id !== (int) $character->user_id)) {
                throw new RuntimeException('The character XP tracker has an ambiguous owner.');
            }
            if ($tracker = $trackers->first()) {
                $tracker->status = strtolower($causeUpper);
                $tracker->save();
            }

            // Create graveyard record
            return CharacterGraveyard::create([
                'user_id' => $character->user_id,
                'character_id' => $character->id,
                'cause' => $causeUpper,
                'quest_count_at_death' => $character->quests()->count(),
                'quest_xp_at_death' => (float) ($character->quest_xp ?? 0.0),
                'report_xp_at_death' => (float) ($character->report_xp ?? 0.0),
                'transferred_xp' => $calculation['transferred_xp'],
                'death_quest_id' => $deathQuestId,
                'recorded_at' => now(),
            ]);
        });
    }

    public function getInheritableXpForUser(int $userId, string $characterType = 'MAIN', ?int $predecessorId = null): float
    {
        if (strcasecmp($characterType, 'CLERK') === 0) {
            return 0.00;
        }

        if ($predecessorId === null) {
            if (CharacterGraveyard::where('user_id', $userId)->exists()) {
                throw new InvalidArgumentException('Choose an explicit predecessor before applying inheritance.');
            }

            return 0.00;
        }

        $snapshots = CharacterGraveyard::where('user_id', $userId)
            ->where('character_id', $predecessorId)->get();
        if ($snapshots->count() !== 1) {
            throw new InvalidArgumentException('The selected predecessor has no owned death snapshot.');
        }
        $snapshot = $snapshots->first();
        $character = Character::whereKey($predecessorId)->where('user_id', $userId)->first();
        if (! $character || $character->status !== $snapshot->cause
            || (float) $snapshot->quest_xp_at_death !== (float) $character->quest_xp
            || (float) $snapshot->report_xp_at_death !== (float) $character->report_xp) {
            throw new InvalidArgumentException('The predecessor and death snapshot no longer agree.');
        }
        $expected = $this->calculateTransferredXp(
            $snapshot->cause,
            (float) $character->quest_xp,
            (float) $character->report_xp,
            (float) $character->wiki_xp,
            (float) $character->ex_char_xp,
            (float) $character->bailiff_xp
        )['transferred_xp'];
        if ((float) $snapshot->transferred_xp !== $expected) {
            throw new InvalidArgumentException('The predecessor death snapshot requires manual review.');
        }

        return (float) $snapshot->transferred_xp;
    }

    /**
     * Inject transferred inheritance XP to a newly created character.
     * Yeni açılan MAIN karakterin ex_char_xp sütununa seçilen öncülün mirası aktarılır.
     * CLERK karakterler miras alamaz (ex_char_xp = 0).
     */
    public function injectInheritance(Character $newCharacter, ?int $predecessorId = null): Character
    {
        return app(ExpertPoolService::class)->transaction(function () use ($newCharacter, $predecessorId) {
            User::whereKey($newCharacter->user_id)->lockForUpdate()->firstOrFail();
            $character = Character::whereKey($newCharacter->id)->lockForUpdate()->firstOrFail();
            if ((int) $character->user_id !== (int) $newCharacter->user_id) {
                throw new InvalidArgumentException('The successor owner changed; retry the operation.');
            }
            if (strtoupper($character->character_type ?? 'MAIN') === 'CLERK') {
                if ($predecessorId !== null) {
                    throw new InvalidArgumentException('Clerk characters cannot inherit XP.');
                }

                return $character;
            }
            if ($predecessorId === null) {
                $this->getInheritableXpForUser((int) $character->user_id);

                return $character;
            }
            if ($character->inheritance_predecessor_id === $predecessorId) {
                return $character;
            }
            if ($character->inheritance_predecessor_id !== null) {
                throw new InvalidArgumentException('Existing inherited XP cannot be replaced automatically.');
            }
            if ((int) $character->id === $predecessorId) {
                throw new InvalidArgumentException('A character cannot inherit from itself.');
            }
            $predecessor = Character::whereKey($predecessorId)->lockForUpdate()->first();
            if (! $predecessor || (int) $predecessor->user_id !== (int) $character->user_id
                || ! in_array($predecessor->status, ['KIA', 'MIA'], true)) {
                throw new InvalidArgumentException('The selected predecessor must be an owned KIA or MIA character.');
            }
            if (Character::withTrashed()->where('inheritance_predecessor_id', $predecessorId)->exists()) {
                throw new InvalidArgumentException('The selected predecessor has already transferred its inheritance.');
            }
            $ancestor = $predecessor;
            $visited = [];
            while ($ancestor) {
                if ($ancestor->id === $character->id || isset($visited[$ancestor->id])) {
                    throw new InvalidArgumentException('Inheritance cannot contain a cycle.');
                }
                $visited[$ancestor->id] = true;
                $ancestor = $ancestor->inheritance_predecessor_id
                    ? Character::whereKey($ancestor->inheritance_predecessor_id)->lockForUpdate()->firstOrFail()
                    : null;
            }
            if (! CharacterGraveyard::where('character_id', $predecessorId)->exists()) {
                $this->recordDeathSnapshot($predecessor, $predecessor->status);
            }
            $amount = $this->getInheritableXpForUser((int) $character->user_id, 'MAIN', $predecessorId);
            if ((float) $character->ex_char_xp !== 0.0 && (float) $character->ex_char_xp !== $amount) {
                throw new InvalidArgumentException('Existing inherited XP cannot be replaced automatically.');
            }
            $oldTransfer = $this->existingSnapshotTransfer($character);
            $character->inheritance_predecessor_id = $predecessorId;
            $this->setInheritanceAmount($character, (int) $amount);
            $this->propagateInheritance($character, $oldTransfer);

            return $character;
        });
    }

    private function existingSnapshotTransfer(Character $character): ?int
    {
        $snapshots = CharacterGraveyard::where('character_id', $character->id)->lockForUpdate()->get();
        if ($snapshots->isEmpty()) {
            if (Character::withTrashed()->where('inheritance_predecessor_id', $character->id)->exists()) {
                throw new InvalidArgumentException('The linked inheritance chain requires manual review.');
            }

            return null;
        }
        if ($snapshots->count() !== 1) {
            throw new InvalidArgumentException('The character death snapshot requires manual review.');
        }
        if ((float) $snapshots->first()->quest_xp_at_death !== (float) $character->quest_xp
            || (float) $snapshots->first()->report_xp_at_death !== (float) $character->report_xp) {
            throw new InvalidArgumentException('The character death snapshot requires manual review.');
        }

        return (int) $this->getInheritableXpForUser((int) $character->user_id, 'MAIN', (int) $character->id);
    }

    private function propagateInheritance(Character $character, ?int $oldTransfer): void
    {
        $seen = [];
        while ($oldTransfer !== null) {
            if (isset($seen[$character->id])) {
                throw new InvalidArgumentException('Inheritance cannot contain a cycle.');
            }
            $seen[$character->id] = true;
            $snapshot = CharacterGraveyard::where('character_id', $character->id)->lockForUpdate()->firstOrFail();
            $newTransfer = (int) $this->calculateTransferredXp(
                $snapshot->cause, (float) $character->quest_xp, (float) $character->report_xp,
                (float) $character->wiki_xp, (float) $character->ex_char_xp, (float) $character->bailiff_xp
            )['transferred_xp'];
            $snapshot->transferred_xp = $newTransfer;
            $snapshot->save();
            $successor = Character::withTrashed()->where('inheritance_predecessor_id', $character->id)
                ->lockForUpdate()->first();
            if (! $successor) {
                return;
            }
            if ($successor->trashed() || (int) $successor->user_id !== (int) $character->user_id
                || (float) $successor->ex_char_xp !== (float) $oldTransfer) {
                throw new InvalidArgumentException('The linked inheritance chain requires manual review.');
            }
            $nextOldTransfer = $this->existingSnapshotTransfer($successor);
            $this->setInheritanceAmount($successor, $newTransfer);
            $character = $successor;
            $oldTransfer = $nextOldTransfer;
        }
    }

    private function setInheritanceAmount(Character $character, int $amount): void
    {
        $players = PlayerXp::where('character_name', $character->name)->lockForUpdate()->get();
        if ($players->count() !== 1 || (int) $players->first()->user_id !== (int) $character->user_id) {
            throw new InvalidArgumentException('The successor XP record is ambiguous or has a different owner.');
        }
        $player = $players->first();
        if ((float) $player->extra_xp !== (float) $character->ex_char_xp
            || (float) $player->total_xp !== (float) $character->total_xp) {
            throw new InvalidArgumentException('The successor XP records do not agree.');
        }
        $xpRecord = null;
        if (Schema::hasTable('character_xp')) {
            $xpRecords = CharacterXp::withTrashed()->where('character_id', $character->id)->lockForUpdate()->get();
            if ($xpRecords->count() > 1) {
                throw new InvalidArgumentException('The successor XP records are ambiguous.');
            }
            $xpRecord = $xpRecords->first();
            if ($xpRecord) {
                foreach (['total_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'] as $field) {
                    if ((float) $xpRecord->$field !== (float) $character->$field) {
                        throw new InvalidArgumentException('The successor XP records do not agree.');
                    }
                }
            } else {
                $xpRecord = new CharacterXp(['character_id' => $character->id]);
            }
        }
        $delta = $amount - (float) $character->ex_char_xp;
        $character->ex_char_xp = $amount;
        $character->total_xp += $delta;
        $character->current_level = app(CharacterXpService::class)->calculateLevel($character->total_xp, $player->rank);
        $player->extra_xp = $amount;
        $player->total_xp += (int) $delta;
        $player->level = $character->current_level;
        if (! in_array($player->rank, ['Clerk', 'Inaktif', 'Gezgin', 'Margrave', 'Margrave (U)', 'Temsilci'], true)) {
            $player->rank = Character::calculateRankFromLevelAndSessions($player->level, $player->sessions_count);
            if (app(ExpertPoolService::class)->enabled()) {
                $player->rank = app(ExpertPoolService::class)->advanceRank($player);
            }
            $character->rank_id = Rank::where('name', $player->rank)->value('id') ?? $character->rank_id;
        }
        $character->saveQuietly();
        $player->save();
        if ($xpRecord) {
            if ($xpRecord->trashed()) {
                $xpRecord->restore();
            }
            $xpRecord->fill([
                'current_level' => $character->current_level,
                'total_xp' => $character->total_xp,
                'quest_xp' => $character->quest_xp,
                'report_xp' => $character->report_xp,
                'bailiff_xp' => $character->bailiff_xp,
                'ex_char_xp' => $character->ex_char_xp,
                'wiki_xp' => $character->wiki_xp,
            ])->save();
        }
        if (Schema::hasTable('character_profiles')) {
            $profile = CharacterProfile::where('character_id', (string) $character->id)
                ->where('user_id', $character->user_id)->lockForUpdate()->first();
            if ($profile) {
                $sheet = $profile->sheet_data ?? [];
                if (! is_array($sheet)) {
                    throw new InvalidArgumentException('The successor character sheet is invalid.');
                }
                $sheet['level'] = $character->current_level;
                $sheet['currentXp'] = $character->total_xp;
                $next = app(CharacterXpService::class)->nextLevelThreshold($character->total_xp, $player->rank);
                $sheet['nextLevelXp'] = $next ?? $character->total_xp;
                if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
                    $sheet['sheetData']['level'] = $character->current_level;
                    $sheet['sheetData']['currentXp'] = $character->total_xp;
                    $sheet['sheetData']['nextLevelXp'] = $next ?? $character->total_xp;
                }
                $profile->level = $character->current_level;
                $profile->sheet_data = $sheet;
                $profile->save();
            }
        }

    }
}
