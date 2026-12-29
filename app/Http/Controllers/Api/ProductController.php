<?php

namespace App\Http\Controllers\Api;

use App\CatalogueDescriptions;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use App\Services\ReportExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function __construct(private readonly ReportExporter $exporter) {}

    public function export(Request $request): Response|StreamedResponse
    {
        $query = $this->scopeToBranch(
            Product::with(['category:id,name', 'brand:id,name', 'supplier:id,name'])
                ->where('business_id', $request->user()->business_id),
            $request,
        );

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('stock_status')) {
            match ($request->stock_status) {
                'out_of_stock' => $query->where('current_stock', 0),
                'low_stock' => $query->whereColumn('current_stock', '<=', 'minimum_stock')
                    ->where('current_stock', '>', 0),
                'in_stock' => $query->whereColumn('current_stock', '>', 'minimum_stock'),
                default => null,
            };
        }

        $products = $query->orderBy('name')->get();
        $currency = $request->user()->business?->currency_symbol ?: '₦';

        $export = [
            'title' => 'Products List',
            'sections' => [
                [
                    'heading' => 'Products',
                    'columns' => ['SKU', 'Product Name', 'Category', 'Brand', 'Cost Price', 'Selling Price', '3-Piece Price', '6-Piece Price', 'Carton Price', 'Pieces/Carton', 'Stock (pcs)', 'Minimum Stock', 'Status'],
                    'rows' => $products->map(fn ($p) => [
                        $p->sku ?? '—',
                        $p->name,
                        $p->category?->name ?? '—',
                        $p->brand?->name ?? '—',
                        $currency.number_format((float) $p->cost_price, 2),
                        $currency.number_format((float) $p->selling_price, 2),
                        $p->three_piece_price !== null ? $currency.number_format((float) $p->three_piece_price, 2) : '—',
                        $p->six_piece_price !== null ? $currency.number_format((float) $p->six_piece_price, 2) : '—',
                        $p->carton_price !== null ? $currency.number_format((float) $p->carton_price, 2) : '—',
                        $p->pieces_per_carton ?? '—',
                        (int) $p->current_stock,
                        (int) $p->minimum_stock,
                        $p->status,
                    ])->all(),
                    'totals' => [
                        'Total', '', '', '', '', '', '', '', '', '',
                        (int) $products->sum('current_stock'),
                        '',
                        '',
                    ],
                ],
            ],
        ];

        $format = strtolower($request->query('format', 'csv'));
        $business = Business::findOrFail($request->user()->business_id);
        $meta = $this->exporter->meta($business);

        if ($format === 'csv') {
            return $this->exporter->csv($export, $meta);
        }

        if ($format === 'pdf') {
            return $this->exporter->pdf($export, $business, $meta);
        }

        return response()->json(['success' => false, 'message' => 'Unsupported format'], 422);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = $this->scopeToBranch(
                Product::with(['category:id,name', 'brand:id,name', 'supplier:id,name'])
                    ->where('business_id', $request->user()->business_id),
                $request,
            );

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            }

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->category_id);
            }

            if ($request->filled('brand_id')) {
                $query->where('brand_id', $request->brand_id);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('stock_status')) {
                match ($request->stock_status) {
                    'out_of_stock' => $query->where('current_stock', 0),
                    'low_stock' => $query->whereColumn('current_stock', '<=', 'minimum_stock')
                        ->where('current_stock', '>', 0),
                    'in_stock' => $query->whereColumn('current_stock', '>', 'minimum_stock'),
                    default => null,
                };
            }

            $products = $query->orderBy('name')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Products retrieved successfully.',
                'data' => $products,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve products.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'category_id' => 'nullable|exists:categories,id',
                'brand_id' => 'nullable|exists:brands,id',
                'supplier_id' => 'nullable|exists:suppliers,id',
                'sku' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('products')->where(function ($query) use ($request) {
                        return $query->where('business_id', $request->user()->business_id)
                            ->where('branch_id', $request->user()->branch_id);
                    }),
                ],
                'barcode' => 'nullable|string|max:255|unique:products,barcode',
                'model' => 'nullable|string|max:255',
                'compatibility' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'cost_price' => 'nullable|numeric|min:0',
                'carton_cost_price' => 'nullable|numeric|min:0',
                'selling_price' => 'required|numeric|min:0',
                'wholesale_price' => 'nullable|numeric|min:0',
                'three_piece_price' => 'nullable|numeric|min:0',
                'six_piece_price' => 'nullable|numeric|min:0',
                'carton_price' => 'nullable|numeric|min:0',
                'pieces_per_carton' => 'nullable|integer|min:1|max:1000',
                'minimum_selling_price' => 'nullable|numeric|min:0',
                'current_stock' => 'required|integer|min:0',
                'minimum_stock' => 'integer|min:0',
                'unit' => 'string|max:50',
                'has_variations' => 'boolean',
                'track_serial_numbers' => 'boolean',
                'track_expiry' => 'boolean',
            ]);

            $validated = $this->normaliseCartonPricing($validated, null, $request->user()->isMainStore());

            if (isset($validated['minimum_selling_price']) && isset($validated['selling_price'])) {
                if ($validated['selling_price'] < $validated['minimum_selling_price']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Selling price cannot be less than minimum selling price.',
                    ], 422);
                }
            }

            $user = $request->user();
            $validated['business_id'] = $user->business_id;
            $validated['branch_id'] = $user->branch_id;
            $validated['created_by'] = $user->id;

            if (empty($validated['sku'])) {
                $validated['sku'] = $this->generateSku($validated['name'], $validated['category_id'] ?? null);
            }

            if (empty($validated['barcode'])) {
                $validated['barcode'] = $this->generateBarcode();
            }

            // A product always carries a description, so the catalogue never
            // shows a blank cell.
            if (blank($validated['description'] ?? null)) {
                $validated['description'] = $this->describeProduct(
                    $validated['name'],
                    $validated['category_id'] ?? null,
                    $validated['brand_id'] ?? null,
                );
            }

            $validated['stock_status'] = $this->calculateStockStatus(
                $validated['current_stock'],
                $validated['minimum_stock'] ?? 10
            );

            $validated['minimum_stock'] = $validated['minimum_stock'] ?? 10;
            $validated['unit'] = $validated['unit'] ?? 'pcs';

            $product = DB::transaction(function () use ($validated) {
                $product = Product::create($validated);

                if ($product->current_stock > 0) {
                    InventoryMovement::create([
                        'product_id' => $product->id,
                        'branch_id' => $product->branch_id,
                        'user_id' => $product->created_by,
                        'type' => 'opening',
                        'quantity' => $product->current_stock,
                        'previous_stock' => 0,
                        'new_stock' => $product->current_stock,
                        'reason' => 'Opening stock',
                        'movement_date' => now(),
                    ]);
                }

                return $product;
            });

            $product->load(['category:id,name', 'brand:id,name', 'supplier:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully.',
                'data' => $product,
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
                'message' => 'Failed to create product.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->scopeToBranch(
                Product::with([
                    'category:id,name',
                    'brand:id,name',
                    'supplier:id,name',
                    'variations',
                    'inventoryMovements' => function ($q) {
                        $q->latest('movement_date')->limit(10);
                    },
                    'inventoryMovements.user:id,name',
                ])
                    ->where('business_id', $request->user()->business_id),
                $request,
            )->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Product retrieved successfully.',
                'data' => $product,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve product.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $product = Product::where('business_id', $user->business_id)
                // A branch may only change its own copy of a product, so one
                // outlet's price list never edits another outlet's.
                ->when(! $user->canViewAllBranches(), fn ($query) => $query->where('branch_id', $user->branch_id))
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'category_id' => 'nullable|exists:categories,id',
                'brand_id' => 'nullable|exists:brands,id',
                'supplier_id' => 'nullable|exists:suppliers,id',
                'sku' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('products')->ignore($id)->where(function ($query) use ($request) {
                        return $query->where('business_id', $request->user()->business_id)
                            ->where('branch_id', $request->user()->branch_id);
                    }),
                ],
                'barcode' => 'nullable|string|max:255|unique:products,barcode,'.$id,
                'model' => 'nullable|string|max:255',
                'compatibility' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'cost_price' => 'sometimes|numeric|min:0',
                'carton_cost_price' => 'nullable|numeric|min:0',
                'selling_price' => 'sometimes|numeric|min:0',
                'wholesale_price' => 'nullable|numeric|min:0',
                'three_piece_price' => 'nullable|numeric|min:0',
                'six_piece_price' => 'nullable|numeric|min:0',
                'carton_price' => 'nullable|numeric|min:0',
                'pieces_per_carton' => 'nullable|integer|min:1|max:1000',
                'minimum_selling_price' => 'nullable|numeric|min:0',
                'minimum_stock' => 'sometimes|integer|min:0',
                'unit' => 'string|max:50',
                'status' => 'sometimes|in:active,inactive',
                'has_variations' => 'boolean',
                'track_serial_numbers' => 'boolean',
                'track_expiry' => 'boolean',
            ]);

            $validated = $this->normaliseCartonPricing(
                $validated,
                $product,
                $request->user()->isMainStore() && $this->cartonPricingWasSubmitted($validated),
            );

            $sellingPrice = $validated['selling_price'] ?? $product->selling_price;
            $minSellingPrice = $validated['minimum_selling_price'] ?? $product->minimum_selling_price;

            if ($minSellingPrice && $sellingPrice < $minSellingPrice) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selling price cannot be less than minimum selling price.',
                ], 422);
            }

            if (isset($validated['name']) && ! isset($validated['sku'])) {
                $validated['sku'] = $this->generateSku($validated['name'], $validated['category_id'] ?? $product->category_id);
            }

            // Clearing the description falls back to the catalogue wording
            // rather than leaving the row blank.
            if (array_key_exists('description', $validated) && blank($validated['description'])) {
                $validated['description'] = $this->describeProduct(
                    $validated['name'] ?? $product->name,
                    $validated['category_id'] ?? $product->category_id,
                    $validated['brand_id'] ?? $product->brand_id,
                );
            }

            $minimumStock = $validated['minimum_stock'] ?? $product->minimum_stock;
            $currentStock = $product->current_stock;

            $validated['stock_status'] = $this->calculateStockStatus($currentStock, $minimumStock);

            $product->update($validated);

            $product->load(['category:id,name', 'brand:id,name', 'supplier:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'Product updated successfully.',
                'data' => $product,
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
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update product.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $product = Product::where('business_id', $user->business_id)
                ->when(! $user->canViewAllBranches(), fn ($query) => $query->where('branch_id', $user->branch_id))
                ->findOrFail($id);

            $product->delete();

            return response()->json([
                'success' => true,
                'message' => 'Product deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete product.',
            ], 500);
        }
    }

    /**
     * The same product at every outlet, so the administrator can set a
     * different retail and wholesale price for each branch independently.
     */
    public function branchPrices(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can set prices for every branch.',
                ], 403);
            }

            $product = $this->findProductAtAnyOutlet($user, $id);

            return response()->json([
                'success' => true,
                'message' => 'Branch prices retrieved successfully.',
                'data' => [
                    'product' => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'branch_id' => $product->branch_id,
                        'branch_name' => $product->branch->name ?? null,
                        'pieces_per_carton' => $product->pieces_per_carton !== null ? (int) $product->pieces_per_carton : null,
                        'has_carton_pricing' => $product->hasCartonPricing(),
                    ],
                    'outlets' => $this->outletPrices($product, $user->business_id),
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve branch prices.',
            ], 500);
        }
    }

    /**
     * Save each outlet's retail and wholesale price for the product. Outlets
     * that do not stock the product yet are skipped rather than created.
     */
    public function updateBranchPrices(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can set prices for every branch.',
                ], 403);
            }

            $validated = $request->validate([
                'prices' => 'required|array|min:1',
                'prices.*.product_id' => 'required|integer|exists:products,id',
                'prices.*.selling_price' => 'required|numeric|min:0',
                'prices.*.wholesale_price' => 'nullable|numeric|min:0',
                'prices.*.three_piece_price' => 'nullable|numeric|min:0',
                'prices.*.six_piece_price' => 'nullable|numeric|min:0',
                'prices.*.carton_price' => 'nullable|numeric|min:0',
            ]);

            $product = $this->findProductAtAnyOutlet($user, $id);
            $outletIds = $this->outletPrices($product, $user->business_id)->pluck('product_id')->all();

            DB::transaction(function () use ($validated, $outletIds) {
                foreach ($validated['prices'] as $row) {
                    if (! in_array((int) $row['product_id'], $outletIds, true)) {
                        continue;
                    }

                    $outletProduct = Product::with('branch:id,name,is_default')
                        ->whereKey($row['product_id'])
                        ->first();

                    if (! $outletProduct) {
                        continue;
                    }

                    $updates = [
                        'selling_price' => $row['selling_price'],
                    ];

                    $branchName = $outletProduct->branch?->name ?? 'this outlet';

                    if ($outletProduct->hasCartonPricing() || $outletProduct->pieces_per_carton !== null) {
                        $isHeadOffice = (bool) ($outletProduct->branch?->is_default ?? false);
                        $threePiecePrice = array_key_exists('three_piece_price', $row)
                            ? ($row['three_piece_price'] !== null && (float) $row['three_piece_price'] > 0 ? (float) $row['three_piece_price'] : null)
                            : $outletProduct->three_piece_price;
                        $sixPiecePrice = array_key_exists('six_piece_price', $row)
                            ? ($row['six_piece_price'] !== null && (float) $row['six_piece_price'] > 0 ? (float) $row['six_piece_price'] : null)
                            : $outletProduct->six_piece_price;
                        $cartonPrice = array_key_exists('carton_price', $row)
                            ? ($row['carton_price'] !== null && (float) $row['carton_price'] > 0 ? (float) $row['carton_price'] : null)
                            : $outletProduct->carton_price;

                        if ($isHeadOffice) {
                            if ($threePiecePrice === null || (float) $threePiecePrice <= 0) {
                                throw ValidationException::withMessages([
                                    'prices' => "Enter the 3-piece price for {$outletProduct->name} at {$branchName}.",
                                ]);
                            }

                            if ($sixPiecePrice === null || (float) $sixPiecePrice <= 0) {
                                throw ValidationException::withMessages([
                                    'prices' => "Enter the 6-piece price for {$outletProduct->name} at {$branchName}.",
                                ]);
                            }

                            if ($cartonPrice === null || (float) $cartonPrice <= 0) {
                                throw ValidationException::withMessages([
                                    'prices' => "Enter the carton price for {$outletProduct->name} at {$branchName}.",
                                ]);
                            }
                        }

                        $updates['three_piece_price'] = $threePiecePrice;
                        $updates['six_piece_price'] = $sixPiecePrice;
                        $updates['carton_price'] = $cartonPrice;
                        $updates['wholesale_price'] = null;
                        $updates['unit'] = 'pcs';
                    } else {
                        // A blank or zero wholesale price means this outlet does not sell
                        // that product wholesale.
                        $updates['wholesale_price'] = ($row['wholesale_price'] ?? null) ?: null;
                        $updates['three_piece_price'] = null;
                        $updates['six_piece_price'] = null;
                        $updates['carton_price'] = null;
                    }

                    $outletProduct->update($updates);
                }
            });

            $product = $product->fresh();

            return response()->json([
                'success' => true,
                'message' => 'Prices saved for every outlet.',
                'data' => [
                    'product' => [
                        'id' => $product->id,
                        'name' => $product->name,
                    ],
                    'outlets' => $this->outletPrices($product, $user->business_id),
                ],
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
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save the branch prices.',
            ], 500);
        }
    }

    public function search(Request $request): JsonResponse
    {
        try {
            $query = $this->scopeToBranch(
                Product::with(['category:id,name'])
                    ->where('business_id', $request->user()->business_id)
                    ->where('status', 'active'),
                $request,
            );

            if ($request->filled('q')) {
                $term = $request->q;
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('sku', 'like', "%{$term}%")
                        ->orWhere('barcode', 'like', "%{$term}%");
                });
            }

            $products = $query->limit(20)
                ->get()
                ->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'selling_price' => (float) $product->selling_price,
                    'wholesale_price' => (float) $product->wholesale_price,
                    'three_piece_price' => $product->three_piece_price !== null ? (float) $product->three_piece_price : null,
                    'six_piece_price' => $product->six_piece_price !== null ? (float) $product->six_piece_price : null,
                    'carton_price' => $product->carton_price !== null ? (float) $product->carton_price : null,
                    'pieces_per_carton' => $product->pieces_per_carton !== null ? (int) $product->pieces_per_carton : null,
                    'has_carton_pricing' => $product->hasCartonPricing(),
                    'current_stock' => $product->current_stock,
                    'unit' => $product->unit,
                    'image' => $product->image ? asset('storage/'.$product->image) : null,
                    'category_name' => $product->category->name ?? null,
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Products found.',
                'data' => $products,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Search failed.',
            ], 500);
        }
    }

    public function barcode(Request $request, string $barcode): JsonResponse
    {
        try {
            $product = $this->scopeToBranch(
                Product::with(['category:id,name'])
                    ->where('business_id', $request->user()->business_id)
                    ->where(function ($q) use ($barcode) {
                        $q->where('barcode', $barcode)
                            ->orWhere('sku', $barcode);
                    }),
                $request,
            )->firstOrFail();

            return response()->json([
                'success' => true,
                'message' => 'Product found.',
                'data' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'selling_price' => (float) $product->selling_price,
                    'wholesale_price' => (float) $product->wholesale_price,
                    'three_piece_price' => $product->three_piece_price !== null ? (float) $product->three_piece_price : null,
                    'six_piece_price' => $product->six_piece_price !== null ? (float) $product->six_piece_price : null,
                    'carton_price' => $product->carton_price !== null ? (float) $product->carton_price : null,
                    'pieces_per_carton' => $product->pieces_per_carton !== null ? (int) $product->pieces_per_carton : null,
                    'has_carton_pricing' => $product->hasCartonPricing(),
                    'current_stock' => $product->current_stock,
                    'unit' => $product->unit,
                    'image' => $product->image ? asset('storage/'.$product->image) : null,
                    'category_name' => $product->category->name ?? null,
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found for this barcode.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Barcode lookup failed.',
            ], 500);
        }
    }

    public function updateStock(Request $request, int $id): JsonResponse
    {
        try {
            // Stock belongs to the outlet that holds it, so a branch can only
            // adjust its own stock and never the head office's.
            $product = $this->scopeToBranch(
                Product::where('business_id', $request->user()->business_id),
                $request,
            )->findOrFail($id);

            $validated = $request->validate([
                'quantity' => 'required|integer',
                'type' => 'required|in:adjustment,transfer_in,transfer_out,damaged,write_off',
                'reason' => 'nullable|string',
            ]);

            $previousStock = $product->current_stock;
            $newStock = $previousStock + $validated['quantity'];

            if ($newStock < 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stock cannot be negative. Current stock: '.$previousStock,
                ], 422);
            }

            DB::transaction(function () use ($product, $validated, $previousStock, $newStock) {
                $product->update([
                    'current_stock' => $newStock,
                    'stock_status' => $this->calculateStockStatus($newStock, $product->minimum_stock),
                ]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'branch_id' => $product->branch_id,
                    'user_id' => $request->user()->id,
                    'type' => $validated['type'],
                    'quantity' => $validated['quantity'],
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'reason' => $validated['reason'] ?? 'Manual stock adjustment',
                    'movement_date' => now(),
                ]);
            });

            $product->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Stock updated successfully.',
                'data' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'stock_status' => $product->stock_status,
                ],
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
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update stock.',
            ], 500);
        }
    }

    public function stockHistory(Request $request, int $id): JsonResponse
    {
        try {
            $product = $this->scopeToBranch(
                Product::where('business_id', $request->user()->business_id),
                $request,
            )->findOrFail($id);

            $movements = InventoryMovement::where('product_id', $product->id)
                ->with('user:id,name')
                ->orderBy('movement_date', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Stock history retrieved successfully.',
                'data' => $movements,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve stock history.',
            ], 500);
        }
    }

    public function lowStock(Request $request): JsonResponse
    {
        try {
            $products = $this->scopeToBranch(
                Product::with(['category:id,name', 'brand:id,name'])
                    ->where('business_id', $request->user()->business_id)
                    ->whereColumn('current_stock', '<=', 'minimum_stock')
                    ->where('current_stock', '>', 0)
                    ->orderBy('current_stock'),
                $request,
            )->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Low stock products retrieved successfully.',
                'data' => $products,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve low stock products.',
            ], 500);
        }
    }

    public function outOfStock(Request $request): JsonResponse
    {
        try {
            $products = $this->scopeToBranch(
                Product::with(['category:id,name', 'brand:id,name'])
                    ->where('business_id', $request->user()->business_id)
                    ->where('current_stock', 0)
                    ->orderBy('name'),
                $request,
            )->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Out of stock products retrieved successfully.',
                'data' => $products,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve out of stock products.',
            ], 500);
        }
    }

    /**
     * Whether the request is changing the carton price list rather than just
     * touching a product name or retail price.
     *
     * @param  array<string, mixed>  $validated
     */
    private function cartonPricingWasSubmitted(array $validated): bool
    {
        foreach (['pieces_per_carton', 'carton_cost_price', 'three_piece_price', 'six_piece_price', 'carton_price'] as $key) {
            if (array_key_exists($key, $validated)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate and normalise the optional carton pricing block.
     *
     * A carton product always stocks pieces, so its unit is forced to `pcs`.
     * Sending a 3-piece or carton price without the carton size is refused
     * rather than guessed, because guessing it would silently misprice stock.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normaliseCartonPricing(array $validated, ?Product $existing = null, bool $requireSixPiece = false): array
    {
        $piecesProvided = array_key_exists('pieces_per_carton', $validated);
        $pieces = $piecesProvided
            ? $validated['pieces_per_carton']
            : $existing?->pieces_per_carton;

        $hasCartonPrice = (! empty($validated['carton_price']) && (float) $validated['carton_price'] > 0)
            || (! empty($validated['three_piece_price']) && (float) $validated['three_piece_price'] > 0)
            || (! empty($validated['six_piece_price']) && (float) $validated['six_piece_price'] > 0)
            || (! empty($validated['carton_cost_price']) && (float) $validated['carton_cost_price'] > 0);

        $existingHasCarton = $existing !== null && $existing->hasCartonPricing();
        $clearingAllCartonPrices = array_key_exists('carton_price', $validated) && empty($validated['carton_price'])
            && (! array_key_exists('three_piece_price', $validated) || empty($validated['three_piece_price']))
            && (! array_key_exists('six_piece_price', $validated) || empty($validated['six_piece_price']));

        // If carton pricing is not being configured, treat as standard retail item
        if (! $hasCartonPrice && (! $existingHasCarton || $clearingAllCartonPrices)) {
            if (! isset($validated['cost_price']) && ($existing === null || $existing->cost_price === null)) {
                throw ValidationException::withMessages([
                    'cost_price' => 'The cost price field is required.',
                ]);
            }

            if ($pieces !== null && (int) $pieces < 1) {
                throw ValidationException::withMessages([
                    'pieces_per_carton' => 'A carton must contain at least 1 piece.',
                ]);
            }

            $validated['pieces_per_carton'] = $pieces ? (int) $pieces : null;
            $validated['three_piece_price'] = null;
            $validated['six_piece_price'] = null;
            $validated['carton_price'] = null;
            $validated['carton_cost_price'] = null;

            return $validated;
        }

        if (! $pieces) {
            throw ValidationException::withMessages([
                'pieces_per_carton' => 'Enter how many pieces are in one carton before setting the carton cost or pack/carton prices.',
            ]);
        }

        $pieces = (int) $pieces;

        if ($pieces < 1) {
            throw ValidationException::withMessages([
                'pieces_per_carton' => 'A carton must contain at least 1 piece.',
            ]);
        }

        $threePiecePrice = array_key_exists('three_piece_price', $validated)
            ? $validated['three_piece_price']
            : $existing?->three_piece_price;
        $sixPiecePrice = array_key_exists('six_piece_price', $validated)
            ? $validated['six_piece_price']
            : $existing?->six_piece_price;
        $cartonPrice = array_key_exists('carton_price', $validated)
            ? $validated['carton_price']
            : $existing?->carton_price;
        $piecePrice = array_key_exists('selling_price', $validated)
            ? $validated['selling_price']
            : $existing?->selling_price;

        $fallbackPieceCost = $validated['cost_price'] ?? $existing?->cost_price;
        $cartonCost = array_key_exists('carton_cost_price', $validated)
            ? $validated['carton_cost_price']
            : $existing?->carton_cost_price;

        // Branches can enable carton sales without re-entering a carton cost if
        // a per-piece cost is already on file; the head office sets it explicitly.
        if (($cartonCost === null || $cartonCost === '') && ! $requireSixPiece && $fallbackPieceCost !== null && $fallbackPieceCost !== '') {
            $cartonCost = round((float) $fallbackPieceCost * $pieces, 2);
        }

        $missing = [];

        if ($cartonCost === null || $cartonCost === '' || (float) $cartonCost < 0) {
            $missing['carton_cost_price'] = 'Enter the cost price for one full carton.';
        }

        if ($requireSixPiece) {
            if ($threePiecePrice === null || $threePiecePrice === '' || (float) $threePiecePrice <= 0) {
                $missing['three_piece_price'] = 'Enter the selling price for 3 pieces.';
            }

            if ($sixPiecePrice === null || $sixPiecePrice === '' || (float) $sixPiecePrice <= 0) {
                $missing['six_piece_price'] = 'Enter the selling price for 6 pieces.';
            }

            if ($cartonPrice === null || $cartonPrice === '' || (float) $cartonPrice <= 0) {
                $missing['carton_price'] = 'Enter the selling price for one full carton.';
            }
        }
        // For branches, wholesale/pack/carton prices are all optional: the
        // manager fills whichever units are available and can skip the rest.

        if ($piecePrice === null || $piecePrice === '' || (float) $piecePrice <= 0) {
            $missing['selling_price'] = 'Enter the selling price for one piece.';
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        $validated['pieces_per_carton'] = $pieces;
        $validated['carton_cost_price'] = round((float) $cartonCost, 2);
        // The piece cost is always derived from the carton cost, so a change
        // to either the carton cost or the carton size recalculates it.
        $validated['cost_price'] = round((float) $cartonCost / $pieces, 2);
        $validated['three_piece_price'] = ($threePiecePrice !== null && $threePiecePrice !== '' && (float) $threePiecePrice > 0)
            ? (float) $threePiecePrice
            : null;
        $validated['six_piece_price'] = ($sixPiecePrice !== null && $sixPiecePrice !== '' && (float) $sixPiecePrice > 0)
            ? (float) $sixPiecePrice
            : null;
        $validated['carton_price'] = ($cartonPrice !== null && $cartonPrice !== '' && (float) $cartonPrice > 0)
            ? (float) $cartonPrice
            : null;
        $validated['unit'] = 'pcs';
        // Carton products price every unit explicitly; the retail/wholesale
        // toggle only applies to legacy products.
        $validated['wholesale_price'] = null;

        return $validated;
    }

    /**
     * Stock belongs to a branch: staff only ever work with their own branch's products,
     * while business-wide administrators can target a branch with ?branch_id=.
     */
    private function findProductAtAnyOutlet(User $user, int $id): Product
    {
        return Product::with('branch:id,name,is_default')
            ->where('business_id', $user->business_id)
            ->findOrFail($id);
    }

    /**
     * Every outlet that stocks the product, matched on its name so the same
     * drink can be priced separately at the head office and at each branch.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function outletPrices(Product $product, int $businessId): Collection
    {
        return Product::with('branch:id,name,is_default')
            ->where('business_id', $businessId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($product->name)])
            ->get()
            ->sortBy(fn (Product $row) => [
                $row->branch?->is_default ? 0 : 1,
                $row->branch?->name ?? '',
            ])
            ->values()
            ->map(fn (Product $row) => [
                'product_id' => $row->id,
                'branch_id' => $row->branch_id,
                'branch_name' => $row->branch->name ?? 'Unassigned',
                'is_head_office' => (bool) ($row->branch?->is_default ?? false),
                'selling_price' => (float) $row->selling_price,
                'wholesale_price' => $row->wholesale_price !== null ? (float) $row->wholesale_price : null,
                'three_piece_price' => $row->three_piece_price !== null ? (float) $row->three_piece_price : null,
                'six_piece_price' => $row->six_piece_price !== null ? (float) $row->six_piece_price : null,
                'carton_price' => $row->carton_price !== null ? (float) $row->carton_price : null,
                'pieces_per_carton' => $row->pieces_per_carton !== null ? (int) $row->pieces_per_carton : null,
                'has_carton_pricing' => $row->hasCartonPricing(),
                'cost_price' => (float) $row->cost_price,
                'carton_cost_price' => $row->carton_cost_price !== null ? (float) $row->carton_cost_price : null,
                'cost_price_per_piece' => $row->hasCartonPricing() ? $row->costPricePerPiece() : (float) $row->cost_price,
                'cost_price_three_pieces' => $row->hasCartonPricing() ? $row->costPriceForThreePieces() : null,
                'cost_price_six_pieces' => $row->hasCartonPricing() ? $row->costPriceForSixPieces() : null,
                'current_stock' => (int) $row->current_stock,
            ]);
    }

    private function scopeToBranch(Builder $query, Request $request): Builder
    {
        $user = $request->user();

        if ($user->canViewAllBranches() && $request->filled('branch_id')) {
            return $query->where('branch_id', (int) $request->branch_id);
        }

        return $query->where('branch_id', $user->branch_id);
    }

    /**
     * Describe a product that was saved without a description, using the
     * category and brand it belongs to.
     */
    private function describeProduct(string $name, ?int $categoryId, ?int $brandId): string
    {
        $categoryName = $categoryId
            ? Category::where('id', $categoryId)->value('name')
            : null;

        $brandName = $brandId
            ? Brand::where('id', $brandId)->value('name')
            : null;

        return CatalogueDescriptions::forProduct($name, $categoryName, $brandName);
    }

    private function generateSku(string $name, ?int $categoryId): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
        $categoryPrefix = $categoryId ? str_pad($categoryId, 2, '0', STR_PAD_LEFT) : '00';
        $skuPrefix = "{$prefix}{$categoryPrefix}-";

        // Base the next number on the highest SKU already issued for this
        // prefix, not on a row count. Counting would reuse numbers after a
        // product is deleted and collide with a SKU that still exists.
        $highestSequence = Product::where('sku', 'like', "{$skuPrefix}%")
            ->pluck('sku')
            ->map(fn (string $sku): int => (int) substr($sku, strlen($skuPrefix)))
            ->max() ?? 0;

        $sequence = $highestSequence + 1;

        do {
            $sku = $skuPrefix.str_pad($sequence, 4, '0', STR_PAD_LEFT);
            $sequence++;
        } while (Product::where('sku', $sku)->exists() || Product::where('sku', $sku)->withTrashed()->exists());

        return $sku;
    }

    private function generateBarcode(): string
    {
        do {
            $barcode = (string) rand(100000000000, 999999999999);
        } while (Product::where('barcode', $barcode)->exists());

        return $barcode;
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
