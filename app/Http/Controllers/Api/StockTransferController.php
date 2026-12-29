<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockTransferController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $currency = $user->business?->currency_symbol ?: '₦';

        $query = StockTransfer::with(['items', 'sendingBranch', 'receivingBranch', 'createdBy'])
            ->where('business_id', $user->business_id);

        if (! $user->canViewAllBranches()) {
            $query->where(function ($q) use ($user) {
                $q->where('sending_branch_id', $user->branch_id)
                    ->orWhere('receiving_branch_id', $user->branch_id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('branch_id')) {
            $branchId = (int) $request->branch_id;
            $query->where(function ($q) use ($branchId) {
                $q->where('sending_branch_id', $branchId)
                    ->orWhere('receiving_branch_id', $branchId);
            });
        }

        $transfers = $query->orderByDesc('id')->get();

        $export = [
            'title' => 'Stock Transfers',
            'sections' => [
                [
                    'heading' => 'Stock Transfers',
                    'columns' => ['Reference', 'From', 'To', 'Items', 'Value', 'Status', 'Created by', 'Date'],
                    'rows' => $transfers->map(fn ($t) => [
                        $t->reference,
                        $t->sendingBranch?->name ?? '—',
                        $t->receivingBranch?->name ?? '—',
                        $t->items->count(),
                        $currency.number_format((float) $t->total_value, 2),
                        str_replace('_', ' ', (string) $t->status),
                        $t->createdBy?->name ?? '—',
                        optional($t->created_at)->format('Y-m-d H:i'),
                    ])->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $business = Business::findOrFail($user->business_id);

        $query = StockTransfer::with(['items', 'sendingBranch', 'receivingBranch'])
            ->where('business_id', $business->id);

        // Branch staff see the deliveries that touch their own outlet; the head
        // office oversees the whole business.
        if (! $user->canViewAllBranches()) {
            $query->where(function ($q) use ($user) {
                $q->where('sending_branch_id', $user->branch_id)
                    ->orWhere('receiving_branch_id', $user->branch_id);
            });
        }

        $status = $request->query('status');
        $branchId = $request->query('branch_id');

        if ($status) {
            $query->where('status', $status);
        }

        if ($branchId) {
            $query->where(function ($q) use ($branchId) {
                $q->where('sending_branch_id', $branchId)
                    ->orWhere('receiving_branch_id', $branchId);
            });
        }

        $transfers = $query->orderByDesc('id')->get();

        return response()->json([
            'success' => true,
            'data' => $transfers->map(fn ($t) => [
                'id' => $t->id,
                'reference' => $t->reference,
                'sending_branch' => [
                    'id' => $t->sendingBranch?->id,
                    'name' => $t->sendingBranch?->name,
                    'code' => $t->sendingBranch?->code,
                    'address' => $t->sendingBranch?->address,
                ],
                'receiving_branch' => [
                    'id' => $t->receivingBranch?->id,
                    'name' => $t->receivingBranch?->name,
                    'code' => $t->receivingBranch?->code,
                    'address' => $t->receivingBranch?->address,
                ],
                'line_items' => $t->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'pieces_per_carton' => $item->pieces_per_carton,
                    'total_pieces' => $item->total_pieces,
                    'cost_price' => $item->cost_price,
                    'selling_price' => $item->selling_price,
                    'total_value' => $item->total_value,
                ]),
                'total_value' => $t->total_value,
                'status' => $t->status,
                'created_by' => [
                    'id' => $t->created_by_id,
                    'name' => $t->createdBy?->name,
                ],
                'confirmed_by' => $t->confirmed_by,
                'notes' => $t->notes,
                'created_at' => $t->created_at?->toIso8601String(),
                'confirmed_at' => $t->confirmed_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $business = Business::findOrFail($user->business_id);

        $validated = $request->validate([
            'sending_branch_id' => 'required_if:send_to_branch,true|nullable|integer',
            'receiving_branch_id' => 'required_if:send_to_branch,true|nullable|integer',
            'supplier_id' => 'nullable|integer',
            'customer_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.sku' => 'required|string|max:60',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.selling_price' => 'nullable|numeric|min:0',
            'items.*.unit' => 'nullable|string|max:30',
            'send_to_branch' => 'nullable|boolean',
        ]);

        $sendingBranchId = $validated['sending_branch_id'] ?? $user->branch_id;
        $receivingBranchId = $validated['receiving_branch_id'];

        $sendingBranch = Branch::where('business_id', $business->id)
            ->where('id', $sendingBranchId)
            ->firstOrFail();

        abort_if(empty($receivingBranchId), 422, 'Receiving branch is required when sending to a branch.');

        $receivingBranch = Branch::where('business_id', $business->id)
            ->where('id', $receivingBranchId)
            ->firstOrFail();

        $now = Carbon::now();
        $reference = $this->generateReference($business->id);

        DB::beginTransaction();

        try {
            $transfer = StockTransfer::create([
                'business_id' => $business->id,
                'reference' => $reference,
                'sending_branch_id' => $sendingBranchId,
                'receiving_branch_id' => $receivingBranchId,
                'supplier_id' => $validated['supplier_id'] ?? null,
                'customer_id' => $validated['customer_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'pending_receiver',
                'created_by_id' => $user->id,
                'created_at' => $now,
            ]);

            $stockReservation = [];
            $transferValue = 0.0;
            foreach ($validated['items'] as $itemData) {
                $product = Product::where('business_id', $business->id)
                    ->where('status', 'active')
                    ->where('branch_id', $sendingBranchId)
                    ->lockForUpdate()
                    ->findOrFail($itemData['product_id']);

                $available = (int) $product->current_stock;
                $requested = (int) $itemData['quantity'];
                $reserved = min($requested, $available);

                if ($reserved <= 0) {
                    continue;
                }

                $newStock = $available - $reserved;

                $product->update([
                    'current_stock' => $newStock,
                    'stock_status' => $newStock <= 0
                        ? 'out_of_stock'
                        : ($newStock < $product->minimum_stock ? 'low_stock' : 'in_stock'),
                ]);

                $totalValue = $reserved * (float) $itemData['cost_price'];
                $transferValue += $totalValue;

                $item = StockTransferItem::create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'sku' => $itemData['sku'],
                    'quantity' => $reserved,
                    'pieces_per_carton' => $product->pieces_per_carton,
                    'total_pieces' => $reserved,
                    'cost_price' => $itemData['cost_price'],
                    'carton_cost_price' => $product->carton_cost_price,
                    'selling_price' => $itemData['selling_price'] ?? $itemData['cost_price'],
                    'three_piece_price' => $product->three_piece_price,
                    'six_piece_price' => $product->six_piece_price,
                    'carton_price' => $product->carton_price,
                    'unit' => $product->hasCartonPricing() ? 'pcs' : ($itemData['unit'] ?? $product->unit),
                    'total_value' => $totalValue,
                    'branch_id' => $sendingBranchId,
                    'product_name' => $product->name,
                    'product_description' => $product->description,
                ]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'branch_id' => $sendingBranchId,
                    'user_id' => $user->id,
                    'type' => 'transfer_out',
                    'quantity' => $reserved,
                    'previous_stock' => $available,
                    'new_stock' => $newStock,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'reference_no' => $reference,
                    'reason' => 'Stock transfer initiated to '.$receivingBranch->name,
                    'movement_date' => $now,
                ]);
            }

            if ($transfer->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'items' => 'None of the selected products had stock available to send.',
                ]);
            }

            // The paper value of what left the building, kept on the transfer
            // so the receiving branch can check it against the packing list.
            $transfer->update(['total_value' => $transferValue]);

            DB::commit();

            $transfer->load(['items', 'sendingBranch', 'receivingBranch', 'createdBy']);

            return response()->json([
                'success' => true,
                'message' => 'Stock transfer created successfully.',
                'data' => [
                    'id' => $transfer->id,
                    'reference' => $transfer->reference,
                    'sending_branch' => [
                        'id' => $transfer->sendingBranch?->id,
                        'name' => $transfer->sendingBranch?->name,
                    ],
                    'receiving_branch' => [
                        'id' => $transfer->receivingBranch?->id,
                        'name' => $transfer->receivingBranch?->name,
                    ],
                    'line_items' => $transfer->items->map(fn ($item) => [
                        'id' => $item->id,
                        'product_name' => $item->product_name,
                        'sku' => $item->sku,
                        'quantity' => $item->quantity,
                        'pieces_per_carton' => $item->pieces_per_carton,
                        'total_pieces' => $item->total_pieces,
                        'cost_price' => $item->cost_price,
                        'selling_price' => $item->selling_price,
                        'total_value' => $item->total_value,
                    ]),
                    'total_value' => $transfer->total_value,
                    'status' => $transfer->status,
                    'created_by' => [
                        'id' => $transfer->created_by_id,
                        'name' => $user->name,
                    ],
                ],
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'The transfer could not be created. Please try again.',
            ], 500);
        }
    }

    /**
     * Transfer references follow the app's numbering style:
     * TS-20261023-00001. Scanning the day prefix keeps it unique.
     */
    private function generateReference(int $businessId): string
    {
        $datePrefix = 'TS-'.Carbon::now()->format('Ymd').'-';

        $last = StockTransfer::where('business_id', $businessId)
            ->where('reference', 'like', $datePrefix.'%')
            ->orderByDesc('reference')
            ->first();

        $nextSequence = $last ? ((int) substr($last->reference, -5)) + 1 : 1;

        return $datePrefix.str_pad((string) $nextSequence, 5, '0', STR_PAD_LEFT);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $business = Business::findOrFail($user->business_id);

        $transfer = StockTransfer::with(['items', 'sendingBranch', 'receivingBranch'])
            ->where('business_id', $business->id)
            ->when(
                ! $user->canViewAllBranches(),
                fn ($query) => $query->where(function ($q) use ($user) {
                    $q->where('sending_branch_id', $user->branch_id)
                        ->orWhere('receiving_branch_id', $user->branch_id);
                }),
            )
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $transfer->id,
                'reference' => $transfer->reference,
                'sending_branch' => [
                    'id' => $transfer->sendingBranch?->id,
                    'name' => $transfer->sendingBranch?->name,
                    'code' => $transfer->sendingBranch?->code,
                    'address' => $transfer->sendingBranch?->address,
                ],
                'receiving_branch' => [
                    'id' => $transfer->receivingBranch?->id,
                    'name' => $transfer->receivingBranch?->name,
                    'code' => $transfer->receivingBranch?->code,
                    'address' => $transfer->receivingBranch?->address,
                ],
                'line_items' => $transfer->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'pieces_per_carton' => $item->pieces_per_carton,
                    'total_pieces' => $item->total_pieces,
                    'cost_price' => $item->cost_price,
                    'selling_price' => $item->selling_price,
                    'total_value' => $item->total_value,
                ]),
                'total_value' => $transfer->total_value,
                'status' => $transfer->status,
                'created_by' => [
                    'id' => $transfer->created_by_id,
                    'name' => $transfer->createdBy?->name,
                ],
                'confirmed_by' => $transfer->confirmed_by,
                'notes' => $transfer->notes,
                'created_at' => $transfer->created_at?->toIso8601String(),
                'confirmed_at' => $transfer->confirmed_at?->toIso8601String(),
            ],
        ]);
    }
}
