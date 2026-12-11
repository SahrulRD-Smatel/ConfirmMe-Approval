<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BpdExpense;
use App\Models\BpdPeriod;
use App\Models\BpdTopup;
use App\Services\BpdReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Rap2hpoutre\FastExcel\FastExcel;
use Rap2hpoutre\FastExcel\SheetCollection;

class BpdReportController extends Controller
{
    public function __construct(protected BpdReportService $bpdService)
    {
    }

    /**
     * Display Monthly & Annual BPD Reports.
     */
    public function index(Request $request)
    {
        $mode = $request->get('mode', 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        $year = $this->clampYear((int) $request->get('year', now()->year));
        $month = $this->clampMonth((int) $request->get('month', now()->month));

        $monthly = $this->bpdService->buildMonthlyPayload(
            $year,
            $month,
            $request->get('project'),
            $request->get('category'),
            $request->get('search')
        );

        $annual = $this->bpdService->buildAnnualPayload($year);

        $availableYears = BpdPeriod::query()
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->push(now()->year)
            ->push($year)
            ->unique()
            ->sortDesc()
            ->values();

        $categories = BpdExpense::CATEGORIES;

        return view('reports.bpd.index', compact(
            'mode',
            'year',
            'month',
            'monthly',
            'annual',
            'availableYears',
            'categories'
        ));
    }

    /**
     * Create or update period opening balance anchor and notes.
     */
    public function storeOrUpdatePeriod(Request $request)
    {
        $this->authorizeAction('manage-bpd-report');

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'use_manual_opening' => 'nullable|boolean',
            'manual_opening_balance' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($year, $month)) {
            return back()->with('error', __('Tidak dapat mengubah saldo awal :period karena periode berikutnya (:locked) sudah berstatus Tutup Buku. Buka kunci :locked terlebih dahulu.', [
                'period' => BpdPeriod::monthName($month) . ' ' . $year,
                'locked' => $blocking->period_label,
            ]));
        }
        $period = $this->bpdService->getOrCreatePeriod($year, $month, auth()->id());

        if ($period->is_closed) {
            return back()->with('error', __('Periode :period berstatus Terkunci. Buka kunci terlebih dahulu untuk mengubah pengaturan.', ['period' => $period->period_label]));
        }

        $before = [
            'manual_opening_balance' => $period->manual_opening_balance,
            'notes' => $period->notes,
        ];

        $manualOpening = null;
        if ($request->boolean('use_manual_opening')) {
            $manualOpening = $this->bpdService->parseMoneyValue($validated['manual_opening_balance'] ?? '0', true);
        }

        DB::transaction(function () use ($period, $manualOpening, $validated) {
            $period->update([
                'manual_opening_balance' => $manualOpening,
                'notes' => $validated['notes'] ?? null,
                'updated_by' => auth()->id(),
            ]);

            $this->bpdService->recalculateChain();
        });

        $period->refresh();
        AuditLog::logChanges('updated', $period, $before, [
            'manual_opening_balance' => $period->manual_opening_balance,
            'notes' => $period->notes,
        ], ['_target' => $period->period_label]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month])
            ->with('success', __('Pengaturan periode :period berhasil diperbarui dan saldo berantai disinkronkan.', ['period' => $period->period_label]));
    }

    /**
     * Lock or unlock a monthly BPD period.
     */
    public function toggleLock(BpdPeriod $period)
    {
        $this->authorizeAction('manage-bpd-report');

        $wasClosed = $period->is_closed;
        $newStatus = $wasClosed ? 'open' : 'closed';

        $period->update([
            'status' => $newStatus,
            'closed_by' => $wasClosed ? null : auth()->id(),
            'closed_at' => $wasClosed ? null : now(),
            'updated_by' => auth()->id(),
        ]);

        AuditLog::log(
            $newStatus === 'closed' ? 'deactivated' : 'activated',
            $period,
            ['status' => $wasClosed ? 'closed' : 'open'],
            ['_target' => $period->period_label, 'status' => $newStatus]
        );

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $period->year, 'month' => $period->month])
            ->with('success', $newStatus === 'closed'
                ? __('Periode :period berhasil dikunci (Tutup Buku).', ['period' => $period->period_label])
                : __('Kunci periode :period berhasil dibuka kembali.', ['period' => $period->period_label]));
    }

    /**
     * Store a new BPD top-up (Penambahan Anggaran) with optional private bank slip attachment.
     */
    public function storeTopup(Request $request)
    {
        $this->authorizeAction('manage-bpd-report');
        $this->normalizeMoneyFields($request, ['amount']);

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'topup_date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($year, $month)) {
            return back()->with('error', __('Tidak dapat menambah data pada :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => BpdPeriod::monthName($month) . ' ' . $year,
                'locked' => $blocking->period_label,
            ]));
        }
        $period = $this->bpdService->getOrCreatePeriod($year, $month, auth()->id());

        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci dan tidak dapat ditambah data baru.', ['period' => $period->period_label]));
        }

        $storedPath = null;
        $originalName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $storedPath = $file->store("bpd/topups/{$year}-" . str_pad((string) $month, 2, '0', STR_PAD_LEFT), 'local');
            $originalName = $file->getClientOriginalName();
        }

        $topup = null;
        try {
            $topup = DB::transaction(function () use ($period, $validated, $storedPath, $originalName) {
                $created = BpdTopup::create([
                    'bpd_period_id' => $period->id,
                    'topup_date' => $validated['topup_date'],
                    'amount' => round((float) $validated['amount'], 2),
                    'description' => trim($validated['description']),
                    'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
                    'attachment_path' => $storedPath,
                    'attachment_original_name' => $originalName,
                    'created_by' => auth()->id(),
                ]);

                $this->bpdService->recalculateChain();

                return $created;
            });
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        AuditLog::log('created', $topup, [], [
            '_target' => "{$topup->description} ({$period->period_label})",
            'topup_date' => $topup->topup_date?->format('Y-m-d'),
            'amount' => (float) $topup->amount,
        ]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month])
            ->with('success', __('Penambahan anggaran BPD berhasil disimpan.'));
    }

    /**
     * Update an existing BPD top-up entry.
     */
    public function updateTopup(Request $request, BpdTopup $topup)
    {
        $this->authorizeAction('manage-bpd-report');
        $this->normalizeMoneyFields($request, ['amount']);

        $period = $topup->period;
        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci. Buka kunci terlebih dahulu untuk mengubah data.', ['period' => $period->period_label]));
        }

        $validated = $request->validate([
            'target_year' => 'nullable|integer|min:2020|max:2100',
            'target_month' => 'nullable|integer|min:1|max:12',
            'topup_date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'remove_attachment' => 'nullable|boolean',
        ]);

        $targetYear = (int) ($validated['target_year'] ?? $period->year);
        $targetMonth = (int) ($validated['target_month'] ?? $period->month);
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($period->year, $period->month)) {
            return back()->with('error', __('Tidak dapat mengubah data :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => $period->period_label,
                'locked' => $blocking->period_label,
            ]));
        }
        $targetPeriod = $period;
        if ($targetYear !== $period->year || $targetMonth !== $period->month) {
            if ($blockingTarget = $this->bpdService->findBlockingClosedSuccessor($targetYear, $targetMonth)) {
                return back()->with('error', __('Tidak dapat memindahkan data ke :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                    'period' => BpdPeriod::monthName($targetMonth) . ' ' . $targetYear,
                    'locked' => $blockingTarget->period_label,
                ]));
            }
            $targetPeriod = $this->bpdService->getOrCreatePeriod($targetYear, $targetMonth, auth()->id());
            if ($targetPeriod->is_closed) {
                return back()->with('error', __('Periode tujuan :period sedang terkunci.', ['period' => $targetPeriod->period_label]));
            }
        }

        $before = [
            'topup_date' => $topup->topup_date?->format('Y-m-d'),
            'amount' => (float) $topup->amount,
            'description' => $topup->description,
        ];

        $oldPath = $topup->attachment_path;
        $newPath = $oldPath;
        $newOriginalName = $topup->attachment_original_name;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $newPath = $file->store("bpd/topups/{$targetPeriod->year}-" . str_pad((string) $targetPeriod->month, 2, '0', STR_PAD_LEFT), 'local');
            $newOriginalName = $file->getClientOriginalName();
        } elseif ($request->boolean('remove_attachment')) {
            $newPath = null;
            $newOriginalName = null;
        }

        try {
            DB::transaction(function () use ($topup, $targetPeriod, $validated, $newPath, $newOriginalName) {
                $topup->update([
                    'bpd_period_id' => $targetPeriod->id,
                    'topup_date' => $validated['topup_date'],
                    'amount' => round((float) $validated['amount'], 2),
                    'description' => trim($validated['description']),
                    'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
                    'attachment_path' => $newPath,
                    'attachment_original_name' => $newOriginalName,
                ]);

                $this->bpdService->recalculateChain();
            });
        } catch (\Throwable $e) {
            if ($newPath && $newPath !== $oldPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $e;
        }

        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        $topup->refresh();
        AuditLog::logChanges('updated', $topup, $before, [
            'topup_date' => $topup->topup_date?->format('Y-m-d'),
            'amount' => (float) $topup->amount,
            'description' => $topup->description,
        ], ['_target' => "{$topup->description} ({$targetPeriod->period_label})"]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $targetPeriod->year, 'month' => $targetPeriod->month])
            ->with('success', __('Data penambahan anggaran berhasil diperbarui.'));
    }

    /**
     * Delete a BPD top-up entry and clean up its private attachment.
     */
    public function destroyTopup(BpdTopup $topup)
    {
        $this->authorizeAction('manage-bpd-report');

        $period = $topup->period;
        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci dan tidak dapat dihapus.', ['period' => $period->period_label]));
        }
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($period->year, $period->month)) {
            return back()->with('error', __('Tidak dapat menghapus data :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => $period->period_label,
                'locked' => $blocking->period_label,
            ]));
        }

        $oldPath = $topup->attachment_path;
        $snapshot = [
            '_target' => "{$topup->description} ({$period->period_label})",
            'topup_date' => $topup->topup_date?->format('Y-m-d'),
            'amount' => (float) $topup->amount,
        ];

        DB::transaction(function () use ($topup) {
            $topup->delete();
            $this->bpdService->recalculateChain();
        });

        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        AuditLog::log('deleted', $topup, $snapshot, ['_target' => $snapshot['_target']]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $period->year, 'month' => $period->month])
            ->with('success', __('Data penambahan anggaran berhasil dihapus.'));
    }

    /**
     * Store a new BPD expense entry.
     */
    public function storeExpense(Request $request)
    {
        $this->authorizeAction('manage-bpd-report');
        $this->normalizeMoneyFields($request, ['unit_cost']);

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'category' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'unit_cost' => 'required|numeric|min:1',
            'quantity' => 'required|integer|min:1|max:9999',
            'person_name' => 'required|string|max:255',
            'expense_date' => 'required|date',
            'project_name' => 'required|string|max:255',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($year, $month)) {
            return back()->with('error', __('Tidak dapat menambah data pada :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => BpdPeriod::monthName($month) . ' ' . $year,
                'locked' => $blocking->period_label,
            ]));
        }
        $period = $this->bpdService->getOrCreatePeriod($year, $month, auth()->id());

        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci dan tidak dapat ditambah data baru.', ['period' => $period->period_label]));
        }

        $unitCost = round((float) $validated['unit_cost'], 2);
        $quantity = (int) $validated['quantity'];
        $totalAmount = round($unitCost * $quantity, 2);

        $storedPath = null;
        $originalName = null;
        if ($request->hasFile('receipt')) {
            $file = $request->file('receipt');
            $storedPath = $file->store("bpd/expenses/{$year}-" . str_pad((string) $month, 2, '0', STR_PAD_LEFT), 'local');
            $originalName = $file->getClientOriginalName();
        }

        $expense = null;
        try {
            $expense = DB::transaction(function () use ($period, $validated, $unitCost, $quantity, $totalAmount, $storedPath, $originalName) {
                $created = BpdExpense::create([
                    'bpd_period_id' => $period->id,
                    'category' => trim($validated['category']),
                    'title' => trim($validated['title']),
                    'description' => isset($validated['description']) ? trim($validated['description']) : null,
                    'unit_cost' => $unitCost,
                    'quantity' => $quantity,
                    'total_amount' => $totalAmount,
                    'person_name' => trim($validated['person_name']),
                    'expense_date' => $validated['expense_date'],
                    'project_name' => trim($validated['project_name']),
                    'receipt_path' => $storedPath,
                    'receipt_original_name' => $originalName,
                    'created_by' => auth()->id(),
                ]);

                $this->bpdService->recalculateChain();

                return $created;
            });
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        AuditLog::log('created', $expense, [], [
            '_target' => "{$expense->title} — {$expense->project_name}",
            'expense_date' => $expense->expense_date?->format('Y-m-d'),
            'project_name' => $expense->project_name,
            'total_amount' => (float) $expense->total_amount,
        ]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month])
            ->with('success', __('Pengeluaran BPD berhasil ditambahkan.'));
    }

    /**
     * Update an existing BPD expense entry.
     */
    public function updateExpense(Request $request, BpdExpense $expense)
    {
        $this->authorizeAction('manage-bpd-report');
        $this->normalizeMoneyFields($request, ['unit_cost']);

        $period = $expense->period;
        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci. Buka kunci terlebih dahulu untuk mengubah data.', ['period' => $period->period_label]));
        }

        $validated = $request->validate([
            'target_year' => 'nullable|integer|min:2020|max:2100',
            'target_month' => 'nullable|integer|min:1|max:12',
            'category' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'unit_cost' => 'required|numeric|min:1',
            'quantity' => 'required|integer|min:1|max:9999',
            'person_name' => 'required|string|max:255',
            'expense_date' => 'required|date',
            'project_name' => 'required|string|max:255',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'remove_receipt' => 'nullable|boolean',
        ]);

        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($period->year, $period->month)) {
            return back()->with('error', __('Tidak dapat mengubah data :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => $period->period_label,
                'locked' => $blocking->period_label,
            ]));
        }

        $targetYear = (int) ($validated['target_year'] ?? $period->year);
        $targetMonth = (int) ($validated['target_month'] ?? $period->month);
        $targetPeriod = $period;
        if ($targetYear !== $period->year || $targetMonth !== $period->month) {
            if ($blockingTarget = $this->bpdService->findBlockingClosedSuccessor($targetYear, $targetMonth)) {
                return back()->with('error', __('Tidak dapat memindahkan transaksi ke :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                    'period' => BpdPeriod::monthName($targetMonth) . ' ' . $targetYear,
                    'locked' => $blockingTarget->period_label,
                ]));
            }
            $targetPeriod = $this->bpdService->getOrCreatePeriod($targetYear, $targetMonth, auth()->id());
            if ($targetPeriod->is_closed) {
                return back()->with('error', __('Periode tujuan :period sedang terkunci.', ['period' => $targetPeriod->period_label]));
            }
        }

        $unitCost = round((float) $validated['unit_cost'], 2);
        $quantity = (int) $validated['quantity'];
        $totalAmount = round($unitCost * $quantity, 2);

        $before = [
            'title' => $expense->title,
            'unit_cost' => (float) $expense->unit_cost,
            'quantity' => (int) $expense->quantity,
            'total_amount' => (float) $expense->total_amount,
            'project_name' => $expense->project_name,
        ];

        $oldPath = $expense->receipt_path;
        $newPath = $oldPath;
        $newOriginalName = $expense->receipt_original_name;

        if ($request->hasFile('receipt')) {
            $file = $request->file('receipt');
            $newPath = $file->store("bpd/expenses/{$targetPeriod->year}-" . str_pad((string) $targetPeriod->month, 2, '0', STR_PAD_LEFT), 'local');
            $newOriginalName = $file->getClientOriginalName();
        } elseif ($request->boolean('remove_receipt')) {
            $newPath = null;
            $newOriginalName = null;
        }

        try {
            DB::transaction(function () use ($expense, $targetPeriod, $validated, $unitCost, $quantity, $totalAmount, $newPath, $newOriginalName) {
                $expense->update([
                    'bpd_period_id' => $targetPeriod->id,
                    'category' => trim($validated['category']),
                    'title' => trim($validated['title']),
                    'description' => isset($validated['description']) ? trim($validated['description']) : null,
                    'unit_cost' => $unitCost,
                    'quantity' => $quantity,
                    'total_amount' => $totalAmount,
                    'person_name' => trim($validated['person_name']),
                    'expense_date' => $validated['expense_date'],
                    'project_name' => trim($validated['project_name']),
                    'receipt_path' => $newPath,
                    'receipt_original_name' => $newOriginalName,
                ]);

                $this->bpdService->recalculateChain();
            });
        } catch (\Throwable $e) {
            if ($newPath && $newPath !== $oldPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $e;
        }

        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        $expense->refresh();
        AuditLog::logChanges('updated', $expense, $before, [
            'title' => $expense->title,
            'unit_cost' => (float) $expense->unit_cost,
            'quantity' => (int) $expense->quantity,
            'total_amount' => (float) $expense->total_amount,
            'project_name' => $expense->project_name,
        ], ['_target' => "{$expense->title} — {$expense->project_name} ({$targetPeriod->period_label})"]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $targetPeriod->year, 'month' => $targetPeriod->month])
            ->with('success', __('Pengeluaran BPD berhasil diperbarui.'));
    }

    /**
     * Delete a BPD expense entry and clean up any private receipt attachment.
     */
    public function destroyExpense(BpdExpense $expense)
    {
        $this->authorizeAction('manage-bpd-report');

        $period = $expense->period;
        if ($period->is_closed) {
            return back()->with('error', __('Periode :period sedang terkunci dan tidak dapat dihapus.', ['period' => $period->period_label]));
        }
        if ($blocking = $this->bpdService->findBlockingClosedSuccessor($period->year, $period->month)) {
            return back()->with('error', __('Tidak dapat menghapus transaksi :period karena periode lanjutan (:locked) sudah Tutup Buku.', [
                'period' => $period->period_label,
                'locked' => $blocking->period_label,
            ]));
        }

        $oldPath = $expense->receipt_path;
        $snapshot = [
            '_target' => "{$expense->title} — {$expense->project_name}",
            'expense_date' => $expense->expense_date?->format('Y-m-d'),
            'total_amount' => (float) $expense->total_amount,
        ];

        DB::transaction(function () use ($expense) {
            $expense->delete();
            $this->bpdService->recalculateChain();
        });

        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        AuditLog::log('deleted', $expense, $snapshot, ['_target' => $snapshot['_target']]);

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $period->year, 'month' => $period->month])
            ->with('success', __('Pengeluaran BPD berhasil dihapus.'));
    }

    /**
     * Import BPD expenses from XLSX/CSV into the selected period.
     */
    public function import(Request $request)
    {
        $this->authorizeAction('manage-bpd-report');

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'month' => 'required|integer|min:1|max:12',
            'file' => 'required|file|mimes:xlsx,csv,txt|max:5120',
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];

        $result = $this->bpdService->importExpensesFromFile(
            $request->file('file'),
            $year,
            $month,
            (int) auth()->id()
        );

        return redirect()
            ->route('reports.bpd.index', ['mode' => 'monthly', 'year' => $year, 'month' => $month])
            ->with('success', __(':count transaksi pengeluaran BPD berhasil diimpor ke :period.', [
                'count' => $result['imported'],
                'period' => $result['period_label'],
            ]));
    }

    /**
     * Download clean XLSX import template matching ConfirmMe BPD columns.
     */
    public function downloadImportTemplate()
    {
        $this->authorizeAction('view-bpd-report');

        $sample = collect([
            [
                'Kategori' => 'BPD / Uang Harian',
                'Akomodasi' => 'BPD 3D2N',
                'Deskripsi' => 'Jakarta - Bandung',
                'Biaya' => 1500000,
                'Jml' => 1,
                'Keterangan' => 'Nama Personil',
                'Tanggal' => now()->format('Y-m-d'),
                'Ket Project' => 'Nama Project',
            ],
        ]);

        return (new FastExcel($sample))->download('template-import-bpd.xlsx');
    }

    /**
     * Stream private top-up bank transfer attachment cleanly to authorized users only.
     */
    public function viewTopupAttachment(BpdTopup $topup)
    {
        $this->authorizeAction('view-bpd-report');

        if (!$topup->attachment_path || !Storage::disk('local')->exists($topup->attachment_path)) {
            abort(404, 'Lampiran bukti transfer tidak ditemukan.');
        }

        $safeName = $this->sanitizeDownloadFilename($topup->attachment_original_name ?: basename($topup->attachment_path));

        return response()->file(
            Storage::disk('local')->path($topup->attachment_path),
            [
                'Content-Disposition' => 'inline; filename="' . $safeName . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * Stream private expense receipt attachment cleanly to authorized users only.
     */
    public function viewExpenseReceipt(BpdExpense $expense)
    {
        $this->authorizeAction('view-bpd-report');

        if (!$expense->receipt_path || !Storage::disk('local')->exists($expense->receipt_path)) {
            abort(404, 'Lampiran struk pengeluaran tidak ditemukan.');
        }

        $safeName = $this->sanitizeDownloadFilename($expense->receipt_original_name ?: basename($expense->receipt_path));

        return response()->file(
            Storage::disk('local')->path($expense->receipt_path),
            [
                'Content-Disposition' => 'inline; filename="' . $safeName . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * Export Monthly or Annual BPD report as PDF.
     */
    public function exportPdf(Request $request)
    {
        $this->authorizeAction('export-bpd-report');

        $mode = $request->get('mode', 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        $year = $this->clampYear((int) $request->get('year', now()->year));
        $month = $this->clampMonth((int) $request->get('month', now()->month));

        $previousLocale = app()->getLocale();
        app()->setLocale('id');

        try {
            if ($mode === 'yearly') {
                $annual = $this->bpdService->buildAnnualPayload($year);
                $pdf = Pdf::loadView('reports.bpd.export-pdf', [
                    'mode' => 'yearly',
                    'year' => $year,
                    'annual' => $annual,
                    'generatedBy' => auth()->user()->name,
                ])->setPaper('a4', 'portrait');

                AuditLog::log('exported', null, [], [
                    '_target' => "Laporan BPD Tahunan {$year} (PDF)",
                ]);

                return $pdf->download("laporan-bpd-tahunan-{$year}.pdf");
            }

            $projectFilter = $request->get('project');
            $categoryFilter = $request->get('category');
            $search = $request->get('search');

            $monthly = $this->bpdService->buildMonthlyPayload($year, $month, $projectFilter, $categoryFilter, $search);
            $pdf = Pdf::loadView('reports.bpd.export-pdf', [
                'mode' => 'monthly',
                'year' => $year,
                'month' => $month,
                'monthly' => $monthly,
                'projectFilter' => $projectFilter,
                'categoryFilter' => $categoryFilter,
                'generatedBy' => auth()->user()->name,
            ])->setPaper('a4', 'landscape');

            AuditLog::log('exported', $monthly['period'], [], [
                '_target' => "Laporan BPD {$monthly['period_label']} (PDF)",
            ]);

            return $pdf->download("laporan-bpd-{$year}-" . str_pad((string) $month, 2, '0', STR_PAD_LEFT) . '.pdf');
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    /**
     * Export Monthly or Annual BPD report as XLSX with formula-injection neutralization.
     */
    public function exportXlsx(Request $request)
    {
        $this->authorizeAction('export-bpd-report');

        $mode = $request->get('mode', 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        $year = $this->clampYear((int) $request->get('year', now()->year));
        $month = $this->clampMonth((int) $request->get('month', now()->month));

        if ($mode === 'yearly') {
            $annual = $this->bpdService->buildAnnualPayload($year);

            $monthsSheet = collect($annual['months'])->map(function (array $row) {
                return [
                    'Bulan' => $row['month_name'],
                    'Status' => $row['exists'] ? ($row['status'] === 'closed' ? 'Terkunci' : 'Terbuka') : 'Belum Ada Data',
                    'Saldo Awal (Rp)' => (float) $row['opening_balance'],
                    'Penambahan Anggaran (Rp)' => (float) $row['total_topup'],
                    'Total Pemasukan (Rp)' => (float) $row['total_income'],
                    'Total Pengeluaran (Rp)' => (float) $row['total_expense'],
                    'Sisa Anggaran (Rp)' => (float) $row['closing_balance'],
                    'Jml Transaksi' => (int) $row['expenses_count'],
                ];
            });

            $projectsSheet = collect($annual['project_summary'])->map(function (array $row, int $idx) {
                return [
                    'No' => $idx + 1,
                    'Ket Project' => $this->bpdService->sanitizeSpreadsheetCell($row['project_name']),
                    'Jumlah Item' => (int) $row['count'],
                    'Total Realisasi (Rp)' => (float) $row['total_amount'],
                ];
            });

            $categoriesSheet = collect($annual['category_summary'])->map(function (array $row, int $idx) {
                return [
                    'No' => $idx + 1,
                    'Kategori' => $this->bpdService->sanitizeSpreadsheetCell($row['category']),
                    'Jumlah Item' => (int) $row['count'],
                    'Total Realisasi (Rp)' => (float) $row['total_amount'],
                ];
            });

            $sheets = new SheetCollection([
                "Rekap Tahunan {$year}" => $monthsSheet,
                'Rekap Per Project' => $projectsSheet->isNotEmpty() ? $projectsSheet : collect([['Ket Project' => '-', 'Jumlah Item' => 0, 'Total Realisasi (Rp)' => 0]]),
                'Rekap Per Kategori' => $categoriesSheet->isNotEmpty() ? $categoriesSheet : collect([['Kategori' => '-', 'Jumlah Item' => 0, 'Total Realisasi (Rp)' => 0]]),
            ]);

            AuditLog::log('exported', null, [], [
                '_target' => "Laporan BPD Tahunan {$year} (XLSX)",
            ]);

            return (new FastExcel($sheets))->download("laporan-bpd-tahunan-{$year}.xlsx");
        }

        $monthly = $this->bpdService->buildMonthlyPayload(
            $year,
            $month,
            $request->get('project'),
            $request->get('category'),
            $request->get('search')
        );

        $expensesSheet = $monthly['expenses']->map(function (BpdExpense $item, int $idx) {
            return [
                'No' => $idx + 1,
                'Tanggal' => $item->expense_date?->format('d/m/Y') ?? '-',
                'Kategori' => $this->bpdService->sanitizeSpreadsheetCell($item->category),
                'Akomodasi' => $this->bpdService->sanitizeSpreadsheetCell($item->title),
                'Deskripsi' => $this->bpdService->sanitizeSpreadsheetCell($item->description ?? '-'),
                'Biaya (Rp)' => (float) $item->unit_cost,
                'Jml' => (int) $item->quantity,
                'Jumlah (Rp)' => (float) $item->total_amount,
                'Keterangan' => $this->bpdService->sanitizeSpreadsheetCell($item->person_name),
                'Ket Project' => $this->bpdService->sanitizeSpreadsheetCell($item->project_name),
            ];
        });

        $topupsSheet = $monthly['topups']->map(function (BpdTopup $row, int $idx) {
            return [
                'No' => $idx + 1,
                'Tanggal' => $row->topup_date?->format('d/m/Y') ?? '-',
                'Keterangan' => $this->bpdService->sanitizeSpreadsheetCell($row->description),
                'Nominal (Rp)' => (float) $row->amount,
                'Catatan' => $this->bpdService->sanitizeSpreadsheetCell($row->notes ?? '-'),
            ];
        });

        $projectsSheet = collect($monthly['project_summary'])->map(function (array $row, int $idx) {
            return [
                'No' => $idx + 1,
                'Ket Project' => $this->bpdService->sanitizeSpreadsheetCell($row['project_name']),
                'Jumlah Item' => (int) $row['count'],
                'Total Biaya (Rp)' => (float) $row['total_amount'],
            ];
        });

        $sheets = new SheetCollection([
            'Rincian Pengeluaran' => $expensesSheet->isNotEmpty() ? $expensesSheet : collect([['No' => '-', 'Tanggal' => '-', 'Kategori' => '-', 'Akomodasi' => 'Belum ada transaksi', 'Deskripsi' => '-', 'Biaya (Rp)' => 0, 'Jml' => 0, 'Jumlah (Rp)' => 0, 'Keterangan' => '-', 'Ket Project' => '-']]),
            'Tambahan Anggaran' => $topupsSheet->isNotEmpty() ? $topupsSheet : collect([['No' => '-', 'Tanggal' => '-', 'Keterangan' => 'Belum ada penambahan anggaran', 'Nominal (Rp)' => 0, 'Catatan' => '-']]),
            'Rekap Per Project' => $projectsSheet->isNotEmpty() ? $projectsSheet : collect([['No' => '-', 'Ket Project' => '-', 'Jumlah Item' => 0, 'Total Biaya (Rp)' => 0]]),
        ]);

        AuditLog::log('exported', $monthly['period'], [], [
            '_target' => "Laporan BPD {$monthly['period_label']} (XLSX)",
        ]);

        return (new FastExcel($sheets))->download("laporan-bpd-{$year}-" . str_pad((string) $month, 2, '0', STR_PAD_LEFT) . '.xlsx');
    }

    private function authorizeAction(string $permission): void
    {
        if (!auth()->user()?->can($permission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk fitur Laporan BPD.');
        }
    }

    /**
     * Normalize Rupiah / decimal monetary strings cleanly without multiplying cents.
     *
     * @param  array<int, string>  $fields
     */
    private function normalizeMoneyFields(Request $request, array $fields): void
    {
        $merged = [];
        foreach ($fields as $field) {
            if ($request->has($field) && $request->input($field) !== null && trim((string) $request->input($field)) !== '') {
                $merged[$field] = $this->bpdService->parseMoneyValue($request->input($field), false);
            }
        }
        if (!empty($merged)) {
            $request->merge($merged);
        }
    }

    private function clampYear(int $year): int
    {
        return max(2020, min(2100, $year));
    }

    private function clampMonth(int $month): int
    {
        return max(1, min(12, $month));
    }

    private function sanitizeDownloadFilename(string $filename): string
    {
        $clean = preg_replace('/["\r\n\\\\\/]+/', '_', basename($filename));
        return $clean !== '' ? $clean : 'lampiran';
    }
}
