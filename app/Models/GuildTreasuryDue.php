<?php

namespace App\Models;

/**
 * The sheet's "Kayıtsız" list: payments still owed to players who are not registered on the site.
 */
class GuildTreasuryDue extends BaseModel
{
    protected $table = 'guild_treasury_dues';

    protected $fillable = [
        'character_name',
        'player_name',
        'amount_sp',
        'paid_at',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'amount_sp' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
