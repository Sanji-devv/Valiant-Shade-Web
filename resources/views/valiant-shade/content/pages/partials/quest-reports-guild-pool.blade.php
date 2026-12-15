{{-- Guild pool tab of the quest reports page. Values are refreshed by updateGuildPoolDom(). --}}
@php
  $guildXp = $guildPoolData['guild_xp'];
  $wikiXp = $guildPoolData['wiki_xp'];
  $guildSpan = ($guildXp['next_level_threshold'] ?? $guildXp['base']) - $guildXp['base'];
  $guildProgress = $guildSpan > 0 ? min(100, max(0, ($guildXp['total'] - $guildXp['base']) / $guildSpan * 100)) : 100;
  $wikiProgress = $wikiXp['total'] > 0 ? min(100, max(0, $wikiXp['distributed'] / $wikiXp['total'] * 100)) : 0;
  $expertShare = $guildPoolData['pool_share_uzman'] !== null ? number_format($guildPoolData['pool_share_uzman'], 2) : '-';
@endphp

<div class="d-flex align-items-center justify-content-between flex-wrap gap-4 mb-6">
  <div>
    <div class="d-flex align-items-center flex-wrap gap-3 mb-1">
      <h5 class="mb-0">{{ __('Guild XP & Rank Pool') }}</h5>
      <span class="badge bg-label-secondary" id="poolLevelBadge">{{ __('Guild Level :level', ['level' => $guildXp['level']]) }}</span>
    </div>
    <p class="mb-0">
      {{ ($guildPoolData['dynamic_xp'] ?? false)
        ? __('Guild XP, expert pool and rank data are calculated automatically. Wiki XP remains a manual input.')
        : __('Guild XP, expert pool and rank allocations.') }}
    </p>
  </div>
  <div class="d-flex flex-wrap gap-3">
    @if(auth()->user()?->isAdmin())
      <input type="file" id="guildPoolJsonFile" accept=".json,application/json" class="d-none">
      <button type="button" class="btn btn-label-secondary" id="btnImportGuildPoolJson">
        <i class="icon-base ti tabler-database-import icon-sm me-2"></i><span>{{ __('Import Data') }}</span>
      </button>
    @endif
    <button type="button" class="btn btn-primary" id="btnOpenEditGuildPoolModal">
      <i class="icon-base ti tabler-edit icon-sm me-2"></i>{{ __('Edit Pool & Rank Data') }}
    </button>
  </div>
</div>

<div class="row g-6 mb-6">
  <div class="col-sm-6 col-xl-3">
    <div class="card h-100">
      <div class="card-body pool-stat">
        <div class="d-flex align-items-center gap-3">
          <span class="tone-icon"><i class="icon-base ti tabler-shield icon-24px"></i></span>
          <span>{{ __('Guild XP') }}</span>
        </div>
        <h4 id="kpiGuildXpTotalVal">{{ number_format($guildXp['total'], 2) }}</h4>
        <dl>
          <div><dt>{{ __('Next level') }}</dt><dd id="kpiGuildTargetVal">{{ number_format($guildXp['next_level_threshold'] ?? 0, 2) }}</dd></div>
          <div><dt>{{ __('Remaining') }}</dt><dd id="kpiGuildRemainingVal">{{ number_format($guildXp['remaining'] ?? 0, 2) }}</dd></div>
        </dl>
        <div class="progress"><div class="progress-bar bg-secondary" id="guildProgressBar" role="progressbar" aria-label="{{ __('Guild XP') }}" style="width: {{ $guildProgress }}%;" aria-valuenow="{{ $guildProgress }}" aria-valuemin="0" aria-valuemax="100"></div></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card h-100">
      <div class="card-body pool-stat">
        <div class="d-flex align-items-center gap-3">
          <span class="tone-icon"><i class="icon-base ti tabler-book icon-24px"></i></span>
          <span>{{ __('Wiki XP left') }}</span>
        </div>
        <h4 id="kpiWikiRemainingVal">{{ number_format($wikiXp['remaining'], 2) }}</h4>
        <dl>
          <div><dt>{{ __('Earned') }}</dt><dd id="kpiWikiTotalVal">{{ number_format($wikiXp['total'], 2) }}</dd></div>
          <div><dt>{{ __('Distributed') }}</dt><dd id="kpiWikiDistVal">{{ number_format($wikiXp['distributed'], 2) }}</dd></div>
        </dl>
        <div class="progress"><div class="progress-bar bg-secondary" id="wikiProgressBar" role="progressbar" aria-label="{{ __('Distributed') }}" style="width: {{ $wikiProgress }}%;" aria-valuenow="{{ $wikiProgress }}" aria-valuemin="0" aria-valuemax="100"></div></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card h-100">
      <div class="card-body pool-stat">
        <div class="d-flex align-items-center gap-3">
          <span class="tone-icon"><i class="icon-base ti tabler-user-star icon-24px"></i></span>
          <span>{{ __('Share per expert') }}</span>
        </div>
        <h4 id="kpiPoolPayVal">{{ $expertShare }}</h4>
        <dl>
          <div><dt>{{ __('Pool') }}</dt><dd id="kpiPoolTotalVal">{{ number_format($guildPoolData['pool_total'], 2) }}</dd></div>
          <div><dt>{{ __('Experts') }}</dt><dd id="kpiExpertCountVal">{{ $expertRow['current_count'] ?? 0 }}</dd></div>
        </dl>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card h-100">
      <div class="card-body pool-stat">
        <div class="d-flex align-items-center gap-3">
          <span class="tone-icon"><i class="icon-base ti tabler-coins icon-24px"></i></span>
          <span>{{ __('Grand Total XP') }}</span>
        </div>
        <h4 id="kpiGrandTotalVal">{{ number_format($guildPoolData['grand_total_xp'], 2) }}</h4>
        <dl>
          <div><dt>{{ __('Ranks') }}</dt><dd id="kpiRanksTotalVal">{{ number_format($guildPoolData['ranks_total_spent'], 2) }}</dd></div>
          <div><dt>{{ __('Extra Fund') }}</dt><dd id="kpiExtraFundVal">{{ number_format($guildPoolData['extra_fund'], 2) }}</dd></div>
        </dl>
      </div>
    </div>
  </div>
