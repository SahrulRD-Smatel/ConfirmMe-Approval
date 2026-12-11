# DOKUMEN REVISI SIDANG TUGAS AKHIR — CONFIRMME-APPROVAL

| Atribut Proyek | Keterangan |
|---|---|
| **Judul Aplikasi** | ConfirmMe — Aplikasi Approval Dokumen Terintegrasi Berbasis Web |
| **Studi Kasus Mitra** | PT. Info Solusindo Data Utama |
| **Program Studi / Institusi** | Teknik Informatika — Universitas Pamulang (2026) |
| **Dosen Pembimbing** | Iwan Giri Waluyo, S.Kom., M.Kom. |
| **Anggota Project Work** | 1. Sahrul Ramadhani (NIM: `221011400822`)<br>2. Marwan Kosasih (NIM: `221011400057`) |
| **Repositori & Live Server** | https://github.com/SahrulRD-Smatel/ConfirmMe-Approval \| https://confirmme.my.id |
| **Tanggal Penyusunan Revisi** | 6 Desember 2026 |

> **Catatan Penggunaan untuk Dokumen Tugas Akhir:** Seluruh rincian teknis arsitektur, basis data, kontrol keamanan **OWASP Top 10:2025**, *log activity* repositori, hasil **72/72 skenario Blackbox Live**, dan **54 test otomatis PHPUnit (`671` assertions)** pada dokumen ini berasal langsung dari pemeriksaan kode sumber serta eksekusi uji nyata terhadap sistem ConfirmMe-Approval. Pada **Bagian 4 (Verifikasi Pakar Aplikasi)** telah diisikan hasil penilaian resmi dari panel 3 orang pakar praktisi TI (`177/180` atau `98,3%`, kategori **Sangat Layak**), sedangkan **Bagian 9 (UAT)** tetap disiapkan dalam format **instrumen resmi siap isi** sampai hasil kuesioner pengguna terkumpul tanpa mengarang skor responden fiktif.

---

## 1. Konstruksi Pekerjaan

Bagian ini menjelaskan konstruksi teknis pembangunan aplikasi **ConfirmMe-Approval** meliputi arsitektur sistem, implementasi fitur per modul, struktur basis data relasional, dan mekanisme alur persetujuan (*approval workflow*) dokumen.

### 1.1 Proses Pembangunan Aplikasi & Arsitektur Sistem

Aplikasi ConfirmMe dibangun menggunakan metode pengembangan iteratif (*Agile*) yang memisahkan proses analisis kebutuhan dan desain antarmuka dengan implementasi bertahap berbasis modul, pengujian otomatis, hingga *continuous deployment* ke server produksi.

**Stack Teknologi & Komponen Arsitektur:**

| Lapisan Sistem | Teknologi / Pustaka | Peran dalam Konstruksi Aplikasi |
|---|---|---|
| **Backend Framework** | PHP 8.2/8.4 & Laravel 12 | Pola arsitektur *Model-View-Controller* (MVC), *Service Layer*, *Policy Authorization*, dan *Middleware Pipeline* |
| **Frontend & Interaktivitas** | Blade Templates, Alpine.js, Tailwind CSS v3/v4, Vite 7 | Antarmuka pengguna *enterprise* responsif (*flat material UI*) dengan bundling aset modern via Vite |
| **Basis Data** | MySQL 8 (`72` file migrasi) | Penyimpanan data transaksional relasional beserta skema JSON fleksibel untuk formulir dan metadata dinamis |
| **Autentikasi & RBAC** | Laravel Breeze & Spatie Laravel Permission | Autentikasi berbasis sesi dengan pembatasan percobaan gagal (*rate limit*) dan kontrol izin granular berbasis role & permission |
| **Keamanan Eksekutif (2FA)** | `App\Services\TotpService` (RFC 6238) & Mail OTP | Verifikasi dua faktor wajib bagi Direktur dan Presiden Direktur melalui Google/Microsoft Authenticator (TOTP), Recovery Code, atau OTP Email |
| **Hardening OWASP 2025** | `SecurityHeadersMiddleware`, CSP, SRI SHA-384 & `__Host-` Session | Penerapan header keamanan HTTP (`CSP`, `HSTS`, `XFO`, `COOP`, `CORP`, `Permissions-Policy`), cookie sesi berawalan `__Host-` di HTTPS, token reset sandi `10 menit`, *Subresource Integrity* CDN, serta fail-closed policy & audit lockout |
| **Mesin PDF & Verifikasi QR** | Barryvdh DomPDF & SimpleSoftwareIO QR Code | Generasi dokumen PDF dinamis terstandar (`pdf.document`, `pdf.purchase-order`, `pdf.invoice`) beserta QR Code SVG `70x70px` ISO/IEC 18004 dan hash SHA-256 |
| **Impor/Ekspor Tabular** | Rap2hpoutre Fast-Excel | Ekspor laporan keuangan/absensi dalam format CSV/XLSX serta pembacaan data impor spreadsheet secara aman |
| **Otomasi Pengujian & CI/CD** | PHPUnit 11, Playwright, GitHub Actions (`deploy.yml`) | Verifikasi *Integration*, *RBAC*, *Security*, *E2E Live Blackbox* (`72` skenario), serta deploy otomatis ke cPanel via SSH/SCP |

**Ringkasan Skala Konstruksi Kode Sumber:**

| Komponen Kode | Jumlah Aktual | Lokasi Utama di Repositori |
|---|---|---|
| **Model Eloquent** | `25` file | `app/Models/` (`Document`, `DocumentTemplate`, `DocumentApproval`, `ApprovalLog`, `AuditLog`, `Budget`, `PurchaseOrder`, `Invoice`, `EmployeeLoan`, dll.) |
| **Controller HTTP** | `41` file | `app/Http/Controllers/` (Inti, `Auth/`, `Admin/`, `Finance/`) |
| **Custom Middleware** | `5` file | `EnsureUserIsActive`, `EnsureUserHasRole`, `FeatureToggleMiddleware`, `LocalizationMiddleware`, `SecurityHeadersMiddleware` |
| **Service Layer & Commands** | `4` Service & `4` Console Command | `app/Services/` (`ApprovalWorkflowService`, `EmailNotificationService`, `LeaveNotificationService`, `TotpService`) & `app/Console/Commands/` (termasuk `ReconcileBudgets`) |
| **Authorization Policy & Helpers** | `1` Policy & `app/Helpers/helpers.php` | `app/Policies/DocumentPolicy.php` (*fail-closed* control) dan helper global (`format_acronyms`, `role_label`, `feature_active`, `format_compact_idr`) |
| **Migrasi Basis Data** | `72` file | `database/migrations/` |
| **Antarmuka Blade Views** | `122` file | `resources/views/` (termasuk template HTML reset password modern `emails/reset-password.blade.php`) |
| **Suite Test PHPUnit & E2E** | `23` Feature Test & `17` Playwright Spec | `tests/Feature/` dan `tests/e2e/` |

### 1.2 Implementasi Fitur Sistem per Modul

Seluruh kebutuhan fungsional perusahaan dimplementasikan menjadi modul terintegrasi dengan kebijakan **Zero Hardcoding** (konfigurasi template, alur persetujuan, hak akses role, dan toggle modul dikendalikan dari basis data oleh Administrator tanpa mengubah kode sumber):

1. **Modul Autentikasi, Kontrol Sesi, Security Headers & Keamanan 2FA:**
   - Proses masuk resmi di `/login` dilengkapi validasi status akun aktif (`is_active`) oleh `LoginRequest`, *rate limiter* maksimal 5 percobaan gagal, serta pencatatan event `Lockout` otomatis ke `AuditLog` (`login_failed`) dan kanal log keamanan.
   - Cookie sesi HTTPS menerapkan prefix `__Host-confirmme-session` dengan flag `Secure`, `HttpOnly`, dan `SameSite=Lax` (`config/session.php`), sedangkan tautan reset kata sandi dibatasi masa berlaku **10 menit** (`config/auth.php` -> `'expire' => 10`) dengan email HTML modern berlogo perusahaan (`emails/reset-password.blade.php`).
   - `SecurityHeadersMiddleware` menyuntikkan header keamanan standar produksi (`Content-Security-Policy` ketat di `/` dan `/login`, `Strict-Transport-Security`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, `Referrer-Policy`, `Permissions-Policy`, dan penghapusan `X-Powered-By`), didukung aset login lokal eksternal (`public/css/auth-login.css`, `public/js/auth-login.js`), penghapusan skrip sensitif `public/symlink.php`, `public/.well-known/security.txt`, serta penguncian integritas **SRI SHA-384** pada seluruh pustaka CDN pinned (tanpa runtime CDN Tailwind).
   - Middleware `EnsureUserIsActive` melakukan *force logout* otomatis apabila akun dinonaktifkan saat sesi aktif berjalan, sedangkan `EnsureUserHasRole` mengarahkan akun tanpa role ke `/account/pending`.
   - Pada halaman `/profile`, pejabat eksekutif atau pengguna berizin `use-2fa-authenticator` dapat mengaktifkan TOTP Authenticator (Base32 16-karakter, URI `otpauth://`, kode pemulihan darurat) serta menggunakan OTP Email sebagai mekanisme cadangan pada rute `/2fa/{document}`.
2. **Modul Template Dokumen & Dynamic Form Builder (`/admin/templates`):**
   - Admin dapat menyusun formulir pengajuan baru maupun menduplikasi template melalui `TemplateController` dengan tipe bidang dinamis (`text`, `textarea`, `number`, `date`, `time`, `select`, `file`, `table`, dan `section`).
   - Mendukung penandaan kolom wajib (`required`), kalkulasi otomatis (`auto_sum`), pemilihan orientasi PDF (`auto`, `formulir_kerja` Portrait, `tabel_pengadaan` Landscape), daftar pihak mengetahui (`notify_roles`), serta kontrol penandatangan PDF per langkah (`show_in_pdf`, `pdf_label`, dan izin penyesuaian `can_edit`).
   - Perubahan susunan workflow atau penonaktifan template secara otomatis menolak dokumen yang masih pending memakai versi lama (`autoRejectPendingDocumentsForTemplate`) demi konsistensi proses.
3. **Modul Pengajuan Dokumen Dinamis & Pengajuan Massal (`/documents`):**
   - `DocumentController` menyaring daftar template pada wizard pembuatan dokumen berdasarkan konfigurasi `type_access` departemen pemohon dan status aktif fitur modul (`module_finance`, `module_loan`).
   - Penomoran dokumen menggunakan pola `DOC-YYYYMM-XXXX` di dalam `DB::transaction` dengan penguncian baris `lockForUpdate()` untuk mencegah duplikasi nomor saat pengiriman bersamaan.
   - Mendukung pengiriman hingga 10 dokumen dalam satu batch transaksi, perhitungan otomatis `estimated_budget` dari baris tabel/kolom `auto_sum`, serta pengunggahan lampiran tervalidasi (maksimal `10 MB`, ekstensi terizin `pdf, doc, docx, xls, xlsx, jpg, jpeg, png`).
4. **Modul Workflow Engine & Persetujuan Berjenjang (`/approvals`):**
   - Approver meninjau detail dokumen, tabel item, lampiran, komentar diskusi (`DocumentComment`), dan riwayat status (`ApprovalLog`) melalui antrean terurut prioritas (`urgent`, `high`, `normal`, `low`).
   - Menyediakan aksi **Setujui**, **Sesuaikan Rincian** (khusus langkah dengan flag `can_edit = true`), **Minta Revisi** (mengembalikan ke pemohon untuk diperbaiki lalu di-submit ulang ke approver awal dengan komentar revisi tetap terjaga), dan **Tolak** (menghentikan rantai workflow dan mengubah langkah tersisa menjadi `skipped`).
   - Fitur **Bulk Approval** (`/approvals/bulk`) tersedia bagi pemegang izin `menu-bulk-approval`, namun otomatis diblokir bagi jajaran Direktur, Presiden Direktur, dan pengguna TOTP 2FA wajib agar setiap persetujuan eksekutif melewati verifikasi 2FA individual.
5. **Modul Universal Dynamic PDF Engine & Verifikasi QR Publik (`/documents/{id}/print`, `/verify/{hash}`):**
   - Seluruh dokumen pengajuan dicetak melalui satu mesin template terpusat (`resources/views/pdf/document.blade.php`) sehingga setiap kolom dan tabel baru yang dibuat Admin langsung terakomodasi secara dinamis tanpa membuat file view baru per template.
   - Setiap dokumen final memiliki `approval_hash` 64 karakter heksadesimal hasil `hash('sha256', json_encode($data) . config('app.key'))`.
   - Kartu tanda tangan elektronik (`sig-card`) menampilkan QR Code seragam `70px x 70px` dengan `margin(1)` (*quiet zone* ISO/IEC 18004) yang menaut ke endpoint publik `/verify/{hash}` (mendukung parameter `?step=` dan `?signer=`) untuk memvalidasi keaslian dokumen dan seluruh rekam jejak penandatangan tanpa perlu login.
