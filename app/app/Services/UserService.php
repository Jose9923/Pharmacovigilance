<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Contracts\Providers\JWT as JwtProvider;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;
use SensitiveParameter;
use Throwable;

/**
 * Gestiona cuentas, vínculos con clientes y autenticación de la API mediante JWT.
 */
class UserService
{
    /**
     * Define el repositorio utilizado para leer y guardar cuentas.
     *
     * @param UserRepository $users Repositorio de cuentas de usuario.
     */
    public function __construct(private UserRepository $users)
    {
    }

    /**
     * Lista las cuentas de usuario en orden de registro.
     *
     * @return Collection<int, User>
     */
    public function all(): Collection
    {
        return $this->users->all();
    }

    /**
     * Consulta una página del listado de cuentas.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->users->paginate($page, $perPage);
    }

    /**
     * Obtiene la cuenta y, si corresponde, el cliente asociado.
     *
     * @param int $id Identificador de la cuenta.
     *
     * @return User
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): User
    {
        return $this->users->findOrFail($id);
    }

    /**
     * Crea una cuenta después de verificar el rol que el actor puede asignar y su vínculo con un cliente.
     *
     * @param array<string, mixed> $data Credenciales, rol y cliente asociado cuando corresponda.
     * @param User $actor Usuario autenticado que solicita gestionar la cuenta.
     *
     * @return User
     *
     * @throws AuthorizationException Si el actor no puede asignar el rol.
     * @throws ValidationException Si la cuenta de cliente carece de cliente asociado.
     */
    public function create(array $data, User $actor): User
    {
        $user = new User($data);
        $this->ensureCanManage($actor, $user);
        $this->validateCustomerLink($user);

        return $this->users->save($user);
    }

    /**
     * Comprueba el rol anterior y el nuevo antes de guardar los cambios de la cuenta.
     *
     * @param int $id Identificador de la cuenta.
     * @param array<string, mixed> $data Credenciales, rol y cliente asociado cuando corresponda.
     * @param User $actor Usuario autenticado que solicita gestionar la cuenta.
     *
     * @return User
     *
     * @throws AuthorizationException Si el actor no puede gestionar el rol actual o el solicitado.
     * @throws ValidationException Si el nuevo rol requiere un cliente y no se indicó ninguno.
     */
    public function update(int $id, array $data, User $actor): User
    {
        DB::beginTransaction();

        try {
            $user = $this->users->lockForUpdate($id);
            $this->ensureCanManage($actor, $user);
            $user->fill($data);
            $this->ensureCanManage($actor, $user);
            $this->validateCustomerLink($user);
            $this->users->save($user);
            DB::commit();

            return $user;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Comprueba que el actor pueda administrar la cuenta antes de eliminarla.
     *
     * @param int $id Identificador de la cuenta.
     * @param User $actor Usuario autenticado que solicita gestionar la cuenta.
     *
     * @return void
     *
     * @throws AuthorizationException Si el actor no puede gestionar esa cuenta.
     */
    public function delete(int $id, User $actor): void
    {
        DB::beginTransaction();

        try {
            $user = $this->users->lockForUpdate($id);
            $this->ensureCanManage($actor, $user);
            $this->users->delete($user);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Reserva la gestión de cuentas con rol administrador a otros administradores.
     *
     * @param User $actor Usuario autenticado que solicita gestionar la cuenta.
     * @param User $user Cuenta sobre la que se aplica la operación.
     *
     * @return void
     *
     * @throws AuthorizationException Si el actor no puede administrar una cuenta con ese rol.
     */
    private function ensureCanManage(User $actor, User $user): void
    {
        if ($actor->role !== 'administrador' && $user->role === 'administrador') {
            throw new AuthorizationException(
                'Only administrators can assign this role or change an administrator account.'
            );
        }
    }

    /**
     * Exige un cliente para las cuentas de cliente y limpia el vínculo en los demás roles.
     *
     * @param User $user Cuenta sobre la que se aplica la operación.
     *
     * @return void
     *
     * @throws ValidationException Si falta el cliente asociado a una cuenta de cliente.
     */
    private function validateCustomerLink(User $user): void
    {
        if ($user->role !== 'cliente') {
            $user->customer_id = null;
        } elseif ($user->customer_id === null) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select the customer whose orders this account can access.',
            ]);
        }
    }

    /**
     * Comprueba las credenciales y emite un token de acceso con los permisos de la cuenta.
     *
     * @param array{username: string, password: string} $credentials Credenciales de acceso.
     *
     * @return array{access_token: string, token_type: string, expires_in: int, user: User, permissions: list<string>}
     *
     * @throws AuthenticationException Si las credenciales no son válidas.
     */
    public function login(#[SensitiveParameter] array $credentials): array
    {
        $guard = Auth::guard('api');
        $token = $guard->attempt($credentials);

        if (! $token) {
            throw new AuthenticationException('Invalid credentials', ['api']);
        }

        return $this->tokenResponse($guard, $token);
    }

    /**
     * Renueva el JWT e impide renovaciones simultáneas del mismo identificador de token.
     *
     * @param string|null $token JWT presentado por el cliente.
     *
     * @return array{access_token: string, token_type: string, expires_in: int, user: User, permissions: list<string>}
     *
     * @throws TokenInvalidException Si falta el token, carece de identificador o ya se está renovando.
     */
    public function refresh(#[SensitiveParameter] ?string $token): array
    {
        if (! $token) {
            throw new TokenInvalidException();
        }

        $claims = app(JwtProvider::class)->decode($token);
        if (empty($claims['jti'])) {
            throw new TokenInvalidException();
        }

        // Una sola petición puede renovar el mismo token a la vez.
        $lock = Cache::lock('jwt-refresh:' . $claims['jti'], 10);
        if (! $lock->get()) {
            throw new TokenInvalidException();
        }

        try {
            $guard = Auth::guard('api');
            $newToken = $guard->setToken($token)->refresh();
            $guard->setToken($newToken);

            return $this->tokenResponse($guard, $newToken);
        } finally {
            $lock->release();
        }
    }

    /**
     * Prepara los datos de sesión del usuario y la vigencia del token en segundos.
     *
     * @param JWTGuard $guard Guardia de autenticación de la API.
     * @param string $token Token de acceso emitido para esta sesión.
     *
     * @return array{access_token: string, token_type: string, expires_in: int, user: User, permissions: list<string>}
     */
    private function tokenResponse(JWTGuard $guard, #[SensitiveParameter] string $token): array
    {
        $user = $guard->userOrFail();

        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $guard->getTTL() * 60,
            'user' => $user,
            'permissions' => $user->permissions(),
        ];
    }
}
