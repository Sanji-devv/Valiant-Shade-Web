<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\PlayerXp;
use App\Models\Quest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestReportXpLinkService
{
    public function indexes(): array
    {
        return [
            'characters' => Character::get(['id', 'user_id', 'name'])->groupBy(fn ($item) => $this->key($item->name)),
            'players' => PlayerXp::get([
                'id', 'user_id', 'character_name', 'status', 'rank_xp', 'mission_xp',
                'report_xp', 'bailiff_xp', 'extra_xp', 'bonus_xp', 'total_xp',
            ])->groupBy(fn ($item) => $this->key($item->character_name)),
        ];
    }

    public function resolvePlayer(Collection $players, ?Character $character): ?PlayerXp
    {
        if ($players->count() <= 1) {
            return $players->first();
        }

        if (! $character || ! $character->user_id
            || $players->contains(fn (PlayerXp $player) => (int) $player->user_id !== (int) $character->user_id)
            || $players->pluck('status')->unique()->count() !== 1) {
            return null;
        }

        $players = $players->sortBy('id')->values();
        $otherPlayers = $players->slice(1);
        foreach ($otherPlayers as $player) {
            foreach (['rank_xp', 'mission_xp', 'report_xp', 'bailiff_xp', 'extra_xp', 'bonus_xp', 'total_xp'] as $field) {
                if ((int) $player->$field !== 0) {
                    return null;
                }
            }
        }

        $otherIds = $otherPlayers->pluck('id')->all();
        if (DB::table('quest_report_xp_entries')->whereIn('player_xp_id', $otherIds)->exists()) {
            return null;
        }
        foreach (DB::table('quest_report_xp_distributions')->pluck('awards') as $json) {
            $awards = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($awards) || ! array_is_list($awards)) {
                throw ValidationException::withMessages(['report' => __('The quest XP distribution record is invalid.')]);
            }
            foreach ($awards as $award) {
                if (! is_array($award) || ! isset($award['player_xp_id'])) {
                    throw ValidationException::withMessages(['report' => __('The quest XP distribution record is invalid.')]);
                }
                if (in_array((int) $award['player_xp_id'], $otherIds, true)) {
                    return null;
                }
            }
        }

        return $players->first();
    }

    public function sync(Quest $quest, array $report, string $state, array $indexes, array $awards = []): array
    {
        $reporter = trim((string) ($report['reporter'] ?? ''));
        $others = $report['other_players'] ?? [];
        if (($reporter === '' && $state !== 'historical') || ! is_array($others)
            || ! is_numeric($report['avg_reward'] ?? null) || ! is_numeric($report['rapor_cut'] ?? null)) {
            throw ValidationException::withMessages(['report' => __('The report has invalid participant or XP data.')]);
        }

        if ($state === 'distributed') {
            foreach ($awards as $award) {
                if (! is_array($award) || ! is_string($award['name'] ?? null)
                    || ! array_key_exists('character_id', $award) || ! isset($award['player_xp_id'])
                    || filter_var($award['player_xp_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
                    || ($award['character_id'] !== null && filter_var($award['character_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)
                    || ! is_numeric($award['quest_xp'] ?? null) || ! is_numeric($award['report_xp'] ?? null)
                    || $award['quest_xp'] < 0 || $award['report_xp'] < 0) {
                    throw ValidationException::withMessages(['report' => __('The quest XP distribution record is invalid.')]);
                }
            }
        }
        $awardsByName = collect($awards)->keyBy(fn ($award) => $this->key($award['name']));
        if ($state === 'distributed' && $awardsByName->count() !== count($awards)) {
            throw ValidationException::withMessages(['report' => __('The quest XP distribution record is invalid.')]);
        }
        $names = array_merge([$reporter], $others);
        $gm = trim((string) ($report['gm'] ?? ''));
        $gmKnown = $state === 'distributed'
            ? $awardsByName->has($this->key($gm))
            : ($indexes['characters']->has($this->key($gm)) || $indexes['players']->has($this->key($gm)));
        if ($gm !== '' && $gmKnown) {
            // The GM receives a share (never report XP); index > 0 keeps report_xp at zero.
            $names[] = $gm;
        }
        $entries = [];
        $unresolved = [];
        $now = now();
        foreach ($names as $index => $rawName) {
            if (! is_string($rawName)) {
                throw ValidationException::withMessages(['report' => __('The report has invalid participant or XP data.')]);
            }
            $name = trim($rawName);
            $key = $this->key($name);
            if ($key === '' || in_array($key, ['-', 'yok'], true)) {
                continue;
            }
            if (isset($entries[$key])) {
                continue;
            }
            $character = $indexes['characters']->get($key, collect());
            $player = $indexes['players']->get($key, collect());
            $char = $character->count() === 1 ? $character->first() : null;
            $xp = $this->resolvePlayer($player, $char);
            if ($char && $xp && $xp->user_id && (int) $char->user_id !== (int) $xp->user_id) {
                $char = null;
                $xp = null;
            }
            $award = $state === 'distributed' ? $awardsByName->get($key) : null;
            if ($state === 'distributed' && ! $award) {
                throw ValidationException::withMessages(['report' => __('The quest XP distribution record is invalid.')]);
            }
            $characterId = $award ? $award['character_id'] : $char?->id;
            $playerId = $award ? $award['player_xp_id'] : $xp?->id;
            if (! $characterId || ! $playerId) {
                $unresolved[] = $name;
            }
            $entries[$key] = [
                'quest_id' => $quest->id,
                'character_id' => $characterId,
                'player_xp_id' => $playerId,
                'participant_name' => $name,
                'participant_key' => $key,
                'quest_xp' => $award['quest_xp'] ?? $report['avg_reward'],
                'report_xp' => $award['report_xp'] ?? ($index === 0 ? $report['rapor_cut'] : 0),
                'state' => $state,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($state === 'distributed' && count($entries) !== count($awards)) {
            throw ValidationException::withMessages(['report' => __('The report has invalid participant or XP data.')]);
        }

        if ($entries !== []) {
            DB::table('quest_report_xp_entries')->upsert(
                array_values($entries),
                ['quest_id', 'participant_key'],
                ['character_id', 'player_xp_id', 'participant_name', 'quest_xp', 'report_xp', 'state', 'updated_at']
            );
        }
        DB::table('quest_report_xp_entries')->where('quest_id', $quest->id)
            ->whereNotIn('participant_key', array_keys($entries))->delete();

        return ['entries' => count($entries), 'unresolved' => $unresolved];
    }

    private function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