6. **Modul Keuangan — Anggaran, Purchase Order, Invoice & Pinjaman Karyawan (`/finance`):**
   - Mengelola pagu anggaran tahunan per departemen (`budgets`: `total_amount`, `committed_budget`, `used_amount`) dengan fungsi idempoten `Budget::syncCommitmentForDocument()` sehingga persetujuan dokumen PO (`ApprovalWorkflowService::completeDocument()`) dan penerbitan PO (`PurchaseOrderController::issue()`) tidak pernah menggandakan komitmen budget serta otomatis menyesuaikan selisih apabila harga PO final lebih rendah dari pagu yang disetujui.
   - Pembuatan PO dari dokumen disetujui dilengkapi validasi `total_amount <= approved_budget`, perhitungan PPN `11%`, penerbitan PO (`issued`) yang mengunci PO dari pengubahan/penghapusan, konversi PO terbit menjadi Invoice (`issued` -> jatuh tempo +30 hari), pencatatan pembayaran bertahap maupun lunas (`paid`) yang memindahkan saldo anggaran dari `committed_budget` ke `used_amount`, pembatalan Invoice belum lunas yang mengembalikan alokasi anggaran, serta perintah CLI `php artisan budgets:reconcile` (`--apply`) untuk rekonsiliasi saldo historis dan sinkronisasi penuh dengan `ExecutiveController` serta `ReportController`.
   - Pada sub-modul Pinjaman Karyawan (`module_loan`), persetujuan dokumen `loan` otomatis membentuk entitas `EmployeeLoan` (`LOAN-YYYYMM-XXXX`), menghitung cicilan bulanan (`monthly_installment`) dan angsuran terakhir (`last_installment`), serta menyinkronkan status dokumen saat Finance mencairkan dana (`disburse`) hingga mencatat cicilan lunas (`paid_off`).

Tampilan antarmuka modul keuangan hasil sinkronisasi anggaran, komitmen PO, realisasi terpakai aktual, dan grafik Arus Kas (YTD) ditunjukkan pada Gambar 1.1 di bawah ini.

![Gambar 1.1 Antarmuka Dashboard Finance ConfirmMe Setelah Sinkronisasi Anggaran dan Perbaikan Grafik](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_01_finance_dashboard.png)
7. **Modul Monitoring Tim, Arsip, Laporan, Executive Dashboard & HRIS:**
   - Supervisor/Manager memantau dokumen departemennya di `/team/documents`, seluruh dokumen final tersimpan terindeks di `/archive`, serta modul `/reports` menyediakan statistik & ekspor PDF/Excel.
   - Presiden Direktur memperoleh **Executive Dashboard** (`/executive`) berisi ringkasan pengeluaran, dokumen urgent/overdue (>7 hari), grafik pengeluaran 6 bulan, distribusi per divisi, antrean persetujuan eksekutif, serta audit transaksi bernilai tinggi (`>= Rp 100 juta`).
   - Modul HRIS opsional (`module_hris`) menyediakan pengumuman perusahaan, pengajuan dan persetujuan cuti berjenjang, serta absensi berbasis koordinat geofencing GPS (`office_locations` & `attendances`) yang dapat diaktifkan/dinonaktifkan sewaktu-waktu oleh Admin melalui `/admin/features`.
8. **Modul Administrasi & Audit Trail (`/admin/*`):**
   - Pengelolaan pengguna (dengan proteksi agar akun bersejarah `getHistoricalRecordsCount() > 0` tidak dapat dihapus permanen demi menjaga keutuhan audit trail), departemen, matriks role-permission, hierarki role & aturan workflow, toggle fitur sistem, serta `AuditLog` terperinci (`old_values`, `new_values`, IP address, user agent) beserta ekspor PDF.

### 1.3 Konstruksi Basis Data Relasional (72 Migrasi)

Basis data MySQL pada ConfirmMe dibangun melalui **72 file migrasi** bertahap yang dikelompokkan ke dalam 6 domain data utama berikut:

| Domain | Tabel Utama | Kolom Kunci & Fungsi Penyimpanan |
|---|---|---|
| **Autentikasi, RBAC & Organisasi** | `users`, `departments`, `roles`, `permissions`, `model_has_roles`, `role_has_permissions`, `sessions` | Menyimpan profil pegawai (`employee_id`, `department`, `division`, `position`, status `is_active`, saldo cuti, data bank, secret 2FA TOTP/recovery codes), pemetaan `director_role` per departemen, serta relasi role-permission dinamis Spatie. |
| **Konfigurasi Dinamis & Template** | `system_features`, `workflow_settings`, `workflow_chains`, `document_templates`, `approval_thresholds` | Menyimpan status switch modul (`feature_2fa_otp`, `module_finance`, `module_hris`, `module_loan`), konfigurasi JSON `role_hierarchy`, `functional_roles`, `type_access`, serta definisi form & workflow JSON pada `document_templates` (`fields`, `workflow`). |
| **Inti Dokumen & Persetujuan** | `documents`, `document_approvals`, `approval_logs`, `document_attachments`, `document_comments` | Menyimpan nomor unik `document_number`, `approval_type`, `status`, `estimated_budget`, `approved_budget`, `metadata` JSON, `revision_count`, `approval_hash` SHA-256, langkah persetujuan per `approval_order` (`show_in_pdf`, `pdf_label`, `can_edit`, `approved_amount`), lampiran, komentar, dan jejak aksi. |
| **Keuangan & Pinjaman** | `budgets`, `purchase_orders`, `purchase_order_items`, `invoices`, `employee_loans`, `loan_repayments`, `loan_fund_settings` | Mengelola anggaran fiskal departemen, PO (`po_number`, subtotal, pajak, total, `status`), rincian item PO, faktur tagihan (`invoice_number`, `paid_amount`, `due_date`, `paid_at`), serta pinjaman & histori cicilan karyawan. |
| **HRIS & Komunikasi Internal** | `office_locations`, `attendances`, `leave_requests`, `announcements`, `announcement_attachments` | Menyimpan titik geofence koordinat kantor (`latitude`, `longitude`, `radius_meters`), log check-in/out karyawan, pengajuan cuti berjenjang, dan pengumuman beserta lampirannya. |
| **Audit, Notifikasi & Antrean** | `audit_logs`, `notifications`, `email_templates`, `jobs`, `cache` | Mencatat seluruh aktivitas sensitif sistem (`event`, `auditable_type`, `auditable_id`, `old_values`, `new_values`), notifikasi lonceng in-app UUID, dan template email dinamis (`EML-01` s.d. `EML-10`). |

**Relasi Utama Antar-Entitas Basis Data:**
- `users (1) ───< (N) documents` (pemohon) dan `users (1) ───< (N) document_approvals` (sebagai `approver_id`).
- `document_templates (1) ───< (N) documents` (dihubungkan via kolom unik `template` -> `code`).
- `documents (1) ───< (N) document_approvals`, `(N) document_attachments`, `(N) document_comments`, dan `(N) approval_logs`.
- `documents (1) ─── (0..1) purchase_orders`, `(0..1) invoices`, dan `(0..1) employee_loans`.
- `purchase_orders (1) ───< (N) purchase_order_items` dan `purchase_orders (1) ───< (N) invoices`.
- `employee_loans (1) ───< (N) loan_repayments` untuk pelacakan cicilan hingga status `paid_off`.

### 1.4 Mekanisme Alur Approval Dokumen (*Hybrid Approver Engine*)

Inti logika persetujuan ConfirmMe dikendalikan oleh `App\Services\ApprovalWorkflowService` agar alur persetujuan menyesuaikan struktur organisasi perusahaan secara otomatis tanpa penulisan kondisi statis per template:

1. **Pengambilan Susunan Workflow:** Saat dokumen dibuat, `initializeWorkflow()` membaca array `workflow` dari `DocumentTemplate` terkait (atau fallback ke `workflow_chains` / aturan tipe persetujuan jika template tidak disetel).
2. **Aturan Auto-Skip Hierarki:**
   - Pengaju berlevel Staff (`requesterLevel <= 1`) selalu melewati seluruh langkah persetujuan tanpa melewati satu tahap pun.
   - Pengaju berlevel lebih tinggi (`Manager`, `Supervisor`, dll.) otomatis melewati langkah peran generik yang levelnya setara atau di bawahnya, **kecuali** target spesifik (`user:{id}`), penugasan hierarki dinamis (`hierarchy:*`), peran fungsional (`finance`, `hrd`, `purchasing`, `manager_hrga`), serta seluruh role `direktur*` dan `presiden*`.
3. **Algoritma Pencarian 4 Tingkat (*Hybrid Approver Resolution*) dalam `findApproverForRole()`:**
   - **Prioritas 1 — User Spesifik (`user:{id}`):** Memilih pengguna aktif tertentu secara langsung.
   - **Prioritas 2 — Hierarki Organisasi Dinamis (`hierarchy:atasan_langsung`, `hierarchy:direktur`, atau meta-role `direktur`):** Menelusuri atasan langsung bertingkat dalam departemen yang sama (`Staff` -> `Supervisor` -> `Manager` -> `Direktur Divisi` -> `Presiden Direktur`) atau memetakan `director_role` pada tabel `departments`.
   - **Prioritas 3 — Role pada Departemen yang Sama:** Mencocokkan role aktif pada departemen pemohon (mencegah dokumen Divisi IT masuk ke Manager Sales).
   - **Prioritas 4 — Fallback Role Global:** Jika tidak tersedia dalam satu departemen (misalnya `purchasing`, `hrd`, atau `finance`), sistem menugaskan pengguna aktif dengan role fungsional tersebut lintas departemen.
4. **Pengendalian Anti-Duplikasi & Konflik Kepentingan:** Pemohon dilarang menyetujui dokumennya sendiri (`$requesterId` selalu masuk daftar pengecualian), dan satu pengguna tidak ditugaskan dua kali pada dokumen yang sama (izin `can_edit` dan `pdf_label` tetap diwariskan ke langkah eksisting jika nama penggunanya beririsan).
5. **Siklus Transisi Status Dokumen:**
   - **Jalur Normal:** `draft` -> `pending` / `supervisor_review` / `manager_review` / `hrd_review` / `purchasing_review` / `director_review` / `finance_review` / `presiden_review` -> `approved` (atau `waiting_disbursement` untuk `loan`, dilanjutkan `disbursed` -> `repaying` -> `paid`).
   - **Jalur Penyesuaian Nominal:** Jika approver mengubah nilai `approved_amount` berbeda dari `estimated_budget`, status berpindah ke `pending_requester_confirmation`; apabila pemohon menerima (`confirm-amount`), alur berlanjut ke langkah berikutnya, atau menjadi `rejected` jika ditolak (`reject-amount`).
   - **Jalur Revisi & Tolak:** Permintaan revisi memindahkan dokumen ke `revision` (komentar revisi tersimpan); setelah pemohon memperbarui isi dan mengirim ulang (`resubmitAfterRevision()`), seluruh langkah approval di-reset menjadi `pending` mulai dari **Approver Pertama**. Penolakan (`reject`) langsung mengubah status dokumen ke `rejected` dan sisa langkah ke `skipped`.

---

## 2. Pembagian Tugas Anggota Project Work

Berdasarkan komposisi tim resmi proyek pada dokumen presentasi **ConfirmMe — Aplikasi Approval Dokumen Terintegrasi Berbasis Web** (Teknik Informatika — Universitas Pamulang, studi kasus PT. Info Solusindo Data Utama), proyek dikerjakan oleh dua anggota mahasiswa di bawah bimbingan **Iwan Giri Waluyo, S.Kom., M.Kom.** dengan pembagian tugas dan tanggung jawab sebagai berikut:

| No | Nama & NIM | Peran Utama | Tanggung Jawab Teknis & Kontribusi Nyata dalam Proyek |
| :---: |---|---|---|
| 1 | **Sahrul Ramadhani**<br>NIM: `221011400822` | **Lead Full-Stack Developer & System Architect** | • Merancang arsitektur aplikasi Laravel 12, struktur MVC, dan kebijakan keamanan RBAC Spatie serta proteksi 2FA TOTP.<br>• Mengembangkan mesin workflow dinamis (`ApprovalWorkflowService`), algoritma *Hybrid Approver*, dan *Dynamic Form Builder*.<br>• Membangun *Universal Dynamic PDF Engine*, integrasi QR Code verifikasi SHA-256, modul Keuangan (Budget, PO, Invoice, Loan) beserta sinkronisasi dashboard & `ReconcileBudgets`, dan Audit Log.<br>• Menerapkan hardening keamanan **OWASP Top 10:2025** (`SecurityHeadersMiddleware`, CSP, SRI SHA-384, `__Host-` cookie, reset sandi 10 menit, fail-closed policy), CI/CD automated deployment (`deploy.yml`), serta menyusun dan menjalankan suite uji otomatis (PHPUnit & Playwright). |
| 2 | **Marwan Kosasih**<br>NIM: `221011400057` | **System Analyst, UI/UX & Quality Documentation** | • Melakukan analisis kebutuhan proses bisnis persetujuan dokumen pada mitra studi kasus PT. Info Solusindo Data Utama.<br>• Menyusun spesifikasi alur kerja, pemetaan struktur jabatan/role perusahaan, dan rancangan kebutuhan antarmuka pengguna (*flat enterprise UI*).<br>• Menyiapkan skenario data uji operasional (template STPD, UMBPD, Izin Gudang, Pembelian Barang, PO, Invoice), pengujian fungsional antarmuka, validasi sinkronisasi angka keuangan & label bahasa, serta verifikasi kesesuaian cetakan PDF.<br>• Menyusun dokumentasi proyek, Standar Operasional Prosedur (SOP), slide presentasi sidang, serta koordinasi pelaksanaan verifikasi pakar & validasi pengguna (UAT). |

