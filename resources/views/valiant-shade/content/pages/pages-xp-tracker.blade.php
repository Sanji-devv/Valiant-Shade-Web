@extends('valiant-shade.layouts/layoutMaster')

@section('title', 'Player XP Tracker - Valiant Shade')

@section('vendor-style')
@vite([
  'resources/valiant-shade/assets/vendor/libs/animate-css/animate.scss',
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.scss'
], 'static/valiant-shade/build')
<style>
  /* XP component colors: fixed order, checked for color blindness on both themes */
  .xp-page {
    --xp-mission: #257de0;
    --xp-report: #f47230;
    --xp-rank: #00b894;
    --xp-extra: #f2a600;
    --xp-bailiff: #ee7fac;
    --xp-bonus: #008a17;
  }
  [data-bs-theme="dark"] .xp-page {
    --xp-mission: #338ced;
    --xp-report: #e76624;
    --xp-rank: #00a888;
    --xp-extra: #d28e05;
    --xp-bailiff: #e24d8b;
    --xp-bonus: #0aac23;
  }
  .xp-num {
    font-variant-numeric: tabular-nums;
  }

  /* Tab counts */
  .xp-count {
    background-color: var(--bs-primary);
    color: #fff;
    font-size: 0.875rem;
    font-weight: 700;
  }
  .xp-count-fallen {
    background-color: var(--bs-danger);
  }
  .active > .xp-count {
    background-color: #fff;
    color: var(--bs-primary);
  }
  .active > .xp-count-fallen {
    color: var(--bs-danger);
  }

  /* Toolbar */
  .xp-filter-controls {
    flex: 1 1 auto;
    justify-content: flex-end;
  }
  .xp-search {
    flex: 0 1 12rem;
    width: auto;
  }
  .xp-chip {
    --bs-btn-color: var(--bs-secondary-color);
    --bs-btn-border-color: var(--bs-border-color);
  }
  .btn-check:checked + .xp-chip {
    border-color: transparent;
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary);
  }
  [data-bs-theme="dark"] .btn-check:checked + .xp-chip {
    color: var(--bs-heading-color);
  }
  .btn-check:focus-visible + .xp-chip {
    outline: 2px solid var(--bs-primary);
    outline-offset: 2px;
  }

  /* Table */
  .xp-table-wrap {
    overflow-x: auto;
  }
  .adventurer-row {
    cursor: pointer;
  }
  .adventurer-row.is-open > td {
    border-bottom-color: transparent;
    background-color: var(--bs-table-hover-bg);
  }
  .xp-level {
    max-width: 18rem;
  }
  .xp-level .progress {
    height: 6px;
  }
  .adventurer-row:focus-visible,
  .xp-card:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: -2px;
  }

  /* Cards */
  .xp-cards {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr));
    align-items: start;
    gap: 1rem;
  }
  .xp-card {
    padding: 1.25rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
  }
  .xp-card .xp-level {
    max-width: none;
  }

  /* XP breakdown, opened on demand */
  .xp-detail-body {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    gap: 1.5rem 3rem;
    animation: xp-detail-in 0.15s ease;
  }
  tr.xp-detail > td {
    padding: 0.25rem 1.5rem 1.5rem;
    background-color: var(--bs-table-hover-bg);
    white-space: normal;
  }
  .xp-card .xp-detail-body {
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid var(--bs-border-color);
  }
  .xp-bar {
    display: flex;
    gap: 2px;
    height: 10px;
    margin-bottom: 0.75rem;
  }
  .xp-bar > span {
    min-width: 3px;
    flex-basis: 0;
    background: var(--xp-color);
  }
  .xp-bar > span:first-child {
    border-start-start-radius: 4px;
    border-end-start-radius: 4px;
  }
  .xp-bar > span:last-child {
    border-start-end-radius: 4px;
    border-end-end-radius: 4px;
  }
  .xp-legend {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr));
    gap: 0.5rem 2rem;
    margin: 0;
    padding: 0;
    list-style: none;
  }
  .xp-legend li,
  .xp-facts > div {
    display: flex;
    align-items: baseline;
    gap: 0.5rem;
  }
  .xp-legend strong,
  .xp-facts dd {
    margin: 0 0 0 auto;
    color: var(--bs-heading-color);
    font-weight: 500;
  }
  .xp-legend small {
    width: 2.75rem;
    color: var(--bs-secondary-color);
    text-align: end;
  }
  .xp-swatch {
    width: 10px;
    height: 10px;
    flex: none;
    border-radius: 3px;
    background: var(--xp-color);
  }
  .xp-facts {
    display: grid;
    align-content: start;
    gap: 0.5rem;
    margin: 0;
  }
  .xp-facts dt {
    font-weight: 400;
  }
  .xp-card .xp-fact-repeat {
    display: none;
  }
  .xp-notes {
    max-height: 9rem;
    overflow-y: auto;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
  }
  @keyframes xp-detail-in {
    from { opacity: 0; }
  }

  /* Optional red accent for the fallen tab */
  .xp-fallen-highlight #tab-fallen-btn.active {
    background-color: var(--bs-danger);
    color: #fff;
  }
  .xp-fallen-highlight .fallen-row > td:first-child,
  .xp-fallen-highlight .xp-card.fallen-row {
    box-shadow: inset 3px 0 0 var(--bs-danger);
  }

  @media (max-width: 767.98px) {
    .xp-search {
      flex: 1 0 100%;
    }
    #xpTrackerTabs .nav-link {
      padding-inline: 0.75rem;
    }
    #tableMainAdventurers .xp-left {
      display: none;
    }
    .xp-detail-body {
      grid-template-columns: minmax(0, 1fr);
      gap: 1rem;
    }
    #tableMainAdventurers > thead th,
    #tableMainAdventurers > tbody > tr > td {
      padding-inline: 0.75rem;
    }
  }
  @media (prefers-reduced-motion: reduce) {
    .xp-detail-body {
      animation: none;
    }
  }
</style>
@endsection

@section('vendor-script')
@vite([
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.js'
], 'static/valiant-shade/build')
@endsection

@section('content')
@php
  $fallenCount = $allAdventurers->where('category', 'fallen')->count();
  $pageSize = 50;
@endphp
<div class="xp-page">
<!-- Players with more than one living Main or Clerk; resolved by hand -->
<div id="xpSlotConflicts">
  @if($slotConflicts)
    <details class="alert alert-danger mb-6">
      <summary class="fw-medium">{{ __('Some players have too many living characters') }} ({{ count($slotConflicts) }})</summary>
      <p class="mt-3 mb-3">{{ __('A player can have one Main and one Clerk. Mark the characters that are no longer played as KIA or MIA.') }}</p>
      @foreach($slotConflicts as $conflict)
        <div class="{{ $loop->first ? '' : 'border-top border-danger pt-3 mt-3' }}">
          <div class="fw-semibold mb-2">{{ __(':player has :count living :slot characters', ['player' => $conflict['player'], 'count' => count($conflict['characters']), 'slot' => $conflict['slot']]) }}</div>
          @foreach($conflict['characters'] as $item)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
              <span class="me-2">{{ $item['name'] }} ({{ __($item['rank']) }}, Lv {{ $item['level'] }})</span>
              @foreach(['kia' => 'KIA', 'mia' => 'MIA'] as $statusValue => $statusLabel)
                <button type="button" class="btn btn-xs btn-outline-danger btn-status-change" data-id="{{ $item['id'] }}" data-status="{{ $statusValue }}" data-name="{{ $item['name'] }}" aria-label="{{ $item['name'] }}: {{ $statusLabel }}">{{ $statusLabel }}</button>
              @endforeach
            </div>
          @endforeach
        </div>
      @endforeach
    </details>
  @endif
