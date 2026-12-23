<?php

namespace App\Http\Resources;

use App\Models\ClassBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ClassBooking
 */
class ClassBookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'gym_class_id' => $this->gym_class_id,
            'status' => $this->status,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ] : null),
            'gym_class' => $this->whenLoaded('gymClass', fn () => $this->gymClass ? [
                'id' => $this->gymClass->id,
                'name' => $this->gymClass->name,
                'trainer_name' => $this->gymClass->trainer_name,
                'starts_at' => $this->gymClass->starts_at?->toIso8601String(),
                'duration_minutes' => (int) $this->gymClass->duration_minutes,
                'capacity' => (int) $this->gymClass->capacity,
                'image_url' => $this->gymClass->image_path ? url('storage/'.$this->gymClass->image_path) : null,
                'is_active' => (bool) $this->gymClass->is_active,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
