# STANDAR OPERASIONAL PROSEDUR (SOP)
## Sistem Enterprise Document Approval & HRIS — ConfirmMe-Approval

Dokumen ini disusun dengan format **Swimlane Matriks Operasional** yang merujuk pada arsitektur aktual **ConfirmMe-Approval** (Laravel 12, Dynamic Workflow Engine, Hybrid Approver Algorithm, Universal PDF & QR Verification Engine, Modul Keuangan, dan Modul HRIS).

**Keterangan Penanda Swimlane pada Tabel Prosedur:**
- `●` : Aktor yang mengeksekusi aktivitas atau menerima output/notifikasi langsung pada langkah terkait.
- `—` : Tidak ada aktivitas langsung / tidak berlaku.

---

## SOP-01: Pembuatan Akun oleh Admin, Autentikasi Login & Kontrol Sesi

**Tujuan:** Mengatur alur pembuatan dan aktivasi akun karyawan secara terpusat oleh Administrator, proses masuk resmi melalui halaman `/login` (tanpa fitur registrasi mandiri), hingga pengendalian status aktif, role, dan keamanan sesi pengguna.

| No | Aktivitas | Admin | Sistem | Pengguna | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | Buka menu Manajemen User (`/admin/users`) dan klik tombol **Tambah User** | ● | — | — | 1 menit | Form pembuatan user tampil |
| 2 | Isi data akun karyawan: Nama, Email, Password (min. 8 karakter), NIP (`employee_id`), Departemen, Jabatan, No. HP, dan Role, lalu simpan (`POST /admin/users`) | ● | — | — | 2 menit | Data akun diajukan ke sistem |
| 3 | Sistem validasi email unik (`unique:users`), hash password, simpan user langsung aktif (`is_active = true`), pasang role (`assignRole`), dan catat ke `AuditLog` | — | ● | — | < 1 detik | Akun aktif tersimpan dengan role |
| 4 | Admin menyerahkan kredensial akses awal (email dan password) kepada pengguna terkait | ● | — | — | 1 menit | Pengguna memiliki kredensial login |
| 5 | Pengguna membuka halaman Login resmi `/login` (hanya tersedia form masuk tanpa fitur registrasi mandiri) | — | — | ● | < 1 detik | Halaman form login tampil |
| 6 | Pengguna mengisi Email dan Password, mencentang *Ingat saya* (opsional), lalu klik **Masuk** (`POST /login`) | — | — | ● | 1 menit | Permintaan autentikasi dikirim |
| 7 | Sistem verifikasi kredensial, *rate limit* (maks. 5 percobaan gagal), status aktif (`is_active = true`), dan kepemilikan role (`EnsureUserHasRole`) | — | ● | — | < 1 detik | Validasi login & hak akses selesai |
| 8 | Sistem mengarahkan Pengguna ke dashboard sesuai role (`/dashboard`, `/finance`, atau `/executive`) dan memulai sesi aktif | — | — | ● | < 1 detik | Sesi kerja aktif sesuai izin |

### Ketentuan Pembuatan Akun, Autentikasi Login & Kontrol Sesi

| No | Kondisi | Perilaku Sistem |
| :--- | :--- | :--- |
| 1 | Email sudah terdaftar di tabel `users` saat Admin menambah user di `/admin/users` | `[DITOLAK]` — Validasi email unik gagal |
| 2 | Pengguna mencoba login saat `is_active = false` | `[DITOLAK]` — `LoginRequest` memblokir login ("Akun Anda telah dinonaktifkan. Silakan hubungi administrator.") |
| 3 | Akun aktif namun belum memiliki Role (`roles->isEmpty()`) | `[REDIRECT]` — Middleware `EnsureUserHasRole` mengarahkan ke `/account/pending` (hanya akses `/profile` & `logout`) |
| 4 | Akun dinonaktifkan Admin saat pengguna masih memiliki sesi login | `[FORCE LOGOUT]` — Middleware `EnsureUserIsActive` otomatis memutus sesi pada request berikutnya |
| 5 | Terjadi 5 kali percobaan login gagal berturut-turut | `[RATE LIMIT]` — `LoginRequest` mengunci sementara percobaan login (`Lockout`) |
| 6 | Pengguna mencari fitur daftar mandiri di halaman `/login` | `[TIDAK TERSEDIA DI UI]` — Halaman Login tidak menyediakan formulir registrasi; seluruh akun resmi dibuat & dikelola Admin di `/admin/users` |

---

## SOP-02: Pengelolaan Pengguna, Departemen & Hak Akses (RBAC)

**Tujuan:** Memastikan struktur departemen, pemetaan Direktur divisi, penugasan role berbasis Spatie Permission, dan siklus hidup akun karyawan dikelola tanpa kebocoran data maupun kerusakan audit trail.

