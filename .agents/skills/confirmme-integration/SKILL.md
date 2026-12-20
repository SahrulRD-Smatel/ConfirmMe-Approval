---
name: confirmme-integration
description: >-
  Panduan arsitektur integrasi modular ConfirmMe (Laravel 12) dengan backend
  Finance Core & HR Core/HRIS (.NET 11 Web API dalam Docker), frontend SPA
  React 19 + TypeScript + Vite 8 (Node 26 LTS), PostgreSQL 19, OIDC SSO,
  kontrak REST API/Webhook (budgets/check, document-approved, payment-status,
  employee-sync), serta strategi cutover toggle system_features. Gunakan skill
  ini setiap kali membangun atau memperbarui API integrasi Laravel, service .NET,
  UI React, konfigurasi Docker, atau migrasi data.
---

# Panduan Integrasi Ekosistem ConfirmMe (.NET + React + Docker)

Dokumen rujukan utama di repositori:
- BRD/FRD & Kontrak Teknis: `docs/Project_Integration_DotNet_React/01_Dokumen_Bisnis_Analis_ConfirmMe_Enterprise.md`
- Project Charter, Agenda & Decision Log (`D-01` s.d. `D-07`): `docs/Project_Integration_DotNet_React/02_Project_Charter_dan_Agenda_Meeting.md`
- Spesifikasi UI Design System (Paritas Laravel <-> React 19): `docs/Project_Integration_DotNet_React/03_Design_System_ConfirmMe_React.md`
- Diagram Visual: `docs/Project_Integration_DotNet_React/images/` (`01` s.d. `04`)

---

## 1. Batas Tanggung Jawab Layanan (*Bounded Context*)

Jangan mencampur logika transaksi lintas batas layanan:

1. **ConfirmMe Core (Laravel 12 — `confirmme_db` MySQL 8)**
   - Pemilik sah (*System of Record*) untuk: **Dynamic Workflow Engine (`ApprovalWorkflowService`), Dynamic Form/Template Builder (`document_templates`), 2FA OTP Direktur, Cetak PDF Universal + Verifikasi QR SHA-256, Arsip Dokumen Abadi, & Ledger Operasional BPD HRD (`bpd_periods`, `bpd_topups`, `bpd_expenses`)**.
   - **Isolasi Node Laravel:** Build frontend Blade/Vite ConfirmMe tetap menggunakan Node `22`/`24` (via `.github/workflows/deploy.yml` atau Docker stage terpisah) agar terisolasi dari Node 26 milik proyek React+.NET.
   - Catatan Pengajuan ke Finance (**Model A — Rekomendasi Default**): Pemohon tetap mengajukan & melakukan approval berjenjang di ConfirmMe (`Supervisor -> Manager -> Finance [finance_review] -> Direktur`), lalu ConfirmMe berkomunikasi ke API .NET untuk cek saldo sebelum approval dan pengiriman komitmen setelah `approved`. *(Jika Decision Log `D-07` nanti memutuskan Model B, catat perubahan tersebut di dokumen Charter & skill ini terlebih dahulu sebelum implementasi.)*

