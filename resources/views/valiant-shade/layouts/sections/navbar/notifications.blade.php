{{-- Bell menu: the signed-in member's own notifications (spellbook requests and decisions, ...). --}}
@php
  $bellItems = collect();
  $bellUnread = 0;
  if (auth()->check()) {
      try {
          $bellItems = auth()->user()->notifications()->latest()->limit(15)->get();
          $bellUnread = auth()->user()->unreadNotifications()->count();
      } catch (\Illuminate\Database\QueryException $exception) {
          // The notifications table is created by a migration; until it runs the bell stays empty.
      }
  }
@endphp
<li class="nav-item dropdown-notifications navbar-dropdown dropdown me-3 me-xl-2">
  <a class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill"
    href="javascript:void(0);" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
    aria-label="{{ __('Notification') }}">
    <span class="position-relative">
      <i class="icon-base ti tabler-bell icon-22px text-heading"></i>
      @if($bellUnread)
        <span class="badge rounded-pill bg-danger badge-dot badge-notifications border"></span>
      @endif
    </span>
  </a>
  <ul class="dropdown-menu dropdown-menu-end p-0">
    <li class="dropdown-menu-header border-bottom">
      <div class="dropdown-header d-flex align-items-center py-3">
        <h6 class="mb-0 me-auto">{{ __('Notification') }}</h6>
        <div class="d-flex align-items-center h6 mb-0">
          @if($bellUnread)
            <span class="badge bg-label-primary me-2">{{ __(':count New', ['count' => $bellUnread]) }}</span>
            <form method="POST" action="{{ route('valiant-shade.notifications.read-all') }}" class="d-inline">
              @csrf
              <button type="submit" class="p-2 btn btn-icon" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ __('Mark all as read') }}">
                <i class="icon-base ti tabler-mail-opened text-heading"></i>
              </button>
            </form>
          @endif
        </div>
      </div>
    </li>
    <li class="dropdown-notifications-list scrollable-container">
      <ul class="list-group list-group-flush">
        @forelse($bellItems as $bellItem)
          @php $bell = $bellItem->data; @endphp
          <li class="list-group-item list-group-item-action dropdown-notifications-item {{ $bellItem->read_at ? 'marked-as-read' : '' }} p-0">
            <a href="{{ route('valiant-shade.notifications.open', $bellItem->id) }}" class="d-flex px-4 py-3 text-reset">
              <div class="flex-shrink-0 me-3">
                <div class="avatar">
                  <span class="avatar-initial rounded-circle bg-label-{{ $bell['color'] ?? 'primary' }}"><i class="icon-base ti {{ $bell['icon'] ?? 'tabler-bell' }}"></i></span>
                </div>
              </div>
              <div class="flex-grow-1">
                <h6 class="small mb-1">{{ $bell['title'] ?? __('Notification') }}</h6>
                <small class="mb-1 d-block text-body">{{ $bell['message'] ?? '' }}</small>
                <small class="text-body-secondary">{{ $bellItem->created_at?->diffForHumans() }}</small>
              </div>
              @unless($bellItem->read_at)
                <div class="flex-shrink-0 ms-2"><span class="badge badge-dot bg-primary"></span></div>
              @endunless
            </a>
          </li>
        @empty
          <li class="list-group-item text-center text-body-secondary py-6">
            <i class="icon-base ti tabler-bell-off d-block mb-2 icon-28px"></i>
            <small>{{ __('No notifications yet.') }}</small>
          </li>
        @endforelse
      </ul>
    </li>
  </ul>
</li>
