<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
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

    public function listOrders(array $filters, User $viewer): LengthAwarePaginator
    {
        return $this->orders->paginate($filters, $this->purchaseDateRange($filters), $viewer);
    }

    public function exportCsv(array $filters, User $viewer): SplTempFileObject
    {
        $file = new SplTempFileObject;
        if ($file->fwrite("\xEF\xBB\xBF") !== 3) {
            throw new RuntimeException('The CSV file could not be created.');
        }
        $this->writeCsvRow($file, ['Order', 'Purchase date', 'Customer', 'Email', 'Phone']);

        DB::beginTransaction();

        try {
            foreach ($this->orders->forExport($filters, $this->purchaseDateRange($filters), $viewer) as $order) {
                $this->writeCsvRow($file, [
                    $order->id,
                    $order->purchase_date->format('Y-m-d H:i:s'),
                    $this->csvText($order->customer->name),
                    $this->csvText($order->customer->email),
                    $this->csvText($order->customer->phone),
                ]);
            }

            if (! $file->fflush()) {
                throw new RuntimeException('The CSV file could not be completed.');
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
            throw new RuntimeException('The row could not be written to the CSV file.');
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

    public function findOrFail(int $id, User $viewer): Order
    {
        return $this->orders->findOrFail($id, $viewer);
    }

    public function update(int $id, array $data): Order
    {
        DB::beginTransaction();

        try {
            $order = $this->orders->lockForUpdate($id);
            if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $order->customer_id
                && $this->orders->hasAlerts($order)) {
                throw new ConflictHttpException('The customer cannot be changed because alerts for this order have already been sent to the current customer.');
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