</div>

<div class="card mb-6" id="xpTrackerCard">
  <div class="card-header border-bottom d-flex flex-wrap align-items-center gap-3 p-4">
    <ul class="nav nav-pills flex-nowrap gap-1" id="xpTrackerTabs">
      <li class="nav-item">
        <button class="nav-link active tab-filter-btn" data-filter="roster" id="tab-guild-btn" type="button" aria-pressed="true">
          {{ __('Characters') }} <span class="badge xp-count ms-2 xp-num" id="badgeGuildCount">{{ $statistics['total_active_count'] ?? 0 }}</span>
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link tab-filter-btn" data-filter="fallen" id="tab-fallen-btn" type="button" aria-pressed="false">
          <i class="icon-base ti tabler-skull icon-sm me-1 d-none d-sm-inline-block"></i>{{ __('Fallen / Retired') }} <span class="badge xp-count xp-count-fallen ms-2 xp-num" id="badgeFallenCount">{{ $fallenCount }}</span>
        </button>
      </li>
    </ul>
    @if($isAdmin)
      <button type="button" class="btn btn-label-primary" id="btnAddPlayerCharacter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasAddAdventurer">
        <i class="icon-base ti tabler-plus icon-sm me-1"></i>{{ __('Add Player / Character') }}
      </button>
    @endif
    <div class="d-flex align-items-center gap-2 flex-wrap ms-auto xp-filter-controls">
      <div class="input-group input-group-merge xp-search">
        <span class="input-group-text"><i class="icon-base ti tabler-search icon-sm"></i></span>
        <input type="search" class="form-control" id="searchTable" placeholder="{{ __('Search character...') }}" aria-label="{{ __('Search character or player...') }}" value="{{ $filters['search'] ?? '' }}" autocomplete="off">
      </div>
      <button type="button" class="btn btn-label-secondary" id="btnToggleFilters" data-bs-toggle="collapse" data-bs-target="#xpFilterPanel" aria-expanded="false" aria-controls="xpFilterPanel">
        <i class="icon-base ti tabler-adjustments-horizontal icon-sm me-2"></i>{{ __('Filter') }}
        <span class="badge bg-primary ms-2 d-none" id="activeFilterCount"></span>
      </button>
      <div class="btn-group" role="group" aria-label="{{ __('View') }}">
        <button type="button" class="btn btn-icon btn-label-primary" id="btnViewTable" aria-pressed="true" title="{{ __('Table') }}" aria-label="{{ __('Table') }}"><i class="icon-base ti tabler-list icon-sm"></i></button>
        <button type="button" class="btn btn-icon btn-label-secondary" id="btnViewCards" aria-pressed="false" title="{{ __('Cards') }}" aria-label="{{ __('Cards') }}"><i class="icon-base ti tabler-layout-grid icon-sm"></i></button>
      </div>
    </div>
  </div>

  <!-- Filters, hidden until asked for -->
  <div class="collapse" id="xpFilterPanel">
    <div class="border-bottom p-4">
      <div class="row g-4">
        <div class="col-12 col-lg">
          <div class="d-flex align-items-center gap-3 mb-2">
            <span class="form-label mb-0" id="rankFilterLabel">{{ __('Rank') }}</span>
            <button type="button" class="btn btn-link btn-sm p-0" id="btnAllRanks">{{ __('Select All') }}</button>
            <button type="button" class="btn btn-link btn-sm p-0" id="btnNoRanks">{{ __('Clear') }}</button>
          </div>
          <div class="d-flex flex-wrap gap-2" role="group" aria-labelledby="rankFilterLabel">
            @foreach($filterRanks as $rk)
              <div>
                <input class="btn-check rank-filter-option" type="checkbox" id="rankFilter{{ $loop->index }}" value="{{ $rk }}" autocomplete="off" checked>
                <label class="btn btn-sm xp-chip" for="rankFilter{{ $loop->index }}">{{ __($rk) }}</label>
              </div>
            @endforeach
          </div>
        </div>
        <div class="col-12 col-lg-auto d-none" id="statusFilterGroup">
          <span class="form-label d-block" id="statusFilterLabel">{{ __('Status') }}</span>
          <div class="d-flex flex-wrap gap-2" role="group" aria-labelledby="statusFilterLabel">
            @foreach(['kia' => 'KIA', 'mia' => 'MIA', 'retired' => __('Retired')] as $statusValue => $statusLabel)
              <div>
                <input class="btn-check status-filter-option" type="checkbox" id="statusFilter{{ $statusValue }}" value="{{ $statusValue }}" autocomplete="off" checked>
                <label class="btn btn-sm xp-chip" for="statusFilter{{ $statusValue }}">{{ $statusLabel }}</label>
              </div>
            @endforeach
          </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-auto">
          <label class="form-label" for="filterLevel">{{ __('Level') }}</label>
          <select class="form-select form-select-sm" id="filterLevel">
            <option value="">{{ __('All Levels') }}</option>
            @for($i = 1; $i <= 20; $i++)
              <option value="{{ $i }}" @selected(($filters['level'] ?? '') == $i)>{{ __('Level') }} {{ $i }}</option>
            @endfor
          </select>
        </div>
      </div>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4">
        <label class="form-check form-switch mb-0">
          <input class="form-check-input" type="checkbox" role="switch" id="chkFallenRed">
          <span class="form-check-label">{{ __('Use red color for fallen / retired tab') }}</span>
        </label>
        <button type="button" class="btn btn-sm btn-label-secondary btn-clear-filters">{{ __('Clear Filters') }}</button>
      </div>
    </div>
  </div>

  <div id="viewContainerTable" class="xp-table-wrap">
    <table class="table table-hover align-middle mb-0" id="tableMainAdventurers">
      <thead>
        <tr>
          <th class="d-none d-md-table-cell" scope="col" style="width: 4rem;">{{ __('Position') }}</th>
          <th scope="col">{{ __('Character') }}</th>
          <th class="d-none d-md-table-cell" scope="col">{{ __('Rank') }}</th>
          <th scope="col" style="min-width: 110px;">{{ __('Level') }}</th>
          <th class="text-end d-none d-lg-table-cell" scope="col">{{ __('Total XP') }}</th>
          <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
        </tr>
      </thead>
      <tbody class="table-border-bottom-0">
        @php
          $positions = ['roster' => 0, 'fallen' => 0];
        @endphp
        @foreach($allAdventurers as $adv)
          @php
            $isFallen = $adv->category === 'fallen';
            $reason = strtoupper($adv->reason ?? '');
            $effectiveLevel = $adv->effective_level;

            [$rankColor, $rankText] = match(true) {
              $adv->status === 'kia' || $reason === 'KIA' => ['danger', 'KIA'],
              $adv->status === 'mia' || $reason === 'MIA' => ['warning', 'MIA'],
              $adv->status === 'retired' => ['danger', 'Retired'],
              default => [match($adv->rank) {
                'Clerk', 'Gezgin' => 'info',
                'Üye' => 'primary',
                'Uzman' => 'success',
                'Kıdemli' => 'warning',
                default => 'secondary',
              }, $adv->rank],
            };
          @endphp
          <tr class="adventurer-row {{ $isFallen ? 'fallen-row' : '' }}"
              data-id="{{ $adv->id }}"
              data-category="{{ $adv->category }}"
              data-name="{{ mb_strtolower($adv->character_name) }}"
              data-level="{{ $effectiveLevel }}"
              tabindex="0" aria-expanded="false"
              @if($isFallen || $positions['roster'] >= $pageSize) hidden @endif
              data-status="{{ $adv->status }}">
            <td class="xp-position xp-num text-body-secondary d-none d-md-table-cell">{{ ++$positions[$isFallen ? 'fallen' : 'roster'] }}</td>
            <td class="xp-character">
              <div>
                <div class="text-heading fw-medium">{{ $adv->character_name }}</div>
                <small class="text-body-secondary">{{ $adv->player_name ?: __('Unknown / Unclaimed') }}</small>
              </div>
            </td>
            <td class="xp-rank d-none d-md-table-cell"><span class="badge bg-label-{{ $rankColor }}">{{ __($rankText) }}</span></td>
            <td>
              <div class="xp-level xp-num">
                <div class="d-flex align-items-center justify-content-between gap-2">
                  <span class="text-heading fw-medium text-nowrap">Lv {{ $effectiveLevel }}</span>
                  @unless($isFallen)
                    <small class="xp-left text-body-secondary text-nowrap">{{ $effectiveLevel >= 20 ? __('Maximum') : __(':xp XP left', ['xp' => number_format($adv->getRemainingXpToNextLevel())]) }}</small>
                  @endunless
                </div>
                @unless($isFallen)
                  <div class="progress mt-1" role="progressbar" aria-label="{{ $adv->getXpProgressLabel() }}" aria-valuenow="{{ $adv->getProgressPercentage() }}" aria-valuemin="0" aria-valuemax="100" title="{{ $adv->getXpProgressLabel() }}">
                    <div class="progress-bar" style="width: {{ $adv->getProgressPercentage() }}%"></div>
                  </div>
                @endunless
              </div>
            </td>
            <td class="text-end text-heading fw-medium xp-num d-none d-lg-table-cell">{{ number_format($adv->total_xp) }}</td>
            <td class="xp-actions">
              <div class="d-flex align-items-center justify-content-end gap-1">
                @if($isAdmin)
                  <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="{{ __('More Actions') }}" aria-label="{{ __('More Actions') }}: {{ $adv->character_name }}"><i class="icon-base ti tabler-dots-vertical icon-sm"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end"></ul>
                  </div>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <div id="viewContainerCards" class="p-4 d-none">
    <div class="xp-cards" id="cardsGridContainer"></div>
  </div>

  <div id="xpEmptyState" class="text-center p-6 d-none">
    <p class="mb-3">{{ __('No records found.') }}</p>
    <div class="d-flex flex-wrap justify-content-center gap-2">
      <button type="button" class="btn btn-sm btn-label-primary d-none" id="btnOtherTab"></button>
      <button type="button" class="btn btn-sm btn-label-secondary btn-clear-filters">{{ __('Clear Filters') }}</button>
    </div>
  </div>

  <div class="card-footer border-top d-flex flex-wrap align-items-center justify-content-between gap-3 py-3">
    <small class="text-body-secondary xp-num" id="xpResultCount" aria-live="polite"></small>
    <button type="button" class="btn btn-sm btn-label-primary d-none" id="btnShowMore">{{ __('Show More') }}</button>
  </div>
