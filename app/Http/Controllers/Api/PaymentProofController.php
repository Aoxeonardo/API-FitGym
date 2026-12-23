<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PaymentProofController extends Controller
{
    public function show(Request $request, Payment $payment): Response
    {
        $user = $request->user();

        if (! $user->isAdmin() && $payment->user_id !== $user->id) {
            return ApiResponse::error(
                'Akses ditolak. Anda tidak memiliki izin untuk mengakses bukti pembayaran ini.',
                403
            );
        }

        if (! $payment->proof_path || ! Storage::disk('local')->exists($payment->proof_path)) {
            return ApiResponse::error(
                'File bukti pembayaran tidak ditemukan.',
                404
            );
        }

        return Storage::disk('local')->response($payment->proof_path);
    }
}
