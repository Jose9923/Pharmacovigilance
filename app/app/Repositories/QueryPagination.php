<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class QueryPagination
{
    public static function paginate(Builder $query, int $page, int $perPage): LengthAwarePaginator
    {
        $total = $query->count();
        // An out-of-range page needs no query or potentially overflowing SQL offset.
        if ($total === 0 || $page - 1 > intdiv($total - 1, $perPage)) {
            return new LengthAwarePaginator([], $total, $perPage, $page);
        }

        return $query->paginate($perPage, page: $page, total: $total);
    }
}
