<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Budget extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'department',
        'fiscal_year',
        'total_amount',
        'used_amount',
        'reserved_amount',
        'committed_budget',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'total_amount' => 'decimal:2',
        'used_amount' => 'decimal:2',
        'reserved_amount' => 'decimal:2',
        'committed_budget' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /**
     * Get the creator
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get available budget (remaining = total - used - committed)
     */
    public function getAvailableAmountAttribute(): float
    {
        return $this->total_amount - $this->used_amount - $this->committed_budget;
    }

    /**
     * Get usage percentage
     */
    public function getUsagePercentageAttribute(): float
    {
        if ($this->total_amount <= 0) {
            return 0;
        }
        return round(($this->used_amount / $this->total_amount) * 100, 2);
    }

    /**
     * Check if budget has sufficient funds
     */
    public function hasSufficientFunds(float $amount): bool
    {
        return $this->available_amount >= $amount;
    }

    /**
     * Reserve amount
     */
    public function reserve(float $amount): bool
    {
        if (!$this->hasSufficientFunds($amount)) {
            return false;
        }

        $this->increment('reserved_amount', $amount);
        return true;
    }

    /**
     * Release reserved amount
     */
    public function releaseReserved(float $amount): void
    {
        $this->decrement('reserved_amount', min($amount, $this->reserved_amount));
    }

    /**
     * Use budget (move from reserved to used)
     */
    public function use(float $amount): void
    {
        $this->decrement('reserved_amount', min($amount, $this->reserved_amount));
        $this->increment('used_amount', $amount);
    }

    /**
     * Scope for active budgets
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope by fiscal year
     */
    public function scopeForYear($query, int $year)
    {
        return $query->where('fiscal_year', $year);
    }

    /**
     * Scope by department
     */
    public function scopeForDepartment($query, ?string $department)
    {
        return $query->where('department', $department);
    }

    /**
     * Resolve the active budget belonging to a document via explicit budget_code
     * or department alias matching within the target fiscal year.
     */
    public static function resolveForDocument(?Document $document, ?int $preferredYear = null): ?self
    {
        if (!$document) {
            return null;
        }

        $targetYear = $preferredYear ?? ($document->approved_at?->year ?? (int) date('Y'));
        $meta = is_array($document->metadata) ? $document->metadata : [];
        $budgetCode = trim((string) ($meta['budget_code'] ?? ''));

        if ($budgetCode !== '') {
            $lowerCode = mb_strtolower($budgetCode);
            $byCode = self::active()
                ->forYear($targetYear)
                ->whereRaw('LOWER(code) = ?', [$lowerCode])
                ->first();

            if (!$byCode && $targetYear !== (int) date('Y')) {
                $byCode = self::active()
                    ->forYear((int) date('Y'))
                    ->whereRaw('LOWER(code) = ?', [$lowerCode])
                    ->first();
            }

            if (!$byCode) {
                $byCode = self::active()
                    ->whereRaw('LOWER(code) = ?', [$lowerCode])
                    ->orderByDesc('fiscal_year')
                    ->first();
            }

            if ($byCode) {
                return $byCode;
            }
        }

        if (!empty($document->department)) {
            $deptCandidates = [trim((string) $document->department)];
            if (Schema::hasTable('departments')) {
                $deptModel = Department::query()
                    ->whereRaw('LOWER(name) = ? OR LOWER(code) = ?', [
                        mb_strtolower($deptCandidates[0]),
                        mb_strtolower($deptCandidates[0]),
                    ])
                    ->first();
                if ($deptModel) {
                    $deptCandidates = array_values(array_unique(array_filter([
                        $deptCandidates[0],
                        trim((string) $deptModel->name),
                        trim((string) $deptModel->code),
                    ])));
                }
            }

            $lowerCandidates = array_map(fn (string $d) => mb_strtolower($d), $deptCandidates);

            $budget = self::active()
                ->forYear($targetYear)
                ->where(function ($q) use ($lowerCandidates) {
                    foreach ($lowerCandidates as $cand) {
                        $q->orWhereRaw('LOWER(department) = ?', [$cand]);
                    }
                })
                ->first();

            if (!$budget && $targetYear !== (int) date('Y')) {
                $budget = self::active()
                    ->forYear((int) date('Y'))
                    ->where(function ($q) use ($lowerCandidates) {
                        foreach ($lowerCandidates as $cand) {
                            $q->orWhereRaw('LOWER(department) = ?', [$cand]);
                        }
                    })
                    ->first();
            }

            if ($budget) {
                return $budget;
            }
        }

        // Dynamic central pool fallback (configured via workflow_settings.default_budget_code — Zero Hardcoding)
        return self::resolveDefaultPoolBudget($targetYear);
    }

    /**
     * Resolve the optional shared/central pool budget configured in workflow_settings.default_budget_code.
     */
    public static function resolveDefaultPoolBudget(?int $targetYear = null): ?self
    {
        if (!Schema::hasTable('workflow_settings')) {
            return null;
        }

        $configured = WorkflowSetting::get('default_budget_code', '');
        $code = is_string($configured) ? trim($configured) : '';
        if ($code === '') {
            return null;
        }

        $lowerCode = mb_strtolower($code);
        $year = $targetYear ?? (int) date('Y');

        $pool = self::active()
            ->forYear($year)
            ->whereRaw('LOWER(code) = ?', [$lowerCode])
            ->first();

        if (!$pool && $year !== (int) date('Y')) {
            $pool = self::active()
                ->forYear((int) date('Y'))
                ->whereRaw('LOWER(code) = ?', [$lowerCode])
                ->first();
        }

        if (!$pool) {
            $pool = self::active()
                ->whereRaw('LOWER(code) = ?', [$lowerCode])
                ->orderByDesc('fiscal_year')
                ->first();
        }

        return $pool;
    }

    /**
     * Synchronize committed_budget idempotently for a document so approval
     * completion and PO issuance never double-commit the same funds.
     */
    public function syncCommitmentForDocument(
        Document $document,
        float $targetAmount,
        bool $requireSufficientFunds = false
    ): float {
        $targetAmount = max(0.0, round($targetAmount, 2));

        $appliedDelta = DB::transaction(function () use ($document, $targetAmount, $requireSufficientFunds) {
            $lockedBudget = self::whereKey($this->id)->lockForUpdate()->first();
            if (!$lockedBudget) {
                return 0.0;
            }

            $hasLogsTable = Schema::hasTable('approval_logs');
            $alreadyCommitted = $lockedBudget->resolveCommittedAmountForDocument($document, $hasLogsTable);
            $delta = round($targetAmount - $alreadyCommitted, 2);

            if (abs($delta) < 0.01) {
                return 0.0;
            }

            if ($delta > 0) {
                if ($requireSufficientFunds && !$lockedBudget->hasSufficientFunds($delta)) {
                    return 0.0;
                }

                $lockedBudget->increment('committed_budget', $delta);
                $applied = $delta;
                $action = $alreadyCommitted > 0 ? 'budget_adjusted' : 'budget_committed';
            } else {
                $release = min(abs($delta), max(0.0, (float) ($lockedBudget->committed_budget ?? 0)));
                if ($release <= 0) {
                    return 0.0;
                }

                $lockedBudget->decrement('committed_budget', $release);
                $applied = -$release;
                $action = 'budget_adjusted';
            }

            if ($hasLogsTable) {
                ApprovalLog::create([
                    'document_id' => $document->id,
                    'user_id' => auth()->id() ?? $document->user_id ?? 1,
                    'action' => $action,
                    'from_status' => $document->status,
                    'to_status' => $document->status,
                    'description' => sprintf(
                        '%s (%s): Rp %s',
                        $action === 'budget_committed' ? 'Anggaran berkomitmen' : 'Penyesuaian komitmen anggaran',
                        $lockedBudget->code ?? $lockedBudget->department,
                        number_format(abs($applied), 0, ',', '.')
                    ),
                    'metadata' => [
                        'budget_id' => $lockedBudget->id,
                        'delta' => $applied,
                        'target_amount' => $targetAmount,
                    ],
                    'ip_address' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                ]);
            }

            return $applied;
        });

        $this->refresh();

        return $appliedDelta;
    }

    /**
     * Resolve how much budget is currently tracked as committed for the document.
     */
    protected function resolveCommittedAmountForDocument(Document $document, bool $hasLogsTable): float
    {
        if ($hasLogsTable) {
            $logs = ApprovalLog::where('document_id', $document->id)
                ->whereIn('action', ['budget_committed', 'budget_adjusted'])
                ->orderBy('id')
                ->get()
                ->filter(function (ApprovalLog $log) {
                    $meta = is_array($log->metadata) ? $log->metadata : [];
                    return (int) ($meta['budget_id'] ?? $this->id) === (int) $this->id;
                });

            if ($logs->isNotEmpty()) {
                $summed = $logs->sum(function (ApprovalLog $log) {
                    $meta = is_array($log->metadata) ? $log->metadata : [];
                    return (float) ($meta['delta'] ?? $meta['committed_amount'] ?? 0);
                });

                return max(0.0, round($summed, 2));
            }
        }

        // Legacy fallback for documents finalized before approval_logs budget tracking
        $approvedBudget = (float) ($document->approved_budget ?? 0);
        $wasWorkflowApproved = $document->isBudgetCommittedType()
            && $approvedBudget > 0
            && $document->approved_at !== null
            && $document->approvals()->where('status', 'approved')->exists();

        if ($wasWorkflowApproved && (float) ($this->committed_budget ?? 0) >= $approvedBudget) {
            return round($approvedBudget, 2);
        }

        return 0.0;
    }

    /**
     * Get formatted amounts
     */
    public function getFormattedTotalAttribute(): string
    {
        return 'Rp ' . number_format($this->total_amount, 0, ',', '.');
    }

    public function getFormattedUsedAttribute(): string
    {
        return 'Rp ' . number_format($this->used_amount, 0, ',', '.');
    }

    public function getFormattedAvailableAttribute(): string
    {
        return 'Rp ' . number_format($this->available_amount, 0, ',', '.');
    }

    /**
     * Resolve template codes configured with budget_commit finance sync mode.
     *
     * @return array<int, string>
     */
    public static function getBudgetCommitTemplateCodes(): array
    {
        if (!Schema::hasTable('document_templates')) {
            return [];
        }

        return DocumentTemplate::withTrashed()
            ->get(['code', 'fields'])
            ->filter(fn (DocumentTemplate $tpl) => $tpl->getFinanceSyncMode() === 'budget_commit')
            ->pluck('code')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Calculate expected used_amount for a budget from paid/partial invoices,
     * realized non-PO budget_commit documents, and synced BPD top-ups.
     */
    public static function calculateReconciledUsedAmount(self $budget): float
    {
        $totalUsed = 0.0;

        if (Schema::hasTable('invoices')) {
            $invoices = Invoice::with(['document', 'purchaseOrder.document'])
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) {
                    $q->where('paid_amount', '>', 0)->orWhere('status', 'paid');
                })
                ->where(function ($q) {
                    $q->whereHas('document')->orWhereHas('purchaseOrder.document');
                })
                ->get();

            foreach ($invoices as $invoice) {
                $doc = $invoice->document ?? $invoice->purchaseOrder?->document;
                if (!$doc) {
                    continue;
                }

                $fiscalYear = (int) ($doc->approved_at?->year ?? $invoice->paid_at?->year ?? $invoice->created_at?->year ?? $budget->fiscal_year);
                $resolvedBudget = self::resolveForDocument($doc, $fiscalYear);
                if (!$resolvedBudget || $resolvedBudget->id !== $budget->id) {
                    continue;
                }

                if ($invoice->status === 'paid') {
                    $paid = (float) ($invoice->paid_amount > 0 ? $invoice->paid_amount : $invoice->total_amount);
                } else {
                    $paid = (float) $invoice->paid_amount;
                }

                $totalUsed += max(0.0, $paid);
            }
        }

        $budgetCommitCodes = self::getBudgetCommitTemplateCodes();
        if (!empty($budgetCommitCodes) && Schema::hasTable('documents')) {
            $paidOnlyDocs = Document::where('approval_type', 'only')
                ->whereIn('template', $budgetCommitCodes)
                ->where('status', 'paid')
                ->get();

            foreach ($paidOnlyDocs as $doc) {
                $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
                $resolvedBudget = self::resolveForDocument($doc, $fiscalYear);
                if ($resolvedBudget && $resolvedBudget->id === $budget->id) {
                    $totalUsed += max(0.0, (float) ($doc->approved_budget ?: $doc->estimated_budget ?: 0));
                }
            }
        }

        if (Schema::hasTable('bpd_topups') && Schema::hasColumn('bpd_topups', 'budget_id')) {
            $bpdSynced = (float) BpdTopup::where('budget_id', $budget->id)
                ->sum('synced_budget_amount');
            $totalUsed += max(0.0, $bpdSynced);
        }

        return round($totalUsed, 2);
    }

    /**
     * Calculate expected committed_budget for a budget from approved PO/non-PO commitments.
     */
    public static function calculateReconciledCommittedAmount(self $budget): float
    {
        $totalCommitted = 0.0;

        if (Schema::hasTable('documents')) {
            $poDocs = Document::with(['purchaseOrder.invoices'])
                ->whereIn('approval_type', ['po', 'po_internal'])
                ->whereIn('status', ['approved', 'completed'])
                ->get();

            foreach ($poDocs as $doc) {
                $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
                $resolvedBudget = self::resolveForDocument($doc, $fiscalYear);
                if (!$resolvedBudget || $resolvedBudget->id !== $budget->id) {
                    continue;
                }

                /** @var \App\Models\PurchaseOrder|null $po */
                $po = $doc->purchaseOrder;
                if (!$po || $po->status === 'draft') {
                    $paidOnDoc = Schema::hasTable('invoices')
                        ? Invoice::where('document_id', $doc->id)
                            ->where('status', '!=', 'cancelled')
                            ->sum('paid_amount')
                        : 0;
                    $totalCommitted += max(0.0, (float) ($doc->approved_budget ?? 0) - (float) $paidOnDoc);
                } elseif ($po->status === 'issued') {
                    $totalCommitted += max(0.0, (float) $po->total_amount);
                } elseif ($po->status === 'completed') {
                    $unpaid = $po->invoices
                        ->whereNotIn('status', ['paid', 'cancelled'])
                        ->sum(fn ($inv) => max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount));
                    $totalCommitted += $unpaid;
                }
            }

            $budgetCommitCodes = self::getBudgetCommitTemplateCodes();
            if (!empty($budgetCommitCodes)) {
                $approvedOnlyDocs = Document::where('approval_type', 'only')
                    ->whereIn('template', $budgetCommitCodes)
                    ->where('status', 'approved')
                    ->get();

                foreach ($approvedOnlyDocs as $doc) {
                    $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
                    $resolvedBudget = self::resolveForDocument($doc, $fiscalYear);
                    if ($resolvedBudget && $resolvedBudget->id === $budget->id) {
                        $totalCommitted += max(0.0, (float) ($doc->approved_budget ?: $doc->estimated_budget ?: 0));
                    }
                }
            }
        }

        return round($totalCommitted, 2);
    }

    /**
     * Reconcile committed_budget and used_amount across all budgets.
     *
     * @return array{results: array<int, array<string, mixed>>, updated_count: int}
     */
    public static function reconcileAll(bool $apply = false): array
    {
        $budgets = self::orderBy('fiscal_year')->orderBy('department')->get();
        $results = [];
        $updatedCount = 0;

        foreach ($budgets as $budget) {
            if (empty($budget->department)) {
                continue;
            }

            $expectedUsed = self::calculateReconciledUsedAmount($budget);
            $expectedCommitted = self::calculateReconciledCommittedAmount($budget);

            $oldUsed = round((float) $budget->used_amount, 2);
            $oldCommitted = round((float) $budget->committed_budget, 2);
            $changed = abs($oldCommitted - $expectedCommitted) >= 0.01 || abs($oldUsed - $expectedUsed) >= 0.01;

            if ($apply && $changed) {
                DB::transaction(function () use ($budget, $expectedCommitted, $expectedUsed) {
                    $budget->update([
                        'committed_budget' => $expectedCommitted,
                        'used_amount' => $expectedUsed,
                    ]);
                });
                $updatedCount++;
            }

            $results[] = [
                'budget' => $budget,
                'old_committed' => $oldCommitted,
                'new_committed' => $expectedCommitted,
                'old_used' => $oldUsed,
                'new_used' => $expectedUsed,
                'changed' => $changed,
            ];
        }

        return [
            'results' => $results,
            'updated_count' => $updatedCount,
        ];
    }

    /**
     * Collect normalized actual budget outflows for a fiscal year across Invoices,
     * realized non-PO budget_commit documents, and synced BPD top-ups.
     *
     * @return array<int, array{source: string, month: int, department: ?string, amount: float}>
     */
    public static function collectActualOutflowsForYear(int $year): array
    {
        $events = [];

        if (Schema::hasTable('invoices')) {
            $invoices = Invoice::with(['document', 'purchaseOrder.document'])
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) {
                    $q->where('paid_amount', '>', 0)->orWhere('status', 'paid');
                })
                ->get();

            foreach ($invoices as $invoice) {
                $paid = (float) ($invoice->paid_amount > 0
                    ? $invoice->paid_amount
                    : ($invoice->status === 'paid' ? $invoice->total_amount : 0));
                if ($paid <= 0) {
                    continue;
                }

                $date = $invoice->paid_at ?? $invoice->updated_at ?? $invoice->invoice_date ?? $invoice->created_at;
                $dt = $date instanceof Carbon ? $date : ($date ? Carbon::parse($date) : null);
                if (!$dt || (int) $dt->year !== $year) {
                    continue;
                }

                $doc = $invoice->document ?? $invoice->purchaseOrder?->document;
                $dept = $doc ? (self::resolveForDocument($doc, $year)?->department ?? $doc->department) : null;

                $events[] = [
                    'source' => 'invoice',
                    'month' => (int) $dt->month,
                    'department' => $dept ? trim((string) $dept) : null,
                    'amount' => round($paid, 2),
                ];
            }
        }

        $budgetCommitCodes = self::getBudgetCommitTemplateCodes();
        if (!empty($budgetCommitCodes) && Schema::hasTable('documents')) {
            $paidDocs = Document::where('approval_type', 'only')
                ->whereIn('template', $budgetCommitCodes)
                ->where('status', 'paid')
                ->get();

            foreach ($paidDocs as $doc) {
                $amt = max(0.0, (float) ($doc->approved_budget ?: $doc->estimated_budget ?: 0));
                if ($amt <= 0) {
                    continue;
                }

                $date = $doc->completed_at ?? $doc->approved_at ?? $doc->updated_at ?? $doc->created_at;
                $dt = $date instanceof Carbon ? $date : ($date ? Carbon::parse($date) : null);
                if (!$dt || (int) $dt->year !== $year) {
                    continue;
                }

                $dept = self::resolveForDocument($doc, $year)?->department ?? $doc->department;

                $events[] = [
                    'source' => 'non_po',
                    'month' => (int) $dt->month,
                    'department' => $dept ? trim((string) $dept) : null,
                    'amount' => round($amt, 2),
                ];
            }
        }

        if (Schema::hasTable('bpd_topups') && Schema::hasColumn('bpd_topups', 'budget_id') && Schema::hasColumn('bpd_topups', 'synced_budget_amount')) {
            $topups = BpdTopup::with('budget')
                ->whereNotNull('budget_id')
                ->where('synced_budget_amount', '>', 0)
                ->get();

            foreach ($topups as $topup) {
                $amt = (float) $topup->synced_budget_amount;
                if ($amt <= 0) {
                    continue;
                }

                $date = $topup->topup_date ?? $topup->created_at;
                $dt = $date instanceof Carbon ? $date : ($date ? Carbon::parse($date) : null);
                if (!$dt || (int) $dt->year !== $year) {
                    continue;
                }

                $dept = $topup->budget?->department;

                $events[] = [
                    'source' => 'bpd_topup',
                    'month' => (int) $dt->month,
                    'department' => $dept ? trim((string) $dept) : null,
                    'amount' => round($amt, 2),
                ];
            }
        }

        return $events;
    }
}
