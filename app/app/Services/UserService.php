<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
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

    public function login(#[SensitiveParameter] array $credentials): User
    {
        $guard = Auth::guard('web');
        $username = $credentials['username'] ?? null;
        $password = $credentials['password'] ?? null;

        if (! is_string($username) || ! is_string($password) || ! $guard->attempt([
            'username' => $username,
            'password' => $password,
        ])) {
            throw new AuthenticationException('Credenciales no válidas', ['web']);
        }

        return $guard->user();
    }
}
