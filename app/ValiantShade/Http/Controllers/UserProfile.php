<?php

namespace App\ValiantShade\Http\Controllers;

use App\ValiantShade\Http\Controllers\Controller;
use App\ValiantShade\Support\PathfinderCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserProfile extends Controller
{
  public function index()
  {
    $authUser = Auth::user();
    abort_unless($authUser, 403);

    return $this->renderProfile($authUser, $authUser);
  }

  public function show(\App\Models\User $user)
  {
    $authUser = Auth::user();
    abort_unless($authUser, 403);

    if ($user->id !== $authUser->id) {
      $canView = $authUser->isAdmin()
        || strcasecmp($authUser->email, 'admin@valiantshade.com') === 0
        || $authUser->hasPermission('users.all')
        || $authUser->hasPermission('users.read')
        || $authUser->hasPermission('users.update');
      abort_unless($canView, 403);
    }

    return $this->renderProfile($user, $authUser);
  }

  protected function renderProfile(\App\Models\User $user, \App\Models\User $authUser)
  {
    $isOwnProfile = $user->id === $authUser->id;
    $canManageUserAccount = ! $isOwnProfile && (
      $authUser->isAdmin()
      || $authUser->hasPermission('users.all')
      || $authUser->hasPermission('users.update')
    );
    $loadEnum = function ($file) {
      $candidates = [
        config_path('enums/' . $file),
        config_path('Enums/' . $file),
        config_path('enums/' . str_replace('pathfinder_', '', $file)),
        config_path('Enums/' . str_replace('pathfinder_', '', $file)),
      ];
      foreach ($candidates as $p) {
        if (file_exists($p)) return require $p;
      }
      return [];
    };

    $pfRaces = $loadEnum('races.php');
    $pfClasses = $loadEnum('classes.php');
    $bab = $loadEnum('bab.php');
    $progressions = $pfClasses;
    $saves = array_map(fn($c) => $c['saves'] ?? [], $progressions);

    $vault = \App\Models\GuildVault::firstOrCreate(
      ['name' => 'Ana Lonca Kasası'],
      ['balance_sp' => 358989.50, 'notes' => 'Valiant Shade lonca ana kasası']
    );

    $allCharacters = \App\Models\CharacterProfile::with('user')
      ->orderByRaw("CASE WHEN rank = 'Main' OR character_type = 'Main' THEN 1 WHEN rank = 'Clerk' OR character_type = 'Clerk' THEN 2 ELSE 3 END")
      ->orderBy('character_name', 'asc')
      ->get();

    $userCharacters = $user ? $this->activeProfilesForUser($user) : collect();

    // If current user has own characters use them; otherwise fallback to first 2 from guild characters
    $characters = ($user && $userCharacters->isNotEmpty()) ? $userCharacters : ($user ? collect() : $allCharacters->take(2));

    $mapCharacter = function ($c) use ($user) {
      $sData = $c->sheet_data['sheetData'] ?? $c->sheet_data ?? [];
      $traits = $sData['traits'] ?? ($c->sheet_data['traits'] ?? [
        'uye' => ['name' => '', 'desc' => ''],
        'kidemli' => ['name' => '', 'desc' => ''],
        'uzman' => ['name' => '', 'desc' => ''],
      ]);
      $gold = $sData['moneyGp'] ?? ($c->sheet_data['money']['gp'] ?? 150);

      return [
        'id' => $c->character_id ?: (string) $c->id,
        'db_id' => $c->id,
        'name' => $c->character_name,
        'player' => $c->player_name ?: ($c->user?->name ?: ($user?->name ?? 'Player')),
        'race' => $c->race ?: 'Human',
        'raceKey' => strtolower($c->race ?? 'human'),
        'class' => $c->class_name ?: 'Fighter',
        'classKey' => strtolower($c->class_name ?? 'fighter'),
        'rank' => $c->rank ?: 'Main',
        'character_type' => $c->character_type ?: ($c->rank ?: 'Main'),
        'level' => (int) ($c->level ?: 1),
        'hp' => (int) ($c->hp ?: 10),
        'maxHp' => (int) ($c->max_hp ?: ($c->hp ?: 10)),
        'hitDie' => $c->hit_die ?: 'd10',
        'str' => (int) ($c->str ?: 10),
        'dex' => (int) ($c->dex ?: 10),
        'con' => (int) ($c->con ?: 10),
        'int' => (int) ($c->int ?: 10),
        'wis' => (int) ($c->wis ?: 10),
        'cha' => (int) ($c->cha ?: 10),
        'gold' => $gold,
        'active' => ($user && $user->current_character === $c->character_name),
        'sheetData' => $sData,
        'traits' => $traits,
      ];
    };

    $charactersData = $characters->map($mapCharacter)->values();
    $allCharactersData = $allCharacters->map($mapCharacter)->values();

    // Resolve all user IDs belonging to this player/account
    $userIds = $user ? [$user->id] : [];
    if ($user) {
      if (!empty($user->current_character)) {
        $owner = \App\Models\Character::where('name', $user->current_character)->value('user_id');
        if ($owner && !in_array($owner, $userIds)) $userIds[] = $owner;
      }
      $profChars = \App\Models\CharacterProfile::where('user_id', $user->id)->pluck('character_name')->toArray();
      if (!empty($profChars)) {
        $owners = \App\Models\Character::whereIn('name', $profChars)->pluck('user_id')->toArray();
        foreach ($owners as $o) {
          if ($o && !in_array($o, $userIds)) $userIds[] = $o;
        }
      }
      if ($isOwnProfile && ($authUser->id == 1 || strcasecmp($authUser->email, 'admin@valiantshade.com') === 0 || stripos($authUser->name, 'erdem') !== false)) {
        $likeOp = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $matched = \App\Models\User::where('name', $likeOp, '%erdem%')->pluck('id')->toArray();
        foreach ($matched as $m) {
          if (!in_array($m, $userIds)) $userIds[] = $m;
        }
      }
    }

    // Query user's dead (KIA), retired (INACTIVE), lost (MIA) characters
    $pastCharacters = \App\Models\Character::with('rank')
      ->whereIn('user_id', $userIds)
      ->whereIn('status', ['KIA', 'INACTIVE', 'MIA', 'TRAVELER'])
      ->orderByRaw("CASE WHEN status = 'KIA' THEN 1 WHEN status = 'INACTIVE' THEN 2 WHEN status = 'MIA' THEN 3 ELSE 4 END")
      ->orderBy('current_level', 'desc')
      ->orderBy('total_xp', 'desc')
      ->get();

    // If the user has no past characters, it remains an empty collection to display the empty state.
    $pastCharacterNames = $pastCharacters->pluck('name')->toArray();
    $profilesByName = \App\Models\CharacterProfile::whereIn('character_name', $pastCharacterNames)->get()->keyBy('character_name');

    $questCounts = \App\Models\QuestParticipant::whereIn('character_id', $pastCharacters->pluck('id'))
      ->groupBy('character_id')
      ->selectRaw('character_id, count(*) as count')
      ->pluck('count', 'character_id');

    $pastCharactersData = $pastCharacters->map(function ($c) use ($profilesByName, $questCounts, $user) {
      $prof = $profilesByName->get($c->name);
      return [
        'id' => $c->id,
        'name' => $c->name,
        'status' => strtoupper($c->status ?: 'KIA'),
        'character_type' => $c->character_type ?: 'MAIN',
        'level' => (int) ($c->current_level ?: 1),
        'rank' => $c->rank?->name ?? 'Aday',
        'total_xp' => (float) ($c->total_xp ?: 0),
        'quest_xp' => (float) ($c->quest_xp ?: 0),
        'report_xp' => (float) ($c->report_xp ?: 0),
        'quests_count' => (int) ($questCounts[$c->id] ?? 0),
        'class' => $prof?->class_name ?: 'Maceracı',
        'race' => $prof?->race ?: 'Human',
        'player' => $user?->name ?? 'Player',
        'created_at' => $c->created_at ? $c->created_at->format('d.m.Y') : '',
      ];
    })->values();

    $profileUser = $user;
    ['roster' => $trackerRoster, 'fallen' => $fallenHeroes, 'stats' => $profileStats] = $this->trackerOverview($user, $characters);

    return view('valiant-shade.content.pages.pages-profile-user', compact(
      'trackerRoster',
      'fallenHeroes',
      'profileStats',
      'user',
      'profileUser',
      'authUser',
      'isOwnProfile',
      'canManageUserAccount',
      'characters',
      'charactersData',
      'allCharacters',
      'allCharactersData',
      'pastCharacters',
      'pastCharactersData',
      'profilesByName',
      'questCounts',
      'pfRaces',
      'pfClasses',
      'bab',
      'saves',
      'progressions',
      'vault'
    ));
  }

  /**
   * Profile data taken from the XP Tracker, which is the source of truth for every
   * character's status, rank, level and XP.
   *
   * @return array{roster: \Illuminate\Support\Collection, fallen: \Illuminate\Support\Collection, stats: array}
   */
  protected function trackerOverview(\App\Models\User $user, \Illuminate\Support\Collection $activeProfiles): array
  {
    $key = fn ($name) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $name)));
    $fallenStatuses = \App\ValiantShade\Services\CharacterLifecycleService::FALLEN_STATUSES;

    $trackers = \App\Models\PlayerXp::where('user_id', $user->id)
      ->orderByDesc('level')->orderByDesc('total_xp')->orderBy('id')->get();
    $characters = \App\Models\Character::with('rank')->where('user_id', $user->id)->get()
      ->keyBy(fn ($c) => $key($c->name));
    $profiles = \App\Models\CharacterProfile::where('user_id', $user->id)->get()
      ->keyBy(fn ($p) => $key($p->character_name));
    $activeNames = $activeProfiles->map(fn ($p) => $key($p->character_name))->all();
    $graves = \Illuminate\Support\Facades\Schema::hasTable('character_graveyard')
      ? \App\Models\CharacterGraveyard::whereIn('character_id', $characters->pluck('id'))->get()->keyBy('character_id')
      : collect();
    $current = $key($user->current_character);

    $row = function (\App\Models\PlayerXp $t) use ($key, $characters, $profiles, $activeNames, $graves, $current) {
      $k = $key($t->character_name);
      $character = $characters->get($k);
      $profile = $profiles->get($k);
      $progress = $t->getProgressDetails();
      $isClerk = $t->rank === 'Clerk' || strtoupper((string) $character?->character_type) === 'CLERK';
      $grave = $character ? $graves->get($character->id) : null;

      return [
        'tracker_id' => $t->id,
        'character_id' => $character?->id,
        'name' => $t->character_name,
        'status' => $t->status,
        'reason' => $t->reason,
        'rank' => $t->rank ?: 'Aday',
        'type' => $isClerk ? 'Clerk' : 'Main',
        'level' => (int) $t->level,
        'sessions' => (int) $t->sessions_count,
        'total_xp' => (int) $t->total_xp,
        'progress' => (int) round($progress['percent'] ?? 0),
        'remaining' => (int) ($progress['remaining'] ?? 0),
        'race' => $profile?->race,
        'class' => $profile?->class_name,
        'has_sheet' => $profile !== null,
        'sheet_id' => $profile ? ($profile->character_id ?: $profile->id) : null,
        'is_active_hero' => in_array($k, $activeNames, true),
        'is_current' => $current !== '' && $k === $current,
        'transferred_xp' => $grave ? (int) $grave->transferred_xp : null,
        'claimable' => $character !== null && $profile === null,
      ];
    };

    $roster = $trackers->reject(fn ($t) => in_array($t->status, $fallenStatuses, true))->map($row)->values();
    $fallen = $trackers->filter(fn ($t) => in_array($t->status, $fallenStatuses, true))->map($row)->values();

    // Fallen characters that only exist in the character registry (no tracker row).
    $tracked = $trackers->map(fn ($t) => $key($t->character_name))->all();
    $characters->filter(fn ($c) => in_array($c->status, ['KIA', 'MIA'], true) && ! in_array($key($c->name), $tracked, true))
      ->each(function ($c) use (&$fallen, $profiles, $key, $graves) {
        $profile = $profiles->get($key($c->name));
        $grave = $graves->get($c->id);
        $fallen->push([
          'tracker_id' => null, 'character_id' => $c->id, 'name' => $c->name,
          'status' => strtolower($c->status), 'reason' => null,
          'rank' => $c->rank?->name ?? 'Aday',
          'type' => strtoupper((string) $c->character_type) === 'CLERK' ? 'Clerk' : 'Main',
          'level' => (int) $c->current_level, 'sessions' => 0, 'total_xp' => (int) $c->total_xp,
          'progress' => 0, 'remaining' => 0, 'race' => $profile?->race, 'class' => $profile?->class_name,
          'has_sheet' => $profile !== null, 'sheet_id' => $profile ? ($profile->character_id ?: $profile->id) : null,
          'is_active_hero' => false, 'is_current' => false,
          'transferred_xp' => $grave ? (int) $grave->transferred_xp : null, 'claimable' => false,
        ]);
      });

    $currentRow = $roster->firstWhere('is_current', true) ?? $roster->firstWhere('is_active_hero', true);

    return [
      'roster' => $roster,
      'fallen' => $fallen->values(),
      'stats' => [
        'live' => $roster->count(),
        'fallen' => $fallen->count(),
        'kia' => $fallen->where('status', 'kia')->count(),
        'mia' => $fallen->where('status', 'mia')->count(),
        'retired' => $fallen->where('status', 'retired')->count(),
        'sessions' => (int) $trackers->sum('sessions_count'),
        'highest_level' => (int) ($roster->max('level') ?? 0),
        'current' => $currentRow,
        'claimable' => $roster->where('claimable', true)->count(),
      ],
    ];
  }

  public function vaultTransfer(Request $request)
  {
    $validated = $request->validate([
      'operation' => ['required', 'string', 'in:deposit,withdraw'],
      'amount_sp' => ['required', 'numeric', 'min:0.01'],
      'character_name' => ['required', 'string', 'max:100'],
      'notes' => ['nullable', 'string', 'max:255'],
    ]);

    $vault = \App\Models\GuildVault::firstOrCreate(
      ['name' => 'Ana Lonca Kasası'],
      ['balance_sp' => 358989.50, 'notes' => 'Valiant Shade lonca ana kasası']
    );

    $amountSp = (float) $validated['amount_sp'];
    $charName = $validated['character_name'];
    $notes = $validated['notes'] ?: ($validated['operation'] === 'deposit'
      ? "{$charName} tarafından kasaya yatırıldı"
      : "{$charName} tarafından kasadan çekildi");

    if ($validated['operation'] === 'deposit') {
      $vault->balance_sp = ((float) $vault->balance_sp) + $amountSp;
    } else {
      if (((float) $vault->balance_sp) < $amountSp) {
        return response()->json([
          'success' => false,
          'message' => __('Insufficient funds in the guild vault.')
        ], 422);
      }
      $vault->balance_sp = max(0, ((float) $vault->balance_sp) - $amountSp);
    }

    $vault->notes = $notes;
    $vault->save();

    return response()->json([
      'success' => true,
      'message' => __('Vault balance updated successfully.'),
      'vault' => [
        'name' => $vault->name,
        'balance_sp' => (float) $vault->balance_sp,
        'balance_gp' => round(((float) $vault->balance_sp) / 10, 2),
        'notes' => $vault->notes,
      ]
    ]);
  }

  public function createCharacter(Request $request)
  {
    $user = Auth::user();
    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => __('Please sign in to create a character.'),
      ], 401);
    }

    return app(\App\ValiantShade\Services\ExpertPoolService::class)->transaction(fn () => $this->createCharacterForUser($request, $user));
  }

  public function createCharacterForUser(Request $request, \App\Models\User $user)
  {
    $user = \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    $actor = Auth::user();
    $isAdmin = $actor && ($actor->isAdmin() || strcasecmp($actor->email, 'admin@valiantshade.com') === 0 || $actor->hasRole('admin'));

    $validated = $request->validate([
      'character_name' => ['required', 'string', 'min:2', 'max:50'],
      'rank' => ['required', 'string', 'in:Main,Clerk'],
      'race' => ['required', 'string', 'max:50'],
      'class_name' => ['required', 'string', 'max:50'],
      'start_level' => ['nullable', 'integer', 'min:1', 'max:20'],
      'str' => ['required', 'integer', 'min:1', 'max:30'],
      'dex' => ['required', 'integer', 'min:1', 'max:30'],
      'con' => ['required', 'integer', 'min:1', 'max:30'],
      'int' => ['required', 'integer', 'min:1', 'max:30'],
      'wis' => ['required', 'integer', 'min:1', 'max:30'],
      'cha' => ['required', 'integer', 'min:1', 'max:30'],
    ]);

    // Check unique character name across profiles and characters
    $nameExists = \App\Models\CharacterProfile::whereRaw('LOWER(character_name) = ?', [mb_strtolower($validated['character_name'])])->exists()
      || \App\Models\Character::whereRaw('LOWER(name) = ?', [mb_strtolower($validated['character_name'])])->exists();

    if ($nameExists) {
      return response()->json([
        'success' => false,
        'message' => __("The character name ':name' is already taken. Please choose another name.", ['name' => $validated['character_name']]),
      ], 422);
    }

    $isClerk = (strcasecmp($validated['rank'], 'Clerk') === 0);
    $charType = $isClerk ? 'Clerk' : 'Main';
    $startLevel = (int) ($validated['start_level'] ?? ($isClerk ? 3 : 1));
    if ($isClerk && $startLevel !== 3) {
      throw \Illuminate\Validation\ValidationException::withMessages([
        'start_level' => __('A new Clerk starts at level 3 with 3,300 rank XP.'),
      ]);
    }
    $thresholds = \App\Models\LevelThreshold::orderBy('level')->pluck('required_xp', 'level')->all();
    if ($thresholds === []) {
      $thresholds = \App\Models\PlayerXp::getXpThresholds();
    }
    $startingXp = $isClerk ? 3300 : $this->startingXpForLevel($startLevel);
    if (\App\Models\LevelThreshold::calculateLevelFromXp($startingXp) !== $startLevel) {
      throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The selected starting level has no valid XP threshold.')]);
    }
    $guildRank = $isClerk ? 'Clerk' : \App\Models\Character::calculateRankFromLevelAndSessions($startLevel, 0);

    // Check if user already has an active character of this type
    if (!$isAdmin) {
      $slotTaken = \App\Models\Character::where('user_id', $user->id)->where('status', 'ACTIVE')
        ->where('character_type', strtoupper($charType))->exists()
        || $this->activeProfilesForUser($user)->contains(function ($profile) use ($isClerk) {
          if ($isClerk) {
            return in_array($profile->character_type, ['CLERK', 'Clerk'], true) || $profile->rank === 'Clerk';
          }
          return in_array($profile->character_type, ['MAIN', 'Main'], true)
            || in_array($profile->rank, ['Main', 'Aday', 'Üye', 'Kıdemli', 'Uzman'], true);
        });

      if ($slotTaken) {
        return response()->json([
          'success' => false,
          'message' => __("You already have a :slot character. You can only create one Main and one Clerk.", ['slot' => $validated['rank']]),
        ], 422);
      }
    }

    $loadEnum = function ($file) {
      $candidates = [
        config_path('enums/' . $file),
        config_path('Enums/' . $file),
        config_path('enums/' . str_replace('pathfinder_', '', $file)),
        config_path('Enums/' . str_replace('pathfinder_', '', $file)),
      ];
      foreach ($candidates as $p) {
        if (file_exists($p)) return require $p;
      }
      return [];
    };

    // Robust class lookup
    $pfClasses = $loadEnum('classes.php');
    $clsInfo = [];
    $classKey = strtolower($validated['class_name']);
    foreach ($pfClasses as $k => $c) {
      if (strcasecmp($k, $validated['class_name']) === 0 || strcasecmp($c['name'] ?? '', $validated['class_name']) === 0) {
        $clsInfo = $c;
        $classKey = $k;
        break;
      }
    }
    $classDisplayName = $clsInfo['name'] ?? ucfirst($validated['class_name']);

    // Robust race lookup
    $pfRaces = $loadEnum('races.php');
    $raceInfo = [];
    $raceKey = strtolower($validated['race']);
    foreach ($pfRaces as $k => $r) {
      if (strcasecmp($k, $validated['race']) === 0 || strcasecmp($r['name'] ?? '', $validated['race']) === 0) {
        $raceInfo = $r;
        $raceKey = $k;
        break;
      }
    }
    $raceDisplayName = $raceInfo['name'] ?? ucfirst($validated['race']);

    // Hit Die and starting HP
    $hitDie = $clsInfo['hit_die'] ?? 'd10';
    $hdNumber = (int) filter_var($hitDie, FILTER_SANITIZE_NUMBER_INT) ?: 10;
    $conMod = (int) floor(($validated['con'] - 10) / 2);
    $startingHp = max(1, $hdNumber + $conMod) + ($startLevel - 1) * max(1, (int) ceil($hdNumber / 2) + 1 + $conMod);

    // BAB and saves at the selected level
    $babConfig = $loadEnum('bab.php');
    $babTableKey = $clsInfo['bab_table'] ?? 'bab_section_1';
    $bab = $babConfig[$babTableKey][$startLevel] ?? '+1';
    $classSaves = $clsInfo['saves'][$startLevel] ?? ['fort' => '+2', 'ref' => '+0', 'will' => '+0'];
    $castingStat = $clsInfo['casting_stat'] ?? 'none';

    $initialSpecials = [];
    foreach (($clsInfo['specials'] ?? []) as $specialLevel => $specStr) {
      if ((int) $specialLevel < 1 || (int) $specialLevel > $startLevel || empty($specStr)) continue;
      if ($specStr !== '—' && $specStr !== '-') {
        $parts = array_filter(array_map('trim', explode(',', $specStr)));
        foreach ($parts as $part) {
          $initialSpecials[] = [
            'badge' => 'Lvl ' . $specialLevel,
            'title' => ucfirst($part),
            'desc' => "{$classDisplayName} Lvl {$specialLevel} Class Feature",
          ];
        }
      }
    }

    $charId = 'char_' . round(microtime(true) * 1000);

    $initialSheetData = [
      'charId' => $charId,
      'name' => $validated['character_name'],
      'player' => $user->name,
      'alignment' => 'Lawful Good (LG)',
      'level' => $startLevel,
      'deity' => '',
      'classKey' => $classKey,
      'className' => $classDisplayName,
      'race' => $raceDisplayName,
      'rank' => $guildRank,
      'character_type' => $charType,
      'size' => $raceInfo['size'] ?? 'Medium',
      'gender' => 'Male',
      'age' => 25,
      'height' => "6'0\"",
      'weight' => '180 lbs',
      'eyes' => 'Blue',
      'hair' => 'Blonde',
      'skin' => 'Fair',
      'str' => $validated['str'],
      'dex' => $validated['dex'],
      'con' => $validated['con'],
      'int' => $validated['int'],
      'wis' => $validated['wis'],
      'cha' => $validated['cha'],
      'abilityScores' => [
        'str' => $validated['str'],
        'dex' => $validated['dex'],
        'con' => $validated['con'],
        'int' => $validated['int'],
        'wis' => $validated['wis'],
        'cha' => $validated['cha'],
      ],
      'currentHp' => $startingHp,
      'maxHp' => $startingHp,
      'hpExtraMisc' => 0,
      'tempHp' => 0,
      'nonLethal' => 0,
      'hitDie' => $hitDie,
      'speedBase' => (int) filter_var($raceInfo['speed'] ?? '30 ft.', FILTER_SANITIZE_NUMBER_INT) ?: 30,
      'speedArmor' => 30,
      'initMisc' => 0,
      'acArmor' => 0,
      'acShield' => 0,
      'acDex' => (int) floor(($validated['dex'] - 10) / 2),
      'acSize' => 0,
      'acNat' => 0,
      'acDef' => 0,
      'acMisc' => 0,
      'ffMisc' => 0,
      'touchMisc' => 0,
      'dr' => '',
      'sr' => '',
      'fortBase' => (int) filter_var($classSaves['fort'] ?? '+2', FILTER_SANITIZE_NUMBER_INT),
      'fortMagic' => 0,
      'fortMisc' => 0,
      'fortTemp' => 0,
      'refBase' => (int) filter_var($classSaves['ref'] ?? '+0', FILTER_SANITIZE_NUMBER_INT),
      'refMagic' => 0,
      'refMisc' => 0,
      'refTemp' => 0,
      'willBase' => (int) filter_var($classSaves['will'] ?? '+0', FILTER_SANITIZE_NUMBER_INT),
      'willMagic' => 0,
      'willMisc' => 0,
      'willTemp' => 0,
      'bab' => $bab,
      'cmbSize' => 0,
      'cmbMisc' => 0,
      'cmdSize' => 0,
      'cmdMisc' => 0,
      'skills' => [],
      'weapons' => ($classKey === 'alchemist') ? [
        [
          'name' => 'Bomb',
          'atkType' => 'ranged',
          'type' => 'Fire',
          'range' => '20 ft.',
          'baseDie' => (int) ceil($startLevel / 2) . 'd6',
          'enh' => 0,
          'miscAtk' => 0,
          'critRange' => '20',
          'critMult' => 2,
          'ammo' => max(1, $startLevel + (int) floor(($validated['int'] - 10) / 2)) . '/day',
          'atkBonus' => sprintf('%+d', (int) explode('/', $bab)[0] + (int) floor(($validated['dex'] - 10) / 2)),
          'dmg' => (int) ceil($startLevel / 2) . 'd6' . (((int) floor(($validated['int'] - 10) / 2)) !== 0 ? sprintf('%+d', (int) floor(($validated['int'] - 10) / 2)) : ''),
          'critDmg' => (int) ceil($startLevel / 2) * 2 . 'd6' . (((int) floor(($validated['int'] - 10) / 2)) !== 0 ? sprintf('%+d', (int) floor(($validated['int'] - 10) / 2) * 2) : ''),
        ]
      ] : [],
      'acItems' => [],
      'gear' => [],
      'feats' => [],
      'traits' => [
        'uye' => ['name' => '', 'desc' => ''],
        'kidemli' => ['name' => '', 'desc' => ''],
        'uzman' => ['name' => '', 'desc' => ''],
      ],
      'specials' => $initialSpecials,
      'castingStat' => $castingStat,
      'spells' => ['castingStat' => $castingStat, 'slots' => [], 'list' => []],
      'money' => ['cp' => 0, 'sp' => 0, 'gp' => 150, 'pp' => 0],
      'currentXp' => $startingXp,
      'nextLevelXp' => $thresholds[$startLevel + 1] ?? $startingXp,
    ];

    $profile = \App\Models\CharacterProfile::create([
      'character_id' => $charId,
      'user_id' => $user->id,
      'character_name' => $validated['character_name'],
      'player_name' => $user->name,
      'race' => $raceDisplayName,
      'class_name' => $classDisplayName,
      'level' => $startLevel,
      'rank' => ucfirst(strtolower($validated['rank'])),
      'character_type' => $charType,
      'str' => $validated['str'],
      'dex' => $validated['dex'],
      'con' => $validated['con'],
      'int' => $validated['int'],
      'wis' => $validated['wis'],
      'cha' => $validated['cha'],
      'hp' => $startingHp,
      'max_hp' => $startingHp,
      'hit_die' => $hitDie,
      'bab' => $bab,
      'fort_save' => $classSaves['fort'] ?? '+2',
      'ref_save' => $classSaves['ref'] ?? '+0',
      'will_save' => $classSaves['will'] ?? '+0',
      'sheet_data' => $initialSheetData,
    ]);

    // Also persist into core Character model
    $rankModel = \App\Models\Rank::where('name', $guildRank)->first();
    if (!$rankModel && \Illuminate\Support\Facades\Schema::hasTable('ranks')) {
      $rankModel = \App\Models\Rank::firstOrCreate(
        ['name' => $guildRank],
        ['hierarchy_order' => $isClerk ? 2 : 1, 'base_floor_xp' => 0.00]
      );
    }
    $char = \App\Models\Character::firstOrCreate(
      ['name' => $validated['character_name']],
      [
        'user_id' => $user->id,
        'character_type' => strtoupper($charType),
        'status' => 'ACTIVE',
        'rank_id' => $rankModel?->id,
        'current_level' => $startLevel,
        'allowance_sp' => 0.00,
        'rank_floor_xp' => $startingXp,
        'total_xp' => $startingXp,
      ]
    );
    if ((int) $char->user_id !== (int) $user->id) {
      throw \Illuminate\Validation\ValidationException::withMessages([
        'character_name' => __('The character name is already in use.'),
      ]);
    }
    $profile->character_id = (string) $char->id;
    $profileSheet = $profile->sheet_data;
    $profileSheet['charId'] = (string) $char->id;
    $profile->sheet_data = $profileSheet;
    $profile->save();
    if (\Illuminate\Support\Facades\Schema::hasTable('character_xp')) {
      \App\Models\CharacterXp::create([
        'character_id' => $char->id, 'current_level' => $startLevel, 'total_xp' => $startingXp,
        'quest_xp' => 0, 'report_xp' => 0, 'bailiff_xp' => 0, 'ex_char_xp' => 0, 'wiki_xp' => 0,
      ]);
    }

    // Ensure CharacterInfo exists
    \App\Models\CharacterInfo::firstOrCreate(
      ['character_id' => $char->id],
      [
        'class_and_level' => "{$classDisplayName} {$startLevel}",
        'race' => $raceDisplayName,
        'alignment' => 'TN',
        'hp_max' => $startingHp,
        'hp_current' => $startingHp,
        'armor_class_total' => 10 + (int) floor(($validated['dex'] - 10) / 2),
        'touch_ac' => 10 + (int) floor(($validated['dex'] - 10) / 2),
        'flat_footed_ac' => 10,
        'pocket_money' => ['pp' => 0, 'gp' => 150, 'sp' => 0, 'cp' => 0],
      ]
    );

    // Sync with PlayerXp model
    \App\Models\PlayerXp::firstOrCreate(
      ['character_name' => $validated['character_name']],
      [
        'user_id' => $user->id,
        'player_name' => $user->name,
        'status' => 'active',
        'rank' => $guildRank,
        'level' => $startLevel,
        'sessions_count' => 0,
        'rank_xp' => $startingXp,
        'total_xp' => $startingXp,
        'allowance_sp' => 0,
        ...(\Illuminate\Support\Facades\Schema::hasColumn('player_xps', 'starting_xp_floor')
          ? ['starting_xp_floor' => $startingXp] : []),
      ]
    );

    // Assign active character on user if not set
    if (!$isClerk && !$user->active_main_character_id) {
      $user->update(['active_main_character_id' => $char->id]);
    } elseif ($isClerk && !$user->active_clerk_character_id) {
      $user->update(['active_clerk_character_id' => $char->id]);
    }

    if (empty($user->current_character)) {
      app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, $profile->character_name);
    }

    return response()->json([
      'success' => true,
      'message' => __(':name (:rank) created successfully!', ['name' => $profile->character_name, 'rank' => $profile->rank]),
      'character' => $profile,
    ]);
  }

  private function startingXpForLevel(int $level): int
  {
    $thresholds = \App\Models\LevelThreshold::orderBy('level')->pluck('required_xp', 'level')->all();
    if ($thresholds === []) {
      $thresholds = \App\Models\PlayerXp::getXpThresholds();
    }
    $threshold = $thresholds[$level] ?? null;
    if (!is_numeric($threshold) || $threshold < 0) {
      throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The selected starting level has no valid XP threshold.')]);
    }
    $xp = (int) floor((float) $threshold);
    if (\App\Models\LevelThreshold::calculateLevelFromXp($xp) !== $level) {
      throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The selected starting level has no valid XP threshold.')]);
    }
    return $xp;
  }

  private function activeProfilesForUser(\App\Models\User $user): \Illuminate\Support\Collection
  {
    $profiles = \App\Models\CharacterProfile::where('user_id', $user->id)
      ->orderByRaw("CASE WHEN rank = 'Main' OR character_type = 'Main' THEN 1 WHEN rank = 'Clerk' OR character_type = 'Clerk' THEN 2 ELSE 3 END")
      ->orderBy('id', 'asc')->get();
    $ids = $profiles->map(fn ($profile) => (string) $profile->getRawOriginal('character_id'))
      ->filter(fn ($id) => $id !== '' && ctype_digit($id))->all();
    $characters = \App\Models\Character::whereIn('id', $ids)->get()->keyBy('id');
    // A character marked KIA/MIA/retired in the XP Tracker is never an active hero.
    $fallenInTracker = \App\Models\PlayerXp::where('user_id', $user->id)
      ->whereIn('status', \App\ValiantShade\Services\CharacterLifecycleService::FALLEN_STATUSES)
      ->pluck('character_name')->map(fn ($name) => mb_strtolower(trim($name)))->all();

    return $profiles->filter(function ($profile) use ($characters, $user, $fallenInTracker) {
      if (in_array(mb_strtolower(trim($profile->character_name)), $fallenInTracker, true)) {
        return false;
      }
      $character = $characters->get((string) $profile->getRawOriginal('character_id'));
      return !$character || ((int) $character->user_id === (int) $user->id
        && !in_array($character->status, ['KIA', 'MIA', 'INACTIVE', 'TRAVELER'], true));
    })->values();
  }

  public function deleteCharacter(Request $request, $id)
  {
    $user = Auth::user();
    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => __('Unauthorized.'),
      ], 401);
    }

    $profile = \App\Models\CharacterProfile::where('user_id', $user->id)
      ->where(function ($q) use ($id) {
        $q->where('character_id', (string) $id);
        if (is_numeric($id)) {
          $q->orWhere('id', (int) $id);
        }
      })
      ->first();

    if (!$profile) {
      return response()->json([
        'success' => false,
        'message' => __('Character not found or you do not have permission to delete it.'),
      ], 404);
    }

    app(\App\ValiantShade\Services\ExpertPoolService::class)->transaction(function () use ($user, $profile) {
      $user = \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
      $profile = \App\Models\CharacterProfile::whereKey($profile->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
      if ($user->current_character === $profile->character_name) {
        $nextChar = $this->activeProfilesForUser($user)->first(fn ($item) => $item->id !== $profile->id);
        app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, $nextChar?->character_name);
      }
      $profile->delete();
    });

    $name = $profile->character_name;

    return response()->json([
      'success' => true,
      'message' => __('Character :name deleted successfully.', ['name' => $name]),
    ]);
  }

  public function setActiveCharacter(Request $request)
  {
    $user = Auth::user();
    if (!$user) {
      return response()->json(['success' => false, 'message' => __('Unauthorized.')], 401);
    }

    $name = $request->input('character');
    $profile = \App\Models\CharacterProfile::where('user_id', $user->id)
      ->where('character_name', $name)
      ->first();

    if ($profile) {
      app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, $profile->character_name);
      return response()->json(['success' => true, 'character' => $profile->character_name]);
    }

    return response()->json(['success' => false, 'message' => __('Character not found.')], 404);
  }

  /**
   * The owner retires their own living character or declares it dead (KIA).
   * Uses the same life-cycle sync as the XP Tracker: status, slot release and graveyard.
   */
  public function endCharacter(Request $request)
  {
    $validated = $request->validate([
      'character' => ['required', 'string', 'max:255'],
      'status' => ['required', 'in:retired,kia'],
    ]);
    $user = $request->user();
    $name = mb_strtolower(trim($validated['character']));
    $trackers = \App\Models\PlayerXp::where('user_id', $user->id)
      ->whereNotIn('status', \App\ValiantShade\Services\CharacterLifecycleService::FALLEN_STATUSES)
      ->get()
      ->filter(fn ($row) => mb_strtolower(trim((string) $row->character_name)) === $name);

    if ($trackers->count() !== 1) {
      return response()->json(['success' => false, 'message' => __('Character not found.')], 404);
    }

    $reason = $validated['status'] === 'kia' ? __('Declared dead by the player') : __('Retired by the player');
    app(\App\ValiantShade\Services\CharacterLifecycleService::class)
      ->changeStatus($trackers->first()->id, $validated['status'], $reason);

    return response()->json(['success' => true]);
  }

  public function linkInheritance(Request $request)
  {
    $validated = $request->validate([
      'character_id' => ['required', 'integer', 'min:1'],
      'predecessor_id' => ['required', 'integer', 'min:1'],
    ]);
    $character = \App\Models\Character::where('user_id', $request->user()->id)
      ->whereKey($validated['character_id'])->firstOrFail();
    try {
      $character = app(\App\Services\GraveyardService::class)
        ->injectInheritance($character, (int) $validated['predecessor_id']);
    } catch (\InvalidArgumentException $exception) {
      throw \Illuminate\Validation\ValidationException::withMessages(['predecessor_id' => $exception->getMessage()]);
    }

    return response()->json(['success' => true, 'total_xp' => $character->total_xp, 'level' => $character->current_level]);
  }

  /**
   * Get list of claimable characters from the XP registry (characters table).
   */
  public function getClaimableCharacters(Request $request)
  {
    $search = $request->query('q', '');
    $query = \App\Models\Character::with('rank')
      ->whereNotNull('name')
      ->where('name', '!=', '')
      ->where(function ($query) use ($request) {
        $query->where('user_id', $request->user()->id)
          ->orWhereHas('user', function ($owner) {
            $owner->where('status', 0)->whereRaw('LOWER(name) LIKE ?', ['unknown%']);
          });
      })
      ->orderByRaw('LOWER(TRIM(name)) ASC');

    if (!empty($search)) {
      $term = mb_strtolower(trim($search));
      $query->whereRaw('LOWER(name) LIKE ?', ["%{$term}%"]);
    }

    $chars = $query->get()->map(function ($c) use ($request) {
      return [
        'id' => $c->id,
        'name' => $c->name,
        'level' => (int) $c->current_level,
        'total_xp' => (float) $c->total_xp,
        'character_type' => $c->character_type ?: 'MAIN',
        'status' => $c->status,
        'is_owned' => (int) $c->user_id === (int) $request->user()->id,
        'rank_name' => $c->rank?->name ?? 'Üye',
        'allowance_sp' => (float) ($c->allowance_sp ?? 0),
      ];
    });

    return response()->json([
      'success' => true,
      'characters' => $chars,
    ]);
  }

  /**
   * Get detailed progression, feats, stats, and requirements for a claimable character.
   */
  public function getClaimableCharacterDetails($idOrName)
  {
    $character = \App\Models\Character::with('rank')
      ->where('id', is_numeric($idOrName) ? (int)$idOrName : 0)
      ->orWhere('name', $idOrName)
      ->first();

    if (!$character) {
      return response()->json([
        'success' => false,
        'message' => __('Character not found in XP registry.'),
      ], 404);
    }

    $lvl = max(1, (int) $character->current_level);

    // Existing feats from CharacterFeat
    $feats = \App\Models\CharacterFeat::where('character_id', $character->id)
      ->orWhere('character_name', $character->name)
      ->orderBy('level')
      ->get()
      ->map(function ($f) {
        return [
          'level' => (int) $f->level,
          'feat_name' => $f->feat_name,
          'feat_type' => $f->feat_type ?: 'General',
          'notes' => $f->notes,
        ];
      });

    // Check if character_info or character_profile exists
    $info = \App\Models\CharacterInfo::where('character_id', $character->id)->first();
    $profile = \App\Models\CharacterProfile::where('character_name', $character->name)->first();

    // Required odd-level feat slots: 1, 3, 5, ..., up to $lvl
    $requiredFeatLevels = [];
    for ($i = 1; $i <= $lvl; $i += 2) {
      $requiredFeatLevels[] = $i;
    }

    $suggestedClass = 'Fighter';
    $suggestedArchetype = '';

    if ($profile && !empty($profile->class_name)) {
      $suggestedClass = $profile->class_name;
      $suggestedArchetype = $profile->archetype ?: '';
    } elseif ($info && !empty($info->class_and_level)) {
      $cleanClassAndLvl = trim($info->class_and_level);
      if (strpos($cleanClassAndLvl, '(') !== false) {
        $parts = explode('(', $cleanClassAndLvl);
        $suggestedClass = trim($parts[0]);
        $suggestedArchetype = trim(str_replace(')', '', $parts[1]));
      } else {
        $suggestedClass = explode(' ', $cleanClassAndLvl)[0];
      }
    } elseif ($feats->contains(function ($f) {
      return stripos($f['feat_name'], 'Discovery') !== false || stripos($f['feat_name'], 'Extract') !== false || stripos($f['feat_name'], 'Brew Potion') !== false;
    })) {
      $suggestedClass = 'Alchemist';
    } elseif ($feats->contains(function ($f) {
      return stripos($f['feat_name'], 'Sneak Attack') !== false || stripos($f['feat_name'], 'Rogue Talent') !== false;
    })) {
      $suggestedClass = 'Rogue';
    } elseif ($character->rank && strcasecmp($character->rank->name, 'Clerk') === 0) {
      $suggestedClass = 'Expert';
    }

    return response()->json([
      'success' => true,
      'character' => [
        'id' => $character->id,
        'name' => $character->name,
        'level' => $lvl,
        'total_xp' => (float) $character->total_xp,
        'rank' => $character->rank?->name ?? 'Üye',
        'character_type' => $character->character_type ?: 'MAIN',
        'allowance_sp' => (float) ($character->allowance_sp ?? 0),
        'suggested_race' => PathfinderCatalog::raceName($profile?->race ?: ($info?->race ?: 'Human')),
        'suggested_class' => $suggestedClass,
        'suggested_archetype' => $suggestedArchetype ?: ($profile?->archetype ?: ''),
        'suggested_stats' => [
          'str' => (int) ($profile?->str ?: ($info?->strength ?: 14)),
          'dex' => (int) ($profile?->dex ?: ($info?->dexterity ?: 14)),
          'con' => (int) ($profile?->con ?: ($info?->constitution ?: 14)),
          'int' => (int) ($profile?->int ?: ($info?->intelligence ?: 14)),
          'wis' => (int) ($profile?->wis ?: ($info?->wisdom ?: 10)),
          'cha' => (int) ($profile?->cha ?: ($info?->charisma ?: 10)),
        ],
        'existing_feats' => $feats,
        'required_feat_levels' => $requiredFeatLevels,
      ],
    ]);
  }

  /**
   * Get all Pathfinder traits from enum catalog.
   */
  public function getTraits()
  {
    $traitsFile = file_exists(config_path('enums/traits.php'))
      ? config_path('enums/traits.php')
      : (file_exists(config_path('enums/pathfinder_traits.php')) ? config_path('enums/pathfinder_traits.php') : null);
    $traits = $traitsFile ? require $traitsFile : [];

    return response()->json([
      'success' => true,
      'traits' => $traits,
      'total' => count($traits),
    ]);
  }

  /**
   * Claim an existing character from the XP registry at their real level.
   * Enforces mandatory Class, Traits, and Feats up to their current level.
   */
  public function claimCharacter(Request $request)
  {
    $user = Auth::user();
    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => __('Please sign in to claim a character.'),
      ], 401);
    }

    $validated = $request->validate([
      'character_id' => ['required', 'integer', 'min:1'],
      'predecessor_id' => ['nullable', 'integer', 'min:1'],
      'start_level' => ['nullable', 'integer', 'min:1', 'max:20'],
      'race' => ['required', 'string', 'max:50'],
      'class_name' => ['required', 'string', 'max:50'],
      'archetype' => ['nullable', 'string', 'max:50'],
      'str' => ['required', 'integer', 'min:1', 'max:30'],
      'dex' => ['required', 'integer', 'min:1', 'max:30'],
      'con' => ['required', 'integer', 'min:1', 'max:30'],
      'int' => ['required', 'integer', 'min:1', 'max:30'],
      'wis' => ['required', 'integer', 'min:1', 'max:30'],
      'cha' => ['required', 'integer', 'min:1', 'max:30'],
      'traits' => ['nullable', 'array'],
      'traits.trait_1_name' => ['nullable', 'string', 'max:100'],
      'traits.trait_1_desc' => ['nullable', 'string', 'max:500'],
      'traits.trait_2_name' => ['nullable', 'string', 'max:100'],
      'traits.trait_2_desc' => ['nullable', 'string', 'max:500'],
      'traits.trait_3_name' => ['nullable', 'string', 'max:100'],
      'traits.trait_3_desc' => ['nullable', 'string', 'max:500'],
      'traits.rank_trait_name' => ['nullable', 'string', 'max:100'],
      'traits.rank_trait_desc' => ['nullable', 'string', 'max:500'],
      'feats' => ['nullable', 'array'],
    ]);

    return app(\App\ValiantShade\Services\ExpertPoolService::class)->transaction(function () use ($validated, $user) {
    \App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    $character = \App\Models\Character::with('rank')
      ->with('user')
      ->whereKey($validated['character_id'])
      ->lockForUpdate()
      ->first();

    if (!$character) {
      return response()->json([
        'success' => false,
        'message' => __('Selected character was not found in the XP registry.'),
      ], 404);
    }

    $previousOwner = $character->user;
    $placeholder = $previousOwner && (int) $previousOwner->status === 0
      && str_starts_with(mb_strtolower(trim((string) $previousOwner->name)), 'unknown');
    if ((int) $character->user_id !== (int) $user->id && ! $placeholder) {
      return response()->json(['success' => false, 'message' => __('This character belongs to another player.')], 403);
    }

    $existingProfile = \App\Models\CharacterProfile::where('character_name', $character->name)->lockForUpdate()->first();
    if ($existingProfile && (($existingProfile->character_id && (int) $existingProfile->character_id !== (int) $character->id)
      || ($existingProfile->user_id && !in_array((int) $existingProfile->user_id, [(int) $user->id, (int) $character->user_id], true)))) {
      return response()->json(['success' => false, 'message' => __('The character profile conflicts with an existing record.')], 422);
    }

    $trackers = \App\Models\PlayerXp::where('character_name', $character->name)
      ->where('user_id', $character->user_id)->lockForUpdate()->get();
    if ($trackers->count() > 1) {
      return response()->json(['success' => false, 'message' => __('Multiple XP records match this character.')], 422);
    }

    $charRankType = ($character->character_type === 'CLERK' || strcasecmp($character->rank?->name ?? '', 'Clerk') === 0) ? 'Clerk' : 'Main';
    $fallen = in_array($character->status, ['KIA', 'MIA'], true);

    $rankTaken = !$fallen && \App\Models\Character::where('user_id', $user->id)
      ->where('id', '!=', $character->id)
      ->where('status', 'ACTIVE')
      ->where('character_type', strtoupper($charRankType))
      ->exists();

    if ($rankTaken) {
      return response()->json([
        'success' => false,
        'message' => __("You already have a :rank character. You can only own one Main and one Clerk.", ['rank' => $charRankType]),
      ], 422);
    }

    if (isset($validated['start_level'])) {
      if ($fallen || $existingProfile || $trackers->count() !== 1 || (float) $character->rank_floor_xp !== 0.0
        || (float) $character->ex_char_xp !== 0.0 || (int) $trackers->first()->rank_xp !== 0) {
        throw \Illuminate\Validation\ValidationException::withMessages([
          'start_level' => __('Starting level can only be set on an unclaimed character without existing rank or inheritance XP.'),
        ]);
      }
      if ($charRankType === 'Clerk' && (int) $validated['start_level'] !== 3) {
        throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('A new Clerk starts at level 3 with 3,300 rank XP.')]);
      }
      $tracker = $trackers->first();
      $components = (float) $character->quest_xp + (float) $character->report_xp
        + (float) $character->bailiff_xp + (float) $character->wiki_xp
        + (int) $character->xp_rounding_adjustment;
      if (abs($components - (float) $character->total_xp) > 0.001
        || (float) $tracker->total_xp !== (float) $character->total_xp
        || (float) $tracker->mission_xp !== (float) $character->quest_xp
        || (float) $tracker->report_xp !== (float) $character->report_xp
        || (float) $tracker->bailiff_xp !== (float) $character->bailiff_xp
        || (float) $tracker->bonus_xp !== (float) $character->wiki_xp
        || (int) $tracker->extra_xp !== 0
        || (int) $tracker->xp_rounding_adjustment !== (int) $character->xp_rounding_adjustment) {
        throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The character and XP tracker do not agree; starting level requires manual review.')]);
      }
      $floor = $charRankType === 'Clerk' ? 3300 : $this->startingXpForLevel((int) $validated['start_level']);
      if (\App\Models\LevelThreshold::calculateLevelFromXp($floor) !== (int) $validated['start_level']) {
        throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The selected starting level has no valid XP threshold.')]);
      }
      $xpRecord = null;
      if (\Illuminate\Support\Facades\Schema::hasTable('character_xp')) {
        $xpRecord = \App\Models\CharacterXp::withTrashed()->where('character_id', $character->id)->lockForUpdate()->first();
        if ($xpRecord) {
          foreach (['total_xp', 'quest_xp', 'report_xp', 'bailiff_xp', 'ex_char_xp', 'wiki_xp'] as $field) {
            if ((float) $xpRecord->$field !== (float) $character->$field) {
              throw \Illuminate\Validation\ValidationException::withMessages(['start_level' => __('The character XP record does not agree; starting level requires manual review.')]);
            }
          }
          if ($xpRecord->trashed()) $xpRecord->restore();
        } else {
          $xpRecord = new \App\Models\CharacterXp(['character_id' => $character->id]);
        }
      }
      $additional = $charRankType === 'Clerk' ? $floor : max(0, $floor - (int) $character->total_xp);
      $character->rank_floor_xp = $additional;
      $character->total_xp += $additional;
      $character->current_level = \App\Models\LevelThreshold::calculateLevelFromXp($character->total_xp);
      $tracker->rank_xp = $additional;
      if (\Illuminate\Support\Facades\Schema::hasColumn('player_xps', 'starting_xp_floor')) {
        $tracker->starting_xp_floor = $floor;
      }
      $tracker->total_xp += $additional;
      $tracker->level = $character->current_level;
      if ($charRankType !== 'Clerk') {
        $tracker->rank = \App\Models\Character::calculateRankFromLevelAndSessions($tracker->level, $tracker->sessions_count);
        $character->rank_id = \App\Models\Rank::where('name', $tracker->rank)->value('id') ?? $character->rank_id;
      }
      $character->saveQuietly();
      $tracker->save();
      if ($xpRecord) {
        $xpRecord->fill([
          'current_level' => $character->current_level, 'total_xp' => $character->total_xp,
          'quest_xp' => $character->quest_xp, 'report_xp' => $character->report_xp,
          'bailiff_xp' => $character->bailiff_xp, 'ex_char_xp' => $character->ex_char_xp,
          'wiki_xp' => $character->wiki_xp,
        ])->save();
      }
    }

    if (!empty($validated['predecessor_id'])) {
      $character->user_id = $user->id;
      $character->saveQuietly();
      if ($trackers->count() === 1) {
        $trackers->first()->update(['user_id' => $user->id, 'player_name' => $user->display_name]);
      }
      try {
        $character = app(\App\Services\GraveyardService::class)
          ->injectInheritance($character, (int) $validated['predecessor_id']);
      } catch (\InvalidArgumentException $exception) {
        throw \Illuminate\Validation\ValidationException::withMessages(['predecessor_id' => $exception->getMessage()]);
      }
    }

    $lvl = max(1, (int) $character->current_level);

    // Determine class hit die and starting HP at $lvl
    $loadEnum = function ($file) {
      $p1 = config_path('enums/' . $file);
      if (file_exists($p1)) return require $p1;
      $p2 = config_path('Enums/' . $file);
      if (file_exists($p2)) return require $p2;
      return [];
    };
    $pfClasses = PathfinderCatalog::classes();
    $classKey = PathfinderCatalog::classKey($validated['class_name']) ?? strtolower($validated['class_name']);
    $validated['race'] = PathfinderCatalog::raceName($validated['race']);
    $raceTraits = PathfinderCatalog::raceTraits($validated['race']);
    $clsInfo = $pfClasses[$classKey] ?? [];
    $hitDie = $clsInfo['hit_die'] ?? 'd10';
    $hdNumber = (int) filter_var($hitDie, FILTER_SANITIZE_NUMBER_INT) ?: 10;
    $conMod = (int) floor(($validated['con'] - 10) / 2);

    // Standard Pathfinder HP calculation for level $lvl
    $firstLevelHp = max(1, $hdNumber + $conMod);
    $perLevelHp = max(1, (int)ceil($hdNumber / 2) + 1 + $conMod);
    $totalMaxHp = $firstLevelHp + max(0, $lvl - 1) * $perLevelHp;

    // BAB and Saves at $lvl
    $babConfig = $loadEnum('bab.php');
    $progressionsConfig = $pfClasses;
    $babTableKey = $clsInfo['bab_table'] ?? 'bab_section_1';
    $bab = $babConfig[$babTableKey][$lvl] ?? '+1';
    $classSaves = $progressionsConfig[$classKey]['saves'][$lvl] ?? ['fort' => '+2', 'ref' => '+0', 'will' => '+0'];
    $castingStat = $progressionsConfig[$classKey]['casting_stat'] ?? 'none';

    // Format traits (3 slots: Trait 1 / Üye, Trait 2 / Kıdemli, Trait 3 / Uzman)
    $traitsInput = $validated['traits'] ?? [];
    $t1Name = trim($traitsInput['trait_1_name'] ?? ($traitsInput['uye']['name'] ?? ''));
    $t1Desc = trim($traitsInput['trait_1_desc'] ?? ($traitsInput['uye']['desc'] ?? ''));
    $t2Name = trim($traitsInput['trait_2_name'] ?? ($traitsInput['kidemli']['name'] ?? ''));
    $t2Desc = trim($traitsInput['trait_2_desc'] ?? ($traitsInput['kidemli']['desc'] ?? ''));
    $t3Name = trim($traitsInput['trait_3_name'] ?? ($traitsInput['rank_trait_name'] ?? ($traitsInput['uzman']['name'] ?? '')));
    $t3Desc = trim($traitsInput['trait_3_desc'] ?? ($traitsInput['rank_trait_desc'] ?? ($traitsInput['uzman']['desc'] ?? '')));

    $formattedTraits = [
      'trait_1' => [
        'name' => $t1Name,
        'desc' => $t1Desc,
      ],
      'trait_2' => [
        'name' => $t2Name,
        'desc' => $t2Desc,
      ],
      'trait_3' => [
        'name' => $t3Name,
        'desc' => $t3Desc,
      ],
      'rank_trait' => [
        'name' => $t3Name,
        'desc' => $t3Desc,
      ],
      'uye' => [
        'name' => $t1Name,
        'desc' => $t1Desc,
      ],
      'kidemli' => [
        'name' => $t2Name,
        'desc' => $t2Desc,
      ],
      'uzman' => [
        'name' => $t3Name,
        'desc' => $t3Desc,
      ],
    ];

    // Format feats
    $formattedFeats = [];
    if (!empty($validated['feats']) && is_array($validated['feats'])) {
      foreach ($validated['feats'] as $lvlKey => $fVal) {
        $fName = is_array($fVal) ? ($fVal['name'] ?? '') : (string)$fVal;
        $fType = is_array($fVal) ? ($fVal['type'] ?? 'General') : 'General';
        if (!empty(trim($fName))) {
          $formattedFeats[] = [
            'level' => (int) $lvlKey,
            'name' => trim($fName),
            'type' => $fType,
          ];
          // Also persist/update in CharacterFeat
          \App\Models\CharacterFeat::updateOrCreate(
            [
              'character_id' => $character->id,
              'level' => (int) $lvlKey,
            ],
            [
              'character_name' => $character->name,
              'feat_name' => trim($fName),
              'feat_type' => $fType,
            ]
          );
        }
      }
    } else {
      // Pull existing feats if any already exist for this character
      $existingFeats = \App\Models\CharacterFeat::where('character_id', $character->id)->get();
      foreach ($existingFeats as $ef) {
        $formattedFeats[] = [
          'level' => (int) $ef->level,
          'name' => $ef->feat_name,
          'type' => $ef->feat_type ?? 'General',
        ];
      }
    }

    $nextXpThreshold = \App\Models\LevelThreshold::where('level', '>', $lvl)->orderBy('level')->value('required_xp') ?? ((float)$character->total_xp + 50000);

    // Initial sheet data at real level!
    $sheetData = [
      'charId' => (string) $character->id,
      'name' => $character->name,
      'player' => $user->name,
      'alignment' => 'Neutral Good (NG)',
      'level' => $lvl,
      'classKey' => $classKey,
      'className' => $clsInfo['name'] ?? ucfirst($validated['class_name']),
      'archetype' => $validated['archetype'] ?? '',
      'race' => $validated['race'],
      'rank' => $charRankType,
      'character_type' => $charRankType,
      'guild_rank' => $character->rank?->name ?? 'Üye',
      'size' => $raceTraits['size'],
      'speedBase' => $raceTraits['speed'],
      'str' => $validated['str'],
      'dex' => $validated['dex'],
      'con' => $validated['con'],
      'int' => $validated['int'],
      'wis' => $validated['wis'],
      'cha' => $validated['cha'],
      'abilityScores' => [
        'str' => $validated['str'],
        'dex' => $validated['dex'],
        'con' => $validated['con'],
        'int' => $validated['int'],
        'wis' => $validated['wis'],
        'cha' => $validated['cha'],
      ],
      'currentHp' => $totalMaxHp,
      'maxHp' => $totalMaxHp,
      'hitDie' => $hitDie,
      'bab' => $bab,
      'fortBase' => (int) filter_var($classSaves['fort'] ?? '+2', FILTER_SANITIZE_NUMBER_INT),
      'refBase' => (int) filter_var($classSaves['ref'] ?? '+0', FILTER_SANITIZE_NUMBER_INT),
      'willBase' => (int) filter_var($classSaves['will'] ?? '+0', FILTER_SANITIZE_NUMBER_INT),
      'acDex' => (int) floor(($validated['dex'] - 10) / 2),
      'feats' => $formattedFeats,
      'traits' => $formattedTraits,
      'currentXp' => (float) $character->total_xp,
      'nextLevelXp' => (float) $nextXpThreshold,
      'money' => ['cp' => 0, 'sp' => (float)($character->allowance_sp ?? 0), 'gp' => 150 + round(($character->allowance_sp ?? 0)/10, 2), 'pp' => 0],
    ];

    // Claiming a character again updates its identity and stats but keeps the rest of the player's sheet.
    if ($existingProfile && (int) $existingProfile->user_id === (int) $user->id && !empty($existingProfile->sheet_data)) {
      $keep = ['alignment', 'money'];
      if (empty($validated['feats'])) $keep[] = 'feats';
      if (empty($validated['traits'])) $keep[] = 'traits';
      if ($existingProfile->race === $validated['race']) array_push($keep, 'size', 'speedBase');
      $savedSheet = $existingProfile->sheet_data;
      $nested = is_array($savedSheet['sheetData'] ?? null);
      $saved = $nested ? $savedSheet['sheetData'] : $savedSheet;
      $changes = array_diff_key($sheetData, array_intersect_key(array_flip($keep), $saved));
      $sheetData = array_replace($savedSheet, $changes);
      if ($nested) {
        $sheetData['sheetData'] = array_replace($saved, $changes);
      }
    }

    // Create or update CharacterProfile
    $profile = \App\Models\CharacterProfile::updateOrCreate(
      ['character_name' => $character->name],
      [
        'character_id' => (string) $character->id,
        'user_id' => $user->id,
        'player_name' => $user->name,
        // First: the stats below are written into the sheet as well
        'sheet_data' => $sheetData,
        'race' => $validated['race'],
        'class_name' => $clsInfo['name'] ?? ucfirst($validated['class_name']),
        'archetype' => $validated['archetype'] ?? '',
        'level' => $lvl,
        'rank' => $charRankType,
        'character_type' => $charRankType,
        'str' => $validated['str'],
        'dex' => $validated['dex'],
        'con' => $validated['con'],
        'int' => $validated['int'],
        'wis' => $validated['wis'],
        'cha' => $validated['cha'],
        'hp' => $totalMaxHp,
        'max_hp' => $totalMaxHp,
        'hit_die' => $hitDie,
        'bab' => $bab,
        'fort_save' => $classSaves['fort'] ?? '+2',
        'ref_save' => $classSaves['ref'] ?? '+0',
        'will_save' => $classSaves['will'] ?? '+0',
      ]
    );

      $character->user_id = $user->id;
      if (!$fallen) {
        $character->status = 'ACTIVE';
      }
      $components = (float) $character->rank_floor_xp + (float) $character->quest_xp
        + (float) $character->report_xp + (float) $character->bailiff_xp
        + (float) $character->ex_char_xp + (float) $character->wiki_xp;
      if (($components > 0 && abs($components - (float) $character->total_xp) > 0.001)
        || ($character->total_xp > 0 && \App\Models\LevelThreshold::calculateLevelFromXp($character->total_xp) !== $character->current_level)) {
        $character->saveQuietly();
      } else {
        $character->save();
      }

      if ($trackers->count() === 1) {
        $trackers->first()->update(['user_id' => $user->id, 'player_name' => $user->display_name]);
      }

      $selectionWarning = null;
      if (!$fallen) {
        try {
          app(\App\ValiantShade\Services\ActiveCharacterXpService::class)->switch($user, $character->name);
        } catch (\Illuminate\Validation\ValidationException $exception) {
          $balance = \App\Models\UserXp::where('user_id', $user->id)->lockForUpdate()->get();
          $canDeferSelection = empty($user->fresh()->current_character)
            && (float) $character->wiki_xp === 0.0 && (float) $character->bailiff_xp === 0.0
            && $trackers->every(fn ($tracker) => (float) $tracker->bonus_xp === 0.0 && (float) $tracker->bailiff_xp === 0.0)
            && $balance->count() <= 1
            && $balance->every(fn ($row) => (float) $row->wiki_xp === 0.0 && (float) $row->bailiff_xp === 0.0);
          if (!$canDeferSelection) {
            throw $exception;
          }
          $selectionWarning = __('Character claimed but not selected: XP snapshots require manual reconciliation.');
        }
      }

    return response()->json([
      'success' => true,
      'message' => __(':name has been claimed and initialized at Level :level with :xp XP!', [
        'name' => $character->name,
        'level' => $lvl,
        'xp' => number_format($character->total_xp, 2)
      ]),
      'character' => $profile,
      'warning' => $selectionWarning,
    ]);
    });
  }
}