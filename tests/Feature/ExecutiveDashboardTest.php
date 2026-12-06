<?php

namespace Tests\Feature;

use App\Models\ApprovalLog;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\EmployeeLoan;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    private User $presdir;
    private User $requester;
    private Role $presdirRole;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'menu-executive-dashboard', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view-reports', 'guard_name' => 'web']);

        $this->presdirRole = Role::firstOrCreate(['name' => 'presiden_direktur', 'guard_name' => 'web']);
        $this->presdirRole->givePermissionTo('menu-executive-dashboard');

        DB::table('system_features')->insert([
            'key' => 'feature_2fa_otp',
            'name' => '2FA OTP',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->requester = User::factory()->create([
            'name' => 'Staff Pengaju',
            'email' => 'requester@confirmme.test',
            'department' => 'IT',
            'is_active' => true,
        ]);

        $this->presdir = User::factory()->create([
            'name' => 'Sophia Presdir',
            'email' => 'sophia@confirmme.test',
            'position' => 'Presiden Direktur',
            'is_active' => true,
        ]);
        $this->presdir->assignRole($this->presdirRole);
    }

    public function test_dashboard_calculates_po_internal_and_active_loans_and_six_month_series_and_permission_button(): void
    {
        Document::create([
            'document_number' => 'DOC-PO-EXT-01',
            'title' => 'PO Vendor Server',
            'approval_type' => 'po',
            'status' => 'approved',
            'department' => 'IT',
            'estimated_budget' => 1000000,
            'approved_budget' => 1000000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        Document::create([
            'document_number' => 'DOC-PO-INT-01',
            'title' => 'PO Internal ATK',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'approved',
            'department' => 'Human Resources',
            'estimated_budget' => 2500000,
            'approved_budget' => 2500000,
            'approved_at' => now()->subMonths(4),
            'user_id' => $this->requester->id,
        ]);

        Document::create([
            'document_number' => 'DOC-ONLY-01',
            'title' => 'Biaya Acara Sales',
            'approval_type' => 'only',
            'status' => 'approved',
            'department' => 'Sales',
            'estimated_budget' => 500000,
            'approved_budget' => 500000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        Invoice::create([
            'invoice_number' => 'INV-EXEC-01',
            'vendor_name' => 'PT Vendor Maju',
            'invoice_date' => now()->toDateString(),
            'subtotal' => 900000,
            'tax_amount' => 0,
            'total_amount' => 900000,
            'paid_amount' => 900000,
            'status' => 'paid',
            'paid_at' => now(),
            'created_by' => $this->requester->id,
        ]);

        EmployeeLoan::create([
            'loan_number' => 'LOAN-EXEC-01',
            'employee_id' => $this->requester->id,
            'loan_amount' => 3000000,
            'installment_months' => 6,
            'monthly_installment' => 500000,
            'total_paid' => 1200000,
            'outstanding_amount' => 1800000,
            'status' => 'repaying',
            'disbursement_date' => now()->toDateString(),
            'created_by' => $this->requester->id,
        ]);

        $response = $this->actingAs($this->presdir)->get(route('executive.dashboard'));
        $response->assertOk();

        // Without view-reports permission, Laporan & Statistik header link must be hidden
        $response->assertDontSee('Laporan &amp; Statistik', false);

        $financeStats = $response->viewData('financeStats');
        $this->assertEquals(3500000.0, (float) $financeStats['po']['value']);
        $this->assertEquals(900000.0, (float) $financeStats['invoice']['value']);
        $this->assertEquals(1800000.0, (float) $financeStats['loan']['value']);

        // Six continuous months must be returned even when intervening months have 0 spending
        $monthlySpending = $response->viewData('monthlySpending');
        $this->assertCount(6, $monthlySpending);
        $this->assertSame(
            now()->startOfMonth()->subMonths(5)->format('m/Y'),
            $monthlySpending->first()->label
        );
        $this->assertSame(now()->startOfMonth()->format('m/Y'), $monthlySpending->last()->label);
        $this->assertGreaterThan(0, $monthlySpending->filter(fn ($m) => (float) $m->total === 0.0)->count());

        // Grant view-reports -> header button now visible
        $this->presdirRole->givePermissionTo('view-reports');
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $withPerm = $this->actingAs($this->presdir)->get(route('executive.dashboard'));
        $withPerm->assertOk();
        $withPerm->assertSee('Laporan &amp; Statistik', false);
    }

    public function test_overdue_measures_executive_queue_entry_time_and_approvals_filter_works(): void
    {
        // Doc A: Created 12 days ago, but Finance approved yesterday -> NOT overdue in Presdir queue
        $docA = Document::create([
            'document_number' => 'DOC-QUEUE-A',
            'title' => 'Pengajuan Baru Masuk Presdir',
            'approval_type' => 'po',
            'priority' => 'normal',
            'status' => 'presiden_review',
            'department' => 'IT',
            'estimated_budget' => 1000000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DB::table('documents')->where('id', $docA->id)->update(['created_at' => now()->subDays(12)]);
        DocumentApproval::create([
            'document_id' => $docA->id,
            'approver_id' => $this->requester->id,
            'approver_role' => 'finance',
            'approval_order' => 1,
            'status' => 'approved',
            'action_at' => now()->subDay(),
        ]);

        // Doc B: Finance approved 9 days ago -> OVERDUE (>7 days in Presdir queue)
        $docB = Document::create([
            'document_number' => 'DOC-QUEUE-B',
            'title' => 'Pengajuan Tertahan Lama',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'priority' => 'high',
            'status' => 'presiden_review',
            'department' => 'Sales',
            'estimated_budget' => 2000000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DB::table('documents')->where('id', $docB->id)->update(['created_at' => now()->subDays(15)]);
        DocumentApproval::create([
            'document_id' => $docB->id,
            'approver_id' => $this->requester->id,
            'approver_role' => 'finance',
            'approval_order' => 1,
            'status' => 'approved',
            'action_at' => now()->subDays(9),
        ]);

        // Doc C: Urgent priority, entered 2 days ago
        $docC = Document::create([
            'document_number' => 'DOC-QUEUE-C',
            'title' => 'Pengajuan Urgent Baru',
            'approval_type' => 'invoice',
            'priority' => 'urgent',
            'status' => 'presiden_review',
            'department' => 'Human Resources',
            'estimated_budget' => 500000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DB::table('documents')->where('id', $docC->id)->update([
            'created_at' => now()->subDays(2),
            'submitted_at' => now()->subDays(2),
        ]);

        $dash = $this->actingAs($this->presdir)->get(route('executive.dashboard'));
        $dash->assertOk();

        $stats = $dash->viewData('stats');
        $this->assertSame(3, $stats['pending_count']);
        $this->assertSame(1, $stats['urgent_count']);
        $this->assertSame(1, $stats['overdue_count']);
        $dash->assertSee('Overdue &gt;7h', false);

        // Overdue filter on executive.approvals returns only Doc B
        $overdueQueue = $this->actingAs($this->presdir)->get(route('executive.approvals', ['overdue' => 1]));
        $overdueQueue->assertOk();
        $overdueQueue->assertSee('DOC-QUEUE-B');
        $overdueQueue->assertSee('Overdue (&gt;7 hari)', false);
        $overdueQueue->assertDontSee('DOC-QUEUE-A');
        $overdueQueue->assertDontSee('DOC-QUEUE-C');

        // Urgent filter returns only Doc C
        $urgentQueue = $this->actingAs($this->presdir)->get(route('executive.approvals', ['priority' => 'urgent']));
        $urgentQueue->assertOk();
        $urgentQueue->assertSee('DOC-QUEUE-C');
        $urgentQueue->assertDontSee('DOC-QUEUE-A');
        $urgentQueue->assertDontSee('DOC-QUEUE-B');

        // PO Internal type filter resolves approval_type=po + po_category=internal
        $poIntQueue = $this->actingAs($this->presdir)->get(route('executive.approvals', ['type' => 'po_internal']));
        $poIntQueue->assertOk();
        $poIntQueue->assertSee('DOC-QUEUE-B');
        $poIntQueue->assertSee('PO Internal');
        $poIntQueue->assertDontSee('DOC-QUEUE-A');
    }

    public function test_non_2fa_decisions_record_approval_logs_visible_in_executive_audit(): void
    {
        $docApprove = Document::create([
            'document_number' => 'DOC-AUD-APP',
            'title' => 'Dokumen Untuk Disetujui',
            'approval_type' => 'only',
            'status' => 'presiden_review',
            'estimated_budget' => 700000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DocumentApproval::create([
            'document_id' => $docApprove->id,
            'approver_id' => $this->presdir->id,
            'approver_role' => 'presiden_direktur',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        $docReject = Document::create([
            'document_number' => 'DOC-AUD-REJ',
            'title' => 'Dokumen Untuk Ditolak',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'presiden_review',
            'estimated_budget' => 800000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DocumentApproval::create([
            'document_id' => $docReject->id,
            'approver_id' => $this->presdir->id,
            'approver_role' => 'presiden_direktur',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        $docRevise = Document::create([
            'document_number' => 'DOC-AUD-REV',
            'title' => 'Dokumen Untuk Revisi',
            'approval_type' => 'only',
            'status' => 'presiden_review',
            'estimated_budget' => 900000,
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->presdir->id,
        ]);
        DocumentApproval::create([
            'document_id' => $docRevise->id,
            'approver_id' => $this->presdir->id,
            'approver_role' => 'presiden_direktur',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        $this->actingAs($this->presdir)
            ->post(route('executive.approvals.approve', $docApprove), ['comment' => 'OK disetujui'])
            ->assertRedirect(route('executive.approvals'));

        $this->actingAs($this->presdir)
            ->post(route('executive.approvals.reject', $docReject), ['comment' => 'Anggaran tidak sesuai'])
            ->assertRedirect(route('executive.approvals'));

        $this->actingAs($this->presdir)
            ->post(route('executive.approvals.revise', $docRevise), ['comment' => 'Lengkapi lampiran'])
            ->assertRedirect(route('executive.approvals'));

        $this->assertTrue(ApprovalLog::where('document_id', $docApprove->id)->where('action', 'approved')->exists());
        $this->assertTrue(ApprovalLog::where('document_id', $docReject->id)->where('action', 'rejected')->exists());
        $this->assertTrue(ApprovalLog::where('document_id', $docRevise->id)->where('action', 'revision')->exists());

        $auditPage = $this->actingAs($this->presdir)->get(route('executive.audit'));
        $auditPage->assertOk();
        $auditPage->assertSee('DOC-AUD-APP');
        $auditPage->assertSee('DOC-AUD-REJ');
    }

    public function test_paid_and_completed_documents_remain_in_executive_totals_while_repaid_loans_are_excluded(): void
    {
        Document::create([
            'document_number' => 'DOC-PO-PAID',
            'title' => 'Pengadaan Server Lunas',
            'approval_type' => 'po',
            'status' => 'paid',
            'department' => 'IT',
            'estimated_budget' => 10000000,
            'approved_budget' => 10000000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        Document::create([
            'document_number' => 'DOC-PO-COMP',
            'title' => 'Pengadaan Internal Selesai',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'completed',
            'department' => 'Operations',
            'estimated_budget' => 5000000,
            'approved_budget' => 5000000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        Document::create([
            'document_number' => 'DOC-ONLY-APP',
            'title' => 'Biaya Operasional',
            'approval_type' => 'only',
            'status' => 'approved',
            'department' => 'IT',
            'estimated_budget' => 2000000,
            'approved_budget' => 2000000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        Document::create([
            'document_number' => 'DOC-LOAN-PAID',
            'title' => 'Pinjaman Karyawan Lunas',
            'approval_type' => 'loan',
            'status' => 'paid',
            'department' => 'IT',
            'estimated_budget' => 8000000,
            'approved_budget' => 8000000,
            'approved_at' => now(),
            'user_id' => $this->requester->id,
        ]);

        $response = $this->actingAs($this->presdir)->get(route('executive.dashboard'));
        $response->assertOk();

        $financeStats = $response->viewData('financeStats');
        $this->assertEquals(17000000.0, (float) $financeStats['total']['value']);
        $this->assertEquals(15000000.0, (float) $financeStats['po']['value']);

        $divisionTotals = $response->viewData('divisionData')->pluck('total', 'department');
        $this->assertEquals(12000000.0, (float) ($divisionTotals['IT'] ?? 0));
        $this->assertEquals(5000000.0, (float) ($divisionTotals['Operations'] ?? 0));
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('employee_id')->nullable();
            $table->string('department')->nullable();
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('division')->nullable();
            $table->string('locale')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->string('otp_code', 6)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('system_features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('workflow_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->string('department')->nullable();
            $table->integer('fiscal_year');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('used_amount', 15, 2)->default(0);
            $table->decimal('reserved_amount', 15, 2)->default(0);
            $table->decimal('committed_budget', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_number')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('approval_type')->default('only');
            $table->string('po_category')->nullable();
            $table->string('priority')->default('normal');
            $table->string('status')->default('pending');
            $table->decimal('estimated_budget', 15, 2)->nullable();
            $table->decimal('approved_budget', 15, 2)->nullable();
            $table->decimal('original_budget', 15, 2)->nullable();
            $table->decimal('confirmed_amount', 15, 2)->nullable();
            $table->unsignedBigInteger('amount_changed_by')->nullable();
            $table->timestamp('amount_changed_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('department')->nullable();
            $table->string('template')->nullable();
            $table->json('metadata')->nullable();
            $table->text('revision_notes')->nullable();
            $table->integer('revision_count')->default(0);
            $table->unsignedBigInteger('revision_requested_by')->nullable();
            $table->timestamp('revision_requested_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('approval_hash')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('approver_id')->nullable();
            $table->string('approver_role')->nullable();
            $table->integer('approval_order')->default(1);
            $table->string('status')->default('pending');
            $table->boolean('show_in_pdf')->default(true);
            $table->string('pdf_label')->nullable();
            $table->boolean('can_edit')->default(false);
            $table->text('comment')->nullable();
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->timestamp('action_at')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('approval_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->string('vendor_name')->nullable();
            $table->string('vendor_address')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('approval_hash')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->decimal('loan_amount', 15, 2)->default(0);
            $table->integer('installment_months')->default(1);
            $table->decimal('monthly_installment', 15, 2)->default(0);
            $table->decimal('last_installment', 15, 2)->nullable();
            $table->decimal('total_paid', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);
            $table->string('status')->default('pending_disbursement');
            $table->date('disbursement_date')->nullable();
            $table->string('disbursement_proof')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_name')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('disbursed_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}
