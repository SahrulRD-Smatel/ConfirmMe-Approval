<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RbacAccessControlTest extends TestCase
{
    private User $admin;
    private User $staff;
    private User $supervisor;
    private User $manager;
    private User $purchasing;
    private User $finance;
    private User $direktur;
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
            'workflow.email_notifications.enabled' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('FIELD', function ($needle, ...$haystack) {
            $idx = array_search($needle, $haystack, true);
            return $idx === false ? count($haystack) + 1 : $idx;
        }, -1);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('system_features')->insert([
            ['key' => 'feature_2fa_otp', 'name' => '2FA OTP', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_finance', 'name' => 'Modul Keuangan', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_hris', 'name' => 'Modul HRIS', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'module_loan', 'name' => 'Pinjaman Karyawan', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $permissions = [
            'create-document', 'view-document', 'view-all-documents', 'view-department-documents',
            'view-finance-documents', 'edit-document', 'delete-document', 'submit-document',
            'approve-document', 'reject-document', 'print-document', 'use-2fa-authenticator',
            'manage-budget', 'create-po', 'create-invoice', 'manage-purchasing', 'print-po', 'print-invoice',
            'manage-users', 'manage-roles', 'manage-workflow', 'manage-templates', 'manage-features',
            'manage-departments', 'view-audit-log', 'view-reports', 'export-reports',
            'menu-bulk-approval', 'menu-executive-dashboard', 'menu-my-leaves', 'menu-my-loans',
            'menu-team-documents', 'menu-archive', 'manage-attendance', 'view-attendance',
        ];
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([
            'manage-users', 'manage-roles', 'manage-workflow', 'manage-templates',
            'manage-features', 'manage-departments', 'view-audit-log',
            'view-document', 'view-all-documents', 'view-reports', 'export-reports', 'menu-archive',
        ]);

        $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staffRole->syncPermissions(['create-document', 'view-document', 'edit-document', 'delete-document', 'submit-document', 'menu-my-leaves', 'menu-my-loans']);

        $spvRole = Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);
        $spvRole->syncPermissions(['create-document', 'view-document', 'view-department-documents', 'edit-document', 'submit-document', 'approve-document', 'reject-document', 'view-reports', 'menu-bulk-approval', 'menu-team-documents']);

        $mgrRole = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $mgrRole->syncPermissions(['create-document', 'view-document', 'view-department-documents', 'approve-document', 'reject-document', 'print-document', 'view-reports', 'menu-bulk-approval', 'menu-team-documents']);

        $purchRole = Role::firstOrCreate(['name' => 'purchasing', 'guard_name' => 'web']);
        $purchRole->syncPermissions(['create-document', 'view-document', 'approve-document', 'reject-document', 'create-po', 'manage-purchasing', 'print-po', 'view-finance-documents']);

        $finRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finRole->syncPermissions(['create-document', 'view-document', 'view-finance-documents', 'approve-document', 'reject-document', 'manage-budget', 'create-po', 'create-invoice', 'print-po', 'print-invoice', 'view-reports', 'export-reports']);

        $dirRole = Role::firstOrCreate(['name' => 'direktur_it', 'guard_name' => 'web']);
        $dirRole->syncPermissions(['create-document', 'view-all-documents', 'approve-document', 'reject-document', 'print-document', 'view-reports', 'use-2fa-authenticator']);

        $presdirRole = Role::firstOrCreate(['name' => 'presiden_direktur', 'guard_name' => 'web']);
        $presdirRole->syncPermissions(['create-document', 'view-all-documents', 'approve-document', 'reject-document', 'print-document', 'menu-executive-dashboard', 'view-reports', 'export-reports', 'use-2fa-authenticator']);

        $this->admin = User::factory()->create(['name' => 'Admin RBAC', 'email' => 'admin.rbac@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->admin->assignRole($adminRole);

        $this->staff = User::factory()->create(['name' => 'Staff RBAC', 'email' => 'staff.rbac@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->staff->assignRole($staffRole);

        $this->supervisor = User::factory()->create(['name' => 'SPV RBAC', 'email' => 'spv.rbac@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->supervisor->assignRole($spvRole);

        $this->manager = User::factory()->create(['name' => 'Mgr RBAC', 'email' => 'mgr.rbac@confirmme.test', 'department' => 'IT', 'is_active' => true]);
        $this->manager->assignRole($mgrRole);

        $this->purchasing = User::factory()->create(['name' => 'Purch RBAC', 'email' => 'purch.rbac@confirmme.test', 'department' => 'Procurement', 'is_active' => true]);
        $this->purchasing->assignRole($purchRole);

        $this->finance = User::factory()->create(['name' => 'Fin RBAC', 'email' => 'fin.rbac@confirmme.test', 'department' => 'Finance', 'is_active' => true]);
        $this->finance->assignRole($finRole);

        $this->direktur = User::factory()->create(['name' => 'Dir RBAC', 'email' => 'dir.rbac@confirmme.test', 'department' => 'IT', 'position' => 'Direktur IT', 'is_active' => true]);
        $this->direktur->assignRole($dirRole);

        $this->presdir = User::factory()->create(['name' => 'Presdir RBAC', 'email' => 'presdir.rbac@confirmme.test', 'department' => 'Executive', 'position' => 'Presiden Direktur', 'is_active' => true]);
        $this->presdir->assignRole($presdirRole);
    }

    public function test_rbac01_unassigned_role_redirected_and_deactivated_user_force_logged_out(): void
    {
        $noRoleUser = User::factory()->create(['name' => 'Pending User', 'email' => 'pending@confirmme.test', 'is_active' => true]);

        $this->actingAs($noRoleUser)->get(route('dashboard'))->assertRedirect(route('account.pending'));
        $this->actingAs($noRoleUser)->get(route('documents.index'))->assertRedirect(route('account.pending'));
        $this->actingAs($noRoleUser)->get(route('profile.edit'))->assertOk();

        // Active user deactivated mid-session is force-logged-out on next protected request
        $target = User::factory()->create(['name' => 'Active User', 'email' => 'active.sess@confirmme.test', 'is_active' => true]);
        $target->assignRole('staff');

        $this->actingAs($target)->get(route('documents.index'))->assertOk();
        $target->update(['is_active' => false]);

        $this->actingAs($target)->get(route('documents.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_rbac02_staff_least_privilege_boundaries(): void
    {
        $this->actingAs($this->staff)->get(route('documents.index'))->assertOk();
        $this->actingAs($this->staff)->get(route('documents.create'))->assertOk();

        $forbiddenRoutes = [
            route('approvals.bulk'),
            route('reports.index'),
            route('finance.dashboard'),
            route('executive.dashboard'),
            route('admin.users.index'),
            route('admin.roles.index'),
            route('admin.workflow.index'),
            route('admin.templates.index'),
            route('admin.features.index'),
            route('admin.departments.index'),
            route('admin.audit-logs.index'),
        ];

        foreach ($forbiddenRoutes as $url) {
            $this->actingAs($this->staff)->get($url)->assertStatus(403);
        }
    }

    public function test_rbac03_cross_functional_role_segregation_admin_purchasing_finance_presdir(): void
    {
        // Admin controls system configuration, blocked from Executive and Finance operational pages
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.audit-logs.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('executive.dashboard'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('finance.dashboard'))->assertStatus(403);

        // Purchasing can access PO creation, blocked from Budget and Invoice creation
        $this->actingAs($this->purchasing)->get(route('finance.po.create'))->assertOk();
        $this->actingAs($this->purchasing)->get(route('finance.budgets.index'))->assertStatus(403);
        $this->actingAs($this->purchasing)->get(route('finance.invoices.create'))->assertStatus(403);

        // Finance can manage budgets/invoices, blocked from Admin and Executive panels
        $this->actingAs($this->finance)->get(route('finance.budgets.index'))->assertOk();
        $this->actingAs($this->finance)->get(route('finance.invoices.index'))->assertOk();
        $this->actingAs($this->finance)->get(route('admin.users.index'))->assertStatus(403);
        $this->actingAs($this->finance)->get(route('executive.dashboard'))->assertStatus(403);

        // Presiden Direktur accesses Executive Dashboard, blocked from Admin configuration
        $this->actingAs($this->presdir)->get(route('executive.dashboard'))->assertOk();
        $this->actingAs($this->presdir)->get(route('admin.templates.index'))->assertStatus(403);
    }

    public function test_rbac04_step_approver_enforced_and_executive_bulk_approve_blocked(): void
    {
        $doc = Document::create([
            'document_number' => 'DOC-RBAC-0001',
            'title' => 'Uji Step Authorization',
            'description' => 'Step 1 adalah Supervisor, bukan Manager atau Staff',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $this->staff->id,
            'department' => 'IT',
            'status' => 'supervisor_review',
            'current_approver_id' => $this->supervisor->id,
        ]);

        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->supervisor->id,
            'approver_role' => 'supervisor',
            'approval_order' => 1,
            'status' => 'pending',
        ]);
        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->manager->id,
            'approver_role' => 'manager',
            'approval_order' => 2,
            'status' => 'pending',
        ]);

        // Manager (Step 2) cannot bypass Step 1 Supervisor
        $this->actingAs($this->manager)->get(route('approvals.show', $doc))->assertStatus(403);
        $this->actingAs($this->manager)->post(route('approvals.approve', $doc))->assertStatus(403);

        // Staff (without approve-document) cannot access approval endpoint
        $this->actingAs($this->staff)->post(route('approvals.approve', $doc))->assertStatus(403);

        // Executive / TOTP user cannot approve via Bulk Approval (must do individual + 2FA)
        $dirDoc = Document::create([
            'document_number' => 'DOC-RBAC-0002',
            'title' => 'Uji Executive Bulk Block',
            'approval_type' => 'only',
            'priority' => 'normal',
            'user_id' => $this->staff->id,
            'department' => 'IT',
            'status' => 'director_review',
            'current_approver_id' => $this->direktur->id,
        ]);
        $this->direktur->givePermissionTo('menu-bulk-approval');
        $this->direktur->update([
            'two_factor_secret' => TotpService::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $bulkResp = $this->actingAs($this->direktur)->post(route('approvals.bulk.process'), [
            'document_ids' => [$dirDoc->id],
            'action' => 'approve',
        ]);
        $bulkResp->assertSessionHas('error');
        $dirDoc->refresh();
        $this->assertSame('director_review', $dirDoc->status);
    }

    public function test_rbac05_department_type_access_and_feature_toggle_gates(): void
    {
        DB::table('workflow_settings')->insert([
            'key' => 'type_access',
            'value' => json_encode([
                'only' => ['*'],
                'po' => ['Finance'],
                'invoice' => ['Finance'],
                'loan' => ['*'],
            ]),
            'description' => 'Akses tipe per departemen',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Staff in IT cannot submit a PO when type_access restricts PO to Finance & staff lacks create-po
        $this->actingAs($this->staff)->post(route('documents.store'), [
            'documents' => [[
                'title' => 'Percobaan Bypass Type Access PO',
                'description' => 'Harus ditolak oleh kebijakan departemen',
                'approval_type' => 'po',
                'priority' => 'normal',
            ]],
        ])->assertStatus(403);

        // Enabled HRIS/Loan features allow authorized access
        $this->actingAs($this->staff)->get(route('attendance.index'))->assertOk();
        $this->actingAs($this->staff)->get(route('leave-requests.index'))->assertOk();
        $this->actingAs($this->staff)->get(route('my-loans.index'))->assertOk();

        // Disabled features block both HTML and JSON with 403
        DB::table('system_features')->where('key', 'module_hris')->update(['is_active' => false]);
        DB::table('system_features')->where('key', 'module_loan')->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->actingAs($this->staff)->get(route('attendance.index'))->assertStatus(403);
        $this->actingAs($this->staff)->get(route('leave-requests.index'))->assertStatus(403);
        $this->actingAs($this->staff)->getJson(route('my-loans.index'))->assertStatus(403);
    }

    public function test_rbac06_dynamic_role_permission_update_takes_effect_immediately(): void
    {
        // Initially staff cannot access /reports
        $this->actingAs($this->staff)->get(route('reports.index'))->assertStatus(403);

        $staffRole = Role::where('name', 'staff')->firstOrFail();

        // Admin grants 'view-reports' dynamically through Admin Role Management
        $this->actingAs($this->admin)->put(route('admin.roles.update', $staffRole), [
            'name' => 'staff',
            'permissions' => ['create-document', 'view-document', 'view-reports'],
        ])->assertRedirect(route('admin.roles.index'));

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->staff->refresh();
        $this->actingAs($this->staff)->get(route('reports.index'))->assertOk();

        // Revoking permission immediately restores 403 restriction
        $this->actingAs($this->admin)->put(route('admin.roles.update', $staffRole), [
            'name' => 'staff',
            'permissions' => ['create-document', 'view-document'],
        ])->assertRedirect(route('admin.roles.index'));

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->staff->refresh();
        $this->actingAs($this->staff)->get(route('reports.index'))->assertStatus(403);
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

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('vendor_name')->nullable();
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_number')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->decimal('loan_amount', 15, 2)->default(0);
            $table->integer('installment_months')->default(12);
            $table->decimal('monthly_installment', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);
            $table->string('status')->default('pending_disbursement');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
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

        Schema::create('office_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 8)->default(0);
            $table->decimal('longitude', 11, 8)->default(0);
            $table->unsignedInteger('radius_meters')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->string('type');
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->string('location_name')->nullable();
            $table->unsignedBigInteger('office_location_id')->nullable();
            $table->string('photo')->nullable();
            $table->string('status')->default('on_time');
            $table->boolean('is_wfh')->default(false);
            $table->text('notes')->nullable();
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
    }
}
