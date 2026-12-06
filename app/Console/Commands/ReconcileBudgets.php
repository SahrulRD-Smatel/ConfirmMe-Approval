<?php

namespace App\Console\Commands;

use App\Models\Budget;
use App\Models\Document;
use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileBudgets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'budgets:reconcile {--apply : Apply recalculated committed_budget and used_amount to database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate budget committed_budget and used_amount from PO/Invoice records without removing document history';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $budgets = Budget::orderBy('fiscal_year')->orderBy('department')->get();

        if ($budgets->isEmpty()) {
            $this->info('Tidak ada data budget untuk direkonsiliasi.');
            return 0;
        }

        $this->info($apply ? 'Menerapkan rekonsiliasi saldo budget...' : '[DRY RUN] Pratinjau rekonsiliasi saldo budget (tambahkan --apply untuk menyimpan):');

        $updatedCount = 0;

        foreach ($budgets as $budget) {
            if (empty($budget->department)) {
                continue;
            }

            $expectedUsed = $this->calculateUsedAmount($budget);
            $expectedCommitted = $this->calculateCommittedAmount($budget);

            $oldUsed = round((float) $budget->used_amount, 2);
            $oldCommitted = round((float) $budget->committed_budget, 2);

            $this->line(sprintf(
                '[%s | %s %d] committed: Rp %s -> Rp %s | used: Rp %s -> Rp %s',
                $budget->code,
                $budget->department,
                $budget->fiscal_year,
                number_format($oldCommitted, 0, ',', '.'),
                number_format($expectedCommitted, 0, ',', '.'),
                number_format($oldUsed, 0, ',', '.'),
                number_format($expectedUsed, 0, ',', '.')
            ));

            if ($apply && (abs($oldCommitted - $expectedCommitted) >= 0.01 || abs($oldUsed - $expectedUsed) >= 0.01)) {
                DB::transaction(function () use ($budget, $expectedCommitted, $expectedUsed) {
                    $budget->update([
                        'committed_budget' => $expectedCommitted,
                        'used_amount' => $expectedUsed,
                    ]);
                });
                $updatedCount++;
            }
        }

        $this->newLine();
        $this->info($apply
            ? "Rekonsiliasi selesai. {$updatedCount} budget diperbarui."
            : 'Dry-run selesai. Jalankan "php artisan budgets:reconcile --apply" jika ingin menyimpan perubahan.');

        return 0;
    }

    private function calculateUsedAmount(Budget $budget): float
    {
        $invoices = Invoice::with('document')
            ->whereIn('status', ['paid', 'partial'])
            ->whereHas('document', function ($q) use ($budget) {
                $q->where('department', $budget->department);
            })
            ->get();

        $totalUsed = 0.0;

        foreach ($invoices as $invoice) {
            $doc = $invoice->document;
            if (!$doc) {
                continue;
            }

            $fiscalYear = (int) ($doc->approved_at?->year ?? $invoice->paid_at?->year ?? $invoice->created_at?->year ?? $budget->fiscal_year);
            if ($fiscalYear !== (int) $budget->fiscal_year) {
                continue;
            }

            if ($invoice->status === 'paid') {
                $paid = (float) ($invoice->paid_amount > 0 ? $invoice->paid_amount : $invoice->total_amount);
            } else {
                $paid = (float) $invoice->paid_amount;
            }

            $totalUsed += max(0.0, $paid);
        }

        return round($totalUsed, 2);
    }

    private function calculateCommittedAmount(Budget $budget): float
    {
        $poDocs = Document::with(['purchaseOrder.invoices'])
            ->whereIn('approval_type', ['po', 'po_internal'])
            ->where('department', $budget->department)
            ->whereIn('status', ['approved', 'completed'])
            ->get();

        $totalCommitted = 0.0;

        foreach ($poDocs as $doc) {
            $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
            if ($fiscalYear !== (int) $budget->fiscal_year) {
                continue;
            }

            $po = $doc->purchaseOrder;
            if (!$po || $po->status === 'draft') {
                $paidOnDoc = Invoice::where('document_id', $doc->id)
                    ->where('status', '!=', 'cancelled')
                    ->sum('paid_amount');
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

        return round($totalCommitted, 2);
    }
}
