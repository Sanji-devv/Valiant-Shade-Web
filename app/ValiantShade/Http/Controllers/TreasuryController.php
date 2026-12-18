<?php

namespace App\ValiantShade\Http\Controllers;

use App\Models\GuildTreasuryDue;
use App\Models\GuildTreasuryEntry;
use App\Models\User;
use App\ValiantShade\Services\Treasury\TreasuryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Guild treasury ("Lonca Kasası"): every member can read it; admins and bailiffs keep the book.
 */
class TreasuryController extends Controller
{
    public function __construct(private TreasuryService $treasury) {}

    public function index(Request $request): View
    {
        $months = $this->treasury->months();
        $period = is_string($request->query('period')) ? $request->query('period') : '';
        $hasOpening = GuildTreasuryEntry::query()->where('period', GuildTreasuryEntry::OPENING_PERIOD)->exists();
        $knownPeriods = $months->pluck('period')->when($hasOpening, fn ($periods) => $periods->push(GuildTreasuryEntry::OPENING_PERIOD));
        if (! $knownPeriods->contains($period)) {
            $period = $months->first()['period'] ?? now()->format('Y-m');
        }

        $canManage = $this->canManage($request->user());
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $searchKind = in_array($request->query('kind'), GuildTreasuryEntry::KINDS, true) ? $request->query('kind') : null;

        return view('valiant-shade.content.pages.pages-treasury', [
            'search' => $search,
            'searchKind' => $searchKind,
            'searchResult' => mb_strlen($search) >= 2 ? $this->treasury->search($search, $searchKind) : null,
            'heroTotals' => $this->treasury->heroTotals(),
            'rankSources' => $canManage ? $this->treasury->rankSources() : [],
            'rankCounts' => $canManage ? array_map(fn (array $ranks) => $this->treasury->rankCount($ranks), $this->treasury->rankSources()) : [],
            'summary' => $this->treasury->summary(),
            'months' => $months,
            'hasOpening' => $hasOpening,
            'period' => $period,
            'periodLabel' => $this->treasury->periodLabel($period),
            'entries' => $this->treasury->entriesFor($period),
            'trend' => $this->treasury->balanceTrend(),
            'upkeep' => $this->treasury->currentUpkeep(),
            'dues' => $canManage ? GuildTreasuryDue::query()->orderByRaw('paid_at IS NOT NULL')->orderBy('character_name')->get() : collect(),
            'canManage' => $canManage,
            'kinds' => GuildTreasuryEntry::KINDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $this->validated($request);

        GuildTreasuryEntry::create($data + [
            'source' => TreasuryService::SOURCE_MANUAL,
            'created_by' => $request->user()->id,
            'position' => (int) GuildTreasuryEntry::query()->inPeriod($data['period'])->max('position') + 1,
        ]);

        return $this->back($data['period'], __('Treasury entry added.'), $data['kind']);
    }

    public function update(Request $request, GuildTreasuryEntry $entry): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $this->validated($request, $entry);
        $entry->update($data);

        return $this->back($entry->period, __('Treasury entry updated.'), $entry->kind);
    }

    public function destroy(Request $request, GuildTreasuryEntry $entry): RedirectResponse
    {
        $this->authorizeManage($request);
        $period = $entry->period;
        $kind = $entry->kind;
        $entry->delete();

        return $this->back($period, __('Treasury entry deleted.'), $kind);
    }

    public function togglePaid(Request $request, GuildTreasuryEntry $entry): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless($entry->kind === GuildTreasuryEntry::KIND_HERO_CASHOUT, 422);
        $entry->update(['is_paid' => ! $entry->is_paid]);

        return $this->back($entry->period, $entry->is_paid ? __('Marked as paid.') : __('Marked as unpaid.'), $entry->kind);
    }

    public function updateUpkeep(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate([
            'multiplier' => ['required', 'numeric', 'min:0', 'max:100'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.label' => ['nullable', 'string', 'max:100'],
            'lines.*.count' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'lines.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'lines.*.source' => ['nullable', 'string', Rule::in(array_keys($this->treasury->rankSources()))],
        ]);

        if (collect($data['lines'])->every(fn (array $line) => trim((string) ($line['label'] ?? '')) === '')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'lines' => __('Keep at least one line with a name. To stop the upkeep, set its rate to 0.'),
            ]);
        }

        $sources = $this->treasury->rankSources();
        $lines = array_map(fn (array $line) => [
            'label' => (string) ($line['label'] ?? ''),
            'count' => (float) ($line['count'] ?? 0),
            'rate' => (float) ($line['rate'] ?? 0),
            'ranks' => $sources[$line['source'] ?? ''] ?? [],
        ], $data['lines']);

