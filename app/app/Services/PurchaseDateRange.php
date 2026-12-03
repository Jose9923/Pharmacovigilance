<?php

namespace App\Services;

final readonly class PurchaseDateRange
{
    private function __construct(
        public string $start,
        public string $endExclusive,
    ) {}

    public static function fromFilters(array $filters): self
    {
        $endDate = $filters['end_date'] ?? date('Y-m-d');
        $secondsPerDay = 86400;// 24 * 60 * 60
        // Contamos días de calendario en UTC para evitar saltos por cambios de hora.
        $endTimestamp = strtotime($endDate.' 00:00:00 UTC');

        $startDate = $filters['start_date'] ?? gmdate('Y-m-d', $endTimestamp - 29 * $secondsPerDay);
        $nextDate = gmdate('Y-m-d', $endTimestamp + $secondsPerDay);

        return new self($startDate.' 00:00:00', $nextDate.' 00:00:00');
    }
}