> **Keterangan Teknis Repositori:** Pada riwayat commit GitHub (`https://github.com/SahrulRD-Smatel/ConfirmMe-Approval`), seluruh integrasi kode dan sinkronisasi dokumentasi ke server dilakukan terpusat melalui akun pengelola repositori (`SahrulRD-Smatel` / `Sahrul Ramadhani`) berdasarkan hasil kolaborasi perancangan, analisis, serta evaluasi uji bersama antara kedua anggota tim.

---

## 3. Log Activity Pekerjaan Proyek

Dokumentasi aktivitas proyek ConfirmMe menggabungkan tahap analisis kebutuhan dan perancangan awal (**Mei–Juli 2026**) serta catatan commit aktual repositori GitHub yang terekam sebanyak **208 commit** dari tanggal **28 Juli 2026 hingga 6 Desember 2026**, ditambah eksekusi penuh **11 suite pengujian otomatis PHPUnit (`54` test, `671` assertions)** pada **6 Desember 2026**.

| No | Periode / Tanggal | Tahapan Proyek | Aktivitas & Pekerjaan yang Dilaksanakan | Commit / Referensi Aktual | Penanggung Jawab | Output / Status |
| :---: |---|---|---|---|:---:|---|
| 1 | 18 Mei – 5 Jun 2026 | Analisis Kebutuhan | Observasi proses approval konvensional di PT. Info Solusindo Data Utama, identifikasi kendala pelacakan dokumen & tanda tangan fisik, perumusan kebutuhan fungsional/keamanan. | Lampiran Jadwal Proyek & Slide Latar Belakang | Marwan Kosasih & Sahrul Ramadhani | Dokumen spesifikasi kebutuhan (`Selesai`) |
| 2 | 8 Jun – 3 Jul 2026 | Perancangan Sistem | Perancangan arsitektur Laravel-MySQL, desain skema basis data (ERD), matriks hierarki *Hybrid Approver*, wireframe antarmuka, dan draf alur SOP. | Desain Sistem & Matriks Role | Sahrul Ramadhani & Marwan Kosasih | Blueprint ERD, struktur role, rancangan UI (`Selesai`) |
| 3 | 28 – 29 Jul 2026 | Inisialisasi Proyek & Core v2 | Inisialisasi kode dasar Laravel, fondasi auth, pengelolaan dokumen dasar, versi v2.10.01, serta dokumentasi awal proyek. | `f64409c`, `58e7d60`, `b979929` | Tim Project Work | Basis kode & repositori GitHub terbentuk (`Selesai`) |
| 4 | 4 – 22 Agu 2026 | Basis Data, CI/CD & Multi-Revisi | Pembaruan struktur tabel database, penyempurnaan alur revisi dokumen, penambahan pipeline CI/CD GitHub Actions ke cPanel (`deploy.yml`), serta pembaruan UI & seeder. | `566432c`, `6d060ef`, `0ffae47`, `4ca4e29`, `88ee08c`, `65b967c` | Tim Project Work | Deployment otomatis cPanel & seeder aktif (`Selesai`) |
| 5 | 24 – 29 Agu 2026 | Lokalisasi, Permission, PO & E2E Awal | Dukungan terjemahan multi-bahasa ID/EN, pembaruan permission role, implementasi modul Purchase Order (`PO`), integrasi workflow testing (PR `#1`), serta penyusunan dokumen internal/PDF. | `64c076d`, `fa521be`, `de95cd9`, `cf97f0e`, `cdce3e7` | Tim Project Work | Modul PO, RBAC permission & E2E v1 (`Selesai`) |
| 6 | 1 – 22 Sep 2026 | Stabilisasi HRIS & Layout PDF | Penambahan tabel migrasi `announcement_attachments`, pembaruan ketergantungan keamanan (`dependabot`), serta penyesuaian header dan format dokumen PDF. | `9066dcb`, `2ea3dae`–`f8451dd`, `dceb7c5`, `8a26a6d` | Tim Project Work | Perbaikan relasi HRIS & struktur PDF (`Selesai`) |
| 7 | 19 – 22 Okt 2026 | Redesign Enterprise UI & Form Builder | Refactoring antarmuka menjadi desain flat profesional bebas gradien/emoji (PR `#5`: halaman error `403/404/500`, OTP 2FA, verify barcode) dan redesign UI *Dynamic Form Builder*. | `c02a383`, `3c990c0`, `9faa3d9` | Tim Project Work | UI Enterprise Flat Material & Form Builder baru (`Selesai`) |
| 8 | 8 – 15 Nov 2026 | Dynamic Template Engine, Executive & 24h WIB | Manajemen template dinamis & workflow admin (PR `#6`), PDF tabel dinamis tanpa hardcoding, standardisasi jam 24h WIB & locale ID, perbaikan `ExecutiveDashboard` dinamis, serta migrasi template `STPD` & `HR_UMBPD`. | `9737863`, `1046c5c`, `81e931a`, `74458dd`, `78ea214`, `2bbe563` | Tim Project Work | Engine form/PDF dinamis & dashboard eksekutif (`Selesai`) |
| 9 | 16 – 19 Nov 2026 | Universal PDF (`70x70px`), Hybrid Hierarchy & TOTP 2FA | Standardisasi QR `70x70px` + `sig-card`, penghapusan hardcode nama dummy/substring judul, kontrol `show_in_pdf`/`pdf_label`, `hierarchy:atasan_langsung` & `hierarchy:direktur`, TOTP Authenticator RFC 6238, serta `auto_sum` pintar. | `328402e`, `484000a`, `9862423`, `79ec76b`, `ea39d22`, `9d85568` | Tim Project Work | Universal PDF + Hybrid Hierarchy + TOTP (`Selesai`) |
| 10 | 21 – 30 Nov 2026 | Audit Trail, `can_edit` Approver & Immutabilitas | Penambahan fitur penyesuaian rincian oleh approver (`can_edit`), sinkronisasi `approved_budget`, penguatan immutabilitas arsip dokumen hukum/keuangan, proteksi hapus user bersejarah, serta stabilisasi SSR 2FA. | `8554099`, `ca5025b`, `243e8c3`, `d578149`, `95fee8d`, `fe052d4` | Tim Project Work | Kontrol audit trail & immutabilitas arsip (`Selesai`) |
| 11 | 2 – 4 Des 2026 | Penyempurnaan SOP, PO-Invoice, Blackbox Live & Login | Perbaikan bug history pada dokumen *soft-deleted*, penyesuaian SOP dokumen, pembersihan template email, konsistensi status Invoice & PPN 11% PO, serta penyelesaian **72/72 skenario Blackbox Live** (video min. 15 detik + QR) dan perbaikan scroll fokus halaman `/login`. | `e7120ed`, `e3bf967`, `6eae336`, `a70d34e`, `5345306`, `1307b51` | Tim Project Work | Laporan Blackbox 72/72, SOP & perbaikan live (`Selesai`) |
| 12 | 6 Des 2026 *(Pagi)* | Pengujian Integrasi, RBAC & Keamanan Dokumen | Penyusunan suite PHPUnit terisolasi (*Integration Testing*, *RBAC Testing*, *Document Security Testing*) serta penyusunan rancangan instrumen Verifikasi Pakar & UAT untuk dokumen revisi Tugas Akhir. | `IntegrationWorkflowTest`, `RbacAccessControlTest`, `DocumentSecurityTest` | Tim Project Work | Suite uji integrasi, RBAC & keamanan dokumen (`Selesai`) |
| 13 | 6 Des 2026 *(Sore)* | Hardening Keamanan OWASP Top 10:2025 & Reset Sandi | Penerapan `SecurityHeadersMiddleware` (`CSP`, `HSTS`, `XFO`, `COOP`, `CORP`, `Permissions-Policy`), cookie `__Host-`, penghapusan `public/symlink.php`, penambahan `.well-known/security.txt`, penghapusan CDN Tailwind runtime, kunci **SRI SHA-384** seluruh skrip CDN, fail-closed `DocumentPolicy`, logging `Lockout` ke `AuditLog`, serta token reset sandi `10 menit` + email modern. | `bf0097e`, `c472f2a`, `16c8c3b`, `SecurityHardeningTest`, `PasswordResetEmailTest` | Tim Project Work | Kepatuhan proteksi OWASP Top 10:2025 (`Selesai`) |
| 14 | 6 Des 2026 *(Malam)* | Sinkronisasi Keuangan, Anti Double-Commit & Uji Penuh | Perbaikan query `ExecutiveController` agar histori dokumen `completed`/`paid` tetap terhitung, eliminasi double-commit PO lewat `Budget::syncCommitmentForDocument()`, pembuatan CLI `budgets:reconcile`, penyelarasan KPI `BudgetController`/`Finance Dashboard`/`Report`, perbaikan terjemahan `"Terpakai (Aktual)"` & grafik `Arus Kas (YTD)`, serta eksekusi penuh `54` test PHPUnit (`671` assertions). | `a493597`, `ReconcileBudgets`, `FinancialConsistencyTest` | Tim Project Work | Sinkronisasi keuangan & 54/54 test lulus (`Selesai`) |

Bukti riwayat aktivitas aktual repositori GitHub (`208` commit pada branch `main` hingga 6 Desember 2026) dapat dilihat pada Gambar 3.1.

![Gambar 3.1 Bukti Riwayat Commit Repositori GitHub ConfirmMe-Approval (208 Commit)](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_02_git_log_activity.png)

---

## 4. Verifikasi Pakar Aplikasi

Bagian ini merupakan **instrumen validasi resmi** untuk proses verifikasi aplikasi **ConfirmMe-Approval** oleh panel **3 orang pakar praktisi industri teknologi informasi** (bidang pemrograman & arsitektur sistem, rekayasa perangkat lunak & DevOps, serta keamanan siber) sebelum penetapan final hasil uji Tugas Akhir.

### 4.1 Identitas Panel Pakar Validator & Berita Acara Validasi

| Parameter Validasi | Keterangan |
|---|---|
| **Nama Aplikasi yang Divalidasi** | ConfirmMe — Aplikasi Approval Dokumen Terintegrasi Berbasis Web |
| **Versi / URL Produksi** | Versi 1 (`https://confirmme.my.id`) |
| **Jumlah Pakar Validator** | `3` Orang Praktisi Industri TI (Triangulasi Aspek Sistem, Pengujian/DevOps, dan Keamanan) |
| **Tanggal Pelaksanaan Verifikasi** | `07 Desember 2026` |

**Daftar Identitas Panel Pakar Validator Aplikasi:**

| No | Nama Pakar & Profil | Jabatan, Instansi & Pengalaman Kunci | Pendidikan, Sertifikasi & Fokus Validasi |
| :---: |---|---|---|
| 1 | **Andri Kurniawan**<br>LinkedIn: `https://www.linkedin.com/in/andri-kurniawan-17912238/` | **Information Technology Programmer** — *Systems on Silicon Manufacturing Company Pte Ltd (SSMC)*, Singapore<br>• Headline: *IT Programmer & System Analyst*<br>• Pengalaman sebelumnya: *Information Technology Programmer* di **MUFG Bank** (7 tahun 11 bulan), *.Net Developer* di **Asuransi Astra**, *Assistant Manager IT* di **PT. Aditiya Mandiri Sejahtera**, serta pengembang sistem ERP sejak 2010 (**OPAC Barata**, **PT. Intersoft**). | • Pendidikan: `Bachelor's degree, Information Technology` — **STMIK MH Thamrin**<br>• Keahlian kunci: `.NET Core`, `ASP.NET MVC`, `SQL Server`, `SSIS`, `ERP Implementations`<br>• **Fokus Validasi:** Arsitektur Sistem Informasi, Alur Kerja (*Workflow*) & Struktur Basis Data |
| 2 | **M Aldi Gunawan**<br>LinkedIn: `https://www.linkedin.com/in/didinawan/` | **Technical Support Engineer** — *Asiatek Solusi Indonesia*, Jakarta<br>• Headline: *Technical Support Engineer di Asiatek Solusi Indonesia*<br>• Pengalaman sebelumnya: *Information Technology Engineer* di **PT Info Solusindo Data Utama** (Des 2023 – Okt 2026), *Frontend Developer* di **PT Permata kencana Raya**, serta *Project Manager* aplikasi E-Tamu di **PT. Sugar Labinta**. | • Pendidikan: `Bachelor of Technology - BTech, Informatika` — **Institut Teknologi Sumatera**<br>• Sertifikasi (IBM): `IBM Applied DevOps Engineering`, `Application Security for Developers and DevOps Professionals`, `Introduction to Test and Behavior Driven Development`<br>• **Fokus Validasi:** Rekayasa Perangkat Lunak, Pengujian Sistem & Kesiapan Operasional DevOps |
| 3 | **Mohammad Hanif**<br>LinkedIn: `https://www.linkedin.com/in/mohammad-h4nif/` | **Cyber Security Analyst** — *Inovasi Informatika Indonesia, PT*, Jakarta<br>• Headline: *Cybersecurity-Analyst \| System & Security Monitoring \| Threat Hunting*<br>• Pengalaman sebelumnya: *Engineer Onsite Data Center Operations* di **PT Info Solusindo Data Utama** (Des 2023 – Mei 2026), *IT Help Desk Support* di **PT Pelindo Terminal Petikemas**, dan *IT Web Developer* di **PT. Swadaya Graha (Semen Indonesia Group)**. | • Pendidikan: `Informatics Management` — **Politeknik Negeri Malang**<br>• Sertifikasi: `CompTIA Cybersecurity Analyst (CySA+)`, `Security Operations Center (SOC)` (Cisco), `Exploitation and Penetration Testing with Metasploit` (IBM)<br>• **Fokus Validasi:** Keamanan Informasi (OWASP), Hak Akses (RBAC) & Integritas Dokumen |

