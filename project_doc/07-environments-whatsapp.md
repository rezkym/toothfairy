# 07 — Lingkungan: WhatsApp service per lingkungan

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana service WhatsApp disiapkan per lingkungan (kunci bersama, database service, scan QR nomor utama dan nomor cabang) |
| Sumber kebenaran | `whatsapp-service/src/server.ts`, `whatsapp-service/src/database.ts`, `whatsapp-service/package.json`, `whatsapp-service/.env.example`, `whatsapp-service/.env.staging.example`, `app/Console/Commands/WhatsappSetupCommand.php`, `docker/mysql/whatsapp-database.sh`, `config/services.php`, `docker-compose.staging.yml` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [07-environments.md](07-environments.md) §Lokal, §Docker staging; [07-environments-env.md](07-environments-env.md); [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md); [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md); [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) |

Berkas tambahan dari [07-environments.md](07-environments.md) (pola pemecahan berkas melewati sekitar 50 KB). Aturan penulisan sama: nilai `.env` tidak pernah ditulis, hanya nama variabel; `[VERIFIKASI]` berarti belum dicek untuk dokumen ini.

## WhatsApp: keadaan kode, kunci bersama, database service, scan QR

**Keadaan kode sekarang** (`whatsapp-service/`):
- Satu program, banyak sesi Baileys: nomor utama `main` dan sesi cabang `branch:<id>`, masing-masing di folder `whatsapp-service/storage/auth/<kunci>/` (izin 700, di-gitignore), mis. `storage/auth/main/` dan `storage/auth/branch:3/`. Sesi yang diputus WhatsApp atau di-reset diarsip di `storage/auth/<kunci>-logged-out-<waktu>/`. Aplikasi mengelola sesi cabang lewat Pengaturan sistem ▸ WhatsApp ([domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.10). Aplikasi memasukkan OTP lewat `POST /internal/messages`. Pengirim antrean (`message-dispatcher.ts`) dijalankan oleh `main()` dan memakai database service yang menyimpan jejak `request_id` meski service dimulai ulang. Kontrak, rute, dan perilaku: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md).
- Konfigurasi dibaca dari env dan divalidasi saat start, sebelum Baileys dimuat: `WHATSAPP_SERVICE_SECRET` kosong, `PORT` di luar 1 sampai 65535, `HOST` berformat salah, variabel database tidak sah (host, port, nama database, akun, atau sandi kosong), atau `WHATSAPP_CALLBACK_URL` kosong atau salah menolak start dengan satu baris log `config_invalid` berisi `error_code` dan kode keluar 1 (`whatsapp-service/src/server.ts:52–86` untuk kunci, port, dan host; `whatsapp-service/src/database.ts:60–90` untuk variabel database; `whatsapp-service/src/callback-config.ts` untuk alamat laporan; diperiksa berurutan di `server.ts:280–305`). Daftar kode galat: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §7 Kode galat & pesan. Bind bawaan `127.0.0.1`, port bawaan 3001; `HOST` dapat diatur (`server.ts:70–84`).
- Perintah `npm --prefix whatsapp-service run start` memuat `whatsapp-service/.env` bila ada (`package.json:6`, `node --env-file-if-exists=.env`).

