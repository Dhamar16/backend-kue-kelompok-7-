<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    protected $fillable = [
        'invoice_code',
        'user_id',
        'pickup_date',
        'fulfillment_method',
        'delivery_address',
        'notes',
        'total_price',
        'payment_proof',
        'cancelled_by',
        'cancel_reason',
        'payment_method',
        'payment_scheme',
        'payment_status',
        'dp_amount',
        'reamaining_amount',
        'settlement_method',
        'settlement_proof',
        'status',
    ];

    protected function casts() : array
    {
        return [
            'pickup_date' => 'date',
            'total_price' => 'integer',
        ];
    }

    public function items() {
        return $this->hasMany(OrderItem::class);
    }

    public function user() {
        return $this->belongsTo(User::class);
    }

    public function review() {
        return $this->hasOne(Review::class);
    }
}
