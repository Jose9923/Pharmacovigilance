<?php

namespace Tests\Unit;

use App\Services\PurchaseDateRange;
use PHPUnit\Framework\TestCase;

class PurchaseDateRangeTest extends TestCase
{
    public function test_missing_start_date_uses_the_last_30_days(): void
    {
        $range = PurchaseDateRange::fromFilters(['end_date' => '2026-04-30']);

        $this->assertSame('2026-04-01 00:00:00', $range->start);
        $this->assertSame('2026-05-01 00:00:00', $range->endExclusive);
    }

    public function test_single_day_search_includes_the_whole_day(): void
    {
        $range = PurchaseDateRange::fromFilters([
            'start_date' => '2024-02-29',
            'end_date' => '2024-02-29',
        ]);

        $this->assertSame('2024-02-29 00:00:00', $range->start);
        $this->assertSame('2024-03-01 00:00:00', $range->endExclusive);
    }
}
