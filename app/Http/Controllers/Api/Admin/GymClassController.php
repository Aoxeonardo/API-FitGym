<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GymClassRequest;
use App\Http\Resources\GymClassResource;
use App\Models\GymClass;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GymClassController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = GymClass::query()
            ->withCount('activeBookings')
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('trainer_name', 'like', "%{$search}%")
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
            ['name', 'trainer_name', 'starts_at', 'duration_minutes', 'capacity', 'is_active', 'created_at'],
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

    public function store(GymClassRequest $request): JsonResponse
    {
        $data = $request->validated();
        unset($data['image_file'], $data['remove_image']);

        $imagePath = null;
        if ($request->hasFile('image_file')) {
            $imagePath = $request->file('image_file')->store('classes', 'public');
            $data['image_path'] = $imagePath;
        }

        try {
            $gymClass = GymClass::create($data);
        } catch (Throwable $e) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $e;
        }

        $gymClass->loadCount('activeBookings');

        return ApiResponse::created(
            new GymClassResource($gymClass),
            'Kelas gym berhasil ditambahkan.'
        );
    }

    public function show(GymClass $gymClass): JsonResponse
    {
        $gymClass->loadCount('activeBookings');

        return ApiResponse::success(
            new GymClassResource($gymClass),
            'Detail kelas gym berhasil diambil.'
        );
    }

    public function update(GymClassRequest $request, GymClass $gymClass): JsonResponse
    {
        $data = $request->validated();
        $removeImage = (bool) ($data['remove_image'] ?? false);
        unset($data['image_file'], $data['remove_image']);

        $oldImagePath = $gymClass->image_path;
        $newImagePath = null;

        if ($request->hasFile('image_file')) {
            $newImagePath = $request->file('image_file')->store('classes', 'public');
            $data['image_path'] = $newImagePath;
        } elseif ($removeImage) {
            $data['image_path'] = null;
        }

        try {
            $gymClass->update($data);
        } catch (Throwable $e) {
            if ($newImagePath) {
                Storage::disk('public')->delete($newImagePath);
            }
            throw $e;
        }

        if (($newImagePath !== null || $removeImage) && $oldImagePath) {
            Storage::disk('public')->delete($oldImagePath);
        }

        $gymClass->loadCount('activeBookings');

        return ApiResponse::success(
            new GymClassResource($gymClass),
            'Kelas gym berhasil diperbarui.'
        );
    }

    public function destroy(GymClass $gymClass): JsonResponse
    {
        if ($gymClass->hasParticipants()) {
            return ApiResponse::error(
                'Kelas tidak bisa dihapus karena sudah memiliki peserta. Nonaktifkan saja.',
                409
            );
        }

        $imagePath = $gymClass->image_path;

        try {
            $gymClass->delete();
        } catch (QueryException) {
            return ApiResponse::error(
                'Kelas tidak bisa dihapus karena sudah memiliki peserta. Nonaktifkan saja.',
                409
            );
        }

        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return ApiResponse::success(null, 'Kelas gym berhasil dihapus.');
    }
}
