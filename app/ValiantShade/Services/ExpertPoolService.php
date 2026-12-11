<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterInfo;
use App\Models\CharacterProfile;
use App\Models\CharacterXp;
use App\Models\GuildSetting;
use App\Models\LevelThreshold;
use App\Models\PlayerXp;
use App\Models\Quest;
use App\Services\CharacterXpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Keeps the live Tracker identical to the campaign workbook (see .agents/xpSystem.md).
 *
 * When dynamic mode is enabled, every XP mutation runs inside transaction(); before commit the
 * whole live Tracker is recalculated from the report archive: sessions, mission XP and report XP
 * (GM included), rank XP, the expert pool and share, totals, levels and automatic promotions.
 * Bailiff, Wiki and inherited (EX) XP remain stored inputs.
 */
class ExpertPoolService
{
    private static int $transactionDepth = 0;

    /** Tracker fields written by the recalculation. */
    public const DERIVED_FIELDS = [
        'rank', 'sessions_count', 'mission_xp', 'report_xp', 'rank_xp', 'extra_xp',
        'xp_rounding_adjustment', 'total_xp', 'level',
    ];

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

    public function calculator(): ExcelXpCalculator
    {
        $thresholds = Schema::hasTable('level_thresholds')
            ? LevelThreshold::orderBy('level')->pluck('required_xp', 'level')->all()
            : [];

        return new ExcelXpCalculator($thresholds ?: PlayerXp::getXpThresholds());
    }

    /**
     * Full workbook calculation for the live Tracker, without writing.
     */
    public function calculate(array $reports, bool $promote = true): array
    {
        $this->assertReportsMatchQuests($reports);
        $players = PlayerXp::whereIn('status', ExcelXpCalculator::LIVE_STATUSES)->orderBy('id')->get();
        $inputs = $players->map(fn (PlayerXp $player) => [
            'id' => $player->id,
            'name' => (string) $player->character_name,
            'rank' => (string) $player->rank,
            'bailiff' => $player->bailiff_xp,
            'wiki' => $player->bonus_xp,
            'inherited' => $player->extra_xp,
            'starting_floor' => $player->starting_xp_floor ?? 0,
        ])->all();
        foreach ($inputs as $input) {
            if ($input['bailiff'] < 0 || $input['wiki'] < 0 || $input['inherited'] < 0) {
                throw new RuntimeException('Tracker pool inputs must be nonnegative.');
            }
        }

        $calculator = $this->calculator();
        $result = $calculator->calculateWithPromotions($reports, $inputs, $promote);
        $result['stored'] = [];
        foreach ($result['players'] as $id => $row) {
            $result['stored'][$id] = $this->storedValues($row, $calculator);
        }
        $result['tracker'] = $players->keyBy('id');

        return $result;
    }

    public function preview(array $reports, bool $allowTemporaryNegative = false): array
    {
        $pool = $this->calculate($reports)['pool'];
        if (! is_finite($pool['pool']) || (! $allowTemporaryNegative && $pool['expert_count'] > 0 && $pool['pool'] < 0)) {
            throw new RuntimeException('The calculated expert pool is negative or invalid.');
        }

        return $pool;
    }

    public function previewRecalculation(array $reports): array
    {
        $result = $this->calculate($reports);
        $pool = $result['pool'];
        if (! is_finite($pool['pool']) || ($pool['expert_count'] > 0 && $pool['pool'] < 0)) {
            throw new RuntimeException('The calculated expert pool is negative or invalid.');
        }

        $changes = [];
        foreach ($result['stored'] as $id => $after) {
            $player = $result['tracker'][$id];
            $fields = [];
            foreach (self::DERIVED_FIELDS as $field) {
                if ((string) $player->$field !== (string) $after[$field]) {
                    $fields[$field] = ['before' => $player->$field, 'after' => $after[$field]];
                }
            }
            if ($fields !== []) {
                $changes[] = [
                    'id' => $id,
                    'name' => $player->character_name,
                    'rank' => $after['rank'],
                    'before' => $player->rank_xp,
                    'after' => $after['rank_xp'],
                    'fields' => $fields,
                ];
            }
        }

        return $pool + [
            'guild_xp' => $result['guild_xp'],
            'guild_level' => $result['guild_level'],
            'wiki_earned' => $result['wiki_earned'],
            'promotions' => $result['promotions'],
            'changes' => $changes,
        ];
    }

