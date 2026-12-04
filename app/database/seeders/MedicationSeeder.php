<?php

namespace Database\Seeders;

use App\Models\Medication;
use Illuminate\Database\Seeder;

/**
 * Medicamentos y lotes utilizados por las compras de ejemplo.
 */
class MedicationSeeder extends Seeder
{
    public const TARGET = ['name' => 'Atorvastatina', 'lot_number' => '951357'];

    public const OTHER = ['name' => 'Acetaminofén', 'lot_number' => '008246'];

    /**
     * Crea los dos medicamentos de referencia con sus números de lote.
     */
    public function run(): void
    {
        Medication::create(self::TARGET);
        Medication::create(self::OTHER);
    }
}
