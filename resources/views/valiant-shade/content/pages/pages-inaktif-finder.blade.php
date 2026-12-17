@extends('valiant-shade.layouts/layoutMaster')

@section('title', 'InaktifFinder - Valiant Shade')

@section('page-style')
<style>
  .finder-count { background-color: var(--bs-primary); color: #fff; }
  .active > .finder-count { background-color: #fff; color: var(--bs-primary); }
  .finder-search { max-width: 18rem; }
  .finder-characters { min-width: 18rem; }
  .finder-character {
    display: inline-block;
    margin: 0.125rem 0.25rem 0.125rem 0;
    padding: 0.125rem 0.5rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
  }
  .finder-character strong { color: var(--bs-heading-color); }
  .finder-warning { background-color: var(--bs-warning); color: #341a00; }
</style>
@endsection

@section('content')
@php
  $dueCount = $characters->where('due', true)->count();
  $rankColors = ['Üye' => 'primary', 'Kıdemli' => 'warning', 'Uzman' => 'success'];
  $formatDate = fn (?string $date) => $date ? \Carbon\Carbon::parse($date)->format('d.m.Y') : null;
@endphp

@if(session('success'))
  <div class="alert alert-success" role="status">{{ session('success') }}</div>
@endif
@if(session('error'))
  <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
@endif
@if(session('failed'))
  <div class="alert alert-warning" role="alert">
    {{ __('These characters have conflicting records and need manual review:') }} {{ implode(', ', session('failed')) }}
  </div>
@endif
@unless($archive_is_current)
  <div class="alert alert-warning" role="alert">
    {{ __('No quest report from the last :days days was found. Ranks will not be changed until new reports are added.', ['days' => $threshold]) }}
  </div>
@endunless

<ul class="nav nav-pills flex-wrap gap-2 mb-6" role="tablist">
  <li class="nav-item" role="presentation">
    <button type="button" class="nav-link active" id="tabInactive" data-bs-toggle="pill" data-bs-target="#paneInactive" role="tab" aria-controls="paneInactive" aria-selected="true">
      <i class="icon-base ti tabler-user-off icon-sm me-1"></i>{{ __('Inactivity') }}
      <span class="badge {{ $dueCount ? 'bg-danger' : 'bg-secondary' }} ms-2">{{ $dueCount }}</span>
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button type="button" class="nav-link" id="tabGames" data-bs-toggle="pill" data-bs-target="#paneGames" role="tab" aria-controls="paneGames" aria-selected="false">
      <i class="icon-base ti tabler-dice-5 icon-sm me-1"></i>{{ __('Game counter') }}
      <span class="badge finder-count ms-2">{{ $players->count() }}</span>
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button type="button" class="nav-link" id="tabHistory" data-bs-toggle="pill" data-bs-target="#paneHistory" role="tab" aria-controls="paneHistory" aria-selected="false">
      <i class="icon-base ti tabler-history icon-sm me-1"></i>{{ __('Moved automatically') }}
    </button>
  </li>
</ul>

<div class="tab-content p-0 bg-transparent shadow-none border-0">
<div class="tab-pane fade show active" id="paneInactive" role="tabpanel" aria-labelledby="tabInactive">
<div class="card">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-4">
    <div>
      <h4 class="mb-1">InaktifFinder</h4>
      <p class="mb-0 text-body-secondary">
        {{ __('Üye, Kıdemli and Uzman characters that have not played for more than :days days are moved to Inaktif every night at 04:00.', ['days' => $threshold]) }}
      </p>
      @if($latest_report)
        <small class="text-body-secondary">{{ __('Latest quest report:') }} {{ $formatDate($latest_report) }}</small>
      @endif
    </div>
    <form method="POST" action="{{ route('valiant-shade.pages-inaktif-finder.run') }}"
          onsubmit="return confirm(@js(__(':count characters will be moved to Inaktif. Continue?', ['count' => $dueCount])))">
      @csrf
      <button type="submit" class="btn btn-danger" @disabled($dueCount === 0 || ! $archive_is_current)>
        <i class="icon-base ti tabler-user-off icon-sm me-1"></i>{{ __('Move to Inaktif now') }} ({{ $dueCount }})
      </button>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th scope="col">{{ __('Character') }}</th>
          <th scope="col">{{ __('Rank') }}</th>
          <th scope="col">{{ __('Last game') }}</th>
          <th scope="col" class="text-end">{{ __('Days without a game') }}</th>
          <th scope="col">{{ __('Status') }}</th>
        </tr>
      </thead>
      <tbody class="table-border-bottom-0">
        @forelse($characters as $row)
          <tr>
            <td>
              <div class="text-heading fw-medium">{{ $row['character_name'] }}</div>
              <small class="text-body-secondary">{{ $row['player_name'] ?: __('Unknown / Unclaimed') }}</small>
            </td>
            <td><span class="badge bg-label-{{ $rankColors[$row['rank']] }}">{{ __($row['rank']) }}</span></td>
            <td class="text-nowrap">
              @if($row['last_played'])
                {{ $formatDate($row['last_played']) }}
              @else
                <span class="text-body-secondary" title="{{ __('Days are counted from the day the record was created.') }}">{{ __('No game on record') }}</span>
              @endif
            </td>
            <td class="text-end">{{ $row['days'] }}</td>
            <td class="text-nowrap">
              @if($row['due'])
                <span class="badge bg-danger">{{ __('Will be moved') }}</span>
              @elseif($row['remaining'] <= 14)
                <span class="badge finder-warning">{{ __(':days days left', ['days' => $row['remaining']]) }}</span>
              @else
                <span class="badge bg-label-success">{{ __('Active') }}</span>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="text-center text-body-secondary py-6">{{ __('No records found.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>

</div>

<div class="tab-pane fade" id="paneGames" role="tabpanel" aria-labelledby="tabGames">
<div class="card">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-4">
    <div>
      <h5 class="mb-1">{{ __('Game counter') }}</h5>
      <p class="mb-0 text-body-secondary">{{ __('Games from the quest reports, as a player or as GM, with every character of the player.') }}</p>
      @if($unknown_games)
        <small class="text-body-secondary">{{ __(':count games belong to characters without a known player and are not listed.', ['count' => $unknown_games]) }}</small>
      @endif
    </div>
    <input type="search" class="form-control finder-search" id="gameSearch" placeholder="{{ __('Search character or player...') }}" aria-label="{{ __('Search character or player...') }}">
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th scope="col">#</th>
          <th scope="col">{{ __('Player') }}</th>
          <th scope="col" class="text-end">{{ __('Games played') }}</th>
          <th scope="col">{{ __('Last Main character played') }}</th>
          <th scope="col">{{ __('Characters') }}</th>
        </tr>
      </thead>
      <tbody class="table-border-bottom-0" id="gameRows">
        @foreach($players as $player)
          <tr data-search="{{ mb_strtolower($player['name'].' '.$player['characters']->pluck('name')->implode(' ')) }}" @if($loop->index >= 50) hidden @endif>
            <td class="text-body-secondary">{{ $loop->iteration }}</td>
            <td class="text-heading fw-medium">{{ $player['name'] }}</td>
            <td class="text-end text-nowrap">
              <span class="badge bg-primary fs-6">{{ $player['games'] }}</span>
              @if($player['gm_games'])
                <small class="d-block text-body-secondary mt-1">{{ __(':count as GM', ['count' => $player['gm_games']]) }}</small>
              @endif
            </td>
            <td>
              @if($player['last'])
                <div class="text-heading fw-medium">
                  {{ $player['last']['name'] }}
                  @if($player['last']['last_as_gm'])<span class="badge bg-label-info ms-1">GM</span>@endif
                </div>
                <small class="text-body-secondary">{{ $formatDate($player['last']['last_played']) }}</small>
              @else
                -
              @endif
            </td>
            <td class="finder-characters">
              @foreach($player['characters']->take(3) as $character)
                <span class="finder-character">{{ $character['name'] }}@if($character['is_clerk']) <small class="text-body-secondary">({{ __('Clerk') }})</small>@endif <strong>{{ $character['games'] }}</strong></span>
              @endforeach
              @if($player['characters']->count() > 3)
                <details>
                  <summary>{{ __(':count more characters', ['count' => $player['characters']->count() - 3]) }}</summary>
                  @foreach($player['characters']->slice(3) as $character)
                    <span class="finder-character">{{ $character['name'] }}@if($character['is_clerk']) <small class="text-body-secondary">({{ __('Clerk') }})</small>@endif <strong>{{ $character['games'] }}</strong></span>
                  @endforeach
                </details>
              @endif
            </td>
          </tr>
        @endforeach
        <tr id="gameEmpty" @if($players->isNotEmpty()) hidden @endif>
          <td colspan="5" class="text-center text-body-secondary py-6">{{ __('No records found.') }}</td>
        </tr>
      </tbody>
    </table>
  </div>
  @if($players->count() > 50)
    <div class="card-footer border-top text-center py-3">
      <button type="button" class="btn btn-sm btn-outline-primary" id="gameMore">{{ __('Show More') }}</button>
    </div>
  @endif
</div>
</div>

<div class="tab-pane fade" id="paneHistory" role="tabpanel" aria-labelledby="tabHistory">
<div class="card">
  <div class="card-header">
    <h5 class="mb-1">{{ __('Moved automatically') }}</h5>
    <p class="mb-0 text-body-secondary">{{ __('When a player returns, set the status to Active and restore the previous rank in the XP Tracker.') }}</p>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th scope="col">{{ __('Date') }}</th>
          <th scope="col">{{ __('Character') }}</th>
          <th scope="col">{{ __('Previous rank') }}</th>
          <th scope="col">{{ __('Last game') }}</th>
        </tr>
      </thead>
      <tbody class="table-border-bottom-0">
        @forelse($history as $entry)
          <tr>
            <td class="text-nowrap">{{ $entry->created_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
            <td class="text-heading fw-medium">{{ $entry->properties['character_name'] ?? '-' }}</td>
            <td>{{ __($entry->properties['from_rank'] ?? '-') }}</td>
            <td class="text-nowrap">{{ $formatDate($entry->properties['last_played'] ?? null) ?? __('No game on record') }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="text-center text-body-secondary py-6">{{ __('No character has been moved yet.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
</div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const pageSize = 50;
  const rows = [...document.querySelectorAll('#gameRows tr[data-search]')];
  const search = document.getElementById('gameSearch');
  const more = document.getElementById('gameMore');
  let limit = pageSize;

  // Turkish dotted and dotless i must match each other, whatever the browser language is
  const fold = text => text.toLocaleLowerCase('tr').replaceAll('ı', 'i').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const texts = rows.map(row => fold(row.dataset.search));

  function render() {
    const term = fold(search.value.trim());
    let matches = 0;
    rows.forEach((row, index) => {
      const match = texts[index].includes(term);
      row.hidden = !match || matches >= limit;
      matches += match ? 1 : 0;
    });
    document.getElementById('gameEmpty').hidden = matches > 0;
    if (more) more.hidden = matches <= limit;
  }

  search.addEventListener('input', () => { limit = pageSize; render(); });
  more?.addEventListener('click', () => { limit += pageSize; render(); });
});
</script>
@endsection
