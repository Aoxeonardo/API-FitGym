<?php

namespace App\Http\Resources;

use App\Models\GymClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GymClass
 */
class GymClassResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $occupied = $this->occupiedQuota();
        $capacity = (int) $this->capacity;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'trainer_name' => $this->trainer_name,
            'description' => $this->description,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'duration_minutes' => (int) $this->duration_minutes,
            'capacity' => $capacity,
            'occupied_quota' => $occupied,
            'remaining_quota' => max(0, $capacity - $occupied),
            'image_url' => filled($this->image_path) ? url('storage/'.$this->image_path) : null,
            'is_active' => (bool) $this->is_active,
            'my_booking' => $this->whenLoaded('bookings', function () {
                $booking = $this->bookings->first();

                return $booking ? [
                    'id' => $booking->id,
                    'status' => $booking->status,
                ] : null;
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
