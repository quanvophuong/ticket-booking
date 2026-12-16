<?php

namespace App\Support;

final class DataTableQuery
{
    /**
     * Normalize standard jQuery DataTables server-side request parameters.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $columnMap
     * @return array{draw: int, start: int, length: int, search: string, sort_by: string, sort_dir: string}
     */
    public static function parse(array $input, array $columnMap = [], string $defaultSort = 'id', string $defaultDir = 'desc'): array
    {
        $draw = max(1, (int) data_get($input, 'draw', 1));
        $start = max(0, (int) data_get($input, 'start', 0));
        $length = max(1, min((int) data_get($input, 'length', 15), 100));

        $searchValue = data_get($input, 'search.value');
        if (blank($searchValue)) {
            $searchValue = data_get($input, 'search', '');
        }
        $search = is_string($searchValue) ? trim($searchValue) : '';

        $sortBy = (string) data_get($input, 'sort_by', '');
        $sortDir = strtolower((string) data_get($input, 'sort_dir', ''));

        $orderColIndex = data_get($input, 'order.0.column');
        if (blank($sortBy) && ! blank($orderColIndex)) {
            $mapped = data_get($columnMap, (int) $orderColIndex);
            if (! blank($mapped)) {
                $sortBy = (string) $mapped;
            }
        }

        if (blank($sortDir)) {
            $orderDir = strtolower((string) data_get($input, 'order.0.dir', $defaultDir));
            $sortDir = $orderDir;
        }

        return [
            'draw' => $draw,
            'start' => $start,
            'length' => $length,
            'search' => $search,
            'sort_by' => ! blank($sortBy) ? $sortBy : $defaultSort,
            'sort_dir' => in_array($sortDir, ['asc', 'desc'], true) ? $sortDir : $defaultDir,
        ];
    }

    /**
     * Build a standardized DataTable JSON payload.
     *
     * @param  array<int, mixed>  $data
     * @return array<string, mixed>
     */
    public static function response(int $draw, int $recordsTotal, int $recordsFiltered, array $data): array
    {
        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ];
    }
}
