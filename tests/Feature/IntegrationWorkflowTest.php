<?php

namespace Tests\Feature;

use App\Models\ApprovalLog;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentTemplate;
use App\Models\EmployeeLoan;
use App\Models\Invoice;
use App\Models\LoanRepayment;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\TotpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class IntegrationWorkflowTest extends TestCase
{
    private User $admin;
    private User $staffIt;
    private User $spvIt;
    private User $mgrIt;
    private User $dirIt;
    private User $purchasing;
    private User $finance;
    private User $dirFinance;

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

        $this->createIsolatedSchema();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('system_features')->insert([
            ['key' => 'feature_2fa_otp', 'name' => '2FA OTP', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_finance', 'name' => 'Modul Keuangan', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_hris', 'name' => 'Modul HRIS', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_loan', 'name' => 'Pinjaman Karyawan', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Department::create([
            'name' => 'IT',
            'code' => 'IT',
            'director_role' => 'direktur_it',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Department::create([
            'name' => 'Finance',
            'code' => 'FIN',
            'director_role' => 'direktur_finance',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $allPerms = [
            'create-document', 'view-document', 'view-all-documents', 'view-department-documents',
            'view-finance-documents', 'edit-document', 'delete-document', 'submit-document',
            'approve-document', 'reject-document', 'print-document', 'use-2fa-authenticator',
            'manage-budget', 'create-po', 'create-invoice', 'print-po', 'print-invoice',
            'manage-purchasing', 'manage-templates', 'manage-users', 'view-audit-log',
            'view-reports', 'export-reports', 'menu-my-loans',
        ];
        foreach ($allPerms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($allPerms);

        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['create-document', 'view-document', 'edit-document', 'delete-document', 'submit-document', 'print-document', 'menu-my-loans']);

        $spvRole = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $spvRole->syncPermissions(['create-document', 'view-document', 'view-department-documents', 'edit-document', 'submit-document', 'approve-document', 'reject-document', 'print-document']);

        $mgrRole = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $mgrRole->syncPermissions(['create-document', 'view-document', 'view-department-documents', 'approve-document', 'reject-document', 'print-document']);

        $dirItRole = Role::firstOrCreate(['name' => 'direktur_it', 'guard_name' => 'web']);
        $dirItRole->syncPermissions(['create-document', 'view-document', 'view-all-documents', 'approve-document', 'reject-document', 'print-document', 'use-2fa-authenticator']);

        $purchRole = Role::firstOrCreate(['name' => 'purchasing', 'guard_name' => 'web']);
        $purchRole->syncPermissions(['create-document', 'view-document', 'approve-document', 'reject-document', 'create-po', 'manage-purchasing', 'print-po', 'view-finance-documents']);

        $finRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finRole->syncPermissions(['create-document', 'view-document', 'view-finance-documents', 'approve-document', 'reject-document', 'manage-budget', 'create-po', 'create-invoice', 'print-po', 'print-invoice']);

        $dirFinRole = Role::firstOrCreate(['name' => 'direktur_finance', 'guard_name' => 'web']);
        $dirFinRole->syncPermissions(['create-document', 'view-all-documents', 'view-finance-documents', 'approve-document', 'reject-document', 'print-document', 'print-po', 'print-invoice', 'use-2fa-authenticator']);

        $this->admin = User::factory()->create(['name' => 'Admin Sistem', 'email' => 'admin.int@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->admin->assignRole($adminRole);

        $this->staffIt = User::factory()->create(['name' => 'Staff IT', 'email' => 'staff.it@confirmme.test', 'department' => 'IT', 'position' => 'Staff IT', 'employee_id' => 'IT-001', 'is_active' => true]);
        $this->staffIt->assignRole($staffRole);

        $this->spvIt = User::factory()->create(['name' => 'Supervisor IT', 'email' => 'spv.it@confirmme.test', 'department' => 'IT', 'position' => 'Supervisor IT', 'employee_id' => 'IT-002', 'is_active' => true]);
        $this->spvIt->assignRole($spvRole);

        $this->mgrIt = User::factory()->create(['name' => 'Manager IT', 'email' => 'mgr.it@confirmme.test', 'department' => 'IT', 'position' => 'Manager IT', 'employee_id' => 'IT-003', 'is_active' => true]);
        $this->mgrIt->assignRole($mgrRole);

        $this->dirIt = User::factory()->create(['name' => 'Direktur IT', 'email' => 'dir.it@confirmme.test', 'department' => 'IT', 'position' => 'Direktur IT', 'employee_id' => 'IT-004', 'is_active' => true]);
        $this->dirIt->assignRole($dirItRole);

        $this->purchasing = User::factory()->create(['name' => 'Purchasing Staff', 'email' => 'purch.int@confirmme.test', 'department' => 'Finance', 'position' => 'Purchasing', 'employee_id' => 'FIN-001', 'is_active' => true]);
        $this->purchasing->assignRole($purchRole);

        $this->finance = User::factory()->create(['name' => 'Finance Staff', 'email' => 'fin.int@confirmme.test', 'department' => 'Finance', 'position' => 'Finance', 'employee_id' => 'FIN-002', 'is_active' => true]);
        $this->finance->assignRole($finRole);

        $this->dirFinance = User::factory()->create(['name' => 'Direktur Finance', 'email' => 'dirfin.int@confirmme.test', 'department' => 'Finance', 'position' => 'Direktur Finance', 'employee_id' => 'FIN-003', 'is_active' => true]);
        $this->dirFinance->assignRole($dirFinRole);

        Budget::create([
            'name' => 'Anggaran Operasional IT',
            'code' => 'BUD-IT-' . date('Y'),
            'department' => 'IT',
            'fiscal_year' => (int) date('Y'),
            'total_amount' => 100000000,
            'used_amount' => 0,
            'reserved_amount' => 0,
            'committed_budget' => 0,
            'is_active' => true,
            'created_by' => $this->finance->id,
        ]);
    }

    public function test_it01_dynamic_submission_autosum_and_hybrid_routing_integration(): void
    {
        $template = DocumentTemplate::create([
            'name' => 'Pengajuan Pengadaan Hardware IT',
            'code' => 'IT_HW_INT',
            'description' => 'Template pengajuan barang dengan auto-sum dan hybrid approver',
            'approval_type' => 'po',
            'workflow' => ['hierarchy:atasan_langsung', 'role:purchasing', 'hierarchy:direktur'],
            'fields' => [
                'dynamic_fields' => [
                    [
                        'name' => 'daftar_barang',
                        'label' => 'Daftar Barang',
                        'type' => 'table',
                        'required' => true,
                    ],
                    [
                        'name' => 'total_estimasi',
                        'label' => 'Total Estimasi',
                        'type' => 'number',
                        'auto_sum' => true,
                    ],
                ],
                'notify_roles' => ['role:manager'],
                'workflow_signers' => [
                    ['show_in_pdf' => true, 'pdf_label' => 'Atasan Langsung', 'can_edit' => false],
                    ['show_in_pdf' => true, 'pdf_label' => 'Purchasing', 'can_edit' => true],
                    ['show_in_pdf' => true, 'pdf_label' => 'Direktur Divisi', 'can_edit' => false],
                ],
            ],
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->staffIt)->post(route('documents.store'), [
            'documents' => [[
                'title' => 'Pengadaan Laptop Workstation QA',
                'description' => 'Pengadaan 2 unit workstation untuk pengujian',
                'approval_type' => 'po',
                'po_category' => 'external',
                'priority' => 'high',
                'template' => $template->code,
                'metadata' => [
                    'daftar_barang' => [
                        ['nama_barang' => 'Laptop Pro', 'qty' => '2', 'harga_satuan' => '5000000'],
                        ['nama_barang' => 'Monitor 27 Inch', 'qty' => '1', 'harga_satuan' => '2500000'],
                    ],
                ],
            ]],
        ]);

        $response->assertRedirect(route('documents.index'));

        $doc = Document::where('title', 'Pengadaan Laptop Workstation QA')->firstOrFail();
        $this->assertMatchesRegularExpression('/^DOC-\d{6}-\d{4}$/', $doc->document_number);
        $this->assertSame(12500000.0, (float) $doc->estimated_budget);
        $this->assertSame(12500000.0, (float) ($doc->metadata['total_estimasi'] ?? 0));

        $approvals = $doc->approvals()->orderBy('approval_order')->get();
        $this->assertCount(3, $approvals);
        $this->assertSame($this->spvIt->id, $approvals[0]->approver_id);
        $this->assertSame('Atasan Langsung', $approvals[0]->pdf_label);
        $this->assertFalse((bool) $approvals[0]->can_edit);

        $this->assertSame($this->purchasing->id, $approvals[1]->approver_id);
        $this->assertSame('Purchasing', $approvals[1]->pdf_label);
        $this->assertTrue((bool) $approvals[1]->can_edit);

        $this->assertSame($this->dirIt->id, $approvals[2]->approver_id);
        $this->assertSame('Direktur Divisi', $approvals[2]->pdf_label);
        $this->assertSame($this->spvIt->id, $doc->current_approver_id);
        $this->assertSame('supervisor_review', $doc->status);
    }

    public function test_it02_multilevel_approval_with_2fa_qr_verification_and_notifications(): void
    {
        $totpSecret = TotpService::generateSecret();
        $this->dirIt->update([
            'two_factor_secret' => $totpSecret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['REC01-ALPHA'],
        ]);

        DocumentTemplate::create([
            'name' => 'Surat Tugas Integrasi',
            'code' => 'STPD_INT',
            'approval_type' => 'only',
            'workflow' => ['hierarchy:atasan_langsung', 'hierarchy:direktur'],
            'fields' => ['notify_roles' => ['role:manager']],
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $doc = Document::create([
            'title' => 'STPD Kunjungan Klien Jakarta',
            'description' => 'Koordinasi implementasi sistem',
            'approval_type' => 'only',
            'priority' => 'normal',
            'estimated_budget' => 3000000,
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'template' => 'STPD_INT',
            'status' => 'draft',
        ]);

        app(ApprovalWorkflowService::class)->initializeWorkflow($doc);
        $doc->refresh();
        $this->assertSame($this->spvIt->id, $doc->current_approver_id);

        // Step 1: Supervisor approves (non-2FA)
        $this->actingAs($this->spvIt)->post(route('approvals.approve', $doc), [
            'comment' => 'Disetujui tingkat supervisor',
        ])->assertRedirect(route('approvals.index'));

        $doc->refresh();
        $this->assertSame($this->dirIt->id, $doc->current_approver_id);
        $this->assertSame('director_review', $doc->status);

        // Step 2: Director triggers 2FA gate then completes verification via TOTP
        $this->actingAs($this->dirIt)->post(route('approvals.approve', $doc), [
            'comment' => 'Disetujui Direktur IT',
        ])->assertRedirect(route('2fa.show', $doc));

        $validOtp = TotpService::getCode($totpSecret);
        $this->actingAs($this->dirIt)->post(route('2fa.verify', $doc), [
            'otp' => $validOtp,
        ])->assertRedirect(route('approvals.index'));

        $doc->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertNull($doc->current_approver_id);
        $this->assertNotEmpty($doc->approval_hash);
        $this->assertSame(64, strlen($doc->approval_hash));

        // Verify ApprovalLog recorded actions
        $this->assertTrue(ApprovalLog::where('document_id', $doc->id)->where('action', 'approved')->count() >= 1);

        // Verify Notify user (Manager IT) received completion notification
        $this->assertGreaterThan(0, $this->mgrIt->notifications()->count());

        // Verify public QR route validates document & specific signer step
        $firstStep = $doc->approvals()->orderBy('approval_order')->first();
        $verifyResp = $this->get(route('verify.show', ['hash' => $doc->approval_hash, 'step' => $firstStep->id]));
        $verifyResp->assertOk();
        $verifyResp->assertSee($doc->document_number);
        $verifyResp->assertSee($this->dirIt->name);
    }

    public function test_it03_revision_edit_resubmit_and_rejection_termination_integration(): void
    {
        DocumentTemplate::create([
            'name' => 'Permintaan Revisi Integrasi',
            'code' => 'REV_INT',
            'approval_type' => 'only',
            'workflow' => ['role:supervisor', 'role:manager'],
            'fields' => [],
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $doc = Document::create([
            'title' => 'Pengajuan Alat Lab',
            'description' => 'Versi awal kurang lengkap',
            'approval_type' => 'only',
            'priority' => 'normal',
            'estimated_budget' => 1500000,
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'template' => 'REV_INT',
            'status' => 'draft',
        ]);

        app(ApprovalWorkflowService::class)->initializeWorkflow($doc);
        $doc->refresh();

        // Supervisor approves step 1 -> Manager IT gets step 2
        $this->actingAs($this->spvIt)->post(route('approvals.approve', $doc), ['comment' => 'OK SPV'])->assertRedirect();
        $doc->refresh();
        $this->assertSame($this->mgrIt->id, $doc->current_approver_id);

        // Manager IT requests revision
        $this->actingAs($this->mgrIt)->post(route('approvals.revise', $doc), [
            'comment' => 'Lengkapi spesifikasi teknis',
        ])->assertRedirect(route('approvals.index'));

        $doc->refresh();
        $this->assertSame('revision', $doc->status);
        $this->assertSame(1, $doc->revision_count);

        // Staff updates and resubmits -> approval restarts cleanly from Step 1 (Supervisor IT)
        $this->actingAs($this->staffIt)->put(route('documents.update', $doc), [
            'title' => 'Pengajuan Alat Lab (Revisi Lengkap)',
            'description' => 'Sudah dilengkapi spesifikasi CPU i7 & RAM 32GB',
            'approval_type' => 'only',
            'priority' => 'high',
        ])->assertRedirect(route('documents.show', $doc));

        $this->actingAs($this->staffIt)->post(route('documents.submit', $doc))
            ->assertRedirect(route('documents.show', $doc));

        $doc->refresh();
        $this->assertSame('supervisor_review', $doc->status);
        $this->assertSame($this->spvIt->id, $doc->current_approver_id);
        $this->assertSame(2, $doc->approvals()->where('status', 'pending')->count());

        // Supervisor rejects -> chain stops cleanly and document status becomes rejected
        $this->actingAs($this->spvIt)->post(route('approvals.reject', $doc), [
            'comment' => 'Anggaran ditunda ke kuartal depan',
        ])->assertRedirect(route('approvals.index'));

        $doc->refresh();
        $this->assertSame('rejected', $doc->status);
        $this->assertNull($doc->current_approver_id);
    }

    public function test_it04_procurement_to_finance_po_invoice_budget_and_pdf_integration(): void
    {
        $doc = Document::create([
            'title' => 'Pengadaan Server Staging',
            'description' => 'Server testing staging internal',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'priority' => 'normal',
            'estimated_budget' => 11100000,
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'draft',
        ]);

        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->spvIt->id,
            'approver_role' => 'role:supervisor',
            'approval_order' => 1,
            'status' => 'pending',
        ]);
        $doc->update(['current_approver_id' => $this->spvIt->id, 'status' => 'supervisor_review']);

        // Complete document approval -> commits budget
        $this->actingAs($this->spvIt)->post(route('approvals.approve', $doc), ['comment' => 'Setuju pengadaan'])
            ->assertRedirect(route('approvals.index'));

        $doc->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertSame(11100000.0, (float) $doc->approved_budget);

        $budget = Budget::where('department', 'IT')->firstOrFail();
        $this->assertSame(11100000.0, (float) $budget->committed_budget);

        // Finance creates PO from approved document
        $this->actingAs($this->finance)->post(route('finance.po.store'), [
            'document_id' => $doc->id,
            'vendor_name' => 'PT Mitra Hardware Indonesia',
            'vendor_address' => 'Jakarta Selatan',
            'vendor_phone' => '0215551234',
            'vendor_email' => 'vendor@mitra.test',
            'order_date' => now()->toDateString(),
            'expected_delivery_date' => now()->addDays(7)->toDateString(),
            'tax_amount' => '1100000',
            'terms_conditions' => 'Pembayaran Net 30 hari',
            'notes' => 'PO Integrasi TA',
            'items' => [[
                'item_name' => 'Server Rack Unit',
                'quantity' => 1,
                'unit' => 'unit',
                'unit_price' => 10000000,
            ]],
        ])->assertRedirect();

        $po = PurchaseOrder::where('document_id', $doc->id)->firstOrFail();
        $this->assertSame(11100000.0, (float) $po->total_amount);
        $this->assertSame('draft', $po->status);

        // Issue PO
        $this->actingAs($this->finance)->post(route('finance.po.issue', $po))->assertRedirect();
        $po->refresh();
        $this->assertSame('issued', $po->status);
        $this->assertNotEmpty($po->approval_hash);

        $budget->refresh();
        $this->assertSame(11100000.0, (float) $budget->committed_budget);

        // Generate Invoice from issued PO -> PO transitions to completed
        $this->actingAs($this->finance)->post(route('finance.invoices.from-po', $po))->assertRedirect();
        $po->refresh();
        $this->assertSame('completed', $po->status);

        $invoice = Invoice::where('purchase_order_id', $po->id)->firstOrFail();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame(11100000.0, (float) $invoice->total_amount);

        // Record full payment -> invoice becomes paid, document becomes paid, budget moves committed -> used
        $this->actingAs($this->finance)->post(route('finance.invoices.payment', $invoice), [
            'amount' => 11100000,
            'notes' => 'Pelunasan transfer bank',
        ])->assertRedirect();

        $invoice->refresh();
        $doc->refresh();
        $budget->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('paid', $doc->status);
        $this->assertSame(11100000.0, (float) $budget->used_amount);
        $this->assertSame(0.0, (float) $budget->committed_budget);

        // Verify Universal PDF + PO PDF + Invoice PDF all render valid binary PDF responses
        foreach ([
            route('documents.print', $doc),
            route('finance.po.print', $po),
            route('finance.invoices.print', $invoice),
        ] as $pdfRoute) {
            $pdfResp = $this->actingAs($this->dirFinance)->get($pdfRoute);
            $pdfResp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
        }
    }

    public function test_it05_admin_template_workflow_change_auto_rejects_pending_documents(): void
    {
        $template = DocumentTemplate::create([
            'name' => 'Template Izin Akses',
            'code' => 'IT_ACCESS_INT',
            'description' => 'Sebelum revisi workflow',
            'approval_type' => 'only',
            'workflow' => ['role:supervisor'],
            'fields' => [],
            'is_active' => true,
            'created_by' => $this->admin->id,
        ]);

        $pendingDoc = Document::create([
            'title' => 'Izin Akses VPN Pending',
            'description' => 'Menunggu supervisor',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'template' => $template->code,
            'status' => 'draft',
        ]);
        app(ApprovalWorkflowService::class)->initializeWorkflow($pendingDoc);
        $pendingDoc->refresh();
        $this->assertSame('supervisor_review', $pendingDoc->status);

        // Admin edits workflow chain -> pending docs using old chain must be rejected automatically
        $this->actingAs($this->admin)->put(route('admin.templates.update', $template), [
            'name' => 'Template Izin Akses',
            'code' => $template->code,
            'description' => 'Workflow diperbarui tambah Manager',
            'approval_type' => 'only',
            'workflow' => ['role:supervisor', 'role:manager'],
            'fields' => [],
            'is_active' => true,
        ])->assertRedirect(route('admin.templates.index'));

        $pendingDoc->refresh();
        $this->assertSame('rejected', $pendingDoc->status);
        $this->assertStringContainsString('diubah oleh Admin', (string) $pendingDoc->rejection_reason);
    }

    public function test_it06_employee_loan_approval_disbursement_and_repayment_sync(): void
    {
        $loanDoc = Document::create([
            'title' => 'Pinjaman Karyawan Operasional',
            'description' => 'Pinjaman dana darurat karyawan',
            'approval_type' => 'loan',
            'priority' => 'normal',
            'estimated_budget' => 6000000,
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'draft',
            'metadata' => [
                'loan_amount' => 6000000,
                'installment_count' => 6,
                'bank_name' => 'BCA',
                'bank_account_number' => '1234567890',
                'bank_account_name' => 'Staff IT',
            ],
        ]);

        DocumentApproval::create([
            'document_id' => $loanDoc->id,
            'approver_id' => $this->finance->id,
            'approver_role' => 'finance',
            'approval_order' => 1,
            'status' => 'pending',
        ]);
        $loanDoc->update(['current_approver_id' => $this->finance->id, 'status' => 'finance_review']);

        // Final approval triggers waiting_disbursement & EmployeeLoan creation
        $this->actingAs($this->finance)->post(route('approvals.approve', $loanDoc), [
            'comment' => 'Disetujui Finance',
        ])->assertRedirect(route('approvals.index'));

        $loanDoc->refresh();
        $this->assertSame('waiting_disbursement', $loanDoc->status);

        $loan = EmployeeLoan::where('document_id', $loanDoc->id)->firstOrFail();
        $this->assertSame(6000000.0, (float) $loan->loan_amount);
        $this->assertSame(1000000.0, (float) $loan->monthly_installment);
        $this->assertSame('pending_disbursement', $loan->status);

        // Finance disburses loan -> accessing document.show syncs status to disbursed
        $this->actingAs($this->finance)->post(route('finance.loans.disburse', $loan), [
            'notes' => 'Transfer cair ke rekening karyawan',
        ])->assertRedirect();

        $loan->refresh();
        $this->assertSame('disbursed', $loan->status);

        $this->actingAs($this->staffIt)->get(route('documents.show', $loanDoc))->assertOk();
        $loanDoc->refresh();
        $this->assertSame('disbursed', $loanDoc->status);

        // Record full repayment via controller -> marks loan paid_off and syncs document paid
        $this->actingAs($this->finance)->post(route('finance.loans.repayment', $loan), [
            'amount' => 6000000,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'transfer',
            'notes' => 'Pelunasan penuh',
        ])->assertRedirect();

        $loan->refresh();
        $this->assertSame('paid_off', $loan->status);
        $this->assertSame(0.0, (float) $loan->outstanding_amount);

        $this->actingAs($this->staffIt)->get(route('documents.show', $loanDoc))->assertOk();
        $loanDoc->refresh();
        $this->assertSame('paid', $loanDoc->status);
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
            $table->string('division')->nullable();
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('annual_leave_balance')->default(12);
            $table->integer('sick_leave_used')->default(0);
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('locale')->nullable();
            $table->string('otp_code')->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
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
            $table->string('key', 100)->unique();
            $table->json('value');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_chains', function (Blueprint $table) {
            $table->id();
            $table->string('approval_type', 50);
            $table->string('role', 50);
            $table->unsignedInteger('step_order');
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

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_number')->nullable()->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('approval_type')->default('only');
            $table->string('po_category')->nullable();
            $table->string('priority')->default('normal');
            $table->string('status')->default('draft');
            $table->decimal('estimated_budget', 15, 2)->nullable();
            $table->decimal('approved_budget', 15, 2)->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('department')->nullable();
            $table->string('template')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->text('revision_notes')->nullable();
            $table->unsignedInteger('revision_count')->default(0);
            $table->decimal('original_budget', 15, 2)->nullable();
            $table->unsignedBigInteger('revision_requested_by')->nullable();
            $table->timestamp('revision_requested_at')->nullable();
            $table->decimal('confirmed_amount', 15, 2)->nullable();
            $table->unsignedBigInteger('amount_changed_by')->nullable();
            $table->timestamp('amount_changed_at')->nullable();
            $table->string('approval_hash')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('approver_id');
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
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('document_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->string('filename');
            $table->string('original_filename');
            $table->string('file_path');
            $table->string('file_type');
            $table->unsignedBigInteger('file_size');
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamps();
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('user_id');
            $table->text('comment');
            $table->boolean('is_internal')->default(false);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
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
            $table->string('user_agent')->nullable();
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

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->string('department')->nullable();
            $table->integer('fiscal_year');
            $table->decimal('total_amount', 15, 2);
            $table->decimal('used_amount', 15, 2)->default(0);
            $table->decimal('reserved_amount', 15, 2)->default(0);
            $table->decimal('committed_budget', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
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
            $table->string('loan_number')->unique();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->decimal('loan_amount', 15, 2)->default(0);
            $table->integer('installment_months')->default(12);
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
            $table->integer('installment_number');
            $table->decimal('amount', 15, 2);
            $table->date('payment_date');
            $table->string('payment_method')->nullable();
            $table->string('proof_file')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('workflow');
            $table->string('target');
            $table->string('subject');
            $table->text('greeting');
            $table->text('body');
            $table->json('to_config')->nullable();
            $table->json('cc_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type')->default('annual');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('current_step')->default(1);
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
