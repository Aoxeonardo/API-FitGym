<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\Voucher;
use App\Support\ApiResponse;
use App\Support\ListQuery;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $today = today();

        $query = Voucher::query()
            ->when($request->filled('q'), fn ($q) => $q->where('code', 'like', '%'.strtoupper((string) $request->query('q')).'%'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('status'), function ($q) use ($request, $today) {
                match (strtolower((string) $request->query('status'))) {
                    'active' => $q->where('is_active', true)
                        ->whereDate('valid_from', '<=', $today)
                        ->whereDate('valid_until', '>=', $today)
                        ->whereColumn('used_count', '<', 'quota'),
                    'expired' => $q->whereDate('valid_until', '<', $today),
                    'inactive' => $q->where('is_active', false),
                    'exhausted' => $q->whereColumn('used_count', '>=', 'quota'),
                    default => null,
                };
            });

        $sortMeta = ListQuery::applySort(
            $query,
            $request,
            ['code', 'type', 'value', 'quota', 'used_count', 'valid_from', 'valid_until', 'created_at'],
            'created_at',
            'desc'
        );

        $vouchers = $query->paginate(ListQuery::perPage($request));

        return ApiResponse::paginated(
            $vouchers,
            VoucherResource::class,
            'Daftar voucher berhasil diambil.',
            $sortMeta
        );
    }

    public function store(VoucherRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['used_count'] = 0;

        $voucher = Voucher::create($data);

        return ApiResponse::created(
            new VoucherResource($voucher),
            'Voucher berhasil ditambahkan.'
        );
    }

    public function show(Voucher $voucher): JsonResponse
    {
        return ApiResponse::success(
            new VoucherResource($voucher),
            'Detail voucher berhasil diambil.'
        );
    }

    public function update(VoucherRequest $request, Voucher $voucher): JsonResponse
    {
        $voucher->update($request->validated());

        return ApiResponse::success(
            new VoucherResource($voucher->fresh()),
            'Voucher berhasil diperbarui.'
        );
    }

    public function destroy(Voucher $voucher): JsonResponse
    {
        if ($voucher->payments()->exists()) {
            return ApiResponse::error(
                'Voucher tidak bisa dihapus karena sudah dipakai transaksi. Nonaktifkan saja.',
                409
            );
        }

        try {
            $voucher->delete();
        } catch (QueryException) {
            return ApiResponse::error(
                'Voucher tidak bisa dihapus karena sudah dipakai transaksi. Nonaktifkan saja.',
                409
            );
        }

        return ApiResponse::success(null, 'Voucher berhasil dihapus.');
    }
}
