# PROJECT CHARTER, AGENDA MEETING & DECISION LOG
## Kickoff Proyek Integrasi Modular ConfirmMe (Laravel 12) + Finance & HR Core (.NET Docker) + Frontend React

| Atribut | Keterangan |
|---|---|
| **Nama Proyek** | Integrasi Ekosistem Enterprise ConfirmMe + Finance Core & HRIS (.NET / Docker / React) |
| **Organisasi** | PT Info Solusindo Data Utama |
| **Project Manager & BA** | Tim Manajemen Proyek & Pengembangan Aplikasi Internal |
| **Tanggal Dokumen** | 17 Desember 2026 |
| **Durasi Target** | 16 Minggu (Fase 0 s.d. Fase 4 — Rilis Bertahap) |

---

## 1. Project Charter Ringkas

### 1.1 Tujuan Proyek
Membangun arsitektur aplikasi internal perusahaan yang **stabil, modular, aman, dan menggunakan teknologi terbaru** dengan menghubungkan sistem approval **ConfirmMe (Laravel 12)** yang sudah berjalan di produksi dengan modul **Finance Core & HR Core/HRIS baru berbasis `.NET 11` Web API (`aspnet:11.0-noble-chiseled-extra`) dalam Docker** dan antarmuka modern **React 19 + TypeScript + Vite 8 (build Node 26 LTS)**.

### 1.2 Batasan Ruang Lingkup (*Scope*)
**Termasuk dalam Ruang Lingkup (*In-Scope*):**
1. Penyediaan layer API integrasi + Webhook terautentikasi pada ConfirmMe Laravel (`routes/api.php`, HMAC + `Idempotency-Key`, Outbox retry) serta pemanggilan API cek saldo real-time ke .NET 11.
2. Penyediaan layanan Identity Provider (**OIDC/SSO**) agar user login satu kali lintas ConfirmMe dan aplikasi baru.
3. Pembangunan backend **Finance Core** (schema `finance.*`: Anggaran/COA, PO, Invoice AP/AR, Pembayaran, Rekonsiliasi) dan **HR Core/HRIS** (schema `hr.*`: Master Karyawan, Absensi, Cuti, Pinjaman, Payroll) dalam **1 service `.NET 11` Modular Monolith + `PostgreSQL 19` di Docker** (pola *Strangler Fig*, bukan dipecah dini menjadi banyak container mikro, agar siap menampung migrasi modul Approval Laravel di masa depan).
4. Pembangunan Frontend SPA **React 19 + TypeScript + Vite 8 (Node 26 LTS container terisolasi dari Node 22/24 milik ConfirmMe)** dengan desain flat material (maroon/gray) seragam ConfirmMe.
5. Migrasi terukur saldo awal & penonaktifan aman toggle `module_finance` / `module_hris` pada ConfirmMe tanpa menghilangkan riwayat dokumen & QR verifikasi.
6. Penguncian batas pengajuan dokumen ke Finance (**Model A**: Pengajuan & Approval tetap di ConfirmMe, seluruh eksekusi Finance pindah ke .NET, atau **Model B**: seluruh pengajuan finansial ikut dipindah ke .NET).

**Di Luar Ruang Lingkup Tahap Ini (*Out-of-Scope*):**
- Penulisan langsung antar-database (*shared DB write*) tanpa API kontrak.
- Penggantian total Workflow Approval & Generator PDF ConfirmMe yang sudah stabil di Laravel.
- Aplikasi mobile native (iOS/Android) — tahap ini berfokus pada web responsif.

---

## 2. Matriks Peran & Tanggung Jawab (RACI)

*R = Responsible (Pelaksana), A = Accountable (Penanggung Jawab Keputusan), C = Consulted (Dimintai Masukan), I = Informed (Diberi Informasi).*

