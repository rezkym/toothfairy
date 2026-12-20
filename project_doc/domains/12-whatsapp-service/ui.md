# Domain 12 — Service WhatsApp: ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: layar apa yang menampilkan status, antrean, dan hasil kirim WhatsApp, apa susunan dan teks yang dimiliki domain ini, dan layar domain lain mana yang tersentuh. |
| Sumber kebenaran | `resources/js/pages/admin/whatsapp.tsx`, komponen di §3, `app/Enums/WhatsappDeliveryState.php`, `app/Enums/WhatsappConnectionState.php`, `lang/id/whatsapp.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [11-admin-settings/ui.md](../11-admin-settings/ui.md), [01-auth-account/ui.md](../01-auth-account/ui.md), [09-notifications/ui.md](../09-notifications/ui.md), [design/03-layout-navigation.md](../../design/03-layout-navigation.md), [design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md), [design/05-ux-writing.md](../../design/05-ux-writing.md) |

Bagian A menjelaskan layar yang tersedia. Bagian B memuat rancangan Antrean pesan WhatsApp dan kaitannya dengan layar lain ([spec.md](spec.md) §8).

## 1. Halaman

### A. Keadaan sekarang

Tabel nomor dan dialog sesi berada di Pengaturan sistem ▸ WhatsApp. Hak per aksi mengikuti [spec.md](spec.md) §2.

| Layar | Route (nama) | Berkas page | Pemilik isi |
|---|---|---|---|
| Tabel WhatsApp per nomor dan dialog sesi | `GET /admin/whatsapp` (`admin.whatsapp.show`), `admin.whatsapp.main.qr`, `admin.whatsapp.branches.qr` | `resources/js/pages/admin/whatsapp.tsx` | §2–6. Pengiriman OTP khusus Superadmin mengikuti [11-admin-settings](../11-admin-settings/ui.md) §2. |
| Lupa sandi (isi nomor; peringatan "Sistem gagal mengirim Kode OTP." dengan nomor bantuan) | `GET/POST /forgot-password` (`password.request`, `password.otp.request`) | `resources/js/pages/auth/forgot-password.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Verifikasi Kode OTP (hitung mundur, "Kirim ulang kode") | `GET /verify-otp` (`password.otp.verify`) | `resources/js/pages/auth/verify-otp.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |

Rute QR, sambung ulang, hubungkan dan hapus sesi ada di [backend.md](backend.md) §1. Superadmin melihat nomor utama dan semua cabang. Admin cabang hanya melihat cabang yang dipegangnya.

### B. Rancangan disetujui

| Layar | Siapa melihat | Isi | Route dan berkas page |
|---|---|---|---|
| Antrean pesan WhatsApp (fitur baru) | Superadmin: OTP dan pemberitahuan semua cabang. Admin cabang: pemberitahuan cabangnya, tanpa OTP. | Daftar pesan yang menunggu kirim, dengan hitung mundur. | `[VERIFIKASI saat tiket]` |

Hak per aksi: [spec.md](spec.md) §2. Admin cabang yang membuka cabang lain mendapat 404 ([backend.md](backend.md) §4).

Layar domain lain yang ikut berubah, hanya ditautkan:

| Layar | Perubahan | Pemilik |
|---|---|---|
| Lupa sandi dan Verifikasi Kode OTP | Keadaan sebelum hasil kirim ada ("Sedang mengirim kode…"), teks gagal dengan nomor bantuan, jeda kirim ulang bertahap | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Pengaturan sistem | "Nomor bantuan klinik", "Jam layanan" opsional, masa simpan "Pengiriman WhatsApp" | [11-admin-settings/ui.md](../11-admin-settings/ui.md) |
| Form cabang | Kolom opsional "Nomor kontak cabang" | [02-access-organization/ui.md](../02-access-organization/ui.md) |
| Pop-up konfirmasi perubahan pendaftaran, petunjuk kolom Alasan, lonceng gagal kirim dan lonceng sambungan | Saluran WhatsApp untuk pemberitahuan | [09-notifications/ui.md](../09-notifications/ui.md) |

## 2. Susunan

### A. Keadaan sekarang

Di bawah judul **WhatsApp** ada waktu pemeriksaan dalam zona klinik dan tombol **Muat ulang**. Tabel nomor mengikuti urutan server, tanpa pencarian, pengurutan atau paginasi. Tabel [Pengiriman terakhir](../11-admin-settings/ui.md) hanya tampil untuk Superadmin, di bawah tabel nomor.

| Cabang | Nomor WhatsApp | Nama akun | Status | Terakhir tersambung | Gagal kirim 24 jam | Aksi |
|---|---|---|---|---|---:|---|
| Nomor utama (OTP) | 0812••••7890 | Klinik Edrizal | Tersambung | 19 Des 2026, 09.15 WIB | 0 | Sambung ulang … |
| Cabang Bukittinggi | — | — | Perlu scan QR | — | 2 | Scan QR … |
| Cabang Solok | — | — | Belum diatur (memakai nomor utama) | — | — | Hubungkan |

Contoh memakai nomor fiktif. Tanda “—” berarti data tidak tersedia. Angka 0 menunjukkan tidak ada kegagalan. Hitungan per pengirim mencakup OTP dan pemberitahuan sesuai [data.md](data.md) §1.

- Baris "Nomor utama (OTP)" hanya untuk Superadmin; Admin cabang tidak melihatnya dan tidak dapat mengubahnya.
- Cabang yang belum diatur menampilkan "Belum diatur (memakai nomor utama)" dan aksi "Hubungkan".
- Tersambung atau Terputus menampilkan **Sambung ulang** dan menu **Hapus sesi**. Perlu scan QR menampilkan **Scan QR** dan menu **Sambung ulang**, **Hapus sesi**. Menu titik tiga bernama “Menu {name}”. Tombol atau tautan aksi menyertakan nama baris dalam nama aksesibelnya.
- **Hubungkan** langsung mengirim POST untuk cabang. **Sambung ulang** (POST) dan **Hapus sesi** (DELETE) membuka konfirmasi dengan fokus awal pada **Kembali**. Selama pemrosesan tombol konfirmasi nonaktif dan menampilkan Spinner di depan label. Esc mengembalikan fokus ke pemicu. Hasil aksi memakai toast server.
- **Scan QR** membuka dialog sesuai sesi melalui GET. **Muat ulang** di dialog memuat ulang rute QR itu. **Kembali**, **Tutup** dan Esc menuju halaman status dengan posisi gulir dipertahankan dan fokus pada **Muat ulang**.
- QR dan status tetap tidak disimpan di cache peramban (`Cache-Control: no-store`), seperti sekarang ([backend.md](backend.md) §1).

### B. Rancangan disetujui

Tombol “Lihat antrean” hadir bersama halaman Antrean pesan pada PK-44.11.

**Halaman Antrean pesan WhatsApp**
- Kolom: jenis, nama pasien, nomor tujuan tersamar, cabang, status, hitung mundur ("dikirim dalam 0:12"), percobaan ke-.
- Aksi "Kirim sekarang": memajukan pesan ke depan antrean nomor itu, tetap lewat jeda minimal antarpesan.
- Aksi "Kirim ulang": untuk pesan gagal final.
- Pesan OTP tampil hanya untuk Superadmin dan tanpa tombol; kode OTP tidak pernah tampil.
- Sumber data: daftar antrean dari service ([backend.md](backend.md) §1, `GET /internal/queue`). Kontrak itu tidak memuat nama pasien dan nama cabang; aplikasi utama mengisi kedua kolom itu dari data pendaftaran lewat `request_id` dan service tidak menyimpan nama.
- Cara data diperbarui dan menghitung mundur (polling, muat ulang manual) `[VERIFIKASI saat tiket]`.

## 3. Komponen domain

Halaman `resources/js/pages/admin/whatsapp.tsx` memakai komponen berikut di `resources/js/components/admin/`.

- `whatsapp-number-table.tsx` memakai [Data Table](../../design/04-components/04-data-table.md), Badge, Button dan DropdownMenu.
- `whatsapp-session-dialogs.tsx` menampilkan [dialog konfirmasi](../../design/04-components/05-overlays-feedback.md) sambung ulang dan hapus sesi.
- `whatsapp-qr-dialog.tsx` menampilkan dialog QR dan menyediakan alert gangguan layanan untuk halaman dan dialog.
- `whatsapp-delivery-table.tsx` mengikuti [Pengaturan admin](../11-admin-settings/ui.md) §3.

Komponen antrean dan hitung mundur mengikuti paket Antrean pesan.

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

**Label status sambungan** (`WhatsappConnectionState::label()`, `app/Enums/WhatsappConnectionState.php`): Tersambung, Terputus, Perlu scan QR. "Belum diatur" untuk cabang tanpa nomor sendiri bukan nilai enum, melainkan keadaan baris tabel ([spec.md](spec.md) §6).

Judul, breadcrumb dan `h1` memakai “WhatsApp”. Waktu pemeriksaan berbunyi “Diperiksa pada {tanggal jam zona klinik}”. Judul kolom dan aksi mengikuti §2. Pesan toast aksi per sesi ada di tabel berikut; sumber teksnya `lang/id/whatsapp.php:7-17`, pemanggilnya `app/Http/Controllers/Admin/WhatsappConnectionController.php:54-103`.

<a id="toast-aksi-per-sesi"></a>

**Toast aksi per sesi** ({nama} = nama cabang, atau “nomor utama” untuk nomor utama)

| Aksi | Keadaan | Jenis toast | Teks |
|---|---|---|---|
| Sambung ulang | Berhasil dan perangkat lama terputus | `success` | Sambung ulang WhatsApp {nama} dimulai. Pindai kode QR baru. |
| Sambung ulang | Berhasil tetapi perangkat lama belum terputus | `warning` | Sambung ulang WhatsApp {nama} dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel, lalu pindai kode QR baru. |
| Sambung ulang | Layanan gagal | `error` | Sambung ulang WhatsApp {nama} gagal dimulai. Periksa status layanan lalu coba lagi. |
| Hubungkan | Berhasil | `success` | WhatsApp {nama} siap dihubungkan. Pindai kode QR dengan WhatsApp cabang. |
| Hubungkan | Cabang sudah punya sesi | `warning` | {nama} sudah punya sesi WhatsApp. Muat ulang halaman untuk melihat statusnya. |
| Hubungkan | Layanan gagal | `error` | WhatsApp {nama} gagal dihubungkan. Periksa status layanan lalu coba lagi. |
| Hapus sesi | Berhasil, sesi cabang | `success` | Sesi WhatsApp {nama} dihapus. Cabang kembali memakai nomor utama. |
| Hapus sesi | Berhasil, sesi nomor utama | `success` | Sesi WhatsApp nomor utama dihapus. Pindai kode QR baru. |
| Hapus sesi | Dihapus tetapi perangkat lama belum terputus | `warning` | Sesi WhatsApp {nama} dihapus, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel. |
| Hapus sesi | Sesi sudah tidak ada di layanan | `info` | Sesi WhatsApp {nama} sudah tidak ada. |
| Hapus sesi | Layanan gagal | `error` | Sesi WhatsApp {nama} gagal dihapus. Periksa status layanan lalu coba lagi. |

Test yang memeriksa kalimat-kalimat itu: `tests/Feature/Admin/WhatsappSessionActionTest.php` (semua sebelas kalimat), `WhatsappConnectionTest.php` (sambung ulang) dan `tests/Browser/WhatsappConnectionFlowTest.php` (sambung ulang berhasil dan gagal).

| Judul konfirmasi | Isi |
|---|---|
| Sambung ulang nomor utama? | Tautan WhatsApp nomor utama akan diputus sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai. |
| Sambung ulang WhatsApp {nama cabang}? | Tautan WhatsApp cabang ini akan diputus sehingga pesan cabang ini menunggu di antrean sampai kode QR baru dipindai. |
| Hapus sesi WhatsApp {nama cabang}? | Pesan cabang ini yang masih menunggu akan ditutup gagal, cabang kembali ke Belum diatur, dan pesan baru memakai nomor utama. |
| Hapus sesi WhatsApp nomor utama? | Tautan nomor utama akan dihapus dan kode QR baru disiapkan sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai. |

Tombol konfirmasi memakai “Sambung ulang” atau “Hapus sesi”. Tombol “Kembali” memakai outline. Dialog QR berjudul “Pindai kode QR WhatsApp {nama}” dengan teks alternatif “Kode QR untuk menautkan WhatsApp {nama}”. Isian {nama} memakai “nomor utama” atau nama cabang.

1. Buka WhatsApp di ponsel klinik.
2. Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.
3. Ketuk Tautkan perangkat.
4. Arahkan ponsel ke kode QR ini untuk memindainya.

Catatan di bawah gambar berbunyi “Kode QR berganti secara berkala. Bila gagal dipindai, muat ulang halaman ini.”

**Teks pasien** (netral "Jika nomor terdaftar, kode dikirim lewat WhatsApp.", "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>.", isi pesan OTP di `lang/id/otp.php:9`): [01-auth-account/ui.md](../01-auth-account/ui.md) §4. Istilah untuk pasien selalu "Kode OTP".

### B. Rancangan disetujui

Teks berikut disetujui user lewat contoh tabel dan halaman; teks yang tidak tertulis di sini ditentukan saat tiket.

| Tempat | Teks |
|---|---|
| Judul halaman antrean | Antrean pesan WhatsApp |
| Hitung mundur pesan | dikirim dalam 0:12 (bentuk menit:detik) |
| Aksi di antrean | Kirim sekarang, Kirim ulang |
| Kolom antrean | jenis, nama pasien, nomor tujuan, cabang, status, percobaan ke- |

Catatan yang harus diputuskan saat tiket `[VERIFIKASI saat tiket]`:
- Label status pesan di antrean (`attempted` = "Sedang dikirim") dan aturan "tidak memakai Terkirim atau Sampai" tetap berlaku.
- Teks kosong dan galat untuk Antrean pesan.

Teks yang dimiliki domain lain dan hanya ditautkan:
- Teks gagal OTP untuk pasien, "Sedang mengirim kode…", dan teks tanpa nomor bantuan: [01-auth-account/ui.md](../01-auth-account/ui.md) §4; kutipan rancangan di [backend.md](backend.md) §7.
- Pola teks pesan WhatsApp per jenis perubahan, petunjuk kolom Alasan, teks lonceng gagal kirim, lonceng sambungan terputus dan tersambung kembali: [09-notifications/ui.md](../09-notifications/ui.md) §4. Ambang dan penerima lonceng sambungan: [spec.md](spec.md) §4.15.
- Label dan petunjuk "Nomor bantuan klinik", "Jam layanan", masa simpan "Pengiriman WhatsApp": [11-admin-settings/ui.md](../11-admin-settings/ui.md).
- Label "Nomor kontak cabang": [02-access-organization/ui.md](../02-access-organization/ui.md).

## 5. Keadaan (memuat/kosong/galat)

### A. Keadaan sekarang

- Penyegaran manual tanpa polling. Saat daftar nomor kosong, satu sel menjangkau tujuh kolom dengan teks “Belum ada nomor WhatsApp.”
- Bila daftar sesi gagal dibaca, alert danger “Status tidak dapat diperiksa” menggantikan tabel nomor dan memuat pesan server apa adanya. Muat ulang dan pengiriman OTP Superadmin tetap tersedia.
- Bila `serviceError` terisi saat dialog QR terbuka, alert yang sama muncul di dialog, termasuk saat status kosong. Muat ulang dan Kembali tetap tersedia. Bila hanya gambar yang gagal diambil, tabel nomor tetap ada.
- Saat Perlu scan QR tanpa gambar dan tanpa galat, tampil “Kode QR belum tersedia. Tunggu beberapa detik, lalu muat ulang halaman.”
- Tersambung menampilkan “WhatsApp {nama} sudah tersambung.”
- Terputus menampilkan “WhatsApp {nama} terputus. Layanan mencoba menyambung kembali secara otomatis. Bila tetap terputus, gunakan Sambung ulang.”
- Belum diatur menampilkan “{nama cabang} belum punya sesi WhatsApp. Pilih Hubungkan untuk menyiapkan kode QR.”

**B. Rancangan disetujui**
- Cabang terputus: baris tampil "Terputus" atau "Perlu scan QR"; pesan cabang itu tetap antre ([spec.md](spec.md) §4.10) dan terlihat di halaman antrean.
- Antrean kosong, memuat, dan galat `[VERIFIKASI saat tiket]`. Tampilan status sambungan yang tidak diketahui dan hitung mundur saat sambungan terputus `[VERIFIKASI saat tiket]`.
- Status dibaca sebagai teks, bukan hanya warna ([design/06-accessibility.md](../../design/06-accessibility.md)).

## 6. Responsif (390/768/1440)

Di bawah 768 px, nama dan badge berada di baris pertama. Nilai berikutnya berlabel “Nomor:”, “Nama akun:”, “Terakhir tersambung:” dan “Gagal kirim 24 jam:”. Aksi rata kanan. Mulai 768 px tampil kepala tabel. Tinggi aksi baris 44 px di ponsel dan 32 px mulai 768 px.

Seperti pada tabel Pengguna dan Kondisi gigi, judul kolom dan isi sel dapat membungkus di antara kata pada semua lebar. Ini termasuk catatan “(memakai nomor utama)” di kolom Status. Jarak kepala dan sel mengikuti [varian tabel `viewport` saat sidebar muncul](../../design/04-components/03-tables-lists.md#tabel-dan-bingkai-gulir). Semua tombol baris terlihat tanpa menggeser tabel bila nama cabang muat atau dapat membungkus di antara kata. Di bawah 1440 px, bila satu kata dalam nama cabang lebih lebar dari kolom, pengguna mungkin perlu menggeser tabel di dalam bingkai untuk melihat aksi. Kata tersebut tetap utuh. Mulai 1280 px, tombol aksi dan menu titik tiga tampil sebaris. Di bawah 1280 px, menu titik tiga dapat turun ke bawah tombol.

Gambar QR berukuran 256 px dengan ruang putih 16 px di luar gambar. Dialog dapat digulir secara vertikal. Halaman tidak bergulir mendatar pada 390, 768 dan 1440 px. [Test Browser](tests.md) §2 memeriksa fokus, ukuran dan kontras.

Antrean pesan mengikuti [pola tabel responsif](../../design/04-components/03-tables-lists.md).

## Keputusan & alasan

- D-890 — User menghapus kartu Sehat/Bermasalah pada 19 Des 2026. Status dan kegagalan tampil per nomor. Pengiriman OTP tetap khusus Superadmin. Perubahan props dijelaskan di [spec.md](spec.md) §7.
- D-891 — User memilih jalur menu yang sama bagi kedua peran. Rincian di [sidebar](../../design/03-layout-navigation-sidebar.md).
- D-892 — “Lihat antrean” menunggu PK-44.11 agar tombol mempunyai halaman tujuan.
- D-893 — Satu aksi terlihat per baris, sisanya di menu sesuai pola tabel. Aksi yang memutus sesi meminta konfirmasi.
- D-894 — Dialog mengikuti rute QR per sesi agar Muat ulang tetap memeriksa sesi yang dipilih, tanpa polling.
- D-895 — Teks petugas di §4–5 menyebut objek dan akibat tindakan. Label “Scan QR” mengikuti keputusan user 19 Des 2026.
- D-896 — Aksi per sesi menggantikan jalur lama. Rincian di [spec.md](spec.md) §7.
- D-897 — Empat nada badge mengikuti [peta status](../../design/04-components/02-cards-alerts-badges.md) §8. Nilai kosong dibedakan dari nol dan cabang tanpa sesi menyebut pemakaian nomor utama.
- D-898 — Pada 20 Des 2026, orchestrator memilih pola tabel Pengguna dan Kondisi gigi untuk mempertahankan tujuh kolom. Judul dan isi sel boleh membungkus di semua lebar. Aksi sebaris mulai 1280 px dan menu boleh turun di bawah lebar itu. Saat semua teks dipaksa satu baris, tujuh kolom tidak muat di layar laptop 1024–1416 px sehingga tombol terdorong keluar bingkai (peninjau 3, R-1 dan R-2). Jarak sel tetap mengikuti jarak tablet hingga 1279 px karena lebar bingkai pada 1024 px sama dengan pada 768 px (sekitar 686 px) dan jarak 12 px menambah sekitar 52 px sehingga tombol keluar dari bingkai. Pada 20 Des 2026, orchestrator menerima kemungkinan gulir di dalam bingkai di bawah 1440 px untuk nama dengan kata yang melebihi lebar kolom karena `wrap-anywhere` memenggal “Bukittinggi” pada 768 px. Pilihan ini selaras dengan D-270 di [Data Table](../../design/04-components/04-data-table.md#keputusan--alasan).
