<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransferItem extends Model
{
    use HasFactory;

    protected $table = 'stock_transfer_items';

    public $timestamps = true;

    protected $fillable = [
        'stock_transfer_id',
        'product_id',
        'branch_id',
        'product_name',
        'product_description',
        'sku',
        'quantity',
        'pieces_per_carton',
        'total_pieces',
        'unit',
        'cost_price',
        'carton_cost_price',
        'selling_price',
        'three_piece_price',
        'six_piece_price',
        'carton_price',
        'total_value',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'carton_cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'three_piece_price' => 'decimal:2',
            'six_piece_price' => 'decimal:2',
            'carton_price' => 'decimal:2',
            'total_value' => 'decimal:2',
            'pieces_per_carton' => 'integer',
            'total_pieces' => 'integer',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
