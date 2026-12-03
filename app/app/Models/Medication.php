<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Medication extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'lot_number',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function orders()
    {
        return $this->belongsToMany(
            Order::class,
            'order_items'
        )->withTimestamps();
    }

    public function alerts()
    {
        return $this->hasMany(Alert::class);
    }
}