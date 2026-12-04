<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use PHPOpenSourceSaver\JWTAuth\Http\Parser\AuthHeaders;

/**
 * Configura la lectura del token JWT desde la cabecera de autenticación.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Punto de registro de dependencias de la aplicación.
     *
     * @return void
     */
    public function register(): void
    {
    }

    /**
     * Configura el lector JWT para tomar el token de la cabecera Authorization.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->app['tymon.jwt.parser']->setChain([new AuthHeaders()]);
    }
}
