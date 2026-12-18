<?php

namespace App\ValiantShade\Http\Controllers;

use App\Models\Character;
use App\Models\GuildSpell;
use App\Models\GuildSpellRequest;
use App\Models\User;
use App\ValiantShade\Services\Spellbook\SpellbookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Guild spellbook ("Lonca Büyü Kitabı"). Members propose spells and ask to learn them;
 * admins and bailiffs approve or reject in the "Requests" tab.
 */
class SpellbookController extends Controller
{
    public function __construct(private SpellbookService $spellbook) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $canManage = $user->isBailiff();

        $spells = GuildSpell::query()->approved()->orderBy('level')->orderBy('name')->get();

        $pending = $canManage
            ? GuildSpellRequest::query()->pending()->with(['spell', 'user'])->latest()->get()
            : collect();
        $decided = $canManage
            ? GuildSpellRequest::query()->where('status', '!=', GuildSpellRequest::STATUS_PENDING)
                ->with(['spell', 'user', 'decidedBy'])->latest('decided_at')->limit(30)->get()
            : collect();

        $tab = is_string($request->query('tab')) ? $request->query('tab') : 'book';
        if (! in_array($tab, ['book', 'mine', 'requests'], true) || ($tab === 'requests' && ! $canManage)) {
            $tab = 'book';
        }

        return view('valiant-shade.content.pages.pages-spellbook', [
            'spellsByLevel' => $spells->groupBy('level'),
            'spellCount' => $spells->count(),
            'costs' => GuildSpell::GOLD_COST_BY_LEVEL,
            'myRequests' => GuildSpellRequest::query()->where('user_id', $user->id)->with('spell')->latest()->limit(50)->get(),
            'myPendingSpellIds' => GuildSpellRequest::query()->pending()->where('user_id', $user->id)
                ->where('type', GuildSpellRequest::TYPE_LEARN)->pluck('guild_spell_id')->all(),
            'pending' => $pending,
            'decided' => $decided,
            'characters' => $this->characters($user),
            'defaultCharacterId' => $user->active_main_character_id,
            'canManage' => $canManage,
            'tab' => $tab,
        ]);
    }

    public function propose(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'level' => ['required', 'integer', Rule::in(array_keys(GuildSpell::GOLD_COST_BY_LEVEL))],
            'character_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->attempt(
            fn () => $this->spellbook->proposeSpell(
                $request->user(),
                $data['name'],
                (int) $data['level'],
                $this->ownCharacter($request->user(), $data['character_id'] ?? null),
                $data['message'] ?? null
            ),
            __('Your proposal was sent to the admins and bailiffs.'),
            'mine'
        );
    }

    public function learn(Request $request, GuildSpell $spell): RedirectResponse
    {
        $data = $request->validate([
            'character_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->attempt(
            fn () => $this->spellbook->requestToLearn(
                $request->user(),
                $spell,
                $this->ownCharacter($request->user(), $data['character_id'] ?? null),
                $data['message'] ?? null
            ),
            __('Your request to learn :spell was sent to the admins and bailiffs.', ['spell' => $spell->name]),
            'book'
        );
    }

    public function approve(Request $request, GuildSpellRequest $spellRequest): RedirectResponse
    {
        abort_unless($request->user()->isBailiff(), 403);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        return $this->attempt(
            fn () => $this->spellbook->approve($spellRequest, $request->user(), $note),
            __('Request approved.'),
            'requests'
        );
    }

    public function reject(Request $request, GuildSpellRequest $spellRequest): RedirectResponse
    {
        abort_unless($request->user()->isBailiff(), 403);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        return $this->attempt(
            fn () => $this->spellbook->reject($spellRequest, $request->user(), $note),
            __('Request rejected.'),
            'requests'
        );
    }

    public function updateSpell(Request $request, GuildSpell $spell): RedirectResponse
    {
        abort_unless($request->user()->isBailiff(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'level' => ['required', 'integer', Rule::in(array_keys(GuildSpell::GOLD_COST_BY_LEVEL))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->attempt(
            fn () => $this->spellbook->updateSpell($spell, $data['name'], (int) $data['level'], $data['notes'] ?? null),
            __(':spell was updated.', ['spell' => $data['name']]),
            'book'
        );
    }

    public function destroySpell(Request $request, GuildSpell $spell): RedirectResponse
    {
        abort_unless($request->user()->isBailiff(), 403);

        return $this->attempt(
            fn () => $this->spellbook->deleteSpell($spell, $request->user()),
            __(':spell was removed from the spellbook.', ['spell' => $spell->name]),
            'book'
        );
    }

    private function attempt(callable $action, string $success, string $tab): RedirectResponse
    {
        $redirect = redirect()->route('valiant-shade.pages-spellbook', ['tab' => $tab]);

        try {
            $action();
        } catch (RuntimeException $exception) {
            return $redirect->with('error', $exception->getMessage());
        }

        return $redirect->with('success', $success);
    }

    /**
     * @return Collection<int, Character>
     */
    private function characters(User $user): Collection
    {
        return $user->characters()
            ->whereNotIn('status', ['KIA', 'MIA', 'ARCHIVED'])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function ownCharacter(User $user, mixed $characterId): ?Character
    {
        if (! $characterId) {
            return null;
        }

        $character = $user->characters()->whereKey($characterId)->first();
        if ($character === null) {
            // Thrown inside attempt(), so the member gets the message on the page.
            throw new RuntimeException(__('You can only choose one of your own characters.'));
        }

        return $character;
    }
}
