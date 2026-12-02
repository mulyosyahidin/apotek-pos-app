Tanggal Pembayaran Berikutnya:
- 31 Mei 2027

## Deploy

Alur rilis ada di `.github/workflows/pipeline.yml`. `development` adalah branch kerja, `main` adalah branch produksi.

1. **Push ke `development`** menjalankan secara paralel: lint JavaScript/JSX, Pint dan PHPStan, tes Laravel, uji migration di MySQL 8.4 (migrate dari nol, seed dua kali, rollback semua, migrate lagi), serta build image kandidat yang langsung di-push ke GHCR dengan tag unik `ci-<sha>-<run>-<attempt>`. Image itu lalu di-*smoke test* (PHP, ekstensi, PHP-FPM, `mysqldump`, aset Vite).
2. Job **Quality Gate** lulus hanya jika semua job di atas lulus. Ia menyimpan digest image yang diuji (`tested-images-<attempt>`, 90 hari). Bila hanya job yang gagal yang dijalankan ulang (misalnya notifikasi Telegram), deploy memakai artifact dari attempt terakhir yang memilikinya.
3. Setelah itu workflow membuat (atau memakai ulang) PR `development` → `main` dan mengirim tautannya ke Telegram. Tidak ada PR baru bila `main` sudah berisi isi yang sama.
4. **Merge PR ke `main`** (manual, setelah review) memverifikasi bahwa CI `development` untuk commit sumber yang sama lulus dan isi merge identik dengan yang diuji, lalu men-deploy **digest image yang sama persis** lewat Tailscale + SSH. Hasilnya (berhasil, gagal, atau diblokir) dikirim ke Telegram.

Jangan push langsung ke `main`: deploy hanya berjalan dari PR `development` yang sudah lulus CI.

### Pengaturan GitHub

- **Settings → Actions → General → Workflow permissions**: centang *Allow GitHub Actions to create and approve pull requests* (dipakai untuk membuat PR rilis otomatis).
- **Variables** (repository): `IMAGE_NAME`, `SERVER_ARCH`, `HOST`, `USERNAME`, `APP_PATH`.
- **Secrets** (repository atau environment):
  - `SSH_KEY`, `GHCR_PAT`, `TS_OAUTH_CLIENT_ID`, `TS_OAUTH_SECRET` untuk deploy (environment `production`).
  - `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID` untuk notifikasi rilis (environment `notifications`). Chat ID berupa angka, misalnya `-1001234567890`. Bot boleh sama dengan bot backup Telegram, tetapi sebaiknya grup/channel berbeda.
- Environment `production` dan `notifications` dibuat otomatis saat pertama dipakai. Di environment `production` boleh ditambahkan *required reviewers* (deploy menunggu persetujuan), tetapi **jangan** batasi *deployment branches* ke `main`: job deploy dipicu event `pull_request` yang berjalan di ref `refs/pull/<n>/merge`, sehingga pembatasan itu akan memblokir semua deploy.

Server menyimpan source code, menarik image, lalu menjalankan `docker compose`. Container tidak bind-mount kode aplikasi.

Image dasar di `Dockerfile` (`php:8.3-fpm-bookworm` dan `mysql:8.4` untuk `mysqldump`) dikunci dengan digest. Server cukup mengunduh layer dasar sekali; deploy biasa hanya mengunduh layer aplikasi. Dependabot (`.github/dependabot.yml`) mengusulkan digest baru tiap minggu lewat PR ke `development`. Debian dipakai, bukan Alpine, karena `mysqldump` MariaDB di Alpine gagal terhadap MySQL 8.

`docker-compose.yml` memakai `image: ${DOCKER_IMAGE}`. Nilai itu nama tag lokal yang stabil, misalnya `apotek-pos-app:local`, dan tidak berubah tiap rilis.

### Sekali di server

Jalankan `uname -m` di server produksi. Masukkan hasilnya ke repository variable `SERVER_ARCH` di **Settings → Secrets and variables → Actions → Variables**. `x86_64` memilih runner Linux x64 dan image `linux/amd64`. `aarch64` memilih runner Linux ARM64 dan image `linux/arm64`. Build berjalan pada runner dengan arsitektur yang sama.

1. Cadangkan `.env` yang sedang dipakai.
2. Buat deploy key read-only di server, lalu daftarkan public key-nya di repo GitHub (Deploy keys, tanpa write access).
3. Pindahkan isi direktori aplikasi, lalu clone repo ke path yang sama dengan variable `APP_PATH`:

```bash
git clone git@github.com:<owner>/<repo>.git .
```

4. Kembalikan `.env`. Pastikan baris ini ada dan bukan tag SHA:

```bash
DOCKER_IMAGE=apotek-pos-app:local
```

`.env` ada di `.gitignore`, jadi `git reset --hard` pada deploy berikutnya tidak menimpanya.

5. Uji build manual, atau merge PR rilis `development` → `main` untuk menjalankan deploy CI.

### Tailscale untuk GitHub Actions

Port 22 di IP publik ditutup. Job deploy masuk ke tailnet dulu, lalu SSH ke `HOST`.

1. Di Tailscale, buat tag `tag:ci`.
2. Buat OAuth client dengan scope `auth_keys` (write) yang boleh memakai tag itu.
3. Di ACL, izinkan `tag:ci` mengakses server pada port 22.
4. Simpan credential OAuth sebagai secret repository:
   - `TS_OAUTH_CLIENT_ID`
   - `TS_OAUTH_SECRET`
5. Ubah variable `HOST` ke IP Tailscale (`100.x.x.x`) atau hostname MagicDNS, bukan IP publik.

### Perintah di server

Build image di server lalu restart, tanpa mengubah `docker-compose.yml`:

```bash
./scripts/deploy.sh local
```

Deploy image yang sudah ada di GHCR (ini yang dipanggil GitHub Actions). Hanya menerima digest yang tidak bisa berubah:

```bash
./scripts/deploy.sh remote ghcr.io/<owner>/<image>@sha256:<digest>
```

Kedua perintah menyimpan image yang sedang berjalan sebagai `<nama>:previous`, menandai image baru sebagai `$DOCKER_IMAGE`, menjalankan `docker compose up -d`, lalu menunggu health check container `app` (maks. 100 detik). Bila container baru tidak sehat, log-nya ditampilkan dan image `:previous` dijalankan lagi (rollback otomatis); deploy tetap dilaporkan gagal. Migration yang sudah berjalan tidak ikut dibatalkan. Saat start, container `app` menyalin isi `public/` dari image ke volume `app-public` (dipakai bersama nginx) lewat `docker/production/app/sync-public.sh`, karena named volume tidak ikut diperbarui saat image berganti; folder `public/build` diganti utuh sehingga bundle Vite lama terhapus dan symlink `public/storage` tetap ada. Container `app` juga menjalankan migration dan seeder saat start; seeder hanya membuat admin awal bila belum ada user ber-role admin. `scripts/deploy.sh` memakai kunci `.deploy.lock`, jadi dua deploy tidak bisa berjalan bersamaan.
