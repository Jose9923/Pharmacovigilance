<?php

namespace App\Jobs;

use App\Exceptions\AlertDeliveryException;
use App\Services\AlertService;
use App\Services\PurchaseDateRange;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class SendAlertEmail implements ShouldBeEncrypted, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public int $actorId,
        public int $customerId,
        public string $lot,
        public array $orderIds,
        public ?string $subject,
        public ?string $body,
        public PurchaseDateRange $range,
    ) {
        sort($this->orderIds, SORT_NUMERIC);
        $this->onConnection('database');
        $this->onQueue('email-alerts');
    }

    public function uniqueId(): string
    {
        // La misma selección identifica el mismo correo aunque se marquen los pedidos en otro orden.
        return hash('sha256', serialize([$this->customerId, $this->lot, $this->orderIds]));
    }

    public function uniqueVia(): Repository
    {
        return Cache::store('database');
    }

    public function handle(AlertService $alerts): void
    {
        try {
            $alerts->deliverToCustomer(
                actorId: $this->actorId,
                customerId: $this->customerId,
                lot: $this->lot,
                orderIds: $this->orderIds,
                channel: 'email',
                subject: $this->subject,
                body: $this->body,
                range: $this->range,
            );
        } catch (ModelNotFoundException|ValidationException $exception) {
            // Un pedido eliminado o que cambió de cliente necesita una nueva selección.
            $this->fail($exception);
        } catch (TransportExceptionInterface) {
            throw new AlertDeliveryException('The email provider did not confirm that it accepted the alert.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('The queued alert email could not be delivered', [
            'customer_id' => $this->customerId,
            'exception_type' => $exception ? $exception::class : null,
        ]);
    }
}
