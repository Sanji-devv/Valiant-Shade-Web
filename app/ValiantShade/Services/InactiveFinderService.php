<?php

namespace App\ValiantShade\Services;

use App\Models\GuildActivity;
use App\Models\PlayerXp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Finds members who have not played for more than 90 days and moves them to the Inaktif rank.
 *
 * The report archive decides who played: the GM, the reporter and every other player of a report count,
 * the same way the Tracker counts sessions. A character without any report is measured from the day its
 * Tracker record was created, so a new member gets the full period before the first game.
 */
class InactiveFinderService
{
    public const THRESHOLD_DAYS = 90;

    /** Aday, Gezgin, Clerk and the appointed ranks (Margrave, Temsilci) are never moved. */
    public const TRACKED_RANKS = ['Üye', 'Kıdemli', 'Uzman'];

    public const EVENT = 'rank.auto_inactive';

    public function __construct(
        private GameCounterService $games,
        private ExpertPoolService $pool,
        private CharacterLifecycleService $lifecycle,
    ) {}

    /**
     * Tracked characters, longest absence first.
     *
     * @param  array<string, array>|null  $activity  result of GameCounterService::characters(), when already loaded
     * @return array{characters: Collection<int, array>, latest_report: ?string, archive_is_current: bool}
     */
    public function scan(?array $activity = null): array
    {
        $activity ??= $this->games->characters();
        $lastPlayed = array_filter(array_column($activity, 'last_played'));
        $latest = $lastPlayed === [] ? null : max($lastPlayed);
        $today = CarbonImmutable::today();

        $characters = PlayerXp::where('status', PlayerXp::STATUS_ACTIVE)
            ->whereIn('rank', self::TRACKED_RANKS)
            ->get()
            ->map(function (PlayerXp $player) use ($activity, $today): array {
                $played = $activity[ExcelXpCalculator::nameKey($player->character_name)]['last_played'] ?? null;
                $since = CarbonImmutable::parse($played ?? $player->created_at ?? $today)->startOfDay();
                $days = max(0, (int) $since->diffInDays($today));

                return [
                    'id' => $player->id,
                    'character_name' => $player->character_name,
                    'player_name' => $player->player_name,
                    'rank' => $player->rank,
                    'last_played' => $played,
                    'days' => $days,
                    'remaining' => max(0, self::THRESHOLD_DAYS - $days),
                    'due' => $days > self::THRESHOLD_DAYS,
                ];
            })
            ->sortBy([['days', 'desc'], ['character_name', 'asc']])
            ->values();

        return [
            'characters' => $characters,
            'latest_report' => $latest,
            'archive_is_current' => $latest !== null
                && $latest >= $today->subDays(self::THRESHOLD_DAYS)->toDateString(),
        ];
    }

    /**
     * Move every overdue character to Inaktif. A character whose records conflict is left unchanged and reported.
     *
     * @return array{moved: list<array>, failed: list<array>}
     */
    public function run(): array
    {
        $result = $this->pool->transaction(function (): array {
            $scan = $this->scan();
            // An empty, reset or outdated archive would make the whole guild look absent.
            if (! $scan['archive_is_current']) {
                throw new RuntimeException(__('No quest report from the last :days days was found, so no rank was changed.', [
                    'days' => self::THRESHOLD_DAYS,
                ]));
            }

            $moved = [];
            $failed = [];
            foreach ($scan['characters']->where('due', true) as $row) {
                try {
                    $player = $this->lifecycle->markInactive($row['id']);
                } catch (ValidationException $exception) {
                    $failed[] = $row + ['error' => $exception->getMessage()];

                    continue;
                }
                activity('audit')
                    ->performedOn($player)
                    ->event(self::EVENT)
                    ->withProperties([
                        'character_name' => $row['character_name'],
                        'player_name' => $row['player_name'],
                        'from_rank' => $row['rank'],
                        'last_played' => $row['last_played'],
                        'days' => $row['days'],
                    ])
                    ->log("{$row['character_name']}: {$row['rank']} → Inaktif ({$row['days']} days)");
                $moved[] = $row;
            }

            return ['moved' => $moved, 'failed' => $failed];
        });

        if ($result['failed'] !== []) {
            Log::warning('InaktifFinder could not move some characters.', [
                'characters' => array_map(fn (array $row) => [$row['id'], $row['character_name'], $row['error']], $result['failed']),
            ]);
        }

        return $result;
    }

    /** @return Collection<int, GuildActivity> */
    public function history(int $limit = 50): Collection
    {
        return GuildActivity::where('event', self::EVENT)->latest()->latest('id')->limit($limit)->get();
    }
}
