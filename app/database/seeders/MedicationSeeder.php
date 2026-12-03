<?php

namespace Database\Seeders;

use App\Models\Medication;
use Illuminate\Database\Seeder;

class MedicationSeeder extends Seeder
{
    public const TARGET = ['name' => 'Atorvastatina', 'lot_number' => '951357'];

    public const OTHER = ['name' => 'Acetaminofén', 'lot_number' => '008246'];

    public function run(): void
    {
        Medication::firstOrCreate(self::TARGET);
        Medication::firstOrCreate(self::OTHER);
    }
}
