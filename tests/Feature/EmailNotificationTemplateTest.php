<?php

namespace Tests\Feature;

use App\Mail\DocumentApprovalMail;
use App\Mail\LeaveRequestMail;
use App\Mail\NewUserRegisteredMail;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\EmailTemplate;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\EmailNotificationService;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EmailNotificationTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'mail.default' => 'array',
            'workflow.email_notifications.enabled' => true,
            'workflow.email_notifications.queue' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_seeder_and_migration_remove_hardcoded_kromo_semitro_names(): void
    {
        $this->seed(EmailTemplateSeeder::class);

        foreach (['EML-03', 'EML-04', 'EML-07', 'EML-09'] as $code) {
            $tpl = EmailTemplate::where('code', $code)->firstOrFail();
            $serialized = json_encode($tpl->toArray(), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('Kromo', (string) $serialized);
        }

        // Simulate a legacy DB still holding Bpk. Kromo Semitro and verify migration fixes it
        EmailTemplate::where('code', 'EML-04')->update([
            'body' => 'PO Anda telah disetujui final oleh **Bpk. Kromo Semitro**. Silakan cek lampiran untuk dokumen ber-QR Code.',
        ]);
        EmailTemplate::where('code', 'EML-03')->update([
            'greeting' => 'Yth. Bpk **Kromo Semitro** ,',
        ]);

        $migration = require database_path('migrations/2026_12_03_231500_remove_hardcoded_names_from_email_templates.php');
        $migration->up();

        $eml04 = EmailTemplate::where('code', 'EML-04')->firstOrFail();
        $eml03 = EmailTemplate::where('code', 'EML-03')->firstOrFail();

        $this->assertStringContainsString('{{prev_approver_name}}', $eml04->body);
        $this->assertStringNotContainsString('Kromo', $eml04->body);
        $this->assertStringContainsString('{{next_approver_name}}', $eml03->greeting);
        $this->assertStringNotContainsString('Kromo', $eml03->greeting);
    }

    public function test_completed_po_email_shows_actual_final_approver_bold_html_and_maroon_theme(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        $presdirRole = Role::firstOrCreate(['name' => 'presiden_direktur', 'guard_name' => 'web']);
        $requester = User::factory()->create([
            'name' => 'Marwan Kosasih',
            'email' => 'marwan@confirmme.test',
            'locale' => 'id',
            'is_active' => true,
        ]);
        $firstApprover = User::factory()->create([
            'name' => 'Nabilah',
            'email' => 'nabilah@confirmme.test',
            'is_active' => true,
        ]);
        $finalApprover = User::factory()->create([
            'name' => 'Fajar',
            'email' => 'fajar@confirmme.test',
            'is_active' => true,
        ]);
        $finalApprover->assignRole($presdirRole);

        $document = Document::create([
            'document_number' => 'DOC-202612-0042',
            'title' => 'Permintaan Pembelian Barang',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'priority' => 'normal',
            'status' => 'approved',
            'estimated_budget' => 555000,
            'approved_budget' => 555000,
            'user_id' => $requester->id,
        ]);

        DocumentApproval::create([
            'document_id' => $document->id,
            'approver_id' => $firstApprover->id,
            'approver_role' => 'user:' . $firstApprover->id,
            'approval_order' => 1,
            'status' => 'approved',
            'action_at' => now()->subMinutes(10),
        ]);
        DocumentApproval::create([
            'document_id' => $document->id,
            'approver_id' => $finalApprover->id,
            'approver_role' => 'user:' . $finalApprover->id,
            'approval_order' => 2,
            'status' => 'approved',
            'action_at' => now(),
        ]);

        app(EmailNotificationService::class)->sendApprovalNotification($document, 'completed');

        Mail::assertSent(DocumentApprovalMail::class, function (DocumentApprovalMail $mail) use ($requester) {
            $html = $mail->render();

            $this->assertTrue($mail->hasTo($requester->email));
            $this->assertStringContainsString('<strong>Fajar</strong>', $html);
            $this->assertStringNotContainsString('**Fajar**', $html);
            $this->assertStringNotContainsString('Kromo Semitro', $html);
            $this->assertStringContainsString('#82181a', $html);
            $this->assertStringNotContainsString('#1E40AF', $html);
            $this->assertStringNotContainsString('#3B82F6', $html);

            return true;
        });
    }

    public function test_otp_leave_and_new_user_emails_use_confirmme_maroon_palette(): void
    {
        $admin = User::factory()->create(['name' => 'Admin ConfirmMe', 'email' => 'admin@confirmme.test']);
        $staff = User::factory()->create(['name' => 'Karyawan Uji', 'email' => 'staff@confirmme.test', 'department' => 'IT']);
        $doc = Document::create([
            'document_number' => 'DOC-202612-0099',
            'title' => 'Pengajuan Uji Warna',
            'approval_type' => 'only',
            'status' => 'presiden_review',
            'estimated_budget' => 500000,
            'user_id' => $staff->id,
        ]);

        $otpHtml = view('emails.otp', [
            'user' => $admin,
            'otp' => '635315',
            'document' => $doc,
        ])->render();
        $this->assertStringContainsString('#82181a', $otpHtml);
        $this->assertStringNotContainsString('#1E40AF', $otpHtml);
        $this->assertStringNotContainsString('#FEF3C7', $otpHtml);

        $leaveRequest = LeaveRequest::create([
            'user_id' => $staff->id,
            'type' => 'annual',
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Keperluan keluarga',
            'status' => 'pending_hr',
        ]);
        $leaveMail = new LeaveRequestMail($leaveRequest, 'tier1_approved', $staff, $admin);
        $leaveHtml = $leaveMail->render();
        $this->assertStringContainsString('#82181a', $leaveHtml);
        $this->assertStringNotContainsString('#1E40AF', $leaveHtml);
        $this->assertStringNotContainsString('ℹ️', $leaveHtml);

        $newUserMail = new NewUserRegisteredMail($staff, $admin);
        $newUserHtml = $newUserMail->render();
        $this->assertStringContainsString('#82181a', $newUserHtml);
        $this->assertStringNotContainsString('#F59E0B', $newUserHtml);
        $this->assertStringNotContainsString('#fffbeb', $newUserHtml);
        $this->assertStringNotContainsString('#f0f9ff', $newUserHtml);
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

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('workflow');
            $table->string('target');
            $table->string('subject');
            $table->json('subject_translations')->nullable();
            $table->text('greeting');
            $table->json('greeting_translations')->nullable();
            $table->text('body');
            $table->json('body_translations')->nullable();
            $table->json('to_config')->nullable();
            $table->json('cc_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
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
            $table->text('rejection_reason')->nullable();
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
            $table->timestamp('action_at')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');
            $table->text('rejection_reason')->nullable();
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