2. **Finance Core & HR Core/HRIS API (`.NET 11.0` Modular Monolith in Docker — `finance_hris_db` PostgreSQL 19)**
   - **Pola Arsitektur (*Strangler Fig + Modular Monolith*):** Gunakan **1 solution/container API `.NET 11`** yang dipisah ketat per modul internal + schema PostgreSQL berbeda (dilarang membuat banyak micro-container terpisah sejak awal, dan dilarang *join* tabel langsung lintas schema):
     - `Modules.Finance` (schema `finance.*`): Master COA & Anggaran Departemen/Proyek, Purchase Order, Invoice AP/AR, Pembayaran Parsial/Lunas, Pencairan Non-PO, Jurnal & Laporan Keuangan Resmi, serta sinkronisasi budget Top-Up BPD.
     - `Modules.HrCore` (schema `hr.*`): Master Data Karyawan (NIP, Jabatan, Departemen, Kontrak, Rekening), Absensi & Geofencing Kantor, Cuti & Saldo Cuti, Pinjaman Karyawan, & Mesin Payroll (PPh21/BPJS/Jurnal Gaji).
     - `Modules.Approval` & `Modules.Bpd` (schema `approval.*` — *reserved untuk fase akhir pensiun Laravel*): disiapkan agar suatu hari seluruh ConfirmMe bisa bermigrasi utuh ke `.NET` tanpa mengubah React UI atau kontrak URL Reverse Proxy.
   - **Target & Docker Hardening:** **`net11.0`** (`11.0.1`, STS aktif hingga 14 Nov 2028) dengan base image non-root **`mcr.microsoft.com/dotnet/aspnet:11.0-noble-chiseled-extra`** (`glibc` + ICU `id-ID`), prasyarat CPU host **`x86-64-v2`**, verifikasi kompatibilitas NuGet (`Npgsql`, `FluentValidation`, `Serilog`, PDF/Queue) di Fase 0, serta rebuild bulanan (*Patch Tuesday*).

3. **Frontend Portal Baru (React 19 + TypeScript + Vite 8 + Node 26 LTS)**
   - Dibangun dengan **`node:26-alpine`** (Active LTS hingga Apr 2029) di Docker multi-stage build, lalu disajikan sebagai SPA statis ringan via **`nginx` non-root** (tanpa server Node.js SSR di production).
   - Stack standar: **React `19.x`**, **TypeScript (`strict: true`)**, **Vite `8.x`**, **TanStack Query**, **TanStack Table** (atau AG Grid untuk grid akuntansi/payroll besar), **React Hook Form + Zod**, **Tailwind CSS + shadcn/ui**.
   - Gunakan auto-generated client/DTO dari OpenAPI/Swagger milik .NET 11 (`Orval` atau `openapi-typescript`).
   - Wajib mengikuti standar visual **Flat Default Material** pada `03_Design_System_ConfirmMe_React.md` (Maroon primary `#82181a`/`#a52a2a`/`#c93030` & netral abu-abu, font `Inter`/`Plus Jakarta Sans`, `rounded-3xl` card/modal, `rounded-xl` button, tanpa emoji, tanpa gradient generatif).

4. **Identity Provider (OIDC/OAuth2 SSO) & Reverse Proxy**
   - Berjalan di Docker di bawah satu domain Reverse Proxy (Nginx/Traefik/Caddy) agar bebas CORS:
     - `/approvals`, `/documents`, `/reports/bpd`, `/verify/*` -> ConfirmMe Laravel
     - `/finance/*`, `/hris/*` -> React SPA
     - `/api/finance/*`, `/api/hris/*` -> .NET Web API

---

## 2. Aturan Wajib Komunikasi Lintas Service

1. **Zero Shared-DB Write:**
   - Service .NET **dilarang keras** menulis langsung ke tabel `confirmme_db` (terutama `documents`, `document_approvals`, `budgets`, `audit_logs`), dan Laravel **dilarang** menulis langsung ke `finance_hris_db`.
   - Seluruh pertukaran data mutasi wajib melalui endpoint kontrak di `routes/api.php` (Laravel) dan `/api/v1/...` (.NET).

2. **Keamanan Webhook & Anti-Duplikasi:**
   - Wajib menyertakan header:
     - `Authorization: Bearer <service-token / OIDC token>`
     - `X-Signature-HMAC-SHA256: <hmac>`
     - `X-Timestamp: <unix-epoch>` (tolak jika selisih > 5 menit)
     - `Idempotency-Key: <uuid>` (untuk semua `POST`/`PATCH`/`PUT` mutasi finansial/HR)
     - `X-Correlation-Id: <uuid>` (dicatat di `audit_logs` Laravel dan log audit/Serilog .NET)
   - Gunakan pola **Transactional Outbox** (`integration_outbox_events` + `php artisan integrations:dispatch-outbox`) dan tabel idempotensi (`integration_idempotency_keys`) agar event tidak hilang saat container lawan sedang restart/deploy.
   - **Format Kanonikal HMAC-SHA256** (`App\Services\IntegrationSignatureService`): `{unix_timestamp}\n{UPPER_METHOD}\n{path_tanpa_query}\n{raw_body}` -> lowercase hex `HMAC-SHA256` dengan secret `INTEGRATION_HMAC_SECRET`.
   - **Konfigurasi Env Laravel** (`config/services.php` -> `enterprise_integration`): `INTEGRATION_ENABLED=false`, `INTEGRATION_DOTNET_BASE_URL`, `INTEGRATION_SERVICE_TOKEN`, `INTEGRATION_HMAC_SECRET`, `INTEGRATION_MAX_CLOCK_SKEW_SECONDS=300`, `INTEGRATION_TIMEOUT_SECONDS=5`, `INTEGRATION_MAX_RETRIES=5`.

