<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only database integrity summary for automated external security monitoring.
 * Returns ONLY counts, timestamps, and SHA-256 fingerprints — never names, emails,
 * credentials, or document contents.
 *
 * Configured via config/services.php (`services.db_watch`) so it remains compatible
 * with `php artisan config:cache`. Returns 404 when unset, mismatched, or blocked by IP.
 */
class DbWatchController extends Controller
{
    /**
     * Tables requiring exact COUNT(*) rather than approximate InnoDB TABLE_ROWS.
     *
     * @var list<string>
     */
    private const SECURITY_TABLES = [
        'users',
        'roles',
        'permissions',
        'role_has_permissions',
        'model_has_roles',
        'model_has_permissions',
        'departments',
        'workflow_settings',
        'document_templates',
        'system_features',
        'budgets',
        'documents',
        'document_approvals',
        'audit_logs',
        'purchase_orders',
        'invoices',
        'bpd_periods',
        'bpd_topups',
        'bpd_expenses',
        'integration_idempotency_keys',
        'integration_outbox_events',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.db_watch.token', '');
        $given = (string) $request->header('X-Watch-Token', '');

        if ($token === '' || !hash_equals($token, $given)) {
            if ($token !== '' && $given !== '') {
                Log::warning('DbWatch unauthorized token attempt', [
                    'ip' => $request->ip(),
                ]);
            }
            abort(404);
        }

        $allowedIps = config('services.db_watch.allowed_ips', []);
        if (is_array($allowedIps) && !empty($allowedIps) && !in_array((string) $request->ip(), $allowedIps, true)) {
            Log::warning('DbWatch blocked IP attempt', [
                'ip' => $request->ip(),
            ]);
            abort(404);
        }

        $db = DB::connection()->getDatabaseName();

        // 1. Schema fingerprint (table + column names/types) — detects unauthorized ALTER/CREATE/DROP.
        $columns = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $db)
            ->orderBy('TABLE_NAME')
            ->orderBy('ORDINAL_POSITION')
            ->get(['TABLE_NAME', 'COLUMN_NAME', 'COLUMN_TYPE']);

        $schemaHash = hash('sha256', $columns->map(
            fn ($c): string => "{$c->TABLE_NAME}.{$c->COLUMN_NAME}:{$c->COLUMN_TYPE}"
        )->implode('|'));

