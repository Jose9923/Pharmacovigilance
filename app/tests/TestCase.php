<?php

namespace Tests;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Seeders\CatalogSeeder;

#[Seeder(CatalogSeeder::class)]
abstract class TestCase extends BaseTestCase {}
