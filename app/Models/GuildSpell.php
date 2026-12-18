<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A spell in the guild spellbook. Copying it into your own book costs GOLD_COST_BY_LEVEL gold.
 */
class GuildSpell extends BaseModel
{
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED = 'rejected';

    /** Copy cost in gold per spell level (from the "Lonca Spellbook" sheet). */
    public const GOLD_COST_BY_LEVEL = [
        0 => 5,
        1 => 10,
        2 => 40,
        3 => 90,
        4 => 160,
        5 => 250,
        6 => 360,
        7 => 490,
        8 => 640,
        9 => 810,
    ];

    protected $table = 'guild_spells';

    protected $fillable = [
        'name',
        'level',
        'status',
        'notes',
        'source',
        'added_by_user_id',
        'approved_by_user_id',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public static function costForLevel(int $level): int
    {
        return self::GOLD_COST_BY_LEVEL[$level] ?? 0;
    }

    public function getCostGpAttribute(): int
    {
        return self::costForLevel((int) $this->level);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_user_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(GuildSpellRequest::class, 'guild_spell_id');
    }
}
