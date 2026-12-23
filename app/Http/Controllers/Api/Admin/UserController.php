<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->with('activeMembership.plan')
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = (string) $request->query('q');
                $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                );
            })
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->query('role')))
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
            ['name', 'email', 'role', 'is_active', 'created_at'],
            'created_at',
            'desc'
        );

        $users = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $users,
            UserResource::class,
            'Daftar pengguna berhasil diambil.',
            $sortMeta
        );
    }

    public function store(UserRequest $request): JsonResponse
    {
        $user = User::create($request->validated());
        $user->load('activeMembership.plan');

        return ApiResponse::created(
            new UserResource($user),
            'Akun pengguna berhasil dibuat.'
        );
    }

    public function show(User $user): JsonResponse
    {
        $user->load('activeMembership.plan');

        return ApiResponse::success(
            new UserResource($user),
            'Detail pengguna berhasil diambil.'
        );
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        $user->load('activeMembership.plan');

        return ApiResponse::success(
            new UserResource($user),
            'Akun pengguna berhasil diperbarui.'
        );
    }
}
