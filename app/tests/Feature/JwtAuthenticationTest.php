<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\JWT;
use Tests\TestCase;

class JwtAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const CREDENTIALS = ['username' => 'operador-prueba', 'password' => 'clave-de-prueba-segura'];

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'jwt.ttl' => 1,
            'jwt.refresh_ttl' => 5,
            'jwt.leeway' => 0,
        ]);
    }

    public function test_login_issues_a_bearer_token_that_grants_access_to_the_api(): void
    {
        $user = User::query()->create(self::CREDENTIALS);

        $response = $this->postJson('/api/login', self::CREDENTIALS)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 60)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $token = $response->json('data.access_token');
        $this->assertIsString($token);
        $this->assertCount(3, explode('.', $token));
        $this->resetRequestAuthentication();
        $this->withToken($token)->getJson('/api/customers')->assertOk()->assertJsonPath('success', true);
    }

    public function test_login_rejects_incorrect_credentials(): void
    {
        User::query()->create(self::CREDENTIALS);

        $response = $this->postJson('/api/login', [
            'username' => self::CREDENTIALS['username'],
            'password' => 'incorrecta',
        ]);

        $this->assertUnauthenticatedResponse($response);
        $response->assertJsonMissingPath('data.access_token');
    }

    public function test_the_api_rejects_a_missing_or_malformed_bearer_token(): void
    {
        $this->assertUnauthenticatedResponse($this->getJson('/api/customers'));
        $this->assertUnauthenticatedResponse($this->postJson('/api/refresh'));
        $this->assertUnauthenticatedResponse($this->withToken('invalido')->getJson('/api/customers'));
        $this->assertUnauthenticatedResponse($this->refreshToken('invalido'));
    }

    public function test_the_api_rejects_an_expired_token(): void
    {
        User::query()->create(self::CREDENTIALS);
        $this->travel(-2)->minutes();
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');
        $this->travelBack();

        $this->resetRequestAuthentication();
        $this->assertUnauthenticatedResponse($this->withToken($token)->getJson('/api/customers'));
    }

    public function test_the_api_rejects_a_token_with_a_damaged_signature(): void
    {
        User::query()->create(self::CREDENTIALS);
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');
        [$header, $payload, $signature] = explode('.', $token);
        $signature[0] = $signature[0] === 'A' ? 'B' : 'A';
        $this->resetRequestAuthentication();

        $this->assertUnauthenticatedResponse(
            $this->withToken("$header.$payload.$signature")->getJson('/api/customers')
        );
        $this->assertUnauthenticatedResponse($this->refreshToken("$header.$payload.$signature"));
    }

    public function test_a_deleted_user_cannot_access_the_api_with_a_previously_issued_token(): void
    {
        $user = User::query()->create(self::CREDENTIALS);
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');
        $user->delete();

        $this->resetRequestAuthentication();
        $this->assertUnauthenticatedResponse($this->withToken($token)->getJson('/api/customers'));
        $this->assertUnauthenticatedResponse($this->refreshToken($token));
    }

    public function test_a_valid_token_in_the_query_string_does_not_grant_access(): void
    {
        User::query()->create(self::CREDENTIALS);
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');
        $this->resetRequestAuthentication();

        $this->assertUnauthenticatedResponse($this->getJson('/api/customers?'.http_build_query(['token' => $token])));
        $this->assertUnauthenticatedResponse($this->postJson('/api/refresh?'.http_build_query(['token' => $token])));
    }

    public function test_a_web_session_cookie_does_not_grant_access_to_the_api(): void
    {
        $user = User::query()->create(self::CREDENTIALS);
        Auth::guard('web')->login($user);
        $session = $this->app['session.store'];
        $session->save();
        Auth::forgetGuards();

        $response = $this->withCookie(config('session.cookie'), $session->getId())
            ->withCredentials()->getJson('/api/customers');

        $this->assertUnauthenticatedResponse($response);
    }

    public function test_refresh_rotates_a_current_token_and_revokes_the_original(): void
    {
        $user = User::query()->create(self::CREDENTIALS);
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');

        $replacement = $this->refreshToken($token)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 60)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonMissingPath('data.user.password')
            ->json('data.access_token');

        $this->assertIsString($replacement);
        $this->assertNotSame($token, $replacement);
        $this->resetRequestAuthentication();
        $this->withToken($replacement)->getJson('/api/customers')->assertOk();
        $this->resetRequestAuthentication();
        $this->assertUnauthenticatedResponse($this->withToken($token)->getJson('/api/customers'));
        $this->assertUnauthenticatedResponse($this->refreshToken($token));
    }

    public function test_an_expired_token_can_be_refreshed_only_within_the_original_window(): void
    {
        User::query()->create(self::CREDENTIALS);
        $this->freezeSecond();
        $token = $this->postJson('/api/login', self::CREDENTIALS)->assertOk()->json('data.access_token');

        $this->travel(4)->minutes();
        $this->resetRequestAuthentication();
        $this->assertUnauthenticatedResponse($this->withToken($token)->getJson('/api/customers'));
        $replacement = $this->refreshToken($token)->assertOk()->json('data.access_token');
        $this->resetRequestAuthentication();
        $this->withToken($replacement)->getJson('/api/customers')->assertOk();

        $this->travel(2)->minutes();
        $this->assertUnauthenticatedResponse($this->refreshToken($replacement));
        $this->travelBack();
    }

    private function refreshToken(string $token): TestResponse
    {
        $this->resetRequestAuthentication();

        return $this->withToken($token)->postJson('/api/refresh');
    }

    private function assertUnauthenticatedResponse(TestResponse $response): void
    {
        $response->assertUnauthorized()->assertJsonPath('success', false)->assertJsonPath('code', 401);
    }

    private function resetRequestAuthentication(): void
    {
        // PHPUnit conserva el contenedor entre las peticiones de un mismo caso.
        Auth::forgetGuards();
        $this->app->make(JWT::class)->unsetToken();
    }
}
