<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Representa la cuenta que inicia sesión y obtiene permisos mediante su rol.
 */
class User extends Authenticatable implements JWTSubject
{
    use HasFactory;
    use Notifiable;

    protected $fillable = [
        'username',
        'password',
        'role',
        'customer_id',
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

    /**
     * Aplica un hash a la contraseña cuando se asigna al modelo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    /**
     * Usa el identificador de la cuenta como sujeto del token JWT.
     *
     * @return int
     */
    public function getJWTIdentifier(): int
    {
        return $this->id;
    }

    /**
     * Devuelve los atributos adicionales que se incorporan al token. La lista está vacía.
     *
     * @return array<string, mixed>
     */
    public function getJWTCustomClaims(): array
    {
        return [];
    }

    /**
     * Obtiene el perfil vinculado a la cuenta mediante role_id.
     *
     * @return BelongsTo<Role, $this>
     */
    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Relaciona una cuenta de cliente con el comprador de sus órdenes.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Expone el nombre del rol al leer el atributo role.
     *
     * @return string
     */
    public function getRoleAttribute(): string
    {
        return $this->assignedRole->name;
    }

    /**
     * Asocia la cuenta al rol que coincide con el nombre recibido.
     *
     * @param string $name Nombre de un rol existente.
     *
     * @return void
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el rol no existe.
     */
    public function setRoleAttribute(string $name): void
    {
        $this->assignedRole()->associate(Role::where('name', $name)->firstOrFail());
    }

    /**
     * Lista los permisos del rol. El permiso de órdenes propias es exclusivo de las cuentas de cliente.
     *
     * @return list<string> Nombres de permisos en orden alfabético.
     */
    public function permissions(): array
    {
        $permissions = $this->assignedRole->permissions();
        if ($this->role === 'cliente') {
            $permissions->where('permissions.name', 'orders.own.read');
        } else {
            $permissions->where('permissions.name', '!=', 'orders.own.read');
        }

        return $permissions->orderBy('permissions.name')->pluck('permissions.name')->all();
    }

    /**
     * Consulta los avisos solicitados por esta cuenta.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Alert, $this>
     */
    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}
