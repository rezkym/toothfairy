# Arsitektur: keputusan & alasan

| Kunci | Isi |
|---|---|
| Tujuan | Keputusan yang mendasari susunan dan aturan arsitektur beserta alasan satu kalimat. |
| Sumber kebenaran | Sama dengan [02-architecture.md](02-architecture.md) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [02-architecture.md](02-architecture.md) (induk), [03-data-model.md](03-data-model.md), [04-security-privacy.md](04-security-privacy.md), [07-environments.md](07-environments.md) |

## Keputusan & alasan

Format: `D-xx — alasan`. "Alasan tidak tertulis" berarti sumber keputusan tidak menyebut alasan.

**Struktur dan lapisan**

- D-05 — Laravel di akar repo bersama `whatsapp-service/`, dokumen, referensi, dan Docker Compose; alasan tidak tertulis.
- DL-03 — Controller → FormRequest → Policy → Action tanpa Repository atau Service generik, untuk menghindari kompleksitas dan memudahkan membaca kode.
- DL-21 — Route dipecah per area (`web.php`, `staff.php`, `admin.php`, `polling.php`) dan Controller per area Patient, Staff, Admin, Polling, agar mudah dinavigasi.
- DL-32 — Data ke frontend wajib lewat API Resource (whitelist) agar kolom sensitif seperti `internal_note` tidak bocor.
- D-36 (butir 6g) — Angka aturan bisnis dipusatkan di `config/clinic.php`; alasan tidak tertulis.
- D-06 — MySQL 8.4 LTS di Docker (container `toothfairy-mysql`); alasan tidak tertulis. Pilihan test: D-04 (Pest) dan D-07 (Pest Browser untuk E2E); alasan tidak tertulis. D-37 menambah alat test komponen frontend (Vitest dengan React Testing Library, dijalankan lewat `vp test`); alasan tidak tertulis.
- PRD §8.1 — Arsitektur memakai Inertia, Laravel Queue, dan Scheduler (bukan SPA terpisah); alasan tidak tertulis.

**Stack dan paket**

- DL-29 — TypeScript mengikuti versi kit (`^5.7.2`), tidak naik ke TS 7, untuk menjaga kompatibilitas tooling kit.
- D-265 — Delapan daftar awal memakai Data Table TanStack; alasan tidak tertulis. D-285 memperluasnya menjadi pola bersama untuk tabel daftar (pengecualian Laporan dan Keluarga ada di [design/04-components/04-data-table](design/04-components/04-data-table.md)); alasan tidak tertulis.
- D-286 — Paginasi manual bawaan TanStack, parameter `per_page`, pilihan `10/20/25/30/40/50` dengan bawaan 10; alasan tidak tertulis.
- D-287 — Pencarian mengirim kata kunci setelah 300 ms, Enter mengirim segera, tombol Cari dihapus; alasan tidak tertulis.
- D-293 — Pemilih tanggal memakai `react-day-picker` dan `@radix-ui/react-popover`; alasan tidak tertulis.
- D-316 dan D-381 — Drag kalender memakai `@dnd-kit/core` 6.3.1; `@dnd-kit/sortable` 10.0.0 dan `@dnd-kit/utilities` 3.2.2 disahkan untuk mode Atur urutan; alasan tidak tertulis.
- DL-46 — Plus Jakarta Sans di-host sendiri lewat Fontsource (geometris, mudah dibaca, tanpa permintaan ke pihak ketiga).
- DL-48 — Toast Sonner: empat jenis, paling banyak tiga, kanan atas, tombol tutup, galat persisten; memenuhi permintaan toast lebih jelas tanpa paket tambahan.
- DL-40 — Lazy loading dicegah di non-produksi dan `CarbonImmutable` jadi bawaan, untuk mendeteksi N+1 sejak dini dan mencegah mutasi waktu tak sengaja.
- D-394 — Staging masih mengizinkan pengisian ulang database demo dan mengaktifkan deteksi lazy loading; alasan tidak tertulis.
- D-396 — Baileys dipatok tepat pada 7.0.1, karena versi WhatsApp Web bawaan pada versi Baileys yang lebih rendah terlalu tua dan menyebabkan penolakan 405.
- D-195 — Service WhatsApp: `package.json` bernama `toothfairy-whatsapp-service`, `private`, `type: module`, `engines.node >=24`, skrip `start` memakai `node --env-file-if-exists=.env src/server.ts` (tanpa `dotenv`); TypeScript dijalankan lewat type stripping Node dengan impor relatif berekstensi; alasan tidak tertulis.
- DL-22 — Service TypeScript berjalan langsung di Node 24 dan memakai `node:http`, tanpa build dan framework tambahan.
- D-36 (butir 6f) — Service memakai tipe Node untuk pengembangan dan `qrcode` untuk gambar QR pairing; alasan tidak tertulis.
- D-483 — Paket npm penyambung MySQL untuk service WhatsApp disetujui (nama paket `mysql2` ditetapkan D-704; versi 3.26.6 dipin tepat); user memilih memberi service database sendiri.

