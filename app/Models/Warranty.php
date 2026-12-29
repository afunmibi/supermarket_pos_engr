<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warranty extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id', 'branch_id', 'product_id', 'customer_id', 'sale_id',
        'sale_item_id', 'product_serial_number_id', 'serial_number',
        'warranty_start_date', 'warranty_expiry_date', 'warranty_months',
        'status', 'notes',
    ];

    protected $casts = [
        'warranty_start_date' => 'date',
        'warranty_expiry_date' => 'date',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function serialNumber()
    {
        return $this->belongsTo(ProductSerialNumber::class, 'product_serial_number_id');
    }

    public function isActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        return $this->warranty_expiry_date && $this->warranty_expiry_date->isFuture();
    }
}
