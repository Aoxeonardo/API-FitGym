<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Voucher;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with(['plan', 'voucher', 'validator', 'membership'])
            ->where('user_id', $request->user()->id)
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(function ($w) use ($search) {
                    $w->whereHas('plan', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('voucher', fn ($vq) => $vq->where('code', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('plan_id'), fn ($q) => $q->where('plan_id', $request->query('plan_id')));

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['created_at', 'amount', 'discount', 'total', 'status', 'validated_at'],
            'created_at',
            'desc'
        );

        $payments = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $payments,
            PaymentResource::class,
            'Riwayat pembayaran berhasil diambil.',
            $sortMeta
        );
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $plan = MembershipPlan::findOrFail($validated['plan_id']);
        if (! $plan->is_active) {
            return ApiResponse::validationError(
                'Paket membership yang dipilih sedang tidak aktif.',
                ['plan_id' => ['Paket membership yang dipilih sedang tidak aktif.']]
            );
        }

        $voucher = null;
        $amount = (float) $plan->price;
        $discount = 0.0;

        if (! empty($validated['voucher_code'])) {
            $voucher = Voucher::where('code', $validated['voucher_code'])->first();

            if (! $voucher || ! $voucher->isValid()) {
                return ApiResponse::validationError(
                    'Voucher yang dimasukkan tidak valid, kedaluwarsa, atau kuota habis.',
                    ['voucher_code' => ['Voucher yang dimasukkan tidak valid, kedaluwarsa, atau kuota habis.']]
                );
            }

            $discount = $voucher->calculateDiscount($amount);
        }

        $total = max(0.0, round($amount - $discount, 2));
        $proofPath = $request->file('proof_file')->store('proofs', 'local');

        try {
            $payment = Payment::create([
                'user_id' => $request->user()->id,
                'plan_id' => $plan->id,
                'voucher_id' => $voucher?->id,
                'amount' => $amount,
                'discount' => $discount,
                'total' => $total,
                'proof_path' => $proofPath,
                'status' => Payment::STATUS_PENDING,
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($proofPath);
            throw $e;
        }

        $payment->load(['plan', 'voucher', 'membership']);

        return ApiResponse::created(
            new PaymentResource($payment),
            'Pembayaran berhasil diajukan. Admin akan memverifikasi bukti pembayaran Anda.'
        );
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->user_id !== $request->user()->id) {
            return ApiResponse::error(
                'Akses ditolak. Anda tidak memiliki izin untuk melihat pembayaran ini.',
                403
            );
        }

        $payment->load(['plan', 'voucher', 'validator', 'membership']);

        return ApiResponse::success(
            new PaymentResource($payment),
            'Detail pembayaran berhasil diambil.'
        );
    }
}
