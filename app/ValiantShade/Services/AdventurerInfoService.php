<?php

namespace App\ValiantShade\Services;

use App\Models\GuildBailiff;
use App\Models\GuildSetting;
use App\Models\LevelThreshold;
use App\Models\PlayerXp;
use Illuminate\Support\Collection;

class AdventurerInfoService
{
    /**
     * Static Master Sheet Guild Level Data.
     */
    public function getGuildLevelInfo(): array
    {
        if (app(ExpertPoolService::class)->enabled()) {
            $guild = app(QuestReportService::class)->getGuildPoolData()['guild_xp'];
            $currentPoints = max(0, ($guild['total'] - $guild['base']) / 100);
            $nextLevelPoints = $guild['remaining'];
            $total = $currentPoints + $nextLevelPoints;

            return [
                'level' => $guild['level'],
                'next_level_points' => $nextLevelPoints,
                'current_points' => $currentPoints,
                'progress_percent' => $total > 0 ? round($currentPoints / $total * 100, 1) : 100,
                'dynamic' => true,
            ];
        }

        $level = 12;
        $nextLevelPoints = 546;
        $currentPoints = 454;

        // Attempt to read from DB if table exists, otherwise static default
        try {
            if (class_exists(GuildSetting::class)) {
                $level = (int) GuildSetting::get('guild_level', 12);
                $nextLevelPoints = (int) GuildSetting::get('next_level_points', 546);
                $currentPoints = (int) GuildSetting::get('current_level_points', 454);
            }
        } catch (\Throwable $e) {
            // Fall back to static master values
        }

        $totalLevelTarget = $currentPoints + $nextLevelPoints;
        $progressPercent = $totalLevelTarget > 0 ? round(($currentPoints / $totalLevelTarget) * 100, 1) : 45.4;

        return [
            'level' => $level,
            'next_level_points' => $nextLevelPoints,
            'current_points' => $currentPoints,
            'progress_percent' => $progressPercent,
        ];
    }

    /**
     * Static Bailiff Council (7 Officers from Columns S-U in Master Sheet).
     */
    public function getBailiffCouncil(): Collection
    {
        return GuildBailiff::orderBy('order_index')->get();
    }

    /**
     * Static Rank Pools and Averages table matching Google Sheet screenshot.
     */
    public function getRankPoolsAndAverages(): array
    {
        $expertPool = app(ExpertPoolService::class);
        if ($expertPool->enabled()) {
            $summary = $expertPool->rankPoolSummary(app(QuestReportService::class)->getAllReportsData());
            $styles = [
                'Bailiff' => ['primary', 'bg-label-primary'],
                'Uzman' => ['success', 'bg-label-success'],
                'Kıdemli' => ['warning', 'bg-label-warning'],
                'Üye' => ['info', 'bg-label-info'],
                'Clerk' => ['secondary', 'bg-label-secondary'],
                'Aday' => ['dark', 'bg-label-dark'],
                'Inaktif / Gezgin' => ['danger', 'bg-label-danger'],
            ];
            $rows = [];
            foreach ($summary['rows'] as $name => $row) {
                $rows[] = [
                    'rank' => $name === 'Inaktif / Gezgin' ? 'Inaktif/Gezgin' : $name,
                    'pool' => $row['spent'],
                    'average' => $row['average'],
                    'members_count' => $row['count'],
                    'color' => $styles[$name][0],
                    'badge' => $styles[$name][1],
                ];
            }

            return [
                'rows' => $rows,
                'total_pool' => array_sum(array_column($rows, 'pool')),
                'total_members' => array_sum(array_column($rows, 'members_count')),
            ];
        }

        $pools = [
            [
                'rank' => 'Bailiff',
                'pool' => 176112.50,
                'average' => 35222.50,
                'members_count' => 5,
                'color' => 'primary',
                'badge' => 'bg-label-primary',
            ],
            [
                'rank' => 'Uzman',
                'pool' => 1972006.77,
                'average' => 98600.34,
                'members_count' => 20,
                'color' => 'success',
                'badge' => 'bg-label-success',
            ],
            [
                'rank' => 'Kıdemli',
                'pool' => 512436.29,
                'average' => 22279.84,
                'members_count' => 23,
                'color' => 'warning',
                'badge' => 'bg-label-warning',
            ],
            [
                'rank' => 'Üye',
                'pool' => 29091.43,
                'average' => 1385.31,
                'members_count' => 21,
                'color' => 'info',
                'badge' => 'bg-label-info',
            ],
            [
                'rank' => 'Clerk',
                'pool' => 201300.00,
                'average' => 3300.00,
                'members_count' => 61,
                'color' => 'secondary',
                'badge' => 'bg-label-secondary',
            ],
            [
                'rank' => 'Aday',
                'pool' => 0.00,
                'average' => 0.00,
                'members_count' => 280,
                'color' => 'dark',
                'badge' => 'bg-label-dark',
            ],
            [
                'rank' => 'Inaktif/Gezgin',
                'pool' => 571095.51,
                'average' => 5239.41,
                'members_count' => 229,
                'color' => 'danger',
                'badge' => 'bg-label-danger',
            ],
        ];

        $totalPool = array_sum(array_column($pools, 'pool'));

        return [
            'rows' => $pools,
            'total_pool' => $totalPool,
            'total_members' => array_sum(array_column($pools, 'members_count')),
        ];
    }

