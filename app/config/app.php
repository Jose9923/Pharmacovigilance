<?php

return [

    // Nombre y entorno usados al iniciar la aplicación.
    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    // En modo de depuración Laravel muestra detalles técnicos de las excepciones.
    'debug' => (bool) env('APP_DEBUG', false),

    // URL base que usa Artisan para generar enlaces fuera de una petición web.
    'url' => env('APP_URL', 'http://localhost'),

    // Las fechas se interpretan en UTC, también al filtrar pedidos por fecha de compra.
    'timezone' => 'UTC',

    // Idioma de las traducciones, idioma de respaldo y configuración regional de los datos de prueba.
    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    // La clave actual cifra los datos nuevos. Las claves anteriores permiten leer datos previos a una rotación.
    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    // El modo de mantenimiento puede guardar su estado en un archivo o en la caché compartida.
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