| No | Aktivitas | Admin | Sistem | Pengguna | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | Admin buka menu Departemen (`/admin/departments`) dan kelola Nama, Kode, serta `director_role` | ● | — | — | 2 menit | Daftar & struktur departemen terbarui |
| 2 | Jika nama departemen diubah, sistem otomatis menyinkronkan kolom `department` pada seluruh user terkait | — | ● | — | < 1 detik | Data departemen user sinkron |
| 3 | Admin buka menu Role & Permission (`/admin/roles`) untuk mengatur permission per grup (Dokumen, Keuangan, HR, Laporan, Eksekutif, Admin) | ● | — | — | 3–5 menit | Konfigurasi hak akses tersimpan |
| 4 | Admin buka menu Users (`/admin/users`), klik Tambah User atau Edit User | ● | — | — | 1 menit | Form manajemen user tampil |
| 5 | Isi/ubah data: Nama, Email, Password (min. 8 karakter saat buat baru), Employee ID, Departemen, Jabatan, No. HP, dan Role | ● | — | — | 3 menit | Data user tervalidasi |
| 6 | Sistem simpan perubahan, sinkronkan role (`syncRoles`), dan catat ke `AuditLog` | — | ● | — | < 1 detik | User aktif dengan role baru |
| 7 | Jika user keluar/resign: Admin klik Nonaktifkan (`toggleStatus`) atau Hapus (`DELETE /admin/users/{user}`) | ● | ● | — | < 1 menit | Status user nonaktif / terhapus |
| 8 | Pengguna menerima akses sesuai permission atau akses dicabut saat login berikutnya | — | ● | ● | < 1 detik | Akses menu & rute menyesuaikan RBAC |

### Ketentuan Perlindungan Integritas Audit Trail User & Departemen

| No | Kondisi | Perilaku Sistem |
| :--- | :--- | :--- |
| 1 | Admin mencoba menonaktifkan atau menghapus akunnya sendiri | `[DITOLAK]` — Sistem memblokir aksi pada akun yang sedang aktif digunakan |
| 2 | Admin menghapus user yang memiliki riwayat dokumen/approval (`getHistoricalRecordsCount() > 0`) | `[DITOLAK]` — Wajib menggunakan fitur Nonaktifkan agar riwayat persetujuan dan QR tetap utuh |
| 3 | Admin menghapus departemen yang masih dipakai oleh user aktif | `[DITOLAK]` — Sistem menampilkan jumlah user yang masih terikat pada departemen tersebut |

### Matriks Role & Hak Akses Utama (RBAC Default)

*Catatan: Hak akses di ConfirmMe bersifat dinamis dan dapat diubah Admin melalui `/admin/roles` menggunakan cek permission (`$user->can(...)`) tanpa hardcode di kode rute.*

| Role | Pengajuan Dokumen | Approval Dokumen | Bulk Approval | Executive Dashboard | Modul Keuangan (Budget / PO / Invoice) | Laporan & Export | HRIS (Cuti / Absensi / Pengumuman) | Admin Panel (Users / Templates / Audit) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `admin` | Lihat Semua | Lihat Saja | Tidak | Tidak | Tidak | Penuh (Lihat & Export) | Lokasi Kantor & Audit | Penuh |
| `presiden_direktur` | Ya | Penuh (Wajib 2FA) | Tidak (Wajib 1-per-1) | Ya | Cetak PO & Invoice | Penuh (Lihat & Export) | Final Approval Cuti Eksekutif | Audit Log (Lihat) |
| `direktur_finance` | Ya | Penuh (Wajib 2FA) | Tidak (Wajib 1-per-1) | Tidak | Cetak PO & Invoice | Penuh (Lihat & Export) | Cuti Pribadi & Tim | Tidak |
| `direktur_hr` | Ya | Penuh (Wajib 2FA) | Tidak (Wajib 1-per-1) | Tidak | Tidak | Penuh (Lihat & Export) | Penuh (Kelola Absensi & Lokasi) | Tidak |
| `direktur_it` / `direktur_sales` / `direktur_operasional` | Ya | Penuh (Wajib 2FA) | Tidak (Wajib 1-per-1) | Tidak | Tidak | Penuh (Lihat & Export) | Cuti Pribadi & Tim | Tidak |
| `manager` | Ya | Penuh | Ya | Tidak | Tidak | Lihat Laporan | Approval Cuti Dept | Tidak |
| `supervisor` | Ya | Penuh | Ya | Tidak | Tidak | Lihat Laporan | Approval Cuti Tim | Tidak |
| `hrd` | Ya | Penuh | Ya | Tidak | Tidak | Penuh (Lihat & Export) | Penuh (Absensi, Lokasi, Pengumuman) | Tidak |
| `hrd_coordinator` | Ya | Penuh | Ya | Tidak | Tidak | Lihat Laporan | Kelola & Lihat Absensi | Tidak |
| `finance` | Ya | Penuh | Ya | Tidak | Penuh (Budget, PO, Invoice, Loan) | Penuh (Lihat & Export) | Cuti Pribadi | Tidak |
| `purchasing` | Ya | Penuh | Ya | Tidak | Buat & Cetak PO | Lihat Laporan | Cuti Pribadi | Tidak |
| `ga` / `manager_hrga` / `admin_operasional` | Ya | Penuh | Ya | Tidak | Tidak | Lihat Laporan | Cuti Pribadi | Tidak |
| `staff` / `it_internal` | Ya | Tidak | Tidak | Tidak | Tidak | Tidak | Cuti & Absensi Pribadi | Tidak |

---

## SOP-03: Konfigurasi Fitur Sistem, Hierarki Workflow & Template Dokumen

**Tujuan:** Memungkinkan Admin mengatur modul aktif, level hierarki persetujuan, dan membuat formulir pengajuan dinamis beserta rute approval-nya tanpa mengubah kode program (*Zero Hardcoding*).

