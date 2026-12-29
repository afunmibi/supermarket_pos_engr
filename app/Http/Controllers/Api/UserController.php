<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = User::with(['roles:id,name', 'branch:id,name,is_default'])
                ->where('business_id', $user->business_id);

            // Staff only ever work with their own outlet, so another branch's
            // staff — and the head office's — stay out of their view.
            if (! $user->canViewAllBranches()) {
                $query->where('branch_id', $user->branch_id);
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            if ($request->filled('role')) {
                $query->whereHas('roles', function ($q) use ($request) {
                    $q->where('name', $request->role);
                });
            }

            if ($request->filled('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            if ($request->filled('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            $users = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'message' => 'Users retrieved successfully.',
                'data' => $users,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve users.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => [
                    'required',
                    'email',
                    Rule::unique('users', 'email')->whereNull('deleted_at'),
                ],
                'password' => 'required|string|min:8|confirmed',
                'phone' => 'nullable|string|max:20',
                'role' => 'required|string|exists:roles,name',
                'branch_id' => [
                    'nullable',
                    Rule::exists('branches', 'id')->where('business_id', $user->business_id),
                ],
                'is_active' => 'boolean',
            ]);

            if ($validated['role'] === 'admin' && ! $user->hasRole('admin')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only an administrator can create another administrator.',
                ], 403);
            }

            $branchId = $validated['branch_id'] ?? $user->branch_id;

            if ($validated['role'] === 'manager' && $this->branchAlreadyHasManager((int) $branchId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This branch already has a manager assigned.',
                ], 422);
            }

            $newUser = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'business_id' => $user->business_id,
                'branch_id' => $branchId,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $newUser->assignRole($validated['role']);

            if ($validated['role'] === 'manager') {
                Branch::whereKey($branchId)->update(['manager_name' => $newUser->name]);
            }

            $newUser->load(['roles:id,name', 'branch:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'User created successfully.',
                'data' => $newUser,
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
                'message' => 'Failed to create user.',
            ], 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $targetUser = User::with([
                'roles:id,name',
                'branch:id,name',
            ])
                ->where('business_id', $user->business_id)
                ->findOrFail($id);

            if (! $user->canViewAllBranches() && $targetUser->branch_id !== $user->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not found.',
                ], 404);
            }

            $recentSales = $targetUser->sales()
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get(['id', 'invoice_number', 'total', 'sale_date', 'status']);

            $recentPurchases = $targetUser->purchases()
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get(['id', 'reference', 'total', 'purchase_date', 'status']);

            $data = $targetUser->toArray();
            $data['recent_activity'] = [
                'sales' => $recentSales,
                'purchases' => $recentPurchases,
            ];

            return response()->json([
                'success' => true,
                'message' => 'User retrieved successfully.',
                'data' => $data,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve user.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $targetUser = User::where('business_id', $user->business_id)
                ->findOrFail($id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'email' => [
                    'sometimes',
                    'required',
                    'email',
                    Rule::unique('users', 'email')->ignore($id)->whereNull('deleted_at'),
                ],
                'password' => 'sometimes|string|min:8|confirmed',
                'phone' => 'nullable|string|max:20',
                'role' => 'sometimes|required|string|exists:roles,name',
                'branch_id' => [
                    'nullable',
                    Rule::exists('branches', 'id')->where('business_id', $user->business_id),
                ],
                'is_active' => 'boolean',
            ]);

            $newRole = $validated['role'] ?? null;

            if ($targetUser->is($user)) {
                if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You cannot deactivate your own account.',
                    ], 422);
                }

                if ($newRole !== null && $newRole !== $targetUser->getRoleNames()->first()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You cannot change your own role. Ask another administrator to do it.',
                    ], 422);
                }
            }

            $deactivating = array_key_exists('is_active', $validated) && ! $validated['is_active'];
            $demoting = $newRole !== null && $newRole !== 'admin';

            if (($deactivating || $demoting) && $this->isLastActiveAdmin($targetUser)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This is the only active administrator. Promote another administrator first.',
                ], 422);
            }

            if ($newRole === 'manager') {
                $managerBranchId = (int) ($validated['branch_id'] ?? $targetUser->branch_id);

                if ($this->branchAlreadyHasManager($managerBranchId, $targetUser->id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This branch already has a manager assigned.',
                    ], 422);
                }
            }

            $passwordChanged = isset($validated['password']);

            if ($passwordChanged) {
                $validated['password'] = Hash::make($validated['password']);
            }

            $previousBranchId = $targetUser->branch_id;
            $previousName = $targetUser->name;
            $wasManager = $targetUser->hasRole('manager');

            $targetUser->update($validated);

            if ($newRole !== null) {
                $targetUser->syncRoles($newRole);
            }

            // Keep each branch's manager label in step with the account.
            if ($wasManager && (isset($validated['branch_id']) || ($newRole !== null && $newRole !== 'manager'))) {
                Branch::whereKey($previousBranchId)
                    ->where('manager_name', $previousName)
                    ->update(['manager_name' => null]);
            }

            if ($targetUser->hasRole('manager')) {
                Branch::whereKey($targetUser->branch_id)
                    ->where(fn ($query) => $query
                        ->whereNull('manager_name')
                        ->orWhere('manager_name', $targetUser->name))
                    ->update(['manager_name' => $targetUser->name]);
            }

            // A fired account, or one whose password was reset by somebody
            // else, must not keep using its old sessions.
            if (! $targetUser->is_active || ($passwordChanged && ! $targetUser->is($user))) {
                $targetUser->tokens()->delete();
            }

            $targetUser->load(['roles:id,name', 'branch:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'User updated successfully.',
                'data' => $targetUser,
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
                'message' => 'User not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update user.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $targetUser = User::where('business_id', $user->business_id)
                ->findOrFail($id);

            if ($targetUser->id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot delete your own account.',
                ], 422);
            }

            // Check the staff member's whole history, not just the branch the
            // administrator happens to be standing in — deleting an account
            // that owns sales would orphan those records.
            $hasSales = $targetUser->sales()->exists();

            if ($hasSales) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete user with existing sales records. Consider deactivating the account instead.',
                ], 422);
            }

            $hasPurchases = Purchase::where('created_by', $targetUser->id)
                ->where('business_id', $user->business_id)
                ->exists();

            if ($hasPurchases) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete user with existing purchase records. Consider deactivating the account instead.',
                ], 422);
            }

            $targetUser->delete();

            return response()->json([
                'success' => true,
                'message' => 'User deleted successfully.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete user.',
            ], 500);
        }
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $targetUser = User::where('business_id', $user->business_id)
                ->findOrFail($id);

            if ($targetUser->id === $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot deactivate your own account.',
                ], 422);
            }

            if ($targetUser->is_active && $this->isLastActiveAdmin($targetUser)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This is the only active administrator. Promote another administrator first.',
                ], 422);
            }

            $targetUser->update([
                'is_active' => ! $targetUser->is_active,
            ]);

            // Deactivation is how the owner fires somebody: cut their sessions
            // immediately instead of waiting for the token to be discarded.
            if (! $targetUser->is_active) {
                $targetUser->tokens()->delete();
            }

            $status = $targetUser->is_active ? 'activated' : 'deactivated';

            return response()->json([
                'success' => true,
                'message' => "User {$status} successfully.",
                'data' => [
                    'id' => $targetUser->id,
                    'is_active' => $targetUser->is_active,
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update user status.',
            ], 500);
        }
    }

    public function roles(Request $request): JsonResponse
    {
        try {
            $roles = Role::with('permissions:id,name')
                ->orderBy('name', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Roles retrieved successfully.',
                'data' => $roles,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve roles.',
            ], 500);
        }
    }

    public function permissions(Request $request): JsonResponse
    {
        try {
            $permissions = Permission::all()
                ->groupBy(function ($permission) {
                    $parts = explode('.', $permission->name);

                    return $parts[0] ?? 'other';
                })
                ->map(function ($group, $module) {
                    return [
                        'module' => $module,
                        'permissions' => $group->map(fn ($p) => [
                            'id' => $p->id,
                            'name' => $p->name,
                        ])->values(),
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Permissions retrieved successfully.',
                'data' => $permissions,
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve permissions.',
            ], 500);
        }
    }

    /**
     * One manager per outlet, mirroring the rule the branch register enforces.
     */
    private function branchAlreadyHasManager(int $branchId, ?int $exceptUserId = null): bool
    {
        return User::where('branch_id', $branchId)
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->whereHas('roles', fn ($query) => $query->where('name', 'manager'))
            ->exists();
    }

    /**
     * The business must always keep at least one administrator who can log in.
     */
    private function isLastActiveAdmin(User $targetUser): bool
    {
        if (! $targetUser->hasRole('admin') || ! $targetUser->is_active) {
            return false;
        }

        return ! User::where('business_id', $targetUser->business_id)
            ->where('is_active', true)
            ->whereKeyNot($targetUser->id)
            ->role('admin')
            ->exists();
    }
}
