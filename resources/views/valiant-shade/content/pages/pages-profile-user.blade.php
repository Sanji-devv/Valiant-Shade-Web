@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('User Profile') . ' - Valiant Shade')

@section('page-style')
@vite(['resources/valiant-shade/assets/vendor/scss/pages/page-profile.scss'], 'static/valiant-shade/build')
<style>
  /* Readable profile: standard Vuexy type scale, no micro fonts. */
  .vs-profile .stat-chip { min-width: 120px; }
  .vs-profile .stat-chip .value { font-size: 1.25rem; font-weight: 700; line-height: 1.2; }
  .vs-profile .stat-chip .label { font-size: .8125rem; }
  .vs-profile .hero-card { transition: box-shadow .15s ease, border-color .15s ease; }
  .vs-profile .hero-card.is-current { border-color: var(--bs-primary) !important; }
  .vs-profile .ability { min-width: 64px; }
  .vs-profile .ability .score { font-size: 1.125rem; font-weight: 700; }
  .vs-profile .ability .mod { font-size: .8125rem; }
  .vs-profile .fallen-card .status-ribbon { position: absolute; top: 1rem; right: 1rem; }
  .vs-profile .table td, .vs-profile .table th { vertical-align: middle; }
</style>
@endsection

@section('content')
@php
  $profileUser = $profileUser ?? $user ?? Auth::user();
  $authUser = $authUser ?? Auth::user();
  $isOwnProfile = $isOwnProfile ?? ($authUser && $profileUser && $authUser->id === $profileUser->id);
  $canManageUserAccount = ($canManageUserAccount ?? false) && $profileUser && $authUser && $profileUser->id !== $authUser->id;
  $trackerRoster = collect($trackerRoster ?? []);
  $fallenHeroes = collect($fallenHeroes ?? []);
  $profileStats = $profileStats ?? [];
  $allTrackerCharacters = $trackerRoster->concat($fallenHeroes)->values();
  $rosterByName = $trackerRoster->keyBy(fn ($r) => mb_strtolower(trim($r['name'])));
  $displayName = $profileUser->display_name ?: ($profileUser->name ?: ($profileUser->username ?: 'Valiant Shade'));
  $initials = collect(preg_split('/\s+/u', trim($displayName)))->filter()->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(2)->implode('');
  $activeHeroes = collect($characters ?? []);
  $hasMain = $activeHeroes->contains(fn ($c) => ($c->rank ?: $c->character_type) !== 'Clerk');
  $hasClerk = $activeHeroes->contains(fn ($c) => ($c->rank ?: $c->character_type) === 'Clerk');
  $slotsFull = $activeHeroes->count() >= 2;
  $current = $profileStats['current'] ?? null;
  $xpTrackerUrl = route('valiant-shade.pages-xp-tracker');
  $sheetUrl = fn ($id) => url('/valiant-shade/character/sheet') . '?id=' . urlencode((string) $id);
  $statusMeta = [
    'kia' => ['label' => 'KIA', 'class' => 'danger', 'icon' => 'tabler-skull'],
    'mia' => ['label' => 'MIA', 'class' => 'warning', 'icon' => 'tabler-map-question'],
    'retired' => ['label' => __('Retired'), 'class' => 'secondary', 'icon' => 'tabler-armchair'],
    'active' => ['label' => __('Active'), 'class' => 'success', 'icon' => 'tabler-circle-check'],
    'inactive' => ['label' => __('Inactive'), 'class' => 'secondary', 'icon' => 'tabler-zzz'],
    'traveler' => ['label' => __('Traveler'), 'class' => 'info', 'icon' => 'tabler-route'],
  ];
  $mod = fn ($score) => sprintf('%+d', (int) floor(((int) $score - 10) / 2));
@endphp