| Aktivitas Utama | PM / BA | Lead Laravel (ConfirmMe) | Lead .NET Backend | Frontend Lead (React TS) | DevOps / Infra | Finance & HRD Owner |
|---|---|---|---|---|---|---|
| Penetapan BRD, Kontrak API & Prioritas Sprint | **A / R** | C | C | C | I | **C / A** (Bisnis) |
| Desain Topologi Docker, Reverse Proxy & Backup DB | A | C | C | I | **R** | I |
| Setup SSO (OIDC) & Pemetaan RBAC Lintas Sistem | A | **R** | **R** | C | **R** | I |
| Pengembangan `routes/api.php`, Webhook & Idempotency Laravel | A | **R** | C | I | I | I |
| Pembangunan Modul Finance & HRIS di .NET API | A | C | **R** | C | I | **C** |
| Pembangunan UI Portal Finance & HRIS (React + TS) | A | I | C | **R** | I | **C** |
| Rekonsiliasi Pra-Migrasi & Verifikasi UAT Bisnis | A | **R** | **R** | C | I | **A / R** |

---

## 3. Rundown Agenda Kickoff Meeting (90 Menit)

| Waktu | Durasi | Topik Pembahasan | Output yang Diharapkan | Bahan Pendukung |
|---|---|---|---|---|
| **00 - 10** | 10 mnt | Pembukaan & Konteks Bisnis ConfirmMe (*As-Is*) | Pemahaman bersama kondisi sistem produksi & alasan pemisahan modul | Dokumen BA Bab 1–2 |
| **10 - 30** | 20 mnt | Paparan Arsitektur Target (*To-Be*) & Topologi Docker | Kesepakatan pemisahan ConfirmMe Laravel vs .NET API vs React FE & larangan *shared DB* | Gambar `01_arsitektur_sistem_integrasi.png` & `02_batas_domain_dan_migrasi_modul.png` |
| **30 - 50** | 20 mnt | Penelusuran Alur End-to-End (Approval $\rightarrow$ PO/Invoice $\rightarrow$ Status Paid & BPD) | Validasi alur bisnis oleh Finance & HRD serta kontrak API/Webhook | Gambar `03_alur_transaksi_end_to_end.png` & Dokumen BA Bab 4–5 |
| **50 - 70** | 20 mnt | Pembahasan 7 Keputusan Teknis & Penetapan Stack | **Semua 7 keputusan di Decision Log terkunci hari ini** | Tabel Decision Log (§4 dokumen ini) |
| **70 - 85** | 15 mnt | Roadmap 16 Minggu, Strategi Migrasi & Mitigasi Risiko | Persetujuan target timeline Fase 0–4 & jadwal *shadow run* | Gambar `04_roadmap_implementasi_dan_migrasi.png` & Dokumen BA Bab 7–8 |
| **85 - 90** | 5 mnt | Penetapan Action Items & PIC Tindak Lanjut 7 Hari ke Depan | Daftar tugas Fase 0 siap dieksekusi | Checklist Pra-Sprint (§5 dokumen ini) |

---

## 4. Decision Log — Daftar Keputusan Kunci untuk Rapat

Gunakan tabel ini langsung selama rapat untuk mencatat keputusan resmi manajemen dan tim teknis:

