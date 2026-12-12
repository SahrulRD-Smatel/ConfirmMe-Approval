<?php

namespace App\Models;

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

        if (empty($document->department)) {
            return null;
        }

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

        return $budget;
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
}