### 4.2 Ringkasan Spesifikasi Teknis Objek Verifikasi Pakar

Untuk mendukung pemeriksaan objektif oleh panel pakar, berikut ringkasan implementasi sistem yang dapat diinspeksi secara langsung baik melalui aplikasi berjalan maupun kode sumber:

1. **Kesesuaian Arsitektur:** Laravel 12 MVC + *Service Layer* (`ApprovalWorkflowService`, `TotpService`, `EmailNotificationService`) dengan prinsip *Zero Hardcoding* pada template, workflow, dan hak akses.
2. **Struktur Data & Skalabilitas:** `72` migrasi basis data MySQL dengan dukungan kolom JSON tervalidasi untuk skema formulir dinamis tanpa modifikasi skema DDL tiap kali admin menambah jenis pengajuan baru.
3. **Mekanisme Keamanan Aplikasi (Standar OWASP Top 10:2025):** RBAC berbasis Spatie Permission, otorisasi tingkat objek *fail-closed* melalui `DocumentPolicy`, 2FA TOTP (RFC 6238) untuk eksekutif, integritas hash SHA-256 pada verifikasi publik `/verify/{hash}`, header keamanan HTTP (`SecurityHeadersMiddleware` dengan strict CSP, HSTS, COOP, CORP, XFO), penguncian *Subresource Integrity* (SRI SHA-384), cookie `__Host-`, masa berlaku token reset sandi `10 menit`, pencatatan `AuditLog` + `Lockout`, serta penghapusan skrip sensitif.
4. **Kualitas Luaran, Sinkronisasi Keuangan & Keandalan Fungsional:** Mesin PDF universal `pdf.document` + QR Code `70x70px` ISO/IEC 18004, idempoten komitmen budget PO (`Budget::syncCommitmentForDocument` & `budgets:reconcile`), sinkronisasi histori dokumen final di Executive & Finance Dashboard, serta hasil eksekusi pengujian nyata (`72/72` skenario Blackbox Live dan **`54/54` test PHPUnit / `671` assertions**).

### 4.3 Instrumen & Hasil Penilaian Validasi Pakar Aplikasi (Skala Likert 1–5)

**Petunjuk Penilaian Pakar:** Setiap pakar (**Pakar 1 s.d. Pakar 3**) menilai secara independen menggunakan skala `1–5` pada butir indikator 1–12, kemudian hasilnya direkapitulasi pada **Bagian 4.4**:
- **1** = Sangat Tidak Sesuai / Tidak Layak
- **2** = Tidak Sesuai / Perlu Perbaikan Besar
- **3** = Cukup Sesuai / Perlu Perbaikan Minor
- **4** = Sesuai / Layak
- **5** = Sangat Sesuai / Sangat Layak

**Nama Pakar 1: Andri Kurniawan** *(Skor Total: `59 / 60` | Persentase: `98,3%`)*

| No | Dimensi & Indikator Penilaian Pakar | 1 | 2 | 3 | 4 | 5 | Catatan Teknis Pakar |
| :---: |---| :---: | :---: | :---: | :---: | :---: |---|
| **A** | **Kesesuaian Kebutuhan & Alur Bisnis Approval** | | | | | | |
| 1 | Alur pengajuan dokumen dinamis telah memfasilitasi kebutuhan pengajuan multi-divisi secara akurat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 2 | Logika persetujuan berjenjang (*Hybrid Approver*, auto-skip, revisi, penolakan) berjalan sesuai hierarki organisasi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 3 | Integrasi alur pengadaan hingga keuangan (Dokumen PO -> PO -> Invoice -> Realisasi Budget) konsisten dan logis. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **B** | **Arsitektur Sistem & Struktur Basis Data** | | | | | | |
| 4 | Penerapan arsitektur MVC, pemisahan *Service Layer*, dan prinsip konfigurasi dinamis (*Zero Hardcoding*) sudah tepat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 5 | Desain relasi basis data (`users`, `documents`, `document_approvals`, `budgets`, `audit_logs`) ternormalisasi dengan integritas referensi yang baik. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 6 | *Dynamic Form Builder* mampu menangani penambahan jenis formulir dan alur baru tanpa perubahan kode program. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **C** | **Keamanan Sistem, OWASP 2025, RBAC & Integritas Dokumen** | | | | | | |
| 7 | Pembatasan hak akses berbasis role dan permission (RBAC) serta `DocumentPolicy` *fail-closed* memisahkan kewenangan tiap aktor dengan aman (*Least Privilege*). | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 8 | Penerapan 2FA (TOTP/Email OTP), header keamanan HTTP (CSP, HSTS, COOP/CORP), penguncian SRI CDN, reset sandi 10 menit, dan penguncian dokumen final memadai. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 9 | Mekanisme hash SHA-256 pada QR Code dan `AuditLog` menjamin keaslian serta ketertelusuran riwayat dokumen. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **D** | **Kualitas Antarmuka, Luaran PDF & Kesiapan Produksi** | | | | | | |
| 10 | Tata letak antarmuka pengguna bersifat bersih, konsisten, responsif, dan mudah dipahami oleh pengguna operasional. | `[ ]` | `[ ]` | `[ ]` | `[X]` | `[ ]` | |
| 11 | Format keluaran dokumen PDF universal (kop surat, tabel dinamis, blok tanda tangan QR `70x70px`) rapi dan siap pakai secara resmi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 12 | Penanganan kesalahan sistem, validasi form, dan dokumentasi teknis/SOP memadai untuk penerapan di lingkungan kerja nyata. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |

**Nama Pakar 2: M Aldi Gunawan** *(Skor Total: `59 / 60` | Persentase: `98,3%`)*

| No | Dimensi & Indikator Penilaian Pakar | 1 | 2 | 3 | 4 | 5 | Catatan Teknis Pakar |
| :---: |---| :---: | :---: | :---: | :---: | :---: |---|
| **A** | **Kesesuaian Kebutuhan & Alur Bisnis Approval** | | | | | | |
| 1 | Alur pengajuan dokumen dinamis telah memfasilitasi kebutuhan pengajuan multi-divisi secara akurat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 2 | Logika persetujuan berjenjang (*Hybrid Approver*, auto-skip, revisi, penolakan) berjalan sesuai hierarki organisasi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 3 | Integrasi alur pengadaan hingga keuangan (Dokumen PO -> PO -> Invoice -> Realisasi Budget) konsisten dan logis. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **B** | **Arsitektur Sistem & Struktur Basis Data** | | | | | | |
| 4 | Penerapan arsitektur MVC, pemisahan *Service Layer*, dan prinsip konfigurasi dinamis (*Zero Hardcoding*) sudah tepat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 5 | Desain relasi basis data (`users`, `documents`, `document_approvals`, `budgets`, `audit_logs`) ternormalisasi dengan integritas referensi yang baik. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 6 | *Dynamic Form Builder* mampu menangani penambahan jenis formulir dan alur baru tanpa perubahan kode program. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **C** | **Keamanan Sistem, OWASP 2025, RBAC & Integritas Dokumen** | | | | | | |
| 7 | Pembatasan hak akses berbasis role dan permission (RBAC) serta `DocumentPolicy` *fail-closed* memisahkan kewenangan tiap aktor dengan aman (*Least Privilege*). | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 8 | Penerapan 2FA (TOTP/Email OTP), header keamanan HTTP (CSP, HSTS, COOP/CORP), penguncian SRI CDN, reset sandi 10 menit, dan penguncian dokumen final memadai. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 9 | Mekanisme hash SHA-256 pada QR Code dan `AuditLog` menjamin keaslian serta ketertelusuran riwayat dokumen. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **D** | **Kualitas Antarmuka, Luaran PDF & Kesiapan Produksi** | | | | | | |
| 10 | Tata letak antarmuka pengguna bersifat bersih, konsisten, responsif, dan mudah dipahami oleh pengguna operasional. | `[ ]` | `[ ]` | `[ ]` | `[X]` | `[ ]` | |
| 11 | Format keluaran dokumen PDF universal (kop surat, tabel dinamis, blok tanda tangan QR `70x70px`) rapi dan siap pakai secara resmi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 12 | Penanganan kesalahan sistem, validasi form, dan dokumentasi teknis/SOP memadai untuk penerapan di lingkungan kerja nyata. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |

**Nama Pakar 3: Mohammad Hanif** *(Skor Total: `59 / 60` | Persentase: `98,3%`)*

