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

class UserService
{
    public function __construct(private UserRepository $users) {}

    public function all(): Collection
    {
        return $this->users->all();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->users->paginate($page, $perPage);
    }

    public function findOrFail(int $id): User
    {
        return $this->users->findOrFail($id);
    }

    public function create(array $data, User $actor): User
    {
        $user = new User($data);
        $this->ensureCanManage($actor, $user);
        $this->validateCustomerLink($user);

        return $this->users->save($user);
    }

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

    private function ensureCanManage(User $actor, User $user): void
    {
        if ($actor->role !== 'administrador' && $user->role === 'administrador') {
            throw new AuthorizationException('Only administrators can assign this role or change an administrator account.');
        }
    }

    private function validateCustomerLink(User $user): void
    {
        if ($user->role !== 'cliente') {
            $user->customer_id = null;
        } elseif ($user->customer_id === null) {
            throw ValidationException::withMessages(['customer_id' => 'Select the customer whose orders this account can access.']);
        }
    }

    public function login(#[SensitiveParameter] array $credentials): array
    {
        $guard = Auth::guard('api');
        $token = $guard->attempt($credentials);

        if (! $token) {
            throw new AuthenticationException('Invalid credentials', ['api']);
        }

        return $this->tokenResponse($guard, $token);
    }

    public function refresh(#[SensitiveParameter] ?string $token): array
    {
        if (! $token) {
            throw new TokenInvalidException;
        }

        $claims = app(JwtProvider::class)->decode($token);
        if (empty($claims['jti'])) {
            throw new TokenInvalidException;
        }

        // Una sola petición puede renovar el mismo token a la vez.
        $lock = Cache::lock('jwt-refresh:'.$claims['jti'], 10);
        if (! $lock->get()) {
            throw new TokenInvalidException;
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
