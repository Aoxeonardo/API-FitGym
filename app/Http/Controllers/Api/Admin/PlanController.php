<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\MembershipPlan;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = MembershipPlan::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                );
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = strtolower((string) $request->query('status'));
                if (in_array($status, ['active', '1', 'true'], true)) {
                    $q->where('is_active', true);
                } elseif (in_array($status, ['inactive', '0', 'false'], true)) {
                    $q->where('is_active', false);
                }
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['name', 'duration_days', 'price', 'is_active', 'created_at'],
            'created_at',
            'desc'
        );

        $plans = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $plans,
            PlanResource::class,
            'Daftar paket membership berhasil diambil.',
            $sortMeta
        );
    }

    public function store(PlanRequest $request): JsonResponse
    {
        $plan = MembershipPlan::create($request->validated());

        return ApiResponse::created(
            new PlanResource($plan),
            'Paket membership berhasil ditambahkan.'
        );
    }

    public function show(MembershipPlan $plan): JsonResponse
    {
        return ApiResponse::success(
            new PlanResource($plan),
            'Detail paket membership berhasil diambil.'
        );
    }

    public function update(PlanRequest $request, MembershipPlan $plan): JsonResponse
    {
        $plan->update($request->validated());

        return ApiResponse::success(
            new PlanResource($plan->fresh()),
            'Paket membership berhasil diperbarui.'
        );
    }

    public function destroy(MembershipPlan $plan): JsonResponse
    {
        if ($plan->hasTransactions()) {
            return ApiResponse::error(
                'Paket tidak bisa dihapus karena sudah dipakai transaksi. Nonaktifkan saja.',
                409
            );
        }

        try {
            $plan->delete();
        } catch (QueryException) {
            return ApiResponse::error(
                'Paket tidak bisa dihapus karena sudah dipakai transaksi. Nonaktifkan saja.',
                409
            );
        }

        return ApiResponse::success(null, 'Paket membership berhasil dihapus.');
    }
}