        // 2. Approximate row counts across all tables (InnoDB estimates — informational only).
        $tablesApprox = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $db)
            ->orderBy('TABLE_NAME')
            ->pluck('TABLE_ROWS', 'TABLE_NAME')
            ->map(fn ($rows): int => (int) $rows)
            ->all();

        // 3. Exact row counts for security-critical tables (no InnoDB drift / false positives).
        $securityCounts = [];
        foreach (self::SECURITY_TABLES as $table) {
            if (Schema::hasTable($table)) {
                $securityCounts[$table] = DB::table($table)->count();
            }
        }

        // 4. User state summary & fingerprint (zero PII, does not read name/email/password).
        $usersSummary = null;
        if (Schema::hasTable('users')) {
            $hasDeletedAt = Schema::hasColumn('users', 'deleted_at');
            $hasIsActive = Schema::hasColumn('users', 'is_active');
            $hasUpdatedAt = Schema::hasColumn('users', 'updated_at');

            $usersSummary = [
                'total' => DB::table('users')->count(),
                'active' => $hasIsActive
                    ? DB::table('users')
                        ->where('is_active', true)
                        ->when($hasDeletedAt, fn ($q) => $q->whereNull('deleted_at'))
                        ->count()
                    : null,
                'soft_deleted' => $hasDeletedAt
                    ? DB::table('users')->whereNotNull('deleted_at')->count()
                    : null,
                'max_id' => (int) (DB::table('users')->max('id') ?? 0),
                'last_updated_at' => $hasUpdatedAt ? DB::table('users')->max('updated_at') : null,
            ];

            $userStateRows = DB::table('users')
                ->orderBy('id')
                ->get(array_values(array_filter([
                    'id',
                    $hasIsActive ? 'is_active' : null,
                    $hasDeletedAt ? 'deleted_at' : null,
                ])));

            $usersSummary['state_hash'] = hash('sha256', $userStateRows->map(function ($u) use ($hasIsActive, $hasDeletedAt): string {
                $active = $hasIsActive ? (int) $u->is_active : 1;
                $deleted = ($hasDeletedAt && $u->deleted_at !== null) ? '1' : '0';
                return "{$u->id}:{$active}:{$deleted}";
            })->implode('|'));
        }

        // 5. RBAC privilege integrity summary (detects silent role or direct-permission escalation).
        $rbacSummary = [];
        if (Schema::hasTable('roles')) {
            $rolesRows = DB::table('roles')
                ->orderBy('id')
                ->get(['id', 'name', 'guard_name']);
            $rbacSummary['roles_hash'] = hash('sha256', $rolesRows->map(
                fn ($r): string => "{$r->id}:{$r->name}:{$r->guard_name}"
            )->implode('|'));
        }

        if (Schema::hasTable('role_has_permissions')) {
            $rhpRows = DB::table('role_has_permissions')
                ->orderBy('role_id')
                ->orderBy('permission_id')
                ->get(['role_id', 'permission_id']);
            $rbacSummary['role_permissions_hash'] = hash('sha256', $rhpRows->map(
                fn ($r): string => "{$r->role_id}:{$r->permission_id}"
            )->implode('|'));
        }

        if (Schema::hasTable('model_has_permissions')) {
            $mhpRows = DB::table('model_has_permissions')
                ->orderBy('model_type')
                ->orderBy('model_id')
                ->orderBy('permission_id')
                ->get(['model_type', 'model_id', 'permission_id']);
            $rbacSummary['direct_permissions_count'] = $mhpRows->count();
            $rbacSummary['direct_permissions_hash'] = hash('sha256', $mhpRows->map(
                fn ($r): string => "{$r->model_type}:{$r->model_id}:{$r->permission_id}"
            )->implode('|'));
        }

        if (Schema::hasTable('roles') && Schema::hasTable('model_has_roles')) {
            $mhrRows = DB::table('model_has_roles')
                ->orderBy('model_type')
                ->orderBy('model_id')
                ->orderBy('role_id')
                ->get(['model_type', 'model_id', 'role_id']);
            $rbacSummary['role_assignments_hash'] = hash('sha256', $mhrRows->map(
                fn ($r): string => "{$r->model_type}:{$r->model_id}:{$r->role_id}"
            )->implode('|'));

            $rbacSummary['users_by_role'] = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->groupBy('roles.name')
                ->orderBy('roles.name')
                ->select('roles.name', DB::raw('COUNT(*) as total'))
                ->get()
                ->mapWithKeys(fn ($r): array => [$r->name => (int) $r->total])
                ->all();
        }

        // 6. Audit log continuity (detects deleted or truncated audit trail rows).
        $auditLogsSummary = null;
        if (Schema::hasTable('audit_logs')) {
            $auditLogsSummary = [
                'total' => DB::table('audit_logs')->count(),
                'max_id' => (int) (DB::table('audit_logs')->max('id') ?? 0),
                'last_created_at' => Schema::hasColumn('audit_logs', 'created_at')
                    ? DB::table('audit_logs')->max('created_at')
                    : null,
            ];
        }

        // 7. Key configuration fingerprints (detects silent workflow/feature/department tampering).
        $configHashes = [];
        if (Schema::hasTable('workflow_settings')) {
            $rows = DB::table('workflow_settings')->orderBy('key')->get(['key', 'value']);
            $configHashes['workflow_settings'] = hash('sha256', $rows->map(
                fn ($r): string => "{$r->key}:{$r->value}"
            )->implode('|'));
        }
        if (Schema::hasTable('system_features')) {
            $rows = DB::table('system_features')->orderBy('key')->get(['key', 'is_active']);
            $configHashes['system_features'] = hash('sha256', $rows->map(
                fn ($r): string => "{$r->key}:" . (int) $r->is_active
            )->implode('|'));
        }
        if (Schema::hasTable('departments')) {
            $rows = DB::table('departments')->orderBy('id')->get(['id', 'name', 'code', 'director_role', 'is_active']);
            $configHashes['departments'] = hash('sha256', $rows->map(
                fn ($r): string => "{$r->id}:{$r->name}:{$r->code}:" . ($r->director_role ?? '') . ':' . (int) $r->is_active
            )->implode('|'));
        }
        if (Schema::hasTable('document_templates')) {
            $rows = DB::table('document_templates')->orderBy('id')->get(['id', 'code', 'approval_type', 'workflow', 'is_active']);
            $configHashes['document_templates'] = hash('sha256', $rows->map(
                fn ($r): string => "{$r->id}:{$r->code}:{$r->approval_type}:{$r->workflow}:" . (int) $r->is_active
            )->implode('|'));
        }

        return response()->json([
            'checked_at' => now()->toIso8601String(),
            'schema_hash' => $schemaHash,
            'security_counts' => $securityCounts,
            'users' => $usersSummary,
            'rbac' => $rbacSummary,
            'audit_logs' => $auditLogsSummary,
            'config_hashes' => $configHashes,
            'tables_approx' => $tablesApprox,
        ])->header('Cache-Control', 'no-store');
    }
}
