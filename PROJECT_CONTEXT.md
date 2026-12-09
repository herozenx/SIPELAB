# SIPELAB / SILANTRO — Project Context & Onboarding Guide

Dokumen ini merangkum arsitektur, struktur file, sistem desain, dan konvensi kode agar developer atau AI Agent baru dapat langsung melanjutkan pengembangan tanpa kehilangan konteks.

---

## 1. Gambaran Umum & Tech Stack

- **Domain:** Sistem Informasi Pelayanan Pengujian Laboratorium (**SILANTRO** / repo **SIPELAB**), dari pengajuan permohonan uji, verifikasi, billing SIMPONI, pembayaran, registrasi sampel, surat tugas, pengujian per laboratorium, paraf penyelia, hingga penerbitan LHP PDF ber-QR Code.
- **Backend:** PHP `^8.4`, Laravel `^12.0` ([composer.json](composer.json))
- **PDF & QR:** `dompdf/dompdf` `^3.1`, `bacon/bacon-qr-code` `3.0`
- **Testing:** `phpunit/phpunit` `^11.0.1`, `mockery/mockery` `^1.6`
- **Frontend:** Blade Templates, Tailwind CSS `3.4.17`, `@tailwindcss/forms` (`strategy: 'class'`), DaisyUI `4.12.24` (prefix `d-`), `@fontsource/plus-jakarta-sans` `5.1.0`, Vanilla JS (tanpa bundler JS berat; CSS dibuild via Tailwind CLI).
- **Perintah Build Frontend:**
    ```bash
    npm run build   # Compile resources/css/app.css -> public/css/app.css + salin font
    npm run watch   # Mode watch saat development CSS
    ```

---

## 2. Arsitektur MVC OOP & Struktur Direktori

Project menerapkan pola **MVC + Service + Policy + Enum** standar Laravel:

### A. Models (`app/Models/`, 18 class)

Eloquent ORM dengan relasi dan enum casting:

- Inti permohonan: `Permohonan` (167 baris), `PermohonanProduk`, `PermohonanParameter`, `Persetujuan`, `Dokumen`, `StatusLog`.
- Lab & proses: `Lab`, `ParameterUji`, `SuratTugas`, `TahapLab`, `HasilUji`, `Pengembalian`, `Lhu`.
- Pengguna & sistem: `User` (161 baris), `Setting`, `AuditLog`.
- Chat: `ChatThread`, `ChatMessage`.

### B. Enums (`app/Enums/`)

- `Role`: `superadmin`, `administrasi`, `admin_lab`, `operator`, `bendahara`, `penyelia`, `preparasi`, `petugas_lab`, `penanggung_jawab`, `pengguna_jasa`.
- `Status`, `JenisBayar`, `StatusIzin`, `Tujuan`.

### C. Controllers (`app/Http/Controllers/`, 11 class)

Menerima HTTP request, validasi input, dan mendelegasikan logika ke Service/Model:

- `PublicController`: beranda publik (`/`), verifikasi QR LHP (`/verifikasi/{kode?}`), panduan (`/panduan`).
- `AuthController`: login, register, ganti password, manajemen sub-operator (`pengguna_jasa`).
- `DashboardController`: `/beranda` (bercabang sesuai role), `/laporan`, `/riwayat-uji`.
- `PermohonanController` (850 baris): CRUD permohonan, download dokumen/PDF (`lhp.pdf`, `bukti-terima.pdf`, `surat-tugas.pdf`, `disposisi.pdf`, `agenda-preparasi.pdf`, `agenda-mikro.pdf`), serta seluruh endpoint aksi alur uji.
- `ChatController`: inbox petugas (paginated 20/halaman + filter `semua`/`belum`), polling pesan (`/api/chat/{thread}`), kirim pesan, dan status online/unread (`/api/chat/status`).
- `Admin/*`: `UserController`, `TimController`, `LabController`, `ParameterController`, `SettingController`.

### D. Services, Policies & Support (`app/Services/`, `app/Policies/`, `app/Support/`)

- `app/Services/Workflow.php` (1069 baris): State machine seluruh alur pengujian (verifikasi, registrasi, billing, pembayaran, surat tugas, preparasi, hasil uji, paraf, pengesahan LHP, pengembalian) + `WorkflowException`.
- `app/Services/Chat.php`: Akses thread, hitung unread (`belum`, `belumPerThread`), daftar petugas `online()`, `kirim()`, dan `format()` (menyertakan `jam`, `tanggal_key`, `tanggal_label`).
- `app/Policies/PermohonanPolicy.php`: Otorisasi aksi per peran pada setiap tahap permohonan.
- `app/Support/`: `AgendaPreparasi`, `BillingSimponi`, `Jalur`, `Pdf`, dan `helpers.php` (autoloaded di `composer.json`).