**Polling dan flash**

- DL-33 — Polling memakai route web `/polling` dengan 120 permintaan per menit per pengguna, karena awalan `/api` lazim dipakai untuk API token stateless.
- DL-43 — Jadwal dan sisa kuota boleh dilihat tanpa login lewat ringkasan sesi publik (tanpa data pasien), agar calon pasien melihat ketersediaan sebelum login.
- D-811 — Hasil kirim Kode OTP menjadi pengecualian kedua polling tanpa login, hanya untuk tamu dan hanya membaca sesi pemulihan pemanggil sendiri (menulis hasil kirim yang sudah pasti ke sesi itu diubah D-820). Alasan: keputusan user 18 Des 2026; syarat lengkap di [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md).
- D-452 — Ringkasan sesi publik hanya membaca; Terlambat ditandai scheduler tiap menit dan halaman berlogin. Alasan: GET anonim tidak boleh menulis data dan tiap permintaan tamu tidak boleh menahan kunci sesi yang dipakai petugas.
- D-155 (butir 3) — Limiter `polling` satu bucket bersama untuk semua endpoint dan sesi: `user:{id}` untuk login, `ip:{IP}` untuk tamu; alasan tidak tertulis.
- D-157 (butir 1) — Bentuk hook `usePolling` seperti di bagian Polling, dengan dua konstanta interval; alasan tidak tertulis.
- D-157 (butir 2) — Tanpa opsi `getVersion`: pembaca versi bawaan `queue_version` lalu `session.queue_version`; respons berversi lebih kecil diabaikan.
- D-157 (butir 3) — `fetch` memakai `redirect: 'manual'` agar pengalihan gerbang tidak diikuti dan HTML tidak diunduh tiap interval; header dan opsi lain alasan tidak tertulis.
- D-157 (butir 4) — Dihitung gagal: jaringan, non-2xx, bukan JSON, 429 (tick ditunda sampai `Retry-After`); alasan tidak tertulis.
- D-157 (butir 5) — `setInterval` dengan penjaga request berjalan dan `visibilitychange` (berhenti saat tab tersembunyi, fetch sekali saat terlihat); alasan tidak tertulis.
- D-157 (butir 6) — Teks tampilan keadaan polling mengikuti dokumen desain ([design/05-ux-writing](design/05-ux-writing.md)); alasan tidak tertulis.
- D-157 (butir 7) — `FreshnessIndicator` menurunkan keadaan dari `lastUpdatedAt` dan `isStale` tanpa `isLoading`; alasan tidak tertulis.
- D-159 (butir 1) — Prop `notifications` memakai `Inertia::optional(callable)` (inertia-laravel 3.7.0, `OptionalProp implements IgnoreFirstLoad`), bukan closure biasa atau defer, agar tidak dievaluasi pada pemuatan biasa.
- D-160 (butir 4) — Angka lonceng dari polling 10 detik ditambah flash `unread_count` lewat callback per-visit `onFlash` (tanpa `router.on` global); alasan tidak tertulis.
- D-166 — `KeepFlashDataOnPolling` melindungi flash galat dan toast sampai redirect selesai, karena tick polling dapat memakai flash lebih awal sehingga Inertia menganggap aksi yang gagal berhasil.
- D-316 (butir 7) — Reload kalender dijeda selama drag atau dialog terkait terbuka; alasan tidak tertulis.
- D-245 — Halaman galat Inertia berbahasa Indonesia untuk 403, 404, 419, 500, 503; hanya status, judul, kalimat yang dikirim (netral, tanpa detail teknis); alasan tidak tertulis.
- D-444 — Aturan umum 403 untuk tanpa izin dan 404 untuk di luar lingkup (mengikuti pola Policy dan praktik OWASP); aplikasi tidak diubah.

