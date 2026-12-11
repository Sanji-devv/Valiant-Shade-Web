<?php

namespace App\ValiantShade\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Pure re-implementation of the campaign workbook XP formulas (see .agents/xpSystem.md).
 *
 * Every value is calculated with full precision. Callers decide how to store the result.
 * Mission XP, report XP and sessions are derived from the report archive: the GM, the
 * reporter and every other player receive one share and one session, but only the reporter
 * and other players form the divisor. Bailiff, Wiki and inherited (EX) XP are stored inputs.
 */
class ExcelXpCalculator
{
    public const LIVE_STATUSES = ['active', 'inactive', 'traveler'];

    public const SHARED_RANKS = ['Uzman', 'Margrave (U)', 'Temsilci'];

    /** Ranks whose rank XP is deducted from the expert pool (Görev Raporları!CA12:CA16). */
    public const POOL_DEDUCTED_RANKS = ['Kıdemli', 'Üye', 'Clerk', 'Aday', 'Inaktif', 'Gezgin'];

    /** Ranks that are promoted automatically (Aday → Üye → Kıdemli → Uzman). */
    public const PROMOTABLE_RANKS = ['Aday', 'Üye', 'Kıdemli', 'Uzman'];

    public const CLERK_RANK_XP = 3300.0;

    public const DEFAULT_THRESHOLDS = [
        1 => 0, 2 => 1300, 3 => 3300, 4 => 6000, 5 => 10000,
        6 => 15000, 7 => 23000, 8 => 34000, 9 => 50000, 10 => 71000,
        11 => 105000, 12 => 145000, 13 => 210000, 14 => 295000, 15 => 425000,
        16 => 600000, 17 => 850000, 18 => 1200000, 19 => 1700000, 20 => 2400000,
    ];

    /** @var array<int, float> */
    private array $thresholds;

    public function __construct(?array $thresholds = null)
    {
        $thresholds = $thresholds ?: self::DEFAULT_THRESHOLDS;
        ksort($thresholds);
        $this->thresholds = array_map('floatval', $thresholds);
    }

    public static function nameKey(?string $name): string
    {
        return mb_strtolower(trim(str_replace(["\u{200B}", "\u{FEFF}"], '', (string) $name)));
    }

    /**
     * Aggregate the report archive the way the Tracker's COUNTIF/SUMIF columns do.
     *
     * @return array{names: array<string, array{sessions:int, mission:float, report:float}>, gross_xp: float,
     *     guild_xp: float, depot_xp: float, extra_rewards: float, wiki_earned: float, report_count: int}
     */
    public function aggregateReports(array $reports): array
    {
        $names = [];
        $totals = ['gross_xp' => 0.0, 'guild_xp' => 0.0, 'depot_xp' => 0.0, 'extra_rewards' => 0.0,
            'wiki_earned' => 0.0, 'report_count' => 0];
        foreach ($reports as $report) {
            if (! is_array($report)) {
                throw new RuntimeException('The report archive contains an invalid entry.');
            }
            $base = $this->number($report['total_xp'] ?? 0, 'total_xp');
            $guild = $this->number($report['guild_cut'] ?? 0, 'guild_cut');
            $depot = $this->number($report['depo_cut'] ?? 0, 'depo_cut');
            $extra = $this->number($report['extra_reward'] ?? 0, 'extra_reward');
            $share = $this->number($report['avg_reward'] ?? 0, 'avg_reward');
            $reportXp = $this->number($report['rapor_cut'] ?? 0, 'rapor_cut');
            $totals['gross_xp'] += $base + $guild + $depot;
            $totals['guild_xp'] += $guild;
            $totals['depot_xp'] += $depot;
            $totals['extra_rewards'] += $extra;
            $totals['report_count']++;
            if (in_array($report['mq'] ?? null, ['main', 'epic'], true)) {
                $totals['wiki_earned'] += $base / 20;
            }

            $participants = array_merge(
                [$report['gm'] ?? '', $report['reporter'] ?? ''],
                is_array($report['other_players'] ?? null) ? $report['other_players'] : []
            );
            foreach ($participants as $name) {
                $key = self::nameKey($name);
                if ($key === '') {
                    continue;
                }
                $names[$key] ??= ['sessions' => 0, 'mission' => 0.0, 'report' => 0.0];
                $names[$key]['sessions']++;
                $names[$key]['mission'] += $share;
            }
            $reporter = self::nameKey($report['reporter'] ?? '');
            if ($reporter !== '') {
                $names[$reporter]['report'] += $reportXp;
            }
        }

        return ['names' => $names] + $totals;
    }

