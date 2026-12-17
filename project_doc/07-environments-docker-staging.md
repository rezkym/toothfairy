# 07 — Lingkungan: Docker staging

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa isi grup Docker staging, cara menjalankannya dari nol, dan apa bedanya dengan production |
| Sumber kebenaran | `docker-compose.staging.yml`, `docker/staging/` (`app.Dockerfile`, `entrypoint.sh`, `nginx.conf`, `php.ini`), `whatsapp-service/Dockerfile`, `whatsapp-service/.env.staging.example`, `docker/mysql/whatsapp-database.sh`, `.dockerignore`, `app/Providers/AppServiceProvider.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [07-environments.md](07-environments.md) §Lokal, §Produksi (sebelum data nyata); [07-environments-env.md](07-environments-env.md); [07-environments-whatsapp.md](07-environments-whatsapp.md); [04-security-privacy.md](04-security-privacy.md) §Secret |

Berkas tambahan dari [07-environments.md](07-environments.md) (pola pemecahan berkas melewati sekitar 50 KB). Aturan penulisan sama: nilai `.env` tidak pernah ditulis, hanya nama variabel; `[VERIFIKASI]` berarti belum dicek untuk dokumen ini.

## Docker staging

Satu grup Compose `toothfairy_staging` (`name: toothfairy_staging`, `docker-compose.staging.yml:4`) di laptop, berdampingan dengan development. `docker-compose.yml` dan `toothfairy-mysql` tidak berubah. Mode mirip produksi: `APP_ENV=staging`, `APP_DEBUG=false`, tanpa HTTPS (HTTP hanya untuk akses lokal, NFR-10). Staging memakai database, volume, dan port sendiri.

### Container

| Container | Isi | Port laptop |
|---|---|---|
| `mysql` | `mysql:8.4`, `utf8mb4`, volume `toothfairy_staging-mysql-data`; kredensial dari `DB_*` di `.env.staging` yang dipetakan ke `MYSQL_*` oleh entrypoint compose (`:21–26`) | `127.0.0.1:3307` |
| `app` | PHP-FPM (`php:8.5-fpm`), berjalan sebagai `www-data`; menunggu MySQL sehat, lalu entrypoint menjalankan `migrate --force`, `config:cache`, `route:cache`, `view:cache`; sehat setelah selesai dan PHP-FPM menerima koneksi di port 9000 | tidak dibuka |
| `web` | nginx 1.29-alpine; melayani `public/` dan meneruskan PHP ke `app:9000`; healthcheck `GET /up` | `127.0.0.1:8080` |
| `queue` | image `app`; `php artisan queue:work --queue=otp,default` | tidak dibuka |
| `scheduler` | image `app`; `php artisan schedule:work` | tidak dibuka |
| `whatsapp` | `node:24-slim`; `npm ci --omit=dev --ignore-scripts`; env dari `whatsapp-service/.env.staging` (bukan `.env.staging`), `HOST` dan `PORT` di compose; menunggu `mysql` sehat; volume sesi; healthcheck koneksi TCP ke port service | tidak dibuka |

- `queue` dan `scheduler` menunggu `app` sehat (migrasi selesai) agar tidak berebut migrasi. Hanya proses `php-fpm` yang menjalankan migrasi dan cache (`docker/staging/entrypoint.sh:7–14`).
- Volume bernama: `toothfairy_staging-mysql-data`, `toothfairy_staging-storage-app` (berisi disk privat `medical`, `storage/app/private/medical`), `toothfairy_staging-storage-logs`, `toothfairy_staging-whatsapp-auth` (`docker-compose.staging.yml:126–134`). Aplikasi tidak memakai disk `public` (`storage:link` tidak diperlukan).
- Tanpa interpolasi `${...}` di `docker-compose.staging.yml`: semua nilai dari `.env.staging` lewat `env_file`, supaya `.env` development tidak terbaca tanpa sengaja. Pengecualian tunggal: container `whatsapp` memakai `env_file` `whatsapp-service/.env.staging` (`:104`), bukan `.env.staging`, supaya layanan yang tersambung ke internet tidak memegang sandi database aplikasi dan sandi root MySQL; `HOST` dan `PORT` tetap di blok `environment` compose (`:108–111`). Berkas itu wajib ada: tanpa itu `docker compose -f docker-compose.staging.yml config --quiet` gagal untuk seluruh grup. Langkah membuatnya: [07-environments-whatsapp.md](07-environments-whatsapp.md) §Langkah pemasangan.
- `HOST=0.0.0.0` di container `whatsapp` agar `app`, `queue`, dan `scheduler` dapat memanggil service `whatsapp` di port `PORT` dari compose (`docker-compose.staging.yml:108–111`); port itu tidak dipublikasikan ke laptop. Kontrak HMAC tidak berubah oleh nilai `HOST`.
- Image `app` memasang paket Composer termasuk dev (`app.Dockerfile:18–28`), karena seeder demo memakai Faker.

### Berkas dan isi image

| Berkas | Isi |
|---|---|
| `docker-compose.staging.yml` | grup, container, volume (di atas) |
| `docker/staging/app.Dockerfile` | stage `php-base`, `vendor`, `assets`, target `app` dan `web` |
| `docker/staging/entrypoint.sh` | migrasi dan cache (hanya proses `php-fpm`) |
| `docker/staging/php.ini` | `upload_max_filesize` dan `post_max_size` 12M (lampiran maksimum 10 MB, NFR-13, aturan aplikasi 10240 KB di `config/clinic.php:62`), `memory_limit` 256M, `expose_php` Off, opcache aktif tanpa cek waktu berkas |
| `docker/staging/nginx.conf` | `client_max_body_size 12m`; `resolver 127.0.0.11 valid=10s ipv6=off` dan `set $php_upstream app:9000` agar alamat `app` ditanyakan ulang bila container dibuat ulang; buffer FastCGI 32k dan 16×16k karena header `Link` preload aset Vite lebih besar dari buffer bawaan; `set_real_ip_from 172.16.0.0/12`, `real_ip_header X-Forwarded-For`, dan `real_ip_recursive on` memulihkan alamat asli pengunjung dari jaringan Docker (port `web` hanya di `127.0.0.1`), sehingga PHP-FPM menerima `REMOTE_ADDR` yang benar dan `TRUSTED_PROXIES` staging kosong ([04-security-privacy.md](04-security-privacy.md#alamat-asli-pengunjung)); tidak ada header keamanan di nginx. Jalur antar-layanan: di server port 80 jalur `/internal/` dan `/index.php/…` dijawab 404 (`/index.php/` ikut ditutup karena Laravel membaca jalur setelah nama skrip, sehingga `/internal/` dapat dicapai lewat alamat itu); server kedua di port 8081 hanya meneruskan `= /internal/whatsapp/events` ke PHP-FPM dengan jalur dan query mentah (ikut ditandatangani) dan menjawab 404 untuk jalur lain, memakai `resolver` dan `set $php_upstream` yang sama. Port 8081 tidak ada di `ports` compose, jadi hanya container sejaringan yang menjangkaunya (`web:8081`). Syarat: port `web` staging wajib tetap terikat ke `127.0.0.1`; bila dibuka ke jaringan lain, `set_real_ip_from` di `docker/staging/nginx.conf` wajib dipersempit ke alamat perantara |
| `whatsapp-service/Dockerfile` | `node:24-slim`, `storage/auth` izin 700 milik `node`, `CMD node src/server.ts` |
| `.dockerignore` | konteks build tanpa rahasia (`.env`, `.env.*`), `node_modules`, `vendor`, `storage/*`, `tests`, `reference/`, `project_doc` |

Ekstensi PHP image (`docker-php-ext-install`, `app.Dockerfile:12–16`): `pdo_mysql` (koneksi MySQL); `zip`, `gd`, `exif` (paket non-dev: ekspor Excel/PhpSpreadsheet, dompdf, medialibrary; `composer check-platform-reqs --no-dev`); `intl`, `bcmath` (disarankan paket Laravel/Carbon); `pcntl` (sinyal berhenti halus untuk `queue:work`); `sockets` (paket dev `pest-plugin-browser` ikut terpasang). OPcache tidak dipasang karena sejak PHP 8.5 menjadi bagian inti.

### Menjalankan dari nol

```bash
cp .env.staging.example .env.staging           # berkas ini di-gitignore
# isi rahasia acak tanpa menampilkannya (nilai langsung ditulis ke berkas):
for key in DB_PASSWORD DB_ROOT_PASSWORD WHATSAPP_SERVICE_SECRET; do
  sed -i.bak "s|^${key}=.*|${key}=$(openssl rand -hex 32)|" .env.staging
done
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env.staging
rm .env.staging.bak
# berkas env container whatsapp: kunci bersama disalin tanpa ditampilkan, sandi database service acak
cp whatsapp-service/.env.staging.example whatsapp-service/.env.staging   # di-gitignore
chmod 600 whatsapp-service/.env.staging
secret=$(sed -n 's/^WHATSAPP_SERVICE_SECRET=//p' .env.staging)
sed -i.bak "s|^WHATSAPP_SERVICE_SECRET=.*|WHATSAPP_SERVICE_SECRET=${secret}|; s|^WHATSAPP_DB_PASSWORD=.*|WHATSAPP_DB_PASSWORD=$(openssl rand -hex 32)|" whatsapp-service/.env.staging
rm whatsapp-service/.env.staging.bak; unset secret
# database dan akun service WhatsApp dibuat sebelum service menyala
docker compose -f docker-compose.staging.yml up -d --wait mysql
docker exec -i --env-file whatsapp-service/.env.staging toothfairy_staging-mysql-1 sh < docker/mysql/whatsapp-database.sh
docker compose -f docker-compose.staging.yml up -d --build
docker compose -f docker-compose.staging.yml ps                # semua running, yang punya healthcheck "healthy"
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --force
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --class=NearNowScheduleSeeder --force
```

- Alamat <http://localhost:8080>; akun demo dari `DemoDataSeeder` (sandi awal dipakai bersama; lihat [04-security-privacy.md](04-security-privacy.md)). MySQL staging dari laptop: `127.0.0.1:3307`.
- Log: `docker compose -f docker-compose.staging.yml logs -f <app|web|queue|scheduler|whatsapp|mysql>`; log aplikasi juga di volume `storage/logs` (`… exec app tail -f storage/logs/laravel.log`).
- Matikan tanpa menghapus data: `… down`. Hapus juga semua data staging (volume): `… down -v`.
- Staging yang sudah ada: urutan dan perintahnya hanya ditulis di [07-environments-whatsapp.md](07-environments-whatsapp.md) §Langkah pemasangan, tidak diulang di sini. Yang perlu diingat: `whatsapp-service/.env.staging` (berizin `0600`) harus ada sebelum perintah `docker compose` apa pun untuk grup ini; tanpa berkas itu perintahnya gagal.
- WhatsApp staging belum terhubung sampai sesi di-scan: lihat "Panduan scan QR" di [07-environments-whatsapp.md](07-environments-whatsapp.md).
- Isi ulang database staging (aturan disetujui, lihat "Isi ulang database" di [07-environments.md](07-environments.md) §Lokal, "Seeder per lingkungan"): `… down -v`, `up -d --build`, lalu dua perintah `db:seed` di atas.

### Beda staging dan production

Penjaga perilaku di `AppServiceProvider.php:96–103`:
- `DB::prohibitDestructiveCommands` aktif hanya di production; di staging (dan lokal) data demo boleh dikosongkan dan diisi ulang.
- `Model::preventLazyLoading` aktif di semua mode selain production, jadi menyala di staging dan lokal.
- Aturan kata sandi sama di semua mode (`AppServiceProvider.php:103`); isinya: [04-security-privacy.md](04-security-privacy.md) §Auth.
- Seeder demo berjalan di staging, tidak di production ([07-environments.md](07-environments.md) §Lokal, "Seeder per lingkungan").

### Variabel `.env.staging`

Grup staging memakai berkas sendiri `.env.staging` (di-gitignore); contoh tanpa rahasia: `.env.staging.example` (di-commit), bukan `.env` development. Yang diubah dibanding lokal (nama variabel): `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY`, `DB_HOST`, `DB_PORT` (nama service `mysql` di jaringan grup; port laptop 3307 hanya untuk alat di luar Docker), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `WHATSAPP_SERVICE_URL` (alamat container `whatsapp`), `WHATSAPP_SERVICE_SECRET` (satu nilai untuk `app`, `queue`, `scheduler`, dan `whatsapp`; container `whatsapp` membacanya dari salinan di `whatsapp-service/.env.staging`, bukan dari `.env.staging`), `LOG_STACK` (log ke berkas dan ke stderr agar terlihat di `docker compose logs`), dan `LOG_LEVEL`. Variabel container `whatsapp` ada di berkas terpisah `whatsapp-service/.env.staging` (contoh: `whatsapp-service/.env.staging.example`): kunci bersama, `WHATSAPP_DB_*`, dan `WHATSAPP_CALLBACK_URL` (alamat `web:8081` hanya untuk compose staging di repo ini; penerimanya di aplikasi sudah ada). Variabel lain mengikuti `.env.example`. `[VERIFIKASI]` daftar ini disusun dari compose dan temuan; `.env.staging.example` tidak dibuka untuk dokumen ini. Tabel lengkap: [07-environments-env.md](07-environments-env.md).
