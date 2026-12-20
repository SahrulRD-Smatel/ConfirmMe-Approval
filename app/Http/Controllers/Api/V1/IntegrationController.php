<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApprovalLog;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\IntegrationIdempotencyKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    /**
     * Signed health and contract verification endpoint.
     */
    public function ping(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'service' => 'confirmme-laravel',
            'api_version' => 'v1',
            'correlation_id' => (string) $request->headers->get('X-Correlation-Id'),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Callback from .NET 11 Finance Core syncing PO/Invoice payment status back to ConfirmMe archives.
     *
     * Route: POST /api/v1/integrations/finance/payment-status
     */
    public function paymentStatus(Request $request): JsonResponse
    {
        $correlationId = (string) $request->headers->get('X-Correlation-Id');
        $idempotencyKey = trim((string) $request->headers->get('Idempotency-Key', ''));

        if ($idempotencyKey === '') {
            return $this->missingIdempotencyResponse($correlationId);
        }

        if ($replay = $this->findIdempotentReplay($idempotencyKey, $correlationId)) {
            return $replay;
        }

        $validator = Validator::make($request->all(), [
            'document_id' => ['nullable', 'integer', 'required_without:document_number'],
            'document_number' => ['nullable', 'string', 'max:100', 'required_without:document_id'],
            'payment_status' => ['required', 'string', 'in:partial,paid,cancelled'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'external_invoice_number' => ['nullable', 'string', 'max:120'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'actor_employee_id' => ['nullable', 'string', 'max:80'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'validation_failed',
                'errors' => $validator->errors(),
                'correlation_id' => $correlationId,
            ], 422);
        }

        $data = $validator->validated();

        return DB::transaction(function () use ($data, $idempotencyKey, $correlationId, $request): JsonResponse {
            if ($replay = $this->findIdempotentReplay($idempotencyKey, $correlationId)) {
                return $replay;
            }

            $query = Document::query()->lockForUpdate();
            if (!empty($data['document_id'])) {
                $document = $query->where('id', (int) $data['document_id'])->first();
            } else {
                $document = $query->where('document_number', (string) $data['document_number'])->first();
            }

            if (!$document) {
                return response()->json([
                    'ok' => false,
                    'error' => 'document_not_found',
                    'message' => 'Referenced ConfirmMe document was not found.',
                    'correlation_id' => $correlationId,
                ], 404);
            }

            $eligibleStatuses = ['approved', 'completed', 'paid', 'waiting_disbursement', 'disbursed', 'repaying'];
            if (!in_array($document->status, $eligibleStatuses, true)) {
                return response()->json([
                    'ok' => false,
                    'error' => 'document_not_eligible',
                    'message' => 'Payment status can only be synced for finalized approved documents.',
                    'current_status' => $document->status,
                    'correlation_id' => $correlationId,
                ], 409);
            }

            $oldStatus = $document->status;
            $metadata = is_array($document->metadata) ? $document->metadata : [];
            $oldExternal = is_array($metadata['external_finance'] ?? null) ? $metadata['external_finance'] : [];

            $paidAt = !empty($data['paid_at']) ? Carbon::parse((string) $data['paid_at']) : null;
            $paidAmount = isset($data['paid_amount'])
                ? number_format((float) $data['paid_amount'], 2, '.', '')
                : ($oldExternal['paid_amount'] ?? null);

            $paymentStatus = (string) $data['payment_status'];
            $newStatus = $oldStatus;
            $completedAt = $document->completed_at;

            if ($paymentStatus === 'paid') {
                $newStatus = 'paid';
                $completedAt = $paidAt ?? $completedAt ?? now();
            } elseif ($paymentStatus === 'cancelled' && $oldStatus === 'paid') {
                $newStatus = 'approved';
                $completedAt = null;
            }

            $metadata['external_finance'] = array_merge($oldExternal, [
                'source' => 'dotnet_finance_core',
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'external_po_number' => $data['external_po_number'] ?? ($oldExternal['external_po_number'] ?? null),
                'external_invoice_number' => $data['external_invoice_number'] ?? ($oldExternal['external_invoice_number'] ?? null),
                'paid_at' => $paidAt?->toIso8601String() ?? ($oldExternal['paid_at'] ?? null),
                'notes' => $data['notes'] ?? null,
                'correlation_id' => $correlationId,
                'synced_at' => now()->toIso8601String(),
            ]);

            $document->update([
                'status' => $newStatus,
                'completed_at' => $completedAt,
                'metadata' => $metadata,
            ]);

            $actorUserId = $this->resolveActorUserId($data['actor_employee_id'] ?? null, $document->user_id);

            if (Schema::hasTable('approval_logs')) {
                ApprovalLog::create([
                    'document_id' => $document->id,
                    'user_id' => $actorUserId,
                    'action' => $paymentStatus === 'paid' ? 'paid' : 'updated',
                    'from_status' => $oldStatus,
                    'to_status' => $newStatus,
                    'description' => sprintf(
                        'Sinkronisasi status pembayaran dari Finance Core (.NET): %s',
                        strtoupper($paymentStatus)
                    ),
                    'metadata' => [
                        'source' => 'dotnet_finance_core',
                        'correlation_id' => $correlationId,
                        'payment_status' => $paymentStatus,
                        'paid_amount' => $paidAmount,
                        'external_po_number' => $metadata['external_finance']['external_po_number'],
                        'external_invoice_number' => $metadata['external_finance']['external_invoice_number'],
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            if (Schema::hasTable('audit_logs')) {
                AuditLog::log(
                    'integration_payment_status_synced',
                    $document,
                    [
                        'status' => $oldStatus,
                        'external_finance' => $oldExternal,
                    ],
                    [
                        'status' => $newStatus,
                        'external_finance' => $metadata['external_finance'],
                        'correlation_id' => $correlationId,
                    ]
                );
            }

            $responseBody = [
                'ok' => true,
                'document_id' => (int) $document->id,
                'document_number' => (string) $document->document_number,
                'previous_status' => $oldStatus,
                'status' => $newStatus,
                'payment_status' => $paymentStatus,
                'approval_hash' => $document->approval_hash,
                'correlation_id' => $correlationId,
            ];

            $this->storeIdempotencyResult($idempotencyKey, $request->getPathInfo(), $correlationId, 200, $responseBody);

            return response()->json($responseBody, 200);
        });
    }

    /**
     * Callback from .NET 11 HR Core/HRIS keeping ConfirmMe users aligned with active employees.
     *
     * Route: POST /api/v1/integrations/hris/employee-sync
     */
    public function employeeSync(Request $request): JsonResponse
    {
        $correlationId = (string) $request->headers->get('X-Correlation-Id');
        $idempotencyKey = trim((string) $request->headers->get('Idempotency-Key', ''));

        if ($idempotencyKey === '') {
            return $this->missingIdempotencyResponse($correlationId);
        }

        if ($replay = $this->findIdempotentReplay($idempotencyKey, $correlationId)) {
            return $replay;
        }

        $validator = Validator::make($request->all(), [
            'employee_id' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'department_code' => ['nullable', 'string', 'max:80'],
            'department' => ['nullable', 'string', 'max:120'],
            'position' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:80'],
            'bank_account_name' => ['nullable', 'string', 'max:160'],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'validation_failed',
                'errors' => $validator->errors(),
                'correlation_id' => $correlationId,
            ], 422);
        }

        $data = $validator->validated();
        $normalizedEmail = strtolower(trim((string) $data['email']));
        $employeeId = trim((string) $data['employee_id']);
        $isActive = (bool) $data['is_active'];

        return DB::transaction(function () use ($data, $normalizedEmail, $employeeId, $isActive, $idempotencyKey, $correlationId, $request): JsonResponse {
            if ($replay = $this->findIdempotentReplay($idempotencyKey, $correlationId)) {
                return $replay;
            }

            $userByEmployeeId = User::withTrashed()->where('employee_id', $employeeId)->first();
            $userByEmail = User::withTrashed()->where('email', $normalizedEmail)->first();

            if ($userByEmployeeId && $userByEmail && $userByEmployeeId->id !== $userByEmail->id) {
                return response()->json([
                    'ok' => false,
                    'error' => 'employee_email_conflict',
                    'message' => 'employee_id and email belong to different ConfirmMe accounts.',
                    'correlation_id' => $correlationId,
                ], 409);
            }

            $user = $userByEmployeeId ?? $userByEmail;
            $resolvedDepartment = $this->resolveDepartmentName(
                $data['department_code'] ?? null,
                $data['department'] ?? null,
                $user?->department
            );

            $attributes = [
                'employee_id' => $employeeId,
                'email' => $normalizedEmail,
                'name' => trim((string) $data['name']),
                'department' => $resolvedDepartment,
                'position' => array_key_exists('position', $data) ? $data['position'] : $user?->position,
                'division' => array_key_exists('division', $data) ? $data['division'] : $user?->division,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $user?->phone,
                'bank_name' => array_key_exists('bank_name', $data) ? $data['bank_name'] : $user?->bank_name,
                'bank_account_number' => array_key_exists('bank_account_number', $data) ? $data['bank_account_number'] : $user?->bank_account_number,
                'bank_account_name' => array_key_exists('bank_account_name', $data) ? $data['bank_account_name'] : $user?->bank_account_name,
                'is_active' => $isActive,
            ];

            $oldSnapshot = [];
            if (!$user) {
                $attributes['password'] = Str::random(40);
                $user = User::create($attributes);
                $action = 'created';
                $auditEvent = 'integration_employee_created';
            } else {
                $oldSnapshot = [
                    'employee_id' => $user->employee_id,
                    'email' => $user->email,
                    'name' => $user->name,
                    'department' => $user->department,
                    'position' => $user->position,
                    'division' => $user->division,
                    'is_active' => (bool) $user->is_active,
                ];

                if ($user->trashed() && $isActive) {
                    $user->restore();
                }

                $user->fill($attributes);
                $user->save();

                $action = (!$isActive && ($oldSnapshot['is_active'] ?? true)) ? 'deactivated' : 'updated';
                $auditEvent = $action === 'deactivated'
                    ? 'integration_employee_deactivated'
                    : 'integration_employee_updated';
            }

            if (Schema::hasTable('audit_logs')) {
                AuditLog::log(
                    $auditEvent,
                    $user,
                    $oldSnapshot,
                    [
                        'employee_id' => $user->employee_id,
                        'email' => $user->email,
                        'name' => $user->name,
                        'department' => $user->department,
                        'position' => $user->position,
                        'division' => $user->division,
                        'is_active' => (bool) $user->is_active,
                        'correlation_id' => $correlationId,
                        'source' => 'dotnet_hr_core',
                    ]
                );
            }

            $responseBody = [
                'ok' => true,
                'action' => $action,
                'user' => [
                    'id' => (int) $user->id,
                    'employee_id' => (string) $user->employee_id,
                    'email' => (string) $user->email,
                    'name' => (string) $user->name,
                    'department' => $user->department,
                    'position' => $user->position,
                    'is_active' => (bool) $user->is_active,
                ],
                'correlation_id' => $correlationId,
            ];

            $status = $action === 'created' ? 201 : 200;
            $this->storeIdempotencyResult($idempotencyKey, $request->getPathInfo(), $correlationId, $status, $responseBody);

            return response()->json($responseBody, $status);
        });
    }

    private function missingIdempotencyResponse(string $correlationId): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => 'missing_idempotency_key',
            'message' => 'Idempotency-Key header is required for mutating integration endpoints.',
            'correlation_id' => $correlationId,
        ], 422);
    }

    private function findIdempotentReplay(string $idempotencyKey, string $correlationId): ?JsonResponse
    {
        if (!Schema::hasTable('integration_idempotency_keys')) {
            return null;
        }

        $record = IntegrationIdempotencyKey::where('idempotency_key', $idempotencyKey)->first();
        if (!$record) {
            return null;
        }

        return response()->json($record->response_body, $record->response_status)
            ->header('X-Idempotent-Replay', 'true')
            ->header('X-Correlation-Id', $correlationId);
    }

    /**
     * @param array<string, mixed> $responseBody
     */
    private function storeIdempotencyResult(
        string $idempotencyKey,
        string $endpoint,
        string $correlationId,
        int $responseStatus,
        array $responseBody
    ): void {
        if (!Schema::hasTable('integration_idempotency_keys')) {
            return;
        }

        IntegrationIdempotencyKey::create([
            'idempotency_key' => $idempotencyKey,
            'endpoint' => mb_substr($endpoint, 0, 160, 'UTF-8'),
            'correlation_id' => $correlationId,
            'response_status' => $responseStatus,
            'response_body' => $responseBody,
            'processed_at' => now(),
        ]);
    }

    private function resolveActorUserId(?string $employeeId, int $fallbackUserId): int
    {
        if ($employeeId !== null && trim($employeeId) !== '') {
            $actorId = User::query()->where('employee_id', trim($employeeId))->value('id');
            if ($actorId !== null) {
                return (int) $actorId;
            }
        }

        return $fallbackUserId;
    }

    private function resolveDepartmentName(?string $departmentCode, ?string $departmentName, ?string $fallback): ?string
    {
        if (Schema::hasTable('departments')) {
            $active = Department::allActive();

            if ($departmentCode !== null && trim($departmentCode) !== '') {
                $needle = mb_strtolower(trim($departmentCode), 'UTF-8');
                $match = $active->first(fn (Department $dept): bool => mb_strtolower((string) $dept->code, 'UTF-8') === $needle);
                if ($match instanceof Department) {
                    return $match->name;
                }
            }

            if ($departmentName !== null && trim($departmentName) !== '') {
                $needle = mb_strtolower(trim($departmentName), 'UTF-8');
                $match = $active->first(fn (Department $dept): bool => mb_strtolower((string) $dept->name, 'UTF-8') === $needle);
                if ($match instanceof Department) {
                    return $match->name;
                }
            }
        }

        if ($departmentName !== null && trim($departmentName) !== '') {
            return trim($departmentName);
        }

        if ($departmentCode !== null && trim($departmentCode) !== '') {
            return trim($departmentCode);
        }

        return $fallback;
    }
}
