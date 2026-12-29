<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * To-dos and their reminders are the administrator's own list, so they
     * need a permission of their own instead of riding on `dashboard.view`,
     * which every role holds.
     */
    public function up(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => 'todos.manage',
            'guard_name' => 'web',
        ]);

        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        // No other role may keep the list open.
        Role::whereNotIn('name', ['super_admin', 'admin'])
            ->where('guard_name', 'web')
            ->get()
            ->each(fn (Role $role) => $role->revokePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The permission is dropped with the roles that hold it.
     */
    public function down(): void
    {
        Permission::where('name', 'todos.manage')
            ->where('guard_name', 'web')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
