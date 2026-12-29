<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalaryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Expense::with([
                'category:id,name,color,description',
                'creator:id,name',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->where('is_salary', true);

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('employee_name', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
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

            $salaries = $query->orderBy('expense_date', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Salaries retrieved successfully.',
                'data' => $salaries,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve salaries.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'employee_name' => 'required|string|max:255',
                'amount' => 'required|numeric|min:0.01',
                'expense_category_id' => 'required|exists:expense_categories,id',
                'payment_method' => 'required|string|in:'.implode(',', Expense::PAYMENT_METHODS),
                'expense_date' => 'required|date',
                'reference' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:1000',
            ]);

            $user = $request->user();

            $category = ExpenseCategory::where('business_id', $user->business_id)
                ->where('id', $validated['expense_category_id'])
                ->first();

            if (! $category) {
                return response()->json([
                    'success' => false,
                    'message' => 'Salary category not found.',
                ], 404);
            }

            $expense = Expense::create([
                'business_id' => $user->business_id,
                'branch_id' => $user->branch_id,
                'expense_category_id' => $validated['expense_category_id'],
                'created_by' => $user->id,
                'amount' => $validated['amount'],
                'description' => $this->descriptionFor($validated),
                'payment_method' => $validated['payment_method'],
                'expense_date' => $validated['expense_date'],
                'reference' => $this->referenceFor($user->business_id, $validated),
                'is_salary' => true,
                'employee_name' => $validated['employee_name'],
                'salary_notes' => $validated['notes'] ?? null,
            ]);

            $expense->load([
                'category:id,name,color,description',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Salary recorded successfully.',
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
                'message' => 'Failed to record salary.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $salary = Expense::with([
                'category:id,name,color,description',
                'creator:id,name,email',
            ])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->where('is_salary', true)
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'message' => 'Salary retrieved successfully.',
                'data' => $salary,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Salary not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve salary.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'employee_name' => 'sometimes|required|string|max:255',
                'amount' => 'sometimes|required|numeric|min:0.01',
                'expense_category_id' => 'sometimes|required|exists:expense_categories,id',
                'payment_method' => 'sometimes|required|string|in:'.implode(',', Expense::PAYMENT_METHODS),
                'expense_date' => 'sometimes|required|date',
                'reference' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:1000',
            ]);

            $user = $request->user();

            $salary = Expense::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->where('is_salary', true)
                ->findOrFail($id);

            if (isset($validated['expense_category_id'])) {
                $category = ExpenseCategory::where('business_id', $user->business_id)
                    ->where('id', $validated['expense_category_id'])
                    ->first();

                if (! $category) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Salary category not found.',
                    ], 404);
                }
            }

            $salary->update([
                'expense_category_id' => $validated['expense_category_id'] ?? $salary->expense_category_id,
                'amount' => $validated['amount'] ?? $salary->amount,
                'description' => $this->descriptionFor(array_merge($salary->toArray(), $validated)),
                'payment_method' => $validated['payment_method'] ?? $salary->payment_method,
                'expense_date' => $validated['expense_date'] ?? $salary->expense_date,
                'reference' => $validated['reference'] ?? $salary->reference,
                'employee_name' => $validated['employee_name'] ?? $salary->employee_name,
                'salary_notes' => $validated['notes'] ?? $salary->salary_notes,
            ]);

            $salary->load([
                'category:id,name,color,description',
                'creator:id,name',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Salary updated successfully.',
                'data' => $salary,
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
                'message' => 'Salary not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update salary.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $salary = Expense::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->where('is_salary', true)
                ->findOrFail($id);

            $salary->delete();

            return response()->json([
                'success' => true,
                'message' => 'Salary deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Salary not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete salary.',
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
                'message' => 'Salary categories retrieved successfully.',
                'data' => $categories,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve salary categories.',
            ], 500);
        }
    }

    private function descriptionFor(array $data): string
    {
        $employee = ($data['employee_name'] ?? '') ?: 'Staff';
        $prefix = ($data['expense_category_id'] ?? null)
            ? ($data['category'] ?? null)?->name
            : ($data['category'] ?? null)?->name;

        return $prefix
            ? "{$prefix}: {$employee}"
            : "Salary: {$employee}";
    }

    private function referenceFor(int $businessId, array $data): ?string
    {
        $explicit = $data['reference'] ?? null;
        if ($explicit) {
            return $explicit;
        }

        $sequence = (string) Str::upper(Str::random(5));
        $employeeSlug = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', ($data['employee_name'] ?? 'STAFF')));
        $shortSlug = mb_strlen($employeeSlug) > 8
            ? mb_substr($employeeSlug, 0, 8)
            : $employeeSlug;

        return "SAL-{$businessId}-{$shortSlug}-{$sequence}";
    }
}