| No | Aktivitas | Admin | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :--- |
| 1 | Admin buka `/admin/features` untuk mengaktifkan/menonaktifkan modul (`feature_2fa_otp`, `module_finance`, `module_hris`, `module_loan`, `feature_language_switch`) | ● | ● | 1 menit | Status modul tersimpan & cache di-refresh |
| 2 | Admin buka `/admin/workflow` untuk mengatur level `role_hierarchy` (1–10) dan daftar `functional_roles` (role yang tidak di-auto-skip) | ● | ● | 2 menit | Aturan hierarki workflow tersimpan |
| 3 | Admin buka `/admin/templates` lalu klik Buat Template Baru (atau Edit / Duplikat template yang ada) | ● | — | < 1 detik | Form Template Builder tampil |
| 4 | Isi identitas template: Nama, Kode unik (`code`), Deskripsi, Tipe Approval (`only`, `po`, `invoice`, `loan`), Status Aktif | ● | — | 2 menit | Metadata dasar template terisi |
| 5 | Susun Dynamic Fields (`text`, `textarea`, `number`, `date`, `time`, `select`, `file`, `table`, `section`), flag `required` & `auto_sum`, serta opsi `pdf_layout` (`auto`, `formulir_kerja`, `tabel_pengadaan`) | ● | — | 5–10 menit | Skema form JSON tersusun |
| 6 | Susun urutan approver pada `workflow[]` (`user:{id}`, `hierarchy:atasan_langsung`, `hierarchy:direktur`, atau `role:{nama_role}`) serta `notify_roles` (Tembusan) | ● | — | 3 menit | Rantai persetujuan dinamis tersusun |
| 7 | Atur kontrol penandatangan PDF per langkah pada `workflow_signers`: centang `show_in_pdf`, isi `pdf_label` kustom, dan centang `can_edit` bila approver boleh menyesuaikan rincian | ● | — | 2 menit | Konfigurasi tanda tangan PDF terpasang |
| 8 | Klik Simpan Template → sistem validasi dan simpan ke `document_templates` | ● | ● | < 1 detik | Template aktif siap dipakai pemohon |
| 9 | [Khusus Edit] Jika susunan `workflow` berubah atau template dinonaktifkan, sistem otomatis menolak dokumen pending yang masih memakai template tersebut | — | ● | < 1 detik | Konsistensi dokumen pending terjaga |

### Checklist Sebelum Simpan Template

- Kode template (`code`) unik dan belum digunakan template lain.
- Minimal terdapat 1 (satu) approver pada susunan `workflow`.
- Field bertipe `number` atau `table` yang menjadi penjumlahan total telah ditandai `auto_sum` agar terdeteksi sebagai `estimated_budget`.
- Pengaturan `show_in_pdf` dan `pdf_label` per signer sudah sesuai format cetakan resmi PDF.

---

## SOP-04: Pembuatan & Pengajuan Dokumen Dinamis (Hybrid Approver Routing)

**Tujuan:** Mengatur proses pengisian formulir pengajuan dokumen oleh pemohon hingga sistem membentuk antrean persetujuan secara otomatis menggunakan Algoritma Hybrid Approver.

| No | Aktivitas | Pemohon (Requester) | Sistem | Approver Pertama | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | Buka menu Buat Pengajuan (`/documents/create`) | ● | — | — | < 1 detik | Daftar tipe & template yang diizinkan tampil |
| 2 | Sistem filter tipe pengajuan berdasarkan `type_access` departemen user dan status aktif `module_finance` / `module_loan` | — | ● | — | < 1 detik | Hanya template berizin yang muncul |
| 3 | Pilih Template → sistem muat skema field dinamis via `GET /documents/template-data/{code}` | ● | ● | — | < 1 detik | Field dinamis & tabel ter-render otomatis |
| 4 | Isi data dokumen (mendukung 1–10 dokumen per batch), tabel dinamis, dan unggah file lampiran (maks. 10MB/file) | ● | — | — | 3–10 menit | Data form & lampiran siap disimpan |
| 5 | Klik Simpan → sistem hitung `auto_sum` & `estimated_budget`, generate nomor `DOC-YYYYMM-XXXX`, simpan sebagai `draft` | ● | ● | — | < 1 detik | Dokumen tersimpan berstatus `draft` |
| 6 | Pemohon review draft lalu klik Submit (`POST /documents/{document}/submit`) | ● | — | — | < 1 detik | Proses inisialisasi workflow dimulai |
| 7 | Sistem jalankan `ApprovalWorkflowService::initializeWorkflow()` untuk menentukan seluruh rantai approver (`document_approvals`) | — | ● | — | < 1 detik | Antrean approver terbentuk |
| 8 | Sistem ubah status ke tahap review pertama (misal `supervisor_review` / `manager_review`), set `current_approver_id`, dan kirim email + notifikasi in-app | — | ● | ● | < 5 detik | Dokumen masuk antrean Approver Pertama |

### Aturan Algoritma Hybrid Approver & Ketentuan Pengajuan

1. **Prioritas Pencarian Approver per Langkah:**
   - **Langkah 1 — User Spesifik (`user:{id}`):** Menunjuk langsung user tertentu (tidak pernah di-auto-skip).
   - **Langkah 2 — Dynamic Hierarchy / Meta-Role (`hierarchy:atasan_langsung`, `hierarchy:direktur`, atau `direktur`):** Menelusuri atasan langsung berjenjang di departemen yang sama (Staff → Supervisor → Manager → Direktur Divisi → Presiden Direktur) atau memetakan Direktur divisi berdasarkan tabel `departments`.
   - **Langkah 3 — Role dalam Departemen yang Sama:** Mencari user aktif ber-role target di departemen yang sama dengan pemohon (mencegah tabrakan antar-divisi).
   - **Langkah 4 — Fallback Global:** Jika tidak tersedia di departemen pemohon, sistem mencari user aktif dengan role tersebut lintas departemen (misal `hrd`, `purchasing`, `ga`, `finance`).
