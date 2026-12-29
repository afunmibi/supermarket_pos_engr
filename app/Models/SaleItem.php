<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id', 'product_id', 'product_variation_id', 'product_name', 'sku',
        'quantity', 'sell_unit', 'pieces_per_unit', 'stock_quantity',
        'cost_price', 'unit_cost_price', 'selling_price', 'discount', 'subtotal',
        'total', 'profit',
    ];

    protected $casts = [
        'pieces_per_unit' => 'integer',
        'stock_quantity' => 'integer',
        'cost_price' => 'decimal:2',
        'unit_cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'discount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'profit' => 'decimal:2',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variation()
    {
        return $this->belongsTo(ProductVariation::class, 'product_variation_id');
    }

    public function returns()
    {
        return $this->hasMany(SalesReturnItem::class, 'sale_item_id');
    }

    public function getReturnedQuantity(): int
    {
        return $this->returns()->sum('quantity');
    }

    public function getRemainingQuantity(): int
    {
        return $this->quantity - $this->getReturnedQuantity();
    }
}
