<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\MembershipPlan;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = MembershipPlan::query()
            ->where('is_active', true)
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                );
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['name', 'duration_days', 'price', 'created_at'],
            'price',
            'asc'
        );

        $plans = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $plans,
            PlanResource::class,
            'Daftar paket membership aktif berhasil diambil.',
            $sortMeta
        );
    }

    public function show(MembershipPlan $plan): JsonResponse
    {
        if (! $plan->is_active) {
            return ApiResponse::error(
                'Paket membership tidak ditemukan atau sedang tidak aktif.',
                404
            );
        }

        return ApiResponse::success(
            new PlanResource($plan),
            'Detail paket membership berhasil diambil.'
        );
    }
}
