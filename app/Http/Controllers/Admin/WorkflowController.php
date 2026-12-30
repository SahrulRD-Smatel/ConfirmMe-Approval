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

        // Ensure newly created roles appear in the hierarchy editor immediately (default level 1)
        foreach ($allRoles as $roleName) {
            if ($roleName === 'admin') {
                continue;
            }
            if (!array_key_exists($roleName, $roleHierarchy)) {
                $roleHierarchy[$roleName] = 1;
            }
        }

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

        $defaultHierarchy = [];
        $defaultFunctional = [];
        foreach (Role::orderBy('name')->pluck('name') as $roleName) {
            if (matches_keyword_boundary($roleName, 'presiden') || matches_keyword_boundary($roleName, 'president')) {
                $defaultHierarchy[$roleName] = 5;
                $defaultFunctional[] = $roleName;
            } elseif (matches_keyword_boundary($roleName, 'direktur') || matches_keyword_boundary($roleName, 'director')) {
                $defaultHierarchy[$roleName] = 4;
                $defaultFunctional[] = $roleName;
            } elseif (matches_keyword_boundary($roleName, 'manager') || matches_keyword_boundary($roleName, 'mgr')) {
                $defaultHierarchy[$roleName] = 3;
                if (matches_keyword_boundary($roleName, 'hrga') || matches_keyword_boundary($roleName, 'hr') || matches_keyword_boundary($roleName, 'finance')) {
                    $defaultFunctional[] = $roleName;
                }
            } elseif (matches_keyword_boundary($roleName, 'supervisor') || matches_keyword_boundary($roleName, 'spv') || matches_keyword_boundary($roleName, 'coordinator') || matches_keyword_boundary($roleName, 'ga') || matches_keyword_boundary($roleName, 'purchasing') || matches_keyword_boundary($roleName, 'operasional') || matches_keyword_boundary($roleName, 'internal')) {
                $defaultHierarchy[$roleName] = 2;
                if (!matches_keyword_boundary($roleName, 'supervisor') && !matches_keyword_boundary($roleName, 'spv')) {
                    $defaultFunctional[] = $roleName;
                }
            } elseif (matches_keyword_boundary($roleName, 'finance') || matches_keyword_boundary($roleName, 'hrd')) {
                $defaultHierarchy[$roleName] = 3;
                $defaultFunctional[] = $roleName;
            } else {
                $defaultHierarchy[$roleName] = 1;
            }
        }
        $defaultFunctional = array_values(array_unique($defaultFunctional));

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
