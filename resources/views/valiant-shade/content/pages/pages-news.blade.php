@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('News, Whispers & Expedition Bulletin - Valiant Shade'))

@section('vendor-style')
@vite('resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'static/valiant-shade/build')
@endsection

@section('page-style')
<style>
  /* Layout only: colors come from the Vuexy theme classes and variables. */
  .news-clamp-2,
  .news-clamp-3 {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .news-clamp-2 { -webkit-line-clamp: 2; }
  .news-clamp-3 { -webkit-line-clamp: 3; }
  .news-title,
  .news-text { overflow-wrap: anywhere; }
  .news-cover {
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
  }
  .news-featured-cover {
    width: 100%;
    height: 100%;
    min-height: 16rem;
    max-height: 26rem;
    object-fit: cover;
  }
  .news-filters { flex-wrap: wrap; }
  .news-filters .nav-item { flex-shrink: 0; }
  .news-filters .nav-link.active .news-filter-count {
    background-color: #fff !important;
    color: var(--bs-primary) !important;
  }
  .news-grip { cursor: grab; }
  .news-item-col--dragging { opacity: 0.5; }
  .news-item-col--drag-over > .card { border-color: var(--bs-primary) !important; }
  .news-story p { white-space: pre-line; }
  .news-edit-preview { max-height: 12rem; }

  .vs-type-picker {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.5rem;
  }
  .vs-type-picker__btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    padding: 0.75rem 0.25rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background: transparent;
    color: var(--bs-body-color);
  }
  .vs-type-picker__btn:hover { border-color: var(--bs-primary); }
  .vs-type-picker__btn.is-selected {
    border-color: var(--bs-primary);
    background: var(--bs-primary-bg-subtle);
    color: var(--bs-heading-color);
  }
  .vs-type-picker__btn:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: 2px;
  }
  .vs-type-picker__icon i { font-size: 1.375rem; }
  .vs-type-picker__label {
    font-size: 0.75rem;
    line-height: 1.25;
    text-align: center;
  }
  @media (min-width: 768px) {
    .news-search { min-width: 21rem; }
  }
  @media (max-width: 767.98px) {
    .news-filters {
      flex-wrap: nowrap;
      overflow-x: auto;
      scrollbar-width: thin;
    }
  }
  @media (max-width: 575.98px) {
    .vs-type-picker { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
</style>
@endsection

@section('vendor-script')
@vite('resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.js', 'static/valiant-shade/build')
@endsection

@php
  $canManage = (bool) ($canManageNews ?? false);
  $canUpdate = (bool) ($canUpdateNews ?? false);
  $canDelete = (bool) ($canDeleteNews ?? false);
  $canApprove = (bool) ($canApproveNews ?? false);
  $usesDatabase = (bool) ($usesDatabaseNews ?? false);
  $gazetteUrl = \App\Support\PublicSiteUrls::gazette();

  // Stored colors and icons are free text, so only known theme colors may reach a class name.
  $themeColors = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'];
  $themeColor = function ($value, string $default = 'primary') use ($themeColors): string {
      return in_array($value, $themeColors, true) ? $value : $default;
  };
  // Stories may still store icons that the theme's icon set does not have.
  $missingIcons = ['tabler-dagger' => 'tabler-swords', 'tabler-scroll' => 'tabler-map-2', 'tabler-building-vault' => 'tabler-building-bank'];
  $newsIcon = fn ($value): string => strtr((string) ($value ?: 'icon-base ti tabler-shield'), $missingIcons);
  $statsOf = fn ($item): ?array => is_array($item->stats ?? null) ? $item->stats : null;

  // Reader counters are stored among the story facts in Turkish; they are shown separately and translated.
  $counterLabels = ['okunma', 'paylaşım', 'PNG indirme', ...array_values(\App\ValiantShade\Support\NewsEngagement::reactionLabels())];
  $storyFacts = fn ($item): array => array_values(array_filter(
      \App\ValiantShade\Support\NewsStats::pills($statsOf($item)),
      fn ($fact) => ! in_array($fact['label'], $counterLabels, true),
  ));

  $categoryCounts = $allNews->countBy(fn ($item) => \App\ValiantShade\Support\NewsTypeResolver::guildFilterKey($item->news_type ?? null, $item->category ?? null));
  $categoryFilters = [
      'all' => [__('All Bulletins'), 'tabler-layout-grid', 'primary', $allNews->count()],
      'casualties' => [__('Fallen & Casualties'), 'tabler-skull', 'danger', $categoryCounts->get('casualties', 0)],
      'rumors' => [__('Rumors & Whispers'), 'tabler-flame', 'warning', $categoryCounts->get('rumors', 0)],
      'assassination' => [__('Assassination & Treason'), 'tabler-swords', 'dark', $categoryCounts->get('assassination', 0)],
      'expedition' => [__('Expedition Reports'), 'tabler-trophy', 'success', $categoryCounts->get('expedition', 0)],
      'council' => [__('Guild Council'), 'tabler-gavel', 'info', $categoryCounts->get('council', 0)],
  ];
  $selectedCategory = isset($categoryFilters[$activeCategory]) ? $activeCategory : 'all';
  $slotFilters = [
      'all' => __('All publication types'),
      'lead' => __('Headline'),
      'corner' => __('Corner article'),
      'article' => __('News article'),
      'flash' => __('Hot news'),
  ];
  $visibleIds = $news->pluck('id')->all();
  $isFiltered = $activeCategory !== 'all' || $searchQuery !== '';
@endphp

@section('content')
<div class="d-flex flex-wrap flex-xl-nowrap align-items-center justify-content-between gap-4 mb-6">
  <div>
    <h4 class="mb-1">{{ __('Guild News & Announcement Management') }}</h4>
    <p class="mb-0">{{ __('Tavern whispers, eerie rumors, memorial notices for our fallen heroes, dungeon expedition reports, and High Court decrees.') }}</p>
  </div>
  <div class="d-flex flex-wrap flex-shrink-0 gap-3 mw-100">
    <button type="button" class="btn btn-label-secondary" data-bs-toggle="modal" data-bs-target="#whisperTipModal">
      <i class="icon-base ti tabler-message-2-share icon-sm me-2"></i>{{ __('Send Tavern Whisper') }}
    </button>
    <a href="{{ \App\Support\PublicSiteUrls::gazette('/son-sayi') }}" class="btn btn-outline-primary">
      <i class="icon-base ti tabler-news icon-sm me-2"></i>{{ __('Read Latest Newspaper Issue') }}
    </a>
    @if($canUpdate)
    <button type="button" class="btn btn-primary" data-news-create>
      <i class="icon-base ti tabler-plus icon-sm me-2"></i>{{ __('Add News') }}
    </button>
    @endif
  </div>
</div>

@if($canUpdate && ! $usesDatabase)
<div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-4 mb-6">
  <div>
    <h6 class="alert-heading mb-1">{{ __('Demo bulletin content') }}</h6>
    <span>{{ __('Articles are shown from built-in samples. Load them into the database to enable edit and delete on each card.') }}</span>
  </div>
  <form method="post" action="{{ route('valiant-shade.pages-news.reset-defaults') }}" id="newsImportForm">
    @csrf
    <button type="submit" class="btn btn-warning">
      <i class="icon-base ti tabler-database-import icon-sm me-2"></i>{{ __('Import to database') }}
    </button>
  </form>
</div>
@endif

@if($pendingNews->isNotEmpty())
<!-- Submissions waiting for review -->
<div class="card mb-6">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-4">
    <div>
      <h5 class="card-title mb-1">{{ __('Pending Rumors & Submissions') }} <span class="badge bg-danger ms-1">{{ $pendingNews->count() }}</span></h5>
      <p class="card-subtitle mb-0">{{ __('Review public submissions before publishing to the gazette.') }}</p>
    </div>
    <div class="d-flex flex-wrap gap-3">
      <a href="{{ $gazetteUrl }}?flash=1" class="btn btn-sm btn-label-danger" target="_blank" rel="noopener" title="{{ __('Public hot news submission form') }}">
        <i class="icon-base ti tabler-flame icon-xs me-1"></i>{{ __('Submit Hot News') }}
      </a>
      <a href="{{ $gazetteUrl }}" class="btn btn-sm btn-label-primary" target="_blank" rel="noopener">
        <i class="icon-base ti tabler-world icon-xs me-1"></i>{{ __('Open Public Newspaper') }}
      </a>
    </div>
  </div>
  <ul class="list-group list-group-flush border-top">
    @foreach($pendingNews as $pending)
    @php
      $submissionBadge = \App\ValiantShade\Support\NewsStats::submissionBadge($pending->stats);
      $publicationBadge = \App\ValiantShade\Support\NewsStats::publicationBadge($pending);
    @endphp
    <li class="list-group-item px-6 py-4" data-pending-news-id="{{ $pending->id }}">
      <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-4">
        <div class="news-text">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="badge bg-label-warning">{{ $pending->news_type ? (config('news.types.'.$pending->news_type.'.label') ?? $pending->category) : $pending->category }}</span>
            @if($publicationBadge)
            <span class="badge bg-label-danger">{{ $publicationBadge }}</span>
            @endif
            @if($submissionBadge)
            <span class="badge bg-label-info text-wrap text-start">{{ $submissionBadge }}</span>
            @elseif($pending->tag && str_contains($pending->tag, 'Gönderisi'))
            <span class="badge bg-label-secondary">{{ $pending->tag }}</span>
            @endif
            <small class="text-body-secondary">{{ $pending->date_text }}</small>
          </div>
          <h6 class="mb-1">{{ $pending->title }}</h6>
          <p class="mb-0">{{ \Illuminate\Support\Str::limit($pending->description, 180) }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
          @if($canApprove)
          <form method="post" action="{{ route('valiant-shade.pages-news.approve', $pending->id) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-primary"><i class="icon-base ti tabler-check icon-xs me-1"></i>{{ __('Publish') }}</button>
          </form>
          @endif
          @if($canManage)
          <form method="post" action="{{ route('valiant-shade.pages-news.reject', $pending->id) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-label-secondary"><i class="icon-base ti tabler-x icon-xs me-1"></i>{{ __('Reject') }}</button>
          </form>
          @endif
          @if($canUpdate)
          <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}" data-news-edit="{{ $pending->id }}"><i class="icon-base ti tabler-edit icon-md"></i></button>
          @endif
          @if($canDelete)
          <button type="button" class="btn btn-icon btn-text-danger rounded-pill" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}" data-news-delete="{{ $pending->id }}"><i class="icon-base ti tabler-trash icon-md"></i></button>
          @endif
        </div>
      </div>
    </li>
    @endforeach
  </ul>
</div>
@endif

@if($featuredNews)
<!-- Featured story -->
<div class="card overflow-hidden mb-6" data-featured-news-id="{{ $featuredNews->id }}">
  <div class="row g-0">
    <div class="col-lg-5">
      <img src="{{ $featuredNews->image_asset }}" alt="" class="news-featured-cover d-block" decoding="async">
    </div>
    <div class="col-lg-7">
      <div class="card-body d-flex flex-column h-100">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
          <span class="badge bg-primary"><i class="icon-base ti tabler-star icon-xs me-1"></i>{{ __('HEADLINE OF THE DAY') }}</span>
          <span class="badge bg-label-{{ $themeColor($featuredNews->badge_color ?? null) }}"><i class="{{ $newsIcon($featuredNews->category_icon ?? null) }} icon-xs me-1"></i>{{ $featuredNews->category }}</span>
          @if($featuredNews->tag ?? null)
          <span class="badge bg-label-secondary">{{ $featuredNews->tag }}</span>
          @endif
        </div>
        <h4 class="news-title mb-2">{{ $featuredNews->title }}</h4>
        <p class="news-text mb-4">{{ $featuredNews->description }}</p>
        @php $featuredFacts = array_slice($storyFacts($featuredNews), 0, 4); @endphp
        @if($featuredFacts !== [])
        <div class="row g-4 mb-4">
          @foreach($featuredFacts as $fact)
          <div class="col-6 col-xl-3">
            <small class="d-block text-body-secondary">{{ $fact['label'] }}</small>
            <span class="fw-medium text-heading">{{ $fact['value'] }}</span>
          </div>
          @endforeach
        </div>
        @endif
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-4 mt-auto pt-4 border-top">
          <div class="d-flex align-items-center gap-3">
            <div class="avatar flex-shrink-0">
              <span class="avatar-initial rounded-circle bg-label-primary"><i class="icon-base ti tabler-feather icon-md"></i></span>
            </div>
            <div>
              <h6 class="mb-0">{{ ($featuredNews->author ?? null) ?: __('Guild Official') }}</h6>
              <small class="text-body-secondary">{{ implode(' · ', array_filter([$featuredNews->author_role ?? null, $featuredNews->date_text ?? null, $featuredNews->read_time ?? null])) }}</small>
            </div>
          </div>
          <div class="d-flex align-items-center gap-2">
            @if($canUpdate)
            <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}" data-news-edit="{{ $featuredNews->id }}"><i class="icon-base ti tabler-edit icon-md"></i></button>
            @endif
            @if($canDelete)
            <button type="button" class="btn btn-icon btn-text-danger rounded-pill" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}" data-news-delete="{{ $featuredNews->id }}"><i class="icon-base ti tabler-trash icon-md"></i></button>
            @endif
            <button type="button" class="btn btn-primary" data-news-open="{{ $featuredNews->id }}">{{ __('Read Full Story') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endif

<!-- News list -->
<div class="card" id="newsFeedGrid">
  <div class="card-header border-bottom">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-4 mb-4">
      <div>
        <h5 class="card-title mb-0">{{ __('News') }} <span id="newsResultsCount" class="badge bg-label-primary ms-1{{ $isFiltered ? '' : ' d-none' }}" aria-live="polite">{{ $news->count() }} / {{ $allNews->count() }}</span></h5>
        @if($usesDatabase && $canUpdate)
        <small class="text-body-secondary d-none d-md-inline">{{ __('Drag cards to set gazette order') }}</small>
        @endif
      </div>
      <div class="d-flex flex-wrap flex-grow-1 flex-md-grow-0 gap-3">
        @if($usesDatabase)
        <div class="flex-grow-1">
          <select class="form-select" id="gazetteSlotFilter" aria-label="{{ __('Gazette slot') }}">
            @foreach($slotFilters as $slot => $label)
            <option value="{{ $slot }}">{{ $label }} ({{ (int) ($gazetteSlotCounts[$slot] ?? 0) }})</option>
            @endforeach
          </select>
        </div>
        @endif
        <div class="flex-grow-1 news-search">
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i class="icon-base ti tabler-search icon-sm"></i></span>
            <input type="search" id="liveSearchInput" class="form-control" placeholder="{{ __('Search news, rumors, or heroes...') }}" aria-label="{{ __('Search news, rumors, or heroes...') }}" value="{{ $searchQuery }}" autocomplete="off">
          </div>
        </div>
      </div>
    </div>
    <ul class="nav nav-pills news-filters gap-1" id="categoryFilterGroup" aria-label="{{ __('Filters') }}">
      @foreach($categoryFilters as $key => [$label, $filterIcon, $filterColor, $count])
      <li class="nav-item">
        <button type="button" class="nav-link{{ $selectedCategory === $key ? ' active' : '' }}" data-cat="{{ $key }}" aria-pressed="{{ $selectedCategory === $key ? 'true' : 'false' }}">
          <i class="icon-base ti {{ $filterIcon }} icon-sm me-2"></i>{{ $label }}
          <span class="badge bg-label-{{ $filterColor }} ms-2 news-filter-count">{{ $count }}</span>
        </button>
      </li>
      @endforeach
    </ul>
  </div>

  <div class="card-body pt-6">
    <div class="row g-6" id="newsCardsContainer" @if($canUpdate) data-reorder-url="{{ route('valiant-shade.pages-news.reorder') }}" @endif>
      @foreach($allNews as $item)
      @php
        $catType = \App\ValiantShade\Support\NewsTypeResolver::guildFilterKey($item->news_type ?? null, $item->category ?? null);
        $canDrag = $canUpdate && $item instanceof \App\Models\News;
        $gazetteBadge = \App\ValiantShade\Support\NewsStats::submissionBadge($statsOf($item));
        $reactionTotal = array_sum(\App\ValiantShade\Support\NewsEngagement::reactionMetrics($statsOf($item)));
        $views = (int) ($item->views_count ?? 0);
      @endphp
      <div class="col-md-6 col-xl-4 news-item-col{{ in_array($item->id, $visibleIds, true) ? '' : ' d-none' }}"
           data-id="{{ $item->id }}"
           data-cat-type="{{ $catType }}"
           data-gazette-slot="{{ \App\ValiantShade\Support\NewsStats::gazetteSlotKind($statsOf($item)) }}"
           data-search="{{ implode(' ', array_filter([$item->title, $item->category, $item->description, $item->full_story ?? null, $item->location_badge ?? null, $item->author ?? null])) }}"
           @if($canDrag) draggable="true" @endif>
        <div class="card shadow-none border h-100 p-2">
          <img src="{{ $item->image_asset }}" alt="" class="news-cover rounded-2" loading="lazy" decoding="async" draggable="false">
          <div class="card-body d-flex flex-column p-4">
            <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
              <div class="d-flex flex-wrap gap-2">
                <span class="badge bg-label-{{ $themeColor($item->badge_color ?? null) }}"><i class="{{ $newsIcon($item->category_icon ?? null) }} icon-xs me-1"></i>{{ $item->category }}</span>
                @if($gazetteBadge)
                <span class="badge bg-label-info text-wrap text-start">{{ $gazetteBadge }}</span>
                @endif
                @if(! ($item->is_active ?? true))
                <span class="badge bg-label-secondary"><i class="icon-base ti tabler-eye-off icon-xs me-1"></i>{{ __('Hidden from gazette') }}</span>
                @endif
              </div>
              @if($canDrag)
              <i class="icon-base ti tabler-grip-vertical icon-sm text-body-secondary flex-shrink-0 news-grip" title="{{ __('Drag to reorder') }}" aria-hidden="true"></i>
              @endif
            </div>
            <h5 class="news-title news-clamp-2 mb-2">{{ $item->title }}</h5>
            <p class="news-text news-clamp-3 mb-4">{{ $item->description }}</p>
            <ul class="list-unstyled mt-auto mb-4">
              @if($item->author ?? null)
              <li class="d-flex align-items-center mb-1"><i class="icon-base ti tabler-feather icon-sm me-2 flex-shrink-0"></i><span class="text-truncate">{{ $item->author }}</span></li>
              @endif
              @if($item->date_text ?? null)
              <li class="d-flex align-items-center mb-1"><i class="icon-base ti tabler-calendar icon-sm me-2 flex-shrink-0"></i><span class="text-truncate">{{ $item->date_text }}</span></li>
              @endif
              @if($item->location_badge ?? null)
              <li class="d-flex align-items-center mb-1"><i class="icon-base ti tabler-map-pin icon-sm me-2 flex-shrink-0"></i><span class="text-truncate">{{ $item->location_badge }}</span></li>
              @endif
              @if($views > 0 || $reactionTotal > 0)
              <li class="d-flex align-items-center gap-4">
                @if($views > 0)
                <span title="{{ __('Views') }}"><i class="icon-base ti tabler-eye icon-sm me-2"></i>{{ $views }}<span class="visually-hidden"> {{ __('Views') }}</span></span>
                @endif
                @if($reactionTotal > 0)
                <span title="{{ __('Reader reactions') }}"><i class="icon-base ti tabler-heart icon-sm me-2"></i>{{ $reactionTotal }}<span class="visually-hidden"> {{ __('Reader reactions') }}</span></span>
                @endif
              </li>
              @endif
            </ul>
            <div class="d-flex align-items-center gap-2">
              <button type="button" class="btn btn-label-primary flex-grow-1" data-news-open="{{ $item->id }}">
                <i class="icon-base ti tabler-book-2 icon-sm me-2"></i>{{ __('Read More') }}
              </button>
              @if($canUpdate)
              <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}" data-news-edit="{{ $item->id }}"><i class="icon-base ti tabler-edit icon-md"></i></button>
              @endif
              @if($canDelete)
              <button type="button" class="btn btn-icon btn-text-danger rounded-pill" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}" data-news-delete="{{ $item->id }}"><i class="icon-base ti tabler-trash icon-md"></i></button>
              @endif
            </div>
          </div>
        </div>
      </div>
      @endforeach
    </div>

    <div id="newsNoResults" class="text-center py-12{{ $news->isEmpty() ? '' : ' d-none' }}">
      <div class="avatar avatar-lg mx-auto mb-4">
        <span class="avatar-initial rounded-3 bg-label-secondary"><i class="icon-base ti tabler-search-off icon-lg"></i></span>
      </div>
      <h5 class="mb-1">{{ __('No Matching News Found') }}</h5>
      <p class="mb-4">{{ __('No bulletins match the current filter or search criteria.') }}</p>
      <button type="button" class="btn btn-outline-primary" id="newsResetFilters">{{ __('Reset Filters') }}</button>
    </div>
  </div>
