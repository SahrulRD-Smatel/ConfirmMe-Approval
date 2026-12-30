<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BpdTopup;
use App\Models\Budget;
use App\Services\BpdReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class BudgetController extends Controller
{
    /**
     * Display a listing of budgets.
     */
    public function index(Request $request)
    {
        $budgets = Budget::with('creator')
            ->when($request->filled('year'), function ($q) use ($request) {
                $q->where('fiscal_year', (int) $request->year);
            })
            ->when($request->filled('department'), function ($q) use ($request) {
                $q->where('department', $request->department);
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                if (in_array($request->status, ['active', 'inactive'], true)) {
                    $q->where('is_active', $request->status === 'active');
                }
            })
            ->orderByDesc('fiscal_year')
            ->orderByDesc('is_active')
            ->orderBy('department')
            ->paginate(20)
            ->withQueryString();

        $totalBudget = (float) Budget::sum('total_amount');
        $usedBudget = (float) Budget::sum('used_amount');
        $committedBudget = (float) Budget::sum('committed_budget');
        $availableBudget = max(0, $totalBudget - $usedBudget - $committedBudget);
        $activeBudgets = Budget::where('is_active', true)->count();

        $availableYears = Budget::query()
            ->select('fiscal_year')
            ->distinct()
            ->orderByDesc('fiscal_year')
            ->pluck('fiscal_year')
            ->push((int) date('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        $availableDepartments = Budget::query()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->select('department')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        $defaultBudgetCode = '';
        if (Schema::hasTable('workflow_settings')) {
            $rawDefault = \App\Models\WorkflowSetting::get('default_budget_code');
            $defaultBudgetCode = is_string($rawDefault) ? trim($rawDefault) : '';
        }

        return view('finance.budgets.index', compact(
            'budgets',
            'totalBudget',
            'committedBudget',
            'usedBudget',
            'availableBudget',
            'activeBudgets',
            'availableYears',
            'availableDepartments',
            'defaultBudgetCode'
        ));
    }

    /**
     * Recalculate committed_budget and used_amount across all budgets from actual transactions.
     */
    public function reconcile()
    {
        $summary = Budget::reconcileAll(true);

        if ($summary['updated_count'] > 0) {
            AuditLog::log('updated', null, [], [
                '_target' => __('Rekonsiliasi Saldo Budget Finance'),
                'updated_count' => $summary['updated_count'],
            ]);
        }

        return redirect()->route('finance.budgets.index')
            ->with('success', __('Rekonsiliasi saldo selesai. :count budget diperbarui.', ['count' => $summary['updated_count']]));
    }

    /**
     * Link or unlink a HRD BPD Top-Up to a Finance Budget from the Finance module.
     */
    public function linkBpdTopup(Request $request, BpdTopup $topup)
    {
        if (!Schema::hasTable('bpd_topups') || !Schema::hasColumn('bpd_topups', 'budget_id')) {
            return back()->with('error', __('Skema sinkronisasi top-up BPD belum tersedia.'));
        }

        $validated = $request->validate([
            'budget_id' => [
                'nullable',
                'integer',
                Rule::exists('budgets', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
        ]);

        $newBudgetId = !empty($validated['budget_id']) ? (int) $validated['budget_id'] : null;
        $oldBudgetId = $topup->budget_id ? (int) $topup->budget_id : null;
        $oldSyncedAmount = (float) ($topup->synced_budget_amount ?? 0);

        $before = [
            'budget_id' => $oldBudgetId,
            'synced_budget_amount' => $oldSyncedAmount,
        ];

        $bpdService = app(BpdReportService::class);

        DB::transaction(function () use ($topup, $oldBudgetId, $oldSyncedAmount, $newBudgetId, $bpdService) {
            $syncedAmount = $bpdService->syncTopupToBudget(
                $oldBudgetId,
                $oldSyncedAmount,
                $newBudgetId,
                (float) $topup->amount
            );

            $topup->update([
                'budget_id' => $newBudgetId,
                'synced_budget_amount' => $syncedAmount,
            ]);
        });

        $topup->refresh();
        AuditLog::logChanges('updated', $topup, $before, [
            'budget_id' => $topup->budget_id,
            'synced_budget_amount' => (float) ($topup->synced_budget_amount ?? 0),
        ], ['_target' => $topup->description]);

        return back()->with('success', $newBudgetId
            ? __('Top-up BPD berhasil ditautkan ke budget Finance.')
            : __('Tautan budget Finance pada top-up BPD dilepaskan.'));
    }

    /**
     * Show the form for creating a new budget.
     */
    public function create()
    {
        return view('finance.budgets.form');
    }

    /**
     * Store a newly created budget.
     */
    public function store(Request $request)
    {
        // Sanitize currency inputs (strip thousand separators)
        $this->sanitizeMoneyFields($request, ['total_amount']);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:budgets,code',
            'description' => 'nullable|string',
            'department' => 'nullable|string|max:100',
            'fiscal_year' => 'required|integer|min:2000|max:2100',
            'total_amount' => 'required|numeric|min:0',
        ]);

        Budget::create([
            ...$validated,
            'created_by' => auth()->id(),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('finance.budgets.index')
            ->with('success', 'Anggaran berhasil dibuat!');
    }

    /**
     * Display the specified budget.
     */
    public function show(Budget $budget)
    {
        return redirect()->route('finance.budgets.edit', $budget);
    }

    /**
     * Show the form for editing the budget.
     */
    public function edit(Budget $budget)
    {
        return view('finance.budgets.form', compact('budget'));
    }

    /**
     * Update the specified budget.
     */
    public function update(Request $request, Budget $budget)
    {
        // Sanitize currency inputs (strip thousand separators)
        $this->sanitizeMoneyFields($request, ['total_amount']);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:budgets,code,' . $budget->id,
            'description' => 'nullable|string',
            'department' => 'nullable|string|max:100',
            'fiscal_year' => 'required|integer|min:2000|max:2100',
            'total_amount' => 'required|numeric|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $budget->update($validated);

        return redirect()->route('finance.budgets.index')
            ->with('success', 'Anggaran berhasil diperbarui!');
    }

    /**
     * Remove the specified budget.
     */
    public function destroy(Budget $budget)
    {
        // Guard: cek apakah budget masih ada dana terpakai/terikat atau tertaut BPD
        if ($budget->used_amount > 0 || $budget->committed_budget > 0) {
            return redirect()->route('finance.budgets.index')
                ->with('error', 'Budget tidak dapat dihapus karena masih memiliki dana terpakai atau terikat. Nonaktifkan saja jika tidak digunakan lagi.');
        }

        if (Schema::hasTable('bpd_topups') && Schema::hasColumn('bpd_topups', 'budget_id') && BpdTopup::where('budget_id', $budget->id)->exists()) {
            return redirect()->route('finance.budgets.index')
                ->with('error', __('Budget tidak dapat dihapus karena masih tertaut dengan catatan top-up BPD.'));
        }

        $budget->delete();

        return redirect()->route('finance.budgets.index')
            ->with('success', 'Anggaran berhasil dihapus!');
    }
}
