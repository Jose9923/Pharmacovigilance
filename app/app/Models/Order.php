<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Representa la compra de un cliente y reúne sus medicamentos y su historial de avisos.
 */
class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'purchase_date',
    ];

    protected $hidden = ['alert_status_id'];

    /**
     * Convierte la fecha de compra en un valor de fecha y hora.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_date' => 'datetime',
        ];
    }

    /**
     * Identifica al comprador que figura en la orden.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Consulta el estado de notificación guardado para esta orden.
     *
     * @return BelongsTo<AlertStatus, $this>
     */
    public function alertStatus(): BelongsTo
    {
        return $this->belongsTo(AlertStatus::class);
    }

    /**
     * Relaciona la orden con sus líneas de compra.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<OrderItem, $this>
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Devuelve los medicamentos en el orden de sus líneas de compra e incluye el ID de cada línea.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Medication, $this>
     */
    public function medications()
    {
        return $this->belongsToMany(Medication::class, 'order_items')
            ->withPivot('id')
            ->withTimestamps()
            ->orderBy('order_items.id');
    }

    /**
     * Reúne los avisos registrados para los medicamentos de la orden.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Alert, $this>
     */
    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}
