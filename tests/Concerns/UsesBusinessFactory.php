<?php

namespace Tests\Concerns;

use App\Models\Branch;
use App\Models\Business;

/**
 * @deprecated No longer referenced by CashierPerformanceTest.
 *
 * The test case builds businesses with Business::factory()->create() and
 * branches with Branch::factory()->for($business)->create([...]) directly.
 */
trait UsesBusinessFactory
{
    protected function createBusinessWithDefaultBranch(): Business
    {
        $business = Business::factory()->create();
        Branch::factory()->create([
            'business_id' => $business->id,
            'name' => 'Main Store',
            'is_default' => true,
            'is_active' => true,
        ]);

        return $business;
    }
}
