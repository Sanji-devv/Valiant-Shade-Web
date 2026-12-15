@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('Quest Reports') . ' - Valiant Shade')

@section('vendor-style')
@vite([
  'resources/valiant-shade/assets/vendor/libs/animate-css/animate.scss',
  'resources/valiant-shade/assets/vendor/libs/sweetalert2/sweetalert2.scss'
], 'static/valiant-shade/build')
<style>
  /* Colour is kept for the quest name, its outcome and the XP per player */
  .quest-reports-page,
  .quest-report-editor {
    --tone-primary: color-mix(in srgb, var(--bs-primary) 82%, var(--bs-heading-color));
    --tone-gold: color-mix(in srgb, #f59e0b 74%, var(--bs-heading-color));
    --tone-success: color-mix(in srgb, var(--bs-success) 74%, var(--bs-heading-color));
    --tone-danger: color-mix(in srgb, var(--bs-danger) 84%, var(--bs-heading-color));
  }
  .tone-gold { --tone: var(--tone-gold); --tone-base: #f59e0b; }
  .tone-success { --tone: var(--tone-success); --tone-base: var(--bs-success); }
  .tone-danger { --tone: var(--tone-danger); --tone-base: var(--bs-danger); }

  .tone-icon {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 2.75rem;
    height: 2.75rem;
    border-radius: var(--bs-border-radius-lg);
    background: rgba(var(--bs-secondary-rgb), 0.14);
    color: var(--bs-secondary-color);
  }
  .rl-quest .tone-icon { width: 2.25rem; height: 2.25rem; border-radius: var(--bs-border-radius); }
  .tone-pill {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 0.1875rem;
    padding: 0.0625rem 0.4375rem;
    border: 1px solid color-mix(in srgb, var(--tone-base) 42%, transparent);
    border-radius: var(--bs-border-radius-sm);
    background: color-mix(in srgb, var(--tone-base) 15%, transparent);
    color: var(--tone);
    font-size: 0.8125rem;
    font-weight: 600;
  }
  .tone-pill i { font-size: 0.875rem; }

  /* Reports list */
  .reports-tabs { gap: 0 1.5rem; border-bottom: 1px solid var(--bs-border-color); }
  .reports-tabs .nav-link { padding: 0.625rem 0; border-bottom: 2px solid transparent; border-radius: 0; color: var(--bs-body-color); white-space: nowrap; }
  .reports-tabs .nav-link:hover { color: var(--bs-heading-color); }
  .reports-tabs .nav-link.active { border-bottom-color: var(--bs-primary); color: var(--bs-heading-color); font-weight: 500; }
  .reports-filters { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; padding: 1.5rem; }
  .reports-filter-search { display: flex; gap: 1rem; }
  .reports-filter-fields { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
  .reports-filter-halves { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
  .reports-filters .form-control,
  .reports-filters .form-select,
  .reports-filters .input-group-text,
  .reports-segment { height: 2.625rem; }
  .reports-density { width: 2.625rem; height: 2.625rem; flex-shrink: 0; }
  .reports-field { position: relative; }
  .reports-field i { position: absolute; inset-block: 0; inset-inline-start: 0.875rem; margin-block: auto; color: var(--bs-secondary-color); pointer-events: none; }
  .reports-field .form-select { padding-inline-start: 2.75rem; text-overflow: ellipsis; }
  .reports-dates label { display: flex; align-items: center; gap: 1rem; }
  .reports-dates span { flex: 0 0 4.5rem; }
  .reports-segment {
    display: flex;
    gap: 0.25rem;
    padding: 0.25rem;
    border-radius: var(--bs-border-radius);
    background: var(--bs-body-bg);
  }
  .reports-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.75rem;
    min-height: 2rem;
    margin: -0.5rem 1.5rem 1rem;
    color: var(--bs-heading-color);
    font-variant-numeric: tabular-nums;
  }
  #reportsSummaryText:empty { display: none; }
  #reportsSummaryText:empty + .btn { margin-inline-start: -0.75rem; }
  .reports-character {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    padding: 0.1875rem 0.375rem 0.1875rem 0.625rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
  }
  .btn-clear-character { display: inline-flex; padding: 0.125rem; border: 0; background: none; color: var(--bs-secondary-color); }
  .btn-clear-character:hover { color: var(--bs-heading-color); }
  .filter-pill-btn {
    flex: 1 1 0;
    padding: 0 0.5rem;
    border: 0;
    border-radius: var(--bs-border-radius-sm);
    background: transparent;
    color: var(--bs-body-color);
    white-space: nowrap;
  }
  .filter-pill-btn span { margin-inline-start: 0.25rem; color: var(--bs-secondary-color); font-variant-numeric: tabular-nums; }
  .filter-pill-btn:hover { color: var(--bs-heading-color); }
  .filter-pill-btn.active { background: var(--bs-paper-bg, var(--bs-card-bg)); color: var(--bs-heading-color); font-weight: 600; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.16); }
  .filter-pill-btn.active span { font-weight: 400; }
  .filter-pill-btn:focus-visible,
  .rl-name:focus-visible,
  .btn-clear-character:focus-visible,
  .rl-title:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
  .reports-search { flex: 1 1 14rem; width: auto; }
  .reports-search:has(> .d-none) .form-control {
    border-inline-end: var(--bs-border-width) solid color-mix(in sRGB, var(--bs-base-color, var(--bs-heading-color)) 22%, var(--bs-paper-bg, var(--bs-card-bg))) !important;
    border-start-end-radius: var(--bs-border-radius) !important;
    border-end-end-radius: var(--bs-border-radius) !important;
  }
  .reports-search:focus-within:has(> .d-none) .form-control { border-inline-end-color: var(--bs-primary) !important; }
  .reports-list-table { table-layout: fixed; font-variant-numeric: tabular-nums; }
  .rl-col-date { width: 6.75rem; }
  .rl-col-level { width: 4.5rem; }
  .rl-col-party { width: 14%; }
  .rl-col-total, .rl-col-avg { width: 6rem; }
  .rl-col-cuts { width: 9.75rem; }
  .rl-col-actions { width: 6rem; }
  /* Wide enough for every column: the page scrolls, so the headings can stay under the navbar */
  @media (min-width: 1320px) {
    #reportsTableWrap { overflow: visible; }
    .reports-list-table { border-collapse: separate; border-spacing: 0; }
    .reports-compact .rl-col-cuts { width: 6rem; }
    .reports-compact .rl-col-party { width: 11%; }
    .reports-list-table thead th {
      position: sticky;
      top: 3.9375rem;
      z-index: 2;
    }
    .reports-compact .reports-list-table td { padding-block: 0.25rem; }
    .reports-compact .rl-quest .tone-icon,
    .reports-compact .reports-list-table .rl-sub { display: none; }
    .reports-compact .rl-quest-inner > div { display: flex; flex: 1 1 auto; align-items: center; justify-content: space-between; gap: 0.5rem; }
    .reports-compact .rl-title { display: block; flex: 0 1 auto; min-width: 0; text-overflow: ellipsis; white-space: nowrap; }
    .reports-compact .rl-tags { flex-shrink: 0; margin: 0; }
    .reports-compact .rl-actions .btn { width: 2rem; height: 2rem; }
    .reports-list-table > :not(caption) > * > :not(:first-child):not(:last-child) { padding-inline: 0.5rem; }
  }
  .reports-list-table thead th,
  #guildRanksTable thead th {
    border-block: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
  }
  .reports-list-table th,
  .reports-list-table td { padding: 0.75rem 0.625rem; white-space: nowrap; }
  .reports-list-table th:first-child,
  .reports-list-table td:first-child { padding-inline-start: 1.5rem; }
  .reports-list-table th:last-child,
  .reports-list-table td:last-child { padding-inline-end: 1rem; }
  .reports-list-table tbody tr[data-id] { cursor: pointer; }
  .reports-list-table tbody tr[data-id]:hover { background: rgba(var(--bs-secondary-rgb), 0.08); }
  .rl-quest-inner { display: flex; align-items: center; gap: 0.75rem; }
  .quest-reports-page .min-w-0,
  .quest-report-editor .min-w-0 { min-width: 0; }
  .rl-title {
    max-width: 100%;
    padding: 0;
    overflow: hidden;
    border: 0;
    background: none;
    color: var(--tone-primary);
    font-weight: 600;
    text-align: start;
    white-space: normal;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
  }
  .reports-list-table tr:hover .rl-title { text-decoration: underline; text-underline-offset: 0.2em; }
  .rl-sub { display: block; overflow: hidden; color: var(--bs-secondary-color); text-overflow: ellipsis; }
  .rl-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 0.25rem 0.375rem; margin-top: 0.25rem; }
  .rl-tags .rl-sub { flex: 1 1 6rem; min-width: 0; }
  .rl-reporter { display: block; overflow: hidden; color: var(--bs-heading-color); text-overflow: ellipsis; }
  .rl-name { padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; }
  .rl-name:hover { color: var(--bs-heading-color); text-decoration: underline; text-underline-offset: 0.2em; }
  .reports-list-table .rl-month th {
    padding: 1.25rem 1.5rem 0.5rem;
    color: var(--bs-heading-color);
    font-size: var(--bs-body-font-size);
    font-weight: 600;
    letter-spacing: normal;
    text-transform: none;
  }
  .rl-month span { margin-inline-start: 0.75rem; color: var(--bs-secondary-color); font-weight: 400; }
  .rl-level { text-align: center; }
  .rl-cuts .rl-sub { white-space: normal; }
  .rl-total, .rl-cuts, .rl-avg { text-align: end; }
  .rl-total > span,
  .rl-cuts > span { color: var(--bs-heading-color); }
  .rl-avg .tone-pill { font-size: 0.9375rem; font-weight: 700; }
  .rl-avg .rl-sub { margin-top: 0.125rem; }
  .reports-empty { padding: 3rem 1.5rem; text-align: center; }
  .reports-empty .avatar { margin-inline: auto; }
  .reports-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1rem 1.5rem;
    border-top: 1px solid var(--bs-border-color);
  }
  .reports-pages { display: flex; align-items: center; gap: 0.25rem; }

  @media (max-width: 1279.98px) {
    .reports-filter-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 991.98px) {
    .reports-filter-halves:not(.reports-dates) { grid-template-columns: minmax(0, 1fr); }
  }
  @media (max-width: 1319.98px) {
    .reports-density { display: none; }
    .reports-list-table,
    .reports-list-table tbody { display: block; min-width: 0; }
    .reports-list-table thead { display: none; }
    .reports-list-table tbody tr {
      position: relative;
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.75rem 1rem;
      padding: 1rem 1.5rem;
      border-top: 1px solid var(--bs-border-color);
    }
    .reports-list-table tbody td,
    .reports-list-table tbody td:first-child,
    .reports-list-table tbody td:last-child { display: block; width: auto; min-width: 0; max-width: none; padding: 0; border: 0; text-align: start; }
    .reports-list-table tbody .rl-month { display: block; padding: 1rem 1.5rem 0.5rem; }
    .reports-list-table .rl-month th { display: block; padding: 0; border: 0; white-space: normal; }
    .reports-list-table .rl-quest { grid-column: 1 / -1; padding-inline-end: 5.5rem !important; }
    .reports-list-table .rl-title { white-space: normal; }
    .reports-list-table .rl-party { grid-column: 1 / -1; }
    .reports-list-table .rl-party .rl-sub { white-space: normal; }
    .reports-list-table .rl-cuts .rl-sub { white-space: normal; }
    .reports-list-table .rl-actions { position: absolute; top: 0.75rem; right: 1rem; }
    .reports-list-table td[data-label]::before { content: attr(data-label); display: block; color: var(--bs-secondary-color); font-size: var(--bs-body-font-size-sm, 0.8125rem); font-weight: 400; }
    .reports-list-table .rl-total { order: 1; }
    .reports-list-table .rl-cuts { order: 2; }
    .reports-list-table .rl-avg { order: 3; }
  }
  @media (max-width: 575.98px) {
    .reports-tabs { flex-wrap: nowrap; gap: 1rem; overflow-x: auto; }
    .reports-tabs .nav-link i { display: none; }
    .reports-filters { gap: 0.75rem; padding: 1rem; }
    .reports-filter-fields,
    .reports-filter-halves { gap: 0.75rem; }
    .reports-field i { display: none; }
    .reports-field .form-select { padding-inline: 0.625rem 1.5rem; background-position: right 0.25rem center; font-size: 0.875rem; }
    .reports-dates label { display: block; }
    .reports-summary { margin-inline: 1rem; }
    .reports-segment { gap: 0; }
    .reports-segment .filter-pill-btn { flex: 1 1 auto; padding-inline: 0.25rem; font-size: 0.8125rem; }
    .reports-segment .filter-pill-btn span { margin-inline-start: 0; }
    .reports-actions { width: 100%; }
    .reports-actions > * { flex: 1 1 0; }
    .reports-actions .btn { width: 100%; padding-inline: 0.5rem; white-space: nowrap; }
    .reports-pagination { justify-content: center; }
  }

  #tabViewQuests { scroll-margin-top: 6rem; }

  /* Report details */
  .qd-facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem 1.5rem; }
  .qd-facts dt { color: var(--bs-secondary-color); font-weight: 400; }
  .qd-facts dd { margin: 0; color: var(--bs-heading-color); font-weight: 500; overflow-wrap: anywhere; }
  .qd-story { max-width: 70ch; white-space: pre-line; overflow-wrap: anywhere; }

  .quest-report-editor .qr-summary-value { color: var(--tone-gold); }

  /* Guild pool */
  .pool-stat,
  #guildRanksTable,
  .pool-ranks-form { font-variant-numeric: tabular-nums; }
  .pool-stat { display: flex; flex-direction: column; }
  .pool-stat h4 { margin: 0.75rem 0; }
  .pool-stat dl { margin: 0; }
  .pool-stat dl > div { display: flex; justify-content: space-between; gap: 0.5rem; padding: 0.125rem 0; }
  .pool-stat dt { font-weight: 400; }
  .pool-stat dd { margin: 0; color: var(--bs-heading-color); }
  .pool-stat .progress { margin-top: auto; height: 0.375rem; }
  .pool-stat dl + .progress { transform: translateY(0.5rem); }
  #guildRanksTable th,
  #guildRanksTable td { white-space: nowrap; }
  #guildRanksTable th:not(:first-child),
  #guildRanksTable td:not(:first-child) { text-align: end; }
  #guildRanksTable tfoot td { border-bottom: 0; color: var(--bs-heading-color); font-weight: 500; }
  #guildRanksTable tfoot tr:first-child td { border-top: 1px solid var(--bs-border-color); }
  .pool-formula { max-width: 18rem; margin-top: 0.25rem; color: var(--bs-secondary-color); font-size: 0.8125rem; white-space: normal; }
  .pool-formula summary { cursor: pointer; }
  .pool-details summary { display: flex; align-items: center; justify-content: space-between; color: var(--bs-heading-color); font-weight: 500; cursor: pointer; list-style: none; }
  .pool-details summary::-webkit-details-marker { display: none; }
  .pool-details summary i { transition: transform 0.15s ease; }
  .pool-details[open] summary i { transform: rotate(180deg); }
  .pool-formulas > div { padding: 0.5rem 0; }
  .pool-formulas > div + div { border-top: 1px solid var(--bs-border-color); }
  .pool-formulas dt { color: var(--bs-heading-color); font-weight: 400; }
  .pool-formulas dd { margin: 0; overflow-wrap: anywhere; }
  .pool-ranks-form .form-control { min-width: 7rem; }
  #modalEditGuildPool .qr-summary-value { font-size: 2rem; }

  .quest-reports-scroll-bottom { position: fixed; right: 0.5rem; bottom: 1rem; z-index: 1030; }

  /* Add / edit report form */
  .qr-section { padding: 1.5rem; }
  .qr-section + .qr-section { border-top: 1px solid var(--bs-border-color); }
  .qr-section-title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 1rem;
  }
  .qr-section-title i { color: var(--bs-primary); }
  .qr-section legend { float: none; width: auto; }
  .qr-choices { display: grid; gap: 0.75rem; }
  .qr-choices-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .qr-choices-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .qr-choices > div { position: relative; }
  .qr-choice {
    --qr-accent: var(--bs-primary);
    --qr-accent-rgb: var(--bs-primary-rgb);
    display: flex;
    align-items: center;
    gap: 0.625rem;
    height: 100%;
    min-height: 2.5rem;
    padding: 0.5rem 0.875rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
  }
  .qr-choice-success { --qr-accent: var(--bs-success); --qr-accent-rgb: var(--bs-success-rgb); }
  .qr-choice-danger { --qr-accent: var(--bs-danger); --qr-accent-rgb: var(--bs-danger-rgb); }
  .qr-choice i { flex-shrink: 0; }
  .qr-choice-text { line-height: 1.3; }
  .qr-choice-text small { display: block; color: var(--bs-secondary-color); }
  .qr-choice:hover { border-color: var(--qr-accent); }
  .btn-check:checked + .qr-choice {
    border-color: var(--qr-accent);
    background: rgba(var(--qr-accent-rgb), 0.12);
    color: var(--bs-heading-color);
  }
  .btn-check:checked + .qr-choice i { color: var(--qr-accent); }
  .btn-check:focus-visible + .qr-choice { box-shadow: 0 0 0 3px rgba(var(--qr-accent-rgb), 0.35); }
  .quest-report-editor input[type="number"] { appearance: textfield; -moz-appearance: textfield; }
  .quest-report-editor input[type="number"]::-webkit-inner-spin-button,
  .quest-report-editor input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
  .quest-report-editor [data-level-step] { border-color: var(--bs-border-color); }
  .qr-roster {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
  }
  .qr-roster-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.625rem 0.875rem;
  }
  .qr-roster-row + .qr-roster-row { border-top: 1px solid var(--bs-border-color); }
  .qr-roster-name { flex: 1 1 auto; min-width: 0; }
  .qr-roster-action { flex: 0 0 2rem; }
  .qr-roster-empty { padding: 1.25rem; text-align: center; color: var(--bs-secondary-color); }
  .qr-newcomers { display: grid; gap: 1rem; }
  .qr-newcomer {
    padding: 1rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
  }
  .qr-aside { background: var(--bs-body-bg); }
  .qr-summary { padding: 1.5rem; }
  .qr-summary-value {
    color: var(--bs-heading-color);
    font-size: 2.75rem;
    font-weight: 600;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
  }
  .qr-breakdown { margin: 1.5rem 0; font-variant-numeric: tabular-nums; }
  .qr-breakdown > div {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.5rem 0;
  }
  .qr-breakdown dt { font-weight: 400; }
  .qr-breakdown dt small { color: var(--bs-secondary-color); margin-inline-start: 0.375rem; }
  .qr-breakdown dd { margin: 0; color: var(--bs-heading-color); font-weight: 500; white-space: nowrap; }
  .qr-breakdown .qr-breakdown-total { border-top: 1px solid var(--bs-border-color); margin-top: 0.25rem; }
  .qr-breakdown-total dt { color: var(--bs-heading-color); font-weight: 500; }
  @media (min-width: 992px) {
    .qr-aside { border-inline-start: 1px solid var(--bs-border-color); }
    .qr-summary { position: sticky; top: 0; }
  }
  @media (max-width: 991.98px) {
    .qr-aside { border-top: 1px solid var(--bs-border-color); }
  }
  @media (max-width: 767.98px) {
    .modal .modal-dialog:has(> .quest-report-editor) { height: 100%; max-width: none; margin: 0; padding: 0; }
    .modal-dialog > .quest-report-editor { height: 100%; max-height: 100%; border: 0; border-radius: 0; }
  }
  @media (max-width: 575.98px) {
    .qr-choices-3 { grid-template-columns: minmax(0, 1fr); }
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
  $expertRow = collect($guildPoolData['ranks'])->firstWhere('rank', 'Uzman');
@endphp
<div class="container-xxl flex-grow-1 container-p-y quest-reports-page">

  <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-3">
    <h4 class="mb-0">{{ __('Quest Reports') }}</h4>
    <div class="d-flex align-items-center gap-3 reports-actions">
      <div class="dropdown">
        <button type="button" class="btn btn-label-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">{{ __('Actions') }}</button>
        <div class="dropdown-menu dropdown-menu-end">
          <a href="{{ route('valiant-shade.pages-xp-tracker') }}" class="dropdown-item">
            <i class="icon-base ti tabler-award me-2"></i>{{ __('XP Tracker') }}
          </a>
          @if(auth()->user()?->isAdmin())
            <input type="file" id="questReportsJsonFile" accept=".json,application/json" class="d-none">
            <button type="button" class="dropdown-item" id="btnImportQuestReports">
              <i class="icon-base ti tabler-database-import me-2"></i>{{ __('Import Data') }}
            </button>
          @endif
          <button type="button" class="dropdown-item" id="btnResetGuildPoolDefaults">
            <i class="icon-base ti tabler-refresh me-2"></i>{{ __('Reset Guild Pool') }}
          </button>
          @if(auth()->user()?->isAdmin())
            <div class="dropdown-divider"></div>
            <button type="button" class="dropdown-item text-danger" id="btnClearQuestReports">
              <i class="icon-base ti tabler-trash me-2"></i>{{ __('Delete All Reports') }}
            </button>
          @endif
        </div>
      </div>
      <button type="button" class="btn btn-primary btn-add-report-trigger" id="btnTopOpenAddReportModal" data-bs-toggle="modal" data-bs-target="#modalAddQuestReport">
        <i class="icon-base ti tabler-plus icon-sm me-2"></i>{{ __('Add Quest Report') }}
      </button>
    </div>
  </div>

  <ul class="nav reports-tabs mb-6" id="questReportsMainTabs">
    <li class="nav-item">
      <button type="button" class="nav-link active" id="tabNavQuests" aria-controls="tabViewQuests">
        <i class="icon-base ti tabler-file-text icon-sm me-2"></i>{{ __('Quest Reports') }}
      </button>
    </li>
    <li class="nav-item">
      <button type="button" class="nav-link" id="tabNavGuildPool" aria-controls="tabViewGuildPool">
        <i class="icon-base ti tabler-shield-dollar icon-sm me-2"></i>{{ __('Guild XP & Rank Pool') }}
      </button>
    </li>
  </ul>

  <div id="tabViewQuests">
    @include('valiant-shade.content.pages.partials.quest-reports-list')
  </div>
  <div id="tabViewGuildPool" class="d-none">
    @include('valiant-shade.content.pages.partials.quest-reports-guild-pool')
  </div>

</div>

@include('valiant-shade.content.pages.partials.quest-report-form-modal', ['mode' => 'add'])
@include('valiant-shade.content.pages.partials.quest-report-form-modal', ['mode' => 'edit'])
@include('valiant-shade.content.pages.partials.quest-report-detail-modal')
@include('valiant-shade.content.pages.partials.guild-pool-form-modal')

<!-- One card per party member who is not registered yet (see createReportForm) -->
<template id="questNewcomerTemplate">
  <div class="qr-newcomer">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
      <span class="fw-medium text-heading text-truncate" data-part="name"></span>
      <span class="badge bg-label-primary flex-shrink-0" data-part="badge"></span>
    </div>
    <div class="row g-3">
      <div class="col-sm-7">
        <label class="form-label" data-for="player">{{ __('Player') }}</label>
        <input type="text" class="form-control" data-part="player" list="knownPlayersList" maxlength="100" placeholder="{{ __('Player name') }}" />
      </div>
      <div class="col-sm-5">
        <label class="form-label" data-for="rank">{{ __('Rank') }}</label>
        <select class="form-select" data-part="rank">
          <option value="">{{ __('Automatic (from XP)') }}</option>
          @foreach(\App\ValiantShade\Services\NewCharacterService::RANKS as $rankName)
            <option value="{{ $rankName }}">{{ $rankName }}</option>
          @endforeach
        </select>
      </div>
    </div>
    <div data-part="living"></div>
    <p class="small mb-0 mt-3" data-part="result" aria-live="polite"></p>
  </div>
</template>

<!-- Autocomplete Datalists for GMs, Players and Adventurers -->
<datalist id="knownPlayersList">
  @foreach($players as $playerName)
    <option value="{{ $playerName }}"></option>
  @endforeach
</datalist>
<datalist id="knownGmsList">
  @foreach($gms as $gm)
    <option value="{{ $gm }}"></option>
  @endforeach
</datalist>
<datalist id="knownAdventurersList">
  @foreach($adventurers as $advName)
    <option value="{{ $advName }}"></option>
  @endforeach
</datalist>

<button type="button" class="btn btn-icon btn-label-secondary rounded-pill quest-reports-scroll-bottom" title="{{ __('Go to Bottom') }}" aria-label="{{ __('Go to Bottom') }}" onclick="window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' })">
  <i class="icon-base ti tabler-chevrons-down"></i>
</button>

@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const numberLocale = @json(app()->getLocale());
  let reportsData = @json($reports);
  let guildPoolData = @json($guildPoolData);
  const archiveLinks = @json($archiveLinks ?? []);
  const archiveBaseUrl = @json(route('valiant-shade.pages-archive'));
  let currentDetailReportId = null;

  function getArchiveUrlForReport(reportId) {
    const linkedId = archiveLinks[reportId];
    return linkedId ? `${archiveBaseUrl}/${linkedId}` : `${archiveBaseUrl}?quest_report_id=${reportId}`;
  }

  // Filter Elements
  const searchInput = document.getElementById('reportsSearchInput');
  const btnSearchClear = document.getElementById('btnReportsSearchClear');
  const typeButtons = document.querySelectorAll('#reportsTypeFilters .filter-pill-btn');
  const gmFilter = document.getElementById('reportsGmFilter');
  const levelFilter = document.getElementById('reportsLevelFilter');
  const sortSelect = document.getElementById('reportsSortSelect');
  const outcomeButtons = document.querySelectorAll('#reportsOutcomeFilters .filter-pill-btn');
  const dateFilter = document.getElementById('reportsDateFilter');
  const dateFrom = document.getElementById('reportsDateFrom');
  const dateTo = document.getElementById('reportsDateTo');
  const btnResetFilters = document.getElementById('btnResetReportsFilters');
  const btnEmptyResetFilters = document.getElementById('btnEmptyResetFilters');
  const btnImportQuestReports = document.getElementById('btnImportQuestReports');
  const btnClearQuestReports = document.getElementById('btnClearQuestReports');
  const questReportsJsonFile = document.getElementById('questReportsJsonFile');

  if (btnClearQuestReports) {
    btnClearQuestReports.addEventListener('click', async function () {
      const message = @json(__('All reports, quests and participant records will be deleted; player XP will be reset and levels set to 1. Quest board data may be affected. This cannot be undone.'));
      let confirmed;
      if (window.Swal) {
        const result = await Swal.fire({
          title: @json(__('Delete all reports?')),
          text: message,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#ea5455',
          confirmButtonText: @json(__('Yes, delete all')),
          cancelButtonText: '{{ __("Cancel") }}'
        });
        confirmed = result.isConfirmed;
      } else {
        confirmed = confirm(message);
      }
      if (!confirmed) return;

      btnClearQuestReports.disabled = true;
      try {
        const response = await fetch('{{ route("valiant-shade.pages-quest-reports.clear") }}', {
          method: 'DELETE',
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value || ''
          }
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          throw new Error(data.message || @json(__('Reports could not be deleted.')));
        }
        window.location.reload();
      } catch (error) {
        if (window.Swal) {
          Swal.fire({ icon: 'error', title: @json(__('Operation failed')), text: error.message });
        } else {
          alert(error.message);
        }
        btnClearQuestReports.disabled = false;
      }
    });
  }

  if (btnImportQuestReports && questReportsJsonFile) {
    btnImportQuestReports.addEventListener('click', () => questReportsJsonFile.click());
    questReportsJsonFile.addEventListener('change', function () {
      const file = this.files && this.files[0];
      if (!file) return;

      const formData = new FormData();
      formData.append('file', file);
      btnImportQuestReports.disabled = true;

      fetch('{{ route("valiant-shade.pages-quest-reports.import") }}', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value || ''
        },
        body: formData
      })
      .then(async response => {
        const data = await response.json();
        if (!response.ok || !data.success) {
          throw new Error(data.message || @json(__('Data could not be imported.')));
        }
        return data;
      })
      .then(data => {
        if (window.Swal) {
          Swal.fire({
            icon: 'success',
            title: @json(__('Data Imported')),
            text: data.message,
            confirmButtonText: '{{ __("OK") }}'
          }).then(() => window.location.reload());
        } else {
          alert(data.message);
          window.location.reload();
        }
      })
      .catch(error => {
        if (window.Swal) {
          Swal.fire({
            icon: 'error',
            title: @json(__('Data import failed')),
            text: error.message
          });
        } else {
          alert(error.message);
        }
      })
      .finally(() => {
        btnImportQuestReports.disabled = false;
        questReportsJsonFile.value = '';
      });
    });
  }

  // Table Body & Counter
  const tableBody = document.getElementById('reportsTableBody');
  const emptyState = document.getElementById('reportsEmptyState');

  let currentTypeFilter = 'all';
  let currentOutcomeFilter = 'all';
  let characterFilter = '';

  // ====================================================
  // ====================================================
  // 1. LIVE FORMULA ENGINE CALCULATOR FUNCTION
  // ====================================================
  // ====================================================
  // 1. LIVE FORMULA ENGINE CALCULATOR FUNCTION
  // Master Sheet Formulas:
  // - Toplam XP: =(Level * 250 + 500) * IF(MQ=="🗸🗸", 3, 1)
  // - Lonca (G): Toplam XP * 0.05
  // - Depo (H): IF(Depo=="✗", Toplam XP * 0.20, 0)
  // - Rapor (I): Toplam XP * 0.10 (Fix %10)
  // - Ortalama: (Toplam XP - Lonca - Depo - Rapor + Ek) / Oyuncu Sayısı
  // ====================================================
  const characterLevelsMap = @json($characterLevels ?? []);
  window.characterLevelsMap = characterLevelsMap;
  // Registered characters whose player is unknown (administrators only).
  let unclaimedCharacters = @json($unclaimedCharacters ?? []);

  function getCharacterLevel(name) {
    if (!name) return 1;
    const clean = String(name).trim().toLowerCase();
    for (const [charName, lvl] of Object.entries(characterLevelsMap)) {
      if (charName.trim().toLowerCase() === clean) {
        return Math.max(1, parseInt(lvl, 10) || 1);
      }
    }
    return 1;
  }

  function escapeHtml(value) {
    const element = document.createElement('span');
    element.textContent = value;
    return element.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function confirmDepotOverride(input, update) {
    input.addEventListener('focus', () => { input.dataset.previousValue = input.value; });
    input.addEventListener('change', () => {
      if (input.value !== input.dataset.previousValue &&
          !confirm('Depo kesintisini elle değiştirmek oyuncuların alacağı XP miktarını değiştirir. Devam edilsin mi?')) {
        input.value = input.dataset.previousValue;
      }
      update();
    });
  }

  function updateCharacterLevels(levels) {
    if (!levels) return;
    Object.keys(characterLevelsMap).forEach(name => delete characterLevelsMap[name]);
    Object.assign(characterLevelsMap, levels);
  }

  function calculateFormula(levelVal, mqVal, depoStatusVal, extraRewardVal, playerCountVal, depoOverride) {
    if (!playerCountVal) {
      return { totalXp: 0, guildCut: 0, depoCut: 0, raporCut: 0, extraReward: 0, netPool: 0, playerCount: 0, avgReward: 0 };
    }
    const level = Math.max(parseInt(levelVal, 10) || 1, 1);
    const isEpic = (mqVal === 'epic' || mqVal === '✓✓' || mqVal === '🗸🗸');
    const multiplier = isEpic ? 3 : 1;

    // XP = (Level * 250 + 500) * multiplier
    const totalXp = (level * 250 + 500) * multiplier;

    // Lonca = XP * 0.05 (5% Guild SP)
    const guildCut = Math.round((totalXp * 0.05) * 100) / 100;

    // Depo = DepoStatus === '0' ? XP * 0.20 : 0 (%20 ceza if failed/undelivered)
    const isDepoOk = (depoStatusVal === '1' || depoStatusVal === true || depoStatusVal === 'true');
    const depoCut = depoOverride !== '' ? Number(depoOverride) : (isDepoOk ? 0 : Math.round((totalXp * 0.20) * 100) / 100);

    // Rapor Kesintisi (I) = XP * 0.10 (Fix %10)
    const raporCut = Math.round((totalXp * 0.10) * 100) / 100;
    const extraReward = parseFloat(extraRewardVal) || 0;
    const playerCount = Math.max(parseInt(playerCountVal, 10) || 1, 1);

    // Ortalama = (XP - Lonca - Depo - Rapor + Ek) / Oyuncu
    const netPool = Math.round((totalXp - guildCut - depoCut - raporCut + extraReward) * 100) / 100;
    const avgReward = netPool / playerCount;

    return {
      level,
      totalXp,
      guildCut,
      depoCut,
      isDepoOk,
      raporCut,
      extraReward,
      netPool,
      playerCount,
      avgReward
    };
  }

  // ====================================================
  // 2. ADD / EDIT REPORT FORM (partials/quest-report-form-modal)
  // ====================================================
  const formatXp = value => Number(value).toLocaleString(numberLocale, { maximumFractionDigits: 2 });

  function createReportForm(mode) {
    const M = mode === 'add' ? 'Add' : 'Edit';
    const byId = id => document.getElementById(id);
    const field = name => byId(`${mode}Report${name}`);
    const live = name => byId(`live${M}${name}`);

    const modalEl = byId(`modal${M}QuestReport`);
    const form = byId(`form${M}QuestReport`);
    const submitBtn = byId(`btnSubmit${M}QuestReport`);
    const playerInput = byId(`input${M}OtherPlayer`);
    const clearPlayersBtn = byId(`btnClearAll${M}OtherPlayersBtn`);
    const errorBox = field('Error');
    const level = field('Level');
    const levelAuto = field('LevelAuto');
    const reporter = field('Reporter');
    const extraReward = field('ExtraReward');
    const depoStatus = field('DepoStatus');
    const depoOverride = field('DepoOverride');
    const sameName = (a, b) => a.trim().toLowerCase() === b.trim().toLowerCase();

    let otherPlayers = [];
    let committedReporter = '';
    const newcomers = new Map();

    const nameKey = name => name.trim().toLowerCase();
    const isUnclaimed = name => unclaimedCharacters.some(known => nameKey(known) === nameKey(name));
    const isRegistered = name => Object.keys(characterLevelsMap).some(known => nameKey(known) === nameKey(name));
    const levelOf = name => newcomers.get(nameKey(name))?.plan?.level ?? getCharacterLevel(name);

    // Party members without a record, or without a known player, get a card for their player and rank.
    function syncNewcomers() {
      const names = [committedReporter, ...otherPlayers].filter(name => name && (!isRegistered(name) || isUnclaimed(name)));
      const keys = names.map(nameKey);
      newcomers.forEach((entry, key) => {
        if (!keys.includes(key)) {
          entry.card.remove();
          newcomers.delete(key);
        }
      });
      names.forEach(name => {
        if (!newcomers.has(nameKey(name))) newcomers.set(nameKey(name), createNewcomer(name));
      });
      field('Newcomers').classList.toggle('d-none', newcomers.size === 0);
    }

    function createNewcomer(name) {
      const card = byId('questNewcomerTemplate').content.firstElementChild.cloneNode(true);
      const part = key => card.querySelector(`[data-part="${key}"]`);
      const unclaimed = isUnclaimed(name);
      const entry = { name, card, unclaimed, plan: null, request: 0, fates: {} };
      const uid = `${mode}Newcomer${Math.random().toString(36).slice(2, 8)}`;
      ['player', 'rank'].forEach(key => {
        part(key).id = `${uid}-${key}`;
        card.querySelector(`[data-for="${key}"]`).htmlFor = `${uid}-${key}`;
      });
      part('name').textContent = name;

      entry.payload = () => ({
        name: entry.name,
        player: part('player').value.trim(),
        rank: part('rank').value || null,
        fates: entry.fates
      });

      async function refresh() {
        const request = ++entry.request;
        const { player, rank, fates } = entry.payload();
        const query = new URLSearchParams();
        if (unclaimed) query.set('name', name);
        if (player) query.set('player', player);
        if (rank) query.set('rank', rank);
        Object.entries(fates).forEach(([id, fate]) => query.set(`fates[${id}]`, fate));
        let data = null;
        try {
          const response = await fetch(`{{ route('valiant-shade.pages-quest-reports.starting-character') }}?${query}`, { headers: { Accept: 'application/json' } });
          data = await response.json();
        } catch (error) { /* reported below */ }
        if (request !== entry.request || !card.isConnected) return;
        // The rank alone is enough to count the level; the player is only required to save.
        entry.plan = data?.success && (player || rank) ? data.plan : null;
        showPlan(data, player, rank);
        render();
      }

      function showPlan(data, player, rank) {
        const result = part('result');
        result.className = 'small mb-0 mt-3 text-body-secondary';
        part('living').replaceChildren();
        part('badge').textContent = entry.plan ? `{{ __('Level') }} ${entry.plan.level} · ${entry.plan.rank}` : '';
        if (!data?.success) {
          result.classList.replace('text-body-secondary', 'text-danger');
          result.textContent = data?.message || @json(__('Server communication error occurred.'));
          return;
        }
        if (unclaimed) {
          if (rank && !player) result.classList.replace('text-body-secondary', 'text-danger');
          result.textContent = player
            ? @json(__('The existing record is given to this player when the report is saved. Its XP is kept.'))
            : @json(__('This character is registered but its player is unknown. Enter the player and rank to complete it.'));
          return;
        }
        if (!player) {
          result.classList.replace('text-body-secondary', rank ? 'text-danger' : 'text-warning');
          result.textContent = rank
            ? @json(__('Enter the player to use this rank.'))
            : @json(__('Without a player this character is saved with an unknown player.'));
          return;
        }

        const plan = data.plan;
        plan.living.filter(character => character.same_slot || entry.fates[character.id]).forEach(character => {
          const row = document.createElement('div');
          row.className = 'mt-3';
          const selectId = `${uid}-fate-${character.id}`;
          row.innerHTML = `
            <label class="form-label" for="${selectId}">${escapeHtml(@json(__('What happened to :name?')).replace(':name', () => `${character.name} (${character.rank}, ${character.level})`))}</label>
            <select class="form-select" id="${selectId}">
              <option value="">{{ __('Still alive, administrators will decide') }}</option>
              <option value="retired">{{ __('Retired, 90% of XP passes on') }}</option>
              <option value="mia">{{ __('MIA, 90% of XP passes on') }}</option>
              <option value="kia">{{ __('KIA, 50% of XP passes on') }}</option>
            </select>`;
          const select = row.querySelector('select');
          select.value = entry.fates[character.id] || '';
          select.addEventListener('change', () => {
            if (select.value) entry.fates[character.id] = select.value;
            else delete entry.fates[character.id];
            refresh();
          });
          part('living').append(row);
        });
        const parts = [
          [plan.inherited_xp, @json(__('inherited'))],
          [plan.bailiff_xp, 'Bailiff'],
          [plan.wiki_xp, 'Wiki'],
          [plan.rank_xp, @json(__('rank XP'))]
        ].filter(([xp]) => xp > 0).map(([xp, label]) => `${formatXp(xp)} ${label}`);
        result.textContent = [
          data.player_exists ? '' : @json(__('New player. An account is created that cannot sign in yet.')),
          `{{ __('Starts with') }} ${formatXp(plan.total_xp)} XP${parts.length ? ` (${parts.join(' + ')})` : ''}.`
        ].filter(Boolean).join(' ');
      }

      part('player').addEventListener('change', () => {
        entry.fates = {};
        refresh();
      });
      part('rank').addEventListener('change', () => {
        entry.fates = {};
        refresh();
      });
      field('NewcomerList').append(card);
      refresh();
      return entry;
    }

    function rosterRow(name, calc, isReporter) {
      return `
        <li class="qr-roster-row">
          <div class="avatar avatar-sm flex-shrink-0">
            <span class="avatar-initial rounded-circle ${isReporter ? 'bg-label-warning' : 'bg-label-primary'}">${escapeHtml(name.slice(0, 1).toLocaleUpperCase('tr'))}</span>
          </div>
          <div class="qr-roster-name">
            <span class="text-heading fw-medium text-truncate d-block">${escapeHtml(name)}</span>
            <small class="text-body-secondary">{{ __('Level') }} ${levelOf(name)}${isReporter ? ' · {{ __('Reporter') }}' : ''}${newcomers.has(nameKey(name)) ? (isUnclaimed(name) ? ' · {{ __('Unknown player') }}' : ' · {{ __('New character') }}') : ''}</small>
          </div>
          <div class="text-end">
            <span class="text-heading fw-medium d-block">+${formatXp(Math.floor(calc.avgReward))} XP</span>
            ${isReporter ? `<small class="text-body-secondary">+${formatXp(Math.floor(calc.raporCut))} {{ __('report XP') }}</small>` : ''}
          </div>
          ${isReporter ? '<span class="qr-roster-action"></span>' : `
            <button type="button" class="btn btn-icon btn-sm btn-text-danger qr-roster-action" data-remove-player="${escapeHtml(name)}" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}: ${escapeHtml(name)}">
              <i class="icon-base ti tabler-x"></i>
            </button>`}
        </li>`;
    }

    function render() {
      syncNewcomers();
      const reporterName = reporter.value.trim();
      const party = [...(reporterName ? [reporterName] : []), ...otherPlayers];

      // Quest level: party average while the switch is on, otherwise the typed value.
      const exactAverage = party.length
        ? party.reduce((sum, name) => sum + levelOf(name), 0) / party.length
        : null;
      // Same rule as QuestReportService::questLevel() and the workbook's "Oyun Level".
      const guildLevel = guildPoolData?.guild_xp?.level ?? 12;
      const levelBonus = exactAverage === null ? 0 : (exactAverage < guildLevel / 4 ? 2 : (exactAverage < guildLevel / 2 ? 1 : 0));
      if (levelAuto.checked) {
        level.value = exactAverage === null ? '' : Math.min(20, Math.max(1, Math.round(exactAverage + levelBonus)));
      }
      level.required = !levelAuto.checked;
      field('LevelBadge').textContent = exactAverage === null
        ? @json(__('No party yet'))
        : @json(__('Party average: :level')).replace(':level', formatXp(Math.round(exactAverage * 100) / 100)) + (levelBonus ? ` + ${levelBonus}` : '');

      const isSuccess = form.elements.status.value !== 'failed';
      depoStatus.value = isSuccess ? '1' : '0';

      const mq = form.elements.mq.value || 'none';
      const calc = calculateFormula(level.value, mq, depoStatus.value, extraReward.value, party.length, depoOverride.value);
      const depoManual = depoOverride.value !== '';

      field('RaporCut').value = calc.raporCut;
      depoOverride.placeholder = `{{ __('Automatic') }}: ${formatXp(calc.depoCut)}`;
      field('DepoDisplay').textContent = depoManual
        ? @json(__('Manual amount. Clear it to calculate automatically.'))
        : (isSuccess ? @json(__('Depot delivered (no penalty)')) : @json(__('Depot not delivered (20% penalty)')));

      const perPlayer = formatXp(Math.floor(calc.avgReward));
      live('AvgXpBadge').textContent = perPlayer;
      live('AvgXpFooter').textContent = `${perPlayer} XP`;
      live('ReporterText').textContent = reporterName
        ? @json(__(':name also gets :xp report XP')).replace(':xp', formatXp(Math.floor(calc.raporCut))).replace(':name', () => reporterName)
        : @json(__('Add a reporter to see the shares.'));
      live('XpFormula').textContent = party.length ? `(${calc.level} × 250 + 500)${mq === 'epic' ? ' × 3' : ''}` : '';
      live('XpText').textContent = formatXp(calc.totalXp);
      live('GuildCutText').textContent = `−${formatXp(calc.guildCut)}`;
      live('DepoCutNote').textContent = depoManual ? @json(__('Manual')) : (isSuccess ? '' : '%20');
      live('DepoCutText').textContent = `−${formatXp(calc.depoCut)}`;
      live('RaporCutText').textContent = `−${formatXp(calc.raporCut)}`;
      live('ExtraText').textContent = `+${formatXp(calc.extraReward)}`;
      live('NetPoolText').textContent = formatXp(calc.netPool);
      live('NetPoolText').classList.toggle('text-danger', calc.netPool < 0);
      live('PlayerCountText').textContent = `÷ ${party.length}`;

      field('PartyCountLabel').textContent = `${party.length} {{ __('Players') }}`;
      clearPlayersBtn.classList.toggle('d-none', otherPlayers.length === 0);
      live('PlayersDistributionList').innerHTML = party.length
        ? (reporterName ? rosterRow(reporterName, calc, true) : '') + otherPlayers.map(name => rosterRow(name, calc, false)).join('')
        : `<li class="qr-roster-empty">{{ __('No one in the party yet. Add the reporter and the other players.') }}</li>`;
    }

    function showError(message) {
      errorBox.textContent = message || '';
      errorBox.classList.toggle('d-none', !message);
      if (message) {
        errorBox.scrollIntoView({ block: 'center' });
        errorBox.focus({ preventScroll: true });
      }
    }

    function addPlayers() {
      playerInput.value.split(',').map(name => name.trim()).filter(Boolean).forEach(name => {
        if (!sameName(name, reporter.value) && !otherPlayers.some(player => sameName(player, name))) {
          otherPlayers.push(name);
        }
      });
      playerInput.value = '';
      playerInput.focus();
      render();
    }

    function reset() {
      form.reset();
      otherPlayers = [];
      committedReporter = '';
      showError('');
      render();
    }

    function fill(report) {
      reset();
      const isSuccess = report.status
        ? report.status !== 'failed'
        : (report.depo_status !== false && report.depo_status !== 0 && report.depo_status !== '0' && (parseFloat(report.depo_cut) || 0) === 0);

      field('Title').value = report.title ?? '';
      field('Date').value = formatDateForInput(report.date);
      field('Gm').value = report.gm ?? '';
      form.elements.mq.value = ['none', 'main', 'epic'].includes(report.mq)
        ? report.mq
        : (report.tier_type === 'epic' ? 'epic' : (report.is_main ? 'main' : 'none'));
      form.elements.status.value = isSuccess ? 'success' : 'failed';
      // Keep the saved level: character levels may have changed since the quest.
      levelAuto.checked = false;
      level.value = report.level || 1;
      reporter.value = report.reporter ?? '';
      committedReporter = reporter.value.trim();
      otherPlayers = [...(report.other_players || [])];
      extraReward.value = report.extra_reward ?? 0;
      depoOverride.value = report.depo_cut_override ?? '';
      field('Location').value = report.location ?? '';
      field('Enemies').value = report.enemies ?? '';
      field('FullText').value = report.full_report ?? '';
      render();
    }

    async function submit(url, method) {
      showError('');
      const incomplete = [...newcomers.values()].map(entry => entry.payload()).find(entry => entry.rank && !entry.player);
      if (incomplete) {
        showError(@json(__('Enter the player of :name.')).replace(':name', () => incomplete.name));
        return null;
      }
      submitBtn.disabled = true;
      try {
        const response = await fetch(url, {
          method,
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': form.elements._token.value
          },
          body: JSON.stringify({
            title: field('Title').value.trim(),
            date: field('Date').value,
            mq: form.elements.mq.value,
            status: form.elements.status.value,
            level: parseInt(level.value, 10),
            auto_party_level: levelAuto.checked,
            depo_status: depoStatus.value === '1',
            depo_cut_override: depoOverride.value === '' ? null : Number(depoOverride.value),
            extra_reward: parseFloat(extraReward.value) || 0,
            gm: field('Gm').value.trim(),
            reporter: reporter.value.trim(),
            other_players: otherPlayers,
            new_characters: [...newcomers.values()].map(entry => entry.payload()).filter(entry => entry.player),
            location: field('Location').value.trim(),
            enemies: field('Enemies').value.trim(),
            full_report: field('FullText').value.trim()
          })
        });
        const data = await response.json();
        if (!data.success) {
          showError(data.message || @json(__('Could not save quest report.')));
          return null;
        }
        unclaimedCharacters = data.unclaimedCharacters ?? unclaimedCharacters;
        return data;
      } catch (error) {
        showError(@json(__('Server communication error occurred.')));
        return null;
      } finally {
        submitBtn.disabled = false;
      }
    }

    confirmDepotOverride(depoOverride, render);
    form.querySelectorAll('[name="mq"], [name="status"]').forEach(input => input.addEventListener('change', render));
    extraReward.addEventListener('input', render);
    reporter.addEventListener('input', render);
    reporter.addEventListener('change', () => {
      committedReporter = reporter.value.trim();
      otherPlayers = otherPlayers.filter(name => !sameName(name, reporter.value));
      render();
    });
    levelAuto.addEventListener('change', render);
    level.addEventListener('input', () => {
      levelAuto.checked = false;
      render();
    });
    form.querySelectorAll('[data-level-step]').forEach(button => button.addEventListener('click', () => {
      levelAuto.checked = false;
      level.value = Math.min(20, Math.max(1, (parseInt(level.value, 10) || 1) + Number(button.dataset.levelStep)));
      render();
    }));
    byId(`btn${M}OtherPlayerBtn`).addEventListener('click', addPlayers);
    playerInput.addEventListener('keydown', event => {
      if (event.key === 'Enter') {
        event.preventDefault();
        addPlayers();
      }
    });
    live('PlayersDistributionList').addEventListener('click', event => {
      const button = event.target.closest('[data-remove-player]');
      if (!button) return;
      otherPlayers = otherPlayers.filter(name => name !== button.dataset.removePlayer);
      render();
      playerInput.focus();
    });
    clearPlayersBtn.addEventListener('click', () => {
      otherPlayers = [];
      render();
      playerInput.focus();
    });

    render();

    return {
      form, modalEl, fill, reset, submit,
      show: () => bootstrap.Modal.getOrCreateInstance(modalEl).show(),
      hide: () => bootstrap.Modal.getOrCreateInstance(modalEl).hide()
    };
  }

  function formatDateForInput(dateStr) {
    if (!dateStr) return '';
    const dmyMatch = String(dateStr).match(/^(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{4})$/);
    if (dmyMatch) {
      return `${dmyMatch[3]}-${dmyMatch[2].padStart(2, '0')}-${dmyMatch[1].padStart(2, '0')}`;
    }
    return /^\d{4}-\d{2}-\d{2}$/.test(dateStr) ? dateStr : '';
  }

  const unlinkedPlayersMessage = names => `Karakter kaydı olmayanlar için yalnızca XP Tracker kullanıldı: ${names.join(', ')}.`;

  // Add (the page button opens the modal through data-bs-toggle)
  const addForm = createReportForm('add');
  addForm.modalEl.addEventListener('hidden.bs.modal', addForm.reset);
  addForm.form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const data = await addForm.submit('{{ route("valiant-shade.pages-quest-reports.store") }}', 'POST');
    if (!data) return;

    updateCharacterLevels(data.characterLevels);
    reportsData.unshift(data.report);
    addForm.hide();
    currentPage = openingPage();
    renderTable();

    const unlinked = data.distribution?.players_awarded.filter(player => !player.character_id).map(player => player.name) || [];
    const awarded = data.distribution?.total_awarded_count > 0
      ? @json(__(':count adventurers received :xp XP each.')).replace(':count', data.distribution.total_awarded_count).replace(':xp', formatXp(data.distribution.xp_per_player))
      : '';
    if (window.Swal) {
      Swal.fire({
        icon: unlinked.length ? 'warning' : 'success',
        title: @json(__('Quest Report Added!')),
        text: [`"${data.report.title}"`, awarded, unlinked.length ? unlinkedPlayersMessage(unlinked) : ''].filter(Boolean).join(' '),
        ...(unlinked.length ? {} : { timer: 2400, showConfirmButton: false })
      });
    } else if (unlinked.length) {
      alert(unlinkedPlayersMessage(unlinked));
    }
  });

  // Edit
  const editForm = createReportForm('edit');
  let editingReportId = null;

  window.openEditReportModal = function (id) {
    const report = reportsData.find(r => r.id === parseInt(id, 10));
    if (!report) return;

    editingReportId = report.id;
    document.getElementById('editReportSubtitle').textContent = `#${report.id} ${report.title}`;
    editForm.fill(report);
    editForm.show();
  };

  editForm.form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const repId = editingReportId;
    const data = await editForm.submit(`{{ url('/valiant-shade/pages/quest-reports') }}/${repId}`, 'PUT');
    if (!data) return;

    updateCharacterLevels(data.characterLevels);
    const idx = reportsData.findIndex(r => r.id === repId);
    if (idx !== -1) reportsData[idx] = data.report;
    editForm.hide();
    renderTable();

    if (data.xp_warning || data.xp_unlinked?.length) {
      alert(data.xp_warning || unlinkedPlayersMessage(data.xp_unlinked));
    } else if (window.Swal) {
      Swal.fire({
        icon: 'success',
        title: @json(__('Quest Report Updated!')),
        text: `"${data.report.title}" · {{ __('XP per player') }}: ${formatXp(Math.floor(data.report.avg_reward))}`,
        timer: 2000,
        showConfirmButton: false
      });
    }
  });

  // ====================================================
  // 4. DELETE REPORT
  // ====================================================
  window.deleteReportItem = function (id) {
    const report = reportsData.find(r => r.id === parseInt(id, 10));
    if (!report) return;

    if (!window.Swal) {
      if (!confirm(`{{ __("Are you sure you want to delete this quest report?") }} (${report.title})`)) return;
      executeDelete(id);
      return;
    }

    Swal.fire({
      title: '{{ __("Rapor Silinsin mi?") }}',
      text: `"${report.title}" silinecek. Kayıtlı XP dağıtımı varsa karakterlerden geri alınacak.`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#ea5455',
      cancelButtonColor: '#82868b',
      confirmButtonText: 'Evet, Sil!',
      cancelButtonText: '{{ __("Cancel") }}'
    }).then((result) => {
      if (result.isConfirmed) {
        executeDelete(id);
      }
    });

    function executeDelete(repId) {
      fetch(`{{ url('/valiant-shade/pages/quest-reports') }}/${repId}`, {
        method: 'DELETE',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value
        }
      })
      .then(res => res.json())
      .then(data => {
        if (!data.success) {
          alert(data.message || '{{ __("Deletion failed.") }}');
          return;
        }

        reportsData = reportsData.filter(r => r.id !== parseInt(repId, 10));
        updateCharacterLevels(data.characterLevels);
        renderTable();

        if (data.xp_warning) {
          alert(data.xp_warning);
        } else if (window.Swal) {
          Swal.fire({
            icon: 'success',
            title: '{{ __("Silindi!") }}',
            text: '{{ __("Quest report successfully deleted.") }}',
            timer: 1600,
            showConfirmButton: false
          });
        }
      })
      .catch(() => alert('{{ __("Server communication error occurred.") }}'));
    }
  };

  // ====================================================
  // 5. DISTRIBUTE XP TO PLAYER TRACKER
  // ====================================================
  window.distributeReportXp = function (id) {
    const report = reportsData.find(r => r.id === parseInt(id, 10));
    if (!report) return;

    if (!window.Swal) {
      executeDistribute(id);
      return;
    }

    Swal.fire({
      title: '{{ __("Transfer XP to Adventurers?") }}',
      html: `{{ __("Average XP (:avg XP) from this quest will be transferred to party adventurers:", ["avg" => ""]) }}${report.avg_reward} XP (<i>${[report.reporter, ...(report.other_players || [])].join(', ')}</i>)`,
      icon: 'question',
      showCancelButton: true,
      confirmButtonColor: '#28c76f',
      cancelButtonColor: '#82868b',
      confirmButtonText: '{{ __("Yes, Distribute XP!") }}',
      cancelButtonText: '{{ __("Cancel") }}'
    }).then((res) => {
      if (res.isConfirmed) {
        executeDistribute(id);
      }
    });

    function executeDistribute(repId) {
      fetch(`{{ url('/valiant-shade/pages/quest-reports') }}/${repId}/distribute-xp`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value
        }
      })
      .then(res => res.json())
      .then(data => {
        if (!data.success) {
          alert(data.message || '{{ __("Could not distribute XP.") }}');
          return;
        }
        updateCharacterLevels(data.characterLevels);

        if (window.Swal) {
          let listHtml = '';
          if (data.data && data.data.players_awarded) {
            listHtml = '<ul class="list-unstyled text-start small font-monospace mt-2 mb-0">' +
              data.data.players_awarded.map(p => `<li><b>${escapeHtml(p.name)}</b>: +${p.quest_xp + p.report_xp} XP${p.character_id ? '' : ' (yalnızca XP Tracker)'}</li>`).join('') +
              '</ul>';
          }

          Swal.fire({
            icon: 'success',
            title: '{{ __("XP Successfully Distributed!") }}',
            html: `+${data.data.xp_per_player} XP {{ __("awarded to :count adventurers from quest:", ["count" => ""]) }}${data.data.total_awarded_count}</b>:${listHtml}`,
            confirmButtonColor: '#7367f0'
          });
        } else {
          alert(`XP dağıtıldı: ${data.data.players_awarded.map(p => `${p.name} +${p.quest_xp + p.report_xp} XP${p.character_id ? '' : ' (yalnızca XP Tracker)'}`).join(', ')}`);
        }
      })
      .catch(() => alert('{{ __("Server communication error occurred.") }}'));
    }
  };

  const btnModalDistributeXp = document.getElementById('btnModalDistributeXp');
  if (btnModalDistributeXp) {
    btnModalDistributeXp.addEventListener('click', function () {
      if (currentDetailReportId) {
        distributeReportXp(currentDetailReportId);
      }
    });
  }

  // ====================================================
  // 7. DETAIL DOSSIER MODAL
  // ====================================================
  // Icon, colour and label of each quest type, shared by the table and the detail modal.
  const questTypes = {
    epic: { icon: 'crown', color: 'warning', label: @json(__('Epic')), title: @json(__('Epic Main Quest')) },
    main: { icon: 'flag', color: 'primary', label: @json(__('Main')), title: @json(__('Main Quest')) },
    side: { icon: 'compass', color: 'info', label: @json(__('Side')), title: @json(__('Side Quest')) }
  };
  const questTypeOf = report => report.mq === 'epic' || report.tier_type === 'epic'
    ? 'epic'
    : (report.is_main || report.mq === 'main' ? 'main' : 'side');
  const reportCutOf = report => Number(report.rapor_cut ?? report.vault_cut ?? 0);

  const detailModalEl = document.getElementById('questReportDetailModal');
  document.getElementById('btnModalEditReport').addEventListener('click', function () {
    const id = currentDetailReportId;
    detailModalEl.addEventListener('hidden.bs.modal', () => openEditReportModal(id), { once: true });
    bootstrap.Modal.getOrCreateInstance(detailModalEl).hide();
  });

  window.openReportDetail = function (id) {
    const r = reportsData.find(item => item.id === parseInt(id, 10));
    if (!r) return;

    currentDetailReportId = r.id;
    const setText = (elementId, value) => { document.getElementById(elementId).textContent = value; };
    const type = questTypes[questTypeOf(r)];
    const failed = (r.status || 'success') === 'failed';
    const cut = value => Number(value) > 0 ? `−${formatXp(value)}` : '0';

    setText('modalReportTitle', r.title || '');
    setText('modalReportTier', type.title);
    setText('modalReportDate', r.date || '—');
    const icon = document.getElementById('modalReportIcon');
    icon.className = `avatar-initial rounded bg-label-${type.color}`;
    icon.innerHTML = `<i class="icon-base ti tabler-${type.icon} icon-md"></i>`;
    const status = document.getElementById('modalReportStatusBadge');
    status.className = `badge flex-shrink-0 bg-label-${failed ? 'danger' : 'success'}`;
    status.textContent = failed ? @json(__('Failed')) : @json(__('Successful'));

    setText('modalReportGm', r.gm || '—');
    setText('modalReportLevel', r.level || 1);
    setText('modalReportLocation', r.location || '—');
    setText('modalReportEnemies', r.enemies || '—');
    setText('modalReportFullText', r.full_report || r.report_summary || @json(__('No report text was entered.')));

    const players = `${r.player_count || 0} {{ __('players') }}`;
    const reportCut = reportCutOf(r);
    setText('modalReportPartyCount', players);
    setText('modalReportAvgReward', formatXp(r.avg_reward || 0));
    setText('modalReportTotalXp', formatXp(r.total_xp || 0));
    setText('modalReportGuildCut', cut(r.guild_cut));
    setText('modalReportDepoCut', cut(r.depo_cut));
    setText('modalReportRaporCut', cut(reportCut));
    setText('modalReportExtra', Number(r.extra_reward) > 0 ? `+${formatXp(r.extra_reward)}` : '0');
    setText('modalReportNetPool', formatXp(Number(r.total_xp || 0) - Number(r.guild_cut || 0) - Number(r.depo_cut || 0) - reportCut + Number(r.extra_reward || 0)));
    setText('modalReportPlayers', `÷ ${r.player_count || 0}`);

    const party = [r.reporter, ...(r.other_players || [])].filter(Boolean);
    document.getElementById('modalReportPartyList').innerHTML = party.map(name => {
      const isReporter = name === r.reporter;
      return `
        <li class="qr-roster-row">
          <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded-circle bg-label-${isReporter ? 'warning' : 'primary'}">${escapeHtml(name.charAt(0).toLocaleUpperCase('tr-TR'))}</span></span>
          <div class="qr-roster-name">
            <button type="button" class="rl-name text-heading fw-medium d-block text-truncate mw-100" data-character="${escapeHtml(name)}" title="{{ __('Show this character\'s quests') }}">${escapeHtml(name)}</button>
            ${isReporter ? `<small class="text-body-secondary">{{ __('Reporter') }}</small>` : ''}
          </div>
          <div class="text-end">
            <span class="text-heading fw-medium">+${formatXp(r.avg_reward || 0)} XP</span>
            ${isReporter && reportCut > 0 ? `<small class="text-body-secondary d-block">+${formatXp(reportCut)} {{ __('report XP') }}</small>` : ''}
          </div>
        </li>`;
    }).join('') || `<li class="qr-roster-empty">{{ __('No party yet') }}</li>`;

    document.getElementById('btnModalOpenArchive').href = getArchiveUrlForReport(r.id);
    setText('btnModalOpenArchiveLabel', archiveLinks[r.id] ? @json(__('View in Quest Archive')) : @json(__('Create in Quest Archive')));
    bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
  };

  // ====================================================
  // 8. TABLE RENDERING, FILTERING & SORTING
  // ====================================================
  // Calendar day of a "dd/mm/yyyy" report date as a UTC timestamp, or null.
  function reportTime(report) {
    const match = /^(\d{1,2})[/.](\d{1,2})[/.](\d{4})$/.exec(report.date || '');
    if (!match) return null;
    const day = Number(match[1]), month = Number(match[2]), year = Number(match[3]);
    const date = new Date(Date.UTC(year, month - 1, day));
    if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null;
    return date.getTime();
  }

  // First and last day to show, both included. null when every date is wanted.
  function selectedDateRange() {
    const today = new Date();
    const year = today.getFullYear(), month = today.getMonth();
    switch (dateFilter.value) {
      case 'this-month': return [Date.UTC(year, month, 1), Date.UTC(year, month + 1, 0)];
      case 'last-month': return [Date.UTC(year, month - 1, 1), Date.UTC(year, month, 0)];
      case 'this-year': return [Date.UTC(year, 0, 1), Date.UTC(year, 11, 31)];
      case 'custom': {
        if (!dateFrom.value && !dateTo.value) return null;
        const from = dateFrom.value ? Date.parse(dateFrom.value) : -Infinity;
        const to = dateTo.value ? Date.parse(dateTo.value) : Infinity;
        return from <= to ? [from, to] : [to, from];
      }
      default: return null;
    }
  }

  const sameName = (a, b) => (a || '').trim().toLowerCase() === (b || '').trim().toLowerCase();
  const outcomeOf = report => report.status === 'failed' ? 'failed' : 'success';

  // Every filter except type and outcome, whose buttons need their own counts.
  function getReportsBeforeSegments() {
    const term = searchInput.value.trim().toLowerCase();
    const level = levelFilter.value;
    const range = selectedDateRange();

    return reportsData.filter(r => {
      if (gmFilter.value !== 'all' && !sameName(r.gm, gmFilter.value)) return false;
      if (level === '5' ? (r.level || 1) < 5 : level !== 'all' && (r.level || 1) !== Number(level)) return false;
      if (range) {
        const time = reportTime(r);
        if (time === null || time < range[0] || time > range[1]) return false;
      }
      const party = [r.reporter, ...(r.other_players || [])];
      if (characterFilter && !party.some(name => sameName(name, characterFilter))) return false;
      return !term || [r.title, r.gm, r.location, ...party].some(text => (text || '').toLowerCase().includes(term));
    });
  }

  const matchesType = report => currentTypeFilter === 'all' || questTypeOf(report) === currentTypeFilter;
  const matchesOutcome = report => currentOutcomeFilter === 'all' || outcomeOf(report) === currentOutcomeFilter;

  function getFilteredAndSortedReports() {
    const sortVal = sortSelect.value;
    const list = getReportsBeforeSegments().filter(r => matchesType(r) && matchesOutcome(r));

    return list.sort((a, b) => {
      if (sortVal === 'xp-desc') return (b.total_xp || 0) - (a.total_xp || 0);
      if (sortVal === 'avg-desc') return (b.avg_reward || 0) - (a.avg_reward || 0);
      if (sortVal === 'title-asc') return (a.title || '').localeCompare(b.title || '');

      const dateA = reportTime(a), dateB = reportTime(b);
      if (dateA === null && dateB === null) return a.id - b.id;
      if (dateA === null) return 1;
      if (dateB === null) return -1;
      return sortVal === 'date-asc' ? dateA - dateB || a.id - b.id : dateB - dateA || b.id - a.id;
    });
  }

  // ---- Totals and button counts of the current filters ----
  const sumOf = (list, value) => list.reduce((total, report) => total + Number(value(report) || 0), 0);

  function renderSummary(list) {
    let characterTotals = '';
    if (characterFilter) {
      const reported = list.filter(r => sameName(r.reporter, characterFilter));
      const earned = sumOf(list, r => r.avg_reward) + sumOf(reported, reportCutOf);
      characterTotals = `${formatXp(list.length)} {{ __('quests') }} · ${formatXp(Math.round(earned))} {{ __('XP earned') }} · ${formatXp(reported.length)} {{ __('reports written') }}`;
    }
    document.getElementById('reportsSummaryText').textContent = characterTotals;
    document.getElementById('reportsCharacter').classList.toggle('d-none', !characterFilter);
    document.getElementById('reportsCharacterName').textContent = characterFilter;

    const before = getReportsBeforeSegments();
    const setSegment = (buttons, key, active, pool, valueOf) => buttons.forEach(button => {
      const value = button.dataset[key];
      button.classList.toggle('active', value === active);
      button.setAttribute('aria-pressed', value === active);
      button.querySelector('span').textContent = formatXp(value === 'all' ? pool.length : pool.filter(r => valueOf(r) === value).length);
    });
    setSegment(typeButtons, 'type', currentTypeFilter, before.filter(matchesOutcome), questTypeOf);
    setSegment(outcomeButtons, 'outcome', currentOutcomeFilter, before.filter(matchesType), outcomeOf);

    btnSearchClear.classList.toggle('d-none', !searchInput.value);
    document.getElementById('reportsCustomDates').classList.toggle('d-none', dateFilter.value !== 'custom');
    const filtered = characterFilter || searchInput.value.trim() || currentTypeFilter !== 'all' || currentOutcomeFilter !== 'all'
      || [dateFilter, gmFilter, levelFilter].some(select => select.value !== 'all');
    document.getElementById('reportsSummary').classList.toggle('d-none', !filtered);
  }

  // ---- Filters survive a refresh. They stay in this browser tab and never enter the address. ----
  const filterStorageKey = 'questReportsFilters:{{ auth()->id() }}';
  const filterFields = { search: searchInput, date: dateFilter, from: dateFrom, to: dateTo, gm: gmFilter, level: levelFilter, sort: sortSelect };

  function saveFilters() {
    const state = { type: currentTypeFilter, outcome: currentOutcomeFilter, character: characterFilter };
    Object.entries(filterFields).forEach(([key, field]) => { state[key] = field.value; });
    try { sessionStorage.setItem(filterStorageKey, JSON.stringify(state)); } catch (error) { /* storage is blocked */ }
  }

  function restoreFilters() {
    let state = null;
    try { state = JSON.parse(sessionStorage.getItem(filterStorageKey)); } catch (error) { /* storage is blocked */ }
    if (!state) return;
    Object.entries(filterFields).forEach(([key, field]) => {
      if (typeof state[key] !== 'string') return;
      field.value = state[key];
      // A saved option can be gone, for example a GM without reports.
      if (field.tagName === 'SELECT' && field.selectedIndex === -1) field.selectedIndex = 0;
    });
    if (questTypes[state.type]) currentTypeFilter = state.type;
    if (['success', 'failed'].includes(state.outcome)) currentOutcomeFilter = state.outcome;
    characterFilter = typeof state.character === 'string' ? state.character : '';
  }

  function applyFilters() {
    currentPage = openingPage();
    renderTable();
  }

  // ---- Month headings, only while the list is in date order ----
  const monthOf = report => {
    const time = reportTime(report);
    return time === null ? '' : new Date(time).toISOString().slice(0, 7);
  };

  function rowsWithMonths(list, startIndex, endIndex) {
    const page = list.slice(startIndex, endIndex);
    if (!sortSelect.value.startsWith('date-')) return page.map(reportRow).join('');

    const totals = {};
    list.forEach(report => {
      const total = totals[monthOf(report)] ??= { quests: 0, xp: 0 };
      total.quests += 1;
      total.xp += Number(report.total_xp || 0);
    });
    let previous = null;
    return page.map(report => {
      const month = monthOf(report);
      if (month === previous) return reportRow(report);
      previous = month;
      const label = month
        ? new Date(`${month}-01`).toLocaleDateString(numberLocale, { month: 'long', year: 'numeric', timeZone: 'UTC' })
        : @json(__('No date'));
      return `<tr class="rl-month"><th scope="colgroup" colspan="8">${label}<span>${formatXp(totals[month].quests)} {{ __('quests') }} · ${formatXp(totals[month].xp)} XP</span></th></tr>${reportRow(report)}`;
    }).join('');
  }

  // ====================================================
  // 8. TABLE PAGINATION & RENDERING ENGINE (50/Sayfa + Sona Git)
  // ====================================================
  const pageSize = 50;
  let currentPage = 1;

  // Oldest-first lists open on their last page, where the newest reports are.
  // renderTable() brings the number down to the real last page.
  const openingPage = () => sortSelect.value === 'date-asc' ? Number.MAX_SAFE_INTEGER : 1;

  function scrollToTableTop() {
    const tableContainer = document.getElementById('tabViewQuests');
    if (tableContainer) {
      tableContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  window.goToPage = function(page) {
    const list = getFilteredAndSortedReports();
    const totalPages = Math.max(1, Math.ceil(list.length / pageSize));
    const target = Math.max(1, Math.min(page, totalPages));
    currentPage = target;
    renderTable();
    scrollToTableTop();
  };

  window.goToPrevPage = function() {
    if (currentPage > 1) {
      window.goToPage(currentPage - 1);
    }
  };

  window.goToNextPage = function() {
    const list = getFilteredAndSortedReports();
    const totalPages = Math.max(1, Math.ceil(list.length / pageSize));
    if (currentPage < totalPages) {
      window.goToPage(currentPage + 1);
    }
  };

  window.goToLastPage = function() {
    const list = getFilteredAndSortedReports();
    const totalPages = Math.max(1, Math.ceil(list.length / pageSize));
    window.goToPage(totalPages);
  };

  function renderPagination(totalItems, totalPages, currPage, startIndex, endIndex) {
    document.getElementById('reportsPaginationContainer').classList.toggle('d-none', totalItems === 0);
    document.getElementById('paginationInfoText').textContent =
      `${formatXp(totalItems)} {{ __('reports') }} · ${formatXp(startIndex + 1)}–${formatXp(endIndex)}`;
    document.getElementById('btnPageFirst').disabled = currPage === 1;
    document.getElementById('btnPagePrev').disabled = currPage === 1;
    document.getElementById('btnPageNext').disabled = currPage === totalPages;
    document.getElementById('btnPageLast').disabled = currPage === totalPages;

    const pages = [...new Set([1, currPage - 1, currPage, currPage + 1, totalPages])]
      .filter(page => page >= 1 && page <= totalPages);
    document.getElementById('reportsPaginationList').innerHTML = pages.map((page, index) => {
      const gap = index > 0 && page - pages[index - 1] > 1
        ? '<li class="page-item disabled"><span class="page-link">…</span></li>'
        : '';
      return `${gap}<li class="page-item ${page === currPage ? 'active' : ''}"><button type="button" class="page-link" ${page === currPage ? 'aria-current="page"' : ''} onclick="goToPage(${page})">${page}</button></li>`;
    }).join('');
  }

  // Same row as partials/quest-reports-list.blade.php, which draws the first paint.
  function reportRow(q) {
    const typeKey = questTypeOf(q);
    const type = questTypes[typeKey];
    const reportCut = reportCutOf(q);
    const vaultCut = Number(q.depo_cut || 0);
    const nameButton = name => `<button type="button" class="rl-name" data-character="${escapeHtml(name)}">${escapeHtml(name)}</button>`;
    const others = q.other_players || [];
    const place = escapeHtml(q.location || '');
    const outcome = q.status === 'failed'
      ? `<span class="tone-pill tone-danger"><i class="icon-base ti tabler-x"></i>{{ __('Failed') }}</span>`
      : `<span class="tone-pill tone-success"><i class="icon-base ti tabler-check"></i>{{ __('Successful') }}</span>`;

    return `
      <tr data-id="${q.id}" data-type="${typeKey}">
        <td class="rl-quest">
          <div class="rl-quest-inner">
            <span class="tone-icon"><i class="icon-base ti tabler-${type.icon} icon-20px"></i></span>
            <div class="min-w-0">
              <button type="button" class="rl-title" onclick="openReportDetail(${q.id})">${escapeHtml(q.title || '')}</button>
              <div class="rl-tags">
                ${outcome}
                <small class="rl-sub" title="${place}">${type.label}${place ? ` · ${place}` : ''}</small>
              </div>
            </div>
          </div>
        </td>
        <td class="rl-date">
          <span>${escapeHtml(q.date || '')}</span>
          <small class="rl-sub" title="${escapeHtml(q.gm || '')}">GM ${escapeHtml(q.gm || '—')}</small>
        </td>
        <td class="rl-level" data-label="{{ __('Level') }}">${q.level || 1}</td>
        <td class="rl-party">
          <span class="rl-reporter" title="{{ __('Reporter') }}">${q.reporter ? nameButton(q.reporter) : '—'}</span>
          <small class="rl-sub" title="${escapeHtml(others.join(', '))}">${others.map(nameButton).join(', ')}</small>
        </td>
        <td class="rl-total" data-label="{{ __('Total XP') }}">
          <span>${formatXp(q.total_xp || 0)}</span>
          ${Number(q.extra_reward) > 0 ? `<small class="rl-sub">+${formatXp(q.extra_reward)} {{ __('extra') }}</small>` : ''}
        </td>
        <td class="rl-cuts" data-label="{{ __('Cuts') }}">
          <span>${formatXp(Number(q.guild_cut || 0) + vaultCut + reportCut)}</span>
          <small class="rl-sub">{{ __('Guild') }} ${formatXp(q.guild_cut || 0)} · {{ __('Report') }} ${formatXp(reportCut)}${vaultCut > 0 ? ` · {{ __('Vault') }} ${formatXp(vaultCut)}` : ''}</small>
        </td>
        <td class="rl-avg" data-label="{{ __('Per player') }}">
          <span class="tone-pill tone-gold">${formatXp(q.avg_reward || 0)}</span>
          <small class="rl-sub">${q.player_count || 0} {{ __('players') }}</small>
        </td>
        <td class="rl-actions">
          <div class="d-flex justify-content-end">
            <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" onclick="openEditReportModal(${q.id})" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="icon-base ti tabler-edit icon-22px"></i></button>
            <button type="button" class="btn btn-icon btn-text-secondary rounded-pill" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ __('More actions') }}"><i class="icon-base ti tabler-dots-vertical icon-22px"></i></button>
            <div class="dropdown-menu dropdown-menu-end">
              <button type="button" class="dropdown-item" onclick="openReportDetail(${q.id})"><i class="icon-base ti tabler-file-text me-2"></i>{{ __('Report Details') }}</button>
              <a class="dropdown-item" href="${getArchiveUrlForReport(q.id)}"><i class="icon-base ti tabler-books me-2"></i>${archiveLinks[q.id] ? @json(__('View in Quest Archive')) : @json(__('Create in Quest Archive'))}</a>
              <button type="button" class="dropdown-item" onclick="distributeReportXp(${q.id})"><i class="icon-base ti tabler-bolt me-2"></i>{{ __('Distribute XP to Adventurers') }}</button>
              <div class="dropdown-divider"></div>
              <button type="button" class="dropdown-item text-danger" onclick="deleteReportItem(${q.id})"><i class="icon-base ti tabler-trash me-2"></i>{{ __('Delete') }}</button>
            </div>
          </div>
        </td>
      </tr>`;
  }

  function renderTable() {
    const list = getFilteredAndSortedReports();
    const totalPages = Math.max(1, Math.ceil(list.length / pageSize));
    currentPage = Math.min(Math.max(1, currentPage), totalPages);
    const startIndex = (currentPage - 1) * pageSize;
    const endIndex = Math.min(startIndex + pageSize, list.length);

    renderSummary(list);
    renderPagination(list.length, totalPages, currentPage, startIndex, endIndex);
    tableBody.innerHTML = rowsWithMonths(list, startIndex, endIndex);
    saveFilters();
    document.getElementById('reportsTableWrap').classList.toggle('d-none', list.length === 0);
    emptyState.classList.toggle('d-none', list.length > 0);
  }

  // The whole row opens the report, except its own buttons and links.
  tableBody.addEventListener('click', function (event) {
    const row = event.target.closest('tr[data-id]');
    if (row && !event.target.closest('button, a, .dropdown-menu') && !window.getSelection().toString()) {
      openReportDetail(row.dataset.id);
    }
  });

  // Filter controls
  typeButtons.forEach(button => button.addEventListener('click', () => {
    currentTypeFilter = button.dataset.type;
    applyFilters();
  }));
  outcomeButtons.forEach(button => button.addEventListener('click', () => {
    currentOutcomeFilter = button.dataset.outcome;
    applyFilters();
  }));
  searchInput.addEventListener('input', applyFilters);
  btnSearchClear.addEventListener('click', () => {
    searchInput.value = '';
    applyFilters();
    searchInput.focus();
  });
  [dateFilter, dateFrom, dateTo, gmFilter, levelFilter, sortSelect].forEach(field => field.addEventListener('change', applyFilters));

  // A name in a party opens that character's quests.
  function showCharacter(name) {
    characterFilter = name;
    applyFilters();
    scrollToTableTop();
  }
  document.addEventListener('click', event => {
    const name = event.target.closest('[data-character]')?.dataset.character;
    if (!name) return;
    if (detailModalEl.contains(event.target)) {
      detailModalEl.addEventListener('hidden.bs.modal', () => showCharacter(name), { once: true });
      bootstrap.Modal.getOrCreateInstance(detailModalEl).hide();
    } else {
      showCharacter(name);
    }
  });
  document.getElementById('btnClearCharacter').addEventListener('click', () => {
    characterFilter = '';
    applyFilters();
  });

  // Row density is a lasting preference, unlike the filters.
  const btnCompact = document.getElementById('btnReportsCompact');
  function setCompact(compact) {
    document.getElementById('reportsCard').classList.toggle('reports-compact', compact);
    btnCompact.classList.toggle('active', compact);
    btnCompact.setAttribute('aria-pressed', compact);
  }
  btnCompact.addEventListener('click', () => {
    const compact = btnCompact.getAttribute('aria-pressed') !== 'true';
    setCompact(compact);
    try { localStorage.setItem('questReportsCompact', compact ? '1' : '0'); } catch (error) { /* storage is blocked */ }
  });
  try { setCompact(localStorage.getItem('questReportsCompact') === '1'); } catch (error) { /* storage is blocked */ }

  function resetAllFilters() {
    [searchInput, dateFrom, dateTo].forEach(field => { field.value = ''; });
    [dateFilter, gmFilter, levelFilter].forEach(select => { select.value = 'all'; });
    sortSelect.value = 'date-asc';
    currentTypeFilter = 'all';
    currentOutcomeFilter = 'all';
    characterFilter = '';
    applyFilters();
  }

  if (btnResetFilters) btnResetFilters.addEventListener('click', resetAllFilters);
  if (btnEmptyResetFilters) btnEmptyResetFilters.addEventListener('click', resetAllFilters);

  // Pagination Action Listeners
  const btnPageLastEl = document.getElementById('btnPageLast');
  const btnPageFirstEl = document.getElementById('btnPageFirst');
  const btnPagePrevEl = document.getElementById('btnPagePrev');
  const btnPageNextEl = document.getElementById('btnPageNext');

  if (btnPageLastEl) {
    btnPageLastEl.addEventListener('click', function(e) {
      e.preventDefault();
      window.goToLastPage();
    });
  }
  if (btnPageFirstEl) {
    btnPageFirstEl.addEventListener('click', function(e) {
      e.preventDefault();
      window.goToPage(1);
    });
  }
  if (btnPagePrevEl) {
    btnPagePrevEl.addEventListener('click', function(e) {
      e.preventDefault();
      window.goToPrevPage();
    });
  }
  if (btnPageNextEl) {
    btnPageNextEl.addEventListener('click', function(e) {
      e.preventDefault();
      window.goToNextPage();
    });
  }

  // ====================================================
  // 9. TAB SWITCHING (QUESTS vs. GUILD POOL)
  // ====================================================
  const tabNavQuests = document.getElementById('tabNavQuests');
  const tabNavGuildPool = document.getElementById('tabNavGuildPool');
  const tabViewQuests = document.getElementById('tabViewQuests');
  const tabViewGuildPool = document.getElementById('tabViewGuildPool');

  function switchMainTab(target) {
    if (target === 'guild-pool') {
      if (tabNavQuests) tabNavQuests.classList.remove('active');
      if (tabNavGuildPool) tabNavGuildPool.classList.add('active');
      if (tabViewQuests) tabViewQuests.classList.add('d-none');
      if (tabViewGuildPool) tabViewGuildPool.classList.remove('d-none');
      history.replaceState(null, null, '#guild-pool');
    } else {
      if (tabNavGuildPool) tabNavGuildPool.classList.remove('active');
      if (tabNavQuests) tabNavQuests.classList.add('active');
      if (tabViewGuildPool) tabViewGuildPool.classList.add('d-none');
      if (tabViewQuests) tabViewQuests.classList.remove('d-none');
      history.replaceState(null, null, '#quests');
    }
  }

  if (tabNavQuests) {
    tabNavQuests.addEventListener('click', () => switchMainTab('quests'));
  }
  if (tabNavGuildPool) {
    tabNavGuildPool.addEventListener('click', () => switchMainTab('guild-pool'));
  }

  if (window.location.hash === '#guild-pool') {
    switchMainTab('guild-pool');
  }

  // ====================================================
  // 10. GUILD POOL DOM UPDATE ENGINE
  // ====================================================
  function updateGuildPoolDom(data) {
    if (!data) return;
    guildPoolData = data;

    const levelBadge = document.getElementById('poolLevelBadge');
    if (levelBadge) levelBadge.textContent = @json(__('Guild Level :level')).replace(':level', data.guild_xp.level);

    // 4 KPI Cards
    const wikiRem = document.getElementById('kpiWikiRemainingVal');
    const wikiTotal = document.getElementById('kpiWikiTotalVal');
    const wikiDist = document.getElementById('kpiWikiDistVal');
    if (wikiRem) wikiRem.textContent = `${Number(data.wiki_xp.remaining).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    if (wikiTotal) wikiTotal.textContent = Number(data.wiki_xp.total).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (wikiDist) wikiDist.textContent = Number(data.wiki_xp.distributed).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});

    const guildTotal = document.getElementById('kpiGuildXpTotalVal');
    if (guildTotal) guildTotal.textContent = `${Number(data.guild_xp.total).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    const guildTarget = document.getElementById('kpiGuildTargetVal');
    const guildRemaining = document.getElementById('kpiGuildRemainingVal');
    if (guildTarget) guildTarget.textContent = Number(data.guild_xp.next_level_threshold).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (guildRemaining) guildRemaining.textContent = Number(data.guild_xp.remaining).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const guildSpan = Number(data.guild_xp.next_level_threshold ?? data.guild_xp.base) - Number(data.guild_xp.base);
    const guildProgress = guildSpan > 0 ? Math.min(100, Math.max(0, (Number(data.guild_xp.total) - Number(data.guild_xp.base)) / guildSpan * 100)) : 100;
    const guildProgressBar = document.getElementById('guildProgressBar');
    if (guildProgressBar) {
      guildProgressBar.style.width = `${guildProgress}%`;
      guildProgressBar.setAttribute('aria-valuenow', guildProgress);
    }
    const wikiProgress = Number(data.wiki_xp.total) > 0 ? Math.min(100, Math.max(0, Number(data.wiki_xp.distributed) / Number(data.wiki_xp.total) * 100)) : 0;
    const wikiProgressBar = document.getElementById('wikiProgressBar');
    if (wikiProgressBar) {
      wikiProgressBar.style.width = `${wikiProgress}%`;
      wikiProgressBar.setAttribute('aria-valuenow', wikiProgress);
    }
    const expertCount = document.getElementById('kpiExpertCountVal');
    if (expertCount) expertCount.textContent = `${data.ranks.find(rank => rank.rank === 'Uzman')?.current_count ?? 0}`;

    const poolPay = document.getElementById('kpiPoolPayVal');
    const poolTotal = document.getElementById('kpiPoolTotalVal');
    if (poolPay) poolPay.textContent = data.pool_share_uzman === null ? '-' : `${Number(data.pool_share_uzman).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    if (poolTotal) poolTotal.textContent = Number(data.pool_total).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});

    const grandTotal = document.getElementById('kpiGrandTotalVal');
    const ranksTotal = document.getElementById('kpiRanksTotalVal');
    const extraFund = document.getElementById('kpiExtraFundVal');
    if (grandTotal) grandTotal.textContent = `${Number(data.grand_total_xp).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    if (ranksTotal) ranksTotal.textContent = Number(data.ranks_total_spent).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (extraFund) extraFund.textContent = `${Number(data.extra_fund).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

    // Table rows
    const tbody = document.getElementById('guildRanksTableBody');
    if (tbody && data.ranks) {
      const amount = value => value === null || value === undefined
        ? '-'
        : Number(value).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
      tbody.innerHTML = data.ranks.map(rk => `
        <tr>
          <td>
            <span class="badge bg-label-secondary">${escapeHtml(rk.rank)}</span>
            <details class="pool-formula"><summary>{{ __('Formula') }}</summary>${escapeHtml(rk.formula_desc || '-')}</details>
          </td>
          <td>${amount(rk.capacity)}</td>
          <td>${Number(rk.current_count || 0).toLocaleString()}</td>
          <td>${amount(rk.capacity_xp)}</td>
          <td>${amount(rk.current_xp)}</td>
          <td>${amount(rk.net_xp)}</td>
          <td class="fw-medium text-heading">${amount(rk.spent_xp || 0)}</td>
        </tr>`).join('');
    }

    // Footers
    const totalCapEl = document.getElementById('ranksTableTotalCapacity');
    const totalMembersEl = document.getElementById('ranksTableTotalMembers');
    const totalCapXpEl = document.getElementById('ranksTableTotalCapacityXp');
    const totalCurrXpEl = document.getElementById('ranksTableTotalCurrentXp');
    const totalNetXpEl = document.getElementById('ranksTableTotalNetXp');
    const totalSpentEl = document.getElementById('ranksTableTotalSpent');
    const extraFundEl = document.getElementById('ranksTableExtraFund');
    const grandTotalEl = document.getElementById('ranksTableGrandTotal');

    if (totalCapEl) totalCapEl.textContent = Number(data.total_capacity ?? 0).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (totalMembersEl && data.ranks) {
      const sumMembers = data.ranks.reduce((acc, curr) => acc + (parseInt(curr.current_count, 10) || 0), 0);
      totalMembersEl.textContent = sumMembers;
    }
    if (totalCapXpEl) totalCapXpEl.textContent = Number(data.total_capacity_xp ?? 0).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (totalCurrXpEl) totalCurrXpEl.textContent = Number(data.total_current_xp ?? 0).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (totalNetXpEl) totalNetXpEl.textContent = Number(data.total_net_xp ?? 0).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (totalSpentEl) totalSpentEl.textContent = Number(data.ranks_total_spent).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (extraFundEl) extraFundEl.textContent = `${Number(data.extra_fund).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    if (grandTotalEl) grandTotalEl.textContent = Number(data.grand_total_xp).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});

    // Update Simulator Outputs
    const simPoolInput = document.getElementById('simPoolInput');
    const simUzmanInput = document.getElementById('simUzmanInput');
    const simGuildXpInput = document.getElementById('simGuildXpInput');
    if (simPoolInput) simPoolInput.value = data.pool_total ?? 0;
    if (simUzmanInput) simUzmanInput.value = (data.ranks && data.ranks.find(r => r.rank === 'Uzman')) ? data.ranks.find(r => r.rank === 'Uzman').current_count : 21;
    if (simGuildXpInput) simGuildXpInput.value = data.guild_xp.total ?? 0;
    if (typeof updateSimulation === 'function') updateSimulation();
  }

  const guildPoolImportButton = document.getElementById('btnImportGuildPoolJson');
  const guildPoolJsonFile = document.getElementById('guildPoolJsonFile');
  if (guildPoolImportButton && guildPoolJsonFile) {
    guildPoolImportButton.addEventListener('click', () => guildPoolJsonFile.click());
    guildPoolJsonFile.addEventListener('change', async function () {
      const file = this.files?.[0];
      if (!file) return;

      const confirmation = window.Swal
        ? await Swal.fire({
            title: 'Havuz verisi güncellensin mi?',
            text: 'JSON dosyasındaki havuz ve rütbe verileri mevcut değerlerin yerine kaydedilecek.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'İçe aktar',
            cancelButtonText: 'Vazgeç',
            confirmButtonColor: '#f5a623'
          })
        : { isConfirmed: window.confirm('JSON dosyasındaki havuz ve rütbe verileri mevcut değerlerin yerine kaydedilecek. Devam edilsin mi?') };

      if (!confirmation.isConfirmed) {
        this.value = '';
        return;
      }

      const originalLabel = guildPoolImportButton.innerHTML;
      guildPoolImportButton.disabled = true;
      guildPoolImportButton.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Yükleniyor…</span>';

      try {
        const formData = new FormData();
        formData.append('file', file);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
          || document.querySelector('input[name="_token"]')?.value
          || '';
        formData.append('_token', csrfToken);

        const response = await fetch('{{ route("valiant-shade.pages-quest-reports.guild-pool.import") }}', {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken
          },
          body: formData
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          const validationMessage = data.errors ? Object.values(data.errors).flat().join('\n') : '';
          throw new Error(data.message || validationMessage || 'JSON içe aktarılamadı.');
        }

        updateGuildPoolDom(data.guildPoolData);
        if (window.Swal) {
          await Swal.fire({ icon: 'success', title: 'Veriler eklendi', text: data.message, timer: 2400, showConfirmButton: false });
        } else {
          alert(data.message);
        }
      } catch (error) {
        const message = error instanceof Error ? error.message : 'Sunucu ile iletişim kurulamadı.';
        if (window.Swal) {
          await Swal.fire({ icon: 'error', title: 'İçe aktarma başarısız', text: message });
        } else {
          alert(message);
        }
      } finally {
        guildPoolImportButton.disabled = false;
        guildPoolImportButton.innerHTML = originalLabel;
        this.value = '';
      }
    });
  }

  // Live Simulator Handlers
  const simPoolInput = document.getElementById('simPoolInput');
  const simUzmanInput = document.getElementById('simUzmanInput');
  const simGuildXpInput = document.getElementById('simGuildXpInput');
  const simUzmanPayOutput = document.getElementById('simUzmanPayOutput');
  const simUzmanCapOutput = document.getElementById('simUzmanCapOutput');

  function updateSimulation() {
    if (!simPoolInput || !simUzmanInput || !simGuildXpInput) return;
    const pool = parseFloat(simPoolInput.value) || 0;
    const uzmanCount = Math.max(parseInt(simUzmanInput.value, 10) || 1, 1);
    const guildXp = parseFloat(simGuildXpInput.value) || 0;

    const pay = pool / uzmanCount;
    const capXp = guildXp * 0.60;

    if (simUzmanPayOutput) simUzmanPayOutput.textContent = `${Number(pay).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    if (simUzmanCapOutput) simUzmanCapOutput.textContent = `${Number(capXp).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
  }

  if (simPoolInput) simPoolInput.addEventListener('input', updateSimulation);
  if (simUzmanInput) simUzmanInput.addEventListener('input', updateSimulation);
  if (simGuildXpInput) simGuildXpInput.addEventListener('input', updateSimulation);

  // ====================================================
  // 11. EDIT GUILD POOL MODAL & LIVE CALCULATOR
  // ====================================================
  const modalEditPoolEl = document.getElementById('modalEditGuildPool');
  const formEditPool = document.getElementById('formEditGuildPool');
  const editPoolWikiTotal = document.getElementById('editPoolWikiTotal');
  const editPoolWikiDist = document.getElementById('editPoolWikiDist');
  const editPoolGuildTotal = document.getElementById('editPoolGuildTotal');
  const editPoolGuildNext = document.getElementById('editPoolGuildNext');
  const editPoolGuildLevel = document.getElementById('editPoolGuildLevel');
  const editPoolTotalVal = document.getElementById('editPoolTotalVal');
  const editPoolExtraFund = document.getElementById('editPoolExtraFund');

  function updateEditPoolLiveCalculator() {
    if (!editPoolWikiTotal || !editPoolWikiDist) return;

    const wikiTotal = parseFloat(editPoolWikiTotal.value) || 0;
    const wikiDist = parseFloat(editPoolWikiDist.value) || 0;
    const wikiRem = wikiTotal - wikiDist;

    const guildTotal = parseFloat(editPoolGuildTotal.value) || 0;
    const poolTotal = parseFloat(editPoolTotalVal.value) || 0;
    const extraFund = parseFloat(editPoolExtraFund.value) || 0;

    const rankRows = document.querySelectorAll('.edit-rank-row');
    let uzmanCount = 21;
    let totalSpent = 0;

    rankRows.forEach(row => {
      const rank = row.getAttribute('data-rank');
      const countInput = row.querySelector('.rank-input-count');
      const spentInput = row.querySelector('.rank-input-spent');
      const count = parseInt(countInput?.value, 10) || 0;
      const spent = parseFloat(spentInput?.value) || 0;

      if (rank === 'Uzman') {
        uzmanCount = Math.max(count, 1);
      }
      totalSpent += spent;
    });

    const uzmanPay = poolTotal / uzmanCount;

    // Update net displays
    rankRows.forEach(row => {
      const rank = row.getAttribute('data-rank');
      const countInput = row.querySelector('.rank-input-count');
      const spentInput = row.querySelector('.rank-input-spent');
      const netDisplay = row.querySelector('.rank-display-net');
      const count = parseInt(countInput?.value, 10) || 0;
      const spent = parseFloat(spentInput?.value) || 0;

      let netXp = 0;
      if (rank === 'Uzman') {
        netXp = uzmanPay;
      } else if (count > 0 && rank !== 'Aday') {
        netXp = spent / count;
      }

      if (netDisplay) {
        if (rank === 'Inaktif / Gezgin') {
          netDisplay.textContent = '-';
        } else {
          netDisplay.textContent = Number(netXp).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
      }
    });

    const grandTotal = totalSpent + extraFund;
    const uzmanCap = guildTotal * 0.60;

    // Header badge & overview
    const extraText = document.getElementById('livePoolExtraText');
    if (extraText) extraText.textContent = `${Number(extraFund).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    const payBadge = document.getElementById('livePoolPayBadge');
    const wikiRemText = document.getElementById('livePoolWikiRemText');
    const uzmanCapText = document.getElementById('livePoolUzmanCapText');
    const ranksTotalText = document.getElementById('livePoolRanksTotalText');
    const grandTotalText = document.getElementById('livePoolGrandTotalText');
    if (payBadge) payBadge.textContent = `${Number(uzmanPay).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    if (wikiRemText) wikiRemText.textContent = `${Number(wikiRem).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    if (uzmanCapText) uzmanCapText.textContent = `${Number(uzmanCap).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    if (ranksTotalText) ranksTotalText.textContent = `${Number(totalSpent).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;
    if (grandTotalText) grandTotalText.textContent = `${Number(grandTotal).toLocaleString(numberLocale, {minimumFractionDigits: 2, maximumFractionDigits: 2})} XP`;

  }

  [editPoolWikiTotal, editPoolWikiDist, editPoolGuildTotal, editPoolTotalVal, editPoolExtraFund].forEach(el => {
    if (el) {
      el.addEventListener('input', updateEditPoolLiveCalculator);
      el.addEventListener('change', updateEditPoolLiveCalculator);
    }
  });

  document.querySelectorAll('.rank-input-count, .rank-input-spent').forEach(el => {
    el.addEventListener('input', updateEditPoolLiveCalculator);
    el.addEventListener('change', updateEditPoolLiveCalculator);
  });

  // Open Edit Modal
  const btnOpenEditPool = document.getElementById('btnOpenEditGuildPoolModal');
  if (btnOpenEditPool && modalEditPoolEl) {
    btnOpenEditPool.addEventListener('click', function () {
      if (editPoolWikiTotal) editPoolWikiTotal.value = guildPoolData.wiki_xp.total;
      if (editPoolWikiDist) editPoolWikiDist.value = guildPoolData.wiki_xp.distributed;
      if (editPoolGuildTotal) editPoolGuildTotal.value = guildPoolData.guild_xp.total;
      if (editPoolGuildNext) editPoolGuildNext.value = guildPoolData.guild_xp.next_level_threshold;
      if (editPoolGuildLevel) editPoolGuildLevel.value = guildPoolData.guild_xp.level;
      if (editPoolTotalVal) editPoolTotalVal.value = guildPoolData.pool_total;
      if (editPoolExtraFund) editPoolExtraFund.value = guildPoolData.extra_fund;

      document.querySelectorAll('.edit-rank-row').forEach(row => {
        const rankName = row.getAttribute('data-rank');
        const rk = (guildPoolData.ranks || []).find(r => r.rank === rankName);
        if (rk) {
          const countInput = row.querySelector('.rank-input-count');
          const spentInput = row.querySelector('.rank-input-spent');
          if (countInput) countInput.value = rk.current_count ?? 0;
          if (spentInput) spentInput.value = rk.spent_xp ?? 0;
        }
      });

      updateEditPoolLiveCalculator();
      const bsModal = new bootstrap.Modal(modalEditPoolEl);
      bsModal.show();
    });
  }

  // Submit Edit Modal
  if (formEditPool) {
    formEditPool.addEventListener('submit', function (e) {
      e.preventDefault();

      const ranks = [];
      document.querySelectorAll('.edit-rank-row').forEach(row => {
        const rankName = row.getAttribute('data-rank');
        const origRk = (guildPoolData.ranks || []).find(r => r.rank === rankName) || {};
        const count = parseInt(row.querySelector('.rank-input-count')?.value, 10) || 0;
        const spent = parseFloat(row.querySelector('.rank-input-spent')?.value) || 0;

        ranks.push({
          rank: rankName,
          capacity: origRk.capacity ?? null,
          current_count: count,
          capacity_xp: origRk.capacity_xp ?? null,
          current_xp: origRk.current_xp ?? null,
          net_xp: origRk.net_xp ?? null,
          spent_xp: spent,
        });
      });

      const payload = {
        wiki_xp: {
          total: parseFloat(editPoolWikiTotal.value) || 0,
          distributed: parseFloat(editPoolWikiDist.value) || 0,
        },
        guild_xp: {
          base: guildPoolData.guild_xp.base ?? 145000,
          total: parseFloat(editPoolGuildTotal.value) || 0,
          next_level_threshold: editPoolGuildNext.value === '' ? guildPoolData.guild_xp.next_level_threshold : Number(editPoolGuildNext.value),
          remaining: guildPoolData.guild_xp.remaining ?? 529,
          level: parseInt(editPoolGuildLevel.value, 10) || 12,
        },
        extra_fund: parseFloat(editPoolExtraFund.value) || 0,
        pool_total: parseFloat(editPoolTotalVal.value) || 0,
        ranks: ranks,
        _token: document.querySelector('input[name="_token"]')?.value
      };

      const submitBtn = document.getElementById('btnSubmitEditGuildPool');
      if (submitBtn) submitBtn.disabled = true;

      fetch('{{ route("valiant-shade.pages-quest-reports.guild-pool.update") }}', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': payload._token
        },
        body: JSON.stringify(payload)
      })
      .then(res => res.json())
      .then(data => {
        if (submitBtn) submitBtn.disabled = false;
        if (!data.success) {
          alert(data.message || '{{ __("Update failed.") }}');
          return;
        }

        updateGuildPoolDom(data.guildPoolData);

        const bsModal = bootstrap.Modal.getInstance(modalEditPoolEl);
        if (bsModal) bsModal.hide();

        if (window.Swal) {
          Swal.fire({
            icon: 'success',
            title: '{{ __("Pool Updated!") }}',
            text: '{{ __("Guild XP Pool and Rank Distribution data was successfully saved.") }}',
            timer: 2000,
            showConfirmButton: false
          });
        }
      })
      .catch(err => {
        if (submitBtn) submitBtn.disabled = false;
        alert('{{ __("Server communication error occurred.") }}');
      });
    });
  }

  // Reset Guild Pool Defaults
  const btnResetPool = document.getElementById('btnResetGuildPoolDefaults');
  if (btnResetPool) {
    btnResetPool.addEventListener('click', function () {
      if (window.Swal) {
        Swal.fire({
          title: '{{ __("Reset Pool Data?") }}',
          text: '{{ __("Guild XP Pool and Ranks table will be reset to Google Sheet original values.") }}',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#f59e0b',
          cancelButtonColor: '#82868b',
          confirmButtonText: '{{ __("Yes, Reset!") }}',
          cancelButtonText: '{{ __("Cancel") }}'
        }).then((result) => {
          if (result.isConfirmed) {
            executeResetPool();
          }
        });
      } else {
        if (confirm('{{ __("Reset pool data to Google Sheet original values?") }}')) {
          executeResetPool();
        }
      }

      function executeResetPool() {
        fetch('{{ route("valiant-shade.pages-quest-reports.guild-pool.reset") }}', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value
          }
        })
        .then(res => res.json())
        .then(data => {
          if (!data.success) {
            alert('{{ __("Reset failed.") }}');
            return;
          }
          updateGuildPoolDom(data.guildPoolData);

          if (window.Swal) {
            Swal.fire({
              icon: 'success',
              title: '{{ __("Pool Reset!") }}',
              text: '{{ __("Guild XP Pool and Ranks table was restored to Master Sheet values.") }}',
              timer: 2000,
              showConfirmButton: false
            });
          }
        });
      }
    });
  }

  // Initialize
  if (!window.location.search) restoreFilters();
  currentPage = openingPage();
  renderTable();
  updateGuildPoolDom(guildPoolData);
});
</script>
@endsection
