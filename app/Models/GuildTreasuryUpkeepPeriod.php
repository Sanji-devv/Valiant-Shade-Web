<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The sheet's "Günlük" expense: every day the guild pays (Σ count × rate) × multiplier.
 * A period is closed (ends_on) when the rates change, so earlier days keep their old cost.
 *
 * lines: [{"label": "Uzman", "count": 18, "rate": 2}, ...]
 */
class GuildTreasuryUpkeepPeriod extends BaseModel
{
    /** Days are counted on the guild's calendar, like the sheet's TODAY(); the app itself runs in UTC. */
    public const TIMEZONE = 'Europe/Istanbul';

    protected $table = 'guild_treasury_upkeep_periods';

    protected $fillable = [
        'starts_on',
        'ends_on',
        'multiplier',
        'lines',
        'daily_sp',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'multiplier' => 'float',
            'lines' => 'array',
            'daily_sp' => 'float',
        ];
    }

    /**
     * @param  list<array{label: string, count: float|int, rate: float|int}>  $lines
     */
    public static function dailyFor(array $lines, float $multiplier): float
    {
        $sum = 0.0;
        foreach ($lines as $line) {
            $sum += (float) ($line['count'] ?? 0) * (float) ($line['rate'] ?? 0);
        }

        return round($sum * $multiplier, 2);
    }

    /** Today's date on the guild's calendar. */
    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    /**
     * Days charged up to $until. Like the sheet's DAYS(TODAY(), start), the start day is not counted;
     * a closed period is charged up to its end day.
     */
    public function daysUntil(CarbonInterface $until): int
    {
        $until = Carbon::parse(Carbon::instance($until)->setTimezone(self::TIMEZONE)->toDateString());
        $end = $this->ends_on && $this->ends_on->lessThan($until) ? $this->ends_on : $until;
        $start = Carbon::parse($this->starts_on->toDateString());
        $end = Carbon::parse($end->toDateString());

        return max(0, (int) $start->diffInDays($end));
    }

    public function costUntil(CarbonInterface $until): float
    {
        return round($this->daysUntil($until) * (float) $this->daily_sp, 2);
    }
}
