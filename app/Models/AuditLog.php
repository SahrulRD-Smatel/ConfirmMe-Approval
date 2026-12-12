<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class AuditLog extends Model
{
    use HasFactory;

    private const EVENT_META = [
        'login' => ['label' => 'Login', 'icon' => 'arrow-right-on-rectangle', 'color' => 'green'],
        'logout' => ['label' => 'Logout', 'icon' => 'arrow-left-on-rectangle', 'color' => 'gray'],
        'login_failed' => ['label' => 'Login Gagal', 'icon' => 'exclamation-triangle', 'color' => 'red'],
        'password_reset' => ['label' => 'Reset Password', 'icon' => 'key', 'color' => 'yellow'],
        'created' => ['label' => 'Data Dibuat', 'icon' => 'plus-circle', 'color' => 'green'],
        'updated' => ['label' => 'Data Diubah', 'icon' => 'pencil-square', 'color' => 'blue'],
        'deleted' => ['label' => 'Data Dihapus', 'icon' => 'trash', 'color' => 'red'],
        'activated' => ['label' => 'Diaktifkan', 'icon' => 'check-circle', 'color' => 'green'],
        'deactivated' => ['label' => 'Dinonaktifkan', 'icon' => 'x-circle', 'color' => 'red'],
        'duplicated' => ['label' => 'Diduplikasi', 'icon' => 'document-duplicate', 'color' => 'blue'],
        'reset' => ['label' => 'Direset ke Default', 'icon' => 'arrow-path', 'color' => 'yellow'],
        'restored' => ['label' => 'Data Dipulihkan', 'icon' => 'arrow-path', 'color' => 'green'],
        'exported' => ['label' => 'Data Diekspor', 'icon' => 'arrow-down-tray', 'color' => 'blue'],
        'imported' => ['label' => 'Data Diimpor', 'icon' => 'arrow-up-tray', 'color' => 'blue'],
        'attendance_imported' => ['label' => 'Impor Absensi', 'icon' => 'arrow-up-tray', 'color' => 'blue'],
        'bpd_imported' => ['label' => 'Impor Laporan BPD', 'icon' => 'arrow-up-tray', 'color' => 'blue'],
    ];

    private const MODEL_LABELS = [
        'User' => 'User',
        'Role' => 'Role',
        'Department' => 'Departemen',
        'DocumentTemplate' => 'Template Dokumen',
        'WorkflowSetting' => 'Konfigurasi Workflow',
        'Document' => 'Dokumen',
        'BpdPeriod' => 'Periode BPD',
        'BpdTopup' => 'Penambahan Anggaran BPD',
        'BpdExpense' => 'Pengeluaran BPD',
    ];

    private const FIELD_LABELS = [
        'name' => 'Nama',
        'email' => 'Email',
        'role' => 'Role',
        'direct_permissions' => 'Izin Khusus User',
        'department' => 'Departemen',
        'position' => 'Jabatan',
        'employee_id' => 'ID Karyawan',
        'phone' => 'Telepon',
        'is_active' => 'Status Aktif',
        'password_changed' => 'Kata Sandi',
        'code' => 'Kode',
        'director_role' => 'Direktur Divisi',
        'sort_order' => 'Urutan',
        'affected_users_count' => 'User Tersinkron',
        'permissions' => 'Hak Akses',
        'permissions_added' => 'Hak Akses Ditambah',
        'permissions_removed' => 'Hak Akses Dicabut',
        'description' => 'Deskripsi',
        'approval_type' => 'Tipe Approval',
        'workflow' => 'Susunan Approver',
        'fields_count' => 'Jumlah Kolom Dinamis',
        'dynamic_fields_summary' => 'Kolom Dinamis',
        'notify_roles' => 'Pihak Diberitahu',
        'workflow_signers_summary' => 'Penandatangan PDF',
        'pdf_layout' => 'Layout PDF',
        'document_category' => 'Kategori Dokumen',
        'workflow_impact' => 'Dampak Workflow',
        'source_template' => 'Template Sumber',
        'setting_key' => 'Kunci Pengaturan',
        'role_hierarchy' => 'Hierarki Role',
        'functional_roles' => 'Role Fungsional',
        'feature_key' => 'Kunci Fitur',
        'reason' => 'Alasan',
        'source' => 'Sumber Aksi',
        'total_rows' => 'Total Baris',
        'imported_records' => 'Data Baru',
        'updated_records' => 'Data Diperbarui',
        'skipped_records' => 'Data Dilewati',
        'failed_records' => 'Data Gagal',
        'file_name' => 'Nama File',
        'file_size_kb' => 'Ukuran File (KB)',
        'opening_balance' => 'Saldo Awal',
        'manual_opening_balance' => 'Saldo Awal Manual',
        'closing_balance' => 'Sisa Anggaran',
        'total_topup' => 'Penambahan Anggaran',
        'total_expense' => 'Total Pengeluaran',
        'status' => 'Status',
        'topup_date' => 'Tanggal Top-Up',
        'expense_date' => 'Tanggal Transaksi',
        'amount' => 'Nominal',
        'unit_cost' => 'Biaya Satuan',
        'quantity' => 'Jumlah',
        'total_amount' => 'Total Biaya',
        'person_name' => 'Personil / Keterangan',
        'project_name' => 'Nama Project',
        'category' => 'Kategori',
        'title' => 'Judul / Akomodasi',
        'notes' => 'Catatan',
        'document_id' => 'Dokumen Referensi',
        'budget_id' => 'Budget Finance',
        'synced_budget_amount' => 'Realisasi Budget Tersinkron',
        'finance_sync_mode' => 'Integrasi Keuangan / BPD',
    ];

    protected $fillable = [
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'url',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    /**
     * Get the user
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the auditable model
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Create an audit log
     */
    public static function log(string $event, $model = null, array $oldValues = [], array $newValues = []): self
    {
        $req = function_exists('request') ? request() : null;
        $clip = static fn (?string $val, int $max = 255): ?string => $val !== null && $val !== ''
            ? mb_substr($val, 0, $max, 'UTF-8')
            : null;

        return self::create([
            'user_id' => auth()->id(),
            'event' => $clip($event, 255) ?? 'unknown',
            'auditable_type' => $model ? $clip(get_class($model), 255) : null,
            'auditable_id' => $model ? $model->id : null,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => $clip($req?->ip(), 255),
            'user_agent' => $clip($req?->userAgent(), 255),
            'url' => $req?->fullUrl(),
        ]);
    }

    /**
     * Find event keys whose localized or canonical labels match a search keyword.
     *
     * @return array<int, string>
     */
    public static function matchingEventsForSearch(string $keyword): array
    {
        $needle = mb_strtolower(trim($keyword), 'UTF-8');
        if ($needle === '') {
            return [];
        }

        $matched = [];
        foreach (self::EVENT_META as $event => $meta) {
            $canonical = mb_strtolower($meta['label'], 'UTF-8');
            $localized = mb_strtolower(__($meta['label']), 'UTF-8');
            if (str_contains($canonical, $needle) || str_contains($localized, $needle) || str_contains($event, $needle)) {
                $matched[] = $event;
            }
        }

        return $matched;
    }

    /**
     * Safely preload auditable models in batches without throwing on deleted/unknown classes.
     */
    public static function preloadAuditables(Collection $logs): void
    {
        $grouped = $logs
            ->filter(fn ($log) => $log instanceof self && $log->auditable_type && $log->auditable_id)
            ->groupBy('auditable_type');

        foreach ($grouped as $type => $group) {
            if (!is_string($type) || !class_exists($type) || !is_subclass_of($type, Model::class)) {
                foreach ($group as $log) {
                    $log->setRelation('auditable', null);
                }
                continue;
            }

            $ids = $group->pluck('auditable_id')->unique()->values()->all();
            $query = in_array(SoftDeletes::class, class_uses_recursive($type), true)
                ? $type::withTrashed()
                : $type::query();

            $models = $query->whereIn((new $type())->getKeyName(), $ids)->get()->keyBy(fn ($m) => $m->getKey());

            foreach ($group as $log) {
                $log->setRelation('auditable', $models->get($log->auditable_id));
            }
        }
    }

    /**
     * Build a normalized diff between before and after attribute arrays.
     *
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public static function buildDiff(array $before, array $after): array
    {
        $old = [];
        $new = [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($keys as $key) {
            $oldVal = $before[$key] ?? null;
            $newVal = $after[$key] ?? null;

            $normOld = $oldVal === '' ? null : $oldVal;
            $normNew = $newVal === '' ? null : $newVal;

            if ($normOld !== $normNew) {
                $old[$key] = $normOld;
                $new[$key] = $normNew;
            }
        }

        return ['old' => $old, 'new' => $new];
    }

    /**
     * Log only the fields that actually changed between two snapshots.
     */
    public static function logChanges(
        string $event,
        $model,
        array $before,
        array $after,
        array $meta = [],
        array $extraNew = []
    ): ?self {
        $diff = self::buildDiff($before, $after);

        if (empty($diff['old']) && empty($diff['new']) && empty($extraNew)) {
            return null;
        }

        $newValues = array_merge($meta, $diff['new'], $extraNew);

        return self::log($event, $model, $diff['old'], $newValues);
    }

    public static function labelForEvent(string $event): string
    {
        $label = self::EVENT_META[$event]['label'] ?? ucfirst(str_replace('_', ' ', $event));

        return __($label);
    }

    public static function colorForEvent(string $event): string
    {
        return self::EVENT_META[$event]['color'] ?? 'gray';
    }

    public static function fieldLabel(string $key): string
    {
        return __(self::FIELD_LABELS[$key] ?? ucwords(str_replace('_', ' ', $key)));
    }

    public static function formatValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if ($key === 'is_active') {
            return $value ? __('Aktif') : __('Nonaktif');
        }

        if ($key === 'password_changed') {
            return $value ? __('Diperbarui') : '-';
        }

        if (in_array($key, ['role', 'director_role'], true) && is_string($value)) {
            return function_exists('role_label') ? role_label($value) : $value;
        }

        if ($key === 'status' && in_array((string) $value, ['open', 'closed'], true)) {
            return $value === 'closed' ? __('Terkunci') : __('Terbuka');
        }

        if ($key === 'reason') {
            return match ($value) {
                'invalid_credentials' => __('Email atau kata sandi salah'),
                'inactive_account' => __('Akun nonaktif'),
                default => (string) $value,
            };
        }

        if ($key === 'source') {
            return match ($value) {
                'profile' => __('Halaman Profil'),
                'forgot_password' => __('Lupa Kata Sandi'),
                default => (string) $value,
            };
        }

        if ($key === 'workflow_impact') {
            return match ($value) {
                'auto_rejected_pending' => __('Dokumen pending terkait ditolak otomatis'),
                default => (string) $value,
            };
        }

        if (is_bool($value)) {
            return $value ? __('Ya') : __('Tidak');
        }

        if (is_array($value)) {
            if ($value === []) {
                return '-';
            }

            if (array_is_list($value)) {
                $roleListKeys = ['workflow', 'functional_roles', 'notify_roles'];

                return implode(', ', array_map(
                    static fn ($item) => in_array($key, $roleListKeys, true) && is_string($item) && function_exists('role_label')
                        ? role_label($item)
                        : (is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE)),
                    $value
                ));
            }

            $pairs = [];
            foreach ($value as $k => $v) {
                $kLabel = function_exists('role_label') && $key === 'role_hierarchy'
                    ? role_label((string) $k)
                    : (string) $k;
                $vLabel = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
                $pairs[] = "{$kLabel}: {$vLabel}";
            }

            return implode(', ', $pairs);
        }

        return (string) $value;
    }

    /**
     * Resolve the target model safely, including soft-deleted models.
     */
    public function resolveAuditable(): ?Model
    {
        if (!$this->auditable_type || !$this->auditable_id) {
            return null;
        }

        if ($this->relationLoaded('auditable')) {
            $loaded = $this->getRelation('auditable');
            if ($loaded !== null) {
                return $loaded;
            }
        }

        if (!class_exists($this->auditable_type)) {
            return null;
        }

        $class = $this->auditable_type;
        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            return $class::withTrashed()->find($this->auditable_id);
        }

        return $class::find($this->auditable_id);
    }

    /**
     * Human-readable actor name, supporting unauthenticated events such as failed login.
     */
    public function getActorNameAttribute(): string
    {
        if ($this->user) {
            return $this->user->name;
        }

        $email = $this->new_values['email'] ?? $this->old_values['email'] ?? null;
        if ($this->event === 'login_failed' && $email) {
            return (string) $email;
        }

        return __('Sistem');
    }

    /**
     * Human-readable target label (model type, name/code, and ID).
     */
    public function getTargetSummaryAttribute(): string
    {
        $old = is_array($this->old_values) ? $this->old_values : [];
        $new = is_array($this->new_values) ? $this->new_values : [];
        $auditable = $this->resolveAuditable();

        $resolvedName = $auditable?->name
            ?? $auditable?->title
            ?? $auditable?->key
            ?? $new['_target']
            ?? $old['_target']
            ?? $new['name']
            ?? $old['name']
            ?? null;

        if ($this->auditable_type) {
            $base = class_basename($this->auditable_type);
            $typeLabel = __(self::MODEL_LABELS[$base] ?? $base);
            if ($resolvedName) {
                return "{$typeLabel}: {$resolvedName} (#{$this->auditable_id})";
            }

            return "{$typeLabel} #{$this->auditable_id}";
        }

        if ($this->event === 'attendance_imported') {
            $fileName = $new['file_name'] ?? null;

            return $fileName ? __('Impor Absensi') . ": {$fileName}" : __('Impor Absensi');
        }

        if ($this->event === 'bpd_imported') {
            $fileName = $new['file_name'] ?? null;

            return $fileName ? __('Impor Laporan BPD') . ": {$fileName}" : __('Impor Laporan BPD');
        }

        if (isset($new['feature_key']) || isset($old['feature_key'])) {
            $label = $resolvedName ?? ($new['feature_key'] ?? $old['feature_key']);

            return __('Fitur Sistem') . ": {$label}";
        }

        if (!empty($new['_target'])) {
            return (string) $new['_target'];
        }

        if (!empty($old['_target'])) {
            return (string) $old['_target'];
        }

        if (!empty($new['email'])) {
            return (string) $new['email'];
        }

        return '-';
    }

    /**
     * Normalized per-field diff rows for UI tables and detail view.
     *
     * @return array<int, array{key: string, label: string, old: ?string, new: ?string}>
     */
    public function getChangeItemsAttribute(): array
    {
        $old = is_array($this->old_values) ? $this->old_values : [];
        $new = is_array($this->new_values) ? $this->new_values : [];
        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        $items = [];

        foreach ($keys as $key) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }

            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $oldRaw = $hasOld ? $old[$key] : null;
            $newRaw = $hasNew ? $new[$key] : null;

            if ($oldRaw === null && $newRaw === null) {
                continue;
            }

            $items[] = [
                'key' => (string) $key,
                'label' => self::fieldLabel((string) $key),
                'old' => $hasOld ? self::formatValue((string) $key, $oldRaw) : null,
                'new' => $hasNew ? self::formatValue((string) $key, $newRaw) : null,
            ];
        }

        return $items;
    }

    /**
     * Concise human-readable change summary for tables and PDF exports.
     */
    public function summarizeChanges(int $maxItems = 3): string
    {
        $items = $this->change_items;
        if (empty($items)) {
            if (!in_array((string) $this->event, ['login', 'logout'], true)) {
                return __('Detail tidak direkam (log lama)');
            }

            return '-';
        }

        $parts = [];
        foreach (array_slice($items, 0, $maxItems) as $item) {
            if ($item['old'] !== null && $item['new'] !== null) {
                $parts[] = "{$item['label']}: {$item['old']} -> {$item['new']}";
            } elseif ($item['new'] !== null) {
                $parts[] = "{$item['label']}: {$item['new']}";
            } elseif ($item['old'] !== null) {
                $parts[] = "{$item['label']}: {$item['old']}";
            }
        }

        $summary = implode(' • ', $parts);
        $remaining = count($items) - $maxItems;
        if ($remaining > 0) {
            $summary .= ' (+' . $remaining . ' ' . __('lainnya') . ')';
        }

        return $summary;
    }

    public function getChangeSummaryAttribute(): string
    {
        return $this->summarizeChanges(3);
    }

    public function getDescriptionAttribute(): string
    {
        return $this->summarizeChanges(5);
    }

    /**
     * Get event label
     */
    public function getEventLabelAttribute(): string
    {
        return self::labelForEvent((string) $this->event);
    }

    /**
     * Get event icon
     */
    public function getEventIconAttribute(): string
    {
        return self::EVENT_META[$this->event]['icon'] ?? 'information-circle';
    }

    /**
     * Get event color
     */
    public function getEventColorAttribute(): string
    {
        return self::colorForEvent((string) $this->event);
    }

    /**
     * Scope by event type
     */
    public function scopeEvent($query, string $event)
    {
        return $query->where('event', $event);
    }

    /**
     * Scope by user
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope by model
     */
    public function scopeForModel($query, string $type, int $id)
    {
        return $query->where('auditable_type', $type)
            ->where('auditable_id', $id);
    }

    /**
     * Scope for recent logs
     */
    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }
}
