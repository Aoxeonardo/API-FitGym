<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassBookingResource;
use App\Models\ClassBooking;
use App\Models\GymClass;
use App\Models\Membership;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassBookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ClassBooking::query()
            ->with(['gymClass'])
            ->where('class_bookings.user_id', $request->user()->id)
            ->when($request->filled('status'), fn ($q) => $q->where('class_bookings.status', $request->query('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->whereHas('gymClass', fn ($cq) => $cq
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('trainer_name', 'like', "%{$search}%")
                );
            })
            ->when($request->filled('upcoming'), function ($q) use ($request) {
                $upcoming = filter_var($request->query('upcoming'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($upcoming === true) {
                    $q->whereHas('gymClass', fn ($cq) => $cq->where('starts_at', '>', now()));
                } elseif ($upcoming === false) {
                    $q->whereHas('gymClass', fn ($cq) => $cq->where('starts_at', '<=', now()));
                }
            });

        $requestedSort = (string) $request->query('sort', 'created_at');
        $requestedDir = strtolower((string) $request->query('dir', 'desc'));
        $dir = in_array($requestedDir, ['asc', 'desc'], true) ? $requestedDir : 'desc';

        if ($requestedSort === 'starts_at') {
            $query->join('gym_classes', 'class_bookings.gym_class_id', '=', 'gym_classes.id')
                ->orderBy('gym_classes.starts_at', $dir)
                ->orderBy('class_bookings.id', $dir)
                ->select('class_bookings.*');
            $sortMeta = ['sort' => 'starts_at', 'dir' => $dir];
        } else {
            $sortMeta = ListQuery::applySort(
                $query,
                $request,
                ['status', 'created_at', 'updated_at'],
                'created_at',
                'desc'
            );
        }

        $bookings = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $bookings,
            ClassBookingResource::class,
            'Daftar booking kelas Anda berhasil diambil.',
            $sortMeta
        );
    }

    public function store(Request $request, GymClass $gymClass): JsonResponse
    {
        $user = $request->user();

        $result = DB::transaction(function () use ($user, $gymClass): array {
            $lockedClass = GymClass::whereKey($gymClass->id)->lockForUpdate()->firstOrFail();

            if (! $lockedClass->is_active) {
                return [
                    'error' => ApiResponse::error(
                        'Kelas gym ini sedang tidak aktif.',
                        422
                    ),
                ];
            }

            if ($lockedClass->starts_at->lte(now())) {
                return [
                    'error' => ApiResponse::error(
                        'Kelas sudah dimulai atau telah selesai sehingga tidak dapat dibooking.',
                        422
                    ),
                ];
            }

            $hasValidMembership = Membership::query()
                ->where('user_id', $user->id)
                ->activeOnDate($lockedClass->starts_at)
                ->exists();

            if (! $hasValidMembership) {
                return [
                    'error' => ApiResponse::error(
                        'Membership Anda tidak aktif pada tanggal jadwal kelas ini.',
                        422
                    ),
                ];
            }

            $existingBooking = ClassBooking::query()
                ->where('user_id', $user->id)
                ->where('gym_class_id', $lockedClass->id)
                ->lockForUpdate()
                ->first();

            if ($existingBooking) {
                if ($existingBooking->status === ClassBooking::STATUS_CANCELLED) {
                    return [
                        'error' => ApiResponse::error(
                            'Booking yang sudah dibatalkan tidak dapat dibooking ulang pada kelas ini.',
                            409
                        ),
                    ];
                }

                return [
                    'error' => ApiResponse::error(
                        'Anda sudah terdaftar pada kelas ini.',
                        409
                    ),
                ];
            }

            $occupiedQuota = ClassBooking::query()
                ->where('gym_class_id', $lockedClass->id)
                ->whereIn('status', [ClassBooking::STATUS_BOOKED, ClassBooking::STATUS_ATTENDED])
                ->lockForUpdate()
                ->count();

            if ($occupiedQuota >= $lockedClass->capacity) {
                return [
                    'error' => ApiResponse::error(
                        'Kuota kelas sudah penuh.',
                        409
                    ),
                ];
            }

            $booking = ClassBooking::create([
                'user_id' => $user->id,
                'gym_class_id' => $lockedClass->id,
                'status' => ClassBooking::STATUS_BOOKED,
            ]);

            return ['booking' => $booking];
        });

        if (isset($result['error'])) {
            return $result['error'];
        }

        /** @var ClassBooking $booking */
        $booking = $result['booking']->load(['gymClass']);

        return ApiResponse::created(
            new ClassBookingResource($booking),
            'Booking kelas berhasil dibuat.'
        );
    }

    public function cancel(Request $request, ClassBooking $booking): JsonResponse
    {
        if ($booking->user_id !== $request->user()->id) {
            return ApiResponse::error(
                'Akses ditolak. Anda tidak memiliki izin untuk membatalkan booking ini.',
                403
            );
        }

        $result = DB::transaction(function () use ($booking): array {
            $lockedBooking = ClassBooking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== ClassBooking::STATUS_BOOKED) {
                return [
                    'error' => ApiResponse::error(
                        'Hanya booking berstatus booked yang dapat dibatalkan.',
                        409
                    ),
                ];
            }

            $gymClass = GymClass::findOrFail($lockedBooking->gym_class_id);
            $cancelDeadline = $gymClass->starts_at->copy()->subHours(2);

            if (now()->gt($cancelDeadline)) {
                return [
                    'error' => ApiResponse::error(
                        'Pembatalan hanya dapat dilakukan paling lambat 2 jam sebelum kelas dimulai.',
                        422
                    ),
                ];
            }

            $lockedBooking->update([
                'status' => ClassBooking::STATUS_CANCELLED,
            ]);

            return ['booking' => $lockedBooking];
        });

        if (isset($result['error'])) {
            return $result['error'];
        }

        /** @var ClassBooking $cancelledBooking */
        $cancelledBooking = $result['booking']->fresh(['gymClass']);

        return ApiResponse::success(
            new ClassBookingResource($cancelledBooking),
            'Booking kelas berhasil dibatalkan.'
        );
    }
}
