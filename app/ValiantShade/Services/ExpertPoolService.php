<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterInfo;
use App\Models\CharacterProfile;
use App\Models\CharacterXp;
use App\Models\GuildSetting;
use App\Models\PlayerXp;
use App\Models\Quest;
use App\Services\CharacterXpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ExpertPoolService
{
    private static int $transactionDepth = 0;

    public function enabled(): bool
    {
        return GuildSetting::get('dynamic_expert_pool_enabled') === '1';
    }

    public function transaction(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            $outermost = self::$transactionDepth === 0;
            if ($outermost && DB::getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [82735481]);
            }
            self::$transactionDepth++;
            try {
                $result = $callback();
                if ($outermost && $this->enabled()) {
                    $this->recalculate(app(QuestReportService::class)->getAllReportsData());
                }

                if ($outermost && $result instanceof PlayerXp && ! $result->trashed()) {
                    $result->refresh();
                }
                return $result;
            } finally {
                self::$transactionDepth--;
            }
        });
    }

    public function recalculate(array $reports): array
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Expert pool recalculation requires a transaction.');
        }
        PlayerXp::whereIn('status', ['active', 'inactive', 'traveler'])->orderBy('id')->lockForUpdate()->get();
        $result = $this->previewRecalculation($reports);
        $xpService = app(CharacterXpService::class);
        foreach ($result['changes'] as $change) {
            $player = PlayerXp::findOrFail($change['id']);
            $oldTotal = $player->rank_xp + $player->mission_xp + $player->report_xp
                + $player->bailiff_xp + $player->extra_xp + $player->bonus_xp + $player->xp_rounding_adjustment;
            if ($oldTotal !== $player->total_xp) {
                throw new RuntimeException('Tracker XP components do not match the total for '.$player->character_name.'.');
            }
            $characters = Character::withTrashed()->where('name', $player->character_name)->lockForUpdate()->get();
            if ($characters->count() > 1 || ($characters->isNotEmpty()
                && ($characters->first()->trashed() || (int) $characters->first()->user_id !== (int) $player->user_id))) {
                throw new RuntimeException('Character identity conflicts with the XP tracker for '.$player->character_name.'.');
            }
            $character = $characters->first();
            if ($character) {
                if (! in_array(strtoupper((string) $character->status), ['ACTIVE', 'PENDING', 'INACTIVE', 'TRAVELER'], true)) {
                    throw new RuntimeException('Character status conflicts with the active XP tracker for '.$player->character_name.'.');
                }
                foreach (['rank_floor_xp' => 'rank_xp', 'quest_xp' => 'mission_xp', 'report_xp' => 'report_xp',
                    'bailiff_xp' => 'bailiff_xp', 'ex_char_xp' => 'extra_xp', 'wiki_xp' => 'bonus_xp',
                    'xp_rounding_adjustment' => 'xp_rounding_adjustment', 'total_xp' => 'total_xp'] as $field => $trackerField) {
                    if ((float) $character->$field !== (float) $player->$trackerField) {
                        throw new RuntimeException('Character XP conflicts with the tracker for '.$player->character_name.'.');
                    }
                }
            }
            $player->rank_xp = $change['after'];
            $player->total_xp = $oldTotal - $change['before'] + $change['after'];
            $player->level = $xpService->calculateLevel($player->total_xp, $player->rank);
            $player->save();
            if (! $character) {
                continue;
            }
            $character->rank_floor_xp = $player->rank_xp;
            $character->total_xp = $player->total_xp;
            $character->current_level = $player->level;
            $character->saveQuietly();
            if (Schema::hasTable('character_xp')) {
                $records = CharacterXp::withTrashed()->where('character_id', $character->id)->lockForUpdate()->get();
                if ($records->count() > 1 || $records->contains(fn ($record) => $record->trashed())) {
                    throw new RuntimeException('Character XP records conflict for '.$player->character_name.'.');
                }
                if ($record = $records->first()) {
                    if ((float) $record->total_xp !== (float) $oldTotal) {
                        throw new RuntimeException('Character XP total conflicts for '.$player->character_name.'.');
                    }
                    $record->total_xp = $player->total_xp;
                    $record->current_level = $player->level;
                    $record->save();
                }
            }
            if (Schema::hasTable('character_profiles')) {
                $profiles = CharacterProfile::withTrashed()->where('character_id', (string) $character->id)
                    ->lockForUpdate()->get();
                if ($profiles->count() > 1 || $profiles->contains(fn ($profile) => $profile->trashed()
                    || (int) $profile->user_id !== (int) $character->user_id
                    || $profile->character_name !== $character->name)) {
                    throw new RuntimeException('Character profile conflicts for '.$player->character_name.'.');
                }
                if ($profile = $profiles->first()) {
                    $sheet = $profile->sheet_data ?? [];
                    if (! is_array($sheet)) {
                        throw new RuntimeException('Character sheet is invalid for '.$player->character_name.'.');
                    }
                    $next = $xpService->nextLevelThreshold($player->total_xp, $player->rank) ?? $player->total_xp;
                    foreach (['currentXp' => $player->total_xp, 'level' => $player->level, 'nextLevelXp' => (float) $next] as $key => $value) {
                        $sheet[$key] = $value;
                        if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
                            $sheet['sheetData'][$key] = $value;
                        }
                    }
                    $profile->level = $player->level;
                    $profile->sheet_data = $sheet;
                    $profile->save();
                    if (Schema::hasTable('character_info')) {
                        CharacterInfo::where('character_id', $character->id)->update([
                            'class_and_level' => $profile->class_name.' '.$player->level,
                        ]);
                    }
                }
            }
        }

        return $result;
    }

    public function advanceRank(PlayerXp $player): string
    {
        $ranks = ['Aday', 'Üye', 'Kıdemli', 'Uzman'];
        $index = array_search($player->rank, $ranks, true);
        if ($index === false || $index === count($ranks) - 1) {
            return $player->rank;
        }
        $xp = app(CharacterXpService::class);
        $direct = $player->mission_xp + $player->report_xp + $player->bailiff_xp
            + $player->extra_xp + $player->bonus_xp + $player->xp_rounding_adjustment;
        while ($index < count($ranks) - 1) {
            $rankXp = $xp->calculateSheetRankXp(
                $ranks[$index], $player->sessions_count, $player->mission_xp + $player->xp_rounding_adjustment,
                $player->report_xp, $player->bailiff_xp, $player->extra_xp, $player->bonus_xp
            );
            $rankXp = max($rankXp, $this->startingFloorAdjustment($player));
            $nextRank = PlayerXp::calculateRankFromLevelAndSessions(
                $xp->calculateLevel($direct + $rankXp, $ranks[$index]), $player->sessions_count
            );
            $nextIndex = array_search($nextRank, $ranks, true);
            if ($nextIndex === false || $nextIndex <= $index) {
                break;
            }
            $index = $nextIndex;
        }

        return $ranks[$index];
    }

    public function preview(array $reports, bool $allowTemporaryNegative = false): array
    {
        $ids = [];
        foreach ($reports as $report) {
            if (! is_array($report)) {
                throw new RuntimeException('The report archive contains an invalid entry.');
            }
            $id = $report['quest_id'] ?? null;
            if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
                || isset($ids[(int) $id])) {
                throw new RuntimeException('Each report must have a unique quest before the expert pool can be calculated.');
            }
            $ids[(int) $id] = $report;
        }

        $quests = Quest::whereIn('id', array_keys($ids))->get()->keyBy('id');
        if ($quests->count() !== count($ids)) {
            throw new RuntimeException('Some reports have no active quest record.');
        }
        $reportXp = 0.0;
        $extra = 0.0;
        foreach ($ids as $id => $report) {
            $quest = $quests->get($id);
            foreach (['total_xp' => 'base_xp', 'guild_cut' => 'guild_cut_xp',
                'depo_cut' => 'depo_fee_xp', 'extra_reward' => 'bonus_pool_xp'] as $source => $column) {
                if (! is_numeric($report[$source] ?? null) || ! is_finite((float) $report[$source])
                    || (float) $report[$source] < 0 || ! is_finite((float) $quest->$column)
                    || (float) $quest->$column < 0
                    || abs((float) $report[$source] - (float) $quest->$column) > 0.001) {
                    throw new RuntimeException('Report and quest pool inputs do not match for quest '.$id.'.');
                }

            }
            $reportXp += $quest->base_xp + $quest->guild_cut_xp + $quest->depo_fee_xp;
            $extra += $quest->bonus_pool_xp;
        }

        $players = PlayerXp::whereIn('status', ['active', 'inactive', 'traveler'])
            ->get(['rank', 'rank_xp', 'bailiff_xp']);
        if ($players->contains(fn (PlayerXp $player) => $player->rank_xp < 0 || $player->bailiff_xp < 0)) {
            throw new RuntimeException('Tracker pool inputs must be nonnegative.');
        }
        $rankSpent = $players->whereIn('rank', ['Kıdemli', 'Üye', 'Clerk', 'Aday', 'Inaktif', 'Gezgin'])
            ->sum('rank_xp');
        $bailiff = $players->sum('bailiff_xp');
        $experts = $players->where('rank', 'Uzman')->count();
        $pool = $reportXp - $extra - $bailiff - $rankSpent;
        if (! is_finite($pool) || (! $allowTemporaryNegative && $experts > 0 && $pool < 0)) {
            throw new RuntimeException('The calculated expert pool is negative or invalid.');
        }

        return [
            'report_xp' => $reportXp,
            'extra_rewards' => $extra,
            'bailiff_xp' => $bailiff,
            'rank_xp' => $rankSpent,
            'expert_count' => $experts,
            'pool' => $pool,
            'share' => $experts > 0 ? $pool / $experts : null,
        ];
    }

    public function previewRecalculation(array $reports): array
    {
        $pool = $this->preview($reports, true);
        $players = PlayerXp::whereIn('status', ['active', 'inactive', 'traveler'])->orderBy('id')->get();
        $xp = app(CharacterXpService::class);
        $spentRanks = ['Kıdemli', 'Üye', 'Clerk', 'Aday', 'Inaktif', 'Gezgin'];
        $sharedRanks = ['Uzman', 'Margrave (U)', 'Temsilci'];
        $planned = [];
        $rankSpent = 0;
        foreach ($players as $player) {
            if (in_array($player->rank, $sharedRanks, true)) {
                continue;
            }
            $planned[$player->id] = $xp->calculateSheetRankXp(
                $player->rank, $player->sessions_count, $player->mission_xp + $player->xp_rounding_adjustment,
                $player->report_xp, $player->bailiff_xp, $player->extra_xp, $player->bonus_xp
            );
            $planned[$player->id] = max($planned[$player->id], $this->startingFloorAdjustment($player));
            if (in_array($player->rank, $spentRanks, true)) {
                $rankSpent += $planned[$player->id];
            }
        }
        $pool['rank_xp'] = $rankSpent;
        $pool['pool'] = $pool['report_xp'] - $pool['extra_rewards'] - $pool['bailiff_xp'] - $rankSpent;
        if (! is_finite($pool['pool']) || ($pool['expert_count'] > 0 && $pool['pool'] < 0)) {
            throw new RuntimeException('The calculated expert pool is negative or invalid.');
        }
        $pool['share'] = $pool['expert_count'] > 0 ? $pool['pool'] / $pool['expert_count'] : null;
        foreach ($players as $player) {
            if (! in_array($player->rank, $sharedRanks, true)) {
                continue;
            }
            if ($pool['share'] === null) {
                throw new RuntimeException('A shared rank exists without an expert pool divisor.');
            }
            $planned[$player->id] = $xp->calculateSheetRankXp(
                $player->rank, $player->sessions_count, $player->mission_xp + $player->xp_rounding_adjustment,
                $player->report_xp, $player->bailiff_xp, $player->extra_xp, $player->bonus_xp, $pool['share']
            );
            $planned[$player->id] = max($planned[$player->id], $this->startingFloorAdjustment($player));
        }
        $changes = [];
        foreach ($players as $player) {
            if ($planned[$player->id] !== $player->rank_xp) {
                $changes[] = ['id' => $player->id, 'name' => $player->character_name,
                    'rank' => $player->rank, 'before' => $player->rank_xp, 'after' => $planned[$player->id]];
            }
        }

        return $pool + ['changes' => $changes];
    }

    public function rankPoolSummary(array $reports): array
    {
        $pool = $this->preview($reports);
        $players = PlayerXp::whereIn('status', ['active', 'inactive', 'traveler'])
            ->get(['rank', 'rank_xp', 'bailiff_xp']);
        $definitions = [
            'Bailiff' => ['Bailiff'],
            'Uzman' => ['Uzman'],
            'Kıdemli' => ['Kıdemli'],
            'Üye' => ['Üye'],
            'Clerk' => ['Clerk'],
            'Aday' => ['Aday'],
            'Inaktif / Gezgin' => ['Inaktif', 'Gezgin'],
        ];
        $rows = [];
        foreach ($definitions as $name => $ranks) {
            $members = $players->whereIn('rank', $ranks);
            $count = $members->count();
            $spent = $name === 'Bailiff' ? $pool['bailiff_xp'] : $members->sum('rank_xp');
            $rows[$name] = [
                'count' => $count,
                'spent' => $spent,
                'average' => $count > 0 ? $spent / $count : null,
            ];
        }

        return ['pool' => $pool, 'rows' => $rows];
    }

    private function startingFloorAdjustment(PlayerXp $player): int
    {
        if (in_array($player->rank, ['Inaktif', 'Gezgin', 'Clerk'], true)) {
            return 0;
        }
        $direct = $player->mission_xp + $player->report_xp + $player->bailiff_xp
            + $player->extra_xp + $player->bonus_xp + $player->xp_rounding_adjustment;

        return max(0, (int) $player->starting_xp_floor - $direct);
    }
}