**Kunci bersama dan sandi database (`app:whatsapp-setup`).** Dijalankan per lingkungan lokal, sebelum menyalakan service: `php artisan app:whatsapp-setup` (`app/Console/Commands/WhatsappSetupCommand.php`, `$signature`).
- Keadaan awal (kunci kosong di kedua berkas): membuat kunci acak 64 karakter heksadesimal dan menuliskan nilai yang sama ke `.env` akar dan `whatsapp-service/.env` (dibuat dari `whatsapp-service/.env.example` bila belum ada), tanpa pernah menampilkan nilainya. Berkas service ditulis dengan izin `0600`, berkas akar mempertahankan izinnya. Bila penulisan berkas kedua gagal, berkas pertama dipulihkan.
- Baris `WHATSAPP_DB_*` dan `WHATSAPP_CALLBACK_URL` yang ada di `whatsapp-service/.env.example` tetapi belum ada di berkas service ditambahkan di akhir berkas (akhiran baris LF atau CRLF mengikuti berkas itu); baris yang sudah ada tidak diubah. Bila `WHATSAPP_DB_PASSWORD` kosong, diisi acak 64 heksadesimal tanpa pernah ditampilkan, dan pesan sukses menyebut skrip database di bawah. `--force` tidak pernah mengganti sandi yang sudah terisi karena akun MySQL sudah memakainya.
- Kunci terisi dan sama di kedua berkas, tanpa `--force`: kunci dan `.env` akar tidak diubah satu byte pun; hanya `whatsapp-service/.env` dilengkapi (baris yang kurang, sandi bila kosong). Ditolak hanya bila tidak ada yang perlu dilengkapi. Kunci terisi hanya di satu berkas atau berbeda ditolak kecuali dengan `--force`, yang mengganti kunci di kedua berkas. Di production perintah meminta konfirmasi (`confirmToProceed`).
- Setelah sukses: nyalakan ulang aplikasi dan service; bila konfigurasi di-cache, jalankan `php artisan config:clear` lebih dulu (perintah hanya memberi petunjuk).
- Perintah hanya bekerja pada `.env` akar dan `whatsapp-service/.env` (lokal). Staging memakai berkas env service sendiri, `whatsapp-service/.env.staging`; berkas itu dibuat lewat langkah di bawah dan di [07-environments-docker-staging.md](07-environments-docker-staging.md) §Menjalankan dari nol, dan perintah ini tidak menyentuhnya.

