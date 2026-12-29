<?php

namespace App\Banking;

use App\Models\BankAccount;
use App\Models\Branch;

/**
 * Keeps money accounts in line with the banking rules:
 *
 *  - the head office (the default branch) may hold an account with any bank;
 *  - a branch office is paid into Moniepoint only;
 *  - every branch keeps its Moniepoint account permanently, so one is created
 *    with the branch and restored if it is ever removed.
 */
class BankAccounts
{
    /**
     * Give the branch its Moniepoint account if it does not have one yet.
     */
    public static function ensureMoniepoint(Branch $branch): BankAccount
    {
        if ($branch->is_default) {
            return BankAccount::firstOrCreate(
                ['branch_id' => $branch->id, 'bank_name' => Banks::MONIEPOINT],
                [
                    'business_id' => $branch->business_id,
                    'account_name' => $branch->name,
                    'is_primary' => false,
                ],
            );
        }

        return BankAccount::firstOrCreate(
            ['branch_id' => $branch->id, 'bank_name' => Banks::MONIEPOINT],
            [
                'business_id' => $branch->business_id,
                'account_name' => $branch->name,
                'is_primary' => true,
            ],
        );
    }

    /**
     * Give every outlet in the business its required accounts and return how
     * many were created.
     */
    public static function ensureAll(?int $businessId = null): int
    {
        $query = Branch::query()->orderByDesc('is_default');

        if ($businessId !== null) {
            $query->where('business_id', $businessId);
        }

        $created = 0;

        $query->each(function (Branch $branch) use (&$created) {
            $exists = BankAccount::where('branch_id', $branch->id)
                ->where('bank_name', Banks::MONIEPOINT)
                ->exists();

            if (! $exists) {
                self::ensureMoniepoint($branch);
                $created++;
            }
        });

        // A branch office can only be paid into Moniepoint, so anything else
        // recorded against it is not a valid outlet account.
        BankAccount::whereIn('branch_id', Branch::where('is_default', false)->select('id'))
            ->where('bank_name', '!=', Banks::MONIEPOINT)
            ->delete();

        return $created;
    }
}
