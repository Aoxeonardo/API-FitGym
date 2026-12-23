<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ListQuery
{
    /**
     * Apply whitelisted sorting to an Eloquent query builder.
     *
     * @param  list<string>  $allowedSorts
     * @return array{sort: string, dir: string}
     */
    public static function applySort(
        Builder $query,
        Request $request,
        array $allowedSorts,
        string $defaultSort = 'created_at',
        string $defaultDir = 'desc',
    ): array {
        $requestedSort = (string) $request->query('sort', '');
        $sort = in_array($requestedSort, $allowedSorts, true) ? $requestedSort : $defaultSort;

        $requestedDir = strtolower((string) $request->query('dir', ''));
        $dir = in_array($requestedDir, ['asc', 'desc'], true) ? $requestedDir : $defaultDir;

        $query->orderBy($sort, $dir);

        if ($sort !== 'id') {
            $query->orderBy('id', $dir);
        }

        return [
            'sort' => $sort,
            'dir' => $dir,
        ];
    }

    public static function perPage(Request $request, int $default = 10, int $max = 100): int
    {
        $perPage = (int) $request->query('per_page', $default);

        if ($perPage < 1) {
            return $default;
        }

        return min($perPage, $max);
    }

    /**
     * Normalize string boolean inputs (e.g. "true"/"false") while preserving invalid strings for validation.
     */
    public static function normalizeBooleanInput(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $value;
    }
}
