<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterXp;
use App\Models\PlayerXp;
use App\Models\Rank;
use App\Models\User;
use App\Models\UserXp;
use App\Services\GraveyardService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registers a player's new character from a quest report and works out its starting level.
 *
 * Same rule as the Discord bot's !kia / !mia and Tracker column L: the player's fallen characters pass on
 * 50% (KIA) or 90% (MIA and retired) of their own mission + report XP, and Bailiff and Wiki XP move over
 * in full. A Clerk inherits nothing and starts with 3,300 rank XP.
 */
class NewCharacterService
{
    public const RANKS = ['Aday', 'Üye', 'Kıdemli', 'Uzman', 'Clerk'];

    /** What can happen to the player's previous character. */
    public const FATES = [PlayerXp::STATUS_KIA, PlayerXp::STATUS_MIA, PlayerXp::STATUS_RETIRED];

    public function findPlayer(?string $name): ?User
    {
        $key = ExcelXpCalculator::nameKey($name);
        if ($key === '') {
            return null;
        }
        $matches = User::get()->filter(fn (User $user) => ExcelXpCalculator::nameKey($user->display_name) === $key);
        if ($matches->count() > 1) {
            $withCharacters = PlayerXp::whereIn('user_id', $matches->modelKeys())->distinct()->pluck('user_id')->all();
            $matches = $matches->filter(fn (User $user) => in_array($user->id, $withCharacters));
            if ($matches->count() !== 1) {
                throw ValidationException::withMessages(['new_characters' => __('More than one account is named :name.', ['name' => $name])]);
            }
        }

        return $matches->first();
    }

    /**
     * Starting XP, rank and level of a new character, without writing anything.
     *
     * @param  array<int, string>  $fates  tracker id => kia|mia|retired for characters that end with this report
     */
    public function plan(?User $player, ?string $rank = null, array $fates = []): array
    {
        $clerk = $rank === 'Clerk';
        $trackers = $player ? PlayerXp::where('user_id', $player->id)->orderBy('id')->get() : collect();
        $living = $trackers->reject(fn (PlayerXp $row) => in_array($row->status, self::FATES, true));
        $ended = $trackers->diff($living)->concat($living->filter(fn (PlayerXp $row) => isset($fates[$row->id])));
        $remaining = $living->reject(fn (PlayerXp $row) => isset($fates[$row->id]));

        $inherited = $clerk ? 0 : $this->inheritedXp($ended, $fates);
        [$bailiff, $wiki] = $clerk ? [0, 0] : $this->balance($player, $ended, $remaining);

        $pool = app(ExpertPoolService::class);
        $calculator = $pool->calculator();
        $row = ['sessions' => 0, 'mission' => 0, 'report' => 0, 'bailiff' => $bailiff, 'wiki' => $wiki,
            'inherited' => $inherited, 'starting_floor' => 0];
        $base = $bailiff + $wiki + $inherited;
        $rank = in_array($rank, self::RANKS, true) ? $rank : 'Aday';
        do {
            $current = $rank;
            $rankXp = $current === 'Uzman'
                ? $this->expertShare($living->filter(fn (PlayerXp $item) => isset($fates[$item->id])))
                : $calculator->rankXp(['rank' => $current] + $row);
            $level = $calculator->level($base + $rankXp, $current);
            $rank = $calculator->promotedRank($current, $level, 0);
        } while ($rank !== $current);

        return [
            'rank' => $rank,
            'level' => $level,
            'total_xp' => (int) round($base + $rankXp),
            'rank_xp' => (int) round($rankXp),
            'inherited_xp' => $inherited,
            'bailiff_xp' => $bailiff,
            'wiki_xp' => $wiki,
            'living' => $living->map(fn (PlayerXp $row) => [
                'id' => $row->id,
                'name' => $row->character_name,
                'rank' => $row->rank,
                'level' => $row->level,
                'same_slot' => CharacterAssignmentService::occupiesSlot($row) && ($row->rank === 'Clerk') === $clerk,
            ])->values()->all(),
        ];
    }

