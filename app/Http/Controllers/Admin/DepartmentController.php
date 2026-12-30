<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class DepartmentController extends Controller
{
    public function index()
    {
        $departments = Department::ordered()->get();
        $roles = Role::orderBy('name')->pluck('name');
        $userCountsByDept = \App\Models\User::query()
            ->selectRaw('department, COUNT(*) as total')
            ->whereNotNull('department')
            ->groupBy('department')
            ->pluck('total', 'department');

        return view('admin.departments.index', compact('departments', 'roles', 'userCountsByDept'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:departments,name',
            'code' => 'required|string|max:20|unique:departments,code',
            'director_role' => 'nullable|string|exists:roles,name',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $validated['sort_order'] = $validated['sort_order'] ?? Department::max('sort_order') + 1;

        $department = Department::create($validated);
        $department->refresh();

        AuditLog::log('created', $department, [], [
            'name' => $department->name,
            'code' => $department->code,
            'director_role' => $department->director_role,
            'sort_order' => $department->sort_order,
            'is_active' => (bool) $department->is_active,
        ]);

        return back()->with('success', "Departemen \"{$validated['name']}\" berhasil ditambahkan!");
    }

    public function update(Request $request, Department $department)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:departments,name,' . $department->id,
            'code' => 'required|string|max:20|unique:departments,code,' . $department->id,
            'director_role' => 'nullable|string|exists:roles,name',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $before = [
            'name' => $department->name,
            'code' => $department->code,
            'director_role' => $department->director_role,
            'is_active' => (bool) $department->is_active,
            'sort_order' => $department->sort_order,
        ];

        // If name changed, cascade cleanly across users, budgets, and documents in a transaction
        $oldName = $department->name;
        $newName = $validated['name'];
        $affectedUsers = 0;
        $affectedBudgets = 0;
        $affectedDocuments = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $department,
            $validated,
            $oldName,
            $newName,
            &$affectedUsers,
            &$affectedBudgets,
            &$affectedDocuments
        ) {
            if ($oldName !== $newName) {
                $affectedUsers = \App\Models\User::where('department', $oldName)
                    ->update(['department' => $newName]);
                \App\Models\User::where('division', $oldName)
                    ->update(['division' => $newName]);

                if (\Illuminate\Support\Facades\Schema::hasTable('budgets')) {
                    $affectedBudgets = \App\Models\Budget::withTrashed()
                        ->where('department', $oldName)
                        ->update(['department' => $newName]);
                }

                if (\Illuminate\Support\Facades\Schema::hasTable('documents')) {
                    $affectedDocuments = \App\Models\Document::withTrashed()
                        ->where('department', $oldName)
                        ->update(['department' => $newName]);
                }
            }

            $department->update($validated);
        });

        if (\Illuminate\Support\Facades\Schema::hasTable('workflow_settings')) {
            \App\Models\WorkflowSetting::set(
                'departments',
                Department::active()->ordered()->pluck('name')->values()->all()
            );
        }

        $department->refresh();

        $after = [
            'name' => $department->name,
            'code' => $department->code,
            'director_role' => $department->director_role,
            'is_active' => (bool) $department->is_active,
            'sort_order' => $department->sort_order,
        ];

        $meta = [];
        if ($affectedUsers > 0) $meta['affected_users_count'] = $affectedUsers;
        if ($affectedBudgets > 0) $meta['affected_budgets_count'] = $affectedBudgets;
        if ($affectedDocuments > 0) $meta['affected_documents_count'] = $affectedDocuments;

        AuditLog::logChanges(
            'updated',
            $department,
            $before,
            $after,
            ['_target' => "{$department->name} ({$department->code})"],
            $meta
        );

        return back()->with('success', "Departemen \"{$validated['name']}\" berhasil diperbarui!");
    }

    public function destroy(Department $department)
    {
        // Check if any users still use this department
        $userCount = \App\Models\User::where('department', $department->name)->count();
        if ($userCount > 0) {
            return back()->with('error', "Tidak bisa menghapus departemen \"{$department->name}\" karena masih digunakan oleh {$userCount} pengguna.");
        }

        $name = $department->name;
        $oldValues = [
            'name' => $department->name,
            'code' => $department->code,
            'director_role' => $department->director_role,
        ];

        AuditLog::log('deleted', $department, $oldValues, ['_target' => "{$name} ({$department->code})"]);

        $department->delete();

        return back()->with('success', "Departemen \"{$name}\" berhasil dihapus!");
    }
}
