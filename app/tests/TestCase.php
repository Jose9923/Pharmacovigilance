<?php

namespace Tests;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Seeders\CatalogSeeder;

/**
 * Base de las pruebas de Laravel que necesitan los catálogos de permisos, roles y estados.
 */
#[Seeder(CatalogSeeder::class)]
abstract class TestCase extends BaseTestCase
{
}
