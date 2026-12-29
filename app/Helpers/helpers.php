<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

if (!function_exists('format_acronyms')) {
    /**
     * Capitalize common business, organizational, and technical acronyms/abbreviations.
     * e.g. "Manager Hrga"  → "Manager HRGA"
     *      "Staff Ga"      → "Staff GA"
     *      "Atk"           → "ATK"
     *      "P3k"           → "P3K"
     *      "Direktur It"   → "Direktur IT"
     *      "Foto Sim A"    → "Foto SIM A"
     */
    function format_acronyms(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        static $acronyms = [
            'HRGA',
            'HRD',
            'GA',
            'HR',
            'IT',
            'SPV',
            'SOP',
            'KPI',
            'ATK',
            'P3K',
            'PO',
            'DO',
            'PR',
            'RFQ',
            'BAST',
            'SPK',
            'MOU',
            'SLA',
            'SIM',
            'KTP',
            'NPWP',
            'NIP',
            'NIK',
            'BPJS',
            'SK',
            'STNK',
            'BPKB',
            'PDF',
            'QR',
            'URL',
            'IP',
            'UI',
            'UX',
            'WIB',
            'WITA',
            'WIT',
            'IDR',
            'USD',
            'PPN',
            'PPH',
            'GMH',
            'ODC',
            'CEO',
            'CFO',
            'COO',
            'CTO',
            'HQ',
            'SIG',
            'ADM',
            'OPS',
            'GM',
        ];

        static $regex = null;
        if ($regex === null) {
            usort($acronyms, function ($a, $b) {
                $diff = strlen($b) - strlen($a);
                return $diff !== 0 ? $diff : strcmp($a, $b);
            });
            $pattern = implode('|', array_map(fn($a) => preg_quote($a, '/'), $acronyms));
            $regex = '/\b(' . $pattern . ')\b/i';
        }

        return preg_replace_callback($regex, function ($matches) {
            return strtoupper($matches[0]);
        }, $text);
    }
}

if (!function_exists('role_label')) {
    /**
     * Convert a role slug to a human-readable label.
     * e.g. "direktur_finance" → "Direktur Finance"
     *      "manager_hrga"     → "Manager HRGA"
     *      "ga"               → "Staff GA"
     *      "hrd_coordinator"  → "HRD Coordinator"
     *      "presiden_direktur" → "Presiden Direktur"
     */
    function role_label(?string $role): string
    {
        if (!$role) return '-';

        $role = preg_replace('/^(role:|user:|hierarchy:)/', '', trim($role));

        // Use config role_labels if defined
        $configLabels = function_exists('config') ? config('workflow.role_labels', []) : [];
        if (isset($configLabels[$role])) {
            return format_acronyms($configLabels[$role]);
        }

        // Special mappings for non-obvious names (case-insensitive)
        $labels = [
            'atasan_langsung' => 'Atasan Langsung',
            'direktur' => 'Direktur Divisi',
            'admin' => 'Administrator',
            'staff' => 'Staff',
            'supervisor' => 'Supervisor',
            'manager' => 'Manager',
            'hrd' => 'HRD',
            'hrd_coordinator' => 'HRD Coordinator',
            'finance' => 'Finance',
            'manager_finance' => 'Manager Finance',
            'purchasing' => 'Purchasing',
            'direktur_hr' => 'Direktur HR',
            'direktur_finance' => 'Direktur Finance',
            'direktur_it' => 'Direktur IT',
            'direktur_sales' => 'Direktur Sales',
            'direktur_operasional' => 'Direktur Operasional',
            'direktur_legal' => 'Direktur Legal',
            'presiden_direktur' => 'Presiden Direktur',
            'ga' => 'Staff GA',
            'staff_ga' => 'Staff GA',
            'manager_hrga' => 'Manager HRGA',
            'hrga' => 'HRGA',
            'admin_operasional' => 'Admin Operasional',
            'it_internal' => 'IT Internal',
            'staff_it' => 'Staff IT',
            'it_spv' => 'IT SPV',
            'spv_it' => 'IT SPV',
            'spv' => 'SPV',
        ];

        $normalized = strtolower(str_replace([' ', '-'], '_', $role));
        $label = $labels[$role] ?? $labels[$normalized] ?? ucwords(str_replace('_', ' ', $role));
        return format_acronyms($label);
    }
}

