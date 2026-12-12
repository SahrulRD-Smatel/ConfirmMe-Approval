<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('bpd_expenses')) {
            Schema::table('bpd_expenses', function (Blueprint $table) {
                if (!Schema::hasColumn('bpd_expenses', 'document_id')) {
                    $table->foreignId('document_id')->nullable()->after('bpd_period_id')->constrained('documents')->nullOnDelete();
                }
                if (!Schema::hasColumn('bpd_expenses', 'source_key')) {
                    $table->string('source_key', 64)->nullable()->after('document_id');
                }
            });
        }

        if (Schema::hasTable('bpd_topups')) {
            Schema::table('bpd_topups', function (Blueprint $table) {
                if (!Schema::hasColumn('bpd_topups', 'document_id')) {
                    $table->foreignId('document_id')->nullable()->after('bpd_period_id')->constrained('documents')->nullOnDelete();
                }
                if (!Schema::hasColumn('bpd_topups', 'budget_id')) {
                    $table->foreignId('budget_id')->nullable()->after('document_id')->constrained('budgets')->nullOnDelete();
                }
                if (!Schema::hasColumn('bpd_topups', 'synced_budget_amount')) {
                    $table->decimal('synced_budget_amount', 15, 2)->default(0)->after('budget_id');
                }
            });
        }

        // Configure HR_UMBPD dynamically via template metadata (Zero Hardcoding)
        if (Schema::hasTable('document_templates')) {
            $umbpd = DB::table('document_templates')->where('code', 'HR_UMBPD')->first();
            if ($umbpd) {
                $fields = json_decode((string) $umbpd->fields, true);
                if (!is_array($fields)) {
                    $fields = [];
                }
                if (empty($fields['finance_sync_mode'])) {
                    $fields['finance_sync_mode'] = 'bpd_ledger';
                    DB::table('document_templates')
                        ->where('id', $umbpd->id)
                        ->update([
                            'fields' => json_encode($fields),
                            'updated_at' => now(),
                        ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('bpd_expenses')) {
            Schema::table('bpd_expenses', function (Blueprint $table) {
                if (Schema::hasColumn('bpd_expenses', 'source_key')) {
                    $table->dropColumn('source_key');
                }
                if (Schema::hasColumn('bpd_expenses', 'document_id')) {
                    $table->dropForeign(['document_id']);
                    $table->dropColumn('document_id');
                }
            });
        }

        if (Schema::hasTable('bpd_topups')) {
            Schema::table('bpd_topups', function (Blueprint $table) {
                if (Schema::hasColumn('bpd_topups', 'synced_budget_amount')) {
                    $table->dropColumn('synced_budget_amount');
                }
                if (Schema::hasColumn('bpd_topups', 'budget_id')) {
                    $table->dropForeign(['budget_id']);
                    $table->dropColumn('budget_id');
                }
                if (Schema::hasColumn('bpd_topups', 'document_id')) {
                    $table->dropForeign(['document_id']);
                    $table->dropColumn('document_id');
                }
            });
        }
    }
};
