<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository
{
    public function all(): Collection
    {
        return User::query()->orderBy('id')->get();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(User::query()->orderBy('id'), $page, $perPage);
    }

    public function findOrFail(int $id): User
    {
        return User::with('customer:id,name')->findOrFail($id);
    }

    public function lockForUpdate(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    public function save(User $user): User
    {
        $user->save();

        return $user;
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