2. **Aturan Auto-Skip & Anti-Duplikasi:**
   - Pemohon dengan level `<= 1` (Staff) tidak pernah melewati langkah apa pun.
   - Pemohon di atas level Staff melewati langkah generik yang levelnya `<=` level pemohon, **kecuali** langkah `user:*`, `hierarchy:*`, `functional_roles` (`finance`, `hrd`, `purchasing`), serta level `direktur*` dan `presiden*`.
   - Pemohon dilarang menyetujui dokumennya sendiri, dan satu user tidak dapat ditugaskan dua kali pada dokumen yang sama.
   - Jika tidak ada langkah approval tersisa, sistem langsung menuntaskan persetujuan (`completeDocument()`).
3. **Batas Input & Format File:**
   - Pengajuan massal (batch): `1` sampai `10` dokumen per submit.
   - Lampiran dokumen: format `pdf, doc, docx, xls, xlsx, jpg, jpeg, png`, ukuran maksimal `10 MB` per file.

---

## SOP-05: Proses Persetujuan Berjenjang, Penyesuaian Nominal, Revisi & Bulk Approval

**Tujuan:** Mengatur tata cara review, persetujuan, penyesuaian nilai anggaran, permintaan revisi, penolakan, dan bulk approval oleh Approver hingga dokumen berstatus final.

| No | Aktivitas | Approver | Sistem | Pemohon (Requester) | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | Approver buka menu Antrian Approval (`/approvals`, atau `/executive/approvals` untuk Presiden Direktur) | ● | — | — | < 1 menit | Daftar dokumen diurutkan prioritas (`urgent` → `low`) |
| 2 | Klik detail dokumen (`/approvals/{document}`) untuk memeriksa isi form, tabel, lampiran, komentar, dan log | ● | — | — | 2–5 menit | Dokumen selesai direview |
| 3 | [Opsional jika `can_edit = true`] Approver edit rincian dokumen (`/documents/{document}/edit`) dan sistem catat komentar audit internal | ● | ● | — | 1–3 menit | Rincian dokumen disesuaikan |
| 4 | Approver pilih tindakan: **Setujui**, **Minta Revisi**, atau **Tolak** | ● | — | — | < 1 menit | Aksi diproses oleh sistem |
| 5a | **[Setujui tanpa ubah nominal]** Sistem catat approval, kirim email (TO: approver berikutnya, CC: pemohon + approver sebelumnya), atau selesaikan jika langkah terakhir | — | ● | ● | < 5 detik | Lanjut ke approver berikutnya / `approved` |
| 5b | **[Setujui dengan perubahan `approved_amount`]** Sistem ubah status menjadi `pending_requester_confirmation` dan kirim notifikasi ke pemohon | — | ● | ● | < 5 detik | Menunggu konfirmasi nominal pemohon |
| 6b | Pemohon buka detail dokumen lalu pilih Terima (`confirm-amount`) → lanjut ke langkah berikutnya, atau Tolak (`reject-amount`) → dokumen berstatus `rejected` | — | ● | ● | 1–5 menit | Alur lanjut dengan nominal baru atau batal |
| 5c | **[Minta Revisi]** Approver wajib isi catatan revisi → status menjadi `revision`, `revision_count` bertambah, kembali ke pemohon | ● | ● | ● | < 5 detik | Dokumen dikembalikan untuk perbaikan |
| 6c | Pemohon perbaiki dokumen dan submit ulang (`resubmitAfterRevision`) → sistem reset semua step ke `pending` dan kembalikan ke **Approver Pertama** (komentar revisi tetap tersimpan) | — | ● | ● | 2–5 menit | Antrean approval diulang dari awal |
| 5d | **[Tolak]** Approver wajib isi alasan penolakan → sisa step `pending` diubah ke `skipped`, status dokumen `rejected`, notifikasi dikirim ke pemohon | ● | ● | ● | < 5 detik | Dokumen berstatus `rejected` |
| 7 | **[Saat Semua Langkah Selesai]** Sistem generate `approval_hash` SHA-256, update status (`approved` atau `waiting_disbursement` untuk `loan`), commit budget (jika `po`/`po_internal`), dan beri notifikasi ke pemohon + `notify_roles` | — | ● | ● | < 1 detik | Dokumen final & siap cetak QR |

### Ketentuan Khusus Tahap Persetujuan & Bulk Approval

| No | Kondisi / Fitur | Aturan Sistem |
| :--- | :--- | :--- |
| 1 | Persetujuan Massal (`/approvals/bulk`) | Hanya tersedia bagi pemilik permission `menu-bulk-approval` |
| 2 | Bulk Approval oleh Direktur / Eksekutif / Akun dengan TOTP 2FA aktif | `[DITOLAK]` — Wajib menyetujui dokumen satu per satu dengan verifikasi 2FA |
| 3 | Pengiriman Email Tahap `presiden_direktur` | Sistem otomatis menambahkan `direktur_finance` dan Direktur Divisi terkait sebagai CC khusus |
| 4 | Dokumen sudah berstatus final (`approved`, `completed`, `paid`) | `[TERKUNCI]` — Tidak dapat diedit atau dihapus untuk menjaga keutuhan dokumen dan QR hash |

---

## SOP-06: Verifikasi Keamanan 2FA Eksekutif (TOTP Authenticator & OTP Email)

