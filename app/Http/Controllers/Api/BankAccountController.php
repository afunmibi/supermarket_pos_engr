<?php

namespace App\Http\Controllers\Api;

use App\Banking\BankAccounts;
use App\Banking\Banks;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Branch;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BankAccountController extends Controller
{
    /**
     * The outlets the signed-in user may see, plus the banks each one may use.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $branches = Branch::where('business_id', $user->business_id)
                ->when(! $user->canViewAllBranches(), fn ($q) => $q->whereKey($user->branch_id))
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get();

            $accounts = BankAccount::with('branch:id,name,is_default')
                ->where('business_id', $user->business_id)
                ->whereIn('branch_id', $branches->pluck('id'))
                ->orderBy('bank_name')
                ->get()
                ->map(fn (BankAccount $account) => $this->payload($account));

            return response()->json([
                'success' => true,
                'message' => 'Bank accounts retrieved successfully.',
                'data' => $accounts,
                'meta' => [
                    'banks' => Banks::ALL,
                    'branch_banks' => [Banks::MONIEPOINT],
                    'branches' => $branches->map(fn (Branch $branch) => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'is_head_office' => (bool) $branch->is_default,
                        'banks' => Banks::allowedFor((bool) $branch->is_default),
                    ])->values(),
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve bank accounts.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $validated = $request->validate([
                'branch_id' => 'required|integer',
                'bank_name' => 'required|string|max:50',
                'account_name' => 'required|string|max:255',
                'account_number' => 'nullable|string|max:30',
                'is_primary' => 'boolean',
            ]);

            $branch = Branch::where('business_id', $user->business_id)->findOrFail($validated['branch_id']);

            // A branch office may only hold the accounts of its own outlet.
            if (! $user->canViewAllBranches() && (int) $branch->id !== (int) $user->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'You can only manage the bank accounts of your own branch.',
                ], 403);
            }

            $bank = Banks::normalise($validated['bank_name']);

            if ($bank === null) {
                return $this->unknownBank();
            }

            if (! Banks::isAllowed($bank, (bool) $branch->is_default)) {
                return $this->branchBankNotAllowed($branch);
            }

            if (BankAccount::where('branch_id', $branch->id)->where('bank_name', $bank)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => "{$branch->name} already has a {$bank} account.",
                    'errors' => ['bank_name' => ["{$branch->name} already has a {$bank} account."]],
                ], 422);
            }

            $makePrimary = $request->boolean('is_primary') || ! BankAccount::where('branch_id', $branch->id)->exists();

            $account = BankAccount::create([
                'business_id' => $user->business_id,
                'branch_id' => $branch->id,
                'bank_name' => $bank,
                'account_name' => $validated['account_name'],
                'account_number' => $validated['account_number'] ?? null,
                'is_primary' => $makePrimary,
            ]);

            if ($makePrimary) {
                $this->clearOtherPrimaries($account);
            }

            $account->load('branch:id,name,is_default');

            return response()->json([
                'success' => true,
                'message' => "{$bank} account saved for {$branch->name}.",
                'data' => $this->payload($account),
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
                'message' => 'Failed to save the bank account.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();

            $account = BankAccount::with('branch:id,name,is_default')
                ->where('business_id', $user->business_id)
                ->when(! $user->canViewAllBranches(), fn ($query) => $query->where('branch_id', $user->branch_id))
                ->findOrFail($id);

            $validated = $request->validate([
                'bank_name' => 'sometimes|required|string|max:50',
                'account_name' => 'sometimes|required|string|max:255',
                'account_number' => 'nullable|string|max:30',
                'is_primary' => 'boolean',
            ]);

            if (isset($validated['bank_name'])) {
                $bank = Banks::normalise($validated['bank_name']);

                if ($bank === null) {
                    return $this->unknownBank();
                }

                if (! Banks::isAllowed($bank, (bool) $account->branch->is_default)) {
                    return $this->branchBankNotAllowed($account->branch);
                }

                if ($bank !== $account->bank_name
                    && BankAccount::where('branch_id', $account->branch_id)->where('bank_name', $bank)->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => "This branch already has a {$bank} account.",
                    ], 422);
                }

                $validated['bank_name'] = $bank;
            }

            $account->update($validated);

            if ($request->boolean('is_primary')) {
                $account->forceFill(['is_primary' => true])->save();
                $this->clearOtherPrimaries($account);
            }

            return response()->json([
                'success' => true,
                'message' => 'Bank account updated.',
                'data' => $this->payload($account->refresh()->load('branch:id,name,is_default')),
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
                'message' => 'Bank account not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update the bank account.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $account = BankAccount::with('branch:id,name,is_default')
                ->where('business_id', $request->user()->business_id)
                ->when(! $request->user()->canViewAllBranches(), fn ($query) => $query->where('branch_id', $request->user()->branch_id))
                ->findOrFail($id);

            // The branch Moniepoint account is permanent: it is put straight
            // back so a branch is never left without a place to be paid into.
            if ($account->branch && ! $account->branch->is_default && $account->bank_name === Banks::MONIEPOINT) {
                return response()->json([
                    'success' => false,
                    'message' => 'Every branch must keep its Moniepoint account. You can edit its details instead.',
                ], 422);
            }

            $account->delete();

            return response()->json([
                'success' => true,
                'message' => 'Bank account removed.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Bank account not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove the bank account.',
            ], 500);
        }
    }

    /**
     * Restore any missing Moniepoint accounts, usually after a branch was added.
     */
    public function ensure(Request $request): JsonResponse
    {
        try {
            $created = BankAccounts::ensureAll($request->user()->business_id);

            return response()->json([
                'success' => true,
                'message' => $created > 0
                    ? "{$created} Moniepoint account(s) restored."
                    : 'Every branch already has its Moniepoint account.',
                'data' => ['created' => $created],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to restore the branch accounts.',
            ], 500);
        }
    }

    private function clearOtherPrimaries(BankAccount $account): void
    {
        BankAccount::where('branch_id', $account->branch_id)
            ->whereKeyNot($account->id)
            ->update(['is_primary' => false]);
    }

    private function unknownBank(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'That bank is not on the supported list.',
            'errors' => ['bank_name' => ['Use one of: '.implode(', ', Banks::ALL).'.']],
        ], 422);
    }

    private function branchBankNotAllowed(Branch $branch): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Branch offices are paid into Moniepoint only.',
            'errors' => ['bank_name' => ["{$branch->name} can only hold a Moniepoint account."]],
        ], 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(BankAccount $account): array
    {
        return [
            'id' => $account->id,
            'branch_id' => $account->branch_id,
            'branch_name' => $account->branch->name ?? null,
            'is_head_office' => (bool) ($account->branch->is_default ?? false),
            'bank_name' => $account->bank_name,
            'account_name' => $account->account_name,
            'account_number' => $account->account_number,
            'is_primary' => (bool) $account->is_primary,
            'is_locked' => $account->bank_name === Banks::MONIEPOINT && ! (bool) ($account->branch->is_default ?? false),
            'updated_at' => $account->updated_at?->toIso8601String(),
        ];
    }
}
