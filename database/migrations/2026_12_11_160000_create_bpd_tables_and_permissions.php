<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('bpd_periods')) {
            Schema::create('bpd_periods', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->decimal('manual_opening_balance', 15, 2)->nullable();
                $table->decimal('total_topup', 15, 2)->default(0);
                $table->decimal('total_expense', 15, 2)->default(0);
                $table->decimal('closing_balance', 15, 2)->default(0);
                $table->string('status', 20)->default('open');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['year', 'month']);
                $table->index(['year', 'month', 'status']);
            });
        }

        if (!Schema::hasTable('bpd_topups')) {
            Schema::create('bpd_topups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bpd_period_id')->constrained('bpd_periods')->cascadeOnDelete();
                $table->date('topup_date');
                $table->decimal('amount', 15, 2);
                $table->string('description', 255);
                $table->text('notes')->nullable();
                $table->string('attachment_path', 500)->nullable();
                $table->string('attachment_original_name', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['bpd_period_id', 'topup_date']);
            });
        }

        if (!Schema::hasTable('bpd_expenses')) {
            Schema::create('bpd_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bpd_period_id')->constrained('bpd_periods')->cascadeOnDelete();
                $table->string('category', 100);
                $table->string('title', 255);
                $table->string('description', 255)->nullable();
                $table->decimal('unit_cost', 15, 2);
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('total_amount', 15, 2);
                $table->string('person_name', 255);
                $table->date('expense_date');
                $table->string('project_name', 255);
                $table->string('receipt_path', 500)->nullable();
                $table->string('receipt_original_name', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['bpd_period_id', 'expense_date']);
                $table->index('project_name');
                $table->index('category');
            });
        }

        // Register independent module toggle in system_features
        if (Schema::hasTable('system_features')) {
            $exists = DB::table('system_features')->where('key', 'module_bpd')->exists();
            if (!$exists) {
                DB::table('system_features')->insert([
                    'key' => 'module_bpd',
                    'name' => 'Laporan BPD (Biaya Perjalanan Dinas)',
                    'description' => 'Buku kas dan laporan anggaran Biaya Perjalanan Dinas (BPD) bulanan dan tahunan terpisah dari modul Finance.',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget('system_feature_module_bpd');
        }

        // Register granular BPD permissions (unassigned by default for strict least privilege)
        if (Schema::hasTable('permissions')) {
            foreach (['view-bpd-report', 'manage-bpd-report', 'export-bpd-report'] as $permName) {
                Permission::firstOrCreate([
                    'name' => $permName,
                    'guard_name' => 'web',
                ]);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bpd_expenses');
        Schema::dropIfExists('bpd_topups');
        Schema::dropIfExists('bpd_periods');

        if (Schema::hasTable('system_features')) {
            DB::table('system_features')->where('key', 'module_bpd')->delete();
            Cache::forget('system_feature_module_bpd');
        }

        if (Schema::hasTable('permissions')) {
            Permission::whereIn('name', ['view-bpd-report', 'manage-bpd-report', 'export-bpd-report'])->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