</div>

<!-- Story reader -->
<div class="modal fade" id="newsDetailModal" tabindex="-1" aria-labelledby="newsDetailTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header border-bottom pb-4">
        <div class="d-flex flex-wrap align-items-center gap-2 pe-6">
          <span class="badge" id="newsDetailCategory"></span>
          <span class="badge bg-label-secondary" id="newsDetailTag"></span>
          <small class="text-body-secondary" id="newsDetailDate"></small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body pt-6">
        <img src="data:," alt="" class="news-cover rounded mb-6" id="newsDetailImage">
        <h4 class="news-title mb-4" id="newsDetailTitle"></h4>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-4 pb-4 mb-6 border-bottom">
          <div class="d-flex align-items-center gap-3">
            <div class="avatar flex-shrink-0">
              <span class="avatar-initial rounded-circle bg-label-primary"><i class="icon-base ti tabler-feather icon-md"></i></span>
            </div>
            <div>
              <h6 class="mb-0" id="newsDetailAuthor"></h6>
              <small class="text-body-secondary" id="newsDetailRole"></small>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-4">
            <span id="newsDetailLocationWrap"><i class="icon-base ti tabler-map-pin icon-sm me-1"></i><span id="newsDetailLocation"></span></span>
            <span id="newsDetailReadTimeWrap"><i class="icon-base ti tabler-clock icon-sm me-1"></i><span id="newsDetailReadTime"></span></span>
          </div>
        </div>
        <div class="news-story news-text" id="newsDetailStory"></div>
        <div class="alert alert-secondary mb-0 mt-2" id="newsDetailQuoteWrap">
          <div class="d-flex">
            <i class="icon-base ti tabler-quote icon-md me-3 flex-shrink-0"></i>
            <p class="mb-0 news-text" id="newsDetailQuote"></p>
          </div>
        </div>
        <div class="mt-6" id="newsDetailFactsWrap">
          <h6 class="mb-4">{{ __('Operation & Incident Summary') }}</h6>
          <div class="row g-4" id="newsDetailFacts"></div>
        </div>
        @if($canUpdate)
        <div class="mt-6" id="newsDetailReactions">
          <h6 class="mb-4">{{ __('Editorial reaction') }}</h6>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-label-success" data-news-reaction="victory"><i class="icon-base ti tabler-trophy icon-xs me-1"></i>{{ __('Celebrate Victory') }}</button>
            <button type="button" class="btn btn-sm btn-label-danger" data-news-reaction="mourning"><i class="icon-base ti tabler-candle icon-xs me-1"></i>{{ __('Mourn') }}</button>
            <button type="button" class="btn btn-sm btn-label-warning" data-news-reaction="whisper"><i class="icon-base ti tabler-beer icon-xs me-1"></i>{{ __('Tavern whisper') }}</button>
            <button type="button" class="btn btn-sm btn-label-primary" data-news-reaction="bounty"><i class="icon-base ti tabler-file-text icon-xs me-1"></i>{{ __('Decree record') }}</button>
          </div>
        </div>
        @endif
      </div>
      <div class="modal-footer border-top pt-4">
        @if($canDelete)
        <button type="button" class="btn btn-label-danger me-auto" id="newsDetailDelete"><i class="icon-base ti tabler-trash icon-sm me-2"></i>{{ __('Delete') }}</button>
        @endif
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
        @if($canUpdate)
        <button type="button" class="btn btn-primary" id="newsDetailEdit"><i class="icon-base ti tabler-edit icon-sm me-2"></i>{{ __('Edit') }}</button>
        @endif
      </div>
    </div>
  </div>
