<?php

namespace App\ValiantShade\Services;

use App\Models\Character;
use App\Models\CharacterProfile;
use App\Models\PlayerXp;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Removes what the seeders leave behind: the "unknown candidate N" characters and the shared
 * "Valiant Adventurer" account.
 *
 * Reports keep the candidate names, because the party size decides everyone's XP share. Other characters
 * on the shared account are real ones without a known player: they are kept, and the account becomes a
 * closed Unknown account so an administrator can still give them to their player.
 */
class SeedPlaceholderCleanupService
{
    private const ACCOUNT_NAME = 'valiant adventurer';

    private const CANDIDATE = '/^unknown candidate \d+$/u';

    /**
     * @return array{applied:bool, removed_characters:array, skipped_characters:array, accounts:array}
     */
    public function clean(bool $apply = false): array
    {
        return DB::transaction(function () use ($apply): array {
            $accounts = User::where('role', 'PLAYER')->get()->filter(fn (User $user) => $this->isSeededAccount($user));
            $result = ['applied' => $apply, 'removed_characters' => [], 'skipped_characters' => [], 'accounts' => []];

            $isCandidate = fn (string $name) => preg_match(self::CANDIDATE, ExcelXpCalculator::nameKey($name)) === 1;
            $characters = Character::with('user')->get()->filter(fn (Character $row) => $isCandidate((string) $row->name));
            $trackers = PlayerXp::with('user')->get()->filter(fn (PlayerXp $row) => $isCandidate((string) $row->character_name));
            $awarded = $this->awardedTrackerIds();
            $removedIds = ['characters' => [], 'trackers' => []];

            $names = $characters->pluck('name')->concat($trackers->pluck('character_name'))
                ->unique(ExcelXpCalculator::nameKey(...))->sort(SORT_NATURAL)->values();
            foreach ($names as $name) {
                $sameName = fn (string $other) => ExcelXpCalculator::nameKey($other) === ExcelXpCalculator::nameKey($name);
                $ownCharacters = $characters->filter(fn (Character $row) => $sameName($row->name));
                $ownTrackers = $trackers->filter(fn (PlayerXp $row) => $sameName($row->character_name));
                if ($reason = $this->reasonToKeep($ownCharacters, $ownTrackers, $accounts, $awarded)) {
                    $result['skipped_characters'][] = ['name' => $name, 'reason' => $reason];

                    continue;
                }
                $removedIds['characters'] = array_merge($removedIds['characters'], $ownCharacters->modelKeys());
                $removedIds['trackers'] = array_merge($removedIds['trackers'], $ownTrackers->modelKeys());
                $result['removed_characters'][] = ['name' => $name, 'total_xp' => (int) $ownTrackers->sum('total_xp')];
                if ($apply) {
                    $ownTrackers->each->delete();
                    $ownCharacters->each->delete();
                }
            }

            foreach ($accounts as $account) {
                $kept = Character::where('user_id', $account->id)->whereNotIn('id', $removedIds['characters'])->pluck('name')
                    ->concat(PlayerXp::where('user_id', $account->id)->whereNotIn('id', $removedIds['trackers'])->pluck('character_name'))
                    ->unique(ExcelXpCalculator::nameKey(...))->values();
                $result['accounts'][] = [
                    'id' => $account->id,
                    'name' => $account->display_name,
                    'action' => $kept->isEmpty() ? 'delete' : 'close_as_unknown',
                    'kept_characters' => $kept->all(),
                ];
                if ($apply) {
                    $this->closeAccount($account, $kept->isEmpty());
                }
            }

            return $result;
        });
    }

    /** Only the accounts the seeders create; a member who picked the same display name is left alone. */
    private function isSeededAccount(User $user): bool
    {
        return ExcelXpCalculator::nameKey($user->display_name ?: $user->name) === self::ACCOUNT_NAME
            && preg_match('/^valiant_adventurer(_\d+)?$/', (string) $user->username) === 1
            && str_ends_with((string) $user->email, '@valiantshade.com');
    }

    private function reasonToKeep(Collection $characters, Collection $trackers, Collection $accounts, array $awarded): ?string
    {
        $owned = $characters->concat($trackers)->contains(fn ($row) => ! CharacterAssignmentService::isPlaceholder($row->user)
            && ! $accounts->contains('id', $row->user_id));
        $ids = $characters->modelKeys();

        return match (true) {
            $owned => 'belongs to a player',
            array_intersect($trackers->modelKeys(), $awarded) !== [] => 'received XP from a report',
            CharacterProfile::whereIn('character_id', array_map(strval(...), $ids))->exists() => 'has a character sheet',
            Schema::hasColumn('characters', 'inheritance_predecessor_id')
                && Character::withTrashed()->whereIn('inheritance_predecessor_id', $ids)->exists() => 'has an heir',
            default => null,
        };
    }

    /** Editing or deleting a report takes its awards back, so those Tracker rows must stay. */
    private function awardedTrackerIds(): array
    {
        if (! Schema::hasTable('quest_report_xp_distributions')) {
            return [];
        }

        return DB::table('quest_report_xp_distributions')->pluck('awards')
            ->flatMap(fn ($json) => array_column(json_decode((string) $json, true) ?: [], 'player_xp_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function closeAccount(User $account, bool $delete): void
    {
        $name = "Unknown {$account->id}";
        // The seeder looks its account up by e-mail, so a removed one must not keep the address.
        $account->forceFill([
            'name' => $name,
            'display_name' => $name,
            'username' => "unknown_{$account->id}",
            'email' => "unknown_{$account->id}@example.invalid",
            'password' => Str::random(64),
            'remember_token' => null,
            'status' => 0,
        ])->save();
        PlayerXp::where('user_id', $account->id)->update(['player_name' => $name]);
        CharacterProfile::where('user_id', $account->id)->update(['player_name' => $name]);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $account->id)->delete();
        }
        if ($delete) {
            $account->delete();
        }
    }
}
