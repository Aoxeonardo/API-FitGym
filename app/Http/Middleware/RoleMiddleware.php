<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponse::error(
                'Silakan login terlebih dahulu untuk mengakses fitur ini.',
                401
            );
        }

        if (! in_array($user->role, $roles, true)) {
            return ApiResponse::error(
                'Akses ditolak. Anda tidak memiliki izin untuk mengakses resource ini.',
                403
            );
        }

        return $next($request);
    }
}
