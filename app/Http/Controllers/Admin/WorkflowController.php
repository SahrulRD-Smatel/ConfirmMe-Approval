<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WorkflowSetting;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class WorkflowController extends Controller
{
    /**
     * Display workflow configuration dashboard.
     */
    public function index()
    {
        $roleHierarchy = WorkflowSetting::getRoleHierarchy();
        $functionalRoles = WorkflowSetting::getFunctionalRoles();
        $allRoles = Role::orderBy('name')->pluck('name')->toArray();
        $roleLabels = config('workflow.role_labels', []);

        return view('admin.workflow.index', compact(
            'roleHierarchy',
            'functionalRoles',
            'allRoles',
            'roleLabels'
        ));
    }

    /**
     * Update general settings (role hierarchy, functional roles).
     */
    public function updateSettings(Request $request)
    {
        $section = $request->input('section');

        switch ($section) {
            case 'role_hierarchy':
                $validated = $request->validate([
                    'hierarchy' => 'required|array',
                    'hierarchy.*' => 'required|integer|min:1|max:10',
                ]);
                $oldValue = array_map('intval', WorkflowSetting::getRoleHierarchy());
                $newValue = array_map('intval', $validated['hierarchy']);
                ksort($oldValue);
                ksort($newValue);

                WorkflowSetting::set('role_hierarchy', $newValue);
                $setting = WorkflowSetting::where('key', 'role_hierarchy')->first();
                AuditLog::logChanges(
                    'updated',
                    $setting,
                    ['role_hierarchy' => $oldValue],
                    ['role_hierarchy' => $newValue],
                    ['_target' => 'role_hierarchy', 'setting_key' => 'role_hierarchy']
                );
                return back()->with('success', 'Role hierarchy berhasil disimpan!');

            case 'functional_roles':
                $validated = $request->validate([
                    'functional_roles' => 'array',
                    'functional_roles.*' => 'string',
                ]);
                $oldValue = collect(WorkflowSetting::getFunctionalRoles())->unique()->sort()->values()->all();
                $newValue = collect($validated['functional_roles'] ?? [])->unique()->sort()->values()->all();
                WorkflowSetting::set('functional_roles', $newValue);
                $setting = WorkflowSetting::where('key', 'functional_roles')->first();
                AuditLog::logChanges(
                    'updated',
                    $setting,
                    ['functional_roles' => $oldValue],
                    ['functional_roles' => $newValue],
                    ['_target' => 'functional_roles', 'setting_key' => 'functional_roles']
                );
                return back()->with('success', 'Functional roles berhasil disimpan!');

            default:
                return back()->with('error', 'Section tidak dikenali.');
        }
    }

    /**
     * Reset all workflow settings to default from config.
     */
    public function resetToDefault(Request $request)
    {
        $oldHierarchy = WorkflowSetting::getRoleHierarchy();
        $oldFunctional = WorkflowSetting::getFunctionalRoles();

        $defaultHierarchy = [
            'staff' => 1, 'supervisor' => 2, 'purchasing' => 2, 'hrd_coordinator' => 2,
            'manager' => 3, 'hrd' => 3, 'finance' => 3,
            'direktur' => 4, 'direktur_hr' => 4, 'direktur_finance' => 4,
            'direktur_it' => 4, 'direktur_sales' => 4, 'direktur_operasional' => 4,
            'presiden_direktur' => 5,
        ];
        $defaultFunctional = ['finance', 'hrd', 'purchasing'];

        WorkflowSetting::set('role_hierarchy', $defaultHierarchy);
        WorkflowSetting::set('functional_roles', $defaultFunctional);

        $setting = WorkflowSetting::where('key', 'role_hierarchy')->first();
        AuditLog::log(
            'reset',
            $setting,
            [
                'role_hierarchy' => $oldHierarchy,
                'functional_roles' => $oldFunctional,
            ],
            [
                '_target' => 'role_hierarchy & functional_roles',
                'setting_key' => 'default_workflow',
                'role_hierarchy' => $defaultHierarchy,
                'functional_roles' => $defaultFunctional,
            ]
        );

        return back()->with('success', 'Konfigurasi hierarki berhasil direset ke default!');
    }
}
