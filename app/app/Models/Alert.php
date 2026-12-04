<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra la notificación de un medicamento de una orden por un canal determinado.
 */
class Alert extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'customer_id',
        'order_id',
        'medication_id',
        'channel',
        'sent_at',
    ];

    protected $attributes = [
        'channel' => 'email',
    ];

    /**
     * Convierte la fecha de envío en un valor de fecha y hora.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Relaciona la alerta con el usuario que solicitó el envío.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this>
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Identifica al cliente destinatario de la alerta.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Customer, $this>
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Relaciona el aviso con la compra que lo originó.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Order, $this>
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Identifica el medicamento notificado en esta compra.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Medication, $this>
     */
    public function medication()
    {
        return $this->belongsTo(Medication::class);
    }
}
