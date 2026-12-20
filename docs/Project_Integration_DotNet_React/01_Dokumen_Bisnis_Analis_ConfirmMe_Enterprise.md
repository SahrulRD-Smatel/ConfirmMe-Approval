# DOKUMEN BISNIS ANALIS (BRD & FRD)
## Transformasi & Integrasi Ekosistem Enterprise: ConfirmMe (Laravel 12) + Finance & HR Core (.NET Web API / Docker) + Frontend Modern (React TypeScript)

| Atribut Dokumen | Detail |
|---|---|
| **Nama Proyek** | Integrasi Ekosistem Modular ConfirmMe Enterprise (Approval + Finance + HR Core/HRIS) |
| **Perusahaan / Pemilik Sistem** | PT Info Solusindo Data Utama |
| **Versi Dokumen** | 1.1 — Baseline Kickoff Meeting (.NET 11 + Node 26 + PostgreSQL 19) |
| **Tanggal Penyusunan** | 20 Desember 2026 |
| **Peran Penyusun** | Project Manager & Business Analyst |
| **Sistem Existing (*As-Is*)** | ConfirmMe v1.0 (PHP 8.2 / Laravel 12 / Blade / Tailwind / Alpine.js / MySQL / Node 22-24) |
| **Target Arsitektur (*To-Be*)** | ConfirmMe Approval Core (Laravel 12) + Finance & HR Core Service (.NET 11 Web API / PostgreSQL 19 in Docker) + React 19 TypeScript Vite 8 (Node 26 LTS) + OIDC SSO |

---

## 1. Ringkasan Eksekutif & Latar Belakang Bisnis

ConfirmMe saat ini berjalan sebagai platform persetujuan dokumen internal (*enterprise document approval*) berbasis **Laravel 12** yang telah matang pada proses *dynamic workflow engine*, tanda tangan QR Code terverifikasi SHA-256, pencatatan Biaya Perjalanan Dinas (BPD), serta fitur keuangan dasar (Anggaran, Purchase Order, Invoice, dan Pinjaman Karyawan).

