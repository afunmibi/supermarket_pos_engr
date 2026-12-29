<?php

namespace App\Http\Controllers\Api;

use App\Banking\BankAccounts;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    /**
     * Staff roles a branch can be created with.
     *
     * @var array<int, string>
     */
    public const BRANCH_STAFF_ROLES = ['manager', 'cashier', 'storekeeper'];

    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $query = Branch::with([
                'users:id,name,email,phone,branch_id,is_active',
                'users.roles:id,name',
            ])
                ->withCount('products')
                ->where('business_id', $user->business_id);

            if (! $user->canViewAllBranches()) {
                $query->whereKey($user->branch_id);
            }

            if ($request->filled('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('manager_name', 'like', "%{$search}%");
                });
            }

            $branches = $query->orderByDesc('is_default')->orderBy('name')->get();

            $stats = $this->salesStats($user->business_id, $branches->pluck('id')->all());

            return response()->json([
                'success' => true,
                'message' => 'Branches retrieved successfully.',
                'data' => $branches
                    ->map(fn (Branch $branch) => $this->branchPayload($branch, $stats[$branch->id] ?? null))
                    ->values(),
                'meta' => [
                    'can_manage' => $user->canManageBranches(),
                    'business_wide' => $user->canViewAllBranches(),
                    'staff_roles' => self::BRANCH_STAFF_ROLES,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve branches.',
            ], 500);
        }
    }

    /**
     * The outlets a stock transfer can move between.
     *
     * Branch staff cannot open the branch register, but they still have to pick
     * where a delivery is going — including the head office when they send stock
     * back. This returns only each outlet's identity, never its staff or takings.
     */
    public function options(Request $request): JsonResponse
    {
        try {
            $branches = Branch::where('business_id', $request->user()->business_id)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'is_default', 'receipt_paper']);

            return response()->json([
                'success' => true,
                'message' => 'Branch options retrieved successfully.',
                'data' => $branches
                    ->map(fn (Branch $branch) => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'is_default' => (bool) $branch->is_default,
                        'receipt_paper' => $branch->is_default ? '80' : '58',
                    ])
                    ->values(),
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve branch options.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can create branches.',
                ], 403);
            }

            $validated = $request->validate([
                'name' => [
                    'required', 'string', 'max:255',
                    Rule::unique('branches', 'name')->where('business_id', $user->business_id),
                ],
                'address' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:30',
                'email' => 'nullable|email|max:255',
                'manager_name' => 'nullable|string|max:255',
                'is_default' => 'boolean',
                'is_active' => 'boolean',
                'receipt_paper' => ['nullable', 'string', Rule::in(['58', '80'])],
                'staff' => 'nullable|array',
                'staff.*.role' => ['required', 'string', 'distinct', 'exists:roles,name'],
                'staff.*.name' => 'required|string|max:255',
                'staff.*.email' => 'required|email|max:255|unique:users,email',
                'staff.*.password' => 'required|string|min:8',
                'staff.*.phone' => 'nullable|string|max:30',
            ]);

            $staff = collect($validated['staff'] ?? []);

            $invalidRoles = $staff->pluck('role')
                ->reject(fn ($role) => in_array($role, self::BRANCH_STAFF_ROLES, true));

            if ($invalidRoles->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'A branch can only be created with a manager, a cashier or a storekeeper.',
                    'errors' => [
                        'staff' => ['Allowed staff roles: '.implode(', ', self::BRANCH_STAFF_ROLES).'.'],
                    ],
                ], 422);
            }

            $branch = DB::transaction(function () use ($validated, $staff, $user) {
                $isDefault = (bool) ($validated['is_default'] ?? false);

                if ($isDefault) {
                    Branch::where('business_id', $user->business_id)->update(['is_default' => false]);
                }

                $managerName = $validated['manager_name']
                    ?? $staff->firstWhere('role', 'manager')['name']
                    ?? null;

                $branch = Branch::create([
                    'business_id' => $user->business_id,
                    'name' => $validated['name'],
                    'address' => $validated['address'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'manager_name' => $managerName,
                    'is_default' => $isDefault,
                    'is_active' => $validated['is_active'] ?? true,
                ]);

                foreach ($staff as $member) {
                    $this->createStaffAccount($member, $branch, $user->business_id);
                }

                // An outlet is paid into Moniepoint, so its account is opened
                // with the branch and can never be deleted afterwards.
                BankAccounts::ensureMoniepoint($branch);

                return $branch;
            });

            $branch->load(['users:id,name,email,phone,branch_id,is_active', 'users.roles:id,name']);
            $branch->loadCount('products');

            return response()->json([
                'success' => true,
                'message' => "Branch \"{$branch->name}\" created successfully".($staff->isNotEmpty() ? ' with '.$staff->count().' staff account(s).' : '.'),
                'data' => $this->branchPayload($branch, null),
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
                'message' => 'Failed to create branch.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $branch = $this->findBranchForUser($user, $id);

            $branch->load(['users:id,name,email,phone,branch_id,is_active', 'users.roles:id,name']);
            $branch->loadCount('products');

            $recentSales = Sale::with(['customer:id,name', 'items.product:id,name'])
                ->where('business_id', $branch->business_id)
                ->where('branch_id', $branch->id)
                ->orderByDesc('sale_date')
                ->limit(10)
                ->get()
                ->map(fn (Sale $sale) => [
                    'id' => $sale->id,
                    'receipt_number' => $sale->receipt_number,
                    'customer_name' => $sale->customer->name ?? 'Walk-in Customer',
                    'cashier_name' => $sale->cashier_name,
                    'items' => $sale->items->map(fn ($item) => [
                        'name' => $item->product->name ?? $item->product_name ?? 'Product',
                        'quantity' => (int) $item->quantity,
                    ])->values(),
                    'total' => (float) $sale->total,
                    'payment_status' => $sale->payment_status,
                    'status' => $sale->status,
                    'sale_date' => $sale->sale_date?->format('Y-m-d H:i:s'),
                ]);

            $stats = $this->salesStats($branch->business_id, [$branch->id])[$branch->id] ?? null;

            return response()->json([
                'success' => true,
                'message' => 'Branch retrieved successfully.',
                'data' => $this->branchPayload($branch, $stats) + [
                    'recent_sales' => $recentSales,
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Branch not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve branch.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can update branches.',
                ], 403);
            }

            $branch = $this->findBranchForUser($user, $id);

            $validated = $request->validate([
                'name' => [
                    'sometimes', 'required', 'string', 'max:255',
                    Rule::unique('branches', 'name')
                        ->where('business_id', $branch->business_id)
                        ->ignore($branch->id),
                ],
                'address' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:30',
                'email' => 'nullable|email|max:255',
                'manager_name' => 'nullable|string|max:255',
                'is_default' => 'boolean',
                'is_active' => 'boolean',
                'receipt_paper' => ['nullable', 'string', Rule::in(['58', '80'])],
            ]);

            DB::transaction(function () use ($branch, $validated) {
                if (($validated['is_default'] ?? false) === true) {
                    Branch::where('business_id', $branch->business_id)
                        ->whereKeyNot($branch->id)
                        ->update(['is_default' => false]);
                }

                $branch->update($validated);
            });

            $branch->refresh()->load(['users:id,name,email,phone,branch_id,is_active', 'users.roles:id,name']);
            $branch->loadCount('products');

            return response()->json([
                'success' => true,
                'message' => "Branch \"{$branch->name}\" updated successfully.",
                'data' => $this->branchPayload($branch, null),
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
                'message' => 'Branch not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update branch.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can delete branches.',
                ], 403);
            }

            $branch = $this->findBranchForUser($user, $id);

            if ($branch->is_default) {
                return response()->json([
                    'success' => false,
                    'message' => 'The default branch cannot be deleted. Set another branch as default first.',
                ], 422);
            }

            $salesCount = Sale::where('branch_id', $branch->id)->count();

            if ($salesCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete a branch with {$salesCount} recorded sale(s). Deactivate it instead.",
                ], 422);
            }

            if ($branch->users()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete a branch that still has staff accounts. Reassign the staff first.',
                ], 422);
            }

            $branch->delete();

            return response()->json([
                'success' => true,
                'message' => 'Branch deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Branch not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete branch.',
            ], 500);
        }
    }

    public function storeStaff(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->canManageBranches()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only administrators can add branch staff.',
                ], 403);
            }

            $branch = $this->findBranchForUser($user, $id);

            $validated = $request->validate([
                'role' => ['required', 'string', Rule::in(self::BRANCH_STAFF_ROLES), 'exists:roles,name'],
                'name' => 'required|string|max:255',
                'email' => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->whereNull('deleted_at'),
                ],
                'password' => 'required|string|min:8',
                'phone' => 'nullable|string|max:30',
                'is_active' => 'boolean',
            ]);

            if ($validated['role'] === 'manager' && $branch->users()->whereHas('roles', fn ($q) => $q->where('name', 'manager'))->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This branch already has a manager assigned.',
                ], 422);
            }

            $staff = DB::transaction(function () use ($validated, $branch, $user) {
                $staff = $this->createStaffAccount($validated, $branch, $user->business_id);

                if ($validated['role'] === 'manager') {
                    $branch->update(['manager_name' => $staff->name]);
                }

                return $staff;
            });

            $staff->load('roles:id,name');

            return response()->json([
                'success' => true,
                'message' => "{$validated['role']} account created for {$staff->name}.",
                'data' => [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'email' => $staff->email,
                    'phone' => $staff->phone,
                    'role' => $staff->roles->first()->name ?? $validated['role'],
                    'branch_id' => $staff->branch_id,
                    'is_active' => (bool) $staff->is_active,
                ],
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
                'message' => 'Branch not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to add branch staff.',
            ], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $member
     */
    private function createStaffAccount(array $member, Branch $branch, int $businessId): User
    {
        $staff = User::create([
            'name' => $member['name'],
            'email' => $member['email'],
            'password' => Hash::make($member['password']),
            'phone' => $member['phone'] ?? null,
            'business_id' => $businessId,
            'branch_id' => $branch->id,
            'is_active' => $member['is_active'] ?? true,
        ]);

        $staff->assignRole($member['role']);

        return $staff;
    }

    private function findBranchForUser(User $user, int $id): Branch
    {
        $query = Branch::where('business_id', $user->business_id);

        if (! $user->canViewAllBranches()) {
            $query->whereKey($user->branch_id);
        }

        return $query->findOrFail($id);
    }

    /**
     * @param  array<int, int>  $branchIds
     * @return array<int, Collection<int, mixed>>
     */
    private function salesStats(int $businessId, array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $today = now()->toDateString();

        return Sale::where('business_id', $businessId)
            ->whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->selectRaw('branch_id')
            ->selectRaw('SUM(CASE WHEN DATE(sale_date) = ? THEN total ELSE 0 END) as sales_today', [$today])
            ->selectRaw('SUM(CASE WHEN DATE(sale_date) = ? THEN 1 ELSE 0 END) as transactions_today', [$today])
            ->selectRaw('SUM(CASE WHEN DATE(sale_date) = ? THEN gross_profit ELSE 0 END) as profit_today', [$today])
            ->selectRaw('SUM(total) as sales_total')
            ->selectRaw('COUNT(*) as transactions_total')
            ->selectRaw('MAX(sale_date) as last_sale_at')
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id')
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function branchPayload(Branch $branch, mixed $stats): array
    {
        $staff = $branch->users
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'role' => $member->roles->first()->name ?? null,
                'is_active' => (bool) $member->is_active,
            ])
            ->sortBy('role')
            ->values();

        $staffByRole = collect(self::BRANCH_STAFF_ROLES)
            ->mapWithKeys(fn (string $role) => [
                $role => $staff->where('role', $role)->pluck('name')->values()->all(),
            ])
            ->all();

        return [
            'id' => $branch->id,
            'name' => $branch->name,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'manager_name' => $branch->manager_name,
            'is_default' => (bool) $branch->is_default,
            'is_active' => (bool) $branch->is_active,
            'receipt_paper' => $branch->is_default ? '80' : '58',
            'staff' => $staff,
            'staff_count' => $staff->count(),
            'staff_by_role' => $staffByRole,
            'products_count' => (int) ($branch->products_count ?? 0),
            'sales_today' => (float) ($stats->sales_today ?? 0),
            'transactions_today' => (int) ($stats->transactions_today ?? 0),
            'profit_today' => (float) ($stats->profit_today ?? 0),
            'sales_total' => (float) ($stats->sales_total ?? 0),
            'transactions_total' => (int) ($stats->transactions_total ?? 0),
            'last_sale_at' => $stats->last_sale_at ?? null,
        ];
    }
}
