<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BpdExpense;
use App\Models\BpdPeriod;
use App\Models\BpdTopup;
use App\Models\Budget;
use App\Models\Document;
use App\Models\DocumentTemplate;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Rap2hpoutre\FastExcel\FastExcel;

class BpdReportService
{
    /**
     * Retrieve or initialize a monthly BPD period and ensure ledger continuity.
     */
    public function getOrCreatePeriod(int $year, int $month, ?int $userId = null): BpdPeriod
    {
        return DB::transaction(function () use ($year, $month, $userId) {
            $period = BpdPeriod::where('year', $year)->where('month', $month)->first();

            if (!$period) {
                $period = BpdPeriod::firstOrCreate(
                    ['year' => $year, 'month' => $month],
                    [
                        'opening_balance' => 0,
                        'manual_opening_balance' => null,
                        'total_topup' => 0,
                        'total_expense' => 0,
                        'closing_balance' => 0,
                        'status' => 'open',
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]
                );

                $this->recalculateChain();
                $period->refresh();
            }

            return $period;
        });
    }

    /**
     * Recalculate opening_balance, total_topup, total_expense, and closing_balance
     * sequentially across every chronological BPD period to prevent carry-over drift.
     */
    public function recalculateChain(): void
    {
        DB::transaction(function () {
            $periods = BpdPeriod::query()
                ->orderBy('year')
                ->orderBy('month')
                ->lockForUpdate()
                ->get();

            $topupTotals = BpdTopup::query()
                ->selectRaw('bpd_period_id, COALESCE(SUM(amount), 0) as total')
                ->groupBy('bpd_period_id')
                ->pluck('total', 'bpd_period_id');

            $expenseTotals = BpdExpense::query()
                ->selectRaw('bpd_period_id, COALESCE(SUM(total_amount), 0) as total')
                ->groupBy('bpd_period_id')
                ->pluck('total', 'bpd_period_id');

            $previousClosing = 0.0;

            foreach ($periods as $period) {
                $opening = $period->manual_opening_balance !== null
                    ? round((float) $period->manual_opening_balance, 2)
                    : round($previousClosing, 2);

                $topup = round((float) ($topupTotals[$period->id] ?? 0), 2);
                $expense = round((float) ($expenseTotals[$period->id] ?? 0), 2);
                $closing = round($opening + $topup - $expense, 2);

                $period->opening_balance = $opening;
                $period->total_topup = $topup;
                $period->total_expense = $expense;
                $period->closing_balance = $closing;

                if ($period->isDirty()) {
                    $period->save();
                }

                $previousClosing = $closing;
            }
        });
    }