<div class="vs-profile">
<!-- Header -->
<div class="card mb-6">
  <div class="user-profile-header-banner">
    <img src="{{ asset('static/demo-vuexy/assets/img/pages/profile-banner.png') }}" alt="" class="rounded-top" />
  </div>
  <div class="user-profile-header d-flex flex-column flex-lg-row text-sm-start text-center mb-5">
    <div class="flex-shrink-0 mt-n2 mx-sm-0 mx-auto">
      <div class="avatar ms-0 ms-sm-6 user-profile-img d-flex align-items-center justify-content-center rounded bg-primary text-white border border-4 border-white" style="width:120px;height:120px;font-size:2.5rem;font-weight:700;">
        {{ $initials ?: 'VS' }}
      </div>
    </div>
    <div class="flex-grow-1 mt-3 mt-lg-5">
      <div class="d-flex align-items-md-end align-items-sm-start align-items-center justify-content-md-between justify-content-start mx-5 flex-md-row flex-column gap-4">
        <div class="user-profile-info">
          <h4 class="mb-2 mt-lg-6">{{ $displayName }}</h4>
          @php
            $userRoles = collect($profileUser->ordered_roles ?? []);
            $primaryRole = $userRoles->first();
            $extraRolesCount = max(0, $userRoles->count() - 1);
          @endphp
          <ul class="list-inline mb-0 d-flex align-items-center flex-wrap justify-content-sm-start justify-content-center gap-4 my-2">
            @if ($primaryRole)
              <li class="list-inline-item d-flex align-items-center">
                @if ($extraRolesCount > 0)
                  <button type="button"
                    class="btn btn-sm btn-label-secondary rounded-pill d-inline-flex align-items-center gap-2 px-3 py-1"
                    data-bs-toggle="modal"
                    data-bs-target="#userRolesModal"
                    title="{{ __('View all roles') }}"
                    aria-label="{{ __('View all roles') }}">
                    <i class="icon-base {{ $primaryRole->icon ?: 'ti tabler-shield' }} icon-md" style="color: {{ $primaryRole->color ?: '#7367f0' }}"></i>
                    <span class="fw-medium">{{ __($primaryRole->name) }}</span>
                    <span class="badge rounded-pill bg-primary">+{{ $extraRolesCount }}</span>
                  </button>
                @else
                  <span class="d-inline-flex align-items-center gap-2">
                    <i class="icon-base {{ $primaryRole->icon ?: 'ti tabler-shield' }} icon-lg" style="color: {{ $primaryRole->color ?: '#7367f0' }}"></i>
                    <span class="fw-medium">{{ __($primaryRole->name) }}</span>
                  </span>
                @endif
              </li>
            @endif
            @if ($current)
              <li class="list-inline-item d-flex gap-2 align-items-center">
                <i class="icon-base ti tabler-sword icon-lg"></i>
                <span class="fw-medium">{{ $current['name'] }} · {{ $current['rank'] }} · {{ __('Level') }} {{ $current['level'] }}</span>
              </li>
            @endif
            @if ($profileUser->created_at)
              <li class="list-inline-item d-flex gap-2 align-items-center">
                <i class="icon-base ti tabler-calendar icon-lg"></i>
                <span class="fw-medium">{{ __('Joined') }} {{ $profileUser->created_at->format('d.m.Y') }}</span>
              </li>
            @endif
          </ul>
        </div>
        <div class="d-flex flex-wrap flex-xl-nowrap flex-shrink-0 gap-2 justify-content-center mb-1">
          @if ($isOwnProfile)
            <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#quickClaimModal" @disabled($trackerRoster->where('claimable', true)->isEmpty())>
              <i class="icon-base ti tabler-bolt icon-xs me-2"></i>{{ __('Quick Claim') }}
            </button>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCharacterModal" @disabled($slotsFull)
              title="{{ $slotsFull ? __('Maximum 2 characters reached (1 Main and 1 Clerk)') : '' }}">
              <i class="icon-base ti tabler-user-plus icon-xs me-2"></i>{{ __('New Character') }}
            </button>
            <div class="btn-group">
              <button type="button" class="btn btn-label-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="icon-base ti tabler-dots icon-xs me-1"></i>{{ __('More') }}
              </button>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="javascript:void(0)" data-bs-toggle="modal" data-bs-target="#claimCharacterModal"><i class="icon-base ti tabler-user-search me-2"></i>{{ __('Advanced Claim (search registry)') }}</a></li>
                @if ($current && $current['has_sheet'])
                  <li><a class="dropdown-item" href="{{ $sheetUrl($current['sheet_id']) }}"><i class="icon-base ti tabler-file-description me-2"></i>{{ __('Open Active Character Sheet') }}</a></li>
                @endif
                <li><a class="dropdown-item" href="{{ $xpTrackerUrl }}"><i class="icon-base ti tabler-chart-bar me-2"></i>{{ __('XP Tracker') }}</a></li>
                <li><hr class="dropdown-divider" /></li>
                <li><a class="dropdown-item" href="{{ route('valiant-shade.pages-account-settings-account') }}"><i class="icon-base ti tabler-settings me-2"></i>{{ __('Account Settings') }}</a></li>
              </ul>
            </div>
          @elseif ($canManageUserAccount)
            <a href="{{ route('valiant-shade.app-user-list') }}" class="btn btn-label-primary"><i class="icon-base ti tabler-arrow-left icon-xs me-2"></i>{{ __('Back to User List') }}</a>
          @endif
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Summary chips -->
<div class="row g-4 mb-6">
  @foreach ([
    ['icon' => 'tabler-users-group', 'class' => 'primary', 'value' => $profileStats['live'] ?? 0, 'label' => __('Characters in XP Tracker')],
    ['icon' => 'tabler-sword', 'class' => 'success', 'value' => $activeHeroes->count() . '/2', 'label' => __('Active heroes (Main + Clerk)')],
    ['icon' => 'tabler-trophy', 'class' => 'info', 'value' => $profileStats['highest_level'] ?? 0, 'label' => __('Highest level')],
    ['icon' => 'tabler-calendar-event', 'class' => 'warning', 'value' => number_format($profileStats['sessions'] ?? 0), 'label' => __('Sessions played')],
    ['icon' => 'tabler-grave', 'class' => 'danger', 'value' => $profileStats['fallen'] ?? 0, 'label' => __('Fallen & retired')],
  ] as $chip)
    <div class="col-6 col-md-4 col-xl">
      <div class="card h-100 stat-chip">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $chip['class'] }}"><i class="icon-base ti {{ $chip['icon'] }} icon-26px"></i></span></div>
          <div>
            <div class="value text-heading">{{ $chip['value'] }}</div>
            <div class="label text-body-secondary">{{ $chip['label'] }}</div>
          </div>
        </div>
      </div>
    </div>
  @endforeach
