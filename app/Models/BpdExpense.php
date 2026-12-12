<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bpd_period_id
 * @property int|null $document_id
 * @property string|null $source_key
 * @property string $category
 * @property string $title
 * @property string|null $description
 * @property string|float $unit_cost
 * @property int $quantity
 * @property string|float $total_amount
 * @property string $person_name
 * @property \Carbon\Carbon|null $expense_date
 * @property string $project_name
 * @property string|null $receipt_path
 * @property string|null $receipt_original_name
 * @property int|null $created_by
 * @property-read BpdPeriod $period
 * @property-read Document|null $document
 */
class BpdExpense extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'BPD / Uang Harian',
        'Tiket Transportasi',
        'Hotel / Penginapan',
        'Claim Transport',
        'Operasional Lapangan',
        'Lainnya',
    ];

    protected $fillable = [
        'bpd_period_id',
        'document_id',
        'source_key',
        'category',
        'title',
        'description',
        'unit_cost',
        'quantity',
        'total_amount',
        'person_name',
        'expense_date',
        'project_name',
        'receipt_path',
        'receipt_original_name',
        'created_by',
    ];

    protected $casts = [
        'document_id' => 'integer',
        'expense_date' => 'date',
        'unit_cost' => 'decimal:2',
        'quantity' => 'integer',
        'total_amount' => 'decimal:2',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
