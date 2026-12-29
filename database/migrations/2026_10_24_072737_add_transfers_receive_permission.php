<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accepting a delivery is branch work, not stockkeeping work.
 *
 * Goods can arrive while the storekeeper is off the floor, so every staff role
 * may open the transfers page and accept what was sent to their own branch.
 * Raising or cancelling a transfer still needs `inventory.adjust`, and the
 * controller keeps the acceptance limited to the branch that is receiving it.
 */
return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private array $roles = ['super_admin', 'admin', 'manager', 'cashier', 'storekeeper', 'accountant'];

    public function up(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => 'transfers.receive',
            'guard_name' => 'web',
        ]);

        foreach ($this->roles as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'transfers.receive')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
