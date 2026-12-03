<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'username',
        'password',
        'role',
    ];

    protected $attributes = [
        'role_id' => 1,
    ];

    protected $with = ['assignedRole'];

    protected $appends = ['role'];

    protected $hidden = [
        'password',
        'remember_token',
        'assignedRole',
        'role_id',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function getJWTIdentifier(): int
    {
        return $this->id;
    }

    public function getJWTCustomClaims(): array
    {
        return [];
    }

    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function getRoleAttribute(): string
    {
        return $this->assignedRole->name;
    }

    public function setRoleAttribute(string $name): void
    {
        $this->assignedRole()->associate(Role::where('name', $name)->firstOrFail());
    }

    public function permissions(): array
    {
        return $this->assignedRole->permissions()->orderBy('permissions.name')->pluck('permissions.name')->all();
    }

    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}
