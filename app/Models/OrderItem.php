<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'quantity',
        'subtotal'
    ];

    // relasi untuk pesanan yang dimiki oleh satu pesanan saja
    public function order() {
        return $this->belongsTo(Order::class);
    }

    // relasi untuk item pesanan yang terhubung dengan satu produk saja
    public function product() {
        return $this->belongsTo(Product::class);
    }
}
