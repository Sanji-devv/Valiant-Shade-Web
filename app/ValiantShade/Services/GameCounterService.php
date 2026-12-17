<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\PlayerXp;
use Illuminate\Support\Collection;

/**
 * Counts games from the report archive, per character and per player.
 *
 * A game counts the way Tracker sessions do: once for each time a character is listed in a report,
 * as GM, reporter or other player. A player's total is the sum over all of their characters, fallen
 * ones included.
 */
class GameCounterService
{
    public function __construct(
        private QuestReportService $reports,
        private CharacterAssignmentService $assignments,
    ) {}

    /**
     * @return array<string, array{games: int, gm_games: int, last_played: ?string, last_order: int, last_as_gm: bool}>
     *                                                                                                                  keyed by normalized character name; last_order breaks ties between games of the same day
     */
    public function characters(): array
    {
        $characters = [];
        foreach ($this->reports->getAllReportsData() as $order => $report) {
            $date = $this->parseDate($report['date'] ?? null);
            $others = is_array($report['other_players'] ?? null) ? $report['other_players'] : [];
            foreach ([$report['gm'] ?? '', $report['reporter'] ?? '', ...$others] as $position => $name) {
                $key = ExcelXpCalculator::nameKey($name);
                if ($key === '') {
                    continue;
                }
                $asGm = $position === 0;
                $characters[$key] ??= ['games' => 0, 'gm_games' => 0, 'last_played' => null, 'last_order' => -1, 'last_as_gm' => false];
                $characters[$key]['games']++;
                $characters[$key]['gm_games'] += $asGm ? 1 : 0;
                if ($date !== null && $date >= (string) $characters[$key]['last_played']) {
                    $characters[$key] = ['last_played' => $date, 'last_order' => $order, 'last_as_gm' => $asGm] + $characters[$key];
                }
            }
        }

        return $characters;
    }

    /**
     * Players by number of games, each with the characters they played. Clerk games count in the total,
     * but the last character played is always a Main character.
     *
     * @param  array<string, array>  $activity  result of characters()
     * @return array{players: Collection<int, array>, unknown_games: int}
     */
    public function players(array $activity): array
    {
        $players = [];
        $unknown = 0;
        // A fallen Clerk may hold another rank, so the character type is checked as well as the rank.
        $clerks = Character::where('character_type', 'CLERK')->pluck('name')
            ->mapWithKeys(fn (string $name) => [ExcelXpCalculator::nameKey($name) => true])->all();
        foreach (PlayerXp::with('user')->orderBy('id')->get() as $row) {
            $games = $activity[ExcelXpCalculator::nameKey($row->character_name)] ?? null;
            if ($games === null) {
                continue;
            }
            $key = $this->assignments->playerKey($row);
            if ($key === null) {
                $unknown += $games['games'];

                continue;
            }
            $players[$key]['name'] ??= $this->assignments->playerName($row);
            $players[$key]['characters'][] = [
                'name' => $row->character_name,
                'is_clerk' => $row->rank === 'Clerk' || isset($clerks[ExcelXpCalculator::nameKey($row->character_name)]),
            ] + $games;
        }

        return [
            'players' => collect($players)->map(function (array $player): array {
                $characters = collect($player['characters'])->sortBy([['games', 'desc'], ['name', 'asc']])->values();

                return [
                    'name' => $player['name'],
                    'games' => $characters->sum('games'),
                    'gm_games' => $characters->sum('gm_games'),
                    'characters' => $characters,
                    'last' => $characters->where('is_clerk', false)->whereNotNull('last_played')
                        ->sortBy([['last_played', 'desc'], ['last_order', 'desc']])->first(),
                ];
            })->sortBy([['games', 'desc'], ['name', 'asc']])->values(),
            'unknown_games' => $unknown,
        ];
    }

    /** Reports store d/m/Y; imports may also use d.m.Y or Y-m-d. */
    private function parseDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $match)) {
            [, $year, $month, $day] = $match;
        } elseif (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})$/', $value, $match)) {
            [, $day, $month, $year] = $match;
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }
}
