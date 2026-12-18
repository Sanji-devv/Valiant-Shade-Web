@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('Guild Treasury') . ' - Valiant Shade')

@section('vendor-style')
@vite(['resources/valiant-shade/assets/vendor/libs/apex-charts/apex-charts.scss'], 'static/valiant-shade/build')
@endsection

@section('vendor-script')
@vite(['resources/valiant-shade/assets/vendor/libs/apex-charts/apexcharts.js'], 'static/valiant-shade/build')
@endsection

@section('page-style')
<style>
  .treasury-amount { font-variant-numeric: tabular-nums; white-space: nowrap; }
  .treasury-stat .h4 { font-variant-numeric: tabular-nums; }
  .treasury-table td, .treasury-table th { vertical-align: middle; }
  .treasury-table .col-date { width: 6.5rem; }
  .treasury-table .col-amount { width: 9rem; text-align: end; }
  .treasury-table .col-actions { width: 7rem; text-align: end; white-space: nowrap; }
  .treasury-edit-row > td { background-color: var(--bs-gray-25, rgba(0,0,0,.02)); }
  .treasury-month-nav .form-select { min-width: 13rem; }
  #treasuryTrendChart { min-height: 260px; }
  .treasury-note { white-space: pre-line; }
  .treasury-search .form-select { max-width: 13rem; }
</style>
@endsection

@section('content')
@php
  $fmt = fn ($value) => number_format((float) $value, fmod((float) $value, 1) == 0.0 ? 0 : 2, ',', '.');
  $kindMeta = [
      'quest' => ['label' => __('Quests'), 'icon' => 'tabler-sword'],
      'guild_income' => ['label' => __('Income'), 'icon' => 'tabler-trending-up'],
      'guild_expense' => ['label' => __('Expenses'), 'icon' => 'tabler-trending-down'],
      'hero_cashout' => ['label' => __('Hero cashouts'), 'icon' => 'tabler-user-dollar'],
  ];
  $monthTotals = $months->firstWhere('period', $period);
  $periodIndex = $months->search(fn ($month) => $month['period'] === $period);
  $newer = $periodIndex !== false && $periodIndex > 0 ? $months[$periodIndex - 1]['period'] : null;
  $older = $periodIndex !== false && $periodIndex < $months->count() - 1 ? $months[$periodIndex + 1]['period'] : null;
  $isOpening = $period === \App\Models\GuildTreasuryEntry::OPENING_PERIOD;
  $periodLabels = $months->pluck('label', 'period')->all();
  $activeTab = in_array(request('tab'), ['quest', 'guild_income', 'guild_expense', 'hero_cashout', 'dues', 'upkeep'], true) ? request('tab') : 'quest';
  if (! $canManage && in_array($activeTab, ['dues', 'upkeep'], true)) { $activeTab = 'quest'; }
@endphp

@if($errors->any())
  <div class="alert alert-danger" role="alert">
    @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
  </div>
@endif

{{-- Summary: the same totals as the top of the sheet --}}
<div class="row g-4 mb-6">
  @foreach([
    ['label' => __('Treasury'), 'value' => $summary['balance'], 'icon' => 'tabler-building-bank', 'color' => $summary['balance'] < 0 ? 'danger' : 'primary', 'hint' => __('Balance today')],
    ['label' => __('Quest profit'), 'value' => $summary['quest_net'], 'icon' => 'tabler-sword', 'color' => 'success', 'hint' => __('Income :in − expense :out', ['in' => $fmt($summary['quest_income']), 'out' => $fmt($summary['quest_expense'])])],
    ['label' => __('Income'), 'value' => $summary['guild_income'], 'icon' => 'tabler-trending-up', 'color' => 'info', 'hint' => __('Guild income')],
    ['label' => __('Expenses'), 'value' => $summary['expense_total'], 'icon' => 'tabler-trending-down', 'color' => 'warning', 'hint' => __('Including :amount daily upkeep', ['amount' => $fmt($summary['upkeep'])])],
    ['label' => __('Heroes'), 'value' => $summary['heroes'], 'icon' => 'tabler-user-dollar', 'color' => 'secondary', 'hint' => $summary['heroes_unpaid_count'] ? __(':count unpaid (:amount)', ['count' => $summary['heroes_unpaid_count'], 'amount' => $fmt($summary['heroes_unpaid'])]) : __('All paid')],
  ] as $stat)
    <div class="col-12 col-sm-6 col-xl">
      <div class="card h-100 treasury-stat">
        <div class="card-body">
          <div class="d-flex align-items-center justify-content-between mb-2">
            <span class="text-body-secondary">{{ $stat['label'] }}</span>
            <span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-{{ $stat['color'] }}"><i class="icon-base ti {{ $stat['icon'] }} icon-20px"></i></span></span>
          </div>
          <div class="h4 mb-1 text-{{ $stat['color'] === 'secondary' ? 'heading' : $stat['color'] }}">{{ $fmt($stat['value']) }} <small class="fs-6 text-body-secondary fw-normal">SP</small></div>
          <small class="text-body-secondary">{{ $stat['hint'] }}</small>
        </div>
      </div>
    </div>
  @endforeach
