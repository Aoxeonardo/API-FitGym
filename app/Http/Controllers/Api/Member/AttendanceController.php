<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $query = Attendance::query()
            ->with(['membership.plan', 'recordedBy'])
            ->where('user_id', $userId)
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->whereHas('membership.plan', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));
            })
            ->when($request->filled('start_date'), fn ($q) => $q->whereDate('checkin_at', '>=', $request->query('start_date')))
            ->when($request->filled('end_date'), fn ($q) => $q->whereDate('checkin_at', '<=', $request->query('end_date')));

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['checkin_at', 'created_at'],
            'checkin_at',
            'desc'
        );

        $attendances = $query->paginate(ListQuery::perPage($request));
        $totalVisits = Attendance::where('user_id', $userId)->count();

        return ApiResponse::paginated(
            $attendances,
            AttendanceResource::class,
            'Riwayat kunjungan berhasil diambil.',
            array_merge($sortMeta, ['total_visits' => $totalVisits])
        );
    }
}
