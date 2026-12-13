# Laporan Audit FocusFlow (Laravel)

- **Tanggal audit:** 13 Desember 2026
- **Sifat audit:** read-only — tidak ada kode aplikasi yang diubah, tidak ada file yang dihapus.
- **Metode:** pemeriksaan file konfigurasi & struktur, `composer validate`, `composer check-platform-reqs`, `artisan route:list`, dan menjalankan test bawaan PHPUnit (`--do-not-cache-result`).
- **Server berjalan saat audit:** `http://127.0.0.1:8000` (artisan serve).

## Ringkasan Eksekutif

| Area | Status | Catatan singkat |
|---|---|---|
| 1. Versi Laravel & PHP | OK dengan catatan | Laravel 10.50.5 + PHP 8.1.25 jalan; branch Laravel 10 sudah tidak menerima patch keamanan |
| 2. Konfigurasi Composer | Peringatan | Valid & platform lolos, tetapi blokir advisory dimatikan, Pint dilepas, Composer hanya ada di folder temp |
| 3. Database MySQL | OK lokal | `focusflow` utf8mb4, migrasi jalan; MariaDB 10.4.32 (EOL) & akun root tanpa password (lokal) |
| 4. Models | OK | 6 model domain dengan relasi; factory bawaan tidak cocok skema |
| 5. Migrations | OK | 9 migrasi, FK cascade + indeks; 3 tabel bawaan tidak terpakai |
| 6. Controllers | OK dengan catatan | 11 controller API berfungsi & teruji E2E; pola `handle()` satu pintu per file |
| 7. Routes | OK dengan catatan | 16 route alamat lama dipertahankan; tidak ada named route & throttle login |
| 8. Middleware & Auth | Peringatan | Session bekerja; CSRF dikecualikan untuk `backend/*`; `route('login')` belum ada |
| 9. Frontend & Vite | Peringatan | Frontend statis terpisah (14 HTML); Vite terpasang tetapi belum pernah dipakai/dibangun |
| 10. Tailwind CSS | **Belum tersedia** | Tidak ada Tailwind/PostCSS; CSS masih manual 3 file |
| 11. Validasi & Keamanan | Peringatan | Validasi server kuat; ada 1 lubang XSS dashboard + belum ada rate limit login |
| 12. Testing | **Belum memadai** | Test bawaan 1 gagal; tidak ada Feature test di repo (E2E 66 assertion hanya di temp) |

**Temuan prioritas tertinggi (P1):**

1. `tests/Feature/ExampleTest` gagal (mengharapkan 200, sekarang `/` me-redirect 302).
2. `UserFactory` bawaan tidak cocok dengan skema `users` (kolom `password`, `email_verified_at`, `remember_token` tidak ada).
3. Konfigurasi test SQLite masih dikomentari — test yang memakai database akan menyentuh MySQL asli `focusflow`.
4. Tidak ada test otomatis di dalam repo; uji paritas 66 assertion hanya berupa skrip di folder temp yang bisa hilang.
5. XSS tersimpan di dashboard: `frontend/js/script.js:53` (`task.name`) dan `:64` (`item.title`) dimasukkan ke `innerHTML` tanpa escaping (file lain sudah memakai `escapeHtml`).
6. Login/register tanpa rate-limiting (rawan brute-force); CSRF dikecualikan untuk seluruh `backend/*`.

---

## 1. Versi Laravel dan PHP

- **Laravel Framework 10.50.5** (`php artisan --version`).
- **PHP 8.1.25** dari XAMPP (`C:\xampp\php\php.exe`, tidak ada di PATH). Persyaratan skeleton `php: ^8.1` terpenuhi.
- Ekstensi wajib Laravel tersedia: mbstring, openssl, tokenizer, xml, ctype, json, bcmath, fileinfo, pdo_mysql, curl (`composer check-platform-reqs`: semua *success*).
- Ekstensi yang **tidak ada**: `gd`, `imagick`, `redis`, `pcntl` — saat ini tidak dibutuhkan (upload foto hanya memakai `getimagesize()` bawaan), tetapi wajib ditambah bila nanti memakai manipulasi gambar (Intervention Image) atau queue Redis.
- Catatan umur versi: Laravel 10 adalah branch lama yang sudah melewati masa dukungan keamanan penuh; pengembangan aktif sekarang di Laravel 11/12 dengan PHP 8.2+. Ini berkaitan langsung dengan temuan Composer di bawah.

