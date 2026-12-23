<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Models\ClassBooking;
use App\Models\GymClass;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassBookingController extends Controller
{
    public function index(Request $request, GymClass $gymClass): JsonResponse
    {
        $gymClass->loadCount('activeBookings');

        $query = ClassBooking::query()
            ->with(['user', 'gymClass'])
            ->where('gym_class_id', $gymClass->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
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
            ['status', 'created_at', 'updated_at'],
            'created_at',
            'asc'
        );

        $bookings = $query->paginate(ListQuery::perPage($request, 20));

        return ApiResponse::paginated(
            $bookings,
            ClassBookingResource::class,
            'Daftar peserta kelas berhasil diambil.',
            array_merge($sortMeta, [
                'gym_class' => [
                    'id' => $gymClass->id,
                    'name' => $gymClass->name,
                    'starts_at' => $gymClass->starts_at?->toIso8601String(),
                    'capacity' => (int) $gymClass->capacity,
                    'occupied_quota' => $gymClass->occupiedQuota(),
                    'remaining_quota' => $gymClass->remainingQuota(),
                ],
            ])
        );
    }

    public function attend(ClassBooking $booking): JsonResponse
    {
        if ($booking->status === ClassBooking::STATUS_CANCELLED) {
            return ApiResponse::error(
                'Booking yang sudah dibatalkan tidak dapat ditandai hadir.',
                409
            );
        }

        if ($booking->status === ClassBooking::STATUS_ATTENDED) {
            return ApiResponse::error(
                'Peserta ini sudah ditandai hadir sebelumnya.',
                409
            );
        }

        $booking->update([
            'status' => ClassBooking::STATUS_ATTENDED,
        ]);

        $booking->load(['user', 'gymClass']);

        return ApiResponse::success(
            new ClassBookingResource($booking),
            'Kehadiran peserta kelas berhasil ditandai.'
        );
    }
}
