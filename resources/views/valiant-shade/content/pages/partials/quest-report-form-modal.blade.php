{{-- Shared add/edit quest report form. $mode: 'add' | 'edit'. Behaviour lives in createReportForm() on the page. --}}
@php
  $editing = $mode === 'edit';
  $M = ucfirst($mode);
  $p = $mode . 'Report';
@endphp
<div class="modal fade" id="modal{{ $M }}QuestReport" tabindex="-1" aria-labelledby="{{ $p }}Heading" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="form{{ $M }}QuestReport" class="modal-content quest-report-editor" autocomplete="off">
      @csrf

      <div class="modal-header border-bottom px-4 py-3">
        <div class="d-flex align-items-center gap-3 min-w-0">
          <div class="avatar flex-shrink-0">
            <span class="avatar-initial rounded bg-label-primary">
              <i class="icon-base ti {{ $editing ? 'tabler-edit' : 'tabler-file-plus' }} icon-md"></i>
            </span>
          </div>
          <div class="min-w-0">
            <h5 class="modal-title mb-0" id="{{ $p }}Heading">{{ $editing ? __('Edit Quest Report') : __('Create Quest Report') }}</h5>
            <small class="text-body-secondary d-block text-truncate" id="{{ $p }}Subtitle">{{ $editing ? '' : __('XP shares update as you fill in the form.') }}</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
      </div>

      <div class="modal-body p-0">
        <div class="row g-0 qr-layout">

          <div class="col-lg-8 qr-main">
            <div class="alert alert-danger d-none mx-4 mt-4 mb-0" id="{{ $p }}Error" role="alert" tabindex="-1"></div>

            {{-- Quest --}}
            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-sword"></i>{{ __('Quest') }}</h6>
              <div class="row g-4">
                <div class="col-12">
                  <label class="form-label" for="{{ $p }}Title">{{ __('Quest Name') }} <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="title" id="{{ $p }}Title" maxlength="255" placeholder="{{ __('e.g. Vault Funds') }}" required />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="{{ $p }}Date">{{ __('Date') }} <span class="text-danger">*</span></label>
                  <input type="date" class="form-control" name="date" id="{{ $p }}Date" required />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="{{ $p }}Gm">{{ __('Game Master') }} <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="gm" id="{{ $p }}Gm" list="knownGmsList" maxlength="100" placeholder="Shalvaz, Bart..." required />
                </div>

                <div class="col-12">
                  <fieldset>
                    <legend class="form-label">{{ __('Quest Type') }} <span class="text-danger">*</span></legend>
                    <div class="qr-choices qr-choices-3">
                      @foreach([
                        ['none', __('Side Quest'), '1x XP', 'tabler-compass'],
                        ['main', __('Main Quest'), '1x XP', 'tabler-flag'],
                        ['epic', __('Epic Main Quest'), '3x XP', 'tabler-crown'],
                      ] as [$value, $label, $hint, $icon])
                        <div>
                          <input type="radio" class="btn-check" name="mq" id="{{ $p }}Mq-{{ $value }}" value="{{ $value }}" required />
                          <label class="qr-choice" for="{{ $p }}Mq-{{ $value }}">
                            <i class="icon-base ti {{ $icon }}"></i>
                            <span class="qr-choice-text">{{ $label }}<small>{{ $hint }}</small></span>
                          </label>
                        </div>
                      @endforeach
                    </div>
                  </fieldset>
                </div>

                <div class="col-sm-6">
                  <fieldset id="{{ $p }}Status">
                    <legend class="form-label">{{ __('Quest Result') }} <span class="text-danger">*</span></legend>
                    <div class="qr-choices qr-choices-2">
                      <div>
                        <input type="radio" class="btn-check" name="status" id="{{ $p }}Status-success" value="success" checked />
                        <label class="qr-choice qr-choice-success" for="{{ $p }}Status-success">
                          <i class="icon-base ti tabler-check"></i><span>{{ __('Successful') }}</span>
                        </label>
                      </div>
                      <div>
                        <input type="radio" class="btn-check" name="status" id="{{ $p }}Status-failed" value="failed" />
                        <label class="qr-choice qr-choice-danger" for="{{ $p }}Status-failed">
                          <i class="icon-base ti tabler-x"></i><span>{{ __('Failed') }}</span>
                        </label>
                      </div>
                    </div>
                  </fieldset>
                </div>

                <div class="col-sm-6">
                  <div class="d-flex align-items-center justify-content-between">
                    <label class="form-label" for="{{ $p }}Level">{{ __('Quest Level') }} <span class="text-danger">*</span></label>
                    <small class="text-body-secondary mb-1" id="{{ $p }}LevelBadge"></small>
                  </div>
                  <div class="input-group">
                    <button type="button" class="btn btn-outline-secondary btn-icon" data-level-step="-1" aria-label="{{ __('Decrease level') }}"><i class="icon-base ti tabler-minus"></i></button>
                    <input type="number" class="form-control text-center fw-semibold" name="level" id="{{ $p }}Level" min="1" max="20" step="1" inputmode="numeric" aria-describedby="{{ $p }}LevelBadge" />
                    <button type="button" class="btn btn-outline-secondary btn-icon" data-level-step="1" aria-label="{{ __('Increase level') }}"><i class="icon-base ti tabler-plus"></i></button>
                  </div>
                  <div class="form-check form-switch mt-2 mb-0">
                    <input type="checkbox" class="form-check-input" id="{{ $p }}LevelAuto" @checked(! $editing) />
                    <label class="form-check-label small" for="{{ $p }}LevelAuto">{{ __('Use party average') }}</label>
                  </div>
                </div>
              </div>
            </section>

            {{-- Party --}}
            <section class="qr-section">
              <div class="d-flex align-items-center justify-content-between mb-4">
                <h6 class="qr-section-title mb-0"><i class="icon-base ti tabler-users"></i>{{ __('Party') }}</h6>
                <span class="badge bg-label-primary" id="{{ $p }}PartyCountLabel"></span>
              </div>
              <div class="row g-4">
                <div class="col-sm-6">
                  <label class="form-label" for="{{ $p }}Reporter">{{ __('Reporter') }} <span class="text-danger">*</span></label>
                  <div class="input-group input-group-merge">
                    <span class="input-group-text"><i class="icon-base ti tabler-feather"></i></span>
                    <input type="text" class="form-control" name="reporter" id="{{ $p }}Reporter" list="knownAdventurersList" maxlength="100" placeholder="{{ __('e.g., Tolrun, Leothar...') }}" required />
                  </div>
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="input{{ $M }}OtherPlayer">{{ __('Other Players') }}</label>
                  <div class="input-group">
                    <input type="text" class="form-control" id="input{{ $M }}OtherPlayer" list="knownAdventurersList" placeholder="{{ __('Type or select character name...') }}" aria-describedby="{{ $p }}PlayersHelp" />
                    <button type="button" class="btn btn-primary" id="btn{{ $M }}OtherPlayerBtn"><i class="icon-base ti tabler-plus me-1"></i>{{ __('Add to party') }}</button>
                  </div>
                  <div class="form-text" id="{{ $p }}PlayersHelp">{{ __('Press Enter to add. Separate several names with commas.') }}</div>
                </div>
              </div>
              <ul class="list-unstyled qr-roster mt-4 mb-0" id="live{{ $M }}PlayersDistributionList"></ul>
              <button type="button" class="btn btn-sm btn-text-danger mt-2 d-none" id="btnClearAll{{ $M }}OtherPlayersBtn">
                <i class="icon-base ti tabler-trash me-1"></i>{{ __('Kadroyu Temizle') }}
              </button>
              <div class="d-none mt-4" id="{{ $p }}Newcomers">
                <h6 class="mb-1">{{ __('New characters') }}</h6>
                <p class="small text-body-secondary mb-3">{{ __('These names are not registered yet. Enter their player and the starting level is calculated. Without a player they are saved under an Unknown account.') }}</p>
                <div class="qr-newcomers" id="{{ $p }}NewcomerList"></div>
              </div>
            </section>

            {{-- Cuts --}}
            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-coins"></i>{{ __('Cuts and extra reward') }}</h6>
              <div class="row g-4">
                <div class="col-sm-4">
                  <label class="form-label" for="{{ $p }}ExtraReward">{{ __('Extra reward') }}</label>
                  <div class="input-group input-group-merge">
                    <input type="number" min="0" step="0.01" class="form-control" name="extra_reward" id="{{ $p }}ExtraReward" placeholder="0" />
                    <span class="input-group-text">XP</span>
                  </div>
                </div>
                <div class="col-sm-4">
                  <label class="form-label" for="{{ $p }}DepoOverride">{{ __('Vault cut') }}</label>
                  <div class="input-group input-group-merge">
                    <input type="number" min="0" step="0.01" class="form-control" id="{{ $p }}DepoOverride" aria-describedby="{{ $p }}DepoDisplay" />
                    <span class="input-group-text">XP</span>
                  </div>
                  <div class="form-text" id="{{ $p }}DepoDisplay"></div>
                  <input type="hidden" name="depo_status" id="{{ $p }}DepoStatus" value="1" />
                </div>
                <div class="col-sm-4">
                  <label class="form-label" for="{{ $p }}RaporCut">{{ __('Report cut') }}</label>
                  <div class="input-group input-group-merge">
                    <input type="number" class="form-control" name="rapor_cut" id="{{ $p }}RaporCut" readonly aria-describedby="{{ $p }}RaporHelp" />
                    <span class="input-group-text">XP</span>
                  </div>
                  <div class="form-text" id="{{ $p }}RaporHelp">%10 Fix, {{ __('paid to the reporter') }}</div>
                </div>
              </div>
            </section>

            {{-- Story --}}
            <section class="qr-section">
              <h6 class="qr-section-title"><i class="icon-base ti tabler-book"></i>{{ __('Story') }}</h6>
              <div class="row g-4">
                <div class="col-sm-6">
                  <label class="form-label" for="{{ $p }}Location">{{ __('Location') }}</label>
                  <input type="text" class="form-control" name="location" id="{{ $p }}Location" maxlength="255" />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="{{ $p }}Enemies">{{ __('Enemies') }}</label>
                  <input type="text" class="form-control" name="enemies" id="{{ $p }}Enemies" maxlength="255" placeholder="{{ __('Enemy types...') }}" />
                </div>
                <div class="col-12">
                  <label class="form-label" for="{{ $p }}FullText">{{ __('Detailed Expedition Report / Briefing') }}</label>
                  <textarea class="form-control" name="full_report" id="{{ $p }}FullText" rows="5" placeholder="{{ __('Write quest narrative here...') }}"></textarea>
                </div>
              </div>
            </section>
          </div>

          {{-- Live summary --}}
          <aside class="col-lg-4 qr-aside">
            <div class="qr-summary">
              <div class="text-body-secondary">{{ __('XP per player') }}</div>
              <div class="qr-summary-value" id="live{{ $M }}AvgXpBadge">0</div>
              <small class="text-body-secondary" id="live{{ $M }}ReporterText"></small>

              <dl class="qr-breakdown">
                <div><dt>{{ __('Total XP') }}<small id="live{{ $M }}XpFormula"></small></dt><dd id="live{{ $M }}XpText"></dd></div>
                <div><dt>{{ __('Guild cut') }} <small>%5</small></dt><dd id="live{{ $M }}GuildCutText"></dd></div>
                <div><dt>{{ __('Vault cut') }} <small id="live{{ $M }}DepoCutNote"></small></dt><dd id="live{{ $M }}DepoCutText"></dd></div>
                <div><dt>{{ __('Report cut') }} <small>%10</small></dt><dd id="live{{ $M }}RaporCutText"></dd></div>
                <div><dt>{{ __('Extra reward') }}</dt><dd id="live{{ $M }}ExtraText"></dd></div>
                <div class="qr-breakdown-total"><dt>{{ __('Net pool') }}</dt><dd id="live{{ $M }}NetPoolText"></dd></div>
                <div><dt>{{ __('Players') }}</dt><dd id="live{{ $M }}PlayerCountText"></dd></div>
              </dl>

              @unless($editing)
                <p class="small text-body-secondary mb-2">{{ __('XP is automatically awarded to the reporter and all listed adventurers when the report is saved.') }}</p>
                <p class="small text-body-secondary mb-0">{{ __('Sahibi bilinmeyen maceracılar için girişe kapalı Unknown kullanıcı ve karakter kaydı oluşturulur.') }}</p>
              @else
                <p class="small text-body-secondary mb-0">{{ __('If XP for this report was already awarded, saving updates the players\' XP to the new amounts.') }}</p>
              @endunless
            </div>
          </aside>
        </div>
      </div>

      <div class="modal-footer border-top flex-nowrap px-4 py-3">
        <div class="me-auto d-lg-none">
          <small class="text-body-secondary d-block">{{ __('XP per player') }}</small>
          <span class="fw-semibold text-heading" id="live{{ $M }}AvgXpFooter">0</span>
        </div>
        <button type="button" class="btn btn-label-secondary d-none d-sm-inline-flex" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="btnSubmit{{ $M }}QuestReport">{{ $editing ? __('Save Changes') : __('Save & Distribute Quest Report') }}</button>
      </div>
    </form>
  </div>
</div>