</div>

@if($canUpdate)
@php
  $gazetteImagePresets = [];
  foreach (\App\ValiantShade\Support\GazetteImageLibrary::catalog() as $entry) {
      $path = (string) ($entry['path'] ?? '');
      if ($path !== '' && ! isset($gazetteImagePresets[$path])) {
          $gazetteImagePresets[$path] = (string) ($entry['label'] ?? pathinfo($path, PATHINFO_FILENAME));
      }
  }
@endphp
<!-- Add / edit news -->
<div class="modal fade" id="newsEditModal" tabindex="-1" aria-labelledby="newsEditModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form method="post" action="{{ route('valiant-shade.pages-news.store') }}" id="newsEditForm" enctype="multipart/form-data" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title" id="newsEditModalTitle">{{ __('Edit News') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" id="newsEditError" role="alert"></div>
        <div class="row g-4">
          <div class="col-12">
            <label class="form-label" for="newsEditTitle">{{ __('Title') }}</label>
            <input type="text" class="form-control" id="newsEditTitle" name="title" required maxlength="255">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditCategory">{{ __('Category') }}</label>
            <input type="text" class="form-control" id="newsEditCategory" name="category" required maxlength="100">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditDateText">{{ __('Date label') }}</label>
            <input type="text" class="form-control" id="newsEditDateText" name="date_text" maxlength="100" placeholder="Leos 1, 652 — Vonyas">
          </div>
          <div class="col-12">
            <label class="form-label" for="newsEditDescription">{{ __('Summary / description') }}</label>
            <textarea class="form-control" id="newsEditDescription" name="description" rows="4" required></textarea>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditLocation">{{ __('Location') }}</label>
            <input type="text" class="form-control" id="newsEditLocation" name="location_badge" maxlength="150">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditOrder">{{ __('Sort order') }}</label>
            <input type="number" class="form-control" id="newsEditOrder" name="order" min="0" step="1">
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditImagePreset">{{ __('Cover image') }}</label>
            <select class="form-select" id="newsEditImagePreset" name="image_preset">
              <option value="__gazette_auto__" selected>{{ __('Automatic from title and summary') }}</option>
              @foreach ($gazetteImagePresets as $preset => $presetLabel)
              <option value="{{ $preset }}" data-image-url="{{ \App\ValiantShade\Support\WebpImage::asset($preset) }}">{{ $presetLabel }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="newsEditCustomImage">{{ __('Custom cover upload') }}</label>
            <input type="file" class="form-control" id="newsEditCustomImage" name="custom_image" accept="image/png,image/jpeg,image/webp" aria-describedby="newsEditCustomImageHelp">
            <div class="form-text" id="newsEditCustomImageHelp">{{ __('Optional. Uploading a file overrides the selected preset.') }}</div>
          </div>
          <div class="col-12 d-none" id="newsEditImagePreviewWrap">
            <img src="data:," id="newsEditImagePreview" alt="{{ __('Cover preview') }}" class="img-fluid rounded border news-edit-preview">
          </div>
          <div class="col-12 d-none" id="newsImagePresetSaveWrap">
            <label class="form-label" for="newsImagePresetName">{{ __('Name for ready images') }}</label>
            <div class="input-group">
              <input type="text" class="form-control" id="newsImagePresetName" maxlength="80" placeholder="{{ __('Image name') }}">
              <button type="button" class="btn btn-outline-primary" id="newsImagePresetSaveBtn">{{ __('Add image to ready images') }}</button>
            </div>
            <div class="form-text">{{ __('Saves a separate copy of the previewed image; the original news image remains unchanged.') }}</div>
            <div class="small mt-2 d-none" id="newsImagePresetMessage" role="status" aria-live="polite"></div>
          </div>
          <div class="col-12">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch mb-0">
              <input class="form-check-input" type="checkbox" value="1" id="newsEditIsActive" name="is_active" checked>
              <label class="form-check-label" for="newsEditIsActive">{{ __('Published / visible on gazette') }}</label>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="newsEditSubmitBtn">{{ __('Save') }}</button>
      </div>
    </form>
  </div>
</div>
@endif

<!-- Tavern whisper -->
<div class="modal fade" id="whisperTipModal" tabindex="-1" aria-labelledby="whisperTipModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" id="whisperForm">
      <div class="modal-header">
        <h5 class="modal-title" id="whisperTipModalTitle">{{ __('Submit Tavern Whisper & Report') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <p>{{ __('Secretly report suspicious incidents, dungeon losses, or tavern rumors to the Valiant Shade Intelligence Division.') }}</p>
        <div class="alert alert-danger d-none" id="whisperError" role="alert"></div>
        <div class="mb-4">
          <label class="form-label" for="whisperSubject">{{ __('Whisper Subject or Title') }}</label>
          <input type="text" class="form-control" id="whisperSubject" required minlength="8" maxlength="255" placeholder="{{ __('e.g. Suspicious elf meeting at Red Inn...') }}">
        </div>
        <div class="mb-4">
          <span class="form-label d-block">{{ __('Category') }}</span>
          @include('web.partials.news-type-picker', [
              'variant' => 'admin',
              'groupId' => 'whisperTypePicker',
              'inputId' => 'whisperNewsType',
              'inputName' => 'news_type',
              'ariaLabel' => __('Category'),
          ])
        </div>
        <div class="mb-4">
          <label class="form-label" for="whisperMessage">{{ __('Whisper Details & Eyewitness Account') }}</label>
          <textarea class="form-control" id="whisperMessage" rows="4" required minlength="30" maxlength="5000" placeholder="{{ __('Describe what you saw or heard...') }}" aria-describedby="whisperMessageHelp"></textarea>
          <div class="form-text" id="whisperMessageHelp">{{ __('At least 30 characters.') }}</div>
        </div>
        <div class="form-check mb-0">
          <input class="form-check-input" type="checkbox" id="anonymousWhisperCheck" checked>
          <label class="form-check-label" for="anonymousWhisperCheck">{{ __('Keep my identity anonymous (Protected by Shadow Seal)') }}</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="btnSubmitWhisper">{{ __('Send Whisper') }}</button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('page-script')
@php
  $newsText = [
      'addNews' => __('Add News'),
      'editNews' => __('Edit News'),
      'create' => __('Create'),
      'save' => __('Save'),
      'cancel' => __('Cancel'),
      'error' => __('Error'),
      'understood' => __('Understood'),
      'currentImage' => __('Current image'),
      'guildOfficial' => __('Guild Official'),
      'views' => __('Views'),
      'shares' => __('Shares'),
      'pngDownloads' => __('PNG downloads'),
      'deleteQuestion' => __('Delete news?'),
      'deleteConfirm' => __('Yes, delete'),
      'importQuestion' => __('Load default bulletins into the database? Existing news rows will be replaced.'),
      'importConfirm' => __('Import to database'),
      'orderFailed' => __('News order could not be saved.'),
      'saveFailed' => __('News could not be saved.'),
      'refreshFailed' => __('News was saved, but the page could not be refreshed. Please reload the page.'),
      'reactionFailed' => __('Reaction could not be recorded.'),
      'imageNameMissing' => __('Enter a name for the image.'),
      'imageMissing' => __('Select a saved image or upload an image first.'),
      'imageFailed' => __('The image could not be added.'),
      'whisperFailed' => __('Submission failed.'),
      'whisperReceived' => __('Whisper Received!'),
  ];
  $newsReactions = [
      'victory' => [
          'label' => __('Victory'),
          'title' => __('Victory Celebration!'),
          'text' => __('Steins were raised in honor of the grand victory. The Guild Council granted you +50 XP bonus honor points!'),
          'button' => __('For Valiant Shade!'),
          'icon' => 'success',
      ],
      'mourning' => [
          'label' => __('Mourning'),
          'title' => __('Memorial & Moment of Silence'),
          'text' => __('You lit a candle in memory of our fallen heroes. Their names have been inscribed into the Valiant Shade Book of Honor.'),
          'button' => __('May Their Souls Rest in Glory'),
          'icon' => 'info',
      ],
      'whisper' => [
          'label' => __('Tavern whisper'),
          'title' => __('Tavern Whisper'),
          'text' => __('You bought a round of ales at the Red Inn and whispered the rumor into eager ears. Suspicion in the city has increased!'),
          'button' => __('Keep it Between Us'),
          'icon' => 'warning',
      ],
      'bounty' => [
          'label' => __('Decree'),
          'title' => __('Decree Signed'),
          'text' => __('You have enlisted for the bounty expedition. Your share will await you in the guild coffers once the targets are delivered alive or dead!'),
          'button' => __('My Blade is Ready'),
          'icon' => 'success',
      ],
  ];
@endphp
<script>
  const masterNewsStore = @json($allNewsJson);
  const newsText = @json($newsText);
  const newsReactions = @json($newsReactions);
  const newsCounterLabels = @json($counterLabels);
  const newsThemeColors = @json($themeColors);
  const newsMissingIcons = @json($missingIcons);
  const newsUrl = @json(route('valiant-shade.pages-news'));
  const newsWhisperUrl = @json(route('api.public.news.submit'));
  const newsWhisperIssueId = @json($whisperIssueId);
  const canUpdateNews = @json($canUpdate);

  document.addEventListener('DOMContentLoaded', function () {
    const byId = id => document.getElementById(id);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const modalOf = id => bootstrap.Modal.getOrCreateInstance(byId(id));
    const findNews = id => masterNewsStore.find(item => Number(item.id) === Number(id));

    function element(tag, className, text) {
      const node = document.createElement(tag);
      node.className = className || '';
      if (text !== undefined) node.textContent = text;
      return node;
    }

    // Resolves to the response data, or throws an Error whose message can be shown as it is.
    async function postNews(url, body, fallbackMessage) {
      const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken };
      if (!(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
      }
      let response;
      try {
        response = await fetch(url, { method: 'POST', headers, body });
      } catch (error) {
        throw new Error(fallbackMessage);
      }
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.success) {
        throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || fallbackMessage);
      }
      return data;
    }

    function showMessage(icon, title, text, button) {
      return Swal.fire({
        icon,
        title,
        text,
        confirmButtonText: button || newsText.understood,
        customClass: { confirmButton: 'btn btn-primary' },
        buttonsStyling: false,
      });
    }

    async function askConfirmation(title, text, confirmText, confirmColor) {
      const result = await Swal.fire({
        icon: 'warning',
        title,
        text,
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: newsText.cancel,
        customClass: { confirmButton: `btn btn-${confirmColor} me-3`, cancelButton: 'btn btn-label-secondary' },
        buttonsStyling: false,
      });
      return result.isConfirmed;
    }

    /* Filters */
    const newsGrid = byId('newsCardsContainer');
    const cards = Array.from(newsGrid.querySelectorAll('.news-item-col'));
    const searchInput = byId('liveSearchInput');
    const slotSelect = byId('gazetteSlotFilter');
    const categoryButtons = Array.from(document.querySelectorAll('#categoryFilterGroup [data-cat]'));

    // Makes the search ignore case and Turkish accents, so "isik" finds "Işık".
    const searchable = text => String(text || '')
      .toLocaleLowerCase('tr')
      .normalize('NFD')
      .replace(/[̀-ͯ]/g, '')
      .replace(/ı/g, 'i');

    function selectCategory(category) {
      categoryButtons.forEach(button => {
        const isSelected = button.dataset.cat === category;
        button.classList.toggle('active', isSelected);
        button.setAttribute('aria-pressed', String(isSelected));
      });
    }

    function filterCards() {
      const category = categoryButtons.find(button => button.classList.contains('active'))?.dataset.cat || 'all';
      const slot = slotSelect?.value || 'all';
      const query = searchable(searchInput.value.trim());
      let visible = 0;

      cards.forEach(card => {
        const matches = (category === 'all' || card.dataset.catType === category)
          && (slot === 'all' || card.dataset.gazetteSlot === slot)
          && (!query || searchable(card.dataset.search).includes(query));
        card.classList.toggle('d-none', !matches);
        if (matches) visible++;
      });

      const resultCount = byId('newsResultsCount');
      resultCount.textContent = `${visible} / ${cards.length}`;
      resultCount.classList.toggle('d-none', category === 'all' && slot === 'all' && !query);
      byId('newsNoResults').classList.toggle('d-none', visible > 0);
    }

    categoryButtons.forEach(button => button.addEventListener('click', () => {
      selectCategory(button.dataset.cat);
      filterCards();
    }));
    slotSelect?.addEventListener('change', filterCards);
    searchInput.addEventListener('input', filterCards);
    byId('newsResetFilters').addEventListener('click', () => {
      searchInput.value = '';
      if (slotSelect) slotSelect.value = 'all';
      selectCategory('all');
      filterCards();
    });

    /* Story reader */
    let openNewsId = null;

    function addFact(value, label) {
      const column = element('div', 'col-6 col-md-3');
      const box = element('div', 'border rounded p-3 h-100');
      box.append(element('h6', 'mb-0 news-text', value), element('small', 'text-body-secondary', label));
      column.append(box);
      byId('newsDetailFacts').append(column);
    }

    function renderFacts(item) {
      byId('newsDetailFacts').replaceChildren();
      const counters = item.engagement_metrics || {};
      [
        [item.views_count || counters.views, newsText.views],
        [counters.shares, newsText.shares],
        [counters.png_downloads, newsText.pngDownloads],
        ...Object.entries(newsReactions).map(([key, reaction]) => [item.reaction_metrics?.[key], reaction.label]),
      ].forEach(([count, label]) => {
        if (Number(count) > 0) addFact(count, label);
      });

      const facts = Array.isArray(item.stats) ? item.stats : (Array.isArray(item.stats?.pills) ? item.stats.pills : []);
      facts.forEach(fact => {
        if (fact && fact.value !== undefined && fact.label !== undefined && !newsCounterLabels.includes(fact.label)) {
          addFact(fact.value, fact.label);
        }
      });
      byId('newsDetailFactsWrap').classList.toggle('d-none', !byId('newsDetailFacts').childElementCount);
    }

    function openNewsDetail(newsId) {
      const item = findNews(newsId);
      if (!item) return;
      openNewsId = item.id;

      const category = byId('newsDetailCategory');
      const color = newsThemeColors.includes(item.badge_color) ? item.badge_color : 'primary';
      const icon = Object.entries(newsMissingIcons)
        .reduce((name, [missing, replacement]) => name.replace(missing, replacement), item.category_icon || 'icon-base ti tabler-shield');
      category.className = `badge bg-label-${color}`;
      category.replaceChildren(element('i', `${icon} icon-xs me-1`), item.category || '');

      byId('newsDetailTag').textContent = item.tag || '';
      byId('newsDetailTag').classList.toggle('d-none', !item.tag);
      byId('newsDetailDate').textContent = item.published_date || item.date_text || '';
      byId('newsDetailImage').src = item.image_asset || 'data:,';
      byId('newsDetailImage').classList.toggle('d-none', !item.image_asset);
      byId('newsDetailTitle').textContent = item.title || '';
      byId('newsDetailAuthor').textContent = item.author || newsText.guildOfficial;
      byId('newsDetailRole').textContent = item.author_role || '';
      byId('newsDetailLocation').textContent = item.location_badge || '';
      byId('newsDetailLocationWrap').classList.toggle('d-none', !item.location_badge);
      byId('newsDetailReadTime').textContent = item.read_time || '';
      byId('newsDetailReadTimeWrap').classList.toggle('d-none', !item.read_time);
      byId('newsDetailStory').replaceChildren(
        ...String(item.full_story || item.description || '').split(/\r?\n\s*\r?\n/)
          .map(paragraph => paragraph.trim())
          .filter(Boolean)
          .map(paragraph => element('p', '', paragraph))
      );
      byId('newsDetailQuote').textContent = item.testimony || '';
      byId('newsDetailQuoteWrap').classList.toggle('d-none', !item.testimony);
      renderFacts(item);
      // Built-in sample stories have no database row to store a reaction in.
      byId('newsDetailReactions')?.classList.toggle('d-none', !item.is_database);

      modalOf('newsDetailModal').show();
    }

    byId('newsDetailEdit')?.addEventListener('click', () => {
      const newsId = openNewsId;
      byId('newsDetailModal').addEventListener('hidden.bs.modal', () => openEditNewsModal(newsId), { once: true });
      modalOf('newsDetailModal').hide();
    });
    byId('newsDetailDelete')?.addEventListener('click', () => confirmDeleteNews(openNewsId));

    document.querySelectorAll('[data-news-reaction]').forEach(button => button.addEventListener('click', async () => {
      const item = findNews(openNewsId);
      const reaction = button.dataset.newsReaction;
      button.disabled = true;
      try {
        await postNews(`${newsUrl}/${item.id}/editorial-reaction`, { reaction }, newsText.reactionFailed);
        item.reaction_metrics = { ...item.reaction_metrics, [reaction]: Number(item.reaction_metrics?.[reaction] || 0) + 1 };
        if (item.id === openNewsId) renderFacts(item);
        const { icon, title, text, button: buttonText } = newsReactions[reaction];
        showMessage(icon, title, text, buttonText);
      } catch (error) {
        showMessage('error', newsText.error, error.message);
      } finally {
        button.disabled = false;
      }
    }));

    /* Delete */
    async function confirmDeleteNews(newsId) {
      if (!await askConfirmation(newsText.deleteQuestion, findNews(newsId)?.title || '', newsText.deleteConfirm, 'danger')) return;
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = `${newsUrl}/${newsId}`;
      Object.entries({ _token: csrfToken, _method: 'DELETE' }).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.append(input);
      });
      document.body.append(form);
      form.submit();
    }

    byId('newsImportForm')?.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (await askConfirmation(newsText.importConfirm, newsText.importQuestion, newsText.importConfirm, 'primary')) this.submit();
    });

    /* Add and edit */
    const editForm = byId('newsEditForm');
    const presetSelect = byId('newsEditImagePreset');
    const imageInput = byId('newsEditCustomImage');
    const submitButton = byId('newsEditSubmitBtn');
    let previewObjectUrl = null;
    let isSavingPreset = false;

    function updateImagePreview() {
      if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
      const file = imageInput.files[0];
      previewObjectUrl = file ? URL.createObjectURL(file) : null;
      const source = previewObjectUrl || presetSelect.selectedOptions[0]?.dataset.imageUrl;
      byId('newsEditImagePreview').src = source || 'data:,';
      byId('newsEditImagePreviewWrap').classList.toggle('d-none', !source);
    }

    function openEditNewsModal(newsId) {
      if (!canUpdateNews) return;
      const item = newsId === null ? null : findNews(newsId);
      if (newsId !== null && !item) return;

      editForm.reset();
      presetSelect.querySelectorAll('[data-current]').forEach(option => option.remove());
      byId('newsEditError').classList.add('d-none');
      byId('newsImagePresetMessage').classList.add('d-none');
      byId('newsImagePresetSaveWrap').classList.toggle('d-none', !item?.is_database);
      editForm.action = item ? `${newsUrl}/${item.id}` : newsUrl;
      // Only saved stories can be refreshed in place; the others reload the page after saving.
      editForm.dataset.newsId = item?.is_database ? item.id : '';
      byId('newsEditModalTitle').textContent = item ? newsText.editNews : newsText.addNews;
      submitButton.textContent = item ? newsText.save : newsText.create;

      if (item) {
        byId('newsEditTitle').value = item.title || '';
        byId('newsEditCategory').value = item.category || '';
        byId('newsEditDateText').value = item.date_text || '';
        byId('newsEditDescription').value = item.description || '';
        byId('newsEditLocation').value = item.location_badge || '';
        byId('newsEditOrder').value = item.order ?? '';
        byId('newsEditIsActive').checked = Boolean(item.is_active ?? true);
        if (item.image_url) {
          let option = Array.from(presetSelect.options).find(candidate => candidate.value === item.image_url);
          if (!option) {
            option = element('option', '', `${newsText.currentImage}: ${item.image_url.split('/').pop()}`);
            option.value = item.image_url;
            option.dataset.current = '1';
            presetSelect.prepend(option);
          }
          if (item.image_asset) option.dataset.imageUrl = item.image_asset;
          presetSelect.value = item.image_url;
        }
      }
      updateImagePreview();
      modalOf('newsEditModal').show();
    }

    function showPresetMessage(text, color) {
      const message = byId('newsImagePresetMessage');
      message.textContent = text;
      message.className = `small mt-2 text-${color}`;
    }

    async function savePresetImage() {
      const name = byId('newsImagePresetName');
      const file = imageInput.files[0];
      if (!editForm.dataset.newsId || isSavingPreset || submitButton.disabled) return;
      if (!name.value.trim()) {
        showPresetMessage(newsText.imageNameMissing, 'danger');
        name.focus();
        return;
      }
      if (!file && presetSelect.value === '__gazette_auto__') {
        showPresetMessage(newsText.imageMissing, 'danger');
        return;
      }

      const data = new FormData();
      data.append('name', name.value.trim());
      data.append('source', presetSelect.value);
      if (file) data.append('custom_image', file);
      isSavingPreset = true;
      byId('newsImagePresetSaveBtn').disabled = true;
      submitButton.disabled = true;
      try {
        const result = await postNews(`${newsUrl}/${editForm.dataset.newsId}/image-preset`, data, newsText.imageFailed);
        const option = element('option', '', result.preset.label);
        option.value = result.preset.path;
        option.dataset.imageUrl = result.preset.url;
        presetSelect.append(option);
        showPresetMessage(result.message, 'success');
      } catch (error) {
        showPresetMessage(error.message, 'danger');
      } finally {
        isSavingPreset = false;
        byId('newsImagePresetSaveBtn').disabled = false;
        submitButton.disabled = false;
      }
    }

    // Replaces one story everywhere on the page with the markup the server renders after the edit.
    async function refreshStory(newsId) {
      const response = await fetch(newsUrl, { headers: { Accept: 'text/html' }, cache: 'no-store' });
      if (!response.ok || response.redirected) throw new Error();
      const freshPage = new DOMParser().parseFromString(await response.text(), 'text/html');

      [`.news-item-col[data-id="${newsId}"]`, `[data-pending-news-id="${newsId}"]`, `[data-featured-news-id="${newsId}"]`].forEach(selector => {
        const current = document.querySelector(selector);
        if (!current) return;
        const fresh = freshPage.querySelector(selector);
        if (!fresh) throw new Error();
        Object.assign(current.dataset, fresh.dataset);
        current.innerHTML = fresh.innerHTML;
      });
      categoryButtons.forEach(button => {
        const count = freshPage.querySelector(`#categoryFilterGroup [data-cat="${button.dataset.cat}"] .news-filter-count`);
        if (count) button.querySelector('.news-filter-count').textContent = count.textContent;
      });
      Array.from(slotSelect?.options || []).forEach(option => {
        const fresh = freshPage.querySelector(`#gazetteSlotFilter option[value="${option.value}"]`);
        if (fresh) option.textContent = fresh.textContent;
      });
      filterCards();
    }

    async function saveNews(event) {
      event.preventDefault();
      if (submitButton.disabled) return;
      const newsId = editForm.dataset.newsId;
      const errorBox = byId('newsEditError');
      const showError = text => {
        errorBox.textContent = text;
        errorBox.classList.remove('d-none');
        errorBox.scrollIntoView({ block: 'nearest' });
      };
      submitButton.disabled = true;
      errorBox.classList.add('d-none');

      let result;
      try {
        result = await postNews(editForm.action, new FormData(editForm), newsText.saveFailed);
      } catch (error) {
        showError(error.message);
        submitButton.disabled = false;
        return;
      }
      if (!newsId) {
        window.location.assign(newsUrl);
        return;
      }
      try {
        masterNewsStore[masterNewsStore.findIndex(item => Number(item.id) === Number(newsId))] = result.news;
        await refreshStory(newsId);
        submitButton.disabled = false;
        modalOf('newsEditModal').hide();
      } catch (error) {
        showError(newsText.refreshFailed);
      } finally {
        submitButton.disabled = false;
      }
    }

    if (editForm) {
      editForm.addEventListener('submit', saveNews);
      byId('newsImagePresetSaveBtn').addEventListener('click', savePresetImage);
      [presetSelect, imageInput].forEach(input => input.addEventListener('change', () => {
        updateImagePreview();
        byId('newsImagePresetMessage').classList.add('d-none');
      }));
      byId('newsImagePresetName').addEventListener('input', () => byId('newsImagePresetMessage').classList.add('d-none'));
      byId('newsImagePresetName').addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        savePresetImage();
      });
      byId('newsEditModal').addEventListener('hide.bs.modal', event => {
        if (submitButton.disabled) event.preventDefault();
      });
    }

    document.addEventListener('click', event => {
      const button = event.target.closest('[data-news-open], [data-news-edit], [data-news-delete], [data-news-create]');
      if (!button) return;
      if (button.dataset.newsOpen) openNewsDetail(button.dataset.newsOpen);
      else if (button.dataset.newsEdit) openEditNewsModal(button.dataset.newsEdit);
      else if (button.dataset.newsDelete) confirmDeleteNews(button.dataset.newsDelete);
      else openEditNewsModal(null);
    });

    /* Drag to reorder */
    const reorderUrl = newsGrid.dataset.reorderUrl;
    let draggedCard = null;

    async function saveNewsOrder() {
      const ids = Array.from(newsGrid.querySelectorAll('.news-item-col[draggable="true"]')).map(card => Number(card.dataset.id));
      try {
        await postNews(reorderUrl, { ids }, newsText.orderFailed);
      } catch (error) {
        showMessage('error', newsText.error, error.message);
      }
    }

    if (reorderUrl) {
      cards.filter(card => card.draggable).forEach(card => {
        card.addEventListener('dragstart', event => {
          draggedCard = card;
          card.classList.add('news-item-col--dragging');
          event.dataTransfer.effectAllowed = 'move';
          event.dataTransfer.setData('text/plain', card.dataset.id);
        });
        card.addEventListener('dragend', () => {
          cards.forEach(other => other.classList.remove('news-item-col--dragging', 'news-item-col--drag-over'));
          draggedCard = null;
        });
        card.addEventListener('dragover', event => {
          if (!draggedCard || draggedCard === card) return;
          event.preventDefault();
          card.classList.add('news-item-col--drag-over');
        });
        card.addEventListener('dragleave', () => card.classList.remove('news-item-col--drag-over'));
        card.addEventListener('drop', event => {
          if (!draggedCard || draggedCard === card) return;
          event.preventDefault();
          const isMovingDown = draggedCard.compareDocumentPosition(card) & Node.DOCUMENT_POSITION_FOLLOWING;
          card[isMovingDown ? 'after' : 'before'](draggedCard);
          saveNewsOrder();
        });
      });
    }

    /* Tavern whisper */
    const typeButtons = Array.from(document.querySelectorAll('#whisperTypePicker [data-type]'));
    typeButtons.forEach(button => button.addEventListener('click', () => {
      typeButtons.forEach(other => {
        other.classList.toggle('is-selected', other === button);
        other.setAttribute('aria-checked', String(other === button));
      });
      byId('whisperNewsType').value = button.dataset.type;
    }));

    byId('whisperForm').addEventListener('submit', async event => {
      event.preventDefault();
      const sendButton = byId('btnSubmitWhisper');
      const errorBox = byId('whisperError');
      if (sendButton.disabled) return;
      sendButton.disabled = true;
      errorBox.classList.add('d-none');
      try {
        const result = await postNews(newsWhisperUrl, {
          title: byId('whisperSubject').value.trim(),
          news_type: byId('whisperNewsType').value,
          description: byId('whisperMessage').value.trim(),
          gazette_issue_id: newsWhisperIssueId,
          anonymous: byId('anonymousWhisperCheck').checked,
        }, newsText.whisperFailed);
        modalOf('whisperTipModal').hide();
        await showMessage('success', newsText.whisperReceived, result.message);
        window.location.reload();
      } catch (error) {
        errorBox.textContent = error.message;
        errorBox.classList.remove('d-none');
        errorBox.scrollIntoView({ block: 'nearest' });
      } finally {
        sendButton.disabled = false;
      }
    });

    /* Links such as #news-12 open that story */
    function openNewsFromHash() {
      const match = window.location.hash.match(/^#news-(\d+)$/);
      if (match) openNewsDetail(match[1]);
    }
    window.addEventListener('hashchange', openNewsFromHash);
    openNewsFromHash();
  });
</script>
@endsection