**Scheduler dan queue**

- DL-56 — Scheduler didaftarkan lewat `DevCommands::artisan('schedule:work', 'scheduler')` di `AppServiceProvider::boot()`, karena proses `artisan dev` tidak selesai sehingga penambahan perintah sesudahnya tidak cocok.
- DL-56 — Antrean `otp` dibaca lebih awal dari `default` pada proses queue lokal dan staging, agar OTP tidak menunggu pekerjaan lain; nama proses `queue` menimpa proses bawaan framework; diganti D-570.
- D-478 — Coba ulang OTP berpindah ke service (langsung, +5, +15 detik); jeda kirim ulang bertahap 30, 60, 120 detik; alasan: hasil kirim nyata harus tampil ke pasien dengan respons seragam.
- D-483 — Service WhatsApp memiliki antrean dan database sendiri, idempotensi `request_id` di database, jeda per nomor, OTP didahulukan, callback HMAC ke Laravel; keputusan user ("pilih nomor 2 dan bisa buat database baru"). Retry OTP bukan aturan Job Laravel.
- D-481 — Satu program Node banyak sesi: nomor utama aplikasi (OTP) dan nomor per cabang (pemberitahuan); permintaan user agar tiap cabang dapat mengatur nomornya sendiri.
- D-453 — Pemberitahuan WhatsApp untuk perubahan pendaftaran (disetujui, ditolak, dipindah, dibatalkan, Tidak Hadir); permintaan user agar semua perubahan status pendaftaran sampai ke WhatsApp pasien. Rincian di [09-notifications/spec](domains/09-notifications/spec.md).
- D-488 — Toleransi terlambat tidak diberi angka tetap; user meminta sesi diskusi terpisah karena kondisi lapangan sangat bervariasi.

**Pengembangan dan sesi**

- D-508 — Tidak ada migrasi atau laporan data lama; database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan semua seeder wajib patuh aturan baru, karena masih tahap pengembangan tanpa data produksi (kata user: aturan baru tidak hanya mencegah kasus baru, data dapat disesuaikan kembali).
- D-510 — Risiko tulis ulang sesi login database pada permintaan paralel dicatat sebagai [OQ-111](09-open-items.md#oq-111) dan diukur dulu sebelum diputuskan, karena belum diketahui seberapa sering terjadi dan data medis tidak terdampak.

**Zona waktu, log, dan gerbang**

- D-469 — Tiga sumber zona waktu ditulis dan UTC ditetapkan langsung di `config/app.php` (`APP_TIMEZONE` tidak dipakai); peta folder backend dilengkapi dengan contoh kelas; letak dan urutan prioritas tiga gerbang middleware ditulis; semua keputusan user untuk menghindari salah tafsir saat menambah cabang atau route.
- D-417 dan D-427 — Level log: local `debug`, staging `info`, production `info` (user memilih production lebih rinci dari usulan `warning`), beserta cara memeriksanya.
- D-472 — Setiap server di belakang perantara wajib mengambil alamat asli pengunjung dari perantara tepercaya, agar pembatas berbasis IP tidak menghitung alamat perantara; rincian server pengembangan tidak dicatat; dilengkapi D-553 ([04-security-privacy-keputusan.md](04-security-privacy-keputusan.md)).
- D-951 — Log aplikasi hanya memuat kode galat, kelas galat, kunci sesi WhatsApp, atau `request_id` (untuk penerbitan sesi harian ditambah ID jadwal, dokter, dan cabang dengan hitungan dan tanggal pertama), tanpa nomor HP, nama, isi pesan, OTP, atau sandi, dan dokumen mendaftar pemanggilnya per berkas tanpa nomor baris; alasan: tinjauan gabungan 23 Des 2026 menemukan kalimat "aplikasi tidak menulis log sendiri" tidak sesuai kode, dan orchestrator menyetujui penulisan aturan isinya.
- D-392 dan D-394 — Perilaku staging mengikuti [07-environments](07-environments.md); tidak diulang di sini.
