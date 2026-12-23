<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'type',
    'value',
    'quota',
    'used_count',
    'valid_from',
    'valid_until',
    'is_active',
])]
class Voucher extends Model
{
    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'is_active' => 'boolean',
            'quota' => 'integer',
            'used_count' => 'integer',
        ];
    }

    protected function code(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): string => strtoupper(trim((string) $value)),
        );
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = today();
        if ($this->valid_from->gt($today) || $this->valid_until->lt($today)) {
            return false;
        }

        if ($this->used_count >= $this->quota) {
            return false;
        }

        return true;
    }

    public function calculateDiscount(float $amount): float
    {
        if (! $this->isValid()) {
            return 0.0;
        }

        $discount = $this->type === self::TYPE_PERCENT
            ? round(($amount * (float) $this->value) / 100, 2)
            : (float) $this->value;

        return max(0.0, min($discount, $amount));
    }
}