</div>
</div>

@if($isAdmin)
<!-- One shared action menu, copied into a row when its menu is opened -->
<template id="xpRowMenuTemplate">
  <li><button type="button" class="dropdown-item btn-edit-adv"><i class="icon-base ti tabler-pencil icon-sm me-2"></i>{{ __('Edit') }}</button></li>
  <li><button type="button" class="dropdown-item btn-change-rank"><i class="icon-base ti tabler-award icon-sm me-2"></i>{{ __('Change Rank') }}</button></li>
  <li data-for="fallen"><button type="button" class="dropdown-item btn-status-change" data-status="active"><i class="icon-base ti tabler-heart-rate-monitor icon-sm me-2"></i>{{ __('Revive Adventurer (Active)') }}</button></li>
  <li data-for="roster"><button type="button" class="dropdown-item btn-status-change" data-status="kia"><i class="icon-base ti tabler-skull icon-sm me-2"></i>{{ __('Fallen in Battle (KIA)') }}</button></li>
  <li data-for="roster"><button type="button" class="dropdown-item btn-status-change" data-status="mia"><i class="icon-base ti tabler-compass icon-sm me-2"></i>{{ __('Declare Missing (MIA)') }}</button></li>
  <li><hr class="dropdown-divider"></li>
  <li><button type="button" class="dropdown-item text-danger btn-delete-adv"><i class="icon-base ti tabler-trash icon-sm me-2"></i>{{ __('Delete Adventurer') }}</button></li>
</template>
@endif