| No | Dimensi & Indikator Penilaian Pakar | 1 | 2 | 3 | 4 | 5 | Catatan Teknis Pakar |
| :---: |---| :---: | :---: | :---: | :---: | :---: |---|
| **A** | **Kesesuaian Kebutuhan & Alur Bisnis Approval** | | | | | | |
| 1 | Alur pengajuan dokumen dinamis telah memfasilitasi kebutuhan pengajuan multi-divisi secara akurat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 2 | Logika persetujuan berjenjang (*Hybrid Approver*, auto-skip, revisi, penolakan) berjalan sesuai hierarki organisasi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 3 | Integrasi alur pengadaan hingga keuangan (Dokumen PO -> PO -> Invoice -> Realisasi Budget) konsisten dan logis. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **B** | **Arsitektur Sistem & Struktur Basis Data** | | | | | | |
| 4 | Penerapan arsitektur MVC, pemisahan *Service Layer*, dan prinsip konfigurasi dinamis (*Zero Hardcoding*) sudah tepat. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 5 | Desain relasi basis data (`users`, `documents`, `document_approvals`, `budgets`, `audit_logs`) ternormalisasi dengan integritas referensi yang baik. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 6 | *Dynamic Form Builder* mampu menangani penambahan jenis formulir dan alur baru tanpa perubahan kode program. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **C** | **Keamanan Sistem, OWASP 2025, RBAC & Integritas Dokumen** | | | | | | |
| 7 | Pembatasan hak akses berbasis role dan permission (RBAC) serta `DocumentPolicy` *fail-closed* memisahkan kewenangan tiap aktor dengan aman (*Least Privilege*). | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 8 | Penerapan 2FA (TOTP/Email OTP), header keamanan HTTP (CSP, HSTS, COOP/CORP), penguncian SRI CDN, reset sandi 10 menit, dan penguncian dokumen final memadai. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 9 | Mekanisme hash SHA-256 pada QR Code dan `AuditLog` menjamin keaslian serta ketertelusuran riwayat dokumen. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| **D** | **Kualitas Antarmuka, Luaran PDF & Kesiapan Produksi** | | | | | | |
| 10 | Tata letak antarmuka pengguna bersifat bersih, konsisten, responsif, dan mudah dipahami oleh pengguna operasional. | `[ ]` | `[ ]` | `[ ]` | `[X]` | `[ ]` | |
| 11 | Format keluaran dokumen PDF universal (kop surat, tabel dinamis, blok tanda tangan QR `70x70px`) rapi dan siap pakai secara resmi. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |
| 12 | Penanganan kesalahan sistem, validasi form, dan dokumentasi teknis/SOP memadai untuk penerapan di lingkungan kerja nyata. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[X]` | |

### 4.4 Rekapitulasi Penilaian, Rumus Persentase Kelayakan Per Aspek & Pengesahan Panel Pakar

- **Rumus Skor Kelayakan Per Aspek maupun Keseluruhan (`N = 3 Pakar`):**
  - `Persentase Kelayakan (%) = (Jumlah Skor Diperoleh / Skor Maksimal) x 100%`
  - **Skor Maksimal Per Aspek (Panel 3 Pakar):** `3 butir x 5 (skor maks) x 3 (pakar) = 45` *(atau `15` per individu pakar)*.
  - **Skor Maksimal Keseluruhan (Panel 3 Pakar):** `12 butir x 5 (skor maks) x 3 (pakar) = 180` *(atau `60` per individu pakar)*.
- **Kriteria Interpretasi Kelayakan:**
  - `81% – 100%`: **Sangat Layak** (Siap diimplementasikan tanpa revisi substansial)
  - `61% – 80%`: **Layak** (Dapat diimplementasikan dengan catatan perbaikan minor)
  - `41% – 60%`: **Cukup Layak** (Memerlukan penyempurnaan pada modul tertentu)
  - `<= 40%`: **Tidak Layak** (Memerlukan perancangan/perbaikan menyeluruh)

**Rekapitulasi Persentase Kelayakan Per Aspek Fitur (Panel N = 3 Pakar):**

| Aspek Penilaian Pakar | Butir Indikator | Skor P1 / P2 / P3 | Skor Aktual Total (Maks) | Persentase Kelayakan (`%`) | Kategori Kelayakan |
|---|---|:---:|:---:|:---:|---|
| **Aspek A:** Kesesuaian Kebutuhan & Alur Bisnis Approval | Butir 1 – 3 | `15 / 15 / 15` | `45 / 45` | **`100,0%`** | **Sangat Layak** |
| **Aspek B:** Arsitektur Sistem & Struktur Basis Data | Butir 4 – 6 | `15 / 15 / 15` | `45 / 45` | **`100,0%`** | **Sangat Layak** |
| **Aspek C:** Keamanan Sistem, OWASP 2025, RBAC & Integritas | Butir 7 – 9 | `15 / 15 / 15` | `45 / 45` | **`100,0%`** | **Sangat Layak** |
| **Aspek D:** Kualitas Antarmuka, Luaran PDF & Kesiapan Produksi | Butir 10 – 12 | `14 / 14 / 14` | `42 / 45` | **`93,3%`** | **Sangat Layak** |
| **Total Kelayakan Keseluruhan Sistem (Panel 3 Pakar)** | **Butir 1 – 12** | **`59 / 59 / 59`** | **`177 / 180`** | **`98,3%`** | **Sangat Layak** |

**Rekapitulasi Skor Individual Masing-Masing Pakar Validator:**

| Kode | Nama Pakar Validator | Jabatan & Instansi | Skor Total (Maks `60`) | Persentase (`%`) & Keputusan |
| :---: |---|---| :---: |---|
| **P1** | **Andri Kurniawan** | IT Programmer — *Systems on Silicon Manufacturing Company Pte Ltd (SSMC)*, Singapore | **`59 / 60`** | `98,3%` \| Layak Tanpa Revisi |
| **P2** | **M Aldi Gunawan** | Technical Support Engineer — *Asiatek Solusi Indonesia*, Jakarta | **`59 / 60`** | `98,3%` \| Layak Tanpa Revisi |
| **P3** | **Mohammad Hanif** | Cyber Security Analyst — *Inovasi Informatika Indonesia, PT*, Jakarta | **`59 / 60`** | `98,3%` \| Layak Tanpa Revisi |

| Ringkasan Keputusan & Catatan Panel Pakar | Isian |
|---|---|
| **Status Keputusan Akhir Panel Pakar** | **`[X] Layak Tanpa Revisi`** \| `[ ] Layak dengan Revisi Minor` \| `[ ] Perlu Perbaikan` |
| **Kesimpulan & Saran Teknis Pakar** | Secara keseluruhan panel pakar menilai sistem ConfirmMe-Approval **Sangat Layak** (`98,3%` atau skor `177/180`) untuk diterapkan tanpa revisi fungsional maupun keamanan. Aspek kesesuaian kebutuhan & alur approval (Aspek A), arsitektur sistem & basis data (Aspek B), serta keamanan OWASP 2025/RBAC/SHA-256 (Aspek C) memperoleh skor sempurna `100,0%` (`45/45`). Pada Aspek D (`93,3%` atau `42/45`), ketiga pakar memberi skor `4/5` pada indikator tata letak antarmuka pengguna sebagai catatan penyempurnaan minor konsistensi tampilan ke depan. |

**Lembar Pengesahan Panel Pakar Validator:**

| Pakar Validator 1 (Arsitektur & Workflow) | Pakar Validator 2 (RPL, Pengujian & DevOps) | Pakar Validator 3 (Keamanan Siber & OWASP) |
|---|---|---|
| Tempat / Tanggal: Singapore, 07 Desember 2026<br><br><br>*(Ditandatangani)*<br><br>**Andri Kurniawan, S.Kom**<br>IT Programmer — SSMC Singapore | Tempat / Tanggal: Jakarta, 07 Desember 2026<br><br><br>*(Ditandatangani)*<br><br>**M Aldi Gunawan, S.Kom**<br>Technical Support Engineer — Asiatek Solusi Indonesia | Tempat / Tanggal: Jakarta, 07 Desember 2026<br><br><br>*(Ditandatangani)*<br><br>**Mohammad Hanif, S.Kom**<br>Cyber Security Analyst — Inovasi Informatika Indonesia<br>ID/NIP: `1731710012` |

---

## 5. Pengujian Black Box Testing

Pengujian kotak hitam (*Black Box Testing*) dilakukan secara **live end-to-end** menggunakan otomasi peramban Playwright (`1280x720`, durasi minimal `15 detik` per video) terhadap server produksi `https://confirmme.my.id`. Seluruh **72 skenario uji (`BB-01` s.d. `BB-72`)** mencakup alur positif, skenario negatif/validasi input, batas anggaran/tanggal, immutabilitas status final, serta penegakan RBAC & feature toggle.

### 5.1 Ringkasan Rekapitulasi Pengujian Black Box Live (9 Modul)

| No | Modul Pengujian | Rentang ID | Jumlah Skenario | Cakupan Jenis Skenario | Hasil |
| :---: |---|---|:---:|---|:---:|
| 1 | Autentikasi & Akun | `BB-01` s.d. `BB-08` | 8 | Login multi-role, gagal kredensial, validasi registrasi, lupa password, profil, logout | `LULUS (8/8)` |
| 2 | Dashboard, Navigasi & Feed | `BB-09` s.d. `BB-15` | 7 | Isolasi menu sidebar per role, pencarian `/search`, notifikasi, pengumuman | `LULUS (7/7)` |
| 3 | Pengajuan Dokumen Dinamis | `BB-16` s.d. `BB-24` | 9 | Wizard 7 template aktif, dynamic fields, validasi wajib isi, auto-sum, batch submit, lock edit 403, hapus ditolak | `LULUS (9/9)` |
| 4 | Alur Persetujuan, Revisi & Tolak | `BB-25` s.d. `BB-33` | 9 | Antrean approval, minta revisi, kirim ulang, persetujuan bertahap, tolak berantai, komentar, riwayat | `LULUS (9/9)` |
| 5 | Universal PDF & Verifikasi QR | `BB-34` s.d. `BB-39` | 6 | PDF Formulir Portrait, PDF Pengadaan Landscape, download attachment PDF, verifikasi publik `/verify/{hash}`, `?step=1`, hash palsu | `LULUS (6/6)` |
| 6 | Keuangan: Budget, PO & Invoice | `BB-40` s.d. `BB-49` | 10 | Dashboard keuangan, daftar & validasi budget, PO PPN 11%, validasi batas anggaran, immutabilitas PO, cetak PDF PO & Invoice, validasi jatuh tempo | `LULUS (10/10)` |
| 7 | Arsip, Tim, Laporan & Executive | `BB-50` s.d. `BB-56` | 7 | Filter arsip, dokumen tim departemen, laporan multi-halaman, executive dashboard & high-value filter | `LULUS (7/7)` |
| 8 | Panel Admin & Sistem | `BB-57` s.d. `BB-64` | 8 | Direktori user, proteksi hapus diri & email duplikat, role matrix, departemen, features, workflow, form builder, ekspor audit PDF | `LULUS (8/8)` |
| 9 | Keamanan, Feature Toggle & RBAC | `BB-65` s.d. `BB-72` | 8 | Proteksi sesi guest, blokir 403 akses silang role/admin/finance/executive/bulk, toggle HRIS & Loan nonaktif, isolasi dokumen lintas departemen | `LULUS (8/8)` |
| | **Total Pengujian Black Box Live** | **`BB-01` s.d. `BB-72`** | **72** | **Seluruh modul aktif produksi (`https://confirmme.my.id`)** | **`LULUS (72/72)`** |

### 5.2 Sampel Kasus Uji Representatif Black Box Testing

| ID | Skenario Pengujian | Data Input / Sesi | Hasil yang Diharapkan | Hasil Aktual Tercatat | Status |
| :---: |---|---|---|---|:---:|
| `BB-02` | Login berhasil sebagai Direktur Finance | `sahrul.r.dhani@gmail.com`, password valid | Autentikasi berhasil dan langsung diarahkan ke `/finance` | Redirect otomatis ke `/finance` dashboard keuangan (`17.2s`) | `LULUS` |
| `BB-04` | Login gagal dengan kredensial tidak valid | `qa.invalid@confirmme.my.id`, sandi salah | Sesi gagal dibuat, tetap di `/login`, pesan error tampil | Tetap di `/login` & pesan kesalahan kredensial tampil (`17.2s`) | `LULUS` |
| `BB-22` | Pengajuan Permintaan Pembelian Barang dengan auto-sum | Item `Kertas A4 80gsm QA`, Qty `3`, Harga `100000` | Tabel dinamis dan subtotal (`300.000`) tersimpan lengkap | Tabel dinamis dan kalkulasi subtotal tersimpan akurat (`17.2s`) | `LULUS` |
| `BB-28` | Approver meminta Revisi dengan catatan | Catatan revisi di `/approvals/{id}` | Dokumen dikembalikan ke pengaju berstatus `Perlu Revisi` | Status dokumen menjadi `Perlu Revisi` (`18.2s`) | `LULUS` |
| `BB-38` | Verifikasi QR publik dengan sorotan penandatangan (`?step=1`) | URL `/verify/{hash}?step=1` tanpa login | Kartu Tanda Tangan Elektronik Sah langkah ke-1 tersorot | Kartu penandatangan langkah ke-1 tersorot akurat (`17.6s`) | `LULUS` |
| `BB-45` | Immutabilitas PO berstatus final & peringatan PPN | `PO-202612-0003` (ID `7`), percobaan submit `PUT` | Tombol Edit absen di detail & permintaan ubah `PUT` ditolak | Percobaan ubah `PUT` ditolak dengan flash error (`17.7s`) | `LULUS` |
| `BB-72` | Isolasi dokumen lintas departemen (`DocumentPolicy`) | Pemohon Sales, pengakses Staff HR | `DocumentPolicy` menolak akses dengan `HTTP 403` | Staff HR ditolak akses (`HTTP 403`) saat membuka dokumen Sales (`20.4s`) | `LULUS` |

> **Lampiran Lengkap Bukti Black Box:** Matriks lengkap 72 baris beserta **72 QR Code bukti rekaman video `.webm`** (Google Drive folder `1zx-5ZZ9sxBcAdEp4YU5aGD1qCsSzE4r8`) tersedia secara utuh pada dokumen lampiran terpisah `docs/Laporan Blackbox Testing ConfirmMe.docx`.

---

## 6. Pengujian Integration Testing

Pengujian integrasi (*Integration Testing*) bertujuan memverifikasi keterhubungan fungsional antar-komponen internal aplikasi—yaitu antara *HTTP Router*, *Controller*, *Middleware*, *Policy*, *ApprovalWorkflowService*, *Eloquent ORM*, *Notification/Mailer*, *TotpService*, *DomPDF Renderer*, serta *QR Generator*—dalam satu siklus proses bisnis utuh. Pengujian dijalankan nyata menggunakan **PHPUnit 11.5.55** terhadap kerangka Laravel 12 dengan basis data transaksional terisolasi.

### 6.1 Lingkup & Hasil Eksekusi Integration Testing

Eksekusi suite uji integrasi dilaksanakan pada **6 Desember 2026** melalui perintah:
`php artisan test tests/Feature/FinancialConsistencyTest.php tests/Feature/ExecutiveDashboardTest.php tests/Feature/InvoiceAndPoConsistencyTest.php tests/Feature/IntegrationWorkflowTest.php tests/Feature/AuditLogTest.php tests/Feature/EmailNotificationTemplateTest.php tests/Feature/TwoFactorOtpTest.php tests/Feature/PasswordResetEmailTest.php`

