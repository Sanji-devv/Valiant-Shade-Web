<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CharacterGraveyard extends BaseModel
{
    use HasFactory, SoftDeletes;

    protected $table = 'character_graveyard';

    protected $fillable = [
        'user_id',
        'character_id',
        'cause',
        'quest_count_at_death',
        'quest_xp_at_death',
        'report_xp_at_death',
        'transferred_xp',
        'death_quest_id',
        'recorded_at',
    ];

    protected $casts = [
        'quest_count_at_death' => 'integer',
        'quest_xp_at_death' => 'float',
        'report_xp_at_death' => 'float',
        'transferred_xp' => 'float',
        'recorded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'character_id');
    }

    public function deathQuest(): BelongsTo
    {
        return $this->belongsTo(Quest::class, 'death_quest_id');
    }

    public static function calculateExCharXpForUser(int $userId, string $charType = 'MAIN', ?int $predecessorId = null): float
    {
        return app(\App\Services\GraveyardService::class)->getInheritableXpForUser($userId, $charType, $predecessorId);
    }
}