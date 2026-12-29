<?php

namespace Database\Seeders;

use App\CatalogueDescriptions;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\SaleActivityNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Working stock per product while sales and purchases are replayed.
     *
     * @var array<int, int>
     */
    private array $stock = [];

    /**
     * Daily invoice sequence per date prefix.
     *
     * @var array<string, int>
     */
    private array $invoiceCounters = [];

    /**
     * Daily receipt sequence per date prefix.
     *
     * @var array<string, int>
     */
    private array $receiptCounters = [];

    /**
     * Sales created within the last day, used to seed admin notifications.
     *
     * @var array<int, Sale>
     */
    private array $recentSales = [];

    /**
     * Suppliers are booked per outlet, so every branch keeps its own book.
     *
     * @var Collection<int, Supplier>
     */
    private Collection $suppliers;

    /**
     * Customers belong to the outlet that serves them.
     *
     * @var Collection<int, Customer>
     */
    private Collection $customers;

    public function run(): void
    {
        if (Business::exists()) {
            $this->command?->warn('Business data already exists — skipping seeding to avoid duplicates.');

            return;
        }

        mt_srand(20261016);

        $this->createPermissionsAndRoles();

        $business = $this->createBusiness();
        $branches = $this->createBranchesWithStaff($business);

        $this->suppliers = collect();
        $this->customers = collect();

        [$categories, $brands] = $this->createCatalogue($business);
        $expenseCategories = $this->createExpenseCategories($business);

        foreach ($branches as $branch) {
            // Every outlet keeps its own book of customers and suppliers, so a
            // branch never sees another outlet's records or the head office's.
            $this->suppliers = $this->createSuppliers($business, $branch);
            $this->customers = $this->createCustomers($business, $branch);

            $products = $this->createProducts($business, $branch, $categories, $brands, $this->suppliers);

            $this->createPurchases($business, $branch, $this->suppliers, $products);
            $this->createExpenses($business, $branch, $expenseCategories);
            $this->createSales($business, $branch, $this->customers, $products);

            $this->command?->info("Seeded branch \"{$branch->name}\" with ".$products->count().' products.');
        }

        // The head office runs a small wholesale cashier operation; give it its own
        // stock and a couple of sales so the cashier-performance report actually
        // has something to show for the head-office cashier.
        $headOffice = Branch::where('code', 'HO')->first();

        if ($headOffice) {
            $this->suppliers = $this->createSuppliers($business, $headOffice);
            $this->customers = $this->createCustomers($business, $headOffice);

            $headOfficeProducts = $this->createHeadOfficeProducts($business, $headOffice, $categories, $brands, $this->suppliers);

            $this->createPurchases($business, $headOffice, $this->suppliers, $headOfficeProducts);
            $this->createExpenses($business, $headOffice, $expenseCategories);
            $this->createSales($business, $headOffice, $this->customers, $headOfficeProducts);

            $this->command?->info('Seeded head office with '.$headOfficeProducts->count().' products.');
        }

        $this->finaliseStockLevels();
        $this->createNotifications($business);
    }

    private function createPermissionsAndRoles(): void
    {
        $permissions = [
            'dashboard.view',
            'pos.access',
            'pos.process_sale',
            'sales.view',
            'sales.create',
            'sales.void',
            'sales.return',
            'products.view',
            'products.create',
            'products.edit',
            'products.delete',
            'categories.view',
            'categories.manage',
            'brands.view',
            'brands.manage',
            'inventory.view',
            'inventory.adjust',
            'inventory.view_history',
            'purchases.view',
            'purchases.create',
            'purchases.edit',
            'suppliers.view',
            'suppliers.create',
            'suppliers.edit',
            'suppliers.delete',
            'suppliers.pay',
            'customers.view',
            'customers.create',
            'customers.edit',
            'customers.delete',
            'customers.collect_debt',
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'expenses.delete',
            'cash_management.view',
            'cash_management.open_close',
            'reports.sales',
            'reports.profit',
            'reports.inventory',
            'reports.purchases',
            'reports.customers',
            'reports.suppliers',
            'reports.expenses',
            'reports.cash',
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',
            'roles.manage',
            'branches.view',
            'branches.manage',
            'todos.manage',
            'transfers.receive',
            'notifications.view',
            'chat.view',
            'chat.send',
            'settings.view',
            'settings.edit',
            'warranty.view',
            'warranty.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $roles = [
            'super_admin' => $permissions,
            'admin' => $permissions,
            'manager' => [
                'transfers.receive',
                'dashboard.view', 'pos.access', 'pos.process_sale',
                'sales.view', 'sales.create', 'sales.void', 'sales.return',
                'products.view', 'products.create', 'products.edit',
                'categories.view', 'brands.view',
                'inventory.view', 'inventory.adjust', 'inventory.view_history',
                'purchases.view', 'purchases.create', 'purchases.edit',
                'suppliers.view', 'suppliers.create', 'suppliers.edit',
                'customers.view', 'customers.create', 'customers.edit', 'customers.collect_debt',
                'expenses.view', 'expenses.create',
                'cash_management.view', 'cash_management.open_close',
                'reports.sales', 'reports.profit', 'reports.inventory',
                'reports.purchases', 'reports.customers',
                'branches.view', 'notifications.view',
                'chat.view', 'chat.send',
                'warranty.view', 'warranty.manage',
            ],
            'cashier' => [
                'transfers.receive',
                'dashboard.view', 'pos.access', 'pos.process_sale',
                'sales.view', 'sales.create',
                'products.view', 'products.create',
                'categories.view', 'brands.view',
                'customers.view', 'customers.create', 'customers.collect_debt',
                'cash_management.view', 'cash_management.open_close',
                'notifications.view',
                'chat.view', 'chat.send',
            ],
            'storekeeper' => [
                'transfers.receive',
                'dashboard.view',
                'products.view', 'products.create', 'products.edit',
                'categories.view', 'categories.manage',
                'brands.view', 'brands.manage',
                'inventory.view', 'inventory.adjust', 'inventory.view_history',
                'purchases.view', 'purchases.create', 'purchases.edit',
                'suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.pay',
                'notifications.view',
                'chat.view', 'chat.send',
            ],
            'accountant' => [
                'transfers.receive',
                'dashboard.view',
                'sales.view',
                'expenses.view', 'expenses.create', 'expenses.edit',
                'cash_management.view',
                'reports.sales', 'reports.profit', 'reports.inventory',
                'reports.purchases', 'reports.customers', 'reports.expenses', 'reports.cash',
                'customers.view', 'customers.collect_debt',
                'suppliers.view', 'suppliers.pay',
                'branches.view', 'notifications.view',
                'chat.view', 'chat.send',
            ],
        ];

        foreach ($roles as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }
    }

    private function createBusiness(): Business
    {
        $business = Business::create([
            'name' => 'Felix Drinks & Beverages',
            'address' => '12 Allen Avenue, Ikeja, Lagos, Nigeria',
            'phone' => '+234 801 234 5678',
            'email' => 'info@felixdrinks.com',
            'currency' => 'NGN',
            'currency_symbol' => '₦',
            'tax_name' => 'VAT',
            'tax_enabled' => false,
            'tax_rate' => 0,
            'low_stock_threshold' => 10,
            'allow_negative_stock' => false,
            'default_price_mode' => 'selling',
            'receipt_footer' => 'Thank you for your patronage.',
            'invoice_prefix' => 'INV-',
            'receipt_prefix' => 'RCT-',
        ]);

        User::create([
            'name' => 'Felix Admin',
            'email' => 'admin@toglamourmultidynamiccompany.com',
            'password' => Hash::make('EegbaLawa2026'),
            'business_id' => $business->id,
            'phone' => '+234 701 000 0001',
            'is_active' => true,
        ])->assignRole('admin');

        User::create([
            'name' => 'Bola Accountant',
            'email' => 'accountant@toglamourmultidynamiccompany.com',
            'password' => Hash::make('EegbaLawa2026'),
            'business_id' => $business->id,
            'phone' => '+234 701 000 0002',
            'is_active' => true,
        ])->assignRole('accountant');

        return $business;
    }

    /**
     * Every branch is created with a manager, a cashier and a storekeeper.
     *
     * @return Collection<int, Branch>
     */
    private function createBranchesWithStaff(Business $business): Collection
    {
        $definitions = [
            [
                'name' => 'Main Store',
                'code' => 'MAIN',
                'address' => '12 Allen Avenue, Ikeja, Lagos, Nigeria',
                'phone' => '+234 801 234 5678',
                'email' => 'main@felixdrinks.com',
                'is_default' => true,
                'staff' => [
                    'manager' => ['Felix Adeyemi', 'manager@felix.com', '+234 802 111 0001'],
                    'cashier' => ['Grace Uche', 'cashier@felix.com', '+234 802 111 0002'],
                    'storekeeper' => ['Musa Bello', 'storekeeper@felix.com', '+234 802 111 0003'],
                ],
            ],
            [
                'name' => 'Leme Branch 1',
                'code' => 'IKJ',
                'address' => 'Shop 24, Ikeja City Mall, Alausa, Lagos, Nigeria',
                'phone' => '+234 809 876 5432',
                'email' => 'ikeja@felixdrinks.com',
                'is_default' => false,
                'staff' => [
                    'manager' => ['Ngozi Okafor', 'leme1.manager@toglamourmultidynamiccompany.com', '+234 802 222 0001'],
                    'cashier' => ['Tunde Salami', 'ikeja.cashier@felix.com', '+234 802 222 0002'],
                    'storekeeper' => ['Hauwa Ibrahim', 'ikeja.storekeeper@felix.com', '+234 802 222 0003'],
                ],
            ],
            [
                'name' => 'Leme Branch 2',
                'code' => 'LKK',
                'address' => '15 Admiralty Way, Lekki Phase 1, Lagos, Nigeria',
                'phone' => '+234 806 543 2109',
                'email' => 'lekki@felixdrinks.com',
                'is_default' => false,
                'staff' => [
                    'manager' => ['Emeka Nwosu', 'leme2.manager@toglamourmultidynamiccompany.com', '+234 802 333 0001'],
                    'cashier' => ['Blessing Eze', 'lekki.cashier@felix.com', '+234 802 333 0002'],
                    'storekeeper' => ['Yusuf Danladi', 'lekki.storekeeper@felix.com', '+234 802 333 0003'],
                ],
            ],
            [
                'name' => 'Head Office',
                'code' => 'HO',
                'address' => '12 Allen Avenue, Ikeja, Lagos, Nigeria',
                'phone' => '+234 801 234 5678',
                'email' => 'headoffice@felixdrinks.com',
                'is_default' => false,
                'staff' => [
                    'manager' => ['Chioma Eziuzo', 'ho.manager@felix.com', '+234 802 444 0001'],
                    'cashier' => ['Ifeoma Adesanya', 'headoffice.cashier@felix.com', '+234 802 444 0002'],
                ],
            ],
        ];

        $admin = User::where('email', 'admin@felix.com')->first();

        $branches = collect();

        foreach ($definitions as $definition) {
            $branch = Branch::create([
                'business_id' => $business->id,
                'name' => $definition['name'],
                'address' => $definition['address'],
                'phone' => $definition['phone'],
                'email' => $definition['email'],
                'manager_name' => $definition['staff']['manager'][0],
                'is_default' => $definition['is_default'],
                'is_active' => true,
            ]);

            foreach ($definition['staff'] as $role => [$name, $email, $phone]) {
                User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make('EegbaLawa2026'),
                    'business_id' => $business->id,
                    'branch_id' => $branch->id,
                    'phone' => $phone,
                    'is_active' => true,
                ])->assignRole($role);
            }

            if ($definition['is_default'] && $admin) {
                $admin->update(['branch_id' => $branch->id]);
            }

            if (! isset($definition['staff']['storekeeper'])) {
                // The head office doesn't run a store; give the manager the purchase
                // permissions so the accountant can still record stock adjustments
                // without a full storekeeper account.
                $branch->users()->whereHas('roles', fn ($query) => $query->where('name', 'manager'))
                    ->first()
                    ?->assignRole('storekeeper');
            }

            $branches->push($branch);
        }

        return $branches;
    }

    /**
     * Create the head-office stock that sales at the head office draw down.
     *
     * @return Collection<int, Product>
     */
    private function createHeadOfficeProducts(Business $business, Branch $branch, Collection $categories, Collection $brands, Collection $suppliers): Collection
    {
        $storekeeper = $branch->users()->whereHas('roles', fn ($query) => $query->where('name', 'storekeeper'))->first();

        $catalogue = [
            // Head office only sells a small wholesale-facing range.
            ['Trophy Lager 60cl Bottle', 'TRP-60B', 0, 2, 1700, 2200, 120, 24, 0, 'bottle'],
            ['Trophy Lager 50cl Can', 'TRP-50C', 0, 2, 1150, 1600, 96, 24, 0, 'can'],
            ['Heineken 60cl Bottle', 'HEI-60B', 0, 0, 2000, 2800, 144, 36, 1, 'bottle'],
            ['Star Lager 60cl Bottle', 'STR-60B', 0, 0, 1750, 2300, 120, 24, 0, 'bottle'],
            ['Guinness Foreign Extra Stout 60cl', 'GNS-60B', 1, 1, 2300, 3000, 120, 24, 1, 'bottle'],
            ['Coca-Cola 50cl PET', 'COK-50P', 2, 3, 350, 500, 240, 48, 2, 'bottle'],
            ['Coca-Cola 1.5L', 'COK-15L', 2, 3, 900, 1300, 60, 12, 2, 'bottle'],
            ['Eva Water 1.5L', 'EVA-15L', 3, 3, 400, 600, 96, 24, 2, 'bottle'],
            ['Red Bull 25cl Can', 'RBL-25C', 4, 9, 1100, 1600, 48, 12, 0, 'can'],
            ["Seagram's Gin 75cl", 'SGR-75', 5, 6, 12000, 15000, 24, 6, 1, 'bottle'],
        ];

        $products = collect();

        foreach ($catalogue as $index => [$name, $sku, $categoryIndex, $brandIndex, $cost, $selling, $openingStock, $minimumStock, $supplierIndex, $unit]) {
            $categoryName = $categories[$categoryIndex]->name;
            $brandName = $brands[$brandIndex]->name;

            $product = Product::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'category_id' => $categories[$categoryIndex]->id,
                'brand_id' => $brands[$brandIndex]->id,
                'supplier_id' => $suppliers[$supplierIndex]->id,
                'name' => $name,
                'description' => CatalogueDescriptions::forProduct($name, $categoryName, $brandName),
                'sku' => $sku.'-'.$branch->id,
                'barcode' => '200'.str_pad((string) ($branch->id * 1000 + $index), 10, '0', STR_PAD_LEFT),
                'cost_price' => $cost,
                'selling_price' => $selling,
                'wholesale_price' => round($selling * 0.92, 2),
                'current_stock' => $openingStock,
                'minimum_stock' => $minimumStock,
                'unit' => $unit,
                'status' => 'active',
                'stock_status' => 'in_stock',
            ]);

            InventoryMovement::create([
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'type' => 'opening',
                'quantity' => $openingStock,
                'previous_stock' => 0,
                'new_stock' => $openingStock,
                'reference_no' => 'OPENING-'.$product->sku,
                'reason' => 'Opening stock for '.$branch->name,
                'movement_date' => now()->subDays(30)->startOfDay(),
            ]);

            $products->push($product);
        }

        return $products;
    }

    /**
     * @return array<int, Collection<int, Category>|Collection<int, Brand>>
     */
    private function createCatalogue(Business $business): array
    {
        $categoryDescriptions = CatalogueDescriptions::categories();

        $categories = collect();
        foreach (array_keys($categoryDescriptions) as $name) {
            $categories->push(Category::create([
                'business_id' => $business->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $categoryDescriptions[$name],
            ]));
        }

        $brandDescriptions = CatalogueDescriptions::brands();

        $brands = collect();
        foreach (array_keys($brandDescriptions) as $name) {
            $brands->push(Brand::create([
                'business_id' => $business->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $brandDescriptions[$name],
            ]));
        }

        return [$categories, $brands];
    }

    /**
     * @return Collection<int, ExpenseCategory>
     */
    private function createExpenseCategories(Business $business): Collection
    {
        $names = [
            'Shop Rent', 'Electricity', 'Internet', 'Transport', 'Staff Salary',
            'Generator Fuel', 'Chilling & Ice', 'Crates & Empties', 'Packaging',
            'Security', 'Miscellaneous',
        ];

        return collect($names)->map(fn (string $name) => ExpenseCategory::create([
            'business_id' => $business->id,
            'name' => $name,
            'description' => CatalogueDescriptions::forExpenseCategory($name),
        ]));
    }

    /**
     * The supplier book that belongs to one outlet.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function supplierBookFor(string $branchName): array
    {
        $books = [
            'Main Store' => [
                ['Bola Adewale', 'Bola Beverages Distribution', '+234 803 456 7890'],
                ['Emeka Nwankwo', 'Nwankwo Drinks Depot', '+234 805 678 1234'],
                ['Alhaji Sule', 'Sule & Sons Beverages', '+234 802 345 1122'],
            ],
            'Leme Branch 1' => [
                ['Yemi Ogunleye', 'Ogunleye Wholesale Ltd', '+234 803 901 2233'],
                ['Chidinma Eze', 'Eze & Daughters Trading', '+234 806 224 5566'],
                ['Bashir Lawal', 'Lawal Beverages Ikeja', '+234 802 778 9911'],
            ],
            'Leme Branch 2' => [
                ['Kelechi Obi', 'Obi Premium Drinks', '+234 805 330 4477'],
                ['Folake Ajayi', 'Ajayi Island Supplies', '+234 809 112 8855'],
                ['Ibrahim Danjuma', 'Danjuma Coastal Distribution', '+234 807 665 3322'],
            ],
            'Head Office' => [
                ['Adebayo Ojo', 'Ojo National Distributors', '+234 801 447 9900'],
                ['Nkechi Obiora', 'Obiora Group Wholesale', '+234 808 223 6611'],
                ['Sani Abubakar', 'Abubakar Beverages Ltd', '+234 804 556 7788'],
            ],
        ];

        return $books[$branchName] ?? $books['Head Office'];
    }

    /**
     * The customers that belong to one outlet.
     *
     * @return array<int, array{0: string, 1: string|null, 2: string}>
     */
    private function customerBookFor(string $branchName): array
    {
        $books = [
            'Main Store' => [
                ['Walk-in Customer', null, 'walk_in'],
                ['Oga Tunde Bar', '+234 802 345 6789', 'retail'],
                ['Mama Nkechi Cool Spot', '+234 807 654 3210', 'wholesale'],
                ['Chief Emeka Hotels', '+234 809 876 5432', 'vip'],
                ['Suya Palace Ikeja', '+234 806 543 2198', 'wholesale'],
                ['Golden Gate Events', '+234 803 222 3344', 'retail'],
                ['Ikeja Central Hotel', '+234 805 111 2233', 'vip'],
            ],
            'Leme Branch 1' => [
                ['Walk-in Customer', null, 'walk_in'],
                ['Alausa Grill House', '+234 802 556 1122', 'retail'],
                ['Mall Staff Canteen', '+234 805 889 4433', 'retail'],
                ['Kunle Adebayo', '+234 803 771 6655', 'vip'],
                ['Adaeze Nnamdi', '+234 807 224 9988', 'retail'],
                ['City Mall Food Court', '+234 809 663 4411', 'wholesale'],
                ['Bolanle Oshodi', '+234 801 332 7788', 'vip'],
            ],
            'Leme Branch 2' => [
                ['Walk-in Customer', null, 'walk_in'],
                ['Admiralty Lounge', '+234 806 441 2200', 'vip'],
                ['Bluewater Bar', '+234 802 889 6633', 'wholesale'],
                ['Chef Bola Catering', '+234 805 112 3344', 'retail'],
                ['Ifeoma Balogun', '+234 809 774 5566', 'retail'],
                ['Lekki Residents Club', '+234 803 998 4422', 'vip'],
                ['Sunrise Events Lekki', '+234 807 221 8899', 'wholesale'],
            ],
            'Head Office' => [
                ['Walk-in Customer', null, 'walk_in'],
                ['Ojo National Wholesale', '+234 801 665 2200', 'wholesale'],
                ['Obiora Retail Chain', '+234 808 334 7711', 'wholesale'],
                ['Abubakar Stores', '+234 804 887 5566', 'wholesale'],
                ['National Grocers Ltd', '+234 806 112 9900', 'wholesale'],
                ['Lagos Catering Services', '+234 802 447 3355', 'vip'],
                ['Adewumi Trading', '+234 805 663 1188', 'retail'],
            ],
        ];

        return $books[$branchName] ?? $books['Head Office'];
    }

    /**
     * Suppliers are booked per outlet, so each branch keeps its own book.
     *
     * @return Collection<int, Supplier>
     */
    private function createSuppliers(Business $business, Branch $branch): Collection
    {
        // Each outlet buys from its own distributors, so a branch never shares
        // its supplier book with another outlet or with the head office.
        $definitions = $this->supplierBookFor($branch->name);

        return collect($definitions)->map(fn (array $supplier) => Supplier::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'name' => $supplier[0],
            'company' => $supplier[1],
            'phone' => $supplier[2],
            'email' => Str::slug($supplier[1]).'@suppliers.test',
            'opening_balance' => mt_rand(0, 4) === 0 ? mt_rand(20, 150) * 1000 : 0,
            'status' => 'active',
        ]));
    }

    /**
     * Customers belong to the outlet that serves them.
     *
     * @return Collection<int, Customer>
     */
    private function createCustomers(Business $business, Branch $branch): Collection
    {
        // A branch's customers are the people and businesses near it. Every
        // outlet has its own walk-in account plus its own regulars, so the
        // names below never repeat from one branch to the next.
        $definitions = $this->customerBookFor($branch->name);

        return collect($definitions)->map(fn (array $customer) => Customer::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'name' => $customer[0],
            'phone' => $customer[1],
            'email' => $customer[1] ? Str::slug($customer[0]).'@customers.test' : null,
            'type' => $customer[2],
            'opening_balance' => $customer[2] === 'wholesale' ? mt_rand(5, 40) * 1000 : 0,
            'status' => 'active',
        ]));
    }

    /**
     * @return Collection<int, Product>
     */
    private function createProducts(
        Business $business,
        Branch $branch,
        Collection $categories,
        Collection $brands,
        Collection $suppliers,
    ): Collection {
        $catalogue = [
            // Beer
            ['Trophy Lager 60cl Bottle', 'TRP-60B', 0, 2, 1700, 2200, 120, 24, 0, 'bottle'],
            ['Trophy Lager 50cl Can', 'TRP-50C', 0, 2, 1150, 1600, 96, 24, 0, 'can'],
            ['Heineken 60cl Bottle', 'HEI-60B', 0, 0, 2000, 2800, 144, 36, 1, 'bottle'],
            ['Heineken 50cl Can', 'HEI-50C', 0, 0, 1300, 1800, 96, 24, 1, 'can'],
            ['Star Lager 60cl Bottle', 'STR-60B', 0, 0, 1750, 2300, 120, 24, 0, 'bottle'],
            ['Star Lager 50cl Can', 'STR-50C', 0, 0, 1150, 1600, 72, 24, 0, 'can'],
            ['Gulder 60cl Bottle', 'GLD-60B', 0, 0, 1700, 2200, 96, 24, 1, 'bottle'],
            ['Life Continental Lager 60cl Bottle', 'LIF-60B', 0, 0, 1650, 2100, 72, 24, 1, 'bottle'],
            ['Goldberg 60cl Bottle', 'GDB-60B', 0, 0, 1500, 2000, 100, 24, 2, 'bottle'],
            ['33 Export Lager 60cl Bottle', 'EXP-60B', 0, 0, 1500, 2000, 60, 12, 2, 'bottle'],
            ['Satzenbrau 60cl Bottle', 'SAT-60B', 0, 1, 1400, 1900, 48, 12, 2, 'bottle'],
            ['Desperados 50cl Can', 'DSP-50C', 0, 0, 2200, 3000, 36, 12, 1, 'can'],

            // Stout & Malt
            ['Guinness Foreign Extra Stout 60cl', 'GNS-60B', 1, 1, 2300, 3000, 120, 24, 1, 'bottle'],
            ['Guinness Stout 50cl Can', 'GNS-50C', 1, 1, 1500, 2000, 72, 24, 1, 'can'],
            ['Harp Lager 60cl Bottle', 'HRP-60B', 1, 1, 1650, 2100, 60, 12, 2, 'bottle'],
            ['Maltina 33cl Can', 'MLT-33C', 1, 0, 550, 800, 120, 24, 0, 'can'],
            ['Malta Guinness 33cl Can', 'MTG-33C', 1, 1, 550, 800, 120, 24, 1, 'can'],
            ['Amstel Malta 33cl Can', 'AMS-33C', 1, 0, 550, 800, 96, 24, 0, 'can'],
            ['Malta Guinness PET 60cl', 'MTG-60P', 1, 1, 500, 750, 72, 24, 1, 'bottle'],

            // Soft Drinks
            ['Coca-Cola 50cl PET', 'COK-50P', 2, 3, 350, 500, 240, 48, 2, 'bottle'],
            ['Fanta Orange 50cl PET', 'FNT-50P', 2, 3, 350, 500, 180, 36, 2, 'bottle'],
            ['Sprite 50cl PET', 'SPR-50P', 2, 3, 350, 500, 180, 36, 2, 'bottle'],
            ['Coca-Cola 1.5L', 'COK-15L', 2, 3, 900, 1300, 60, 12, 2, 'bottle'],
            ['Fanta Orange 1.5L', 'FNT-15L', 2, 3, 900, 1300, 48, 12, 2, 'bottle'],
            ['Sprite 1.5L', 'SPR-15L', 2, 3, 900, 1300, 48, 12, 2, 'bottle'],
            ['Pepsi 50cl PET', 'PEP-50P', 2, 4, 350, 500, 144, 36, 0, 'bottle'],
            ['7Up 50cl PET', 'SUP-50P', 2, 4, 350, 500, 120, 24, 0, 'bottle'],
            ['Mirinda 50cl PET', 'MIR-50P', 2, 4, 350, 500, 96, 24, 0, 'bottle'],
            ['Schweppes Chapman 33cl Can', 'SCH-33C', 2, 3, 500, 750, 72, 24, 2, 'can'],
            ['Coca-Cola 35cl Can', 'COK-35C', 2, 3, 450, 650, 96, 24, 2, 'can'],

            // Water
            ['Eva Water 75cl', 'EVA-75', 3, 3, 250, 400, 240, 48, 2, 'bottle'],
            ['Eva Water 1.5L', 'EVA-15L', 3, 3, 400, 600, 96, 24, 2, 'bottle'],
            ['Swan Water 75cl', 'SWN-75', 3, 3, 200, 350, 180, 36, 0, 'bottle'],
            ['Ragolis Water 75cl', 'RAG-75', 3, 3, 250, 400, 120, 24, 0, 'bottle'],
            ['Dispenser Water 19L Refill', 'DSP-19L', 3, 18, 1800, 2500, 30, 6, 2, 'refill'],

            // Energy Drinks
            ['Red Bull 25cl Can', 'RBL-25C', 4, 9, 1100, 1600, 48, 12, 0, 'can'],
            ['Monster Energy 50cl Can', 'MNS-50C', 4, 10, 1200, 1800, 48, 12, 0, 'can'],
            ['Bullet Energy 50cl Can', 'BLT-50C', 4, 11, 400, 600, 96, 24, 2, 'can'],

            // Wine & Spirits
            ["Seagram's Gin 75cl", 'SGR-75', 5, 6, 12000, 15000, 24, 6, 1, 'bottle'],
            ["Gordon's London Dry Gin 70cl", 'GRD-70', 5, 12, 11000, 14000, 18, 6, 1, 'bottle'],
            ['Chelsea Dry Gin 75cl', 'CHL-75', 5, 13, 8500, 11000, 24, 6, 2, 'bottle'],
            ["Lord's Dry Gin 75cl", 'LRD-75', 5, 14, 6500, 8500, 30, 6, 2, 'bottle'],
            ['Orijin Bitters 75cl', 'ORJ-75', 5, 15, 4500, 6000, 36, 12, 2, 'bottle'],

            // Bitters
            ['Action Bitters 100ml', 'ACT-100', 6, 7, 600, 900, 120, 24, 0, 'bottle'],
            ['Action Bitters 200ml', 'ACT-200', 6, 7, 1000, 1500, 96, 24, 0, 'bottle'],
            ['Alomo Bitters 200ml', 'ALO-200', 6, 8, 1200, 1800, 72, 24, 2, 'bottle'],
            ['Yoyo Bitters 200ml', 'YOY-200', 6, 16, 900, 1400, 60, 12, 2, 'bottle'],
            ['Ruzu Herbal Bitters 200ml', 'RUZ-200', 6, 17, 1400, 2000, 48, 12, 2, 'bottle'],

            // Juice & Nectar
            ['Chivita 100% Juice 1L', 'CHV-1L', 7, 5, 1800, 2500, 48, 12, 0, 'pack'],
            ['Chi Exotic 1L', 'CHX-1L', 7, 5, 1600, 2300, 36, 12, 0, 'pack'],
            ['Five Alive Citrus 1L', 'FVA-1L', 7, 3, 1500, 2200, 36, 12, 2, 'pack'],

            // Ice & Mixers
            ['Ice Block 5kg', 'ICE-5KG', 8, 18, 800, 1200, 40, 10, 0, 'bag'],
            ['Chapman Mix 1L', 'CHP-1L', 8, 3, 1200, 1800, 24, 6, 2, 'bottle'],
            ['Schweppes Tonic Water 33cl', 'TNC-33C', 8, 3, 450, 700, 48, 12, 2, 'can'],
        ];

        $products = collect();

        foreach ($catalogue as $index => [$name, $sku, $categoryIndex, $brandIndex, $cost, $selling, $openingStock, $minimumStock, $supplierIndex, $unit]) {
            $categoryName = $categories[$categoryIndex]->name;
            $brandName = $brands[$brandIndex]->name;

            $product = Product::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'category_id' => $categories[$categoryIndex]->id,
                'brand_id' => $brands[$brandIndex]->id,
                'supplier_id' => $suppliers[$supplierIndex]->id,
                'name' => $name,
                'description' => CatalogueDescriptions::forProduct($name, $categoryName, $brandName),
                'sku' => $sku.'-'.$branch->id,
                'barcode' => '200'.str_pad((string) ($branch->id * 1000 + $index), 10, '0', STR_PAD_LEFT),
                'cost_price' => $cost,
                'selling_price' => $selling,
                'wholesale_price' => round($selling * 0.92, 2),
                'current_stock' => $openingStock,
                'minimum_stock' => $minimumStock,
                'unit' => $unit,
                'status' => 'active',
                'stock_status' => 'in_stock',
            ]);

            $this->stock[$product->id] = $openingStock;

            InventoryMovement::create([
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'type' => 'opening',
                'quantity' => $openingStock,
                'previous_stock' => 0,
                'new_stock' => $openingStock,
                'reference_no' => 'OPENING-'.$product->sku,
                'reason' => 'Opening stock for '.$branch->name,
                'movement_date' => now()->subDays(30)->startOfDay(),
            ]);

            $products->push($product);
        }

        return $products;
    }

    private function createPurchases(
        Business $business,
        Branch $branch,
        Collection $suppliers,
        Collection $products,
    ): void {
        $storekeeper = $branch->users()->whereHas('roles', fn ($query) => $query->where('name', 'storekeeper'))->first();

        for ($index = 1; $index <= 3; $index++) {
            $purchaseDate = now()->subDays(27 - ($index * 7))->toDateString();
            $supplier = $suppliers->random();

            $purchase = Purchase::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'created_by' => $storekeeper?->id,
                'reference' => 'PO-'.$branch->id.'-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'invoice_number' => 'SUP-'.$branch->id.'-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'purchase_date' => $purchaseDate,
                'payment_method' => $index === 3 ? 'credit' : 'transfer',
                'status' => 'completed',
                'notes' => 'Restock delivery for '.$branch->name,
            ]);

            $subtotal = 0.0;
            $items = $products->random(mt_rand(2, 4));

            foreach ($items as $product) {
                $quantity = mt_rand(10, 40);
                $lineTotal = $quantity * (float) $product->cost_price;
                $subtotal += $lineTotal;

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'cost_price' => $product->cost_price,
                    'discount' => 0,
                    'subtotal' => $lineTotal,
                    'total' => $lineTotal,
                ]);

                $previousStock = $this->stock[$product->id];
                $newStock = $previousStock + $quantity;
                $this->stock[$product->id] = $newStock;

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'branch_id' => $branch->id,
                    'user_id' => $storekeeper?->id,
                    'type' => 'purchase',
                    'quantity' => $quantity,
                    'previous_stock' => $previousStock,
                    'new_stock' => $newStock,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'reference_no' => $purchase->reference,
                    'reason' => 'Purchase from '.$supplier->name,
                    'movement_date' => $purchaseDate.' 09:30:00',
                ]);
            }

            $amountPaid = $index === 3 ? 0 : $subtotal;

            $purchase->update([
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'amount_paid' => $amountPaid,
                'balance' => $subtotal - $amountPaid,
            ]);
        }
    }

    private function createExpenses(Business $business, Branch $branch, Collection $expenseCategories): void
    {
        $manager = $branch->users()->whereHas('roles', fn ($query) => $query->where('name', 'manager'))->first();

        $definitions = [
            ['Shop Rent', 250000, 'Monthly shop rent', 28],
            ['Electricity', 48000, 'Monthly power bill', 22],
            ['Generator Fuel', 62000, 'Diesel for generator', 15],
            ['Chilling & Ice', 45000, 'Freezer power and block ice supply', 14],
            ['Internet', 25000, 'Business internet subscription', 12],
            ['Staff Salary', 480000, 'Staff salary payout', 8],
            ['Crates & Empties', 30000, 'Crate deposit refunds to customers', 6],
            ['Packaging', 18500, 'Nylon and carton packaging', 5],
            ['Security', 35000, 'Monthly security levy', 3],
            ['Miscellaneous', 12000, 'Cleaning supplies', 0],
        ];

        foreach ($definitions as [$categoryName, $amount, $description, $daysAgo]) {
            $category = $expenseCategories->firstWhere('name', $categoryName);

            if (! $category) {
                continue;
            }

            Expense::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'expense_category_id' => $category->id,
                'created_by' => $manager?->id,
                'amount' => $amount + mt_rand(0, 40) * 100,
                'description' => $description,
                'payment_method' => mt_rand(0, 1) === 0 ? 'cash' : 'transfer',
                'expense_date' => now()->subDays($daysAgo)->toDateString(),
                'reference' => 'EXP-'.$branch->id.'-'.Str::upper(Str::random(5)),
            ]);
        }
    }

    private function createSales(
        Business $business,
        Branch $branch,
        Collection $customers,
        Collection $products,
    ): void {
        $cashier = $branch->users()->whereHas('roles', fn ($query) => $query->where('name', 'cashier'))->first();
        $creditCustomers = $customers->where('type', '!=', 'walk_in')->values();
        $walkIn = $customers->firstWhere('type', 'walk_in');

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $date = now()->subDays($daysAgo);
            $transactions = $daysAgo === 0 ? mt_rand(4, 7) : mt_rand(3, 6);

            for ($i = 0; $i < $transactions; $i++) {
                $saleDate = $date->copy()->setTime(mt_rand(8, 19), mt_rand(0, 59), mt_rand(0, 59));

                if ($saleDate->isFuture()) {
                    $saleDate = now()->subMinutes(mt_rand(5, 90));
                }

                $sale = $this->createSale($business, $branch, $cashier, $walkIn, $creditCustomers, $products, $saleDate);

                if ($sale && $daysAgo <= 1) {
                    $this->recentSales[] = $sale;
                }
            }
        }
    }

    /**
     * @param  Collection<int, Customer>  $creditCustomers
     * @param  Collection<int, Product>  $products
     */
    private function createSale(
        Business $business,
        Branch $branch,
        ?User $cashier,
        ?Customer $walkIn,
        Collection $creditCustomers,
        Collection $products,
        Carbon $saleDate,
    ): ?Sale {
        $sellable = $products->filter(fn (Product $product) => ($this->stock[$product->id] ?? 0) > 2);

        if ($sellable->isEmpty()) {
            return null;
        }

        $lineItems = $sellable->random(min(mt_rand(1, 3), $sellable->count()));
        $lines = collect();

        foreach ($lineItems as $product) {
            $available = $this->stock[$product->id];
            $quantity = min(mt_rand(1, 3), max(1, $available - 1));

            $lineTotal = $quantity * (float) $product->selling_price;
            $lineCost = $quantity * (float) $product->cost_price;

            $lines->push([
                'product' => $product,
                'quantity' => $quantity,
                'subtotal' => $lineTotal,
                'cost' => $lineCost,
                'previous_stock' => $available,
                'new_stock' => $available - $quantity,
            ]);

            $this->stock[$product->id] = $available - $quantity;
        }

        $subtotal = (float) $lines->sum('subtotal');
        $costOfGoods = (float) $lines->sum('cost');
        $discount = mt_rand(0, 5) === 0 ? (float) (intdiv((int) $subtotal, 1000) * 50) : 0.0;
        $total = $subtotal - $discount;

        $paymentRoll = mt_rand(1, 100);

        if ($paymentRoll <= 12 && $creditCustomers->isNotEmpty()) {
            $paymentStatus = 'credit';
            $amountPaid = 0.0;
            $customer = $creditCustomers->random();
        } elseif ($paymentRoll <= 22 && $creditCustomers->isNotEmpty()) {
            $paymentStatus = 'partial';
            $amountPaid = round($total / 2, 2);
            $customer = $creditCustomers->random();
        } else {
            $paymentStatus = 'paid';
            $amountPaid = $total;
            $customer = mt_rand(0, 1) === 0 ? $creditCustomers->random() : $walkIn;
        }

        $dateKey = $saleDate->format('Ymd');
        $this->invoiceCounters[$dateKey] = ($this->invoiceCounters[$dateKey] ?? 0) + 1;
        $this->receiptCounters[$dateKey] = ($this->receiptCounters[$dateKey] ?? 0) + 1;

        $invoiceNumber = 'INV-'.$dateKey.'-'.str_pad((string) $this->invoiceCounters[$dateKey], 5, '0', STR_PAD_LEFT);
        $receiptNumber = 'RCT-'.$dateKey.'-'.str_pad((string) $this->receiptCounters[$dateKey], 5, '0', STR_PAD_LEFT);

        $sale = Sale::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer?->id,
            'user_id' => $cashier?->id,
            'invoice_number' => $invoiceNumber,
            'receipt_number' => $receiptNumber,
            'sale_date' => $saleDate,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => 0,
            'total' => $total,
            'amount_paid' => $amountPaid,
            'balance' => $total - $amountPaid,
            'cost_of_goods' => $costOfGoods,
            'gross_profit' => $total - $costOfGoods,
            'status' => 'completed',
            'payment_status' => $paymentStatus,
            'cashier_name' => $cashier?->name,
        ]);

        $sale->forceFill(['created_at' => $saleDate, 'updated_at' => $saleDate])->save();

        foreach ($lines as $line) {
            /** @var Product $product */
            $product = $line['product'];

            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $line['quantity'],
                'cost_price' => $product->cost_price,
                'selling_price' => $product->selling_price,
                'discount' => 0,
                'subtotal' => $line['subtotal'],
                'total' => $line['subtotal'],
                'profit' => $line['subtotal'] - $line['cost'],
            ]);

            InventoryMovement::create([
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'user_id' => $cashier?->id,
                'type' => 'sale',
                'quantity' => -$line['quantity'],
                'previous_stock' => $line['previous_stock'],
                'new_stock' => $line['new_stock'],
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'reference_no' => $invoiceNumber,
                'reason' => "Sale ({$invoiceNumber})",
                'movement_date' => $saleDate,
            ]);
        }

        if ($amountPaid > 0) {
            SalePayment::create([
                'sale_id' => $sale->id,
                'payment_method' => $this->randomPaymentMethod(),
                'amount' => $amountPaid,
                'reference' => Str::upper(Str::random(10)),
            ]);
        }

        return $sale;
    }

    private function randomPaymentMethod(): string
    {
        $methods = ['cash', 'cash', 'cash', 'pos', 'card', 'transfer', 'moniepoint', 'opay'];

        return $methods[array_rand($methods)];
    }

    /**
     * Write the replayed stock levels back to the products and keep a few alert rows.
     */
    private function finaliseStockLevels(): void
    {
        foreach (Product::all() as $product) {
            $remaining = max(0, $this->stock[$product->id] ?? $product->current_stock);

            $product->update([
                'current_stock' => $remaining,
                'stock_status' => $remaining <= 0
                    ? 'out_of_stock'
                    : ($remaining <= $product->minimum_stock ? 'low_stock' : 'in_stock'),
            ]);
        }

        $branches = Branch::all();

        foreach ($branches as $branch) {
            $products = Product::where('branch_id', $branch->id)->orderBy('id')->get();

            /** @var Product|null $damaged */
            $damaged = $products->last();
            /** @var Product|null $lowStock */
            $lowStock = $products->count() > 1 ? $products[$products->count() - 2] : null;

            if ($damaged) {
                $previousStock = $damaged->current_stock;

                $damaged->update(['current_stock' => 0, 'stock_status' => 'out_of_stock']);

                InventoryMovement::create([
                    'product_id' => $damaged->id,
                    'branch_id' => $branch->id,
                    'type' => 'damaged',
                    'quantity' => -$previousStock,
                    'previous_stock' => $previousStock,
                    'new_stock' => 0,
                    'reference_no' => 'DMG-'.$damaged->sku,
                    'reason' => 'Damaged during display arrangement',
                    'movement_date' => now()->subDays(1)->setTime(16, 30),
                ]);
            }

            if ($lowStock) {
                $previousStock = $lowStock->current_stock;
                $target = max(1, (int) $lowStock->minimum_stock);

                $lowStock->update(['current_stock' => $target, 'stock_status' => 'low_stock']);

                InventoryMovement::create([
                    'product_id' => $lowStock->id,
                    'branch_id' => $branch->id,
                    'type' => 'adjustment',
                    'quantity' => $target - $previousStock,
                    'previous_stock' => $previousStock,
                    'new_stock' => $target,
                    'reference_no' => 'ADJ-'.$lowStock->sku,
                    'reason' => 'Physical stock count correction',
                    'movement_date' => now()->subDays(2)->setTime(18, 5),
                ]);
            }
        }
    }

    /**
     * Give the administrators a feed of the most recent branch sales.
     */
    private function createNotifications(Business $business): void
    {
        $recentSales = collect($this->recentSales)
            ->sortByDesc('sale_date')
            ->take(12)
            ->values();

        if ($recentSales->isEmpty()) {
            return;
        }

        $admins = User::where('business_id', $business->id)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['super_admin', 'admin']))
            ->get();

        $managers = User::where('business_id', $business->id)
            ->whereHas('roles', fn ($query) => $query->where('name', 'manager'))
            ->get()
            ->keyBy('branch_id');

        foreach ($recentSales as $sale) {
            $sale->loadMissing(['items', 'branch']);

            $recipients = $admins->merge($managers->get($sale->branch_id) ? [$managers->get($sale->branch_id)] : []);

            Notification::send(
                $recipients,
                SaleActivityNotification::completedSale($sale, $sale->items->count()),
            );
        }
    }
}