    /**
     * Must run inside the report transaction, before the report looks its participants up.
     *
     * @param  array<int, array{name:string, player?:?string, rank?:?string, fates?:array<int, string>}>  $entries
     * @param  array<int, string>  $partyNames
     */
    public function register(array $entries, array $partyNames): void
    {
        $party = array_map(ExcelXpCalculator::nameKey(...), $partyNames);
        foreach ($entries as $entry) {
            $name = trim($entry['name']);
            $playerName = trim((string) ($entry['player'] ?? ''));
            $rank = $entry['rank'] ?? null;
            $fates = $entry['fates'] ?? [];
            if ($playerName === '') {
                throw ValidationException::withMessages(['new_characters' => __('Enter the player of :name.', ['name' => $name])]);
            }
            $key = ExcelXpCalculator::nameKey($name);
            if (! in_array($key, $party, true)) {
                throw ValidationException::withMessages(['new_characters' => __(':name is not in the party.', ['name' => $name])]);
            }
            $indexes = app(QuestReportXpLinkService::class)->indexes();
            $unclaimed = $indexes['players']->get($key, collect());
            if ($unclaimed->count() === 1 && app(CharacterAssignmentService::class)->unclaimedNames()
                ->contains(fn (string $known) => ExcelXpCalculator::nameKey($known) === $key)) {
                // Registered earlier without a known player: complete that record and keep its XP.
                $player = $this->findPlayer($playerName) ?? $this->createPlayer($playerName);
                app(CharacterAssignmentService::class)->assign($unclaimed->first()->id, $player, $rank, true);

                continue;
            }
            if ($indexes['characters']->has($key) || $indexes['players']->has($key)) {
                throw ValidationException::withMessages(['new_characters' => __(':name is already registered.', ['name' => $name])]);
            }

            $player = $this->findPlayer($playerName);
            if ($player) {
                User::whereKey($player->id)->lockForUpdate()->firstOrFail();
            }
            $this->endCharacters($player, $fates, $party);
            $player?->refresh();
            $plan = $this->plan($player, $rank);
            // A second living Main or Clerk is allowed here; the XP Tracker asks administrators to resolve it.
            $player ??= $this->createPlayer($playerName);
            if ($plan['bailiff_xp'] || $plan['wiki_xp']) {
                $this->clearMovedBalance($player);
            }
            $this->create($player, $name, $plan);
        }
    }

    /** Bot and Tracker rule; an XP value corrected by hand on a fallen character is never lost. */
    private function inheritedXp(Collection $ended, array $fates): int
    {
        $sum = 0.0;
        $highest = 0.0;
        foreach ($ended as $row) {
            $rate = ($fates[$row->id] ?? $row->status) === PlayerXp::STATUS_KIA
                ? GraveyardService::KIA_RATE
                : GraveyardService::MIA_RATE;
            $own = ($row->mission_xp + $row->report_xp) * $rate;
            $sum += $own;
            $highest = max($highest, $row->extra_xp + $own);
        }

        return (int) floor(max($sum, $highest) + 1e-9);
    }

    /** Bailiff and Wiki belong to the player; they stay put while another living character holds them. */
    private function balance(?User $player, Collection $ended, Collection $remaining): array
    {
        if (! $player || $remaining->contains(fn (PlayerXp $row) => $row->bailiff_xp > 0 || $row->bonus_xp > 0)) {
            return [0, 0];
        }
        $account = UserXp::where('user_id', $player->id)->first();
        if ($account && $account->bailiff_xp !== null) {
            return [(int) $account->bailiff_xp, (int) $account->wiki_xp];
        }

        return [(int) $ended->sum('bailiff_xp'), (int) $ended->sum('bonus_xp')];
    }

    /** Pool share of one more expert, after the $ending characters have left the pool. */
    public function expertShare(?Collection $ending = null): float
    {
        $pool = app(ExpertPoolService::class);
        if (! $pool->enabled()) {
            return 0.0;
        }
        $current = $pool->calculate(app(QuestReportService::class)->getAllReportsData())['pool'];
        $experts = $current['expert_count'] - ($ending?->where('rank', 'Uzman')->count() ?? 0) + 1;

        return max(0.0, $current['pool'] / max(1, $experts));
    }

