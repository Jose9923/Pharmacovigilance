<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Identifica un medicamento del catálogo por su nombre y lote.
 */
class Medication extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'lot_number',
    ];

    /**
     * Localiza las líneas de compra que incluyen este medicamento.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<OrderItem, $this>
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Relaciona el medicamento con las órdenes a través de sus líneas de compra.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Order, $this>
     */
    public function orders()
    {
        return $this->belongsToMany(
            Order::class,
            'order_items'
        )->withTimestamps();
    }

    /**
     * Reúne los avisos registrados para este medicamento.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Alert, $this>
     */
    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}
