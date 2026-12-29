<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockTransferItem> */
class StockTransferItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $product = Product::factory()->create();

        return [
            'stock_transfer_id' => StockTransfer::factory(),
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'selling_price' => $product->selling_price,
            'total_value' => $product->selling_price,
        ];
    }

    /**
     * Set the associated stock transfer.
     */
    public function forTransfer(StockTransfer $transfer): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_transfer_id' => $transfer->id,
        ]);
    }

    /**
     * Set the product and derived fields.
     */
    public function forProduct(Product $product): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'selling_price' => $product->selling_price,
            'total_value' => $product->selling_price,
        ]);
    }

    /**
     * Set quantity and recalculate the total value.
     */
    public function withQuantity(int $quantity, ?float $sellingPrice = null): static
    {
        $price = $sellingPrice ?? $this->selling_price ?? 0;
        $total = $quantity * $price;

        return $this->state(fn (array $attributes) => [
            'quantity' => $quantity,
            'total_value' => $total,
        ]);
    }
}
