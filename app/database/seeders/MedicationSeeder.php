<?php

namespace Database\Seeders;

use App\Models\Medication;
use Illuminate\Database\Seeder;

class MedicationSeeder extends Seeder
{
    public const TARGET = ['name' => 'Preparado de ejemplo A', 'lot_number' => '951357'];

    public const OTHER = ['name' => 'Preparado de ejemplo B', 'lot_number' => '008246'];

    public function run(): void
    {
        Medication::firstOrCreate(self::TARGET);
        Medication::firstOrCreate(self::OTHER);
    }
}