## 2. Konfigurasi Composer

- `composer.json` valid (`composer validate` OK), `composer.lock` ada dan sinkron, `vendor/` terpasang.
- Dependensi langsung terpasang: `laravel/framework 10.50.5`, `laravel/sanctum 3.3.3`, `laravel/tinker 2.11.1`, `guzzlehttp/guzzle 7.18.0`; dev: `phpunit 10.5.67`, `laravel/sail 1.70.0`, `spatie/laravel-ignition 2.9.1`, `fakerphp/faker 1.24.1`, `mockery`, `collision`.
- **Konfigurasi bermasalah (disengaja saat migrasi, perlu ditinjau ulang):**
  - `"policy": {"advisories": {"block": false}}` (`composer.json:62-66`) — pemblokiran paket ber-advisory keamanan dimatikan karena Composer terbaru (2.11.x) menolak Laravel 10 lama. Artinya risiko supply-chain tidak diperiksa otomatis.
  - `laravel/pint` dilepas dari require-dev karena versi terbaru mewajibkan PHP 8.3 — akibatnya **tidak ada code-style tool** saat ini.
- **Composer tidak terinstal di PATH.** Satu-satunya Composer adalah `composer.phar` di `C:\Users\HYPE AMD\AppData\Local\Temp\kilo\` — folder temp yang sewaktu-waktu bisa dibersihkan, dan tidak ikut repo. Ini masalah reproduktibilitas setup.
- Proses `composer install` pada mesin lain akan memakai `composer.lock` yang ada, jadi tetap bisa dipasang ulang selama Composer tersedia.

## 3. Konfigurasi Database MySQL

- `.env`: `DB_CONNECTION=mysql`, host `127.0.0.1:3306`, database `focusflow`, user `root`, **password kosong** (wajar untuk XAMPP lokal, tidak layak untuk production).
- `config/database.php` (koneksi mysql): charset `utf8mb4`, collation `utf8mb4_unicode_ci`, `strict => true` — sesuai kebutuhan teks Bahasa Indonesia & emoji.
- Server database: **MariaDB 10.4.32** (versi bawaan XAMPP). Versi ini sudah end-of-life; aplikasi berfungsi normal, tetapi upgrade server database perlu masuk rencana bila nanti deployment serius.
- Seluruh migrasi sudah pernah dijalankan (`migrate:fresh --seed` lolos): 2 user demo, 3 tugas, 2 jadwal, 3 catatan, 3 sesi fokus hasil seed.
- `APP_KEY` terisi dan `.env` sudah masuk `.gitignore` bawaan — baik.

## 4. Struktur Models

Terletak di `laravel/app/Models/`, 6 model domain:

| Model | Isi utama | Relasi |
|---|---|---|
| `User` | fillable termasuk `password_hash`, `category`, `photo_path`, `daily_focus_target_minutes`; `getAuthPassword()` disesuaikan ke kolom `password_hash`; hash disembunyikan dari JSON | hasMany tasks, schedules, notes, focusSessions, notifications |
| `Task` | cast date/integer untuk deadline, reminder, recurrence, series | belongsTo User |
| `Schedule` | cast `schedule_date` date, reminder integer | belongsTo User |
| `Note` | title/content | belongsTo User |
| `FocusSession` | minutes integer, session_date date | belongsTo User |
| `Notification` | cast datetime/boolean, `dedupe_key` | belongsTo User |

Yang **belum tersedia**: factory untuk Task/Schedule/dll (hanya UserFactory bawaan), Policy, Observer, Global Scope. Tidak menjadi masalah fungsi sekarang karena semua controller membatasi query lewat relasi `$user->...`, tetapi factory diperlukan untuk testing yang rapi (lihat §12).

## 5. Struktur Migrations

9 file di `database/migrations/`:

- Adaptasi FocusFlow: `create_users_table` (dimodifikasi: `password_hash`, `category` enum, `photo_path`, `daily_focus_target_minutes`), `create_tasks_table`, `create_schedules_table`, `create_notes_table`, `create_focus_sessions_table`, `create_notifications_table`.
- Bawaan skeleton yang **tidak terpakai**: `create_password_reset_tokens_table` (broker reset ada di config tetapi tidak ada alur reset), `create_failed_jobs_table`, `create_personal_access_tokens_table` (Sanctum tidak dipakai).
- Kualitas skema baik: foreign key cascade ke `users`, indeks komposit `(user_id, status)`, `(user_id, schedule_date)`, `(user_id, session_date)`, unik `(user_id, dedupe_key)` untuk anti-notifikasi ganda.
- Perbedaan kecil dari skema lama: timestamps Laravel nullable (dikelola Eloquent), tipe id `bigint` (lama `int unsigned`) — tidak berpengaruh ke frontend.

## 6. Controllers

11 controller di `app/Http/Controllers/Api/` + `AuthController`:

`AuthController`, `TaskController`, `ScheduleController`, `NoteController`, `FocusController`, `FocusStatsController`, `ReportController`, `NotificationController`, `ProfileController`, `ExportController`, `BackupController`.

Pola yang dipakai: satu method `handle(Request)` per file yang membedakan GET/POST/PUT/DELETE di dalam — port langsung dari file PHP native lama, sehingga perilaku & pesan error sama persis (terbukti 66 assertion E2E lolos).

Catatan untuk pengembangan lanjutan:

- **Belum ada** FormRequest, Service, atau Repository — validasi manual dibantu kelas `App\Support\Validation` (port dari `config/validation.php` lama: kategori, reminder, tanggal/jam/email, password, requestId). Konsisten dan aman, tetapi validasi kini tersebar di tiap controller.
- Autentikasi dicek manual di awal tiap `handle()` (`Auth::user()` → 401 JSON) — konsisten, tetapi mudah terlewat saat menambah endpoint baru (lihat §8).
- `ExportController` membuat PDF murni PHP dan Excel `.xls` HTML-table seperti versi lama; `BackupController` memvalidasi berkas sepenuhnya sebelum transaksi restore (aman).
- Tidak ada pagination pada daftar tugas/jadwal/catatan/notifikasi (semua baris pengguna dikirim) — aman untuk skala proyek sekarang, perlu dibenahi bila data pengguna membesar.

## 7. Routes

`php artisan route:list` menunjukkan **16 route**: `/` (redirect ke `/frontend/index.html`), `api/user` (bawaan Sanctum, tidak terpakai), dan 14 route `backend/auth/*.php` + `backend/api/*.php` yang dipertahankan persis dari versi native (`routes/web.php`).

- Kekuatan: frontend lama tidak berubah sama sekali.
- Yang **belum ada**: named route (tidak ada `route('login')` — lihat dampaknya di §8), route group dengan middleware `auth`, serta throttle pada route login/register.
- Route dengan sufiks `.php` tidak lazim di Laravel modern, tetapi keputusan ini sadar untuk paritas; bila nanti frontend dimigrasi ke Blade/Vite, route bisa sekalian dirapikan menjadi RESTful (`/api/tasks` dll).

## 8. Middleware dan Autentikasi

- `app/Http/Kernel.php` masih bawaan skeleton: group `web` (session + CSRF) dan `api` (throttle) standar.
- Autentikasi memakai guard `web` (session Laravel) dengan provider Eloquent `App\Models\User` (`config/auth.php`) — sesuai desain lama. `Auth::login()` membuat sesi, `logout()` meng-invalidate sesi.
- **Konfigurasi salah laten:** `app/Http/Middleware/Authenticate.php:15` memanggil `route('login')`, padahal tidak ada route bernama `login`. Saat ini tidak meledak karena tidak ada route yang memakai middleware `auth` (semua controller cek manual), tetapi akan error begitu middleware itu dipakai.
- **CSRF:** `app/Http/Middleware/VerifyCsrfToken.php` mengecualikan `backend/*`. Ini keputusan sadar karena halaman frontend statis tidak bisa menyisipkan token; mitigasinya cookie session `SameSite=Lax` (`config/session.php:199`, `http_only => true`, lifetime 120 menit, cookie `focusflow_session`, `secure` mengikuti env HTTPS). Tetap ini permukaan risiko yang harus disadari: pertahanan CSRF utama tinggal SameSite.
- **Rate limiting:** limiter `api` terdaftar di `RouteServiceProvider`, tetapi route FocusFlow berada di group `web` tanpa throttle — endpoint login/register/restore bisa dipanggil tanpa batas.
- Fitur reset password (broker + tabel token) terkonfigurasi di `config/auth.php`, tetapi tidak ada route/UI — fitur mati setengah jadi.

## 9. Frontend dan Konfigurasi Vite

Dua dunia frontend yang hidup berdampingan:

- **Aktif dipakai:** folder `frontend/` di root proyek — 14 halaman HTML statis, 18 berkas JS, 3 berkas CSS (manual). Halaman ini diakses lewat junction `laravel/public/frontend` → `../../frontend` (Windows junction).
- **Bawaan Laravel (belum dipakai):** `vite.config.js` ada (input `resources/css/app.css` + `resources/js/app.js`), `package.json` berisi `vite ^5.0.0`, `laravel-vite-plugin ^1.0.0`, `axios`. Namun `node_modules/` **tidak ada**, `package-lock.json` **tidak ada**, `public/build/` **tidak ada**, `resources/css/app.css` **kosong (0 byte)**, dan satu-satunya Blade `welcome.blade.php` tidak lagi dipakai (route `/` redirect).
- Node.js v24.13.0 & npm 11.6.2 tersedia, tetapi `npm.ps1` terblokir Execution Policy PowerShell — di mesin ini npm harus dipanggil sebagai `npm.cmd`.
- **Risiko portabilitas:** junction Windows tidak dikenal Linux/deployment server biasa. Bila nanti deploy, folder frontend harus disalin ulang atau junction dibuat ulang secara manual — belum ada skrip/dokumentasi untuk itu.
- Di root proyek juga masih ada backend ganda lama: `backend/` PHP native (api/auth/config/database.sql) dan Node `backend/server.js` + `data.json`, plus `tes_koneksi.php`. Keduanya tidak dipakai server Laravel, tetapi berpotensi membingungkan pengembang berikutnya.

## 10. Tailwind CSS

**Belum tersedia sama sekali.**

- Tidak ada dependensi `tailwindcss`, `postcss`, `autoprefixer` di `package.json`.
- Tidak ada `tailwind.config.js` maupun `postcss.config.js`.
- `resources/css/app.css` kosong — belum ada directive `@tailwind`.
- Tampilan aplikasi saat ini sepenuhnya memakai CSS manual (`frontend/css/style.css`, `dashboard.css`, `responsive.css`) yang sudah jadi dan responsif. Tailwind hanya relevan bila proyek memutuskan migrasi halaman ke Blade + Vite (lihat rencana §13 fase 3).

## 11. Validasi dan Keamanan

### Yang sudah baik

- Validasi **di server** untuk semua endpoint (port dari versi native): format & kesesuaian tanggal, jam, email, panjang teks, daftar kategori/prioritas/status/reminder yang diizinkan, interval recurrence 1–365 & maks 100 kemunculan, password 6–72 karakter.
- Isolasi data: semua query dibatasi `user_id` dari sesi lewat relasi model; `user_id` kiriman pengguna diabaikan. Teruji: pengguna lain mendapat 404.
- Kata sandi bcrypt (`Hash::make`/`Hash::check`); login memakai hash dummy & pesan generik anti-enumerasi; email duplikat ditolak 409.
- Upload foto: batas 2 MB, `getimagesize()` dari isi berkas, MIME JPG/PNG/WebP, nama berkas acak `random_bytes`, foto lama dihapus.
- Backup/restore: validasi struktur & tiap baris sebelum transaksi, batas jumlah baris, `user_id` dalam berkas diabaikan, penggantian dalam satu transaksi database.
- SQL aman (Eloquent/parameter binding; satu-satunya `orderByRaw` berisi string tetap `CASE WHEN`, bukan input pengguna).
- Error tak terduga untuk `backend/*` dijawab JSON generik 500 oleh `app/Exceptions/Handler.php`; detail hanya ke log.

### Temuan yang harus diperbaiki

| # | Temuan | Bukti | Tingkat |
|---|---|---|---|
| S1 | Stored XSS di dashboard | `frontend/js/script.js:53` `task.name` dan `:64` `item.title` ke `innerHTML` tanpa `escapeHtml` (file lain — tasks.js, schedule.js, notes.js, calendar.js, reminder.js, notifications.js, focus-stats.js — sudah meng-escape) | **P1** |
| S2 | Login/register tanpa rate limit | `routes/web.php` route auth tanpa middleware `throttle` | **P1** |
| S3 | CSRF dikecualikan untuk `backend/*` | `VerifyCsrfToken.php` `$except = ['backend/*']`; mitigasi hanya SameSite=Lax | **P1** (keputusan sadar, perlu strategi) |
| S4 | `APP_DEBUG=true` | `.env` lokal; aman untuk dev, wajib `false` + `SESSION_SECURE_COOKIE=true` di production HTTPS | P2 |
| S5 | Pestanya (bug laten) `route('login')` | `Authenticate.php:15`, tidak ada named route | P2 |
| S6 | DB user `root` tanpa password | `.env` lokal XAMPP | P2 (production) |
| S7 | Advisory Composer dimatikan | `composer.json:62-66` | P2 |

Catatan tambahan keamanan: berkas foto profil berada di folder web `frontend/uploads/profiles/` dan bisa diakses siapa pun yang tahu nama berkas acaknya (16 hex) — dapat diterima untuk foto profil, tetapi bukan tempat yang tepat untuk berkas privat. Ekspor Excel memakai tabel HTML `.xls` (aman, hanya tanda peringatan Excel sesekali) dan PDF laporan membatasi teks ke ASCII.

## 12. Testing

- Infrastruktur: PHPUnit 10.5.67 terpasang, `phpunit.xml` standar dengan suite Unit & Feature.
- Isi repo saat ini hanya 2 test contoh bawaan (`tests/Unit/ExampleTest`, `tests/Feature/ExampleTest`).
- **Hasil menjalankan test bawaan:** 1 lolos, **1 gagal** — `ExampleTest` mengharapkan GET `/` berstatus 200, sedangkan route `/` sekarang redirect 302 ke frontend.
- **Konfigurasi test berbahaya:** dua baris SQLite in-memory di `phpunit.xml:24-25` masih dikomentari, sehingga test yang memakai `RefreshDatabase` akan berjalan ke database MySQL asli `focusflow` (bisa menghapus data demo).
- **`UserFactory` tidak bisa dipakai**: definitionnya mengisi kolom `email_verified_at`, `password`, `remember_token` yang tidak ada di tabel `users` hasil modifikasi — factory akan error saat membuat user.
- Uji menyeluruh yang benar-benar ada adalah skrip E2E eksternal (±66 assertion: auth, tugas+recurrence, jadwal, catatan, fokus & statistik, laporan, notifikasi, profil+foto+password, ekspor PDF/Excel, backup/restore, registrasi) di `C:\Users\HYPE AMD\AppData\Local\Temp\kilo\laravel_e2e.mjs` — **di luar repo & di folder temp**, sehingga mudah hilang dan tidak bisa dijalankan pengembang lain.
- Tidak ada CI (GitHub Actions dsb. — proyek root bahkan belum menjadi repo git).

## Kompatibilitas Dependensi (ringkasan)

| Komponen | Versi terpasang | Status |
|---|---|---|
| PHP | 8.1.25 (XAMPP) | Lolos syarat Laravel 10 (^8.1) |
| Laravel Framework | 10.50.5 | Berfungsi; branch lama, tanpa patch keamanan aktif |
| Composer | 2.11.4 (phar di temp) | Bekerja, tetapi tidak terinstal permanen & memblokir Laravel 10 (advisory) |
| PHPUnit | 10.5.67 | Kompatibel PHP 8.1 |
| Sanctum | 3.3.3 | Terpasang, tidak terpakai (auth session dipakai) |
| Sail | 1.70.0 | Dev-only, butuh Docker (tidak dipakai; XAMPP dipakai) |
| Vite / laravel-vite-plugin | ^5.0.0 / ^1.0.0 (package.json) | Belum terinstal (`node_modules` tidak ada) |
| Node.js / npm | v24.13.0 / 11.6.2 | Tersedia; npm harus via `npm.cmd` di PowerShell |
| MariaDB | 10.4.32 | Berfungsi; versi EOL |
| Tailwind CSS | — | **Tidak terpasang** |

## Komponen yang Belum Tersedia (inventaris)

- Tailwind CSS + PostCSS (+ `node_modules`, `package-lock.json`, build Vite).
- Named route `login` & penggunaan middleware `auth` pada route.
- Rate limiting login/register; alur reset password (route/flow) meski broker & tabel token siap.
- Factory untuk Task/Schedule/Note/FocusSession/Notification; perbaikan `UserFactory`.
- Feature test di repo (auth, CRUD, notifikasi, profil, ekspor, backup) & konfigurasi test aman (SQLite memory).
- Instalasi Composer permanen di PATH; skrip setup mesin baru (junction frontend, salin `.env.example` yang sesuai).
- `.env.example` yang cocok dengan `.env` aktual (saat ini masih `DB_DATABASE=laravel`, tanpa `APP_TIMEZONE`/`SESSION_COOKIE`).
- Repo git & README proyek (README `laravel/` masih teks bawaan skeleton).
- Code-style tool (Pint) — dilepas karena syarat PHP 8.3.
- Pagination API, FormRequest, Policy (arsitektur bertahap — lihat rencana).

## Rekomendasi Perbaikan Berdasarkan Prioritas

### P1 — Keamanan & kepercayaan dasar (kerjakan pertama)

1. Escape `task.name`/`item.title` di `frontend/js/script.js` (tambah helper `escapeHtml` seperti file lain).
2. Tambahkan throttle pada route login/register (mis. `throttle:5,1` untuk login).
3. Putuskan strategi CSRF: (a) pertahankan pengecualian + dokumentasikan, atau (b) endpoint token CSRF + pembungkus `fetch` global di frontend. Jangan biarkan implisit.
4. Selaraskan test bawaan dengan perilaku sekarang (assert redirect `/`) **dan** aktifkan SQLite in-memory di `phpunit.xml` agar test tidak menyentuh data asli.

### P2 — Fondasi pengembangan (segera setelah P1)

5. Perbaiki `UserFactory` ke kolom nyata (`password_hash`, `category`), buat factory model lain; port E2E temp menjadi Feature tests di `laravel/tests/Feature`.
6. Buat named route `login` (atau sesuaikan `Authenticate::redirectTo`) dan jadikan pengecekan login sebagai middleware/group route, bukan cek manual per controller.
7. Instal Composer secara permanen (PATH) atau simpan `composer.phar` di dalam proyek; perbarui `.env.example` mengikuti `.env` aktual; tulis README setup (XAMPP, junction/frontend, artisan serve, akun demo).
8. Inisialisasi git untuk proyek (root) agar perubahan terlacak — folder `backend/` lama ditandai arsip, jangan dihapus tanpa keputusan.
9. Production checklist tertulis: `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, user DB non-root, `APP_URL` HTTPS.

### P3 — Kualitas & umur pakai (jadwalkan)

10. Upgrade bertahap: PHP 8.2+ lalu Laravel 11/12 — sekaligus mengaktifkan kembali blokir advisory Composer dan memasang Pint.
11. Bersihkan tabel/dependensi mati melalui migrasi baru (bukan mengedit migrasi lama): `failed_jobs`, `personal_access_tokens`, tabel reset bila alur reset tidak dibuat; pertimbangkan melepas Sanctum/Sail bila tidak dipakai.
12. Pertimbangkan upgrade MariaDB/MySQL server dan penambahan ekstensi `gd` bila fitur gambar berkembang.

---

## 13. Rencana Pengerjaan Menuju Aplikasi Manajemen Jadwal Lengkap

### Fase 0 — Fondasi & dokumentasi (S)

- Inisialisasi git; tandai folder `backend/` lama sebagai arsip referensi (tidak dihapus).
- README proyek: cara setup dari nol di mesin lain (PHP XAMPP, Composer, `npm.cmd`, junction `public/frontend`, `key:generate`, migrasi & seed, akun demo).
- Samakan `.env.example` dengan kebutuhan nyata (database `focusflow`, timezone, cookie session).
- **Kriteria selesai:** pengembang lain bisa menjalankan aplikasi hanya dengan membaca README.

### Fase 1 — Testing yang bisa dipercaya (M)

- Perbaiki `ExampleTest` (redirect), aktifkan SQLite in-memory pada `phpunit.xml`.
- Perbaiki `UserFactory`; tambahkan factory Task/Schedule/Note/FocusSession/Notification.
- Port skrip E2E temp menjadi Feature tests: Auth (login/register/logout/check + isolasi), Tasks (termasuk recurrence & propagasi), Schedules, Notes, Focus & FocusStats, Report, Notifications (dedupe & soft-delete), Profile (termasuk upload), Export (PDF/Excel), Backup/Restore (valid & rusak).
- **Kriteria selesai:** `php artisan test` hijau semua tanpa menyentuh database asli.

### Fase 2 — Penguatan keamanan (S–M)

- Perbaiki XSS dashboard (S1); throttle login/register (S2); named route login + middleware auth bersama (S5); keputusan CSRF terdokumentasi (S3); checklist production (S4/S6).
- **Kriteria selesai:** tidak ada temuan P1 tersisa; daftar periksa production ditempel di README.

### Fase 3 — Keputusan frontend (keputusan dulu, eksekusi L)

Pilih satu arah secara sadar:

- **Opsi A (disarankan untuk keberlanjutan cepat):** pertahankan frontend statis + CSS manual. Vite/Tailwind dari skeleton dibiarkan tidak dipakai (atau dibersihkan dari `package.json`), dan folder `frontend` dipindah menjadi folder sungguhan di `public/frontend` agar portabel (bukan junction Windows).
- **Opsi B (modernisasi penuh):** instal Tailwind + Vite, migrasi halaman per halaman ke Blade (`resources/views`) sambil mempertahankan route & API yang sama.

**Kriteria selesai:** tidak ada lagi ketergantungan pada junction; tim tahu alat frontend resmi proyek.

### Fase 4 — Perapihan arsitektur API (M–L, bertahap dengan test sebagai jaring pengaman)

- Pecah method `handle()` menjadi method per-operasi (index/store/update/destroy) tanpa mengubah kontrak JSON.
- Ekstrak validasi ke FormRequest; pertimbangkan Policy untuk otorisasi; tambah pagination + filter server-side pada tasks/schedules/notes.
- Tambahkan named route & group middleware `auth` untuk semua endpoint data.
- **Kriteria selesai:** Feature tests Fase 1 tetap hijau; kontrak alamat & bentuk JSON tidak berubah.

### Fase 5 — Upgrade framework & dependisasi (M)

- Naikkan PHP ke 8.2+ (atau 8.3), upgrade Laravel ke 11/12, pasang kembali Pint, aktifkan `policy.advisories.block`, hapus tabel/dependensi mati via migrasi baru, pertimbangkan upgrade MariaDB.
- **Kriteria selesai:** `composer validate` + audit advisory bersih di konfigurasi bawaan Composer terbaru; test hijau di versi baru.

### Fase 6 — Kelengkapan fitur Manajemen Jadwal (backlog, per item)

- Edit/hapus **satu kemunculan** tugas berulang tanpa mengubah seluruh rangkaian (saat ini PUT menyentuh kemunculan berikutnya).
- Mekanisme jeda/lewati kemunculan (skip occurrence) dan riwayat perubahan jadwal.
- Pengiriman pengingat lewat email (broker & mailer sudah siap di Laravel) sebagai pelengkap toast dalam aplikasi; pengaturan channel per pengguna.
- Trash/restore untuk tugas & jadwal (soft delete) dan pencarian/filter server-side.
- Kalender: navigasi lintas bulan yang sudah ada ditambah tampilan tahun/agenda; penanda konflik jadwal dalam hari yang sama.
- **Kriteria selesai:** ditetapkan per fitur sebelum dikerjakan (tetap: validasi server, isolasi per pengguna, test baru menyertai fitur).

---

*Audit ini tidak mengubah kode aplikasi. Perbaikan mengikuti prioritas P1 → P2 → P3 di atas setelah disetujui.*

---

## Update Penataan Ulang Folder (setelah audit)

Atas permintaan pemilik proyek, struktur folder dirapikan sebagai berikut:

- **Root proyek** sekarang hanya berisi tiga folder: `laravel/` (aplikasi framework utama), `legacy-backend-native/` (backend PHP native + Node lama, arsip referensi — termasuk berkas `logout.php` liar yang sebelumnya tercecer di root), dan `docs/` (laporan audit ini).
- **Frontend** dipindahkan menjadi folder asli di `laravel/public/frontend/` (sebelumnya junction Windows dari root) sehingga alamat URL tetap sama (`/frontend/...`) dan portabel ke server mana pun. Path upload foto profil mengikuti: `public/frontend/uploads/profiles/`.
- **Tombol Keluar** tidak lagi berupa tautan langsung ke berkas PHP di luar folder frontend; sekarang memakai `fetch` ke endpoint logout dari `sidebar.js` lalu kembali ke `login.html` di dalam frontend.
