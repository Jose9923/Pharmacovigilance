<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPOpenSourceSaver\JWTAuth\JWT;
use Tests\TestCase;

/**
 * Comprueba la emisión, validación y renovación de los tokens de la API.
 */
class JwtAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const CREDENTIALS = ['username' => 'operador-prueba', 'password' => 'clave-de-prueba-segura'];

    /**
     * Configura la base en memoria y plazos cortos de acceso y renovación para las pruebas con JWT.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32)),
            'jwt.algo' => 'HS256',
            'jwt.ttl' => 1,
            'jwt.refresh_ttl' => 5,
            'jwt.leeway' => 0,
        ]);
    }

    /**
     * Comprueba que el token obtenido con credenciales válidas permite acceder a la API.
     */
    public function test_login_issues_a_working_bearer_token(): void
    {
        $user = User::query()->create(self::CREDENTIALS);

        $response = $this->postJson('/api/login', self::CREDENTIALS);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.token_type', 'Bearer');
        $response->assertJsonPath('data.expires_in', 60);
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonMissingPath('data.user.password');
        $response->assertJsonMissingPath('data.user.remember_token');
        $token = $response->json('data.access_token');
        $this->assertIsString($token);
        $this->assertCount(3, explode('.', $token));

        $this->resetRequestAuthentication();
        $orders = $this->withToken($token)->getJson('/api/orders');
        $orders->assertOk();
        $orders->assertJsonPath('success', true);
    }

    /**
     * Comprueba que las credenciales incorrectas reciben el error de autenticación.
     */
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

    /**
     * Exige un token en la cabecera de autenticación para acceder a las rutas protegidas.
     */
    public function test_a_bearer_token_is_required(): void
    {
        $customers = $this->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->postJson('/api/refresh');
        $this->assertUnauthenticatedResponse($refresh);
    }

    /**
     * Comprueba que la API rechaza tokens mal formados.
     */
    public function test_malformed_tokens_are_rejected(): void
    {
        $customers = $this->withToken('invalido')->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->refreshToken('invalido');
        $this->assertUnauthenticatedResponse($refresh);
    }

    /**
     * Comprueba que un token de acceso caducado recibe una respuesta de autenticación fallida.
     */
    public function test_expired_tokens_are_rejected(): void
    {
        User::query()->create(self::CREDENTIALS);
        $this->travel(-2)->minutes();
        $token = $this->loginToken();
        $this->travelBack();

        $this->resetRequestAuthentication();
        $customers = $this->withToken($token)->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);
    }

    /**
     * Comprueba que la API rechaza un token con una firma inválida.
     */
    public function test_tokens_with_invalid_signatures_are_rejected(): void
    {
        User::query()->create(self::CREDENTIALS);
        $token = $this->loginToken();
        [$header, $payload, $signature] = explode('.', $token);
        $signature[0] = $signature[0] === 'A' ? 'B' : 'A';
        $invalidToken = "$header.$payload.$signature";

        $this->resetRequestAuthentication();
        $customers = $this->withToken($invalidToken)->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->refreshToken($invalidToken);
        $this->assertUnauthenticatedResponse($refresh);
    }

    /**
     * Verifica que al eliminar la cuenta se pierde tanto el acceso como la opción de renovar el token.
     */
    public function test_deleted_users_cannot_use_or_refresh_their_tokens(): void
    {
        $user = User::query()->create(self::CREDENTIALS);
        $token = $this->loginToken();
        $user->delete();

        $this->resetRequestAuthentication();
        $customers = $this->withToken($token)->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->refreshToken($token);
        $this->assertUnauthenticatedResponse($refresh);
    }

    /**
     * Verifica que enviar el token como parámetro de la URL no autentica la petición.
     */
    public function test_query_string_tokens_are_rejected(): void
    {
        User::query()->create(self::CREDENTIALS);
        $token = $this->loginToken();
        $query = http_build_query(['token' => $token]);

        $this->resetRequestAuthentication();
        $customers = $this->getJson('/api/customers?' . $query);
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->postJson('/api/refresh?' . $query);
        $this->assertUnauthenticatedResponse($refresh);
    }

    /**
     * Comprueba que una sesión web por sí sola no autentica las peticiones a la API.
     */
    public function test_web_session_cookies_do_not_grant_api_access(): void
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

    /**
     * Comprueba que la renovación emite otro token e invalida el anterior.
     */
    public function test_refresh_rotates_and_revokes_the_original_token(): void
    {
        $user = User::query()->create(self::CREDENTIALS);
        $token = $this->loginToken();

        $refresh = $this->refreshToken($token);

        $refresh->assertOk();
        $refresh->assertJsonPath('success', true);
        $refresh->assertJsonPath('data.token_type', 'Bearer');
        $refresh->assertJsonPath('data.expires_in', 60);
        $refresh->assertJsonPath('data.user.id', $user->id);
        $refresh->assertJsonMissingPath('data.user.password');
        $replacement = $refresh->json('data.access_token');
        $this->assertIsString($replacement);
        $this->assertNotSame($token, $replacement);

        $this->resetRequestAuthentication();
        $this->withToken($replacement)->getJson('/api/orders')->assertOk();

        $this->resetRequestAuthentication();
        $customers = $this->withToken($token)->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $revokedRefresh = $this->refreshToken($token);
        $this->assertUnauthenticatedResponse($revokedRefresh);
    }

    /**
     * Comprueba que renovar el token mantiene el límite temporal de renovación de la sesión original.
     */
    public function test_refresh_preserves_the_original_expiry_window(): void
    {
        User::query()->create(self::CREDENTIALS);
        $this->freezeSecond();
        $token = $this->loginToken();

        $this->travel(4)->minutes();
        $this->resetRequestAuthentication();
        $customers = $this->withToken($token)->getJson('/api/customers');
        $this->assertUnauthenticatedResponse($customers);

        $refresh = $this->refreshToken($token);
        $refresh->assertOk();
        $replacement = $refresh->json('data.access_token');

        $this->resetRequestAuthentication();
        $this->withToken($replacement)->getJson('/api/orders')->assertOk();

        $this->travel(2)->minutes();
        $expiredRefresh = $this->refreshToken($replacement);
        $this->assertUnauthenticatedResponse($expiredRefresh);
        $this->travelBack();
    }

    /**
     * Obtiene un token de acceso mediante las credenciales de prueba.
     *
     * @return string Token de acceso de la cuenta de prueba.
     */
    private function loginToken(): string
    {
        $response = $this->postJson('/api/login', self::CREDENTIALS);
        $response->assertOk();

        return $response->json('data.access_token');
    }

    /**
     * Solicita la renovación del token en una petición con el estado de autenticación reiniciado.
     *
     * @param string $token Token de acceso de la cuenta de prueba.
     *
     * @return TestResponse Respuesta del punto de renovación de la API.
     */
    private function refreshToken(string $token): TestResponse
    {
        $this->resetRequestAuthentication();

        return $this->withToken($token)->postJson('/api/refresh');
    }

    /**
     * Comprueba el código HTTP y el cuerpo que identifican una petición sin autenticación.
     *
     * @param TestResponse $response Respuesta de la API que se examina.
     *
     * @return void
     */
    private function assertUnauthenticatedResponse(TestResponse $response): void
    {
        $response->assertUnauthorized();
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('code', 401);
    }

    /**
     * Limpia la autenticación de la petición anterior antes de volver a probar el token.
     */
    private function resetRequestAuthentication(): void
    {
        // PHPUnit conserva el contenedor entre las peticiones de un mismo caso.
        Auth::forgetGuards();
        $this->app->make(JWT::class)->unsetToken();
    }
}
