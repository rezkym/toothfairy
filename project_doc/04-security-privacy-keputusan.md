# Keamanan & privasi: keputusan & alasan

| Kunci | Isi |
|---|---|
| Tujuan | Keputusan yang mendasari aturan keamanan dan privasi beserta alasan satu kalimat. |
| Sumber kebenaran | Sama dengan [04-security-privacy.md](04-security-privacy.md) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [04-security-privacy.md](04-security-privacy.md) (induk), [04-security-privacy-checklist.md](04-security-privacy-checklist.md) (checklist), [07-environments.md](07-environments.md#produksi-sebelum-data-nyata) |

## Keputusan & alasan

Format: `D-xx — alasan satu kalimat`. Keputusan di bagian ini jangan "diperbaiki balik".

**Sandi, akun, dan sesi**

- D-413 — Satu sandi awal bersama untuk akun buatan petugas dan akun demo staging diterima sebagai risiko; alasan penerimaan tidak tertulis.
- D-35 (butir 2) — Akun dokter dan asisten buatan Superadmin memakai konstanta sandi awal yang sama dan kontrol yang sama dengan akun pasien sementara.
- D-395 — Sandi minimal 8 karakter dengan aturan yang sama di semua lingkungan termasuk production.
- D-60 — Kunci pembatas login memakai nomor ternormalisasi + IP agar variasi penulisan nomor berbagi satu batas.
- D-73 — Ganti sandi di pengaturan memakai limiter terpisah 6 per menit per akun, lintas IP dan sesi.
- D-82 — Akun nonaktif tidak dapat login dengan pesan netral yang sama dengan sandi salah, sehingga status akun tidak bocor.
- D-68 — Ubah nomor HP sendiri memakai konfirmasi sandi (`RequirePassword`) dan audit tanpa nomor.
- D-64 — Gerbang persetujuan data memeriksa bukti akun terhadap teks aktif pada setiap request agar persetujuan lama tidak membuka akses.
- D-83 — Kode undangan asisten sekali pakai disimpan sebagai hash dan hanya tampil sekali.
- D-199 (butir b dan c) — Respons permintaan OTP seragam dan pembatas dinilai untuk semua nomor valid agar nomor tidak dapat dienumerasi.
- D-200 — Sisa percobaan verifikasi OTP dihitung dari cache dan sesi untuk semua nomor agar nomor terdaftar tidak dapat dibedakan.
- D-24 — Reset sandi manual wajib mencatat cara verifikasi dan alasan, dan kodenya diserahkan langsung ke pemilik akun.
- D-36 (butir 2) — Kode reset manual tidak pernah masuk log, activitylog, atau respons selain dialog sekali tampil.
- D-37 (butir 4) — `POST reset-code` (route `password.manual-code.store`) dibatasi 5 per menit per nomor + IP.
- D-204 — Reset sandi akun sendiri ditolak 403 untuk semua pelaku agar kode tidak jatuh ke tangan pembuatnya.
- D-506 — Endpoint publik `POST /verify-otp` dan `POST /reset-password` dibatasi per menit (angka saat tiket) karena dapat dipanggil siapa pun tanpa login; endpoint kode reset manual staf dan admin tidak dibatasi karena hanya untuk pengguna login berizin.
- D-591 — Masing-masing rute publik mendapat jatah 5 percobaan per menit per IP mengikuti batas `manual-reset-code`, dengan jatah terpisah agar verifikasi tidak mengurangi kesempatan membuat password baru.
- D-510 — Risiko tulis ulang sesi login database pada permintaan paralel dicatat sebagai [OQ-111](09-open-items.md#oq-111) dan diukur dulu sebelum diputuskan, karena data medis tidak terdampak dan frekuensinya belum diketahui.
- D-238 — Percobaan kode undangan asisten dibatasi 5 per menit per akun.
- D-428 — Pengecualian sempit "operasi pada akun sendiri" (profil dan sandi) cukup dijaga login dan akun sesi, ditambah sandi lama untuk ganti sandi, tanpa Policy.
- D-478 — OTP menampilkan hasil kirim nyata dengan pesan dan waktu seragam (anti-enumerasi), kirim ulang bertahap 30 → 60 → 120 detik dan 5 per jam per nomor serta per IP.
- D-472 — Setiap server di balik perantara wajib mengatur alamat asli pengunjung dari perantara tepercaya; rincian server pengembangan sementara tidak dicatat; dilengkapi D-553.
- D-415 — `SESSION_SECURE_COOKIE` dicantumkan di contoh konfigurasi dan prosedur deploy, respons HTTPS diperiksa.
- D-416 — Pemeriksaan header keamanan masuk checklist sebelum data nyata dan diterapkan di lapisan deploy; lapisan pemasangan diganti D-552 (pemeriksaan di checklist tetap berlaku).
- D-552 — Header keamanan global dipasang di aplikasi dan tidak dobel di nginx, menggantikan lapisan pemasangan pada D-416 (keputusan user, 13 Des 2026); alasan: aturan ganda bisa bertabrakan, dan pemasangan di aplikasi terbawa ke hosting mana pun serta dapat diuji otomatis. Aturan: [04-security-privacy.md](04-security-privacy.md#header-keamanan-global).
- D-588 — HSTS satu tahun hanya di produksi HTTPS tanpa subdomain atau preload karena domain produksi belum dipilih ([OQ-14](09-open-items.md#oq-14)). CSP dalam mode Report-Only tanpa endpoint laporan mengikuti sumber aset yang dipakai agar tidak memblokir halaman. `X-Frame-Options: DENY` sesuai karena aplikasi tidak memakai iframe. `Referrer-Policy: strict-origin-when-cross-origin` mencegah pengiriman path berisi ID pasien ke situs lain (keputusan kecil paket G1-keamanan di dalam D-552, 13 Des 2026).
- D-553 — Alamat asli pengunjung dibaca hanya dari proxy tepercaya yang terdaftar dan pengaturannya menjadi pekerjaan kode repo, melengkapi D-472 (keputusan user, 13 Des 2026); alasan: bila semua perantara dipercaya, header palsu melewati pembatas berbasis IP. Aturan: [04-security-privacy.md](04-security-privacy.md#alamat-asli-pengunjung).

**Otorisasi**

- D-439 — Izin langsung per akun dihapus; hak hanya dari role ditambah cabang Admin, profil dokter, atau assignment asisten, dan operasi khusus Superadmin mensyaratkan role.
- D-244 (butir 2) — Operasi khusus Superadmin mensyaratkan role `superadmin`, bukan sekadar izin; lingkup cabang ditegakkan untuk Admin yang bukan Superadmin.
- D-242 — Akun Admin tanpa cabang ditolak terpusat oleh `Gate::before`, dan Admin tanpa akses klinis.
- D-241 — Admin cabang memegang paket izin operasional yang berlaku hanya di cabangnya.
- D-546 — Admin cabang boleh mengelola cabangnya sendiri (termasuk jam buka) tetapi tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain; alasan: akun Admin hanya diatur Superadmin supaya Admin cabang tidak dapat menaikkan haknya sendiri.
- D-577, D-578, D-579 — Gerbang role Superadmin memeriksa role `superadmin` dan izinnya (tanpa bypass), mencakup pengaturan sistem, kondisi gigi, teks persetujuan, dan WhatsApp, dan izin langsung yang tersisa dilepas satu kali lewat migration berjejak audit; alasan: mengembalikan izin langsung melanggar D-439 dan jejak pelepasan harus bisa diperiksa.
- D-625, D-627, D-628 — Admin cabang mendapat hak atas cabangnya sendiri: kuota sesi cabang (D-625), akun asisten yang ia buat (D-627), serta undangan asisten dan pengelolaan dokter di cabangnya (D-628); hak itu tidak berlaku di cabang lain (objek di luar lingkup 404); alasan: keputusan user 14 Des 2026 agar Admin cabang dapat mengelola cabangnya tanpa membuka pengaturan milik Superadmin; rincian di [02-access-organization/spec.md](domains/02-access-organization/spec.md) §7 dan, untuk D-625, [11-admin-settings/spec.md](domains/11-admin-settings/spec.md#7-keputusan--alasan) §7.
- D-444 — Tanpa izin atau peran 403, di luar lingkup 404, mengikuti pola 17 Policy dan praktik OWASP agar keberadaan data tidak bocor.
- D-481 — Admin cabang mengatur WhatsApp cabangnya (termasuk hapus sesi) tanpa memberi hak di luar WhatsApp; nomor utama hanya Superadmin.
- D-452 — Ringkasan jadwal umum boleh tanpa login hanya sebagai angka tanpa identitas, hanya membaca, dan dibatasi; semua polling lain wajib login.
- D-811 — Pengecualian kedua polling tanpa login: hasil kirim Kode OTP `GET polling/password-reset/otp-delivery`, hanya untuk tamu, tanpa parameter, hanya membaca sesi pemulihan pemanggil sendiri, jawaban hanya `state` yang seragam untuk nomor terdaftar dan tidak, tanpa penulisan, dan dibatasi pembatas `polling`; alasan: keputusan user 18 Des 2026; penulisan hasil beku ke sesi pemanggil sendiri diubah D-820 ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §7).
- D-86 — Pencabutan assignment juga mencabut delegasi medis aktif pasangan dokter–asisten–cabang itu agar izin lama tidak hidup lagi.
- D-232 — Pendaftaran baru ke praktik dokter, pasangan, atau cabang nonaktif ditolak untuk semua pelaku.
- D-220 (butir 1) — Superadmin utama tidak dapat disentuh akun mana pun lewat aplikasi.
- D-250 (butir 1 dan 3) — Lingkup riwayat perubahan dokter dan asisten ditentukan role dan gagal-tertutup.
- D-386 — JSON kalender asisten dijaga Policy dan izin yang sama dengan halaman terkait, bukan peran.
- D-485 — Akun dokter sekaligus asisten memakai jalur delegasi untuk menyunting rekam medis pasien dokter lain.
- D-239 — Halaman galat hanya memuat status, judul, dan kalimat netral agar 404 lingkup tidak dapat dibedakan dari 404 rute tidak ada.

**Privasi dan data**

- D-11 — NIK disimpan tanpa enkripsi kolom agar dapat dicari petugas.
- D-128 — Cari pasien walk-in mencakup seluruh klinik, identitas saja, agar pasien mudah ditemukan.
- D-132 — Detail dan ubah identitas pasien dibatasi pada pasien yang pernah terdaftar di praktik petugas atau dibuat petugas itu.
- D-255 — Pencarian daftar hanya pada kolom yang tampil dan tidak pada data klinis atau yang tersamar.
- D-265 — Urut kolom hanya lewat whitelist dan tidak boleh membocorkan urutan data klinis.
- D-271 — Aksi massal hanya mengubah status dan tidak menghapus data.
- D-211 — Ekspor operasional tanpa kolom klinis dengan satu pengecualian "Tindakan terbanyak" bagi pengguna yang juga boleh melihatnya di layar.
- D-480 — Pemberitahuan WhatsApp memuat nama pasien, jadwal, dokter, cabang, dan alasan petugas tanpa data klinis, dengan petunjuk di kolom Alasan.
- D-453 — Pemberitahuan perubahan pendaftaran dikirim lewat WhatsApp dan teks persetujuan data tidak diubah atas pilihan user.
- D-551 — JID dan nama akun WhatsApp tidak masuk log, data akun pengirim hanya tampil di halaman WhatsApp admin dan tidak disimpan, dan riwayat akun WhatsApp sengaja tidak disimpan, karena dokumen disamakan dengan perilaku program yang sudah dijaga test (keputusan user, 11 Des 2026).
- D-473 (12.22) — Hapus permanen hanya untuk data bukan medis (catatan aktivitas menurut masa simpan, sesi login kedaluwarsa).
- D-414 — Seeder demo boleh di local, testing, dan staging, tidak di production.
- D-206 — Akun Superadmin demo hanya untuk lingkungan pengembangan dan staging; di server sungguhan Superadmin dibuat lewat perintah instalasi.
- D-429 — Akun Superadmin pertama dibuat dengan `app:create-superadmin` saat instalasi.
- D-21 — Berkas env boleh dibaca selama pengembangan tetapi nilainya dilarang masuk Git atau dokumen.

**File**

- D-184 — Tipe lampiran dinilai dari isi file, nama di disk acak 40 karakter, dan lampiran tersimpan tidak pernah dihapus.
- D-185 — Satu-satunya jalan baca lampiran adalah route unduh dengan Policy; gambar inline, PDF attachment, `nosniff`, `no-store`, setiap unduhan diaudit.
- D-241 (2c) — Akun pasien sekaligus staf mengunduh dengan aturan staf lebih dulu, dan penolakannya tetap 404.
- D-477 — Lampiran pasien tetap di disk privat server tanpa URL publik dan bukan di awan; cadangan wajib diatur saat produksi.

**Audit**

- D-451 — Masa simpan audit diatur per kelompok oleh Superadmin; empat kelompok terkunci selamanya, dua belas lainnya bawaan 365 hari dengan pilihan tetap, memperpendek wajib peringatan dan konfirmasi.
- D-600 — Lima aksi delegasi edit medis ditulis ke kelompok `medical-edit-rights` (catatan lama dipindah satu kali, hanya `log_name`); `revoke_assignment` tetap di `access`. Rincian dan alasan: [10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §7.
- D-601 — `update_patient_dentition` ditulis ke `medical-records` (jejak lama dipindah dari `patients`), isi tetap tersembunyi penuh, hak lihat tidak berubah.
- D-602 — Masa simpan tersimpan di satu kunci `audit_retention` (peta `log_name` → tahun atau Selamanya); tanpa kunci atau kelompok = 1 tahun; `log_name` tak dikenal tetap 365 hari.
- D-603 — Simpan masa simpan lewat rute tersendiri, satu kelompok per permintaan; kelompok terkunci dan nilai di luar pilihan ditolak di server; memperpendek wajib konfirmasi; diaudit di `system-settings`.
- D-604 — Layar membaca prop `auditRetention` (15 baris dengan perkiraan jumlah catatan per pilihan yang lebih pendek).
- D-418 — 365 hari dikonfirmasi sebagai nilai bawaan audit nonmedis; kebijakan data nyata ([OQ-10](09-open-items.md#oq-10)) tetap terbuka.
- D-544 — Riwayat jadwal mundur bukan catatan aktivitas dan tidak ikut pembersihan otomatis; alasan: masa simpan bawaan akan menghapusnya sebelum terpakai untuk perkiraan, dan penghapusannya kelak hanya mengikuti [OQ-10](09-open-items.md#oq-10).
- D-482 — Catatan pengiriman WhatsApp punya baris masa simpan sendiri bawaan 1 tahun dan bukan kelompok terkunci.
- D-441 — Audit jenis gigi masuk kelompok jejak medis yang tidak dibersihkan.
- D-218 — Halaman audit memakai whitelist dan menyembunyikan nilai klinis untuk semua pemegang izin lihat.
- D-417 dan D-427 — Level log local `debug`, staging `info`, production `info` (production lebih rinci dari usulan `warning` atas pilihan user).

**Service WhatsApp**

- DL-23 — Kontrak internal memakai HMAC dengan timestamp bertoleransi 300 detik dan bind lokal.
- D-461 — Bind service bawaan `127.0.0.1` diatur `HOST`; staging memakai `0.0.0.0` di jaringan container tanpa port publik.
- D-483 — HMAC dua arah dengan secret yang sama, akun database service hanya pada database WhatsApp, port service tidak dipublikasikan.
- D-751 — Rute antrean, rute sesi, dan laporan `message.final` menandatangani metode dan jalur mentah termasuk query (`timestamp + "." + METODE + "." + jalur + "." + rawBody`) dan menolak bentuk lama tanpa cadangan atau penanda versi; empat rute lama tetap bentuk lama sampai PK-44.6; memperluas DL-23 tanpa menghapusnya (keputusan user, 17 Des 2026, pilihan a); alasan: tanda tangan satu perintah tidak boleh berlaku untuk perintah lain, dan rute lama menyusul di PK-44.6.
- D-752 — sambungan service ke MySQL selalu lewat TLS dengan sertifikat bawaan MySQL, tanpa pemeriksaan sertifikat, minimal TLS 1.2, tanpa variabel env baru, tanpa langkah pasang baru, tanpa cabang yang mematikannya, dan tanpa pengambilan kunci publik (`allowPublicKeyRetrieval`) sebagai cadangan; MySQL yang tidak menawarkan TLS membuat service menolak menyambung, tidak turun ke sambungan tanpa TLS. Keputusan user 17 Des 2026 (pilihan a); alasan: login pertama sebuah akun setelah MySQL menyala hanya lolos lewat TLS atau kunci publik, dan TLS sekaligus menyandikan sandi serta data, termasuk nomor HP. Kelemahan yang diterima: sertifikat tidak diperiksa, jadi pihak di jaringan internal container yang menyamar sebagai MySQL dapat membaca sandi akun service dan data antrean, termasuk nomor tujuan, yang dikirim lewat sambungan itu; pemeriksaan sertifikat ditunda.
- D-484 — Tidak ada panduan darurat bila nomor diblokir, tidak ada allowlist nomor di laptop, dan sesi disimpan lokal tanpa cadangan; risiko akun tidak resmi diterima user.
- D-739 — Container `whatsapp` staging memakai berkas env sendiri `whatsapp-service/.env.staging`, bukan `.env.staging`; alasan: layanan yang tersambung ke internet tidak boleh memegang sandi database aplikasi (rekam medis) dan sandi root MySQL. Pemisahan ini menjawab catatan teknis "env container `whatsapp` memuat seluruh `.env.staging`".
- D-394 — Staging Docker meniru production tanpa HTTPS dan tidak memublikasikan port service WhatsApp.
- DL-28 — OTP dibatasi `RateLimiter` per nomor dan IP dan job pengirim dienkripsi; bagian job pengirim dienkripsi diganti D-570.
- DL-32 — Semua data ke frontend lewat Resource whitelist.
- D-851 — Tabel kaitan pesan WhatsApp `appointment_whatsapp_messages` disimpan selamanya beserta isinya dan tidak ikut pembersihan masa simpan; alasan: keputusan user 19 Des 2026.
