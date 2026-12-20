<?php

namespace Tests\Feature;

use App\Models\ApprovalLog;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\DocumentTemplate;
use App\Models\IntegrationIdempotencyKey;
use App\Models\IntegrationOutboxEvent;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\IntegrationOutboxService;
use App\Services\IntegrationSignatureService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class IntegrationApiBridgeTest extends TestCase
{
    private const SERVICE_TOKEN = 'test-service-token-confirmme-123';
    private const HMAC_SECRET = 'test-hmac-secret-enterprise-456';
    private const DOTNET_BASE_URL = 'http://enterprise-api.test';

    private User $requester;
    private User $approver;
    private User $financeActor;
    private IntegrationSignatureService $signer;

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
            'services.enterprise_integration.enabled' => true,
            'services.enterprise_integration.dotnet_base_url' => self::DOTNET_BASE_URL,
            'services.enterprise_integration.service_token' => self::SERVICE_TOKEN,
            'services.enterprise_integration.hmac_secret' => self::HMAC_SECRET,
            'services.enterprise_integration.max_clock_skew_seconds' => 300,
            'services.enterprise_integration.timeout_seconds' => 5,
            'services.enterprise_integration.max_retries' => 3,
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('departments_all');
        Notification::fake();

        $this->signer = app(IntegrationSignatureService::class);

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

        Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);

        $this->requester = User::create([
            'name' => 'Budi Pemohon',
            'email' => 'budi@confirmme.test',
            'password' => 'secret12345',
            'employee_id' => 'EMP-001',
            'department' => 'IT',
            'position' => 'Staff IT',
            'is_active' => true,
        ]);
        $this->requester->assignRole('staff');

        $this->approver = User::create([
            'name' => 'Siti Approver',
            'email' => 'siti@confirmme.test',
            'password' => 'secret12345',
            'employee_id' => 'EMP-002',
            'department' => 'IT',
            'position' => 'Manager IT',
            'is_active' => true,
        ]);
        $this->approver->assignRole('manager');

        $this->financeActor = User::create([
            'name' => 'Rina Finance',
            'email' => 'rina@confirmme.test',
            'password' => 'secret12345',
            'employee_id' => 'EMP-FIN-01',
            'department' => 'Finance',
            'position' => 'Finance Officer',
            'is_active' => true,
        ]);
        $this->financeActor->assignRole('finance');

        Budget::create([
            'code' => 'IT-2026',
            'name' => 'Anggaran IT 2026',
            'department' => 'IT',
            'fiscal_year' => 2026,
            'total_amount' => 100000000.00,
            'used_amount' => 0.00,
            'reserved_amount' => 0.00,
            'committed_budget' => 0.00,
            'is_active' => true,
        ]);
    }

    public function test_hmac_middleware_rejects_unconfigured_invalid_token_bad_signature_and_expired_timestamp(): void
    {
        $path = '/api/v1/integrations/ping';

        // Unconfigured credentials fail closed with 503
        config(['services.enterprise_integration.hmac_secret' => '']);
        $this->getJson($path)->assertStatus(503)->assertJsonPath('error', 'integration_not_configured');
        config(['services.enterprise_integration.hmac_secret' => self::HMAC_SECRET]);

        // Missing Bearer token -> 401
        $this->getJson($path)->assertStatus(401)->assertJsonPath('error', 'invalid_bearer_token');

        // Expired timestamp (> 300s) -> 401
        $oldTs = (string) (time() - 600);
        $sigOld = $this->signer->sign($oldTs, 'GET', $path, '');
        $this->rawGetJson($path, [
            'Authorization' => 'Bearer ' . self::SERVICE_TOKEN,
            'X-Timestamp' => $oldTs,
            'X-Signature-HMAC-SHA256' => $sigOld,
        ])->assertStatus(401)->assertJsonPath('error', 'invalid_timestamp');

        // Invalid signature -> 401
        $nowTs = (string) time();
        $this->rawGetJson($path, [
            'Authorization' => 'Bearer ' . self::SERVICE_TOKEN,
            'X-Timestamp' => $nowTs,
            'X-Signature-HMAC-SHA256' => str_repeat('a', 64),
        ])->assertStatus(401)->assertJsonPath('error', 'invalid_signature');

        // Valid signed ping -> 200 with echoed X-Correlation-Id
        $correlationId = 'corr-ping-' . Str::uuid();
        $validSig = $this->signer->sign($nowTs, 'GET', $path, '');
        $this->rawGetJson($path, [
            'Authorization' => 'Bearer ' . self::SERVICE_TOKEN,
            'X-Timestamp' => $nowTs,
            'X-Signature-HMAC-SHA256' => $validSig,
            'X-Correlation-Id' => $correlationId,
        ])->assertOk()
            ->assertHeader('X-Correlation-Id', $correlationId)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('service', 'confirmme-laravel')
            ->assertJsonPath('correlation_id', $correlationId);
    }

    public function test_payment_status_sync_updates_document_preserves_hash_logs_audit_and_is_idempotent(): void
    {
        $document = Document::create([
            'document_number' => 'DOC-202612-0001',
            'title' => 'Pengadaan Laptop IT',
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'approved',
            'estimated_budget' => 15000000.00,
            'approved_budget' => 15000000.00,
            'priority' => 'normal',
            'user_id' => $this->requester->id,
            'department' => 'IT',
            'approved_at' => now(),
        ]);
        $originalHash = $document->generateApprovalHash();

        $path = '/api/v1/integrations/finance/payment-status';
        $payload = [
            'document_number' => $document->document_number,
            'payment_status' => 'paid',
            'paid_amount' => 15000000.00,
            'external_po_number' => 'PO-NET-2026-0042',
            'external_invoice_number' => 'INV-NET-2026-0099',
            'paid_at' => '2026-12-20T09:30:00+07:00',
            'notes' => 'Transfer lunas dari Finance Core .NET',
            'actor_employee_id' => $this->financeActor->employee_id,
        ];

        // Missing Idempotency-Key -> 422
        $this->signedPostJson($path, $payload, 'corr-pay-no-idem')
            ->assertStatus(422)
            ->assertJsonPath('error', 'missing_idempotency_key');

        // First call succeeds -> 200
        $idemKey = 'idem-pay-0001';
        $correlationId = 'corr-pay-0001';
        $response = $this->signedPostJson($path, $payload, $correlationId, $idemKey);
        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('previous_status', 'approved')
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('approval_hash', $originalHash);

        $document->refresh();
        $this->assertSame('paid', $document->status);
        $this->assertSame($originalHash, $document->approval_hash);
        $this->assertNotNull($document->completed_at);
        $this->assertSame('PO-NET-2026-0042', $document->metadata['external_finance']['external_po_number']);
        $this->assertSame('INV-NET-2026-0099', $document->metadata['external_finance']['external_invoice_number']);
        $this->assertSame('15000000.00', $document->metadata['external_finance']['paid_amount']);
        $this->assertSame($correlationId, $document->metadata['external_finance']['correlation_id']);

        $this->assertSame(1, ApprovalLog::where('document_id', $document->id)->where('action', 'paid')->where('user_id', $this->financeActor->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'integration_payment_status_synced')->where('auditable_id', $document->id)->count());
        $this->assertSame(1, IntegrationIdempotencyKey::where('idempotency_key', $idemKey)->count());

        // Duplicate call with same Idempotency-Key replays cleanly without duplicating logs
        $replay = $this->signedPostJson($path, $payload, 'corr-pay-replay', $idemKey);
        $replay->assertOk()
            ->assertHeader('X-Idempotent-Replay', 'true')
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('correlation_id', $correlationId);

        $this->assertSame(1, ApprovalLog::where('document_id', $document->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'integration_payment_status_synced')->count());

        // Cancelled payment on paid document reverts cleanly to approved while keeping QR hash & history
        $cancelRes = $this->signedPostJson($path, [
            'document_id' => $document->id,
            'payment_status' => 'cancelled',
            'notes' => 'Reversal pembayaran bank',
        ], 'corr-pay-cancel', 'idem-pay-cancel');
        $cancelRes->assertOk()->assertJsonPath('status', 'approved');

        $document->refresh();
        $this->assertSame('approved', $document->status);
        $this->assertSame($originalHash, $document->approval_hash);
        $this->assertNull($document->completed_at);
        $this->assertSame('cancelled', $document->metadata['external_finance']['payment_status']);
    }

    public function test_payment_status_rejects_unapproved_draft_document(): void
    {
        $draft = Document::create([
            'document_number' => 'DOC-202612-0002',
            'title' => 'Draft Pengajuan',
            'approval_type' => 'po',
            'status' => 'draft',
            'estimated_budget' => 5000000.00,
            'priority' => 'normal',
            'user_id' => $this->requester->id,
            'department' => 'IT',
        ]);

        $this->signedPostJson('/api/v1/integrations/finance/payment-status', [
            'document_id' => $draft->id,
            'payment_status' => 'paid',
            'paid_amount' => 5000000.00,
        ], 'corr-pay-draft', 'idem-pay-draft')
            ->assertStatus(409)
            ->assertJsonPath('error', 'document_not_eligible');
    }

    public function test_employee_sync_creates_updates_without_clobbering_password_and_deactivates_safely(): void
    {
        $path = '/api/v1/integrations/hris/employee-sync';

        // 1. Create new employee mapped via department_code
        $createRes = $this->signedPostJson($path, [
            'employee_id' => 'EMP-900',
            'email' => 'Andi.Baru@ConfirmMe.Test',
            'name' => 'Andi Karyawan Baru',
            'department_code' => 'FIN',
            'position' => 'Senior Accountant',
            'is_active' => true,
        ], 'corr-emp-create', 'idem-emp-create');

        $createRes->assertStatus(201)
            ->assertJsonPath('action', 'created')
            ->assertJsonPath('user.email', 'andi.baru@confirmme.test')
            ->assertJsonPath('user.department', 'Finance')
            ->assertJsonMissingPath('user.password');

        $created = User::where('employee_id', 'EMP-900')->firstOrFail();
        $initialHash = $created->password;
        $this->assertTrue($created->is_active);
        $this->assertNotEmpty($initialHash);

        // 2. Update existing employee without overwriting password
        $updateRes = $this->signedPostJson($path, [
            'employee_id' => 'EMP-900',
            'email' => 'andi.baru@confirmme.test',
            'name' => 'Andi Promosi',
            'department_code' => 'IT',
            'position' => 'IT Finance Lead',
            'is_active' => true,
        ], 'corr-emp-update', 'idem-emp-update');

        $updateRes->assertOk()
            ->assertJsonPath('action', 'updated')
            ->assertJsonPath('user.department', 'IT');

        $created->refresh();
        $this->assertSame($initialHash, $created->password);
        $this->assertSame('Andi Promosi', $created->name);

        // 3. Deactivate resigned employee
        $deactivateRes = $this->signedPostJson($path, [
            'employee_id' => 'EMP-900',
            'email' => 'andi.baru@confirmme.test',
            'name' => 'Andi Promosi',
            'department_code' => 'IT',
            'position' => 'IT Finance Lead',
            'is_active' => false,
        ], 'corr-emp-resign', 'idem-emp-resign');

        $deactivateRes->assertOk()
            ->assertJsonPath('action', 'deactivated')
            ->assertJsonPath('user.is_active', false);

        $this->assertFalse($created->fresh()->is_active);

        // 4. Replay of create request returns cached 201 cleanly
        $this->signedPostJson($path, [
            'employee_id' => 'EMP-900',
            'email' => 'andi.baru@confirmme.test',
            'name' => 'Andi Karyawan Baru',
            'department_code' => 'FIN',
            'is_active' => true,
        ], 'corr-emp-replay', 'idem-emp-create')
            ->assertStatus(201)
            ->assertHeader('X-Idempotent-Replay', 'true');

        // 5. Conflict when employee_id belongs to one user and email belongs to another
        $this->signedPostJson($path, [
            'employee_id' => 'EMP-001',
            'email' => 'siti@confirmme.test',
            'name' => 'Conflict User',
            'is_active' => true,
        ], 'corr-emp-conflict', 'idem-emp-conflict')
            ->assertStatus(409)
            ->assertJsonPath('error', 'employee_email_conflict');

        // Audit logs recorded without exposing passwords
        $this->assertSame(1, AuditLog::where('event', 'integration_employee_created')->count());
        $this->assertSame(1, AuditLog::where('event', 'integration_employee_updated')->count());
        $this->assertSame(1, AuditLog::where('event', 'integration_employee_deactivated')->count());
        $this->assertTrue(Hash::check('secret12345', $this->requester->fresh()->password));
    }

    public function test_approval_workflow_enqueues_outbox_only_when_enabled_and_dispatches_signed_payload(): void
    {
        DocumentTemplate::create([
            'code' => 'po_pengadaan',
            'name' => 'PO Pengadaan',
            'approval_type' => 'po',
            'fields' => ['finance_sync_mode' => 'budget_commit'],
            'is_active' => true,
        ]);

        // Disabled mode must NOT enqueue outbox events
        config(['services.enterprise_integration.enabled' => false]);
        $disabledDoc = $this->createPendingPoDocument('DOC-202612-0010', 2500000.00);
        app(ApprovalWorkflowService::class)->processApproval($disabledDoc, $this->approver, 'approved', 'OK', 2500000.00);
        $this->assertSame(0, IntegrationOutboxEvent::count());

        // Enabled mode enqueues deterministic idempotent event with decimal strings
        config(['services.enterprise_integration.enabled' => true]);
        $doc = $this->createPendingPoDocument('DOC-202612-0011', 7500000.00);
        app(ApprovalWorkflowService::class)->processApproval($doc, $this->approver, 'approved', 'Disetujui', 7500000.00);

        $doc->refresh();
        $this->assertSame('approved', $doc->status);
        $this->assertSame(1, IntegrationOutboxEvent::count());

        $event = IntegrationOutboxEvent::firstOrFail();
        $this->assertSame(IntegrationOutboxEvent::STATUS_PENDING, $event->status);
        $this->assertSame('IT', $event->payload['department_code']);
        $this->assertSame('IT-2026', $event->payload['budget_code']);
        $this->assertSame('7500000.00', $event->payload['approved_budget']);
        $this->assertSame($doc->approval_hash, $event->payload['approval_hash']);
        $this->assertCount(1, $event->payload['line_items']);
        $this->assertCount(1, $event->payload['approvers_summary']);

        // Repeated enqueue call is idempotent
        app(IntegrationOutboxService::class)->enqueueDocumentApproved($doc);
        $this->assertSame(1, IntegrationOutboxEvent::count());

        // Verify signed outbound dispatch via artisan command & Http::fake()
        Http::fake([
            self::DOTNET_BASE_URL . '/api/v1/integrations/confirmme/document-approved' => Http::response(['ok' => true], 200),
        ]);

        $exitCode = Artisan::call('integrations:dispatch-outbox', ['--limit' => 10]);
        $this->assertSame(0, $exitCode);

        $event->refresh();
        $this->assertSame(IntegrationOutboxEvent::STATUS_SENT, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertNotNull($event->sent_at);

        Http::assertSent(function (HttpClientRequest $req) use ($event): bool {
            $ts = $req->header('X-Timestamp')[0] ?? '';
            $sig = $req->header('X-Signature-HMAC-SHA256')[0] ?? '';
            $expected = $this->signer->sign($ts, 'POST', '/api/v1/integrations/confirmme/document-approved', $req->body());

            return $req->url() === self::DOTNET_BASE_URL . '/api/v1/integrations/confirmme/document-approved'
                && ($req->header('Authorization')[0] ?? '') === 'Bearer ' . self::SERVICE_TOKEN
                && ($req->header('Idempotency-Key')[0] ?? '') === $event->idempotency_key
                && ($req->header('X-Correlation-Id')[0] ?? '') === $event->correlation_id
                && hash_equals($expected, $sig);
        });
    }

    public function test_outbox_retries_with_backoff_and_marks_failed_after_max_attempts(): void
    {
        $event = IntegrationOutboxEvent::create([
            'event_type' => IntegrationOutboxService::EVENT_DOCUMENT_APPROVED,
            'aggregate_type' => 'document',
            'aggregate_id' => 999,
            'idempotency_key' => 'confirmme:doc-approved:999:retry',
            'correlation_id' => 'corr-retry-1',
            'target_url' => self::DOTNET_BASE_URL . '/api/v1/integrations/confirmme/document-approved',
            'payload' => ['document_id' => 999, 'approved_budget' => '100000.00'],
            'status' => IntegrationOutboxEvent::STATUS_PENDING,
            'attempts' => 2,
            'max_attempts' => 3,
            'next_retry_at' => now()->subSecond(),
        ]);

        Http::fake([
            '*' => Http::response('downstream error', 500),
        ]);

        $exitCode = Artisan::call('integrations:dispatch-outbox');
        $this->assertSame(1, $exitCode);

        $event->refresh();
        $this->assertSame(IntegrationOutboxEvent::STATUS_FAILED, $event->status);
        $this->assertSame(3, $event->attempts);
        $this->assertStringContainsString('HTTP 500', (string) $event->last_error);
    }

    public function test_check_remote_budget_availability_parses_dotnet_and_degrades_gracefully(): void
    {
        $doc = Document::create([
            'document_number' => 'DOC-202612-0020',
            'title' => 'Pengajuan Server',
            'approval_type' => 'po',
            'status' => 'pending',
            'estimated_budget' => 20000000.00,
            'priority' => 'normal',
            'user_id' => $this->requester->id,
            'department' => 'IT',
        ]);

        $outbox = app(IntegrationOutboxService::class);

        // Online .NET response followed by 503 outage (Http::fakeSequence prevents stub shadowing)
        Http::fake([
            self::DOTNET_BASE_URL . '/api/v1/finance/budgets/check*' => Http::sequence()
                ->push([
                    'is_sufficient' => true,
                    'available_amount' => 85000000.00,
                    'budget_code' => 'IT-2026',
                    'message' => 'Saldo mencukupi',
                ], 200)
                ->push(['error' => 'down'], 503),
        ]);

        $ok = $outbox->checkRemoteBudgetAvailability($doc, 20000000.00, 'corr-budget-ok');
        $this->assertTrue($ok['available']);
        $this->assertSame('dotnet', $ok['source']);
        $this->assertTrue($ok['is_sufficient']);
        $this->assertSame('85000000.00', $ok['available_amount']);
        $this->assertSame('IT-2026', $ok['budget_code']);

        // Disabled mode degrades cleanly
        config(['services.enterprise_integration.enabled' => false]);
        $disabled = $outbox->checkRemoteBudgetAvailability($doc, 20000000.00);
        $this->assertFalse($disabled['available']);
        $this->assertSame('disabled', $disabled['source']);

        // Offline/503 degrades cleanly without throwing
        config(['services.enterprise_integration.enabled' => true]);
        $down = $outbox->checkRemoteBudgetAvailability($doc, 20000000.00);
        $this->assertFalse($down['available']);
        $this->assertSame('unreachable', $down['source']);
        $this->assertSame('HTTP 503', $down['message']);
    }

    private function createPendingPoDocument(string $number, float $amount): Document
    {
        $doc = Document::create([
            'document_number' => $number,
            'title' => 'Pengadaan Perangkat ' . $number,
            'approval_type' => 'po',
            'po_category' => 'internal',
            'status' => 'manager_review',
            'estimated_budget' => $amount,
            'priority' => 'normal',
            'user_id' => $this->requester->id,
            'current_approver_id' => $this->approver->id,
            'department' => 'IT',
            'template' => 'po_pengadaan',
            'metadata' => [
                'items' => [
                    ['name' => 'Laptop Kerja', 'qty' => 1, 'unit_price' => $amount],
                ],
            ],
            'submitted_at' => now(),
        ]);

        DocumentApproval::create([
            'document_id' => $doc->id,
            'approver_id' => $this->approver->id,
            'approver_role' => 'manager',
            'approval_order' => 1,
            'status' => 'pending',
            'show_in_pdf' => true,
            'pdf_label' => 'Manager IT',
        ]);

        return $doc;
    }

    /**
     * @param array<string, string> $headers
     */
    private function rawGetJson(string $path, array $headers)
    {
        $headers['Accept'] = 'application/json';

        return $this->call(
            'GET',
            $path,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            ''
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function signedPostJson(
        string $path,
        array $payload,
        string $correlationId,
        ?string $idempotencyKey = null
    ) {
        $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $ts = (string) time();
        $headers = [
            'Authorization' => 'Bearer ' . self::SERVICE_TOKEN,
            'X-Timestamp' => $ts,
            'X-Signature-HMAC-SHA256' => $this->signer->sign($ts, 'POST', $path, $rawBody),
            'X-Correlation-Id' => $correlationId,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return $this->call(
            'POST',
            $path,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            $rawBody
        );
    }

    private function createIsolatedSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('employee_id')->nullable()->unique();
            $table->string('department')->nullable();
            $table->string('position')->nullable();
            $table->string('division')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('director_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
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
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('approval_type')->default('only');
            $table->json('fields')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_number')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('approval_type')->default('only');
            $table->string('po_category')->nullable();
            $table->string('status')->default('draft');
            $table->decimal('estimated_budget', 18, 2)->nullable();
            $table->decimal('approved_budget', 18, 2)->nullable();
            $table->string('priority')->default('normal');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('current_approver_id')->nullable();
            $table->string('department')->nullable();
            $table->string('template')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('approval_hash')->nullable();
            $table->text('revision_notes')->nullable();
            $table->integer('revision_count')->default(0);
            $table->decimal('original_budget', 18, 2)->nullable();
            $table->unsignedBigInteger('revision_requested_by')->nullable();
            $table->timestamp('revision_requested_at')->nullable();
            $table->decimal('confirmed_amount', 18, 2)->nullable();
            $table->unsignedBigInteger('amount_changed_by')->nullable();
            $table->timestamp('amount_changed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('approver_id');
            $table->string('approver_role');
            $table->integer('approval_order')->default(1);
            $table->string('status')->default('pending');
            $table->boolean('show_in_pdf')->default(true);
            $table->string('pdf_label')->nullable();
            $table->boolean('can_edit')->default(false);
            $table->text('comment')->nullable();
            $table->decimal('approved_amount', 18, 2)->nullable();
            $table->timestamp('action_at')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('department');
            $table->integer('fiscal_year');
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->decimal('used_amount', 18, 2)->default(0);
            $table->decimal('reserved_amount', 18, 2)->default(0);
            $table->decimal('committed_budget', 18, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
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
            $table->string('url')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_20_120000_create_integration_bridge_tables.php');
        $migration->up();
    }
}