<!-- 1. Offcanvas: Add New Adventurer -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasAddAdventurer" aria-labelledby="offcanvasAddAdventurerLabel" style="width: 480px;">
  <div class="offcanvas-header border-bottom">
    <h5 id="offcanvasAddAdventurerLabel" class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2">
      <i class="icon-base ti tabler-user-plus text-primary"></i>
      <span>{{ __('Add New Adventurer') }}</span>
    </h5>
    <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
  </div>
  <div class="offcanvas-body flex-grow-1 p-4">
    <form id="formAddAdventurer">
      @csrf
      <div class="mb-3">
        <label class="form-label fw-semibold d-block">{{ __('Player Entry') }}</label>
        <div class="btn-group w-100" role="group" aria-label="{{ __('Player Entry') }}">
          <input type="radio" class="btn-check" name="addPlayerMode" id="addPlayerModeNew" value="new" checked>
          <label class="btn btn-outline-primary" for="addPlayerModeNew">{{ __('New Player') }}</label>
          <input type="radio" class="btn-check" name="addPlayerMode" id="addPlayerModeExisting" value="existing" {{ $xpPlayers->isEmpty() ? 'disabled' : '' }}>
          <label class="btn btn-outline-primary" for="addPlayerModeExisting">{{ __('Existing Player') }}</label>
        </div>
      </div>

      <input type="hidden" id="addPlayerName" name="player_name">

      <div class="mb-3" id="addNewPlayerField">
        <label class="form-label fw-semibold" for="addNewPlayerName">{{ __('Player Name') }} <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="addNewPlayerName" placeholder="{{ __('e.g. Player Name...') }}" required>
      </div>

      <div class="mb-3 d-none" id="addExistingPlayerField">
        <label class="form-label fw-semibold" for="addExistingPlayerName">{{ __('Select Player') }} <span class="text-danger">*</span></label>
        <select class="form-select" id="addExistingPlayerName" disabled>
          <option value="">{{ __('Select a player...') }}</option>
          @foreach($xpPlayers as $xpPlayer)
            <option value="{{ $xpPlayer }}">{{ $xpPlayer }}</option>
          @endforeach
        </select>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold" for="addCharacterName">{{ __('Character Name') }} <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="addCharacterName" name="character_name" placeholder="{{ __('e.g. Aki, Argus...') }}" required>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label fw-semibold" for="addRank">{{ __('Rank') }}</label>
          <select class="form-select" id="addRank" name="rank">
            @foreach($ranks as $rk)
              <option value="{{ $rk }}" {{ $rk === 'Aday' ? 'selected' : '' }}>{{ __($rk) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-6">
          <label class="form-label fw-semibold" for="addStatus">{{ __('Status') }}</label>
          <select class="form-select" id="addStatus" name="status">
            <option value="active" selected>{{ __('Active') }}</option>
            <option value="inactive">{{ __('Inactive') }}</option>
            <option value="kia">{{ __('KIA (Fallen)') }}</option>
            <option value="mia">{{ __('MIA (Missing)') }}</option>
            <option value="retired">{{ __('Retired') }}</option>
          </select>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold" for="addSessionsCount">{{ __('Quests / Sessions Played') }}</label>
        <input type="number" class="form-control font-monospace" id="addSessionsCount" name="sessions_count" value="1" min="0">
      </div>

      <div class="border-top pt-3 mb-3">
        <h6 class="fw-bold text-heading mb-1 d-flex align-items-center gap-1">
          <i class="icon-base ti tabler-chart-pie text-primary fs-5"></i> {{ __('XP Components') }}
        </h6>
        <small class="text-body-secondary">{{ __('Total XP and Pathfinder Level update automatically as values are entered.') }}</small>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label small" for="addMissionXp">{{ __('Quest XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addMissionXp" name="mission_xp" value="0" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="addReportXp">{{ __('Report / RP XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addReportXp" name="report_xp" value="0" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="addRankXp">{{ __('Rank Bonus XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addRankXp" name="rank_xp" value="0" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="addExtraXp">{{ __('Extra XP (EX)') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addExtraXp" name="extra_xp" value="0" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="addBailiffXp">{{ __('Bailiff Bonus') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addBailiffXp" name="bailiff_xp" value="0" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="addBonusXp">{{ __('Other Bonuses') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-add" id="addBonusXp" name="bonus_xp" value="0" min="0">
        </div>
      </div>

      <!-- Real-time Live Calculation Box -->
      <div class="card bg-body border shadow-none p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <span class="text-body-secondary small">{{ __('Calculated Total XP:') }}</span>
            <h4 class="mb-0 fw-bold font-monospace text-primary" id="addComputedTotalXp">0 XP</h4>
          </div>
          <div class="text-end">
            <span class="text-body-secondary small">{{ __('Automatic Level:') }}</span>
            <h4 class="mb-0 fw-bold font-monospace text-success" id="addComputedLevel">{{ __('Level 1') }}</h4>
          </div>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label small" for="addNotes">{{ __('Notes / Description') }}</label>
        <textarea class="form-control" id="addNotes" name="notes" rows="2" placeholder="{{ __('Character notes...') }}"></textarea>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary rounded-pill flex-grow-1" id="btnSubmitAddAdventurer">{{ __('Save Adventurer') }}</button>
        <button type="button" class="btn btn-label-secondary rounded-pill" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
      </div>
    </form>
  </div>
</div>

<!-- 2. Offcanvas: Edit Adventurer -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasEditAdventurer" aria-labelledby="offcanvasEditAdventurerLabel" style="width: 480px;">
  <div class="offcanvas-header border-bottom">
    <h5 id="offcanvasEditAdventurerLabel" class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2">
      <i class="icon-base ti tabler-pencil text-primary"></i>
      <span>{{ __('Edit Adventurer') }}</span>
    </h5>
    <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
  </div>
  <div class="offcanvas-body flex-grow-1 p-4">
    <form id="formEditAdventurer">
      @csrf
      @method('PUT')
      <input type="hidden" id="editAdventurerId" name="id">

      <div class="mb-3">
        <label class="form-label fw-semibold" for="editCharacterName">{{ __('Character Name') }} <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="editCharacterName" name="character_name" required>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold" for="editPlayerName">{{ __('Player Name') }}</label>
        <input type="text" class="form-control" id="editPlayerName" name="player_name" list="xpAccountNames" autocomplete="off">
        @if(auth()->user()?->isAdmin())
          <datalist id="xpAccountNames">
            @foreach($accountNames as $accountName)
              <option value="{{ $accountName }}"></option>
            @endforeach
          </datalist>
          <small class="text-body-secondary d-block mt-1">{{ __('Changing the player moves the character to that account. Choosing Clerk or a Main rank also changes its slot.') }}</small>
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="editCreatePlayer" name="create_player" value="1">
            <label class="form-check-label" for="editCreatePlayer">{{ __('Create an account if there is none') }}</label>
          </div>
        @endif
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label fw-semibold" for="editRank">{{ __('Rank') }}</label>
          <select class="form-select" id="editRank" name="rank">
            @foreach($ranks as $rk)
              <option value="{{ $rk }}">{{ __($rk) }}</option>
            @endforeach
            <option value="Margrave">Margrave</option>
            <option value="Margrave (U)">Margrave (U)</option>
            <option value="Temsilci">{{ __('Temsilci') }}</option>
          </select>
        </div>
        <div class="col-6">
          <label class="form-label fw-semibold" for="editStatus">{{ __('Status') }}</label>
          <select class="form-select" id="editStatus" name="status">
            <option value="active">{{ __('Active') }}</option>
            <option value="inactive">{{ __('Inactive') }}</option>
            <option value="traveler">{{ __('Traveler') }}</option>
            <option value="kia">{{ __('KIA (Fallen)') }}</option>
            <option value="mia">{{ __('MIA (Missing)') }}</option>
            <option value="retired">{{ __('Retired') }}</option>
          </select>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold" for="editSessionsCount">{{ __('Quests / Sessions Played') }}</label>
        <input type="number" class="form-control font-monospace" id="editSessionsCount" name="sessions_count" min="0">
      </div>

      <div class="border-top pt-3 mb-3">
        <h6 class="fw-bold text-heading mb-1 d-flex align-items-center gap-1">
          <i class="icon-base ti tabler-chart-pie text-primary fs-5"></i> {{ __('XP Components') }}
        </h6>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label small" for="editMissionXp">{{ __('Quest XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editMissionXp" name="mission_xp" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="editReportXp">{{ __('Report / RP XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editReportXp" name="report_xp" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="editRankXp">{{ __('Rank Bonus XP') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editRankXp" name="rank_xp" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="editExtraXp">{{ __('Extra XP (EX)') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editExtraXp" name="extra_xp" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small" for="editBailiffXp">{{ __('Bailiff Bonus') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editBailiffXp" name="bailiff_xp" min="0">
          <small class="text-body-secondary">{{ __('Linked Bailiff XP can be edited by an administrator on the selected character.') }}</small>
        </div>
        <div class="col-6">
          <label class="form-label small" for="editBonusXp">{{ __('Other Bonuses') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace xp-input-edit" id="editBonusXp" name="bonus_xp" min="0">
        </div>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label small fw-bold text-heading" for="editTotalXp">{{ __('Total XP (Value)') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace" id="editTotalXp" name="total_xp" min="0">
        </div>
        <div class="col-6">
          <label class="form-label small fw-bold text-heading" for="editLevel">{{ __('Level') }}</label>
          <input type="number" class="form-control form-control-sm font-monospace" id="editLevel" name="level" min="1" max="20">
        </div>
      </div>

      <div class="card bg-body border shadow-none p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <span class="text-body-secondary small">{{ __('Calculated Total XP:') }}</span>
            <h4 class="mb-0 fw-bold font-monospace text-primary" id="editComputedTotalXp">0 XP</h4>
          </div>
          <div class="text-end">
            <span class="text-body-secondary small">{{ __('Automatic Level:') }}</span>
            <h4 class="mb-0 fw-bold font-monospace text-success" id="editComputedLevel">{{ __('Level 1') }}</h4>
          </div>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label small" for="editNotes">{{ __('Notes / Description') }}</label>
        <textarea class="form-control" id="editNotes" name="notes" rows="2"></textarea>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary rounded-pill flex-grow-1" id="btnSubmitEditAdventurer">{{ __('Save Changes') }}</button>
        <button type="button" class="btn btn-label-secondary rounded-pill" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
      </div>
    </form>
  </div>
</div>

@endsection

@section('page-script')
<script type="application/json" id="xpTrackerData">@json($adventurersData)</script>
<script type="application/json" id="xpTrackerOrder">@json(array_keys($adventurersData))</script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const $ = id => document.getElementById(id);
  const fastXpThresholds = @json($fastThresholds);
  const trackerUrl = @json(url('/valiant-shade/pages/xp-tracker'));
  const csrfToken = @json(csrf_token());
  const i18n = {
    updatedTitle: @json(__('Updated!')),
    successTitle: @json(__('Success!')),
    errorTitle: @json(__('Error!')),
    networkError: @json(__('A network error occurred.')),
    serverError: @json(__('The server could not process the request. Check the application logs.')),
    confirm: @json(__('Yes, Confirm')),
    cancel: @json(__('Cancel')),
    status: {
      kia: { title: @json(__('Declare KIA (Fallen)')), text: @json(__('":name" will be marked as fallen in battle and moved to the Fallen / Retired tab.')) },
      mia: { title: @json(__('Declare MIA (Missing)')), text: @json(__('":name" will be marked as missing in action and moved to the Fallen / Retired tab.')) },
      active: { title: @json(__('Recall to Ranks (Revive)')), text: @json(__('":name" will be revived and restored to the active roster.')) }
    },
    deleteTitle: @json(__('Delete Adventurer?')),
    deleteText: @json(__('":name" will be permanently deleted. This action cannot be undone!')),
    deleteConfirm: @json(__('Yes, Delete')),
    deletedTitle: @json(__('Deleted!')),
    levelPrefix: @json(__('Level ')),
    resultCount: @json(__('Showing :shown of :total characters')),
    inRoster: @json(__(':count results in Characters')),
    inFallen: @json(__(':count results in Fallen / Retired')),
    breakdown: @json(__('XP Breakdown')),
    noBreakdown: @json(__('No XP breakdown was recorded for this character.')),
    breakdownDiffers: @json(__('The parts add up to :sum XP; the recorded total is :total XP.')),
    totalXp: @json(__('Total XP')),
    questCount: @json(__('Quest Count')),
    nextLevel: @json(__('Next Level At')),
    notes: @json(__('Notes')),
    rank: @json(__('Rank'))
  };
  const xpParts = [
    ['mission', @json(__('Quest XP'))],
    ['report', @json(__('Report XP'))],
    ['rank', @json(__('Rank Bonus XP'))],
    ['extra', @json(__('Extra (EX) XP'))],
    ['bailiff', @json(__('Bailiff XP'))],
    ['bonus', @json(__('Other Bonus XP'))]
  ];

  const numberFormat = new Intl.NumberFormat('en-US');
  const fmt = value => numberFormat.format(Number(value) || 0);
  const fill = (text, values) => text.replace(/:(\w+)/g, (match, key) => key in values ? values[key] : match);
  const esc = value => String(value ?? '').replace(/[&<>"']/g, char => `&#${char.charCodeAt(0)};`);
  // "Carli" also finds "Çarli", "isik" also finds "Işık"
  const normalize = value => String(value ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');
  const isFallen = adv => adv.category === 'fallen';

  let adventurers = {};
  let order = [];
  let rows = new Map();

  function loadTracker(source) {
    adventurers = JSON.parse(source.getElementById('xpTrackerData').textContent);
    order = JSON.parse(source.getElementById('xpTrackerOrder').textContent);
    for (const adv of Object.values(adventurers)) adv.searchText = normalize(`${adv.character_name} ${adv.player_name ?? ''}`);
    rows = new Map([...document.querySelectorAll('.adventurer-row')].map(row => [Number(row.dataset.id), row]));
  }

  /* ---------- Filters, tabs and views ---------- */
  const searchInput = $('searchTable');
  const filterLevel = $('filterLevel');
  const rankOptions = [...document.querySelectorAll('.rank-filter-option')];
  const statusOptions = [...document.querySelectorAll('.status-filter-option')];
  const cardsContainer = $('cardsGridContainer');
  let activeTab = 'roster';
  let activeView = localStorage.getItem('xpTrackerView') === 'cards' ? 'cards' : 'table';
  let expandedId = null;
  const pageSize = @json($pageSize);
  let limit = pageSize;
  let matches = [];
  let visibleIds = [];

  const checkedValues = options => new Set(options.filter(option => option.checked).map(option => option.value));

  function matchingIds(tab) {
    const term = normalize(searchInput.value.trim());
    const ranks = checkedValues(rankOptions);
    const statuses = checkedValues(statusOptions);
    const allRanks = ranks.size === rankOptions.length;
    return order.filter(id => {
      const adv = adventurers[id];
      return isFallen(adv) === (tab === 'fallen')
        && (tab !== 'fallen' || statuses.has(adv.status))
        && (allRanks || ranks.has(adv.rank))
        && (!filterLevel.value || rows.get(id).dataset.level === filterLevel.value)
        && (!term || adv.searchText.includes(term));
    });
  }

  function applyFilters() {
    limit = pageSize;
    updateList();
  }

  function updateList() {
    matches = matchingIds(activeTab);
    visibleIds = matches.slice(0, limit);
    const visible = new Set(visibleIds);
    rows.forEach((row, id) => { row.hidden = !visible.has(id); });
    visibleIds.forEach((id, index) => { rows.get(id).querySelector('.xp-position').textContent = index + 1; });
    $('btnShowMore').classList.toggle('d-none', matches.length <= limit);

    const filterCount = [
      rankOptions.some(option => !option.checked),
      activeTab === 'fallen' && statusOptions.some(option => !option.checked),
      filterLevel.value !== ''
    ].filter(Boolean).length;
    $('activeFilterCount').textContent = filterCount;
    $('activeFilterCount').classList.toggle('d-none', filterCount === 0);

    $('xpResultCount').textContent = fill(i18n.resultCount, { shown: visibleIds.length, total: matches.length });

    const isEmpty = visibleIds.length === 0;
    $('xpEmptyState').classList.toggle('d-none', !isEmpty);
    if (isEmpty) {
      const otherTab = activeTab === 'fallen' ? 'roster' : 'fallen';
      const otherCount = matchingIds(otherTab).length;
      $('btnOtherTab').classList.toggle('d-none', otherCount === 0);
      $('btnOtherTab').textContent = fill(otherTab === 'fallen' ? i18n.inFallen : i18n.inRoster, { count: otherCount });
    }
    renderView();
  }

  function renderView() {
    const showCards = activeView === 'cards';
    const isEmpty = visibleIds.length === 0;
    $('viewContainerTable').classList.toggle('d-none', showCards || isEmpty);
    $('viewContainerCards').classList.toggle('d-none', !showCards || isEmpty);
    [['btnViewTable', !showCards], ['btnViewCards', showCards]].forEach(([id, active]) => {
      $(id).classList.toggle('btn-label-primary', active);
      $(id).classList.toggle('btn-label-secondary', !active);
      $(id).setAttribute('aria-pressed', active);
    });
    cardsContainer.innerHTML = showCards ? visibleIds.map(cardHtml).join('') : '';
    renderDetail();
  }

  // Cards reuse the cells the server already rendered for the table
  function cardHtml(id) {
    const cell = selector => rows.get(id).querySelector(selector).innerHTML;
    return `
      <div class="xp-card ${isFallen(adventurers[id]) ? 'fallen-row' : ''}" data-id="${id}" tabindex="0">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-4">${cell('.xp-character')}${cell('.xp-rank')}</div>
        <div class="xp-level xp-num">${cell('.xp-level')}</div>
        <div class="d-flex align-items-center justify-content-between gap-2 mt-4">
          <span class="xp-num"><span class="text-heading fw-medium">${fmt(adventurers[id].total_xp)}</span> XP</span>
          ${cell('.xp-actions')}
        </div>
      </div>`;
  }

  const hostFor = id => activeView === 'cards' ? cardsContainer.querySelector(`[data-id="${id}"]`) : rows.get(id);

  function setTab(tab) {
    activeTab = tab;
    document.querySelectorAll('.tab-filter-btn').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.filter === tab);
      btn.setAttribute('aria-pressed', btn.dataset.filter === tab);
    });
    $('statusFilterGroup').classList.toggle('d-none', tab !== 'fallen');
    applyFilters();
  }

  function resetFilters() {
    searchInput.value = '';
    filterLevel.value = '';
    [...rankOptions, ...statusOptions].forEach(option => { option.checked = true; });
  }

  function checkRanks(checked) {
    rankOptions.forEach(option => { option.checked = checked; });
    applyFilters();
  }

  document.querySelectorAll('.tab-filter-btn').forEach(btn => btn.addEventListener('click', () => setTab(btn.dataset.filter)));
  document.querySelectorAll('.btn-clear-filters').forEach(btn => btn.addEventListener('click', () => {
    resetFilters();
    applyFilters();
  }));
  [...rankOptions, ...statusOptions, filterLevel].forEach(input => input.addEventListener('change', applyFilters));
  searchInput.addEventListener('input', applyFilters);
  $('btnShowMore').addEventListener('click', () => {
    limit += pageSize;
    updateList();
  });
  $('btnAllRanks').addEventListener('click', () => checkRanks(true));
  $('btnNoRanks').addEventListener('click', () => checkRanks(false));
  $('btnOtherTab').addEventListener('click', () => setTab(activeTab === 'fallen' ? 'roster' : 'fallen'));
  [['btnViewTable', 'table'], ['btnViewCards', 'cards']].forEach(([id, view]) => $(id).addEventListener('click', () => {
    activeView = view;
    localStorage.setItem('xpTrackerView', view);
    renderView();
  }));

  const chkFallenRed = $('chkFallenRed');
  const applyFallenRed = () => $('xpTrackerCard').classList.toggle('xp-fallen-highlight', chkFallenRed.checked);
  chkFallenRed.checked = localStorage.getItem('xpTrackerFallenRed') === 'true';
  chkFallenRed.addEventListener('change', () => {
    localStorage.setItem('xpTrackerFallenRed', chkFallenRed.checked);
    applyFallenRed();
  });
  applyFallenRed();

  /* ---------- XP breakdown ---------- */
  function detailHtml(adv) {
    const parts = xpParts.map(([key, label]) => ({ key, label, value: Number(adv[`${key}_xp`]) || 0 })).filter(part => part.value > 0);
    const sum = parts.reduce((total, part) => total + part.value, 0);
    const percent = value => {
      const share = value / sum * 100;
      return share < 1 ? '&lt;1%' : `${Math.round(share)}%`;
    };
    const difference = sum + (Number(adv.xp_rounding_adjustment) || 0) - adv.total_xp;
    const breakdown = parts.length === 0 ? `<p class="text-body-secondary mb-0">${i18n.noBreakdown}</p>` : `
      <div class="xp-bar" aria-hidden="true">
        ${parts.map(part => `<span style="--xp-color: var(--xp-${part.key}); flex-grow: ${part.value}" title="${esc(part.label)}: ${fmt(part.value)} XP (${percent(part.value)})"></span>`).join('')}
      </div>
      <ul class="xp-legend">
        ${parts.map(part => `<li><span class="xp-swatch" style="--xp-color: var(--xp-${part.key})"></span>${esc(part.label)}<strong>${fmt(part.value)}</strong><small>${percent(part.value)}</small></li>`).join('')}
      </ul>
      ${difference !== 0 ? `<small class="d-block text-body-secondary mt-3">${fill(i18n.breakdownDiffers, { sum: fmt(sum), total: fmt(adv.total_xp) })}</small>` : ''}`;

    return `
      <div class="xp-detail-body xp-num">
        <div>
          <h6 class="mb-3">${i18n.breakdown}</h6>
          ${breakdown}
          ${adv.notes ? `<h6 class="mt-4 mb-1">${i18n.notes}</h6><div class="xp-notes">${esc(adv.notes)}</div>` : ''}
        </div>
        <dl class="xp-facts">
          <div class="d-md-none xp-fact-repeat"><dt>${i18n.rank}</dt><dd>${rows.get(adv.id).querySelector('.xp-rank').innerHTML}</dd></div>
          <div class="d-lg-none xp-fact-repeat"><dt>${i18n.totalXp}</dt><dd>${fmt(adv.total_xp)}</dd></div>
          ${isFallen(adv) || adv.level >= 20 ? '' : `<div><dt>${i18n.nextLevel}</dt><dd>${fmt(adv.next_level_xp)} XP</dd></div>`}
          <div><dt>${i18n.questCount}</dt><dd>${fmt(adv.sessions_count)}</dd></div>
        </dl>
      </div>`;
  }

  function renderDetail() {
    document.querySelectorAll('.xp-detail').forEach(element => element.remove());
    document.querySelectorAll('.xp-page .is-open').forEach(element => {
      element.classList.remove('is-open');
      element.setAttribute('aria-expanded', 'false');
    });
    if (!visibleIds.includes(expandedId)) return;

    const host = hostFor(expandedId);
    const html = detailHtml(adventurers[expandedId]);
    host.classList.add('is-open');
    host.setAttribute('aria-expanded', 'true');
    if (activeView === 'cards') {
      host.insertAdjacentHTML('beforeend', `<div class="xp-detail">${html}</div>`);
    } else {
      host.insertAdjacentHTML('afterend', `<tr class="xp-detail"><td colspan="6">${html}</td></tr>`);
    }
  }

  function toggleDetail(host) {
    const id = Number(host.dataset.id);
    expandedId = expandedId === id ? null : id;
    renderDetail();
  }

  /* ---------- Row actions ---------- */
  const rowActions = {
    'btn-edit-adv': adv => openEditDrawer(adv),
    'btn-change-rank': adv => {
      $('offcanvasEditAdventurer').addEventListener('shown.bs.offcanvas', () => $('editRank').focus(), { once: true });
      openEditDrawer(adv);
    },
    'btn-delete-adv': adv => deleteAdventurer(adv),
    'btn-status-change': (adv, btn) => changeStatus(adv, btn.dataset.status)
  };

  document.addEventListener('click', event => {
    for (const [className, run] of Object.entries(rowActions)) {
      const btn = event.target.closest(`.${className}`);
      if (!btn) continue;
      const adv = adventurers[btn.closest('[data-id]')?.dataset.id];
      if (adv) run(adv, btn);
      return;
    }

    // A click anywhere else on a row or card opens its XP breakdown
    const host = event.target.closest('.adventurer-row, .xp-card');
    if (!host) return;
    const isControl = event.target.closest('button, .dropdown-menu, .xp-detail');
    if (isControl || window.getSelection().toString()) return;
    toggleDetail(host);
  });

  document.addEventListener('keydown', event => {
    if (!['Enter', ' '].includes(event.key) || !event.target.matches('.adventurer-row, .xp-card')) return;
    event.preventDefault();
    toggleDetail(event.target);
  });

  // Fill a row's menu only when it is opened
  document.addEventListener('show.bs.dropdown', event => {
    const host = event.target.closest('.adventurer-row, .xp-card');
    const menu = event.target.nextElementSibling;
    if (!host || menu.childElementCount) return;
    const items = $('xpRowMenuTemplate').content.cloneNode(true);
    const unused = isFallen(adventurers[host.dataset.id]) ? 'roster' : 'fallen';
    items.querySelectorAll(`[data-for="${unused}"]`).forEach(item => item.remove());
    menu.append(items);
  });

  /* ---------- Requests ---------- */
  async function sendRequest(url, { method = 'POST', body } = {}) {
    const isJson = body && !(body instanceof FormData);
    let response;
    try {
      response = await fetch(url, {
        method,
        headers: {
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json',
          ...(isJson ? { 'Content-Type': 'application/json' } : {})
        },
        body: isJson ? JSON.stringify(body) : body
      });
    } catch {
      throw new Error(i18n.networkError);
    }
    if (!(response.headers.get('content-type') || '').includes('application/json')) throw new Error(i18n.serverError);
    const data = await response.json();
    if (!response.ok || !data.success) {
      throw new Error(response.status >= 500 ? i18n.serverError : (data.message || i18n.serverError));
    }
    return data;
  }

  const showError = (error, title = i18n.errorTitle) => Swal.fire({ icon: 'error', title, text: error.message });
  const showToast = (title, text) => Swal.fire({
    toast: true, position: 'top-end', icon: 'success', title, text, timer: 2500, showConfirmButton: false,
    customClass: { title: 'fs-6' }
  });
  const confirmAction = (title, text, confirmButtonText = i18n.confirm, color = 'primary') => Swal.fire({
    title,
    text,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText,
    cancelButtonText: i18n.cancel,
    customClass: { confirmButton: `btn btn-${color} me-2`, cancelButton: 'btn btn-label-secondary' },
    buttonsStyling: false
  }).then(result => result.isConfirmed);

  // Refresh rows and counters in place, keeping the active tab, filters and scroll position
  let refreshSequence = 0;
  async function refreshTracker() {
    const sequence = ++refreshSequence;
    try {
      const response = await fetch(window.location.href, { headers: { 'Accept': 'text/html' }, cache: 'no-store' });
      if (!response.ok) throw new Error(i18n.serverError);
      const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (sequence !== refreshSequence) return;

      const conflictsOpen = Boolean($('xpSlotConflicts').querySelector('details[open]'));
      const replaceContent = (current, updated) => { current.innerHTML = updated.innerHTML; };
      const bodySelector = '#tableMainAdventurers > tbody';
      replaceContent(document.querySelector(bodySelector), fresh.querySelector(bodySelector));
      ['badgeGuildCount', 'badgeFallenCount', 'xpSlotConflicts'].forEach(id => {
        replaceContent($(id), fresh.getElementById(id));
      });
      if (conflictsOpen) $('xpSlotConflicts').querySelector('details')?.setAttribute('open', '');
      const playerSelect = $('addExistingPlayerName');
      const selectedPlayer = playerSelect.value;
      replaceContent(playerSelect, fresh.getElementById('addExistingPlayerName'));
      playerSelect.value = selectedPlayer;
      loadTracker(fresh);
      updateList();
    } catch (error) {
      // The change is already saved; fall back to a full load if the partial refresh fails
      if (sequence === refreshSequence) window.location.reload();
    }
  }

  async function changeStatus(adv, status) {
    const { title, text } = i18n.status[status];
    if (!await confirmAction(title, fill(text, { name: adv.character_name }))) return;
    try {
      await sendRequest(`${trackerUrl}/${adv.id}/status`, { body: { status, reason: status.toUpperCase() } });
      refreshTracker();
      showToast(i18n.updatedTitle, adv.character_name);
    } catch (error) {
      showError(error);
    }
  }

  async function deleteAdventurer(adv) {
    if (!await confirmAction(i18n.deleteTitle, fill(i18n.deleteText, { name: adv.character_name }), i18n.deleteConfirm, 'danger')) return;
    try {
      await sendRequest(`${trackerUrl}/${adv.id}`, { method: 'DELETE' });
      refreshTracker();
      showToast(i18n.deletedTitle, adv.character_name);
    } catch (error) {
      showError(error);
    }
  }

  function bindForm(form, button, submit) {
    form.addEventListener('submit', async event => {
      event.preventDefault();
      button.disabled = true;
      try {
        await submit();
        refreshTracker();
      } catch (error) {
        showError(error);
      } finally {
        button.disabled = false;
      }
    });
  }

  /* ---------- Forms ---------- */
  function calculateLevel(xp, rank = '') {
    let lvl = 1;
    for (const [level, threshold] of Object.entries(fastXpThresholds)) {
      if (xp < threshold) break;
      lvl = Math.max(1, parseInt(level));
    }
    return String(rank).toUpperCase().includes('MARGRAVE (U)') ? Math.min(20, lvl + 1) : lvl;
  }

  let editRoundingAdjustment = 0;
  let editSnapshotTotal = null;
  let editSnapshotComponents = 0;
  let editFallenSnapshot = false;

  // Edit Offcanvas Drawer
  function openEditDrawer(adv) {
    editRoundingAdjustment = parseInt(adv.xp_rounding_adjustment) || 0;
    const componentTotal = ['mission_xp', 'report_xp', 'rank_xp', 'extra_xp', 'bailiff_xp', 'bonus_xp']
      .reduce((sum, key) => sum + (parseInt(adv[key]) || 0), editRoundingAdjustment);
    editSnapshotTotal = componentTotal !== Number(adv.total_xp) ? Number(adv.total_xp) : null;
    editSnapshotComponents = componentTotal;
    editFallenSnapshot = ['kia', 'mia'].includes(adv.status);
    document.getElementById('editAdventurerId').value = adv.id;
    document.getElementById('editCharacterName').value = adv.character_name;
    document.getElementById('editPlayerName').value = adv.player_name || '';
    const createPlayer = document.getElementById('editCreatePlayer');
    if (createPlayer) createPlayer.checked = false;
    const editRank = document.getElementById('editRank');
    editRank.querySelectorAll('option[data-temporary-rank]').forEach(option => option.remove());
    if (![...editRank.options].some(option => option.value === adv.rank)) {
      const option = new Option(adv.rank, adv.rank);
      option.dataset.temporaryRank = 'true';
      editRank.add(option);
    }
    editRank.value = adv.rank;
    document.getElementById('editStatus').value = adv.status;
    document.getElementById('editSessionsCount').value = adv.sessions_count;

    document.getElementById('editMissionXp').value = adv.mission_xp;
    document.getElementById('editReportXp').value = adv.report_xp;
    document.getElementById('editRankXp').value = adv.rank_xp;
    document.getElementById('editExtraXp').value = adv.extra_xp;
    document.getElementById('editBailiffXp').value = adv.bailiff_xp;
    document.getElementById('editBonusXp').value = adv.bonus_xp;
    document.getElementById('editTotalXp').value = adv.total_xp;
    document.getElementById('editLevel').value = adv.level;
    document.getElementById('editNotes').value = adv.notes || '';

    updateEditPreview();
    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('offcanvasEditAdventurer'));
    offcanvas.show();
  }

  // Live previews for Add and Edit Drawers
  function updateAddPreview() {
    const m = parseInt(document.getElementById('addMissionXp').value) || 0;
    const r = parseInt(document.getElementById('addReportXp').value) || 0;
    const rk = parseInt(document.getElementById('addRankXp').value) || 0;
    const ex = parseInt(document.getElementById('addExtraXp').value) || 0;
    const b = parseInt(document.getElementById('addBailiffXp').value) || 0;
    const bo = parseInt(document.getElementById('addBonusXp').value) || 0;

    const total = m + r + rk + ex + b + bo;
    const lvl = calculateLevel(total, document.getElementById('addRank').value);

    document.getElementById('addComputedTotalXp').textContent = fmt(total) + ' XP';
    document.getElementById('addComputedLevel').textContent = i18n.levelPrefix + lvl;
  }

  document.querySelectorAll('.xp-input-add').forEach(input => {
    input.addEventListener('input', updateAddPreview);
  });

  function updateEditPreview() {
    const m = parseInt(document.getElementById('editMissionXp').value) || 0;
    const r = parseInt(document.getElementById('editReportXp').value) || 0;
    const rk = parseInt(document.getElementById('editRankXp').value) || 0;
    const ex = parseInt(document.getElementById('editExtraXp').value) || 0;
    const b = parseInt(document.getElementById('editBailiffXp').value) || 0;
    const bo = parseInt(document.getElementById('editBonusXp').value) || 0;

    const componentTotal = m + r + rk + ex + b + bo + editRoundingAdjustment;
    const computed = editSnapshotTotal !== null && (editFallenSnapshot || componentTotal === editSnapshotComponents)
      ? editSnapshotTotal : componentTotal;
    document.getElementById('editComputedTotalXp').textContent = fmt(computed) + ' XP';
    document.getElementById('editTotalXp').value = computed;
    const lvl = calculateLevel(computed, document.getElementById('editRank').value);
    document.getElementById('editLevel').value = lvl;
    document.getElementById('editComputedLevel').textContent = i18n.levelPrefix + lvl;
  }

  document.querySelectorAll('.xp-input-edit').forEach(input => {
    input.addEventListener('input', updateEditPreview);
  });
  document.getElementById('addRank').addEventListener('change', updateAddPreview);
  document.getElementById('editRank').addEventListener('change', updateEditPreview);

  // Form Submit: Add Adventurer (Offcanvas)
  const formAdd = document.getElementById('formAddAdventurer');
  const addPlayerName = document.getElementById('addPlayerName');
  const addNewPlayerName = document.getElementById('addNewPlayerName');
  const addExistingPlayerName = document.getElementById('addExistingPlayerName');
  const addNewPlayerField = document.getElementById('addNewPlayerField');
  const addExistingPlayerField = document.getElementById('addExistingPlayerField');
  const addPlayerModeOptions = document.querySelectorAll('input[name="addPlayerMode"]');
  const updateAddPlayerMode = function() {
    if (!addPlayerName || !addNewPlayerName || !addExistingPlayerName || !addNewPlayerField || !addExistingPlayerField) {
      return;
    }

    const isExistingPlayer = document.getElementById('addPlayerModeExisting').checked;
    addNewPlayerField.classList.toggle('d-none', isExistingPlayer);
    addExistingPlayerField.classList.toggle('d-none', !isExistingPlayer);
    addNewPlayerName.required = !isExistingPlayer;
    addExistingPlayerName.required = isExistingPlayer;
    addExistingPlayerName.disabled = !isExistingPlayer;
    addPlayerName.value = isExistingPlayer ? addExistingPlayerName.value : addNewPlayerName.value;
  };
  addPlayerModeOptions.forEach(option => option.addEventListener('change', updateAddPlayerMode));
  if (addNewPlayerName) {
    addNewPlayerName.addEventListener('input', updateAddPlayerMode);
  }
  if (addExistingPlayerName) {
    addExistingPlayerName.addEventListener('change', updateAddPlayerMode);
  }
  updateAddPlayerMode();

  bindForm(formAdd, $('btnSubmitAddAdventurer'), async () => {
    updateAddPlayerMode();
    const name = $('addCharacterName').value;
    await sendRequest(trackerUrl, { body: new FormData(formAdd) });
    bootstrap.Offcanvas.getInstance($('offcanvasAddAdventurer'))?.hide();
    formAdd.reset();
    updateAddPlayerMode();
    updateAddPreview();
    showToast(i18n.successTitle, name);
  });

  const formEdit = $('formEditAdventurer');
  bindForm(formEdit, $('btnSubmitEditAdventurer'), async () => {
    await sendRequest(`${trackerUrl}/${$('editAdventurerId').value}`, { body: new FormData(formEdit) });
    bootstrap.Offcanvas.getInstance($('offcanvasEditAdventurer'))?.hide();
    showToast(i18n.updatedTitle, $('editCharacterName').value);
  });

  /* ---------- Start ---------- */
  loadTracker(document);
  // Links such as ?search=Name may point at a fallen character
  const startInFallen = searchInput.value && !matchingIds('roster').length && matchingIds('fallen').length;
  setTab(startInFallen ? 'fallen' : 'roster');
});
</script>
@endsection
