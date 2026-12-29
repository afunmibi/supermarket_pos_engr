<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $currency = $request->user()->business?->currency_symbol ?: '₦';

        $query = $this->scopeToBranch(Supplier::query(), $request)
            ->where('business_id', $request->user()->business_id);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $suppliers = $query->orderBy('name')->get();

        $export = [
            'title' => 'Suppliers',
            'sections' => [
                [
                    'heading' => 'Suppliers & Vendors',
                    'columns' => ['Name', 'Company', 'Phone', 'Email', 'Purchased', 'Paid', 'Outstanding', 'Status'],
                    'rows' => $suppliers->map(function ($s) use ($currency) {
                        $purchased = (float) $s->purchases()->where('status', 'completed')->sum('total');
                        $paid = (float) $s->payments()->sum('amount');

                        return [
                            $s->name,
                            $s->company ?? '—',
                            $s->phone ?? '—',
                            $s->email ?? '—',
                            $currency.number_format($purchased, 2),
                            $currency.number_format($paid, 2),
                            $currency.number_format((float) $s->opening_balance + $purchased - $paid, 2),
                            (string) ($s->status ?? 'active'),
                        ];
                    })->all(),
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('company', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            if ($request->boolean('trashed')) {
                $query->onlyTrashed();
            }

            $suppliers = $query->orderBy('name')
                ->paginate($request->get('per_page', 15));

            $suppliers->getCollection()->transform(function ($supplier) {
                $supplier->total_purchases = $supplier->purchases()
                    ->where('status', 'completed')->sum('total');
                $supplier->total_paid = $supplier->payments()->sum('amount');
                $supplier->outstanding_balance = $supplier->opening_balance
                    + $supplier->total_purchases
                    - $supplier->total_paid;

                return $supplier;
            });

            return response()->json([
                'success' => true,
                'message' => 'Suppliers retrieved successfully.',
                'data' => $suppliers,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve suppliers.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'company' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'opening_balance' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
            ]);

            $validated['business_id'] = $request->user()->business_id;
            $validated['branch_id'] = $request->user()->branch_id;
            $validated['opening_balance'] = $validated['opening_balance'] ?? 0;

            $supplier = Supplier::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Supplier created successfully.',
                'data' => $supplier,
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
                'message' => 'Failed to create supplier.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $supplier = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->with(['purchases' => function ($q) {
                    $q->orderBy('created_at', 'desc');
                }])
                ->with(['payments' => function ($q) {
                    $q->orderBy('created_at', 'desc');
                }])
                ->findOrFail($id);

            $supplier->total_purchases = $supplier->purchases()
                ->where('status', 'completed')->sum('total');
            $supplier->total_paid = $supplier->payments()->sum('amount');
            $supplier->outstanding_balance = $supplier->opening_balance
                + $supplier->total_purchases
                - $supplier->total_paid;

            return response()->json([
                'success' => true,
                'message' => 'Supplier retrieved successfully.',
                'data' => $supplier,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve supplier.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $supplier = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'company' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'opening_balance' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
                'status' => 'sometimes|string|in:active,inactive',
            ]);

            $supplier->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Supplier updated successfully.',
                'data' => $supplier,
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
                'message' => 'Supplier not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update supplier.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $supplier = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            if ($supplier->purchases()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete supplier. It has associated purchases.',
                ], 422);
            }

            $supplier->delete();

            return response()->json([
                'success' => true,
                'message' => 'Supplier deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete supplier.',
            ], 500);
        }
    }

    public function payments(Request $request, int $id): JsonResponse
    {
        try {
            $supplier = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $payments = $supplier->payments()
                ->with('purchase')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Supplier payments retrieved successfully.',
                'data' => $payments,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve supplier payments.',
            ], 500);
        }
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        try {
            $supplier = $this->scopeToBranch(Supplier::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'amount' => 'required|numeric|min:0.01',
                'payment_method' => 'required|string|in:cash,bank_transfer,card,pos,cheque,other',
                'payment_date' => 'required|date',
                'reference' => 'nullable|string|max:255',
                'notes' => 'nullable|string',
                'purchase_id' => 'nullable|integer|exists:purchases,id',
            ]);

            $outstanding = $supplier->outstandingBalance();

            if ($validated['amount'] > $outstanding) {
                return response()->json([
                    'success' => false,
                    'message' => "Payment amount ({$validated['amount']}) exceeds outstanding balance ({$outstanding}).",
                ], 422);
            }

            $payment = DB::transaction(function () use ($validated, $supplier, $request) {
                $payment = SupplierPayment::create([
                    'business_id' => $supplier->business_id,
                    'branch_id' => $supplier->branch_id,
                    'supplier_id' => $supplier->id,
                    'purchase_id' => $validated['purchase_id'] ?? null,
                    'created_by' => $request->user()->id,
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_method'],
                    'payment_date' => $validated['payment_date'],
                    'reference' => $validated['reference'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                if (! empty($validated['purchase_id'])) {
                    $purchase = $supplier->purchases()->find($validated['purchase_id']);
                    if ($purchase) {
                        $newAmountPaid = $purchase->amount_paid + $validated['amount'];
                        $newBalance = max(0, $purchase->total - $newAmountPaid);

                        $purchase->update([
                            'amount_paid' => $newAmountPaid,
                            'balance' => $newBalance,
                            'status' => $newBalance <= 0 ? 'completed' : 'pending',
                        ]);
                    }
                }

                return $payment;
            });

            $payment->load('purchase');

            return response()->json([
                'success' => true,
                'message' => 'Payment recorded successfully.',
                'data' => $payment,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Supplier not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to record payment.',
            ], 500);
        }
    }

    /**
     * Keep the query on the signed-in user's own outlet.
     *
     * A branch office only ever works with its own book of suppliers, so the
     * head office's suppliers and another branch's suppliers stay out of its
     * view. An administrator may look at another outlet's book by asking for
     * it with `?branch_id=`.
     */
    private function scopeToBranch(Builder $query, Request $request): Builder
    {
        $user = $request->user();
        $branchId = $user->branchScope(
            $request->filled('branch_id') ? (int) $request->branch_id : null
        );

        return $branchId === null ? $query : $query->where('branch_id', $branchId);
    }
}
