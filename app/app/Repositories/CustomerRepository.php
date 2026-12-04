<?php

namespace App\Repositories;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Consulta y guarda las fichas de clientes y localiza sus pedidos.
 */
class CustomerRepository
{
    /**
     * Selecciona identificador y nombre de cada cliente para el selector.
     *
     * @return Collection<int, Customer>
     */
    public function options(): Collection
    {
        return Customer::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    /**
     * Obtiene los clientes en orden de identificador.
     *
     * @return Collection<int, Customer>
     */
    public function all(): Collection
    {
        return Customer::query()->orderBy('id')->get();
    }

    /**
     * Consulta una página de clientes en orden de identificador.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, Customer>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(Customer::query()->orderBy('id'), $page, $perPage);
    }

    /**
     * Busca un cliente por su identificador.
     *
     * @param int $id Identificador del cliente.
     *
     * @return Customer
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Customer
    {
        return Customer::query()->findOrFail($id);
    }

    /**
     * Guarda los datos de contacto de un cliente nuevo.
     *
     * @param array{name: string, email: string, phone?: string|null} $data Nombre, correo y teléfono del cliente.
     *
     * @return Customer
     */
    public function create(array $data): Customer
    {
        return Customer::query()->create($data);
    }

    /**
     * Bloquea los pedidos del cliente y recoge sus identificadores para recalcular sus alertas.
     *
     * @param int $customerId Identificador del cliente titular de la compra.
     *
     * @return list<int>
     */
    public function lockOrderIds(int $customerId): array
    {
        return Order::query()->where('customer_id', $customerId)
            ->orderBy('id')->lockForUpdate()->pluck('id')->all();
    }

    /**
     * Guarda los campos de contacto indicados en la ficha del cliente.
     *
     * @param Customer $customer Cliente cuyos datos de contacto se modifican.
     * @param array{name?: string, email?: string, phone?: string|null} $data Nombre, correo y teléfono del cliente.
     *
     * @return Customer
     */
    public function update(Customer $customer, array $data): Customer
    {
        $customer->update($data);

        return $customer;
    }

    /**
     * Localiza al cliente y elimina su ficha.
     *
     * @param int $id Identificador del cliente.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }
}
