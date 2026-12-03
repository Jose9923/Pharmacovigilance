<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use PHPOpenSourceSaver\JWTAuth\Contracts\Providers\JWT as JwtProvider;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;
use PHPOpenSourceSaver\JWTAuth\JWTGuard;
use SensitiveParameter;

class UserService
{
    public function __construct(private UserRepository $users) {}

    public function all(): Collection
    {
        return $this->users->all();
    }

    public function findOrFail(int $id): User
    {
        return $this->users->findOrFail($id);
    }

    public function create(array $data): User
    {
        return $this->users->create($data);
    }

    public function update(int $id, array $data): User
    {
        return $this->users->update($id, $data);
    }

    public function delete(int $id): void
    {
        $this->users->delete($id);
    }

    public function login(#[SensitiveParameter] array $credentials): array
    {
        $guard = Auth::guard('api');
        $token = $guard->attempt($credentials);

        if (! $token) {
            throw new AuthenticationException('Credenciales no válidas', ['api']);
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
        return [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $guard->getTTL() * 60,
            'user' => $guard->userOrFail(),
        ];
    }
}