| No | Pertanyaan Keputusan Arsitektur & Bisnis | Rekomendasi PM / BA | Opsi Alternatif | Keputusan Final (Diisi Saat Rapat) | PIC | Target Tanggal |
|---|---|---|---|---|---|---|
| **D-01** | **Pilihan Stack Frontend Modul Finance & HRIS** | **React 19 + TypeScript + Vite 8 (`node:26-alpine`)** *(terisolasi dari Node 22/24 milik Laravel 12)* (`TanStack Query/Table`, `React Hook Form + Zod`, `Tailwind`) | Angular terbaru atau Vue 3 + Vite | **Disetujui (`Node 26` + `React 19` + `Vite 8`)** | | |
| **D-02** | **Identitas Tunggal / SSO Lintas Laravel & .NET** | **OIDC / OAuth2 (Keycloak atau Authentik di Docker)** | Microsoft Entra ID (jika pakai M365) / Token terfederasi terpisah | `[ ] Disetujui Rekomendasi` / `[ ] Lainnya: ...` | | |
| **D-03** | **Arsitektur Backend, Versi .NET & DB Service Baru** | **`.NET 11.0` Modular Monolith (`aspnet:11.0-noble-chiseled-extra`, `x86-64-v2`) + `PostgreSQL 19`** *(schema terpisah `finance.*`, `hr.*`, cadangan `approval.*` — tanpa pecah micro-container prematur)* | `.NET 10.0 LTS` / Multi-container Microservices / MySQL 8 | **Disetujui (`.NET 11` Modular Monolith + PG 19)** | | |
| **D-04** | **Pola Sinkronisasi Awal ConfirmMe $\leftrightarrow$ .NET** | **REST API + Webhook HMAC + `Idempotency-Key` + Outbox Table** *(sederhana, tangguh)* | Tambah RabbitMQ sejak hari pertama | `[ ] Disetujui Rekomendasi` / `[ ] Lainnya: ...` | | |
| **D-05** | **Urutan Prioritas Cutover Modul** | **Finance Core lebih dulu (Fase 2)** $\rightarrow$ lalu **HR Core Absensi/Cuti/Master (Fase 3A)** $\rightarrow$ **Payroll (Fase 3B)** | Rilis Finance & HR Core bersamaan | `[ ] Disetujui Rekomendasi` / `[ ] Lainnya: ...` | | |
| **D-06** | **Kepemilikan Modul BPD HRD** | **Input harian BPD tetap di ConfirmMe**, top-up tertaut otomatis ke COA/Budget Finance .NET via API | Pindah total modul BPD ke HRIS/Finance .NET | `[ ] Disetujui Rekomendasi` / `[ ] Lainnya: ...` | | |
| **D-07** | **Batas Pengajuan & Approval yang Meminta ke Finance** | **Model A:** Pengajuan & approval berjenjang (+ PDF/QR & 2FA) tetap di ConfirmMe; cek saldo & semua eksekusi Finance 100% di .NET + React (opsi inbox di React via API Laravel) | **Model B:** Seluruh form pengajuan finansial ikut dipindah & dibangun ulang di .NET + React | `[ ] Disetujui Rekomendasi` / `[ ] Lainnya: ...` | | |

---

## 5. Action Items Pasca-Meeting (7 Hari Pertama — Fase 0)

- [ ] **Finance & Tim Laravel:** Menjalankan `php artisan budgets:reconcile --apply` pada lingkungan target serta melengkapi anggaran 2026 departemen `Sales`, `Finance`, `BOD`, dan `Legal` bila diperlukan sebelum pembekuan angka saldo awal.
- [ ] **Tim DevOps:** Menyiapkan repositori `infrastructure/docker/` berisi `docker-compose.yml` template (Reverse Proxy Nginx/Traefik, jaringan internal terisolasi, container Keycloak/OIDC, PostgreSQL 19/MySQL, Redis, serta verifikasi CPU host `x86-64-v2` untuk `.NET 11` & policy backup otomatis).
- [ ] **Lead Laravel & Lead .NET:** Menyepakati skema JSON OpenAPI untuk 4 kontrak inti (`budgets/check`, `document-approved`, `payment-status`, `employee-sync`), struktur Modular Monolith (`Modules.Finance`, `Modules.HrCore`), serta menguji kompatibilitas paket NuGet pada `net11.0`.
- [ ] **Frontend Lead:** Membuat *starter repository* React + TypeScript + Vite dengan *design token* warna flat material ConfirmMe (maroon `#7f1d1d` / `#991b1b` dan netral abu-abu) serta mengonfigurasi code-generator OpenAPI.
- [ ] **PM & BA:** Mendistribusikan notulen rapat yang telah ditandatangani dan membuka board sprint untuk **Fase 1 (Fondasi SSO & ConfirmMe API Bridge)**.

---

### Lembar Persetujuan Notulen & Kickoff

| Peran | Nama | Tanda Tangan / Persetujuan | Tanggal |
|---|---|---|---|
| Project Manager & Business Analyst | | | |
| Technical Lead (.NET & Architecture) | | | |
| Technical Lead (ConfirmMe Laravel) | | | |
| Perwakilan Finance Owner | | | |
| Perwakilan HRD Owner | | | |