    private function endCharacters(?User $player, array $fates, array $party): void
    {
        foreach ($fates as $trackerId => $fate) {
            $tracker = $player ? PlayerXp::where('user_id', $player->id)->find($trackerId) : null;
            if (! $tracker || in_array($tracker->status, self::FATES, true)) {
                throw ValidationException::withMessages(['new_characters' => __('The previous character has changed. Select the player again.')]);
            }
            if (in_array(ExcelXpCalculator::nameKey($tracker->character_name), $party, true)) {
                throw ValidationException::withMessages(['new_characters' => __(
                    ':name is in this party, so it cannot be ended by the same report.', ['name' => $tracker->character_name]
                )]);
            }
            app(CharacterLifecycleService::class)->changeStatus(
                $tracker->id, $fate, $fate === PlayerXp::STATUS_RETIRED ? null : strtoupper($fate)
            );
        }
    }

    public function createPlayer(string $name): User
    {
        $base = Str::slug($name, '_') ?: 'player';
        $username = $base;
        for ($number = 2; User::withTrashed()->where('username', $username)
            ->orWhere('email', $username.'@example.invalid')->exists(); $number++) {
            $username = $base.'_'.$number;
        }

        // Login stays closed until an administrator sets an e-mail and password.
        return User::create([
            'username' => $username,
            'email' => $username.'@example.invalid',
            'name' => $name,
            'password' => Str::random(64),
            'role' => 'PLAYER',
            'status' => 0,
        ]);
    }

    /** The balance moves to the new character, so it must not remain on the old ones or be counted twice. */
    private function clearMovedBalance(User $player): void
    {
        UserXp::where('user_id', $player->id)->update(['bailiff_xp' => null, 'wiki_xp' => 0]);
        PlayerXp::where('user_id', $player->id)->whereIn('status', self::FATES)
            ->where(fn ($query) => $query->where('bailiff_xp', '>', 0)->orWhere('bonus_xp', '>', 0))
            ->get()->each(function (PlayerXp $row): void {
                $row->total_xp = max(0, $row->total_xp - $row->bailiff_xp - $row->bonus_xp);
                $row->bailiff_xp = 0;
                $row->bonus_xp = 0;
                $row->save();
            });
        Character::where('user_id', $player->id)->whereIn('status', ['KIA', 'MIA', 'INACTIVE'])
            ->where(fn ($query) => $query->where('bailiff_xp', '>', 0)->orWhere('wiki_xp', '>', 0))
            ->get()->each(function (Character $character): void {
                $character->total_xp = max(0, $character->total_xp - $character->bailiff_xp - $character->wiki_xp);
                $character->bailiff_xp = 0;
                $character->wiki_xp = 0;
                $character->saveQuietly();
                CharacterXp::where('character_id', $character->id)->update([
                    'bailiff_xp' => 0, 'wiki_xp' => 0, 'total_xp' => $character->total_xp,
                ]);
            });
    }

    private function create(User $player, string $name, array $plan): void
    {
        $rank = $plan['rank'] === 'Clerk'
            ? Rank::where('name', 'Clerk')->first()
            : app(ActiveCharacterXpService::class)->rankForName($plan['rank']);

        $character = new Character([
            'user_id' => $player->id,
            'name' => $name,
            'character_type' => $plan['rank'] === 'Clerk' ? 'CLERK' : 'MAIN',
            // Pending until the player claims it and fills in the sheet.
            'status' => 'PENDING',
            'rank_id' => $rank?->id,
            'current_level' => $plan['level'],
            'total_xp' => $plan['total_xp'],
            'rank_floor_xp' => $plan['rank_xp'],
            'quest_xp' => 0,
            'report_xp' => 0,
            'bailiff_xp' => $plan['bailiff_xp'],
            'ex_char_xp' => $plan['inherited_xp'],
            'wiki_xp' => $plan['wiki_xp'],
        ]);
        $character->saveQuietly();

        PlayerXp::create([
            'user_id' => $player->id,
            'character_name' => $name,
            'player_name' => $player->display_name,
            'status' => PlayerXp::STATUS_ACTIVE,
            'rank' => $plan['rank'],
            'level' => $plan['level'],
            'sessions_count' => 0,
            'rank_xp' => $plan['rank_xp'],
            'mission_xp' => 0,
            'report_xp' => 0,
            'bailiff_xp' => $plan['bailiff_xp'],
            'extra_xp' => $plan['inherited_xp'],
            'bonus_xp' => $plan['wiki_xp'],
            'total_xp' => $plan['total_xp'],
        ]);
    }
}