### E. Routes (`routes/web.php`)

- **Publik & Guest:** `/`, `/verifikasi/{kode?}`, `/panduan`, `/masuk`, `/daftar`.
- **Auth (`middleware('auth')`):** `/beranda`, `/akun`, `/permohonan/*`, `/chat`, `/api/chat/*`, `/api/versi`.
- **Role-gated:** `/laporan`, `/tim/*`, `/riwayat-uji`, `/admin/*` (`role:superadmin`), serta aksi `/permohonan/{id}/*` yang dijaga `PermohonanPolicy` dan `throttle:aksi`.

### F. Views (`resources/views/`)

- `layouts/app.blade.php`: Shell aplikasi (sidebar navigasi, header, `@include('partials.flash')`, tombol floating chat untuk `pengguna_jasa` kecuali di route `chat`, dan `@stack('scripts')`).
- `dashboard/`: `pengguna.blade.php`, `staff.blade.php`, `lab.blade.php`, `laporan.blade.php`, `riwayat.blade.php`.
- `permohonan/`: `index.blade.php`, `create.blade.php`, `_produk.blade.php`, `show.blade.php` (912 baris), `lhu.blade.php`.
- `chat/`: `index.blade.php` (memilih `_pengguna.blade.php` untuk pengguna jasa atau `_petugas.blade.php` untuk admin/operator lab).
- `admin/`: `users.blade.php`, `tim.blade.php`, `parameter.blade.php`, `labs.blade.php`, `audit.blade.php`, `settings.blade.php`.
- `auth/`, `public/`, `pdf/`, `partials/`, `components/`.

### G. Frontend Assets (`public/js/`, `resources/css/`)

- `resources/css/app.css` -> dikompilasi ke `public/css/app.css`.
- `public/js/app.js`: Script global (nav drawer, dropdown, form guard, estimasi biaya, upload berkas `[data-file-upload]`, validasi client-side `validasiPermohonan`, dismissible alert, paraf canvas).
- `public/js/chat-widget.js`: Class OOP `ChatWidget` + `initChatSearch()` khusus halaman `/chat`.

---

## 3. Design System & UI Conventions

Konfigurasi ada di [tailwind.config.js](tailwind.config.js) dan [resources/css/app.css](resources/css/app.css):

- **Kanvas & Permukaan:** Latar belakang `#EDF2F5` (`html`) agar kartu putih `#FFFFFF` (`bg-base-100`) memiliki kontras permukaan yang jelas.
- **Palet Warna:**
    - `laut` (`#0E4D64` `laut-600`, `#0B3D50` `laut-700`): Primary dark teal, fokus ring, CTA utama.
    - `lamun` (`#2F7D5B` `lamun-600`): Status sukses/online/selesai.
    - `karang` (`#D92D20` `karang-500`, `#B42318` `karang-600`): Error, peringatan batas, badge unread, tombol hapus.
    - `surya` (`#D69E2E` `surya-500`): Pending / menunggu tindakan.
    - `kabut` (`#F7F9FA` - `#4D5E68`): Permukaan sekunder, border, teks muted.
    - `tinta` (`#13232B`): Teks utama.
- **DaisyUI Prefix `d-`:** Selalu gunakan `d-card`, `d-card-body`, `d-btn`, `d-badge` agar tidak bentrok dengan class legacy `.btn`, `.badge`, `.panel` di `resources/css/app.css`.
- **Pola Kartu Modern (Standar Baru):**
    - `d-card border border-kabut-300 bg-base-100 shadow-[0_6px_18px_rgba(19,35,43,0.10)]` (aksen garis atas `border-t-[3px] border-t-laut-600` untuk kartu utama/ringkasan).
    - Heading halaman: `text-2xl font-bold tracking-tight text-tinta` + 1 baris subjudul `text-sm text-kabut-600`.
    - Empty state: ikon dalam lingkaran `h-11 w-11 rounded-full border border-kabut-200 bg-kabut-50 text-laut-700`, judul `text-base font-bold`, dan deskripsi ringkas rata tengah.
