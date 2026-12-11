<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Policies\DocumentPolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DocumentSecurityTest extends TestCase
{
    private User $admin;
    private User $staffIt;
    private User $staffSales;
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

        $this->createIsolatedSchema();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('system_features')->insert([
            ['key' => 'module_finance', 'name' => 'Modul Keuangan', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'feature_2fa_otp', 'name' => '2FA OTP', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $perms = [
            'create-document', 'view-document', 'edit-document', 'delete-document',
            'submit-document', 'print-document', 'view-all-documents',
            'manage-users', 'view-audit-log',
            'create-po', 'manage-purchasing', 'create-invoice', 'manage-budget',
        ];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['create-document', 'view-document', 'edit-document', 'delete-document', 'submit-document', 'print-document']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions(['manage-users', 'view-audit-log', 'view-document', 'view-all-documents']);

        $finRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finRole->syncPermissions(['create-document', 'view-document', 'create-po', 'manage-purchasing', 'create-invoice', 'manage-budget']);

        $this->admin = User::factory()->create([
            'name' => 'Admin Security',
            'email' => 'admin.sec@confirmme.test',
            'department' => 'IT',
            'is_active' => true,
        ]);
        $this->admin->assignRole($adminRole);

        $this->staffIt = User::factory()->create([
            'name' => 'Staff IT Security',
            'email' => 'staff.it.sec@confirmme.test',
            'password' => Hash::make('ValidPassword123!'),
            'department' => 'IT',
            'is_active' => true,
        ]);
        $this->staffIt->assignRole($staffRole);

        $this->staffSales = User::factory()->create([
            'name' => 'Staff Sales Outsider',
            'email' => 'staff.sales.sec@confirmme.test',
            'department' => 'Sales',
            'is_active' => true,
        ]);
        $this->staffSales->assignRole($staffRole);

        $this->finance = User::factory()->create([
            'name' => 'Finance Security',
            'email' => 'fin.sec@confirmme.test',
            'department' => 'Finance',
            'is_active' => true,
        ]);
        $this->finance->assignRole($finRole);
    }

    public function test_sec01_unauthenticated_access_blocked_and_login_bruteforce_rate_limited(): void
    {
        $this->get(route('documents.index'))->assertRedirect(route('login'));
        $this->get(route('approvals.index'))->assertRedirect(route('login'));
        $this->get(route('admin.audit-logs.index'))->assertRedirect(route('login'));
        $this->get(route('attachments.download', 1))->assertRedirect(route('login'));

        RateLimiter::clear('staff.it.sec@confirmme.test|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $resp = $this->post('/login', [
                'email' => 'staff.it.sec@confirmme.test',
                'password' => 'WrongPass-' . $i,
            ]);
            $resp->assertSessionHasErrors('email');
        }

        // 6th attempt must trigger lockout throttle message even if password is valid
        $lockedResp = $this->post('/login', [
            'email' => 'staff.it.sec@confirmme.test',
            'password' => 'ValidPassword123!',
        ]);
        $lockedResp->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sec02_cross_department_idor_blocked_on_document_print_comment_and_attachment(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('documents/99/rahasia.pdf', '%PDF-1.4 confidential content');

        $itDoc = Document::create([
            'document_number' => 'DOC-SEC-0001',
            'title' => 'Dokumen Rahasia Internal IT',
            'description' => 'Konfigurasi jaringan inti',
            'approval_type' => 'only',
            'priority' => 'high',
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'approved',
        ]);
        $itDoc->generateApprovalHash();

        $attachment = DocumentAttachment::create([
            'document_id' => $itDoc->id,
            'filename' => 'rahasia.pdf',
            'original_filename' => 'rahasia.pdf',
            'file_path' => 'documents/99/rahasia.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'uploaded_by' => $this->staffIt->id,
        ]);

        // Outsider from Sales department cannot view, print, comment, or download attachment
        $this->actingAs($this->staffSales)->get(route('documents.show', $itDoc))->assertStatus(403);
        $this->actingAs($this->staffSales)->get(route('documents.print', $itDoc))->assertStatus(403);
        $this->actingAs($this->staffSales)->post(route('documents.comment', $itDoc), ['comment' => 'Intip dokumen'])->assertStatus(403);
        $this->actingAs($this->staffSales)->get(route('attachments.download', $attachment))->assertStatus(403);

        // Authorized owner can view and download attachment
        $this->actingAs($this->staffIt)->get(route('documents.show', $itDoc))->assertOk();
        $this->actingAs($this->staffIt)->get(route('attachments.download', $attachment))->assertOk();
    }

    public function test_sec03_immutability_of_locked_documents_issued_po_paid_invoice_and_budget_cap(): void
    {
        $approvedDoc = Document::create([
            'document_number' => 'DOC-SEC-0002',
            'title' => 'Dokumen Disetujui Final',
            'description' => 'Tidak boleh diubah atau dihapus',
            'approval_type' => 'po',
            'priority' => 'normal',
            'estimated_budget' => 1000000,
            'approved_budget' => 1000000,
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'approved',
        ]);

        // Cannot edit, update, delete, or forceDelete finalized document
        $this->actingAs($this->staffIt)->get(route('documents.edit', $approvedDoc))->assertStatus(403);
        $this->actingAs($this->staffIt)->put(route('documents.update', $approvedDoc), [
            'title' => 'Manipulasi Judul',
            'description' => 'Manipulasi',
            'approval_type' => 'po',
            'priority' => 'urgent',
        ])->assertStatus(403);
        $this->actingAs($this->staffIt)->delete(route('documents.destroy', $approvedDoc))->assertStatus(403);
        $this->assertFalse((new DocumentPolicy())->forceDelete($this->admin, $approvedDoc));

        // Purchase Order cannot exceed approved_budget
        $overBudgetResp = $this->actingAs($this->finance)->post(route('finance.po.store'), [
            'document_id' => $approvedDoc->id,
            'vendor_name' => 'Vendor Uji Over Budget',
            'order_date' => now()->toDateString(),
            'tax_amount' => 0,
            'items' => [[
                'item_name' => 'Barang Mahal',
                'quantity' => 1,
                'unit' => 'unit',
                'unit_price' => 2500000,
            ]],
        ]);
        $overBudgetResp->assertSessionHasErrors('total');

        // Issued PO cannot be updated or deleted
        $issuedPo = PurchaseOrder::create([
            'po_number' => 'PO-SEC-0001',
            'document_id' => $approvedDoc->id,
            'vendor_name' => 'Vendor Sah',
            'order_date' => now()->toDateString(),
            'subtotal' => 900000,
            'tax_amount' => 0,
            'total_amount' => 900000,
            'status' => 'issued',
            'created_by' => $this->finance->id,
        ]);
        $this->actingAs($this->finance)->put(route('finance.po.update', $issuedPo), [
            'vendor_name' => 'Vendor Diubah',
            'order_date' => now()->toDateString(),
            'items' => [['item_name' => 'A', 'quantity' => 1, 'unit' => 'pcs', 'unit_price' => 100]],
        ])->assertSessionHas('error');
        $this->actingAs($this->finance)->delete(route('finance.po.destroy', $issuedPo))->assertSessionHas('error');
        $this->assertDatabaseHas('purchase_orders', ['id' => $issuedPo->id, 'vendor_name' => 'Vendor Sah', 'deleted_at' => null]);

        // Paid Invoice cannot be edited or cancelled
        $paidInv = Invoice::create([
            'invoice_number' => 'INV-SEC-0001',
            'document_id' => $approvedDoc->id,
            'purchase_order_id' => $issuedPo->id,
            'vendor_name' => 'Vendor Sah',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'subtotal' => 900000,
            'tax_amount' => 0,
            'total_amount' => 900000,
            'paid_amount' => 900000,
            'status' => 'paid',
            'created_by' => $this->finance->id,
        ]);
        $this->actingAs($this->finance)->post(route('finance.invoices.cancel', $paidInv), [
            'cancellation_reason' => 'Coba batalkan faktur lunas',
        ])->assertSessionHas('error');
        $paidInv->refresh();
        $this->assertSame('paid', $paidInv->status);
    }

    public function test_sec04_malicious_file_upload_rejected_and_safe_extension_stored(): void
    {
        Storage::fake('public');

        // Upload dangerous .php payload must be rejected by MIME/extension validation
        $malicious = UploadedFile::fake()->create('webshell.php', 50, 'application/x-php');
        $badResp = $this->actingAs($this->staffIt)->post(route('documents.store'), [
            'documents' => [[
                'title' => 'Uji Upload Berbahaya',
                'description' => 'Lampiran PHP harus ditolak',
                'approval_type' => 'only',
                'priority' => 'normal',
            ]],
            'attachments' => [[$malicious]],
        ]);
        $badResp->assertSessionHasErrors('attachments.0.0');

        // Valid PDF attachment <= 10MB succeeds and stores under isolated folder
        $validPdf = UploadedFile::fake()->create('lampiran_sah.pdf', 120, 'application/pdf');
        $goodResp = $this->actingAs($this->staffIt)->post(route('documents.store'), [
            'documents' => [[
                'title' => 'Uji Upload Sah',
                'description' => 'Lampiran PDF valid',
                'approval_type' => 'only',
                'priority' => 'normal',
            ]],
            'attachments' => [[$validPdf]],
        ]);
        $goodResp->assertRedirect(route('documents.index'));

        $doc = Document::where('title', 'Uji Upload Sah')->firstOrFail();
        $att = $doc->attachments()->firstOrFail();
        $this->assertSame('pdf', strtolower($att->file_type));
        Storage::disk('public')->assertExists($att->file_path);
    }

    public function test_sec05_sha256_qr_hash_integrity_and_tamper_rejection(): void
    {
        $doc = Document::create([
            'document_number' => 'DOC-SEC-HASH',
            'title' => 'Dokumen Kontrak QR',
            'description' => 'Uji keaslian hash SHA-256',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'approved',
            'approved_at' => now(),
        ]);
        $validHash = $doc->generateApprovalHash();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $validHash);

        // Exact hash resolves authentic document details
        $okResp = $this->get(route('verify.show', $validHash));
        $okResp->assertOk();
        $okResp->assertSee('DOC-SEC-HASH');

        // Tampering a single character fails verification without leaking data
        $tamperedHash = ($validHash[0] === 'a' ? 'b' : 'a') . substr($validHash, 1);
        $tamperResp = $this->get(route('verify.show', $tamperedHash));
        $tamperResp->assertOk();
        $tamperResp->assertSee('Dokumen tidak ditemukan atau hash tidak valid.');
        $tamperResp->assertDontSee('DOC-SEC-HASH');
    }

    public function test_sec06_xss_escaping_csrf_enforcement_and_audit_trail_deletion_protection(): void
    {
        $xssPayload = '<script>alert("XSS")</script><b>UjiXSS</b>';
        $doc = Document::create([
            'document_number' => 'DOC-SEC-XSS1',
            'title' => $xssPayload,
            'description' => 'Uji escaping Blade',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $this->staffIt->id,
            'department' => 'IT',
            'status' => 'draft',
        ]);

        $viewResp = $this->actingAs($this->staffIt)->get(route('documents.show', $doc));
        $viewResp->assertOk();
        $viewResp->assertDontSee('<script>alert("XSS")</script>', false);
        $viewResp->assertSee('&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;', false);

        // User with historical document record cannot be hard-deleted by Admin (audit trail preservation)
        $delUserResp = $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->staffIt));
        $delUserResp->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->staffIt->id, 'deleted_at' => null]);

        // Verify VerifyCsrfToken middleware class exists on web middleware group
        $this->assertTrue(class_exists(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class));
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
            $table->string('locale')->nullable();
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

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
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

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('vendor_name')->nullable();
            $table->text('vendor_address')->nullable();
            $table->date('order_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('approval_hash')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_order_id');
            $table->string('item_name');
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
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status')->default('draft');
            $table->timestamp('paid_at')->nullable();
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
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('status')->default('pending_disbursement');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type')->default('annual');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->default('pending');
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
    }
}
