<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function index(ReportFilterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $startDate = $validated['start_date'] ?? now()->startOfMonth()->toDateString();
        $endDate = $validated['end_date'] ?? today()->toDateString();
        $planId = $validated['plan_id'] ?? null;

        $startAt = Carbon::parse($startDate)->startOfDay();
        $endAt = Carbon::parse($endDate)->endOfDay();

        $baseQuery = Payment::query()
            ->with(['user', 'plan', 'voucher'])
            ->where('payments.status', Payment::STATUS_APPROVED)
            ->whereBetween('payments.created_at', [$startAt, $endAt])
            ->when($planId, fn ($q) => $q->where('payments.plan_id', $planId))
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->whereHas('user', fn ($uq) => $uq
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                );
            });

        $metricsRow = (clone $baseQuery)->selectRaw('
            COUNT(payments.id) as total_transactions,
            COALESCE(SUM(payments.amount), 0) as gross_amount,
            COALESCE(SUM(payments.discount), 0) as total_discount,
            COALESCE(SUM(payments.total), 0) as total_revenue
        ')->first();

        $planBreakdown = (clone $baseQuery)
            ->join('membership_plans', 'payments.plan_id', '=', 'membership_plans.id')
            ->groupBy('membership_plans.id', 'membership_plans.name')
            ->selectRaw('membership_plans.id as plan_id, membership_plans.name as plan_name, COUNT(payments.id) as count, SUM(payments.total) as total')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'plan_id' => (int) $row->plan_id,
                'plan_name' => $row->plan_name,
                'count' => (int) $row->count,
                'total' => (float) $row->total,
            ])
            ->values()
            ->all();

        $listQuery = clone $baseQuery;
        $sortMeta = ListQuery::applySort(
            $listQuery,
            $request,
            ['created_at', 'amount', 'discount', 'total'],
            'created_at',
            'desc'
        );

        $payments = $listQuery->paginate(ListQuery::perPage($request, 15));

        return ApiResponse::success([
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'plan_id' => $planId !== null ? (int) $planId : null,
            ],
            'metrics' => [
                'total_transactions' => (int) ($metricsRow?->total_transactions ?? 0),
                'gross_amount' => (float) ($metricsRow?->gross_amount ?? 0),
                'total_discount' => (float) ($metricsRow?->total_discount ?? 0),
                'total_revenue' => (float) ($metricsRow?->total_revenue ?? 0),
            ],
            'plan_breakdown' => $planBreakdown,
            'payments' => PaymentResource::collection($payments->items())->resolve($request),
        ], 'Laporan keuangan berhasil diambil.', array_merge([
            'current_page' => $payments->currentPage(),
            'last_page' => $payments->lastPage(),
            'per_page' => $payments->perPage(),
            'total' => $payments->total(),
            'from' => $payments->firstItem(),
            'to' => $payments->lastItem(),
        ], $sortMeta));
    }
}