</div>

@if ($canManageUserAccount)
<div class="card mb-6 border border-warning" id="adminUserAccountCard">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
    <h5 class="card-title mb-0"><i class="icon-base ti tabler-shield-lock me-2 text-warning"></i>{{ __('Admin: Account Settings') }}</h5>
    <span class="text-body-secondary">{{ __('You are viewing and managing another member\'s profile as an administrator.') }}</span>
  </div>
  <div class="card-body">
    <form id="adminUserAccountForm">
      <div class="row g-4">
        <div class="col-md-6">
          <label class="form-label" for="adminDisplayName">{{ __('Display Name') }}</label>
          <input type="text" class="form-control" id="adminDisplayName" name="displayName" value="{{ $profileUser->display_name ?: $profileUser->name }}" required>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="adminUsername">{{ __('Username') }}</label>
          <input type="text" class="form-control" id="adminUsername" name="username" value="{{ $profileUser->username }}" required>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="adminEmail">{{ __('E-mail') }}</label>
          <input type="email" class="form-control" id="adminEmail" name="email" value="{{ $profileUser->email }}" required autocomplete="email">
        </div>
        <div class="col-md-6">
          <label class="form-label" for="adminStatus">{{ __('Status') }}</label>
          <select class="form-select" id="adminStatus" name="status">
            <option value="1" @selected((int) ($profileUser->status ?? 1) === 1)>{{ __('Active') }}</option>
            <option value="2" @selected((int) ($profileUser->status ?? 1) === 2)>{{ __('Pending') }}</option>
            <option value="0" @selected(in_array((int) ($profileUser->status ?? 1), [0, 3], true))>{{ __('Inactive') }}</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="adminPassword">{{ __('New Password') }}</label>
          <input type="password" class="form-control" id="adminPassword" name="password" autocomplete="new-password" placeholder="{{ __('Leave blank to keep current password') }}">
        </div>
        <div class="col-md-6">
          <label class="form-label" for="adminPasswordConfirm">{{ __('Confirm Password') }}</label>
          <input type="password" class="form-control" id="adminPasswordConfirm" name="password_confirmation" autocomplete="new-password">
        </div>
      </div>
      <div class="mt-4 d-flex align-items-center gap-3">
        <button type="submit" class="btn btn-warning" id="adminUserAccountSaveBtn"><i class="icon-base ti tabler-device-floppy me-1"></i>{{ __('Save account changes') }}</button>
        <span id="adminUserAccountFeedback"></span>
      </div>
    </form>
  </div>
</div>
@endif

<!-- Navbar pills -->
<div class="nav-align-top mb-6">
  <ul class="nav nav-pills flex-column flex-sm-row gap-sm-0 gap-2" role="tablist" id="profileTabs">
    <li class="nav-item" role="presentation">
      <button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-overview" role="tab" data-hash="overview">
        <i class="icon-base ti tabler-layout-dashboard icon-sm me-1_5"></i>{{ __('Overview') }}
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-roster" role="tab" data-hash="characters">
        <i class="icon-base ti tabler-users-group icon-sm me-1_5"></i>{{ __('My Characters') }}
        <span class="badge rounded-pill bg-label-primary ms-2">{{ $allTrackerCharacters->count() }}</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-fallen" role="tab" data-hash="fallen">
        <i class="icon-base ti tabler-grave icon-sm me-1_5"></i>{{ __('Fallen & Retired Heroes') }}
        <span class="badge rounded-pill bg-label-danger ms-2">{{ $fallenHeroes->count() }}</span>
      </button>
    </li>
  </ul>
</div>

