@php
$configData = \App\ValiantShade\Helpers\Helpers::appClasses();
@endphp

@extends('valiant-shade.layouts/layoutMaster')

@section('title', 'Dashboard - Analytics')

@section('vendor-style')
@vite(['resources/valiant-shade/assets/vendor/libs/apex-charts/apex-charts.scss',
'resources/valiant-shade/assets/vendor/libs/swiper/swiper.scss'], 'static/valiant-shade/build')
@endsection
@section('page-style')
@vite('resources/valiant-shade/assets/vendor/scss/pages/cards-advance.scss', 'static/valiant-shade/build')
<style>
  /* News & Chronicles Slider - Enlarged Hero Presentation */
  .guild-news-swiper {
    border-radius: var(--bs-border-radius);
    overflow: hidden;
    position: relative;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
    background-color: #0b1120;
    min-height: 380px;
  }
  .guild-news-swiper .swiper-slide {
    white-space: normal !important;
    position: relative;
    min-height: 380px;
    padding: 0 !important;
    overflow: hidden;
  }
  .guild-news-slide-bg {
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center;
    transform: scale(1);
    transition: transform 1.2s cubic-bezier(0.25, 0.8, 0.25, 1);
    z-index: 1;
  }
  .guild-news-swiper:hover .guild-news-slide-bg {
    transform: scale(1.04);
  }
  .guild-news-slide-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, rgba(11, 17, 32, 0.98) 0%, rgba(11, 17, 32, 0.88) 45%, rgba(11, 17, 32, 0.45) 100%),
                linear-gradient(to top, rgba(11, 17, 32, 0.95) 0%, rgba(11, 17, 32, 0.2) 60%, transparent 100%);
    z-index: 2;
  }
  .guild-news-slide-content {
    position: relative;
    z-index: 3;
    padding: 2.25rem 2.5rem;
    min-height: 380px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
  }
  .guild-stat-card {
    background: rgba(15, 23, 42, 0.75);
    border: 1px solid rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-radius: 12px;
    padding: 0.85rem 1.1rem;
    transition: all 0.25s ease;
  }
  .guild-stat-card:hover {
    background: rgba(30, 41, 59, 0.9);
    border-color: rgba(255, 255, 255, 0.35);
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
  }
  .guild-news-nav-btn {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: rgba(15, 23, 42, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.25);
    backdrop-filter: blur(8px);
    color: #ffffff !important;
    opacity: 0;
    transition: all 0.25s ease;
    top: 50%;
    transform: translateY(-50%);
    z-index: 10;
  }
  .guild-news-swiper:hover .guild-news-nav-btn {
    opacity: 0.9;
  }
  .guild-news-nav-btn:hover {
    opacity: 1 !important;
    background: rgba(15, 23, 42, 0.95);
    border-color: rgba(255, 255, 255, 0.6);
    color: #fbbf24 !important;
    box-shadow: 0 0 16px rgba(251, 191, 36, 0.45);
  }
  .guild-news-nav-btn::after {
    font-size: 14px !important;
    font-weight: 800;
  }
  .guild-news-swiper .swiper-pagination-bullets {
    inset-block: auto 1.5rem;
    inset-inline: auto 2.5rem;
    text-align: end;
    z-index: 10;
  }
  .guild-news-swiper .swiper-pagination-bullet {
    background: rgba(255, 255, 255, 0.4) !important;
    width: 9px;
    height: 9px;
    opacity: 1 !important;
    transition: all 0.3s ease;
  }
  .guild-news-swiper .swiper-pagination-bullet-active {
    background: #7367f0 !important;
    width: 26px;
    border-radius: 5px;
    box-shadow: 0 0 10px rgba(115, 103, 240, 0.7);
  }
  .guild-news-tag-badge {
    background: rgba(15, 23, 42, 0.85) !important;
    border: 1px solid rgba(255, 255, 255, 0.25) !important;
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: #ffffff !important;
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.2px;
    padding: 0.32rem 0.75rem !important;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
  }
  .guild-news-tag-badge .guild-news-tag-text {
    color: #ffffff !important;
    font-weight: 600;
  }
