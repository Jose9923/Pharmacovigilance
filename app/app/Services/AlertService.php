<?php

namespace App\Services;

use App\Exceptions\AlertDeliveryException;
use App\Jobs\SendAlertEmail;
use App\Mail\MessageMail;
use App\Models\Alert;
use App\Repositories\AlertRepository;
use App\Repositories\OrderRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Coordina el envío de alertas por lote y el historial de notificaciones de cada compra.
 */
class AlertService
{
    /**
     * Conecta la auditoría de envíos, la entrega por SMS y el estado de los pedidos.
     *
     * @param AlertRepository $alerts Acceso al historial de envíos y a las compras por lote.
     * @param SmsService $sms Servicio que solicita el envío por SMS.
     * @param OrderRepository $orders Repositorio de pedidos y sus estados de alerta.
     */
    public function __construct(
        private readonly AlertRepository $alerts,
        private readonly SmsService $sms,
        private readonly OrderRepository $orders,
    ) {
    }

    /**
     * Consulta el historial de alertas en orden de registro.
     *
     * @return Collection<int, Alert>
     */
    public function all(): Collection
    {
        return $this->alerts->all();
    }

    /**
     * Busca una alerta de la auditoría por su identificador.
     *
     * @param int $id Identificador de la alerta.
     *
     * @return Alert
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Alert
    {
        return $this->alerts->findOrFail($id);
    }

    /**
     * Registra un envío ya realizado y recalcula el estado del pedido.
     *
     * @param int $actorId Identificador del usuario responsable del envío.
     * @param array<string, mixed> $data Pedido, medicamento, canal y fecha del envío.
     *
     * @return Alert
     *
     * @throws ValidationException Si el medicamento no pertenece al pedido o el pedido no existe.
     * @throws ConflictHttpException Si ya se registró ese envío para el canal.
     */
    public function create(int $actorId, array $data): Alert
    {
        DB::beginTransaction();

        try {
            $purchase = $this->purchaseFields($data['order_id'], $data['medication_id'], $data['channel'] ?? 'email');

            $alert = $this->alerts->create($purchase + ['user_id' => $actorId, 'sent_at' => $data['sent_at']]);
            $this->orders->refreshAlertStatuses([$alert->order_id]);
            DB::commit();

            return $alert;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Corrige un registro de envío y recalcula los pedidos afectados por el cambio.
     *
     * @param int $id Identificador de la alerta.
     * @param array<string, mixed> $data Pedido, medicamento, canal y fecha del envío.
     *
     * @return Alert
     *
     * @throws ValidationException Si la compra indicada no es válida.
     * @throws ConflictHttpException Si la alerta cambió de pedido o existe otro envío para el canal.
     */
    public function update(int $id, array $data): Alert
    {
        $original = $this->alerts->findOrFail($id);
        $orderId = (int) ($data['order_id'] ?? $original->order_id);
        DB::beginTransaction();

        try {
            $alert = $this->lockForChange($original, $orderId);
            $purchase = $this->purchaseFields(
                $orderId,
                $data['medication_id'] ?? $alert->medication_id,
                $data['channel'] ?? $alert->channel,
                $id,
            );

            $alert = $this->alerts->update($alert, $purchase + ['sent_at' => $data['sent_at'] ?? $alert->sent_at]);
            $this->orders->refreshAlertStatuses([$original->order_id, $orderId]);
            DB::commit();

            return $alert;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Elimina un registro de envío y recalcula los canales pendientes del pedido.
     *
     * @param int $id Identificador de la alerta.
     *
     * @return void
     *
     * @throws ConflictHttpException Si la alerta cambió de pedido durante la operación.
     */
    public function delete(int $id): void
    {
        $original = $this->alerts->findOrFail($id);
        DB::beginTransaction();

        try {
            $alert = $this->lockForChange($original, (int) $original->order_id);
            $this->alerts->delete($alert);
            $this->orders->refreshAlertStatuses([$alert->order_id]);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Bloquea los pedidos y comprueba que la alerta siga en su pedido original.
     *
     * @param Alert $original Registro leído antes de iniciar la transacción.
     * @param int $orderId Pedido de destino indicado en la modificación.
     *
     * @return Alert
     *
     * @throws ConflictHttpException Si otra operación trasladó la alerta.
     */
    private function lockForChange(Alert $original, int $orderId): Alert
    {
        $this->alerts->lockOrders([$original->order_id, $orderId]);
        $alert = $this->alerts->lockAlert($original->id);
        if ((int) $alert->order_id !== (int) $original->order_id) {
            throw new ConflictHttpException('This alert has moved to another order. Reload it and try again.');
        }

        return $alert;
    }

    /**
     * Valida la compra y obtiene los datos que identifican un envío por canal.
     *
     * @param int $orderId Identificador del pedido.
     * @param int $medicationId Identificador del medicamento.
     * @param string $channel Canal de notificación (email o sms).
     * @param int|null $exceptId Identificador de la alerta que se excluye al comprobar duplicados.
     *
     * @return array{order_id: int, medication_id: int, customer_id: int, channel: string}
     *
     * @throws ValidationException Si el pedido no existe o no contiene el medicamento.
     * @throws ConflictHttpException Si la compra ya cuenta con una alerta por el mismo canal.
     */
    private function purchaseFields(int $orderId, int $medicationId, string $channel, ?int $exceptId = null): array
    {
        $order = $this->alerts->lockOrders([$orderId])->first();

        if (! $order) {
            throw ValidationException::withMessages(['order_id' => 'The selected order does not exist.']);
        }

        if ($this->alerts->lockPurchasedMedications([$orderId], $medicationId)->isEmpty()) {
            throw ValidationException::withMessages(['medication_id' => 'The medication is not part of this order.']);
        }

        $this->alerts->lockCustomer($order->customer_id);

        if ($this->alerts->alreadyRecorded($orderId, $medicationId, $exceptId, $channel)) {
            throw new ConflictHttpException(
                'An alert already exists for this medication, order, and delivery channel.'
            );
        }

        return [
            'order_id' => $orderId,
            'medication_id' => $medicationId,
            'customer_id' => $order->customer_id,
            'channel' => $channel,
        ];
    }

    /**
     * Agrupa los pedidos por cliente y lote, encola los correos y solicita los SMS.
     *
     * @param int $actorId Identificador del usuario responsable del envío.
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param list<string> $channels Canales solicitados para cada cliente.
     * @param string|null $subject Asunto del correo. Si se omite, se utiliza el asunto predeterminado.
     * @param string|null $body Texto adicional que escribió el usuario para el correo.
     * @param array{start_date?: string|null, end_date?: string|null} $dateFilters Fechas de compra en formato Y-m-d.
     *
     * @return array{queued_customers: int, sent_customers: int, skipped_customers: int,
     *     failed_customers: int, deliveries: list<array{customer_id: int, channel: string, status: string}>}
     *
     * @throws ValidationException Si algún pedido no corresponde al lote y periodo indicados.
     */
    public function send(
        int $actorId,
        string $lot,
        array $orderIds,
        array $channels = ['email'],
        ?string $subject = null,
        ?string $body = null,
        array $dateFilters = [],
    ): array {
        $range = PurchaseDateRange::fromFilters($dateFilters);
        $orders = $this->alerts->ordersForLot($lot, $orderIds, $range);

        if ($orders->isEmpty() || $orders->count() !== count($orderIds)) {
            throw ValidationException::withMessages([
                'order_ids' => 'All selected orders must contain the specified lot '
                    . 'and have a purchase date within the selected period.',
            ]);
        }

        $ordersByCustomer = $orders->groupBy('customer_id');
        $queued = 0;
        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $deliveries = [];

        foreach ($ordersByCustomer as $customerId => $customerOrders) {
            $ids = $customerOrders->pluck('id')->all();
            $statuses = [];
            foreach ($channels as $channel) {
                try {
                    if ($channel === 'email') {
                        $status = $this->queueEmail($actorId, $customerId, $lot, $ids, $subject, $body, $range);
                    } else {
                        $status = $this->deliverToCustomer(
                            $actorId,
                            $customerId,
                            $lot,
                            $ids,
                            'sms',
                            null,
                            null,
                            $range,
                        );
                    }
                } catch (TransportExceptionInterface | AlertDeliveryException $exception) {
                    Log::error('The provider did not confirm that it accepted the alert', [
                        'channel' => $channel,
                        'customer_id' => $customerId,
                        'exception_type' => $exception::class,
                    ]);
                    $status = 'failed';
                }
                $statuses[] = $status;
                $deliveries[] = ['customer_id' => $customerId, 'channel' => $channel, 'status' => $status];
            }

            if (in_array('queued', $statuses, true)) {
                $queued++;
            }
            if (in_array('sent', $statuses, true)) {
                $sent++;
            }
            if (array_diff($statuses, ['queued', 'sent', 'already_sent'])) {
                $failed++;
            } elseif (! in_array('sent', $statuses, true) && ! in_array('queued', $statuses, true)) {
                $skipped++;
            }
        }

        return [
            'queued_customers' => $queued,
            'sent_customers' => $sent,
            'skipped_customers' => $skipped,
            'failed_customers' => $failed,
            'deliveries' => $deliveries,
        ];
    }

    /**
     * Encola un correo si quedan compras del cliente pendientes de notificar.
     *
     * @param int $actorId Identificador del usuario responsable del envío.
     * @param int $customerId Identificador del cliente titular de la compra.
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param string|null $subject Asunto del correo. Si se omite, se utiliza el asunto predeterminado.
     * @param string|null $body Texto adicional que escribió el usuario para el correo.
     * @param PurchaseDateRange $range Periodo de compra, con límite final exclusivo.
     *
     * @return 'queued'|'already_sent'|'queue_failed'
     */
    private function queueEmail(
        int $actorId,
        int $customerId,
        string $lot,
        array $orderIds,
        ?string $subject,
        ?string $body,
        PurchaseDateRange $range,
    ): string {
        $purchases = $this->alerts->pendingPurchases($customerId, $lot, $orderIds, 'email', $range);
        if ($purchases->isEmpty()) {
            return 'already_sent';
        }

        DB::beginTransaction();
        try {
            // El bloqueo de duplicados y el trabajo se guardan juntos en la base de datos.
            SendAlertEmail::dispatch($actorId, $customerId, $lot, $orderIds, $subject, $body, $range)->beforeCommit();
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            Log::error('The alert email could not be queued', [
                'customer_id' => $customerId,
                'exception_type' => $exception::class,
            ]);

            return 'queue_failed';
        }

        return 'queued';
    }

    /**
     * Envía una alerta por cliente y confirma su auditoría cuando el proveedor acepta el mensaje.
     *
     * @param int $actorId Identificador del usuario responsable del envío.
     * @param int $customerId Identificador del cliente titular de la compra.
     * @param string $lot Número del lote afectado.
     * @param array<int, int> $orderIds Identificadores de los pedidos seleccionados.
     * @param string $channel Canal de notificación (email o sms).
     * @param string|null $subject Asunto del correo. Si se omite, se utiliza el asunto predeterminado.
     * @param string|null $body Texto adicional que escribió el usuario para el correo.
     * @param PurchaseDateRange $range Periodo de compra, con límite final exclusivo.
     *
     * @return 'sent'|'already_sent'|'invalid_phone'|'not_configured'
     *
     * @throws ValidationException Si los pedidos ya no coinciden con el cliente, lote y periodo.
     * @throws AlertDeliveryException Si el proveedor no confirma la aceptación del mensaje.
     * @throws TransportExceptionInterface Si hay un error de transporte al enviar el correo.
     */
    public function deliverToCustomer(
        int $actorId,
        int $customerId,
        string $lot,
        array $orderIds,
        string $channel,
        ?string $subject,
        ?string $body,
        PurchaseDateRange $range,
    ): string {
        DB::beginTransaction();

        try {
            $this->alerts->lockOrders($orderIds);
            $this->alerts->lockPurchasedMedications($orderIds);
            $customer = $this->alerts->lockCustomer($customerId);
            $orders = $this->alerts->ordersForLot($lot, $orderIds, $range);

            if ($orders->where('customer_id', $customerId)->count() !== count($orderIds)) {
                throw ValidationException::withMessages([
                    'order_ids' => 'The selected orders have changed. Check the lot number, date range, and customer.',
                ]);
            }

            $purchases = $this->alerts->pendingPurchases($customerId, $lot, $orderIds, $channel, $range);

            if ($purchases->isEmpty()) {
                DB::commit();

                return 'already_sent';
            }

            // La auditoría se confirma únicamente si el transporte acepta el mensaje.
            $this->alerts->recordSent($actorId, $customerId, $purchases, $channel);
            $this->orders->refreshAlertStatuses($orderIds);
            if ($channel === 'sms') {
                $status = $this->sms->send($customer->phone, $lot);
                if ($status !== 'sent') {
                    DB::rollBack();

                    return $status;
                }
            } else {
                $subject ??= 'Medication safety alert';
                $details = [
                    'customerName' => $customer->name,
                    'lot' => $lot,
                    'medicationNames' => $purchases->pluck('name')->unique(),
                    'additionalMessage' => $body,
                ];
                $emailBody = view('emails.lot-alert-text', $details)->render();
                $message = (new MessageMail($subject, $emailBody))->view('emails.lot-alert', $details);

                $receipt = Mail::to($customer->email, $customer->name)->send($message);

                if ($receipt === null) {
                    throw new AlertDeliveryException('The email provider did not accept the alert.');
                }
            }

            DB::commit();

            return 'sent';
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
