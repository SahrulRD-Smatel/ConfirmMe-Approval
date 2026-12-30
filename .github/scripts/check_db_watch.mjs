import fs from 'node:fs';
import path from 'node:path';

const args = process.argv.slice(2);
const readArg = (flag) => {
  const idx = args.indexOf(flag);
  return idx !== -1 && args[idx + 1] ? args[idx + 1] : null;
};

const baselinePath = readArg('--baseline') || process.env.DB_WATCH_BASELINE || '.github/db-watch-baseline.json';
const inputFile = readArg('--input-file') || null;
const printBaseline = args.includes('--print-baseline') || process.env.PRINT_BASELINE === 'true';
const summaryPath = process.env.GITHUB_STEP_SUMMARY || null;

function isPlainObject(value) {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function addSummary(markdown) {
  if (!summaryPath) return;
  fs.appendFileSync(summaryPath, `${markdown}\n`, 'utf8');
}

function formatValue(value) {
  if (value === undefined) return '(tidak ada)';
  if (value === null) return 'null';
  return String(value);
}

function shortenHash(value) {
  const s = formatValue(value);
  return s.length > 16 ? `${s.slice(0, 12)}...${s.slice(-4)}` : s;
}

function sanitizeCandidateBaseline(current, previousBaseline) {
  return {
    baseline_captured_at: current.checked_at || new Date().toISOString(),
    schema_hash: current.schema_hash,
    security_counts: current.security_counts,
    monotonic_tables: previousBaseline.monotonic_tables || [
      'audit_logs',
      'documents',
      'document_approvals',
      'purchase_orders',
      'invoices',
      'bpd_periods',
      'bpd_topups',
      'bpd_expenses',
    ],
    users: {
      total: current.users?.total,
      active: current.users?.active,
      soft_deleted: current.users?.soft_deleted,
      max_id: current.users?.max_id,
      state_hash: current.users?.state_hash,
    },
    rbac: {
      roles_hash: current.rbac?.roles_hash,
      role_permissions_hash: current.rbac?.role_permissions_hash,
      direct_permissions_count: current.rbac?.direct_permissions_count,
      direct_permissions_hash: current.rbac?.direct_permissions_hash,
      role_assignments_hash: current.rbac?.role_assignments_hash,
      users_by_role: current.rbac?.users_by_role,
    },
    audit_logs: {
      total: current.audit_logs?.total,
      max_id: current.audit_logs?.max_id,
    },
    config_hashes: current.config_hashes,
  };
}

function loadBaseline(filePath) {
  const resolved = path.resolve(filePath);
  if (!fs.existsSync(resolved)) {
    throw new Error(`File baseline tidak ditemukan: ${filePath}`);
  }
  const data = JSON.parse(fs.readFileSync(resolved, 'utf8'));
  if (!isPlainObject(data)) {
    throw new Error('Format file baseline tidak valid (harus JSON object).');
  }
  return data;
}

async function fetchSnapshot() {
  if (inputFile) {
    const raw = fs.readFileSync(path.resolve(inputFile), 'utf8');
    return JSON.parse(raw);
  }

  const urlRaw = (process.env.DB_WATCH_URL || '').trim();
  const token = (process.env.DB_WATCH_TOKEN || '').trim();

  if (!urlRaw || !token) {
    throw new Error('Secret DB_WATCH_URL dan DB_WATCH_TOKEN wajib diisi di GitHub Repository Secrets.');
  }

  let parsedUrl;
  try {
    parsedUrl = new URL(urlRaw);
  } catch {
    throw new Error('Format DB_WATCH_URL tidak valid.');
  }

  const isLocal = parsedUrl.hostname === 'localhost' || parsedUrl.hostname === '127.0.0.1';
  if (parsedUrl.protocol !== 'https:' && !isLocal) {
    throw new Error('DB_WATCH_URL wajib menggunakan HTTPS agar token tidak terkirim dalam plaintext.');
  }

  let response;
  try {
    response = await fetch(parsedUrl.toString(), {
      method: 'GET',
      headers: {
        'X-Watch-Token': token,
        Accept: 'application/json',
        'Cache-Control': 'no-store',
      },
      redirect: 'error',
      signal: AbortSignal.timeout(20000),
    });
  } catch (err) {
    const code = err?.name || 'NetworkError';
    throw new Error(`Gagal menghubungi endpoint db-watch (${code}).`);
  }

  if (response.status !== 200) {
    const hint =
      response.status === 404
        ? ' (periksa DB_WATCH_URL, DB_WATCH_TOKEN, dan pastikan DB_WATCH_ALLOWED_IPS di server tidak memblokir runner)'
        : response.status === 429
          ? ' (terkena rate limit)'
          : '';
    throw new Error(`Endpoint db-watch mengembalikan HTTP ${response.status}${hint}.`);
  }

  const contentType = response.headers.get('content-type') || '';
  if (!contentType.toLowerCase().includes('application/json')) {
    throw new Error(`Endpoint db-watch tidak mengembalikan JSON (content-type: ${contentType || 'kosong'}).`);
  }

  try {
    return await response.json();
  } catch {
    throw new Error('Respons JSON dari endpoint db-watch tidak valid.');
  }
}

function compareSnapshots(baseline, current) {
  const findings = [];
  const addFinding = (severity, area, expected, actual, note) => {
    findings.push({ severity, area, expected, actual, note });
  };

  const requiredSections = ['schema_hash', 'security_counts', 'users', 'rbac', 'audit_logs', 'config_hashes'];
  for (const key of requiredSections) {
    if (current[key] === undefined || current[key] === null) {
      addFinding('CRITICAL', key, 'ada', 'hilang', 'Struktur respons endpoint tidak lengkap.');
    }
  }

  if (current.schema_hash !== baseline.schema_hash) {
    addFinding(
      'CRITICAL',
      'schema_hash',
      shortenHash(baseline.schema_hash),
      shortenHash(current.schema_hash),
      'Struktur tabel/kolom database berubah.'
    );
  }

  if (isPlainObject(baseline.users) && isPlainObject(current.users)) {
    for (const field of ['total', 'active', 'soft_deleted', 'max_id', 'state_hash']) {
      if (current.users[field] !== baseline.users[field]) {
        const expected = field === 'state_hash' ? shortenHash(baseline.users[field]) : formatValue(baseline.users[field]);
        const actual = field === 'state_hash' ? shortenHash(current.users[field]) : formatValue(current.users[field]);
        addFinding('ALERT', `users.${field}`, expected, actual, 'Perubahan jumlah/status akun user.');
      }
    }
  }

  if (isPlainObject(baseline.rbac) && isPlainObject(current.rbac)) {
    const rbacExactFields = [
      ['roles_hash', 'CRITICAL', 'Daftar role berubah.'],
      ['role_permissions_hash', 'CRITICAL', 'Mapping permission pada role berubah.'],
      ['direct_permissions_count', 'CRITICAL', 'Ada perubahan direct permission user.'],
      ['direct_permissions_hash', 'CRITICAL', 'Hash direct permission berubah.'],
      ['role_assignments_hash', 'CRITICAL', 'Penugasan role ke user berubah.'],
    ];
    for (const [field, severity, note] of rbacExactFields) {
      if (current.rbac[field] !== baseline.rbac[field]) {
        const isHash = field.endsWith('_hash');
        const effectiveNote =
          field === 'direct_permissions_count' &&
          typeof current.rbac[field] === 'number' &&
          current.rbac[field] > 0
            ? 'ESKALASI: Terdeteksi direct permission (model_has_permissions > 0).'
            : note;
        addFinding(
          severity,
          `rbac.${field}`,
          isHash ? shortenHash(baseline.rbac[field]) : formatValue(baseline.rbac[field]),
          isHash ? shortenHash(current.rbac[field]) : formatValue(current.rbac[field]),
          effectiveNote
        );
      }
    }

    if (isPlainObject(baseline.rbac.users_by_role) && isPlainObject(current.rbac.users_by_role)) {
      const roles = new Set([
        ...Object.keys(baseline.rbac.users_by_role),
        ...Object.keys(current.rbac.users_by_role),
      ]);
      for (const role of [...roles].sort()) {
        const exp = baseline.rbac.users_by_role[role];
        const act = current.rbac.users_by_role[role];
        if (exp !== act) {
          addFinding('ALERT', `rbac.users_by_role.${role}`, formatValue(exp), formatValue(act), 'Distribusi jumlah user per role berubah.');
        }
      }
    }
  }

  if (isPlainObject(baseline.audit_logs) && isPlainObject(current.audit_logs)) {
    for (const field of ['total', 'max_id']) {
      const exp = baseline.audit_logs[field];
      const act = current.audit_logs[field];
      if (typeof act !== 'number') {
        addFinding('CRITICAL', `audit_logs.${field}`, formatValue(exp), formatValue(act), 'Nilai audit log tidak valid.');
      } else if (act < exp) {
        addFinding('CRITICAL', `audit_logs.${field}`, `>= ${exp}`, String(act), 'Audit log turun (indikasi penghapusan/truncate).');
      } else if (act > exp) {
        addFinding('INFO', `audit_logs.${field}`, `>= ${exp}`, String(act), 'Bertambah (aktivitas aplikasi normal).');
      }
    }
  }

  if (isPlainObject(baseline.config_hashes) && isPlainObject(current.config_hashes)) {
    const keys = new Set([
      ...Object.keys(baseline.config_hashes),
      ...Object.keys(current.config_hashes),
    ]);
    for (const key of [...keys].sort()) {
      const exp = baseline.config_hashes[key];
      const act = current.config_hashes[key];
      if (exp !== act) {
        addFinding(
          'CRITICAL',
          `config_hashes.${key}`,
          shortenHash(exp),
          shortenHash(act),
          'Konfigurasi inti berubah (workflow/fitur/departemen/template).'
        );
      }
    }
  }

  if (isPlainObject(baseline.security_counts) && isPlainObject(current.security_counts)) {
    const monotonic = new Set(Array.isArray(baseline.monotonic_tables) ? baseline.monotonic_tables : []);
    const tables = new Set([
      ...Object.keys(baseline.security_counts),
      ...Object.keys(current.security_counts),
    ]);

    for (const table of [...tables].sort()) {
      const hasExp = Object.prototype.hasOwnProperty.call(baseline.security_counts, table);
      const hasAct = Object.prototype.hasOwnProperty.call(current.security_counts, table);
      const exp = baseline.security_counts[table];
      const act = current.security_counts[table];

      if (hasExp && !hasAct) {
        addFinding('CRITICAL', `security_counts.${table}`, formatValue(exp), '(hilang)', 'Tabel yang dipantau tidak ada di respons.');
        continue;
      }

      if (!hasExp && hasAct) {
        addFinding('WARNING', `security_counts.${table}`, '(belum ada)', formatValue(act), 'Tabel baru muncul pada daftar pemantauan.');
        continue;
      }

      if (typeof act !== 'number') {
        addFinding('CRITICAL', `security_counts.${table}`, formatValue(exp), formatValue(act), 'Nilai hitungan baris tidak valid.');
        continue;
      }

      if (monotonic.has(table)) {
        if (act < exp) {
          addFinding('CRITICAL', `security_counts.${table}`, `>= ${exp}`, String(act), 'Jumlah baris berkurang (indikasi penghapusan data).');
        } else if (act > exp) {
          addFinding('INFO', `security_counts.${table}`, `>= ${exp}`, String(act), 'Bertambah (penggunaan normal).');
        }
      } else if (act !== exp) {
        addFinding('ALERT', `security_counts.${table}`, String(exp), String(act), 'Jumlah baris tabel master/keamanan berubah.');
      }
    }
  }

  return findings;
}

function renderReport(baseline, current, findings) {
  const blocking = findings.filter((f) => f.severity === 'CRITICAL' || f.severity === 'ALERT');
  const warnings = findings.filter((f) => f.severity === 'WARNING');
  const infos = findings.filter((f) => f.severity === 'INFO');

  const statusText = blocking.length > 0 ? 'PERINGATAN - PERUBAHAN TERDETEKSI' : 'AMAN - SESUAI BASELINE';
  console.log(`Status       : ${statusText}`);
  console.log(`Checked at   : ${current.checked_at || '-'}`);
  console.log(`Baseline at  : ${baseline.baseline_captured_at || '-'}`);
  console.log(`Blocking     : ${blocking.length} | Warning: ${warnings.length} | Info: ${infos.length}`);

  const lines = [
    `## DB Integrity Watch: ${statusText}`,
    '',
    `- **Checked at:** \`${current.checked_at || '-'}\``,
    `- **Baseline captured at:** \`${baseline.baseline_captured_at || '-'}\``,
    `- **Ringkasan:** ${blocking.length} blocking (\`CRITICAL\`/\`ALERT\`), ${warnings.length} \`WARNING\`, ${infos.length} \`INFO\``,
    '',
  ];

  if (findings.length > 0) {
    lines.push('| Level | Field | Baseline | Saat Ini | Keterangan |');
    lines.push('|---|---|---|---|---|');
    console.log('\nRincian Temuan:');
    for (const f of findings) {
      console.log(`- [${f.severity}] ${f.area}: baseline=${f.expected}, current=${f.actual} (${f.note})`);
      lines.push(`| \`${f.severity}\` | \`${f.area}\` | \`${f.expected}\` | \`${f.actual}\` | ${f.note} |`);
    }
  } else {
    lines.push('Seluruh hash dan count sama persis dengan baseline.');
    console.log('Seluruh hash dan count sama persis dengan baseline.');
  }

  if (blocking.length > 0) {
    lines.push('');
    lines.push('> Jika perubahan ini disengaja (mis. tambah karyawan, ubah template, atau migrasi), verifikasi di Audit Logs lalu perbarui `.github/db-watch-baseline.json` melalui commit Git.');
  }

  if (printBaseline) {
    const candidate = JSON.stringify(sanitizeCandidateBaseline(current, baseline), null, 2);
    console.log('\n--- CANDIDATE BASELINE JSON ---');
    console.log(candidate);
    lines.push('', '### Candidate Baseline JSON (salin hanya setelah perubahan terverifikasi)', '```json', candidate, '```');
  }

  addSummary(lines.join('\n'));
  return blocking.length;
}

async function main() {
  try {
    const baseline = loadBaseline(baselinePath);
    const current = await fetchSnapshot();

    if (!isPlainObject(current)) {
      throw new Error('Respons db-watch bukan JSON object.');
    }

    const findings = compareSnapshots(baseline, current);
    const blockingCount = renderReport(baseline, current, findings);

    if (blockingCount > 0) {
      process.exitCode = 1;
    }
  } catch (err) {
    const message = err instanceof Error ? err.message : 'Kesalahan tidak diketahui.';
    console.error(`ERROR: ${message}`);
    addSummary(`## DB Integrity Watch: ERROR\n\n- ${message}`);
    process.exitCode = 1;
  }
}

main();