</div>

{{-- Trend --}}
@if(count($trend) > 1)
<div class="card mb-6">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h5 class="card-title mb-0">{{ __('Treasury by month') }}</h5>
      <small class="text-body-secondary">{{ __('Month-end balance and the month\'s net result, daily upkeep included.') }}</small>
    </div>
    <span class="badge bg-label-warning">{{ __(':amount SP daily upkeep', ['amount' => $fmt($summary['daily_upkeep'])]) }}</span>
  </div>
  <div class="card-body">
    <div id="treasuryTrendChart"
      data-labels='@json(array_column($trend, 'label'))'
      data-balance='@json(array_column($trend, 'balance'))'
      data-net='@json(array_column($trend, 'net'))'></div>
  </div>
</div>
@endif

{{-- Every month at once: search (like Ctrl+F over the sheet) and totals per hero --}}
<div class="card mb-6">
  <div class="card-header pb-0">
    <form method="GET" action="{{ route('valiant-shade.pages-treasury') }}" class="d-flex flex-wrap align-items-center gap-2 treasury-search" role="search">
      <input type="hidden" name="period" value="{{ $period }}">
      <div class="input-group input-group-merge flex-grow-1" style="max-width: 28rem;">
        <span class="input-group-text"><i class="icon-base ti tabler-search"></i></span>
        <input type="search" name="q" value="{{ $search }}" minlength="2" maxlength="100" class="form-control" placeholder="{{ __('Search every month: hero, quest, item, note…') }}" aria-label="{{ __('Search') }}">
      </div>
      <select name="kind" class="form-select" aria-label="{{ __('Type') }}">
        <option value="">{{ __('All types') }}</option>
        @foreach($kindMeta as $kind => $meta)
          <option value="{{ $kind }}" @selected($searchKind === $kind)>{{ $meta['label'] }}</option>
        @endforeach
      </select>
      <button type="submit" class="btn btn-primary">{{ __('Search') }}</button>
      @if($search !== '')
        <a href="{{ route('valiant-shade.pages-treasury', ['period' => $period]) }}" class="btn btn-text-secondary">{{ __('Clear') }}</a>
      @endif
    </form>
    <ul class="nav nav-tabs mt-4" role="tablist">
      <li class="nav-item" role="presentation">
        <button type="button" class="nav-link {{ $searchResult ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#pane-search" role="tab">
          <i class="icon-base ti tabler-search icon-sm me-1"></i>{{ __('Search results') }}
          @if($searchResult)<span class="badge bg-label-secondary ms-2">{{ $searchResult['total'] }}</span>@endif
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button type="button" class="nav-link {{ $searchResult ? '' : 'active' }}" data-bs-toggle="tab" data-bs-target="#pane-heroes" role="tab">
          <i class="icon-base ti tabler-users icon-sm me-1"></i>{{ __('Totals per hero') }}
          <span class="badge bg-label-secondary ms-2">{{ $heroTotals->count() }}</span>
        </button>
      </li>
    </ul>
  </div>
  <div class="tab-content p-0">
    <div class="tab-pane fade {{ $searchResult ? 'show active' : '' }}" id="pane-search" role="tabpanel">
      @if(! $searchResult)
        <div class="card-body text-body-secondary">{{ $search !== '' ? __('Type at least 2 letters.') : __('Search finds a word in every month\'s descriptions and notes, and adds up what it finds.') }}</div>
      @else
        <div class="card-body pb-2 d-flex flex-wrap gap-2">
          @foreach($kindMeta as $kind => $meta)
            @isset($searchResult['sums'][$kind])
              <span class="badge bg-label-primary fs-6 fw-normal">{{ $meta['label'] }}: <span class="treasury-amount fw-medium">{{ $fmt($searchResult['sums'][$kind]) }} SP</span></span>
            @endisset
          @endforeach
          @if($searchResult['total'] > $searchResult['entries']->count())
            <span class="text-body-secondary small align-self-center">{{ __('Showing the latest :shown of :total; the totals count all of them.', ['shown' => $searchResult['entries']->count(), 'total' => $searchResult['total']]) }}</span>
          @endif
        </div>
        <div class="table-responsive">
          <table class="table table-hover treasury-table mb-0">
            <thead><tr><th>{{ __('Month') }}</th><th class="col-date">{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Description') }}</th><th class="col-amount">{{ __('Amount') }}</th></tr></thead>
            <tbody>
              @forelse($searchResult['entries'] as $entry)
                <tr>
                  <td class="text-nowrap"><a href="{{ route('valiant-shade.pages-treasury', ['period' => $entry->period, 'tab' => $entry->kind]) }}">{{ $periodLabels[$entry->period] ?? $entry->period }}</a></td>
                  <td class="col-date text-nowrap">{{ $entry->entry_date?->format('d.m.Y') ?? '–' }}</td>
                  <td class="text-nowrap"><i class="icon-base ti {{ $kindMeta[$entry->kind]['icon'] }} icon-sm me-1"></i>{{ $kindMeta[$entry->kind]['label'] }}</td>
                  <td>
                    {{ $entry->description ?? __('(no name)') }}
                    @if($entry->kind === 'hero_cashout' && ! $entry->is_paid)<span class="badge bg-label-warning ms-1">{{ __('Not paid yet') }}</span>@endif
                    @if($entry->notes)<div class="small text-body-secondary treasury-note">{{ $entry->notes }}</div>@endif
                  </td>
                  <td class="col-amount treasury-amount">
                    @if($entry->kind === 'quest')
                      {{ $fmt($entry->amount_sp - $entry->expense_sp) }}
                    @else
                      {{ $entry->kind === 'guild_income' ? '' : '−' }}{{ $fmt($entry->amount_sp) }}
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-body-secondary py-6">{{ __('Nothing found.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      @endif
    </div>
    <div class="tab-pane fade {{ $searchResult ? '' : 'show active' }}" id="pane-heroes" role="tabpanel">
      <div class="card-body pb-2">
        <input type="search" class="form-control form-control-sm" id="heroFilter" placeholder="{{ __('Filter heroes') }}" style="max-width: 18rem;" aria-label="{{ __('Filter heroes') }}">
      </div>
      <div class="table-responsive" style="max-height: 28rem;">
        <table class="table table-hover table-sm treasury-table mb-0" id="heroTable">
          <thead class="sticky-top bg-body"><tr><th>{{ __('Hero') }}</th><th class="text-end">{{ __('Cashouts') }}</th><th class="col-amount">{{ __('Total') }}</th><th class="col-amount">{{ __('Unpaid') }}</th><th class="text-end">{{ __('Last') }}</th></tr></thead>
          <tbody>
            @forelse($heroTotals as $hero)
              <tr>
                <td><a href="{{ route('valiant-shade.pages-treasury', ['period' => $period, 'q' => $hero['name'], 'kind' => 'hero_cashout']) }}">{{ $hero['name'] }}</a></td>
                <td class="text-end">{{ $hero['count'] }}</td>
                <td class="col-amount treasury-amount">{{ $fmt($hero['total']) }}</td>
                <td class="col-amount treasury-amount {{ $hero['unpaid'] > 0 ? 'text-warning' : 'text-body-secondary' }}">{{ $hero['unpaid'] > 0 ? $fmt($hero['unpaid']) : '–' }}</td>
                <td class="text-end text-nowrap text-body-secondary">{{ $periodLabels[$hero['last_period']] ?? $hero['last_period'] }}</td>
              </tr>
            @empty
              <tr><td colspan="5" class="text-center text-body-secondary py-6">{{ __('No hero cashouts yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="card-body pt-3 small text-body-secondary">{{ __('A hero is the linked character, otherwise the name written before "cashout". Lines written differently show up as separate heroes.') }}</div>
    </div>
  </div>
</div>

{{-- Month --}}
<div class="card">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h5 class="card-title mb-0">{{ $periodLabel }}</h5>
      @if($monthTotals)
        <small class="text-body-secondary">
          {{ __('Net this month: :amount SP', ['amount' => $fmt($monthTotals['net'])]) }}
          · {{ __(':count entries', ['count' => $monthTotals['count']]) }}
        </small>
      @elseif($isOpening)
        <small class="text-body-secondary">{{ __('Balances carried over from before the book started.') }}</small>
      @endif
    </div>
    <form method="GET" action="{{ route('valiant-shade.pages-treasury') }}" class="d-flex align-items-center gap-2 treasury-month-nav">
      <a class="btn btn-icon btn-text-secondary {{ $older ? '' : 'disabled' }}" href="{{ $older ? route('valiant-shade.pages-treasury', ['period' => $older]) : '#' }}" aria-label="{{ __('Previous month') }}"><i class="icon-base ti tabler-chevron-left"></i></a>
      <select name="period" class="form-select" onchange="this.form.submit()" aria-label="{{ __('Month') }}">
        @foreach($months as $month)
          <option value="{{ $month['period'] }}" @selected($month['period'] === $period)>{{ $month['label'] }} ({{ $month['count'] }})</option>
        @endforeach
        @if($hasOpening)
          <option value="{{ \App\Models\GuildTreasuryEntry::OPENING_PERIOD }}" @selected($isOpening)>{{ __('Carried over') }}</option>
        @endif
      </select>
      <a class="btn btn-icon btn-text-secondary {{ $newer ? '' : 'disabled' }}" href="{{ $newer ? route('valiant-shade.pages-treasury', ['period' => $newer]) : '#' }}" aria-label="{{ __('Next month') }}"><i class="icon-base ti tabler-chevron-right"></i></a>
    </form>
  </div>

  <div class="card-body pb-0">
    <ul class="nav nav-tabs flex-wrap" role="tablist">
      @foreach($kindMeta as $kind => $meta)
        @php
          $count = $entries[$kind]->count();
          $total = $kind === 'quest' ? $entries[$kind]->sum(fn ($e) => $e->amount_sp - $e->expense_sp) : $entries[$kind]->sum('amount_sp');
        @endphp
        <li class="nav-item" role="presentation">
          <button type="button" class="nav-link {{ $activeTab === $kind ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $kind }}" role="tab">
            <i class="icon-base ti {{ $meta['icon'] }} icon-sm me-1"></i>{{ $meta['label'] }}
            <span class="badge bg-label-secondary ms-2">{{ $count }}</span>
            @if($count)<span class="ms-2 small text-body-secondary treasury-amount">{{ $fmt($total) }}</span>@endif
          </button>
        </li>
      @endforeach
      @if($canManage)
        <li class="nav-item" role="presentation">
          <button type="button" class="nav-link {{ $activeTab === 'dues' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#pane-dues" role="tab">
            <i class="icon-base ti tabler-user-question icon-sm me-1"></i>{{ __('Unregistered') }}
            <span class="badge bg-label-secondary ms-2">{{ $dues->whereNull('paid_at')->count() }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button type="button" class="nav-link {{ $activeTab === 'upkeep' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#pane-upkeep" role="tab">
            <i class="icon-base ti tabler-calendar-dollar icon-sm me-1"></i>{{ __('Daily upkeep') }}
          </button>
        </li>
      @endif
    </ul>
  </div>

  <div class="tab-content p-0">
    @foreach($kindMeta as $kind => $meta)
      @php $isQuest = $kind === 'quest'; $isCashout = $kind === 'hero_cashout'; @endphp
      <div class="tab-pane fade {{ $activeTab === $kind ? 'show active' : '' }}" id="pane-{{ $kind }}" role="tabpanel">
        <div class="table-responsive">
          <table class="table table-hover treasury-table mb-0">
            <thead>
              <tr>
                <th class="col-date">{{ __('Date') }}</th>
                <th>{{ $isQuest ? __('Quest') : ($isCashout ? __('Hero / item') : __('Description')) }}</th>
                @if($isQuest)
                  <th class="col-amount">{{ __('Income') }}</th>
                  <th class="col-amount">{{ __('Expense') }}</th>
                @else
                  <th class="col-amount">{{ __('Amount') }}</th>
                @endif
                @if($isCashout)<th class="text-center">{{ __('Paid') }}</th>@endif
                @if($canManage)<th class="col-actions"></th>@endif
              </tr>
            </thead>
            <tbody>
              @if($canManage)
                {{-- New entry --}}
                <tr class="treasury-edit-row">
                  <td colspan="{{ 2 + ($isQuest ? 2 : 1) + ($isCashout ? 1 : 0) + 1 }}">
                    <form method="POST" action="{{ route('valiant-shade.pages-treasury.store') }}" class="row g-2 align-items-center">
                      @csrf
                      <input type="hidden" name="kind" value="{{ $kind }}">
                      <input type="hidden" name="period" value="{{ $period }}">
                      @unless($isOpening)
                        <div class="col-6 col-md-2"><input type="date" name="entry_date" class="form-control form-control-sm" aria-label="{{ __('Date') }}"
                          min="{{ $period }}-01" max="{{ \Illuminate\Support\Carbon::parse($period.'-01')->endOfMonth()->toDateString() }}"></div>
                      @endunless
                      <div class="col-12 col-md"><input type="text" name="description" maxlength="500" class="form-control form-control-sm" placeholder="{{ $isQuest ? __('Quest') : ($isCashout ? __('e.g. Sirius Cashout') : __('Description')) }}" @if(!$isQuest) required @endif></div>
                      <div class="col-6 col-md-2"><input type="number" name="amount_sp" step="0.01" min="0" class="form-control form-control-sm text-end" placeholder="{{ $isQuest ? __('Income') : __('Amount') }}" @unless($isQuest) required @endunless></div>
                      @if($isQuest)
                        <div class="col-6 col-md-2"><input type="number" name="expense_sp" step="0.01" min="0" class="form-control form-control-sm text-end" placeholder="{{ __('Expense') }}"></div>
                      @endif
                      @if($isCashout)
                        <div class="col-auto form-check ms-2"><input type="checkbox" name="is_paid" value="1" class="form-check-input" id="newPaid-{{ $kind }}"><label class="form-check-label" for="newPaid-{{ $kind }}">{{ __('Paid') }}</label></div>
                      @endif
                      <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary"><i class="icon-base ti tabler-plus icon-sm me-1"></i>{{ __('Add') }}</button></div>
                      <div class="col-12"><textarea name="notes" rows="1" maxlength="5000" class="form-control form-control-sm" placeholder="{{ __('Note (optional): items, who was in the party, how the amount was worked out…') }}" aria-label="{{ __('Note') }}"></textarea></div>
                    </form>
                  </td>
                </tr>
              @endif

              @forelse($entries[$kind] as $entry)
                <tr>
                  <td class="col-date text-nowrap">{{ $entry->entry_date?->format('d.m.Y') ?? '–' }}</td>
                  <td>
                    {{ $entry->description ?? __('(no name)') }}
                    @if($entry->quest)
                      <a href="{{ route('valiant-shade.pages-quest-reports') }}" class="badge bg-label-success ms-1" title="{{ __('Linked to quest') }}"><i class="icon-base ti tabler-link icon-xs"></i></a>
                    @endif
                    @if($entry->character)
                      <span class="badge bg-label-info ms-1" title="{{ __('Linked to character') }}">{{ $entry->character->name }}</span>
                    @endif
                    @if($entry->notes)
                      <div class="small text-body-secondary treasury-note"><i class="icon-base ti tabler-note icon-xs me-1"></i>{{ $entry->notes }}</div>
                    @endif
                  </td>
                  @if($isQuest)
                    <td class="col-amount treasury-amount text-success">{{ $entry->amount_sp > 0 ? $fmt($entry->amount_sp) : '' }}</td>
                    <td class="col-amount treasury-amount text-danger">{{ $entry->expense_sp > 0 ? $fmt($entry->expense_sp) : '' }}</td>
                  @else
                    <td class="col-amount treasury-amount">{{ $fmt($entry->amount_sp) }}</td>
                  @endif
                  @if($isCashout)
                    <td class="text-center">
                      @if($canManage)
                        <form method="POST" action="{{ route('valiant-shade.pages-treasury.paid', $entry) }}" class="d-inline">
                          @csrf
                          <button type="submit" class="btn btn-sm btn-icon {{ $entry->is_paid ? 'btn-label-success' : 'btn-label-secondary' }}" title="{{ $entry->is_paid ? __('Paid') : __('Not paid yet') }}">
                            <i class="icon-base ti {{ $entry->is_paid ? 'tabler-check' : 'tabler-clock' }}"></i>
                          </button>
                        </form>
                      @else
                        <span class="badge {{ $entry->is_paid ? 'bg-label-success' : 'bg-label-warning' }}">{{ $entry->is_paid ? __('Paid') : __('Not paid yet') }}</span>
                      @endif
                    </td>
                  @endif
                  @if($canManage)
                    <td class="col-actions">
                      <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-bs-toggle="collapse" data-bs-target="#edit-{{ $entry->id }}" aria-label="{{ __('Edit') }}"><i class="icon-base ti tabler-pencil"></i></button>
                      <form method="POST" action="{{ route('valiant-shade.pages-treasury.destroy', $entry) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this entry?')))">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-icon btn-text-danger" aria-label="{{ __('Delete') }}"><i class="icon-base ti tabler-trash"></i></button>
                      </form>
                    </td>
                  @endif
                </tr>
                @if($canManage)
                  <tr class="collapse treasury-edit-row" id="edit-{{ $entry->id }}">
                    <td colspan="{{ 2 + ($isQuest ? 2 : 1) + ($isCashout ? 1 : 0) + 1 }}">
                      <form method="POST" action="{{ route('valiant-shade.pages-treasury.update', $entry) }}" class="row g-2 align-items-center">
                        @csrf @method('PUT')
                        <input type="hidden" name="period" value="{{ $entry->period }}">
                        @unless($entry->isOpeningBalance())
                          <div class="col-6 col-md-2"><input type="date" name="entry_date" value="{{ $entry->entry_date?->toDateString() }}" class="form-control form-control-sm" aria-label="{{ __('Date') }}"></div>
                        @endunless
                        <div class="col-12 col-md"><input type="text" name="description" value="{{ $entry->description }}" maxlength="500" class="form-control form-control-sm" aria-label="{{ __('Description') }}"></div>
                        <div class="col-6 col-md-2"><input type="number" name="amount_sp" value="{{ (float) $entry->amount_sp }}" step="0.01" min="0" class="form-control form-control-sm text-end" @unless($isQuest) required @endunless aria-label="{{ $isQuest ? __('Income') : __('Amount') }}"></div>
                        @if($isQuest)
                          <div class="col-6 col-md-2"><input type="number" name="expense_sp" value="{{ (float) $entry->expense_sp }}" step="0.01" min="0" class="form-control form-control-sm text-end" aria-label="{{ __('Expense') }}"></div>
                        @endif
                        @if($isCashout)
                          <div class="col-auto form-check ms-2"><input type="checkbox" name="is_paid" value="1" class="form-check-input" id="paid-{{ $entry->id }}" @checked($entry->is_paid)><label class="form-check-label" for="paid-{{ $entry->id }}">{{ __('Paid') }}</label></div>
                        @endif
                        <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">{{ __('Save') }}</button></div>
                        <div class="col-12"><textarea name="notes" rows="2" maxlength="5000" class="form-control form-control-sm" placeholder="{{ __('Note') }}" aria-label="{{ __('Note') }}">{{ $entry->notes }}</textarea></div>
                      </form>
                    </td>
                  </tr>
                @endif
              @empty
                <tr><td colspan="{{ 2 + ($isQuest ? 2 : 1) + ($isCashout ? 1 : 0) + ($canManage ? 1 : 0) }}" class="text-center text-body-secondary py-6">{{ __('Nothing recorded for this month.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endforeach

    @if($canManage)
      {{-- "Kayıtsız": payments owed to players without an account --}}
      <div class="tab-pane fade {{ $activeTab === 'dues' ? 'show active' : '' }}" id="pane-dues" role="tabpanel">
        <div class="px-6 pt-4 text-body-secondary small">{{ __('Payments owed to players who are not registered on the site. Only admins and bailiffs see this list.') }}</div>
        <div class="table-responsive">
          <table class="table table-hover treasury-table mb-0">
            <thead>
              <tr>
                <th>{{ __('Character') }}</th>
                <th>{{ __('Player') }}</th>
                <th class="col-amount">{{ __('Amount') }}</th>
                <th class="text-center">{{ __('Paid') }}</th>
                <th class="col-actions"></th>
              </tr>
            </thead>
            <tbody>
              <tr class="treasury-edit-row">
                <td colspan="5">
                  <form method="POST" action="{{ route('valiant-shade.pages-treasury.dues.store') }}" class="row g-2 align-items-center">
                    @csrf
                    <input type="hidden" name="period" value="{{ $period }}">
                    <div class="col-12 col-md"><input type="text" name="character_name" class="form-control form-control-sm" placeholder="{{ __('Character') }}" required maxlength="255"></div>
                    <div class="col-12 col-md"><input type="text" name="player_name" class="form-control form-control-sm" placeholder="{{ __('Player') }}" maxlength="255"></div>
                    <div class="col-6 col-md-2"><input type="number" name="amount_sp" step="0.01" min="0" class="form-control form-control-sm text-end" placeholder="SP" required></div>
                    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary"><i class="icon-base ti tabler-plus icon-sm me-1"></i>{{ __('Add') }}</button></div>
                  </form>
                </td>
              </tr>
              @forelse($dues as $due)
                <tr class="{{ $due->paid_at ? 'text-body-secondary' : '' }}">
                  <td>{{ $due->character_name }}</td>
                  <td>{{ $due->player_name }}</td>
                  <td class="col-amount treasury-amount">{{ $fmt($due->amount_sp) }}</td>
                  <td class="text-center">
                    <form method="POST" action="{{ route('valiant-shade.pages-treasury.dues.paid', $due) }}" class="d-inline">
                      @csrf
                      <input type="hidden" name="period" value="{{ $period }}">
                      <button type="submit" class="btn btn-sm btn-icon {{ $due->paid_at ? 'btn-label-success' : 'btn-label-secondary' }}" title="{{ $due->paid_at ? __('Paid on :date', ['date' => $due->paid_at->format('d.m.Y')]) : __('Not paid yet') }}">
                        <i class="icon-base ti {{ $due->paid_at ? 'tabler-check' : 'tabler-clock' }}"></i>
                      </button>
                    </form>
                  </td>
                  <td class="col-actions">
                    <form method="POST" action="{{ route('valiant-shade.pages-treasury.dues.destroy', $due) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this entry?')))">
                      @csrf @method('DELETE')
                      <input type="hidden" name="period" value="{{ $period }}">
                      <button type="submit" class="btn btn-sm btn-icon btn-text-danger" aria-label="{{ __('Delete') }}"><i class="icon-base ti tabler-trash"></i></button>
                    </form>
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-center text-body-secondary py-6">{{ __('No payments are owed.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- Daily upkeep: (Σ count × rate) × multiplier, charged every day --}}
      <div class="tab-pane fade {{ $activeTab === 'upkeep' ? 'show active' : '' }}" id="pane-upkeep" role="tabpanel">
        <div class="card-body">
          <p class="text-body-secondary small mb-4">
            {{ __('Every day the treasury pays (count × rate) for each line, times the multiplier. When you save new values, the days already charged keep the old amount.') }}
            @if($upkeep)
              {{ __('Current values apply since :date.', ['date' => $upkeep->starts_on->format('d.m.Y')]) }}
            @endif
          </p>
          @php
            $lines = collect($upkeep?->lines ?? [])->pad(max(count($upkeep?->lines ?? []) + 2, 6), ['label' => '', 'count' => '', 'rate' => '', 'ranks' => []]);
            $staleLines = collect($upkeep?->lines ?? [])->filter(fn ($line) => ! empty($line['ranks']) && (float) ($rankCounts[implode(',', $line['ranks'])] ?? $line['count']) !== (float) $line['count']);
          @endphp
          <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-3" role="note">
            <div>
              {{ __('Lines tied to a rank are counted from the Player XP Tracker every night, like the sheet\'s COUNTIF. Other lines keep the number you type.') }}
              @if($staleLines->isNotEmpty())
                <div class="fw-medium mt-1">{{ __('The tracker has changed since: :lines.', ['lines' => $staleLines->map(fn ($line) => $line['label'].' '.$fmt($line['count']).' → '.$rankCounts[implode(',', $line['ranks'])])->implode(', ')]) }}</div>
              @endif
            </div>
            <form method="POST" action="{{ route('valiant-shade.pages-treasury.upkeep.sync') }}">
              @csrf
              <input type="hidden" name="period" value="{{ $period }}">
              <button type="submit" class="btn btn-sm btn-info"><i class="icon-base ti tabler-refresh icon-sm me-1"></i>{{ __('Recount now') }}</button>
            </form>
          </div>
          <form method="POST" action="{{ route('valiant-shade.pages-treasury.upkeep') }}" id="upkeepForm">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <div class="table-responsive">
              <table class="table table-sm treasury-table mb-4" style="max-width: 56rem;">
                <thead><tr><th>{{ __('Line') }}</th><th>{{ __('Counted from') }}</th><th class="col-amount">{{ __('Count') }}</th><th class="col-amount">{{ __('Rate') }}</th><th class="col-amount">{{ __('Total') }}</th></tr></thead>
                <tbody>
                  @foreach($lines as $i => $line)
                    <tr>
                      <td><input type="text" name="lines[{{ $i }}][label]" value="{{ $line['label'] }}" class="form-control form-control-sm" maxlength="100"></td>
                      @php $source = implode(',', $line['ranks'] ?? []); @endphp
                      <td>
                        <select name="lines[{{ $i }}][source]" class="form-select form-select-sm" data-upkeep="source" aria-label="{{ __('Counted from') }}">
                          <option value="">{{ __('Typed number') }}</option>
                          @foreach($rankCounts as $key => $count)
                            <option value="{{ $key }}" data-count="{{ $count }}" @selected($source === $key)>{{ __('Rank: :rank', ['rank' => str_replace(',', ' + ', $key)]) }} ({{ $count }})</option>
                          @endforeach
                        </select>
                      </td>
                      <td><input type="number" name="lines[{{ $i }}][count]" value="{{ $line['count'] }}" step="0.01" min="0" class="form-control form-control-sm text-end" data-upkeep="count" @if($source !== '') readonly @endif></td>
                      <td><input type="number" name="lines[{{ $i }}][rate]" value="{{ $line['rate'] }}" step="0.01" min="0" class="form-control form-control-sm text-end" data-upkeep="rate"></td>
                      <td class="col-amount treasury-amount" data-upkeep="total"></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            <div class="d-flex flex-wrap align-items-end gap-4">
              <div>
                <label class="form-label" for="upkeepMultiplier">{{ __('Multiplier') }}</label>
                <input type="number" name="multiplier" id="upkeepMultiplier" value="{{ $upkeep?->multiplier ?? 0.8 }}" step="0.001" min="0" class="form-control form-control-sm" style="width: 7rem;" required>
              </div>
              <div>
                <div class="form-label">{{ __('Daily upkeep') }}</div>
                <div class="h5 mb-0 treasury-amount"><span id="upkeepDaily">{{ $fmt($upkeep?->daily_sp ?? 0) }}</span> SP</div>
              </div>
              <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
          </form>
        </div>
      </div>
    @endif
  </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const format = value => new Intl.NumberFormat('tr-TR', { maximumFractionDigits: 2 }).format(value);

  // Trend chart
  const chartEl = document.getElementById('treasuryTrendChart');
  if (chartEl && typeof ApexCharts !== 'undefined') {
    const labels = JSON.parse(chartEl.dataset.labels || '[]');
    const balance = JSON.parse(chartEl.dataset.balance || '[]');
    const net = JSON.parse(chartEl.dataset.net || '[]');
    const colors = window.config?.colors || {};
    new ApexCharts(chartEl, {
      chart: { height: 280, type: 'line', toolbar: { show: false }, parentHeightOffset: 0, fontFamily: 'inherit' },
      series: [
        { name: @js(__('Month-end balance')), type: 'area', data: balance },
        { name: @js(__('Net for the month')), type: 'column', data: net }
      ],
      labels,
      colors: [colors.primary || '#7367f0', colors.info || '#00bad1'],
      stroke: { width: [2, 0], curve: 'smooth' },
      fill: { opacity: [0.2, 0.7] },
      plotOptions: { bar: { columnWidth: '45%', borderRadius: 3 } },
      dataLabels: { enabled: false },
      legend: { position: 'top', horizontalAlign: 'left', labels: { colors: colors.textMuted } },
      grid: { borderColor: colors.borderColor, strokeDashArray: 6 },
      xaxis: { labels: { rotate: -45, style: { colors: colors.textMuted } }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { labels: { formatter: format, style: { colors: colors.textMuted } } },
      tooltip: { shared: true, y: { formatter: value => format(value) + ' SP' } }
    }).render();
  }

  // Daily upkeep preview
  const upkeepForm = document.getElementById('upkeepForm');
  if (upkeepForm) {
    const recalc = () => {
      let sum = 0;
      upkeepForm.querySelectorAll('tbody tr').forEach(row => {
        const count = parseFloat(row.querySelector('[data-upkeep="count"]').value) || 0;
        const rate = parseFloat(row.querySelector('[data-upkeep="rate"]').value) || 0;
        row.querySelector('[data-upkeep="total"]').textContent = count * rate ? format(count * rate) : '';
        sum += count * rate;
      });
      const multiplier = parseFloat(document.getElementById('upkeepMultiplier').value) || 0;
      document.getElementById('upkeepDaily').textContent = format(Math.round(sum * multiplier * 100) / 100);
    };
    upkeepForm.addEventListener('input', recalc);
    upkeepForm.querySelectorAll('[data-upkeep="source"]').forEach(select => {
      select.addEventListener('change', () => {
        const count = select.closest('tr').querySelector('[data-upkeep="count"]');
        const option = select.selectedOptions[0];
        count.readOnly = select.value !== '';
        if (select.value !== '') count.value = option.dataset.count;
        recalc();
      });
    });
    recalc();
  }

  // Hero totals filter (Turkish-aware, like the spellbook search)
  const heroFilter = document.getElementById('heroFilter');
  if (heroFilter) {
    const fold = text => text.toLocaleLowerCase('tr-TR').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i');
    heroFilter.addEventListener('input', () => {
      const term = fold(heroFilter.value.trim());
      document.querySelectorAll('#heroTable tbody tr').forEach(row => {
        row.hidden = term !== '' && ! fold(row.cells[0].textContent).includes(term);
      });
    });
  }
});
</script>
@endsection
