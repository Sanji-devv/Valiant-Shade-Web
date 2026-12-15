{{-- Read-only report. Filled by openReportDetail() on the quest reports page. --}}
<div class="modal fade" id="questReportDetailModal" tabindex="-1" aria-labelledby="modalReportTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content quest-report-editor">
      <div class="modal-header border-bottom px-4 py-3">
        <div class="d-flex align-items-center gap-3 min-w-0">
          <span class="avatar flex-shrink-0"><span class="avatar-initial rounded" id="modalReportIcon"></span></span>
          <div class="min-w-0">
            <h5 class="modal-title mb-0 text-truncate" id="modalReportTitle"></h5>
            <small class="text-body-secondary"><span id="modalReportTier"></span> · <span id="modalReportDate"></span></small>
          </div>
          <span class="badge flex-shrink-0" id="modalReportStatusBadge"></span>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>

      <div class="modal-body p-0">
        <div class="row g-0 qr-layout">
          <div class="col-lg-8">
            <section class="qr-section">
              <dl class="qd-facts mb-0">
                <div><dt>{{ __('Game Master') }}</dt><dd id="modalReportGm"></dd></div>
                <div><dt>{{ __('Level') }}</dt><dd id="modalReportLevel"></dd></div>
                <div><dt>{{ __('Location') }}</dt><dd id="modalReportLocation"></dd></div>
                <div><dt>{{ __('Enemies') }}</dt><dd id="modalReportEnemies"></dd></div>
              </dl>
            </section>
            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-feather"></i>{{ __('Report') }}</h6>
              <p class="qd-story mb-0" id="modalReportFullText"></p>
            </section>
            <section class="qr-section">
              <div class="d-flex align-items-center justify-content-between mb-4">
                <h6 class="qr-section-title mb-0"><i class="icon-base ti tabler-users"></i>{{ __('Party') }}</h6>
                <span class="badge bg-label-primary" id="modalReportPartyCount"></span>
              </div>
              <ul class="qr-roster list-unstyled mb-0" id="modalReportPartyList"></ul>
            </section>
          </div>
          <aside class="col-lg-4 qr-aside">
            <div class="qr-summary">
              <div class="text-body-secondary">{{ __('XP per player') }}</div>
              <div class="qr-summary-value" id="modalReportAvgReward"></div>
              <dl class="qr-breakdown mb-0">
                <div><dt>{{ __('Total XP') }}</dt><dd id="modalReportTotalXp"></dd></div>
                <div><dt>{{ __('Guild cut') }}</dt><dd id="modalReportGuildCut"></dd></div>
                <div><dt>{{ __('Vault cut') }}</dt><dd id="modalReportDepoCut"></dd></div>
                <div><dt>{{ __('Report cut') }}</dt><dd id="modalReportRaporCut"></dd></div>
                <div><dt>{{ __('Extra reward') }}</dt><dd id="modalReportExtra"></dd></div>
                <div class="qr-breakdown-total"><dt>{{ __('Net pool') }}</dt><dd id="modalReportNetPool"></dd></div>
                <div><dt>{{ __('Players') }}</dt><dd id="modalReportPlayers"></dd></div>
              </dl>
            </div>
          </aside>
        </div>
      </div>

      <div class="modal-footer border-top px-4 py-3">
        <a href="{{ route('valiant-shade.pages-archive') }}" class="btn btn-text-secondary me-sm-auto" id="btnModalOpenArchive">
          <i class="icon-base ti tabler-books icon-sm me-2"></i><span id="btnModalOpenArchiveLabel">{{ __('View in Quest Archive') }}</span>
        </a>
        <button type="button" class="btn btn-label-secondary" id="btnModalDistributeXp"><i class="icon-base ti tabler-bolt icon-sm me-2"></i>{{ __('Distribute XP') }}</button>
        <button type="button" class="btn btn-primary" id="btnModalEditReport"><i class="icon-base ti tabler-edit icon-sm me-2"></i>{{ __('Edit') }}</button>
      </div>
    </div>
  </div>
</div>
