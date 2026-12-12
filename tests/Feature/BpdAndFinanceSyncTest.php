<?php

namespace Tests\Feature;

use App\Models\ApprovalLog;
use App\Models\BpdExpense;
use App\Models\BpdPeriod;
use App\Models\BpdTopup;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentTemplate;
use App\Models\EmployeeLoan;
use App\Models\Invoice;
use App\Models\LoanFundSetting;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BpdAndFinanceSyncTest extends TestCase
{
    private User $admin;
    private User $staffHr;
    private User $staffIt;
    private User $supervisorIt;
    private User $bpdManager;
    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'workflow.email_notifications.enabled' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createFullSyncSchema();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('system_feature_module_bpd');
        Cache::forget('system_feature_module_finance');
        Cache::forget('system_feature_module_loan');

        DB::table('system_features')->insert([
            ['key' => 'module_bpd', 'name' => 'Laporan BPD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_finance', 'name' => 'Modul Finance', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_loan', 'name' => 'Modul Pinjaman', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_hris', 'name' => 'Modul HRIS', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'feature_2fa_otp', 'name' => '2FA OTP', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Department::create(['name' => 'IT', 'code' => 'IT', 'director_role' => 'direktur_it', 'is_active' => true, 'sort_order' => 1]);
        Department::create(['name' => 'Human Resources', 'code' => 'HR', 'director_role' => 'direktur_hr', 'is_active' => true, 'sort_order' => 2]);
        Department::create(['name' => 'Finance', 'code' => 'FIN', 'director_role' => 'direktur_finance', 'is_active' => true, 'sort_order' => 3]);
        Department::create(['name' => 'Sales', 'code' => 'SLS', 'director_role' => 'direktur_sales', 'is_active' => true, 'sort_order' => 4]);

        $allPerms = [
            'create-document', 'view-document', 'view-all-documents', 'view-department-documents',
            'view-finance-documents', 'edit-document', 'delete-document', 'submit-document',
            'approve-document', 'reject-document', 'print-document',
            'manage-budget', 'create-po', 'create-invoice', 'print-po', 'print-invoice', 'manage-purchasing',
            'manage-users', 'manage-templates', 'view-reports', 'menu-archive',
            'view-bpd-report', 'manage-bpd-report', 'export-bpd-report',
        ];
        foreach ($allPerms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(['manage-users', 'manage-templates', 'view-all-documents', 'view-reports']);

        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['create-document', 'view-document', 'edit-document', 'submit-document', 'print-document']);

        $spvRole = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $spvRole->syncPermissions(['create-document', 'view-document', 'approve-document', 'reject-document', 'print-document']);

        $finRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finRole->syncPermissions([
            'create-document', 'view-document', 'view-finance-documents', 'approve-document',
            'manage-budget', 'create-po', 'create-invoice', 'print-po', 'print-invoice', 'manage-purchasing',
            'view-reports', 'menu-archive',
        ]);

        $this->admin = User::factory()->create(['name' => 'Admin', 'email' => 'admin.sync@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->admin->assignRole($adminRole);

        $this->staffHr = User::factory()->create(['name' => 'Staff HR', 'email' => 'staff.hr@confirmme.test', 'department' => 'HR', 'is_active' => true]);
        $this->staffHr->assignRole($staffRole);

        $this->staffIt = User::factory()->create(['name' => 'Staff IT', 'email' => 'staff.it@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->staffIt->assignRole($staffRole);

        $this->supervisorIt = User::factory()->create(['name' => 'Supervisor IT', 'email' => 'spv.it@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->supervisorIt->assignRole($spvRole);

        $this->bpdManager = User::factory()->create(['name' => 'Juniar HRD', 'email' => 'juniar.sync@confirmme.test', 'department' => 'Human Resources', 'position' => 'Supervisor HRD', 'is_active' => true]);
        $this->bpdManager->assignRole($spvRole);
        $this->bpdManager->givePermissionTo(['view-bpd-report', 'manage-bpd-report', 'export-bpd-report']);

        $this->finance = User::factory()->create(['name' => 'Finance Mgr', 'email' => 'finance.sync@confirmme.test', 'department' => 'Finance', 'is_active' => true]);
        $this->finance->assignRole($finRole);
    }

    public function test_bpd_ledger_template_bridges_approved_document_without_hardcoding(): void
    {
        $year = (int) date('Y');
        $budgetHr = Budget::create([
            'name' => 'Anggaran HR ' . $year,
            'code' => 'HR-' . $year,
            'department' => 'Human Resources',
            'fiscal_year' => $year,
            'total_amount' => 100000000,
            'used_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        // Custom code NOT named HR_UMBPD -> proves zero hardcoding
        $template = DocumentTemplate::create([
            'name' => 'Perjalanan Dinas Kustom',
            'code' => 'CUSTOM_DINAS_OP',
            'description' => 'Template dinas bertaut BPD',
            'approval_type' => 'only',
            'workflow' => ['role:finance'],
            'fields' => [
                'finance_sync_mode' => 'bpd_ledger',
                'dynamic_fields' => [
                    ['name' => 'kota_tujuan', 'label' => 'Kota Tujuan', 'type' => 'text', 'required' => true],
                    ['name' => 'tgl_berangkat', 'label' => 'Tanggal Berangkat', 'type' => 'date', 'required' => true],
                    ['name' => 'um_akomodasi', 'label' => 'Akomodasi Hotel', 'type' => 'number', 'required' => false],
                    ['name' => 'um_transport', 'label' => 'Transportasi', 'type' => 'number', 'required' => false],
                    ['name' => 'total_estimasi', 'label' => 'Total Estimasi', 'type' => 'number', 'auto_sum' => true, 'required' => false],
                ],
            ],
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $doc = Document::create([
            'document_number' => 'DOC-BPD-001',
            'title' => 'Dinas Operasional Surabaya',
            'description' => 'Rollout Server',
            'approval_type' => 'only',
            'priority' => 'normal',
            'status' => 'finance_review',
            'department' => 'IT',
            'template' => $template->code,
            'estimated_budget' => 6500000,
            'approved_budget' => null,
            'current_approver_id' => $this->finance->id,
            'user_id' => $this->staffIt->id,
            'metadata' => [
                'kota_tujuan' => 'Surabaya',
                'tgl_berangkat' => '2026-03-14',
                'um_akomodasi' => 4000000,
                'um_transport' => 2500000,
                'total_estimasi' => 6500000,
            ],
        ]);
        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->finance->id,
            'approver_role' => 'role:finance',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        // Finance Dashboard approval queue MUST show this 'only' document while pending Finance!
        $finDashPending = $this->actingAs($this->finance)->get(route('finance.dashboard'));
        $finDashPending->assertOk();
        $finDashPending->assertSee('DOC-BPD-001');
        $this->assertSame(1, $finDashPending->viewData('documentStats')['pending']);

        // Finance approves -> status = approved, does NOT commit Finance Budget (mode = bpd_ledger)
        $this->actingAs($this->finance)
            ->post(route('approvals.approve', $doc), ['comment' => 'Disetujui'])
            ->assertRedirect();

        $doc->refresh();
        $budgetHr->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertEquals(6500000.0, (float) $doc->approved_budget);
        $this->assertEquals(0.0, (float) $budgetHr->committed_budget);

        // Unauthorized Supervisor IT gets 403 on document bridge endpoint
        $this->actingAs($this->supervisorIt)
            ->post(route('reports.bpd.from-document', $doc), [])
            ->assertStatus(403);

        // Mas Juniar CAN view the approved bpd_ledger document even from IT dept & sees bridge button
        $this->actingAs($this->bpdManager)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('Catat ke Laporan BPD');

        // BPD index renders pending document bridge list & extracts 2 itemized suggestions
        $bpdPage = $this->actingAs($this->bpdManager)->get('/reports/bpd?mode=monthly&year=2026&month=3');
        $bpdPage->assertOk();
        $bpdPage->assertSee('DOC-BPD-001');
        $bpdPage->assertSee('Pengajuan BPD Siap Dicatat');
        $pending = $bpdPage->viewData('pendingBpdDocuments');
        $this->assertCount(1, $pending);
        $this->assertCount(2, $pending->first()['payload']['items']);

        // Mas Juniar records those extracted items into March 2026 BPD period
        $items = $pending->first()['payload']['items'];
        $this->actingAs($this->bpdManager)
            ->post(route('reports.bpd.from-document', $doc), [
                'year' => 2026,
                'month' => 3,
                'items' => array_map(fn ($r) => [...$r, 'include' => '1'], $items),
            ])
            ->assertRedirect();

        $this->assertSame(2, BpdExpense::where('document_id', $doc->id)->count());
        $period = BpdPeriod::where('year', 2026)->where('month', 3)->firstOrFail();
        $this->assertEquals(6500000.0, (float) $period->total_expense);

        // Pending list is now empty; document page shows Tercatat di BPD (2)
        $bpdAfter = $this->actingAs($this->bpdManager)->get('/reports/bpd?mode=monthly&year=2026&month=3');
        $bpdAfter->assertOk();
        $this->assertCount(0, $bpdAfter->viewData('pendingBpdDocuments'));
        $this->actingAs($this->bpdManager)->get(route('documents.show', $doc))
            ->assertOk()
            ->assertSee('Tercatat di BPD');

        // Finance Dashboard shows read-only BPD overview cleanly
        $finDashOverview = $this->actingAs($this->finance)->get(route('finance.dashboard'));
        $finDashOverview->assertOk();
        $this->assertEquals(6500000.0, (float) $finDashOverview->viewData('bpdOverview')['total_expense']);

        // ReconcileBudgets leaves HR Budget untouched for bpd_ledger docs
        Artisan::call('budgets:reconcile', ['--apply' => true]);
        $this->assertEquals(0.0, (float) $budgetHr->fresh()->used_amount);
        $this->assertEquals(0.0, (float) $budgetHr->fresh()->committed_budget);
    }

    public function test_bpd_topup_budget_sync_is_idempotent_and_rbac_enforced(): void
    {
        $year = (int) date('Y');
        $budget = Budget::create([
            'name' => 'Anggaran HR ' . $year,
            'code' => 'HR-' . $year,
            'department' => 'Human Resources',
            'fiscal_year' => $year,
            'total_amount' => 300000000,
            'used_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        // Mas Juniar without manage-budget CANNOT link a topup to Finance Budget (403)
        $this->actingAs($this->bpdManager)->post('/reports/bpd/topups', [
            'year' => $year,
            'month' => 4,
            'topup_date' => "{$year}-04-05",
            'amount' => '20.000.000',
            'description' => 'Top-up ilegal budget',
            'budget_id' => $budget->id,
        ])->assertStatus(403);
        $this->assertEquals(0.0, (float) $budget->fresh()->used_amount);

        // Finance Manager with both manage-bpd-report + manage-budget CAN link top-up to Finance Budget
        $this->finance->givePermissionTo(['view-bpd-report', 'manage-bpd-report']);

        $this->actingAs($this->finance)->post('/reports/bpd/topups', [
            'year' => $year,
            'month' => 4,
            'topup_date' => "{$year}-04-05",
            'amount' => '20.000.000',
            'description' => 'Transfer Kas BPD April',
            'budget_id' => $budget->id,
        ])->assertRedirect();

        $topup = BpdTopup::firstOrFail();
        $this->assertEquals(20000000.0, (float) $topup->synced_budget_amount);
        $this->assertEquals(20000000.0, (float) $budget->fresh()->used_amount);

        // Update top-up amount down to 15,000,000 -> Budget.used_amount adjusts cleanly to 15M
        $this->actingAs($this->finance)->put(route('reports.bpd.topups.update', $topup), [
            'topup_date' => "{$year}-04-05",
            'amount' => '15.000.000',
            'description' => 'Transfer Kas BPD April Koreksi',
            'budget_id' => $budget->id,
        ])->assertRedirect();

        $this->assertEquals(15000000.0, (float) $budget->fresh()->used_amount);
        $this->assertEquals(15000000.0, (float) $topup->fresh()->synced_budget_amount);

        // Mas Juniar without manage-budget cannot unlink/re-link budget_id
        $this->actingAs($this->bpdManager)->put(route('reports.bpd.topups.update', $topup), [
            'topup_date' => "{$year}-04-05",
            'amount' => '15.000.000',
            'description' => 'Coba ubah tautan budget',
            'budget_id' => '',
        ])->assertStatus(403);

        // Global budget reconciliation preserves BPD synced used_amount
        Artisan::call('budgets:reconcile', ['--apply' => true]);
        $this->assertEquals(15000000.0, (float) $budget->fresh()->used_amount);

        // Delete top-up -> Budget.used_amount returns cleanly to 0
        $this->actingAs($this->finance)->delete(route('reports.bpd.topups.destroy', $topup))->assertRedirect();
        $this->assertEquals(0.0, (float) $budget->fresh()->used_amount);
    }

    public function test_budget_commit_only_template_budget_code_resolution_and_disbursement(): void
    {
        $year = (int) date('Y');
        $budgetHr = Budget::create([
            'name' => 'Anggaran HR ' . $year,
            'code' => 'HR-' . $year,
            'department' => 'Human Resources',
            'fiscal_year' => $year,
            'total_amount' => 100000000,
            'used_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        // Admin saves a budget_commit 'only' template dynamically via Admin TemplateController
        $this->actingAs($this->admin)->post(route('admin.templates.store'), [
            'name' => 'Pengajuan Event & Sponsorship',
            'code' => 'EVENT_BIAYA',
            'description' => 'Biaya kegiatan langsung ke Budget Finance',
            'approval_type' => 'only',
            'is_active' => '1',
            'workflow' => ['role:finance'],
            'fields' => [
                'finance_sync_mode' => 'budget_commit',
                'pdf_layout' => 'auto',
            ],
        ])->assertRedirect(route('admin.templates.index'));

        $tpl = DocumentTemplate::where('code', 'EVENT_BIAYA')->firstOrFail();
        $this->assertSame('budget_commit', $tpl->getFinanceSyncMode());

        // Requester dept is 'HR' (alias to 'Human Resources' in Department table!)
        $doc = Document::create([
            'document_number' => 'DOC-EVT-001',
            'title' => 'Gathering Karyawan HR',
            'description' => 'Acara tahunan',
            'approval_type' => 'only',
            'priority' => 'normal',
            'status' => 'finance_review',
            'department' => 'HR',
            'template' => 'EVENT_BIAYA',
            'estimated_budget' => 12000000,
            'current_approver_id' => $this->finance->id,
            'user_id' => $this->staffHr->id,
        ]);
        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->finance->id,
            'approver_role' => 'role:finance',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        // Approve -> commits HR-2026 via department alias matching
        $this->actingAs($this->finance)->post(route('approvals.approve', $doc), ['comment' => 'OK'])->assertRedirect();
        $doc->refresh();
        $budgetHr->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertEquals(12000000.0, (float) $budgetHr->committed_budget);

        // Finance Dashboard shows pending non-PO disbursement card and missing-budget alert for IT/Finance/Sales
        $finDash = $this->actingAs($this->finance)->get(route('finance.dashboard'));
        $finDash->assertOk();
        $finDash->assertSee('Realisasi Dana Non-PO');
        $finDash->assertSee('DOC-EVT-001');
        $finDash->assertSee('Departemen belum memiliki anggaran aktif');

        // Reconcile keeps committed_budget intact while approved
        Artisan::call('budgets:reconcile', ['--apply' => true]);
        $this->assertEquals(12000000.0, (float) $budgetHr->fresh()->committed_budget);

        // Finance realizes disbursement -> moves committed -> used & doc becomes paid
        $this->actingAs($this->finance)->post(route('finance.documents.disburse', $doc))->assertRedirect();
        $doc->refresh();
        $budgetHr->refresh();
        $this->assertSame('paid', $doc->status);
        $this->assertEquals(0.0, (float) $budgetHr->committed_budget);
        $this->assertEquals(12000000.0, (float) $budgetHr->used_amount);

        // Reconcile preserves realized used_amount on paid budget_commit document
        Artisan::call('budgets:reconcile', ['--apply' => true]);
        $this->assertEquals(0.0, (float) $budgetHr->fresh()->committed_budget);
        $this->assertEquals(12000000.0, (float) $budgetHr->fresh()->used_amount);

        // Re-running disburse on already-paid doc does not double charge
        $this->actingAs($this->finance)->post(route('finance.documents.disburse', $doc))->assertSessionHas('error');
        $this->assertEquals(12000000.0, (float) $budgetHr->fresh()->used_amount);
    }

    public function test_direct_invoice_payment_and_cancel_do_not_erode_unrelated_po_committed_budget_plus_guards(): void
    {
        $year = (int) date('Y');
        $budgetIt = Budget::create([
            'name' => 'Anggaran IT ' . $year,
            'code' => 'IT-' . $year,
            'department' => 'IT',
            'fiscal_year' => $year,
            'total_amount' => 50000000,
            'used_amount' => 0,
            'committed_budget' => 30000000, // From an active PO in IT
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        // Standalone direct invoice (approval_type = 'invoice', NO PO)
        $invDoc = Document::create([
            'document_number' => 'DOC-INV-DIR-01',
            'title' => 'Tagihan Cloud Bulanan',
            'approval_type' => 'invoice',
            'status' => 'approved',
            'department' => 'IT',
            'estimated_budget' => 5000000,
            'approved_budget' => 5000000,
            'approved_at' => now(),
            'user_id' => $this->finance->id,
        ]);

        $this->actingAs($this->finance)->post(route('finance.invoices.store'), [
            'document_id' => $invDoc->id,
            'vendor_name' => 'PT Cloud Nusantara',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 5000000,
            'tax_amount' => 0,
        ])->assertRedirect();

        $invoice = Invoice::where('document_id', $invDoc->id)->firstOrFail();

        // Duplicate store on same invoice document must be blocked
        $this->actingAs($this->finance)->post(route('finance.invoices.store'), [
            'document_id' => $invDoc->id,
            'vendor_name' => 'PT Cloud Nusantara',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 5000000,
            'tax_amount' => 0,
        ])->assertSessionHas('error');
        $this->assertSame(1, Invoice::where('document_id', $invDoc->id)->count());

        // Pay direct invoice -> IT used_amount becomes 5M, committed_budget STAYS 30M!
        $this->actingAs($this->finance)->post(route('finance.invoices.payment', $invoice))->assertRedirect();
        $budgetIt->refresh();
        $this->assertEquals(5000000.0, (float) $budgetIt->used_amount);
        $this->assertEquals(30000000.0, (float) $budgetIt->committed_budget);

        // Cancelling another unpaid direct invoice in IT does NOT reduce committed_budget (30M stays untouched)
        $invDoc2 = Document::create([
            'document_number' => 'DOC-INV-DIR-02',
            'title' => 'Tagihan Salah Input',
            'approval_type' => 'invoice',
            'status' => 'approved',
            'department' => 'IT',
            'estimated_budget' => 2000000,
            'approved_budget' => 2000000,
            'user_id' => $this->finance->id,
        ]);
        $inv2 = Invoice::create([
            'document_id' => $invDoc2->id,
            'vendor_name' => 'PT Vendor B',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 2000000,
            'tax_amount' => 0,
            'total_amount' => 2000000,
            'paid_amount' => 0,
            'status' => 'issued',
            'created_by' => $this->finance->id,
        ]);
        $this->actingAs($this->finance)->post(route('finance.invoices.cancel', $inv2), [
            'cancellation_reason' => 'Invoice duplikat',
        ])->assertRedirect();
        $this->assertEquals(30000000.0, (float) $budgetIt->fresh()->committed_budget);

        // Over-budget PO + budget_code lookup + double-PO guard + LoanFundSetting sync
        $poBudget = Budget::create([
            'name' => 'Anggaran Proyek Khusus',
            'code' => 'PRJ-IT-99',
            'department' => 'Sales',
            'fiscal_year' => $year,
            'total_amount' => 5000000,
            'used_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);

        $overDoc = Document::create([
            'document_number' => 'DOC-PO-OVER-01',
            'title' => 'Pengadaan Darurat',
            'approval_type' => 'po',
            'status' => 'supervisor_review',
            'department' => 'IT',
            'estimated_budget' => 8000000,
            'metadata' => ['budget_code' => 'PRJ-IT-99'],
            'current_approver_id' => $this->supervisorIt->id,
            'user_id' => $this->staffIt->id,
        ]);
        DocumentApproval::create([
            'document_id' => $overDoc->id,
            'approver_id' => $this->supervisorIt->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        // Approval resolves budget_code PRJ-IT-99 and records over-budget commitment instead of silent 0
        $this->actingAs($this->supervisorIt)->post(route('approvals.approve', $overDoc))->assertRedirect();
        $this->assertEquals(8000000.0, (float) $poBudget->fresh()->committed_budget);

        // Double submit PO creation -> blocked on second attempt
        $poPayload = [
            'document_id' => $overDoc->id,
            'vendor_name' => 'PT Darurat Tekno',
            'order_date' => now()->toDateString(),
            'tax_amount' => 0,
            'items' => [['item_name' => 'Server', 'quantity' => 1, 'unit' => 'unit', 'unit_price' => 8000000]],
        ];
        $this->actingAs($this->finance)->post(route('finance.po.store'), $poPayload)->assertRedirect();
        $this->actingAs($this->finance)->post(route('finance.po.store'), $poPayload)->assertSessionHas('error');
        $this->assertSame(1, PurchaseOrder::where('document_id', $overDoc->id)->count());

        // LoanFundSetting sync across approve -> disburse -> repay
        $fund = LoanFundSetting::create([
            'fiscal_year' => $year,
            'total_fund' => 50000000,
            'used_fund' => 0,
            'reserved_fund' => 0,
            'max_loan_per_employee' => 20000000,
            'max_installment_months' => 12,
            'is_active' => true,
        ]);

        $loanDoc = Document::create([
            'document_number' => 'DOC-LOAN-SYNC',
            'title' => 'Pinjaman Pendidikan',
            'approval_type' => 'loan',
            'status' => 'supervisor_review',
            'department' => 'IT',
            'estimated_budget' => 10000000,
            'metadata' => ['installment_months' => 4],
            'current_approver_id' => $this->supervisorIt->id,
            'user_id' => $this->staffIt->id,
        ]);
        DocumentApproval::create([
            'document_id' => $loanDoc->id,
            'approver_id' => $this->supervisorIt->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'pending',
        ]);

        $this->actingAs($this->supervisorIt)->post(route('approvals.approve', $loanDoc))->assertRedirect();
        $this->assertEquals(10000000.0, (float) $fund->fresh()->reserved_fund);

        $loan = EmployeeLoan::where('document_id', $loanDoc->id)->firstOrFail();
        $this->actingAs($this->finance)->post(route('finance.loans.disburse', $loan))->assertRedirect();
        $fund->refresh();
        $this->assertEquals(0.0, (float) $fund->reserved_fund);
        $this->assertEquals(10000000.0, (float) $fund->used_fund);

        $this->actingAs($this->finance)->post(route('finance.loans.repayment', $loan), [
            'amount' => 2500000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'salary_deduction',
        ])->assertRedirect();
        $this->assertEquals(7500000.0, (float) $fund->fresh()->used_fund);
    }

    public function test_admin_user_and_role_forms_render_cleanly_with_correct_labels(): void
    {
        Permission::firstOrCreate(['name' => 'manage-roles', 'guard_name' => 'web']);
        $this->admin->givePermissionTo('manage-roles');

        $createResp = $this->actingAs($this->admin)->get(route('admin.users.create'));
        $createResp->assertOk();
        $createResp->assertSee('Simpan');
        $createResp->assertDontSee('Menyimpan');

        $editUserResp = $this->actingAs($this->admin)->get(route('admin.users.edit', $this->bpdManager));
        $editUserResp->assertOk();
        $editUserResp->assertSee('Simpan Perubahan');
        $editUserResp->assertDontSee('Menyimpan');
        $editUserResp->assertSee('Izin Tambahan Khusus User');
        $editUserResp->assertSee('xl:grid-cols-3');

        $rolesResp = $this->actingAs($this->admin)->get(route('admin.roles.index'));
        $rolesResp->assertOk();
        $rolesResp->assertDontSee('bg-amber-100');
        $rolesResp->assertDontSee('bg-blue-100');

        $spvRole = Role::findByName('supervisor', 'web');
        $editRoleResp = $this->actingAs($this->admin)->get(route('admin.roles.edit', $spvRole));
        $editRoleResp->assertOk();
        $editRoleResp->assertSee('Simpan Konfigurasi');
        $editRoleResp->assertDontSee('bg-amber-100');
        $editRoleResp->assertDontSee('bg-blue-100');
    }

    private function createFullSyncSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('employee_id')->nullable();
            $table->string('department')->nullable();
            $table->string('division')->nullable();
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->boolean('is_active')->default(true);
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

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('system_features', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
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

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->string('approval_type')->default('only');
            $table->json('fields')->nullable();
            $table->json('workflow')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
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

        Schema::create('document_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->string('filename');
            $table->string('original_filename')->nullable();
            $table->string('file_path');
            $table->string('file_type')->nullable();
            $table->integer('file_size')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('user_id');
            $table->text('comment');
            $table->boolean('is_internal')->default(false);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->softDeletes();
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

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('url')->nullable();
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

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_loan_id');
            $table->integer('installment_number')->default(1);
            $table->decimal('amount', 15, 2);
            $table->date('payment_date')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('proof_file')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_fund_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('fiscal_year')->unique();
            $table->decimal('total_fund', 15, 2)->default(0);
            $table->decimal('used_fund', 15, 2)->default(0);
            $table->decimal('reserved_fund', 15, 2)->default(0);
            $table->decimal('max_loan_per_employee', 15, 2)->default(0);
            $table->integer('max_installment_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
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
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('bpd_topups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bpd_period_id');
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('budget_id')->nullable();
            $table->decimal('synced_budget_amount', 15, 2)->default(0);
            $table->date('topup_date');
            $table->decimal('amount', 15, 2);
            $table->string('description', 255);
            $table->text('notes')->nullable();
            $table->string('attachment_path', 500)->nullable();
            $table->string('attachment_original_name', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bpd_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bpd_period_id');
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('source_key', 64)->nullable();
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
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
}
