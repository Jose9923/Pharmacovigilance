<?php

use App\Models\User;

return [

    // Define el mecanismo de autenticación y el proveedor de recuperación de contraseñas predeterminados.
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    // Las rutas con auth:api validan un JWT. El mecanismo web identifica al usuario mediante una sesión.
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'api' => [
            'driver' => 'jwt',
            'provider' => 'users',
        ],
    ],

    // Ambos mecanismos recuperan las cuentas con el modelo de usuario de Eloquent.
    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    // Los tokens para restablecer contraseñas caducan en minutos. La espera entre solicitudes se mide en segundos.
    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    // Tiempo en segundos durante el que una confirmación de contraseña sigue siendo válida.
    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
