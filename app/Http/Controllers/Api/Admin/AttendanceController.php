<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAttendanceRequest;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\UserResource;
use App\Models\Attendance;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Attendance::query()
            ->with(['user', 'membership.plan', 'recordedBy'])
            ->when($request->filled('date'), fn ($q) => $q->whereDate('checkin_at', $request->query('date')))
            ->when($request->filled('start_date'), fn ($q) => $q->whereDate('checkin_at', '>=', $request->query('start_date')))
            ->when($request->filled('end_date'), fn ($q) => $q->whereDate('checkin_at', '<=', $request->query('end_date')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->query('user_id')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->whereHas('user', fn ($uq) => $uq
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                );
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['checkin_at', 'created_at'],
            'checkin_at',
            'desc'
        );

        $attendances = $query->paginate(ListQuery::perPage($request, 15));

        return ApiResponse::paginated(
            $attendances,
            AttendanceResource::class,
            'Daftar presensi berhasil diambil.',
            $sortMeta
        );
    }

    public function store(StoreAttendanceRequest $request): JsonResponse
    {
        $member = User::with('activeMembership.plan')->findOrFail($request->validated('user_id'));

        if (! $member->isMember()) {
            return ApiResponse::validationError(
                'Hanya akun member yang dapat melakukan check-in.',
                ['user_id' => ['Hanya akun member yang dapat melakukan check-in.']]
            );
        }

        if (! $member->is_active) {
            return ApiResponse::validationError(
                "Akun member {$member->name} sedang dinonaktifkan.",
                ['user_id' => ["Akun member {$member->name} sedang dinonaktifkan."]]
            );
        }

        $membership = $member->activeMembership;
        if (! $membership || ! $membership->isRunning()) {
            return ApiResponse::validationError(
                "Member {$member->name} tidak memiliki membership yang sedang berjalan atau masa aktif telah habis.",
                ['user_id' => ["Member {$member->name} tidak memiliki membership yang sedang berjalan atau masa aktif telah habis."]]
            );
        }

        $alreadyCheckedIn = Attendance::where('user_id', $member->id)
            ->whereDate('checkin_at', today())
            ->first();

        if ($alreadyCheckedIn) {
            $time = $alreadyCheckedIn->checkin_at->format('H:i');

            return ApiResponse::validationError(
                "Member {$member->name} sudah melakukan check-in hari ini pada pukul {$time} WIB.",
                ['user_id' => ["Member {$member->name} sudah melakukan check-in hari ini pada pukul {$time} WIB."]]
            );
        }

        $attendance = Attendance::create([
            'user_id' => $member->id,
            'membership_id' => $membership->id,
            'checkin_at' => now(),
            'recorded_by' => $request->user()->id,
        ]);

        $attendance->load(['user', 'membership.plan', 'recordedBy']);

        return ApiResponse::created(
            new AttendanceResource($attendance),
            "Presensi check-in berhasil dicatat untuk {$member->name} ({$membership->plan->name})."
        );
    }

    public function destroy(Attendance $attendance): JsonResponse
    {
        $attendance->delete();

        return ApiResponse::success(null, 'Catatan presensi berhasil dihapus.');
    }

    public function activeMembers(Request $request): JsonResponse
    {
        $query = User::query()
            ->with('activeMembership.plan')
            ->where('role', User::ROLE_MEMBER)
            ->where('is_active', true)
            ->whereHas('memberships', fn ($q) => $q->running())
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                );
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['name', 'email', 'created_at'],
            'name',
            'asc'
        );

        $members = $query->paginate(ListQuery::perPage($request, 50));

        return ApiResponse::paginated(
            $members,
            UserResource::class,
            'Daftar member dengan membership aktif berhasil diambil.',
            $sortMeta
        );
    }
}