</style>
@endsection
@section('vendor-script')
@vite(['resources/valiant-shade/assets/vendor/libs/apex-charts/apexcharts.js',
'resources/valiant-shade/assets/vendor/libs/swiper/swiper.js'], 'static/valiant-shade/build')
@endsection

@section('page-script')
@vite('resources/valiant-shade/assets/js/dashboards-analytics.js', 'static/valiant-shade/build')
@endsection

@section('content')
<div class="row g-6">
  <!-- Guild News & Chronicles Slider (Enlarged Hero Banner) -->
  <div class="col-12">
    <div class="swiper-container swiper-container-horizontal swiper guild-news-swiper card w-100 border-0"
      id="swiper-with-pagination-cards">

      <div class="swiper-wrapper">
        @forelse($news as $newsItem)
        <div class="swiper-slide" data-swiper-autoplay="10000">
          <div class="guild-news-slide-bg" style="background-image: url('{{ $newsItem->image_asset }}');"></div>
          <div class="guild-news-slide-overlay"></div>
          <div class="guild-news-slide-content">
            <!-- Header Badges Row -->
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
              <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-{{ $newsItem->badge_color ?? 'primary' }} text-white fw-bold px-3 py-1_5 rounded-pill shadow-sm" style="font-size: 0.82rem;">
                  <i class="{{ $newsItem->category_icon ?: 'icon-base ti tabler-trophy' }} me-1"></i> {{ __($newsItem->category) }}
                </span>
                @if($newsItem->tag)
                <span class="guild-news-tag-badge py-1 px-2_5">
                  <i class="{{ $newsItem->tag_icon ?: 'icon-base ti tabler-sparkles' }} me-1 text-{{ $newsItem->badge_color ?? 'warning' }}"></i>
                  <span class="guild-news-tag-text">{{ __($newsItem->tag) }}</span>
                </span>
                @endif
                @if(!empty($newsItem->location_badge))
                <span class="badge bg-dark bg-opacity-75 text-white-50 border border-secondary border-opacity-25 px-2_5 py-1" style="font-size: 0.75rem;">
                  <i class="icon-base ti tabler-map-pin me-1 text-danger"></i> {{ __($newsItem->location_badge) }}
                </span>
                @endif
              </div>

              @if(!empty($newsItem->date_text))
              <div class="text-white-50 small d-flex align-items-center gap-1 bg-dark bg-opacity-50 px-3 py-1 rounded-pill border border-secondary border-opacity-25" style="font-size: 0.78rem;">
                <i class="icon-base ti tabler-clock text-warning"></i>
                <span>{{ __($newsItem->date_text) }}</span>
              </div>
              @endif
            </div>

            <!-- Two-Column Hero Layout -->
            <div class="row g-4 align-items-center my-auto py-2">
              <!-- Left: Title, Description, Meta & Action CTA -->
              <div class="col-xl-7 col-lg-8 col-12">
                <h3 class="text-white fw-bold mb-3 fs-3" style="text-shadow: 0 2px 10px rgba(0,0,0,0.85); line-height: 1.3;">
                  {{ __($newsItem->title) }}
                </h3>
                <p class="text-white text-opacity-85 mb-4" style="line-height: 1.65; font-size: 0.95rem; max-width: 95%;">
                  {{ __($newsItem->description) }}
                </p>

                <div class="d-flex align-items-center gap-3 flex-wrap pt-1">
                  @if(!empty($newsItem->button_text))
                  <a href="{{ $newsItem->button_url ? url($newsItem->button_url) : 'javascript:void(0);' }}" class="btn btn-{{ $newsItem->button_color ?? 'primary' }} d-inline-flex align-items-center gap-2 shadow px-4 py-2 fw-semibold" style="font-size: 0.88rem; border-radius: 8px;">
                    <i class="{{ $newsItem->button_icon ?: 'icon-base ti tabler-file-text' }} fs-5"></i>
                    <span>{{ __($newsItem->button_text) }}</span>
                  </a>
                  @endif
                  @if(!empty($newsItem->author))
                  <span class="text-white-50 small d-inline-flex align-items-center gap-1_5" style="font-size: 0.8rem;">
                    <i class="icon-base ti tabler-feather text-info"></i> {{ __($newsItem->author) }}
                    @if(!empty($newsItem->author_role))
                    <span class="text-white-50">• {{ __($newsItem->author_role) }}</span>
                    @endif
                  </span>
                  @endif
                </div>
              </div>

              <!-- Right: Rich Stat Cards (Dossier Panel) -->
              <div class="col-xl-5 col-lg-4 col-12">
                @if(!empty($newsItem->stats) && is_array($newsItem->stats))
                <div class="row g-3">
                  @foreach(array_slice($newsItem->stats, 0, 4) as $stat)
                  <div class="col-sm-6 col-12">
                    <div class="guild-stat-card">
                      <div class="text-white-50 small text-truncate mb-1" style="font-size: 0.78rem;">{{ __($stat['label'] ?? '') }}</div>
                      <div class="{{ $stat['color'] ?? 'text-warning' }} fw-bold font-monospace" style="font-size: 1.15rem; letter-spacing: -0.3px;">{{ $stat['value'] ?? '' }}</div>
                    </div>
                  </div>
                  @endforeach
                </div>
                @endif
              </div>
            </div>

            <!-- Bottom Spacer / Subtle Meta -->
            <div class="d-flex align-items-center justify-content-between pt-2">
              <span class="text-white-50 small" style="font-size: 0.75rem;">
                <i class="icon-base ti tabler-shield-check text-success me-1"></i>{{ __('Valiant Shade Guild Archive & Intelligence Bulletin') }}
              </span>
            </div>
          </div>
        </div>
        @empty
        <!-- Fallback if no news items -->
        <div class="swiper-slide" data-swiper-autoplay="10000">
          <div class="guild-news-slide-bg" style="background-image: url('{{ \App\ValiantShade\Support\WebpImage::asset('static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg') }}');"></div>
          <div class="guild-news-slide-overlay"></div>
          <div class="guild-news-slide-content">
            <div>
              <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
                <span class="badge bg-warning text-dark fw-bold px-3 py-2 fs-6"><i class="icon-base ti tabler-trophy me-1"></i> {{ __('Expedition Victory') }}</span>
              </div>
              <h3 class="text-white fw-bold mb-2 fs-3">{{ __('Dragon Peak and Ancient Ruins Conquest Completed!') }}</h3>
              <p class="text-white-50 mb-3" style="font-size: 0.95rem;">{{ __('Our veteran scout unit brought down the Ancient Dragon Ignis.') }}</p>
            </div>
          </div>
        </div>
        @endforelse
      </div>
      <div class="swiper-pagination"></div>
      <div class="swiper-button-prev guild-news-nav-btn"></div>
      <div class="swiper-button-next guild-news-nav-btn"></div>
    </div>
  </div>
  <!--/ Guild News & Chronicles Slider -->

  <!-- Guild Inventory 30-Day Real Chart -->
  <div class="col-xxl-6 col-xl-6 col-12 d-flex flex-column">
    <div class="card h-100 w-100 shadow-sm border-0">
      <div class="card-header pb-2 border-bottom border-secondary border-opacity-10">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-primary p-2 rounded-3"><i class="icon-base ti tabler-package-import icon-md"></i></span>
            <div>
              <h5 class="mb-0 card-title fw-bold fs-6">{{ __('Guild Inventory') }}</h5>
              <small class="text-body-secondary">{{ __('Current Inventory Value') }}</small>
            </div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-primary font-monospace px-3 py-1_5" style="font-size: 0.78rem;">
              <i class="icon-base ti tabler-boxes me-1"></i>{{ $currentInventoryCount ?? 0 }} {{ __('Items') }}
            </span>
            <span class="badge bg-label-info font-monospace px-3 py-1_5" style="font-size: 0.78rem;">
              <i class="icon-base ti tabler-calendar-stats me-1"></i>30 {{ __('Days') }}
            </span>
          </div>
        </div>

        <div class="d-flex align-items-baseline justify-content-between flex-wrap gap-2 pt-1">
          <div>
            <h2 class="mb-0 fw-bold text-heading font-monospace">{{ number_format($currentInventorySp ?? 0, 0) }} <span class="fs-6 text-body-secondary fw-normal">SP</span></h2>
            <div class="text-warning fw-semibold font-monospace small mt-0_5">
              <i class="icon-base ti tabler-coin me-1"></i>~{{ number_format($currentInventoryGp ?? 0, 1) }} GP {{ __('(Gold Value)') }}
            </div>
          </div>
          <div class="text-end">
            <small class="text-body-secondary d-block">{{ __('Market Sale (50%)') }}</small>
            <strong class="text-heading font-monospace fs-6">~{{ number_format($currentInventoryMarketGp ?? 0, 0) }} GP</strong>
          </div>
        </div>
      </div>

      <div class="card-body px-3 pt-3 pb-2 d-flex flex-column justify-content-between">
        <!-- 30-Day Real ApexChart -->
        <div id="guildInventory30DayChart"
          data-dates="{{ json_encode($chartDates ?? []) }}"
          data-daily-sp="{{ json_encode($inventoryDailySp ?? []) }}"
          data-daily-gp="{{ json_encode($inventoryDailyGp ?? []) }}"
          data-cumulative-sp="{{ json_encode($inventoryCumulativeSp ?? []) }}"
          data-series-name="{{ __('Inventory Inflow (SP)') }}">
        </div>

        <div class="px-3 pt-3 border-top mx-1 d-flex align-items-center justify-content-between flex-wrap gap-2 small text-body-secondary mt-auto">
          <span><i class="icon-base ti tabler-chart-line text-primary me-1"></i>{{ __('30-Day Total Inflow') }}: <strong class="text-heading font-monospace">{{ number_format($inventoryLast30Sp ?? 0, 0) }} SP</strong></span>
          <span><i class="icon-base ti tabler-scale text-warning me-1"></i>{{ __('Market Value (50%)') }}: <strong class="text-warning font-monospace">~{{ number_format($inventoryLast30MarketGp ?? 0, 0) }} GP</strong></span>
          <span><i class="icon-base ti tabler-package text-info me-1"></i>{{ __('Total Items') }}: <strong class="text-primary font-monospace">{{ $inventoryLast30Count ?? 0 }}</strong></span>
        </div>
      </div>
    </div>
  </div>
  <!--/ Guild Inventory 30-Day Real Chart -->

  <!-- Vault Cash 30-Day Real Chart -->
  <div class="col-xxl-6 col-xl-6 col-12 d-flex flex-column">
    <div class="card h-100 w-100 shadow-sm border-0">
      <div class="card-header pb-2 border-bottom border-secondary border-opacity-10">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-warning p-2 rounded-3"><i class="icon-base ti tabler-building-bank icon-md"></i></span>
            <div>
              <h5 class="fw-bold fs-6 text-heading mb-0">{{ __('Vault Cash') }}</h5>
              <small class="text-body-secondary">{{ __('Last 30-Day Vault Reserve & Cash Flow') }}</small>
            </div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span class="badge bg-label-success font-monospace px-3 py-1_5" style="font-size: 0.78rem;">
              <i class="icon-base ti tabler-shield-check me-1"></i>{{ __('100% Active Liquid') }}
            </span>
            <span class="badge bg-label-warning font-monospace px-3 py-1_5" style="font-size: 0.78rem;">
              <i class="icon-base ti tabler-building-bank me-1"></i>{{ __('Guild Vault') }}
            </span>
          </div>
        </div>

        <div class="d-flex align-items-baseline justify-content-between flex-wrap gap-2 pt-1">
          <div>
            <h2 class="card-title mb-0 fw-bold text-heading font-monospace">{{ number_format($vaultCashSp ?? 0, 2) }} <span class="fs-6 text-body-secondary fw-normal">SP</span></h2>
            <div class="text-warning fw-semibold font-monospace small mt-0_5">
              <i class="icon-base ti tabler-coins me-1"></i>~{{ number_format($vaultCashGp ?? 0, 1) }} GP {{ __('(Gold Equivalent)') }}
            </div>
          </div>
          <div class="text-end">
            <small class="text-body-secondary d-block">{{ __('Physical Silver (SP)') }}</small>
            <strong class="text-info font-monospace fs-6">{{ number_format($vaultCashSp ?? 0, 2) }} SP</strong>
          </div>
        </div>
      </div>

      <div class="card-body px-3 pt-3 pb-2 d-flex flex-column justify-content-between">
        <!-- 30-Day Real ApexChart -->
        <div id="vaultCash30DayChart"
          data-dates="{{ json_encode($chartDates ?? []) }}"
          data-daily-sp="{{ json_encode($vaultDailySp ?? []) }}"
          data-daily-gp="{{ json_encode($vaultDailyGp ?? []) }}"
          data-series-name="{{ __('Vault Reserve (SP)') }}">
        </div>

        <div class="px-3 pt-3 border-top mx-1 mt-auto">
          <div class="row align-items-center g-2 p-2_5 rounded-3 bg-label-secondary bg-opacity-10 border border-secondary border-opacity-10 mb-2">
            <div class="col-6">
              <div class="d-flex gap-1_5 align-items-center mb-0_5">
                <span class="badge bg-label-warning p-1 rounded"><i class="icon-base ti tabler-coin icon-xs"></i></span>
                <span class="small fw-semibold">{{ __('Gold (GP)') }}</span>
              </div>
              <h4 class="mb-0 font-monospace text-warning fw-bold fs-5">{{ number_format($vaultCashGp ?? 0, 0) }}</h4>
              <small class="text-body-secondary" style="font-size: 0.72rem;">1 GP = 10 SP {{ __('(Gold Equivalent)') }}</small>
            </div>
            <div class="col-6 text-end">
              <div class="d-flex gap-1_5 justify-content-end align-items-center mb-0_5">
                <span class="small fw-semibold">{{ __('Silver (SP)') }}</span>
                <span class="badge bg-label-info p-1 rounded"><i class="icon-base ti tabler-coins icon-xs"></i></span>
              </div>
              <h4 class="mb-0 font-monospace text-info fw-bold fs-5">{{ number_format($vaultCashSp ?? 0, 2) }}</h4>
              <small class="text-body-secondary" style="font-size: 0.72rem;">{{ __('Physical Liquid Vault') }}</small>
            </div>
          </div>

          <div class="d-flex justify-content-between text-body-secondary small mb-1" style="font-size: 0.74rem;">
            <span class="d-flex align-items-center gap-1"><i class="icon-base ti tabler-shield-check text-success icon-xs"></i>{{ __('Liquid Vault Reserve') }}</span>
            <span class="fw-bold text-success font-monospace">{{ __('100% Secure Reserve') }}</span>
          </div>
          <div class="progress w-100" style="height: 6px; border-radius: 4px;">
            <div class="progress-bar bg-warning" style="width: 50%" role="progressbar" title="{{ __('Gold Reserve') }}"></div>
            <div class="progress-bar bg-info" style="width: 50%" role="progressbar" title="{{ __('Silver Reserve') }}"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!--/ Vault Cash 30-Day Real Chart -->

  @php
    $dashFmt = fn ($value) => number_format((float) $value, fmod((float) $value, 1) == 0.0 ? 0 : 2, ',', '.');
    $dashKind = [
        'quest' => ['tabler-sword', 'success', __('Quest')],
        'guild_income' => ['tabler-trending-up', 'info', __('Income')],
        'guild_expense' => ['tabler-trending-down', 'warning', __('Expense')],
        'hero_cashout' => ['tabler-user-dollar', 'secondary', __('Hero cashout')],
    ];
    $dashStatus = [
        'pending' => ['bg-label-warning', __('Waiting')],
        'approved' => ['bg-label-success', __('Approved')],
        'rejected' => ['bg-label-danger', __('Rejected')],
    ];
  @endphp

  @if($isStaff)
  <!-- Waiting for the staff -->
  <div class="col-12 col-xl-4 col-md-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <div class="card-title mb-0">
          <h5 class="mb-1">{{ __('Waiting for you') }}</h5>
          <p class="card-subtitle mb-0">{{ __('Admins and bailiffs') }}</p>
        </div>
        <span class="badge {{ $pendingSpellRequests->count() + $treasurySummary['heroes_unpaid_count'] + $unpaidDues ? 'bg-danger' : 'bg-label-success' }}">
          {{ $pendingSpellRequests->count() + $treasurySummary['heroes_unpaid_count'] + $unpaidDues }}
        </span>
      </div>
      <div class="card-body">
        <ul class="list-unstyled mb-0">
          <li class="d-flex align-items-center mb-4">
            <span class="avatar avatar-sm me-3"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-wand icon-18px"></i></span></span>
            <a href="{{ route('valiant-shade.pages-spellbook', ['tab' => 'requests']) }}" class="flex-grow-1 text-heading">{{ __('Spell requests') }}</a>
            <span class="fw-medium">{{ $pendingSpellRequests->count() }}</span>
          </li>
          <li class="d-flex align-items-center mb-4">
            <span class="avatar avatar-sm me-3"><span class="avatar-initial rounded bg-label-warning"><i class="icon-base ti tabler-user-dollar icon-18px"></i></span></span>
            <a href="{{ route('valiant-shade.pages-treasury', ['tab' => 'hero_cashout']) }}" class="flex-grow-1 text-heading">{{ __('Unpaid cashouts') }}</a>
            <span class="fw-medium">{{ $treasurySummary['heroes_unpaid_count'] }} <small class="text-body-secondary">({{ $dashFmt($treasurySummary['heroes_unpaid']) }} SP)</small></span>
          </li>
          <li class="d-flex align-items-center mb-4">
            <span class="avatar avatar-sm me-3"><span class="avatar-initial rounded bg-label-info"><i class="icon-base ti tabler-user-question icon-18px"></i></span></span>
            <a href="{{ route('valiant-shade.pages-treasury', ['tab' => 'dues']) }}" class="flex-grow-1 text-heading">{{ __('Payments to unregistered players') }}</a>
            <span class="fw-medium">{{ $unpaidDues }}</span>
          </li>
        </ul>
        @if($pendingSpellRequests->isNotEmpty())
          <hr class="my-4">
          <ul class="list-unstyled mb-0">
            @foreach($pendingSpellRequests->take(5) as $spellRequest)
              <li class="mb-3">
                <div class="d-flex justify-content-between gap-2">
                  <span class="text-heading text-truncate">{{ $spellRequest->spell?->name }} <small class="text-body-secondary">Lv{{ $spellRequest->spell?->level }}</small></span>
                  <span class="badge {{ $spellRequest->type === 'add' ? 'bg-label-info' : 'bg-label-primary' }}">{{ $spellRequest->type === 'add' ? __('Add to the book') : __('Learn') }}</span>
                </div>
                <small class="text-body-secondary">{{ $spellRequest->character_name ?? ($spellRequest->user?->display_name ?? '–') }} · {{ $spellRequest->created_at?->diffForHumans() }}</small>
              </li>
            @endforeach
          </ul>
        @endif
      </div>
    </div>
  </div>
  @endif

  <!-- Guild treasury -->
  <div class="col-12 {{ $isStaff ? 'col-xl-4' : 'col-xl-6' }} col-md-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <div class="card-title mb-0">
          <h5 class="mb-1">{{ __('Guild Treasury') }}</h5>
          <p class="card-subtitle mb-0">{{ __(':amount SP daily upkeep', ['amount' => $dashFmt($treasurySummary['daily_upkeep'])]) }}</p>
        </div>
        <a href="{{ route('valiant-shade.pages-treasury') }}" class="btn btn-sm btn-label-primary">{{ __('Open') }}</a>
      </div>
      <div class="card-body">
        <div class="d-flex align-items-end gap-2 mb-1">
          <h3 class="mb-0 font-monospace {{ $treasurySummary['balance'] < 0 ? 'text-danger' : 'text-heading' }}">{{ $dashFmt($treasurySummary['balance']) }}</h3>
          <span class="text-body-secondary mb-1">SP</span>
        </div>
        @if($treasuryMonth)
          <small class="text-body-secondary d-block mb-4">
            {{ __(':month net: :amount SP', ['month' => $treasuryMonth['label'], 'amount' => $dashFmt($treasuryMonth['net'])]) }}
          </small>
        @endif
        <ul class="list-unstyled mb-0">
          @forelse($recentTreasury as $treasuryEntry)
            @php [$icon, $color, $label] = $dashKind[$treasuryEntry->kind] ?? ['tabler-coin', 'secondary', $treasuryEntry->kind]; $signed = $treasuryEntry->signedAmount(); @endphp
            <li class="d-flex align-items-center mb-3">
              <span class="avatar avatar-sm me-3"><span class="avatar-initial rounded bg-label-{{ $color }}"><i class="icon-base ti {{ $icon }} icon-18px"></i></span></span>
              <div class="flex-grow-1 min-w-0">
                <div class="text-heading text-truncate">{{ $treasuryEntry->description ?? $label }}</div>
                <small class="text-body-secondary">{{ $label }} · {{ $treasuryEntry->entry_date?->format('d.m.Y') ?? $treasuryEntry->period }}</small>
              </div>
              <span class="ms-2 font-monospace text-nowrap {{ $signed < 0 ? 'text-danger' : 'text-success' }}">{{ $signed < 0 ? '−' : '+' }}{{ $dashFmt(abs($signed)) }}</span>
            </li>
          @empty
            <li class="text-body-secondary">{{ __('Nothing recorded yet.') }}</li>
          @endforelse
        </ul>
      </div>
    </div>
  </div>

  <!-- Spellbook -->
  <div class="col-12 {{ $isStaff ? 'col-xl-4' : 'col-xl-6' }} col-md-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <div class="card-title mb-0">
          <h5 class="mb-1">{{ __('Guild Spellbook') }}</h5>
          <p class="card-subtitle mb-0">{{ __(':count spells in the book', ['count' => $spellCount]) }}</p>
        </div>
        <a href="{{ route('valiant-shade.pages-spellbook') }}" class="btn btn-sm btn-label-primary">{{ __('Open') }}</a>
      </div>
      <div class="card-body">
        <h6 class="mb-3">{{ __('My requests') }}</h6>
        <ul class="list-unstyled mb-0">
          @forelse($mySpellRequests as $spellRequest)
            <li class="d-flex justify-content-between align-items-center mb-3 gap-2">
              <div class="min-w-0">
                <div class="text-heading text-truncate">{{ $spellRequest->spell?->name }} <small class="text-body-secondary">Lv{{ $spellRequest->spell?->level }}</small></div>
                <small class="text-body-secondary">{{ $spellRequest->type === 'add' ? __('Add to the book') : __('Learn') }} · {{ $spellRequest->created_at?->diffForHumans() }}</small>
              </div>
              <span class="badge {{ $dashStatus[$spellRequest->status][0] ?? 'bg-label-secondary' }}">{{ $dashStatus[$spellRequest->status][1] ?? $spellRequest->status }}</span>
            </li>
          @empty
            <li class="text-body-secondary mb-3">{{ __('You have not sent any requests yet.') }}</li>
            <li><a href="{{ route('valiant-shade.pages-spellbook') }}" class="btn btn-sm btn-primary"><i class="icon-base ti tabler-wand icon-sm me-1"></i>{{ __('Browse the spellbook') }}</a></li>
          @endforelse
        </ul>
      </div>
    </div>
  </div>
</div>
@endsection