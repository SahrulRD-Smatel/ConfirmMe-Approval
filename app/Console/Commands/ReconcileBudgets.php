<?php

namespace App\Console\Commands;

use App\Models\Budget;
use Illuminate\Console\Command;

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
    protected $description = 'Recalculate budget committed_budget and used_amount from PO/Invoice/Non-PO/BPD records without removing document history';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $summary = Budget::reconcileAll($apply);

        if (empty($summary['results'])) {
            $this->info('Tidak ada data budget untuk direkonsiliasi.');
            return 0;
        }

        $this->info($apply ? 'Menerapkan rekonsiliasi saldo budget...' : '[DRY RUN] Pratinjau rekonsiliasi saldo budget (tambahkan --apply untuk menyimpan):');

        foreach ($summary['results'] as $row) {
            /** @var Budget $budget */
            $budget = $row['budget'];

            $this->line(sprintf(
                '[%s | %s %d] committed: Rp %s -> Rp %s | used: Rp %s -> Rp %s',
                $budget->code,
                $budget->department,
                $budget->fiscal_year,
                number_format($row['old_committed'], 0, ',', '.'),
                number_format($row['new_committed'], 0, ',', '.'),
                number_format($row['old_used'], 0, ',', '.'),
                number_format($row['new_used'], 0, ',', '.')
            ));
        }

        $this->newLine();
        $this->info($apply
            ? "Rekonsiliasi selesai. {$summary['updated_count']} budget diperbarui."
            : 'Dry-run selesai. Jalankan "php artisan budgets:reconcile --apply" jika ingin menyimpan perubahan.');

        return 0;
    }
}
