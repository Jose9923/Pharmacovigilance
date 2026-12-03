<?php

namespace App\Exports;

use RuntimeException;
use SplTempFileObject;

class OrdersExport
{
    private const COLUMNS = ['Purchase date', 'Customer', 'Email', 'Phone'];

    public function csv(iterable $orders): SplTempFileObject
    {
        $file = new SplTempFileObject;
        if ($file->fwrite("\xEF\xBB\xBF") !== 3) {
            throw new RuntimeException('The CSV file could not be created.');
        }
        $this->writeCsvRow($file, self::COLUMNS);

        foreach ($orders as $order) {
            $this->writeCsvRow($file, [
                $order->purchase_date->format('Y-m-d H:i:s'),
                $this->csvText($order->customer->name),
                $this->csvText($order->customer->email),
                $this->csvText($order->customer->phone),
            ]);
        }
        if (! $file->fflush()) {
            throw new RuntimeException('The CSV file could not be completed.');
        }
        $file->rewind();

        return $file;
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
        // El apóstrofo impide que la hoja de cálculo interprete el dato como fórmula.
        if (preg_match('/^\p{Z}*[\p{Cc}\p{Cf}=+@−＝＋－＠-]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
