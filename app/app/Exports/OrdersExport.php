<?php

namespace App\Exports;

use RuntimeException;
use SplTempFileObject;

/**
 * Genera el CSV de pedidos con la fecha de compra y los datos de contacto del cliente.
 */
class OrdersExport
{
    private const COLUMNS = ['Purchase date', 'Customer', 'Email', 'Phone'];

    /**
     * Escribe la cabecera y una fila por pedido en un archivo temporal UTF-8 con BOM.
     *
     * @param iterable<\App\Models\Order> $orders Pedidos con los datos de contacto de su cliente.
     *
     * @return SplTempFileObject Archivo situado al comienzo y listo para descargar.
     *
     * @throws RuntimeException Si no se puede escribir o completar el archivo.
     */
    public function csv(iterable $orders): SplTempFileObject
    {
        $file = new SplTempFileObject();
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

    /**
     * Escribe una fila con comas y terminación CRLF.
     *
     * @param SplTempFileObject $file Archivo temporal abierto para la exportación.
     * @param list<string> $fields Valores de la fila en el orden de las columnas.
     *
     * @return void
     *
     * @throws RuntimeException Si no se puede escribir la fila.
     */
    private function writeCsvRow(SplTempFileObject $file, array $fields): void
    {
        if (! $file->fputcsv($fields, ',', '"', '', "\r\n")) {
            throw new RuntimeException('The row could not be written to the CSV file.');
        }
    }

    /**
     * Protege los valores que una hoja de cálculo podría interpretar como fórmulas.
     *
     * @param string|null $value Texto del cliente que se incluirá en la celda.
     *
     * @return string
     */
    private function csvText(?string $value): string
    {
        $value ??= '';
        // El apóstrofo impide que la hoja de cálculo interprete el dato como fórmula.
        if (preg_match('/^\p{Z}*[\p{Cc}\p{Cf}=+@−＝＋－＠-]/u', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
