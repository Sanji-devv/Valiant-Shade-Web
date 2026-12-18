<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the guild treasury book (the "Muhasebe Track" sheet).
 *
 * A quest line keeps both columns of the sheet: amount_sp is the quest income, expense_sp the quest expense.
 * Every other kind uses amount_sp only.
 */
class GuildTreasuryEntry extends BaseModel
{
    public const KIND_QUEST = 'quest';
    public const KIND_GUILD_INCOME = 'guild_income';
    public const KIND_GUILD_EXPENSE = 'guild_expense';
    public const KIND_HERO_CASHOUT = 'hero_cashout';

    public const KINDS = [
        self::KIND_QUEST,
        self::KIND_GUILD_INCOME,
        self::KIND_GUILD_EXPENSE,
        self::KIND_HERO_CASHOUT,
    ];

    /** Period of the balances carried over from before the sheet's first month ("... Sonuna Kadar"). */
    public const OPENING_PERIOD = '0000-00';

    protected $table = 'guild_treasury_entries';

    protected $fillable = [
        'period',
        'entry_date',
        'kind',
        'amount_sp',
        'expense_sp',
        'description',
        'notes',
        'quest_id',
        'character_id',
        'is_paid',
        'source',
        'source_ref',
        'position',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'amount_sp' => 'decimal:2',
            'expense_sp' => 'decimal:2',
            'is_paid' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function quest(): BelongsTo
    {
        return $this->belongsTo(Quest::class, 'quest_id');
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'character_id');
    }

    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    public function scopeInPeriod(Builder $query, string $period): Builder
    {
        return $query->where('period', $period);
    }

    public function isOpeningBalance(): bool
    {
        return $this->period === self::OPENING_PERIOD;
    }

    /** Effect on the treasury balance. */
    public function signedAmount(): float
    {
        $amount = (float) $this->amount_sp;

        return match ($this->kind) {
            self::KIND_QUEST => $amount - (float) $this->expense_sp,
            self::KIND_GUILD_INCOME => $amount,
            default => -$amount,
        };
    }
}
