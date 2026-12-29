<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login user and return token with user data.
     */
    public function login(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'email' => 'required|email',
                'password' => 'required|string|min:6',
            ]);

            $user = User::where('email', $request->email)->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                throw ValidationException::withMessages([
                    'email' => ['The provided credentials are incorrect.'],
                ]);
            }

            if ($user->is_active === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account has been deactivated. Please contact administrator.',
                ], 403);
            }

            $token = $user->createToken('auth-token')->plainTextToken;

            $user->load(['roles.permissions', 'permissions', 'branch']);

            return response()->json([
                'success' => true,
                'message' => 'Login successful.',
                'data' => [
                    'user' => $this->formatUser($user),
                    'token' => $token,
                ],
            ], 200);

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
                'message' => 'Login failed.',
            ], 500);
        }
    }

    /**
     * Logout user (revoke current token).
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Logged out successfully.',
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Logout failed.',
            ], 500);
        }
    }

    /**
     * Get authenticated user with roles and permissions.
     */
    public function user(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $user->load(['roles.permissions', 'permissions', 'branch']);

            return response()->json([
                'success' => true,
                'message' => 'User retrieved successfully.',
                'data' => [
                    'user' => $this->formatUser($user),
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve user.',
            ], 500);
        }
    }

    /**
     * Update user profile (name, email, phone, avatar).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'sometimes|string|max:255',
                'email' => 'sometimes|email|max:255|unique:users,email,'.$request->user()->id,
                'phone' => 'sometimes|string|max:20|nullable',
                'avatar' => 'sometimes|image|mimes:jpeg,png,jpg,gif,webp|max:2048|nullable',
            ]);

            $user = DB::transaction(function () use ($request) {
                $user = $request->user();
                $data = $request->only(['name', 'email', 'phone']);

                if ($request->hasFile('avatar')) {
                    if ($user->avatar && file_exists(storage_path('app/public/'.$user->avatar))) {
                        \Storage::disk('public')->delete($user->avatar);
                    }
                    $data['avatar'] = $request->file('avatar')->store('avatars', 'public');
                }

                $user->update($data);

                $user->load(['roles.permissions', 'permissions', 'branch']);

                return $user;
            });

            return response()->json([
                'success' => true,
                'message' => 'Profile updated successfully.',
                'data' => [
                    'user' => $this->formatUser($user),
                ],
            ], 200);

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
                'message' => 'Failed to update profile.',
            ], 500);
        }
    }

    /**
     * Change user password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'current_password' => 'required|string',
                'password' => 'required|string|min:8|confirmed',
            ]);

            $user = $request->user();

            if (! Hash::check($request->current_password, $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['The current password is incorrect.'],
                ]);
            }

            DB::transaction(function () use ($user, $request) {
                $user->update([
                    'password' => Hash::make($request->password),
                ]);

                $user->tokens()->delete();
            });

            $newToken = $user->createToken('auth-token')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully. Please login again.',
                'data' => [
                    'token' => $newToken,
                ],
            ], 200);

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
                'message' => 'Failed to change password.',
            ], 500);
        }
    }

    /**
     * Format user data with roles and permissions.
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar' => $user->avatar ? asset('storage/'.$user->avatar) : null,
            'is_active' => $user->is_active,
            'branch_id' => $user->branch_id,
            'branch' => $user->branch ? [
                'id' => $user->branch->id,
                'name' => $user->branch->name,
                'is_default' => (bool) $user->branch->is_default,
                // Main office permanently uses 80mm; branch outlets permanently use 58mm XPrinter.
                'receipt_paper' => $user->branch->is_default ? '80' : '58',
            ] : null,
            'receipt_paper' => $user->isMainStore() ? '80' : '58',
            'is_main_store' => $user->isMainStore(),
            // Arranging a stock transfer is a head-office job, so the flag
            // mirrors the server-side rule rather than the permission list.
            'can_transfer_stock' => $user->canManageBranches(),
            'email_verified_at' => $user->email_verified_at,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
            'roles' => $user->roles->map(fn ($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                // The UI decides which menus and pages to show from this
                // list, so every role must carry the permissions it grants.
                'permissions' => $role->permissions->map(fn ($perm) => [
                    'id' => $perm->id,
                    'name' => $perm->name,
                    'guard_name' => $perm->guard_name,
                ])->values(),
            ]),
            'permissions' => $user->permissions->map(fn ($perm) => [
                'id' => $perm->id,
                'name' => $perm->name,
                'guard_name' => $perm->guard_name,
            ])->values(),
        ];
    }
}
