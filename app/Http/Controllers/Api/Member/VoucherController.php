<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\CheckVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\MembershipPlan;
use App\Models\Voucher;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class VoucherController extends Controller
{
    public function check(CheckVoucherRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $plan = MembershipPlan::findOrFail($validated['plan_id']);
        if (! $plan->is_active) {
            return ApiResponse::validationError(
                'Paket membership yang dipilih sedang tidak aktif.',
                ['plan_id' => ['Paket membership yang dipilih sedang tidak aktif.']]
            );
        }

        $voucher = Voucher::where('code', $validated['code'])->first();
        if (! $voucher || ! $voucher->isValid()) {
            return ApiResponse::validationError(
                'Voucher tidak valid, sudah kedaluwarsa, atau kuota habis.',
                ['code' => ['Voucher tidak valid, sudah kedaluwarsa, atau kuota habis.']]
            );
        }

        $amount = (float) $plan->price;
        $discount = $voucher->calculateDiscount($amount);
        $total = max(0.0, round($amount - $discount, 2));

        return ApiResponse::success([
            'valid' => true,
            'code' => $voucher->code,
            'type' => $voucher->type,
            'value' => (float) $voucher->value,
            'amount' => $amount,
            'discount' => $discount,
            'total' => $total,
            'voucher' => new VoucherResource($voucher),
        ], 'Voucher berhasil diterapkan!');
    }
}
