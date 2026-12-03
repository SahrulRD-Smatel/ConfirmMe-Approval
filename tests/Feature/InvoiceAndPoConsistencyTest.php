<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvoiceAndPoConsistencyTest extends TestCase
{
    private User $financeUser;
    private Document $poDocument;
    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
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

        $perms = ['create-po', 'manage-purchasing', 'print-po', 'create-invoice', 'print-invoice', 'view-finance-documents'];
        foreach ($perms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $role = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $role->syncPermissions($perms);

        $this->financeUser = User::factory()->create([
            'name' => 'Fajar Finance',
            'email' => 'fajar.fin@confirmme.test',
            'is_active' => true,
        ]);
        $this->financeUser->assignRole($role);

        $this->poDocument = Document::create([
            'document_number' => 'DOC-202612-0041',
            'title' => 'Permintaan Pembelian Barang',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'approved',
            'estimated_budget' => 555000,
            'approved_budget' => 555000,
            'metadata' => [
                'vendor_name' => 'Toko sederhana',
                'subtotal' => 500000,
                'tax_amount' => 55000,
            ],
            'user_id' => $this->financeUser->id,
        ]);

        $this->po = PurchaseOrder::create([
            'po_number' => 'PO-202612-0003',
            'document_id' => $this->poDocument->id,
            'vendor_name' => 'Toko sederhana',
            'order_date' => now()->toDateString(),
            'subtotal' => 200000,
            'tax_amount' => 55000,
            'total_amount' => 255000,
            'status' => 'draft',
            'created_by' => $this->financeUser->id,
        ]);
        PurchaseOrderItem::create([
            'purchase_order_id' => $this->po->id,
            'item_name' => 'barang1',
            'quantity' => 4,
            'unit' => 'pcs',
            'unit_price' => 50000,
            'total_price' => 200000,
        ]);
    }

    public function test_invoice_effective_status_and_labels_are_consistent_across_web_and_pdf(): void
    {
        $issuedInv = Invoice::create([
            'invoice_number' => 'INV-202612-0003',
            'document_id' => $this->poDocument->id,
            'purchase_order_id' => $this->po->id,
            'vendor_name' => 'Toko sederhana',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 200000,
            'tax_amount' => 55000,
            'total_amount' => 255000,
            'paid_amount' => 0,
            'status' => 'issued',
            'created_by' => $this->financeUser->id,
        ]);

        $this->assertSame('issued', $issuedInv->effective_status);
        $this->assertSame('Menunggu Pembayaran', $issuedInv->status_label);
        $this->assertFalse($issuedInv->isOverdue());

        $showIssued = $this->actingAs($this->financeUser)->get(route('finance.invoices.show', $issuedInv));
        $showIssued->assertOk();
        $showIssued->assertSee('Menunggu Pembayaran');
        $showIssued->assertSee('MENUNGGU PEMBAYARAN');
        $showIssued->assertSee('Tandai Lunas');

        $pdfIssuedHtml = view('pdf.invoice', ['invoice' => $issuedInv->fresh(['document', 'purchaseOrder']), 'qrCode' => ''])->render();
        $this->assertStringContainsString('MENUNGGU PEMBAYARAN', $pdfIssuedHtml);
        $this->assertStringNotContainsString('>issued<', $pdfIssuedHtml);

        // Overdue when past due date and unpaid
        $issuedInv->update(['due_date' => now()->subDay()->toDateString()]);
        $issuedInv->refresh();
        $this->assertTrue($issuedInv->isOverdue());
        $this->assertSame('overdue', $issuedInv->effective_status);
        $this->assertSame('Jatuh Tempo', $issuedInv->status_label);

        // Cancelled stays Dibatalkan even when due_date is in the past and hides Tandai Lunas
        $issuedInv->update(['status' => 'cancelled']);
        $issuedInv->refresh();
        $this->assertFalse($issuedInv->isOverdue());
        $this->assertSame('cancelled', $issuedInv->effective_status);
        $this->assertSame('Dibatalkan', $issuedInv->status_label);

        $showCancelled = $this->actingAs($this->financeUser)->get(route('finance.invoices.show', $issuedInv));
        $showCancelled->assertOk();
        $showCancelled->assertSee('Dibatalkan');
        $showCancelled->assertSee('DIBATALKAN');
        $showCancelled->assertDontSee('Tandai Lunas');
        $showCancelled->assertDontSee('JATUH TEMPO');

        // Partial payment
        $partialInv = Invoice::create([
            'invoice_number' => 'INV-202612-0004',
            'document_id' => $this->poDocument->id,
            'vendor_name' => 'Toko sederhana',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'subtotal' => 200000,
            'tax_amount' => 22000,
            'total_amount' => 222000,
            'paid_amount' => 100000,
            'status' => 'partial',
            'created_by' => $this->financeUser->id,
        ]);
        $this->assertSame('Dibayar Sebagian', $partialInv->status_label);
        $this->actingAs($this->financeUser)->get(route('finance.invoices.show', $partialInv))
            ->assertOk()
            ->assertSee('DIBAYAR SEBAGIAN');

        // Paid invoice
        $partialInv->recordPayment(122000);
        $partialInv->refresh();
        $this->assertSame('paid', $partialInv->effective_status);
        $this->assertSame('Lunas', $partialInv->status_label);
        $pdfPaidHtml = view('pdf.invoice', ['invoice' => $partialInv->fresh(['document', 'purchaseOrder']), 'qrCode' => ''])->render();
        $this->assertStringContainsString('LUNAS', $pdfPaidHtml);

        // Index filter matches real ENUM values instead of invalid "sent"
        $indexResponse = $this->actingAs($this->financeUser)->get(route('finance.invoices.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('value="issued"', false);
        $indexResponse->assertSee('value="cancelled"', false);
        $indexResponse->assertDontSee('value="sent"', false);
    }

    public function test_po_create_and_edit_views_render_ppn_recalc_and_mismatch_warnings(): void
    {
        $createRes = $this->actingAs($this->financeUser)->get(route('finance.po.create', ['document_id' => $this->poDocument->id]));
        $createRes->assertOk();
        $createRes->assertSee('Hitung PPN 11%');
        $createRes->assertSee('Sesuaikan PPN 11% dari Subtotal PO');
        $createRes->assertSee('Budget Disetujui');
        $createRes->assertSee('applyPpn11()');
        $createRes->assertSee('hasSubtotalMismatch()');

        $editRes = $this->actingAs($this->financeUser)->get(route('finance.po.edit', $this->po));
        $editRes->assertOk();
        $editRes->assertSee('Hitung PPN 11%');
        $editRes->assertSee('Sesuaikan PPN 11% dari Subtotal PO');
        $editRes->assertSee('Budget Disetujui');
        $editRes->assertSee('applyPpn11()');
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
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('department')->nullable();
            $table->string('template')->nullable();
            $table->json('metadata')->nullable();
            $table->string('approval_hash')->nullable();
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
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->boolean('show_in_pdf')->nullable();
            $table->string('pdf_label')->nullable();
            $table->timestamp('action_at')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('status')->default('pending');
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

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->string('approval_type')->nullable();
            $table->json('fields')->nullable();
            $table->json('workflow')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
