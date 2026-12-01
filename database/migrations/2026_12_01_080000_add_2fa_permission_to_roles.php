<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Create permission
        $perm = Permission::firstOrCreate([
            'name' => 'use-2fa-authenticator',
            'guard_name' => 'web',
        ]);

        // 2. Assign to default executive and admin roles
        $targetRoles = Role::where(function ($q) {
            $q->where('name', 'like', '%direktur%')
              ->orWhere('name', 'like', '%presiden%')
              ->orWhere('name', 'like', '%executive%')
              ->orWhere('name', 'admin');
        })->get();

        foreach ($targetRoles as $role) {
            if (!$role->hasPermissionTo('use-2fa-authenticator')) {
                $role->givePermissionTo('use-2fa-authenticator');
            }
        }

        // Reset permission cache
        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $perm = Permission::where('name', 'use-2fa-authenticator')->first();
        if ($perm) {
            $perm->delete();
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
