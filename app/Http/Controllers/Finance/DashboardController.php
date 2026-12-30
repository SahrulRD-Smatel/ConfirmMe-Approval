<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\EmployeeLoan;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Services\BpdReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __construct(protected BpdReportService $bpdService)
    {
    }

    /**
     * Finance Dashboard - Control Center Keuangan
     */
    public function index(Request $request)
    {
        abort_unless(auth()->user()->canAny(['manage-budget', 'create-po', 'create-invoice', 'manage-purchasing', 'view-finance-documents']), 403, 'Akses dashboard finance terbatas untuk tim pengelola keuangan.');

        $availableYears = Budget::query()
            ->select('fiscal_year')
            ->distinct()
            ->orderByDesc('fiscal_year')
            ->pluck('fiscal_year')
            ->push((int) date('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        $currentYear = $request->filled('year') ? (int) $request->query('year') : (int) date('Y');
        if ($currentYear < 2000 || $currentYear > 2100) {
            $currentYear = (int) date('Y');
        }

        // Document Stats (Zona A)
        $documentStats = $this->getDocumentStats();

        // Budget KPIs (Zona B)
        $budgetKPIs = $this->getBudgetKPIs($currentYear);

        // Budgets for monitoring panel
        $budgets = Budget::where('fiscal_year', $currentYear)->get();
        $availableBudgets = Budget::active()
            ->orderByDesc('fiscal_year')
            ->orderBy('department')
            ->get(['id', 'code', 'name', 'department', 'fiscal_year']);

        // Read-only BPD overview when module_bpd is active (computed before alerts so deficit alerts work)
        $bpdOverview = (function_exists('feature_active') && feature_active('module_bpd'))
            ? $this->bpdService->buildFinanceOverviewPayload($currentYear)
            : null;

        // Chart Data
        $budgetChartData = $this->getBudgetChartData($currentYear);
        $cashFlowData = $this->getCashFlowData($currentYear);
        $distributionData = $this->getDistributionData((int) $currentYear);

        // Approval Queue
        $approvalQueue = $this->getApprovalQueue();

        // Alerts
        $alerts = $this->getAlerts($budgets, $bpdOverview, $currentYear);

        // Outstanding Invoices
        $outstandingInvoices = Invoice::with(['document', 'purchaseOrder'])
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->latest()
            ->take(5)
            ->get();

        $outstandingTotal = Invoice::whereNotIn('status', ['paid', 'cancelled'])
            ->selectRaw('SUM(total_amount) - SUM(paid_amount) as total')
            ->value('total') ?? 0;

        // Pending PO (issued but no invoice)
        $pendingPO = PurchaseOrder::with(['document'])
            ->where('status', 'issued')
            ->whereDoesntHave('invoices')
            ->latest()
            ->take(5)
            ->get();

        $pendingPOTotal = PurchaseOrder::where('status', 'issued')
            ->whereDoesntHave('invoices')
            ->sum('total_amount');

        // Employee Loans Stats
        $loanStats = [
            'pending_disbursement' => EmployeeLoan::pendingDisbursement()->count(),
            'active' => EmployeeLoan::active()->count(),
            'paid_off' => EmployeeLoan::status('paid_off')->count(),
            'total_outstanding' => EmployeeLoan::active()->sum('outstanding_amount'),
            'total_disbursed' => EmployeeLoan::whereIn('status', ['disbursed', 'repaying', 'paid_off'])->sum('loan_amount'),
        ];

        // Recent pending disbursement loans
        $pendingLoans = EmployeeLoan::with(['employee'])
            ->pendingDisbursement()
            ->latest()
            ->take(5)
            ->get();

        // Pending budget-commit non-PO documents ready for Finance realization
        $pendingBudgetDisbursements = collect();
        if (Schema::hasTable('document_templates')) {
            $budgetCommitCodes = DocumentTemplate::withTrashed()
                ->get(['code', 'fields'])
                ->filter(fn (DocumentTemplate $tpl) => $tpl->getFinanceSyncMode() === 'budget_commit')
                ->pluck('code')
                ->filter()
                ->values()
                ->all();

            if (!empty($budgetCommitCodes)) {
                $pendingBudgetDisbursements = Document::with(['user'])
                    ->where('approval_type', 'only')
                    ->whereIn('template', $budgetCommitCodes)
                    ->where('status', 'approved')
                    ->where('approved_budget', '>', 0)
                    ->latest('approved_at')
                    ->take(5)
                    ->get();
            }
        }

        // Read-only BPD overview already prepared above

        return view('finance.dashboard', compact(
            'currentYear',
            'availableYears',
            'documentStats',
            'budgetKPIs',
            'budgets',
            'availableBudgets',
            'budgetChartData',
            'cashFlowData',
            'distributionData',
            'approvalQueue',
            'alerts',
            'outstandingInvoices',
            'outstandingTotal',
            'pendingPO',
            'pendingPOTotal',
            'loanStats',
            'pendingLoans',
            'pendingBudgetDisbursements',
            'bpdOverview'
        ));
    }

    /**
     * Get document statistics
     */
    protected function getDocumentStats(): array
    {
        $baseQuery = Document::financial();
        $pendingStatuses = [
            'submitted', 'pending', 'in_review',
            'supervisor_review', 'manager_review', 'hrd_review',
            'hrd_coordinator_review', 'purchasing_review',
            'director_review', 'finance_review', 'presiden_review',
            'revision', 'pending_requester_confirmation',
        ];

        return [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->whereIn('status', $pendingStatuses)->count(),
            'approved' => (clone $baseQuery)->whereIn('status', ['approved', 'waiting_disbursement'])->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'paid' => (clone $baseQuery)->whereIn('status', ['paid', 'completed', 'paid_off'])->count(),
        ];
    }

    /**
     * Get budget KPIs
     */
    protected function getBudgetKPIs(int $year): array
    {
        $budgets = Budget::where('fiscal_year', $year)->get();

        $total = $budgets->sum('total_amount');
        $committed = $budgets->sum('committed_budget');
        $used = $budgets->sum('used_amount');
        $remaining = $total - $committed - $used;

        return [
            'total' => $total,
            'committed' => $committed,
            'used' => $used,
            'remaining' => max(0, $remaining),
            'usage_percentage' => $total > 0 ? round(($used / $total) * 100, 1) : 0,
            'committed_percentage' => $total > 0 ? round(($committed / $total) * 100, 1) : 0,
        ];
    }

    /**
     * Get budget vs actual chart data (per department)
     */
    protected function getBudgetChartData(int $year): array
    {
        $budgets = Budget::where('fiscal_year', $year)
            ->orderBy('department')
            ->get();

        return [
            'labels' => $budgets->pluck('department')->toArray(),
            'budget' => $budgets->pluck('total_amount')->map(fn($v) => (float) $v)->toArray(),
            'committed' => $budgets->pluck('committed_budget')->map(fn($v) => (float) $v)->toArray(),
            'used' => $budgets->pluck('used_amount')->map(fn($v) => (float) $v)->toArray(),
        ];
    }

    /**
     * Get cash flow forecast data (monthly trend across PO commitments, Invoices, Non-PO, and synced BPD top-ups)
     */
    protected function getCashFlowData(int $year): array
    {
        $months = [];
        $committed = [];
        $used = array_fill(0, 12, 0.0);

        $budgetCommitCodes = Budget::getBudgetCommitTemplateCodes();

        for ($i = 1; $i <= 12; $i++) {
            $months[] = Carbon::create($year, $i, 1)->format('M');

            $poCommitted = (float) PurchaseOrder::whereYear('created_at', $year)
                ->whereMonth('created_at', $i)
                ->where('status', 'issued')
                ->sum('total_amount');

            $nonPoCommitted = !empty($budgetCommitCodes)
                ? (float) Document::where('approval_type', 'only')
                    ->whereIn('template', $budgetCommitCodes)
                    ->where('status', 'approved')
                    ->whereYear('approved_at', $year)
                    ->whereMonth('approved_at', $i)
                    ->sum('approved_budget')
                : 0.0;

            $committed[] = round($poCommitted + $nonPoCommitted, 2);
        }

        foreach (Budget::collectActualOutflowsForYear($year) as $event) {
            $idx = $event['month'] - 1;
            if (isset($used[$idx])) {
                $used[$idx] = round($used[$idx] + $event['amount'], 2);
            }
        }

        return [
            'labels' => $months,
            'committed' => $committed,
            'used' => $used,
        ];
    }

    /**
     * Get distribution data (by department across all actual budget outflows in the fiscal year)
     */
    protected function getDistributionData(int $year): array
    {
        $byDept = [];
        foreach (Budget::collectActualOutflowsForYear($year) as $event) {
            $dept = $event['department'];
            if (empty($dept)) {
                continue;
            }
            $byDept[$dept] = round(($byDept[$dept] ?? 0.0) + $event['amount'], 2);
        }

        return [
            'labels' => array_keys($byDept),
            'values' => array_values($byDept),
        ];
    }

    /**
     * Get approval queue for Finance (all pending documents assigned to this Finance user)
     */
    protected function getApprovalQueue()
    {
        $activeReviewStatuses = [
            'submitted', 'pending', 'in_review',
            'supervisor_review', 'manager_review', 'hrd_review',
            'hrd_coordinator_review', 'purchasing_review',
            'director_review', 'finance_review', 'presiden_review',
        ];

        return Document::with(['user', 'currentApprover'])
            ->where('current_approver_id', auth()->id())
            ->whereIn('status', $activeReviewStatuses)
            ->latest()
            ->take(10)
            ->get();
    }

    /**
     * Get alerts and high-risk items
     *
     * @param  array<string, mixed>|null  $bpdOverview
     */
    protected function getAlerts($budgets, ?array $bpdOverview = null, ?int $fiscalYear = null): array
    {
        $fiscalYear = $fiscalYear ?? (int) date('Y');
        $alerts = [];

        // Low budget alerts (< 20% remaining) — skip unconfigured/inactive zero-amount draft budgets
        foreach ($budgets as $budget) {
            if ((float) $budget->total_amount <= 0) {
                if ($budget->is_active) {
                    $alerts[] = [
                        'type' => 'info',
                        'icon' => 'information-circle',
                        'message' => "Budget {$budget->department} ({$budget->code}) belum memiliki nominal pagu.",
                        'department' => $budget->department,
                    ];
                }
                continue;
            }

            $remaining = $budget->total_amount - $budget->used_amount - $budget->committed_budget;
            $percentage = ($remaining / $budget->total_amount) * 100;

            if ($percentage < 20 && $percentage >= 0) {
                $alerts[] = [
                    'type' => 'warning',
                    'icon' => 'exclamation-triangle',
                    'message' => "Budget {$budget->department} tersisa " . number_format($percentage, 1) . "%",
                    'department' => $budget->department,
                ];
            }

            if ($percentage < 0) {
                $alerts[] = [
                    'type' => 'danger',
                    'icon' => 'x-circle',
                    'message' => "Budget {$budget->department} OVER BUDGET!",
                    'department' => $budget->department,
                ];
            }
        }

        // High value pending requests across all active approval workflow statuses
        $highValueDocs = Document::financial()
            ->where('current_approver_id', auth()->id())
            ->whereIn('status', [
                'submitted', 'pending', 'in_review',
                'supervisor_review', 'manager_review', 'hrd_review',
                'hrd_coordinator_review', 'purchasing_review',
                'director_review', 'finance_review', 'presiden_review',
            ])
            ->where('estimated_budget', '>', 50000000) // > 50 juta
            ->count();

        if ($highValueDocs > 0) {
            $alerts[] = [
                'type' => 'info',
                'icon' => 'information-circle',
                'message' => "{$highValueDocs} pengajuan bernilai tinggi menunggu review",
            ];
        }

        // Active departments missing an active Budget in the current fiscal year
        if (Schema::hasTable('departments')) {
            $coveredDepts = $budgets
                ->where('is_active', true)
                ->pluck('department')
                ->filter()
                ->map(fn ($d) => mb_strtolower(trim((string) $d)))
                ->all();

            $missingBudgetDepts = Department::allActive()
                ->filter(function (Department $dept) use ($coveredDepts) {
                    $nameLow = mb_strtolower(trim((string) $dept->name));
                    $codeLow = mb_strtolower(trim((string) $dept->code));
                    return !in_array($nameLow, $coveredDepts, true) && !in_array($codeLow, $coveredDepts, true);
                })
                ->pluck('name')
                ->values();

            if ($missingBudgetDepts->isNotEmpty()) {
                $poolBudget = Budget::resolveDefaultPoolBudget($fiscalYear);
                if ($poolBudget) {
                    $alerts[] = [
                        'type' => 'info',
                        'icon' => 'banknotes',
                        'message' => __('Departemen tanpa anggaran sendiri menggunakan budget terpusat :code (:dept).', [
                            'code' => $poolBudget->code,
                            'dept' => $poolBudget->department ?? '-',
                        ]),
                    ];
                } else {
                    $alerts[] = [
                        'type' => 'info',
                        'icon' => 'banknotes',
                        'message' => __('Departemen belum memiliki anggaran aktif :year: :depts', [
                            'year' => $fiscalYear,
                            'depts' => $missingBudgetDepts->implode(', '),
                        ]),
                    ];
                }
            }
        }

        // Overdue invoices
        $overdueCount = Invoice::whereNotIn('status', ['paid', 'cancelled'])
            ->where('due_date', '<', now())
            ->count();

        if ($overdueCount > 0) {
            $alerts[] = [
                'type' => 'danger',
                'icon' => 'clock',
                'message' => "{$overdueCount} invoice melewati jatuh tempo!",
            ];
        }

        // BPD negative closing balance alert
        if ($bpdOverview !== null && (float) ($bpdOverview['closing_balance'] ?? 0) < 0) {
            $alerts[] = [
                'type' => 'danger',
                'icon' => 'exclamation-triangle',
                'message' => __('Saldo kas BPD HRD (:year) minus Rp :amt — tinjau kebutuhan penambahan dana atau penautan anggaran.', [
                    'year' => $bpdOverview['year'] ?? date('Y'),
                    'amt' => number_format(abs((float) $bpdOverview['closing_balance']), 0, ',', '.'),
                ]),
            ];
        }

        return $alerts;
    }
}