| Kode Uji | Skenario Integrasi Lintas Modul | Komponen yang Terintegrasi | Hasil Aktual & Asersi Terverifikasi | Durasi | Status |
| :---: |---|---|---|:---:|:---:|
| `IT-01` | Pengajuan Dinamis, *Auto-Sum* Tabel & *Hybrid Approver Routing* | `DocumentController::store`, `DocumentTemplate`, `ApprovalWorkflowService::initializeWorkflow`, `Department` | Nomor `DOC-YYYYMM-XXXX` terbuat otomatis; `estimated_budget` terhitung `12.500.000` dari item tabel; 3 langkah approver (`hierarchy:atasan_langsung` -> `role:purchasing` -> `hierarchy:direktur`) terbentuk lengkap beserta flag `can_edit` & `pdf_label`. | `0.15s` | `LULUS` |
| `IT-02` | Approval Multi-Tingkat, 2FA TOTP, Hash SHA-256, `ApprovalLog` & QR Verify | `ApprovalController`, `TwoFactorController`, `TotpService::getCode/verifyCode`, `Document::generateApprovalHash`, `VerificationController` | Supervisor approve step-1 -> sistem mengalihkan ke Direktur IT -> approval Direktur dialihkan ke gate `/2fa/{doc}` -> verifikasi TOTP sukses -> status `approved`, hash 64-karakter SHA-256 terbentuk, notifikasi `notify_roles` terkirim, dan `/verify/{hash}?step=` tampil valid. | `0.18s` | `LULUS` |
| `IT-03` | Alur Revisi Berulang, Pembaruan Pemohon, Resubmit ke Step Awal & Penolakan | `ApprovalController::revise/reject`, `DocumentController::update/submit`, `resubmitAfterRevision` | Permintaan revisi Manager mengubah status ke `revision` (`revision_count = 1`); setelah pengeditan & submit ulang oleh Staff, antrean kembali ke langkah-1 (`supervisor_review`) dengan seluruh status step di-reset ke `pending`; aksi `reject` di step-1 menghentikan rantai menjadi `rejected`. | `0.17s` | `LULUS` |
| `IT-04` | Siklus *Procurement-to-Finance*: Dokumen PO -> Budget -> Purchase Order -> Invoice -> Pembayaran -> 3 PDF | `ApprovalWorkflowService`, `Budget::syncCommitmentForDocument`, `PurchaseOrderController`, `InvoiceController`, `Barryvdh\DomPDF`, `QrCode` SVG | Approval dokumen `po` mengikat `committed_budget` sekali sebesar `11.100.000`; penerbitan PO tidak menggandakan komitmen (tetap `11.100.000`); `createFromPO` mengubah PO ke `completed` & menghasilkan Invoice `issued`; pelunasan invoice memindahkan tepat `11.100.000` ke `used_amount` dan membersihkan `committed_budget` ke `0`; cetak PDF Dokumen, PO, dan Invoice mengembalikan `application/pdf` valid. | `1.94s` | `LULUS` |
| `IT-05` | Dampak Perubahan Workflow Template oleh Admin terhadap Dokumen Pending | `Admin\TemplateController::update`, `autoRejectPendingDocumentsForTemplate`, `AuditLog` | Pengubahan susunan `workflow` pada template aktif oleh Admin otomatis menolak dokumen pending yang masih memakai rantai workflow lama (`status = rejected` dengan alasan perubahan Admin). | `0.15s` | `LULUS` |
| `IT-06` | Siklus Hidup Pinjaman Karyawan (*Employee Loan* -> Pencairan -> Pelunasan) | `ApprovalWorkflowService::createEmployeeLoan`, `EmployeeLoan`, `LoanController::disburse/recordRepayment`, `DocumentController::show` | Approval dokumen tipe `loan` senilai `6.000.000` (6 bulan) meng-set status dokumen `waiting_disbursement` dan menciptakan record `EmployeeLoan` (`monthly_installment = 1.000.000`); pencairan & pelunasan melalui controller memperbarui pinjaman ke `paid_off` (`outstanding = 0`) dan menyinkronkan status dokumen ke `paid`. | `0.29s` | `LULUS` |
| `IT-07` | Konsistensi Lintas Dashboard Keuangan, Eksekutif, Arsip & Rekonsiliasi CLI | `ExecutiveController`, `Finance\DashboardController`, `BudgetController`, `ReportController`, `ReconcileBudgets`, `ArchiveController` | PO disetujui `30.000.000` lalu terbit `25.000.000` menyesuaikan `committed_budget` ke `25.000.000`; pembayaran bertahap `10.000.000` + `15.000.000` memindahkan ke `used_amount`; label `"Terpakai (Aktual)"` & `"Rp 1,78 M"` sinkron; histori dokumen `paid` tetap tampil di Arsip & `Executive Dashboard`; perintah `budgets:reconcile --apply` membersihkan saldo ganda historis. | `0.78s` | `LULUS` |

**Pengujian Integrasi Modul Pendukung yang Turut Lulus dalam Suite yang Sama:**

| Berkas Uji Integrasi Eksisting | Cakupan Modul Terintegrasi | Jumlah Test | Status |
|---|---| :---: | :---: |
| `tests/Feature/AuditLogTest.php` | Integrasi pencatatan `AuditLog` diff pada CRUD User, Role, Departemen, Template, Workflow, Feature Toggle, Login/Logout, dan ekspor PDF audit | `7 passed` | `LULUS` |
| `tests/Feature/EmailNotificationTemplateTest.php` | Integrasi `EmailNotificationService`, `EmailTemplateSeeder`, pembersihan nama hardcoded, dan render template HTML PO/OTP/Leave/NewUser | `3 passed` | `LULUS` |
| `tests/Feature/ExecutiveDashboardTest.php` | Integrasi KPI Executive Dashboard (`PO Internal`, `EmployeeLoan` aktif, grafik 6 bulan), kelestarian dokumen `paid`/`completed` tanpa menghitung pinjaman, perhitungan overdue, dan `ApprovalLog` | `4 passed` | `LULUS` |
| `tests/Feature/InvoiceAndPoConsistencyTest.php` | Integrasi konsistensi label status Invoice (`issued` -> `Menunggu Pembayaran`) di halaman web/PDF dan peringatan PPN `11%` PO | `2 passed` | `LULUS` |
| `tests/Feature/TwoFactorOtpTest.php` | Integrasi pembangkitan OTP email 6-digit, isolasi OTP multi-dokumen, otorisasi approver aktif, rate limit OTP, serta integrasi TOTP | `6 passed` | `LULUS` |
| `tests/Feature/PasswordResetEmailTest.php` | Integrasi masa kedaluwarsa token reset sandi `10 menit` pada Laravel Password Broker serta rendering email HTML modern `emails.reset-password` | `2 passed` | `LULUS` |

**Rekapitulasi Total Integration Testing:** `32` test case integrasi (`IT-01` s.d. `IT-06` + `2` test `FinancialConsistencyTest` pada `IT-07` + `24` test integrasi lintas modul pendukung) **lulus 100%** dengan **0 kegagalan**, sebagaimana diperlihatkan pada tangkapan layar eksekusi terminal PHPUnit (Gambar 6.1).

![Gambar 6.1 Bukti Eksekusi PHPUnit Suite Integration Testing Lintas Modul (32/32 Lulus)](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_03_integration_tests.png)

---

## 7. Pengujian Hak Akses (Role-Based Access Control)

Pengujian RBAC memastikan pembatasan wewenang berjalan secara dinamis menggunakan kombinasi **Spatie Permission**, **Middleware** (`auth`, `verified`, `active`, `has_role`, `permission:...`, `can:...`, `feature:...`), serta **DocumentPolicy** sesuai prinsip *Least Privilege* dan *Separation of Duties*.

### 7.1 Matriks Hak Akses Role Utama ConfirmMe

| Role | Pengajuan & Dokumen Sendiri | Antrean & Keputusan Approval | Bulk Approval | Modul Keuangan (Budget / PO / Invoice / Loan) | Executive Dashboard | Laporan & Ekspor | Admin Panel (Users / Roles / Templates / Audit) |
|---|---|---|---|---|---|---|---|
| `staff` | Penuh (Buat, Edit Draft/Revisi, Submit, Hapus Draft/Ditolak) | Ditolak (`403`) | Ditolak (`403`) | Hanya `Pinjaman Saya` (jika modul aktif) | Ditolak (`403`) | Ditolak (`403`) | Ditolak (`403`) |
| `supervisor` | Penuh + Lihat Dokumen Tim Departemen | Setujui / Revisi / Tolak (khusus step aktifnya) | Diizinkan | Ditolak (`403`) | Ditolak (`403`) | Lihat Laporan | Ditolak (`403`) |
| `manager` | Penuh + Lihat & Cetak Dokumen Departemen | Setujui / Revisi / Tolak (khusus step aktifnya) | Diizinkan | Ditolak (`403`) | Ditolak (`403`) | Lihat Laporan | Ditolak (`403`) |
| `purchasing` | Buat & Lihat | Sesuai workflow | Sesuai izin | Buat, Edit Draft, Terbitkan & Cetak **PO** (Ditolak di Budget & Invoice) | Ditolak (`403`) | Lihat Laporan | Ditolak (`403`) |
| `finance` | Buat & Lihat | Sesuai workflow & dapat sesuaikan nominal | Sesuai izin | Penuh **Budget, PO, Invoice, Pencairan & Cicilan Loan** | Ditolak (`403`) | Lihat & Ekspor | Ditolak (`403`) |
| `direktur_*` *(HR, Finance, IT, Sales, Ops)* | Buat, Lihat Semua & Cetak | Penuh (**Wajib 2FA** tiap persetujuan) | **Diblokir** *(Wajib 1-per-1 dengan 2FA)* | Khusus `direktur_finance`: Cetak PO & Invoice; lainnya Ditolak | Ditolak (`403`) | Lihat & Ekspor | Ditolak (`403`) |
| `presiden_direktur` | Buat, Lihat Semua & Cetak | Penuh (**Wajib 2FA** di Antrean Eksekutif) | **Diblokir** *(Wajib 1-per-1 dengan 2FA)* | Monitoring & Persetujuan | **Penuh** (`/executive`) | Lihat & Ekspor | Hanya lihat Audit Log (tanpa ubah konfigurasi) |
| `admin` | Lihat Semua & Arsip | Lihat saja (tanpa eksekusi approval operasional) | Ditolak (`403`) | Ditolak (`403`) | **Ditolak (`403`)** | Lihat & Ekspor | **Penuh** (Users, Roles, Departments, Features, Workflow, Templates, Audit Log) |

### 7.2 Hasil Pengujian Otomatis RBAC (`tests/Feature/RbacAccessControlTest.php`)

Seluruh 6 kelompok skenario pada `RbacAccessControlTest.php` dijalankan nyata pada **6 Desember 2026** terhadap rute produksi Laravel:

| Kode Uji | Skenario Pengujian RBAC | Rute & Mekanisme yang Diuji | Hasil Aktual & Bukti Validasi | Durasi | Status |
| :---: |---|---|---|:---:|:---:|
| `RBAC-01` | Penanganan akun tanpa role (`EnsureUserHasRole`) & pemutusan paksa akun nonaktif (`EnsureUserIsActive`) | `GET /dashboard`, `GET /documents`, `GET /profile` | Akun aktif tanpa role dialihkan ke `/account/pending` pada `/dashboard` & `/documents`, namun tetap boleh ke `/profile`; akun aktif yang diubah menjadi `is_active = false` langsung ter-logout paksa ke `/login` pada request berikutnya (`assertGuest()`). | `0.22s` | `LULUS` |
| `RBAC-02` | Pembatasan hak akses minimum (*Least Privilege*) pada role `staff` | `11` endpoint terlarang (`/approvals/bulk`, `/reports`, `/finance`, `/executive`, `/admin/*`) | `staff` mendapat `200 OK` pada `/documents` dan `/documents/create`, sementara seluruh **11 rute administratif, keuangan, laporan, dan eksekutif mengembalikan `HTTP 403`**. | `0.22s` | `LULUS` |
| `RBAC-03` | Pemisahan tugas (*Separation of Duties*) lintas role `admin`, `purchasing`, `finance`, dan `presiden_direktur` | `/admin/*`, `/finance/budgets`, `/finance/po/create`, `/finance/invoices`, `/executive` | `admin` diizinkan di `/admin/*` namun mendapat `403` di `/executive` dan `/finance`; `purchasing` diizinkan di `/finance/po/create` namun `403` di Budget dan Create Invoice; `finance` diizinkan di Budget/Invoice namun `403` di `/admin/users` & `/executive`; `presiden_direktur` diizinkan di `/executive` namun `403` di `/admin/templates`. | `0.38s` | `LULUS` |
| `RBAC-04` | Otorisasi *Step-by-Step Approver* & pemblokiran *Bulk Approval* bagi Eksekutif / pengguna 2FA | `GET/POST /approvals/{doc}`, `POST /approvals/bulk` | `manager` (Step 2) mendapat `403` ketika mencoba mengakses atau menyetujui dokumen yang masih berada pada Step 1 (`supervisor_review`); `direktur_it` dengan TOTP 2FA ditolak melakukan *bulk approve* dengan pesan error sesi dan status dokumen tetap terkunci pada `director_review`. | `0.16s` | `LULUS` |
| `RBAC-05` | Pembatasan tipe pengajuan per departemen (`type_access`) & `FeatureToggleMiddleware` | `POST /documents`, `/attendance`, `/leave-requests`, `/my-loans` (HTML & JSON) | Pengajuan `po` oleh Staff IT ditolak `403` saat `type_access` membatasi PO hanya untuk departemen Finance; saat toggle `module_hris` dan `module_loan` disetel nonaktif, akses HTML maupun permintaan JSON ke ketiga modul langsung mengembalikan `HTTP 403`. | `0.25s` | `LULUS` |
| `RBAC-06` | Perubahan izin dinamis melalui Admin Role Management langsung memengaruhi akses rute | `PUT /admin/roles/{role}` -> akses `GET /reports` | Pemberian izin `view-reports` ke role `staff` oleh Admin seketika mengubah respons `/reports` dari `403` menjadi `200 OK`, dan pencabutan izin langsung mengembalikan penolakan `403` tanpa mengubah satu baris kode program pun. | `0.22s` | `LULUS` |

Penegakan langsung pada peramban saat akun berperan `staff` (`staff.it@confirmme.test`) mencoba mengakses rute terlarang Modul Keuangan (`/finance`) menampilkan halaman penolakan `HTTP 403 Forbidden` seperti pada Gambar 7.1.

![Gambar 7.1 Bukti Penolakan Akses Silang Peran (HTTP 403 Forbidden) Saat Role Staff Mengakses Rute Finance](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_04_rbac_403_denied.png)

