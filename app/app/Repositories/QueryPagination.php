<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pagina consultas de Eloquent y admite solicitudes que exceden la última página.
 */
final class QueryPagination
{
    /**
     * Cuenta los resultados y evita consultar registros cuando la página excede el total.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param Builder<TModel> $query Consulta ordenada a la que se aplicará la paginación.
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, TModel>
     */
    public static function paginate(Builder $query, int $page, int $perPage): LengthAwarePaginator
    {
        $total = $query->count();
        // Si la página está fuera del rango, evitamos calcular su desplazamiento en SQL.
        if ($total === 0 || $page - 1 > intdiv($total - 1, $perPage)) {
            return new LengthAwarePaginator([], $total, $perPage, $page);
        }

        return $query->paginate($perPage, page: $page, total: $total);
    }
}