- **Perhatian Focus Ring Input:** Class `.input` memakai `focus:shadow-[inset_0_0_0_2px_...]` yang dapat menumpuk dengan `:focus-visible` global (`ring-2`). Untuk input khusus (seperti composer chat), lepas `.input` dan pakai border eksplisit + satu `focus-visible:ring-2`.

---

## 4. Fitur UI/UX Terbaru yang Sudah Diterapkan

1. **Beranda Pengguna Jasa (`dashboard/pengguna.blade.php`):** Tata letak Bento 2 kolom (4 kartu KPI atas, riwayat permohonan terbaru kiri 8/12, grafik proporsi status & alur pengajuan kanan 4/12).
2. **Form Ajukan Permohonan (`permohonan/create.blade.php`, `_produk.blade.php`, `partials/flash.blade.php`, `app.js`):**
    - Validasi client-side (`validasiPermohonan`) berjalan **sebelum** tombol submit masuk loading state; scroll & fokus ke field bermasalah pertama; error inline otomatis hilang saat field diubah.
    - Alert atas ringkas & _dismissible_ (`×` dan `Esc`); duplikat pesan validasi backend di `PermohonanController` sudah dibersihkan.
    - Cloud drag-and-drop uploader (`[data-file-upload]`): batas maks 3 berkas, 5 MB/berkas, badge ekstensi seragam (`PDF`/`JPG`/`PNG`), tombol hapus `×` per berkas, dan alert `[data-file-error]` aktif (listener lama `[data-max-size]` dilewati jika berada di dalam `[data-file-upload]`).
    - Tombol hapus produk memakai gaya ghost button minimalis.
    - Mendukung pilihan multi-PT (`$pilihanPt`) dan pengujian eksternal atas nama PT lain (`pt_lain`, `alamat_lain`).
3. **Chat Petugas & Pengguna (`chat/_pengguna.blade.php`, `chat/_petugas.blade.php`, `public/js/chat-widget.js`):**
    - **Pengguna Jasa:** Layout 1 kolom bergaya WhatsApp, header status petugas online (maks 3 pill + popover `+N lainnya` yang bisa ditutup `Esc`, atau badge `Tidak Ada Admin Online` bertumpuk rapi di mobile), _date divider_ (`Hari ini`, `Kemarin`, `8 Des 2026`), 3 UI states (loading, empty, error + tombol `Coba lagi`), serta composer `auto-grow`.
    - **Petugas/Admin:** Pencarian auto-submit (_debounce_ 450 ms) + tombol clear `×`, filter `Semua` / `Belum dibaca`, pagination sidebar (20 thread/halaman), status pill `Online`/`Offline` sinkron, tautan `Lihat Permohonan (<Nama>)`, dan mode _master-detail_ responsif di mobile.

---

## 5. Aturan Kerja & Catatan Teknis Penting

- **Aturan Komentar Kode:** Tulis komentar dalam **bahasa Inggris yang ringkas dan langsung ke inti**, hindari tanda titik dua (`:`) dan hindari kata `"Seperti"`.
- **Copywriting UI:** Bahasa Indonesia ringkas, tanpa em-dash (`—`), tanpa teks bertele-tele.
- **Aksesibilitas Keyboard:** Seluruh elemen interaktif wajib mendukung `Tab`/`Shift+Tab`, `Enter`/`Space`, `Esc` untuk popover/alert/modal, serta memiliki indikator `focus-visible` yang jelas.
- **Skill Workspace:** Konfigurasi & aturan desain/anti-slop berada di `.agents/skills/` (lihat `AGENTS.md`).
- **Catatan Environment Lokal:** Di sandbox terminal Windows ini, `php.exe` dapat terkena `Access is denied`, sehingga uji sintaks PHP/Artisan/PHPUnit perlu dijalankan dari terminal Laragon lokal.

---

## 6. Backlog & Tech Debt yang Tersisa

### A. Konsistensi UI Halaman Internal/Admin (Masih Pakai `.panel` Lama)

Halaman berikut belum disamakan ke pola kartu `d-card`, skala header baru, dan komponen upload modern:

1. `resources/views/permohonan/show.blade.php` _(prioritas utama, dipakai semua peran untuk aksi verifikasi, billing, sampel, lab, paraf, dan upload berkas)_.
2. `resources/views/dashboard/laporan.blade.php`.
3. `resources/views/dashboard/riwayat.blade.php`.
4. Paket `resources/views/admin/*` (`users.blade.php`, `tim.blade.php`, `parameter.blade.php`, `labs.blade.php`, `audit.blade.php`, `settings.blade.php`).
