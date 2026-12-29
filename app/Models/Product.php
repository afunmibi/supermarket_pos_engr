<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'branch_id', 'category_id', 'brand_id', 'supplier_id',
        'created_by', 'name', 'sku', 'barcode', 'model', 'compatibility',
        'description', 'cost_price', 'carton_cost_price', 'selling_price', 'wholesale_price',
        'three_piece_price', 'six_piece_price', 'carton_price', 'pieces_per_carton',
        'minimum_selling_price', 'current_stock', 'minimum_stock', 'unit',
        'image', 'status', 'has_variations', 'track_serial_numbers',
        'track_expiry', 'stock_status',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'carton_cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'three_piece_price' => 'decimal:2',
        'six_piece_price' => 'decimal:2',
        'carton_price' => 'decimal:2',
        'pieces_per_carton' => 'integer',
        'minimum_selling_price' => 'decimal:2',
        'has_variations' => 'boolean',
        'track_serial_numbers' => 'boolean',
        'track_expiry' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function variations()
    {
        return $this->hasMany(ProductVariation::class);
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function serialNumbers()
    {
        return $this->hasMany(ProductSerialNumber::class);
    }

    public function getStockStatusAttributeValue()
    {
        if ($this->current_stock <= 0) {
            return 'out_of_stock';
        }

        if ($this->minimum_stock > 0 && $this->current_stock <= $this->minimum_stock) {
            return 'low_stock';
        }

        return 'in_stock';
    }

    public function stockValue(): float
    {
        return (float) $this->current_stock * (float) $this->cost_price;
    }

    /**
     * Legacy products can be sold at the wholesale price when available;
     * otherwise they fall back to the retail price so nothing is ever free.
     * Carton-priced products use the explicit per-unit prices instead.
     */
    public function unitPriceFor(bool $wholesale): float
    {
        if ($wholesale && $this->hasWholesalePrice()) {
            return (float) $this->wholesale_price;
        }

        return (float) $this->selling_price;
    }

    public function hasWholesalePrice(): bool
    {
        return $this->wholesale_price !== null && (float) $this->wholesale_price > 0;
    }

    /**
     * The price a branch type is not allowed to sell below.
     */
    public function priceFloorFor(bool $wholesale): float
    {
        return $this->unitPriceFor($wholesale);
    }

    /**
     * A carton product carries its own explicit prices for a full carton
     * and/or pack sizes (3-piece, 6-piece) alongside its per-piece price.
     * Any branch product with a carton size and at least one pack/carton
     * price set can be sold in those priced units.
     */
    public function hasCartonPricing(): bool
    {
        return $this->pieces_per_carton !== null
            && (int) $this->pieces_per_carton >= 1
            && (
                ($this->carton_price !== null && (float) $this->carton_price > 0)
                || ($this->three_piece_price !== null && (float) $this->three_piece_price > 0)
                || ($this->six_piece_price !== null && (float) $this->six_piece_price > 0)
            );
    }

    /**
     * The cost of a full carton. Older carton products saved before the
     * carton-cost field existed fall back to the per-piece cost multiplied by
     * the carton size, so their reports stay correct.
     */
    public function costPriceForCarton(): float
    {
        if ($this->carton_cost_price !== null) {
            return (float) $this->carton_cost_price;
        }

        return (float) $this->cost_price * max(1, (int) ($this->pieces_per_carton ?? 1));
    }

    /**
     * The cost of one piece, derived from the carton cost.
     */
    public function costPricePerPiece(): float
    {
        $pieces = max(1, (int) ($this->pieces_per_carton ?? 1));

        return round($this->costPriceForCarton() / $pieces, 2);
    }

    /**
     * The cost of a three-piece pack, derived from the carton cost.
     */
    public function costPriceForThreePieces(): float
    {
        return round($this->costPricePerPiece() * 3, 2);
    }

    /**
     * The cost of a six-piece pack, derived from the carton cost.
     */
    public function costPriceForSixPieces(): float
    {
        return round($this->costPricePerPiece() * 6, 2);
    }

    /**
     * The cost of one selling unit: piece, 3-piece pack, 6-piece pack or carton.
     */
    public function unitCostForSellUnit(string $sellUnit): float
    {
        if ($this->hasCartonPricing()) {
            return match ($sellUnit) {
                'three_piece' => $this->costPriceForThreePieces(),
                'six_piece' => $this->costPriceForSixPieces(),
                'carton' => $this->costPriceForCarton(),
                default => $this->costPricePerPiece(),
            };
        }

        return (float) $this->cost_price;
    }

    /**
     * The price of one selling unit: piece, three-piece pack or carton.
     */
    public function unitPriceForSellUnit(string $sellUnit, bool $wholesale = false): float
    {
        if ($this->hasCartonPricing()) {
            return match ($sellUnit) {
                'three_piece' => (float) $this->three_piece_price,
                'six_piece' => (float) $this->six_piece_price,
                'carton' => (float) $this->carton_price,
                default => (float) $this->selling_price,
            };
        }

        if ($sellUnit !== 'piece') {
            throw new \InvalidArgumentException(
                'This product is not sold by the '.self::sellUnitLabel($sellUnit).'.'
            );
        }

        return $this->unitPriceFor($wholesale);
    }

    /**
     * How many stock pieces one selling unit contains.
     */
    public function piecesPerSellUnit(string $sellUnit): int
    {
        return match ($sellUnit) {
            'three_piece' => 3,
            'six_piece' => 6,
            'carton' => (int) ($this->pieces_per_carton ?? 1),
            default => 1,
        };
    }

    public static function sellUnitLabel(string $sellUnit): string
    {
        return match ($sellUnit) {
            'three_piece' => '3 pieces',
            'six_piece' => '6 pieces',
            'carton' => 'carton',
            default => 'piece',
        };
    }
}
