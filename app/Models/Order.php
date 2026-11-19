<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'invoice_code',
        'user_id',
        'pickup_date',
        'notes',
        'total_price',
        'payment_proof',
        'status'
    ];

    public function items() {
        return $this->hasmMany(OrderItems::class);
    }
}
