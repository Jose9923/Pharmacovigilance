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

/**
 * Envía en segundo plano el aviso de un lote a un cliente por las órdenes seleccionadas.
 */
class SendAlertEmail implements ShouldBeEncrypted, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** @var int Número máximo de intentos, incluido el primero. */
    public int $tries = 3;

    /** @var int Segundos que espera la cola antes de reintentar el envío. */
    public int $backoff = 60;

    /**
     * Conserva la selección del usuario y dirige el trabajo a la cola de correos.
     *
     * @param int $actorId Usuario que solicitó el aviso.
     * @param int $customerId Cliente destinatario.
     * @param string $lot Lote incluido en el aviso.
     * @param list<int> $orderIds Órdenes seleccionadas para este cliente y lote.
     * @param string|null $subject Asunto personalizado.
     * @param string|null $body Texto ingresado para la alerta.
     * @param PurchaseDateRange $range Intervalo de compra aplicado al seleccionar las órdenes.
     */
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

    /**
     * Identifica la misma selección de cliente, lote y órdenes aunque cambie el orden de los IDs.
     *
     * @return string Clave de exclusión para trabajos pendientes.
     */
    public function uniqueId(): string
    {
        return hash('sha256', serialize([$this->customerId, $this->lot, $this->orderIds]));
    }

    /**
     * Usa la caché de base de datos para compartir el bloqueo entre procesos.
     *
     * @return Repository
     */
    public function uniqueVia(): Repository
    {
        return Cache::store('database');
    }

    /**
     * Envía el aviso y marca como fallida una selección que ya perdió su validez.
     *
     * @param AlertService $alerts Servicio que verifica las compras y registra el envío.
     *
     * @return void
     *
     * @throws AlertDeliveryException Si el servidor de correo no confirma la aceptación.
     */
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
        } catch (ModelNotFoundException | ValidationException $exception) {
            $this->fail($exception);
        } catch (TransportExceptionInterface) {
            throw new AlertDeliveryException('The email provider did not confirm that it accepted the alert.');
        }
    }

    /**
     * Registra el cliente y el tipo de error cuando Laravel declara fallido el trabajo.
     *
     * @param Throwable|null $exception Causa del fallo, cuando está disponible.
     *
     * @return void
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('The queued alert email could not be delivered', [
            'customer_id' => $this->customerId,
            'exception_type' => $exception ? $exception::class : null,
        ]);
    }
}
