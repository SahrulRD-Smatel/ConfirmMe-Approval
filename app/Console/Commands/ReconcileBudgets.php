<?php

namespace App\Console\Commands;

use App\Models\BpdTopup;
use App\Models\Budget;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $totalUsed = 0.0;

        $invoices = Invoice::with('document')
            ->whereIn('status', ['paid', 'partial'])
            ->whereHas('document')
            ->get();

        foreach ($invoices as $invoice) {
            $doc = $invoice->document;
            if (!$doc) {
                continue;
            }

            $fiscalYear = (int) ($doc->approved_at?->year ?? $invoice->paid_at?->year ?? $invoice->created_at?->year ?? $budget->fiscal_year);
            $resolvedBudget = Budget::resolveForDocument($doc, $fiscalYear);
            if (!$resolvedBudget || $resolvedBudget->id !== $budget->id) {
                continue;
            }

            if ($invoice->status === 'paid') {
                $paid = (float) ($invoice->paid_amount > 0 ? $invoice->paid_amount : $invoice->total_amount);
            } else {
                $paid = (float) $invoice->paid_amount;
            }

            $totalUsed += max(0.0, $paid);
        }

        // Paid non-PO documents configured as budget_commit
        $budgetCommitCodes = $this->getBudgetCommitTemplateCodes();
        if (!empty($budgetCommitCodes)) {
            $paidOnlyDocs = Document::where('approval_type', 'only')
                ->whereIn('template', $budgetCommitCodes)
                ->where('status', 'paid')
                ->get();

            foreach ($paidOnlyDocs as $doc) {
                $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
                $resolvedBudget = Budget::resolveForDocument($doc, $fiscalYear);
                if ($resolvedBudget && $resolvedBudget->id === $budget->id) {
                    $totalUsed += max(0.0, (float) ($doc->approved_budget ?: $doc->estimated_budget ?: 0));
                }
            }
        }

        // BPD Top-Ups explicitly linked to this Finance Budget
        if (Schema::hasTable('bpd_topups') && Schema::hasColumn('bpd_topups', 'budget_id')) {
            $bpdSynced = (float) BpdTopup::where('budget_id', $budget->id)
                ->sum('synced_budget_amount');
            $totalUsed += max(0.0, $bpdSynced);
        }

        return round($totalUsed, 2);
    }

    private function calculateCommittedAmount(Budget $budget): float
    {
        $totalCommitted = 0.0;

        $poDocs = Document::with(['purchaseOrder.invoices'])
            ->whereIn('approval_type', ['po', 'po_internal'])
            ->whereIn('status', ['approved', 'completed'])
            ->get();

        foreach ($poDocs as $doc) {
            $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
            $resolvedBudget = Budget::resolveForDocument($doc, $fiscalYear);
            if (!$resolvedBudget || $resolvedBudget->id !== $budget->id) {
                continue;
            }

            /** @var \App\Models\PurchaseOrder|null $po */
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

        // Approved non-PO budget_commit documents awaiting disbursement
        $budgetCommitCodes = $this->getBudgetCommitTemplateCodes();
        if (!empty($budgetCommitCodes)) {
            $approvedOnlyDocs = Document::where('approval_type', 'only')
                ->whereIn('template', $budgetCommitCodes)
                ->where('status', 'approved')
                ->get();

            foreach ($approvedOnlyDocs as $doc) {
                $fiscalYear = (int) ($doc->approved_at?->year ?? $doc->created_at?->year ?? $budget->fiscal_year);
                $resolvedBudget = Budget::resolveForDocument($doc, $fiscalYear);
                if ($resolvedBudget && $resolvedBudget->id === $budget->id) {
                    $totalCommitted += max(0.0, (float) ($doc->approved_budget ?: $doc->estimated_budget ?: 0));
                }
            }
        }

        return round($totalCommitted, 2);
    }

    /**
     * @return array<int, string>
     */
    private function getBudgetCommitTemplateCodes(): array
    {
        if (!Schema::hasTable('document_templates')) {
            return [];
        }

        return DocumentTemplate::withTrashed()
            ->get(['code', 'fields'])
            ->filter(fn (DocumentTemplate $tpl) => $tpl->getFinanceSyncMode() === 'budget_commit')
            ->pluck('code')
            ->filter()
            ->values()
            ->all();
    }
}
