@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('Feat and Traits') . ' - Pathfinder 1E')

@section('vendor-style')
@vite([
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.scss',
])
@endsection

@section('page-style')
<style>
  /* Colors come from the Vuexy theme classes (bg-label-*, btn-*); this block is layout only. */

  /* Character list beside the selected character */
  .ft-layout { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
  .ft-main { min-width: 0; }
  .ft-side-panel {
    display: flex;
    flex-direction: column;
    width: 100%;
    height: 100%;
    overflow: hidden;
    background: var(--bs-paper-bg);
  }
  .ft-side-list { flex: 1; min-height: 0; padding: 0.5rem; overflow-y: auto; }
  .ft-char {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem 0.75rem;
    border-radius: var(--bs-border-radius);
    color: var(--bs-body-color);
  }
  .ft-char[hidden], .ft-side-group[hidden], .feat-slot[hidden], .prog-row[hidden] { display: none; }
  .ft-char:hover { background: var(--bs-body-bg); color: var(--bs-body-color); }
  .ft-char:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: -2px; }
  .ft-char[aria-current] { background: var(--bs-primary-bg-subtle); }
  .ft-char-text { flex: 1; min-width: 0; line-height: 1.35; }

  @media (min-width: 992px) {
    .ft-layout { grid-template-columns: 18.5rem minmax(0, 1fr); align-items: start; }
    .ft-side { position: sticky; top: 6rem; height: calc(100vh - 7.5rem); }
    .ft-side-panel {
      border: 1px solid var(--bs-border-color);
      border-radius: var(--bs-border-radius);
    }
  }

  /* Ability scores and combat values */
  .ft-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0.5rem; }
  .ft-stat {
    padding: 0.6rem 0.25rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    text-align: center;
  }
  .ft-stat-wide { grid-column: span 2; }
  @media (min-width: 1400px) {
    .ft-stats { grid-template-columns: repeat(10, minmax(0, 1fr)); }
  }

  #traitsTable td:first-child { min-width: 11.5rem; }
  .ft-trait-desc {
    display: -webkit-box;
    overflow: hidden;
    max-width: 34rem;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    white-space: normal;
  }

  /* Progression */
  .table-progression { margin-bottom: 0; }
  .table-progression th:first-child { width: 11rem; }
  .table-progression th:last-child { width: 5rem; }
  .table-progression tbody td { vertical-align: top; white-space: normal; }
  .table-progression tbody tr:last-child td { border-bottom: 0; }
  .row-current-level > td { background: var(--bs-primary-bg-subtle); }
  .ft-level-tags { display: grid; justify-items: start; gap: 0.25rem; }
  .ft-slots { display: grid; gap: 0.5rem; }
  .feat-slot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    min-height: 3.125rem;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background: var(--bs-paper-bg);
  }
  .feat-slot[data-type="empty"], .feat-slot[data-type="upcoming"] { border-style: dashed; }
  .ft-slot-main { min-width: 0; overflow-wrap: anywhere; }
  .ft-slot-actions { display: flex; flex: none; }
  .ft-quick { display: flex; flex: 1; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
  .ft-quick .form-control { flex: 1 1 12rem; width: auto; min-width: 0; }

  /* The theme turns every icon button inside a table grey */
  .ft-stack .btn-text-danger { color: var(--bs-danger); }
  .ft-stack .btn-label-primary:not(:hover) { color: var(--bs-primary); }

  .th-sortable { cursor: pointer; user-select: none; }
  .th-sortable:hover { color: var(--bs-primary); }

  @media (max-width: 767.98px) {
    .ft-stack,
    .ft-stack tbody { display: block; }
    .ft-stack thead {
      position: absolute;
      width: 1px;
      height: 1px;
      overflow: hidden;
      clip-path: inset(50%);
    }
    .ft-stack tbody tr {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: 0.75rem;
      padding: 1rem;
      border-bottom: 1px solid var(--bs-border-color);
    }
    .ft-stack tbody tr[hidden] { display: none; }
    .ft-stack tbody td { padding: 0; border: 0; background: none; }
    .row-current-level { background: var(--bs-primary-bg-subtle); }
    .ft-stack .ft-stack-wide { grid-column: 1 / -1; grid-row: 2; }
  }
</style>
@endsection

@section('content')
@php
  $featTypes = [
    'standard' => __('Standard Feat'),
    'racial_bonus' => __('Racial Bonus'),
    'class_bonus' => __('Class Bonus'),
    'class_talent' => __('Class Talent'),
    'trait' => 'Trait',
    'reserve' => __('Planned'),
  ];
  $typeColors = [
    'standard' => 'primary',
    'racial_bonus' => 'info',
    'class_bonus' => 'warning',
    'class_talent' => 'success',
    'trait' => 'secondary',
    'reserve' => 'secondary',
  ];
  // Guild ranks use the same colors as the XP tracker
  $rankColor = fn (?string $rank) => match (mb_strtolower(trim((string) $rank))) {
    'üye', 'uye' => 'primary',
    'kıdemli', 'kidemli' => 'warning',
    'uzman' => 'success',
    default => 'secondary',
  };

  // Imported feats carry their sheet column as a note. Hide it when the level and
  // type tag already say the same thing, otherwise show it in the active language.
  $featNote = function ($feat): ?string {
    if (! preg_match('/^(?:Seviye Edinimi|Imported from column):\s*(.+)$/u', (string) $feat->notes, $match)) {
      return $feat->notes ?: null;
    }
    $source = trim($match[1]);
    $repeatsTag = match ($feat->slot_type) {
      'standard' => '/^\d+\.\s*Level$/',
      'class_bonus' => '/^\d+\.\s*Level (Class )?Bonus Feat(\/Ability)?$/',
      'racial_bonus' => '/^\d+\.\s*Level Racial Bonus Feat$/',
      default => null,
    };
    if ($repeatsTag && preg_match($repeatsTag, $source)) {
      return null;
    }

    return __('Source').': '.match (true) {
      $source === 'Seçilebilen Feat Listesi' => __('Selectable feat list'),
      $source === 'Ortak Feat Listesi' => __('Common feat list'),
      $source === 'Duplicate Feats' => __('Duplicate feats'),
      str_ends_with($source, 'Racial Bonus Feat') => __('Racial Bonus'),
      default => $source,
    };
  };
@endphp
<div class="container-xxl flex-grow-1 container-p-y">

  @if(!$featsInitialized)
    <div class="alert alert-warning" role="alert">
      {{ __('The initial feat file was not found. Existing character data was not imported; an administrator must upload the file to the server.') }}
    </div>
  @endif

  @php
    [$myCharacters, $otherCharacters] = $characters->partition(fn ($c) => (int) $c->user_id === (int) auth()->id());
    $characterGroups = array_filter([
      __('My Characters') => $myCharacters,
      __('Other Characters') => $otherCharacters,
    ], fn ($group) => $group->isNotEmpty());
  @endphp

  <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <h4 class="mb-0">{{ __('Feat and Traits') }}</h4>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" class="btn btn-label-primary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#ftCharacters" aria-controls="ftCharacters">
        <i class="icon-base ti tabler-users icon-sm me-2"></i>{{ __('Switch Character') }}
      </button>
      @if($isAdmin)
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalCreateFeatCharacter">
          <i class="icon-base ti tabler-user-plus icon-sm me-2"></i>{{ __('Add Character') }}
        </button>
      @endif
    </div>
  </div>

  @if($isAdmin)
  <div class="modal fade" id="modalCreateFeatCharacter" tabindex="-1" aria-labelledby="createFeatCharacterTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="createFeatCharacterTitle">{{ __('Add Character') }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
        </div>
        <form id="formCreateFeatCharacter">
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="newFeatCharacterOwner">{{ __('Player') }}</label>
                <select class="form-select" id="newFeatCharacterOwner" name="owner_id" required>
                  <option value="">{{ __('Select a player') }}</option>
                  @foreach($owners as $owner)
                    <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="newFeatCharacterName">{{ __('Character Name') }}</label>
                <input class="form-control" id="newFeatCharacterName" name="character_name" minlength="2" maxlength="50" required>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="newFeatCharacterRace">{{ __('Race') }}</label>
                <select class="form-select" id="newFeatCharacterRace" name="race" required>
                  <option value="">{{ __('Select a race') }}</option>
                  @foreach($races as $race)
                    <option value="{{ $race['name'] }}">{{ $race['name'] }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="newFeatCharacterClass">{{ __('Class') }}</label>
                <select class="form-select" id="newFeatCharacterClass" name="class_name" required>
                  <option value="">{{ __('Select a class') }}</option>
                  @foreach($classes as $class)
                    <option value="{{ $class['name'] }}">{{ $class['name'] }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="newFeatCharacterType">{{ __('Character Type') }}</label>
                <select class="form-select" id="newFeatCharacterType" name="rank">
                  <option value="Main">Main</option>
                  <option value="Clerk">Clerk</option>
                </select>
              </div>
              @foreach(['str', 'dex', 'con', 'int', 'wis', 'cha'] as $ability)
                <div class="col-4 col-md-2">
                  <label class="form-label" for="newFeatCharacter{{ $ability }}">{{ strtoupper($ability) }}</label>
                  <input type="number" class="form-control" id="newFeatCharacter{{ $ability }}" name="{{ $ability }}" value="10" min="1" max="30" required>
                </div>
              @endforeach
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Add Character') }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  @endif

  <div id="viewDossierContainer" class="ft-layout">

    <!-- Character list: a side panel on small screens -->
    <aside class="offcanvas-lg offcanvas-start ft-side" id="ftCharacters" tabindex="-1" aria-labelledby="ftCharactersTitle">
      <div class="ft-side-panel">
        <div class="p-4 border-bottom">
          <div class="d-flex align-items-center justify-content-between mb-3">
            <h5 class="mb-0" id="ftCharactersTitle">{{ __('Characters') }} <span class="badge bg-primary ms-1">{{ $characters->count() }}</span></h5>
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#ftCharacters" aria-label="{{ __('Close') }}"></button>
          </div>
          <div class="input-group input-group-merge mb-3">
            <span class="input-group-text"><i class="icon-base ti tabler-search icon-sm"></i></span>
            <input type="search" class="form-control" id="ftCharacterSearch" placeholder="{{ __('Name, player, class...') }}" aria-label="{{ __('Search character...') }}" autocomplete="off">
          </div>
          <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="ftOnlyOpen">
            <label class="form-check-label" for="ftOnlyOpen">{{ __('Only with empty slots') }}</label>
          </div>
        </div>
        <nav class="ft-side-list" id="ftCharacterList" aria-label="{{ __('Characters') }}">
          @foreach($characterGroups as $groupLabel => $group)
            <div class="ft-side-group">
              <small class="d-block px-3 pt-3 pb-1 text-body-secondary">{{ $groupLabel }}</small>
              @foreach($group as $c)
                @php $open = $openSlotCounts[$c->character_name] ?? 0; @endphp
                <a href="{{ route('valiant-shade.pages-featntrait', ['character' => $c->character_name]) }}"
                   class="ft-char" data-open="{{ $open }}"
                   data-search="{{ mb_strtolower($c->character_name.' '.$c->player_name.' '.$c->class_name.' '.$c->race) }}"
                   @if($c->character_name === $selectedChar) aria-current="page" @endif>
                  <span class="avatar avatar-sm flex-shrink-0" title="{{ __($c->rank ?: 'Üye') }}">
                    <span class="avatar-initial rounded-circle bg-label-{{ $rankColor($c->rank) }}">{{ mb_strtoupper(mb_substr($c->character_name, 0, 1)) }}</span>
                  </span>
                  <span class="ft-char-text">
                    <span class="d-block text-truncate text-heading fw-medium">{{ $c->character_name }}</span>
                    <small class="d-block text-truncate">{{ $c->class_name }} {{ $c->level }}</small>
                  </span>
                  @if($open)
                    <span class="badge rounded-pill bg-danger" title="{{ __('Empty slot') }}: {{ $open }}">{{ $open }}</span>
                  @else
                    <i class="icon-base ti tabler-check icon-sm text-success" title="{{ __('No empty slots') }}"></i>
                  @endif
                </a>
              @endforeach
            </div>
          @endforeach
          <p class="text-center p-4 mb-0" id="ftCharacterNone" hidden>{{ __('No characters found.') }}</p>
        </nav>
      </div>
    </aside>

    <div class="ft-main">
    @if($dossier && $dossier['profile'])
      @php
        $prof = $dossier['profile'];
        $profRank = $prof->rank ?: 'Üye';

        $reachedSlots = collect($dossier['progression'])
          ->filter(fn ($slot, $lvl) => $lvl <= $prof->level)
          ->flatMap(fn ($slot) => $slot['slots']);
        $emptyCount = $reachedSlots->where('is_empty', true)->count();
        $filledCount = $reachedSlots->count() - $emptyCount;
        $typeCounts = collect($dossier['progression'])
          ->flatMap(fn ($slot) => $slot['all_feats'])
          ->countBy(fn ($feat) => isset($featTypes[$feat->slot_type]) ? $feat->slot_type : 'standard');
      @endphp

      <!-- Character -->
      <div class="card shadow-none border mb-4">
        <div class="card-body">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-4 mb-4">
            <div class="d-flex align-items-center gap-4">
              <div class="avatar avatar-lg flex-shrink-0" aria-hidden="true">
                <span class="avatar-initial rounded-circle bg-label-{{ $rankColor($profRank) }}">{{ mb_strtoupper(mb_substr($prof->character_name, 0, 1)) }}</span>
              </div>
              <div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                  <h4 class="mb-0 me-1">{{ $prof->character_name }}</h4>
                  <span class="badge bg-label-primary">{{ __('Level') }} {{ $prof->level }}</span>
                  <span class="badge bg-label-{{ $rankColor($profRank) }}">{{ __($profRank) }}</span>
                </div>
                <div>
                  <span class="text-heading">{{ $prof->race }}</span>
                  <span class="text-primary fw-medium">{{ $prof->class_name }}</span>
                  @if($prof->archetype)
                    <span class="text-info">({{ $prof->archetype }})</span>
                  @endif
                </div>
                <div>{{ __('Player') }}: {{ $prof->player_name ?: __('Unknown') }}</div>
              </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
              @if($canEditStats)
                <button type="button" class="btn btn-outline-primary" id="btnOpenEditStatsModal">
                  <i class="icon-base ti tabler-edit icon-sm me-2"></i>{{ __('Edit') }}
                </button>
              @endif
              @if($canCreateFeat)
                <button type="button" class="btn btn-primary" id="btnOpenAddFeatModal">
                  <i class="icon-base ti tabler-plus icon-sm me-2"></i>{{ __('Add Feat') }}
                </button>
              @endif
            </div>
          </div>

          <div class="ft-stats">
            @foreach(['str', 'dex', 'con', 'int', 'wis', 'cha'] as $ability)
              <div class="ft-stat">
                <small class="d-block">{{ strtoupper($ability) }}</small>
                <span class="h5 d-block mb-1">{{ $prof->$ability }}</span>
                <span class="badge bg-label-primary">{{ $prof->getModStr($ability) }}</span>
              </div>
            @endforeach
            <div class="ft-stat">
              <small class="d-block">BAB</small>
              <span class="h5 d-block mb-0 text-primary">{{ $dossier['calculated_bab'] }}</span>
            </div>
            <div class="ft-stat ft-stat-wide">
              <small class="d-block">Fort / Ref / Will</small>
              <span class="h5 d-block mb-0 text-success">{{ $dossier['calculated_fort'] }} / {{ $dossier['calculated_ref'] }} / {{ $dossier['calculated_will'] }}</span>
            </div>
            <div class="ft-stat">
              <small class="d-block">HP</small>
              <span class="h5 d-block mb-1 text-danger">{{ $prof->hp ?? '—' }}</span>
              <span class="badge bg-label-danger">{{ $dossier['hit_die'] }}</span>
            </div>
          </div>
        </div>
        @unless($canCreateFeat)
          <div class="card-footer border-top py-3">
            <i class="icon-base ti tabler-eye icon-sm text-info me-1"></i>{{ __('You can view this character. Only its player and authorized members can change it.') }}
          </div>
        @endunless
      </div>

      <!-- Rank traits: Member, Senior, Expert -->
      <div class="card shadow-none border mb-4" id="cardGuildTraits">
        <div class="card-header border-bottom">
          <h5 class="card-title mb-0">{{ __('Character Rank Traits') }}</h5>
        </div>
        <div class="table-responsive">
          <table class="table ft-stack mb-0" id="traitsTable">
            <thead>
              <tr>
                <th>{{ __('Slot / Rank') }}</th>
                <th>{{ __('Trait Name') }}</th>
                <th class="d-none d-md-table-cell">{{ __('Category') }}</th>
                <th class="d-none d-md-table-cell">{{ __('Status') }}</th>
                @if($canEditTraits)
                  <th class="text-end">{{ __('Actions') }}</th>
                @endif
              </tr>
            </thead>
            <tbody>
              @foreach([
                'uye' => [__('Member Trait (Slot 1)'), 2],
                'kidemli' => [__('Senior Trait (Slot 2)'), 6],
                'uzman' => [__('Expert Trait (Slot 3)'), 11],
              ] as $sKey => [$slotLabel, $requiredLevel])
                @php
                  $sData = $traitsProgression[$sKey] ?? [];
                  $isUnlocked = $sData['is_unlocked'] ?? false;
                  $requiredRank = __($sData['required_rank'] ?? $sKey);
                  $tName = data_get($sData, 'trait.trait_name') ?: '';
                  $tCategory = data_get($sData, 'trait.category');
                  $tDescription = data_get($sData, 'trait.description');
                  $tUrl = data_get($sData, 'trait.source_url') ?: 'https://www.d20pfsrd.com/?s='.urlencode($tName);
                @endphp
                <tr>
                  <td>
                    <span class="d-block text-heading fw-medium">{{ $slotLabel }}</span>
                    <small>{{ __('Requires:') }} {{ $requiredRank }}, {{ __('Level') }} {{ $requiredLevel }}</small>
                  </td>
                  <td class="ft-stack-wide">
                    @if($tName !== '')
                      <a href="{{ $tUrl }}" target="_blank" rel="noopener noreferrer" class="fw-medium" title="{{ __('d20pfsrd source') }}">{{ $tName }} <i class="icon-base ti tabler-external-link icon-xs"></i></a>
                      @if($tDescription)
                        <small class="ft-trait-desc" title="{{ $tDescription }}">{{ $tDescription }}</small>
                      @endif
                    @elseif($isUnlocked)
                      {{ __('No trait assigned yet') }}
                    @else
                      <span class="text-body-secondary">{{ __('Unlocks upon reaching :rank rank', ['rank' => $requiredRank]) }}</span>
                    @endif
                  </td>
                  <td class="d-none d-md-table-cell">
                    @if($tCategory)
                      <span class="badge bg-label-info">{{ $tCategory }}</span>
                    @endif
                  </td>
                  <td class="d-none d-md-table-cell">
                    <span class="badge bg-label-{{ $isUnlocked ? 'success' : 'secondary' }}">
                      <i class="icon-base ti {{ $isUnlocked ? 'tabler-lock-open' : 'tabler-lock' }} icon-xs me-1"></i>{{ $isUnlocked ? __('Unlocked') : __('Locked') }}
                    </span>
                  </td>
                  @if($canEditTraits)
                    <td class="text-end text-nowrap">
                      @if($isUnlocked && $tName === '')
                        <button type="button" class="btn btn-sm btn-primary btn-open-trait-modal"
                                data-slot="{{ $sKey }}" data-slot-label="{{ $slotLabel }}" data-char="{{ $prof->character_name }}">
                          <i class="icon-base ti tabler-plus icon-xs me-1"></i>{{ __('Select Trait') }}
                        </button>
                      @elseif($isUnlocked)
                        <button type="button" class="btn btn-icon btn-text-secondary rounded-pill btn-open-trait-modal"
                                data-slot="{{ $sKey }}" data-slot-label="{{ $slotLabel }}" data-char="{{ $prof->character_name }}"
                                title="{{ __('Change Trait') }}" aria-label="{{ __('Change Trait') }}: {{ $tName }}">
                          <i class="icon-base ti tabler-edit icon-22px"></i>
                        </button>
                        <button type="button" class="btn btn-icon btn-text-danger rounded-pill btn-clear-trait"
                                data-slot="{{ $sKey }}" data-char="{{ $prof->character_name }}"
                                title="{{ __('Remove Trait') }}" aria-label="{{ __('Remove Trait') }}: {{ $tName }}">
                          <i class="icon-base ti tabler-trash icon-22px"></i>
                        </button>
                      @endif
                    </td>
                  @endif
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>

      <!-- Feat progression -->
      <div class="card shadow-none border mb-4">
        <div class="card-header border-bottom">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-3">
            <div>
              <h5 class="card-title mb-0">{{ __('Feats and Class Progression') }}</h5>
              <span>{{ __(':filled of :total slots filled', ['filled' => $filledCount, 'total' => $reachedSlots->count()]) }}</span>
            </div>
            @if($emptyCount && $canCreateFeat)
              <button type="button" class="btn btn-label-primary" id="ftNextEmpty">
                <i class="icon-base ti tabler-arrow-down icon-sm me-2"></i>{{ __('Go to next empty slot') }}
              </button>
            @endif
          </div>
          <div class="progress mb-4" aria-hidden="true">
            <div class="progress-bar" style="width: {{ $reachedSlots->count() ? round($filledCount / $reachedSlots->count() * 100) : 0 }}%"></div>
          </div>
          <div class="nav nav-pills flex-row flex-wrap gap-1" role="group" aria-label="{{ __('Filter') }}">
            <button type="button" class="nav-link w-auto me-0 active ft-chip" data-filter="all" aria-pressed="true">{{ __('All Levels') }}</button>
            @foreach($featTypes as $type => $label)
              @if($typeCounts->get($type))
                <button type="button" class="nav-link w-auto me-0 ft-chip" data-filter="{{ $type }}" aria-pressed="false">{{ $label }} <span class="badge bg-label-{{ $typeColors[$type] }} ms-2">{{ $typeCounts[$type] }}</span></button>
              @endif
            @endforeach
            @if($emptyCount)
              <button type="button" class="nav-link w-auto me-0 ft-chip" data-filter="empty" aria-pressed="false">{{ __('Empty slot') }} <span class="badge bg-danger ms-2">{{ $emptyCount }}</span></button>
            @endif
          </div>
        </div>

        <table class="table table-progression ft-stack" id="progressionTable">
          <thead>
            <tr>
              <th>{{ __('FEAT SEVİYESİ') }}</th>
              <th>{{ __('FEAT ADI') }}</th>
              <th class="text-end">{{ $canCreateFeat ? __('EKLE') : '' }}</th>
            </tr>
          </thead>
          <tbody id="progressionTableBody">
            @php $foldedLevels = 0; @endphp
            @foreach($dossier['progression'] as $lvl => $slot)
              @php
                $isReached = $lvl <= $prof->level;
                $isCurrent = $lvl === (int) $prof->level;
                // Later levels stay folded unless a feat is already planned there.
                $isFolded = ! $isReached && $slot['all_feats']->isEmpty();
                $foldedLevels += $isFolded ? 1 : 0;
                // Slots first, then every feat that does not belong to a slot.
                $entries = collect($slot['slots'])->concat(
                  $slot['extra_feats']->map(fn ($feat) => ['feat' => $feat, 'type' => $feat->slot_type, 'name' => null])
                );
              @endphp
              <tr class="prog-row {{ $isReached ? 'row-active-level' : 'row-future-level' }} {{ $isCurrent ? 'row-current-level' : '' }}" @if($isFolded) data-folded hidden @endif>
                <td>
                  <div class="d-flex align-items-center gap-3">
                    <span class="avatar flex-shrink-0">
                      <span class="avatar-initial rounded {{ $isCurrent ? 'bg-primary' : ($isReached ? 'bg-label-primary' : 'bg-label-secondary') }}"><span class="visually-hidden">{{ __('Level') }} </span>{{ $lvl }}</span>
                    </span>
                    <div class="ft-level-tags">
                      @if($slot['is_racial_slot'])
                        <span class="badge bg-label-info">+Human</span>
                      @endif
                      @if($slot['has_class_bonus_slot'])
                        <span class="badge bg-label-warning">+Bonus Feat</span>
                      @endif
                      @if($isCurrent)
                        <small class="text-heading">{{ __('Current level') }}</small>
                      @endif
                    </div>
                  </div>
                </td>

                <td class="ft-stack-wide">
                  <div class="ft-slots">
                    @forelse($entries as $entry)
                      @php
                        $feat = $entry['feat'];
                        $type = isset($featTypes[$entry['type']]) ? $entry['type'] : 'standard';
                        $note = $feat ? $featNote($feat) : null;
                      @endphp
                      <div class="feat-slot" data-type="{{ $feat ? $type : ($isReached ? 'empty' : 'upcoming') }}" data-slot="{{ $entry['name'] }}">
                        @if(!$feat && $isReached && $canCreateFeat)
                          <!-- Type a feat and press Enter -->
                          <form class="ft-quick" data-level="{{ $lvl }}" data-slot-type="{{ $entry['type'] }}" data-slot-name="{{ $entry['name'] }}">
                            <span class="badge bg-label-{{ $typeColors[$type] }}">{{ $featTypes[$type] }}</span>
                            <input type="text" class="form-control" name="feat_name" list="commonFeatsList" maxlength="255" required autocomplete="off"
                                   placeholder="{{ __('Type or pick a feat...') }}" aria-label="{{ __('Level') }} {{ $lvl }}, {{ $featTypes[$type] }}: {{ __('Feat Name') }}">
                            <button type="submit" class="btn btn-outline-primary">
                              <i class="icon-base ti tabler-plus icon-xs me-1"></i>{{ __('Fill Slot') }}
                            </button>
                            <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" title="{{ __('Add with details') }}" aria-label="{{ __('Add with details') }}" onclick='quickAddFeatToSlot({{ $lvl }}, @json($entry['type']), @json($entry['name']))'>
                              <i class="icon-base ti tabler-adjustments-horizontal icon-sm"></i>
                            </button>
                          </form>
                        @else
                          <div class="ft-slot-main">
                            <span class="badge bg-label-{{ $typeColors[$type] }} me-2">{{ $featTypes[$type] }}</span>
                            @if($feat)
                              <span class="text-heading fw-medium">{{ $feat->feat_name }}</span>
                              @if($type === 'class_talent' && $feat->category)
                                <small class="ms-1">{{ $feat->category }}</small>
                              @endif
                              @if($feat->prerequisites)
                                <small class="d-block mt-1">{{ __('Prerequisite:') }} {{ $feat->prerequisites }}</small>
                              @endif
                              @if($note)
                                <small class="d-block mt-1">{{ $note }}</small>
                              @endif
                            @else
                              <span class="text-body-secondary">{{ $isReached ? __('Empty slot') : __('Not unlocked yet') }}</span>
                            @endif
                          </div>
                          @if($feat && ($canUpdateFeat || $canDeleteFeat))
                            <div class="ft-slot-actions">
                              @if($canUpdateFeat)
                                <button type="button" class="btn btn-sm btn-icon btn-text-secondary rounded-pill" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}: {{ $feat->feat_name }}" onclick="openEditFeatModal({{ $feat->id }}, {{ Js::from($feat->feat_name) }}, {{ $feat->level }}, {{ Js::from($feat->slot_type) }}, {{ Js::from($feat->category ?? '') }}, {{ Js::from($feat->prerequisites ?? '') }}, {{ Js::from($feat->notes ?? '') }})">
                                  <i class="icon-base ti tabler-edit icon-sm"></i>
                                </button>
                              @endif
                              @if($canDeleteFeat)
                                <button type="button" class="btn btn-sm btn-icon btn-text-danger rounded-pill" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}: {{ $feat->feat_name }}" onclick="deleteFeatConfirm({{ $feat->id }}, {{ Js::from($feat->feat_name) }})">
                                  <i class="icon-base ti tabler-trash icon-sm"></i>
                                </button>
                              @endif
                            </div>
                          @endif
                        @endif
                      </div>
                    @empty
                      <span class="text-body-secondary py-2">{{ __('No feat slot at this level') }}</span>
                    @endforelse
                  </div>
                </td>

                <td class="text-end">
                  @if($canCreateFeat)
                    <button type="button" class="btn btn-icon btn-label-{{ $isReached ? 'primary' : 'secondary' }}" title="{{ __('Add Feat') }} ({{ __('Level') }} {{ $lvl }})" aria-label="{{ __('Add Feat') }} ({{ __('Level') }} {{ $lvl }})" onclick="quickAddFeatToLevel({{ $lvl }})">
                      <i class="icon-base ti tabler-plus icon-sm"></i>
                    </button>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
        @if($foldedLevels)
          <div class="card-footer border-top text-center py-3">
            <button type="button" class="btn btn-label-secondary" id="ftShowFuture" aria-expanded="false">
              <span>{{ __('Show locked levels') }}</span> <span class="badge bg-secondary ms-2">{{ $foldedLevels }}</span>
            </button>
          </div>
        @endif
      </div>
    @else
      <div class="card shadow-none border"><div class="card-body text-center py-6">{{ __('No characters found.') }}</div></div>
    @endif
    </div>
  </div>

  <!-- ====================================================
       4. VIEW 2: MASTER FEATS ARCHIVE TABLE (IMAGE 1 STYLE)
       ==================================================== -->
  <div id="viewTableContainer" class="d-none">
    <div class="card card-master-table-container shadow-sm mb-4">
      <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-3 py-3 px-4 border-bottom border-secondary border-opacity-25">
        <div>
          <h5 class="mb-0 fw-bold text-heading">
            <i class="icon-base ti tabler-table me-2 text-primary"></i>{{ __('Master Feats Archive Table') }}
          </h5>
          <small class="text-body-secondary">{{ __('Level-based feat breakdown for all guild heroes (Google Sheet format).') }}</small>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
          <!-- Quick Filter in Master Table -->
          <div class="input-group input-group-merge input-group-sm" style="width: 240px;">
            <span class="input-group-text"><i class="icon-base ti tabler-search text-muted"></i></span>
            <input type="text" class="form-control" id="masterTableSearchInput" placeholder="{{ __('Search in table...') }}" onkeyup="filterMasterTable(this.value)" />
          </div>

          <span class="badge bg-label-primary font-monospace">{{ count($masterTable) }} {{ __('heroes') }}</span>
        </div>
      </div>

      <div class="table-responsive text-nowrap">
        <table class="table table-hover mb-0" id="masterSheetTable" style="font-size: 0.85rem;">
          <thead>
            <tr>
              <th class="th-sortable" onclick="sortMasterTableByColumn(0)">{{ __("Rank") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th class="th-sortable" onclick="sortMasterTableByColumn(1)">{{ __("Character Name") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th class="th-sortable" onclick="sortMasterTableByColumn(2)">{{ __("Player") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th class="th-sortable" onclick="sortMasterTableByColumn(3)">{{ __("Race") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th class="th-sortable" onclick="sortMasterTableByColumn(4)">{{ __("Class & Archetype") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th class="th-sortable" onclick="sortMasterTableByColumn(5)">{{ __("Level") }} <i class="icon-base ti tabler-arrows-sort small text-muted"></i></th>
              <th>{{ __("Level") }} 1</th>
              <th>{{ __("Level") }} 1, {{ __("Class Bonus") }}</th>
              <th>{{ __("Level") }} 1, {{ __("Racial Bonus") }}</th>
              <th>{{ __("Level") }} 2, {{ __("Class Bonus") }}</th>
              <th>{{ __("Level") }} 3</th>
              <th class="text-end">{{ __("Actions") }}</th>
            </tr>
          </thead>
          <tbody id="masterSheetTableBody">
            @foreach($masterTable as $row)
              <tr class="master-row" style="cursor: pointer;" onclick="switchCharacter('{{ addslashes($row['character_name']) }}')">
                <td>
                  <span class="badge {{ $row['rank'] === 'Uzman' ? 'bg-label-warning' : ($row['rank'] === 'Kıdemli' ? 'bg-label-primary' : 'bg-label-secondary') }}">
                    {{ __($row['rank']) }}
                  </span>
                </td>
                <td class="fw-bold text-primary">{{ $row['character_name'] }}</td>
                <td>{{ $row['player_name'] }}</td>
                <td>{{ $row['race'] }}</td>
                <td class="text-info">{{ $row['class'] }}</td>
                <td><span class="badge bg-label-warning">{{ $row['level'] }}</span></td>
                <td>{{ $row['lvl_1_standard'] }}</td>
                <td>{{ $row['lvl_1_class_bonus'] }}</td>
                <td>{{ $row['lvl_1_racial_bonus'] }}</td>
                <td>{{ $row['lvl_2_class_bonus'] }}</td>
                <td>{{ $row['lvl_3_standard'] }}</td>
                <td class="text-end" onclick="event.stopPropagation()">
                  <div class="d-inline-flex align-items-center gap-1">
                    <button type="button" class="btn btn-xs btn-outline-primary" onclick="switchCharacter('{{ addslashes($row['character_name']) }}');" title="{{ __("View") }}">
                      <i class="icon-base ti tabler-eye"></i>
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-danger btn-icon" title="{{ __("Delete Character") }}" onclick="deleteCharacterConfirm('{{ addslashes($row['character_name']) }}')">
                      <i class="icon-base ti tabler-trash"></i>
                    </button>
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<!-- ====================================================
     5. MODAL: ADD / EDIT FEAT
     ==================================================== -->
<div class="modal fade" id="modalFeatAction" tabindex="-1" aria-labelledby="modalFeatActionTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalFeatActionTitle">
          <span id="featModalModeText">{{ __('Add Feat') }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <form id="formFeatAction">
        <input type="hidden" id="editFeatId" value="" />
        <input type="hidden" id="featInputClassSlot" value="" />
        <div class="modal-body">

          <!-- Character Name -->
          <div class="mb-3">
            <label class="form-label fw-semibold" for="featInputCharName">{{ __('Character') }} <span class="text-danger">*</span></label>
            <select class="form-select" id="featInputCharName" required>
              @foreach($characters->filter(fn ($character) => $canManageAll || (int) $character->user_id === (int) auth()->id()) as $character)
                <option value="{{ $character->character_name }}" {{ $character->character_name === $selectedChar ? 'selected' : '' }}>{{ $character->character_name }}</option>
              @endforeach
            </select>
          </div>

          <!-- Level & Slot Type -->
          <div class="row g-2 mb-3">
            <div class="col-4">
              <label class="form-label fw-semibold" for="featInputLevel">{{ __('Feat Level') }} <span class="text-danger">*</span></label>
              <select class="form-select" id="featInputLevel" required>
                @for($l = 1; $l <= 20; $l++)
                  <option value="{{ $l }}">{{ __('Level') }} {{ $l }}</option>
                @endfor
              </select>
            </div>
            <div class="col-8">
              <label class="form-label fw-semibold" for="featInputSlotType">{{ __('Slot / Rule Type') }} <span class="text-danger">*</span></label>
              <select class="form-select" id="featInputSlotType" required>
                <option value="standard">{{ __('Standard Feat') }} (1, 3, 5...)</option>
                <option value="racial_bonus">{{ __('Racial Bonus Feat') }} ({{ __('Human Bonus') }})</option>
                <option value="class_bonus">{{ __('Class Bonus Feat') }} (Fighter, Wizard, Monk, Warpriest)</option>
                <option value="class_talent">{{ __('Class Feats & Talents') }} (Rogue Talent, Magus Arcana, Discovery, Hex)</option>
                <option value="trait">Trait ({{ __('Character Trait - Additional Traits') }})</option>
                <option value="reserve">{{ __('Reserve / Planned') }} ({{ __('Planned / Prerequisite') }})</option>
              </select>
            </div>
          </div>

          <div id="modalLevel1Helper" class="alert alert-primary py-2 mb-3" style="display: none;">
            {{ __('Level 1 can hold a standard feat, a Human bonus and a class bonus.') }}
          </div>

          <!-- Feat Name -->
          <div class="mb-3">
            <label class="form-label fw-semibold" for="featInputName">{{ __('Feat Name') }} <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="featInputName" placeholder="{{ __("e.g., Power Attack, Weapon Focus (Rapier)...") }}" list="commonFeatsList" maxlength="255" required />
            <small class="form-text text-body-secondary">{{ __('Catalog suggestions are optional; you can type a custom feat name directly.') }}</small>
            <datalist id="commonFeatsList">
              @foreach($library as $lf)
                <option value="{{ $lf['name'] }}">{{ $lf['category'] }} &bull; {{ $lf['preq'] }}</option>
              @endforeach
            </datalist>
          </div>

          <!-- Category -->
          <div class="mb-3">
            <label class="form-label fw-semibold" for="featInputCategory">{{ __('Category') }}</label>
            <select class="form-select" id="featInputCategory">
              <option value="Combat">Combat</option>
              <option value="General">{{ __('General') }}</option>
              <option value="Magic">Magic</option>
              <option value="Metamagic">Metamagic</option>
              <option value="Rogue Talent">Rogue Talent</option>
              <option value="Magus Arcana">Magus Arcana</option>
              <option value="Discovery">Discovery</option>
              <option value="Witch Hex">Witch Hex</option>
              <option value="Style">Style Feat</option>
              <option value="Teamwork">Teamwork</option>
              <option value="Item Creation">Item Creation</option>
              <option value="Trait">Trait</option>
            </select>
          </div>

          <!-- Prerequisites & Notes -->
          <div class="row g-2 mb-2">
            <div class="col-12">
              <label class="form-label fw-semibold" for="featInputPreq">{{ __('Prerequisites') }}</label>
              <input type="text" class="form-control" id="featInputPreq" maxlength="255" placeholder="{{ __("e.g., Preq(Spell Focus(evocation), -) or Str 13, BAB +1") }}" />
            </div>
            <div class="col-12 mt-2">
              <label class="form-label fw-semibold" for="featInputNotes">{{ __('Description / Notes') }}</label>
              <input type="text" class="form-control" id="featInputNotes" maxlength="500" placeholder="{{ __("Optional additional notes...") }}" />
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
          <button type="submit" class="btn btn-primary fw-bold" id="btnSaveFeatSubmit">
            <i class="icon-base ti tabler-check me-1"></i> {{ __('Save') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ====================================================
     6. MODAL: EDIT CHARACTER STATS
     ==================================================== -->
<div class="modal fade" id="modalEditStats" tabindex="-1" aria-labelledby="modalEditStatsTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title text-heading fw-bold" id="modalEditStatsTitle">
          <i class="icon-base ti tabler-user-cog me-1 text-primary"></i> {{ __('Character Edit Window') }}
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <form id="formEditStats" onsubmit="return false;">
        <div class="modal-body">
          @if($dossier && $dossier['profile'])
            <input type="hidden" id="statsCharName" value="{{ $dossier['profile']->character_name }}" />

            <!-- Row 1: Race, Class, Archetype, Level, Rank -->
            <div class="row g-3 mb-3">
              <div class="col-md-3">
                <label class="form-label fw-semibold" for="statsRace">{{ __("Race") }}</label>
                <select class="form-select" id="statsRace" required>
                  @if(!$races->contains('name', $dossier['profile']->race))
                    <option value="{{ $dossier['profile']->race }}" selected>{{ $dossier['profile']->race }} ({{ __('current') }})</option>
                  @endif
                  @foreach($races as $race)
                    <option value="{{ $race['name'] }}" {{ $race['name'] === $dossier['profile']->race ? 'selected' : '' }}>{{ $race['name'] }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold" for="statsClass">{{ __("Class") }}</label>
                <select class="form-select" id="statsClass" required>
                  @if(!$classes->contains('name', $dossier['profile']->class_name))
                    <option value="{{ $dossier['profile']->class_name }}" selected>{{ $dossier['profile']->class_name }} ({{ __('current') }})</option>
                  @endif
                  @foreach($classes as $class)
                    <option value="{{ $class['name'] }}" {{ $class['name'] === $dossier['profile']->class_name ? 'selected' : '' }}>{{ $class['name'] }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold" for="statsArchetype">{{ __("Archetype") }}</label>
                <input type="text" class="form-control" id="statsArchetype" value="{{ $dossier['profile']->archetype }}" />
              </div>
              <div class="col-md-3">
                <label class="form-label fw-semibold" for="statsLevel">{{ __("Level") }} (1-20)</label>
                <input type="number" class="form-control" id="statsLevel" min="1" max="20" value="{{ $dossier['profile']->level }}" required />
              </div>
            </div>

            <!-- Row 2: Ability Scores -->
            <h6 class="text-primary fw-bold mb-2 border-bottom border-secondary border-opacity-25 pb-1">{{ __('Ability Scores') }}</h6>
            <div class="row g-2 mb-3">
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsStr">STR</label>
                <input type="number" class="form-control text-center font-monospace" id="statsStr" min="1" max="40" value="{{ $dossier['profile']->str }}" />
              </div>
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsDex">DEX</label>
                <input type="number" class="form-control text-center font-monospace" id="statsDex" min="1" max="40" value="{{ $dossier['profile']->dex }}" />
              </div>
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsCon">CON</label>
                <input type="number" class="form-control text-center font-monospace" id="statsCon" min="1" max="40" value="{{ $dossier['profile']->con }}" />
              </div>
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsInt">INT</label>
                <input type="number" class="form-control text-center font-monospace" id="statsInt" min="1" max="40" value="{{ $dossier['profile']->int }}" />
              </div>
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsWis">WIS</label>
                <input type="number" class="form-control text-center font-monospace" id="statsWis" min="1" max="40" value="{{ $dossier['profile']->wis }}" />
              </div>
              <div class="col-4 col-md-2">
                <label class="form-label small fw-semibold" for="statsCha">CHA</label>
                <input type="number" class="form-control text-center font-monospace" id="statsCha" min="1" max="40" value="{{ $dossier['profile']->cha }}" />
              </div>
            </div>

            <!-- Row 3: HP & Hit Die -->
            <div class="row g-3 mb-2">
              <div class="col-md-6">
                <label class="form-label fw-semibold" for="statsHp">{{ __("Hit Points (HP)") }}</label>
                <input type="number" class="form-control font-monospace" id="statsHp" min="1" max="1000" value="{{ $dossier['profile']->hp ?? 60 }}" />
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold" for="statsNotes">{{ __("Character Notes") }}</label>
                <input type="text" class="form-control" id="statsNotes" value="{{ $dossier['profile']->notes }}" />
              </div>
            </div>
          @endif
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
          <button type="button" class="btn btn-primary fw-bold" id="btnSaveStatsSubmit">
            <i class="icon-base ti tabler-check me-1"></i> {{ __('Save') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ====================================================
     7. MODAL: TRAIT CATALOG (1,346 TRAIT)
     ==================================================== -->
<div class="modal fade" id="modalTraitCatalog" tabindex="-1" aria-labelledby="modalTraitCatalogTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title mb-1" id="modalTraitCatalogTitle">{{ __('Search from Pathfinder Trait Catalog (1,346 Traits)') }}</h5>
          <span>{{ __('Target Slot:') }} <span class="badge bg-label-primary" id="traitModalSlotBadge">{{ __('Member Trait') }}</span></span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>

      <div class="modal-body">
        <div class="d-flex gap-2 mb-3">
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i class="icon-base ti tabler-search icon-sm"></i></span>
            <input type="text" class="form-control" id="traitCatalogSearchInput"
                   placeholder="{{ __("Search by trait name, category or description (e.g. Reactionary, Anatomist, Magical Lineage...)") }}" autocomplete="off" />
          </div>
          <button type="button" class="btn btn-primary" id="btnTriggerTraitSearch">{{ __('Search') }}</button>
        </div>

        <div class="nav nav-pills flex-row flex-wrap gap-1 mb-4" id="traitCategoryPills">
          <button type="button" class="nav-link w-auto me-0 btn-trait-cat-filter active" data-cat="all">{{ __('All') }}</button>
          @foreach(['Combat', 'Magic', 'Faith', 'Social', 'Regional', 'Race', 'Equipment'] as $traitCategory)
            <button type="button" class="nav-link w-auto me-0 btn-trait-cat-filter" data-cat="{{ $traitCategory }}">{{ $traitCategory }}</button>
          @endforeach
        </div>

        <div id="traitSearchResultsContainer">
          <div class="text-center py-4">
            <span class="spinner-border spinner-border-sm text-primary me-2"></span>{{ __('Loading catalog...') }}
          </div>
        </div>
      </div>

      <div class="modal-footer justify-content-between">
        <small>{{ __('* Traits are subject to Pathfinder 1E d20pfsrd rules.') }}</small>
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
      </div>
    </div>
  </div>
</div>
@endsection

@section('vendor-script')
@vite([
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.js',
])
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const i18n = {{ Js::from([
    'addFeat' => __('Add Feat'),
    'level' => __('Level'),
    'types' => [
      'standard' => __('Standard Feat'),
      'racial_bonus' => __('Racial Bonus'),
      'class_bonus' => __('Class Bonus'),
    ],
  ]) }};

  const createCharacterForm = document.getElementById('formCreateFeatCharacter');
  if (createCharacterForm) {
    createCharacterForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      const submit = createCharacterForm.querySelector('button[type="submit"]');
      submit.disabled = true;
      try {
        const response = await fetch('{{ route("valiant-shade.pages-featntrait.character.create") }}', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
          body: JSON.stringify(Object.fromEntries(new FormData(createCharacterForm))),
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          const errors = data.errors ? Object.values(data.errors).flat().join('\n') : '';
          Swal.fire({ icon: 'error', title: {{ Js::from(__("Error")) }}, text: errors || data.message });
          return;
        }
        switchCharacter(data.character.character_name);
      } catch (error) {
        Swal.fire({ icon: 'error', title: {{ Js::from(__("Error")) }}, text: {{ Js::from(__("Could not reach the server.")) }} });
      } finally {
        submit.disabled = false;
      }
    });
  }

  // Switch Character in dropdown
  window.switchCharacter = function(charName) {
    const currentUrl = new URL(window.location.href);
    currentUrl.searchParams.set('character', charName);
    window.location.href = currentUrl.toString();
  };

  // Change Toolbar Sorting
  window.changeSorting = function(sortBy) {
    const currentUrl = new URL(window.location.href);
    currentUrl.searchParams.set('sort', sortBy);
    window.location.href = currentUrl.toString();
  };

  // Switch View Mode (Dossier vs Table)
  window.switchViewMode = function(mode) {
    const currentUrl = new URL(window.location.href);
    currentUrl.searchParams.set('view', mode);
    window.history.pushState({}, '', currentUrl);

    if (mode === 'dossier') {
      document.getElementById('viewDossierContainer').classList.remove('d-none');
      document.getElementById('viewTableContainer').classList.add('d-none');
      document.getElementById('btnViewDossier').classList.add('active');
      document.getElementById('btnViewTable').classList.remove('active');
    } else {
      document.getElementById('viewDossierContainer').classList.add('d-none');
      document.getElementById('viewTableContainer').classList.remove('d-none');
      document.getElementById('btnViewDossier').classList.remove('active');
      document.getElementById('btnViewTable').classList.add('active');
    }
  };

  /* ---------- Character list ---------- */
  const characterLinks = Array.from(document.querySelectorAll('.ft-char'));
  const characterSearch = document.getElementById('ftCharacterSearch');
  const onlyOpen = document.getElementById('ftOnlyOpen');

  function filterCharacters() {
    const term = characterSearch.value.trim().toLocaleLowerCase(document.documentElement.lang || 'tr');
    characterLinks.forEach(link => {
      link.hidden = !link.dataset.search.includes(term) || (onlyOpen.checked && link.dataset.open === '0');
    });
    document.querySelectorAll('.ft-side-group').forEach(group => {
      group.hidden = !group.querySelector('.ft-char:not([hidden])');
    });
    document.getElementById('ftCharacterNone').hidden = characterLinks.some(link => !link.hidden);
    sessionStorage.setItem('ftCharacterFilter', JSON.stringify([characterSearch.value, onlyOpen.checked]));
  }

  // The list keeps its filter while moving between characters
  try {
    const [term, open] = JSON.parse(sessionStorage.getItem('ftCharacterFilter')) || ['', false];
    characterSearch.value = term;
    onlyOpen.checked = open;
  } catch (e) {}
  filterCharacters();
  characterSearch.addEventListener('input', filterCharacters);
  onlyOpen.addEventListener('change', filterCharacters);
  characterSearch.addEventListener('keydown', event => {
    if (event.key === 'Enter') characterLinks.find(link => !link.hidden)?.click();
  });
  const currentLink = document.querySelector('.ft-char[aria-current]');
  const characterList = document.getElementById('ftCharacterList');
  if (currentLink) {
    characterList.scrollTop += currentLink.getBoundingClientRect().top - characterList.getBoundingClientRect().top - characterList.clientHeight / 2;
  }

  /* ---------- Fill slots in place ---------- */
  const feedback = JSON.parse(sessionStorage.getItem('ftAfterSave') || 'null');
  sessionStorage.removeItem('ftAfterSave');
  const featLibrary = new Map({{ Js::from(collect($library)->map(fn ($feat) => [mb_strtolower($feat['name']), $feat])->values()) }});

  function goToNextEmpty(level = 0) {
    const forms = Array.from(document.querySelectorAll('.ft-quick')).filter(form => !form.closest('[hidden]'));
    const next = forms.find(form => Number(form.dataset.level) >= level) || forms[0];
    if (!next) return;
    next.scrollIntoView({ block: 'center' });
    next.elements.feat_name.focus({ preventScroll: true });
  }

  document.getElementById('ftNextEmpty')?.addEventListener('click', () => goToNextEmpty());

  document.querySelectorAll('.ft-quick').forEach(form => {
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const featName = form.elements.feat_name.value.trim();
      if (!featName) return;
      const known = featLibrary.get(featName.toLowerCase());
      const submit = form.querySelector('[type="submit"]');
      submit.disabled = true;
      try {
        const response = await fetch('{{ route('valiant-shade.pages-featntrait.store') }}', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
          body: JSON.stringify({
            character_name: @json($selectedChar),
            level: Number(form.dataset.level),
            slot_type: form.dataset.slotType,
            class_feat_name: form.dataset.slotName,
            feat_name: featName,
            category: (known?.category || '').slice(0, 100) || null,
            prerequisites: (known?.preq || '').slice(0, 255) || null
          })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          throw new Error(data.errors ? Object.values(data.errors).flat().join('\n') : data.message);
        }
        sessionStorage.setItem('ftAfterSave', JSON.stringify({ message: data.message, level: Number(form.dataset.level) }));
        location.reload();
      } catch (error) {
        submit.disabled = false;
        Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: error.message || {{ Js::from(__('An error occurred during save.')) }} });
      }
    });
  });

  // After a save, continue with the next empty slot
  if (feedback) {
    history.scrollRestoration = 'manual';
    goToNextEmpty(feedback.level);
    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: feedback.message, timer: 2000, showConfirmButton: false, returnFocus: false });
  }

  const showFuture = document.getElementById('ftShowFuture');
  showFuture?.addEventListener('click', () => {
    const open = showFuture.getAttribute('aria-expanded') !== 'true';
    showFuture.setAttribute('aria-expanded', String(open));
    showFuture.firstElementChild.textContent = open ? {{ Js::from(__('Hide locked levels')) }} : {{ Js::from(__('Show locked levels')) }};
    document.querySelector('.ft-chip[data-filter="all"]').click();
  });

  // Filter the progression by feat type or empty slots
  const progressionFilters = document.querySelectorAll('.ft-chip');
  progressionFilters.forEach(chip => {
    chip.addEventListener('click', function () {
      const filter = this.dataset.filter;
      const futureOpen = showFuture?.getAttribute('aria-expanded') === 'true';
      progressionFilters.forEach(other => {
        other.classList.toggle('active', other === this);
        other.setAttribute('aria-pressed', String(other === this));
      });
      document.querySelectorAll('.prog-row').forEach(row => {
        const slots = Array.from(row.querySelectorAll('.feat-slot'));
        slots.forEach(slot => { slot.hidden = filter !== 'all' && slot.dataset.type !== filter; });
        row.hidden = filter === 'all'
          ? 'folded' in row.dataset && !futureOpen
          : slots.every(slot => slot.hidden);
      });
    });
  });

  // Live Filter for Master Table
  window.filterMasterTable = function(query) {
    const term = query.toLowerCase().trim();
    const rows = document.querySelectorAll('.master-row');
    rows.forEach(row => {
      const text = row.innerText.toLowerCase();
      row.style.display = (!term || text.includes(term)) ? '' : 'none';
    });
  };

  // Sort Master Table by Column Header Click
  let currentSortCol = -1;
  let currentSortAsc = true;
  window.sortMasterTableByColumn = function(colIndex) {
    const table = document.getElementById('masterSheetTable');
    if (!table) return;
    const tbody = document.getElementById('masterSheetTableBody');
    const rows = Array.from(tbody.querySelectorAll('.master-row'));

    if (currentSortCol === colIndex) {
      currentSortAsc = !currentSortAsc;
    } else {
      currentSortCol = colIndex;
      currentSortAsc = true;
    }

    rows.sort((a, b) => {
      const cellA = a.cells[colIndex]?.innerText.trim() || '';
      const cellB = b.cells[colIndex]?.innerText.trim() || '';

      const numA = parseFloat(cellA.replace(/[^0-9.-]+/g, ''));
      const numB = parseFloat(cellB.replace(/[^0-9.-]+/g, ''));

      if (!isNaN(numA) && !isNaN(numB) && cellA.match(/^[0-9]+$/)) {
        return currentSortAsc ? (numA - numB) : (numB - numA);
      }
      return currentSortAsc ? cellA.localeCompare(cellB) : cellB.localeCompare(cellA);
    });

    rows.forEach(r => tbody.appendChild(r));
  };

  // Delete Character Confirm
  window.deleteCharacterConfirm = function(charName) {
    Swal.fire({
      title: {{ Js::from(__('Delete this character?')) }},
      text: `"${charName}" ` + {{ Js::from(__('and all registered feats for this character will be permanently deleted!')) }},
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: {{ Js::from(__('Yes, Delete')) }},
      cancelButtonText: {{ Js::from(__('Cancel')) }},
      customClass: {
        confirmButton: 'btn btn-danger me-2',
        cancelButton: 'btn btn-label-secondary'
      },
      buttonsStyling: false
    }).then(result => {
      if (result.isConfirmed) {
        fetch(`{{ url('/valiant-shade/pages/featntrait/character/delete') }}`, {
          method: 'DELETE',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify({ character_name: charName })
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            Swal.fire({
              icon: 'success',
              title: {{ Js::from(__('Deleted!')) }},
              text: data.message,
              timer: 1400,
              showConfirmButton: false
            }).then(() => {
              if (data.next_character) {
                switchCharacter(data.next_character);
              } else {
                location.reload();
              }
            });
          } else {
            Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message });
          }
        })
        .catch(() => {
          Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('A network error occurred.')) }} });
        });
      }
    });
  };

  // Modals
  const featModalEl = document.getElementById('modalFeatAction');
  const featModal = featModalEl ? new bootstrap.Modal(featModalEl) : null;
  const featForm = document.getElementById('formFeatAction');

  const statsModalEl = document.getElementById('modalEditStats');
  const statsModal = statsModalEl ? new bootstrap.Modal(statsModalEl, { backdrop: 'static', keyboard: false }) : null;

  function updateLevel1Helper(lvl) {
    const helper = document.getElementById('modalLevel1Helper');
    if (helper) {
      helper.style.display = (parseInt(lvl) === 1) ? 'block' : 'none';
    }
  }

  function setModalSlotType(slot) {
    document.getElementById('featInputSlotType').value = slot;
  }

  const featInputLevelEl = document.getElementById('featInputLevel');
  if (featInputLevelEl) {
    featInputLevelEl.addEventListener('change', function () {
      updateLevel1Helper(this.value);
    });
  }

  // Open Add Feat Modal
  const btnOpenAddFeat = document.getElementById('btnOpenAddFeatModal');
  if (btnOpenAddFeat) {
    btnOpenAddFeat.addEventListener('click', function () {
      featForm.reset();
      document.getElementById('featInputCharName').value = @json($selectedChar);
      document.getElementById('editFeatId').value = '';
      document.getElementById('featInputCharName').disabled = false;
      document.getElementById('featInputClassSlot').value = '';
      document.getElementById('featModalModeText').textContent = {{ Js::from(__('Add Feat')) }};
      document.getElementById('featInputName').value = '';
      document.getElementById('featInputPreq').value = '';
      document.getElementById('featInputNotes').value = '';
      setModalSlotType('standard');
      document.getElementById('featInputCategory').value = 'Combat';
      updateLevel1Helper(document.getElementById('featInputLevel').value);
      featModal.show();
    });
  }

  // Quick Add for specific level
  window.quickAddFeatToLevel = function(level) {
    featForm.reset();
    document.getElementById('featInputCharName').value = @json($selectedChar);
    document.getElementById('editFeatId').value = '';
    document.getElementById('featInputCharName').disabled = false;
    document.getElementById('featInputClassSlot').value = '';
    document.getElementById('featModalModeText').textContent = `${i18n.addFeat} (${i18n.level} ${level})`;
    document.getElementById('featInputLevel').value = level;
    document.getElementById('featInputName').value = '';
    document.getElementById('featInputPreq').value = '';
    document.getElementById('featInputNotes').value = '';
    setModalSlotType('standard');
    updateLevel1Helper(level);
    featModal.show();
  };

  window.quickAddFeatToSlot = function(level, slotType, slotName) {
    quickAddFeatToLevel(level);
    setModalSlotType(slotType);
    document.getElementById('featInputClassSlot').value = slotName;
    document.getElementById('featModalModeText').textContent = `${i18n.addFeat} (${i18n.level} ${level}, ${i18n.types[slotType] || slotType})`;
  };

  // Open Edit Feat Modal
  window.openEditFeatModal = function(id, name, level, slotType, category, preq, notes) {
    featForm.reset();
    document.getElementById('featInputCharName').value = @json($selectedChar);
    document.getElementById('editFeatId').value = id;
    document.getElementById('featInputCharName').disabled = true;
    document.getElementById('featInputClassSlot').value = '';
    document.getElementById('featModalModeText').textContent = {{ Js::from(__('Edit Feat')) }};
    document.getElementById('featInputLevel').value = level;
    setModalSlotType(slotType);
    document.getElementById('featInputName').value = name;
    document.getElementById('featInputCategory').value = category || 'General';
    document.getElementById('featInputPreq').value = preq || '';
    document.getElementById('featInputNotes').value = notes || '';
    updateLevel1Helper(level);
    featModal.show();
  };

  // Save Feat Submit
  const btnSaveFeat = document.getElementById('btnSaveFeatSubmit');
  if (btnSaveFeat && featForm) {
    featForm.addEventListener('submit', function (event) {
      event.preventDefault();
      const featId = document.getElementById('editFeatId').value;
      const charName = document.getElementById('featInputCharName').value;
      const level = parseInt(document.getElementById('featInputLevel').value);
      const slotType = document.getElementById('featInputSlotType').value;
      const featName = document.getElementById('featInputName').value.trim();
      const category = document.getElementById('featInputCategory').value;
      const preq = document.getElementById('featInputPreq').value.trim();
      const notes = document.getElementById('featInputNotes').value.trim();

      if (!charName.trim()) {
        Swal.fire({ icon: 'warning', title: {{ Js::from(__('Warning')) }}, text: {{ Js::from(__('Please enter a character name.')) }} });
        return;
      }

      if (!featName) {
        Swal.fire({ icon: 'warning', title: {{ Js::from(__('Warning')) }}, text: {{ Js::from(__('Please enter a Feat name.')) }} });
        return;
      }

      btnSaveFeat.disabled = true;

      const payload = {
        character_name: charName,
        level: level,
        slot_type: slotType,
        feat_name: featName,
        category: category,
        prerequisites: preq,
        notes: notes,
        is_class_feat: ['class_bonus', 'class_talent'].includes(slotType),
        class_feat_name: document.getElementById('featInputClassSlot').value || undefined,
      };

      const url = featId 
        ? `{{ url('/valiant-shade/pages/featntrait') }}/${featId}`
        : `{{ url('/valiant-shade/pages/featntrait') }}`;
      const method = featId ? 'PUT' : 'POST';

      fetch(url, {
        method: method,
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      })
      .then(async res => {
        const data = await res.json();
        btnSaveFeat.disabled = false;
        if (res.ok && data.success) {
          featModal.hide();
          Swal.fire({
            icon: 'success',
            title: {{ Js::from(__('Success!')) }},
            text: data.message,
            timer: 1200,
            showConfirmButton: false
          }).then(() => switchCharacter(data.feat.character_name));
        } else {
          const validationMessage = data.errors ? Object.values(data.errors).flat().join('\n') : '';
          Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: validationMessage || data.message || {{ Js::from(__('An error occurred during save.')) }} });
        }
      })
      .catch(err => {
        btnSaveFeat.disabled = false;
        Swal.fire({ icon: 'error', title: {{ Js::from(__('Connection Error')) }}, text: {{ Js::from(__('Could not reach the server.')) }} });
      });
    });
  }

  // Delete Feat Confirm
  window.deleteFeatConfirm = function(id, name) {
    Swal.fire({
      title: {{ Js::from(__('Delete this feat?')) }},
      text: `"${name}" ` + {{ Js::from(__("will be removed from this character's progression!")) }},
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: {{ Js::from(__('Yes, Delete')) }},
      cancelButtonText: {{ Js::from(__('Cancel')) }},
      customClass: {
        confirmButton: 'btn btn-danger me-2',
        cancelButton: 'btn btn-label-secondary'
      },
      buttonsStyling: false
    }).then(result => {
      if (result.isConfirmed) {
        fetch(`{{ url('/valiant-shade/pages/featntrait') }}/${id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          }
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            Swal.fire({
              icon: 'success',
              title: {{ Js::from(__('Deleted!')) }},
              text: data.message,
              timer: 1200,
              showConfirmButton: false
            }).then(() => location.reload());
          } else {
            Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message });
          }
        })
        .catch(() => {
          Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('A network error occurred.')) }} });
        });
      }
    });
  };

  // Open Edit Stats Modal & Draft / Close Protection
  const formEditStats = document.getElementById('formEditStats');
  const statsFieldIds = [
    'statsRace', 'statsClass', 'statsArchetype', 'statsLevel',
    'statsStr', 'statsDex', 'statsCon', 'statsInt', 'statsWis', 'statsCha',
    'statsHp', 'statsNotes'
  ];
  const statsCharNameInput = document.getElementById('statsCharName');
  const statsDraftKey = statsCharNameInput ? `vs_edit_character_draft_${statsCharNameInput.value}` : null;

  function readStatsFormValues() {
    const data = {};
    statsFieldIds.forEach(id => {
      const el = document.getElementById(id);
      if (el) data[id] = el.value;
    });
    return data;
  }

  function applyStatsFormValues(data) {
    if (!data || typeof data !== 'object') return;
    statsFieldIds.forEach(id => {
      const el = document.getElementById(id);
      if (el && Object.prototype.hasOwnProperty.call(data, id)) {
        el.value = data[id];
      }
    });
  }

  const initialStatsValues = readStatsFormValues();
  let allowStatsModalClose = false;

  function isStatsFormDirty() {
    const current = readStatsFormValues();
    return statsFieldIds.some(id => (current[id] ?? '') !== (initialStatsValues[id] ?? ''));
  }

  function saveStatsDraft() {
    if (!statsDraftKey) return;
    try {
      if (isStatsFormDirty()) {
        localStorage.setItem(statsDraftKey, JSON.stringify(readStatsFormValues()));
      } else {
        localStorage.removeItem(statsDraftKey);
      }
    } catch (e) {}
  }

  function clearStatsDraft() {
    if (!statsDraftKey) return;
    try {
      localStorage.removeItem(statsDraftKey);
    } catch (e) {}
  }

  if (formEditStats) {
    formEditStats.addEventListener('input', saveStatsDraft);
    formEditStats.addEventListener('change', saveStatsDraft);
  }

  if (statsModalEl) {
    statsModalEl.addEventListener('hide.bs.modal', function (e) {
      if (allowStatsModalClose) {
        allowStatsModalClose = false;
        return;
      }
      if (!isStatsFormDirty()) {
        clearStatsDraft();
        return;
      }
      e.preventDefault();
      Swal.fire({
        title: {{ Js::from(__('Unsaved changes will be lost. Close anyway?')) }},
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: {{ Js::from(__('Yes, Close')) }},
        cancelButtonText: {{ Js::from(__('Keep Editing')) }},
        customClass: {
          confirmButton: 'btn btn-danger me-2',
          cancelButton: 'btn btn-label-secondary'
        },
        buttonsStyling: false
      }).then(result => {
        if (result.isConfirmed) {
          clearStatsDraft();
          applyStatsFormValues(initialStatsValues);
          allowStatsModalClose = true;
          statsModal.hide();
        }
      });
    });
  }

  const btnOpenEditStats = document.getElementById('btnOpenEditStatsModal');
  if (btnOpenEditStats && statsModal) {
    btnOpenEditStats.addEventListener('click', function () {
      if (statsDraftKey) {
        try {
          const savedDraft = localStorage.getItem(statsDraftKey);
          if (savedDraft) {
            applyStatsFormValues(JSON.parse(savedDraft));
          }
        } catch (e) {}
      }
      statsModal.show();
    });
  }

  // Save Stats Submit
  const btnSaveStats = document.getElementById('btnSaveStatsSubmit');
  if (btnSaveStats) {
    btnSaveStats.addEventListener('click', function () {
      const charName = document.getElementById('statsCharName').value;
      const race = document.getElementById('statsRace').value.trim();
      const className = document.getElementById('statsClass').value.trim();
      const archetype = document.getElementById('statsArchetype').value.trim();
      const level = parseInt(document.getElementById('statsLevel').value);
      const str = parseInt(document.getElementById('statsStr').value);
      const dex = parseInt(document.getElementById('statsDex').value);
      const con = parseInt(document.getElementById('statsCon').value);
      const int = parseInt(document.getElementById('statsInt').value);
      const wis = parseInt(document.getElementById('statsWis').value);
      const cha = parseInt(document.getElementById('statsCha').value);
      const hp = parseInt(document.getElementById('statsHp').value);
      const notes = document.getElementById('statsNotes').value.trim();

      btnSaveStats.disabled = true;

      const payload = {
        character_name: charName,
        race: race,
        class_name: className,
        archetype: archetype,
        level: level,
        str: str,
        dex: dex,
        con: con,
        int: int,
        wis: wis,
        cha: cha,
        hp: hp,
        notes: notes,
      };

      fetch(`{{ url('/valiant-shade/pages/featntrait/stats') }}`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      })
      .then(res => res.json())
      .then(data => {
        btnSaveStats.disabled = false;
        if (data.success) {
          clearStatsDraft();
          allowStatsModalClose = true;
          statsModal.hide();
          Swal.fire({
            icon: 'success',
            title: {{ Js::from(__('Attributes Updated!')) }},
            text: data.message,
            timer: 1200,
            showConfirmButton: false
          }).then(() => location.reload());
        } else {
          Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message });
        }
      })
      .catch(() => {
        btnSaveStats.disabled = false;
        Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('Could not reach the server.')) }} });
      });
    });
  }

  // Reset to Excel / Master Sheet Defaults
  const btnResetFeats = document.getElementById('btnResetFeatsExcel');
  if (btnResetFeats) {
    btnResetFeats.addEventListener('click', function () {
      Swal.fire({
        title: {{ Js::from(__('Reset to Master Sheet Data?')) }},
        text: {{ Js::from(__('All character feats and "Magus Buckler" will be restored to original template data!')) }},
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: {{ Js::from(__('Yes, Reset')) }},
        cancelButtonText: {{ Js::from(__('Cancel')) }},
        customClass: {
          confirmButton: 'btn btn-primary me-2',
          cancelButton: 'btn btn-label-secondary'
        },
        buttonsStyling: false
      }).then(result => {
        if (result.isConfirmed) {
          fetch(`{{ url('/valiant-shade/pages/featntrait/reset-excel') }}`, {
            method: 'POST',
            headers: {
              'X-CSRF-TOKEN': csrfToken,
              'Accept': 'application/json'
            }
          })
          .then(res => res.json())
          .then(data => {
            if (data.success) {
              Swal.fire({
                icon: 'success',
                title: {{ Js::from(__('Reset Complete!')) }},
                text: data.message,
                timer: 1500,
                showConfirmButton: false
              }).then(() => location.reload());
            } else {
              Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message });
            }
          })
          .catch(() => {
            Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('A network error occurred.')) }} });
          });
        }
      });
    });
  }

  // -------------------------------------------------------------
  // Trait Catalog & Guild Rank Trait Progression Modal Logic
  // -------------------------------------------------------------
  const traitModalEl = document.getElementById('modalTraitCatalog');
  const traitModal = traitModalEl ? new bootstrap.Modal(traitModalEl) : null;
  const traitSearchInput = document.getElementById('traitCatalogSearchInput');
  const traitResultsContainer = document.getElementById('traitSearchResultsContainer');
  let activeTraitSlot = null;
  let activeTraitChar = null;
  let activeCategoryFilter = 'all';

  function escapeHtml(text) {
    if (!text) return '';
    return String(text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  // Open Trait Modal
  document.querySelectorAll('.btn-open-trait-modal').forEach(btn => {
    btn.addEventListener('click', function () {
      activeTraitSlot = this.dataset.slot;
      activeTraitChar = this.dataset.char;
      const slotLabel = this.dataset.slotLabel || activeTraitSlot;
      const titleSpan = document.getElementById('traitModalSlotBadge');
      if (titleSpan) titleSpan.textContent = slotLabel;
      if (traitSearchInput) traitSearchInput.value = '';
      activeCategoryFilter = 'all';
      document.querySelectorAll('.btn-trait-cat-filter').forEach(b => b.classList.toggle('active', b.dataset.cat === 'all'));
      fetchTraits('');
      if (traitModal) traitModal.show();
      traitModalEl.addEventListener('shown.bs.modal', () => traitSearchInput?.focus(), { once: true });
    });
  });

  // Clear Trait
  document.querySelectorAll('.btn-clear-trait').forEach(btn => {
    btn.addEventListener('click', function () {
      const slot = this.dataset.slot;
      const charName = this.dataset.char;
      Swal.fire({
        title: {{ Js::from(__('Remove Trait?')) }},
        text: {{ Js::from(__('The trait in this slot will be removed.')) }},
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: {{ Js::from(__('Yes, Remove')) }},
        cancelButtonText: {{ Js::from(__('Cancel')) }},
        customClass: {
          confirmButton: 'btn btn-danger me-2',
          cancelButton: 'btn btn-label-secondary'
        },
        buttonsStyling: false
      }).then(result => {
        if (result.isConfirmed) {
          fetch('{{ url("/valiant-shade/pages/traits/clear") }}', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': csrfToken,
              'Accept': 'application/json'
            },
            body: JSON.stringify({ character_name: charName, slot_key: slot })
          })
          .then(res => res.json())
          .then(data => {
            if (data.success) {
              Swal.fire({ icon: 'success', title: {{ Js::from(__('Trait removed')) }}, timer: 1000, showConfirmButton: false })
                .then(() => location.reload());
            } else {
              Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message });
            }
          })
          .catch(() => {
            Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('A network error occurred.')) }} });
          });
        }
      });
    });
  });

  function fetchTraits(query = '') {
    if (!traitResultsContainer) return;
    traitResultsContainer.innerHTML = '<div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>{{ __('Searching catalog...') }}</div>';
    fetch(`{{ url("/valiant-shade/pages/traits/search") }}?q=${encodeURIComponent(query)}&category=${encodeURIComponent(activeCategoryFilter === 'all' ? '' : activeCategoryFilter)}`)
      .then(res => res.json())
      .then(data => {
        if (!data.success || !Array.isArray(data.traits) || data.traits.length === 0) {
          traitResultsContainer.innerHTML = '<div class="text-center py-4 text-muted">{{ __('No matching traits found.') }}</div>';
          return;
        }
        renderTraitResults(data.traits);
      })
      .catch(() => {
        traitResultsContainer.innerHTML = '<div class="text-center py-4 text-danger">{{ __('Error loading traits.') }}</div>';
      });
  }

  function renderTraitResults(traits) {
    let filtered = traits;
    if (activeCategoryFilter !== 'all') {
      filtered = traits.filter(t => (t.category || '').toLowerCase() === activeCategoryFilter.toLowerCase());
    }

    if (filtered.length === 0) {
      traitResultsContainer.innerHTML = '<div class="text-center py-4">{{ __('No matching traits in this category.') }}</div>';
      return;
    }

    traitResultsContainer.innerHTML = filtered.map(t => {
      const name = escapeHtml(t.name);
      const cat = escapeHtml(t.category || 'General');
      const desc = escapeHtml(t.description || '');
      const url = t.url ? escapeHtml(t.url) : '';

      return `
        <div class="border rounded p-3 mb-2 d-flex align-items-center justify-content-between gap-3 flex-wrap flex-sm-nowrap">
          <div class="flex-grow-1" style="min-width: 0;">
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
              <h6 class="mb-0">${name}</h6>
              <span class="badge bg-label-info">${cat}</span>
              ${url ? `<a href="${url}" target="_blank" rel="noopener noreferrer" title="{{ __("d20pfsrd Rules & Source Page") }}"><i class="icon-base ti tabler-external-link icon-sm"></i></a>` : ''}
            </div>
            ${desc ? `<p class="mb-0">${desc}</p>` : (url ? `<a href="${url}" target="_blank" rel="noopener noreferrer"><i class="icon-base ti tabler-book-2 icon-sm me-1"></i>{!! __('inspect d20pfsrd rule & details page &rarr;') !!}</a>` : '')}
          </div>
          <button type="button" class="btn btn-sm btn-label-primary btn-select-trait-item flex-shrink-0"
                  data-name="${name}"
                  data-category="${cat}"
                  data-desc="${desc}"
                  data-url="${url}">
            {{ __("Select") }}
          </button>
        </div>
      `;
    }).join('');

    // Bind item selection
    document.querySelectorAll('.btn-select-trait-item').forEach(btn => {
      btn.onclick = function () {
        const payload = {
          character_name: activeTraitChar,
          slot_key: activeTraitSlot,
          trait_name: this.dataset.name,
          category: this.dataset.category,
          description: this.dataset.desc.slice(0, 1000),
          source_url: this.dataset.url,
        };

        this.disabled = true;
        fetch('{{ url("/valiant-shade/pages/traits/save") }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
          if (data.success) {
            if (traitModal) traitModal.hide();
            Swal.fire({
              icon: 'success',
              title: {{ Js::from(__('Trait added!')) }},
              text: data.message,
              timer: 1200,
              showConfirmButton: false
            }).then(() => location.reload());
          } else {
            this.disabled = false;
            Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: data.message || {{ Js::from(__('The trait could not be saved.')) }} });
          }
        })
        .catch(() => {
          this.disabled = false;
          Swal.fire({ icon: 'error', title: {{ Js::from(__('Error')) }}, text: {{ Js::from(__('Could not reach the server.')) }} });
        });
      };
    });
  }

  if (traitSearchInput) {
    let searchTimeout;
    traitSearchInput.addEventListener('input', function () {
      clearTimeout(searchTimeout);
      searchTimeout = setTimeout(() => {
        fetchTraits(this.value.trim());
      }, 300);
    });
  }

  const btnTriggerTraitSearch = document.getElementById('btnTriggerTraitSearch');
  if (btnTriggerTraitSearch && traitSearchInput) {
    btnTriggerTraitSearch.addEventListener('click', function () {
      fetchTraits(traitSearchInput.value.trim());
    });
  }

  document.querySelectorAll('.btn-trait-cat-filter').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.btn-trait-cat-filter').forEach(b => b.classList.remove('active'));
      this.classList.add('active');
      activeCategoryFilter = this.dataset.cat;
      fetchTraits(traitSearchInput ? traitSearchInput.value.trim() : '');
    });
  });
});
</script>
@endsection
