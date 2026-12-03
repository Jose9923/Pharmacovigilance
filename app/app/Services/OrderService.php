<?php

namespace App\Services;

use App\Models\Order;
use App\Repositories\OrderRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplTempFileObject;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(private readonly OrderRepository $orders) {}

    public function create(array $data): Order
    {
        return $this->orders->create($data);
    }

    public function listOrders(array $filters): LengthAwarePaginator
    {
        return $this->orders->paginate($filters, $this->purchaseDateRange($filters));
    }

    public function exportCsv(array $filters): SplTempFileObject
    {
        $file = new SplTempFileObject;
        if ($file->fwrite("\xEF\xBB\xBF") !== 3) {
            throw new RuntimeException('No se pudo iniciar el archivo CSV.');
        }
        $this->writeCsvRow($file, ['Pedido', 'Fecha de compra', 'Cliente', 'Correo', 'Teléfono']);

        DB::beginTransaction();

        try {
            foreach ($this->orders->forExport($filters, $this->purchaseDateRange($filters)) as $order) {
                $this->writeCsvRow($file, [
                    $order->id,
                    $order->purchase_date->format('Y-m-d H:i:s'),
                    $this->csvText($order->customer->name),
                    $this->csvText($order->customer->email),
                    $this->csvText($order->customer->phone),
                ]);
            }

            if (! $file->fflush()) {
                throw new RuntimeException('No se pudo completar el archivo CSV.');
            }
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        $file->rewind();

        return $file;
    }

    private function purchaseDateRange(array $filters): ?PurchaseDateRange
    {
        return isset($filters['lot']) ? PurchaseDateRange::fromFilters($filters) : null;
    }

    private function writeCsvRow(SplTempFileObject $file, array $fields): void
    {
        if (! $file->fputcsv($fields, ',', '"', '', "\r\n")) {
            throw new RuntimeException('No se pudo escribir la fila del archivo CSV.');
        }
    }

    private function csvText(?string $value): string
    {
        $value ??= '';
        // El apóstrofo conserva el valor como texto cuando se abre en una hoja de cálculo.
        if (preg_match('/^\p{Z}*[\p{Cc}\p{Cf}=+@−＝＋－＠-]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    public function findOrFail(int $id): Order
    {
        return $this->orders->findOrFail($id);
    }

    public function update(int $id, array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('El pedido tiene alertas enviadas al comprador registrado.');
            }

            $order = $this->orders->updateLockedOrder($order, $data);
            DB::commit();

            return $order;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->orders->delete($id);
    }
}
