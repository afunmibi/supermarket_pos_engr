<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ExportsData;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    use ExportsData;

    public function export(Request $request): Response|StreamedResponse
    {
        $user = $request->user();
        $currency = $user->business?->currency_symbol ?: '₦';

        $query = Expense::with(['category:id,name', 'creator:id,name'])
            ->where('business_id', $user->business_id)
            ->where('branch_id', $user->branch_id);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%");
            });
        }
        if ($request->filled('expense_category_id')) {
            $query->where('expense_category_id', $request->expense_category_id);
        }
        if ($request->filled('date_from')) {
            $query->where('expense_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->where('expense_date', '<=', $request->date_to.' 23:59:59');
        }

        $expenses = $query->orderBy('expense_date', 'desc')->get();

        $export = [
            'title' => 'Expenses',
            'sections' => [
                [
                    'heading' => 'Expenses',
                    'columns' => ['Date', 'Category', 'Description', 'Method', 'Amount', 'Reference', 'By'],
                    'rows' => $expenses->map(fn ($e) => [
                        (string) $e->expense_date,
                        $e->category?->name ?? '—',
                        $e->description ?? '—',
                        ucfirst(str_replace('_', ' ', (string) $e->payment_method)),
                        $currency.number_format((float) $e->amount, 2),
                        $e->reference ?? '—',
                        $e->creator?->name ?? '—',
                    ])->all(),
                    'totals' => [
                        'Total', '', '', '',
                        $currency.number_format((float) $expenses->sum('amount'), 2),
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
            $query = Expense::with([
                'category:id,name,color',
                'creator:id,name',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%");
                });
            }

            if ($request->filled('expense_category_id')) {
                $query->where('expense_category_id', $request->expense_category_id);
            }

            if ($request->filled('payment_method')) {
                $query->where('payment_method', $request->payment_method);
            }

            if ($request->filled('date_from')) {
                $query->where('expense_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('expense_date', '<=', $request->date_to.' 23:59:59');
            }

            $expenses = $query->orderBy('expense_date', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Expenses retrieved successfully.',
                'data' => $expenses,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve expenses.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'expense_category_id' => 'required|exists:expense_categories,id',
                'amount' => 'required|numeric|min:0.01',
                'description' => 'required|string|max:1000',
                'payment_method' => 'required|string|in:cash,bank_transfer,card,pos,cheque,moniepoint,kuda,opay,palmpay,other',
                'expense_date' => 'required|date',
                'reference' => 'nullable|string|max:255',
            ]);

            $user = $request->user();

            $category = ExpenseCategory::where('business_id', $user->business_id)
                ->where('id', $validated['expense_category_id'])
                ->first();

            if (! $category) {
                return response()->json([
                    'success' => false,
                    'message' => 'Expense category not found.',
                ], 404);
            }

            $expense = Expense::create([
                'business_id' => $user->business_id,
                'branch_id' => $user->branch_id,
                'expense_category_id' => $validated['expense_category_id'],
                'created_by' => $user->id,
                'amount' => $validated['amount'],
                'description' => $validated['description'],
                'payment_method' => $validated['payment_method'],
                'expense_date' => $validated['expense_date'],
                'reference' => $validated['reference'] ?? null,
            ]);

            $expense->load([
                'category:id,name,color',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Expense created successfully.',
                'data' => $expense,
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
                'message' => 'Failed to create expense.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $expense = Expense::with([
                'category:id,name,color',
                'creator:id,name,email',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Expense retrieved successfully.',
                'data' => $expense,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Expense not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve expense.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'expense_category_id' => 'sometimes|required|exists:expense_categories,id',
                'amount' => 'sometimes|required|numeric|min:0.01',
                'description' => 'sometimes|required|string|max:1000',
                'payment_method' => 'sometimes|required|string|in:cash,bank_transfer,card,pos,cheque,other',
                'expense_date' => 'sometimes|required|date',
                'reference' => 'nullable|string|max:255',
            ]);

            $user = $request->user();

            $expense = Expense::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            if (isset($validated['expense_category_id'])) {
                $category = ExpenseCategory::where('business_id', $user->business_id)
                    ->where('id', $validated['expense_category_id'])
                    ->first();

                if (! $category) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Expense category not found.',
                    ], 404);
                }
            }

            $expense->update($validated);

            $expense->load([
                'category:id,name,color',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Expense updated successfully.',
                'data' => $expense,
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
                'message' => 'Expense not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update expense.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $expense = Expense::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->findOrFail($id);

            $expense->delete();

            return response()->json([
                'success' => true,
                'message' => 'Expense deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Expense not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete expense.',
            ], 500);
        }
    }

    public function categories(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $categories = ExpenseCategory::where('business_id', $user->business_id)
                ->orderBy('name', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Expense categories retrieved successfully.',
                'data' => $categories,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve expense categories.',
            ], 500);
        }
    }

    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $today = now()->toDateString();
            $startOfMonth = now()->startOfMonth()->toDateString();

            $todayExpenses = Expense::where('expenses.business_id', $user->business_id)
                ->where('expenses.branch_id', $user->branch_id)
                ->whereDate('expense_date', $today)
                ->sum('amount');

            $monthExpenses = Expense::where('expenses.business_id', $user->business_id)
                ->where('expenses.branch_id', $user->branch_id)
                ->whereDate('expense_date', '>=', $startOfMonth)
                ->sum('amount');

            $byCategory = Expense::where('expenses.business_id', $user->business_id)
                ->where('expenses.branch_id', $user->branch_id)
                ->whereDate('expense_date', '>=', $startOfMonth)
                ->join('expense_categories', 'expenses.expense_category_id', '=', 'expense_categories.id')
                ->selectRaw('expense_categories.id, expense_categories.name, expense_categories.color, SUM(expenses.amount) as total, COUNT(expenses.id) as count')
                ->groupBy('expense_categories.id', 'expense_categories.name', 'expense_categories.color')
                ->orderByDesc('total')
                ->get();

            $byPaymentMethod = Expense::where('expenses.business_id', $user->business_id)
                ->where('expenses.branch_id', $user->branch_id)
                ->whereDate('expense_date', '>=', $startOfMonth)
                ->selectRaw('payment_method, SUM(amount) as total, COUNT(*) as count')
                ->groupBy('payment_method')
                ->orderByDesc('total')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Expense summary retrieved successfully.',
                'data' => [
                    'today' => (float) $todayExpenses,
                    'this_month' => (float) $monthExpenses,
                    'by_category' => $byCategory,
                    'by_payment_method' => $byPaymentMethod,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve expense summary.',
            ], 500);
        }
    }
}
