<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\SalePayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $currency = $request->user()->business?->currency_symbol ?: '₦';

        $query = $this->scopeToBranch(Customer::query(), $request)
            ->where('business_id', $request->user()->business_id);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->boolean('owing')) {
            $query->where(function ($q) {
                $q->where('opening_balance', '>', 0)
                    ->orWhereHas('sales', function ($sq) {
                        $sq->where('status', 'completed')
                            ->whereIn('payment_status', ['credit', 'partial'])
                            ->where('balance', '>', 0);
                    });
            });
        }

        $customers = $query->orderBy('name')->get();

        $rows = $customers->map(function ($c) use ($currency) {
            $totalPaid = $c->payments()->sum('amount');
            $outstanding = $c->outstandingBalance();

            return [
                $c->name,
                $c->type ?? 'retail',
                $c->phone ?? '—',
                $c->email ?? '—',
                $currency.number_format((float) $c->sales()->whereIn('status', ['completed', 'returned'])->sum('total'), 2),
                $currency.number_format((float) $totalPaid, 2),
                $currency.number_format((float) $outstanding, 2),
                $c->status,
            ];
        })->all();

        $export = [
            'title' => 'Customers',
            'sections' => [
                [
                    'heading' => 'Customers',
                    'columns' => ['Name', 'Type', 'Phone', 'Email', 'Total spent', 'Total paid', 'Outstanding', 'Status'],
                    'rows' => $rows,
                ],
            ],
        ];

        return $this->respondExport($request, $export);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->boolean('owing')) {
                $query->where(function ($q) {
                    $q->where('opening_balance', '>', 0)
                        ->orWhereHas('sales', function ($sq) {
                            $sq->where('status', 'completed')
                                ->whereIn('payment_status', ['credit', 'partial'])
                                ->where('balance', '>', 0);
                        });
                });
            }

            if ($request->boolean('trashed')) {
                $query->onlyTrashed();
            }

            $customers = $query->orderBy('name')
                ->paginate($request->get('per_page', 15));

            $customers->getCollection()->transform(function ($customer) {
                $customer->total_purchases = $customer->sales()
                    ->whereIn('status', ['completed', 'returned'])->sum('total');

                $customer->total_paid = $customer->payments()->sum('amount');
                $customer->outstanding_balance = $customer->outstandingBalance();

                return $customer;
            });

            return response()->json([
                'success' => true,
                'message' => 'Customers retrieved successfully.',
                'data' => $customers,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve customers.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'type' => 'nullable|string|in:walk_in,retail,wholesale,vip',
                'opening_balance' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
            ]);

            $validated['business_id'] = $request->user()->business_id;
            $validated['branch_id'] = $request->user()->branch_id;
            $validated['type'] = $validated['type'] ?? 'retail';
            $validated['opening_balance'] = $validated['opening_balance'] ?? 0;

            $customer = Customer::create($validated);

            return response()->json([
                'success' => true,
                'message' => 'Customer created successfully.',
                'data' => $customer,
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
                'message' => 'Failed to create customer.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->with(['sales' => function ($q) {
                    $q->orderBy('created_at', 'desc');
                }])
                ->with(['payments' => function ($q) {
                    $q->orderBy('created_at', 'desc');
                }])
                ->findOrFail($id);

            $customer->total_purchases = $customer->sales()
                ->whereIn('status', ['completed', 'returned'])->sum('total');

            $customer->total_paid = $customer->payments()->sum('amount');
            $customer->outstanding_balance = $customer->outstandingBalance();

            $customer->type_stats = [
                'total_sales' => $customer->sales()->where('status', 'completed')->count(),
                'total_returns' => $customer->sales()->where('status', 'returned')->count(),
                'credit_sales' => $customer->sales()
                    ->where('status', 'completed')
                    ->where('payment_status', '!=', 'paid')
                    ->count(),
                'total_spent' => $customer->total_purchases,
                'total_paid' => $customer->total_paid,
                'outstanding' => $customer->outstanding_balance,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Customer retrieved successfully.',
                'data' => $customer,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve customer.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'phone' => 'nullable|string|max:50',
                'email' => 'nullable|email|max:255',
                'address' => 'nullable|string',
                'type' => 'sometimes|string|in:walk_in,retail,wholesale,vip',
                'opening_balance' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string',
                'status' => 'sometimes|string|in:active,inactive',
            ]);

            $customer->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Customer updated successfully.',
                'data' => $customer,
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
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update customer.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            if ($customer->sales()->count() > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete customer. It has associated sales.',
                ], 422);
            }

            $customer->delete();

            return response()->json([
                'success' => true,
                'message' => 'Customer deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete customer.',
            ], 500);
        }
    }

    public function payments(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $payments = $customer->payments()
                ->with('sale')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Customer payments retrieved successfully.',
                'data' => $payments,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve customer payments.',
            ], 500);
        }
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'amount' => 'required|numeric|min:0.01',
                'payment_method' => 'required|string|in:cash,bank_transfer,card,pos,cheque,other',
                'payment_date' => 'required|date',
                'reference' => 'nullable|string|max:255',
                'notes' => 'nullable|string',
                'sale_id' => 'nullable|integer|exists:sales,id',
            ]);

            $outstanding = $customer->outstandingBalance();

            if ($validated['amount'] > $outstanding) {
                return response()->json([
                    'success' => false,
                    'message' => "Payment amount ({$validated['amount']}) exceeds outstanding balance ({$outstanding}).",
                ], 422);
            }

            $payment = DB::transaction(function () use ($validated, $customer, $request) {
                $payment = CustomerPayment::create([
                    'business_id' => $customer->business_id,
                    'branch_id' => $customer->branch_id,
                    'customer_id' => $customer->id,
                    'sale_id' => $validated['sale_id'] ?? null,
                    'created_by' => $request->user()->id,
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_method'],
                    'payment_date' => $validated['payment_date'],
                    'reference' => $validated['reference'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                $remainingAmount = $validated['amount'];

                if (! empty($validated['sale_id'])) {
                    $sale = $customer->sales()->find($validated['sale_id']);
                    if ($sale && $sale->payment_status !== 'paid') {
                        $applied = min($remainingAmount, $sale->balance);
                        SalePayment::create([
                            'sale_id' => $sale->id,
                            'customer_payment_id' => $payment->id,
                            'payment_method' => $validated['payment_method'],
                            'amount' => $applied,
                            'reference' => $validated['reference'] ?? null,
                            'notes' => $validated['notes'] ?? null,
                        ]);

                        $newAmountPaid = $sale->amount_paid + $applied;
                        $newBalance = max(0, $sale->total - $newAmountPaid);

                        $sale->update([
                            'amount_paid' => $newAmountPaid,
                            'balance' => $newBalance,
                            'payment_status' => $newBalance <= 0 ? 'paid' : 'partial',
                        ]);

                        $remainingAmount -= $applied;
                    }
                } else {
                    $unpaidSales = $customer->sales()
                        ->where('status', 'completed')
                        ->where(function ($q) {
                            $q->where('payment_status', 'credit')
                                ->orWhere('payment_status', 'partial');
                        })
                        ->orderBy('created_at', 'asc')
                        ->get();

                    foreach ($unpaidSales as $sale) {
                        if ($remainingAmount <= 0) {
                            break;
                        }

                        $applied = min($remainingAmount, $sale->balance);
                        SalePayment::create([
                            'sale_id' => $sale->id,
                            'customer_payment_id' => $payment->id,
                            'payment_method' => $validated['payment_method'],
                            'amount' => $applied,
                            'reference' => $validated['reference'] ?? null,
                            'notes' => $validated['notes'] ?? null,
                        ]);

                        $newAmountPaid = $sale->amount_paid + $applied;
                        $newBalance = max(0, $sale->total - $newAmountPaid);

                        $sale->update([
                            'amount_paid' => $newAmountPaid,
                            'balance' => $newBalance,
                            'payment_status' => $newBalance <= 0 ? 'paid' : 'partial',
                        ]);

                        $remainingAmount -= $applied;
                    }
                }

                return $payment;
            });

            $payment->load('sale');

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
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to record payment.',
            ], 500);
        }
    }

    public function salesHistory(Request $request, int $id): JsonResponse
    {
        try {
            $customer = $this->scopeToBranch(Customer::query(), $request)
                ->where('business_id', $request->user()->business_id)
                ->findOrFail($id);

            $sales = $customer->sales()
                ->with('payments')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Customer sales retrieved successfully.',
                'data' => $sales,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve customer sales.',
            ], 500);
        }
    }

    /**
     * Keep the query on the signed-in user's own outlet.
     *
     * A branch office only ever works with its own book of customers, so the
     * head office's customers and another branch's customers stay out of its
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
