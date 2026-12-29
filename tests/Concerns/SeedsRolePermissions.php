<?php

namespace Tests\Concerns;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Builds the real role/permission matrix for tests.
 *
 * The API now enforces permissions, so tests that act as an admin, cashier or
 * storekeeper must give those roles the same permissions the application
 * seeder grants them. Without this the request would be rejected with 403.
 */
trait SeedsRolePermissions
{
    /**
     * @return array<int, string>
     */
    protected function allPermissions(): array
    {
        return [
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
            'reports.cashier',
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
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rolePermissions(): array
    {
        $all = $this->allPermissions();

        return [
            'super_admin' => $all,
            'admin' => $all,
            'manager' => [
                'transfers.receive',
                'dashboard.view', 'pos.access', 'pos.process_sale',
                'sales.view', 'sales.create', 'sales.void', 'sales.return',
                'products.view', 'products.create', 'products.edit',
                'inventory.view', 'inventory.adjust', 'inventory.view_history',
                'purchases.view', 'purchases.create', 'purchases.edit',
                'suppliers.view', 'suppliers.create', 'suppliers.edit',
                'customers.view', 'customers.create', 'customers.edit', 'customers.collect_debt',
                'expenses.view', 'expenses.create',
                'cash_management.view', 'cash_management.open_close',
                'reports.sales', 'reports.profit', 'reports.inventory',
                'reports.purchases', 'reports.customers', 'reports.cashier',
                'branches.view', 'notifications.view',
                'chat.view', 'chat.send',
                'warranty.view', 'warranty.manage',
            ],
            'cashier' => [
                'transfers.receive',
                'dashboard.view', 'pos.access', 'pos.process_sale',
                'sales.view', 'sales.create',
                'products.view',
                'customers.view', 'customers.create', 'customers.collect_debt',
                'cash_management.view', 'cash_management.open_close',
                'reports.cashier',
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
                'cash_management.view',                'reports.sales', 'reports.profit', 'reports.inventory',
                'reports.purchases', 'reports.customers', 'reports.expenses', 'reports.cash', 'reports.cashier',
                'reports.cashier',
                'reports.cashier',
                'customers.view', 'customers.collect_debt',
                'suppliers.view', 'suppliers.pay',
                'branches.view', 'notifications.view',
                'chat.view', 'chat.send',
            ],
        ];
    }

    /**
     * Create every permission and the standard roles with their permissions.
     */
    protected function seedRolePermissions(): void
    {
        foreach ($this->allPermissions() as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        foreach ($this->rolePermissions() as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