**Hasil uji koneksi nyata.** Terbukti pada versi Baileys 7.0.1: service mencapai status `needs_pairing`, menghasilkan QR, dan permintaan bertanda tangan dijawab 200; pairing sungguhan dengan ponsel dan OTP ke nomor asli berhasil diuji user di staging. `[VERIFIKASI]` hasil ini berasal dari uji sebelumnya dan belum diperiksa ulang pada commit `52c8d6b`. Pairing dan kirim pesan dengan ponsel nyata tetap UAT manual (bukan test otomatis): [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; test: [domains/12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md). Test otomatis tidak pernah menyambung ke WhatsApp sungguhan.

**Database service per lingkungan.** Service WhatsApp mempunyai antrean dan database sendiri, terpisah dari database aplikasi, di server MySQL yang sama, satu database per lingkungan (lokal, testing, staging, produksi). Idempotensi berbasis `request_id` disimpan di database itu sehingga tahan restart. Sambungan service ke MySQL selalu TLS dengan sertifikat bawaan MySQL (minimal TLS 1.2, sertifikat tidak diperiksa; [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.13): MySQL 8.4 menyalakannya sendiri, jadi tidak ada variabel env atau langkah pasang tambahan di lokal, staging, maupun CI. Akun database service sendiri, dengan hak hanya pada database WhatsApp; kredensialnya hanya di berkas env service: `whatsapp-service/.env` (lokal) atau `whatsapp-service/.env.staging` (staging).

**Langkah pemasangan (sekali per lingkungan, wajib).** Tanpa konfigurasi database yang sah, atau tanpa `WHATSAPP_CALLBACK_URL`, service menolak menyala (`config_invalid`, kode keluar 1), jadi OTP berhenti sampai langkah ini selesai. Bila konfigurasinya sah tetapi database atau akunnya belum dibuat, atau MySQL mati saat service hidup, service tetap menyala tetapi OTP gagal dikirim (peminta melihat teks gagal dengan kontak bantuan) dan antrean mencoba menyambung lagi sendiri (log `queue_database_unavailable`, dengan `error_code` bila ada, mis. `HANDSHAKE_NO_SSL_SUPPORT` bila MySQL tidak menawarkan TLS).

**Urutan memasang aplikasi dan layanan.** Layanan memakai tanda tangan bentuk baru (`timestamp.METODE.jalur.body`) dan hanya punya rute antrean dan sesi; empat rute lama (`send-otp`, `health`, `pairing-qr`, `pairing/reset`) dan tanda tangan bentuk lama sudah tidak ada ([domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.11). Layanan juga bertanya `message.check` ke alamat `WHATSAPP_CALLBACK_URL` yang sama dengan laporan hasil sebelum mengirim pemberitahuan (§4.20). Karena itu:
- **Aplikasi dipasang lebih dulu, layanan sesudahnya**, di lokal maupun staging: `app`, `queue`, dan `scheduler` baru sehat lebih dulu, baru `whatsapp` dibangun dan dinyalakan.
- **Layanan baru dengan aplikasi lama tidak aman.** Aplikasi lama masih memanggil empat rute lama dengan tanda tangan lama, sehingga OTP lupa sandi tidak terkirim dan halaman WhatsApp admin gagal selama jendela itu.
- **`docker compose -f docker-compose.staging.yml up -d --build` untuk seluruh grup sekaligus tidak dipakai** pada staging yang sudah ada: `whatsapp` hanya menunggu `mysql` (`depends_on`), bukan `app`, sehingga ia dapat menyala lebih dulu. Pakai urutan di bagian "Staging yang sudah ada" di bawah.
- Aplikasi baru dengan layanan lama aman untuk sementara: semua rute yang dipanggil aplikasi sudah ada di layanan lama, dan layanan lama mengirim pemberitahuan tanpa pertanyaan `message.check` sampai ia dipasang ulang.
- Tidak ada variabel env baru dan jalur nginx staging tidak berubah (port 8081 hanya melayani `= /internal/whatsapp/events`, jalur yang sama dipakai pertanyaan).
- Proses queue hanya membaca antrean `default` (`--queue=default`). Job `SendPasswordResetOtp` versi lama berada di antrean `otp` dan tidak diambil worker baru. Pada staging yang sudah ada, antrean itu dikosongkan lebih dulu (langkah 2 di bawah); sisa baris tidak dihapus sendiri, melainkan dilaporkan ke user.

*Lokal, laptop baru maupun yang sudah dipakai* (MySQL lokal sudah berjalan, [07-environments.md](07-environments.md) §Lokal):

```bash
npm --prefix whatsapp-service ci --ignore-scripts
php artisan app:whatsapp-setup
docker exec -i --env-file whatsapp-service/.env toothfairy-mysql sh -s -- toothfairy_whatsapp_testing < docker/mysql/whatsapp-database.sh
npm --prefix whatsapp-service run start
```

- Laptop baru: `.env` disalin dari `.env.example` lebih dulu; perintah pertama membuat kunci bersama dan sandi database.
- Laptop lama (kunci sudah terisi dan sama di kedua berkas): perintah pertama tidak mengubah kunci dan `.env` akar, hanya menambah baris `WHATSAPP_DB_*` dan `WHATSAPP_CALLBACK_URL` yang kurang di `whatsapp-service/.env` dan mengisi sandi database yang kosong; layanan yang sedang berjalan tetap memakai kunci lama. Tanpa `--force`.
- Pada ulangan, pesan "Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file …" (`WhatsappSetupCommand.php`, `SECRET_FILLED_MESSAGE`) punya dua arti. Bedakan tanpa menampilkan kunci: `[ "$(grep '^WHATSAPP_SERVICE_SECRET=' .env)" = "$(grep '^WHATSAPP_SERVICE_SECRET=' whatsapp-service/.env)" ] && echo sama || echo berbeda`. Perintah ini hanya dapat dipercaya bila baris `WHATSAPP_SERVICE_SECRET=` ada di awal baris dan hanya satu baris per berkas; bila ada dua baris, ada spasi atau `export` di depannya, atau barisnya tidak ada, hasilnya tidak mewakili keadaan sebenarnya. Pada keadaan itu jangan percaya `sama`; menjalankan `--force` aman dan menyamakan kedua berkas.
  - Hasil `sama` (baris 62, kunci sama di kedua berkas dan tidak ada yang perlu dilengkapi): konfigurasi sudah lengkap. Jangan memakai `--force`: opsi itu mengganti kunci di kedua berkas, sehingga aplikasi dan service yang sedang berjalan harus dinyalakan ulang dan kunci lama tidak berlaku lagi.
  - Hasil `berbeda` (baris 54, kunci terisi tetapi berbeda di kedua berkas atau hanya ada di satu berkas): konfigurasi belum lengkap dan aplikasi serta service akan saling menolak (`401 invalid_signature`), sehingga OTP tidak terkirim dan laporan hasil service ke aplikasi ditolak lalu diulang. Bila kunci service kosong, service tidak menyala (`config_invalid`); bila kunci aplikasi kosong, aplikasi gagal sebelum mengirim (`not_configured`) dan menolak semua laporan service. Jalankan `php artisan app:whatsapp-setup --force`, lalu nyalakan ulang aplikasi dan service (sesuai butir kunci terisi di atas). Perintah pembeda membandingkan baris mentah, jadi beda kutip atau spasi saja juga terbaca `berbeda`; menjalankan `--force` pada keadaan itu tetap aman.
- **Wajib diulang setelah menarik versi ini**, juga bila database sudah dipasang sebelumnya: tanpa baris `WHATSAPP_CALLBACK_URL` service tidak menyala dan OTP berhenti (log `callback_url_invalid`). Bila aplikasi lokal berjalan di port selain 8000, ubah alamatnya di `whatsapp-service/.env`.
- Perintah kedua membuat database `toothfairy_whatsapp` (dari `WHATSAPP_DB_DATABASE`), database testing `toothfairy_whatsapp_testing` (argumen), dan akun `toothfairy_whatsapp` dengan hak hanya pada kedua database itu. Boleh diulang kapan saja; yang sudah ada tidak dihapus, sandi akun disamakan dengan berkas env.

*Staging baru* (dari nol; berkas `.env.staging` dan loop `sed` ada di [07-environments-docker-staging.md](07-environments-docker-staging.md) §Menjalankan dari nol):

```bash
cp whatsapp-service/.env.staging.example whatsapp-service/.env.staging
chmod 600 whatsapp-service/.env.staging
secret=$(sed -n 's/^WHATSAPP_SERVICE_SECRET=//p' .env.staging)   # tidak ditampilkan
sed -i.bak "s|^WHATSAPP_SERVICE_SECRET=.*|WHATSAPP_SERVICE_SECRET=${secret}|; s|^WHATSAPP_DB_PASSWORD=.*|WHATSAPP_DB_PASSWORD=$(openssl rand -hex 32)|" whatsapp-service/.env.staging
rm whatsapp-service/.env.staging.bak; unset secret
docker compose -f docker-compose.staging.yml up -d --wait mysql
docker exec -i --env-file whatsapp-service/.env.staging toothfairy_staging-mysql-1 sh < docker/mysql/whatsapp-database.sh
docker compose -f docker-compose.staging.yml up -d --build
```

*Staging yang sudah ada* (sedang berjalan dengan versi lama): `whatsapp-service/.env.staging` dibuat **sebelum** versi baru ditarik atau dibangun, tetapi `cp whatsapp-service/.env.staging.example …` tidak bisa dipakai di sini karena contoh itu baru ada di folder setelah versi baru ditarik. Contohnya diambil dari versi yang akan dipasang tanpa menariknya (`<branch yang dipasang>` diganti nama branch atau tag yang akan dipasang di staging):

```bash
git fetch origin
git show origin/<branch yang dipasang>:whatsapp-service/.env.staging.example > whatsapp-service/.env.staging
chmod 600 whatsapp-service/.env.staging
secret=$(sed -n 's/^WHATSAPP_SERVICE_SECRET=//p' .env.staging)   # tidak ditampilkan
sed -i.bak "s|^WHATSAPP_SERVICE_SECRET=.*|WHATSAPP_SERVICE_SECRET=${secret}|; s|^WHATSAPP_DB_PASSWORD=.*|WHATSAPP_DB_PASSWORD=$(openssl rand -hex 32)|" whatsapp-service/.env.staging
rm whatsapp-service/.env.staging.bak; unset secret
git pull --ff-only origin <branch yang dipasang>
docker compose -f docker-compose.staging.yml up -d --wait mysql
docker exec -i --env-file whatsapp-service/.env.staging toothfairy_staging-mysql-1 sh < docker/mysql/whatsapp-database.sh
```

Lalu pasang dengan urutan ini (jangan `up -d --build` untuk seluruh grup):

1. Hentikan pembuat job baru dan beri tahu pemakai staging agar tidak memakai Lupa password beberapa menit: `docker compose -f docker-compose.staging.yml stop scheduler`.
2. Kosongkan antrean `otp`: biarkan `queue` lama berjalan dan periksa jumlah job per antrean sampai antrean `otp` bernilai 0 (paling lama sekitar satu menit karena jeda coba ulang 10 dan 30 detik): `docker compose -f docker-compose.staging.yml exec -T app php artisan tinker --execute="echo DB::table('jobs')->selectRaw('queue, count(*) as total')->groupBy('queue')->get()->toJson();"`. `[VERIFIKASI]` perintah ini belum dijalankan. Setelah itu `docker compose -f docker-compose.staging.yml stop queue`.
3. Bangun image: `docker compose -f docker-compose.staging.yml build app web queue scheduler whatsapp`.
4. Aplikasi dulu: `docker compose -f docker-compose.staging.yml up -d --wait app web queue scheduler` (perintah ini tidak menyebut `whatsapp`). `app` menjalankan migrasi saat menyala; periksa dengan `… exec -T app php artisan migrate:status` bahwa tidak ada migrasi berstatus Pending.
5. Layanan sesudahnya: `docker compose -f docker-compose.staging.yml up -d --wait whatsapp`. Periksa log `whatsapp`: tidak ada `config_invalid`, `callback_url_invalid`, atau `session_migration_failed`.
6. Periksa jumlah job per antrean sekali lagi dengan perintah langkah 2: antrean `otp` harus 0. Bila masih ada baris, laporkan ke user dan jangan dihapus sendiri.

**Mundur dari versi ini.** Hentikan `whatsapp` lebih dulu, lalu `scheduler` dan `queue`. Sebelum mundur, periksa job `SendAppointmentWhatsapp` di tabel `jobs` dan pemberitahuan yang masih menunggu di antrean layanan: versi lama tidak mengenal kelas job itu dan layanan lama mengirim pemberitahuan tanpa pertanyaan `message.check`, jadi keputusan atas pesan itu dinaikkan ke user. Kembalikan commit lama, bangun ulang, lalu nyalakan `app web queue scheduler` dan `whatsapp` dengan urutan yang sama seperti memasang. **`php artisan migrate:rollback` tidak dipakai untuk mundur**: kode lama tidak membaca tabel, kolom, dan indeks baru, dan `down()` migrasinya menghapus tabel `appointment_whatsapp_messages` yang disimpan selamanya ([domains/09-notifications/data.md](domains/09-notifications/data.md) §1.2). Format folder sesi WhatsApp tidak berubah, jadi tidak ada yang dipindah. Pemulihan dari cadangan database hanya atas izin user.

- `WHATSAPP_CALLBACK_URL` ikut dari berkas contoh, untuk staging baru maupun yang sudah ada. Bila `whatsapp-service/.env.staging` sudah dibuat dari contoh versi sebelumnya, jangan membuatnya ulang (sandi database akan berganti); tambahkan satu baris `WHATSAPP_CALLBACK_URL=http://web:8081/internal/whatsapp/events` **sebelum** langkah memasang di atas (untuk staging baru: sebelum `up -d --build`). Terlewat: container `whatsapp` berhenti dengan `callback_url_invalid` dan OTP tidak terkirim.
- Alamat `web:8081` hanya untuk `docker-compose.staging.yml` di repo ini; lingkungan lain mengatur alamatnya sendiri. Penerimanya di aplikasi sudah dipasang (`POST /internal/whatsapp/events`, [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §1); bila aplikasi tidak menjawab 2xx (mati, kunci beda, atau alamat salah), laporan dicoba lagi sampai paling lama tiap 5 menit dan dicatat `final_report` tanpa mengganggu pengiriman.
- Kunci bersama disalin dari `.env.staging` yang ada, tanpa ditampilkan. Jangan jalankan `set -x` atau `echo` pada baris yang memuat nilai kunci atau sandi.
- Berkas baru tidak terlihat oleh `git status` karena `.env.staging` (tanpa garis miring di awal) di-gitignore di folder mana pun (`.gitignore` baris 51), sehingga `git pull --ff-only` tetap berjalan. Dibuktikan di salinan sementara pada commit `222a911a` (sebelum contoh ada): `git show` membuat berkas berizin `0600`, `git status --short` kosong, dan `git pull --ff-only` ke versi baru berhasil dengan berkas itu tetap ada dan tetap tidak terlihat.
- Perintah `docker exec` jalan di MySQL staging yang sudah berjalan; skrip membaca sandi root dari `DB_ROOT_PASSWORD` di container itu.
- Alasan urutan: setelah versi baru ditarik, `docker-compose.staging.yml` mensyaratkan `whatsapp-service/.env.staging`. Dibuktikan di salinan sementara compose tanpa berkas itu: `docker compose -f docker-compose.staging.yml config --quiet` gagal untuk seluruh grup dengan `env file …/whatsapp-service/.env.staging not found: stat …: no such file or directory`, tanpa menyebut service tertentu. `[VERIFIKASI]` hanya perintah `config` yang dicoba; perintah lain (`ps`, `down`, `up`) tidak dijalankan.
- Container `whatsapp` staging tidak menerima `DB_PASSWORD`, `DB_ROOT_PASSWORD`, dan variabel `.env.staging` lain; hanya isi `whatsapp-service/.env.staging` ditambah `HOST` dan `PORT` dari compose (alasan di [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md)). Container itu menunggu MySQL sehat (`depends_on`).
- Kunci bersama disalin tanpa ditampilkan dan harus sama di `.env.staging` (dibaca `app`, `queue`, `scheduler`) dan `whatsapp-service/.env.staging`; bila kunci di `.env.staging` diganti, salin ulang ke berkas service dan nyalakan ulang kedua sisi. Berkas `whatsapp-service/.env.staging` diberi izin `0600`; `app:whatsapp-setup` tidak menyentuhnya.
- Nilai sandi database service dan sandi root tidak ditulis di dokumen dan tidak ditampilkan. Skrip hanya menerima sandi huruf dan angka (hasil `openssl rand -hex 32` sudah memenuhi), nama database dan akun huruf, angka, garis bawah; selain itu berhenti dengan pesan tanpa menampilkan nilainya.

**Folder sesi per kunci dan pemindahan otomatis.** Versi yang memegang banyak sesi menyimpan sesi nomor utama di `storage/auth/main/`. Sesi versi lama (berkas langsung di `storage/auth/`, lokal di `whatsapp-service/storage/auth/`, staging di volume `toothfairy_staging-whatsapp-auth`) dipindah otomatis ke `storage/auth/main/` saat service mulai, sebelum koneksi dibuka, jadi nomor utama yang sudah tersambung tetap tersambung tanpa scan QR. Tidak ada langkah manual.
- Hanya berkas `.json` di akar `storage/auth/` yang dipindah, `creds.json` paling akhir; folder dan berkas lain tidak disentuh, tidak ada yang dihapus. Bila service terhenti di tengah, pemindahan dilanjutkan saat mulai berikutnya.
- Bila nama berkas yang sama sudah ada di `main/` dan di akar, atau pemindahan gagal (mis. izin folder), service menolak menyala dengan log `session_migration_failed` dan kode keluar 1, tanpa mengubah berkas lagi. Periksa kedua folder dan pindahkan secara manual saat service berhenti.
- Bila `creds.json` ada di akar dan di `main/`, `main/` yang dipakai; berkas di akar dibiarkan dan dicatat `legacy_session_ignored`.
- **Jangan menghapus folder sesi atau volume sesi.** Pesan cabang yang menunggu, yang folder sesinya hilang, ditutup gagal (`session_deleted`) dan tidak pindah ke nomor utama; nomor itu juga harus scan ulang.

**Kembali ke versi lama (satu sesi).** Versi lama membaca sesi langsung di `storage/auth/`. Saat service **berhenti**, pindahkan isi `main/` ke `storage/auth/` lebih dulu, baru jalankan versi lama; tanpa langkah ini versi lama tidak menemukan sesi dan meminta scan QR baru. Sesi cabang (`branch:<id>/`) tidak dipakai versi lama dan dibiarkan.

```bash
# lokal (service dihentikan dulu, Ctrl+C di terminal service)
mv whatsapp-service/storage/auth/main/*.json whatsapp-service/storage/auth/ && rmdir whatsapp-service/storage/auth/main
# staging
docker compose -f docker-compose.staging.yml stop whatsapp
docker compose -f docker-compose.staging.yml run --rm --no-deps --entrypoint sh whatsapp -c 'cd /app/storage/auth && mv main/*.json . && rmdir main'
```

`[VERIFIKASI]` perintah kembali ke versi lama belum dicoba pada sesi sungguhan, lokal maupun staging.

**Keadaan database dan variabel.**
- **Keadaan kode sekarang:** proses service membuat pool, tabel antrean (`ensureSchema`), pengirim antrean, dan pengirim laporan saat menyala, dan menutupnya saat berhenti (`server.ts:280–428`); kode antrean dan skemanya teruji (`mysql2` 3.26.6, hanya di `whatsapp-service/`). Aplikasi memakai antrean ini untuk OTP lupa sandi.
- Variabel: `WHATSAPP_DB_HOST`, `WHATSAPP_DB_PORT`, `WHATSAPP_DB_DATABASE`, `WHATSAPP_DB_USERNAME`, `WHATSAPP_DB_PASSWORD`. Nama: database `toothfairy_whatsapp` (lokal), `toothfairy_whatsapp_testing` (test), `toothfairy_whatsapp_staging` (staging), akun `toothfairy_whatsapp`; produksi ditetapkan saat produksi disiapkan. Contoh: `whatsapp-service/.env.example` (lokal) dan `whatsapp-service/.env.staging.example` (staging, host `mysql`). Tabel dibuat service sendiri saat tersambung, bukan migrasi Laravel.
- Berkas init `docker/mysql/init/` hanya jalan saat volume kosong, jadi database dan akun WhatsApp dibuat satu skrip manual yang aman diulang, `docker/mysql/whatsapp-database.sh`. Di staging dan produksi database itu ikut cadangan database biasa (isinya pesan aktif, jejak idempotensi, status laporan, dan nomor tujuan yang tetap tersimpan setelah pesan selesai; isi pesan yang sudah selesai kosong).
- Test service butuh database testing itu. Di CI job `cek` menyediakannya ([07-environments-ci.md](07-environments-ci.md) §Job); di lokal dibuat dengan skrip di atas dan variabelnya diisi di `whatsapp-service/.env`.

**Panduan scan QR (langkah tingkat lingkungan).** Perilaku halaman dan hak akses dimiliki [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) dan [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md).
1. Pastikan layanan berjalan dan kunci bersama sama di kedua sisi. Buka Pengaturan sistem ▸ WhatsApp. Tombol “Scan QR” tersedia saat status “Perlu scan QR” (`WhatsappConnectionController.php:121-134`).
2. **Nomor utama aplikasi (OTP).** Superadmin memilih “Scan QR” pada baris “Nomor utama (OTP)” lalu memindai kode dengan fitur Perangkat tertaut di ponsel nomor utama.
3. **Nomor cabang.** Admin cabang atau Superadmin memilih “Hubungkan” bila status “Belum diatur”, atau “Scan QR” bila status “Perlu scan QR”. Pindai dengan ponsel cabang dan pilih “Muat ulang” untuk memeriksa sambungan.
4. Sesi tiap lingkungan berdiri sendiri: lokal di `whatsapp-service/storage/auth/<kunci>/`, staging di volume `toothfairy_staging-whatsapp-auth`. Sesi lokal tidak dibawa ke staging; staging dan produksi perlu scan sendiri.
5. Sesi disimpan lokal tanpa cadangan. Bila folder atau volume sesi hilang, scan ulang. Tidak ada panduan darurat bila nomor diblokir, dan tidak ada daftar nomor yang diizinkan di laptop (risiko akun tidak resmi diterima).
