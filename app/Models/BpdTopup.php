<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bpd_period_id
 * @property int|null $document_id
 * @property int|null $budget_id
 * @property string|float $synced_budget_amount
 * @property \Carbon\Carbon|null $topup_date
 * @property string|float $amount
 * @property string $description
 * @property string|null $notes
 * @property string|null $attachment_path
 * @property string|null $attachment_original_name
 * @property int|null $created_by
 * @property-read BpdPeriod $period
 * @property-read Document|null $document
 * @property-read Budget|null $budget
 */
class BpdTopup extends Model
{
    use HasFactory;

    protected $fillable = [
        'bpd_period_id',
        'document_id',
        'budget_id',
        'synced_budget_amount',
        'topup_date',
        'amount',
        'description',
        'notes',
        'attachment_path',
        'attachment_original_name',
        'created_by',
    ];

    protected $casts = [
        'document_id' => 'integer',
        'budget_id' => 'integer',
        'synced_budget_amount' => 'decimal:2',
        'topup_date' => 'date',
        'amount' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<BpdPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BpdPeriod::class, 'bpd_period_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * @return BelongsTo<Budget, $this>
     */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class, 'budget_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
