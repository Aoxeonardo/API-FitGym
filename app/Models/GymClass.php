<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'trainer_name',
    'description',
    'starts_at',
    'duration_minutes',
    'capacity',
    'image_path',
    'is_active',
])]
class GymClass extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class, 'gym_class_id');
    }

    public function activeBookings(): HasMany
    {
        return $this->hasMany(ClassBooking::class, 'gym_class_id')
            ->whereIn('status', [ClassBooking::STATUS_BOOKED, ClassBooking::STATUS_ATTENDED]);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'class_bookings')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function occupiedQuota(): int
    {
        return (int) ($this->active_bookings_count ?? $this->activeBookings()->count());
    }

    public function remainingQuota(): int
    {
        return max(0, $this->capacity - $this->occupiedQuota());
    }

    public function hasParticipants(): bool
    {
        return $this->bookings()->exists();
    }
}
