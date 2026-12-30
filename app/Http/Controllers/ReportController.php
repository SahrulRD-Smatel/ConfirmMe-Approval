<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\BpdReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportController extends Controller
{
    /**
     * Helper to get properly scoped document query based on user permissions
     */
    private function getScopedQuery($user)
    {
        $query = Document::query();

        if ($user->can('view-all-documents')) {
            return $query;
        }

        if ($user->can('view-finance-documents')) {
            $query->where(function ($q) use ($user) {
                $q->financial()
                  ->orWhere('user_id', $user->id)
                  ->orWhereHas('approvals', function ($q2) use ($user) {
                      $q2->where('approver_id', $user->id);
                  });
            });
            return $query;
        }

        if ($user->can('view-department-documents')) {
            $query->where(function ($q) use ($user) {
                $q->where('department', $user->department)
                  ->orWhere('user_id', $user->id)
                  ->orWhereHas('approvals', function ($q2) use ($user) {
                      $q2->where('approver_id', $user->id);
                  });
            });
            return $query;
        }

        // Default fallback (e.g. staff): see own documents or documents they are assigned to approve/have approved
        $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->id)
              ->orWhereHas('approvals', function ($q2) use ($user) {
                  $q2->where('approver_id', $user->id);
              });
        });

        return $query;
    }

    /**
     * Reports dashboard
     */
    public function index()
    {
        $user = auth()->user();
        $baseQuery = $this->getScopedQuery($user);

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseQuery)->where('status', 'rejected')->count(),
            'pending' => (clone $baseQuery)->whereIn('status', ['pending', 'supervisor_review', 'hrd_review', 'director_review', 'finance_review', 'revision', 'pending_requester_confirmation'])->count(),
            'this_month' => (clone $baseQuery)->whereMonth('created_at', now()->month)->count(),
            'avg_days' => 3,
        ];

        $byType = (clone $baseQuery)->selectRaw('approval_type, COUNT(*) as count')
            ->groupBy('approval_type')
            ->pluck('count', 'approval_type');

        $byDepartment = (clone $baseQuery)->selectRaw('department, COUNT(*) as count')
            ->groupBy('department')
            ->pluck('count', 'department');

        $recentDocuments = (clone $baseQuery)->with('user')->latest()->take(5)->get();

        return view('reports.index', compact('stats', 'byType', 'byDepartment', 'recentDocuments'));
    }

    /**
     * Document reports
     */
    public function documents(Request $request)
    {
        $user = auth()->user();
        $query = $this->getScopedQuery($user)->with(['user', 'approvals'])
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->when($request->filled('approval_type'), function ($q) use ($request) {
                $q->where('approval_type', $request->approval_type);
            })
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->whereDate('created_at', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('created_at', '<=', $request->to_date);
            })
            ->when($request->filled('department'), function ($q) use ($request) {
                $q->where('department', $request->department);
            });

        $documents = $query->latest()->paginate(20)->withQueryString();

        return view('reports.documents', compact('documents'));
    }

    /**
     * Finance reports
     * Fix #12: Synchronized data source with Finance Dashboard
     */
    public function finance(Request $request)
    {
        $currentYear = (int) $request->get('year', now()->year);
        if ($currentYear < 2000 || $currentYear > 2100) {
            $currentYear = (int) now()->year;
        }

        $availableYears = \App\Models\Budget::query()
            ->select('fiscal_year')
            ->distinct()
            ->pluck('fiscal_year')
            ->merge(range(now()->year - 3, now()->year))
            ->unique()
            ->sortDesc()
            ->values();

        // Budget summary (from Budget model — same source as Finance Dashboard)
        $budgets = \App\Models\Budget::where('fiscal_year', $currentYear)->get();
        $budgetSummary = [
            'total' => $budgets->sum('total_amount'),
            'used' => $budgets->sum('used_amount'),
            'committed' => $budgets->sum('committed_budget'),
            'remaining' => max(0, $budgets->sum('total_amount') - $budgets->sum('used_amount') - $budgets->sum('committed_budget')),
        ];

        // Unified actual budget outflows for current year (Invoices paid/partial, Non-PO paid, BPD linked top-ups)
        $outflows = \App\Models\Budget::collectActualOutflowsForYear($currentYear);
        $paidTotalFromInvoices = collect($outflows)
            ->where('source', 'invoice')
            ->sum('amount');

        $outflowBreakdown = [
            'invoice' => round((float) $paidTotalFromInvoices, 2),
            'non_po' => round((float) collect($outflows)->where('source', 'non_po')->sum('amount'), 2),
            'bpd_topup' => round((float) collect($outflows)->where('source', 'bpd_topup')->sum('amount'), 2),
        ];
        $trackedOutflowTotal = round(
            $outflowBreakdown['invoice'] + $outflowBreakdown['non_po'] + $outflowBreakdown['bpd_topup'],
            2
        );
        $reconciliationGap = round((float) $budgetSummary['used'] - $trackedOutflowTotal, 2);

        // Invoice stats (actual paid/partial cash + open balances)
        $invoiceStats = [
            'paid_total' => $paidTotalFromInvoices,
            'outstanding_total' => max(0.0, (float) \App\Models\Invoice::whereNotIn('status', ['paid', 'cancelled'])
                ->sum('total_amount') - (float) \App\Models\Invoice::whereNotIn('status', ['paid', 'cancelled'])
                ->sum('paid_amount')),
            'overdue_count' => \App\Models\Invoice::whereNotIn('status', ['paid', 'cancelled'])
                ->where('due_date', '<', now())
                ->count(),
        ];

        // Monthly spending data unified across all actual outflow sources
        $monthlyBuckets = [];
        foreach ($outflows as $event) {
            $m = (int) $event['month'];
            if (!isset($monthlyBuckets[$m])) {
                $monthlyBuckets[$m] = [
                    'month' => $m,
                    'count' => 0,
                    'total' => 0.0,
                    'invoice_count' => 0,
                    'non_po_count' => 0,
                    'bpd_count' => 0,
                ];
            }
            $monthlyBuckets[$m]['count']++;
            $monthlyBuckets[$m]['total'] = round($monthlyBuckets[$m]['total'] + $event['amount'], 2);
            if ($event['source'] === 'invoice') {
                $monthlyBuckets[$m]['invoice_count']++;
            } elseif ($event['source'] === 'non_po') {
                $monthlyBuckets[$m]['non_po_count']++;
            } elseif ($event['source'] === 'bpd_topup') {
                $monthlyBuckets[$m]['bpd_count']++;
            }
        }
        ksort($monthlyBuckets);
        $monthlyData = collect($monthlyBuckets)->map(fn (array $row) => (object) $row)->values();

        // Loan stats
        $loanStats = [
            'active' => \App\Models\EmployeeLoan::active()->count(),
            'total_outstanding' => \App\Models\EmployeeLoan::active()->sum('outstanding_amount'),
        ];

        // Legacy compatibility: budgetUsage for existing view
        $budgetUsage = $budgetSummary['used'];

        // Read-only BPD cashflow overview when module_bpd is active
        $bpdOverview = (function_exists('feature_active') && feature_active('module_bpd') && Schema::hasTable('bpd_periods'))
            ? app(BpdReportService::class)->buildFinanceOverviewPayload($currentYear)
            : null;

        return view('reports.finance', compact(
            'budgetSummary',
            'invoiceStats',
            'monthlyData',
            'outflowBreakdown',
            'trackedOutflowTotal',
            'reconciliationGap',
            'loanStats',
            'budgetUsage',
            'currentYear',
            'availableYears',
            'bpdOverview'
        ));
    }

    /**
     * Export report
     */
    public function export(Request $request)
    {
        $user = auth()->user();
        $documents = $this->getScopedQuery($user)->with(['user', 'approvals'])
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->whereDate('created_at', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('created_at', '<=', $request->to_date);
            })
            ->get();

        // Set locale ke English secara paksa khusus untuk PDF
        // Gunakan locale id untuk ekspor PDF
        app()->setLocale('id');

        $pdf = Pdf::loadView('reports.export', compact('documents'));

        return $pdf->download('report-' . now()->format('Y-m-d') . '.pdf');
    }
}
