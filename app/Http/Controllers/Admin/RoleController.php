<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleController extends Controller
{
    public const PROTECTED_ROLES = [
        'admin',
        'staff',
        'supervisor',
        'hrd',
        'direktur',
        'finance',
        'purchasing',
        'direktur_operasional',
        'hrd_coordinator',
        'manager',
        'direktur_hr',
        'direktur_finance',
        'direktur_it',
        'direktur_sales',
        'presiden_direktur',
    ];

    /**
     * Helper to group permissions dynamically for roles and direct user assignments.
     *
     * @return array<string, array<int, array{name: string, label: string, type: string}>>
     */
    public static function groupedPermissions(): array
    {
        $permissions = Permission::orderBy('name')->pluck('name');

        $orderedBuckets = [
            __('Dokumen') => [],
            __('Keuangan') => [],
            __('Laporan') => [],
            __('HR & Absensi') => [],
            __('Administrasi') => [],
            __('Eksekutif') => [],
            __('Lainnya') => [],
        ];

        foreach ($permissions as $perm) {
            $meta = self::getPermissionLabel($perm);
            $data = [
                'name' => $perm,
                'label' => $meta['label'],
                'type' => $meta['type'],
            ];

            if (str_contains($perm, 'executive')) {
                $orderedBuckets[__('Eksekutif')][] = $data;
            } elseif (str_contains($perm, 'report') || str_contains($perm, 'bpd')) {
                $orderedBuckets[__('Laporan')][] = $data;
            } elseif (str_contains($perm, 'document') || str_contains($perm, 'menu-archive') || str_contains($perm, 'menu-team-documents') || str_contains($perm, 'menu-bulk-approval') || str_contains($perm, '2fa')) {
                $orderedBuckets[__('Dokumen')][] = $data;
            } elseif (str_contains($perm, 'budget') || preg_match('/(^|-)po($|-)/', $perm) === 1 || str_contains($perm, 'invoice') || str_contains($perm, 'purchasing') || str_contains($perm, 'menu-my-loans')) {
                $orderedBuckets[__('Keuangan')][] = $data;
            } elseif (str_contains($perm, 'attendance') || str_contains($perm, 'menu-my-leaves') || str_contains($perm, 'menu-office-locations') || str_contains($perm, 'menu-announcements')) {
                $orderedBuckets[__('HR & Absensi')][] = $data;
            } elseif (str_contains($perm, 'users') || str_contains($perm, 'roles') || str_contains($perm, 'workflow') || str_contains($perm, 'templates') || str_contains($perm, 'features') || str_contains($perm, 'departments') || str_contains($perm, 'audit-log')) {
                $orderedBuckets[__('Administrasi')][] = $data;
            } else {
                $orderedBuckets[__('Lainnya')][] = $data;
            }
        }

        return array_filter($orderedBuckets, fn(array $items) => !empty($items));
    }

    private function getGroupedPermissions()
    {
        return self::groupedPermissions();
    }

    public static function getPermissionLabel(string $perm): array
    {
        $labels = [
            'menu-bulk-approval' => ['type' => 'MENU', 'label' => 'Bulk Approval'],
            'menu-executive-dashboard' => ['type' => 'MENU', 'label' => 'Executive Dashboard'],
            'menu-office-locations' => ['type' => 'MENU', 'label' => 'Lokasi Kantor'],
            'menu-announcements' => ['type' => 'MENU', 'label' => 'Pengumuman'],
            'menu-my-loans' => ['type' => 'MENU', 'label' => 'Pinjaman Saya'],
            'menu-my-leaves' => ['type' => 'MENU', 'label' => 'Pengajuan Cuti'],
            'menu-archive' => ['type' => 'MENU', 'label' => 'Arsip Dokumen'],
            'menu-team-documents' => ['type' => 'MENU', 'label' => 'Dokumen Tim'],

            'create-document' => ['type' => 'FITUR', 'label' => 'Buat & Edit Pengajuan'],
            'view-document' => ['type' => 'FITUR', 'label' => 'Lihat Daftar Pengajuan'],
            'edit-document' => ['type' => 'FITUR', 'label' => 'Edit Dokumen'],
            'submit-document' => ['type' => 'FITUR', 'label' => 'Submit Dokumen'],
            'approve-document' => ['type' => 'FITUR', 'label' => 'Setujui Dokumen (Semua Tipe)'],
            'reject-document' => ['type' => 'FITUR', 'label' => 'Tolak Dokumen'],
            'print-document' => ['type' => 'FITUR', 'label' => 'Cetak Dokumen'],
            'delete-document' => ['type' => 'FITUR', 'label' => 'Hapus Dokumen'],
            'view-all-documents' => ['type' => 'FITUR', 'label' => 'Lihat Semua Dokumen Perusahaan'],
            'view-department-documents' => ['type' => 'FITUR', 'label' => 'Lihat Semua Dokumen Departemen'],
            'view-finance-documents' => ['type' => 'FITUR', 'label' => 'Lihat Semua Dokumen Keuangan'],
            'use-2fa-authenticator' => ['type' => 'FITUR', 'label' => 'Autentikasi 2FA (Google / Microsoft Authenticator)'],
            
            'manage-budget' => ['type' => 'MENU', 'label' => 'Manajemen Anggaran'],
            'create-po' => ['type' => 'MENU', 'label' => 'Purchase Orders'],
            'create-invoice' => ['type' => 'MENU', 'label' => 'Invoices'],
            'manage-purchasing' => ['type' => 'FITUR', 'label' => 'Kelola Pembelian'],
            'print-po' => ['type' => 'FITUR', 'label' => 'Cetak PO'],
            'print-invoice' => ['type' => 'FITUR', 'label' => 'Cetak Invoice'],
            
            'manage-attendance' => ['type' => 'FITUR', 'label' => 'Kelola Data Absensi'],
            'view-attendance' => ['type' => 'FITUR', 'label' => 'Lihat Laporan Absensi'],
            
            'manage-users' => ['type' => 'MENU', 'label' => 'Manajemen User'],
            'manage-roles' => ['type' => 'MENU', 'label' => 'Role & Permissions'],
            'manage-features' => ['type' => 'MENU', 'label' => 'Fitur & Modul'],
            'manage-workflow' => ['type' => 'MENU', 'label' => 'Konfigurasi Workflow'],
            'manage-departments' => ['type' => 'MENU', 'label' => 'Departemen'],
            'manage-templates' => ['type' => 'MENU', 'label' => 'Template Dokumen'],
            'view-audit-log' => ['type' => 'MENU', 'label' => 'Audit Logs'],
            
            'view-reports' => ['type' => 'MENU', 'label' => 'Laporan Utama'],
            'export-reports' => ['type' => 'FITUR', 'label' => 'Export Laporan (PDF/Excel)'],
            'view-bpd-report' => ['type' => 'MENU', 'label' => 'Laporan BPD (Bulanan & Tahunan)'],
            'manage-bpd-report' => ['type' => 'FITUR', 'label' => 'Kelola Data & Top-Up BPD'],
            'export-bpd-report' => ['type' => 'FITUR', 'label' => 'Export Laporan BPD (PDF/Excel)'],
        ];

        return $labels[$perm] ?? ['type' => 'FITUR', 'label' => ucwords(str_replace('-', ' ', $perm))];
    }

    /**
     * Display a listing of roles.
     */
    public function index()
    {
        $hierarchy = [
            'staff',
            'ga',
            'staff ga',
            'it internal',
            'admin_operasional',
            'supervisor',
            'hrd_coordinator',
            'purchasing',
            'finance',
            'hrd',
            'manager_hrga',
            'manager finance',
            'manager',
            'direktur_operasional',
            'direktur_hr',
            'direktur_finance',
            'direktur_it',
            'direktur_sales',
            'direktur legal',
            'direktur',
            'presiden_direktur',
            'admin'
        ];

        $roles = Role::with('permissions')->get()->sortBy(function($role) use ($hierarchy) {
            $pos = array_search(strtolower($role->name), $hierarchy);
            // Default position for custom roles not in hierarchy is 999
            return $pos === false ? 999 : $pos;
        });

        $permGroups = $this->getGroupedPermissions();

        return view('admin.roles.index', compact('roles', 'permGroups'));
    }

    /**
     * Show the form for creating a new role.
     */
    public function create()
    {
        $permGroups = $this->getGroupedPermissions();
        return view('admin.roles.form', compact('permGroups'));
    }

    /**
     * Store a newly created role.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,name',
        ]);

        $role = Role::create(['name' => $validated['name']]);
        $permissions = array_values($validated['permissions'] ?? []);

        if (!empty($permissions)) {
            $role->syncPermissions($permissions);
        }

        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::log('created', $role, [], [
            'name' => $role->name,
            'permissions' => $permissions,
        ]);

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role berhasil dibuat!');
    }

    /**
     * Display the specified role.
     */
    public function show(Role $role)
    {
        $role->load('permissions', 'users');
        return view('admin.roles.show', compact('role'));
    }

    /**
     * Show the form for editing the role.
     */
    public function edit(Role $role)
    {
        $role->load('permissions');
        $permGroups = $this->getGroupedPermissions();
        return view('admin.roles.form', compact('role', 'permGroups'));
    }

    /**
     * Update the specified role.
     */
    public function update(Request $request, Role $role)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,' . $role->id,
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,name',
        ]);

        if (in_array($role->name, self::PROTECTED_ROLES, true) && $validated['name'] !== $role->name) {
            return back()->withInput()->with('error', __('Nama role sistem tidak dapat diubah.'));
        }

        $oldName = $role->name;
        $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();
        $newPermissions = collect($validated['permissions'] ?? [])->unique()->sort()->values()->all();

        $role->update(['name' => $validated['name']]);
        $role->syncPermissions($newPermissions);

        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $addedPermissions = array_values(array_diff($newPermissions, $oldPermissions));
        $removedPermissions = array_values(array_diff($oldPermissions, $newPermissions));
        $oldValues = [];
        $newValues = ['_target' => $role->name];

        if ($oldName !== $role->name) {
            $oldValues['name'] = $oldName;
            $newValues['name'] = $role->name;
        }
        if (!empty($addedPermissions)) {
            $newValues['permissions_added'] = $addedPermissions;
        }
        if (!empty($removedPermissions)) {
            $oldValues['permissions_removed'] = $removedPermissions;
        }

        if (!empty($oldValues) || count($newValues) > 1) {
            AuditLog::log('updated', $role, $oldValues, $newValues);
        }

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role berhasil diperbarui!');
    }

    /**
     * Remove the specified role.
     */
    public function destroy(Role $role)
    {
        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            return back()->with('error', 'Role default tidak dapat dihapus!');
        }

        $assignedUsersCount = $role->users()->count();
        if ($assignedUsersCount > 0) {
            return back()->with('error', __(
                'Role ":name" tidak dapat dihapus karena masih digunakan oleh :count pengguna. Silakan pindahkan pengguna terlebih dahulu di Manajemen User.',
                ['name' => role_label($role->name), 'count' => $assignedUsersCount]
            ));
        }

        $oldValues = [
            'name' => $role->name,
            'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
        ];
        AuditLog::log('deleted', $role, $oldValues, ['_target' => $role->name]);

        $role->delete();

        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('admin.roles.index')
            ->with('success', 'Role berhasil dihapus!');
    }
}