3. **Presisi Keuangan:**
   - Seluruh angka uang di .NET C#, API DTO, dan PostgreSQL/SQL wajib memakai `decimal(18,2)` (dilarang `float`/`double`).

---

## 3. Kontrak API Inti (ConfirmMe <-> .NET)

| Endpoint | Arah | Fungsi Utama |
|---|---|---|
| `GET /api/v1/finance/budgets/check` | ConfirmMe -> .NET | Cek ketersediaan `available_amount` budget departemen/COA real-time sebelum persetujuan Finance/Direktur. |
| `POST /api/v1/integrations/confirmme/document-approved` | ConfirmMe -> .NET | Mengirim payload dokumen `approved` (`po`, `budget_commit`, `bpd_ledger`, `loan`) + `items[]` & `approval_hash` secara idempoten. |
| `POST /api/v1/integrations/finance/payment-status` | .NET -> ConfirmMe | Callback status `partial` / `paid` / `cancelled` + nomor PO/Invoice eksternal agar status arsip & QR ConfirmMe tetap akurat. |
| `POST /api/v1/integrations/hris/employee-sync` | HRIS .NET -> ConfirmMe | Sinkronisasi karyawan baru, mutasi departemen/jabatan, atau nonaktif resign agar `ApprovalWorkflowService` tidak menunjuk user nonaktif. |

*(Opsional jika mengaktifkan Unified Approval Inbox di React: Laravel dapat mengekspos `GET /api/v1/approvals/finance-queue` dan `POST /api/v1/approvals/{document}/decide` yang tetap mengeksekusi `ApprovalWorkflowService` secara utuh di sisi Laravel.)*

---

## 4. Checklist Pra-Migrasi & Cutover Modul

Sebelum menonaktifkan fitur lama ConfirmMe melalui tabel `system_features` (`module_finance = 0`, `module_hris = 0`, `module_loan = 0`):
1. Jalankan rekonsiliasi saldo ConfirmMe: `php artisan budgets:reconcile --apply` dan pastikan seluruh departemen bertransaksi (seperti `Sales`, `Finance`, `BOD`, `Legal`) telah dituntaskan kejelasan budget-nya.
2. Impor saldo awal (*opening balance*) dan master karyawan bersih ke .NET saat *cutover window*.
3. Lakukan *shadow run* & uji E2E (`PHPUnit` di Laravel, `xUnit + Testcontainers` di .NET, `Vitest + Playwright` di React).
4. Matikan toggle `module_finance` / `module_hris` di ConfirmMe — pastikan rute `/archive` dan `/verify/{hash}` untuk dokumen lama **tetap aktif dan dapat diakses** (*read-only preservation*).

---

## 5. Aturan Pemeliharaan Dokumen Saat Kode Berubah

Setiap kali ada perubahan besar pada kontrak API, keputusan rapat (`D-01` s.d. `D-07`), atau pemisahan modul baru:
- Perbarui skill ini (`SKILL.md`) dan dokumen sumber di `docs/Project_Integration_DotNet_React/`.
- Jika dokumen PDF/diagram di `docs/Project_Integration_DotNet_React/` perlu diperbarui agar sinkron dengan keputusan terbaru, perbarui sumber Markdown terlebih dahulu lalu render ulang PDF & PNG-nya.
