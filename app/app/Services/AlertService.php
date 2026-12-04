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

class AlertService
{
    public function __construct(
        private readonly AlertRepository $alerts,
        private readonly SmsService $sms,
        private readonly OrderRepository $orders,
    ) {}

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

    private function lockForChange(Alert $original, int $orderId): Alert
    {
        $this->alerts->lockOrders([$original->order_id, $orderId]);
        $alert = $this->alerts->lockAlert($original->id);
        if ((int) $alert->order_id !== (int) $original->order_id) {
            throw new ConflictHttpException('This alert has moved to another order. Reload it and try again.');
        }

        return $alert;
    }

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
            throw new ConflictHttpException('An alert already exists for this medication, order, and delivery channel.');
        }

        return ['order_id' => $orderId, 'medication_id' => $medicationId, 'customer_id' => $order->customer_id, 'channel' => $channel];
    }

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
                'order_ids' => 'All selected orders must contain the specified lot and have a purchase date within the selected period.',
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
                        $status = $this->deliverToCustomer($actorId, $customerId, $lot, $ids, 'sms', null, null, $range);
                    }
                } catch (TransportExceptionInterface|AlertDeliveryException $exception) {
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
                throw ValidationException::withMessages(['order_ids' => 'The selected orders have changed. Check the lot number, date range, and customer.']);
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
