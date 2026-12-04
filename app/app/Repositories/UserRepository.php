<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Consulta y guarda las cuentas que acceden a la plataforma.
 */
class UserRepository
{
    /**
     * Obtiene las cuentas en orden de identificador.
     *
     * @return Collection<int, User>
     */
    public function all(): Collection
    {
        return User::query()->orderBy('id')->get();
    }

    /**
     * Consulta una página de cuentas ordenadas por identificador.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(User::query()->orderBy('id'), $page, $perPage);
    }

    /**
     * Busca la cuenta e incluye el identificador y nombre del cliente vinculado.
     *
     * @param int $id Identificador de la cuenta.
     *
     * @return User
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): User
    {
        return User::with('customer:id,name')->findOrFail($id);
    }

    /**
     * Bloquea la cuenta antes de validar un cambio de rol o una eliminación.
     *
     * @param int $id Identificador de la cuenta.
     *
     * @return User
     */
    public function lockForUpdate(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Guarda la cuenta y devuelve la misma instancia con los datos persistidos.
     *
     * @param User $user Cuenta sobre la que se aplica la operación.
     *
     * @return User
     */
    public function save(User $user): User
    {
        $user->save();

        return $user;
    }

    /**
     * Elimina la cuenta indicada.
     *
     * @param User $user Cuenta sobre la que se aplica la operación.
     *
     * @return void
     */
    public function delete(User $user): void
    {
        $user->delete();
    }
}