        $period = $this->treasury->updateUpkeep($lines, (float) $data['multiplier'], $request->user());

        return redirect()
            ->route('valiant-shade.pages-treasury', ['period' => $request->input('period'), 'tab' => 'upkeep'])
            ->with('success', __('Daily upkeep is now :amount SP.', ['amount' => number_format($period->daily_sp, 2)]));
    }

    public function syncUpkeep(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $result = $this->treasury->syncUpkeepCounts($request->user());

        return redirect()
            ->route('valiant-shade.pages-treasury', ['period' => $request->input('period'), 'tab' => 'upkeep'])
            ->with('success', $result['changed']
                ? __('Rank counts changed; daily upkeep is now :amount SP.', ['amount' => number_format($result['daily_after'], 2)])
                : __('Rank counts are unchanged.'));
    }

    public function storeDue(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validate([
            'character_name' => ['required', 'string', 'max:255'],
            'player_name' => ['nullable', 'string', 'max:255'],
            'amount_sp' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);
        GuildTreasuryDue::create($data + ['source' => TreasuryService::SOURCE_MANUAL]);

        return redirect()
            ->route('valiant-shade.pages-treasury', ['period' => $request->input('period'), 'tab' => 'dues'])
            ->with('success', __('Payment added.'));
    }

    public function toggleDue(Request $request, GuildTreasuryDue $due): RedirectResponse
    {
        $this->authorizeManage($request);
        $due->update(['paid_at' => $due->paid_at ? null : now()]);

        return redirect()
            ->route('valiant-shade.pages-treasury', ['period' => $request->input('period'), 'tab' => 'dues'])
            ->with('success', $due->paid_at ? __('Marked as paid.') : __('Marked as unpaid.'));
    }

    public function destroyDue(Request $request, GuildTreasuryDue $due): RedirectResponse
    {
        $this->authorizeManage($request);
        $due->delete();

        return redirect()
            ->route('valiant-shade.pages-treasury', ['period' => $request->input('period'), 'tab' => 'dues'])
            ->with('success', __('Payment deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?GuildTreasuryEntry $entry = null): array
    {
        $data = $request->validate([
            'kind' => [$entry ? 'sometimes' : 'required', Rule::in(GuildTreasuryEntry::KINDS)],
            'period' => ['required', 'regex:/^(\d{4}-(0[1-9]|1[0-2])|0000-00)$/'],
            'entry_date' => ['nullable', 'date'],
            // A quest can have only an expense, as most quest lines in the sheet do.
            'amount_sp' => [Rule::requiredIf(fn () => ($request->input('kind') ?? $entry?->kind) !== GuildTreasuryEntry::KIND_QUEST), 'nullable', 'numeric', 'min:0', 'max:1000000000'],
            'expense_sp' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'description' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_paid' => ['nullable', 'boolean'],
        ]);

        $kind = $data['kind'] ?? $entry?->kind;
        if ($kind === GuildTreasuryEntry::KIND_QUEST && empty($data['description']) && empty($data['amount_sp']) && empty($data['expense_sp'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'description' => __('Enter the quest name, its income or its expense.'),
            ]);
        }
        $period = $data['period'];
        if (! empty($data['entry_date']) && $period !== GuildTreasuryEntry::OPENING_PERIOD) {
            $period = Carbon::parse($data['entry_date'])->format('Y-m');
        }

        $result = [
            'kind' => $kind,
            'period' => $period,
            'entry_date' => $data['entry_date'] ?? null,
            'amount_sp' => (float) ($data['amount_sp'] ?? 0),
            'expense_sp' => $kind === GuildTreasuryEntry::KIND_QUEST ? (float) ($data['expense_sp'] ?? 0) : 0,
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            'is_paid' => $kind === GuildTreasuryEntry::KIND_HERO_CASHOUT ? $request->boolean('is_paid') : true,
        ];

        if ($kind === GuildTreasuryEntry::KIND_HERO_CASHOUT) {
            $result['character_id'] = $result['description'] ? $this->treasury->matchCharacterId($result['description']) : null;
        }

        return $result;
    }

    private function back(string $period, string $message, ?string $tab = null): RedirectResponse
    {
        return redirect()
            ->route('valiant-shade.pages-treasury', array_filter(['period' => $period, 'tab' => $tab]))
            ->with('success', $message);
    }

    private function canManage(?User $user): bool
    {
        return $user !== null && $user->isBailiff();
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($this->canManage($request->user()), 403);
    }
}
