# Temuan C — 9. WhatsApp

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk service WhatsApp dan pengiriman OTP di sisi Laravel (domain 12), untuk diputuskan user |
| Sumber kebenaran | `whatsapp-service/src/`, `app/Integrations/WhatsappServiceClient.php`, `app/Jobs/SendPasswordResetOtp.php`, `app/Actions/Otp/` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 9. WhatsApp

### T-C057 — OPS-08 hanya dipenuhi sebelum pengiriman; kegagalan setelahnya tidak diberitahukan ke pasien
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.10 OPS-08 (baris 579); `project_doc/03-system-design.md` §2.2 (baris 178) dan §5.6 (baris 1742); `project_doc/design/06-screens.md` baris `auth/forgot-password` (baris 42).
- Bukti kode: `app/Actions/Otp/RequestPasswordResetOtp.php:31,42,48–57`, `app/Http/Controllers/Auth/OtpPasswordResetController.php:31–38`, `app/Jobs/SendPasswordResetOtp.php:53–78,90`, `resources/js/pages/auth/forgot-password.tsx:67–73` dan `resources/js/pages/auth/verify-otp.tsx:64–75`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: OPS-08 meminta pasien mendapat informasi dan diarahkan ke pemulihan lewat asisten saat service WhatsApp gagal, tanpa membocorkan kode OTP. Kode memeriksa status service secara sinkron sebelum membuat tantangan OTP; bila tidak tersambung, halaman menampilkan "Pengiriman kode sedang bermasalah. Hubungi asisten klinik." Kode OTP hanya dibawa job terenkripsi dan tidak pernah tampil. Kegagalan setelah pemeriksaan itu (mis. `send_failed`, waktu habis, percobaan ulang habis) hanya dicatat sebagai percobaan pengiriman; pasien tetap melihat halaman verifikasi dengan pesan netral dan baru melihat "Kode sudah tidak berlaku. Minta kode baru." setelah kode kedaluwarsa (`verify-otp.tsx:99`). Dokumen sistem menyatakan mekanisme ini sebagai pemeriksaan awal tanpa menyebut batas tersebut.
- Opsi: (a) Catat bahwa cakupan OPS-08 adalah pemeriksaan sebelum kirim, dan kegagalan setelahnya hanya terlihat di halaman admin WhatsApp; pasien mengandalkan "Kirim ulang" dan kode reset dari klinik. (b) Tambahkan umpan balik kegagalan akhir ke pasien di tiket terpisah, tanpa membuka apakah nomor terdaftar. (c) Biarkan tanpa catatan.
- Rekomendasi: (a) sekarang. (b) hanya bila user ingin cakupan lebih luas dan ada rancangan yang tidak membocorkan status akun, karena pesan per nomor dapat dipakai menebak nomor terdaftar.
- Dampak bila dibiarkan: pembaca mengira OPS-08 mencakup semua kegagalan kirim dan tidak menyiapkan jalur bantuan untuk pasien yang tidak menerima kode.
- Asal & tujuan: OPS-08 (verifikasi sendiri) → `domains/12-whatsapp-service/spec.md` dan `backend.md`. Alur lupa password milik B: `domains/01-auth-account/spec.md`.
- Status: Terjawab (6 Des 2026, jawaban user: dijawab lewat sesi diskusi WhatsApp dengan rancangan baru, bukan opsi a/b/c: OTP menampilkan hasil kirim nyata dengan anti-enumerasi, cek awal tetap, teks gagal menyebut kontak bantuan klinik; rincian di kesepakatan-whatsapp; D-478)

### T-C058 — Alamat listen service WhatsApp: dokumen sistem belum mengikuti variabel HOST
- Dokumen lama & bagian: `project_doc/03-system-design.md` §8 (baris 1877, 1943) dan `project_doc/02-trd.md` §2.3 (baris 75, keputusan D-394).
- Bukti kode: `whatsapp-service/src/server.ts:14–17,89–103,566`, `docker-compose.staging.yml:104–106` dan `whatsapp-service/.env.example:3`.
- Jenis: dokumen-usang.
- Uraian: dokumen sistem menulis service hanya listen di `127.0.0.1:3001` dan daftar `.env.example` hanya `PORT` dan `WHATSAPP_SERVICE_SECRET`. Kode membaca `HOST` dari env (bawaan `127.0.0.1`, format nama dicek) dan `.env.example` memuat `HOST`. Staging mengisi `0.0.0.0` di jaringan container agar `app` dan `queue` dapat memanggil service; port tidak dipublikasikan ke laptop. TRD sudah menulis ini, jadi kedua dokumen lama berbeda. Kontrak HMAC tidak berubah.
- Opsi: (a) Tulis bawaan `127.0.0.1` dan `HOST` sebagai pengatur alamat bind, dengan contoh staging. (b) Pertahankan kalimat lama dan tautkan ke TRD dan D-394. (c) Minta keputusan user bila kontrak "hanya localhost" harus berlaku lagi.
- Rekomendasi: (a), karena D-394 sudah berlaku dan kode sesuai.
- Dampak bila dibiarkan: pembaca mengira service selalu hanya dapat diakses dari localhost, sehingga bind `0.0.0.0` di container terlihat bertentangan dengan dokumen.
- Asal & tujuan: P5-01 → `domains/12-whatsapp-service/backend.md` (kontrak), `07-environments.md` (variabel `HOST`) dan `04-security-privacy.md` (milik B).
- Status: Terjawab (6 Des 2026, jawaban user: (a) bawaan 127.0.0.1, HOST mengatur alamat bind, contoh staging 0.0.0.0 di jaringan container, port tidak dipublikasikan, HMAC tetap; D-461)

### T-C059 — Tabel status dan teks keamanan service WhatsApp belum mengikuti kontrak health dan jumlah endpoint
- Dokumen lama & bagian: `project_doc/03-system-design.md` §8 (baris 1871, 1876, 1888).
- Bukti kode: `whatsapp-service/src/server.ts:27–32,423–427` dan `app/Integrations/WhatsappServiceClient.php:64–78`.
- Jenis: dokumen-bertentangan.
- Uraian: tabel endpoint (baris 1871) menulis jawaban health `{ connection, account }`, sedangkan tabel status (baris 1888) masih menulis `{ connection }`. Baris 1876 menyatakan HMAC berlaku untuk "ketiga endpoint", padahal tabel endpoint dan kode memuat empat rute (kirim OTP, health, QR pairing, reset pairing) dan HMAC berlaku untuk semuanya. Kode mengirim `account` berisi nomor dan nama akun saat tersambung, dan null selain itu.
- Opsi: (a) Samakan tabel status dengan kontrak endpoint dan ubah "ketiga" menjadi "keempat". (b) Tautkan tabel status ke kontrak endpoint. (c) Tanpa keputusan baru; keduanya penyuntingan dokumen.
- Rekomendasi: (a), karena kontrak endpoint dan kode sudah sama.
- Dampak bila dibiarkan: pembaca menganggap respons health lebih sempit dan melewatkan endpoint reset pairing dari daftar yang dilindungi HMAC.
- Asal & tujuan: P5-02 → `domains/12-whatsapp-service/backend.md` (kontrak endpoint); checklist HMAC di `04-security-privacy.md` (milik B).
- Status: Terjawab (6 Des 2026, jawaban user: (a) tabel status disamakan dengan kontrak endpoint ({ connection, account }) dan "ketiga" menjadi "keempat"; D-462)