</div>

<div class="card mb-6">
  <h5 class="card-header">{{ __('Ranks & XP Allocation Table') }}</h5>
  <div class="table-responsive">
    <table class="table" id="guildRanksTable">
      <thead>
        <tr>
          <th scope="col">{{ __('Rank') }}</th>
          <th scope="col">{{ __('Capacity') }}</th>
          <th scope="col">{{ __('Players') }}</th>
          <th scope="col">{{ __('Capacity XP') }}</th>
          <th scope="col">{{ __('Current XP') }}</th>
          <th scope="col">{{ __('Net XP') }}</th>
          <th scope="col">{{ __('Spent XP') }}</th>
        </tr>
      </thead>
      <tbody id="guildRanksTableBody">
        @foreach($guildPoolData['ranks'] as $rk)
          <tr>
            <td>
              <span class="badge bg-label-secondary">{{ $rk['rank'] }}</span>
              <details class="pool-formula"><summary>{{ __('Formula') }}</summary>{{ $rk['formula_desc'] ?? '-' }}</details>
            </td>
            <td>{{ $rk['capacity'] !== null ? number_format($rk['capacity'], 2) : '-' }}</td>
            <td>{{ number_format($rk['current_count']) }}</td>
            <td>{{ $rk['capacity_xp'] !== null ? number_format($rk['capacity_xp'], 2) : '-' }}</td>
            <td>{{ $rk['current_xp'] !== null ? number_format($rk['current_xp'], 2) : '-' }}</td>
            <td>{{ $rk['net_xp'] !== null ? number_format($rk['net_xp'], 2) : '-' }}</td>
            <td class="fw-medium text-heading">{{ number_format($rk['spent_xp'], 2) }}</td>
          </tr>
        @endforeach
      </tbody>
      <tfoot>
        <tr>
          <td>{{ __('Total Ranks') }}</td>
          <td id="ranksTableTotalCapacity">{{ number_format($guildPoolData['total_capacity'] ?? 0, 2) }}</td>
          <td id="ranksTableTotalMembers">{{ $guildPoolData['total_count'] ?? array_sum(array_column($guildPoolData['ranks'], 'current_count')) }}</td>
          <td id="ranksTableTotalCapacityXp">{{ number_format($guildPoolData['total_capacity_xp'] ?? 0, 2) }}</td>
          <td id="ranksTableTotalCurrentXp">{{ number_format($guildPoolData['total_current_xp'] ?? 0, 2) }}</td>
          <td id="ranksTableTotalNetXp">{{ number_format($guildPoolData['total_net_xp'] ?? 0, 2) }}</td>
          <td id="ranksTableTotalSpent">{{ number_format($guildPoolData['ranks_total_spent'], 2) }}</td>
        </tr>
        <tr>
          <td colspan="6">{{ __('Extra Fund') }}</td>
          <td id="ranksTableExtraFund">{{ number_format($guildPoolData['extra_fund'], 2) }}</td>
        </tr>
        <tr>
          <td colspan="6">{{ __('Grand Total XP') }}</td>
          <td id="ranksTableGrandTotal">{{ number_format($guildPoolData['grand_total_xp'], 2) }}</td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<details class="card pool-details mb-6">
  <summary class="card-header">{{ __('Expert share simulator') }}<i class="icon-base ti tabler-chevron-down"></i></summary>
  <div class="card-body">
    <div class="row g-4">
      <div class="col-md-4">
        <label class="form-label" for="simPoolInput">{{ __('Pool') }}</label>
        <input type="number" step="1000" class="form-control" id="simPoolInput" value="{{ $guildPoolData['pool_total'] }}">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="simUzmanInput">{{ __('Expert Count') }}</label>
        <input type="number" min="1" max="100" class="form-control" id="simUzmanInput" value="{{ $expertRow['current_count'] ?? 1 }}">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="simGuildXpInput">{{ __('Guild XP') }}</label>
        <input type="number" step="1000" class="form-control" id="simGuildXpInput" value="{{ $guildXp['total'] }}">
      </div>
      <div class="col-md-4">
        <span class="text-body-secondary d-block">{{ __('Share per expert') }}</span>
        <span class="h5" id="simUzmanPayOutput">{{ $expertShare }}</span>
      </div>
      <div class="col-md-8">
        <span class="text-body-secondary d-block">{{ __('Expert capacity XP (60% of guild XP)') }}</span>
        <span class="h5" id="simUzmanCapOutput">{{ number_format($guildXp['total'] * 0.60, 2) }} XP</span>
      </div>
    </div>
  </div>
