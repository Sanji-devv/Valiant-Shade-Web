<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member asking to add a spell to the guild book ("add") or to copy one into their own book ("learn").
 * Admins and bailiffs approve or reject it; approval of a "learn" request is only recorded.
 */
class GuildSpellRequest extends BaseModel
{
    public const TYPE_ADD = 'add';
    public const TYPE_LEARN = 'learn';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'guild_spell_requests';

    protected $fillable = [
        'type',
        'guild_spell_id',
        'user_id',
        'character_id',
        'character_name',
        'cost_gp',
        'message',
        'status',
        'decided_by_user_id',
        'decided_at',
        'decision_note',
    ];

    protected function casts(): array
    {
        return [
            'cost_gp' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    public function spell(): BelongsTo
    {
        return $this->belongsTo(GuildSpell::class, 'guild_spell_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'character_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
