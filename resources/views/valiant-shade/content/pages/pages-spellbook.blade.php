@extends('valiant-shade.layouts/layoutMaster')

@section('title', __('Guild Spellbook') . ' - Valiant Shade')

@section('page-style')
<style>
  .spell-level-card .list-group-item { display: flex; align-items: center; gap: .5rem; padding: .5rem 1rem; }
  .spell-level-card .spell-name { flex: 1 1 auto; min-width: 0; }
  .spell-search { max-width: 20rem; }
  .spell-request-message { white-space: pre-line; }
  .spell-note { white-space: pre-line; }
</style>
@endsection

@section('content')
@php
  $statusBadge = [
      'pending' => ['bg-label-warning', __('Waiting')],
      'approved' => ['bg-label-success', __('Approved')],
      'rejected' => ['bg-label-danger', __('Rejected')],
  ];
  $typeLabel = ['add' => __('Add to the book'), 'learn' => __('Learn')];
@endphp

@if($errors->any())
  <div class="alert alert-danger" role="alert">
    @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
  </div>
@endif

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-6">
  <ul class="nav nav-pills flex-wrap gap-2" role="tablist">
    <li class="nav-item" role="presentation">
      <button type="button" class="nav-link {{ $tab === 'book' ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#paneBook" role="tab">
        <i class="icon-base ti tabler-book-2 icon-sm me-1"></i>{{ __('Spellbook') }}
        <span class="badge bg-label-primary ms-2">{{ $spellCount }}</span>
      </button>
    </li>
    <li class="nav-item" role="presentation">
      <button type="button" class="nav-link {{ $tab === 'mine' ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#paneMine" role="tab">
        <i class="icon-base ti tabler-user icon-sm me-1"></i>{{ __('My requests') }}
        @if($myRequests->where('status', 'pending')->count())
          <span class="badge bg-warning ms-2">{{ $myRequests->where('status', 'pending')->count() }}</span>
        @endif
      </button>
    </li>
    @if($canManage)
      <li class="nav-item" role="presentation">
        <button type="button" class="nav-link {{ $tab === 'requests' ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#paneRequests" role="tab">
          <i class="icon-base ti tabler-inbox icon-sm me-1"></i>{{ __('Requests to review') }}
          <span class="badge {{ $pending->count() ? 'bg-danger' : 'bg-label-secondary' }} ms-2">{{ $pending->count() }}</span>
        </button>
      </li>
    @endif
  </ul>
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#proposeModal">
    <i class="icon-base ti tabler-book-upload icon-sm me-1"></i>{{ __('Propose a spell') }}
  </button>
</div>

