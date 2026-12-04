<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\JWT;
use Tests\TestCase;

/**
 * Prepara cuentas y tokens para probar la autorización con los roles del catálogo.
 */
abstract class RoleTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PASSWORD = 'clave-segura-de-prueba';

    protected const ADMIN_PERMISSIONS = [
        'operations.read',
        'operations.write',
        'operations.delete',
        'alerts.manage',
        'alerts.send',
        'users.manage',
    ];

    protected const OPERATOR_PERMISSIONS = ['operations.read', 'operations.write', 'alerts.send'];

    /**
     * Configura la base de datos, el correo y las claves JWT del entorno de prueba.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'cache.default' => 'array',
            'mail.default' => 'array',
        ]);
    }

    /**
     * Crea una cuenta de prueba con el rol solicitado y la contraseña compartida por estos casos.
     *
     * @param string $role Nombre del rol que recibirá la cuenta.
     *
     * @return User Cuenta creada con el rol solicitado.
     */
    protected function staff(string $role): User
    {
        return User::create([
            'username' => $role,
            'password' => self::PASSWORD,
            'role' => $role,
        ]);
    }

    /**
     * Autentica la cuenta por la API y comprueba que el inicio de sesión tenga éxito.
     *
     * @param User $user Cuenta que inicia sesión con la contraseña de prueba.
     *
     * @return TestResponse Respuesta de inicio de sesión con el token emitido.
     */
    protected function login(User $user): TestResponse
    {
        $response = $this->postJson('/api/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
        ]);

        return $response->assertOk();
    }

    /**
     * Obtiene el token de acceso que devuelve el inicio de sesión de la cuenta.
     *
     * @param User $user Cuenta que inicia sesión con la contraseña de prueba.
     *
     * @return string Token de acceso emitido por la API.
     */
    protected function tokenFor(User $user): string
    {
        return $this->login($user)->json('data.access_token');
    }

    /**
     * Reinicia la autenticación y usa el token en las siguientes peticiones del caso.
     *
     * @param string $token Token de acceso de la cuenta de prueba.
     *
     * @return void
     */
    protected function useToken(string $token): void
    {
        Auth::forgetGuards();
        $this->app->make(JWT::class)->unsetToken();
        $this->withToken($token);
    }
}
