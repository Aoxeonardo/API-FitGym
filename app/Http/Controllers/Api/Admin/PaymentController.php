<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Voucher;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->with(['user', 'plan', 'voucher', 'validator', 'membership'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(function ($w) use ($search) {
                    $w->whereHas('user', fn ($uq) => $uq
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                    )->orWhereHas('plan', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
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
            'Daftar pembayaran berhasil diambil.',
            $sortMeta
        );
    }

    public function show(Payment $payment): JsonResponse
    {
        $payment->load(['user', 'plan', 'voucher', 'validator', 'membership']);

        return ApiResponse::success(
            new PaymentResource($payment),
            'Detail pembayaran berhasil diambil.'
        );
    }

    public function approve(Request $request, Payment $payment): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $payment): array {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== Payment::STATUS_PENDING) {
                return [
                    'error' => ApiResponse::error(
                        'Hanya transaksi berstatus pending yang dapat divalidasi.',
                        409
                    ),
                ];
            }

            if ($lockedPayment->voucher_id !== null) {
                $voucher = Voucher::whereKey($lockedPayment->voucher_id)->lockForUpdate()->first();

                if (! $voucher || $voucher->used_count >= $voucher->quota) {
                    return [
                        'error' => ApiResponse::error(
                            'Persetujuan gagal karena kuota voucher sudah habis.',
                            409
                        ),
                    ];
                }

                $voucher->increment('used_count');
            }

            $plan = MembershipPlan::findOrFail($lockedPayment->plan_id);

            $lockedPayment->update([
                'status' => Payment::STATUS_APPROVED,
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
                'reject_reason' => null,
            ]);

            $latestMembership = Membership::where('user_id', $lockedPayment->user_id)
                ->where('status', Membership::STATUS_ACTIVE)
                ->whereDate('end_date', '>=', today())
                ->lockForUpdate()
                ->orderByDesc('end_date')
                ->orderByDesc('id')
                ->first();

            $startDate = $latestMembership
                ? $latestMembership->end_date->copy()->addDay()
                : today();
            $endDate = Membership::calculateEndDate($startDate, $plan->duration_days);

            Membership::create([
                'user_id' => $lockedPayment->user_id,
                'plan_id' => $lockedPayment->plan_id,
                'payment_id' => $lockedPayment->id,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => Membership::STATUS_ACTIVE,
            ]);

            return ['payment' => $lockedPayment];
        });

        if (isset($result['error'])) {
            return $result['error'];
        }

        /** @var Payment $approvedPayment */
        $approvedPayment = $result['payment']->fresh(['user', 'plan', 'voucher', 'validator', 'membership']);

        return ApiResponse::success(
            new PaymentResource($approvedPayment),
            'Pembayaran berhasil disetujui dan membership telah diaktifkan.'
        );
    }

    public function reject(RejectPaymentRequest $request, Payment $payment): JsonResponse
    {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($request, $payment, $validated): array {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== Payment::STATUS_PENDING) {
                return [
                    'error' => ApiResponse::error(
                        'Hanya transaksi berstatus pending yang dapat ditolak.',
                        409
                    ),
                ];
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_REJECTED,
                'reject_reason' => $validated['reject_reason'],
                'validated_by' => $request->user()->id,
                'validated_at' => now(),
            ]);

            return ['payment' => $lockedPayment];
        });

        if (isset($result['error'])) {
            return $result['error'];
        }

        /** @var Payment $rejectedPayment */
        $rejectedPayment = $result['payment']->fresh(['user', 'plan', 'voucher', 'validator', 'membership']);

        return ApiResponse::success(
            new PaymentResource($rejectedPayment),
            'Pembayaran telah ditolak.'
        );
    }
}