    /**
     * Find the closing balance of the closest existing period strictly prior to (year, month).
     */
    public function getPreviousClosingBalance(int $year, int $month): float
    {
        $prev = BpdPeriod::query()
            ->where(function ($q) use ($year, $month) {
                $q->where('year', '<', $year)
                    ->orWhere(function ($q2) use ($year, $month) {
                        $q2->where('year', $year)
                            ->where('month', '<', $month);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();

        return $prev ? round((float) $prev->closing_balance, 2) : 0.0;
    }

    /**
     * Build monthly dashboard, filtered expenses, top-ups, and automatic project breakdown.
     *
     * @return array<string, mixed>
     */
    public function buildMonthlyPayload(
        int $year,
        int $month,
        ?string $projectFilter = null,
        ?string $categoryFilter = null,
        ?string $search = null
    ): array {
        $with = ['topups', 'expenses', 'closedByUser'];
        if (Schema::hasColumn('bpd_expenses', 'document_id')) {
            $with[] = 'expenses.document';
        }
        if (Schema::hasColumn('bpd_topups', 'document_id')) {
            $with[] = 'topups.document';
        }
        if (Schema::hasTable('budgets') && Schema::hasColumn('bpd_topups', 'budget_id')) {
            $with[] = 'topups.budget';
        }

        $period = BpdPeriod::with($with)
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        $projectedOpening = $this->getPreviousClosingBalance($year, $month);

        $openingBalance = $period ? (float) $period->opening_balance : $projectedOpening;
        $totalTopup = $period ? (float) $period->total_topup : 0.0;
        $totalExpense = $period ? (float) $period->total_expense : 0.0;
        $totalIncome = round($openingBalance + $totalTopup, 2);
        $closingBalance = $period ? (float) $period->closing_balance : $openingBalance;

        $allExpenses = $period ? $period->expenses : collect();
        $topups = $period ? $period->topups : collect();

        $projectSummary = $allExpenses
            ->groupBy(fn($row) => trim((string) $row->project_name) !== '' ? trim((string) $row->project_name) : __('Tanpa Project'))
            ->map(function (Collection $items, string $project) {
                return [
                    'project_name' => $project,
                    'count' => $items->count(),
                    'total_amount' => round((float) $items->sum('total_amount'), 2),
                ];
            })
            ->sortByDesc('total_amount')
            ->values();

        $categorySummary = $allExpenses
            ->groupBy(fn($row) => trim((string) $row->category) !== '' ? trim((string) $row->category) : __('Lainnya'))
            ->map(function (Collection $items, string $category) {
                return [
                    'category' => $category,
                    'count' => $items->count(),
                    'total_amount' => round((float) $items->sum('total_amount'), 2),
                ];
            })
            ->sortByDesc('total_amount')
            ->values();

        $filteredExpenses = $allExpenses->filter(function (BpdExpense $item) use ($projectFilter, $categoryFilter, $search) {
            if ($projectFilter && $projectFilter !== '' && mb_strtolower($item->project_name) !== mb_strtolower($projectFilter)) {
                return false;
            }
            if ($categoryFilter && $categoryFilter !== '' && mb_strtolower($item->category) !== mb_strtolower($categoryFilter)) {
                return false;
            }
            if ($search && trim($search) !== '') {
                $needle = mb_strtolower(trim($search));
                $haystack = mb_strtolower(implode(' ', [
                    $item->title,
                    $item->description ?? '',
                    $item->person_name,
                    $item->project_name,
                    $item->category,
                ]));
                if (!str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        return [
            'period' => $period,
            'year' => $year,
            'month' => $month,
            'period_label' => BpdPeriod::monthName($month) . ' ' . $year,
            'projected_opening' => $projectedOpening,
            'summary' => [
                'opening_balance' => round($openingBalance, 2),
                'total_topup' => round($totalTopup, 2),
                'total_income' => $totalIncome,
                'total_expense' => round($totalExpense, 2),
                'closing_balance' => round($closingBalance, 2),
                'expense_count' => $allExpenses->count(),
                'topup_count' => $topups->count(),
            ],
            'topups' => $topups,
            'expenses' => $filteredExpenses,
            'all_expenses_count' => $allExpenses->count(),
            'filtered_expense_total' => round((float) $filteredExpenses->sum('total_amount'), 2),
            'project_summary' => $projectSummary,
            'category_summary' => $categorySummary,
            'available_projects' => $projectSummary->pluck('project_name')->values(),
        ];
    }

    /**
     * Build 12-month annual continuity ledger and annual project/category totals.
     *
     * @return array<string, mixed>
     */
    public function buildAnnualPayload(int $year): array
    {
        $carryBeforeYear = (float) (BpdPeriod::query()
            ->where('year', '<', $year)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->value('closing_balance') ?? 0.0);

        $yearPeriods = BpdPeriod::query()
            ->withCount(['topups', 'expenses'])
            ->where('year', $year)
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $months = [];
        $runningBalance = round($carryBeforeYear, 2);
        $hasSeenActivityInYear = false;
        $manualAdjustmentsTotal = 0.0;
        $effectiveOpeningYear = round($carryBeforeYear, 2);

        for ($m = 1; $m <= 12; $m++) {
            /** @var BpdPeriod|null $p */
            $p = $yearPeriods->get($m);
            if ($p) {
                $opening = round((float) $p->opening_balance, 2);
                $topup = round((float) $p->total_topup, 2);
                $expense = round((float) $p->total_expense, 2);
                $closing = round((float) $p->closing_balance, 2);

                if ($p->manual_opening_balance !== null) {
                    if (!$hasSeenActivityInYear && $carryBeforeYear == 0.0) {
                        $effectiveOpeningYear = $opening;
                    } else {
                        $manualAdjustmentsTotal += round($opening - $runningBalance, 2);
                    }
                }

                $hasSeenActivityInYear = true;
                $runningBalance = $closing;
            } else {
                $opening = $runningBalance;
                $topup = 0.0;
                $expense = 0.0;
                $closing = $runningBalance;
            }

            $months[] = [
                'month' => $m,
                'month_name' => BpdPeriod::monthName($m),
                'exists' => $p !== null,
                'status' => $p?->status ?? 'empty',
                'is_manual_opening' => $p && $p->manual_opening_balance !== null,
                'opening_balance' => $opening,
                'total_topup' => $topup,
                'total_income' => round($opening + $topup, 2),
                'total_expense' => $expense,
                'closing_balance' => $closing,
                'topups_count' => $p?->topups_count ?? 0,
                'expenses_count' => $p?->expenses_count ?? 0,
            ];
        }

        $annualExpenses = BpdExpense::query()
            ->whereHas('period', fn($q) => $q->where('year', $year))
            ->get();

        $projectSummary = $annualExpenses
            ->groupBy(fn($row) => trim((string) $row->project_name) !== '' ? trim((string) $row->project_name) : __('Tanpa Project'))
            ->map(function (Collection $items, string $project) {
                return [
                    'project_name' => $project,
                    'count' => $items->count(),
                    'total_amount' => round((float) $items->sum('total_amount'), 2),
                ];
            })
            ->sortByDesc('total_amount')
            ->values();

        $categorySummary = $annualExpenses
            ->groupBy(fn($row) => trim((string) $row->category) !== '' ? trim((string) $row->category) : __('Lainnya'))
            ->map(function (Collection $items, string $category) {
                return [
                    'category' => $category,
                    'count' => $items->count(),
                    'total_amount' => round((float) $items->sum('total_amount'), 2),
                ];
            })
            ->sortByDesc('total_amount')
            ->values();

        $totalTopupYear = round((float) collect($months)->sum('total_topup'), 2);
        $totalExpenseYear = round((float) collect($months)->sum('total_expense'), 2);
        $openingYear = round($effectiveOpeningYear, 2);
        $closingYear = round((float) ($months[11]['closing_balance'] ?? $openingYear), 2);
        $activePeriodsCount = $yearPeriods->count();

        return [
            'year' => $year,
            'carry_before_year' => round($carryBeforeYear, 2),
            'months' => $months,
            'summary' => [
                'opening_balance' => $openingYear,
                'manual_adjustment' => round($manualAdjustmentsTotal, 2),
                'total_topup' => $totalTopupYear,
                'total_expense' => $totalExpenseYear,
                'closing_balance' => $closingYear,
                'avg_monthly_expense' => $activePeriodsCount > 0 ? round($totalExpenseYear / $activePeriodsCount, 2) : 0.0,
                'active_months' => $activePeriodsCount,
                'total_transactions' => $annualExpenses->count(),
            ],
            'project_summary' => $projectSummary,
            'category_summary' => $categorySummary,
        ];
    }

    /**
     * Parse integer/float/Indonesian/English currency inputs safely (e.g. "Rp17,633,028", "5.000.000", "-1.250.000").
     */
    public function parseMoneyValue(mixed $raw, bool $allowNegative = false): float
    {
        if (is_int($raw) || is_float($raw)) {
            $val = round((float) $raw, 2);
            return $allowNegative ? $val : max(0.0, $val);
        }

        $str = trim((string) ($raw ?? ''));
        if ($str === '' || $str === '-') {
            return 0.0;
        }

        $isNegative = str_starts_with($str, '-') || (str_starts_with($str, '(') && str_ends_with($str, ')'));
        $cleaned = preg_replace('/[^0-9.,]/', '', $str) ?? '';
        if ($cleaned === '') {
            return 0.0;
        }

        $numeric = 0.0;
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,4})?$/', $cleaned)) {
            $numeric = (float) str_replace(',', '', $cleaned);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,4})?$/', $cleaned)) {
            $numeric = (float) str_replace(',', '.', str_replace('.', '', $cleaned));
        } elseif (preg_match('/^\d+(\.\d+)?$/', $cleaned)) {
            $numeric = (float) $cleaned;
        } elseif (preg_match('/^\d+(,\d+)$/', $cleaned)) {
            $numeric = (float) str_replace(',', '.', $cleaned);
        } else {
            $digitsOnly = preg_replace('/[^\d]/', '', $cleaned) ?? '0';
            $numeric = (float) $digitsOnly;
        }

        $numeric = round($numeric, 2);
        if ($isNegative && $allowNegative) {
            return -$numeric;
        }

        return $numeric;
    }

    /**
     * Parse spreadsheet / text cell safely respecting \DateTimeInterface objects.
     */
    public function stringifySpreadsheetValue(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return trim((string) ($value ?? ''));
    }

    /**
     * Parse date strings and DateTime objects into Y-m-d safely without DD/MM vs MM/DD confusion.
     */
    public function parseFlexibleDate(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        if (is_int($value) || is_float($value)) {
            if ($value > 20000 && $value < 80000) {
                return Carbon::create(1899, 12, 30)->addDays((int) round((float) $value))->startOfDay();
            }
            return null;
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        try {
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw)) {
                return Carbon::createFromFormat('d/m/Y', $raw)->startOfDay();
            }
            if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $raw)) {
                return Carbon::createFromFormat('d-m-Y', $raw)->startOfDay();
            }
            if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $raw)) {
                return Carbon::parse($raw)->startOfDay();
            }

