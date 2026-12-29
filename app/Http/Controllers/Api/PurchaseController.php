<?php

namespace App\Http\Controllers\Api;

use App\CatalogueDescriptions;
use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $currency = $user->business?->currency_symbol ?: '₦';

        $query = Purchase::with(['supplier:id,name,company', 'creator:id,name'])
            ->where('business_id', $user->business_id)
            ->where('branch_id', $user->branch_id);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('invoice_number', 'like', "%{$search}%");
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('date_from')) {
            $query->where('purchase_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('purchase_date', '<=', $request->date_to);
        }

        $purchases = $query->orderBy('created_at', 'desc')->get();

        $export = [
            'title' => 'Purchases',
            'sections' => [
                [
                    'heading' => 'Purchases',
                    'columns' => ['Date', 'Reference', 'Invoice', 'Supplier', 'Total', 'Paid', 'Balance', 'Payment', 'Status'],
                    'rows' => $purchases->map(fn ($p) => [
                        (string) $p->purchase_date,
                        $p->reference ?? '—',
                        $p->invoice_number ?? '—',
                        $p->supplier?->name ?? '—',
                        $currency.number_format((float) $p->total, 2),
                        $currency.number_format((float) $p->amount_paid, 2),
                        $currency.number_format((float) $p->balance, 2),
                        ucfirst(str_replace('_', ' ', (string) $p->payment_method)),
                        (string) $p->status,
                    ])->all(),
                    'totals' => [
                        'Total', '', '', '',
                        $currency.number_format((float) $purchases->sum('total'), 2),
                        $currency.number_format((float) $purchases->sum('amount_paid'), 2),
                        $currency.number_format((float) $purchases->sum('balance'), 2),
                        '', '',
                    ],
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Purchase::with([
                'supplier:id,name,company,phone',
                'items.product:id,name,sku,cost_price',
                'creator:id,name',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('reference', 'like', "%{$search}%")
                        ->orWhere('invoice_number', 'like', "%{$search}%");
                });
            }

            if ($request->filled('supplier_id')) {
                $query->where('supplier_id', $request->supplier_id);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('date_from')) {
                $query->where('purchase_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('purchase_date', '<=', $request->date_to);
            }

            $purchases = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Purchases retrieved successfully.',
                'data' => $purchases,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve purchases.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'supplier_id' => 'nullable|exists:suppliers,id',
                'invoice_number' => 'nullable|string|max:255',
                'purchase_date' => 'required|date',
                'notes' => 'nullable|string',
                'payment_method' => 'nullable|string|in:cash,bank_transfer,card,pos,cheque,other',
                'amount_paid' => 'nullable|numeric|min:0',
                'items' => 'required|array|min:1',
                // A row is either an existing product or a name typed by hand,
                // which is added to the branch catalogue as it is received.
                'items.*.product_id' => 'nullable|integer|exists:products,id',
                'items.*.product_name' => 'nullable|string|max:255',
                'items.*.product_variation_id' => 'nullable|exists:product_variations,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.cost_price' => 'required|numeric|min:0.01',
                'items.*.selling_price' => 'nullable|numeric|min:0',
                'items.*.unit' => 'nullable|string|max:50',
                'items.*.discount' => 'nullable|numeric|min:0',
            ]);

            $user = $request->user();

            $this->guardSupplier($validated['supplier_id'] ?? null, $user);

            $purchase = DB::transaction(function () use ($validated, $user) {
                $subtotal = 0;
                $totalDiscount = 0;
                $totalTax = 0;

                foreach ($validated['items'] as $item) {
                    $subtotal += $item['quantity'] * $item['cost_price'];
                    $totalDiscount += $item['discount'] ?? 0;
                }

                $total = $subtotal - $totalDiscount;
                $amountPaid = $validated['amount_paid'] ?? 0;
                $balance = max(0, $total - $amountPaid);

                $reference = $this->generateReference($user->business_id);

                $status = 'pending';
                if ($amountPaid >= $total) {
                    $status = 'completed';
                } elseif ($amountPaid > 0) {
                    $status = 'partially_paid';
                }

                $purchase = Purchase::create([
                    'business_id' => $user->business_id,
                    'branch_id' => $user->branch_id,
                    'supplier_id' => $validated['supplier_id'] ?? null,
                    'created_by' => $user->id,
                    'reference' => $reference,
                    'invoice_number' => $validated['invoice_number'] ?? null,
                    'purchase_date' => $validated['purchase_date'],
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'tax' => $totalTax,
                    'total' => $total,
                    'amount_paid' => $amountPaid,
                    'balance' => $balance,
                    'payment_method' => $validated['payment_method'] ?? null,
                    'status' => $status,
                    'notes' => $validated['notes'] ?? null,
                ]);

                $this->recordItems($purchase, $validated['items'], $user);

                return $purchase;
            });

            $purchase->load([
                'items.product:id,name,sku,cost_price',
                'supplier:id,name,company,phone',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Purchase created successfully.',
                'data' => $purchase,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create purchase.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $purchase = Purchase::with([
                'items.product:id,name,sku,cost_price,current_stock',
                'items.variation:id,name,sku',
                'supplier:id,name,company,phone,email,address',
                'creator:id,name,email',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Purchase retrieved successfully.',
                'data' => $purchase,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve purchase.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $purchase = Purchase::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            if ($purchase->status === 'voided') {
                return response()->json([
                    'success' => false,
                    'message' => 'Voided purchases cannot be updated.',
                ], 422);
            }

            $validated = $request->validate([
                'supplier_id' => 'nullable|exists:suppliers,id',
                'invoice_number' => 'nullable|string|max:255',
                'purchase_date' => 'sometimes|date',
                'notes' => 'nullable|string',
                'payment_method' => 'nullable|string|in:cash,bank_transfer,card,pos,cheque,other',
                'amount_paid' => 'nullable|numeric|min:0',
            ]);

            $this->guardSupplier($validated['supplier_id'] ?? null, $user);

            $amountPaid = $validated['amount_paid'] ?? $purchase->amount_paid;
            $total = $purchase->total;
            $balance = max(0, $total - $amountPaid);

            $status = 'pending';
            if ($amountPaid >= $total) {
                $status = 'completed';
            } elseif ($amountPaid > 0) {
                $status = 'partially_paid';
            }

            $validated['balance'] = $balance;
            $validated['status'] = $status;

            $purchase->update($validated);

            $purchase->load([
                'items.product:id,name,sku,cost_price',
                'supplier:id,name,company,phone',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Purchase updated successfully.',
                'data' => $purchase,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update purchase.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $purchase = Purchase::with('items')
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            if ($purchase->status === 'voided') {
                return response()->json([
                    'success' => false,
                    'message' => 'Purchase is already voided.',
                ], 422);
            }

            DB::transaction(function () use ($purchase, $user) {
                foreach ($purchase->items as $item) {
                    $product = Product::lockForUpdate()->find($item->product_id);

                    if ($product) {
                        $previousStock = $product->current_stock;
                        $newStock = max(0, $previousStock - $item['quantity']);

                        $product->update([
                            'current_stock' => $newStock,
                            'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                        ]);

                        InventoryMovement::create([
                            'product_id' => $product->id,
                            'product_variation_id' => $item->product_variation_id,
                            'branch_id' => $user->branch_id,
                            'user_id' => $user->id,
                            'type' => 'purchase_void',
                            'quantity' => -$item['quantity'],
                            'previous_stock' => $previousStock,
                            'new_stock' => $newStock,
                            'reference_type' => Purchase::class,
                            'reference_id' => $purchase->id,
                            'reference_no' => $purchase->reference,
                            'reason' => "Purchase voided ({$purchase->reference})",
                            'movement_date' => now(),
                        ]);
                    }
                }

                $purchase->update([
                    'status' => 'voided',
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Purchase voided successfully. Stock has been reversed.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to void purchase.',
            ], 500);
        }
    }

    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Purchase::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->where('status', '!=', 'voided');

            $totalPurchases = (clone $query)->sum('total');
            $totalPaid = (clone $query)->sum('amount_paid');
            $totalBalance = (clone $query)->sum('balance');
            $purchasesThisMonth = (clone $query)
                ->whereMonth('purchase_date', now()->month)
                ->whereYear('purchase_date', now()->year)
                ->count();

            $totalPurchasesThisMonth = (clone $query)
                ->whereMonth('purchase_date', now()->month)
                ->whereYear('purchase_date', now()->year)
                ->sum('total');

            return response()->json([
                'success' => true,
                'message' => 'Purchase summary retrieved successfully.',
                'data' => [
                    'total_purchases' => (float) $totalPurchases,
                    'total_paid' => (float) $totalPaid,
                    'total_balance' => (float) $totalBalance,
                    'purchases_this_month' => $purchasesThisMonth,
                    'total_purchases_this_month' => (float) $totalPurchasesThisMonth,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve purchase summary.',
            ], 500);
        }
    }

    private function generateReference(int $businessId): string
    {
        $datePrefix = 'PUR-'.now()->format('Ymd').'-';
        // Voided purchases are soft-deleted but keep their reference in the
        // unique index, so scan every row when choosing the next number.
        $lastPurchase = Purchase::withTrashed()
            ->where('business_id', $businessId)
            ->where('reference', 'like', $datePrefix.'%')
            ->orderByDesc('reference')
            ->first();

        if ($lastPurchase) {
            $lastSequence = (int) substr($lastPurchase->reference, -4);
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $datePrefix.str_pad($nextSequence, 4, '0', STR_PAD_LEFT);
    }

    private function calculateStockStatus(int $currentStock, int $minimumStock): string
    {
        if ($currentStock <= 0) {
            return 'out_of_stock';
        }

        if ($minimumStock > 0 && $currentStock <= $minimumStock) {
            return 'low_stock';
        }

        return 'in_stock';
    }

    /**
     * A purchase is booked against the outlet that received the stock, so the
     * supplier has to be one of that outlet's own suppliers.
     */
    private function guardSupplier(?int $supplierId, User $user): void
    {
        if ($supplierId === null) {
            return;
        }

        $supplier = Supplier::where('business_id', $user->business_id)
            ->whereKey($supplierId)
            ->where('branch_id', $user->branch_id)
            ->first();

        if (! $supplier) {
            throw ValidationException::withMessages([
                'supplier_id' => ['That supplier does not belong to this branch.'],
            ]);
        }
    }

    /**
     * Add more stock to a purchase that was already recorded.
     *
     * Stock arrives in dribs and drabs, so a delivery can be topped up on the
     * same invoice instead of starting a new purchase. Each added line updates
     * the stock and the purchase totals.
     */
    public function addItems(Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'nullable|integer|exists:products,id',
                'items.*.product_name' => 'nullable|string|max:255',
                'items.*.product_variation_id' => 'nullable|exists:product_variations,id',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.cost_price' => 'required|numeric|min:0.01',
                'items.*.selling_price' => 'nullable|numeric|min:0',
                'items.*.unit' => 'nullable|string|max:50',
                'items.*.discount' => 'nullable|numeric|min:0',
            ]);

            $user = $request->user();

            $purchase = Purchase::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            DB::transaction(function () use ($purchase, $validated, $user) {
                $this->recordItems($purchase, $validated['items'], $user);
                $this->recalculateTotals($purchase);
            });

            $purchase->refresh()->load([
                'items.product:id,name,sku,cost_price',
                'supplier:id,name,company,phone',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Items added to the purchase.',
                'data' => $purchase,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to add items to the purchase.',
            ], 500);
        }
    }

    /**
     * Write the received lines, move the stock and log each movement.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function recordItems(Purchase $purchase, array $items, User $user): void
    {
        foreach ($items as $item) {
            $product = $this->resolveProduct($item, $user);

            $quantity = (int) $item['quantity'];
            $costPrice = (float) $item['cost_price'];
            $discount = (float) ($item['discount'] ?? 0);
            $subtotal = $quantity * $costPrice;

            PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'product_id' => $product->id,
                'product_variation_id' => $item['product_variation_id'] ?? null,
                'quantity' => $quantity,
                'cost_price' => $costPrice,
                'discount' => $discount,
                'subtotal' => $subtotal,
                'total' => $subtotal - $discount,
            ]);

            $previousStock = $product->current_stock;
            $newStock = $previousStock + $quantity;

            $updates = [
                'current_stock' => $newStock,
                'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
            ];

            // The latest invoice price becomes the product's cost price.
            if ($costPrice > (float) $product->cost_price) {
                $updates['cost_price'] = $costPrice;
            }

            $product->update($updates);

            InventoryMovement::create([
                'product_id' => $product->id,
                'product_variation_id' => $item['product_variation_id'] ?? null,
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'type' => 'purchase',
                'quantity' => $quantity,
                'previous_stock' => $previousStock,
                'new_stock' => $newStock,
                'reference_type' => Purchase::class,
                'reference_id' => $purchase->id,
                'reference_no' => $purchase->reference,
                'reason' => "Purchase from supplier ({$purchase->reference})",
                'movement_date' => now(),
            ]);
        }
    }

    /**
     * Reprice the purchase after more lines were added to it.
     */
    private function recalculateTotals(Purchase $purchase): void
    {
        $subtotal = (float) $purchase->items()->sum('subtotal');
        $discount = (float) $purchase->items()->sum('discount');
        $total = $subtotal - $discount;
        $amountPaid = (float) $purchase->amount_paid;

        $status = 'pending';
        if ($amountPaid >= $total) {
            $status = 'completed';
        } elseif ($amountPaid > 0) {
            $status = 'partially_paid';
        }

        $purchase->update([
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'balance' => max(0, $total - $amountPaid),
            'status' => $status,
        ]);
    }

    /**
     * An existing product for this branch, or a new one created from the name
     * that was typed into the purchase form.
     *
     * @param  array<string, mixed>  $item
     */
    private function resolveProduct(array $item, User $user): Product
    {
        if (! empty($item['product_id'])) {
            $product = Product::lockForUpdate()
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->find($item['product_id']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => ['That product does not belong to this branch.'],
                ]);
            }

            return $product;
        }

        $name = trim((string) ($item['product_name'] ?? ''));

        if ($name === '') {
            throw ValidationException::withMessages([
                'items' => ['Type the product name, or pick one from the list.'],
            ]);
        }

        $existing = Product::where('business_id', $user->business_id)
            ->where('branch_id', $user->branch_id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return $existing;
        }

        $costPrice = (float) $item['cost_price'];
        $sellingPrice = isset($item['selling_price']) && $item['selling_price'] !== ''
            ? (float) $item['selling_price']
            : $costPrice;

        return Product::create([
            'business_id' => $user->business_id,
            'branch_id' => $user->branch_id,
            'created_by' => $user->id,
            'name' => $name,
            'sku' => $this->generateProductSku($name),
            'description' => CatalogueDescriptions::forProduct($name),
            'cost_price' => $costPrice,
            'selling_price' => $sellingPrice,
            'current_stock' => 0,
            'minimum_stock' => 10,
            'unit' => $item['unit'] ?? 'pcs',
            'status' => 'active',
            'stock_status' => 'out_of_stock',
        ]);
    }

    /**
     * A catalogue SKU for a product typed straight into a purchase.
     */
    private function generateProductSku(string $name): string
    {
        $letters = preg_replace('/[^A-Za-z]/', '', $name);
        $prefix = strtoupper(substr($letters, 0, 3)) ?: 'PRD';
        $skuPrefix = "{$prefix}-";

        $highestSequence = Product::where('sku', 'like', "{$skuPrefix}%")
            ->pluck('sku')
            ->map(fn (string $sku): int => (int) substr($sku, strlen($skuPrefix)))
            ->max() ?? 0;

        $sequence = $highestSequence + 1;

        do {
            $sku = $skuPrefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Product::withTrashed()->where('sku', $sku)->exists());

        return $sku;
    }
}
