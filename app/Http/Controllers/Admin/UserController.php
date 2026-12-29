<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserController extends Controller
{
    /**
     * Display a listing of users.
     */
    public function index(Request $request)
    {
        $users = User::with('roles', 'permissions')
            ->withCount(['documents', 'approvalActions', 'pendingApprovals', 'leaveRequests'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where(function ($query) use ($request) {
                    $query->where('name', 'like', '%' . $request->search . '%')
                        ->orWhere('email', 'like', '%' . $request->search . '%')
                        ->orWhere('employee_id', 'like', '%' . $request->search . '%');
                });
            })
            ->when($request->filled('role'), function ($q) use ($request) {
                $q->whereHas('roles', function ($query) use ($request) {
                    $query->where('name', $request->role);
                });
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('is_active', $request->status === 'active');
            })
            ->orderBy('name', 'asc')
            ->paginate(20)
            ->withQueryString();

        $roles = Role::all();

        return view('admin.users.index', compact('users', 'roles'));
    }

    /**
     * Show the form for creating a new user.
     */
    public function create()
    {
        $roles = Role::with('permissions')->get();
        $permGroups = RoleController::groupedPermissions();
        $directPermissions = [];
        $rolePermissionsMap = $roles->mapWithKeys(fn($r) => [$r->name => $r->permissions->pluck('name')->values()]);

        return view('admin.users.form', compact('roles', 'permGroups', 'directPermissions', 'rolePermissionsMap'));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'employee_id' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:100',
            'position' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
            'role' => 'required|exists:roles,name',
            'sync_direct_permissions' => 'nullable|boolean',
            'direct_permissions' => 'nullable|array',
            'direct_permissions.*' => 'exists:permissions,name',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'employee_id' => $validated['employee_id'],
            'department' => $validated['department'],
            'division' => $validated['department'],
            'position' => $validated['position'],
            'phone' => $validated['phone'],
            'is_active' => true,
        ]);

        $user->assignRole($validated['role']);
        if ($request->boolean('sync_direct_permissions') || !empty($validated['direct_permissions'])) {
            $user->syncPermissions(array_values($validated['direct_permissions'] ?? []));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->refresh();

        AuditLog::log('created', $user, [], $this->snapshot($user));

        return redirect()->route('admin.users.index')
            ->with('success', 'User berhasil dibuat!');
    }

    /**
     * Capture auditable user profile and role fields (excluding credentials).
     *
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'employee_id' => $user->employee_id,
            'department' => $user->department,
            'position' => $user->position,
            'phone' => $user->phone,
            'role' => $user->roles()->pluck('name')->sort()->implode(', ') ?: null,
            'direct_permissions' => $user->getDirectPermissions()->pluck('name')->sort()->implode(', ') ?: null,
            'is_active' => (bool) $user->is_active,
        ];
    }

    /**
     * Display the specified user.
     */
    public function show(User $user)
    {
        $user->load('roles', 'documents', 'approvalActions');
        return view('admin.users.show', compact('user'));
    }

    /**
     * Show the form for editing the user.
     */
    public function edit(User $user)
    {
        $roles = Role::with('permissions')->get();
        $permGroups = RoleController::groupedPermissions();
        $directPermissions = $user->getDirectPermissions()->pluck('name')->toArray();
        $rolePermissionsMap = $roles->mapWithKeys(fn($r) => [$r->name => $r->permissions->pluck('name')->values()]);

        return view('admin.users.form', compact('user', 'roles', 'permGroups', 'directPermissions', 'rolePermissionsMap'));
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:8',
            'employee_id' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:100',
            'position' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
            'role' => 'required|exists:roles,name',
            'sync_direct_permissions' => 'nullable|boolean',
            'direct_permissions' => 'nullable|array',
            'direct_permissions.*' => 'exists:permissions,name',
        ]);

        $before = $this->snapshot($user);

        $deptChanged = $user->department !== $validated['department'];
        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'employee_id' => $validated['employee_id'],
            'department' => $validated['department'],
            'division' => $deptChanged || empty($user->division) ? $validated['department'] : $user->division,
            'position' => $validated['position'],
            'phone' => $validated['phone'],
        ]);

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged) {
            $user->update(['password' => Hash::make($validated['password'])]);
        }

        $user->syncRoles([$validated['role']]);
        if ($request->boolean('sync_direct_permissions')) {
            $user->syncPermissions(array_values($validated['direct_permissions'] ?? []));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->refresh();
        $after = $this->snapshot($user);

        AuditLog::logChanges(
            'updated',
            $user,
            $before,
            $after,
            ['_target' => "{$user->name} ({$user->email})"],
            $passwordChanged ? ['password_changed' => true] : []
        );

        return redirect()->route('admin.users.index')
            ->with('success', 'User berhasil diperbarui!');
    }

    /**
     * Remove the specified user.
     */
    public function destroy(User $user)
    {
        if ((int) $user->id === (int) auth()->id()) {
            return back()->with('error', __('Tidak dapat menghapus akun sendiri yang sedang aktif digunakan!'));
        }

        $historyCount = $user->getHistoricalRecordsCount();
        if ($historyCount > 0) {
            return back()->with('error', __(
                'User ":name" tidak dapat dihapus karena memiliki :count riwayat dokumen atau persetujuan aktif. Untuk menjaga integritas audit trail perusahaan, silakan gunakan tombol Nonaktifkan.',
                ['name' => $user->name, 'count' => $historyCount]
            ));
        }

        $oldValues = $this->snapshot($user);
        AuditLog::log('deleted', $user, $oldValues, ['_target' => "{$user->name} ({$user->email})"]);

        $user->roles()->detach();
        $user->permissions()->detach();
        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', __('User ":name" berhasil dihapus!', ['name' => $user->name]));
    }

    /**
     * Toggle user active status
     */
    public function toggleStatus(User $user)
    {
        if ((int) $user->id === (int) auth()->id()) {
            return back()->with('error', 'Tidak dapat menonaktifkan akun sendiri!');
        }

        $wasActive = (bool) $user->is_active;
        $user->update(['is_active' => !$wasActive]);
        $isActive = (bool) $user->is_active;

        AuditLog::log(
            $isActive ? 'activated' : 'deactivated',
            $user,
            ['is_active' => $wasActive],
            ['_target' => "{$user->name} ({$user->email})", 'is_active' => $isActive]
        );

        return back()->with('success', 'Status user berhasil diubah!');
    }
}