---

## 8. Pengujian Keamanan Dokumen & Hardening OWASP Top 10:2025

Pengujian keamanan mengevaluasi ketahanan sistem terhadap ancaman akses ilegal, IDOR lintas departemen, manipulasi dokumen atau tagihan yang telah final, unggahan berkas berbahaya, pemalsuan QR Code, XSS, penyalahgunaan OTP 2FA, upaya penghapusan riwayat audit pengguna, serta kepatuhan kontrol pertahanan **OWASP Top 10:2025**.

### 8.1 Kontrol Lapis Keamanan Dokumen & Infrastruktur ConfirmMe

1. **Perlindungan Akses, Sesi & Kredensial:** Middleware `auth` pada seluruh rute privat, Bcrypt password hashing, prefix cookie sesi `__Host-` dengan flag `Secure`, `HttpOnly`, `SameSite=Lax`, masa berlaku token reset sandi `10 menit`, *rate limiting* 5 kali gagal login (`LoginRequest`), serta verifikasi 2FA TOTP/OTP (dengan *rate limit* 5 kali gagal + cooldown pengiriman ulang 60 detik pada `TwoFactorController`).
2. **Isolasi Dokumen & Lampiran (`DocumentPolicy` Fail-Closed):** Dokumen dan berkas lampirannya dilayani controller `downloadAttachment` melalui `Storage::disk('public')` setelah lolos evaluasi `DocumentPolicy::view`; seluruh metode `create`, `update`, dan `delete` dirancang **fail-closed** (menolak akses dan mencatat `Log::warning` bila subsistem izin melempar exception).
3. **Immutabilitas Dokumen Final & Keuangan:** Dokumen yang telah selesai/berjalan (`supervisor_review`, `approved`, `completed`, `paid`, `waiting_disbursement`, `disbursed`) terkunci dari modifikasi (`update`) dan penghapusan (`delete`/`forceDelete`); PO berstatus `issued` dan Invoice berstatus `paid` dikunci dari penyuntingan maupun pembatalan.
4. **Kriptografi Hash Verifikasi QR & Header HTTP:** Tanda tangan digital divalidasi dengan `approval_hash` **SHA-256** (`hash('sha256', json_encode($data) . config('app.key'))`). `SecurityHeadersMiddleware` melindungi setiap respons dengan `Content-Security-Policy`, `Strict-Transport-Security`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, dan `Permissions-Policy`.
5. **Integritas Rantai Pasok CDN, Anti-XSS & Jejak Audit (`OWASP A03` & `A09`):** Skrip eksternal CDN (`Chart.js@4.4.7`, `Compressor.js@1.2.1`) dipinned versinya dengan atribut **SRI `integrity="sha384-..."`** dan `crossorigin="anonymous"`, runtime CDN Tailwind pada `/verify` dihapus dan diganti bundling lokal Vite, skrip sensitif `public/symlink.php` dihapus, Blade auto-escaping + CSRF aktif, serta event `Lockout` dan perubahan data dicatat ke `AuditLog`.

### 8.2 Hasil Pengujian Keamanan Dokumen (`tests/Feature/DocumentSecurityTest.php`)

Pengujian keamanan dokumen dijalankan nyata pada **6 Desember 2026** melalui PHPUnit terhadap suite `DocumentSecurityTest.php`:

| Kode Uji | Vektor Ancaman / Aspek Keamanan yang Diuji | Skenario Serangan & Mekanisme Pertahanan | Hasil Aktual & Bukti Eksekusi | Durasi | Status |
| :---: |---|---|---|:---:|:---:|
| `SEC-01` | Akses Anonim (*Broken Authentication*) & *Brute-Force* Login | Akses guest ke `/documents`, `/approvals`, `/admin/audit-logs`, `/attachments/1/download`; diikuti 5 percobaan login salah berturut-turut lalu percobaan ke-6 memakai password benar. | Seluruh rute privat langsung dialihkan ke `/login`; pada percobaan ke-6, sistem menolak otentikasi dengan `Lockout` error sesi dan status tetap `assertGuest()`. | `1.14s` | `LULUS` |
| `SEC-02` | *Insecure Direct Object Reference* (IDOR) Lintas Departemen pada Dokumen, PDF, Komentar & Lampiran | Pengguna departemen `Sales` mencoba mengakses `GET /documents/{id}`, `GET /documents/{id}/print`, `POST /documents/{id}/comment`, dan `GET /attachments/{att}/download` milik departemen `IT`. | Keempat endpoint menolak pelaku luar departemen dengan `HTTP 403 Forbidden`, sementara pemilik sah dari departemen IT menerima `200 OK`. | `0.19s` | `LULUS` |
| `SEC-03` | Manipulasi (*Tampering*) & Penghapusan Dokumen Final, PO `issued`, Invoice `paid` serta Bypass Anggaran | Upaya edit, update `PUT`, delete `DELETE`, dan `forceDelete` atas dokumen `approved`; pembuatan PO melebihi `approved_budget`; pengubahan/penghapusan PO `issued`; serta pembatalan Invoice `paid`. | Seluruh aksi tampering atas dokumen final diblokir `403`; `forceDelete` mengembalikan `false`; PO melebihi pagu ditolak validasi (`errors.total`); PO `issued` dan Invoice `paid` menolak pengubahan/penghapusan dengan pesan error transaksi. | `0.10s` | `LULUS` |
| `SEC-04` | Unggahan Berkas Berbahaya (*Malicious File Upload*) | Upload file palsu `webshell.php` (`application/x-php`) pada endpoint `POST /documents`, dibandingkan dengan upload file sah `lampiran_sah.pdf` maks 10 MB. | File `.php` ditolak oleh aturan validasi (`mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png`); hanya berkas valid yang tersimpan dengan penamaan unik terisolasi pada direktori dokumen ID terkait. | `0.09s` | `LULUS` |
| `SEC-05` | Pemalsuan & Modifikasi Hash Verifikasi QR Code (`/verify/{hash}`) | Pembangkitan hash SHA-256 (`64` karakter hex), uji verifikasi valid, serta simulasi pemalsuan dengan mengubah 1 karakter pertama pada string hash. | Hash asli menampilkan nomor & detail dokumen sah; hash termodifikasi 1 karakter langsung ditolak dengan pesan `"Dokumen tidak ditemukan atau hash tidak valid."` tanpa membocorkan informasi dokumen. | `0.08s` | `LULUS` |
| `SEC-06` | *Cross-Site Scripting* (XSS), Proteksi CSRF & Ketahanan Jejak Audit Pengguna | Injeksi `<script>alert("XSS")</script>` pada judul dokumen; uji ketersediaan middleware `ValidateCsrfToken`; dan upaya penghapusan akun user yang memiliki riwayat dokumen. | Tag `<script>` otomatis ter-escape menjadi `&lt;script&gt;...` saat dirender Blade; middleware CSRF aktif pada grup `web`; penghapusan user bersejarah ditolak oleh proteksi audit trail sehingga record tetap utuh. | `0.12s` | `LULUS` |

Bukti tampilan halaman verifikasi keaslian dokumen publik `/verify/{hash}` berbasis SHA-256 yang memvalidasi status final dan jejak tanda tangan digital ditunjukkan pada Gambar 8.1.

![Gambar 8.1 Bukti Halaman Verifikasi Publik Keaslian Dokumen Berbasis Hash SHA-256 (/verify/{hash})](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_05_verify_qr_sha256.png)

### 8.3 Pemetaan & Verifikasi Pengujian Keamanan OWASP Top 10:2025

Untuk memverifikasi ketahanan aplikasi terhadap standar ancaman aplikasi web terkini (**OWASP Top 10:2025**), dilakukan *hardening* menyeluruh dan verifikasi otomatis pada **6 Desember 2026** melalui `SecurityHardeningTest.php` (`10 passed`), `PasswordResetEmailTest.php` (`2 passed`), `RbacAccessControlTest.php` (`6 passed`), `AuditLogTest.php` (`7 passed`), dan `TwoFactorOtpTest.php` (`6 passed`):

| Kode OWASP | Kategori Ancaman OWASP Top 10:2025 | Kontrol Pertahanan yang Diterapkan di ConfirmMe | Bukti Implementasi & Suite Uji Terverifikasi | Status |
| :---: |---|---|---|:---:|
| `A01:2025` | *Broken Access Control* | Enforced RBAC Spatie, isolasi departemen/dokumen lewat `DocumentPolicy` + `LeaveApprovalController`, pemblokiran *bulk approve* bagi Eksekutif, serta proteksi CSRF (`419`) pada form POST. | `DocumentPolicy.php`, `RbacAccessControlTest` (`6 passed`), `DocumentSecurityTest` (`SEC-02`), `SecurityHardeningTest` | `LULUS` |
| `A02:2025` | *Security Misconfiguration* | `SecurityHeadersMiddleware` (`HSTS`, `XFO: SAMEORIGIN`, `nosniff`, `COOP`, `CORP`, `Permissions-Policy`, `X-XSS-Protection: 0`), penghapusan `X-Powered-By`, penghapusan `public/symlink.php`, penambahan `.well-known/security.txt`, penonaktifan tampilan debug OTP (`app.debug`). | `SecurityHeadersMiddleware.php`, `SecurityHardeningTest` (`LULUS`), `TwoFactorOtpTest` (`debug_mode_is_never_shown`) | `LULUS` |
| `A03:2025` | *Software Supply Chain Failures* | Penghapusan script runtime `cdn.tailwindcss.com` dan migrasi CSS lokal via Vite, penguncian versi CDN (`chart.js@4.4.7`, `compressorjs@1.2.1`) dengan hash **SRI `sha384-...`** dan `crossorigin="anonymous"`, serta pembaruan dependensi lewat `composer`/`dependabot`. | `SecurityHardeningTest::test_external_cdn_scripts_use_sri_and_pinned_versions` | `LULUS` |
| `A04:2025` | *Cryptographic Failures* | Bcrypt password hashing, `approval_hash` SHA-256 (`app.key`), TOTP RFC 6238 HMAC-SHA1, pengiriman `Strict-Transport-Security` pada HTTPS, serta cookie sesi berawalan `__Host-` dengan flag `Secure`/`HttpOnly`/`SameSite=Lax`. | `config/session.php`, `TotpService.php`, `Document::generateApprovalHash()`, `SecurityHardeningTest` | `LULUS` |
| `A05:2025` | *Injection* | Query terparameter Eloquent ORM (menghindari concatenasi SQL mentah), auto-escaping XSS pada Blade (`{{ }}`), Strict CSP halaman login (`default-src 'self'; object-src 'none'`), serta pemisahan JS/CSS login eksternal tanpa `innerHTML`/`onclick=`. | `SecurityHeadersMiddleware.php`, `public/js/auth-login.js`, `DocumentSecurityTest` (`SEC-06`), `SecurityHardeningTest` | `LULUS` |
| `A06:2025` | *Insecure Design* | Immutabilitas dokumen final, PO `issued`, dan Invoice `paid`; validasi batas pagu `total_amount <= approved_budget`; idempoten komitmen budget anti double-commit (`Budget::syncCommitmentForDocument`); serta masa berlaku token reset sandi diperketat menjadi `10 menit`. | `Budget.php`, `config/auth.php`, `DocumentSecurityTest` (`SEC-03`), `PasswordResetEmailTest` (`2 passed`), `FinancialConsistencyTest` (`2 passed`) | `LULUS` |
| `A07:2025` | *Authentication Failures* | Validasi `is_active` saat login, *force logout* akun nonaktif (`EnsureUserIsActive`), rate limit 5x login & 5x OTP gagal, isolasi OTP multi-dokumen, cooldown kirim ulang OTP 60 detik, dan 2FA wajib bagi eksekutif. | `LoginRequest.php`, `EnsureUserIsActive.php`, `TwoFactorOtpTest` (`6 passed`), `DocumentSecurityTest` (`SEC-01`) | `LULUS` |
| `A08:2025` | *Software or Data Integrity Failures* | Penguncian aset CDN dengan hash SRI SHA-384, validasi MIME unggahan berkas (menolak `.php`), verifikasi keaslian QR SHA-256 `/verify/{hash}`, *auto-reject* dokumen pending saat workflow diubah, dan proteksi hapus user bersejarah. | `SecurityHardeningTest`, `DocumentSecurityTest` (`SEC-04`, `SEC-05`, `SEC-06`), `IntegrationWorkflowTest` (`IT-05`) | `LULUS` |
| `A09:2025` | *Security Logging and Alerting Failures* | Listener event `Lockout` mencatat `login_failed` ke `AuditLog` dan `Log::warning`; penolakan `DocumentPolicy` dan kegagalan pengiriman email/OTP tercatat pada log aplikasi; serta audit trail CRUD & ekspor PDF teruji. | `AppServiceProvider.php`, `SecurityHardeningTest::test_lockout_event_is_recorded_to_audit_logs_and_security_log`, `AuditLogTest` (`7 passed`) | `LULUS` |
| `A10:2025` | *Mishandling of Exceptional Conditions* | Pola otorisasi **fail-closed** (`try-catch` dengan pengembalian `false` + `Log::warning`) pada `DocumentPolicy`, penanganan kegagalan SMTP tanpa mengunci OTP tak terkirim, serta respons halaman error (`404`/`419`) tetap aman membawa header & CSP valid. | `DocumentPolicy.php`, `SecurityHardeningTest` (`test_document_policy_fails_closed...`, `test_error_responses_on_login...`), `TwoFactorOtpTest` | `LULUS` |