**Tujuan:** Memberikan lapisan autentikasi dua faktor wajib bagi pejabat eksekutif (`Direktur` dan `Presiden Direktur`) serta akun yang mengaktifkan TOTP sebelum keputusan persetujuan/penolakan dieksekusi.

| No | Aktivitas | Direktur / Eksekutif | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :--- |
| 1 | **[Setup Awal di Profil]** Buka `/profile#two-factor-auth`, klik Aktifkan 2FA (`POST /profile/2fa/enable`) | ● | ● | < 1 menit | Secret Base32 16-karakter & QR URI `otpauth://` tampil |
| 2 | Scan QR via Google/Microsoft Authenticator, masukkan kode 6 digit untuk konfirmasi (`POST /profile/2fa/confirm`) | ● | ● | 1 menit | TOTP aktif & Recovery Codes diterbitkan |
| 3 | **[Saat Approval/Reject Dokumen]** Klik Setujui atau Tolak pada dokumen di antrean | ● | — | < 1 detik | Request verifikasi dipicu |
| 4 | Sistem cek `TwoFactorController::isRequired()` (`feature_2fa_otp` aktif dan user memiliki 2FA aktif atau role/jabatan Direktur/Presiden) | — | ● | < 1 detik | Data approval disimpan sementara di session & redirect ke `/2fa/{document}` |
| 5 | Jika TOTP belum aktif, sistem otomatis generate OTP 6 digit (berlaku 10 menit) dan kirim via email (timeout SMTP 5 detik) | ● | ● | < 5 detik | Kode OTP Email terkirim |
| 6 | User input kode TOTP Authenticator, Recovery Code, atau OTP Email (dapat klik Kirim Ulang `/2fa/{document}/resend`) lalu klik Verifikasi | ● | — | < 1 menit | Kode dikirim ke `POST /2fa/{document}/verify` |
| 7 | Sistem validasi kode (RFC 6238 / Recovery Code / Email OTP), eksekusi `processApproval()`, catat `ApprovalLog`, dan hapus OTP | — | ● | < 1 detik | Dokumen berhasil diproses & sesi OTP dibersihkan |

---

## SOP-07: Pencetakan Dokumen PDF Universal & Verifikasi QR Code Publik

**Tujuan:** Menjamin seluruh dokumen dinamis tercetak rapi sesuai standar korporasi (`Universal Dynamic PDF Engine`) dan keasliannya dapat diverifikasi secara publik melalui pemindaian QR Code.

| No | Aktivitas | Pengguna / Verifikator Publik | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :--- |
| 1 | Buka dokumen lalu klik Cetak (`GET /documents/{document}/print`) atau Unduh (`GET /documents/{document}/download`) | ● | — | < 1 detik | Request render PDF dikirim |
| 2 | Sistem pastikan `approval_hash` tersedia dan buat QR Code SVG (`size(300)->margin(1)`) mengarah ke `/verify/{approval_hash}` | — | ● | < 1 detik | QR Code dengan quiet zone ISO/IEC 18004 siap |
| 3 | Sistem tentukan orientasi (`auto`, `formulir_kerja` Portrait, atau `tabel_pengadaan` Landscape) lalu render via `resources/views/pdf/document.blade.php` | — | ● | 1–3 detik | File PDF (`DOC-{nomor}.pdf`) dengan kop surat & kartu tanda tangan `sig-card` |
| 4 | Penandatangan ditampilkan sesuai kontrol `show_in_pdf` dan `pdf_label` (yang disembunyikan di PDF tetap tercatat di audit digital) | — | ● | Otomatis | Kotak tanda tangan & QR 70x70px tercetak presisi |
| 5 | Pihak internal/eksternal scan QR Code pada PDF atau akses langsung URL `/verify/{hash}` (tanpa login) | ● | ● | < 1 detik | Halaman verifikasi keabsahan dokumen tampil |
| 6 | Sistem tampilkan status final dokumen, seluruh riwayat langkah approval, timestamp, dan sorotan khusus jika ada parameter `?step=` atau `?signer=` | — | ● | < 1 detik | Audit trail digital terverifikasi |

### Standar Teknis Universal PDF Engine

| No | Komponen | Standar Baku |
| :--- | :--- | :--- |
| 1 | Margin Halaman Portrait (`@page`) | `140px 45px 35px 45px` dengan fixed Kop Surat `top: -115px; height: 105px` |
| 2 | Ukuran QR Code Tanda Tangan & Footer | Seragam tepat `70px x 70px` di seluruh dokumen (`document`, `purchase-order`, `invoice`) |
| 3 | Kartu Tanda Tangan (`sig-card`) | Bingkai `1px solid #000`, header jabatan (`pdf_label` / posisi), body QR 70x70px, footer nama & NIP (maks. 3–4 kartu/baris) |
| 4 | Penandatangan Pending | Menampilkan placeholder formal `...........................` atau status pending (dilarang hardcode nama fiktif) |

---

## SOP-08: Modul Keuangan — Manajemen Anggaran (Budget), Purchase Order (PO) & Invoice

**Tujuan:** Mengendalikan pemakaian anggaran departemen dari tahap perencanaan (`Budget`), komitmen pengadaan (`PO`), hingga realisasi pembayaran (`Invoice`) secara transaksional.

