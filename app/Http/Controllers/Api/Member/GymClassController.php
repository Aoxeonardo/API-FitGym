<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\GymClassResource;
use App\Models\GymClass;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GymClassController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $query = GymClass::query()
            ->withCount('activeBookings')
            ->with(['bookings' => fn ($q) => $q->where('user_id', $userId)])
            ->where('is_active', true)
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('trainer_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                );
            })
            ->when($request->filled('date'), fn ($q) => $q->whereDate('starts_at', $request->query('date')))
            ->when($request->filled('upcoming'), function ($q) use ($request) {
                $upcoming = filter_var($request->query('upcoming'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($upcoming === true) {
                    $q->where('starts_at', '>', now());
                } elseif ($upcoming === false) {
                    $q->where('starts_at', '<=', now());
                }
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['name', 'trainer_name', 'starts_at', 'duration_minutes', 'capacity', 'created_at'],
            'starts_at',
            'asc'
        );

        $classes = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $classes,
            GymClassResource::class,
            'Daftar kelas gym berhasil diambil.',
            $sortMeta
        );
    }
}