Seiring berkembangnya kebutuhan operasional PT Info Solusindo Data Utama yang membutuhkan modul **Keuangan (Finance)** lebih mendalam serta **HR Core / HRIS** (master data karyawan, kontrak, absensi, cuti, dan penggajian/*payroll*) yang dipakai secara berkala oleh seluruh unit kerja, pengembangan seluruh domain transaksi berat di dalam satu monolitik berisiko memperlambat rilis, membebani kode inti approval, dan menyulitkan isolasi skala layanan.

Oleh karena itu, proyek ini mengadopsi **arsitektur modular terintegrasi di dalam Docker**:
1. **ConfirmMe (Laravel 12)** dipertahankan dan difokuskan sebagai **Sistem Inti Persetujuan Dokumen (*Approval Core*), Dynamic Form Builder, Arsip Resmi, PDF/QR Signature Engine, serta Operasional BPD**.
2. **Backend Baru (`.NET 11` Web API di Docker)** menjadi pemilik domain transaksi **Finance Core** (COA/Budget, PO/Invoice, AP/AR, Pembayaran, Rekonsiliasi Akuntansi) dan **HR Core / HRIS** (Master Karyawan, Organisasi, Absensi, Cuti, Pinjaman, Payroll) dengan database **PostgreSQL 19**.
3. **Frontend Modern (React 19 + TypeScript + Vite 8, build Node 26 LTS)** dibangun sebagai antarmuka SPA *enterprise-grade* untuk modul Finance dan HR Core di atas API .NET, terisolasi di container Docker sendiri sehingga tidak mengganggu Node 22/24 milik ConfirmMe Laravel 12, dengan desain *flat material* (maroon & netral abu-abu) yang konsisten.

---

## 2. Analisis Kondisi Saat Ini (*As-Is*) & Kesenjangan (*Gap Analysis*)

### 2.1 Inventaris Sistem Existing (ConfirmMe v1.0)
Berdasarkan audit aktual kode sumber dan basis data ConfirmMe:
- **Stack Teknologi:** PHP `^8.2`, Laravel Framework `^12.0`, Spatie Laravel Permission `^6.24`, DomPDF `^3.1`, FastExcel `^5.13`, Simple QRCode `^4.2`, Vite + Tailwind CSS + Alpine.js.
- **Konfigurasi Modul Dinamis (`system_features`):**
  - `module_finance` (`active = 1`): Manajemen Anggaran, PO, Invoice, Dashboard Finance, Laporan Keuangan.
  - `module_bpd` (`active = 1`): Laporan Bulanan/Tahunan BPD HRD, Top-Up BPD, Pengeluaran BPD, Impor Excel & Ekspor PDF.
  - `feature_2fa_otp` (`active = 1`): Verifikasi OTP 2FA untuk persetujuan level Direktur & Presiden Direktur.
  - `module_hris` (`active = 0`): Absensi, Lokasi Kantor, Pengajuan & Approval Cuti.
  - `module_loan` (`active = 0`): Pengajuan & Manajemen Pinjaman Karyawan.
  - `feature_language_switch` (`active = 0`): Pergantian bahasa UI ID/EN.
- **Struktur Organisasi Aktif (7 Departemen):** `IT` (IT), `HR` (Human Resources), `FIN` (Finance), `SLS` (Sales), `OPS` (Operations), `BOD` (Board of Directors), `LGL` (Legal), dengan 20 role Spatie dinamis dan matriks *approval chain/threshold*.
- **Template Dokumen Aktif (8 Template):** `VEHICLE_LOAN`, `SURAT_IJIN_GUDANG`, `PEMBELIAN_BARANG` (`po`), `IT_EMAIL`, `IT_HARDWARE`, `STPD`, `HR_UMBPD` (`bpd_ledger`), `pmj` (`loan`).

### 2.2 Gap Analysis (*As-Is* vs *To-Be*)

| Area | Kondisi *As-Is* | Kondisi Target (*To-Be*) | Risiko / Gap yang Harus Diselesaikan |
|---|---|---|---|
| **Antarmuka API Lintas Layanan** | Routing hanya `web.php`, `auth.php`, `console.php`; belum ada `routes/api.php`. | Laravel menyediakan API internal & webhook outbound/inbound bertanda tangan HMAC + `Idempotency-Key`. | Perlu penambahan `routes/api.php` (Sanctum/Service Token) + Outbox/Retry mekanisme di Laravel & .NET. |
| **Containerisasi & Infrastruktur** | Baru tersedia `laravel/sail` di `require-dev`; belum ada `Dockerfile`/`docker-compose.yml` produksi. | Seluruh layanan berjalan dalam Docker network terisolasi di belakang satu Reverse Proxy (Nginx/Traefik). | Perlu standarisasi `Dockerfile`, healthcheck (`/up`, `/health`), dan orkestrasi Docker Compose/Swarm. |
| **Autentikasi & SSO** | Session cookie Breeze lokal per aplikasi. | Single Sign-On terpusat berbasis **OIDC/OAuth2** (Keycloak / Authentik / Entra ID) lintas Laravel, .NET, dan React FE. | Pemetaan `employee_id`, `email`, dan hak akses RBAC agar tidak terjadi login ganda atau hak akses tidak sinkron. |
| **Kepemilikan Data Keuangan & HR** | Tabel `budgets`, `purchase_orders`, `invoices`, `employee_loans`, `attendances`, `leave_requests` berada di satu DB Laravel. | Database terpisah per domain (`confirmme_db` dan `finance_hris_db`); **dilarang shared DB write**. | Migrasi *opening balance* bersih (menuntaskan selisih historis seperti `HR-2026` dan departemen belum beranggaran seperti `Sales`) sebelum cutover. |
| **Frontend Skala Besar** | Blade + Alpine.js (efektif untuk CRUD dokumen, terbatas untuk grid akuntansi/payroll interaktif). | **React 19 + TypeScript + Vite 8 (Node 26 LTS container)** + `TanStack Table`/`Query` + `React Hook Form + Zod` terhubung ke OpenAPI .NET 11. | Terisolasi dari Node 22/24 ConfirmMe; *design system* flat material maroon/gray, zero emoji. |

---

## 3. Arsitektur Target (*To-Be*) & Pemisahan Domain (*Bounded Context*)

![Arsitektur Sistem Integrasi & Topologi Docker](./images/01_arsitektur_sistem_integrasi.png)

### 3.1 Peta Pemisahan Modul (*System of Record*)

![Batas Domain dan Migrasi Modul](./images/02_batas_domain_dan_migrasi_modul.png)

| Layanan | Tanggung Jawab Utama (*System of Record*) | Entitas Kunci | Status Saat Cutover |
|---|---|---|---|
| **ConfirmMe Core (Laravel 12)** | Engine Approval Bertingkat (`ApprovalWorkflowService`), Form & Template Dinamis, Cetak PDF Universal + Verifikasi QR SHA-256, 2FA OTP Direktur, Arsip Dokumen, dan Ledger Operasional BPD HRD. | `documents`, `document_templates`, `document_approvals`, `approval_logs`, `bpd_periods`, `bpd_topups`, `bpd_expenses`, `audit_logs` | **Aktif Selama Transisi** (`module_finance` & `module_hris` dimatikan saat service .NET cutover; siap dipensiunkan bertahap via *Strangler Fig*). |
| **Enterprise API (`.NET 11` Modular Monolith)** | **1 container API .NET 11** berisi modul terisolasi per schema `PostgreSQL 19`: **Finance Core (`finance.*`)** [Budget/COA, PO, Invoice AP/AR, Payment, Rekonsiliasi, Cek Saldo Real-Time] + **HR Core/HRIS (`hr.*`)** [Karyawan, Absensi, Cuti, Pinjaman, Payroll] + ruang **`approval.*`** untuk migrasi akhir ConfirmMe. | Schema `finance.*`, `hr.*`, & cadangan `approval.*` | **Dibangun di `.NET 11` Modular Monolith** (ACID aman tanpa overhead micro-container, siap dipecah bila kelak dibutuhkan). |
| **Frontend Baru (React 19 + TS + Vite 8 / Node 26)** | UI Portal Finance & HRIS berkecepatan tinggi: dashboard kas, tabel transaksi ribuan baris, form multi-tahap, slip gaji, dan konsol rekonsiliasi. | SPA Statis disajikan via Nginx non-root (build `node:26-alpine`) di domain yang sama dengan ConfirmMe. | **Dibangun baru** menggunakan *OpenAPI-generated TypeScript client* dari `.NET 11`. |
| **Identity Provider (Keycloak / OIDC)** | Autentikasi tunggal (SSO), manajemen sesi terpusat, penerbitan JWT/OIDC claims (`sub`, `employee_code`, `roles`). | `Realms`, `Clients`, `OIDC Claims` | **Fondasi Infrastruktur** sebelum rilis modul Finance & HRIS. |

### 3.2 Batas Pengajuan Dokumen ke Finance (Perbandingan Model A vs Model B)

Untuk skenario **pengajuan dokumen yang meminta persetujuan/dana ke Finance** (seperti `PEMBELIAN_BARANG`, `HR_UMBPD`, maupun pengajuan dana Non-PO), rapat kickoff harus mengunci salah satu model berikut:

| Aspek Penentu | **Model A — Approval di ConfirmMe, Eksekusi Keuangan di .NET** *(Rekomendasi)* | **Model B — Semua Pengajuan Finansial Dipindah Total ke .NET** |
|---|---|---|
| **Lokasi Form Pengajuan & Approval** | Tetap di ConfirmMe (Laravel) memakai workflow berjenjang (`Supervisor -> Manager -> Finance [finance_review] -> Direktur + 2FA OTP`). | Form belanja/dana/PO dibuat dan di-approve terpisah di portal React + .NET; ConfirmMe hanya memegang dokumen non-uang (`STPD`, `IT`, `Gudang`, `Kendaraan`). |
| **Cek Anggaran & Eksekusi Finance** | ConfirmMe memanggil API .NET (`GET /api/v1/finance/budgets/check`) sebelum approval final; seluruh modul Anggaran, PO, Invoice, Pembayaran & Laporan Keuangan berjalan **100% di .NET + React**. | Seluruh siklus cek anggaran, form pengajuan dana, approval, PO, Invoice, dan Pembayaran di .NET + React. |
| **Kebutuhan Re-engineering** | **Minimal:** Tidak perlu membangun ulang Dynamic Form Builder, Workflow Engine, 2FA OTP, maupun PDF/QR SHA-256 di .NET. | **Besar:** Tim .NET harus membangun ulang engine form dinamis, workflow berjenjang, mekanisme revisi nominal, 2FA OTP, serta generator PDF+QR. |
| **Pengalaman Pengguna (UX)** | 1 antrean approval untuk seluruh dokumen di ConfirmMe (+ opsi *Unified Finance Inbox* di portal React lewat API Laravel). | Karyawan & Direktur berpotensi memiliki 2 antrean approval terpisah jika tidak dibangun *Unified Inbox*. |

---

## 4. Kebutuhan Fungsional (*Functional Requirements*)

| Kode | Nama Kebutuhan | Deskripsi Bisnis & Kriteria Penerimaan |
|---|---|---|
| **FR-01** | **SSO & Sinkronisasi Master Karyawan** | User login satu kali melalui OIDC. Saat HRIS .NET menambah karyawan baru, mutasi departemen, atau menonaktifkan karyawan resign, .NET memanggil endpoint sinkronisasi ConfirmMe sehingga hak akses approval otomatis aktif/nonaktif sesuai struktur departemen terbaru. |
| **FR-02** | **Cek Saldo Real-Time & Event Persetujuan Dokumen** | Sebelum Finance/Direktur menyetujui pengajuan dana/PO, ConfirmMe memanggil API cek saldo ke .NET (`GET /api/v1/finance/budgets/check`). Saat dokumen mencapai status `approved` final, event dikirim ke .NET dengan `Idempotency-Key`. Opsional: API inbox approval Finance disediakan agar dapat ditinjau juga dari React FE. |
| **FR-03** | **Lifecycle Anggaran, PO, Invoice, & Pembayaran di .NET** | Finance memproses PO, menerbitkan Invoice, mencatat pembayaran parsial maupun lunas, serta mencairkan dana Non-PO di antarmuka React + .NET menggunakan tipe `decimal(18,2)`. Setiap mutasi wajib lolos validasi saldo anggaran departemen terkait dan tercatat di audit trail. |
| **FR-04** | **Sinkronisasi Balik Status Pembayaran (*Payment Callback*)** | Saat PO/Invoice atau Pencairan Non-PO lunas di Finance .NET, service .NET memanggil endpoint callback ConfirmMe (`POST /api/v1/integrations/finance/payment-status`) agar status dokumen di ConfirmMe terupdate menjadi `paid` dan riwayat/verifikasi QR PDF tetap sinkron 100%. |
| **FR-05** | **Integrasi BPD HRD $\leftrightarrow$ Budget Finance** | Pencatatan pengeluaran & saldo kas BPD tetap dikelola cepat oleh HRD (baik tetap di ConfirmMe BPD maupun via gateway HRIS). Setiap Top-Up BPD yang ditautkan Finance ke COA/Budget tertentu di .NET wajib tercatat satu kali (*idempotent*) dan menampilkan peringatan otomatis bila saldo kas BPD minus (`closing_balance < 0`). |
| **FR-06** | **HR Core: Absensi, Cuti, Pinjaman & Payroll** | Karyawan mengajukan cuti, pinjaman, dan melakukan absensi melalui portal React + .NET API. Data lembur, potongan absensi, cicilan pinjaman, dan penggajian bulanan dihitung otomatis di .NET dengan ekspor slip gaji PDF & jurnal gaji ke Finance .NET. |
| **FR-07** | **Switchover Aman via Feature Toggle** | ConfirmMe menyediakan mode cutover di mana menonaktifkan `module_finance` dan `module_hris` menyembunyikan menu transaksi lama dari sidebar namun **tetap menjaga akses Arsip Dokumen & Verifikasi QR** historis (*read-only preservation*). |
| **FR-08** | **Audit Trail Terkorelasikan (*Correlation ID*)** | Setiap transaksi lintas Laravel $\leftrightarrow$ .NET membawa header `X-Correlation-Id` dan mencatat identitas aktor, payload ringkas, sebelum/sesudah perubahan, serta timestamp di kedua sistem. |

---

## 5. Alur Integrasi & Kontrak API (*Technical Contract*)

![Alur Transaksi End-to-End ConfirmMe ke Finance .NET](./images/03_alur_transaksi_end_to_end.png)

### 5.1 Spesifikasi Kontrak Endpoint Utama

1. **ConfirmMe (Laravel) $\rightarrow$ Finance .NET (`GET /api/v1/finance/budgets/check`)**
   - **Tujuan:** Validasi ketersediaan saldo anggaran (`available_amount`) departemen/COA di .NET secara *real-time* saat dokumen dibuka pada tahap `finance_review` atau sebelum persetujuan final.
   - **Parameter:** `department_code`, `fiscal_year`, `budget_code` (opsional), `requested_amount`. Mengembalikan status kecukupan dana (`is_sufficient`), sisa tersedia, dan kode budget aktif.

2. **ConfirmMe (Laravel) $\rightarrow$ Finance .NET (`POST /api/v1/integrations/confirmme/document-approved`)**
   - **Header Wajib:** `Authorization: Bearer <token>`, `X-Signature-HMAC-SHA256`, `X-Timestamp`, `Idempotency-Key: <uuid>`, `X-Correlation-Id`.
   - **Payload Inti:** `document_id`, `document_number`, `approval_hash`, `template_code`, `approval_type` (`po`/`only`/`loan`), `finance_sync_mode` (`none`/`budget_commit`/`bpd_ledger`), `department_code`, `budget_code` (opsional), `approved_budget` (numeric string), `approved_at` (ISO-8601), `requester` (`id`, `employee_id`, `email`), `approvers_summary[]`, dan `line_items[]`.
   - **Perilaku Idempoten:** Jika .NET menerima `Idempotency-Key` yang sama akibat *network retry*, .NET mengembalikan status `200 OK` dengan referensi record yang sudah ada tanpa menggandakan komitmen anggaran/PO.

3. **Finance .NET $\rightarrow$ ConfirmMe (Laravel) (`POST /api/v1/integrations/finance/payment-status`)**
   - **Tujuan:** Sinkronisasi status `paid` / `partial` / `cancelled` dari transaksi .NET ke dokumen asal ConfirmMe.
   - **Payload Inti:** `document_id`, `document_number`, `external_po_number`, `external_invoice_number`, `payment_status`, `paid_amount`, `paid_at`, `actor_employee_id`.

4. **HRIS .NET $\rightarrow$ ConfirmMe (Laravel) (`POST /api/v1/integrations/hris/employee-sync`)**
   - **Tujuan:** Pemutakhiran master pengguna Approval (`name`, `email`, `employee_id`, `department`, `position`, `is_active`) agar daftar approver dinamis ConfirmMe tidak pernah mengarah ke karyawan resign atau departemen usang.

---

## 6. Kebutuhan Non-Fungsional (*Non-Functional Requirements*)

| Kategori | Standar Wajib Proyek |
|---|---|
| **Keamanan & Docker Hardening** | TLS/HTTPS eksternal pada Reverse Proxy; komunikasi container-to-container di Docker private network menggunakan token + **HMAC-SHA256 signature + anti-replay timestamp ($\le 5$ menit)**; base image `.NET 11` memakai `mcr.microsoft.com/dotnet/aspnet:11.0-noble-chiseled-extra` non-root + `node:26-alpine` & `nginx` non-root dengan jadwal rebuild patch bulanan (*Patch Tuesday*); RBAC granular + 2FA OTP Direktur. |
| **Integritas Finansial** | Semua perhitungan uang di .NET dan DB memakai tipe presisi tinggi `decimal(18,2)` (dilarang `float`/`double`). Setiap mutasi kas/budget menggunakan database transaction + row lock / optimistic concurrency + idempotency ledger. |
| **Performa & Ketersediaan** | Target p95 response time API transaksi internal `< 300 ms`; pemrosesan PDF/Excel/Payroll dijalankan via background worker (Laravel Queue / .NET BackgroundService / Hangfire); setiap container wajib memiliki endpoint `/up` atau `/health`. |
| **Pemisahan Database** | `confirmme_db` dan `finance_hris_db` terpisah secara logis/fisik. Backup otomatis harian terenkripsi dengan retensi minimal 30 hari dan uji restore berkala sebelum rilis minor/mayor. |
| **Standar UI & Pengujian** | Antarmuka React menggunakan TypeScript `strict: true`, auto-generated DTO dari OpenAPI .NET, desain **Flat Default Material** (maroon/gray, tanpa emoji). Regresi otomatis mencakup PHPUnit (Laravel), xUnit + Testcontainers (.NET), dan Vitest + Playwright E2E (React). |

---

## 7. Strategi Migrasi Data & Rencana Rilis Bertahap

![Roadmap Implementasi dan Migrasi 16 Minggu](./images/04_roadmap_implementasi_dan_migrasi.png)

### Langkah Pengamanan Migrasi Data Existing
1. **Audit & Rekonsiliasi Pra-Migrasi (Wajib):** Sebelum data saldo awal dipindahkan ke Finance .NET, jalankan `php artisan budgets:reconcile --apply` pada ConfirmMe serta lengkapi anggaran departemen yang belum aktif (saat ini tercatat `Sales`, `Finance`, `BOD`, dan `Legal` belum memiliki budget 2026 sementara 3 invoice `Sales` sudah berstatus lunas).
2. **Pembekuan Terjadwal (*Cutover Window*):** Lakukan cutover pada akhir pekan atau akhir bulan setelah seluruh transaksi pending di periode berjalan diselesaikan.
3. **Parallel / Shadow Verification:** Selama 1–2 minggu pasca-deploy Finance .NET, hasil rekap pengeluaran dan saldo departemen dicocokkan harian sebelum feature toggle `module_finance` di Laravel dinonaktifkan sepenuhnya.
4. **Retensi Arsip Read-Only:** Dokumen persetujuan lama, PO, Invoice historis, dan tautan `/verify/{hash}` QR Code tetap dapat dibuka dan diaudit selamanya dari ConfirmMe tanpa menghapus catatan masa lalu.

---

## 8. Daftar Risiko & Mitigasi Awal

| ID | Risiko Proyek | Dampak | Probabilitas | Rencana Mitigasi Konkret |
|---|---|---|---|---|
| **R-01** | **Inkonsistensi saldo / double-posting saat sinkronisasi Laravel $\leftrightarrow$ .NET** | Tinggi | Sedang | Wajibkan `Idempotency-Key` pada semua API mutasi, pola *Transactional Outbox* di Laravel & .NET, dan job rekonsiliasi harian otomatis. |
| **R-02** | **Scope Creep pada modul HRIS (aturan payroll, lembur, PPh21, BPJS kompleks)** | Tinggi | Tinggi | Pisahkan rilis: Finance Core terlebih dahulu (Fase 2), lalu HR Core Master/Absensi/Cuti (Fase 3A), baru Payroll Engine (Fase 3B). |
| **R-03** | **Ketidaksinkronan hak akses user antara ConfirmMe dan portal React .NET** | Sedang | Sedang | Sentralisasi autentikasi melalui OIDC/Keycloak dan sinkronisasi otomatis perubahan status karyawan/jabatan dari HRIS .NET ke ConfirmMe. |
| **R-04** | **Kurangnya kesiapan infrastruktur Docker & backup produksi** | Tinggi | Sedang | Siapkan standar `docker-compose.yml`, skrip auto-backup DB terpisah, monitoring log terpusat, dan staging environment identik sejak Fase 0. |
| **R-05** | **Perbedaan format DTO/API saat pengembangan paralel Backend .NET vs Frontend React** | Sedang | Sedang | Terapkan pendekatan *API-First* (kontrak OpenAPI 3.2 .NET disetujui bersama di awal sprint + generator TypeScript `Orval`/`openapi-typescript`). |
| **R-06** | **Kompatibilitas library NuGet atau CPU host pada `.NET 11` (STS `11.0.1`)** | Sedang | Rendah–Sedang | Verifikasi kompatibilitas paket kunci (`Npgsql`, PDF/Queue/OIDC) & dukungan CPU **`x86-64-v2`** pada VM Docker sejak Fase 0 sebelum development sprint dimulai. |