| No | Aktivitas | Purchasing / Finance | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :--- |
| 1 | **[Budget]** Finance buka `/finance/budgets` untuk membuat/mengelola pagu anggaran per departemen dan tahun fiskal (`total_amount`) | ● | ● | 2 menit | Anggaran departemen aktif |
| 2 | **[Buat PO]** Setelah dokumen pengajuan tipe `po` berstatus `approved`, buka `/finance/po/create?document_id=...` | ● | — | 1 menit | Form PO terisi data dokumen referensi |
| 3 | Isi detail vendor, tanggal pengiriman, pajak, dan rincian item → sistem validasi `total_amount <= document->approved_budget` | ● | ● | 3 menit | PO berstatus `draft` tersimpan |
| 4 | Terbitkan PO (`POST /finance/po/{po}/issue`) → sistem generate `approval_hash` SHA-256, ubah status ke `issued`, dan kunci anggaran (`committed_budget += total_amount`) | ● | ● | < 1 detik | PO diterbitkan & siap cetak PDF (`/finance/po/{po}/print`) |
| 5 | **[Buat Invoice]** Buat Invoice dari PO terbit (`POST /finance/po/{po}/create-invoice`, jatuh tempo otomatis +30 hari, status PO menjadi `completed`) atau dari dokumen `invoice` yang `approved` | ● | ● | 1 menit | Invoice berstatus `issued` tercipta |
| 6 | **[Catat Pembayaran]** Buka detail Invoice dan catat pelunasan penuh atau parsial (`POST /finance/invoices/{invoice}/payment`) | ● | ● | 1 menit | Pembayaran tercatat dalam transaksi DB |
| 7 | Sistem pindahkan nilai terbayar dari `committed_budget` ke `used_amount`; jika lunas, status Invoice & Dokumen berubah menjadi `paid` | — | ● | < 1 detik | Saldo anggaran & status pembayaran sinkron |
| 8 | **[Jika Dibatalkan]** Klik Batalkan Invoice (`POST /finance/invoices/{invoice}/cancel`) dengan alasan wajib → sistem revert `used_amount` & `committed_budget` dan kembalikan status dokumen ke `approved` | ● | ● | < 1 detik | Invoice dibatalkan & anggaran dipulihkan |

### Ketentuan Pengendalian Anggaran & Dokumen Keuangan

- Budget yang sudah memiliki `used_amount > 0` atau `committed_budget > 0` tidak dapat dihapus.
- PO yang sudah berstatus `issued` tidak dapat diubah atau dihapus.
- Invoice yang sudah berstatus `paid` tidak dapat diedit atau dibatalkan melalui fitur pembatalan.

---

## SOP-09: Modul Pinjaman Karyawan (Employee Loan: Pengajuan, Pencairan & Cicilan)

**Tujuan:** Mengatur pengajuan pinjaman karyawan dari tahap pengajuan berbasis workflow dinamis, pencairan dana oleh Finance, hingga pencatatan angsuran sampai lunas.

| No | Aktivitas | Karyawan | Approver Chain | Finance | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| 1 | Karyawan pastikan data rekening bank terisi di `/profile#bank-info` (atau isi pada form pinjaman) | ● | — | — | — | 1 menit | Data rekening tersedia |
| 2 | Buat & submit dokumen tipe `loan` di `/documents/create` (memerlukan fitur `module_loan` aktif) | ● | — | — | ● | 3 menit | Dokumen pinjaman masuk alur approval |
| 3 | Approver Chain menyetujui berjenjang (Finance/Approver dapat menyesuaikan nominal pinjaman yang disetujui) | — | ● | ● | ● | Sesuai SLA | Seluruh persetujuan selesai |
| 4 | Sistem ubah status dokumen ke `waiting_disbursement` dan buat record `EmployeeLoan` (`LOAN-YYYYMM-XXXX`, hitung `monthly_installment` dibulatkan ke ribuan & `last_installment`) | — | — | — | ● | < 1 detik | Record pinjaman berstatus `pending_disbursement` |
| 5 | Finance buka `/finance/loans`, verifikasi detail pinjaman & rekening, transfer dana, lalu klik Cairkan (`POST /finance/loans/{loan}/disburse`) + unggah bukti transfer (opsional, maks. 5MB) | — | — | ● | ● | 5–15 menit | Status menjadi `disbursed` & dokumen tersinkron |
| 6 | Sistem kirim notifikasi pencairan ke Karyawan (ikon lonceng mengarah ke `/my-loans/{loan}`) | ● | — | — | ● | < 5 detik | Karyawan menerima info pencairan |
| 7 | Finance catat pembayaran cicilan berkala (`POST /finance/loans/{loan}/repayment`, min. Rp 1.000, metode: potong gaji/transfer/tunai) | — | — | ● | ● | 1 menit | `outstanding_amount` berkurang; status `repaying` → `paid_off` saat lunas |
| 8 | Karyawan memantau sisa tagihan dan riwayat cicilan di `/my-loans` | ● | — | — | ● | — | Transparansi status pinjaman |

---

## SOP-10: Modul HRIS — Pengajuan & Persetujuan Cuti (4-Step Leave Workflow)

**Tujuan:** Mengelola pengajuan cuti karyawan (`annual`, `sick`, `unpaid`, `other`) dengan pemotongan kuota otomatis serta eskalasi persetujuan berjenjang sesuai posisi pemohon.

