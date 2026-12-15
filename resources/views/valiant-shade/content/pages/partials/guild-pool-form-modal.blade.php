{{-- Guild pool values. The summary is filled by updateEditPoolLiveCalculator() on the quest reports page. --}}
@php $locked = $guildPoolData['dynamic_xp'] ?? false; @endphp
<div class="modal fade" id="modalEditGuildPool" tabindex="-1" aria-labelledby="editPoolHeading" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="formEditGuildPool" class="modal-content quest-report-editor" autocomplete="off">
      @csrf
      <div class="modal-header border-bottom px-4 py-3">
        <div class="d-flex align-items-center gap-3 min-w-0">
          <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-primary"><i class="icon-base ti tabler-shield-dollar icon-md"></i></span></span>
          <div class="min-w-0">
            <h5 class="modal-title mb-0" id="editPoolHeading">{{ __('Edit Guild XP & Rank Pool') }}</h5>
            <small class="text-body-secondary">{{ $locked ? __('Locked fields are calculated from the reports.') : __('Shares update as you type.') }}</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>

      <div class="modal-body p-0">
        <div class="row g-0 qr-layout">
          <div class="col-lg-8">
            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-book"></i>Wiki XP</h6>
              <div class="row g-4">
                <div class="col-sm-6">
                  <label class="form-label" for="editPoolWikiTotal">{{ __('Earned') }}</label>
                  <input type="number" step="any" class="form-control" id="editPoolWikiTotal" value="{{ $guildPoolData['wiki_xp']['total'] }}" />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="editPoolWikiDist">{{ __('Distributed') }}</label>
                  <input type="number" step="any" class="form-control" id="editPoolWikiDist" value="{{ $guildPoolData['wiki_xp']['distributed'] }}" />
                </div>
              </div>
            </section>

            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-shield"></i>{{ __('Guild') }}</h6>
              <div class="row g-4">
                <div class="col-sm-4">
                  <label class="form-label" for="editPoolGuildTotal">{{ __('Guild XP') }}</label>
                  <input type="number" step="any" class="form-control" id="editPoolGuildTotal" value="{{ $guildPoolData['guild_xp']['total'] }}" @disabled($locked) />
                </div>
                <div class="col-sm-4">
                  <label class="form-label" for="editPoolGuildNext">{{ __('Next level') }}</label>
                  <input type="number" step="any" class="form-control" id="editPoolGuildNext" value="{{ $guildPoolData['guild_xp']['next_level_threshold'] }}" @disabled($locked) />
                </div>
                <div class="col-sm-4">
                  <label class="form-label" for="editPoolGuildLevel">{{ __('Level') }}</label>
                  <input type="number" min="1" max="50" class="form-control" id="editPoolGuildLevel" value="{{ $guildPoolData['guild_xp']['level'] }}" @disabled($locked) />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="editPoolTotalVal">{{ __('Pool') }} <span class="text-danger">*</span></label>
                  <input type="number" step="any" class="form-control" id="editPoolTotalVal" value="{{ $guildPoolData['pool_total'] }}" required @disabled($locked) />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="editPoolExtraFund">{{ __('Extra Fund') }}</label>
                  <input type="number" step="any" class="form-control" id="editPoolExtraFund" value="{{ $guildPoolData['extra_fund'] }}" @disabled($locked) />
                </div>
              </div>
            </section>

            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-users"></i>{{ __('Ranks') }}</h6>
              <div class="table-responsive border rounded">
                <table class="table mb-0 pool-ranks-form">
                  <thead>
                    <tr>
                      <th scope="col">{{ __('Rank') }}</th>
                      <th scope="col" class="text-end">{{ __('Players') }}</th>
                      <th scope="col" class="text-end">{{ __('Spent XP') }}</th>
                      <th scope="col" class="text-end">{{ __('Net XP') }}</th>
                    </tr>
                  </thead>
                  <tbody id="editPoolRanksTableBody">
                    @foreach($guildPoolData['ranks'] as $rk)
                      <tr class="edit-rank-row" data-rank="{{ $rk['rank'] }}">
                        <td class="text-heading">{{ $rk['rank'] }}</td>
                        <td><input type="number" min="0" class="form-control text-end rank-input-count" data-rank="{{ $rk['rank'] }}" aria-label="{{ $rk['rank'] }}: {{ __('Players') }}" value="{{ $rk['current_count'] ?? 0 }}" @disabled($locked) /></td>
                        <td><input type="number" step="any" min="0" class="form-control text-end rank-input-spent" data-rank="{{ $rk['rank'] }}" aria-label="{{ $rk['rank'] }}: {{ __('Spent XP') }}" value="{{ $rk['spent_xp'] ?? 0 }}" @disabled($locked) /></td>
                        <td class="text-end rank-display-net" data-rank="{{ $rk['rank'] }}">{{ $rk['net_xp'] !== null ? number_format($rk['net_xp'], 2) : '-' }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </section>
          </div>

          <aside class="col-lg-4 qr-aside">
            <div class="qr-summary">
              <div class="text-body-secondary">{{ __('Share per expert') }}</div>
              <div class="qr-summary-value" id="livePoolPayBadge"></div>
              <dl class="qr-breakdown mb-0">
                <div><dt>{{ __('Wiki XP left') }}</dt><dd id="livePoolWikiRemText"></dd></div>
                <div><dt>{{ __('Expert capacity XP') }}</dt><dd id="livePoolUzmanCapText"></dd></div>
                <div><dt>{{ __('Ranks') }}</dt><dd id="livePoolRanksTotalText"></dd></div>
                <div><dt>{{ __('Extra Fund') }}</dt><dd id="livePoolExtraText"></dd></div>
                <div class="qr-breakdown-total"><dt>{{ __('Grand Total XP') }}</dt><dd id="livePoolGrandTotalText"></dd></div>
              </dl>
            </div>
          </aside>
        </div>
      </div>

      <div class="modal-footer border-top px-4 py-3">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="btnSubmitEditGuildPool">{{ __('Update Pool Values') }}</button>
      </div>
    </form>
  </div>
</div>
