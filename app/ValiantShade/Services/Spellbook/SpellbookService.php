<?php

namespace App\ValiantShade\Services\Spellbook;

use App\Models\Character;
use App\Models\GuildSpell;
use App\Models\GuildSpellRequest;
use App\Models\User;
use App\ValiantShade\Notifications\GuildNotification;
use App\ValiantShade\Services\StaffNotifier;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guild spellbook: members propose spells and ask to learn them; admins and bailiffs decide.
 * A proposed spell stays hidden until it is approved. Approving a learn request only records it.
 */
class SpellbookService
{
    public const SOURCE_SHEET = 'sheet_import';

    public function __construct(private StaffNotifier $notifier) {}

    public function proposeSpell(User $user, string $name, int $level, ?Character $character, ?string $message): GuildSpellRequest
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            throw new RuntimeException(__('Spell name is required.'));
        }
        if (! array_key_exists($level, GuildSpell::GOLD_COST_BY_LEVEL)) {
            throw new RuntimeException(__('Spell level must be between 0 and 9.'));
        }

        $existing = GuildSpell::query()
            ->whereIn('status', [GuildSpell::STATUS_APPROVED, GuildSpell::STATUS_PENDING])
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
            ->where('level', $level)
            ->first();
        if ($existing) {
            throw new RuntimeException($existing->status === GuildSpell::STATUS_APPROVED
                ? __(':spell is already in the guild spellbook.', ['spell' => $existing->name])
                : __(':spell is already waiting for approval.', ['spell' => $existing->name]));
        }

        $request = DB::transaction(function () use ($user, $name, $level, $character, $message) {
            $spell = GuildSpell::create([
                'name' => $name,
                'level' => $level,
                'status' => GuildSpell::STATUS_PENDING,
                'added_by_user_id' => $user->id,
            ]);

            return GuildSpellRequest::create([
                'type' => GuildSpellRequest::TYPE_ADD,
                'guild_spell_id' => $spell->id,
                'user_id' => $user->id,
                'character_id' => $character?->id,
                'character_name' => $character?->name,
                'cost_gp' => 0,
                'message' => $this->clean($message),
                'status' => GuildSpellRequest::STATUS_PENDING,
            ]);
        });

        $this->notifier->notifyStaff(new GuildNotification(
            title: __('New spell proposal'),
            message: __(':who wants to add :spell (level :level) to the guild spellbook.', [
                'who' => $this->who($user, $character),
                'spell' => $name,
                'level' => $level,
            ]),
            url: route('valiant-shade.pages-spellbook', ['tab' => 'requests']),
            icon: 'tabler-book-upload',
            color: 'info',
            category: 'spellbook',
        ), $user);

        return $request;
    }

    public function requestToLearn(User $user, GuildSpell $spell, ?Character $character, ?string $message): GuildSpellRequest
    {
        if ($spell->status !== GuildSpell::STATUS_APPROVED) {
            throw new RuntimeException(__('This spell is not in the guild spellbook yet.'));
        }

        $earlier = GuildSpellRequest::query()
            ->whereIn('status', [GuildSpellRequest::STATUS_PENDING, GuildSpellRequest::STATUS_APPROVED])
            ->where('type', GuildSpellRequest::TYPE_LEARN)
            ->where('guild_spell_id', $spell->id)
            ->where('user_id', $user->id)
            ->where('character_id', $character?->id)
            ->value('status');
        if ($earlier === GuildSpellRequest::STATUS_PENDING) {
            throw new RuntimeException(__('You already asked to learn :spell.', ['spell' => $spell->name]));
        }
        if ($earlier === GuildSpellRequest::STATUS_APPROVED) {
            throw new RuntimeException(__(':spell was already approved for this character.', ['spell' => $spell->name]));
        }

        $request = GuildSpellRequest::create([
            'type' => GuildSpellRequest::TYPE_LEARN,
            'guild_spell_id' => $spell->id,
            'user_id' => $user->id,
            'character_id' => $character?->id,
            'character_name' => $character?->name,
            'cost_gp' => $spell->cost_gp,
            'message' => $this->clean($message),
            'status' => GuildSpellRequest::STATUS_PENDING,
        ]);

        $this->notifier->notifyStaff(new GuildNotification(
            title: __('Spell learning request'),
            message: __(':who wants to learn :spell (level :level, :cost gold).', [
                'who' => $this->who($user, $character),
                'spell' => $spell->name,
                'level' => $spell->level,
                'cost' => number_format($spell->cost_gp),
            ]),
            url: route('valiant-shade.pages-spellbook', ['tab' => 'requests']),
            icon: 'tabler-wand',
            color: 'warning',
            category: 'spellbook',
        ), $user);

        return $request;
    }

    public function approve(GuildSpellRequest $request, User $staff, ?string $note = null): GuildSpellRequest
    {
        return $this->decide($request, $staff, GuildSpellRequest::STATUS_APPROVED, $note);
    }

    public function reject(GuildSpellRequest $request, User $staff, ?string $note = null): GuildSpellRequest
    {
        return $this->decide($request, $staff, GuildSpellRequest::STATUS_REJECTED, $note);
    }

    /**
     * Imports the spells of the sheet as approved. Spells already in the book are left as they are.
     *
     * @param  list<array{name: string, level: int}>  $spells
     * @return array{added: int, existing: int}
     */
    public function importSpells(array $spells): array
    {
        $added = 0;
        $existing = 0;

        DB::transaction(function () use ($spells, &$added, &$existing) {
            foreach ($spells as $spell) {
                $found = GuildSpell::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($spell['name'], 'UTF-8')])
                    ->where('level', $spell['level'])
                    ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [GuildSpell::STATUS_APPROVED])
                    ->first();

                if ($found) {
                    $existing++;
                    // The sheet is the guild's book: a spell in it is in the book, even if a member's
                    // proposal of the same spell was rejected or is still waiting.
                    if ($found->status !== GuildSpell::STATUS_APPROVED) {
                        $found->update(['status' => GuildSpell::STATUS_APPROVED, 'approved_at' => now()]);
                    }

                    continue;
                }

                GuildSpell::create([
                    'name' => $spell['name'],
                    'level' => $spell['level'],
                    'status' => GuildSpell::STATUS_APPROVED,
                    'source' => self::SOURCE_SHEET,
                    'approved_at' => now(),
                ]);
                $added++;
            }
        });

        return ['added' => $added, 'existing' => $existing];
    }

    /**
     * Staff correct a spell in the book (a typo, the wrong level, a note).
     */
    public function updateSpell(GuildSpell $spell, string $name, int $level, ?string $notes): GuildSpell
    {
        $name = trim($name);
        $taken = GuildSpell::query()
            ->whereKeyNot($spell->id)
            ->where('status', '!=', GuildSpell::STATUS_REJECTED)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
            ->where('level', $level)
            ->exists();
        if ($taken) {
            throw new RuntimeException(__(':spell is already in the spellbook at this level.', ['spell' => $name]));
        }

        $spell->update(['name' => $name, 'level' => $level, 'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null]);

        return $spell;
    }

    /**
     * Removes a spell from the book. Requests that are still waiting are rejected and their owners told,
     * so nobody waits on a spell that is gone; decided requests go with the spell.
     */
    public function deleteSpell(GuildSpell $spell, User $staff): void
    {
        DB::transaction(function () use ($spell, $staff) {
            $spell->requests()->pending()->with('user')->get()
                ->each(fn (GuildSpellRequest $request) => $this->decide(
                    $request, $staff, GuildSpellRequest::STATUS_REJECTED, __('The spell was removed from the spellbook.')
                ));
            $spell->delete();
        });
    }

    private function decide(GuildSpellRequest $request, User $staff, string $status, ?string $note): GuildSpellRequest
    {
        if (! $request->isPending()) {
            throw new RuntimeException(__('This request has already been decided.'));
        }

        DB::transaction(function () use ($request, $staff, $status, $note) {
            $request->update([
                'status' => $status,
                'decided_by_user_id' => $staff->id,
                'decided_at' => now(),
                'decision_note' => $this->clean($note),
            ]);

            if ($request->type === GuildSpellRequest::TYPE_ADD) {
                $request->spell->update($status === GuildSpellRequest::STATUS_APPROVED
                    ? ['status' => GuildSpell::STATUS_APPROVED, 'approved_by_user_id' => $staff->id, 'approved_at' => now()]
                    : ['status' => GuildSpell::STATUS_REJECTED]);
            }
        });

        $request->refresh()->load('spell', 'user');
        $this->notifyRequester($request);

        return $request;
    }

    private function notifyRequester(GuildSpellRequest $request): void
    {
        if (! $request->user) {
            return;
        }

        $approved = $request->status === GuildSpellRequest::STATUS_APPROVED;
        $spell = $request->spell?->name ?? '?';
        $message = match (true) {
            $request->type === GuildSpellRequest::TYPE_ADD && $approved => __(':spell was added to the guild spellbook.', ['spell' => $spell]),
            $request->type === GuildSpellRequest::TYPE_ADD => __('Your proposal to add :spell was rejected.', ['spell' => $spell]),
            $approved => __('Your request to learn :spell was approved.', ['spell' => $spell]),
            default => __('Your request to learn :spell was rejected.', ['spell' => $spell]),
        };
        if ($request->decision_note) {
            $message .= ' '.__('Note: :note', ['note' => $request->decision_note]);
        }

        $request->user->notify(new GuildNotification(
            title: $approved ? __('Request approved') : __('Request rejected'),
            message: $message,
            url: route('valiant-shade.pages-spellbook', ['tab' => 'mine']),
            icon: $approved ? 'tabler-circle-check' : 'tabler-circle-x',
            color: $approved ? 'success' : 'danger',
            category: 'spellbook',
        ));
    }

    private function who(User $user, ?Character $character): string
    {
        $name = $user->display_name ?: $user->username;

        return $character ? "{$character->name} ({$name})" : $name;
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 1000);
    }
}