Bukti pengukuran langsung HTTP Response Headers dari `SecurityHeadersMiddleware` serta tag SRI `sha384-...` pada server aplikasi ditunjukkan pada Gambar 8.2, sedangkan hasil eksekusi penuh PHPUnit untuk seluruh suite keamanan dan ketahanan sistem ditunjukkan pada Gambar 8.3.

![Gambar 8.2 Bukti Pengukuran Langsung HTTP Security Response Headers, CSP dan Atribut SRI SHA-384](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_06_owasp_security_headers.png)

![Gambar 8.3 Bukti Eksekusi Otomatis PHPUnit Pengujian Keamanan, RBAC dan OWASP Top 10:2025 (54 Passed, 671 Assertions)](C:/Users/sahru/.gemini/antigravity/brain/6975c2c3-0ac5-475b-a88c-336015ecf8ef/scratch/evidence/img_07_security_phpunit_all.png)

> **Ringkasan Eksekusi Seluruh Suite Terisolasi (6 Desember 2026):** Total **11 file pengujian (`54` test cases, `671` assertions)**—meliputi `FinancialConsistencyTest` (`2`), `ExecutiveDashboardTest` (`4`), `InvoiceAndPoConsistencyTest` (`2`), `IntegrationWorkflowTest` (`6`), `SecurityHardeningTest` (`10`), `PasswordResetEmailTest` (`2`), `EmailNotificationTemplateTest` (`3`), `RbacAccessControlTest` (`6`), `DocumentSecurityTest` (`6`), `AuditLogTest` (`7`), dan `TwoFactorOtpTest` (`6`)—seluruhnya **LULUS (`54/54 passed`, `0 failed`, `0 skipped`, total durasi `14.14s`)**. *(Catatan: 2 file uji berbasis `RefreshDatabase` MySQL yakni `ApprovalWorkflowTest` dan `LoanTest` belum dapat berjalan pada skema kosong `confirmme_test` karena isu pra-eksisting foreign key migrasi `document_templates_created_by_foreign` dengan `created_by = 1` sebelum tabel `users` terisi.)*

---

## 9. Pengujian User Acceptance Testing (UAT)

Bagian ini disusun sebagai **paket instrumen resmi pelaksanaan User Acceptance Testing (UAT)** untuk mengukur tingkat penerimaan aplikasi oleh calon pengguna operasional pada mitra studi kasus **PT. Info Solusindo Data Utama**.

### 9.1 Rancangan Responden & Skenario Uji Pengguna (`UAT-01` s.d. `UAT-10`)

UAT dirancang untuk melibatkan minimal **5 kelompok peran aktor nyata** sesuai struktur pengguna di PT. Info Solusindo Data Utama (`Staff / Pemohon`, `Supervisor / Manager`, `Purchasing / Finance`, `HRD / Administrator`, dan `Direktur / Presiden Direktur`).

| ID | Peran Penguji | Skenario Tugas yang Diujicobakan Penguji | Kriteria Penerimaan Pengguna | Status Uji `[Lulus / Perlu Revisi]` | Catatan Penguji Lapangan |
| :---: |---|---|---| :---: |---|
| `UAT-01` | Staff / Pemohon | Login ke sistem, memilih template pengajuan (`STPD` / `Permintaan Pembelian Barang`), mengisi field & tabel item, serta melampirkan dokumen pendukung. | Formulir mudah dipahami, total estimasi terhitung otomatis, dan nomor dokumen `DOC-` muncul. | `[   ]` | |
| `UAT-02` | Staff / Pemohon | Melakukan perbaikan dan pengiriman ulang (*resubmit*) pada dokumen berstatus `Perlu Revisi`, serta memantau status terkini pengajuan. | Catatan revisi dari atasan terbaca jelas dan status kembali masuk ke antrean approver dengan lancar. | `[   ]` | |
| `UAT-03` | Supervisor / Manager | Membuka Antrean Approval, meninjau lampiran & komentar dokumen tim departemen, lalu melakukan tindakan `Setujui`, `Revisi`, atau `Tolak`. | Daftar antrean memprioritaskan dokumen mendesak (`Urgent`) dan keputusan langsung tercatat di riwayat. | `[   ]` | |
| `UAT-04` | Supervisor / Manager | Mengakses halaman `Dokumen Tim` dan `Laporan` untuk memantau progres pengajuan staf dalam departemennya. | Hanya dokumen tim/departemen terkait yang tampil dengan filter status yang akurat. | `[   ]` | |
| `UAT-05` | Purchasing / Finance | Membuat Purchase Order dari dokumen pengadaan disetujui, menghitung PPN `11%`, menerbitkan PO (`issue`), dan memantau sisa budget departemen. | PPN terhitung tepat, batas anggaran tervalidasi otomatis, dan saldo *committed budget* berubah sekali tanpa menggandakan nominal PO. | `[   ]` | |
| `UAT-06` | Finance | Mengonversi PO terbit menjadi Invoice, mencatat pembayaran lunas (`Tandai Lunas`), serta mencetak dokumen PDF PO dan Invoice. | Status Invoice berubah menjadi `Lunas`, saldo berpindah dari *Komitmen (PO)* ke *Terpakai (Aktual)* dengan label & grafik akurat, dan hasil cetak PDF siap diteruskan ke vendor. | `[   ]` | |
| `UAT-07` | Direktur / Presiden Direktur | Membuka `Executive Dashboard`, memantau total pengeluaran/PO/invoice historis serta dokumen overdue, lalu menyetujui dokumen dengan verifikasi 2FA (TOTP / OTP Email). | Ringkasan KPI konsisten menjaga histori dokumen yang telah lunas, mudah dibaca, dan verifikasi 2FA berjalan cepat tanpa hambatan. | `[   ]` | |
| `UAT-08` | Admin Sistem | Menambah/menonaktifkan user, mengatur hak akses pada `Role & Permissions`, dan memantau `Audit Logs`. | Pengaturan peran pengguna dapat diubah tanpa bantuan programmer dan semua aktivitas terekam di log audit. | `[   ]` | |
| `UAT-09` | Admin Sistem | Membuat atau menyunting template pengajuan baru menggunakan *Dynamic Form Builder* serta mengatur penandatangan PDF (`show_in_pdf`, `pdf_label`). | Template baru langsung muncul pada menu pengajuan karyawan tanpa perlu deploy ulang kode. | `[   ]` | |
| `UAT-10` | Seluruh Pengguna / Pihak Eksternal | Mencetak PDF dokumen akhir lalu memindai QR Code pada blok `sig-card` menggunakan kamera ponsel untuk membuka halaman `/verify/{hash}`. | QR Code langsung terbaca cepat oleh kamera ponsel dan menampilkan keaslian penandatangan secara akurat. | `[   ]` | |

### 9.2 Kuesioner Penilaian Kepuasan & Kemudahan Pengguna (Skala Likert 1–5)

**Identitas Responden UAT:**
- Nama Responden: `[........................................]`
- Jabatan / Divisi: `[........................................]`
- Tanggal Pengujian: `[........................................]`

**Skala Penilaian:** `1 = Sangat Tidak Setuju (STS)` | `2 = Tidak Setuju (TS)` | `3 = Netral (N)` | `4 = Setuju (S)` | `5 = Sangat Setuju (SS)`

| No | Aspek & Pernyataan Kuesioner UAT | STS (1) | TS (2) | N (3) | S (4) | SS (5) |
| :---: |---| :---: | :---: | :---: | :---: | :---: |
| 1 | Tampilan antarmuka ConfirmMe bersih, profesional, dan menu navigasinya mudah ditemukan. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 2 | Proses login, pengelolaan profil, dan keamanan akun mudah dijalankan oleh pengguna baru. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 3 | Pengisian formulir pengajuan dinamis dan tabel item sangat membantu pekerjaan sehari-hari. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 4 | Alur persetujuan berjenjang pada sistem sesuai dengan struktur hirarki dan SOP perusahaan. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 5 | Fitur revisi, penolakan beserta alasannya, dan kolom komentar memperjelas komunikasi antar-bagian. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 6 | Pelacakan posisi dokumen (*real-time tracking*) mempercepat monitoring dibanding proses manual kertas. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 7 | Verifikasi 2FA (Authenticator / OTP Email) bagi Direktur memberikan rasa aman tanpa menyulitkan proses approval. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 8 | Cetakan PDF resmi (STPD, Pengadaan, PO, Invoice) rapi, akurat, dan sesuai format dokumen kantor. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 9 | Verifikasi QR Code melalui pemindaian kamera ponsel berjalan cepat dan meyakinkan keaslian dokumen. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 10 | Integrasi modul keuangan (Budget, PO, Invoice) membantu mengendalikan pengeluaran agar tidak melebihi anggaran. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 11 | Notifikasi lonceng aplikasi dan email membantu mempercepat respons terhadap dokumen yang menunggu persetujuan. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |
| 12 | Secara keseluruhan, aplikasi ConfirmMe layak diterapkan untuk menggantikan proses approval konvensional di perusahaan. | `[ ]` | `[ ]` | `[ ]` | `[ ]` | `[ ]` |

### 9.3 Template Rekapitulasi Hasil UAT, Rumus & Lembar Pengesahan

Setelah kuesioner dikumpulkan dari `N` responden nyata, perhitungan indeks penerimaan dihitung secara objektif menggunakan rumus skala Likert berikut:
- **Skor Maksimum Ideal:** `S_max = N x 12 x 5`
- **Persentase Penerimaan Pengguna:** `Indeks UAT (%) = (Total Skor Aktual / S_max) x 100%`
- **Kriteria Kelayakan UAT:** `>= 81%` *(Sangat Baik / Sangat Diterima)* | `61% – 80%` *(Baik / Diterima)* | `41% – 60%` *(Cukup / Perlu Perbaikan)* | `<= 40%` *(Kurang Diterima)*

| No | Kelompok Peran Responden | Jumlah Responden (`N`) | Total Skor Aktual | Skor Maksimal (`N x 60`) | Persentase Penerimaan (`%`) | Keterangan |
| :---: |---|:---:|:---:|:---:|:---:|---|
| 1 | Staff / Pemohon | `[ ... ]` | `[ ... ]` | `[ ... ]` | `[ ... % ]` | |
| 2 | Supervisor / Manager | `[ ... ]` | `[ ... ]` | `[ ... ]` | `[ ... % ]` | |
| 3 | Purchasing / Finance | `[ ... ]` | `[ ... ]` | `[ ... ]` | `[ ... % ]` | |
| 4 | Admin Sistem / HRD | `[ ... ]` | `[ ... ]` | `[ ... ]` | `[ ... % ]` | |
| 5 | Direktur / Presiden Direktur | `[ ... ]` | `[ ... ]` | `[ ... ]` | `[ ... % ]` | |
| | **Total Keseluruhan UAT (Per Peran)** | **`[ N ]`** | **`[ ... ]`** | **`[ N x 60 ]`** | **`[ ... % ]`** | **`[ Diisi Kesimpulan UAT ]`** |

**Rekapitulasi Persentase Penerimaan UAT Per Aspek Fitur (Dari `N` Responden):**

| Aspek Penilaian Fitur UAT | Butir Kuesioner | Skor Aktual | Skor Maksimal | Persentase Penerimaan (`%`) | Kategori |
|---|---|:---:|:---:|:---:|---|
| UI/UX & Navigasi Antarmuka | Butir 1 | `[ ... ]` | `[ N x 5 ]` | `[ ... % ]` | `[ ... ]` |
| Keamanan Login, Profil & 2FA | Butir 2, 7 | `[ ... ]` | `[ N x 10 ]` | `[ ... % ]` | `[ ... ]` |
| Formulir Dinamis, Approval & Tracking | Butir 3, 4, 5, 6 | `[ ... ]` | `[ N x 20 ]` | `[ ... % ]` | `[ ... ]` |
| Luaran PDF Resmi & Verifikasi QR | Butir 8, 9 | `[ ... ]` | `[ N x 10 ]` | `[ ... % ]` | `[ ... ]` |
| Modul Keuangan, Notifikasi & Kelayakan Umum | Butir 10, 11, 12 | `[ ... ]` | `[ N x 15 ]` | `[ ... % ]` | `[ ... ]` |
| **Total Skor Keseluruhan Aspek Fitur** | **Butir 1 – 12** | **`[ ... ]`** | **`[ N x 60 ]`** | **`[ ... % ]`** | **`[ Sangat Baik / Baik / ... ]`** |

**Berita Acara & Pengesahan UAT Mitra:**

Jakarta / Tangerang Selatan, `[Tanggal Pelaksanaan UAT]`

| Pihak Mitra / Pembimbing Lapangan | Ketua Tim Pengembang (Project Work) |
|---|---|
| PT. Info Solusindo Data Utama | Universitas Pamulang |
| *(Tanda Tangan & Stempel Perusahaan)* | *(Tanda Tangan)* |
| **`[Eko Prasetio / Perwakilan Berwenang]`** | **Sahrul Ramadhani** |
