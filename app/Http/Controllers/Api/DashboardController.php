<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\ClassBookingResource;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\PaymentResource;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\Payment;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return $this->adminDashboard($request);
        }

        return $this->memberDashboard($request, $user);
    }

    private function adminDashboard(Request $request): JsonResponse
    {
        $stats = [
            'active_members' => User::where('role', User::ROLE_MEMBER)
                ->where('is_active', true)
                ->whereHas('memberships', fn ($q) => $q->running())
                ->count(),
            'members' => User::where('role', User::ROLE_MEMBER)->count(),
            'visits_today' => Attendance::whereDate('checkin_at', today())->count(),
            'transactions_month' => (float) Payment::where('status', Payment::STATUS_APPROVED)
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->sum('total'),
            'pending_payments_count' => Payment::where('status', Payment::STATUS_PENDING)->count(),
        ];

        $todayAttendances = Attendance::with(['user', 'membership.plan'])
            ->whereDate('checkin_at', today())
            ->latest('checkin_at')
            ->limit(5)
            ->get();

        $pendingPayments = Payment::with(['user', 'plan'])
            ->where('status', Payment::STATUS_PENDING)
            ->latest()
            ->limit(5)
            ->get();

        return ApiResponse::success([
            'role' => User::ROLE_ADMIN,
            'stats' => $stats,
            'today_attendances' => AttendanceResource::collection($todayAttendances)->resolve($request),
            'pending_payments' => PaymentResource::collection($pendingPayments)->resolve($request),
            'revenue_chart' => $this->buildRevenueChart(),
            'visits_chart' => $this->buildVisitsChart(),
        ], 'Data dashboard admin berhasil diambil.');
    }

    private function memberDashboard(Request $request, User $user): JsonResponse
    {
        $user->load('activeMembership.plan');

        $totalVisits = Attendance::where('user_id', $user->id)->count();

        $recentAttendances = Attendance::with('membership.plan')
            ->where('user_id', $user->id)
            ->latest('checkin_at')
            ->limit(5)
            ->get();

        $pendingPayments = Payment::with(['plan', 'voucher'])
            ->where('user_id', $user->id)
            ->where('status', Payment::STATUS_PENDING)
            ->latest()
            ->limit(5)
            ->get();

        $upcomingBookings = ClassBooking::with('gymClass')
            ->where('user_id', $user->id)
            ->where('status', ClassBooking::STATUS_BOOKED)
            ->whereHas('gymClass', fn ($q) => $q->where('is_active', true)->where('starts_at', '>=', now()))
            ->join('gym_classes', 'class_bookings.gym_class_id', '=', 'gym_classes.id')
            ->orderBy('gym_classes.starts_at')
            ->select('class_bookings.*')
            ->limit(5)
            ->get();

        return ApiResponse::success([
            'role' => User::ROLE_MEMBER,
            'stats' => [
                'visits' => $totalVisits,
                'pending_payments_count' => Payment::where('user_id', $user->id)
                    ->where('status', Payment::STATUS_PENDING)
                    ->count(),
                'upcoming_bookings_count' => $upcomingBookings->count(),
            ],
            'active_membership' => $user->activeMembership
                ? (new MembershipResource($user->activeMembership))->resolve($request)
                : null,
            'recent_attendances' => AttendanceResource::collection($recentAttendances)->resolve($request),
            'pending_payment' => $pendingPayments->first()
                ? (new PaymentResource($pendingPayments->first()))->resolve($request)
                : null,
            'pending_payments' => PaymentResource::collection($pendingPayments)->resolve($request),
            'upcoming_bookings' => ClassBookingResource::collection($upcomingBookings)->resolve($request),
        ], 'Data dashboard member berhasil diambil.');
    }

    /**
     * Build 6-month revenue series ending on the current month.
     *
     * @return list<array{month: string, label: string, total: float, transactions: int}>
     */
    private function buildRevenueChart(): array
    {
        $startMonth = now()->startOfMonth()->subMonths(5);

        $grouped = Payment::query()
            ->where('status', Payment::STATUS_APPROVED)
            ->where('created_at', '>=', $startMonth)
            ->get(['total', 'created_at'])
            ->groupBy(fn (Payment $payment): string => $payment->created_at->format('Y-m'));

        $series = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $startMonth->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $items = $grouped->get($key, collect());

            $series[] = [
                'month' => $key,
                'label' => $month->translatedFormat('M Y'),
                'total' => (float) $items->sum('total'),
                'transactions' => $items->count(),
            ];
        }

        return $series;
    }

    /**
     * Build 7-day visit count series ending today.
     *
     * @return list<array{date: string, label: string, total: int}>
     */
    private function buildVisitsChart(): array
    {
        $startDay = today()->subDays(6);

        $grouped = Attendance::query()
            ->whereDate('checkin_at', '>=', $startDay)
            ->get(['checkin_at'])
            ->groupBy(fn (Attendance $attendance): string => $attendance->checkin_at->toDateString());

        $series = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $startDay->copy()->addDays($i);
            $key = $day->toDateString();

            $series[] = [
                'date' => $key,
                'label' => $day->translatedFormat('d M'),
                'total' => $grouped->get($key, collect())->count(),
            ];
        }

        return $series;
    }
}
