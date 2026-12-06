<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FinancialConsistencyTest extends TestCase
{
    private User $staff;
    private User $supervisor;
    private User $finance;
    private User $presdir;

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

        DB::table('system_features')->insert([
            'key' => 'module_finance',
            'name' => 'Modul Keuangan',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $allPerms = [
            'approve-document',
            'manage-budget',
            'create-po',
            'manage-purchasing',
            'create-invoice',
            'view-finance-documents',
            'view-reports',
            'menu-executive-dashboard',
            'menu-archive',
            'view-all-documents',
        ];
        foreach ($allPerms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $spvRole = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $spvRole->syncPermissions(['approve-document']);

        $finRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finRole->syncPermissions([
            'manage-budget',
            'create-po',
            'manage-purchasing',
            'create-invoice',
            'view-finance-documents',
            'view-reports',
            'menu-archive',
        ]);

        $presdirRole = Role::firstOrCreate(['name' => 'presiden_direktur', 'guard_name' => 'web']);
        $presdirRole->syncPermissions(['menu-executive-dashboard', 'view-reports', 'menu-archive', 'view-all-documents']);

        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);

        $this->staff = User::factory()->create([
            'name' => 'Staff IT',
            'email' => 'staff.it@confirmme.test',
            'department' => 'IT',
            'is_active' => true,
        ]);
        $this->staff->assignRole('staff');

        $this->supervisor = User::factory()->create([
            'name' => 'Supervisor IT',
            'email' => 'spv.it@confirmme.test',
            'department' => 'IT',
            'is_active' => true,
        ]);
        $this->supervisor->assignRole('supervisor');

        $this->finance = User::factory()->create([
            'name' => 'Staff Finance',
            'email' => 'finance@confirmme.test',
            'department' => 'Finance',
            'is_active' => true,
        ]);
        $this->finance->assignRole('finance');

        $this->presdir = User::factory()->create([
            'name' => 'Presiden Direktur',
            'email' => 'presdir@confirmme.test',
            'department' => 'Executive',
            'is_active' => true,
        ]);
        $this->presdir->assignRole('presiden_direktur');
    }

    public function test_po_lifecycle_does_not_double_commit_budget_and_preserves_document_and_executive_history(): void
    {
        $year = (int) date('Y');

        $budget = Budget::create([
            'name' => 'Anggaran IT ' . $year,
            'code' => 'IT-' . $year,
            'department' => 'IT',
            'fiscal_year' => $year,
            'total_amount' => 1800000000,
            'used_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        // Prior year invoice must NOT leak into current year Finance distribution chart
        $oldDoc = Document::create([
            'document_number' => 'DOC-OLD-01',
            'title' => 'Belanja Tahun Lalu',
            'approval_type' => 'po',
            'status' => 'paid',
            'department' => 'IT',
            'estimated_budget' => 5000000,
            'approved_budget' => 5000000,
            'approved_at' => now()->subYear(),
            'user_id' => $this->staff->id,
        ]);
        Invoice::create([
            'invoice_number' => 'INV-OLD-01',
            'document_id' => $oldDoc->id,
            'vendor_name' => 'PT Vendor Lama',
            'invoice_date' => now()->subYear()->toDateString(),
            'due_date' => now()->subYear()->addDays(14)->toDateString(),
            'subtotal' => 5000000,
            'tax_amount' => 0,
            'total_amount' => 5000000,
            'paid_amount' => 5000000,
            'status' => 'paid',
            'paid_at' => now()->subYear(),
            'created_by' => $this->finance->id,
        ]);

        // Approve PO document for 30,000,000 -> committed_budget becomes 30,000,000 once
        $doc = Document::create([
            'document_number' => 'DOC-PO-SYNC-01',
            'title' => 'Pengadaan Workstation',
            'approval_type' => 'po',
            'po_category' => 'external',
            'priority' => 'normal',
            'status' => 'supervisor_review',
            'department' => 'IT',
            'estimated_budget' => 30000000,
            'current_approver_id' => $this->supervisor->id,
            'user_id' => $this->staff->id,
        ]);
        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        $this->actingAs($this->supervisor)
            ->post(route('approvals.approve', $doc), ['comment' => 'Disetujui'])
            ->assertRedirect();

        $doc->refresh();
        $budget->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertSame(30000000.0, (float) $doc->approved_budget);
        $this->assertSame(30000000.0, (float) $budget->committed_budget);

        // Create & issue PO for negotiated lower price 25,000,000 -> adjusts commitment to 25,000,000 (not 55,000,000)
        $this->actingAs($this->finance)->post(route('finance.po.store'), [
            'document_id' => $doc->id,
            'vendor_name' => 'PT Mitra Tekno',
            'order_date' => now()->toDateString(),
            'tax_amount' => 0,
            'items' => [[
                'item_name' => 'Workstation Pro',
                'quantity' => 1,
                'unit' => 'unit',
                'unit_price' => 25000000,
            ]],
        ])->assertRedirect();

        $po = PurchaseOrder::where('document_id', $doc->id)->firstOrFail();
        $this->actingAs($this->finance)->post(route('finance.po.issue', $po))->assertRedirect();

        $budget->refresh();
        $this->assertSame(25000000.0, (float) $budget->committed_budget);
        $this->assertSame(0.0, (float) $budget->used_amount);

        // Finance Dashboard & Budget Index & Reports are consistent while PO is issued
        $finDash = $this->actingAs($this->finance)->get(route('finance.dashboard'));
        $finDash->assertOk();
        $finDash->assertSee('Rp 1,78 M');
        $finDash->assertSee('Rp 25 Jt');
        $finDash->assertSee('Terpakai (Aktual)');
        $finDash->assertSee('Komitmen (PO)');
        $finDash->assertDontSee('Bekas (Sebenarnya)');
        $this->assertSame([], $finDash->viewData('distributionData')['labels']);

        $budgetIndex = $this->actingAs($this->finance)->get(route('finance.budgets.index'));
        $budgetIndex->assertOk();
        $this->assertEquals(1775000000.0, (float) $budgetIndex->viewData('availableBudget'));

        // Generate invoice from PO & pay in 2 installments (10M + 15M)
        $this->actingAs($this->finance)->post(route('finance.invoices.from-po', $po))->assertRedirect();
        $invoice = Invoice::where('purchase_order_id', $po->id)->firstOrFail();

        $this->actingAs($this->finance)->post(route('finance.invoices.payment', $invoice), [
            'amount' => 10000000,
        ])->assertRedirect();

        $budget->refresh();
        $this->assertSame(10000000.0, (float) $budget->used_amount);
        $this->assertSame(15000000.0, (float) $budget->committed_budget);

        $this->actingAs($this->finance)->post(route('finance.invoices.payment', $invoice), [
            'amount' => 15000000,
        ])->assertRedirect();

        $invoice->refresh();
        $doc->refresh();
        $budget->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('paid', $doc->status);
        $this->assertSame(25000000.0, (float) $budget->used_amount);
        $this->assertSame(0.0, (float) $budget->committed_budget);

        // Finance Dashboard now matches Finance Report & Distribution reflects only current year paid invoice
        $finDashPaid = $this->actingAs($this->finance)->get(route('finance.dashboard'));
        $finDashPaid->assertOk();
        $this->assertSame(['IT'], $finDashPaid->viewData('distributionData')['labels']);
        $this->assertEquals([25000000.0], $finDashPaid->viewData('distributionData')['values']);

        $finReport = $this->actingAs($this->finance)->get(route('reports.finance'));
        $finReport->assertOk();
        $this->assertEquals(
            $finDashPaid->viewData('budgetKPIs')['committed'],
            (float) $finReport->viewData('budgetSummary')['committed']
        );
        $this->assertEquals(
            $finDashPaid->viewData('budgetKPIs')['used'],
            (float) $finReport->viewData('budgetSummary')['used']
        );
        $this->assertEquals(
            $finDashPaid->viewData('budgetKPIs')['remaining'],
            (float) $finReport->viewData('budgetSummary')['remaining']
        );

        // Executive Dashboard STILL sees PO approval & spending totals even after doc status became paid
        $execDash = $this->actingAs($this->presdir)->get(route('executive.dashboard'));
        $execDash->assertOk();
        $execStats = $execDash->viewData('financeStats');
        $this->assertEquals(30000000.0, (float) $execStats['total']['value']);
        $this->assertEquals(30000000.0, (float) $execStats['po']['value']);
        $this->assertEquals(25000000.0, (float) $execStats['invoice']['value']);

        // Document history remains intact in Archive
        $archive = $this->actingAs($this->presdir)->get(route('archive.index'));
        $archive->assertOk();
        $archive->assertSee('DOC-PO-SYNC-01');
    }

    public function test_reconcile_budgets_command_repairs_legacy_double_committed_balances(): void
    {
        $year = (int) date('Y');

        $budget = Budget::create([
            'name' => 'Anggaran Operasional ' . $year,
            'code' => 'OPS-' . $year,
            'department' => 'Operations',
            'fiscal_year' => $year,
            'total_amount' => 1000000000,
            'used_amount' => 6000000,
            'committed_budget' => 30000000, // Stale double-commit ghost balance
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        $doc = Document::create([
            'document_number' => 'DOC-OPS-01',
            'title' => 'Pengadaan Selesai',
            'approval_type' => 'po',
            'status' => 'paid',
            'department' => 'Operations',
            'estimated_budget' => 1731300,
            'approved_budget' => 1731300,
            'approved_at' => now(),
            'user_id' => $this->staff->id,
        ]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-OPS-01',
            'document_id' => $doc->id,
            'vendor_name' => 'PT Ops Vendor',
            'order_date' => now()->toDateString(),
            'subtotal' => 1731300,
            'tax_amount' => 0,
            'total_amount' => 1731300,
            'status' => 'completed',
            'created_by' => $this->finance->id,
        ]);

        Invoice::create([
            'invoice_number' => 'INV-OPS-01',
            'document_id' => $doc->id,
            'purchase_order_id' => $po->id,
            'vendor_name' => 'PT Ops Vendor',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'subtotal' => 1731300,
            'tax_amount' => 0,
            'total_amount' => 1731300,
            'paid_amount' => 1731300,
            'status' => 'paid',
            'paid_at' => now(),
            'created_by' => $this->finance->id,
        ]);

        // Dry run keeps existing DB values untouched
        Artisan::call('budgets:reconcile');
        $budget->refresh();
        $this->assertSame(30000000.0, (float) $budget->committed_budget);
        $this->assertSame(6000000.0, (float) $budget->used_amount);

        // Apply recalculates cleanly from real PO/Invoice records
        Artisan::call('budgets:reconcile', ['--apply' => true]);
        $budget->refresh();
        $this->assertSame(0.0, (float) $budget->committed_budget);
        $this->assertSame(1731300.0, (float) $budget->used_amount);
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

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->boolean('is_active')->default(true);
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
            $table->unsignedBigInteger('user_id');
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
            $table->string('vendor_name')->nullable();
            $table->text('vendor_address')->nullable();
            $table->string('vendor_phone')->nullable();
            $table->string('vendor_email')->nullable();
            $table->date('order_date')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('draft');
            $table->text('terms_conditions')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('approval_hash')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_order_id');
            $table->string('item_name');
            $table->text('description')->nullable();
            $table->integer('quantity')->default(1);
            $table->string('unit')->default('pcs');
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->string('vendor_name')->nullable();
            $table->text('vendor_address')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status')->default('draft');
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('approval_hash')->nullable();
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
