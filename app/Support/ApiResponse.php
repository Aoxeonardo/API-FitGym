<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    public static function success(
        mixed $data,
        string $message,
        mixed $meta = null,
        int $status = 200,
    ): JsonResponse {
        $resolvedData = self::resolvePayload($data, request());

        return response()->json([
            'message' => $message,
            'data' => $resolvedData,
            'meta' => $meta,
        ], $status);
    }

    public static function created(
        mixed $data,
        string $message,
        mixed $meta = null,
    ): JsonResponse {
        return self::success($data, $message, $meta, 201);
    }

    /**
     * Format a paginated list through a JsonResource class while keeping { message, data, meta }.
     *
     * @param  class-string<JsonResource>  $resourceClass
     * @param  array<string, mixed>  $extraMeta
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        string $resourceClass,
        string $message,
        array $extraMeta = [],
    ): JsonResponse {
        $items = $resourceClass::collection($paginator->items())->resolve(request());

        $meta = array_merge([
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ], $extraMeta);

        return response()->json([
            'message' => $message,
            'data' => $items,
            'meta' => $meta,
        ], 200);
    }

    public static function error(
        string $message,
        int $status = 400,
        mixed $meta = null,
    ): JsonResponse {
        return response()->json([
            'message' => $message,
            'data' => null,
            'meta' => $meta,
        ], $status);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function validationError(
        string $message,
        array $errors,
        int $status = 422,
    ): JsonResponse {
        return response()->json([
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }

    private static function resolvePayload(mixed $data, ?Request $request): mixed
    {
        if ($data instanceof JsonResource) {
            return $data->resolve($request);
        }

        if (is_array($data)) {
            return array_map(
                fn (mixed $item): mixed => self::resolvePayload($item, $request),
                $data
            );
        }

        return $data;
    }
}
