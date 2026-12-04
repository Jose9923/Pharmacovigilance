<?php

use Illuminate\Support\Str;

return [

    // Estas opciones controlan las sesiones web. La API autentica sus peticiones con JWT.
    'driver' => env('SESSION_DRIVER', 'database'),

    // Duración de la inactividad en minutos y caducidad de la sesión al cerrar el navegador.
    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // Laravel puede cifrar el contenido de la sesión antes de guardarlo.
    'encrypt' => env('SESSION_ENCRYPT', false),

    // Ubicación de los datos de sesión según se utilicen archivos, base de datos o caché.
    'files' => storage_path('framework/sessions'),

    'connection' => env('SESSION_CONNECTION'),

    'table' => env('SESSION_TABLE', 'sessions'),

    'store' => env('SESSION_STORE'),

    // Probabilidad por petición de limpiar sesiones caducadas en los controladores que lo requieren.
    'lottery' => [2, 100],

    // La cookie identifica la sesión y su alcance se define por la ruta y el dominio.
    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')) . '-session'
    ),

    'path' => env('SESSION_PATH', '/'),

    'domain' => env('SESSION_DOMAIN'),

    // Las opciones Secure, HttpOnly y SameSite controlan el envío y la lectura de la cookie.
    'secure' => env('SESSION_SECURE_COOKIE'),

    'http_only' => env('SESSION_HTTP_ONLY', true),

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    // Una cookie particionada queda asociada al sitio de nivel superior.
    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    // Los datos de sesión se guardan en formato JSON.
    'serialization' => 'json',

];
