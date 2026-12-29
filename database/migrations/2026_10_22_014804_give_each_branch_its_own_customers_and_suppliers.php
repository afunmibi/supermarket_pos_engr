<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Branch::query()
            ->where('is_default', false)
            ->orderBy('id')
            ->each(function (Branch $branch) {
                $headOffice = Branch::where('business_id', $branch->business_id)
                    ->where('is_default', true)
                    ->first();

                if (! $headOffice || $headOffice->id === $branch->id) {
                    return;
                }

                $this->copyCustomers($headOffice, $branch);
                $this->copySuppliers($headOffice, $branch);
            });
    }

    public function down(): void
    {
        // The copies are left in place: removing them would take the sales and
        // purchases that now point at them with them.
    }

    /**
     * Give the branch its own copy of every head office customer and move the
     * branch's own sales and payments onto that copy.
     */
    private function copyCustomers(Branch $headOffice, Branch $branch): void
    {
        Customer::where('branch_id', $headOffice->id)
            ->orderBy('id')
            ->each(function (Customer $customer) use ($branch) {
                $copy = Customer::where('branch_id', $branch->id)
                    ->where('name', $customer->name)
                    ->when(
                        $customer->phone,
                        fn ($query) => $query->where('phone', $customer->phone),
                        fn ($query) => $query->whereNull('phone'),
                    )
                    ->first();

                if (! $copy) {
                    $copy = Customer::create([
                        'business_id' => $customer->business_id,
                        'branch_id' => $branch->id,
                        'name' => $customer->name,
                        'phone' => $customer->phone,
                        'email' => $customer->email,
                        'address' => $customer->address,
                        'type' => $customer->type,
                        'opening_balance' => $customer->opening_balance,
                        'notes' => $customer->notes,
                        'status' => $customer->status,
                    ]);
                }

                Sale::withTrashed()
                    ->where('branch_id', $branch->id)
                    ->where('customer_id', $customer->id)
                    ->update(['customer_id' => $copy->id]);

                CustomerPayment::where('branch_id', $branch->id)
                    ->where('customer_id', $customer->id)
                    ->update(['customer_id' => $copy->id]);
            });
    }

    /**
     * Give the branch its own copy of every head office supplier and move the
     * branch's own purchases, payments and stock onto that copy.
     */
    private function copySuppliers(Branch $headOffice, Branch $branch): void
    {
        Supplier::where('branch_id', $headOffice->id)
            ->orderBy('id')
            ->each(function (Supplier $supplier) use ($branch) {
                $copy = Supplier::where('branch_id', $branch->id)
                    ->where('name', $supplier->name)
                    ->when(
                        $supplier->phone,
                        fn ($query) => $query->where('phone', $supplier->phone),
                        fn ($query) => $query->whereNull('phone'),
                    )
                    ->first();

                if (! $copy) {
                    $copy = Supplier::create([
                        'business_id' => $supplier->business_id,
                        'branch_id' => $branch->id,
                        'name' => $supplier->name,
                        'company' => $supplier->company,
                        'phone' => $supplier->phone,
                        'email' => $supplier->email,
                        'address' => $supplier->address,
                        'opening_balance' => $supplier->opening_balance,
                        'notes' => $supplier->notes,
                        'status' => $supplier->status,
                    ]);
                }

                Purchase::withTrashed()
                    ->where('branch_id', $branch->id)
                    ->where('supplier_id', $supplier->id)
                    ->update(['supplier_id' => $copy->id]);

                SupplierPayment::where('branch_id', $branch->id)
                    ->where('supplier_id', $supplier->id)
                    ->update(['supplier_id' => $copy->id]);

                Product::where('branch_id', $branch->id)
                    ->where('supplier_id', $supplier->id)
                    ->update(['supplier_id' => $copy->id]);
            });
    }
};
