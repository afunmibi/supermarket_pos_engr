<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductSerialNumber extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'product_variation_id', 'purchase_id', 'sale_id',
        'serial_number', 'batch_number', 'expiry_date', 'status',
    ];

    protected $casts = [
        'expiry_date' => 'date',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variations()
    {
        return $this->belongsTo(ProductVariation::class, 'product_variation_id');
    }

    public function warranty()
    {
        return $this->hasOne(Warranty::class, 'product_serial_number_id');
    }
}