<div class="tab-content p-0 bg-transparent shadow-none">
  <!-- Overview -->
  <div class="tab-pane fade show active" id="tab-overview" role="tabpanel">
        @if ($isOwnProfile && ($profileStats['claimable'] ?? 0) > 0)
          <div class="alert alert-warning d-flex gap-3 mb-6" role="alert">
            <i class="icon-base ti tabler-bolt icon-lg mt-1"></i>
            <div>
              <h6 class="alert-heading mb-1">{{ __(':count character(s) waiting to be claimed', ['count' => $profileStats['claimable']]) }}</h6>
              <p class="mb-2">{{ __('These characters are yours in the XP Tracker but have no character sheet yet. Claim takes a few seconds: choose race and class, then fill in the rest on the character sheet.') }}</p>
              <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#quickClaimModal">{{ __('Quick Claim') }}</button>
            </div>
          </div>
        @endif
        <div class="d-flex align-items-center justify-content-between mb-4">
          <h5 class="mb-0">{{ __('Active Heroes') }} <span class="badge bg-label-primary ms-1" id="charListCountBadge">{{ $activeHeroes->count() }}/2</span></h5>
          <span class="text-body-secondary">{{ __('One Main and one Clerk character can be active.') }}</span>
        </div>
    <div class="row g-6 mb-6">
        @forelse ($activeHeroes as $hero)
          @php
            $row = $rosterByName->get(mb_strtolower(trim($hero->character_name)));
            $isClerk = ($hero->rank ?: $hero->character_type) === 'Clerk';
            $isCurrent = $profileUser->current_character && mb_strtolower(trim($profileUser->current_character)) === mb_strtolower(trim($hero->character_name));
            $heroId = $hero->character_id ?: $hero->id;
            $maxHp = max(1, (int) ($hero->max_hp ?: $hero->hp ?: 1));
            $hp = (int) ($hero->hp ?: $maxHp);
            $sData = $hero->sheet_data['sheetData'] ?? $hero->sheet_data ?? [];
            $gold = $sData['moneyGp'] ?? ($sData['money']['gp'] ?? ($hero->sheet_data['money']['gp'] ?? 0));
            $heroTraits = $sData['traits'] ?? ($hero->sheet_data['traits'] ?? []);
            $rankTraits = collect(['uye' => 'Üye', 'kidemli' => 'Kıdemli', 'uzman' => 'Uzman'])
              ->map(fn ($label, $slot) => ['label' => $label, 'name' => trim((string) ($heroTraits[$slot]['name'] ?? ''))]);
            $traitCount = $rankTraits->filter(fn ($t) => $t['name'] !== '')->count();
          @endphp
          <div class="col-12 {{ $activeHeroes->count() > 1 ? 'col-xl-6' : '' }}">
          <div class="card h-100 border hero-card {{ $isCurrent ? 'is-current' : '' }}">
            <div class="card-body">
              <div class="d-flex flex-wrap justify-content-between gap-3 mb-4">
                <div class="d-flex align-items-center gap-3">
                  <div class="avatar avatar-lg"><span class="avatar-initial rounded bg-label-{{ $isClerk ? 'info' : 'primary' }}"><i class="icon-base ti {{ $isClerk ? 'tabler-feather' : 'tabler-sword' }} icon-28px"></i></span></div>
                  <div>
                    <h5 class="mb-1">{{ $hero->character_name }}</h5>
                    <span class="text-body-secondary">{{ $isClerk ? 'Clerk' : 'Main' }}</span>
                  </div>
                </div>
                <div class="text-end">
                  <div class="h4 mb-0">{{ __('Level') }} {{ $row['level'] ?? $hero->level ?? 1 }}</div>
                  <div class="text-body-secondary">{{ number_format($row['total_xp'] ?? 0) }} XP</div>
                </div>
              </div>

              @if ($row)
                <div class="mb-4">
                  <div class="d-flex justify-content-between mb-1">
                    <span>{{ __('Progress to next level') }}</span>
                    <span class="fw-medium">{{ $row['progress'] }}% · {{ number_format($row['remaining']) }} XP {{ __('left') }}</span>
                  </div>
                  <div class="progress" style="height: 8px;"><div class="progress-bar bg-primary" style="width: {{ $row['progress'] }}%"></div></div>
                </div>
              @else
                <div class="alert alert-secondary py-2 mb-4">{{ __('This character is not in the XP Tracker yet.') }}</div>
              @endif

              <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                <span class="badge bg-label-warning fs-6"><i class="icon-base ti tabler-coin icon-xs me-1"></i>{{ rtrim(rtrim(number_format((float) $gold, 2, '.', ''), '0'), '.') }} GP</span>
                <span class="badge bg-label-info fs-6"><i class="icon-base ti tabler-sparkles icon-xs me-1"></i>{{ $traitCount }}/3 Trait</span>
                @foreach ($rankTraits as $t)
                  @if ($t['name'] !== '')<span class="text-body"><span class="text-body-secondary">{{ $t['label'] }}:</span> {{ $t['name'] }}</span>@endif
                @endforeach
              </div>

              <div class="d-grid gap-2">
                <a href="{{ $sheetUrl($heroId) }}" class="btn btn-primary"><i class="icon-base ti tabler-file-pencil icon-xs me-2"></i>{{ $isOwnProfile ? __('Edit Character Sheet') : __('View Character Sheet') }}</a>
                @if ($isOwnProfile && $row)
                  <div class="row g-2">
                    <div class="col-6 d-grid"><button type="button" class="btn btn-label-warning js-end-character" data-status="retired" data-name="{{ $hero->character_name }}"><i class="icon-base ti tabler-armchair icon-xs me-2"></i>{{ __('Request Retirement') }}</button></div>
                    <div class="col-6 d-grid"><button type="button" class="btn btn-label-danger js-end-character" data-status="kia" data-name="{{ $hero->character_name }}"><i class="icon-base ti tabler-skull icon-xs me-2"></i>{{ __('Declare Dead') }}</button></div>
                  </div>
                @endif
              </div>
            </div>
          </div>
          </div>
        @empty
          <div class="col-12">
          <div class="card">
            <div class="card-body text-center py-6">
              <div class="avatar avatar-xl mx-auto mb-4"><span class="avatar-initial rounded-circle bg-label-secondary"><i class="icon-base ti tabler-ghost icon-32px"></i></span></div>
              <h5 class="mb-2">{{ __('No active hero yet') }}</h5>
              @if ($isOwnProfile)
                <p class="mb-4">{{ __('Claim one of your XP Tracker characters or create a new one.') }}</p>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                  <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#quickClaimModal" @disabled($trackerRoster->where('claimable', true)->isEmpty())><i class="icon-base ti tabler-bolt icon-xs me-2"></i>{{ __('Quick Claim') }}</button>
                  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCharacterModal"><i class="icon-base ti tabler-user-plus icon-xs me-2"></i>{{ __('New Character') }}</button>
                </div>
              @endif
            </div>
          </div>
          </div>
        @endforelse
    </div>

    @include('valiant-shade.content.pages.partials.profile-character-details')
  </div>

  <!-- My characters (XP Tracker roster) -->
  <div class="tab-pane fade" id="tab-roster" role="tabpanel">
    <div class="card">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <h5 class="card-title mb-1">{{ __('My Characters in the XP Tracker') }}</h5>
          <p class="text-body-secondary mb-0">{{ __('Status, rank, level and XP come directly from the XP Tracker.') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <input type="search" class="form-control w-auto" id="rosterSearch" placeholder="{{ __('Search character...') }}">
          <select class="form-select w-auto" id="rosterStatus">
            <option value="">{{ __('All Statuses') }} ({{ $allTrackerCharacters->count() }})</option>
            <option value="live">{{ __('Living') }} ({{ $trackerRoster->count() }})</option>
            <option value="fallen">{{ __('Fallen & retired') }} ({{ $fallenHeroes->count() }})</option>
            <option value="kia">KIA</option>
            <option value="mia">MIA</option>
            <option value="retired">{{ __('Retired') }}</option>
          </select>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>{{ __('Character') }}</th>
              <th>{{ __('Status') }}</th>
              <th>{{ __('Rank') }}</th>
              <th class="text-end">{{ __('Level') }}</th>
              <th style="min-width: 180px;">XP</th>
              <th class="text-end">{{ __('Sessions') }}</th>
              <th class="text-end">{{ __('Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($allTrackerCharacters as $row)
              @php $meta = $statusMeta[$row['status']] ?? $statusMeta['active']; $isFallenRow = in_array($row['status'], ['kia', 'mia', 'retired'], true); @endphp
              <tr class="{{ $isFallenRow ? 'table-light opacity-75' : '' }}" data-status="{{ $row['status'] }}" data-fallen="{{ $isFallenRow ? '1' : '0' }}" data-search="{{ mb_strtolower($row['name'] . ' ' . $row['rank'] . ' ' . ($row['class'] ?? '') . ' ' . ($row['race'] ?? '')) }}">
                <td>
                  <div class="d-flex align-items-center gap-3">
                    <div class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-{{ $row['type'] === 'Clerk' ? 'info' : 'primary' }}"><i class="icon-base ti {{ $row['type'] === 'Clerk' ? 'tabler-feather' : 'tabler-sword' }}"></i></span></div>
                    <div>
                      <span class="fw-medium text-heading">{{ $row['name'] }}</span>
                      @if ($row['is_current'])<span class="badge bg-label-success ms-1">{{ __('Active') }}</span>@endif
                      <div class="text-body-secondary small">{{ $row['type'] }}@if ($row['class']) · {{ $row['race'] }} {{ $row['class'] }}@endif</div>
                    </div>
                  </div>
                </td>
                <td><span class="badge bg-label-{{ $meta['class'] }}"><i class="icon-base ti {{ $meta['icon'] }} icon-xs me-1"></i>{{ $meta['label'] }}</span></td>
                <td>{{ $row['rank'] }}</td>
                <td class="text-end fw-medium">{{ $row['level'] }}</td>
                <td>
                  @if ($isFallenRow)
                    <span class="fw-medium">{{ number_format($row['total_xp']) }} XP</span>
                  @else
                    <div class="d-flex justify-content-between small"><span>{{ number_format($row['total_xp']) }}</span><span class="text-body-secondary">{{ $row['progress'] }}%</span></div>
                    <div class="progress" style="height: 6px;"><div class="progress-bar" style="width: {{ $row['progress'] }}%"></div></div>
                  @endif
                </td>
                <td class="text-end">{{ $row['sessions'] }}</td>
                <td class="text-end text-nowrap">
                  @if ($row['has_sheet'])
                    <a href="{{ $sheetUrl($row['sheet_id']) }}" class="btn btn-sm btn-label-primary"><i class="icon-base ti tabler-file-pencil icon-xs me-1"></i>{{ __('Sheet') }}</a>
                  @elseif ($isOwnProfile && $row['claimable'] && ! $isFallenRow)
                    <button type="button" class="btn btn-sm btn-warning js-quick-claim" data-id="{{ $row['character_id'] }}"><i class="icon-base ti tabler-bolt icon-xs me-1"></i>{{ __('Claim') }}</button>
                  @elseif (! $row['character_id'])
                    <span class="text-body-secondary small" title="{{ __('No character registry entry; an administrator must link it.') }}">{{ __('Not linked') }}</span>
                  @endif
                  <a href="{{ $xpTrackerUrl }}?search={{ urlencode($row['name']) }}" class="btn btn-sm btn-icon btn-text-secondary" title="{{ __('XP Tracker') }}"><i class="icon-base ti tabler-chart-bar"></i></a>
                </td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center py-6 text-body-secondary">{{ __('No characters in the XP Tracker are linked to this account.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Fallen & retired -->
  <div class="tab-pane fade" id="tab-fallen" role="tabpanel">
    <div class="card mb-6">
      <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-4">
        <div>
          <h5 class="mb-1"><i class="icon-base ti tabler-grave me-2 text-danger"></i>{{ __('Fallen & Retired Heroes') }}</h5>
          <p class="text-body-secondary mb-0">{{ __('A character marked KIA, MIA or retired in the XP Tracker moves here automatically and leaves the active slots.') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <span class="badge bg-label-danger fs-6">KIA {{ $profileStats['kia'] ?? 0 }}</span>
          <span class="badge bg-label-warning fs-6">MIA {{ $profileStats['mia'] ?? 0 }}</span>
          <span class="badge bg-label-secondary fs-6">{{ __('Retired') }} {{ $profileStats['retired'] ?? 0 }}</span>
        </div>
      </div>
      <div class="card-body border-top pt-4">
        <div class="row g-3">
          <div class="col-md-8"><input type="search" class="form-control" id="fallenSearch" placeholder="{{ __('Search past heroes...') }}"></div>
          <div class="col-md-4">
            <select class="form-select" id="fallenStatus">
              <option value="">{{ __('All Statuses') }}</option>
              <option value="kia">KIA</option>
              <option value="mia">MIA</option>
              <option value="retired">{{ __('Retired') }}</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-6" id="fallenGrid">
      @foreach ($fallenHeroes as $row)
        @php $meta = $statusMeta[$row['status']] ?? $statusMeta['kia']; @endphp
        <div class="col-md-6 col-xl-4 fallen-item" data-status="{{ $row['status'] }}" data-search="{{ mb_strtolower($row['name'] . ' ' . $row['rank'] . ' ' . ($row['class'] ?? '') . ' ' . ($row['race'] ?? '')) }}">
          <div class="card h-100 fallen-card position-relative border-top border-3 border-{{ $meta['class'] }}">
            <span class="badge bg-{{ $meta['class'] }} status-ribbon"><i class="icon-base ti {{ $meta['icon'] }} icon-xs me-1"></i>{{ $meta['label'] }}</span>
            <div class="card-body">
              <div class="d-flex align-items-center gap-3 mb-4 pe-5">
                <div class="avatar avatar-lg"><span class="avatar-initial rounded bg-label-{{ $meta['class'] }}"><i class="icon-base ti tabler-grave icon-26px"></i></span></div>
                <div class="min-w-0">
                  <h5 class="mb-0 text-break">{{ $row['name'] }}</h5>
                  <div class="text-body-secondary">{{ $row['type'] }} · {{ $row['rank'] }}@if ($row['class']) · {{ $row['race'] }} {{ $row['class'] }}@endif</div>
                </div>
              </div>
              <div class="row g-2 text-center mb-4">
                <div class="col-4"><div class="border rounded py-2"><div class="h5 mb-0">{{ $row['level'] }}</div><small class="text-body-secondary">{{ __('Level') }}</small></div></div>
                <div class="col-4"><div class="border rounded py-2"><div class="h5 mb-0">{{ number_format($row['total_xp']) }}</div><small class="text-body-secondary">XP</small></div></div>
                <div class="col-4"><div class="border rounded py-2"><div class="h5 mb-0">{{ $row['sessions'] }}</div><small class="text-body-secondary">{{ __('Sessions') }}</small></div></div>
              </div>
              @if ($row['transferred_xp'] !== null)
                <p class="mb-2"><i class="icon-base ti tabler-arrow-forward-up me-1 text-success"></i>{{ __('Inheritance XP') }}: <strong>{{ number_format($row['transferred_xp']) }}</strong></p>
              @endif
              @if ($row['reason'] && ! in_array(strtoupper($row['reason']), ['KIA', 'MIA'], true))
                <p class="mb-2 text-body-secondary">{{ $row['reason'] }}</p>
              @endif
              <div class="d-flex gap-2 mt-3">
                @if ($row['has_sheet'])
                  <a href="{{ $sheetUrl($row['sheet_id']) }}" class="btn btn-sm btn-label-primary"><i class="icon-base ti tabler-file-description icon-xs me-1"></i>{{ __('Character Sheet') }}</a>
                @endif
                <a href="{{ $xpTrackerUrl }}?search={{ urlencode($row['name']) }}" class="btn btn-sm btn-label-secondary"><i class="icon-base ti tabler-chart-bar icon-xs me-1"></i>{{ __('XP Tracker') }}</a>
              </div>
            </div>
          </div>
        </div>
      @endforeach
    </div>
    <div class="card {{ $fallenHeroes->isEmpty() ? '' : 'd-none' }}" id="fallenEmpty">
      <div class="card-body text-center py-6">
        <div class="avatar avatar-xl mx-auto mb-4"><span class="avatar-initial rounded-circle bg-label-success"><i class="icon-base ti tabler-shield-heart icon-32px"></i></span></div>
        <h5 class="mb-1">{{ __('No Fallen or Retired Characters Found') }}</h5>
        <p class="mb-0 text-body-secondary">{{ __('Currently, all your characters are active or no results matched your search filter.') }}</p>
      </div>
    </div>
  </div>
</div>
</div>

@if ($isOwnProfile)
<!-- Quick claim -->
<div class="modal fade" id="quickClaimModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="quickClaimForm">
        <div class="modal-header">
          <h5 class="modal-title"><i class="icon-base ti tabler-bolt text-warning me-2"></i>{{ __('Quick Claim') }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="text-body-secondary">{{ __('Pick your character, race and class. Ability scores start at 10; set them and everything else on the character sheet.') }}</p>
          <div class="mb-4">
            <label class="form-label" for="qcCharacter">{{ __('Character') }}</label>
            <select class="form-select" id="qcCharacter" name="character_id" required>
              @foreach ($trackerRoster->where('claimable', true) as $row)
                <option value="{{ $row['character_id'] }}">{{ $row['name'] }} — {{ $row['type'] }}, {{ $row['rank'] }}, {{ __('Level') }} {{ $row['level'] }}</option>
              @endforeach
            </select>
          </div>
          <div class="row g-4 mb-4">
            <div class="col-sm-6">
              <label class="form-label" for="qcRace">{{ __('Race') }}</label>
              <select class="form-select" id="qcRace" name="race" required>
                @foreach (($pfRaces ?? []) as $rKey => $r)
                  <option value="{{ $r['name'] ?? ucfirst($rKey) }}" @selected(strtolower($rKey) === 'human')>{{ $r['name'] ?? ucfirst($rKey) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="qcClass">{{ __('Class') }}</label>
              <select class="form-select" id="qcClass" name="class_name" required>
                @foreach (($pfClasses ?? []) as $cKey => $c)
                  <option value="{{ $c['name'] ?? ucfirst($cKey) }}" @selected(strtolower($cKey) === 'fighter')>{{ $c['name'] ?? ucfirst($cKey) }} ({{ $c['hit_die'] ?? 'd10' }})</option>
                @endforeach
              </select>
            </div>
          </div>
          @php $predecessors = $fallenHeroes->filter(fn ($r) => $r['character_id'] && $r['transferred_xp'] !== null && $r['type'] === 'Main'); @endphp
          @if ($predecessors->isNotEmpty())
            <div class="mb-2">
              <label class="form-label" for="qcPredecessor">{{ __('Inherit XP from (optional, Main only)') }}</label>
              <select class="form-select" id="qcPredecessor" name="predecessor_id">
                <option value="">{{ __('No inheritance') }}</option>
                @foreach ($predecessors as $row)
                  <option value="{{ $row['character_id'] }}">{{ $row['name'] }} ({{ strtoupper($row['status']) }}) — {{ number_format($row['transferred_xp']) }} XP</option>
                @endforeach
              </select>
            </div>
          @endif
          <div class="alert alert-danger d-none mt-4 mb-0" id="qcError"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
          <button type="submit" class="btn btn-warning" id="qcSubmit"><i class="icon-base ti tabler-check icon-xs me-2"></i>{{ __('Claim') }}</button>
        </div>
      </form>
    </div>
  </div>
</div>

@include('valiant-shade._partials._modals.modal-create-character')
@include('valiant-shade._partials._modals.modal-claim-character')
@endif
@if ($userRoles->count() > 1)
<!-- User Roles Modal -->
<div class="modal fade" id="userRolesModal" tabindex="-1" aria-labelledby="userRolesModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title d-flex align-items-center" id="userRolesModalLabel">
          <i class="icon-base ti tabler-shield-check text-primary me-2"></i>
          <span>{{ __('All Roles') }}</span>
          <span class="badge rounded-pill bg-label-primary ms-2">{{ $userRoles->count() }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          @foreach ($userRoles as $role)
            <div class="col-12 col-sm-6">
              <div class="d-flex align-items-start gap-3 p-3 rounded border h-100">
                <span class="d-inline-flex align-items-center justify-content-center rounded flex-shrink-0"
                  style="width: 36px; height: 36px; background-color: {{ $role->color ?: '#7367f0' }}1a; color: {{ $role->color ?: '#7367f0' }};">
                  <i class="icon-base {{ $role->icon ?: 'ti tabler-shield' }} icon-md"></i>
                </span>
                <div class="min-w-0">
                  <div class="fw-medium text-heading">{{ __($role->name) }}</div>
                  @if (!empty($role->description))
                    <div class="small text-body-secondary mt-1">{{ __($role->description) }}</div>
                  @endif
                </div>
              </div>
            </div>
          @endforeach
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
      </div>
    </div>
  </div>
</div>
@endif
@include('valiant-shade._partials._modals.modal-transfer-money')
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const postJson = (url, method, body) => fetch(url, {
    method,
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
    body: body ? JSON.stringify(body) : undefined
  }).then(r => r.json().then(data => ({ ok: r.ok, data })));
  const errorText = data => data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : @json(__('An error occurred.')));
  const notify = (icon, text) => (typeof Swal !== 'undefined')
    ? Swal.fire({ icon, text, timer: icon === 'success' ? 1300 : undefined, showConfirmButton: icon !== 'success' })
    : Promise.resolve(alert(text));

  // Open the tab named in the URL hash (#characters, #fallen) and keep it in sync.
  const tabs = document.querySelectorAll('#profileTabs [data-hash]');
  const fromHash = Array.from(tabs).find(t => '#' + t.dataset.hash === window.location.hash);
  if (fromHash && window.bootstrap) bootstrap.Tab.getOrCreateInstance(fromHash).show();
  tabs.forEach(t => t.addEventListener('shown.bs.tab', () => history.replaceState(null, '', '#' + t.dataset.hash)));

  // Roster search.
  const rosterSearch = document.getElementById('rosterSearch');
  const rosterStatus = document.getElementById('rosterStatus');
  const filterRoster = () => {
    const q = (rosterSearch?.value || '').trim().toLowerCase();
    const s = rosterStatus?.value || '';
    document.querySelectorAll('#tab-roster tbody tr[data-search]').forEach(tr => {
      const statusOk = !s || (s === 'live' && tr.dataset.fallen === '0') || (s === 'fallen' && tr.dataset.fallen === '1') || tr.dataset.status === s;
      tr.classList.toggle('d-none', !statusOk || (q !== '' && !tr.dataset.search.includes(q)));
    });
  };
  rosterSearch?.addEventListener('input', filterRoster);
  rosterStatus?.addEventListener('change', filterRoster);

  // Fallen search + status filter.
  const fallenSearch = document.getElementById('fallenSearch');
  const fallenStatus = document.getElementById('fallenStatus');
  const filterFallen = () => {
    const q = (fallenSearch?.value || '').trim().toLowerCase();
    const s = fallenStatus?.value || '';
    let shown = 0;
    document.querySelectorAll('.fallen-item').forEach(el => {
      const visible = (!q || el.dataset.search.includes(q)) && (!s || el.dataset.status === s);
      el.classList.toggle('d-none', !visible);
      if (visible) shown++;
    });
    document.getElementById('fallenEmpty')?.classList.toggle('d-none', shown > 0);
  };
  fallenSearch?.addEventListener('input', filterFallen);
  fallenStatus?.addEventListener('change', filterFallen);

  // Retire or declare dead: the XP Tracker, active slot and graveyard follow.
  const endQuestions = {
    retired: @json(__('Retire ":name"? The character leaves the active slot and moves to Fallen & Retired.')),
    kia: @json(__('Declare ":name" dead (KIA)? The character leaves the active slot and moves to Fallen & Retired.'))
  };
  document.querySelectorAll('.js-end-character').forEach(btn => btn.addEventListener('click', () => {
    if (!confirm(endQuestions[btn.dataset.status].replace(':name', btn.dataset.name))) return;
    btn.disabled = true;
    postJson(@json(route('valiant-shade.character.end')), 'POST', { character: btn.dataset.name, status: btn.dataset.status })
      .then(({ ok, data }) => ok && data.success ? window.location.reload() : notify('error', errorText(data)))
      .finally(() => { btn.disabled = false; });
  }));

  // Quick claim.
  const quickModalEl = document.getElementById('quickClaimModal');
  document.querySelectorAll('.js-quick-claim').forEach(btn => btn.addEventListener('click', () => {
    const select = document.getElementById('qcCharacter');
    if (select) select.value = btn.dataset.id;
    if (quickModalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(quickModalEl).show();
  }));
  document.getElementById('quickClaimForm')?.addEventListener('submit', e => {
    e.preventDefault();
    const form = e.target;
    const error = document.getElementById('qcError');
    const submit = document.getElementById('qcSubmit');
    error.classList.add('d-none');
    submit.disabled = true;
    const payload = {
      character_id: parseInt(form.character_id.value, 10),
      race: form.race.value,
      class_name: form.class_name.value,
      str: 10, dex: 10, con: 10, int: 10, wis: 10, cha: 10
    };
    if (form.predecessor_id && form.predecessor_id.value) payload.predecessor_id = parseInt(form.predecessor_id.value, 10);
    postJson(@json(route('valiant-shade.character.claim')), 'POST', payload)
      .then(({ ok, data }) => {
        if (!ok || !data.success) throw new Error(errorText(data));
        const target = data.character?.character_id || payload.character_id;
        window.location.href = @json(url('/valiant-shade/character/sheet')) + '?id=' + encodeURIComponent(target);
      })
      .catch(err => { error.textContent = err.message; error.classList.remove('d-none'); })
      .finally(() => { submit.disabled = false; });
  });

  // Admin: account settings of another member.
  const adminForm = document.getElementById('adminUserAccountForm');
  if (adminForm) {
    const feedback = document.getElementById('adminUserAccountFeedback');
    const saveBtn = document.getElementById('adminUserAccountSaveBtn');
    adminForm.addEventListener('submit', e => {
      e.preventDefault();
      saveBtn.disabled = true;
      feedback.textContent = '';
      const fd = new FormData(adminForm);
      postJson(@json(route('valiant-shade.app-user-list.update-account', ['id' => $profileUser->id])), 'PUT', {
        displayName: fd.get('displayName'), username: fd.get('username'), email: fd.get('email'),
        status: fd.get('status') ? parseInt(fd.get('status'), 10) : null,
        password: fd.get('password') || null, password_confirmation: fd.get('password_confirmation') || null
      }).then(({ ok, data }) => {
        if (!ok) throw new Error(errorText(data));
        feedback.className = 'text-success';
        feedback.textContent = data.message || @json(__('Saved.'));
        adminForm.password.value = '';
        adminForm.password_confirmation.value = '';
      }).catch(err => {
        feedback.className = 'text-danger';
        feedback.textContent = err.message;
      }).finally(() => { saveBtn.disabled = false; });
    });
  }
});
</script>
@endsection
