<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Guarda los datos de contacto del comprador para los avisos por correo y SMS.
 */
class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
    ];

    /**
     * Relaciona al comprador con sus órdenes.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Order, $this>
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Relaciona al comprador con los avisos registrados a su nombre.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Alert, $this>
     */
    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}
