<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentApproval;
use App\Models\IntegrationOutboxEvent;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class IntegrationOutboxService
{
    public const EVENT_DOCUMENT_APPROVED = 'confirmme.document_approved';
    public const PATH_DOCUMENT_APPROVED = '/api/v1/integrations/confirmme/document-approved';
    public const PATH_BUDGETS_CHECK = '/api/v1/finance/budgets/check';

    public function __construct(
        private readonly IntegrationSignatureService $signatureService
    ) {
    }

    /**
     * Determine whether a completed document must be queued for the .NET 11 enterprise API.
     */
    public function shouldEnqueueDocument(Document $document): bool
    {
        if (!(bool) config('services.enterprise_integration.enabled', false)) {
            return false;
        }

        if (!Schema::hasTable('integration_outbox_events')) {
            return false;
        }

        return $document->isBudgetCommittedType()
            || $document->isBpdLedgerType()
            || in_array($document->approval_type, ['po', 'po_internal', 'invoice', 'loan'], true);
    }

    /**
     * Enqueue an idempotent document-approved event into the transactional outbox.
     */
    public function enqueueDocumentApproved(Document $document, ?string $correlationId = null): ?IntegrationOutboxEvent
    {
        if (!$this->shouldEnqueueDocument($document)) {
            return null;
        }

        $cid = $this->resolveCorrelationId($correlationId);
        $hashSuffix = $document->approval_hash ?: 'v1';
        $idempotencyKey = sprintf('confirmme:doc-approved:%d:%s', $document->id, substr($hashSuffix, 0, 32));
        $baseUrl = rtrim((string) config('services.enterprise_integration.dotnet_base_url', ''), '/');
        $targetUrl = ($baseUrl !== '' ? $baseUrl : 'http://enterprise-api:8080') . self::PATH_DOCUMENT_APPROVED;

        $existing = IntegrationOutboxEvent::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        return IntegrationOutboxEvent::create([
            'event_type' => self::EVENT_DOCUMENT_APPROVED,
            'aggregate_type' => 'document',
            'aggregate_id' => $document->id,
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $cid,
            'target_url' => $targetUrl,
            'payload' => $this->buildDocumentApprovedPayload($document),
            'status' => IntegrationOutboxEvent::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => max(1, (int) config('services.enterprise_integration.max_retries', 5)),
            'next_retry_at' => now(),
        ]);
    }

    /**
     * Build contract payload matching docs/Project_Integration_DotNet_React/01_Dokumen_Bisnis_Analis_ConfirmMe_Enterprise.md.
     *
     * @return array<string, mixed>
     */
    public function buildDocumentApprovedPayload(Document $document): array
    {
        $metadata = is_array($document->metadata) ? $document->metadata : [];
        $departmentCode = $this->resolveDepartmentCode($document->department);
        $budgetCode = $this->resolveBudgetCode($document, $metadata);
        $amount = (float) ($document->approved_budget ?? $document->estimated_budget ?? 0);

        /** @var User|null $requester */
        $requester = $document->relationLoaded('user') ? $document->user : $document->user()->first();

        $approversSummary = [];
        if (Schema::hasTable('document_approvals')) {
            /** @var \Illuminate\Database\Eloquent\Collection<int, DocumentApproval> $approvals */
            $approvals = $document->approvals()->with('approver')->orderBy('approval_order')->get();
            foreach ($approvals as $step) {
                /** @var User|null $stepApprover */
                $stepApprover = $step->approver;
                $approversSummary[] = [
                    'order' => (int) $step->approval_order,
                    'role' => (string) $step->approver_role,
                    'label' => $step->pdf_label ?: (string) $step->approver_role,
                    'status' => (string) $step->status,
                    'employee_id' => $stepApprover?->employee_id,
                    'name' => $stepApprover?->name,
                    'approved_amount' => $step->approved_amount !== null ? $this->formatDecimal((float) $step->approved_amount) : null,
                    'action_at' => $step->action_at?->toIso8601String(),
                ];
            }
        }

        return [
            'event_type' => self::EVENT_DOCUMENT_APPROVED,
            'document_id' => (int) $document->id,
            'document_number' => (string) $document->document_number,
            'title' => (string) $document->title,
            'approval_hash' => $document->approval_hash,
            'template_code' => is_object($document->template) ? ($document->template->code ?? null) : $document->template,
            'approval_type' => (string) $document->approval_type,
            'po_category' => $document->po_category,
            'finance_sync_mode' => $document->getFinanceSyncMode(),
            'status' => (string) $document->status,
            'department_name' => $document->department,
            'department_code' => $departmentCode,
            'budget_code' => $budgetCode,
            'fiscal_year' => (int) ($document->approved_at?->year ?? $document->created_at?->year ?? now()->year),
            'estimated_budget' => $this->formatDecimal((float) ($document->estimated_budget ?? 0)),
            'approved_budget' => $this->formatDecimal($amount),
            'currency' => (string) ($metadata['currency'] ?? 'IDR'),
            'approved_at' => $document->approved_at?->toIso8601String(),
            'requester' => [
                'id' => $requester?->id,
                'employee_id' => $requester?->employee_id,
                'name' => $requester?->name,
                'email' => $requester?->email,
                'department' => $requester?->department,
            ],
            'approvers_summary' => $approversSummary,
            'line_items' => $this->extractLineItems($metadata),
        ];
    }

    /**
     * Query real-time departmental budget availability from the .NET 11 Finance Core API.
     * Degrades safely when disabled or unreachable so ConfirmMe approvals never crash.
     *
     * @return array<string, mixed>
     */
    public function checkRemoteBudgetAvailability(
        Document $document,
        float $requestedAmount,
        ?string $correlationId = null
    ): array {
        $cid = $this->resolveCorrelationId($correlationId);
        $enabled = (bool) config('services.enterprise_integration.enabled', false);
        $baseUrl = rtrim((string) config('services.enterprise_integration.dotnet_base_url', ''), '/');

        if (!$enabled || $baseUrl === '') {
            return [
                'available' => false,
                'source' => 'disabled',
                'is_sufficient' => null,
                'available_amount' => null,
                'budget_code' => null,
                'correlation_id' => $cid,
                'message' => null,
            ];
        }

        $metadata = is_array($document->metadata) ? $document->metadata : [];
        $query = array_filter([
            'department_code' => $this->resolveDepartmentCode($document->department) ?? $document->department,
            'budget_code' => $this->resolveBudgetCode($document, $metadata),
            'year' => (int) ($document->created_at?->year ?? now()->year),
            'amount' => $this->formatDecimal($requestedAmount),
        ], static fn ($value) => $value !== null && $value !== '');

        $headers = $this->signatureService->buildOutboundHeaders(
            'GET',
            self::PATH_BUDGETS_CHECK,
            '',
            $cid
        );

        try {
            $timeout = max(1, (int) config('services.enterprise_integration.timeout_seconds', 5));
            $response = Http::timeout($timeout)
                ->withHeaders($headers)
                ->get($baseUrl . self::PATH_BUDGETS_CHECK, $query);

            if (!$response->successful()) {
                return [
                    'available' => false,
                    'source' => 'unreachable',
                    'is_sufficient' => null,
                    'available_amount' => null,
                    'budget_code' => null,
                    'correlation_id' => $cid,
                    'message' => 'HTTP ' . $response->status(),
                ];
            }

            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            return [
                'available' => true,
                'source' => 'dotnet',
                'is_sufficient' => array_key_exists('is_sufficient', $body) ? (bool) $body['is_sufficient'] : null,
                'available_amount' => isset($body['available_amount']) ? $this->formatDecimal((float) $body['available_amount']) : null,
                'budget_code' => isset($body['budget_code']) ? (string) $body['budget_code'] : null,
                'correlation_id' => $cid,
                'message' => isset($body['message']) ? (string) $body['message'] : null,
            ];
        } catch (\Throwable $e) {
            Log::warning('Enterprise integration budget check unavailable', [
                'document_id' => $document->id,
                'correlation_id' => $cid,
                'error' => $e->getMessage(),
            ]);

            return [
                'available' => false,
                'source' => 'unreachable',
                'is_sufficient' => null,
                'available_amount' => null,
                'budget_code' => null,
                'correlation_id' => $cid,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Dispatch a single pending outbox event with HMAC-SHA256 signing and exponential backoff.
     */
    public function dispatchEvent(IntegrationOutboxEvent $event): bool
    {
        $rawBody = json_encode($event->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $path = parse_url($event->target_url, PHP_URL_PATH) ?: self::PATH_DOCUMENT_APPROVED;
        $headers = $this->signatureService->buildOutboundHeaders(
            'POST',
            $path,
            $rawBody,
            $event->correlation_id,
            $event->idempotency_key
        );

        $timeout = max(1, (int) config('services.enterprise_integration.timeout_seconds', 5));

        try {
            $response = Http::timeout($timeout)
                ->withHeaders($headers)
                ->withBody($rawBody, 'application/json')
                ->post($event->target_url);

            if ($response->successful()) {
                $event->update([
                    'status' => IntegrationOutboxEvent::STATUS_SENT,
                    'attempts' => $event->attempts + 1,
                    'sent_at' => now(),
                    'last_error' => null,
                    'next_retry_at' => null,
                ]);

                return true;
            }

            $this->recordFailure($event, 'HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 500, 'UTF-8'));

            return false;
        } catch (\Throwable $e) {
            $this->recordFailure($event, $e->getMessage());

            return false;
        }
    }

    /**
     * Flush ready outbox events in FIFO order.
     *
     * @return array{processed: int, sent: int, retried: int, failed: int}
     */
    public function dispatchPending(int $limit = 50): array
    {
        $stats = ['processed' => 0, 'sent' => 0, 'retried' => 0, 'failed' => 0];

        if (!Schema::hasTable('integration_outbox_events')) {
            return $stats;
        }

        $events = IntegrationOutboxEvent::query()
            ->readyToDispatch()
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        foreach ($events as $event) {
            $stats['processed']++;
            if ($this->dispatchEvent($event)) {
                $stats['sent']++;
            } elseif ($event->fresh()?->status === IntegrationOutboxEvent::STATUS_FAILED) {
                $stats['failed']++;
            } else {
                $stats['retried']++;
            }
        }

        return $stats;
    }

    private function recordFailure(IntegrationOutboxEvent $event, string $error): void
    {
        $attempts = $event->attempts + 1;
        $exhausted = $attempts >= $event->max_attempts;
        $delaySeconds = min(3600, 30 * (2 ** max(0, $attempts - 1)));

        $event->update([
            'status' => $exhausted ? IntegrationOutboxEvent::STATUS_FAILED : IntegrationOutboxEvent::STATUS_PENDING,
            'attempts' => $attempts,
            'last_error' => mb_substr($error, 0, 2000, 'UTF-8'),
            'next_retry_at' => $exhausted ? null : now()->addSeconds($delaySeconds),
        ]);
    }

    private function resolveDepartmentCode(?string $departmentName): ?string
    {
        if ($departmentName === null || trim($departmentName) === '' || !Schema::hasTable('departments')) {
            return null;
        }

        $needle = mb_strtolower(trim($departmentName), 'UTF-8');
        $match = Department::allActive()->first(function (Department $dept) use ($needle): bool {
            return mb_strtolower((string) $dept->name, 'UTF-8') === $needle
                || mb_strtolower((string) $dept->code, 'UTF-8') === $needle;
        });

        return $match instanceof Department && $match->code ? $match->code : null;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function resolveBudgetCode(Document $document, array $metadata): ?string
    {
        if (!empty($metadata['budget_code']) && is_string($metadata['budget_code'])) {
            return trim($metadata['budget_code']);
        }

        if (empty($document->department) || !Schema::hasTable('budgets')) {
            return null;
        }

        $year = (int) ($document->approved_at?->year ?? $document->created_at?->year ?? now()->year);
        $budget = Budget::query()
            ->where('department', $document->department)
            ->where('fiscal_year', $year)
            ->where('is_active', true)
            ->first();

        return $budget?->code ?: null;
    }

    /**
     * Extract tabular line items generically without matching hardcoded template titles.
     *
     * @param array<string, mixed> $metadata
     * @return list<array<string, mixed>>
     */
    private function extractLineItems(array $metadata): array
    {
        foreach (['items', 'line_items', 'rows', 'rincian'] as $key) {
            if (!empty($metadata[$key]) && is_array($metadata[$key])) {
                return array_values(array_filter($metadata[$key], 'is_array'));
            }
        }

        if (!empty($metadata['dynamic_fields']) && is_array($metadata['dynamic_fields'])) {
            foreach ($metadata['dynamic_fields'] as $fieldValue) {
                if (is_array($fieldValue) && array_is_list($fieldValue) && isset($fieldValue[0]) && is_array($fieldValue[0])) {
                    return array_values(array_filter($fieldValue, 'is_array'));
                }
            }
        }

        return [];
    }

    private function formatDecimal(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function resolveCorrelationId(?string $correlationId): string
    {
        if ($correlationId !== null && trim($correlationId) !== '') {
            return mb_substr(trim($correlationId), 0, 100, 'UTF-8');
        }

        if (app()->bound('request')) {
            $header = request()->headers->get('X-Correlation-Id');
            if (is_string($header) && trim($header) !== '') {
                return mb_substr(trim($header), 0, 100, 'UTF-8');
            }
        }

        return (string) Str::uuid();
    }
}
