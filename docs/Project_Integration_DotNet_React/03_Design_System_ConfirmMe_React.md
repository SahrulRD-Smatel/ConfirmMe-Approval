# 03. Design System ConfirmMe — Spesifikasi Paritas UI (Laravel 12 <-> React 19)

Dokumen ini menjadi **satu-satunya rujukan visual (*single source of truth*)** bagi pengembangan frontend **React 19 + TypeScript + Vite 8 (Node 26 LTS)** agar tampilan modul **Finance Core** & **HR Core/HRIS** identik dengan aplikasi **ConfirmMe (Laravel 12)** tanpa improvisasi warna, radius, modal, maupun tombol.

Seluruh token di bawah diekstrak langsung dari kode sumber ConfirmMe:
- [tailwind.config.js](file:///f:/Dhani/JOB/ConfirmMe-Approval/tailwind.config.js)
- [resources/css/app.css](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/css/app.css)
- [resources/js/app.js](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/js/app.js)
- [resources/views/layouts/app.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/layouts/app.blade.php)
- [resources/views/layouts/sidebar.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/layouts/sidebar.blade.php)
- [resources/views/layouts/topbar.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/layouts/topbar.blade.php)
- [resources/views/components/sidebar-link.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/components/sidebar-link.blade.php)
- [resources/views/components/ui/button.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/components/ui/button.blade.php)
- [resources/views/components/ui/card.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/components/ui/card.blade.php)
- [resources/views/components/ui/badge.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/components/ui/badge.blade.php)
- [resources/views/components/modal.blade.php](file:///f:/Dhani/JOB/ConfirmMe-Approval/resources/views/components/modal.blade.php)

---

## 1. Prinsip Desain Wajib (Flat Default Material)

1. **Dilarang memakai emoji / emoticon Unicode** pada label, judul card, badge, modal, toast, maupun tombol. Gunakan icon SVG garis bersih (`lucide-react` / Heroicons outline `w-4 h-4` atau `w-5 h-5`).
2. **Dilarang memakai gradient generatif (`bg-gradient-...`) atau warna acak** (ungu/pink/cyan/lime di luar palet resmi status). Header banner dan sidebar wajib solid maroon `#82181a` (`bg-primary-800`).
3. **Mode gelap berbasis kelas** (`darkMode: 'class'`).
4. **Satu sumber tipografi:** `Inter` untuk teks UI/tabel/form dan `Plus Jakarta Sans` untuk brand/heading display.

---

## 2. Tipografi & Sumber Font

```html
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|plus-jakarta-sans:500,600,700,800&display=swap" rel="stylesheet" />
```

| Token | Font Family | Pemakaian |
|---|---|---|
| `font-sans` | `'Inter', system-ui, sans-serif` | Body, tabel, input, modal, badge, tombol |
| `font-display` | `'Plus Jakarta Sans', system-ui, sans-serif` | Logo `ConfirmMe` & judul besar |

---

## 3. Palet Warna Resmi (Verbatim dari `tailwind.config.js`)

### Primary (Maroon ConfirmMe)
| Step | Hex | Contoh Pemakaian |
|---|---|---|
| `primary-50` | `#fdf2f2` | Hover tombol `outline`, hover `quick-link-card` |
| `primary-100` | `#fce8e8` | Border lembut / tint aktif ringan |
| `primary-200` | `#fbd5d5` | Teks ikon header sidebar |
| `primary-300` | `#f8b4b4` | Dot timeline / border outline dark mode |
| `primary-400` | `#f17e7e` | Border outline dark mode |
| `primary-500` | `#e74c4c` | Ring fokus (`focus:ring-primary-500/20`) |
| `primary-600` | `#c93030` | Confirm SweetAlert non-danger, aksen kiri `feed-card` |
| `primary-700` | `#a52a2a` | Tombol `primary`, item sidebar aktif, border tombol `outline` |
| `primary-800` | `#82181a` | Sidebar background, hover tombol `primary`, banner solid |
| `primary-900` | `#6b1415` | Aksen maroon gelap |
| `primary-950` | `#450a0c` | Shadow item sidebar aktif (`shadow-primary-950/10`) |

### Semantik Status (`success`, `danger`, `warning`)
| Skala | `success` | `danger` | `warning` |
|---|---|---|---|
| `50` | `#ecfdf5` | `#fef2f2` | `#fffbeb` |
| `100` | `#d1fae5` | `#fee2e2` | `#fef3c7` |
| `200` | `#a7f3d0` | `#fecaca` | `#fde68a` |
| `300` | `#6ee7b7` | `#fca5a5` | `#fcd34d` |
| `400` | `#34d399` | `#f87171` | `#fbbf24` |
| `500` | `#10b981` | `#ef4444` | `#f59e0b` |
| `600` | `#059669` | `#dc2626` | `#d97706` |
| `700` | `#047857` | `#b91c1c` | `#b45309` |
| `800` | `#065f46` | `#991b1b` | `#92400e` |
| `900` | `#064e3b` | `#7f1d1d` | `#78350f` |

### Permukaan & Teks Netral
| Elemen | Light Mode | Dark Mode |
|---|---|---|
| Latar halaman (`body`) | `bg-gray-50` (`#f9fafb`) + `text-gray-800` | `dark:bg-gray-950` + `dark:text-gray-100` |
| Sidebar | `bg-primary-800` (`#82181a`) | `dark:bg-gray-800` |
| Topbar | `bg-white border-b border-gray-200` | `dark:bg-gray-800 dark:border-gray-700` |
| Header halaman | `bg-white border-b border-gray-200` | `dark:bg-gray-900 dark:border-gray-800` |
| Card / Modal | `bg-white border-gray-200/80 ring-black/5` | `dark:bg-gray-900 dark:border-gray-800/80 dark:ring-white/10` |
| Footer | `bg-white border-t border-gray-200 text-gray-500` | `dark:bg-gray-900 dark:border-gray-800 dark:text-gray-400` |
| Page Loader Bar | `#b91c1c` tinggi `3px` di paling atas (`z-[9999]`) | `#b91c1c` |

---

## 4. Elevasi (Box Shadow) & Radius

| Token / Kelas | Nilai | Pemakaian |
|---|---|---|
| `shadow-soft` | `0 2px 15px -3px rgba(0, 0, 0, 0.07), 0 10px 20px -2px rgba(0, 0, 0, 0.04)` | Card default |
| `shadow-soft-lg` | `0 10px 40px -10px rgba(0, 0, 0, 0.1)` | Modal panel & hover card |
| Sidebar shadow | `shadow-[4px_0_24px_-2px_rgba(0,0,0,0.2)]` | Edge kanan sidebar (`border-top/bottom-right-radius: 1rem`) |
| Card / Modal radius | `rounded-3xl` | `<Card>`, `<Modal>`, dialog konfirmasi |
| Tombol / Link sidebar / Flash | `rounded-xl` (tombol/sidebar), `rounded-2xl` (flash banner) | Aksi & notifikasi |
| Badge / Status pill | `rounded-full` | Status dokumen & anggaran |

> **Catatan Audit Laravel:** `resources/js/app.js` merujuk class `shadow-soft-xl` pada popup SweetAlert2 yang belum didefinisikan eksplisit di `tailwind.config.js`. Di React 19, gunakan `shadow-soft-lg` (atau definisikan alias `soft-xl` identik di CSS token) agar elevasi popup tetap bersih dan konsisten.

---

## 5. Layout Shell (Sidebar + Topbar + Container)

| Area | Spesifikasi Exact Tailwind |
|---|---|
| Wrapper | `min-h-screen flex relative bg-gray-50 dark:bg-gray-950` |
| Sidebar | `fixed inset-y-0 left-0 z-50 flex flex-col bg-primary-800 dark:bg-gray-800 shadow-[4px_0_24px_-2px_rgba(0,0,0,0.2)] rounded-r-2xl` — lebar `w-64` (expanded) / `w-20` (collapsed) dengan transisi `300ms ease-in-out` |
| Logo Box Sidebar | `h-16 shrink-0 flex items-center justify-between px-4 border-b border-primary-700/40`; avatar logo `w-10 h-10 bg-white rounded-lg overflow-hidden` + teks `ConfirmMe` (`text-white font-display font-bold text-xl`) |
| Sidebar Link (Aktif) | `group flex items-center gap-3 rounded-xl bg-primary-700 px-3 py-2.5 text-sm font-semibold text-white shadow-sm shadow-primary-950/10` |
| Sidebar Link (Inaktif) | `group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-primary-100 transition-all duration-200 hover:bg-primary-700 hover:text-white dark:text-gray-300 dark:hover:bg-gray-700` |
| Main Content Shift | `flex-1 flex min-w-0 flex-col bg-transparent transition-all duration-300` + `lg:pl-64` (atau `lg:pl-20` saat collapsed) |
| Topbar | `sticky top-0 z-30 flex h-16 shrink-0 items-center gap-x-4 border-b border-gray-200 bg-white px-4 shadow-sm sm:gap-x-6 sm:px-6 lg:px-8 dark:border-gray-700 dark:bg-gray-800` |
| Notification Counter | `absolute top-0 right-0 flex h-5 w-5 items-center justify-center rounded-full bg-danger-500 text-xs font-bold text-white` |
| Page Header | `border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900` dengan inner `mx-auto max-w-[1600px] px-4 py-4 sm:px-6 sm:py-5 xl:px-10` |
| Content Area | `py-6 sm:py-8 lg:py-10` -> `mx-auto w-full max-w-[1600px] px-4 sm:px-6 xl:px-10` |
| Flash Success | `mb-5 rounded-2xl border border-success-200/80 bg-success-50 p-4 shadow-sm dark:border-success-800/60 dark:bg-success-900/20` |
| Flash Error | `mb-5 rounded-2xl border border-danger-200/80 bg-danger-50 p-4 shadow-sm dark:border-danger-800/60 dark:bg-danger-900/20` |

---

## 6. Spesifikasi Komponen UI (Mirror Langsung Komponen Blade)

### 6.1 Button (`<Button />` <-> `<x-ui.button>`)
Base:
```text
inline-flex items-center justify-center rounded-xl font-semibold transition-all duration-200 focus:outline-none focus:ring-4 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50
```
Varian:
- `primary`: `bg-primary-700 text-white shadow-sm hover:bg-primary-800 hover:shadow-md focus:ring-primary-500/20`
- `secondary`: `border border-gray-200 bg-gray-100 text-gray-700 hover:bg-gray-200 focus:ring-gray-500/20 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700`
- `success`: `bg-success-600 text-white shadow-sm hover:bg-success-700 hover:shadow-md focus:ring-success-500/20`
- `danger`: `bg-danger-600 text-white shadow-sm hover:bg-danger-700 hover:shadow-md focus:ring-danger-500/20`
- `warning`: `bg-warning-500 text-white shadow-sm hover:bg-warning-600 hover:shadow-md focus:ring-warning-500/20`
- `ghost`: `bg-transparent text-gray-600 hover:bg-gray-100 focus:ring-gray-500/20 dark:text-gray-300 dark:hover:bg-gray-800`
- `outline`: `border border-primary-700 text-primary-700 hover:bg-primary-50 focus:ring-primary-500/20 dark:border-primary-400 dark:text-primary-300`

Ukuran:
- `xs`: `px-2.5 py-1.5 text-xs gap-1`
- `sm`: `px-3 py-2 text-sm gap-1.5`
- `md`: `px-4 py-2.5 text-sm gap-2` (default)
- `lg`: `px-5 py-3 text-base gap-2`
- `xl`: `px-6 py-3.5 text-base gap-2.5`

### 6.2 Card (`<Card />` <-> `<x-ui.card>`)
```text
relative overflow-hidden rounded-3xl border border-gray-200/80 bg-white shadow-soft ring-1 ring-black/5 dark:border-gray-800/80 dark:bg-gray-900 dark:shadow-none dark:ring-white/10 p-6
```
Opsional `hover`:
```text
transition-all duration-300 hover:-translate-y-0.5 hover:shadow-soft-lg cursor-pointer
```

### 6.3 Badge (`<Badge />` <-> `<x-ui.badge>`)
Base: `inline-flex items-center rounded-full font-semibold tracking-wide`
- Ukuran: `sm` (`px-2 py-0.5 text-xs`), `md` (`px-2.5 py-1 text-xs`), `lg` (`px-3 py-1.5 text-sm`)
- Status:
  - `default` / `draft`: `bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300`
  - `pending`: `bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400`
  - `in_review`: `bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400`
  - `approved`: `bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400`
  - `rejected`: `bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400`
  - `completed`: `bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400`
  - `paid`: `bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400`

### 6.4 Modal (`<Modal />` <-> `<x-modal>`)
- Overlay container: `fixed inset-0 z-[9998] overflow-y-auto bg-gray-950/75 px-4 py-6 backdrop-blur-sm sm:px-0`
- Backdrop scrim: `bg-gray-950/70 backdrop-blur-sm dark:bg-black/80`
- Panel: `mb-6 transform overflow-hidden rounded-3xl border border-gray-200/80 bg-white shadow-soft-lg transition-all dark:border-gray-800 dark:bg-gray-900 sm:mx-auto sm:w-full`
- Max width options: `sm` (`sm:max-w-sm`), `md` (`sm:max-w-md`), `lg` (`sm:max-w-lg`), `xl` (`sm:max-w-xl`), `2xl` (`sm:max-w-2xl`)
- Keyboard UX: wajib tutup saat `Escape`, fokus trap saat `Tab`/`Shift+Tab`, kunci scroll `body`.

### 6.5 Dialog Konfirmasi / Alert (`<ConfirmDialog />` <-> `window.confirmAction` SweetAlert2)
- `BRAND_COLOR`: `#82181a`
- `MUTED_COLOR`: `#6b7280`
- Backdrop: `rgba(3, 7, 18, 0.75)`
- Container `z-[9999]`
- Popup: `rounded-3xl border border-gray-200/80 bg-white p-6 shadow-soft-lg dark:border-gray-700 dark:bg-gray-900`
- Title: `text-lg font-bold text-gray-900 dark:text-white`
- Body: `text-sm text-gray-600 dark:text-gray-400`
- Confirm (normal): `inline-flex items-center justify-center rounded-xl px-5 py-2.5 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-4 focus:ring-primary-500/30`
- Confirm (danger: hapus/tolak/reset): `bg-danger-600 hover:bg-danger-700 focus:ring-danger-500/30`
- Cancel (fokus default `focusCancel: true`): `inline-flex items-center justify-center rounded-xl bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-300 transition-all hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-600 dark:hover:bg-gray-700`

---

## 7. Blok Token Siap Pakai untuk Step 2 (`apps/enterprise-web`)

Untuk Tailwind v4 (`@theme` di `src/index.css`) maupun `tailwind.config.ts` di **React 19 + Vite 8**, gunakan token exact berikut:

```css
@import "tailwindcss";

@theme {
  --font-sans: "Inter", ui-sans-serif, system-ui, sans-serif;
  --font-display: "Plus Jakarta Sans", ui-sans-serif, system-ui, sans-serif;

  --color-primary-50: #fdf2f2;
  --color-primary-100: #fce8e8;
  --color-primary-200: #fbd5d5;
  --color-primary-300: #f8b4b4;
  --color-primary-400: #f17e7e;
  --color-primary-500: #e74c4c;
  --color-primary-600: #c93030;
  --color-primary-700: #a52a2a;
  --color-primary-800: #82181a;
  --color-primary-900: #6b1415;
  --color-primary-950: #450a0c;

  --color-success-50: #ecfdf5;
  --color-success-100: #d1fae5;
  --color-success-200: #a7f3d0;
  --color-success-300: #6ee7b7;
  --color-success-400: #34d399;
  --color-success-500: #10b981;
  --color-success-600: #059669;
  --color-success-700: #047857;
  --color-success-800: #065f46;
  --color-success-900: #064e3b;

  --color-danger-50: #fef2f2;
  --color-danger-100: #fee2e2;
  --color-danger-200: #fecaca;
  --color-danger-300: #fca5a5;
  --color-danger-400: #f87171;
  --color-danger-500: #ef4444;
  --color-danger-600: #dc2626;
  --color-danger-700: #b91c1c;
  --color-danger-800: #991b1b;
  --color-danger-900: #7f1d1d;

  --color-warning-50: #fffbeb;
  --color-warning-100: #fef3c7;
  --color-warning-200: #fde68a;
  --color-warning-300: #fcd34d;
  --color-warning-400: #fbbf24;
  --color-warning-500: #f59e0b;
  --color-warning-600: #d97706;
  --color-warning-700: #b45309;
  --color-warning-800: #92400e;
  --color-warning-900: #78350f;

  --shadow-soft: 0 2px 15px -3px rgba(0, 0, 0, 0.07), 0 10px 20px -2px rgba(0, 0, 0, 0.04);
  --shadow-soft-lg: 0 10px 40px -10px rgba(0, 0, 0, 0.1);
}
```

---

## 8. Aturan UX Keuangan & Lokalisasi

- **Format Rupiah:** selalu gunakan `Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 })` di UI (atau desimal 2 digit untuk rincian pajak/rekonsiliasi), tanpa truncation `Rp 1.800.000.0...` pada kartu KPI.
- **Angka KPI besar:** gunakan `tabular-nums`, format ringkas (`Rp 1,8 M` / `Rp 29,7 Jt`) dengan sub-label nilai penuh di bawahnya (`Rp 1.800.000.000`).
- **Dual-language (`id` / `en`):** selaras dengan ConfirmMe Laravel, default Bahasa Indonesia (`id`).
