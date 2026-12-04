<?php

namespace App\Services;

/**
 * Representa un periodo de compra cuyo inicio se incluye y cuyo límite final se excluye.
 */
final readonly class PurchaseDateRange
{
    /**
     * Guarda los límites que se comparan con la fecha de compra.
     *
     * @param string $start Inicio inclusivo del intervalo de compra.
     * @param string $endExclusive Primer instante que queda fuera del intervalo.
     */
    private function __construct(
        public string $start,
        public string $endExclusive,
    ) {
    }

    /**
     * Incluye el día final completo y usa un periodo de 30 días si se omite la fecha inicial.
     *
     * @param array{start_date?: string|null, end_date?: string|null} $filters Fechas de compra en formato Y-m-d.
     *
     * @return self Intervalo desde la medianoche inicial hasta la medianoche posterior al último día.
     */
    public static function fromFilters(array $filters): self
    {
        $endDate = $filters['end_date'] ?? date('Y-m-d');
        $secondsPerDay = 86400; // 24 * 60 * 60
        // Contamos días de calendario en UTC para evitar saltos por cambios de hora.
        $endTimestamp = strtotime($endDate . ' 00:00:00 UTC');

        $startDate = $filters['start_date'] ?? gmdate('Y-m-d', $endTimestamp - 29 * $secondsPerDay);
        $nextDate = gmdate('Y-m-d', $endTimestamp + $secondsPerDay);

        return new self($startDate . ' 00:00:00', $nextDate . ' 00:00:00');
    }
}
