<?php

namespace App\Services;

use App\Models\Alert;
use App\Repositories\AlertRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class AlertService
{
    public function __construct(private readonly AlertRepository $alerts) {}

    public function all(): Collection
    {
        return $this->alerts->all();
    }

    public function findOrFail(int $id): Alert
    {
        return $this->alerts->findOrFail($id);
    }

    public function create(int $actorId, array $data): Alert
    {
        DB::beginTransaction();

        try {
            $purchase = $this->purchaseFields($data['order_id'], $data['medication_id']);

            $alert = $this->alerts->create($purchase + ['user_id' => $actorId, 'sent_at' => $data['sent_at']]);
            DB::commit();

            return $alert;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function update(int $id, array $data): Alert
    {
        DB::beginTransaction();

        try {
            $alert = $this->alerts->lockAlert($id);
            $purchase = $this->purchaseFields(
                $data['order_id'] ?? $alert->order_id,
                $data['medication_id'] ?? $alert->medication_id,
                $id,
            );

            $alert = $this->alerts->update($id, $purchase + ['sent_at' => $data['sent_at'] ?? $alert->sent_at]);
            DB::commit();

            return $alert;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->alerts->delete($id);
    }

    private function purchaseFields(int $orderId, int $medicationId, ?int $exceptId = null): array
    {
        $order = $this->alerts->lockOrders([$orderId])->first();

        if (! $order) {
            throw ValidationException::withMessages(['order_id' => 'El pedido seleccionado no existe.']);
        }

        if ($this->alerts->lockPurchasedMedications([$orderId], $medicationId)->isEmpty()) {
            throw ValidationException::withMessages(['medication_id' => 'El medicamento no pertenece al pedido.']);
        }

        $this->alerts->lockCustomer($order->customer_id);

        if ($this->alerts->alreadyRecorded($orderId, $medicationId, $exceptId)) {
            throw new ConflictHttpException('Ya existe una alerta para este medicamento en el pedido.');
        }

        return ['order_id' => $orderId, 'medication_id' => $medicationId, 'customer_id' => $order->customer_id];
    }

    public function send(int $actorId, string $lot, array $orderIds): array
    {
        $orders = $this->alerts->ordersForLot($lot, $orderIds);

        if ($orders->isEmpty() || $orders->count() !== count($orderIds)) {
            throw ValidationException::withMessages([
                'order_ids' => 'Selecciona pedidos distintos que contengan el lote indicado.',
            ]);
        }

        $ordersByCustomer = $orders->groupBy('customer_id');
        $sent = 0;

        foreach ($ordersByCustomer as $customerId => $customerOrders) {
            if ($this->notifyCustomer($actorId, $customerId, $lot, $customerOrders->pluck('id')->all())) {
                $sent++;
            }
        }

        return ['sent_customers' => $sent, 'skipped_customers' => $ordersByCustomer->count() - $sent];
    }

    private function notifyCustomer(int $actorId, int $customerId, string $lot, array $orderIds): bool
    {
        DB::beginTransaction();

        try {
            $this->alerts->lockOrders($orderIds);
            $this->alerts->lockPurchasedMedications($orderIds);
            $customer = $this->alerts->lockCustomer($customerId);
            $orders = $this->alerts->ordersForLot($lot, $orderIds);

            if ($orders->where('customer_id', $customerId)->count() !== count($orderIds)) {
                throw ValidationException::withMessages(['order_ids' => 'La selección de pedidos cambió. Revisa el lote y el cliente.']);
            }

            $purchases = $this->alerts->pendingPurchases($customerId, $lot, $orderIds);

            if ($purchases->isEmpty()) {
                DB::commit();

                return false;
            }

            // La auditoría se confirma únicamente si el transporte acepta el mensaje.
            $this->alerts->recordSent($actorId, $customerId, $purchases);
            $names = $purchases->pluck('name')->unique()->implode(', ');
            $body = "La farmacia ha emitido una alerta sobre el lote {$lot}. En su compra, este lote corresponde a {$names}. "
                .'Comuníquese con la farmacia para recibir indicaciones sobre ese lote.';

            $receipt = Mail::raw($body, function (Message $message) use ($customer) {
                $message->to($customer->email, $customer->name)->subject('Alerta de farmacovigilancia');
            });

            if ($receipt === null) {
                throw new RuntimeException('El transporte no aceptó el correo de alerta.');
            }

            DB::commit();

            return true;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
