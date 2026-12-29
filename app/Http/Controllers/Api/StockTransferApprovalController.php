<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockTransfer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferApprovalController extends Controller
{
    /**
     * Confirm that the receiving branch has received the stock.
     *
     * Only staff at the receiving branch may confirm a delivery. The sender
     * reserves the stock on dispatch, but it stays out of the receiver's
     * catalogue until the receiver signs for it. This holds even for an
     * administrator: the branch that is meant to receive the goods is the only
     * one that can say they arrived. On confirmation the items are written into
     * the receiving branch and the transfer is marked completed.
     */
    public function confirm(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $business = Business::findOrFail($user->business_id);

        // Only the receiving branch (any role) or an admin who belongs to the
        // receiving branch may confirm. An admin at the *sending* branch cannot
        // bypass this — the branch-scope is always enforced.
        $transfer = StockTransfer::with(['items.product', 'sendingBranch', 'receivingBranch'])
            ->where('business_id', $business->id)
            ->where('receiving_branch_id', $user->branch_id)
            ->findOrFail($id);

        if (! in_array($transfer->status, ['pending_receiver', 'completed'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This transfer is not waiting for confirmation from your branch.',
            ], 422);
        }

        $receiverNote = $validated['note'] ?? null;
        $now = Carbon::now();

        DB::beginTransaction();

        try {
            // Lock the transfer so two taps on "confirm" cannot add the stock
            // twice. A repeat confirmation is a harmless no-op that returns the
            // same completed transfer.
            $transfer = StockTransfer::with(['items.product', 'sendingBranch', 'receivingBranch'])
                ->where('business_id', $business->id)
                ->where('receiving_branch_id', $user->branch_id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($transfer->status === 'completed') {
                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'This delivery was already confirmed. No stock was added again.',
                    'data' => $this->formatTransfer($transfer),
                ]);
            }

            if ($transfer->status !== 'pending_receiver') {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'This transfer is not waiting for confirmation.',
                ], 422);
            }

            foreach ($transfer->items as $item) {
                $existingProduct = Product::where('business_id', $business->id)
                    ->where('branch_id', $transfer->receiving_branch_id)
                    ->lockForUpdate()
                    ->firstOrNew([
                        'sku' => $item->sku,
                    ]);

                // Determine a safe unit, always defaulting to 'pcs' if null or empty
                $unit = ! empty($item->product?->unit)
                    ? $item->product->unit
                    : (! empty($item->unit) ? $item->unit : 'pcs');

                if (! $existingProduct->exists) {
                    $existingProduct->business_id = $business->id;
                    $existingProduct->branch_id = $transfer->receiving_branch_id;
                    $existingProduct->category_id = $item->product?->category_id;
                    $existingProduct->brand_id = $item->product?->brand_id;
                    $existingProduct->supplier_id = $item->product?->supplier_id;
                    $existingProduct->created_by = $user->id;
                    $existingProduct->name = $item->product_name ?: ($item->product?->name ?? 'Product '.$item->sku);
                    $existingProduct->description = $item->product_description ?: ($item->product?->description ?? 'Imported through stock transfer from '.($transfer->sendingBranch?->name ?? 'unknown branch'));
                    $existingProduct->sku = $item->sku;
                    $existingProduct->barcode = $item->sku;
                    $existingProduct->cost_price = $item->cost_price ?? 0;
                    $existingProduct->carton_cost_price = $item->carton_cost_price ?? $item->product?->carton_cost_price;
                    $existingProduct->selling_price = $item->selling_price ?? 0;
                    $existingProduct->wholesale_price = $item->product?->hasCartonPricing()
                        ? null
                        : ($item->selling_price ?? 0);
                    $existingProduct->three_piece_price = $item->three_piece_price ?? $item->product?->three_piece_price;
                    $existingProduct->six_piece_price = $item->six_piece_price ?? $item->product?->six_piece_price;
                    $existingProduct->carton_price = $item->carton_price ?? $item->product?->carton_price;
                    $existingProduct->pieces_per_carton = $item->pieces_per_carton ?? $item->product?->pieces_per_carton;
                    $existingProduct->current_stock = 0;
                    $existingProduct->minimum_stock = 0;
                    $existingProduct->unit = $unit;
                    $existingProduct->status = 'active';
                    $existingProduct->stock_status = 'in_stock';
                    $existingProduct->save();
                } else {
                    if (empty($existingProduct->unit)) {
                        $existingProduct->unit = $unit;
                    }
                    if ($item->product?->hasCartonPricing() && ! $existingProduct->hasCartonPricing()) {
                        // The sending outlet sells this product as pieces, packs
                        // and cartons, but the receiving outlet still has the old
                        // carton-as-stock version. Adopt the piece stock rules
                        // before the received pieces are added. Prices stay local
                        // to the receiving branch.
                        $existingProduct->update([
                            'pieces_per_carton' => $item->pieces_per_carton ?? $item->product->pieces_per_carton,
                            'carton_cost_price' => $item->carton_cost_price ?? $item->product->carton_cost_price,
                            'three_piece_price' => $item->three_piece_price ?? $item->product->three_piece_price,
                            'six_piece_price' => $item->six_piece_price ?? $item->product->six_piece_price,
                            'carton_price' => $item->carton_price ?? $item->product->carton_price,
                            'unit' => $unit,
                            'wholesale_price' => null,
                        ]);
                    }
                }

                $piecesReceived = (int) ($item->total_pieces ?: $item->quantity);
                $previousStock = (int) $existingProduct->current_stock;
                $newStock = $previousStock + $piecesReceived;

                $existingProduct->update([
                    'current_stock' => $newStock,
                    'stock_status' => $newStock <= 0
                        ? 'out_of_stock'
                        : ($newStock <= $existingProduct->minimum_stock ? 'low_stock' : 'in_stock'),
                ]);

                InventoryMovement::create([
                    'product_id' => $existingProduct->id,
                    'branch_id' => $transfer->receiving_branch_id,
                    'user_id' => $user->id,
                    'type' => 'transfer_in',
                    'quantity' => $piecesReceived,
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'reference_no' => 'TS-IN-'.$transfer->reference,
                    'reason' => 'Stock transfer received from '.($transfer->sendingBranch?->name ?? 'unknown branch'),
                    'movement_date' => $now,
                ]);
            }

            $transfer->update([
                'status' => 'completed',
                'receiver_note' => $receiverNote,
                'confirmed_by' => $user->id,
                'confirmed_at' => $now,
            ]);

            DB::commit();

            $transfer->load(['items.product', 'sendingBranch', 'receivingBranch']);

            return response()->json([
                'success' => true,
                'message' => 'Delivery confirmed. The stock has been moved into the receiving branch.',
                'data' => $this->formatTransfer($transfer),
            ]);
        } catch (ModelNotFoundException) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Transfer not found for your branch.',
            ], 404);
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
                'message' => 'The delivery could not be confirmed. Please try again.',
            ], 500);
        }
    }

    /**
     * Cancel a transfer while it is still waiting for the receiving branch.
     *
     * Only the sender who created the transfer may cancel it.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $business = Business::findOrFail($user->business_id);

        $transferQuery = StockTransfer::with(['items.product', 'sendingBranch', 'receivingBranch'])
            ->where('business_id', $business->id);

        if (! $user->hasRole('admin')) {
            $transferQuery->where('created_by_id', $user->id);
        }

        $transfer = $transferQuery->findOrFail($id);

        if (! in_array($transfer->status, ['pending_receiver', 'cancelled'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending transfers waiting for the receiving branch can be cancelled.',
            ], 422);
        }

        $now = Carbon::now();

        DB::beginTransaction();

        try {
            $transferQuery = StockTransfer::with(['items.product', 'sendingBranch', 'receivingBranch'])
                ->where('business_id', $business->id);

            if (! $user->hasRole('admin')) {
                $transferQuery->where('created_by_id', $user->id);
            }

            $transfer = $transferQuery->lockForUpdate()->findOrFail($id);

            if ($transfer->status === 'cancelled') {
                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'This transfer was already cancelled. No stock was returned again.',
                    'data' => $this->formatTransfer($transfer),
                ]);
            }

            if ($transfer->status !== 'pending_receiver') {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Only pending transfers waiting for the receiving branch can be cancelled.',
                ], 422);
            }

            foreach ($transfer->items as $item) {
                $product = Product::where('business_id', $business->id)
                    ->where('branch_id', $transfer->sending_branch_id)
                    ->where('id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    continue;
                }

                $piecesReturned = (int) ($item->total_pieces ?: $item->quantity);
                $previousStock = (int) $product->current_stock;
                $newStock = $previousStock + $piecesReturned;

                $product->update([
                    'current_stock' => $newStock,
                    'stock_status' => $newStock <= 0
                        ? 'out_of_stock'
                        : ($newStock <= $product->minimum_stock ? 'low_stock' : 'in_stock'),
                ]);

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'branch_id' => $transfer->sending_branch_id,
                    'user_id' => $user->id,
                    'type' => 'transfer_in',
                    'quantity' => $piecesReturned,
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'reference_type' => StockTransfer::class,
                    'reference_id' => $transfer->id,
                    'reference_no' => $transfer->reference,
                    'reason' => 'Stock transfer cancelled by '.$user->name,
                    'movement_date' => $now,
                ]);
            }

            $transfer->update([
                'status' => 'cancelled',
                'updated_at' => $now,
            ]);

            DB::commit();

            $transfer->load(['items.product', 'sendingBranch', 'receivingBranch']);

            return response()->json([
                'success' => true,
                'message' => 'Stock transfer cancelled.',
                'data' => $this->formatTransfer($transfer),
            ]);
        } catch (ModelNotFoundException) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Transfer not found.',
            ], 404);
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
                'message' => 'The transfer could not be cancelled. Please try again.',
            ], 500);
        }
    }

    private function formatTransfer(StockTransfer $transfer): array
    {
        return [
            'id' => $transfer->id,
            'reference' => $transfer->reference,
            'sending_branch' => [
                'id' => $transfer->sending_branch_id,
                'name' => $transfer->sendingBranch?->name,
                'code' => $transfer->sendingBranch?->code,
                'address' => $transfer->sendingBranch?->address,
            ],
            'receiving_branch' => [
                'id' => $transfer->receiving_branch_id,
                'name' => $transfer->receivingBranch?->name,
                'code' => $transfer->receivingBranch?->code,
                'address' => $transfer->receivingBranch?->address,
            ],
            'line_items' => $transfer->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'pieces_per_carton' => $item->pieces_per_carton,
                'total_pieces' => $item->total_pieces,
                'unit' => $item->unit,
                'cost_price' => (float) $item->cost_price,
                'carton_cost_price' => $item->carton_cost_price !== null ? (float) $item->carton_cost_price : null,
                'selling_price' => (float) $item->selling_price,
                'three_piece_price' => $item->three_piece_price !== null ? (float) $item->three_piece_price : null,
                'six_piece_price' => $item->six_piece_price !== null ? (float) $item->six_piece_price : null,
                'carton_price' => $item->carton_price !== null ? (float) $item->carton_price : null,
                'total_value' => (float) $item->total_value,
            ]),
            'total_value' => (float) $transfer->total_value,
            'notes' => $transfer->notes,
            'receiver_note' => $transfer->receiver_note,
            'status' => $transfer->status,
            'confirmed_by' => $transfer->confirmed_by,
            'confirmed_at' => $transfer->confirmed_at?->toIso8601String(),
            'created_at' => $transfer->created_at?->toIso8601String(),
            'updated_at' => $transfer->updated_at?->toIso8601String(),
        ];
    }
}