| No | Aktivitas | Karyawan | Atasan / Manager Dept | HRD / HR Manager | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :--- |
| 1 | Karyawan buka `/leave-requests/create` (syarat `module_hris` aktif & permission `menu-my-leaves`) | ● | — | — | — | < 1 menit | Form pengajuan cuti & sisa kuota tampil |
| 2 | Pilih jenis cuti (`annual`, `sick`, `unpaid`, `other`), tanggal mulai (`>= hari ini`), tanggal selesai, alasan, dan lampiran opsional (maks. 5MB) | ● | — | — | — | 2 menit | Data cuti terisi |
| 3 | Sistem validasi durasi cuti tahunan (`annual`) terhadap `effective_annual_leave_balance` (termasuk cuti yang masih pending) | — | — | — | ● | < 1 detik | Validasi kuota lulus / ditolak |
| 4 | Sistem jalankan `determineStartingStep()` berdasarkan jabatan pemohon dan kirim email ke approver pertama | — | ● | ● | ● | < 5 detik | Pengajuan masuk ke `/leave-approvals` |
| 5 | Approver review & klik Setujui (`approve`) atau Tolak (`reject` dengan alasan opsional) | — | ● | ● | ● | 1–5 menit | Status maju ke tahap HR berikutnya atau ditolak |
| 6 | **[Saat Final Approved]** Sistem ubah status menjadi `approved`, potong saldo cuti tahunan (`deductLeaveBalance`) atau tambah hari sakit (`incrementSickLeave`), dan kirim email ke karyawan | ● | — | — | ● | < 5 detik | Cuti disetujui & tercatat di dashboard ("Who's Off Today") |

### Aturan Penentuan Langkah Awal & Pemotongan Alur Cuti

| No | Jabatan / Role Pemohon | Langkah Awal (`current_step`) | Alur Lanjutan |
| :--- | :--- | :--- | :--- |
| 1 | `staff` / Umum | Step 1 (`pending_supervisor`) — Atasan langsung satu departemen | Setelah Step 1 approve → langsung lompat ke Step 3 (HRD) → Step 4 (HR Final) |
| 2 | `supervisor` | Step 2 (`pending_manager`) — Manager/Direktur satu departemen | Lanjut ke Step 3 (HRD) → Step 4 (HR Final) |
| 3 | `manager` | Step 3 (`pending_hr`) — HRD Coordinator | Lanjut ke Step 4 (HR Final) |
| 4 | `direktur` / Head / GM | Step 4 (`pending_hr_final`) — HR Manager / Presiden Direktur | Langsung finalisasi saat disetujui |
| 5 | Approval oleh `presiden_direktur` | Tahap mana pun | Langsung difinalisasi (`approved`) melewati sisa tahap HR |

---

## SOP-11: Modul HRIS — Absensi GPS/Selfie, Lokasi Kantor & Impor/Ekspor Tabular

**Tujuan:** Mencatat kehadiran harian karyawan secara akurat (kantor maupun WFH), mengelola batas geofence kantor, serta memproses laporan dan impor data absensi secara aman dan atomik.

| No | Aktivitas | Karyawan | HRD / Admin | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | **[Setup Lokasi Kantor]** HRD/Admin (`menu-office-locations`) buka `/attendance-admin/locations` dan tambahkan koordinat kantor + radius (50–5000m) | — | ● | ● | 2 menit | Titik lokasi kantor aktif tersimpan |
| 2 | **[Check-In]** Karyawan buka `/attendance`, ambil foto selfie wajib (maks. 2MB), pilih mode Kantor (GPS aktif) atau WFH (wajib isi catatan `notes`), lalu Check-In | ● | — | — | 1 menit | Request check-in dikirim |
| 3 | Sistem cegah check-in ganda, hitung jarak Haversine ke kantor terdekat (jika mode kantor & GPS tersedia), evaluasi jam masuk (`08:00` + toleransi `15 menit`), dan simpan log | — | — | ● | < 1 detik | Status `on_time`, `late`, `wfh`, atau `invalid_location` |
| 4 | **[Check-Out]** Di akhir jam kerja (`17:00`), karyawan unggah foto selfie dan klik Check-Out (`POST /attendance/check-out`) | ● | — | ● | 1 menit | Status `on_time`/`early_leave` (< 30 menit sebelum `17:00`) & durasi kerja terhitung |
| 5 | **[Laporan & Ekspor]** HRD/Admin/Manager buka `/attendance-admin/report`, filter bulan/tahun/departemen, lalu unduh laporan PDF, CSV, atau XLSX | — | ● | ● | < 5 detik | File laporan absensi terunduh |
| 6 | **[Impor Tabular]** HRD (`manage-attendance`) unduh template CSV (`/attendance-admin/report/import-template`), isi data, lalu unggah CSV/XLSX (maks. 10MB) | — | ● | — | 2–5 menit | File impor dikirim ke `POST /attendance-admin/report/import` |
| 7 | Sistem jalankan validasi 3-Fase: (1) Validasi semua baris & konversi aman objek `\DateTimeInterface` Excel, (2) Bulk `upsert` per 500 baris dalam transaksi DB, (3) Catat ringkasan ke `AuditLog` | — | — | ● | 1–5 detik | Data absensi tersinkron tanpa menimpa foto/GPS lama |

### Ketentuan Teknis Absensi & Keamanan Impor Excel/CSV

- **Jam Kerja Standar (`config/attendance.php`):** `08:00 – 17:00` (istirahat `12:00 – 13:00`), toleransi keterlambatan `15 menit` (`on_time` s.d. `08:15`), pulang awal (`early_leave`) jika check-out lebih awal `>= 30 menit` sebelum `17:00`.
- **Perlindungan Data Impor:** Kunci unik upsert adalah `user_id + date + type`; kolom `photo`, `latitude`, `longitude`, dan `device_info` milik absensi selfie asli tidak pernah tertimpa oleh proses impor. Seluruh tipe tanggal `.xlsx` dari FastExcel dikonversi aman melalui pengecekan `instanceof \DateTimeInterface` sebelum string trimming.

