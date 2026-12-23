<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'plan_id',
    'payment_id',
    'start_date',
    'end_date',
    'status',
])]
class Membership extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const PHASE_UPCOMING = 'upcoming';

    public const PHASE_RUNNING = 'running';

    public const PHASE_ENDED = 'ended';

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'plan_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Compute lifecycle phase from status and date range without introducing a separate DB status.
     */
    protected function phase(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $today = today();

                if ($this->status === self::STATUS_EXPIRED || $this->end_date->lt($today)) {
                    return self::PHASE_ENDED;
                }

                if ($this->start_date->gt($today)) {
                    return self::PHASE_UPCOMING;
                }

                return self::PHASE_RUNNING;
            }
        );
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $this->scopeActiveOnDate($query, today());
    }

    public function scopeActiveOnDate(Builder $query, CarbonInterface|string $date): Builder
    {
        $targetDate = $date instanceof CarbonInterface
            ? $date->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->where('status', self::STATUS_ACTIVE)
            ->whereDate('start_date', '<=', $targetDate)
            ->whereDate('end_date', '>=', $targetDate);
    }

    public function isRunning(): bool
    {
        return $this->phase === self::PHASE_RUNNING;
    }

    public function isActiveOn(CarbonInterface $date): bool
    {
        $targetDate = $date->copy()->startOfDay();

        return $this->status === self::STATUS_ACTIVE
            && $this->start_date->lte($targetDate)
            && $this->end_date->gte($targetDate);
    }

    public static function calculateEndDate(CarbonInterface $startDate, int $durationDays): Carbon
    {
        return Carbon::instance($startDate)->startOfDay()->addDays(max(0, $durationDays - 1));
    }
}
