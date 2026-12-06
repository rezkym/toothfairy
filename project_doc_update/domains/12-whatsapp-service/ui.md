# Domain 12 — Service WhatsApp: ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: layar apa yang menampilkan status, antrean, dan hasil kirim WhatsApp, apa susunan dan teks yang dimiliki domain ini, dan layar domain lain mana yang tersentuh. |
| Sumber kebenaran | `resources/js/pages/admin/whatsapp.tsx`, `resources/js/components/admin/whatsapp-status-card.tsx`, `resources/js/components/admin/whatsapp-delivery-table.tsx`, `resources/js/components/admin/whatsapp-pairing-reset-dialog.tsx`, `app/Enums/WhatsappDeliveryState.php`, `app/Enums/WhatsappConnectionState.php`, `lang/id/whatsapp.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [11-admin-settings/ui.md](../11-admin-settings/ui.md), [01-auth-account/ui.md](../01-auth-account/ui.md), [09-notifications/ui.md](../09-notifications/ui.md), [design/03-layout-navigation.md](../../design/03-layout-navigation.md), [design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md), [design/05-ux-writing.md](../../design/05-ux-writing.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah layar yang sudah disetujui user; kodenya pekerjaan terpisah (butir 10 dan 11 di [spec.md](spec.md) §8). Route, nama berkas page, nama komponen, dan teks yang belum disebut kesepakatan ditandai `[VERIFIKASI saat tiket]`.

## 1. Halaman

### A. Keadaan sekarang

Domain ini tidak memiliki halaman sendiri. Layar yang menampilkan hal dari service WhatsApp dimiliki domain lain.

| Layar | Route (nama) | Berkas page | Pemilik isi |
|---|---|---|---|
| Status sambungan, QR, pairing ulang, tabel pengiriman OTP | `GET /admin/whatsapp` (`admin.whatsapp.show`), `POST /admin/whatsapp/pairing-reset` (`admin.whatsapp.pairing-reset`) | `resources/js/pages/admin/whatsapp.tsx` | [11-admin-settings/ui.md](../11-admin-settings/ui.md) §1, §2, §4, §5 |
| Lupa sandi (isi nomor; peringatan "Pengiriman kode sedang bermasalah.") | `GET/POST /forgot-password` (`password.request`, `password.otp.request`) | `resources/js/pages/auth/forgot-password.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Verifikasi Kode OTP (hitung mundur, "Kirim ulang kode") | `GET /verify-otp` (`password.otp.verify`) | `resources/js/pages/auth/verify-otp.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |

Komponen halaman `admin/whatsapp` di `resources/js/components/admin/`: `whatsapp-status-card.tsx`, `whatsapp-delivery-table.tsx`, `whatsapp-pairing-reset-dialog.tsx`. Nama route di [backend.md](backend.md) §1.

### B. Rancangan disetujui

| Layar | Siapa melihat | Isi | Route dan berkas page |
|---|---|---|---|
| Tabel WhatsApp per nomor | Superadmin: semua baris. Admin cabang: baris cabangnya. | Satu baris per nomor: nomor utama dan satu baris per cabang. Layar status berbentuk tabel per nomor, bukan satu kartu sambungan. | `[VERIFIKASI saat tiket]` |
| Antrean pesan WhatsApp (fitur baru) | Superadmin: OTP dan pemberitahuan semua cabang. Admin cabang: pemberitahuan cabangnya, tanpa OTP. | Daftar pesan yang menunggu kirim, dengan hitung mundur. | `[VERIFIKASI saat tiket]` |

Hak per aksi: [spec.md](spec.md) §2. Admin cabang yang membuka cabang lain mendapat 404 ([backend.md](backend.md) §4).

Layar domain lain yang ikut berubah, hanya ditautkan:

| Layar | Perubahan | Pemilik |
|---|---|---|
| Lupa sandi dan Verifikasi Kode OTP | Menunggu hasil kirim ("Sedang mengirim kode…"), teks gagal dengan nomor bantuan, jeda kirim ulang bertahap | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Pengaturan sistem | "Nomor bantuan klinik", "Jam layanan" opsional, masa simpan "Pengiriman WhatsApp" | [11-admin-settings/ui.md](../11-admin-settings/ui.md) |
| Form cabang | Kolom opsional "Nomor kontak cabang" | [02-access-organization/ui.md](../02-access-organization/ui.md) |
| Pop-up konfirmasi perubahan pendaftaran, petunjuk kolom Alasan, lonceng gagal kirim dan lonceng sambungan | Saluran WhatsApp untuk pemberitahuan | [09-notifications/ui.md](../09-notifications/ui.md) |

## 2. Susunan

### A. Keadaan sekarang

Susunan `admin/whatsapp` (kartu status dengan QR dan langkah pairing, tabel pengiriman, dialog pairing ulang) ditulis di [11-admin-settings/ui.md](../11-admin-settings/ui.md) §2. Tidak ada susunan lain milik domain ini.

### B. Rancangan disetujui

**Tabel WhatsApp per nomor** (contoh disetujui user; nomor fiktif)

```
Cabang              Nomor           Status         Gagal 24j  Aksi
Nomor utama (OTP)   62812****7890   Tersambung     0          Sambung ulang …
Cabang Padang       62813****1111   Tersambung     2          Lihat antrean …
Cabang Bukittinggi  62815****2222   Perlu scan QR  -          Scan QR …
Cabang Solok        -               Belum diatur   -          Hubungkan
                    (memakai nomor utama)