<div class="tab-content p-0">
  {{-- The book --}}
  <div class="tab-pane fade {{ $tab === 'book' ? 'show active' : '' }}" id="paneBook" role="tabpanel">
    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
      <input type="search" id="spellSearch" class="form-control spell-search" placeholder="{{ __('Search spells') }}" aria-label="{{ __('Search spells') }}">
      <small class="text-body-secondary">{{ __('Copying a spell into your own book costs the gold shown for its level. Your request goes to the admins and bailiffs.') }}</small>
    </div>
    <div class="row g-4">
      @foreach($costs as $level => $cost)
        @php $levelSpells = $spellsByLevel->get($level, collect()); @endphp
        <div class="col-12 col-md-6 col-xl-4 spell-level" data-level="{{ $level }}">
          <div class="card h-100 spell-level-card">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
              <h6 class="mb-0">{{ __('Level :level', ['level' => $level]) }} <span class="text-body-secondary fw-normal">· {{ $levelSpells->count() }}</span></h6>
              <span class="badge bg-label-warning"><i class="icon-base ti tabler-coin icon-xs me-1"></i>{{ number_format($cost) }} {{ __('gold') }}</span>
            </div>
            <ul class="list-group list-group-flush">
              @forelse($levelSpells as $spell)
                <li class="list-group-item spell-row" data-search="{{ mb_strtolower($spell->name.' '.$spell->notes) }}">
                  <span class="spell-name">
                    <span class="d-block text-truncate" title="{{ $spell->name }}">{{ $spell->name }}</span>
                    @if($spell->notes)<small class="d-block text-body-secondary spell-note">{{ $spell->notes }}</small>@endif
                  </span>
                  @if($canManage)
                    <button type="button" class="btn btn-xs btn-icon btn-text-secondary" data-bs-toggle="modal" data-bs-target="#editSpellModal"
                      data-spell-name="{{ $spell->name }}" data-spell-level="{{ $spell->level }}" data-spell-notes="{{ $spell->notes }}"
                      data-action="{{ route('valiant-shade.pages-spellbook.spells.update', $spell) }}"
                      data-delete-action="{{ route('valiant-shade.pages-spellbook.spells.destroy', $spell) }}"
                      aria-label="{{ __('Edit :spell', ['spell' => $spell->name]) }}" title="{{ __('Edit') }}">
                      <i class="icon-base ti tabler-pencil icon-xs"></i>
                    </button>
                  @endif
                  @if(in_array($spell->id, $myPendingSpellIds, true))
                    <span class="badge bg-label-warning">{{ __('Requested') }}</span>
                  @else
                    <button type="button" class="btn btn-xs btn-label-primary" data-bs-toggle="modal" data-bs-target="#learnModal"
                      data-spell-id="{{ $spell->id }}" data-spell-name="{{ $spell->name }}" data-spell-level="{{ $spell->level }}" data-spell-cost="{{ number_format($cost) }}"
                      data-action="{{ route('valiant-shade.pages-spellbook.learn', $spell) }}">
                      <i class="icon-base ti tabler-wand icon-xs me-1"></i>{{ __('Learn') }}
                    </button>
                  @endif
                </li>
              @empty
                <li class="list-group-item text-body-secondary small">{{ __('No spells of this level yet.') }}</li>
              @endforelse
            </ul>
          </div>
        </div>
      @endforeach
    </div>
    <div id="spellEmpty" class="text-center text-body-secondary py-6" hidden>{{ __('No spell matches your search.') }}</div>
  </div>

  {{-- My requests --}}
  <div class="tab-pane fade {{ $tab === 'mine' ? 'show active' : '' }}" id="paneMine" role="tabpanel">
    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr><th>{{ __('Spell') }}</th><th>{{ __('Request') }}</th><th>{{ __('Character') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th></tr>
          </thead>
          <tbody>
            @forelse($myRequests as $item)
              <tr>
                <td>{{ $item->spell?->name ?? '–' }} <small class="text-body-secondary">Lv{{ $item->spell?->level }}</small></td>
                <td>{{ $typeLabel[$item->type] ?? $item->type }}</td>
                <td>{{ $item->character_name ?? '–' }}</td>
                <td>
                  <span class="badge {{ $statusBadge[$item->status][0] ?? 'bg-label-secondary' }}">{{ $statusBadge[$item->status][1] ?? $item->status }}</span>
                  @if($item->decision_note)<div class="small text-body-secondary mt-1">{{ $item->decision_note }}</div>@endif
                </td>
                <td class="text-nowrap">{{ $item->created_at?->format('d.m.Y H:i') }}</td>
              </tr>
            @empty
              <tr><td colspan="5" class="text-center text-body-secondary py-6">{{ __('You have not sent any requests yet.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- Staff: approve or reject --}}
  @if($canManage)
    <div class="tab-pane fade {{ $tab === 'requests' ? 'show active' : '' }}" id="paneRequests" role="tabpanel">
      <div class="card mb-6">
        <div class="card-header"><h5 class="card-title mb-0">{{ __('Waiting for a decision') }}</h5></div>
        <div class="table-responsive">
          <table class="table mb-0">
            <thead>
              <tr><th>{{ __('Request') }}</th><th>{{ __('Spell') }}</th><th>{{ __('Who') }}</th><th>{{ __('Cost') }}</th><th>{{ __('Date') }}</th><th class="text-end">{{ __('Decision') }}</th></tr>
            </thead>
            <tbody>
              @forelse($pending as $item)
                <tr>
                  <td><span class="badge {{ $item->type === 'add' ? 'bg-label-info' : 'bg-label-primary' }}">{{ $typeLabel[$item->type] ?? $item->type }}</span></td>
                  <td>
                    <strong>{{ $item->spell?->name }}</strong> <small class="text-body-secondary">Lv{{ $item->spell?->level }}</small>
                    @if($item->message)<div class="small text-body-secondary spell-request-message">{{ $item->message }}</div>@endif
                  </td>
                  <td>
                    {{ $item->character_name ?? '–' }}
                    <div class="small text-body-secondary">{{ $item->user?->display_name ?? $item->user?->username }}</div>
                  </td>
                  <td class="text-nowrap">{{ $item->type === 'learn' ? number_format((float) $item->cost_gp).' '.__('gold') : '–' }}</td>
                  <td class="text-nowrap">{{ $item->created_at?->format('d.m.Y H:i') }}</td>
                  <td class="text-end" style="min-width: 16rem;">
                    <form method="POST" class="d-flex gap-2 justify-content-end">
                      @csrf
                      <input type="text" name="note" class="form-control form-control-sm" placeholder="{{ __('Note (optional)') }}" maxlength="1000">
                      <button type="submit" formaction="{{ route('valiant-shade.pages-spellbook.approve', $item) }}" class="btn btn-sm btn-success" title="{{ __('Approve') }}"><i class="icon-base ti tabler-check"></i></button>
                      <button type="submit" formaction="{{ route('valiant-shade.pages-spellbook.reject', $item) }}" class="btn btn-sm btn-danger" title="{{ __('Reject') }}"><i class="icon-base ti tabler-x"></i></button>
                    </form>
                  </td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center text-body-secondary py-6">{{ __('No requests are waiting.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">{{ __('Recent decisions') }}</h5></div>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead>
              <tr><th>{{ __('Request') }}</th><th>{{ __('Spell') }}</th><th>{{ __('Who') }}</th><th>{{ __('Status') }}</th><th>{{ __('Decided by') }}</th><th>{{ __('Date') }}</th></tr>
            </thead>
            <tbody>
              @forelse($decided as $item)
                <tr>
                  <td>{{ $typeLabel[$item->type] ?? $item->type }}</td>
                  <td>{{ $item->spell?->name }} <small class="text-body-secondary">Lv{{ $item->spell?->level }}</small></td>
                  <td>{{ $item->character_name ?? ($item->user?->display_name ?? '–') }}</td>
                  <td>
                    <span class="badge {{ $statusBadge[$item->status][0] ?? 'bg-label-secondary' }}">{{ $statusBadge[$item->status][1] ?? $item->status }}</span>
                    @if($item->decision_note)<div class="small text-body-secondary">{{ $item->decision_note }}</div>@endif
                  </td>
                  <td>{{ $item->decidedBy?->display_name ?? '–' }}</td>
                  <td class="text-nowrap">{{ $item->decided_at?->format('d.m.Y H:i') }}</td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-center text-body-secondary py-6">{{ __('Nothing decided yet.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif
</div>

{{-- Learn a spell --}}
<div class="modal fade" id="learnModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" class="modal-content" id="learnForm">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title">{{ __('Learn a spell') }}: <span id="learnSpellName"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <p class="mb-4">{{ __('Level') }} <strong id="learnSpellLevel"></strong> · <strong id="learnSpellCost"></strong> {{ __('gold') }}</p>
        @include('valiant-shade.content.pages.partials.spellbook-character-select', ['selectId' => 'learnCharacter'])
        <label class="form-label" for="learnMessage">{{ __('Message (optional)') }}</label>
        <textarea name="message" id="learnMessage" class="form-control" rows="2" maxlength="1000"></textarea>
        <small class="text-body-secondary d-block mt-3">{{ __('The admins and bailiffs get a notification. Approval is only recorded; no gold is taken from your character automatically.') }}</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary">{{ __('Send request') }}</button>
      </div>
    </form>
  </div>
</div>

@if($canManage)
{{-- Staff: correct or remove a spell --}}
<div class="modal fade" id="editSpellModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" class="modal-content" id="editSpellForm">
      @csrf @method('PUT')
      <div class="modal-header">
        <h5 class="modal-title">{{ __('Edit spell') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-8">
            <label class="form-label" for="editSpellName">{{ __('Spell name') }}</label>
            <input type="text" name="name" id="editSpellName" class="form-control" required maxlength="255">
          </div>
          <div class="col-4">
            <label class="form-label" for="editSpellLevel">{{ __('Level') }}</label>
            <select name="level" id="editSpellLevel" class="form-select" required>
              @foreach($costs as $level => $cost)
                <option value="{{ $level }}">{{ $level }} ({{ number_format($cost) }} {{ __('gold') }})</option>
              @endforeach
            </select>
          </div>
        </div>
        <label class="form-label" for="editSpellNotes">{{ __('Note') }}</label>
        <textarea name="notes" id="editSpellNotes" class="form-control" rows="2" maxlength="2000" placeholder="{{ __('e.g. where the scroll came from, who knows it') }}"></textarea>
      </div>
      <div class="modal-footer justify-content-between">
        <button type="submit" form="deleteSpellForm" class="btn btn-label-danger"><i class="icon-base ti tabler-trash icon-sm me-1"></i>{{ __('Remove from the book') }}</button>
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
          <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </div>
      </div>
    </form>
    <form method="POST" id="deleteSpellForm" onsubmit="return confirm(@js(__('Remove this spell from the book? Requests still waiting for it are rejected.')))">
      @csrf @method('DELETE')
    </form>
  </div>
</div>
@endif

{{-- Propose a new spell --}}
<div class="modal fade" id="proposeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('valiant-shade.pages-spellbook.propose') }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title">{{ __('Propose a spell') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-8">
            <label class="form-label" for="proposeName">{{ __('Spell name') }}</label>
            <input type="text" name="name" id="proposeName" class="form-control" required maxlength="255" value="{{ old('name') }}">
          </div>
          <div class="col-4">
            <label class="form-label" for="proposeLevel">{{ __('Level') }}</label>
            <select name="level" id="proposeLevel" class="form-select" required>
              @foreach($costs as $level => $cost)
                <option value="{{ $level }}" @selected((string) old('level') === (string) $level)>{{ $level }} ({{ number_format($cost) }} {{ __('gold') }})</option>
              @endforeach
            </select>
          </div>
        </div>
        @include('valiant-shade.content.pages.partials.spellbook-character-select', ['selectId' => 'proposeCharacter'])
        <label class="form-label" for="proposeMessage">{{ __('Message (optional)') }}</label>
        <textarea name="message" id="proposeMessage" class="form-control" rows="2" maxlength="1000" placeholder="{{ __('Where did the spell come from?') }}">{{ old('message') }}</textarea>
        <small class="text-body-secondary d-block mt-3">{{ __('The spell is added to the book after an admin or bailiff approves it.') }}</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary">{{ __('Send proposal') }}</button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', () => {
  // Turkish dotted and dotless i must match each other, whatever the browser language is
  const fold = text => text.toLocaleLowerCase('tr').replaceAll('ı', 'i').normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  const search = document.getElementById('spellSearch');
  const rows = [...document.querySelectorAll('.spell-row')];
  const texts = rows.map(row => fold(row.dataset.search));
  search?.addEventListener('input', () => {
    const term = fold(search.value.trim());
    let shown = 0;
    rows.forEach((row, index) => {
      const match = !term || texts[index].includes(term);
      row.hidden = !match;
      shown += match ? 1 : 0;
    });
    document.querySelectorAll('.spell-level').forEach(level => {
      level.hidden = term !== '' && !level.querySelector('.spell-row:not([hidden])');
    });
    document.getElementById('spellEmpty').hidden = shown > 0;
  });

  const learnModal = document.getElementById('learnModal');
  learnModal?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    if (!button) return;
    document.getElementById('learnForm').action = button.dataset.action;
    document.getElementById('learnSpellName').textContent = button.dataset.spellName;
    document.getElementById('learnSpellLevel').textContent = button.dataset.spellLevel;
    document.getElementById('learnSpellCost').textContent = button.dataset.spellCost;
  });

  document.getElementById('editSpellModal')?.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    if (!button) return;
    document.getElementById('editSpellForm').action = button.dataset.action;
    document.getElementById('deleteSpellForm').action = button.dataset.deleteAction;
    document.getElementById('editSpellName').value = button.dataset.spellName;
    document.getElementById('editSpellLevel').value = button.dataset.spellLevel;
    document.getElementById('editSpellNotes').value = button.dataset.spellNotes || '';
  });
});
</script>
@endsection
