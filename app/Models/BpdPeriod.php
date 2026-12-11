<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $year
 * @property int $month
 * @property string|float $opening_balance
 * @property string|float|null $manual_opening_balance
 * @property string|float $total_topup
 * @property string|float $total_expense
 * @property string|float $closing_balance
 * @property string $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $closed_by
 * @property \Carbon\Carbon|null $closed_at
 * @property-read float $total_income
 * @property-read bool $is_closed
 * @property-read string $period_label
 */
class BpdPeriod extends Model
{
    use HasFactory;

    protected $fillable = [
        'year',
        'month',
        'opening_balance',
        'manual_opening_balance',
        'total_topup',
        'total_expense',
        'closing_balance',
        'status',
        'notes',
        'created_by',
        'updated_by',
        'closed_by',
        'closed_at',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'opening_balance' => 'decimal:2',
        'manual_opening_balance' => 'decimal:2',
        'total_topup' => 'decimal:2',
        'total_expense' => 'decimal:2',
        'closing_balance' => 'decimal:2',
        'closed_at' => 'datetime',
    ];

    public function topups(): HasMany
    {
        return $this->hasMany(BpdTopup::class)->orderBy('topup_date')->orderBy('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(BpdExpense::class)->orderBy('expense_date')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function getTotalIncomeAttribute(): float
    {
        return (float) $this->opening_balance + (float) $this->total_topup;
    }

    public function getIsClosedAttribute(): bool
    {
        return $this->status === 'closed';
    }

    public function getPeriodLabelAttribute(): string
    {
        return self::monthName($this->month) . ' ' . $this->year;
    }

    public static function monthName(int $month): string
    {
        $names = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $names[$month] ?? (string) $month;
    }
}
