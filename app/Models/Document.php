<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property-read \App\Models\User|null $user
 * @property-read \App\Models\DocumentTemplate|null $documentTemplate
 * @property-read \App\Models\PurchaseOrder|null $purchaseOrder
 */
class Document extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'document_number',
        'title',
        'description',
        'approval_type',
        'po_category',
        'status',
        'estimated_budget',
        'approved_budget',
        'priority',
        'user_id',
        'current_approver_id',
        'department',
        'template',
        'metadata',
        'submitted_at',
        'approved_at',
        'rejected_at',
        'completed_at',
        'rejection_reason',
        'approval_hash',
        // Revision fields
        'revision_notes',
        'revision_count',
        'original_budget',
        'revision_requested_by',
        'revision_requested_at',
        // Requester confirmation fields
        'confirmed_amount',
        'amount_changed_by',
        'amount_changed_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'current_approver_id' => 'integer',
        'metadata' => 'array',
        'estimated_budget' => 'decimal:2',
        'approved_budget' => 'decimal:2',
        'original_budget' => 'decimal:2',
        'confirmed_amount' => 'decimal:2',
        'revision_count' => 'integer',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'completed_at' => 'datetime',
        'revision_requested_at' => 'datetime',
        'amount_changed_at' => 'datetime',
    ];

    /**
     * Boot the model
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($document) {
            if (empty($document->document_number)) {
                $document->document_number = self::generateDocumentNumber();
            }
        });
    }

    /**
     * Generate unique document number
     */
    public static function generateDocumentNumber(): string
    {
        return \DB::transaction(function () {
            $prefix = 'DOC';
            $year = date('Y');
            $month = date('m');

            $lastDoc = self::withTrashed()
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->lockForUpdate()
                ->orderBy('id', 'desc')
                ->first();

            $sequence = $lastDoc ? (intval(substr($lastDoc->document_number, -4)) + 1) : 1;

            return sprintf('%s-%s%s-%04d', $prefix, $year, $month, $sequence);
        });
    }

    /**
     * Generate approval hash for QR code
     */
    public function generateApprovalHash(): string
    {
        $data = [
            'id' => $this->id,
            'number' => $this->document_number,
            'status' => $this->status,
            'approved_at' => $this->approved_at?->toISOString(),
        ];

        $this->approval_hash = hash('sha256', json_encode($data) . config('app.key'));
        $this->save();

        return $this->approval_hash;
    }

    /**
     * Verify document using hash
     */
    public static function verifyHash(string $hash): ?self
    {
        return self::where('approval_hash', $hash)->first();
    }

    // ==================== RELATIONSHIPS ====================

    /**
     * Get the requester (creator) of the document
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Alias for user() - the requester
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the current approver
     */
    public function currentApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_approver_id');
    }

    /**
     * Get the document template associated with this document
     */
    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template', 'code');
    }

    /**
     * Get users who should be notified as "Pihak Mengetahui" (Tembusan / Observers)
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function getNotifyUsers(): \Illuminate\Support\Collection
    {
        $template = $this->documentTemplate ?? DocumentTemplate::where('code', $this->template)->first();
        if (!$template) {
            return collect();
        }

        $notifyRoles = $template->getNotifyRoles();
        if (empty($notifyRoles)) {
            return collect();
        }

        $users = collect();
        foreach ($notifyRoles as $entry) {
            if (empty($entry)) {
                continue;
            }

            if (str_starts_with($entry, 'user:')) {
                $uid = (int) substr($entry, 5);
                $u = User::where('id', $uid)->where('is_active', true)->first();
                if ($u) {
                    $users->push($u);
                }
            } elseif (str_starts_with($entry, 'hierarchy:')) {
                $hRole = substr($entry, 10);
                try {
                    $wfService = app(\App\Services\ApprovalWorkflowService::class);
                    if ($hRole === 'atasan_langsung') {
                        $sup = $wfService->findDirectSupervisorForDocument($this);
                        if ($sup) {
                            $users->push($sup);
                        }
                    } elseif ($hRole === 'direktur') {
                        $dir = $wfService->findDivisionDirectorForDocument($this);
                        if ($dir) {
                            $users->push($dir);
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::warning("Error resolving hierarchy notify user [{$hRole}]: " . $e->getMessage());
                }
            } else {
                $roleName = str_starts_with($entry, 'role:') ? substr($entry, 5) : $entry;

                try {
                    $allRoleNames = \Spatie\Permission\Models\Role::pluck('name')->toArray();
                    $lowerRole = strtolower($roleName);

                    $targetRoles = array_values(array_filter($allRoleNames, function ($dbRole) use ($roleName, $lowerRole) {
                        $dbLower = strtolower($dbRole);
                        return $dbRole === $roleName 
                            || $dbLower === $lowerRole 
                            || str_replace(['_', '-'], ' ', $dbLower) === str_replace(['_', '-'], ' ', $lowerRole);
                    }));

                    if (empty($targetRoles)) {
                        $targetRoles = array_values(array_filter($allRoleNames, function ($dbRole) use ($lowerRole) {
                            return str_contains(strtolower($dbRole), $lowerRole);
                        }));
                    }

                    if (!empty($targetRoles)) {
                        $deptUsers = User::role($targetRoles)
                            ->where('department', $this->department)
                            ->where('is_active', true)
                            ->get();

                        if ($deptUsers->isNotEmpty()) {
                            $users = $users->merge($deptUsers);
                        } else {
                            $allRoleUsers = User::role($targetRoles)
                                ->where('is_active', true)
                                ->get();
                            $users = $users->merge($allRoleUsers);
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::warning("Error resolving notify users for role [{$roleName}]: " . $e->getMessage());
                }
            }
        }

        return $users->unique('id');
    }

    /**
     * Get all approval steps
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(DocumentApproval::class)->orderBy('approval_order');
    }

    /**
     * Get all attachments
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class);
    }

    /**
     * Get all comments
     */
    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get the purchase order for this document
     */
    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }

    /**
     * Get all purchase orders for this document
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Get the invoice for this document
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * Get all invoices for this document
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get BPD expenses linked to this document
     */
    public function bpdExpenses(): HasMany
    {
        return $this->hasMany(BpdExpense::class, 'document_id');
    }

    /**
     * Get BPD topups linked to this document
     */
    public function bpdTopups(): HasMany
    {
        return $this->hasMany(BpdTopup::class, 'document_id');
    }

    /**
     * Get approval logs
     */
    public function approvalLogs(): HasMany
    {
        return $this->hasMany(ApprovalLog::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get the employee loan for this document (for approval_type = 'loan')
     */
    public function employeeLoan(): HasOne
    {
        return $this->hasOne(EmployeeLoan::class);
    }

    // ==================== SCOPES ====================

    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', [
            'pending', 'supervisor_review', 'manager_review', 'hrd_review',
            'hrd_coordinator_review', 'purchasing_review',
            'director_review', 'finance_review', 'presiden_review',
        ]);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeCompleted($query)
    {
        return $query->whereIn('status', ['completed', 'paid', 'paid_off']);
    }

    public function scopeForApprover($query, User $user)
    {
        return $query->where('current_approver_id', $user->id);
    }

    public function scopeByDepartment($query, string $department)
    {
        return $query->where('department', $department);
    }

    public function scopeByApprovalType($query, string $type)
    {
        return $query->where('approval_type', $type);
    }

    /**
     * Scope query to financial documents
     */
    public function scopeFinancial($query)
    {
        $syncCodes = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('document_templates')) {
            $syncCodes = DocumentTemplate::withTrashed()
                ->get(['code', 'fields'])
                ->filter(fn (DocumentTemplate $t) => in_array($t->getFinanceSyncMode(), ['budget_commit', 'bpd_ledger'], true))
                ->pluck('code')
                ->filter()
                ->values()
                ->all();
        }

        return $query->where(function ($q) use ($syncCodes) {
            $q->whereIn('approval_type', ['po', 'po_internal', 'invoice', 'loan', 'purchase_request'])
              ->orWhere('estimated_budget', '>', 0)
              ->orWhere('approved_budget', '>', 0)
              ->orWhere('original_budget', '>', 0)
              ->orWhere('confirmed_amount', '>', 0)
              ->orWhereIn('status', ['finance_review', 'waiting_disbursement', 'disbursed', 'repaying', 'paid', 'paid_off']);

            if (!empty($syncCodes)) {
                $q->orWhereIn('template', $syncCodes);
            }
        });
    }

    // ==================== HELPERS ====================

    /**
     * Get the current active pending approval record for this document
     */
    public function currentApproval(): ?DocumentApproval
    {
        return $this->approvals->first(function ($appr) {
            return $appr->status === 'pending' && (int) $appr->approver_id === (int) $this->current_approver_id;
        });
    }

    /**
     * Check if the current active approver (or specified user) is permitted to edit details
     */
    public function canApproverEdit(?User $user = null): bool
    {
        $userId = $user ? $user->id : auth()->id();
        if (!$userId || (int) $userId !== (int) ($this->current_approver_id ?? 0)) {
            return false;
        }

        if (in_array($this->status, ['completed', 'rejected', 'draft', 'revision'])) {
            return false;
        }

        // 1. Check approval record in database
        $approval = $this->currentApproval();
        if ($approval && isset($approval->can_edit)) {
            if ($approval->can_edit) {
                return true;
            }
        }

        // 2. Fallback to template configuration for older documents or dynamically configured signers
        $template = $this->documentTemplate ?? null;
        if (!$template && $this->template) {
            $rawCode = is_object($this->template) ? ($this->template->code ?? '') : (string)$this->template;
            $template = DocumentTemplate::where('code', $rawCode)->first();
        }

        if ($template && !empty($template->fields['workflow_signers']) && $approval) {
            $signers = $template->fields['workflow_signers'];
            $workflow = $template->workflow ?? [];

            // Match by user ID explicitly targeted in workflow
            foreach ($workflow as $wfIdx => $wfRole) {
                if ($wfRole === 'user:' . $approval->approver_id && !empty($signers[$wfIdx]['can_edit'])) {
                    return true;
                }
            }

            // Match by approver role in workflow
            foreach ($workflow as $wfIdx => $wfRole) {
                if ($wfRole === $approval->approver_role || 
                    str_replace(['role:', 'hierarchy:'], '', (string)$wfRole) === str_replace(['role:', 'hierarchy:'], '', (string)$approval->approver_role)) {
                    if (!empty($signers[$wfIdx]['can_edit'])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Get synchronized estimated budget (falls back to grand total from dynamic metadata/tables)
     */
    public function getEstimatedBudgetAttribute($value): float
    {
        $val = (float) ($value ?? 0);

        if (!empty($this->metadata) && is_array($this->metadata)) {
            $metaTotal = 0;
            foreach ($this->metadata as $mKey => $mVal) {
                if (is_scalar($mVal) && is_numeric(str_replace(['.', ',', ' '], '', (string)$mVal))) {
                    $mKeyLow = strtolower(trim((string)$mKey));
                    $isExcludedKey = (bool)preg_match('/uang_saku|insidental|per_hari|\bjam\b|\bhari\b|\bpeserta\b|\borang\b|\bcuti\b|\bqty\b|\bkuantitas\b/i', $mKeyLow);
                    if (!$isExcludedKey && preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $mKeyLow)) {
                        $cand = (float)str_replace(['.', ',', ' '], '', (string)$mVal);
                        if ($cand > $metaTotal) {
                            $metaTotal = $cand;
                        }
                    }
                }
            }

            $tableSum = 0;
            foreach ($this->metadata as $mKey => $mVal) {
                if (is_array($mVal) && !empty($mVal)) {
                    foreach ($mVal as $tRow) {
                        if (is_array($tRow)) {
                            foreach ($tRow as $colName => $colVal) {
                                if (preg_match('/harga|biaya|nominal|tarif|price|subtotal|total|rp/i', (string)$colName)) {
                                    $cNum = (float)str_replace(['.', ',', ' '], '', (string)$colVal);
                                    if ($cNum > 0) $tableSum += $cNum;
                                }
                            }
                        }
                    }
                }
            }

            $grandTotal = $metaTotal;
            if ($tableSum > 0 && ($metaTotal == 0 || ($metaTotal < ($metaTotal + $tableSum) && $val <= $tableSum))) {
                $grandTotal = $metaTotal + $tableSum;
            }

            if ($grandTotal > $val) {
                return $grandTotal;
            }
        }

        return $val;
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'pending' => 'Menunggu Review',
            'revision' => 'Perlu Direvisi',
            'pending_requester_confirmation' => 'Konfirmasi Nominal',
            'supervisor_review' => 'Review Supervisor',
            'manager_review' => 'Review Manager',
            'hrd_review' => 'Review HRD',
            'hrd_coordinator_review' => 'Review HRD Coordinator',
            'purchasing_review' => 'Review Purchasing',
            'director_review' => 'Review Direktur',
            'finance_review' => 'Review Finance',
            'presiden_review' => 'Review Presiden Direktur',
            'waiting_disbursement' => 'Menunggu Pencairan',
            'disbursed' => 'Dicairkan',
            'repaying' => 'Dalam Cicilan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'completed' => 'Selesai',
            'paid' => $this->approval_type === 'loan' ? 'Lunas' : 'Dibayar',
            'paid_off' => 'Lunas',
            default => ucfirst($this->status),
        };
    }

    /**
     * Get status color for UI
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'gray',
            'revision' => 'orange',
            'pending_requester_confirmation' => 'amber',
            'pending', 'supervisor_review', 'manager_review', 'hrd_review',
            'hrd_coordinator_review', 'purchasing_review',
            'director_review', 'finance_review', 'presiden_review' => 'yellow',
            'waiting_disbursement' => 'blue',
            'disbursed' => 'indigo',
            'repaying' => 'indigo',
            'approved' => 'green',
            'rejected' => 'red',
            'completed', 'paid', 'paid_off' => 'emerald',
            default => 'gray',
        };
    }

    /**
     * Get approval type label
     */
    public function getApprovalTypeLabelAttribute(): string
    {
        return match ($this->approval_type) {
            'only' => 'Approval Only',
            'po' => $this->po_category === 'internal' ? 'PO Internal' : 'Approval to PO',
            'invoice' => 'Approval to Invoice',
            'loan' => 'Pinjaman Karyawan',
            default => ucfirst($this->approval_type),
        };
    }

    /**
     * Get priority label
     */
    public function getPriorityLabelAttribute(): string
    {
        return match ($this->priority) {
            'low' => 'Rendah',
            'normal' => 'Normal',
            'high' => 'Tinggi',
            'urgent' => 'Urgent',
            default => ucfirst($this->priority),
        };
    }

    /**
     * Get priority color
     */
    public function getPriorityColorAttribute(): string
    {
        return match ($this->priority) {
            'low' => 'gray',
            'normal' => 'blue',
            'high' => 'orange',
            'urgent' => 'red',
            default => 'gray',
        };
    }

    /**
     * Check if document can be edited
     */
    public function canEdit(): bool
    {
        return in_array($this->status, ['draft', 'revision', 'pending_requester_confirmation']);
    }

    /**
     * Check if document can be submitted
     */
    public function canSubmit(): bool
    {
        return in_array($this->status, ['draft', 'revision', 'pending_requester_confirmation']);
    }

    /**
     * Check if document can be deleted
     */
    public function canDelete(): bool
    {
        return in_array($this->status, ['draft', 'rejected']);
    }

    /**
     * Check if document is in approval process
     */
    public function isInApproval(): bool
    {
        return in_array($this->status, [
            'pending', 'supervisor_review', 'manager_review', 'hrd_review',
            'hrd_coordinator_review', 'purchasing_review',
            'director_review', 'finance_review', 'presiden_review',
        ]);
    }

    /**
     * Check if document is finalized (no more changes)
     */
    public function isFinalized(): bool
    {
        return in_array($this->status, ['approved', 'rejected', 'completed', 'paid', 'paid_off', 'waiting_disbursement', 'disbursed', 'repaying']);
    }

    /**
     * Resolve finance/BPD integration mode configured on this document's template.
     */
    public function getFinanceSyncMode(): string
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('document_templates') || empty($this->template)) {
            return 'none';
        }

        $rawCode = is_object($this->template) ? ($this->template->code ?? '') : (string) $this->template;
        if ($rawCode === '') {
            return 'none';
        }

        $tpl = $this->relationLoaded('documentTemplate') && $this->documentTemplate
            ? $this->documentTemplate
            : DocumentTemplate::withTrashed()->where('code', $rawCode)->first();

        return $tpl?->getFinanceSyncMode() ?? 'none';
    }

    /**
     * Check whether approved budget on this document must reserve departmental Finance Budget.
     */
    public function isBudgetCommittedType(): bool
    {
        if (in_array($this->approval_type, ['po', 'po_internal'], true)) {
            return true;
        }

        return $this->approval_type === 'only' && $this->getFinanceSyncMode() === 'budget_commit';
    }

    /**
     * Check whether this document is bridged to the HRD BPD ledger.
     */
    public function isBpdLedgerType(): bool
    {
        return $this->getFinanceSyncMode() === 'bpd_ledger';
    }

    /**
     * Determine if this document is a financial document
     */
    public function isFinancial(): bool
    {
        if (in_array($this->approval_type, ['po', 'po_internal', 'invoice', 'loan', 'purchase_request'])) {
            return true;
        }

        if ($this->getFinanceSyncMode() !== 'none') {
            return true;
        }

        if ((float) $this->estimated_budget > 0
            || (float) $this->approved_budget > 0
            || (float) $this->original_budget > 0
            || (float) $this->confirmed_amount > 0) {
            return true;
        }

        if (in_array($this->status, ['finance_review', 'waiting_disbursement', 'disbursed', 'repaying', 'paid', 'paid_off'])) {
            return true;
        }

        if ($this->relationLoaded('purchaseOrder') && $this->purchaseOrder !== null) {
            return true;
        }

        if ($this->relationLoaded('invoice') && $this->invoice !== null) {
            return true;
        }

        if ($this->relationLoaded('employeeLoan') && $this->employeeLoan !== null) {
            return true;
        }

        return false;
    }

    /**
     * Get the next approval step
     */
    public function getNextApprovalStep(): ?string
    {
        // Note: Actual flow is determined by ApprovalWorkflowService based on approval_type
        return match ($this->status) {
            'pending' => 'supervisor_review',
            'supervisor_review' => 'manager_review',
            'manager_review' => 'hrd_review',
            'hrd_review' => 'finance_review',
            'finance_review' => 'director_review',
            'director_review' => 'presiden_review',
            'presiden_review' => 'approved',
            default => null,
        };
    }

    /**
     * Get current step role
     */
    public function getCurrentStepRole(): ?string
    {
        return match ($this->status) {
            'pending', 'supervisor_review' => 'supervisor',
            'manager_review' => 'manager',
            'hrd_review' => 'hrd',
            'hrd_coordinator_review' => 'hrd_coordinator',
            'purchasing_review' => 'purchasing',
            'director_review' => 'direktur',
            'finance_review' => 'finance',
            'presiden_review' => 'presiden_direktur',
            default => null,
        };
    }

    /**
     * Check if document is in revision
     */
    public function isRevision(): bool
    {
        return $this->status === 'revision';
    }

    /**
     * Get the latest approved finance-step record that set an approved_amount.
     * Matches role slugs dynamically (e.g. "finance", "role:finance", "Manager Finance"), excluding directors.
     */
    public function getLatestFinanceApproval(): ?DocumentApproval
    {
        $approvals = $this->relationLoaded('approvals')
            ? $this->approvals->where('status', 'approved')->whereNotNull('approved_amount')
            : $this->approvals()->where('status', 'approved')->whereNotNull('approved_amount')->get();

        return $approvals->first(function (DocumentApproval $approval): bool {
            $clean = preg_replace('/^(role:|hierarchy:)/', '', (string) $approval->approver_role);
            return matches_keyword_boundary($clean, 'finance') && stripos($clean, 'direktur') === false;
        });
    }

    /**
     * Get the user who requested revision
     */
    public function revisionRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revision_requested_by');
    }
}
