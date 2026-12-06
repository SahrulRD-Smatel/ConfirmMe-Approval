<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\ApprovalLog;
use App\Models\EmployeeLoan;
use App\Models\PurchaseOrder;
use App\Models\Invoice;
use App\Services\ApprovalWorkflowService;
use App\Http\Controllers\TwoFactorController;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExecutiveController extends Controller
{
    private const OVERDUE_DAYS = 7;
    private const FINALIZED_SPENDING_STATUSES = ['approved', 'completed', 'paid'];

    protected ApprovalWorkflowService $workflowService;

    public function __construct(ApprovalWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Executive Dashboard - High-level strategic overview
     */
    public function dashboard()
    {
        $user = auth()->user();
        $overdueCutoff = $this->getOverdueCutoff();

        // Pending approvals for executive (documents in presiden_review status)
        $pendingApprovals = $this->orderPendingApprovals(
            Document::where('status', 'presiden_review')
                ->where('current_approver_id', $user->id)
                ->with(['user', 'approvals'])
        )->get();

        $pendingApprovals->each(function (Document $doc) use ($overdueCutoff) {
            $enteredAt = $this->getExecutiveQueueEnteredAt($doc);
            $doc->executive_waiting_since = $enteredAt;
            $doc->is_executive_overdue = $enteredAt->lt($overdueCutoff);
        });

        // Calculate stats (aligned with Finance-approved amounts when present)
        $pendingTotalValue = $pendingApprovals->sum(function (Document $doc) {
            $financeApproval = $doc->approvals
                ->where('approver_role', 'finance')
                ->where('status', 'approved')
                ->first(fn ($a) => $a->approved_amount !== null);

            if ($financeApproval) {
                return (float) $financeApproval->approved_amount;
            }
            if ($doc->approval_type === 'loan' && isset($doc->metadata['loan_amount'])) {
                return (float) $doc->metadata['loan_amount'];
            }
            return (float) ($doc->estimated_budget ?? 0);
        });

        $stats = [
            'pending_count' => $pendingApprovals->count(),
            'pending_total_value' => $pendingTotalValue,
            'urgent_count' => $pendingApprovals->where('priority', 'urgent')->count(),
            'overdue_count' => $pendingApprovals->filter(fn (Document $d) => (bool) ($d->is_executive_overdue ?? false))->count(),
        ];

        // Monthly spending data (continuous 6 calendar months, filling empty months with 0)
        $monthlySpending = $this->buildSixMonthSpendingSeries();

        // Division distribution (All finalized non-loan documents with budget this year, keeping completed/paid history)
        $divisionData = $this->finalizedSpendingDocuments()
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->where('approved_at', '>=', now()->startOfYear())
            ->where('approved_budget', '>', 0)
            ->select('department', DB::raw('SUM(approved_budget) as total'))
            ->groupBy('department')
            ->get();

        // Approval type distribution in pending review
        $typeData = Document::where('status', 'presiden_review')
            ->select('approval_type', DB::raw('COUNT(*) as count'))
            ->groupBy('approval_type')
            ->get();

        // Financial Comprehensive Metrics
        $year = now()->year;
        $currentMonth = now()->month;
        $lastMonthDate = now()->subMonthNoOverflow();
        $lastMonth = $lastMonthDate->month;
        $lastMonthYear = $lastMonthDate->year;

        $calculateGrowth = function ($current, $last) {
            if ($last == 0) {
                return $current > 0 ? 100 : 0;
            }
            return round((($current - $last) / $last) * 100, 1);
        };

        $sumFinalizedPeriod = function (?string $approvalType, int $targetYear, ?int $targetMonth = null): float {
            $query = $this->finalizedSpendingDocuments()
                ->whereYear('approved_at', $targetYear);

            if ($approvalType === 'po') {
                $query->whereIn('approval_type', ['po', 'po_internal']);
            }

            if ($targetMonth !== null) {
                $query->whereMonth('approved_at', $targetMonth);
            }

            return (float) $query->sum('approved_budget');
        };

        // Total Company Spending (all finalized non-loan documents, preserving paid/completed history)
        $totalThisYear = $sumFinalizedPeriod(null, $year);
        $totalThisMonth = $sumFinalizedPeriod(null, $year, $currentMonth);
        $totalLastMonth = $sumFinalizedPeriod(null, $lastMonthYear, $lastMonth);
        $totalGrowth = $calculateGrowth($totalThisMonth, $totalLastMonth);

        // PO (External & Internal, including POs that later transitioned to completed/paid)
        $poThisYear = $sumFinalizedPeriod('po', $year);
        $poThisMonth = $sumFinalizedPeriod('po', $year, $currentMonth);
        $poLastMonth = $sumFinalizedPeriod('po', $lastMonthYear, $lastMonth);
        $poGrowth = $calculateGrowth($poThisMonth, $poLastMonth);

        // Invoice
        $invThisYear = Invoice::where('status', 'paid')->whereYear('paid_at', $year)->sum('total_amount');
        $invThisMonth = Invoice::where('status', 'paid')->whereYear('paid_at', $year)->whereMonth('paid_at', $currentMonth)->sum('total_amount');
        $invLastMonth = Invoice::where('status', 'paid')->whereYear('paid_at', $lastMonthYear)->whereMonth('paid_at', $lastMonth)->sum('total_amount');
        $invGrowth = $calculateGrowth($invThisMonth, $invLastMonth);

        // Active Employee Loans (synchronized with EmployeeLoan::active() outstanding balance)
        $loanActiveTotal = (float) EmployeeLoan::active()->sum('outstanding_amount');
        $loanThisMonth = (float) EmployeeLoan::active()->whereYear('disbursement_date', $year)->whereMonth('disbursement_date', $currentMonth)->sum('loan_amount');
        $loanLastMonth = (float) EmployeeLoan::active()->whereYear('disbursement_date', $lastMonthYear)->whereMonth('disbursement_date', $lastMonth)->sum('loan_amount');
        $loanGrowth = $calculateGrowth($loanThisMonth, $loanLastMonth);

        $financeStats = [
            'total' => ['value' => $totalThisYear, 'growth' => $totalGrowth],
            'po' => ['value' => $poThisYear, 'growth' => $poGrowth],
            'invoice' => ['value' => $invThisYear, 'growth' => $invGrowth],
            'loan' => ['value' => $loanActiveTotal, 'growth' => $loanGrowth],
        ];

        return view('executive.dashboard', compact(
            'stats',
            'pendingApprovals',
            'monthlySpending',
            'divisionData',
            'typeData',
            'financeStats'
        ));
    }

    /**
     * Approval Queue - Documents pending presiden approval
     */
    public function approvals(Request $request)
    {
        $user = auth()->user();
        $overdueCutoff = $this->getOverdueCutoff();

        $query = Document::where('status', 'presiden_review')
            ->where('current_approver_id', $user->id)
            ->with(['user', 'approvals']);

        // Filters
        if ($request->filled('type')) {
            $this->applyDocumentTypeFilter($query, (string) $request->type);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        if ($request->filled('division')) {
            $query->where('department', $request->division);
        }

        if ($request->boolean('overdue')) {
            $this->applyOverdueScope($query, $overdueCutoff);
        }

        // Sort by priority (urgent first), then oldest first (driver-portable CASE expression)
        $documents = $this->orderPendingApprovals($query)->paginate(10);

        $documents->getCollection()->each(function (Document $doc) use ($overdueCutoff) {
            $enteredAt = $this->getExecutiveQueueEnteredAt($doc);
            $doc->executive_waiting_since = $enteredAt;
            $doc->is_executive_overdue = $enteredAt->lt($overdueCutoff);
        });

        $departments = \App\Models\Department::orderBy('name')->pluck('name');

        return view('executive.approvals', compact('documents', 'departments'));
    }

    /**
     * Show single document for approval (read-only + action)
     */
    public function showApproval(Document $document)
    {
        $user = auth()->user();

        // Verify this document is pending presiden approval
        if ($document->status !== 'presiden_review' || (int) $document->current_approver_id !== (int) $user->id) {
            abort(403, 'Dokumen ini tidak dalam antrian approval Anda.');
        }

        // Check if 2FA is required
        $requires2FA = TwoFactorController::isRequired($document);

        // Load relationships
        $document->load([
            'user',
            'approvals.approver',
            'attachments',
            'approvalLogs.user'
        ]);

        return view('executive.approval-show', compact('document', 'requires2FA'));
    }

    /**
     * Approve document
     */
    public function approve(Request $request, Document $document)
    {
        $user = auth()->user();

        // Verify ownership
        if ((int) $document->current_approver_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'comment' => 'nullable|string|max:1000',
        ]);

        // Check 2FA
        if (TwoFactorController::isRequired($document)) {
            // Store pending approval data in session for processing after 2FA
            session()->put("pending_approval_{$document->id}", [
                'action' => 'approved',
                'comment' => $validated['comment'] ?? null,
            ]);

            return redirect()->route('2fa.show', $document)
                ->with('info', 'Verifikasi 2FA diperlukan untuk approval ini.');
        }

        $this->workflowService->processApproval($document, $user, 'approved', $validated['comment'] ?? null);

        ApprovalLog::log($document, 'approved', 'Dokumen disetujui oleh ' . $user->name);

        return redirect()->route('executive.approvals')
            ->with('success', 'Dokumen berhasil disetujui.');
    }

    /**
     * Reject document
     */
    public function reject(Request $request, Document $document)
    {
        $user = auth()->user();

        // Verify ownership
        if ((int) $document->current_approver_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'comment' => 'required|string|max:1000',
        ]);

        // Check 2FA
        if (TwoFactorController::isRequired($document)) {
            // Store pending rejection data in session for processing after 2FA
            session()->put("pending_approval_{$document->id}", [
                'action' => 'rejected',
                'comment' => $validated['comment'],
            ]);

            return redirect()->route('2fa.show', $document)
                ->with('info', 'Verifikasi 2FA diperlukan untuk penolakan ini.');
        }

        $this->workflowService->processApproval($document, $user, 'rejected', $validated['comment']);

        ApprovalLog::log($document, 'rejected', 'Dokumen ditolak oleh ' . $user->name . ': ' . $validated['comment']);

        return redirect()->route('executive.approvals')
            ->with('success', 'Dokumen ditolak.');
    }

    /**
     * Request revision on document — return to requester for edits
     */
    public function revise(Request $request, Document $document)
    {
        $user = auth()->user();

        // Verify ownership
        if ((int) $document->current_approver_id !== (int) $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'comment' => 'required|string|max:1000',
        ], [
            'comment.required' => 'Catatan revisi wajib diisi.',
        ]);

        $this->workflowService->processApproval($document, $user, 'revision', $validated['comment']);

        ApprovalLog::log($document, 'revision', 'Permintaan revisi oleh ' . $user->name . ': ' . $validated['comment']);

        return redirect()->route('executive.approvals')
            ->with('success', 'Permintaan revisi telah dikirim ke pemohon.');
    }


    /**
     * Audit & History - Strategic decision log (view-only)
     */
    public function audit(Request $request)
    {
        $query = ApprovalLog::whereIn('action', ['approved', 'rejected'])
            ->with(['document' => fn ($q) => $q->withTrashed(), 'user']);

        // Filter by high-value only
        if ($request->boolean('high_value')) {
            $query->whereHas('document', function ($q) {
                $q->where('approved_budget', '>=', 100000000)
                  ->orWhere('estimated_budget', '>=', 100000000);
            });
        }

        // Filter by type
        if ($request->filled('type')) {
            $typeFilter = (string) $request->type;
            $query->whereHas('document', function ($q) use ($typeFilter) {
                $this->applyDocumentTypeFilter($q, $typeFilter);
            });
        }

        // Filter by date range
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->to . ' 23:59:59');
        }

        $logs = $query->orderByDesc('created_at')
            ->paginate(20);

        return view('executive.audit', compact('logs'));
    }

    /**
     * Build continuous 6-calendar-month spending series filling empty months with zero.
     */
    private function buildSixMonthSpendingSeries(): Collection
    {
        $sixMonthsStart = now()->startOfMonth()->subMonths(5);
        $driver = DB::connection()->getDriverName();
        $monthExpr = $driver === 'sqlite'
            ? "CAST(strftime('%m', approved_at) AS INTEGER)"
            : 'MONTH(approved_at)';
        $yearExpr = $driver === 'sqlite'
            ? "CAST(strftime('%Y', approved_at) AS INTEGER)"
            : 'YEAR(approved_at)';

        $rows = $this->finalizedSpendingDocuments()
            ->where('approved_at', '>=', $sixMonthsStart)
            ->where('approved_budget', '>', 0)
            ->select(
                DB::raw("{$monthExpr} as month"),
                DB::raw("{$yearExpr} as year"),
                DB::raw('SUM(approved_budget) as total')
            )
            ->groupBy(DB::raw($yearExpr), DB::raw($monthExpr))
            ->get()
            ->keyBy(fn ($item) => sprintf('%04d-%02d', (int) $item->year, (int) $item->month));

        $series = collect();
        for ($i = 0; $i < 6; $i++) {
            $cursor = $sixMonthsStart->copy()->addMonths($i);
            $key = $cursor->format('Y-m');
            $matched = $rows->get($key);

            $series->push((object) [
                'month' => (int) $cursor->month,
                'year' => (int) $cursor->year,
                'label' => $cursor->format('m/Y'),
                'total' => $matched ? (float) $matched->total : 0.0,
            ]);
        }

        return $series;
    }

    /**
     * Scope documents to finalized non-loan requests so approved spending and PO
     * totals stay counted after transitioning to completed or paid.
     */
    private function finalizedSpendingDocuments(): Builder
    {
        return Document::whereIn('status', self::FINALIZED_SPENDING_STATUSES)
            ->where(function (Builder $query) {
                $query->whereNull('approval_type')
                    ->orWhere('approval_type', '!=', 'loan');
            });
    }

    private function orderPendingApprovals(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 WHEN 'low' THEN 4 ELSE 5 END")
            ->orderBy('created_at', 'asc');
    }

    private function applyDocumentTypeFilter(Builder $query, string $type): Builder
    {
        if ($type === 'po_internal') {
            return $query->where('approval_type', 'po')->where('po_category', 'internal');
        }

        return $query->where('approval_type', $type);
    }

    private function getOverdueCutoff(): Carbon
    {
        return now()->subDays(self::OVERDUE_DAYS);
    }

    private function getExecutiveQueueEnteredAt(Document $document): Carbon
    {
        $latestPriorAction = $document->approvals
            ->whereIn('status', ['approved', 'skipped'])
            ->whereNotNull('action_at')
            ->sortByDesc('action_at')
            ->first();

        if ($latestPriorAction && $latestPriorAction->action_at) {
            return Carbon::parse($latestPriorAction->action_at);
        }

        return Carbon::parse($document->submitted_at ?? $document->created_at);
    }

    private function applyOverdueScope(Builder $query, Carbon $cutoff): Builder
    {
        return $query->where(function (Builder $outer) use ($cutoff) {
            $outer->where(function (Builder $hasPrior) use ($cutoff) {
                $hasPrior->whereHas('approvals', function (Builder $q) {
                    $q->whereIn('status', ['approved', 'skipped'])
                        ->whereNotNull('action_at');
                })->whereDoesntHave('approvals', function (Builder $q) use ($cutoff) {
                    $q->whereIn('status', ['approved', 'skipped'])
                        ->where('action_at', '>=', $cutoff);
                });
            })->orWhere(function (Builder $noPrior) use ($cutoff) {
                $noPrior->whereDoesntHave('approvals', function (Builder $q) {
                    $q->whereIn('status', ['approved', 'skipped'])
                        ->whereNotNull('action_at');
                })->where(function (Builder $dateQ) use ($cutoff) {
                    $dateQ->where('submitted_at', '<', $cutoff)
                        ->orWhere(function (Builder $fallbackQ) use ($cutoff) {
                            $fallbackQ->whereNull('submitted_at')
                                ->where('created_at', '<', $cutoff);
                        });
                });
            });
        });
    }
}