if (!function_exists('matches_keyword_boundary')) {
    /**
     * Check if a keyword appears as a standalone token delimited by start/end, space, underscore, or hyphen.
     * Prevents substring collisions such as "ga" matching "Direktur Legal".
     */
    function matches_keyword_boundary(string $haystack, string $keyword): bool
    {
        $needle = trim($keyword);
        if ($haystack === '' || $needle === '') {
            return false;
        }

        return preg_match('/(^|[\s_-])' . preg_quote($needle, '/') . '([\s_-]|$)/i', $haystack) === 1;
    }
}

if (!function_exists('is_hr_department')) {
    /**
     * Dynamically determine if a department belongs to HR/HRGA using departments.director_role first.
     */
    function is_hr_department(?string $department): bool
    {
        $dept = trim((string) $department);
        if ($dept === '') {
            return false;
        }

        try {
            $directorRole = \App\Models\Department::directorRoleFor($dept);
            if ($directorRole && matches_keyword_boundary($directorRole, 'hr')) {
                return true;
            }
        } catch (\Throwable) {
            // Fallback to token matching when departments table is unavailable
        }

        foreach (['human resources', 'hrga', 'hrd', 'sdm', 'hr'] as $kw) {
            if (matches_keyword_boundary($dept, $kw)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('is_finance_department')) {
    /**
     * Dynamically determine if a department belongs to Finance/Accounting using departments.director_role first.
     */
    function is_finance_department(?string $department): bool
    {
        $dept = trim((string) $department);
        if ($dept === '') {
            return false;
        }

        try {
            $directorRole = \App\Models\Department::directorRoleFor($dept);
            if ($directorRole && matches_keyword_boundary($directorRole, 'finance')) {
                return true;
            }
        } catch (\Throwable) {
            // Fallback to token matching when departments table is unavailable
        }

        foreach (['finance', 'keuangan', 'accounting'] as $kw) {
            if (matches_keyword_boundary($dept, $kw)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('feature_active')) {
    /**
     * Check if a system feature is active.
     *
     * @param string $key The feature key (e.g., 'module_finance')
     * @return bool
     */
    function feature_active(string $key): bool
    {
        return Cache::remember("system_feature_{$key}", 3600, function () use ($key) {
            $feature = DB::table('system_features')->where('key', $key)->first();
            
            // If feature doesn't exist:
            // Language switch defaults to false (Indonesian only by default)
            // Other system modules default to true to prevent breaking
            if (!$feature) {
                return $key === 'feature_language_switch' ? false : true;
            }
            
            return (bool) $feature->is_active;
        });
    }
}

if (!function_exists('format_compact_idr')) {
    /**
     * Format an IDR amount compactly while preserving meaningful precision
     * (up to 2 decimals for Triliun/Miliar so partial usage isn't rounded away).
     */
    function format_compact_idr(float|int|string|null $value, int $billionDecimals = 2, int $millionDecimals = 1): string
    {
        $amount = (float) ($value ?? 0);
        $abs = abs($amount);

        if ($abs < 0.01) {
            return 'Rp 0';
        }

        $trimFormatted = static function (float $scaled, int $decimals): string {
            $formatted = number_format($scaled, $decimals, ',', '.');
            if ($decimals > 0) {
                $formatted = rtrim(rtrim($formatted, '0'), ',');
            }
            return $formatted;
        };

        if ($abs >= 1000000000000) {
            return 'Rp ' . $trimFormatted($amount / 1000000000000, $billionDecimals) . ' T';
        }

        if ($abs >= 1000000000) {
            return 'Rp ' . $trimFormatted($amount / 1000000000, $billionDecimals) . ' M';
        }

        if ($abs >= 1000000) {
            return 'Rp ' . $trimFormatted($amount / 1000000, $millionDecimals) . ' Jt';
        }

        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