    public function recalculate(array $reports): array
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Expert pool recalculation requires a transaction.');
        }
        PlayerXp::whereIn('status', ExcelXpCalculator::LIVE_STATUSES)->orderBy('id')->lockForUpdate()->get();
        $result = $this->previewRecalculation($reports);
        $conflicts = [];
        foreach ($result['changes'] as $change) {
            $player = PlayerXp::findOrFail($change['id']);
            foreach ($change['fields'] as $field => $values) {
                $player->$field = $values['after'];
            }
            $player->save();
            if ($conflict = $this->syncCharacter($player, array_key_exists('rank', $change['fields']))) {
                $conflicts[] = $conflict;
            }
        }
        if ($conflicts !== []) {
            Log::warning('Tracker XP was recalculated but some characters could not be synchronized.', ['conflicts' => $conflicts]);
        }

        return $result + ['conflicts' => $conflicts];
    }

    /**
     * Highest automatic rank for a Tracker row's current stored components (Aday → Üye → Kıdemli → Uzman).
     */
    public function advanceRank(PlayerXp $player): string
    {
        $calculator = $this->calculator();
        $rank = (string) $player->rank;
        for ($step = 0; $step < 4; $step++) {
            if (! in_array($rank, ExcelXpCalculator::PROMOTABLE_RANKS, true) || $rank === 'Uzman') {
                break;
            }
            $row = [
                'rank' => $rank,
                'sessions' => (int) $player->sessions_count,
                'mission' => max(0, $player->mission_xp + min(0, $player->xp_rounding_adjustment)),
                'report' => max(0, $player->report_xp),
                'bailiff' => max(0, $player->bailiff_xp),
                'inherited' => max(0, $player->extra_xp),
                'wiki' => max(0, $player->bonus_xp),
                'starting_floor' => max(0, (int) ($player->starting_xp_floor ?? 0)),
            ];
            $earned = $row['mission'] + $row['report'] + $row['bailiff'] + $row['inherited'] + $row['wiki'];
            $level = $calculator->level($calculator->rankXp($row) + $earned, $rank);
            $next = $calculator->promotedRank($rank, $level, $row['sessions']);
            if ($next === $rank) {
                break;
            }
            $rank = $next;
        }

        return $rank;
    }

    public function rankPoolSummary(array $reports): array
    {
        $result = $this->calculate($reports);
        $pool = $result['pool'];
        if (! is_finite($pool['pool']) || ($pool['expert_count'] > 0 && $pool['pool'] < 0)) {
            throw new RuntimeException('The calculated expert pool is negative or invalid.');
        }
        $definitions = [
            'Bailiff' => ['Bailiff'],
            'Uzman' => ['Uzman'],
            'Kıdemli' => ['Kıdemli'],
            'Üye' => ['Üye'],
            'Clerk' => ['Clerk'],
            'Aday' => ['Aday'],
            'Inaktif / Gezgin' => ['Inaktif', 'Gezgin'],
        ];
        $players = collect($result['players']);
        $rows = [];
        foreach ($definitions as $name => $ranks) {
            $members = $players->filter(fn (array $row) => in_array($row['rank'], $ranks, true));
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

    /**
     * Convert one exact workbook row into integer Tracker storage. Components are rounded and the
     * rounding residue goes into xp_rounding_adjustment so total_xp is the exact total rounded to the
     * nearest XP, rounded up for shared ranks, and rounded down when rounding up would cross a level
     * threshold the workbook has not reached.
     */
    private function storedValues(array $row, ExcelXpCalculator $calculator): array
    {
        // Shared ranks round up (campaign decision); everyone else rounds to the nearest XP.
        $shared = in_array($row['rank'], ExcelXpCalculator::SHARED_RANKS, true);
        $mission = (int) round($row['mission']);
        $report = (int) round($row['report']);
        $rankXp = (int) ($shared ? ceil($row['rank_xp'] - 1e-9) : round($row['rank_xp']));
        $inherited = (int) round($row['inherited']);
        $total = (int) ($shared ? ceil($row['total'] - 1e-9) : round($row['total']));
        if ($calculator->level($total, $row['rank']) !== $row['level']) {
            $total = (int) floor($row['total']);
        }
        $components = $rankXp + $mission + $report + (int) round($row['bailiff']) + $inherited + (int) round($row['wiki']);

        return [
            'rank' => $row['rank'],
            'sessions_count' => $row['sessions'],
            'mission_xp' => $mission,
            'report_xp' => $report,
            'rank_xp' => $rankXp,
            'extra_xp' => $inherited,
            'xp_rounding_adjustment' => $total - $components,
            'total_xp' => $total,
            'level' => $row['level'],
        ];
    }

    /**
     * Mirror the Tracker's derived values onto its character, XP record and sheet.
     * Returns a conflict description instead of throwing so one bad link cannot block the guild.
     */
    private function syncCharacter(PlayerXp $player, bool $rankChanged): ?array
    {
        $characters = Character::withTrashed()->where('name', $player->character_name)->lockForUpdate()->get();
        if ($characters->isEmpty()) {
            return null;
        }
        $character = $characters->first();
        if ($characters->count() > 1 || $character->trashed()
            || ($player->user_id && (int) $character->user_id !== (int) $player->user_id)
            || ! in_array(strtoupper((string) $character->status), ['ACTIVE', 'PENDING', 'INACTIVE', 'TRAVELER'], true)) {
            return ['player_xp_id' => $player->id, 'name' => $player->character_name];
        }

        $character->rank_floor_xp = $player->rank_xp;
        $character->quest_xp = $player->mission_xp;
        $character->report_xp = $player->report_xp;
        $character->ex_char_xp = $player->extra_xp;
        $character->xp_rounding_adjustment = $player->xp_rounding_adjustment;
        $character->total_xp = $player->total_xp;
        $character->current_level = $player->level;
        if ($rankChanged && in_array($player->rank, ExcelXpCalculator::PROMOTABLE_RANKS, true)
            && strtoupper((string) $character->character_type) !== 'CLERK') {
            $character->rank_id = app(ActiveCharacterXpService::class)->rankForName($player->rank)->id;
        }
        $character->saveQuietly();

        if (Schema::hasTable('character_xp')) {
            $record = CharacterXp::where('character_id', $character->id)->lockForUpdate()->first();
            if ($record) {
                $record->fill([
                    'total_xp' => $player->total_xp,
                    'current_level' => $player->level,
                    'quest_xp' => $player->mission_xp,
                    'report_xp' => $player->report_xp,
                    'ex_char_xp' => $player->extra_xp,
                ])->save();
            }
        }

        if (Schema::hasTable('character_profiles')) {
            $xpService = app(CharacterXpService::class);
            $profiles = CharacterProfile::where('character_id', (string) $character->id)->lockForUpdate()->get();
            foreach ($profiles as $profile) {
                $sheet = $profile->sheet_data ?? [];
                if (! is_array($sheet)) {
                    continue;
                }
                $next = $xpService->nextLevelThreshold($player->total_xp, $player->rank) ?? $player->total_xp;
                foreach (['currentXp' => $player->total_xp, 'level' => $player->level, 'nextLevelXp' => (float) $next] as $key => $value) {
                    $sheet[$key] = $value;
                    if (isset($sheet['sheetData']) && is_array($sheet['sheetData'])) {
                        $sheet['sheetData'][$key] = $value;
                    }
                }
                $profile->level = $player->level;
                if ($rankChanged) {
                    $profile->rank = $player->rank;
                }
                $profile->sheet_data = $sheet;
                $profile->save();
                if (Schema::hasTable('character_info')) {
                    CharacterInfo::where('character_id', $character->id)->update([
                        'class_and_level' => trim($profile->class_name.' '.$player->level),
                    ]);
                }
            }
        }

        return null;
    }

    private function assertReportsMatchQuests(array $reports): void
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
        }
    }
}
