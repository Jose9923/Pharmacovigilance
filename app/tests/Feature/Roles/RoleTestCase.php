<?php

namespace Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\JWT;
use Tests\TestCase;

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

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'cache.default' => 'array',
            'mail.default' => 'array',
        ]);
    }

    protected function staff(string $role): User
    {
        return User::create([
            'username' => $role,
            'password' => self::PASSWORD,
            'role' => $role,
        ]);
    }

    protected function login(User $user): TestResponse
    {
        $response = $this->postJson('/api/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
        ]);

        return $response->assertOk();
    }

    protected function tokenFor(User $user): string
    {
        return $this->login($user)->json('data.access_token');
    }

    protected function useToken(string $token): void
    {
        Auth::forgetGuards();
        $this->app->make(JWT::class)->unsetToken();
        $this->withToken($token);
    }
}
