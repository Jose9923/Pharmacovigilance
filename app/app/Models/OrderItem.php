<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Vincula un medicamento con la orden en la que se compró.
 */
class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'medication_id',
    ];

    /**
     * Identifica la orden a la que pertenece esta línea.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Order, $this>
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Identifica el medicamento y permite consultar el lote comprado.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Medication, $this>
     */
    public function medication()
    {
        return $this->belongsTo(Medication::class);
    }
}
