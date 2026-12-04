<?php

namespace Tests\Feature;

use Tests\TestCase;

class PageRoutesTest extends TestCase
{
    public function test_pages_load_the_vue_application(): void
    {
        $this->withoutVite();

        $paths = [
            '/',
            '/pharmacovigilance/login',
            '/pharmacovigilance/orders',
            '/pharmacovigilance/customers',
            '/pharmacovigilance/medications',
            '/pharmacovigilance/my-orders',
            '/pharmacovigilance/users',
        ];

        foreach ($paths as $path) {
            $page = $this->get($path);

            $page->assertOk()
                ->assertViewIs('pharmacovigilance')
                ->assertSee('<html lang="en">', false)
                ->assertSee('id="pharmacovigilance"', false);
        }
    }

    public function test_old_orders_link_redirects_to_orders(): void
    {
        $this->get('/pharmacovigilance/manage-orders')
            ->assertRedirect('/pharmacovigilance/orders');
    }
}