    /**
     * Live adventurer roster. Uses the same source as the XP Tracker page (player_xps): every record
     * that is not KIA/MIA/retired, in the Tracker's order, including unclaimed characters.
     */
    public function getAdventurersRoster(array $filters = []): Collection
    {
        $thresholds = LevelThreshold::orderBy('level')->pluck('required_xp', 'level')->all();
        if ($thresholds === []) {
            $thresholds = PlayerXp::getXpThresholds();
        }

        $query = PlayerXp::query()
            ->whereNotIn('status', [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA, PlayerXp::STATUS_RETIRED]);
        if (! empty($filters['search'])) {
            $like = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('character_name', $like, $term)->orWhere('player_name', $like, $term));
        }
        if (! empty($filters['rank'])) {
            $query->where('rank', $filters['rank']);
        }
        if (! empty($filters['level'])) {
            $query->where('level', (int) $filters['level']);
        }

        return $query->orderByDesc('level')->orderByDesc('total_xp')->orderBy('id')->get()
            ->map(function (PlayerXp $player) use ($thresholds) {
                $xp = (float) $player->total_xp;
                $level = max(1, (int) $player->level);
                $currentBase = $thresholds[$level] ?? 0;
                $nextTarget = $level >= 20 ? null : ($thresholds[$level + 1] ?? null);
                if ($level < 20 && $nextTarget === null) {
                    throw new \RuntimeException('The next XP threshold is not configured.');
                }
                $span = $nextTarget === null ? 0 : max(1, $nextTarget - $currentBase);
                $currentInLevel = max(0, $xp - $currentBase);
                $percent = $nextTarget === null ? 100 : min(100, round(($currentInLevel / $span) * 100, 1));
                $remaining = $nextTarget === null ? 0 : max(0, $nextTarget - $xp);
                $rankName = $player->rank ?: 'Aday';

                return (object) [
                    'id' => $player->id,
                    'character_name' => $player->character_name,
                    'player_name' => $player->player_name,
                    'rank' => $rankName,
                    'status' => $player->status,
                    'level' => $level,
                    'effective_level' => $level,
                    'total_xp' => $xp,
                    'sessions_count' => (int) $player->sessions_count,
                    'rank_badge' => match ($rankName) {
                        'Bailiff' => 'bg-label-primary',
                        'Uzman' => 'bg-label-success',
                        'Kıdemli' => 'bg-label-warning',
                        'Üye' => 'bg-label-info',
                        'Inaktif' => 'bg-label-danger',
                        'Gezgin' => 'bg-label-dark',
                        default => 'bg-label-secondary',
                    },
                    'progress_percent' => $percent,
                    'next_level_xp' => $nextTarget,
                    'progress_label' => $nextTarget === null ? number_format($xp).' XP' : number_format($xp).' / '.number_format($nextTarget).' XP',
                    'xp_progress' => [
                        'current_xp' => $xp,
                        'current_level_base' => $currentBase,
                        'next_level_xp' => $nextTarget,
                        'current_in_level' => $currentInLevel,
                        'needed_for_level' => $span,
                        'percent' => $percent,
                        'remaining_xp' => $remaining,
                        'is_max' => $nextTarget === null,
                    ],
                ];
            });
    }

    /**
     * Characters with an allowance, highest first.
     */
    public function getAllowances(array $filters = []): array
    {
        $query = \App\Models\Character::where('allowance_sp', '>', 0)->with('rank')->orderByDesc('allowance_sp');
        if (! empty($filters['search'])) {
            $like = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('name', $like, "%{$filters['search']}%");
        }
        if (! empty($filters['rank'])) {
            $query->whereHas('rank', fn ($rank) => $rank->where('name', $filters['rank']));
        }
        if (! empty($filters['level'])) {
            $query->where('current_level', (int) $filters['level']);
        }

        $items = $query->get()->map(function (\App\Models\Character $character): object {
            $rank = $character->rank?->name ?? 'Aday';
            $level = max(1, (int) $character->current_level);

            return (object) [
                'character_name' => $character->name,
                'allowance_sp' => (float) $character->allowance_sp,
                'gp_equivalent' => round((float) $character->allowance_sp / 10, 1),
                'rank' => $rank,
                'level' => $level,
                'effective_level' => $level,
                'badge' => match ($rank) {
                    'Uzman' => 'bg-label-success',
                    'Kıdemli' => 'bg-label-warning',
                    default => 'bg-label-secondary',
                },
            ];
        })->toBase();
        $total = $items->sum('allowance_sp');
        $top = $items->first();

        return [
            'items' => $items,
            'total_sp' => $total,
            'total_gp' => round($total / 10, 1),
            'average_sp' => $items->isEmpty() ? 0 : round($total / $items->count(), 1),
            'count' => $items->count(),
            'top_earner' => [
                'name' => $top->character_name ?? '-',
                'allowance_sp' => $top->allowance_sp ?? 0,
                'rank' => $top->rank ?? '-',
                'level' => $top->level ?? 0,
            ],
        ];
    }

    /**
     * Valuable armory & vault items summary (Columns J-Q).
     */
    public function getValuableInventorySummary(): array
    {
        $items = \App\Models\GuildVaultItem::orderBy('id')->get()->map(function (\App\Models\GuildVaultItem $item): object {
            $resale = (float) ($item->market_value_sp ?: $item->total_price_sp * 0.55);

            return (object) [
                'name' => $item->item_name,
                'quality' => $item->quality,
                'type' => $item->item_type,
                'quantity' => max(1, (int) $item->quantity),
                'unit_price' => (float) $item->unit_price_sp,
                'total_price' => (float) $item->total_price_sp,
                'resale_price' => $resale,
                'gp_value' => round($resale / 10, 1),
            ];
        })->toBase();

        return [
            'items' => $items,
            'total_worth_sp' => $items->sum('resale_price'),
            'total_gp' => round($items->sum('gp_value'), 1),
            'total_items_count' => $items->sum('quantity'),
        ];
    }

    /**
     * Update a character's allowance (SP).
     */
    public function updateAllowance(string $characterName, int $allowanceSp): object
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($characterName, $allowanceSp): object {
            $allowance = max(0, $allowanceSp);
            $tracker = PlayerXp::where('character_name', $characterName)->first();
            $characters = \App\Models\Character::where('name', $characterName)->lockForUpdate()->get();
            if (! $tracker && $characters->isEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'character' => __('Create the character XP record before changing its allowance.'),
                ]);
            }
            $tracker?->update(['allowance_sp' => $allowance]);
            // The page lists the allowance of the character record.
            if ($characters->count() === 1) {
                $characters->first()->allowance_sp = $allowance;
                $characters->first()->saveQuietly();
            }

            return $tracker ?? $characters->first();
        });
    }

    /**
     * Update Bailiff council officer.
     */
    public function updateBailiff(int $id, array $data): object
    {
        $bailiff = GuildBailiff::findOrFail($id);
        $bailiff->update($data);

        return $bailiff;
    }

    /**
     * Update Guild level setting.
     */
    public function updateGuildLevel(int $level, int $nextLevelPoints): void
    {
        GuildSetting::set('guild_level', $level);
        GuildSetting::set('next_level_points', $nextLevelPoints);
    }

    /**
     * Administrator action: takes the guild level and the Bailiff council from the workbook again.
     * Characters, allowances and an existing vault are not changed. Nothing is lost if the workbook is missing.
     */
    public function resetToDefaults(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function (): void {
            GuildSetting::whereIn('key', ['guild_level', 'next_level_points', 'current_level_points'])->delete();
            GuildBailiff::query()->delete();
            (new \Database\Seeders\AdventurerInfoSeeder)->run();
            if (GuildBailiff::doesntExist()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'reset' => __('The workbook export was not found on the server. Nothing was changed.'),
                ]);
            }
        });
    }

    public function resetToExcelDefaults(): void
    {
        $this->resetToDefaults();
    }
}

// Backward compatibility alias
if (!class_exists('App\ValiantShade\Services\MaceraciInfoService', false)) {
    class_alias(AdventurerInfoService::class, 'App\ValiantShade\Services\MaceraciInfoService');
}
