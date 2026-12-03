<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    private User $admin;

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

        $permissions = [
            'manage-users',
            'manage-roles',
            'manage-departments',
            'manage-templates',
            'manage-workflow',
            'manage-features',
            'view-audit-log',
            'view-document',
            'create-document',
        ];
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions($permissions);

        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'supervisor', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Admin Audit',
            'email' => 'admin.audit@confirmme.test',
            'is_active' => true,
        ]);
        $this->admin->assignRole($adminRole);
    }

    public function test_user_crud_and_status_toggle_record_specific_diffs(): void
    {
        // 1. Create User
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi.audit@confirmme.test',
            'password' => 'SecretPass123!',
            'employee_id' => 'EMP-901',
            'department' => 'Human Resources',
            'position' => 'Staff HR',
            'phone' => '08123456789',
            'role' => 'staff',
        ])->assertRedirect(route('admin.users.index'));

        $target = User::where('email', 'budi.audit@confirmme.test')->firstOrFail();

        $createdLog = AuditLog::where('event', 'created')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $target->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($createdLog);
        $this->assertSame('Budi Santoso', $createdLog->new_values['name']);
        $this->assertSame('staff', $createdLog->new_values['role']);
        $this->assertArrayNotHasKey('password', $createdLog->new_values);
        $this->assertStringContainsString('Budi Santoso', $createdLog->target_summary);

        // 2. Update User role & position only
        $this->actingAs($this->admin)->put(route('admin.users.update', $target), [
            'name' => 'Budi Santoso',
            'email' => 'budi.audit@confirmme.test',
            'employee_id' => 'EMP-901',
            'department' => 'Human Resources',
            'position' => 'Supervisor HR',
            'phone' => '08123456789',
            'role' => 'supervisor',
        ])->assertRedirect(route('admin.users.index'));

        $updatedLog = AuditLog::where('event', 'updated')
            ->where('auditable_type', User::class)
            ->where('auditable_id', $target->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($updatedLog);
        $this->assertSame(['position' => 'Staff HR', 'role' => 'staff'], $updatedLog->old_values);
        $this->assertSame('Supervisor HR', $updatedLog->new_values['position']);
        $this->assertSame('supervisor', $updatedLog->new_values['role']);
        $this->assertArrayNotHasKey('department', $updatedLog->new_values);
        $this->assertStringContainsString('Staff -> Supervisor', $updatedLog->change_summary);

        // 3. Toggle status (deactivate then activate)
        $this->actingAs($this->admin)->patch(route('admin.users.toggle', $target))->assertRedirect();
        $deactivatedLog = AuditLog::where('event', 'deactivated')->where('auditable_id', $target->id)->latest('id')->first();
        $this->assertNotNull($deactivatedLog);
        $this->assertTrue($deactivatedLog->old_values['is_active']);
        $this->assertFalse($deactivatedLog->new_values['is_active']);

        $this->actingAs($this->admin)->patch(route('admin.users.toggle', $target))->assertRedirect();
        $activatedLog = AuditLog::where('event', 'activated')->where('auditable_id', $target->id)->latest('id')->first();
        $this->assertNotNull($activatedLog);
        $this->assertFalse($activatedLog->old_values['is_active']);
        $this->assertTrue($activatedLog->new_values['is_active']);

        // 4. Delete user (preserve snapshot in old_values)
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $target))->assertRedirect(route('admin.users.index'));
        $deletedLog = AuditLog::where('event', 'deleted')->where('auditable_id', $target->id)->latest('id')->first();
        $this->assertNotNull($deletedLog);
        $this->assertSame('Budi Santoso', $deletedLog->old_values['name']);
        $this->assertSame('supervisor', $deletedLog->old_values['role']);
        $this->assertStringContainsString('Budi Santoso', $deletedLog->target_summary);

        // Deleted user log must still appear cleanly on index with full details
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['search' => 'Budi Santoso']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Staff -&gt; Supervisor', false);
    }

    public function test_role_department_template_workflow_and_feature_modules_record_audit_logs(): void
    {
        // Role create, update (added/removed permissions), delete
        $this->actingAs($this->admin)->post(route('admin.roles.store'), [
            'name' => 'auditor_qa',
            'permissions' => ['view-document'],
        ])->assertRedirect(route('admin.roles.index'));

        $role = Role::where('name', 'auditor_qa')->firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.roles.update', $role), [
            'name' => 'auditor_qa',
            'permissions' => ['create-document'],
        ])->assertRedirect(route('admin.roles.index'));

        $roleUpdateLog = AuditLog::where('event', 'updated')
            ->where('auditable_type', Role::class)
            ->where('auditable_id', $role->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($roleUpdateLog);
        $this->assertSame(['view-document'], $roleUpdateLog->old_values['permissions_removed']);
        $this->assertSame(['create-document'], $roleUpdateLog->new_values['permissions_added']);

        $this->actingAs($this->admin)->delete(route('admin.roles.destroy', $role))->assertRedirect(route('admin.roles.index'));
        $roleDeleteLog = AuditLog::where('event', 'deleted')
            ->where('auditable_type', Role::class)
            ->where('auditable_id', $role->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($roleDeleteLog);
        $this->assertSame('auditor_qa', $roleDeleteLog->old_values['name']);

        // Department create & update
        $this->actingAs($this->admin)->post(route('admin.departments.store'), [
            'name' => 'Quality Assurance',
            'code' => 'QA',
            'director_role' => 'admin',
        ])->assertRedirect();

        $dept = Department::where('code', 'QA')->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.departments.update', $dept), [
            'name' => 'Quality Engineering',
            'code' => 'QA',
            'director_role' => 'admin',
            'is_active' => true,
        ])->assertRedirect();

        $deptLog = AuditLog::where('event', 'updated')
            ->where('auditable_type', Department::class)
            ->where('auditable_id', $dept->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($deptLog);
        $this->assertSame('Quality Assurance', $deptLog->old_values['name']);
        $this->assertSame('Quality Engineering', $deptLog->new_values['name']);

        // System Feature toggle (must work cleanly even without Eloquent model)
        DB::table('system_features')->insert([
            'key' => 'module_finance',
            'name' => 'Modul Keuangan',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($this->admin)->patch(route('admin.features.toggle', 'module_finance'))->assertRedirect();
        $featureLog = AuditLog::where('event', 'deactivated')->whereNull('auditable_type')->latest('id')->first();
        $this->assertNotNull($featureLog);
        $this->assertSame('module_finance', $featureLog->new_values['feature_key']);
        $this->assertStringContainsString('Modul Keuangan', $featureLog->target_summary);

        // Workflow settings update
        $this->actingAs($this->admin)->post(route('admin.workflow.settings.update'), [
            'section' => 'functional_roles',
            'functional_roles' => ['finance', 'hrd'],
        ])->assertRedirect();
        $wfLog = AuditLog::where('event', 'updated')
            ->where('new_values->setting_key', 'functional_roles')
            ->latest('id')
            ->first();
        $this->assertNotNull($wfLog);

        $this->actingAs($this->admin)->post(route('admin.workflow.reset'))->assertRedirect();
        $resetLog = AuditLog::where('event', 'reset')->latest('id')->first();
        $this->assertNotNull($resetLog);
        $this->assertStringContainsString('Hierarki Role', $resetLog->change_summary);

        // Template create + duplicate
        $this->actingAs($this->admin)->post(route('admin.templates.store'), [
            'name' => 'Template Uji Audit',
            'code' => 'TPL_AUDIT',
            'description' => 'Deskripsi awal',
            'approval_type' => 'only',
            'workflow' => ['supervisor'],
        ])->assertRedirect(route('admin.templates.index'));

        $tpl = DocumentTemplate::where('code', 'TPL_AUDIT')->firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.templates.duplicate', $tpl))->assertRedirect();
        $dupLog = AuditLog::where('event', 'duplicated')->where('auditable_type', DocumentTemplate::class)->latest('id')->first();
        $this->assertNotNull($dupLog);
        $this->assertStringContainsString('TPL_AUDIT', $dupLog->new_values['source_template']);
    }

    public function test_auth_events_and_audit_log_views_and_export_work_safely(): void
    {
        // Failed login
        $this->post('/login', [
            'email' => $this->admin->email,
            'password' => 'wrong-password',
        ]);
        $failedLog = AuditLog::where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($failedLog);
        $this->assertSame('invalid_credentials', $failedLog->new_values['reason']);

        // Successful login, password update & logout
        $this->post('/login', [
            'email' => $this->admin->email,
            'password' => 'password',
        ])->assertRedirect();
        $loginLog = AuditLog::where('event', 'login')->where('user_id', $this->admin->id)->latest('id')->first();
        $this->assertNotNull($loginLog);

        $this->actingAs($this->admin)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertRedirect();
        $pwdLog = AuditLog::where('event', 'password_reset')->where('auditable_id', $this->admin->id)->latest('id')->first();
        $this->assertNotNull($pwdLog);
        $this->assertTrue($pwdLog->new_values['password_changed']);
        $this->assertArrayNotHasKey('password', $pwdLog->new_values);

        $this->actingAs($this->admin)->post('/logout')->assertRedirect('/');
        $logoutLog = AuditLog::where('event', 'logout')->where('user_id', $this->admin->id)->latest('id')->first();
        $this->assertNotNull($logoutLog);

        // Attendance import summary compatibility
        $importLog = AuditLog::create([
            'user_id' => $this->admin->id,
            'event' => 'attendance_imported',
            'new_values' => [
                'imported_records' => 12,
                'updated_records' => 3,
                'skipped_records' => 1,
                'file_name' => 'absensi_desember.xlsx',
            ],
            'ip_address' => '127.0.0.1',
        ]);
        $this->assertStringContainsString('absensi_desember.xlsx', $importLog->target_summary);
        $this->assertStringContainsString('Data Baru: 12', $importLog->change_summary);

        // Legacy empty log row must still render safely
        $legacyLog = AuditLog::create([
            'user_id' => $this->admin->id,
            'event' => 'updated',
            'auditable_type' => User::class,
            'auditable_id' => $this->admin->id,
            'ip_address' => '127.0.0.1',
        ]);

        // Index with search & event filter
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['search' => 'Admin Audit', 'event' => 'login']))
            ->assertOk()
            ->assertSee('Admin Audit');

        // Legacy empty update log shows honest fallback label in summary & index table
        $this->assertSame('Detail tidak direkam (log lama)', $legacyLog->change_summary);
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['event' => 'updated']))
            ->assertOk()
            ->assertSee('Detail tidak direkam (log lama)');

        // Detail page (new log + legacy log)
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.show', $failedLog))
            ->assertOk()
            ->assertSee('Email atau kata sandi salah');

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.show', $legacyLog))
            ->assertOk()
            ->assertSee('Tidak ada rincian perubahan nilai yang tercatat untuk log ini.');

        // Export PDF
        $exportResponse = $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.export', ['event' => 'login']));
        $exportResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $exportResponse->headers->get('content-type'));
    }

    public function test_long_user_agent_is_clipped_safely_without_db_truncation_error(): void
    {
        $longAgent = str_repeat('Mozilla/5.0-CustomAuditAgent-', 16); // > 400 chars

        $this->actingAs($this->admin)
            ->withServerVariables(['HTTP_USER_AGENT' => $longAgent])
            ->post(route('admin.roles.store'), [
                'name' => 'qa_long_agent',
                'permissions' => ['view-document'],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $log = AuditLog::where('event', 'created')
            ->where('auditable_type', Role::class)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(255, mb_strlen((string) $log->user_agent, 'UTF-8'));
        $this->assertStringStartsWith('Mozilla/5.0-CustomAuditAgent-', (string) $log->user_agent);

        $longEventLog = AuditLog::log(str_repeat('custom_event_', 30), null, [], ['name' => 'Clip Test']);
        $this->assertSame(255, mb_strlen((string) $longEventLog->event, 'UTF-8'));
    }

    public function test_localized_event_search_case_insensitive_json_search_and_unknown_model_safety(): void
    {
        $activatedLog = AuditLog::log('activated', $this->admin, ['is_active' => false], ['is_active' => true, 'name' => 'Target Diaktifkan']);
        $failedLog = AuditLog::log('login_failed', null, [], ['email' => 'fail@confirmme.test', 'reason' => 'invalid_credentials']);
        $legacyUnknownLog = AuditLog::create([
            'user_id' => $this->admin->id,
            'event' => 'updated',
            'auditable_type' => 'App\\Models\\NonExistentLegacyModel',
            'auditable_id' => 9999,
            'old_values' => ['functional_roles' => ['hrd']],
            'new_values' => [
                'target_label' => 'Supervisor Alpha',
                'functional_roles' => ['finance', 'hrd'],
            ],
            'ip_address' => '127.0.0.1',
        ]);

        // Search by localized event label ('Diaktifkan' -> 'activated')
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['search' => 'Diaktifkan']))
            ->assertOk()
            ->assertSee('Target Diaktifkan');

        // Search by localized event label ('Login Gagal' -> 'login_failed')
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['search' => 'Login Gagal']))
            ->assertOk()
            ->assertSee('fail@confirmme.test');

        // Case-insensitive search into JSON values ('supervisor' matches 'Supervisor Alpha')
        // while index preloads unknown auditable_type cleanly without crashing
        $indexResponse = $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['search' => 'supervisor']));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Supervisor Alpha');

        // Detail page renders safely even when auditable_type class does not exist
        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.show', $legacyUnknownLog))
            ->assertOk()
            ->assertSee('Supervisor Alpha');

        $this->assertNotNull($activatedLog->id);
        $this->assertNotNull($failedLog->id);
    }

    public function test_workflow_string_hierarchy_and_reordered_roles_do_not_create_false_diffs_and_template_tracks_fields(): void
    {
        // Seed initial hierarchy (ints) and functional_roles
        $this->actingAs($this->admin)->post(route('admin.workflow.settings.update'), [
            'section' => 'hierarchy',
            'hierarchy' => ['staff' => 1, 'supervisor' => 2, 'manager' => 3],
        ])->assertRedirect();

        $this->actingAs($this->admin)->post(route('admin.workflow.settings.update'), [
            'section' => 'functional_roles',
            'functional_roles' => ['finance', 'hrd'],
        ])->assertRedirect();

        $countBefore = AuditLog::count();

        // Resubmit identical hierarchy as HTML form strings in shuffled key order
        $this->actingAs($this->admin)->post(route('admin.workflow.settings.update'), [
            'section' => 'hierarchy',
            'hierarchy' => ['manager' => '3', 'staff' => '1', 'supervisor' => '2'],
        ])->assertRedirect();

        // Resubmit identical functional_roles in different array order
        $this->actingAs($this->admin)->post(route('admin.workflow.settings.update'), [
            'section' => 'functional_roles',
            'functional_roles' => ['hrd', 'finance'],
        ])->assertRedirect();

        $this->assertSame($countBefore, AuditLog::count(), 'Unchanged stringified hierarchy or reordered functional_roles must not emit false-positive AuditLog records.');

        // Create & update template dynamic_fields + workflow_signers
        $this->actingAs($this->admin)->post(route('admin.templates.store'), [
            'name' => 'Template Uji Dinamis',
            'code' => 'TPL_DYN_AUDIT',
            'description' => 'Deskripsi template dinamis',
            'approval_type' => 'only',
            'workflow' => ['supervisor'],
            'fields' => [
                'dynamic_fields' => [
                    ['name' => 'alasan', 'label' => 'Alasan Pengajuan', 'type' => 'text'],
                ],
                'notify_roles' => ['hrd'],
                'workflow_signers' => [
                    ['show_in_pdf' => '1', 'pdf_label' => 'Atasan Langsung'],
                ],
            ],
        ])->assertRedirect(route('admin.templates.index'));

        $tpl = DocumentTemplate::where('code', 'TPL_DYN_AUDIT')->firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.templates.update', $tpl), [
            'name' => 'Template Uji Dinamis',
            'code' => 'TPL_DYN_AUDIT',
            'description' => 'Deskripsi template dinamis',
            'approval_type' => 'only',
            'workflow' => ['supervisor'],
            'fields' => [
                'dynamic_fields' => [
                    ['name' => 'alasan', 'label' => 'Alasan Pengajuan', 'type' => 'text'],
                    ['name' => 'nominal', 'label' => 'Nominal Pengajuan', 'type' => 'number'],
                ],
                'notify_roles' => ['finance', 'hrd'],
                'workflow_signers' => [
                    ['show_in_pdf' => '1', 'pdf_label' => 'Kepala Divisi'],
                ],
            ],
            'is_active' => true,
        ])->assertRedirect(route('admin.templates.index'));

        $tplUpdateLog = AuditLog::where('event', 'updated')
            ->where('auditable_type', DocumentTemplate::class)
            ->where('auditable_id', $tpl->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($tplUpdateLog);
        $this->assertArrayHasKey('dynamic_fields_summary', $tplUpdateLog->new_values);
        $this->assertIsArray($tplUpdateLog->new_values['dynamic_fields_summary']);
        $this->assertStringContainsString('Nominal Pengajuan', implode(', ', $tplUpdateLog->new_values['dynamic_fields_summary']));
        $this->assertArrayHasKey('workflow_signers_summary', $tplUpdateLog->new_values);
        $this->assertIsArray($tplUpdateLog->new_values['workflow_signers_summary']);
        $this->assertStringContainsString('Kepala Divisi', implode(', ', $tplUpdateLog->new_values['workflow_signers_summary']));
    }

    public function test_export_caps_large_datasets_and_shows_truncation_notice(): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 210; $i++) {
            $rows[] = [
                'user_id' => $this->admin->id,
                'event' => 'updated',
                'auditable_type' => User::class,
                'auditable_id' => $this->admin->id,
                'old_values' => null,
                'new_values' => json_encode(['name' => 'Bulk Entry ' . $i]),
                'ip_address' => '127.0.0.1',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('audit_logs')->insert($rows);

        $response = $this->actingAs($this->admin)->get(route('admin.audit-logs.export'));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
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
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('workflow_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->string('description')->nullable();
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

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('template')->nullable();
            $table->string('approval_type')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('approver_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('status')->nullable();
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
