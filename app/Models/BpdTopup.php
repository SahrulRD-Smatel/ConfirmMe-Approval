<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bpd_period_id
 * @property \Carbon\Carbon|null $topup_date
 * @property string|float $amount
 * @property string $description
 * @property string|null $notes
 * @property string|null $attachment_path
 * @property string|null $attachment_original_name
 * @property int|null $created_by
 * @property-read BpdPeriod $period
 */
class BpdTopup extends Model
{
    use HasFactory;

    protected $fillable = [
        'bpd_period_id',
        'topup_date',
        'amount',
        'description',
        'notes',
        'attachment_path',
        'attachment_original_name',
        'created_by',
    ];

    protected $casts = [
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
