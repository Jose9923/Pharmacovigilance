<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public const USERNAME = 'demo.farmacia';

    public function run(): void
    {
        $password = 'password';

        User::updateOrCreate(
            ['username' => self::USERNAME],
            ['password' => Hash::make($password)]
        );
    }
}