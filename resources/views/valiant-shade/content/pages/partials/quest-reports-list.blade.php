{{-- Reports tab of the quest reports page: totals, filters, table and pagination. --}}
@php
  $isTurkish = app()->getLocale() === 'tr';
  $formatReportXp = static function ($value) use ($isTurkish) {
      $text = number_format((float) ($value ?? 0), 2, '.', ',');
      $text = rtrim(rtrim($text, '0'), '.');
      return $isTurkish ? strtr($text, ['.' => ',', ',' => '.']) : $text;
  };
@endphp

<div class="card" id="reportsCard">
  <div class="reports-filters" role="search">
    <div class="reports-filter-search">
      <div class="input-group input-group-merge reports-search">
        <span class="input-group-text"><i class="icon-base ti tabler-search"></i></span>
        <input type="text" class="form-control" id="reportsSearchInput" aria-label="{{ __('Search reports') }}" placeholder="{{ __('Quest, GM, Reporter, Players...') }}" value="{{ $filters['search'] ?? '' }}" />
        <button type="button" class="input-group-text cursor-pointer {{ empty($filters['search']) ? 'd-none' : '' }}" id="btnReportsSearchClear" aria-label="{{ __('Clear Search') }}"><i class="icon-base ti tabler-x icon-sm"></i></button>
      </div>
      <button type="button" class="btn btn-icon btn-label-secondary reports-density" id="btnReportsCompact" aria-pressed="false" title="{{ __('Compact rows') }}" aria-label="{{ __('Compact rows') }}"><i class="icon-base ti tabler-baseline-density-small"></i></button>
    </div>
    <div class="reports-filter-fields">
      <div class="reports-field">
        <i class="icon-base ti tabler-calendar"></i>
        <select class="form-select" id="reportsDateFilter" aria-label="{{ __('Date') }}">
          <option value="all">{{ __('All dates') }}</option>
          <option value="this-month">{{ __('This month') }}</option>
          <option value="last-month">{{ __('Last month') }}</option>
          <option value="this-year">{{ __('This year') }}</option>
          <option value="custom">{{ __('Custom range') }}</option>
        </select>
      </div>
      <div class="reports-field">
        <i class="icon-base ti tabler-user-shield"></i>
        <select class="form-select" id="reportsGmFilter" aria-label="{{ __('Game Master') }}">
          <option value="all">{{ __('All GMs') }}</option>
          @foreach($gms as $gm)
            <option value="{{ $gm }}" {{ ($filters['gm'] ?? '') === $gm ? 'selected' : '' }}>{{ $gm }}</option>
          @endforeach
        </select>
      </div>
      <div class="reports-field">
        <i class="icon-base ti tabler-stairs-up"></i>
        <select class="form-select" id="reportsLevelFilter" aria-label="{{ __('Level') }}">
          <option value="all">{{ __('All Levels') }}</option>
          @foreach([1, 2, 3, 4, 5] as $levelOption)
            <option value="{{ $levelOption }}">{{ __('Level') }} {{ $levelOption }}{{ $levelOption === 5 ? '+' : '' }}</option>
          @endforeach
        </select>
      </div>
      <div class="reports-field">
        <i class="icon-base ti tabler-arrows-sort"></i>
        <select class="form-select" id="reportsSortSelect" aria-label="{{ __('Sort') }}">
          <option value="date-asc">{{ __('Oldest first') }}</option>
          <option value="date-desc">{{ __('Newest first') }}</option>
          <option value="xp-desc">{{ __('Total XP: Highest') }}</option>
          <option value="avg-desc">{{ __('Average XP: Highest') }}</option>
          <option value="title-asc">{{ __('Quest Name: A-Z') }}</option>
        </select>
      </div>
    </div>
    <div class="reports-filter-halves reports-dates d-none" id="reportsCustomDates">
      <label><span>{{ __('Start Date') }}</span><input type="date" class="form-control" id="reportsDateFrom"></label>
      <label><span>{{ __('End date') }}</span><input type="date" class="form-control" id="reportsDateTo"></label>
    </div>
    <div class="reports-filter-halves">
      <div class="reports-segment" id="reportsTypeFilters" role="group" aria-label="{{ __('Quest Type') }}">
        @foreach(['all' => ['All', 'total_quests'], 'main' => ['Main', 'main_quests'], 'epic' => ['Epic', 'epic_quests'], 'side' => ['Side', 'side_quests']] as $typeKey => [$typeLabel, $countKey])
          @php $typeActive = ($filters['type'] ?? 'all') === $typeKey; @endphp
          <button type="button" class="filter-pill-btn {{ $typeActive ? 'active' : '' }}" data-type="{{ $typeKey }}" aria-pressed="{{ $typeActive ? 'true' : 'false' }}">{{ __($typeLabel) }} <span>{{ $stats[$countKey] }}</span></button>
        @endforeach
      </div>
      <div class="reports-segment" id="reportsOutcomeFilters" role="group" aria-label="{{ __('Quest Result') }}">
        @foreach(['all' => 'All', 'success' => 'Successful', 'failed' => 'Failed'] as $outcomeKey => $outcomeLabel)
          <button type="button" class="filter-pill-btn {{ $outcomeKey === 'all' ? 'active' : '' }}" data-outcome="{{ $outcomeKey }}" aria-pressed="{{ $outcomeKey === 'all' ? 'true' : 'false' }}">{{ __($outcomeLabel) }} <span></span></button>
        @endforeach
      </div>
    </div>
  </div>

  {{-- Only while something is filtered: the chosen character and the reset button. See renderSummary(). --}}
  <div class="reports-summary d-none" id="reportsSummary">
    <span class="reports-character d-none" id="reportsCharacter">
      <i class="icon-base ti tabler-user icon-sm"></i><strong id="reportsCharacterName"></strong>
      <button type="button" class="btn-clear-character" id="btnClearCharacter" aria-label="{{ __('Show all characters') }}" title="{{ __('Show all characters') }}"><i class="icon-base ti tabler-x icon-sm"></i></button>
    </span>
    <span id="reportsSummaryText" aria-live="polite"></span>
    <button type="button" class="btn btn-sm btn-text-secondary" id="btnResetReportsFilters"><i class="icon-base ti tabler-filter-off icon-sm me-1"></i>{{ __('Reset Filters') }}</button>
  </div>

  <div class="table-responsive" id="reportsTableWrap">
    <table class="table reports-list-table mb-0">
      <thead>
        <tr>
          <th scope="col">{{ __('Quest') }}</th>
          <th scope="col" class="rl-col-date">{{ __('Date') }}</th>
          <th scope="col" class="rl-col-level text-center">{{ __('Level') }}</th>
          <th scope="col" class="rl-col-party">{{ __('Party') }}</th>
          <th scope="col" class="rl-col-total text-end">{{ __('Total XP') }}</th>
          <th scope="col" class="rl-col-cuts text-end">{{ __('Cuts') }}</th>
          <th scope="col" class="rl-col-avg text-end">{{ __('Per player') }}</th>
          <th scope="col" class="rl-col-actions"><span class="visually-hidden">{{ __('Actions') }}</span></th>
        </tr>
      </thead>
      {{-- First paint only, showing the last page: renderTable() in the page script draws the same rows and adds the month headings. Keep the two in step. --}}
      <tbody id="reportsTableBody">
        @foreach(collect($reports)->slice(intdiv(max(count($reports) - 1, 0), 50) * 50) as $q)
          @php
            $rowType = ($q['mq'] ?? '') === 'epic' ? 'epic' : ((! empty($q['is_main']) || ($q['mq'] ?? '') === 'main') ? 'main' : 'side');
            [$rowIcon, $rowLabel] = ['epic' => ['crown', 'Epic'], 'main' => ['flag', 'Main'], 'side' => ['compass', 'Side']][$rowType];
            $rowFailed = ($q['status'] ?? 'success') === 'failed';
            $rowReportCut = (float) ($q['rapor_cut'] ?? $q['vault_cut'] ?? 0);
            $rowOthers = implode(', ', $q['other_players'] ?? []);
            $linkedArchiveId = $archiveLinks[$q['id']] ?? null;
            $archiveUrl = $linkedArchiveId
              ? route('valiant-shade.pages-archive.show', $linkedArchiveId)
              : route('valiant-shade.pages-archive', ['quest_report_id' => $q['id']]);
          @endphp
          <tr data-id="{{ $q['id'] }}" data-type="{{ $rowType }}">
            <td class="rl-quest">
              <div class="rl-quest-inner">
                <span class="tone-icon"><i class="icon-base ti tabler-{{ $rowIcon }} icon-20px"></i></span>
                <div class="min-w-0">
                  <button type="button" class="rl-title" onclick="openReportDetail({{ $q['id'] }})">{{ $q['title'] }}</button>
                  <div class="rl-tags">
                    <span class="tone-pill tone-{{ $rowFailed ? 'danger' : 'success' }}" data-value="status"><i class="icon-base ti tabler-{{ $rowFailed ? 'x' : 'check' }}"></i>{{ $rowFailed ? __('Failed') : __('Successful') }}</span>
                    <small class="rl-sub" title="{{ $q['location'] ?? '' }}"><span data-value="type">{{ __($rowLabel) }}</span>{{ ! empty($q['location']) ? ' · '.$q['location'] : '' }}</small>
                  </div>
                </div>
              </div>
            </td>
            <td class="rl-date">
              <span>{{ $q['date'] }}</span>
              <small class="rl-sub" title="{{ $q['gm'] }}">GM {{ $q['gm'] }}</small>
            </td>
            <td class="rl-level" data-label="{{ __('Level') }}">{{ $q['level'] }}</td>
            <td class="rl-party">
              <span class="rl-reporter" title="{{ __('Reporter') }}">@if(($q['reporter'] ?? '') !== '')<button type="button" class="rl-name" data-character="{{ $q['reporter'] }}">{{ $q['reporter'] }}</button>@else—@endif</span>
              <small class="rl-sub" title="{{ $rowOthers }}">@foreach($q['other_players'] ?? [] as $rowPlayer)<button type="button" class="rl-name" data-character="{{ $rowPlayer }}">{{ $rowPlayer }}</button>@if(! $loop->last), @endif @endforeach</small>
            </td>
            <td class="rl-total" data-label="{{ __('Total XP') }}">
              <span data-value="total">{{ $formatReportXp($q['total_xp']) }}</span>
              @if((float) ($q['extra_reward'] ?? 0) > 0)
                <small class="rl-sub">+<span data-value="extra">{{ $formatReportXp($q['extra_reward']) }}</span> {{ __('extra') }}</small>
              @endif
            </td>
            <td class="rl-cuts" data-label="{{ __('Cuts') }}">
              <span>{{ $formatReportXp((float) $q['guild_cut'] + (float) $q['depo_cut'] + $rowReportCut) }}</span>
              <small class="rl-sub">{{ __('Guild') }} <span data-value="guild">{{ $formatReportXp($q['guild_cut']) }}</span> · {{ __('Report') }} <span data-value="report">{{ $formatReportXp($rowReportCut) }}</span>@if((float) $q['depo_cut'] > 0) · {{ __('Vault') }} <span data-value="vault">{{ $formatReportXp($q['depo_cut']) }}</span>@endif</small>
            </td>
            <td class="rl-avg" data-label="{{ __('Per player') }}">
              <span class="tone-pill tone-gold" data-value="average">{{ $formatReportXp($q['avg_reward']) }}</span>
              <small class="rl-sub">{{ $q['player_count'] }} {{ __('players') }}</small>
            </td>
            <td class="rl-actions">
              <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" onclick="openEditReportModal({{ $q['id'] }})" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="icon-base ti tabler-edit icon-22px"></i></button>
                <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ __('More actions') }}"><i class="icon-base ti tabler-dots-vertical icon-22px"></i></button>
                <div class="dropdown-menu dropdown-menu-end">
                  <button type="button" class="dropdown-item" onclick="openReportDetail({{ $q['id'] }})"><i class="icon-base ti tabler-file-text me-2"></i>{{ __('Report Details') }}</button>
                  <a class="dropdown-item" href="{{ $archiveUrl }}"><i class="icon-base ti tabler-books me-2"></i>{{ $linkedArchiveId ? __('View in Quest Archive') : __('Create in Quest Archive') }}</a>
                  <button type="button" class="dropdown-item" onclick="distributeReportXp({{ $q['id'] }})"><i class="icon-base ti tabler-bolt me-2"></i>{{ __('Distribute XP to Adventurers') }}</button>
                  <div class="dropdown-divider"></div>
                  <button type="button" class="dropdown-item text-danger" onclick="deleteReportItem({{ $q['id'] }})"><i class="icon-base ti tabler-trash me-2"></i>{{ __('Delete') }}</button>
                </div>
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <div id="reportsEmptyState" class="reports-empty {{ count($reports) ? 'd-none' : '' }}">
    <span class="avatar avatar-lg"><span class="avatar-initial rounded bg-label-secondary"><i class="icon-base ti tabler-file-search icon-32px"></i></span></span>
    <h5 class="mt-4 mb-1">{{ __('No quest reports found matching the criteria.') }}</h5>
    <p class="mb-4">{{ __('You can search again by clearing your filters or trying a different search term.') }}</p>
    <button type="button" class="btn btn-label-primary" id="btnEmptyResetFilters">{{ __('Reset Filters') }}</button>
  </div>

  <div class="reports-pagination" id="reportsPaginationContainer">
    <span class="text-body-secondary" id="paginationInfoText"></span>
    <nav class="reports-pages" aria-label="{{ __('Page') }}">
      <button type="button" class="btn btn-icon btn-text-secondary" id="btnPageFirst" aria-label="{{ __('Go to First Page (Page 1)') }}"><i class="icon-base ti tabler-chevrons-left"></i></button>
      <button type="button" class="btn btn-icon btn-text-secondary" id="btnPagePrev" aria-label="{{ __('Previous Page') }}"><i class="icon-base ti tabler-chevron-left"></i></button>
      <ul class="pagination mb-0" id="reportsPaginationList"></ul>
      <button type="button" class="btn btn-icon btn-text-secondary" id="btnPageNext" aria-label="{{ __('Next Page') }}"><i class="icon-base ti tabler-chevron-right"></i></button>
      <button type="button" class="btn btn-icon btn-text-secondary" id="btnPageLast" aria-label="{{ __('Last Page') }}"><i class="icon-base ti tabler-chevrons-right"></i></button>
    </nav>
  </div>
</div>