    /**
     * Calculate every live Tracker row and the pools.
     *
     * @param  array<int, array{id:int|string, name:string, rank:string, bailiff:float|int, wiki:float|int,
     *     inherited:float|int, starting_floor?:float|int}>  $players  live Tracker rows only
     */
    public function calculate(array $reports, array $players): array
    {
        $aggregate = $this->aggregateReports($reports);

        $rows = [];
        foreach ($players as $player) {
            $key = self::nameKey($player['name']);
            $derived = $aggregate['names'][$key] ?? ['sessions' => 0, 'mission' => 0.0, 'report' => 0.0];
            $rows[$player['id']] = [
                'id' => $player['id'],
                'name' => $player['name'],
                'rank' => (string) $player['rank'],
                'sessions' => $derived['sessions'],
                'mission' => $derived['mission'],
                'report' => $derived['report'],
                'bailiff' => $this->number($player['bailiff'] ?? 0, 'bailiff'),
                'wiki' => $this->number($player['wiki'] ?? 0, 'wiki'),
                'inherited' => $player['rank'] === 'Clerk' ? 0.0 : $this->number($player['inherited'] ?? 0, 'inherited'),
                'starting_floor' => $this->number($player['starting_floor'] ?? 0, 'starting_floor'),
            ];
        }

        $bailiff = array_sum(array_column($rows, 'bailiff'));
        $deducted = 0.0;
        foreach ($rows as $id => $row) {
            if (in_array($row['rank'], self::SHARED_RANKS, true)) {
                continue;
            }
            $rows[$id]['rank_xp'] = $this->rankXp($row);
            if (in_array($row['rank'], self::POOL_DEDUCTED_RANKS, true)) {
                $deducted += $rows[$id]['rank_xp'];
            }
        }

        $experts = count(array_filter($rows, fn (array $row) => $row['rank'] === 'Uzman'));
        $pool = $aggregate['gross_xp'] - $aggregate['extra_rewards'] - $bailiff - $deducted;
        $share = $experts > 0 ? $pool / $experts : null;
        foreach ($rows as $id => $row) {
            if (! in_array($row['rank'], self::SHARED_RANKS, true)) {
                continue;
            }
            if ($share === null) {
                throw new RuntimeException('A shared rank exists without an expert pool divisor.');
            }
            $rows[$id]['rank_xp'] = max(
                $share * ($row['rank'] === 'Temsilci' ? 2 : 1),
                $this->startingFloorTopUp($rows[$id])
            );
        }

        foreach ($rows as $id => $row) {
            $total = $row['rank_xp'] + $this->earned($row);
            $rows[$id]['total'] = $total;
            $rows[$id]['level'] = $this->level($total, $row['rank']);
        }

        return [
            'players' => $rows,
            'pool' => [
                'report_xp' => $aggregate['gross_xp'],
                'extra_rewards' => $aggregate['extra_rewards'],
                'bailiff_xp' => $bailiff,
                'rank_xp' => $deducted,
                'expert_count' => $experts,
                'pool' => $pool,
                'share' => $share,
            ],
            'guild_xp' => $aggregate['guild_xp'],
            'guild_level' => $this->level($aggregate['guild_xp']),
            'depot_xp' => $aggregate['depot_xp'],
            'wiki_earned' => $aggregate['wiki_earned'],
            'report_count' => $aggregate['report_count'],
        ];
    }

