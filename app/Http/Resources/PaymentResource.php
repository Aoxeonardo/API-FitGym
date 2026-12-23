<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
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
            'plan_id' => $this->plan_id,
            'voucher_id' => $this->voucher_id,
            'amount' => (float) $this->amount,
            'discount' => (float) $this->discount,
            'total' => (float) $this->total,
            'has_proof' => filled($this->proof_path),
            'proof_url' => filled($this->proof_path) ? url("/api/payments/{$this->id}/proof") : null,
            'status' => $this->status,
            'reject_reason' => $this->reject_reason,
            'validated_by' => $this->validated_by,
            'validated_at' => $this->validated_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ] : null),
            'plan' => $this->whenLoaded('plan', fn () => $this->plan ? [
                'id' => $this->plan->id,
                'name' => $this->plan->name,
                'duration_days' => (int) $this->plan->duration_days,
                'price' => (float) $this->plan->price,
            ] : null),
            'voucher' => $this->whenLoaded('voucher', fn () => $this->voucher ? [
                'id' => $this->voucher->id,
                'code' => $this->voucher->code,
                'type' => $this->voucher->type,
                'value' => (float) $this->voucher->value,
            ] : null),
            'validator' => $this->whenLoaded('validator', fn () => $this->validator ? [
                'id' => $this->validator->id,
                'name' => $this->validator->name,
            ] : null),
            'membership' => $this->whenLoaded('membership', function () {
                return $this->membership
                    ? (new MembershipResource($this->membership))->resolve(request())
                    : null;
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