---

## SOP-12: Pengumuman Perusahaan, Arsip Dokumen, Pelaporan & Audit Trail

**Tujuan:** Memastikan distribusi informasi internal, penyimpanan arsip terisolasi hak akses, analitik eksekutif, dan jejak audit sistem berjalan transparan dan akuntabel.

| No | Aktivitas | HRD / Admin / Eksekutif | Karyawan / Tim | Sistem | Waktu | Output |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| 1 | **[Pengumuman]** Pengguna berizin `menu-announcements` buka `/announcements`, buat pengumuman (`info`, `warning`, `urgent`, `danger`) + lampiran (maks. 10MB) | ● | — | — | 3 menit | Pengumuman tersimpan & tampil di feed Dashboard |
| 2 | Sistem kirim notifikasi lonceng (`AnnouncementNotification`) ke seluruh pengguna aktif | — | ● | ● | < 5 detik | Seluruh karyawan menerima notifikasi pengumuman |
| 3 | **[Monitoring Tim & Arsip]** Supervisor/Manager pantau dokumen departemen di `/team/documents`, dan seluruh pengguna berizin `menu-archive` mengakses dokumen final di `/archive` | ● | ● | ● | < 1 menit | Dokumen tampil sesuai cakupan RBAC (pribadi / dept / finance / semua) |
| 4 | **[Laporan & Executive Dashboard]** Pemilik izin `view-reports` buka `/reports` (dokumen & keuangan); Presiden Direktur buka `/executive` untuk memantau KPI, tren pengeluaran 6 bulan, distribusi divisi, dan dokumen `overdue (>7 hari)` | ● | — | ● | 1–3 menit | Laporan analitik & ekspor PDF tersedia |
| 5 | **[Audit Log]** Admin buka `/admin/audit-logs`, filter berdasarkan event (`created`, `updated`, `activated`, `deactivated`, `attendance_imported`, dll.), user, dan rentang tanggal, lalu ekspor PDF jika diperlukan | ● | — | ● | 1–2 menit | Rekam jejak aktivitas sistem siap diaudit |

---

## Direktori Endpoint Penting Sistem ConfirmMe-Approval

| No | Fungsi / Modul | URL / Route | Akses Utama |
| :--- | :--- | :--- | :--- |
| 1 | Login Pengguna Resmi | `/login` | Publik (Guest — akun dibuat Admin) |
| 2 | Halaman Tunggu Penugasan Role | `/account/pending` | User login tanpa role |
| 3 | Verifikasi Keaslian Dokumen Publik (QR) | `/verify/{hash}` | Publik (Tanpa Login) |
| 4 | Dashboard Utama & Pencarian Global | `/dashboard`, `/search` | Seluruh User Aktif |
| 5 | Profil Pengguna, Data Bank & Setup 2FA TOTP | `/profile` | Seluruh User Aktif |
| 6 | Pengajuan Dokumen Dinamis & Template JSON | `/documents`, `/documents/create`, `/documents/template-data/{code}` | Pemohon (Sesuai `type_access`) |
| 7 | Cetak & Unduh PDF Universal | `/documents/{document}/print`, `/documents/{document}/download` | Pemohon / Approver / Viewer berizin |
| 8 | Antrian Approval, Riwayat & Bulk Approval | `/approvals`, `/approvals/history`, `/approvals/bulk` | Approver (`approve-document`, `menu-bulk-approval`) |
| 9 | Verifikasi 2FA Eksekutif (TOTP / OTP Email) | `/2fa/{document}` | Direktur, Presiden Direktur, User 2FA Aktif |
| 10 | Executive Dashboard, Approval & Audit Strategis | `/executive`, `/executive/approvals`, `/executive/audit` | Presiden Direktur (`menu-executive-dashboard`) |
| 11 | Modul Keuangan (Dashboard, Budget, PO, Invoice, Loans) | `/finance`, `/finance/budgets`, `/finance/po`, `/finance/invoices`, `/finance/loans` | Finance, Purchasing (Sesuai Permission & `module_finance`) |
| 12 | Pemantauan Pinjaman Karyawan Pribadi | `/my-loans` | Karyawan (`module_loan`, `menu-my-loans`) |
| 13 | HRIS: Pengajuan & Approval Cuti | `/leave-requests`, `/leave-approvals`, `/leave-reports` | Karyawan, Atasan, HRD (`module_hris`) |
| 14 | HRIS: Absensi Harian, Laporan & Lokasi Kantor | `/attendance`, `/attendance-admin/report`, `/attendance-admin/locations` | Karyawan, HRD, Admin (`module_hris`) |
| 15 | HRIS: Pengumuman Perusahaan | `/announcements` | HRD, Admin, Eksekutif (`menu-announcements`) |
| 16 | Arsip Dokumen & Dokumen Tim | `/archive`, `/team/documents` | User berizin (`menu-archive`, `menu-team-documents`) |
| 17 | Laporan Dokumen & Keuangan | `/reports`, `/reports/documents`, `/reports/finance` | User berizin (`view-reports`) |
| 18 | Panel Admin: Users, Roles, Departments, Features, Workflow | `/admin/users`, `/admin/roles`, `/admin/departments`, `/admin/features`, `/admin/workflow` | Admin (Sesuai Permission `manage-*`) |
| 19 | Panel Admin: Dynamic Template Builder & Audit Logs | `/admin/templates`, `/admin/audit-logs` | Admin (`manage-templates`, `view-audit-log`) |
