<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    use ExportsData;

    public function exportMovements(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $query = InventoryMovement::with(['product:id,name,sku,unit', 'user:id,name'])
            ->where('branch_id', $user->branch_id);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('date_from')) {
            $query->where('movement_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('movement_date', '<=', $request->date_to.' 23:59:59');
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('product', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $movements = $query->orderBy('movement_date', 'desc')->get();

        $export = [
            'title' => 'Inventory Movements',
            'sections' => [
                [
                    'heading' => 'Inventory Movements',
                    'columns' => ['Date', 'Product', 'SKU', 'Type', 'Qty', 'Previous', 'New', 'Reason', 'By', 'Reference'],
                    'rows' => $movements->map(fn ($m) => [
                        optional($m->movement_date)->format('Y-m-d H:i'),
                        $m->product?->name ?? 'Deleted',
                        $m->product?->sku ?? '—',
                        (string) $m->type,
                        (int) $m->quantity,
                        (int) $m->previous_stock,
                        (int) $m->new_stock,
                        $m->reason ?? '—',
                        $m->user?->name ?? 'System',
                        $m->reference_no ?? '—',
                    ])->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function exportAdjustments(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $query = StockAdjustment::with(['product:id,name,sku,unit', 'user:id,name'])
            ->whereHas('product', function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id);
            });

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to.' 23:59:59');
        }

        $adjustments = $query->orderBy('created_at', 'desc')->get();

        $export = [
            'title' => 'Stock Adjustments',
            'sections' => [
                [
                    'heading' => 'Stock Adjustments',
                    'columns' => ['Date', 'Reference', 'Product', 'SKU', 'Type', 'Old Qty', 'New Qty', 'Change', 'Reason', 'By'],
                    'rows' => $adjustments->map(fn ($a) => [
                        optional($a->created_at)->format('Y-m-d H:i'),
                        $a->reference,
                        $a->product?->name ?? 'Deleted',
                        $a->product?->sku ?? '—',
                        (string) $a->type,
                        (int) $a->old_quantity,
                        (int) $a->new_quantity,
                        (int) $a->quantity_change,
                        $a->reason ?? '—',
                        $a->user?->name ?? '—',
                    ])->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function movements(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = InventoryMovement::with([
                'product:id,name,sku,unit',
                'user:id,name',
            ])
                ->where('branch_id', $user->branch_id);

            if ($request->filled('product_id')) {
                $query->where('product_id', $request->product_id);
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->filled('date_from')) {
                $query->where('movement_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('movement_date', '<=', $request->date_to.' 23:59:59');
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $query->whereHas('product', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            }

            $movements = $query->orderBy('movement_date', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Inventory movements retrieved successfully.',
                'data' => $movements,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve inventory movements.',
            ], 500);
        }
    }

    public function adjust(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'product_id' => 'required|exists:products,id',
                'quantity_change' => 'required|integer',
                'type' => 'required|string|in:damaged,found,lost,correction',
                'reason' => 'required|string|max:1000',
            ]);

            $user = $request->user();

            $productQuery = Product::lockForUpdate()
                ->where('business_id', $user->business_id);

            if (! $user->canViewAllBranches()) {
                $productQuery->where('branch_id', $user->branch_id);
            }

            $product = $productQuery->where('id', $validated['product_id'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            $adjustment = DB::transaction(function () use ($validated, $product, $user) {
                $previousStock = $product->current_stock;
                $newStock = $previousStock + $validated['quantity_change'];

                if ($newStock < 0) {
                    // A clear message beats a generic failure, so the person
                    // adjusting the stock knows exactly what went wrong.
                    throw ValidationException::withMessages([
                        'quantity_change' => "This would take the stock below zero. Current stock: {$previousStock}, change: {$validated['quantity_change']}.",
                    ]);
                }

                $product->update([
                    'current_stock' => $newStock,
                    'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                ]);

                $reference = $this->generateAdjustmentReference($user->business_id);

                $stockAdjustment = StockAdjustment::create([
                    'product_id' => $product->id,
                    'product_variation_id' => null,
                    'user_id' => $user->id,
                    'reference' => $reference,
                    'type' => $validated['type'],
                    'old_quantity' => $previousStock,
                    'new_quantity' => $newStock,
                    'quantity_change' => $validated['quantity_change'],
                    'reason' => $validated['reason'],
                ]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'product_variation_id' => null,
                    'branch_id' => $product->branch_id ?? $user->branch_id,
                    'user_id' => $user->id,
                    'type' => $validated['type'],
                    'quantity' => $validated['quantity_change'],
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'reference_type' => StockAdjustment::class,
                    'reference_id' => $stockAdjustment->id,
                    'reference_no' => $reference,
                    'reason' => $validated['reason'],
                    'movement_date' => now(),
                ]);

                return $stockAdjustment;
            });

            $adjustment->load(['product:id,name,sku', 'user:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustment recorded successfully.',
                'data' => $adjustment,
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
                'message' => 'Failed to adjust stock.',
            ], 500);
        }
    }

    public function stockAdjustments(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = StockAdjustment::with([
                'product:id,name,sku,unit',
                'user:id,name',
            ])
                ->whereHas('product', function ($q) use ($user) {
                    $q->where('branch_id', $user->branch_id);
                });

            if ($request->filled('product_id')) {
                $query->where('product_id', $request->product_id);
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->filled('date_from')) {
                $query->where('created_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('created_at', '<=', $request->date_to.' 23:59:59');
            }

            $adjustments = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Stock adjustments retrieved successfully.',
                'data' => $adjustments,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve stock adjustments.',
            ], 500);
        }
    }

    public function damageReport(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = InventoryMovement::with([
                'product:id,name,sku,unit',
                'user:id,name',
            ])
                ->where('inventory_movements.branch_id', $user->branch_id)
                ->where('inventory_movements.type', 'damaged');

            if ($request->filled('product_id')) {
                $query->where('inventory_movements.product_id', $request->product_id);
            }

            if ($request->filled('date_from')) {
                $query->where('movement_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('movement_date', '<=', $request->date_to.' 23:59:59');
            }

            $damaged = $query->orderBy('movement_date', 'desc')
                ->paginate($request->get('per_page', 15));

            $totalDamagedQuantity = (clone $query)->sum(DB::raw('ABS(inventory_movements.quantity)'));
            $totalDamagedValue = (clone $query)
                ->join('products', 'inventory_movements.product_id', '=', 'products.id')
                ->sum(DB::raw('ABS(inventory_movements.quantity) * products.cost_price'));

            return response()->json([
                'success' => true,
                'message' => 'Damaged stock report retrieved successfully.',
                'data' => [
                    'movements' => $damaged,
                    'total_damaged_quantity' => (int) $totalDamagedQuantity,
                    'total_damaged_value' => (float) $totalDamagedValue,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve damaged stock report.',
            ], 500);
        }
    }

    public function exportDamageReport(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $currency = $user->business?->currency_symbol ?: '₦';

        $query = InventoryMovement::with(['product:id,name,sku,unit,cost_price', 'user:id,name'])
            ->where('inventory_movements.branch_id', $user->branch_id)
            ->where('inventory_movements.type', 'damaged');

        if ($request->filled('date_from')) {
            $query->where('movement_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('movement_date', '<=', $request->date_to.' 23:59:59');
        }

        $damaged = $query->orderBy('movement_date', 'desc')->get();

        $export = [
            'title' => 'Damaged Stock Report',
            'sections' => [
                [
                    'heading' => 'Damaged Stock',
                    'columns' => ['Date', 'Product', 'SKU', 'Qty', 'Unit Cost', 'Loss Value', 'Reason', 'By'],
                    'rows' => $damaged->map(fn ($m) => [
                        optional($m->movement_date)->format('Y-m-d H:i'),
                        $m->product?->name ?? 'Deleted',
                        $m->product?->sku ?? '—',
                        abs((int) $m->quantity),
                        $currency.number_format((float) ($m->product?->cost_price ?? 0), 2),
                        $currency.number_format(abs((int) $m->quantity) * (float) ($m->product?->cost_price ?? 0), 2),
                        $m->reason ?? '—',
                        $m->user?->name ?? '—',
                    ])->all(),
                    'totals' => [
                        'Total', '', '',
                        (int) $damaged->sum(fn ($m) => abs((int) $m->quantity)),
                        '',
                        $currency.number_format((float) $damaged->sum(fn ($m) => abs((int) $m->quantity) * (float) ($m->product?->cost_price ?? 0)), 2),
                        '', '',
                    ],
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function exportValuation(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $currency = $user->business?->currency_symbol ?: '₦';

        $byCategory = Product::where('products.business_id', $user->business_id)
            ->where('products.branch_id', $user->branch_id)
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->selectRaw('categories.name, COUNT(products.id) as products, SUM(products.current_stock) as total_units, SUM(products.current_stock * products.cost_price) as total_value')
            ->groupBy('categories.name')
            ->orderByDesc('total_value')
            ->get();

        $products = Product::where('products.business_id', $user->business_id)
            ->where('products.branch_id', $user->branch_id)
            ->where('current_stock', '>', 0)
            ->selectRaw('id, name, sku, current_stock, cost_price, (current_stock * cost_price) as stock_value')
            ->orderByDesc('stock_value')
            ->get();

        $export = [
            'title' => 'Stock Valuation',
            'sections' => [
                [
                    'heading' => 'By Category',
                    'columns' => ['Category', 'Products', 'Units', 'Value'],
                    'rows' => $byCategory->map(fn ($r) => [
                        $r->name,
                        (int) $r->products,
                        (int) $r->total_units,
                        $currency.number_format((float) $r->total_value, 2),
                    ])->all(),
                    'totals' => [
                        'Total',
                        (int) $byCategory->sum('products'),
                        (int) $byCategory->sum('total_units'),
                        $currency.number_format((float) $byCategory->sum('total_value'), 2),
                    ],
                ],
                [
                    'heading' => 'Stock by Product',
                    'columns' => ['SKU', 'Product', 'Stock', 'Cost', 'Value'],
                    'rows' => $products->map(fn ($p) => [
                        $p->sku ?? '—',
                        $p->name,
                        (int) $p->current_stock,
                        $currency.number_format((float) $p->cost_price, 2),
                        $currency.number_format((float) $p->stock_value, 2),
                    ])->all(),
                    'totals' => [
                        'Total', '',
                        (int) $products->sum('current_stock'),
                        '',
                        $currency.number_format((float) $products->sum('stock_value'), 2),
                    ],
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    /**
     * Move stock between the main store and a branch office.
     *
     * Only administrators may arrange a transfer, and exactly one side of the
     * movement must be the main store: the head office sends stock out to a
     * branch, or a branch sends stock back to the head office. Branch-to-branch
     * transfers are not allowed.
     */
    public function transfer(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'from_branch_id' => 'required|exists:branches,id',
                'to_branch_id' => 'required|exists:branches,id|different:from_branch_id',
                'product_id' => 'nullable|exists:products,id',
                'quantity' => 'nullable|integer|min:1',
                'items' => 'nullable|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required|integer|min:1',
                'reason' => 'required|string|max:1000',
            ]);

            // A transfer can carry several products, each spelled out with its
            // own quantity. The single product form is still accepted so older
            // clients keep working.
            $lines = collect($validated['items'] ?? [])
                ->map(fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                ]);

            if ($lines->isEmpty() && ! empty($validated['product_id'])) {
                $lines = collect([[
                    'product_id' => (int) $validated['product_id'],
                    'quantity' => (int) ($validated['quantity'] ?? 0),
                ]]);
            }

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Choose at least one product to transfer.'],
                ]);
            }

            if ($lines->contains(fn (array $line): bool => $line['quantity'] < 1)) {
                throw ValidationException::withMessages([
                    'items' => ['Every transferred product needs a quantity of at least 1.'],
                ]);
            }

            $lines = $lines->values()->all();

            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can transfer stock between the head office and a branch.',
                ], 403);
            }

            $fromBranch = Branch::where('business_id', $user->business_id)
                ->find($validated['from_branch_id']);
            $toBranch = Branch::where('business_id', $user->business_id)
                ->find($validated['to_branch_id']);

            if (! $fromBranch || ! $toBranch) {
                return response()->json([
                    'success' => false,
                    'message' => 'Both branches must belong to your business.',
                ], 404);
            }

            // Stock only moves between the head office and a branch office.
            if ($fromBranch->is_default === $toBranch->is_default) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stock can only be transferred between the head office and a branch office.',
                ], 422);
            }

            // Every line is checked before anything moves, so a transfer is
            // all or nothing.
            $sourceProducts = Product::where('business_id', $user->business_id)
                ->where('branch_id', $fromBranch->id)
                ->whereIn('id', array_column($lines, 'product_id'))
                ->get()
                ->keyBy('id');

            foreach ($lines as $line) {
                $sourceProduct = $sourceProducts[$line['product_id']] ?? null;

                if (! $sourceProduct) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Product not found at source branch.',
                    ], 404);
                }

                if ($sourceProduct->current_stock < $line['quantity']) {
                    return response()->json([
                        'success' => false,
                        'message' => "Insufficient stock at source branch for \"{$sourceProduct->name}\". Current: {$sourceProduct->current_stock}, Requested: {$line['quantity']}",
                    ], 400);
                }
            }

            $reference = $this->generateTransferReference();
            $transferred = [];

            DB::transaction(function () use ($user, $fromBranch, $toBranch, $lines, $reference, $validated, &$transferred) {
                foreach ($lines as $line) {
                    $transferred[] = $this->transferLine($fromBranch, $toBranch, $line, $reference, $validated['reason'], $user);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Stock transferred successfully between branches.',
                'data' => [
                    'reference_no' => $reference,
                    'from_branch_id' => $validated['from_branch_id'],
                    'to_branch_id' => $validated['to_branch_id'],
                    'items' => $transferred,
                    // The flat keys keep single product callers working.
                    'product_id' => $transferred[0]['product_id'] ?? null,
                    'product_name' => $transferred[0]['product_name'] ?? null,
                    'quantity' => $transferred[0]['quantity'] ?? null,
                    'from_before_stock' => $transferred[0]['from_before_stock'] ?? null,
                    'from_after_stock' => $transferred[0]['from_after_stock'] ?? null,
                    'to_before_stock' => $transferred[0]['to_before_stock'] ?? null,
                    'to_after_stock' => $transferred[0]['to_after_stock'] ?? null,
                ],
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
                'message' => 'Failed to transfer stock.',
            ], 500);
        }
    }

    /**
     * Move one product line and log both legs of the movement under the
     * transfer's reference, mirroring the catalogue entry into the destination
     * branch when that branch does not stock the item yet.
     *
     * @param  array{product_id: int, quantity: int}  $line
     * @return array<string, mixed>
     */
    private function transferLine(
        Branch $fromBranch,
        Branch $toBranch,
        array $line,
        string $reference,
        string $reason,
        User $user,
    ): array {
        $fromProduct = Product::lockForUpdate()
            ->where('business_id', $user->business_id)
            ->where('branch_id', $fromBranch->id)
            ->where('id', $line['product_id'])
            ->firstOrFail();

        // Products are branch-scoped: every branch keeps its own row for the
        // same catalogue item, identified by name. The destination row is
        // matched by name, falling back to SKU for same-branch data.
        $toProduct = Product::lockForUpdate()
            ->where('business_id', $user->business_id)
            ->where('branch_id', $toBranch->id)
            ->where(function ($query) use ($fromProduct) {
                $query->where('name', $fromProduct->name)
                    ->orWhere('sku', $fromProduct->sku);
            })
            ->orderByRaw('CASE WHEN sku = ? THEN 0 ELSE 1 END', [$fromProduct->sku])
            ->first();

        if (! $toProduct) {
            $toProduct = Product::create([
                'business_id' => $user->business_id,
                'branch_id' => $toBranch->id,
                'category_id' => $fromProduct->category_id,
                'brand_id' => $fromProduct->brand_id,
                'supplier_id' => $fromProduct->supplier_id,
                'name' => $fromProduct->name,
                'sku' => $this->generateBranchSku($fromProduct),
                'barcode' => null,
                'cost_price' => $fromProduct->cost_price,
                'selling_price' => $fromProduct->selling_price,
                'wholesale_price' => $fromProduct->wholesale_price,
                'minimum_selling_price' => $fromProduct->minimum_selling_price,
                'current_stock' => 0,
                'minimum_stock' => $fromProduct->minimum_stock,
                'unit' => $fromProduct->unit,
                'status' => 'active',
                'stock_status' => 'in_stock',
                'created_by' => $user->id,
            ]);
        }

        // Each leg keeps the reason it was given plus the other end of the
        // move, so the stock history of an outlet reads clearly on its own.
        $outReason = $reason.' → '.$toBranch->name;
        $inReason = $reason.' ← '.$fromBranch->name;

        // Reduce stock at source.
        $previousFromStock = $fromProduct->current_stock;
        $newFromStock = $previousFromStock - $line['quantity'];

        $fromProduct->update([
            'current_stock' => $newFromStock,
            'stock_status' => $this->calculateStockStatus($newFromStock, $fromProduct->minimum_stock),
        ]);

        // Increase stock at destination.
        $previousToStock = $toProduct->current_stock;
        $newToStock = $previousToStock + $line['quantity'];

        $toProduct->update([
            'current_stock' => $newToStock,
            'stock_status' => $this->calculateStockStatus($newToStock, $toProduct->minimum_stock),
        ]);

        InventoryMovement::create([
            'product_id' => $fromProduct->id,
            'product_variation_id' => null,
            'branch_id' => $fromBranch->id,
            'user_id' => $user->id,
            'type' => 'transfer_out',
            'quantity' => -$line['quantity'],
            'previous_stock' => $previousFromStock,
            'new_stock' => $newFromStock,
            'reference_type' => 'transfer',
            'reference_id' => null,
            'reference_no' => $reference,
            'reason' => $outReason,
            'movement_date' => now(),
        ]);

        InventoryMovement::create([
            'product_id' => $toProduct->id,
            'product_variation_id' => null,
            'branch_id' => $toBranch->id,
            'user_id' => $user->id,
            'type' => 'transfer_in',
            'quantity' => $line['quantity'],
            'previous_stock' => $previousToStock,
            'new_stock' => $newToStock,
            'reference_type' => 'transfer',
            'reference_id' => null,
            'reference_no' => $reference,
            'reason' => $inReason,
            'movement_date' => now(),
        ]);

        // Adjustment references are unique, so each line and leg suffixes the
        // shared transfer reference.
        StockAdjustment::create([
            'product_id' => $fromProduct->id,
            'product_variation_id' => null,
            'user_id' => $user->id,
            'reference' => $reference.'-'.$fromProduct->id.'-OUT',
            'type' => 'transfer_out',
            'old_quantity' => $previousFromStock,
            'new_quantity' => $newFromStock,
            'quantity_change' => -$line['quantity'],
            'reason' => $outReason,
        ]);

        StockAdjustment::create([
            'product_id' => $toProduct->id,
            'product_variation_id' => null,
            'user_id' => $user->id,
            'reference' => $reference.'-'.$fromProduct->id.'-IN',
            'type' => 'transfer_in',
            'old_quantity' => $previousToStock,
            'new_quantity' => $newToStock,
            'quantity_change' => $line['quantity'],
            'reason' => $inReason,
        ]);

        return [
            'product_id' => $fromProduct->id,
            'product_name' => $fromProduct->name,
            'product_sku' => $fromProduct->sku,
            'unit' => $fromProduct->unit,
            'quantity' => $line['quantity'],
            'destination_product_id' => $toProduct->id,
            'from_before_stock' => $previousFromStock,
            'from_after_stock' => $newFromStock,
            'to_before_stock' => $previousToStock,
            'to_after_stock' => $newToStock,
        ];
    }

    /**
     * Transfer history, newest first.
     *
     * A transfer is one event: every product that moved shares the same
     * `reference_no`, so the history is grouped by that reference and each row
     * carries the whole list of items. Both legs of the move are read, so the
     * row can name the branch the stock came from and the branch it went to.
     *
     * A branch office sees the transfers it took part in — the stock it sent
     * and the stock it received — and nothing else.
     */
    public function transfers(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $businessId = $user->business_id;

            // Business-wide users may look at one outlet's transfers; everyone
            // else is locked to their own branch.
            $scopeBranchId = $user->canViewAllBranches()
                ? ($request->filled('branch_id') ? (int) $request->branch_id : null)
                : $user->branch_id;

            $referenceQuery = InventoryMovement::query()
                ->whereHas('product', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                })
                ->whereIn('type', ['transfer_out', 'transfer_in'])
                ->whereNotNull('reference_no')
                ->when($scopeBranchId, fn ($q) => $q->where('branch_id', $scopeBranchId))
                ->when($request->filled('search'), function ($q) use ($request) {
                    $search = $request->search;

                    $q->whereHas('product', function ($p) use ($search) {
                        $p->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
                })
                ->groupBy('reference_no')
                ->select('reference_no')
                ->selectRaw('MAX(movement_date) as last_movement')
                ->orderByDesc('last_movement');

            $references = $referenceQuery->paginate($request->get('per_page', 15));

            $referenceNumbers = collect($references->items())
                ->pluck('reference_no')
                ->filter()
                ->all();

            // Every leg of the transfers on this page is read, so the row can
            // show where the stock came from and where it went.
            $legs = InventoryMovement::with([
                'product:id,name,sku,unit',
                'user:id,name',
            ])
                ->whereIn('reference_no', $referenceNumbers)
                ->whereIn('type', ['transfer_out', 'transfer_in'])
                ->whereHas('product', function ($q) use ($businessId) {
                    $q->where('business_id', $businessId);
                })
                ->orderBy('id')
                ->get()
                ->groupBy('reference_no');

            $branchIds = $legs->flatten()->pluck('branch_id')->filter()->unique()->all();

            $branchNames = Branch::where('business_id', $businessId)
                ->whereIn('id', $branchIds)
                ->pluck('name', 'id');

            $transfers = $references->getCollection()->map(
                function ($reference) use ($legs, $branchNames, $scopeBranchId) {
                    $referenceLegs = $legs->get($reference->reference_no, collect());
                    $outLegs = $referenceLegs->where('type', 'transfer_out')->values();
                    $inLegs = $referenceLegs->where('type', 'transfer_in')->values();

                    $fromLeg = $outLegs->first();
                    $toLeg = $inLegs->first();

                    $items = $outLegs->map(function (InventoryMovement $leg, int $index) use ($inLegs) {
                        // The receiving leg carries the mirrored catalogue row,
                        // so it is matched on the product name.
                        $matching = $inLegs->first(fn ($in) => $in->product
                            && $leg->product
                            && $in->product->name === $leg->product->name)
                            ?? $inLegs->get($index);

                        return [
                            'product_id' => $leg->product_id,
                            'product_name' => $leg->product->name ?? 'Deleted product',
                            'product_sku' => $leg->product->sku ?? null,
                            'unit' => $leg->product->unit ?? 'pcs',
                            'quantity' => abs((int) $leg->quantity),
                            'from_before_stock' => $leg->previous_stock,
                            'from_after_stock' => $leg->new_stock,
                            'to_before_stock' => $matching?->previous_stock,
                            'to_after_stock' => $matching?->new_stock,
                        ];
                    })->values();

                    $fromBranchId = $fromLeg?->branch_id;
                    $toBranchId = $toLeg?->branch_id;

                    return [
                        'id' => $fromLeg?->id ?? $reference->reference_no,
                        'reference_no' => $reference->reference_no,
                        'product_name' => $items->first()['product_name'] ?? 'Deleted product',
                        'product_sku' => $items->first()['product_sku'] ?? null,
                        'unit' => $items->first()['unit'] ?? 'pcs',
                        'quantity' => (int) $items->sum('quantity'),
                        'line_count' => $items->count(),
                        'items' => $items,
                        'from_branch_id' => $fromBranchId,
                        'from_branch_name' => $fromBranchId ? ($branchNames[$fromBranchId] ?? 'Unknown') : 'Unknown',
                        'to_branch_id' => $toBranchId,
                        'to_branch_name' => $toBranchId ? ($branchNames[$toBranchId] ?? 'Unknown') : 'Unknown',
                        // Which way the stock moved for the person reading it.
                        'direction' => $scopeBranchId === null
                            ? null
                            : ($scopeBranchId === $toBranchId ? 'in' : 'out'),
                        'reason' => $this->cleanTransferReason($fromLeg?->reason),
                        'transferred_by' => $fromLeg?->user->name ?? 'System',
                        'transferred_at' => optional($fromLeg?->movement_date)->format('Y-m-d H:i:s'),
                    ];
                }
            );

            // The pagination envelope is kept, so the table still knows how
            // many pages there are.
            $references->setCollection($transfers);

            return response()->json([
                'success' => true,
                'message' => 'Transfers retrieved successfully.',
                'data' => $references,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve transfers.',
            ], 500);
        }
    }

    /**
     * The movement reason carries the other end of the move ("Restock → Lekki
     * Branch"). The transfer itself already names both branches, so the
     * reason is shown on its own.
     */
    private function cleanTransferReason(?string $reason): ?string
    {
        if (! $reason) {
            return null;
        }

        return preg_replace('/\s*[→←].*$/u', '', $reason) ?: $reason;
    }

    public function stockValuation(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $totalValue = Product::where('products.business_id', $user->business_id)
                ->where('products.branch_id', $user->branch_id)
                ->selectRaw('SUM(current_stock * cost_price) as total_value')
                ->value('total_value');

            $byCategory = Product::where('products.business_id', $user->business_id)
                ->where('products.branch_id', $user->branch_id)
                ->join('categories', 'products.category_id', '=', 'categories.id')
                ->selectRaw(
                    'categories.id, categories.name, '.
                    'SUM(products.current_stock) as total_units, '.
                    'SUM(products.current_stock * products.cost_price) as total_value'
                )
                ->groupBy('categories.id', 'categories.name')
                ->orderByDesc('total_value')
                ->get();

            $bySupplier = Product::where('products.business_id', $user->business_id)
                ->where('products.branch_id', $user->branch_id)
                ->join('suppliers', 'products.supplier_id', '=', 'suppliers.id')
                ->selectRaw(
                    'suppliers.id, suppliers.name, '.
                    'SUM(products.current_stock) as total_units, '.
                    'SUM(products.current_stock * products.cost_price) as total_value'
                )
                ->groupBy('suppliers.id', 'suppliers.name')
                ->orderByDesc('total_value')
                ->get();

            $topProducts = Product::where('products.business_id', $user->business_id)
                ->where('products.branch_id', $user->branch_id)
                ->where('current_stock', '>', 0)
                ->selectRaw('id, name, sku, current_stock, cost_price, (current_stock * cost_price) as stock_value')
                ->orderByDesc('stock_value')
                ->limit(10)
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Stock valuation retrieved successfully.',
                'data' => [
                    'total_value' => (float) ($totalValue ?? 0),
                    'by_category' => $byCategory,
                    'by_supplier' => $bySupplier,
                    'top_products' => $topProducts,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve stock valuation.',
            ], 500);
        }
    }

    /**
     * Sequential, collision-free transfer reference, e.g. `TRF-20261020-00001`.
     *
     * Both legs of a transfer share this number; the stock-adjustment rows each
     * suffix it, because `stock_adjustments.reference` is unique.
     */
    private function generateTransferReference(): string
    {
        $datePrefix = 'TRF-'.now()->format('Ymd').'-';

        $lastReference = InventoryMovement::where('reference_no', 'like', $datePrefix.'%')
            ->orderByDesc('reference_no')
            ->value('reference_no');

        $nextSequence = $lastReference
            ? ((int) substr($lastReference, -5)) + 1
            : 1;

        return $datePrefix.str_pad($nextSequence, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Build a catalogue-unique SKU for a product mirrored into another branch.
     *
     * SKUs are unique across the whole `products` table, so a straight copy of
     * the source SKU would collide. The base of the source SKU is kept for
     * readability and a numeric suffix is appended until it is free.
     */
    private function generateBranchSku(Product $source): string
    {
        $base = $source->sku !== null && $source->sku !== ''
            ? preg_replace('/-\d+$/', '', $source->sku)
            : strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $source->name), 0, 3));

        if ($base === '' || $base === null) {
            $base = 'PRD';
        }

        $sequence = 1;

        do {
            $sku = $base.'-'.str_pad($sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Product::where('sku', $sku)->exists());

        return $sku;
    }

    private function generateAdjustmentReference(int $businessId): string
    {
        $datePrefix = 'ADJ-'.now()->format('Ymd').'-';
        $lastAdjustment = StockAdjustment::where('reference', 'like', $datePrefix.'%')
            ->orderByDesc('reference')
            ->first();

        if ($lastAdjustment) {
            $lastSequence = (int) substr($lastAdjustment->reference, -5);
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $datePrefix.str_pad($nextSequence, 5, '0', STR_PAD_LEFT);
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
}