</details>

@php
  $formulaGroups = [
      __('Wiki & Guild Formulas') => [
          [__('Wiki XP left'), '=BW2-BX2'],
          [__('Guild XP'), '=SUM(G2:G)'],
          [__('Wiki XP earned'), '=SUM(BT:BT)'],
          [__('Quests'), "=COUNTA('Görev Raporları'!A2:A)"],
          [__('Total quest volume'), '=SUM(E2:E)+SUM(G2:G)+SUM(H2:H)'],
      ],
      __('Pool & Net Share Formulas') => [
          [__('Pool'), '=CA2-CA4-CA10-SUM(CA12:CA16)'],
          [__('Share per expert'), '=BV5/(BW11+BW17)'],
          ['Kıdemli, '.__('Net XP'), '=CA12/BW12'],
          ['Üye, '.__('Net XP'), '=CA13/BW13'],
          ['Clerk, '.__('Net XP'), '=CA14/BW14'],
          [__('Spent XP'), "=SUMIF('Player XP Tracker'!E:E, BU, H:H)"],
      ],
      __('Capacity & Equivalence Formulas') => [
          ['Uzman, '.__('Capacity XP'), '=BW3*0.6'],
          ['Uzman, '.__('Capacity'), '=(BV10+BV13)/10'],
          ['Kıdemli, '.__('Capacity'), '=BV13/2'],
          ['Clerk, '.__('Capacity'), '=SUM(BV9:BV10)'],
          ['Aday, '.__('Capacity'), '=SUM(BV9:BV13)'],
          [__('Current XP'), '=MIN(BX11,BX11*BV11/BW11)'],
      ],
  ];
@endphp
<details class="card pool-details">
  <summary class="card-header">{{ __('Formula Documentation') }}<i class="icon-base ti tabler-chevron-down"></i></summary>
  <div class="card-body">
    <div class="row g-6">
      @foreach($formulaGroups as $groupName => $formulas)
        <div class="col-lg-4">
          <h6 class="mb-3">{{ $groupName }}</h6>
          <dl class="pool-formulas mb-0">
            @foreach($formulas as [$meaning, $formula])
              <div><dt>{{ $meaning }}</dt><dd><code>{{ $formula }}</code></dd></div>
            @endforeach
          </dl>
        </div>
      @endforeach
    </div>
  </div>
</details>