    /**
     * Calculate, promoting ranks automatically until stable. Never demotes.
     * Aday with two sessions becomes Üye (the workbook's "Hata" hint); otherwise the level decides
     * (2–5 Üye, 6–10 Kıdemli, 11+ Uzman).
     */
    public function calculateWithPromotions(array $reports, array $players, bool $promote = true): array
    {
        $promotions = [];
        for ($pass = 0; $pass < 25; $pass++) {
            $result = $this->calculate($reports, $players);
            if (! $promote) {
                break;
            }
            $changed = false;
            foreach ($players as $index => $player) {
                $row = $result['players'][$player['id']];
                $next = $this->promotedRank($row['rank'], $row['level'], $row['sessions']);
                if ($next !== $row['rank']) {
                    $promotions[$player['id']] = ['from' => $promotions[$player['id']]['from'] ?? $row['rank'], 'to' => $next];
                    $players[$index]['rank'] = $next;
                    $changed = true;
                }
            }
            if (! $changed) {
                break;
            }
        }

        return $result + ['promotions' => $promotions];
    }

    public function promotedRank(string $rank, int $level, int $sessions): string
    {
        $index = array_search($rank, self::PROMOTABLE_RANKS, true);
        if ($index === false) {
            return $rank;
        }
        $target = $level <= 1 ? 0 : ($level <= 5 ? 1 : ($level <= 10 ? 2 : 3));
        if ($sessions >= 2) {
            $target = max($target, 1);
        }

        return self::PROMOTABLE_RANKS[max($index, $target)];
    }

    public function level(float $xp, ?string $rank = null): int
    {
        $level = 1;
        foreach ($this->thresholds as $candidate => $required) {
            if ($xp >= $required) {
                $level = (int) $candidate;
            }
        }
        if ($rank === 'Margrave (U)') {
            $level++;
        }

        return min(20, $level);
    }

    public function threshold(int $level): float
    {
        $level = max(1, $level);
        $result = 0.0;
        foreach ($this->thresholds as $candidate => $required) {
            if ($candidate <= $level) {
                $result = $required;
            }
        }

        return $result;
    }

    public function inactiveFloor(int $sessions): float
    {
        return match (true) {
            $sessions <= 1 => 0.0,
            $sessions <= 3 => 1300.0,
            $sessions <= 5 => 3300.0,
            $sessions <= 7 => 6000.0,
            $sessions <= 9 => 10000.0,
            default => 15000.0,
        };
    }

    /** Tracker column H for a non-shared rank. */
    public function rankXp(array $row): float
    {
        $earned = $this->earned($row);
        $base = $row['bailiff'] + $row['inherited'] + $row['wiki'];
        $baseLevel = $this->level($base);
        $sessions = (int) $row['sessions'];

        $rankXp = match ($row['rank']) {
            'Aday' => 0.0,
            'Clerk' => self::CLERK_RANK_XP,
            'Üye' => max(0.0, $this->threshold(intdiv($sessions + 2 * $baseLevel - 2, 2) + 1) - $earned),
            'Kıdemli', 'Margrave' => max(
                0.0,
                15000 - $earned,
                $this->threshold(intdiv($sessions + ($base < 15000 ? 5 : 0) + 3 * $baseLevel - 3, 3)
                    + ($row['rank'] === 'Margrave' ? 2 : 1)) - $earned
            ),
            default => max(0.0, (in_array($row['rank'], ['Inaktif', 'Gezgin'], true)
                ? $this->inactiveFloor($sessions) : 0.0) - $earned),
        };

        return max($rankXp, $this->startingFloorTopUp($row));
    }

    private function startingFloorTopUp(array $row): float
    {
        if (in_array($row['rank'], ['Inaktif', 'Gezgin', 'Clerk'], true) || $row['starting_floor'] <= 0) {
            return 0.0;
        }

        return max(0.0, $row['starting_floor'] - $this->earned($row));
    }

    private function earned(array $row): float
    {
        return $row['mission'] + $row['report'] + $row['bailiff'] + $row['inherited'] + $row['wiki'];
    }

    private function number(mixed $value, string $field): float
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0) {
            throw new InvalidArgumentException("XP input {$field} must be a finite, nonnegative number.");
        }

        return (float) $value;
    }
}
