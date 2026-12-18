<?php

namespace App\ValiantShade\Services\Treasury;

use App\Models\Character;
use App\Models\GuildTreasuryDue;
use App\Models\GuildTreasuryEntry;
use App\Models\GuildTreasuryUpkeepPeriod;
use App\Models\PlayerXp;
use App\Models\Quest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The guild treasury book. Balance = quest net + guild income − guild expense − daily upkeep − hero cashouts,
 * the same formula as the "Muhasebe Track" sheet (B1 = D1 + F1 − I1 − M1).
 */
class TreasuryService
{
    public const SOURCE_SHEET = 'sheet_import';
    public const SOURCE_MANUAL = 'manual';

    /**
     * @return array{
     *   quest_income: float, quest_expense: float, quest_net: float,
     *   guild_income: float, guild_expense: float, upkeep: float, expense_total: float,
     *   heroes: float, heroes_unpaid: float, heroes_unpaid_count: int, balance: float, daily_upkeep: float
     * }
     */
    public function summary(?CarbonInterface $at = null): array
    {
        $at ??= now();

        $sums = GuildTreasuryEntry::query()
            ->selectRaw('kind, SUM(amount_sp) as amount, SUM(expense_sp) as expense')
            ->groupBy('kind')
            ->get()
            ->keyBy('kind');

        $questIncome = (float) ($sums[GuildTreasuryEntry::KIND_QUEST]->amount ?? 0);
        $questExpense = (float) ($sums[GuildTreasuryEntry::KIND_QUEST]->expense ?? 0);
        $guildIncome = (float) ($sums[GuildTreasuryEntry::KIND_GUILD_INCOME]->amount ?? 0);
        $guildExpense = (float) ($sums[GuildTreasuryEntry::KIND_GUILD_EXPENSE]->amount ?? 0);
        $heroes = (float) ($sums[GuildTreasuryEntry::KIND_HERO_CASHOUT]->amount ?? 0);
        $upkeep = $this->upkeepCost($at);

        $unpaid = GuildTreasuryEntry::query()
            ->ofKind(GuildTreasuryEntry::KIND_HERO_CASHOUT)
            ->where('is_paid', false)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount_sp), 0) as amount')
            ->first();

        $questNet = $questIncome - $questExpense;
        $expenseTotal = $guildExpense + $upkeep;

        return [
            'quest_income' => round($questIncome, 2),
            'quest_expense' => round($questExpense, 2),
            'quest_net' => round($questNet, 2),
            'guild_income' => round($guildIncome, 2),
            'guild_expense' => round($guildExpense, 2),
            'upkeep' => round($upkeep, 2),
            'expense_total' => round($expenseTotal, 2),
            'heroes' => round($heroes, 2),
            'heroes_unpaid' => round((float) ($unpaid->amount ?? 0), 2),
            'heroes_unpaid_count' => (int) ($unpaid->count ?? 0),
            'balance' => round($questNet + $guildIncome - $expenseTotal - $heroes, 2),
            'daily_upkeep' => (float) ($this->currentUpkeep()?->daily_sp ?? 0),
        ];
    }

    public function upkeepCost(CarbonInterface $at): float
    {
        return round(GuildTreasuryUpkeepPeriod::query()
            ->whereDate('starts_on', '<=', $at)
            ->get()
            ->sum(fn (GuildTreasuryUpkeepPeriod $period) => $period->costUntil($at)), 2);
    }

    public function currentUpkeep(): ?GuildTreasuryUpkeepPeriod
    {
        return GuildTreasuryUpkeepPeriod::query()
            ->whereNull('ends_on')
            ->latest('starts_on')
            ->latest('id')
            ->first();
    }

    /**
     * Changing the rates closes the running period today and opens a new one, so the days already
     * charged keep their old cost.
     *
     * Lines with "ranks" are counted from the Player XP Tracker, whatever count was sent.
     *
     * @param  list<array{label: string, count: float|int, rate: float|int, ranks?: list<string>}>  $lines
     */
    public function updateUpkeep(array $lines, float $multiplier, ?User $user): GuildTreasuryUpkeepPeriod
    {
        $lines = $this->withLiveCounts(array_values(array_map(fn (array $line) => [
            'label' => trim((string) $line['label']),
            'count' => (float) $line['count'],
            'rate' => (float) $line['rate'],
            'ranks' => array_values(array_filter(array_map('trim', (array) ($line['ranks'] ?? [])))),
        ], array_filter($lines, fn (array $line) => trim((string) ($line['label'] ?? '')) !== ''))));

        return DB::transaction(function () use ($lines, $multiplier, $user) {
            $today = GuildTreasuryUpkeepPeriod::today();
            $current = $this->currentUpkeep();

            if ($current && $current->starts_on->toDateString() === $today) {
                // Changed twice on the same day: the earlier version never charged a day.
                $current->update([
                    'lines' => $lines,
                    'multiplier' => $multiplier,
                    'daily_sp' => GuildTreasuryUpkeepPeriod::dailyFor($lines, $multiplier),
                    'created_by' => $user?->id,
                ]);

                return $current->refresh();
            }

            $current?->update(['ends_on' => $today]);

            return GuildTreasuryUpkeepPeriod::create([
                'starts_on' => $today,
                'multiplier' => $multiplier,
                'lines' => $lines,
                'daily_sp' => GuildTreasuryUpkeepPeriod::dailyFor($lines, $multiplier),
                'created_by' => $user?->id,
            ]);
        });
    }

    /**
     * Ranks an upkeep line can be counted from, as in the sheet's COUNTIF over "Player XP Tracker".
     *
     * @return array<string, list<string>> option key => ranks
     */
    public function rankSources(): array
    {
        $sources = ['Inaktif,Gezgin' => ['Inaktif', 'Gezgin'], 'Bailiff' => ['Bailiff']];
        foreach (array_keys(PlayerXp::RANKS) as $rank) {
            $sources[$rank] ??= [$rank];
        }

        return $sources;
    }

    /** How many Player XP Tracker records hold one of these ranks. */
    public function rankCount(array $ranks): int
    {
        return $ranks === [] ? 0 : PlayerXp::query()->whereIn('rank', $ranks)->count();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public function withLiveCounts(array $lines): array
    {
        return array_map(function (array $line) {
            if (! empty($line['ranks'])) {
                $line['count'] = (float) $this->rankCount($line['ranks']);
            }

            return $line;
        }, $lines);
    }

    /**
     * Recounts the lines that follow ranks. If a count changed, today's upkeep starts a new period
     * (earlier days keep their cost); otherwise nothing is written.
     *
     * @return array{changed: bool, daily_before: float, daily_after: float}
     */
    public function syncUpkeepCounts(?User $user = null): array
    {
        $current = $this->currentUpkeep();
        if (! $current) {
            return ['changed' => false, 'daily_before' => 0.0, 'daily_after' => 0.0];
        }

        $lines = $current->lines ?? [];
        $live = $this->withLiveCounts($lines);
        $before = (float) $current->daily_sp;
        if (array_column($live, 'count') == array_column($lines, 'count')) {
            return ['changed' => false, 'daily_before' => $before, 'daily_after' => $before];
        }

        $period = $this->updateUpkeep($live, (float) $current->multiplier, $user);

        return ['changed' => true, 'daily_before' => $before, 'daily_after' => (float) $period->daily_sp];
    }

    /**
     * Searches every month (description and note), like Ctrl+F over the whole sheet.
     *
     * @return array{entries: Collection<int, GuildTreasuryEntry>, total: int, sums: array<string, float>}
     */
    public function search(string $term, ?string $kind = null, int $limit = 300): array
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($term), 'UTF-8')).'%';
        $query = GuildTreasuryEntry::query()
            ->where(fn ($q) => $q->whereRaw("LOWER(description) LIKE ? ESCAPE '!'", [$like])->orWhereRaw("LOWER(notes) LIKE ? ESCAPE '!'", [$like]))
            ->when($kind, fn ($q) => $q->where('kind', $kind));

        $sums = (clone $query)
            ->selectRaw('kind, SUM(amount_sp) as amount, SUM(expense_sp) as expense')
            ->groupBy('kind')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->kind => $row->kind === GuildTreasuryEntry::KIND_QUEST
                ? round((float) $row->amount - (float) $row->expense, 2)
                : round((float) $row->amount, 2)])
            ->all();

        return [
            'entries' => (clone $query)->with('character:id,name')
                ->orderByDesc('period')->orderByRaw('entry_date IS NULL')->orderByDesc('entry_date')->orderBy('position')
                ->limit($limit)->get(),
            'total' => (clone $query)->count(),
            'sums' => $sums,
        ];
    }

    /**
     * Cashouts per hero, highest first. The hero is the linked character, otherwise the words before
     * "cashout" ("Ember Maiden cashout"), otherwise the first word ("Ginis PoSK (2x1lv)" → Ginis).
     *
     * @return Collection<int, array{name: string, count: int, total: float, unpaid: float, last_period: string}>
     */
    public function heroTotals(): Collection
    {
        return GuildTreasuryEntry::query()
            ->ofKind(GuildTreasuryEntry::KIND_HERO_CASHOUT)
            ->where('period', '!=', GuildTreasuryEntry::OPENING_PERIOD)
            ->with('character:id,name')
            ->get(['id', 'period', 'amount_sp', 'description', 'character_id', 'is_paid'])
            ->groupBy(fn (GuildTreasuryEntry $entry) => $this->heroKey($entry))
            ->map(fn (Collection $entries, string $key) => [
                'name' => $entries->first()->character?->name ?? $this->heroName($entries->first()->description),
                'count' => $entries->count(),
                'total' => round($entries->sum(fn ($e) => (float) $e->amount_sp), 2),
                'unpaid' => round($entries->where('is_paid', false)->sum(fn ($e) => (float) $e->amount_sp), 2),
                'last_period' => (string) $entries->max('period'),
            ])
            ->sortByDesc('total')
            ->values();
    }

    private function heroKey(GuildTreasuryEntry $entry): string
    {
        // By name, so linked and unlinked lines of the same hero end up together.
        return $this->key($entry->character?->name ?? $this->heroName($entry->description));
    }

    private function heroName(?string $description): string
    {
        $description = trim((string) $description);
        if ($description === '') {
            return '?';
        }
        if (preg_match('/^(.+?)\s+(?:cashout|cahsout|cashot)\b/iu', $description, $m)) {
            return $m[1];
        }

        return preg_split('/\s+/u', $description)[0];
    }

    /**
     * Every month that has entries, newest first, with its totals.
     *
     * @return Collection<int, array{period: string, label: string, quest_income: float, quest_expense: float, guild_income: float, guild_expense: float, heroes: float, net: float, count: int}>
     */
    public function months(): Collection
    {
        $rows = GuildTreasuryEntry::query()
            ->where('period', '!=', GuildTreasuryEntry::OPENING_PERIOD)
            ->selectRaw('period, kind, COUNT(*) as count, SUM(amount_sp) as amount, SUM(expense_sp) as expense')
            ->groupBy('period', 'kind')
            ->get()
            ->groupBy('period');

        return $rows->map(function (Collection $kinds, string $period) {
            $get = fn (string $kind, string $column = 'amount') => (float) ($kinds->firstWhere('kind', $kind)?->{$column} ?? 0);
            $questIncome = $get(GuildTreasuryEntry::KIND_QUEST);
            $questExpense = $get(GuildTreasuryEntry::KIND_QUEST, 'expense');
            $guildIncome = $get(GuildTreasuryEntry::KIND_GUILD_INCOME);
            $guildExpense = $get(GuildTreasuryEntry::KIND_GUILD_EXPENSE);
            $heroes = $get(GuildTreasuryEntry::KIND_HERO_CASHOUT);

            return [
                'period' => $period,
                'label' => $this->periodLabel($period),
                'quest_income' => $questIncome,
                'quest_expense' => $questExpense,
                'guild_income' => $guildIncome,
                'guild_expense' => $guildExpense,
                'heroes' => $heroes,
                'net' => round($questIncome - $questExpense + $guildIncome - $guildExpense - $heroes, 2),
                'count' => (int) $kinds->sum('count'),
            ];
        })->sortByDesc('period')->values();
    }

    /**
     * Month-end balances for the chart, oldest first, including the daily upkeep charged in each month.
     *
     * @return list<array{period: string, label: string, net: float, upkeep: float, balance: float}>
     */
    public function balanceTrend(?CarbonInterface $at = null): array
    {
        $at ??= now();
        $months = $this->months()->sortBy('period')->values();
        if ($months->isEmpty()) {
            return [];
        }

        $periods = GuildTreasuryUpkeepPeriod::query()->get();
        $upkeepUntil = fn (CarbonInterface $day) => $periods->sum(fn (GuildTreasuryUpkeepPeriod $p) => $p->starts_on->lessThanOrEqualTo($day) ? $p->costUntil($day) : 0);

        $opening = GuildTreasuryEntry::query()
            ->where('period', GuildTreasuryEntry::OPENING_PERIOD)
            ->get()
            ->sum(fn (GuildTreasuryEntry $entry) => $entry->signedAmount());

        $first = Carbon::createFromFormat('Y-m-d', $months->first()['period'].'-01')->startOfDay();
        $balance = $opening - $upkeepUntil($first->copy()->subDay());
        $charged = $upkeepUntil($first->copy()->subDay());

        $trend = [];
        foreach ($months as $month) {
            $end = Carbon::createFromFormat('Y-m-d', $month['period'].'-01')->endOfMonth()->startOfDay();
            if ($end->greaterThan($at)) {
                $end = Carbon::parse($at);
            }
            $chargedUntilEnd = $upkeepUntil($end);
            $monthUpkeep = max(0, $chargedUntilEnd - $charged);
            $charged = max($charged, $chargedUntilEnd);
            $balance += $month['net'] - $monthUpkeep;

            $trend[] = [
                'period' => $month['period'],
                'label' => $month['label'],
                'net' => round($month['net'] - $monthUpkeep, 2),
                'upkeep' => round($monthUpkeep, 2),
                'balance' => round($balance, 2),
            ];
        }

        return $trend;
    }

    /**
     * @return array<string, Collection<int, GuildTreasuryEntry>>
     */
    public function entriesFor(string $period): array
    {
        $entries = GuildTreasuryEntry::query()
            ->inPeriod($period)
            ->with(['quest:id,title', 'character:id,name'])
            ->orderByRaw('entry_date IS NULL')
            ->orderBy('entry_date')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy('kind');

        $grouped = [];
        foreach (GuildTreasuryEntry::KINDS as $kind) {
            $grouped[$kind] = $entries->get($kind, collect());
        }

        return $grouped;
    }

    public function periodLabel(string $period): string
    {
        if ($period === GuildTreasuryEntry::OPENING_PERIOD) {
            return __('Carried over');
        }

        return Carbon::createFromFormat('Y-m-d', $period.'-01')->locale(app()->getLocale())->translatedFormat('F Y');
    }

    /**
     * Writes a parsed sheet into the book. Earlier sheet imports are replaced; manual entries stay.
     *
     * @param  array<string, mixed>  $parsed  TreasurySheetParser::parse()
     * @return array{entries: int, quests_linked: int, characters_linked: int, dues: int, upkeep_daily: float}
     */
    public function importSheet(array $parsed, bool $replace = false): array
    {
        $existing = GuildTreasuryEntry::query()->where('source', self::SOURCE_SHEET)->count();
        if ($existing > 0 && ! $replace) {
            throw new RuntimeException(
                "Kasa defterinde daha önce aktarılmış {$existing} sheet satırı var. Silip yeniden aktarmak için --replace kullanın."
            );
        }

        $questMatcher = $this->questMatcher();
        $characterMatcher = $this->characterMatcher();

        return DB::transaction(function () use ($parsed, $questMatcher, $characterMatcher) {
            GuildTreasuryEntry::query()->where('source', self::SOURCE_SHEET)->delete();

            $now = now();
            $questsLinked = 0;
            $charactersLinked = 0;
            $rows = [];
            foreach ($parsed['entries'] as $entry) {
                $questId = null;
                $characterId = null;
                if ($entry['kind'] === GuildTreasuryEntry::KIND_QUEST) {
                    $questId = $questMatcher($entry['description'], $entry['entry_date']);
                    $questsLinked += $questId ? 1 : 0;
                } elseif ($entry['kind'] === GuildTreasuryEntry::KIND_HERO_CASHOUT) {
                    $characterId = $characterMatcher($entry['description']);
                    $charactersLinked += $characterId ? 1 : 0;
                }

                $rows[] = [
                    'period' => $entry['period'],
                    'entry_date' => $entry['entry_date'],
                    'kind' => $entry['kind'],
                    'amount_sp' => $entry['amount_sp'],
                    'expense_sp' => $entry['expense_sp'],
                    'description' => $entry['description'] !== null ? mb_substr($entry['description'], 0, 500) : null,
                    'notes' => $entry['notes'] ?? null,
                    'quest_id' => $questId,
                    'character_id' => $characterId,
                    'is_paid' => $entry['is_paid'],
                    'source' => self::SOURCE_SHEET,
                    'source_ref' => $entry['source_ref'],
                    'position' => $entry['position'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                GuildTreasuryEntry::query()->insert($chunk);
            }

            // The sheet's daily upkeep becomes the first period, unless rates were already managed here.
            $upkeep = $parsed['upkeep'];
            $sheetPeriod = GuildTreasuryUpkeepPeriod::query()->whereDate('starts_on', $upkeep['starts_on'])->first();
            $daily = GuildTreasuryUpkeepPeriod::dailyFor($upkeep['lines'], $upkeep['multiplier']);
            if ($sheetPeriod) {
                $sheetPeriod->update(['lines' => $upkeep['lines'], 'multiplier' => $upkeep['multiplier'], 'daily_sp' => $daily]);
            } elseif (! GuildTreasuryUpkeepPeriod::query()->exists()) {
                GuildTreasuryUpkeepPeriod::create([
                    'starts_on' => $upkeep['starts_on'],
                    'multiplier' => $upkeep['multiplier'],
                    'lines' => $upkeep['lines'],
                    'daily_sp' => $daily,
                ]);
            }

            GuildTreasuryDue::query()->where('source', self::SOURCE_SHEET)->delete();
            foreach ($parsed['dues'] as $due) {
                GuildTreasuryDue::create($due + ['source' => self::SOURCE_SHEET]);
            }

            return [
                'entries' => count($rows),
                'quests_linked' => $questsLinked,
                'characters_linked' => $charactersLinked,
                'dues' => count($parsed['dues']),
                'upkeep_daily' => $daily,
            ];
        });
    }

    /**
     * Totals a parsed sheet would produce, to compare with the totals printed in the sheet.
     *
     * @param  array<string, mixed>  $parsed
     * @return array{quest_net: float, income: float, expense: float, heroes: float, balance: float, daily_upkeep: float, upkeep: float}
     */
    public function totalsOf(array $parsed, CarbonInterface $at): array
    {
        $sum = fn (string $kind, string $column = 'amount_sp') => array_sum(array_map(
            fn (array $entry) => $entry['kind'] === $kind ? (float) $entry[$column] : 0.0,
            $parsed['entries']
        ));

        $daily = GuildTreasuryUpkeepPeriod::dailyFor($parsed['upkeep']['lines'], $parsed['upkeep']['multiplier']);
        $period = new GuildTreasuryUpkeepPeriod([
            'starts_on' => $parsed['upkeep']['starts_on'],
            'daily_sp' => $daily,
        ]);
        $upkeep = $period->costUntil($at);

        $questNet = $sum(GuildTreasuryEntry::KIND_QUEST) - $sum(GuildTreasuryEntry::KIND_QUEST, 'expense_sp');
        $income = $sum(GuildTreasuryEntry::KIND_GUILD_INCOME);
        $expense = $sum(GuildTreasuryEntry::KIND_GUILD_EXPENSE) + $upkeep;
        $heroes = $sum(GuildTreasuryEntry::KIND_HERO_CASHOUT);

        return [
            'quest_net' => round($questNet, 2),
            'income' => round($income, 2),
            'expense' => round($expense, 2),
            'heroes' => round($heroes, 2),
            'balance' => round($questNet + $income - $expense - $heroes, 2),
            'daily_upkeep' => $daily,
            'upkeep' => $upkeep,
        ];
    }

    /** The character a cashout line such as "Sirius Cashout" belongs to, if the name is unambiguous. */
    public function matchCharacterId(string $text): ?int
    {
        return ($this->characterMatcher())($text);
    }

    /**
     * Matches a sheet quest name to a quest on the site: same title, and the same date when there are several.
     *
     * @return callable(?string, ?string): ?int
     */
    private function questMatcher(): callable
    {
        $quests = Quest::query()->get(['id', 'title', 'quest_date'])
            ->groupBy(fn (Quest $quest) => $this->key($quest->title));

        return function (?string $title, ?string $date) use ($quests): ?int {
            if ($title === null) {
                return null;
            }
            $candidates = $quests->get($this->key($title));
            if (! $candidates) {
                return null;
            }
            if ($candidates->count() === 1) {
                return $candidates->first()->id;
            }
            if ($date !== null) {
                return $candidates->first(fn (Quest $quest) => $quest->quest_date?->toDateString() === $date)?->id;
            }

            return null;
        };
    }

    /**
     * Matches "Sirius Cashout", "Ember Maiden cashout", "Ginis PoSK (2x1lv)" to the character whose name
     * starts the text. The longest matching name wins; names shared by several characters are skipped.
     *
     * @return callable(?string): ?int
     */
    private function characterMatcher(): callable
    {
        $byName = Character::query()->get(['id', 'name'])
            ->filter(fn (Character $character) => trim((string) $character->name) !== '')
            ->groupBy(fn (Character $character) => $this->key($character->name))
            ->filter(fn (Collection $group) => $group->count() === 1)
            ->map(fn (Collection $group) => $group->first()->id);

        $names = $byName->keys()->sortByDesc(fn (string $name) => mb_strlen($name))->values();

        return function (?string $text) use ($byName, $names): ?int {
            if ($text === null) {
                return null;
            }
            $text = $this->key($text);
            foreach ($names as $name) {
                if ($text === $name || str_starts_with($text, $name.' ')) {
                    return $byName[$name];
                }
            }

            return null;
        };
    }

    private function key(?string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''), 'UTF-8');
    }
}
