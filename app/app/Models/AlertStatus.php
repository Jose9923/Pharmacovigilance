<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catálogo de los cuatro estados de notificación de una orden según el avance del correo y del SMS.
 */
class AlertStatus extends Model
{
    public const PENDING = 1;

    public const SENT = 2;

    public const EMAIL_PENDING = 3;

    public const SMS_PENDING = 4;

    public $timestamps = false;

    /**
     * Agrupa las órdenes que tienen asignado este estado.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
