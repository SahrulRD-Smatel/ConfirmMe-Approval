<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\DB;

class FixPermissions extends Command
{
    protected $signature = 'app:fix-permissions {--dry-run : Show what would be changed without making changes}';

    protected $description = 'Verify existing role guards, base permissions, active user assignments, and reset Spatie cache without recreating deleted roles';

    /**
     * Base permissions expected for non-admin active roles.
     */
    private array $basePermissions = [
        'view-document',
        'create-document',
        'edit-document',
        'delete-document',
        'submit-document',
    ];

    /**
     * Permissions checked for roles that already act as approvers.
     */
    private array $approverPermissions = [
        'approve-document',
        'reject-document',
    ];

    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->info('DRY RUN MODE - No changes will be made');
            $this->line('');
        }

        $this->verifyPermissions($isDryRun);
        $this->checkGuardConsistency();
        $this->checkUserRoleAssignments();

        if (!$isDryRun) {
            $this->resetCache();
        }

        $this->line('');
        $this->info('Permission check complete!');

        return Command::SUCCESS;
    }

    private function verifyPermissions(bool $isDryRun): void
    {
        $this->line('');
        $this->info('Step 1: Verifying existing role permissions (preserving custom names & casing)...');

        $roles = Role::with('permissions')->orderBy('name')->get();

        foreach ($roles as $role) {
            // Check guard
            if ($role->guard_name !== 'web') {
                $this->warn("   Role '{$role->name}' has guard '{$role->guard_name}', expected 'web'");
                if (!$isDryRun) {
                    $role->update(['guard_name' => 'web']);
                    $this->info("   Fixed guard for role: {$role->name}");
                }
            }

            if (strtolower($role->name) === 'admin') {
                $this->line("   {$role->name}: system admin role preserved (" . $role->permissions->count() . ' perms)');
                continue;
            }

            $rolePermNames = $role->permissions->pluck('name')->all();
            $missingPerms = [];
            foreach ($this->basePermissions as $perm) {
                if (!in_array($perm, $rolePermNames, true)) {
                    $missingPerms[] = $perm;
                }
            }

            // Ensure approver roles hold both approve & reject permissions (never auto-add to non-approvers like staff)
            $isApproverRole = in_array('approve-document', $rolePermNames, true)
                || in_array('reject-document', $rolePermNames, true);
            if ($isApproverRole) {
                foreach ($this->approverPermissions as $perm) {
                    if (!in_array($perm, $rolePermNames, true)) {
                        $missingPerms[] = $perm;
                    }
                }
            }

            if (!empty($missingPerms)) {
                $this->warn("   Role '{$role->name}' missing: " . implode(', ', $missingPerms));
                if (!$isDryRun) {
                    foreach ($missingPerms as $perm) {
                        $permission = Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
                        $role->givePermissionTo($permission);
                    }
                    $this->info("   Granted missing permissions to: {$role->name}");
                }
            } else {
                $this->line("   {$role->name}: OK");
            }
        }
    }

    private function checkGuardConsistency(): void
    {
        $this->line('');
        $this->info('🛡️  Step 3: Checking guard consistency...');

        $nonWebRoles = Role::where('guard_name', '!=', 'web')->count();
        $nonWebPerms = Permission::where('guard_name', '!=', 'web')->count();

        if ($nonWebRoles > 0) {
            $this->error("   ❌ Found {$nonWebRoles} role(s) with non-web guard!");
            Role::where('guard_name', '!=', 'web')->each(function ($role) {
                $this->warn("      - {$role->name} (guard: {$role->guard_name})");
            });
        } else {
            $this->info('   ✅ All roles use "web" guard');
        }

        if ($nonWebPerms > 0) {
            $this->error("   ❌ Found {$nonWebPerms} permission(s) with non-web guard!");
        } else {
            $this->info('   ✅ All permissions use "web" guard');
        }
    }

    private function checkUserRoleAssignments(): void
    {
        $this->line('');
        $this->info('👥 Step 4: Checking user role assignments...');

        $usersWithoutRoles = \App\Models\User::whereDoesntHave('roles')->where('is_active', true)->get();

        if ($usersWithoutRoles->isEmpty()) {
            $this->info('   ✅ All active users have roles assigned');
        } else {
            $this->error("   ❌ Found {$usersWithoutRoles->count()} active user(s) without roles:");
            foreach ($usersWithoutRoles as $user) {
                $this->warn("      - {$user->name} ({$user->email})");
            }
        }

        // Show role distribution
        $this->line('');
        $this->info('   📊 Role Distribution:');
        $roles = Role::withCount('users')->get();
        foreach ($roles as $role) {
            $this->line("      {$role->name}: {$role->users_count} user(s)");
        }
    }

    private function resetCache(): void
    {
        $this->line('');
        $this->info('🔄 Step 5: Resetting Spatie permission cache...');

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->info('   ✅ Permission cache cleared');
    }
}
