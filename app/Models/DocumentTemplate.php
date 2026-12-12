<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'approval_type',
        'fields',
        'workflow',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'fields' => 'array',
        'workflow' => 'array',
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
     * Scope for active templates
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope by approval type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('approval_type', $type);
    }

    /**
     * Get roles or users that should be notified upon completion (Mengetahui / Tembusan)
     *
     * @return array
     */
    public function getNotifyRoles(): array
    {
        return $this->fields['notify_roles'] ?? [];
    }

    /**
     * Get dynamic integration mode with Finance Budget / BPD Ledger ('none', 'budget_commit', 'bpd_ledger').
     */
    public function getFinanceSyncMode(): string
    {
        $fields = is_array($this->fields) ? $this->fields : [];
        $mode = (string) ($fields['finance_sync_mode'] ?? 'none');

        return in_array($mode, ['budget_commit', 'bpd_ledger'], true) ? $mode : 'none';
    }

    /**
     * Get approval type label
     */
    public function getApprovalTypeLabelAttribute(): string
    {
        return match ($this->approval_type) {
            'only' => 'Approval Only',
            'po' => 'Approval to PO',
            'invoice' => 'Approval to Invoice',
            'loan' => 'Employee Loan',
            default => ucfirst($this->approval_type),
        };
    }
}
