<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_pharmacovigilance_pages_load_the_vue_application(): void
    {
        $this->withoutVite();

        $paths = [
            '/',
            '/pharmacovigilance/login',
            '/pharmacovigilance/orders',
            '/pharmacovigilance/customers',
            '/pharmacovigilance/medications',
            '/pharmacovigilance/manage-orders',
            '/pharmacovigilance/users',
        ];

        foreach ($paths as $path) {
            $this->get($path)
                ->assertOk()
                ->assertViewIs('pharmacovigilance')
                ->assertSee('<html lang="en">', false)
                ->assertSee('id="pharmacovigilance"', false);
        }
    }
}
