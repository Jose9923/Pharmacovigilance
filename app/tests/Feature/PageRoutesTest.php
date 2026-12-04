<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Comprueba los enlaces web que abren la aplicación Vue.
 */
class PageRoutesTest extends TestCase
{
    /**
     * Verifica que cada bandeja monta Vue en la vista de farmacovigilancia.
     */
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

    /**
     * Comprueba que el enlace anterior a la gestión de pedidos redirige a la bandeja actual.
     */
    public function test_old_orders_link_redirects_to_orders(): void
    {
        $this->get('/pharmacovigilance/manage-orders')
            ->assertRedirect('/pharmacovigilance/orders');
    }
}
