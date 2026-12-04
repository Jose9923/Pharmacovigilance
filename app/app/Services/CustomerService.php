<?php

namespace App\Services;

use App\Models\Customer;
use App\Repositories\CustomerRepository;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Gestiona los clientes y el efecto de sus datos de contacto sobre las alertas.
 */
class CustomerService
{
    /**
     * Conecta el catálogo de clientes con los pedidos que pueden requerir SMS.
     *
     * @param CustomerRepository $customers Repositorio de clientes y de sus pedidos.
     * @param OrderRepository $orders Repositorio de pedidos y sus estados de alerta.
     */
    public function __construct(private CustomerRepository $customers, private OrderRepository $orders)
    {
    }

    /**
     * Obtiene los identificadores y nombres que necesita el selector de clientes.
     *
     * @return Collection<int, Customer>
     */
    public function options(): Collection
    {
        return $this->customers->options();
    }

    /**
     * Lista los clientes en orden de registro.
     *
     * @return Collection<int, Customer>
     */
    public function all(): Collection
    {
        return $this->customers->all();
    }

    /**
     * Consulta una página del directorio de clientes.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, Customer>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->customers->paginate($page, $perPage);
    }

    /**
     * Obtiene la ficha del cliente solicitado.
     *
     * @param int $id Identificador del cliente.
     *
     * @return Customer
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Customer
    {
        return $this->customers->findOrFail($id);
    }

    /**
     * Registra un cliente con sus datos de contacto.
     *
     * @param array{name: string, email: string, phone?: string|null} $data Nombre, correo y teléfono del cliente.
     *
     * @return Customer
     */
    public function create(array $data): Customer
    {
        return $this->customers->create($data);
    }

    /**
     * Actualiza los datos del cliente y recalcula los estados de sus pedidos si cambia el teléfono.
     *
     * @param int $id Identificador del cliente.
     * @param array{name?: string, email?: string, phone?: string|null} $data Nombre, correo y teléfono del cliente.
     *
     * @return Customer
     */
    public function update(int $id, array $data): Customer
    {
        DB::beginTransaction();

        try {
            $orderIds = [];
            if (array_key_exists('phone', $data)) {
                $orderIds = $this->customers->lockOrderIds($id);
            }
            $customer = $this->customers->findOrFail($id);
            $previousPhone = $customer->phone;
            $this->customers->update($customer, $data);
            if ($customer->phone !== $previousPhone) {
                $this->orders->refreshAlertStatuses($orderIds);
            }
            DB::commit();

            return $customer;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Elimina la ficha del cliente indicado.
     *
     * @param int $id Identificador del cliente.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        $this->customers->delete($id);
    }
}