```

Kolom: Cabang, Nomor WhatsApp, Nama akun, Status (Tersambung, Terputus, Perlu scan QR, Belum diatur), Terakhir tersambung, Gagal kirim 24 jam, Aksi.
- Baris "Nomor utama (OTP)" hanya untuk Superadmin; Admin cabang tidak melihatnya dan tidak dapat mengubahnya.
- Cabang yang belum diatur menampilkan "Belum diatur (memakai nomor utama)" dan aksi "Hubungkan".
- Aksi per baris mengikuti hak di [spec.md](spec.md) §2: lihat status, scan QR, sambung ulang, hapus sesi (nomor utama hanya Superadmin), lihat antrean. Bentuk aksi (tombol atau menu) dan dialog konfirmasi hapus sesi `[VERIFIKASI saat tiket]`.
- Nomor tampil tersamar. Bentuk samar (contoh di atas `62812****7890`, layar pengiriman sekarang `0812••••7890`) `[VERIFIKASI saat tiket]`.
- QR dan status tetap tidak disimpan di cache peramban (`Cache-Control: no-store`), seperti sekarang ([backend.md](backend.md) §1).

**Halaman Antrean pesan WhatsApp**
- Kolom: jenis, nama pasien, nomor tujuan tersamar, cabang, status, hitung mundur ("dikirim dalam 0:12"), percobaan ke-.
- Aksi "Kirim sekarang": memajukan pesan ke depan antrean nomor itu, tetap lewat jeda minimal antarpesan.
- Aksi "Kirim ulang": untuk pesan gagal final.
- Pesan OTP tampil hanya untuk Superadmin dan tanpa tombol; kode OTP tidak pernah tampil.
- Sumber data: daftar antrean dari service ([backend.md](backend.md) §1, `GET /internal/queue`). Kontrak itu tidak memuat nama pasien dan nama cabang; dari mana kedua kolom itu diisi (Laravel memetakan dari `request_id`) `[VERIFIKASI saat tiket]`.
- Cara data diperbarui dan menghitung mundur (polling, muat ulang manual) `[VERIFIKASI saat tiket]`.

## 3. Komponen domain

**A. Keadaan sekarang:** komponen layar status (`whatsapp-status-card`, `whatsapp-delivery-table`, `whatsapp-pairing-reset-dialog`) dimiliki [11-admin-settings/ui.md](../11-admin-settings/ui.md) §3. Komponen umum yang dipakai: tabel `ui/table` ([design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md)).

**B. Rancangan:** komponen baru yang dibutuhkan (nama `[VERIFIKASI saat tiket]`): baris tabel nomor, tabel antrean pesan, hitung mundur per pesan, dialog scan QR per sesi, dialog konfirmasi hapus sesi. Memakai pola komponen umum: tabel dan Data Table ([design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md), [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md)), dialog dan toast ([design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md)). Nilai warna, ukuran, dan jarak hanya dari token ([design/02-design-tokens.md](../../design/02-design-tokens.md)).

## 4. Teks UI khusus domain

Teks baku umum ada di [design/05-ux-writing.md](../../design/05-ux-writing.md).

### A. Keadaan sekarang

**Label status pengiriman** (`WhatsappDeliveryState::label()`, `app/Enums/WhatsappDeliveryState.php:16-20`; definisi nilai di [spec.md](spec.md) §6)

| Nilai | Label |
|---|---|
| `queued` | Dalam antrean |
| `attempted` | Sedang dikirim |
| `accepted_by_client` | Diterima layanan WhatsApp |
| `failed` | Gagal |
| `connection_disconnected` | WhatsApp terputus |

Aturan: label tidak memakai "Terkirim" atau "Sampai", karena sistem hanya tahu pesan diterima klien WhatsApp, bukan sampai atau dibaca.

**Label status sambungan** (`WhatsappConnectionState::label()`, `app/Enums/WhatsappConnectionState.php:14-16`): Terhubung, Terputus, Perlu pairing.

**Teks lain milik layar status** (toast pairing ulang, ringkasan Sehat dan Bermasalah, alasan, teks kosong): `lang/id/whatsapp.php` dan [11-admin-settings/ui.md](../11-admin-settings/ui.md) §4.

**Teks pasien** (netral "Jika nomor terdaftar, kode dikirim lewat WhatsApp.", "Pengiriman kode sedang bermasalah. Hubungi asisten klinik.", isi pesan OTP di `lang/id/otp.php:9`): [01-auth-account/ui.md](../01-auth-account/ui.md) §4. Istilah untuk pasien selalu "Kode OTP".

### B. Rancangan disetujui

Teks berikut disetujui user lewat contoh tabel dan halaman; teks yang tidak tertulis di sini ditentukan saat tiket.

| Tempat | Teks |
|---|---|
| Judul halaman antrean | Antrean pesan WhatsApp |
| Baris nomor utama | Nomor utama (OTP) |
| Baris cabang belum diatur | Belum diatur (memakai nomor utama) |
| Status sambungan di tabel nomor | Tersambung, Terputus, Perlu scan QR, Belum diatur |
| Aksi di tabel nomor | Sambung ulang, Lihat antrean, Scan QR, Hubungkan |
| Hitung mundur pesan | dikirim dalam 0:12 (bentuk menit:detik) |
| Aksi di antrean | Kirim sekarang, Kirim ulang |
| Kolom antrean | jenis, nama pasien, nomor tujuan, cabang, status, percobaan ke- |

Catatan yang harus diputuskan saat tiket `[VERIFIKASI saat tiket]`:
- Label status sambungan di tabel nomor ("Tersambung", "Perlu scan QR") berbeda dari label enum sekarang ("Terhubung", "Perlu pairing"). Satu istilah harus dipilih untuk dua layar; perubahan istilah ditanyakan ke A (lihat [09-open-items.md](../../09-open-items.md), OQ baru).
- Label status pesan di antrean (padanan `sending` dengan "Sedang dikirim") dan aturan "tidak memakai Terkirim atau Sampai" tetap berlaku.
- Teks kosong, teks galat, teks dialog hapus sesi, dan judul kolom lengkap.

Teks yang dimiliki domain lain dan hanya ditautkan:
- Teks gagal OTP untuk pasien, "Sedang mengirim kode…", dan teks tanpa nomor bantuan: [01-auth-account/ui.md](../01-auth-account/ui.md) §4; kutipan rancangan di [backend.md](backend.md) §7.
- Pola teks pesan WhatsApp per jenis perubahan, petunjuk kolom Alasan, teks lonceng gagal kirim, lonceng sambungan terputus dan tersambung kembali: [09-notifications/ui.md](../09-notifications/ui.md) §4. Ambang dan penerima lonceng sambungan: [spec.md](spec.md) §4.15.
- Label dan petunjuk "Nomor bantuan klinik", "Jam layanan", masa simpan "Pengiriman WhatsApp": [11-admin-settings/ui.md](../11-admin-settings/ui.md).
- Label "Nomor kontak cabang": [02-access-organization/ui.md](../02-access-organization/ui.md).

## 5. Keadaan (memuat/kosong/galat)

**A. Keadaan sekarang** (di [11-admin-settings/ui.md](../11-admin-settings/ui.md) §5): layanan tidak terjangkau tampil sebagai galat jujur dengan pesan dari server, tanpa status dan QR, sementara tabel pengiriman tetap tampil; perlu pairing tanpa QR menampilkan teks bahwa QR belum tersedia; tabel pengiriman kosong tetap berbentuk tabel dengan satu baris kalimat.

**B. Rancangan disetujui**
- Layanan tidak terjangkau: tampil sebagai galat jujur seperti sekarang; tabel nomor tidak boleh menampilkan status sambungan yang tidak diketahui sebagai "Tersambung".
- Cabang yang belum diatur bukan galat: baris tetap tampil dengan "Belum diatur (memakai nomor utama)".
- Cabang terputus: baris tampil "Terputus" atau "Perlu scan QR"; pesan cabang itu tetap antre ([spec.md](spec.md) §4.10) dan terlihat di halaman antrean.
- Antrean kosong, memuat, dan galat `[VERIFIKASI saat tiket]`. Hitung mundur tidak boleh menjanjikan waktu kirim saat sambungan terputus (prinsip produk: tidak menjanjikan "real-time" saat koneksi terputus, `SOUL.md` bagian B3).
- Status dibaca sebagai teks, bukan hanya warna ([design/06-accessibility.md](../../design/06-accessibility.md)).

## 6. Responsif (390/768/1440)

**A. Keadaan sekarang:** layar status `admin/whatsapp` diuji tanpa scroll horizontal di 390, 768, dan 1440 px ([tests.md](tests.md) §2); susunannya di [11-admin-settings/ui.md](../11-admin-settings/ui.md) §6.

**B. Rancangan disetujui:** tabel nomor dan tabel antrean mengikuti pola tabel responsif umum ([design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md)): tanpa scroll horizontal halaman di 390, 768, dan 1440 px, target sentuh sesuai [design/06-accessibility.md](../../design/06-accessibility.md). Pemeriksaan ketiga lebar adalah bagian pekerjaan tiket (urutan di [spec.md](spec.md) §8).