            return Carbon::parse($raw)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Find the closest strictly later locked period whose opening balance depends
     * on carry-over from ($year, $month) (stops before any manual opening anchor).
     */
    public function findBlockingClosedSuccessor(int $year, int $month): ?BpdPeriod
    {
        $laterPeriods = BpdPeriod::query()
            ->where(function ($q) use ($year, $month) {
                $q->where('year', '>', $year)
                    ->orWhere(function ($q2) use ($year, $month) {
                        $q2->where('year', $year)
                            ->where('month', '>', $month);
                    });
            })
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        foreach ($laterPeriods as $later) {
            if ($later->manual_opening_balance !== null) {
                break;
            }
            if ($later->is_closed) {
                return $later;
            }
        }

        return null;
    }

    /**
     * Import BPD expenses from XLSX/CSV safely (supports both ConfirmMe BPD template row-1 headers
     * and raw monthly Excel sheets with row-N headers; stops before summary/duplicate bottom sections).
     *
     * @return array{imported: int, period_label: string}
     */
    public function importExpensesFromFile(UploadedFile $file, int $year, int $month, int $userId): array
    {
        if ($blocking = $this->findBlockingClosedSuccessor($year, $month)) {
            throw ValidationException::withMessages([
                'file' => __('Tidak dapat mengimpor data ke :period karena periode lanjutan (:locked) sudah berstatus Tutup Buku. Buka kunci periode tersebut terlebih dahulu untuk koreksi mundur.', [
                    'period' => BpdPeriod::monthName($month) . ' ' . $year,
                    'locked' => $blocking->period_label,
                ]),
            ]);
        }

        $period = $this->getOrCreatePeriod($year, $month, $userId);
        if ($period->is_closed) {
            throw ValidationException::withMessages([
                'file' => __('Periode :period berstatus Terkunci. Buka kunci periode terlebih dahulu sebelum mengimpor data.', ['period' => $period->period_label]),
            ]);
        }

        try {
            $reader = (new FastExcel)->withoutHeaders();
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (in_array($ext, ['csv', 'txt'], true)) {
                $firstLine = '';
                if ($fh = @fopen($file->getRealPath(), 'rb')) {
                    $firstLine = (string) (fgets($fh) ?: '');
                    fclose($fh);
                }
                if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                    $reader->configureCsv(';');
                }
            }
            $rawRows = $reader->import($file->getRealPath());
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'file' => __('Gagal membaca file Excel/CSV: :error', ['error' => $e->getMessage()]),
            ]);
        }

        if ($rawRows->isEmpty()) {
            throw ValidationException::withMessages([
                'file' => __('File Excel/CSV kosong atau tidak memiliki data.'),
            ]);
        }

        $rows = $rawRows->values()->all();
        $headerInfo = $this->detectImportHeaderRow($rows);

        if ($headerInfo === null) {
            throw ValidationException::withMessages([
                'file' => __('Header kolom tidak dikenali. Gunakan Template Impor BPD atau pastikan kolom Akomodasi/Judul, Biaya, dan Tanggal tersedia.'),
            ]);
        }

        $headerRowIdx = $headerInfo['row_index'];
        $colMap = $headerInfo['columns'];

        $recordsToInsert = [];
        $errors = [];

        for ($i = $headerRowIdx + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $excelRowNumber = $i + 1;

            $title = $this->extractCell($row, $colMap['title'] ?? null);
            $category = $this->extractCell($row, $colMap['category'] ?? null);
            $description = $this->extractCell($row, $colMap['description'] ?? null);
            $unitCostRaw = $this->extractRawCell($row, $colMap['unit_cost'] ?? null);
            $qtyRaw = $this->extractRawCell($row, $colMap['quantity'] ?? null);
            $personName = $this->extractCell($row, $colMap['person_name'] ?? null);
            $dateRaw = $this->extractRawCell($row, $colMap['expense_date'] ?? null);
            $projectName = $this->extractCell($row, $colMap['project_name'] ?? null);

            $nonEmptyValues = array_filter([
                $title,
                $description,
                $personName,
                $projectName,
                $this->stringifySpreadsheetValue($unitCostRaw),
                $this->stringifySpreadsheetValue($dateRaw),
            ], fn($v) => $v !== '');

            if (empty($nonEmptyValues)) {
                // Blank row after imported records marks end of main table in raw BPD workbooks
                if (!empty($recordsToInsert)) {
                    break;
                }
                continue;
            }

            // Stop at summary "Total" row (in any cell when date is empty) so duplicate bottom breakdowns are never double-imported
            $isSummaryTotalRow = false;
            if ($this->stringifySpreadsheetValue($dateRaw) === '') {
                foreach (is_array($row) ? $row : [] as $cellVal) {
                    $cleanCell = $this->stringifySpreadsheetValue($cellVal);
                    if ($cleanCell !== '' && preg_match('/^(grand\s+)?(sub[\s-]*)?total(\s+(pengeluaran|biaya|anggaran|keseluruhan))?(\s*:)?$/iu', $cleanCell)) {
                        $isSummaryTotalRow = true;
                        break;
                    }
                }
            }
            if ($isSummaryTotalRow) {
                break;
            }

            if ($title === '') {
                $errors[] = __('Baris :row: kolom Akomodasi / Judul wajib diisi.', ['row' => $excelRowNumber]);
                continue;
            }

            $unitCost = $this->parseMoneyValue($unitCostRaw, false);
            if ($unitCost <= 0) {
                $errors[] = __('Baris :row (:title): nominal Biaya harus lebih dari 0.', ['row' => $excelRowNumber, 'title' => $title]);
                continue;
            }

            $quantityStr = $this->stringifySpreadsheetValue($qtyRaw);
            $quantity = $quantityStr === '' ? 1 : (int) round((float) $this->parseMoneyValue($qtyRaw, false));
            if ($quantity < 1) {
                $errors[] = __('Baris :row (:title): Jumlah (Jml) minimal 1.', ['row' => $excelRowNumber, 'title' => $title]);
                continue;
            }

            $parsedDate = $this->parseFlexibleDate($dateRaw);
            if (!$parsedDate) {
                $errors[] = __('Baris :row (:title): format Tanggal tidak valid.', ['row' => $excelRowNumber, 'title' => $title]);
                continue;
            }

            $resolvedCategory = $category !== '' ? $category : $this->inferCategory($title);
            $resolvedPerson = $personName !== '' ? $personName : '-';
            $resolvedProject = $projectName !== '' ? $projectName : __('Umum');

            $recordsToInsert[] = [
                'bpd_period_id' => $period->id,
                'category' => mb_substr($resolvedCategory, 0, 100),
                'title' => mb_substr($title, 0, 255),
                'description' => $description !== '' ? mb_substr($description, 0, 255) : null,
                'unit_cost' => $unitCost,
                'quantity' => $quantity,
                'total_amount' => round($unitCost * $quantity, 2),
                'person_name' => mb_substr($resolvedPerson, 0, 255),
                'expense_date' => $parsedDate->toDateString(),
                'project_name' => mb_substr($resolvedProject, 0, 255),
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages([
                'file' => implode(' ', array_slice($errors, 0, 5)),
            ]);
        }

        if (empty($recordsToInsert)) {
            throw ValidationException::withMessages([
                'file' => __('Tidak ada baris transaksi BPD valid yang ditemukan di dalam file.'),
            ]);
        }

        DB::transaction(function () use ($recordsToInsert) {
            foreach (array_chunk($recordsToInsert, 250) as $chunk) {
                BpdExpense::insert($chunk);
            }
            $this->recalculateChain();
        });

        AuditLog::log('bpd_imported', $period, [], [
            '_target' => $period->period_label,
            'file_name' => $file->getClientOriginalName(),
            'file_size_kb' => round($file->getSize() / 1024, 1),
            'imported_records' => count($recordsToInsert),
        ]);

        return [
            'imported' => count($recordsToInsert),
            'period_label' => $period->period_label,
        ];
    }

    /**
     * Neutralize Excel formula injection characters on exported spreadsheet cells.
     */
    public function sanitizeSpreadsheetCell(?string $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && preg_match('/^[=+\-@\t\r]/', $text)) {
            return "'" . $text;
        }

        return $text;
    }

    /**
     * Detect header row index and map column positions case-insensitively.
     *
     * @param  array<int, array<int|string, mixed>>  $rows
     * @return array{row_index: int, columns: array<string, int|string>}|null
     */
    private function detectImportHeaderRow(array $rows): ?array
    {
        $maxScan = min(20, count($rows));

        $aliases = [
            'category' => ['kategori', 'category', 'jenis biaya'],
            'title' => ['akomodasi', 'judul', 'item', 'nama item', 'judul / akomodasi', 'keperluan'],
            'description' => ['deskripsi', 'description', 'rute', 'detail', 'lokasi'],
            'unit_cost' => ['biaya', 'biaya satuan', 'harga', 'harga satuan', 'unit cost', 'nominal'],
            'quantity' => ['jml', 'qty', 'jumlah unit', 'quantity'],
            'person_name' => ['keterangan', 'personil', 'pic', 'nama personil', 'keterangan / personil'],
            'expense_date' => ['tanggal', 'tgl', 'date', 'expense date'],
            'project_name' => ['ket project', 'project', 'nama project', 'proyek'],
        ];

        for ($r = 0; $r < $maxScan; $r++) {
            $row = $rows[$r];
            if (!is_array($row)) {
                continue;
            }

            $mapped = [];
            foreach ($row as $colKey => $cellVal) {
                $clean = mb_strtolower($this->stringifySpreadsheetValue($cellVal));
                if ($clean === '') {
                    continue;
                }

                foreach ($aliases as $field => $candidates) {
                    if (!isset($mapped[$field]) && in_array($clean, $candidates, true)) {
                        $mapped[$field] = $colKey;
                    }
                }
            }

            if (isset($mapped['title'], $mapped['unit_cost'], $mapped['expense_date'])) {
                return [
                    'row_index' => $r,
                    'columns' => $mapped,
                ];
            }
        }

        return null;
    }

    private function extractRawCell(array $row, int|string|null $key): mixed
    {
        if ($key === null) {
            return null;
        }

        return $row[$key] ?? null;
    }

    private function extractCell(array $row, int|string|null $key): string
    {
        return $this->stringifySpreadsheetValue($this->extractRawCell($row, $key));
    }

    private function inferCategory(string $title): string
    {
        $lower = mb_strtolower($title);
        if (str_contains($lower, 'tiket')) {
            return 'Tiket Transportasi';
        }
        if (str_contains($lower, 'hotel') || str_contains($lower, 'penginapan')) {
            return 'Hotel / Penginapan';
        }
        if (str_contains($lower, 'claim') || str_contains($lower, 'transport')) {
            return 'Claim Transport';
        }
        if (str_contains($lower, 'bpd')) {
            return 'BPD / Uang Harian';
        }
        if (str_contains($lower, 'helper') || str_contains($lower, 'sewa') || str_contains($lower, 'jasa') || str_contains($lower, 'clean')) {
            return 'Operasional Lapangan';
        }

        return 'Lainnya';
    }

    /**
     * Fetch approved BPD-linked documents (dynamic template mode finance_sync_mode = bpd_ledger)
     * that have not yet been recorded into the BPD ledger.
     *
     * @return Collection<int, Document>
     */
    public function getPendingBpdDocuments(): Collection
    {
        if (
            !Schema::hasTable('document_templates')
            || !Schema::hasTable('documents')
            || !Schema::hasColumn('documents', 'template')
            || !Schema::hasColumn('bpd_expenses', 'document_id')
            || !Schema::hasColumn('bpd_topups', 'document_id')
        ) {
            return collect();
        }

        $bpdTemplateCodes = DocumentTemplate::withTrashed()
            ->get(['code', 'fields'])
            ->filter(fn (DocumentTemplate $tpl) => $tpl->getFinanceSyncMode() === 'bpd_ledger')
            ->pluck('code')
            ->filter()
            ->values()
            ->all();

        if (empty($bpdTemplateCodes)) {
            return collect();
        }

        return Document::with(['user', 'documentTemplate'])
            ->whereIn('template', $bpdTemplateCodes)
            ->whereIn('status', ['approved', 'completed', 'paid'])
            ->whereDoesntHave('bpdExpenses')
            ->whereDoesntHave('bpdTopups')
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Dynamically extract itemized BPD expense suggestions from any bpd_ledger document
     * without hardcoding template codes or field names.
     *
     * @return array<string, mixed>
     */
    public function extractDocumentExpenseSuggestions(Document $document): array
    {
        $metadata = is_array($document->metadata) ? $document->metadata : [];
        /** @var \App\Models\DocumentTemplate|null $template */
        $template = $document->relationLoaded('documentTemplate')
            ? $document->documentTemplate
            : (Schema::hasTable('document_templates') && $document->template
                ? DocumentTemplate::withTrashed()->where('code', $document->template)->first()
                : null);

        $dynamicFields = is_array($template?->fields['dynamic_fields'] ?? null)
            ? $template->fields['dynamic_fields']
            : [];

        $defaultDate = null;
        $defaultPerson = null;
        $defaultProject = null;

        foreach ($metadata as $k => $v) {
            if (!is_scalar($v) || trim((string) $v) === '') {
                continue;
            }
            $kLow = mb_strtolower((string) $k);
            $valStr = trim((string) $v);

            if ($defaultDate === null && preg_match('/tgl_berangkat|tanggal_berangkat|expense_date|effective_date|\btgl\b|tanggal/i', $kLow)) {
                $parsed = $this->parseFlexibleDate($valStr);
                if ($parsed) {
                    $defaultDate = $parsed->toDateString();
                }
            }
            if ($defaultPerson === null && preg_match('/nama_pemohon|nama_yang_ditugaskan|person_name|personil/i', $kLow)) {
                $defaultPerson = $valStr;
            }
            if ($defaultProject === null && preg_match('/ket_project|project|proyek|kota_tujuan/i', $kLow)) {
                $defaultProject = $valStr;
            }
        }

        $defaultDate = $defaultDate
            ?? ($document->approved_at?->toDateString() ?? $document->created_at?->toDateString() ?? now()->toDateString());
        $defaultPerson = $defaultPerson ?? ($document->user?->name ?? '-');
        $defaultProject = $defaultProject ?? ($document->department ?: $document->title);

        $items = [];

        foreach ($dynamicFields as $df) {
            $type = $df['type'] ?? '';
            $fName = (string) ($df['name'] ?? '');
            $fLabel = trim((string) ($df['label'] ?? $fName));
            if ($fName === '') {
                continue;
            }

            if ($type === 'table') {
                $rows = $metadata[$fName] ?? [];
                if (!is_array($rows)) {
                    continue;
                }
                foreach ($rows as $rowIdx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $price = 0.0;
                    $titleParts = [];
                    $descParts = [];
                    $rowDate = $defaultDate;

                    foreach ($row as $colKey => $colVal) {
                        $cleanVal = $this->stringifySpreadsheetValue($colVal);
                        if ($cleanVal === '') {
                            continue;
                        }
                        $colLow = mb_strtolower((string) $colKey);
                        if (preg_match('/harga|biaya|estimasi|nominal|jumlah|total|tarif/i', $colLow)) {
                            $candidate = $this->parseMoneyValue($colVal, false);
                            if ($candidate > 0) {
                                $price = $candidate;
                            }
                        } elseif (preg_match('/tgl|tanggal|date/i', $colLow)) {
                            $d = $this->parseFlexibleDate($cleanVal);
                            if ($d) {
                                $rowDate = $d->toDateString();
                            }
                        } elseif (preg_match('/dari|tujuan|rute|lokasi|kota|jam/i', $colLow)) {
                            $descParts[] = $cleanVal;
                        } else {
                            $titleParts[] = $cleanVal;
                        }
                    }

                    if ($price > 0) {
                        $rowTitle = !empty($titleParts)
                            ? ($fLabel . ' — ' . implode(' ', $titleParts))
                            : ($fLabel . ' #' . ($rowIdx + 1));

                        $items[] = [
                            'expense_date' => $rowDate,
                            'category' => $this->inferCategory($fLabel . ' ' . $rowTitle),
                            'title' => mb_substr($rowTitle, 0, 255),
                            'description' => !empty($descParts) ? mb_substr(implode(' -> ', $descParts), 0, 255) : null,
                            'unit_cost' => round($price, 2),
                            'quantity' => 1,
                            'person_name' => $defaultPerson,
                            'project_name' => $defaultProject,
                        ];
                    }
                }
            } elseif ($type === 'number') {
                $nLow = mb_strtolower($fName);
                $lLow = mb_strtolower($fLabel);
                $isTotal = !empty($df['auto_sum'])
                    || !empty($df['is_total'])
                    || preg_match('/^(?:total|grand_total|jumlah_total|total_biaya|total_estimasi|estimasi_total|total_keseluruhan)/i', $nLow)
                    || preg_match('/^(?:\d+[\.\)]\s*)?(?:total\b|grand\s*total|jumlah\s*total|jumlah\s*keseluruhan)/i', $lLow);

                if ($isTotal) {
                    continue;
                }

                $amount = $this->parseMoneyValue($metadata[$fName] ?? 0, false);
                if ($amount > 0) {
                    $cleanTitle = trim((string) preg_replace('/^\d+[a-z]?[\.\)]\s*|\s*\(rp\)\s*$/iu', '', $fLabel));
                    $items[] = [
                        'expense_date' => $defaultDate,
                        'category' => $this->inferCategory($cleanTitle),
                        'title' => mb_substr($cleanTitle !== '' ? $cleanTitle : $fName, 0, 255),
                        'description' => $document->document_number,
                        'unit_cost' => round($amount, 2),
                        'quantity' => 1,
                        'person_name' => $defaultPerson,
                        'project_name' => $defaultProject,
                    ];
                }
            }
        }

        $budgetTotal = (float) ($document->approved_budget > 0 ? $document->approved_budget : ($document->estimated_budget ?? 0));
        if (empty($items) && $budgetTotal > 0) {
            $items[] = [
                'expense_date' => $defaultDate,
                'category' => 'BPD / Uang Harian',
                'title' => mb_substr($document->title, 0, 255),
                'description' => $document->document_number,
                'unit_cost' => round($budgetTotal, 2),
                'quantity' => 1,
                'person_name' => $defaultPerson,
                'project_name' => $defaultProject,
            ];
        }

        return [
            'document_id' => $document->id,
            'document_number' => $document->document_number,
            'title' => $document->title,
            'approved_budget' => round($budgetTotal, 2),
            'default_date' => $defaultDate,
            'default_year' => (int) substr($defaultDate, 0, 4),
            'default_month' => (int) substr($defaultDate, 5, 2),
            'default_person' => $defaultPerson,
            'default_project' => $defaultProject,
            'items' => $items,
        ];
    }

    /**
     * Persist one or more BPD expense rows linked to an approved document safely.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{recorded: int, total_amount: float, period_label: string}
     */
    public function recordDocumentExpenses(Document $document, int $year, int $month, array $items, int $userId): array
    {
        if ($blocking = $this->findBlockingClosedSuccessor($year, $month)) {
            throw ValidationException::withMessages([
                'items' => __('Tidak dapat mencatat transaksi ke :period karena periode lanjutan (:locked) sudah berstatus Tutup Buku.', [
                    'period' => BpdPeriod::monthName($month) . ' ' . $year,
                    'locked' => $blocking->period_label,
                ]),
            ]);
        }

        $period = $this->getOrCreatePeriod($year, $month, $userId);
        if ($period->is_closed) {
            throw ValidationException::withMessages([
                'items' => __('Periode :period berstatus Terkunci. Buka kunci terlebih dahulu sebelum mencatat transaksi.', ['period' => $period->period_label]),
            ]);
        }

        $totalRecorded = 0.0;
        $count = 0;

        DB::transaction(function () use ($document, $period, $items, $userId, &$totalRecorded, &$count) {
            foreach ($items as $idx => $item) {
                $unitCost = round((float) ($item['unit_cost'] ?? 0), 2);
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $lineTotal = round($unitCost * $quantity, 2);
                if ($unitCost <= 0) {
                    continue;
                }

                BpdExpense::create([
                    'bpd_period_id' => $period->id,
                    'document_id' => $document->id,
                    'source_key' => $document->document_number . ':' . ($idx + 1),
                    'category' => mb_substr(trim((string) ($item['category'] ?? 'BPD / Uang Harian')), 0, 100),
                    'title' => mb_substr(trim((string) ($item['title'] ?? $document->title)), 0, 255),
                    'description' => isset($item['description']) && trim((string) $item['description']) !== ''
                        ? mb_substr(trim((string) $item['description']), 0, 255)
                        : $document->document_number,
                    'unit_cost' => $unitCost,
                    'quantity' => $quantity,
                    'total_amount' => $lineTotal,
                    'person_name' => mb_substr(trim((string) ($item['person_name'] ?? $document->user?->name ?? '-')), 0, 255),
                    'expense_date' => $item['expense_date'],
                    'project_name' => mb_substr(trim((string) ($item['project_name'] ?? $document->department ?? 'Umum')), 0, 255),
                    'created_by' => $userId,
                ]);

                $totalRecorded += $lineTotal;
                $count++;
            }

            if ($count === 0) {
                throw ValidationException::withMessages([
                    'items' => __('Minimal satu baris pengeluaran bernominal > 0 wajib dipilih untuk dicatat.'),
                ]);
            }

            $this->recalculateChain();
        });

        AuditLog::log('created', $period, [], [
            '_target' => "Catat Dokumen {$document->document_number} ke BPD ({$period->period_label})",
            'document_id' => $document->id,
            'recorded_items' => $count,
            'total_amount' => round($totalRecorded, 2),
        ]);

        return [
            'recorded' => $count,
            'total_amount' => round($totalRecorded, 2),
            'period_label' => $period->period_label,
        ];
    }

    /**
     * Synchronize a BPD top-up with an optional Finance Budget idempotently on create, edit, or delete.
     */
    public function syncTopupToBudget(?int $oldBudgetId, float $oldSyncedAmount, ?int $newBudgetId, float $newAmount): float
    {
        if (!Schema::hasTable('budgets') || !Schema::hasColumn('bpd_topups', 'budget_id')) {
            return 0.0;
        }

        return DB::transaction(function () use ($oldBudgetId, $oldSyncedAmount, $newBudgetId, $newAmount) {
            $oldSynced = round(max(0.0, $oldSyncedAmount), 2);
            $targetNew = round(max(0.0, $newAmount), 2);

            if ($oldBudgetId && $oldBudgetId === $newBudgetId) {
                $budget = Budget::whereKey($oldBudgetId)->lockForUpdate()->first();
                if (!$budget) {
                    return 0.0;
                }

                $delta = round($targetNew - $oldSynced, 2);
                if ($delta > 0) {
                    $budget->increment('used_amount', $delta);
                } elseif ($delta < 0) {
                    $release = min(abs($delta), max(0.0, (float) $budget->used_amount));
                    if ($release > 0) {
                        $budget->decrement('used_amount', $release);
                    }
                }

                return $targetNew;
            }

            if ($oldBudgetId && $oldSynced > 0) {
                $oldBudget = Budget::whereKey($oldBudgetId)->lockForUpdate()->first();
                if ($oldBudget) {
                    $release = min($oldSynced, max(0.0, (float) $oldBudget->used_amount));
                    if ($release > 0) {
                        $oldBudget->decrement('used_amount', $release);
                    }
                }
            }

            if ($newBudgetId && $targetNew > 0) {
                $newBudget = Budget::whereKey($newBudgetId)->lockForUpdate()->first();
                if ($newBudget) {
                    $newBudget->increment('used_amount', $targetNew);
                    return $targetNew;
                }
            }

            return 0.0;
        });
    }

    /**
     * Build a read-only BPD cashflow overview for Finance Dashboard & Financial Reports.
     *
     * @return array<string, mixed>|null
     */
    public function buildFinanceOverviewPayload(int $year): ?array
    {
        if (!Schema::hasTable('bpd_periods')) {
            return null;
        }

        $annual = $this->buildAnnualPayload($year);
        $latestPeriod = BpdPeriod::query()
            ->where('year', $year)
            ->orderByDesc('month')
            ->first();

        $pendingDocsCount = $this->getPendingBpdDocuments()->count();

        $syncedTopupsTotal = 0.0;
        $unlinkedTopups = collect();
        $unlinkedTopupsCount = 0;
        $unlinkedTopupsTotal = 0.0;
        $linkedTopups = collect();

        if (Schema::hasTable('bpd_topups') && Schema::hasColumn('bpd_topups', 'synced_budget_amount')) {
            $yearTopups = BpdTopup::with(['period', 'budget'])
                ->whereHas('period', fn ($q) => $q->where('year', $year))
                ->orderByDesc('topup_date')
                ->orderByDesc('id')
                ->get();

            $linked = $yearTopups->filter(fn (BpdTopup $t) => !empty($t->budget_id));
            $unlinked = $yearTopups->filter(fn (BpdTopup $t) => empty($t->budget_id));

            $syncedTopupsTotal = (float) $linked->sum('synced_budget_amount');
            $unlinkedTopupsCount = $unlinked->count();
            $unlinkedTopupsTotal = (float) $unlinked->sum('amount');
            $unlinkedTopups = $unlinked->take(5)->values();
            $linkedTopups = $linked->take(5)->values();
        }

        return [
            'year' => $year,
            'opening_balance' => $annual['summary']['opening_balance'],
            'total_topup' => $annual['summary']['total_topup'],
            'total_expense' => $annual['summary']['total_expense'],
            'closing_balance' => $annual['summary']['closing_balance'],
            'active_months' => $annual['summary']['active_months'],
            'total_transactions' => $annual['summary']['total_transactions'],
            'latest_period_label' => $latestPeriod?->period_label,
            'latest_period_status' => $latestPeriod?->status,
            'pending_docs_count' => $pendingDocsCount,
            'synced_topups_total' => round($syncedTopupsTotal, 2),
            'unlinked_topups_count' => $unlinkedTopupsCount,
            'unlinked_topups_total' => round($unlinkedTopupsTotal, 2),
            'unlinked_topups' => $unlinkedTopups,
            'linked_topups' => $linkedTopups,
        ];
    }
}
