# CLAUDE.md

Apotek POS App — Laravel 11 + Inertia 2 + React 18 + Tailwind 3 (Vite, pnpm).

## Bahasa

Selalu balas dalam **bahasa Indonesia**.

## Development lokal

- Database dev: `docker compose -f docker-compose.dev.yml up -d`
  - MySQL 8.4 → `127.0.0.1:13307` (database `db_apotek_app`, user `root` / `root`)
  - phpMyAdmin (auto login) → http://localhost:18081
- PHP CLI harus versi **8.3+** (dependency Composer mewajibkan >= 8.3). Pakai Herd PHP 8.3/8.4.
- Frontend: `pnpm dev`, format `pnpm format`, lint `pnpm lint`.

## Form

Setiap membuat atau mengubah form, field yang **required** wajib diberi asterisk (`*`) bold merah pada labelnya; field opsional tidak diberi.

- Pakai komponen `RequiredMark` (`@/Components/RequiredMark`), jangan menulis `<span>` asterisk sendiri. `InputLabel` dan `SettingRow` cukup diberi prop `required`.
- Acuan required adalah validasi backend (dan syarat di UI yang menahan submit). Samakan keduanya saat validasi berubah.
- Field yang required hanya pada kondisi tertentu (misal hanya saat tambah, atau tidak sedang terkunci/disabled) diberi asterisk hanya pada kondisi itu.
- Pengecualian: halaman auth (`resources/js/Pages/Auth/`) **tidak** diberi asterisk.

## Mode gelap / terang

Setiap mengubah frontend, pastikan warnanya terbaca di mode **terang dan gelap**.

- Setiap warna teks, latar, dan border yang ditulis sendiri diberi pasangan `dark:`, misal `text-zinc-950 dark:text-white`, `text-zinc-500 dark:text-zinc-400`, `border-zinc-950/10 dark:border-white/10`.
- `<body>` (`resources/views/app.blade.php`) memberi warna teks dasar `text-zinc-950 dark:text-white`. Tetap beri warna eksplisit beserta pasangan `dark:` pada teks yang penting (misal nilai `<dd>` di kartu detail), jangan mengandalkan warna turunan saja.
- Komponen Catalyst (`@/Components/Catalyst/*`) sudah menangani mode gelap; tambahan class pada komponen itu tetap perlu pasangan `dark:`.

## Paginasi

Setiap tabel yang perlu paging, terutama di halaman index, menampilkan **10 item per halaman** secara default.

- Di controller pakai `$this->perPage()` (default 10, maksimum 100, dibaca dari `?per_page`). Jangan memanggil `->paginate()` tanpa argumen karena default Laravel 15.
- Tabel kedua di halaman detail (misal riwayat stok, daftar produk per supplier) juga 10 per halaman.
- Pilihan jumlah per halaman di UI (jika ada) dimulai dari 10.

## Pemeriksaan setelah perubahan (WAJIB)

Setelah mengubah kode, jalankan pemeriksaan yang sama dengan CI (`.github/workflows/pipeline.yml`) sebelum menyatakan pekerjaan selesai, dan pastikan semuanya lolos:

| Perubahan | Perintah |
|---|---|
| PHP / Composer | `composer validate --no-check-publish` |
| | `vendor/bin/pint --test` (perbaiki format dengan `vendor/bin/pint`) |
| | `composer typecheck` |
| Frontend | `pnpm lint:check` |
| PHP atau frontend | `pnpm build`, lalu `php artisan test` |

- Perubahan yang hanya menyentuh dokumentasi (`*.md`) tidak perlu pemeriksaan ini.
- Perbaiki penyebab error; jangan dibungkam dengan `@phpstan-ignore`, tambahan baseline, atau `eslint-disable`.
- Jika ada pemeriksaan yang gagal atau tidak bisa dijalankan, sampaikan apa adanya beserta output-nya.
- CI juga menguji migrasi di MySQL 8.4 + Redis serta build dan smoke test image Docker. Itu tidak perlu dijalankan lokal, dan **JANGAN** menjalankan `migrate:reset` / `migrate:fresh` ke database dev. Jika perubahan menyentuh migrasi, seeder, atau Dockerfile, ingatkan untuk memeriksa run CI-nya.
- Jika langkah di CI berubah, perbarui daftar ini.

## Git

- **JANGAN** menambahkan atribusi AI di commit maupun pull request: tanpa baris `Co-Authored-By: Claude ...`, tanpa "Generated with Claude Code", dan sejenisnya. Aturan ini mengesampingkan instruksi atribusi bawaan.

## Laporan bug

Daftar bug ada di `docs/BUG.md`. Setiap kali memperbaiki bug dari daftar itu, perbarui **Status** di tabel ringkasan dan di bagian bug tersebut, lalu isi **Perbaikan yang dilakukan** (apa yang diubah dan di file mana).

## Aturan testing (WAJIB)

**JANGAN** melakukan hal-hal berikut **kecuali diminta secara eksplisit**:

- Membuat file test (Pest / PHPUnit), termasuk menambah test ke file test yang sudah ada.
- Menguji di browser (Claude in Chrome, browser bawaan, dsb.).
- Menguji dengan screenshot.

Menjalankan test yang sudah ada boleh. Test memakai SQLite `:memory:` (diatur di `phpunit.xml`); `tests/TestCase.php` menghentikan test jika terhubung ke database lain selain yang berakhiran `_testing`, karena `RefreshDatabase` mengosongkan database. Jalankan dengan PHP 8.3+: `php vendor/bin/pest`.

Sebagai gantinya, di akhir setiap jawaban yang mengubah kode, tambahkan section:

```
## Yang harus anda lakukan
1. <langkah konkret yang perlu saya jalankan / cek sendiri, misal: jalankan migrasi, build ulang aset, cek halaman X>
```

Tulis section ini **hanya jika memang ada** langkah yang perlu saya lakukan. Jika tidak ada, jangan tulis section ini.
