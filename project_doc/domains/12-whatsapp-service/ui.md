# Domain 12 — Service WhatsApp: ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: layar apa yang menampilkan status, antrean, dan hasil kirim WhatsApp, apa susunan dan teks yang dimiliki domain ini, dan layar domain lain mana yang tersentuh. |
| Sumber kebenaran | `resources/js/pages/admin/whatsapp.tsx`, `resources/js/pages/admin/whatsapp-queue.tsx`, komponen di §3, `app/Enums/WhatsappDeliveryState.php`, `app/Enums/WhatsappConnectionState.php`, `lang/id/whatsapp.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [11-admin-settings/ui.md](../11-admin-settings/ui.md), [01-auth-account/ui.md](../01-auth-account/ui.md), [09-notifications/ui.md](../09-notifications/ui.md), [design/03-layout-navigation.md](../../design/03-layout-navigation.md), [design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md), [design/05-ux-writing.md](../../design/05-ux-writing.md) |

Bagian A menjelaskan layar yang tersedia. Bagian B menautkan layar dan teks yang dimiliki domain lain.

## 1. Halaman

### A. Keadaan sekarang

Tabel nomor dan dialog sesi berada di Pengaturan sistem ▸ WhatsApp. Hak per aksi mengikuti [spec.md](spec.md) §2.

| Layar | Route (nama) | Berkas page | Pemilik isi |
|---|---|---|---|
| Tabel WhatsApp per nomor dan dialog sesi | `GET /admin/whatsapp` (`admin.whatsapp.show`), `admin.whatsapp.main.qr`, `admin.whatsapp.branches.qr` | `resources/js/pages/admin/whatsapp.tsx` | §2–6. Pengiriman OTP khusus Superadmin mengikuti [11-admin-settings](../11-admin-settings/ui.md) §2. |
| Antrean pesan WhatsApp | `GET /admin/whatsapp/queue` (`admin.whatsapp.queue`) | `resources/js/pages/admin/whatsapp-queue.tsx` | §2–6. Daftar menunggu dengan hitung mundur, dan pemberitahuan gagal final. |
| Lupa sandi (isi nomor; peringatan "Sistem gagal mengirim Kode OTP." dengan nomor bantuan) | `GET/POST /forgot-password` (`password.request`, `password.otp.request`) | `resources/js/pages/auth/forgot-password.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Verifikasi Kode OTP (hitung mundur, "Kirim ulang kode") | `GET /verify-otp` (`password.otp.verify`) | `resources/js/pages/auth/verify-otp.tsx` | [01-auth-account/ui.md](../01-auth-account/ui.md) |

Rute QR, sambung ulang, hubungkan dan hapus sesi ada di [backend.md](backend.md) §1. Superadmin melihat nomor utama dan semua cabang. Admin cabang hanya melihat cabang yang dipegangnya.

Superadmin melihat OTP dan pemberitahuan semua cabang di Antrean pesan WhatsApp. Admin cabang hanya melihat pemberitahuan cabangnya. Hak aksi dan jawaban 404 di luar lingkup cabang mengikuti [spec.md](spec.md) §2 dan [backend.md](backend.md) §4.

### B. Layar domain lain

Layar domain lain yang ikut berubah, hanya ditautkan:

| Layar | Perubahan | Pemilik |
|---|---|---|
| Lupa sandi dan Verifikasi Kode OTP | Keadaan sebelum hasil kirim ada ("Sedang mengirim kode…"), teks gagal dengan nomor bantuan, jeda kirim ulang bertahap | [01-auth-account/ui.md](../01-auth-account/ui.md) |
| Pengaturan sistem | "Nomor bantuan klinik", "Jam layanan" opsional, masa simpan "Pengiriman WhatsApp" | [11-admin-settings/ui.md](../11-admin-settings/ui.md) |
| Form cabang | Kolom opsional "Nomor kontak cabang" | [02-access-organization/ui.md](../02-access-organization/ui.md) |
| Pop-up konfirmasi perubahan pendaftaran, petunjuk kolom Alasan, lonceng gagal kirim, sambungan, dan layanan | Saluran WhatsApp untuk pemberitahuan | [09-notifications/ui.md](../09-notifications/ui.md) |

## 2. Susunan

### A. Keadaan sekarang

Di bawah judul **WhatsApp** ada waktu pemeriksaan dalam zona klinik, tautan **Lihat antrean** (`outline`), dan tombol **Muat ulang** (`ghost`). **Lihat antrean** berada di kiri **Muat ulang** dan tersedia bagi Superadmin dan Admin cabang. Tabel nomor mengikuti urutan server, tanpa pencarian, pengurutan atau paginasi. Tabel [Pengiriman terakhir](../11-admin-settings/ui.md) hanya tampil untuk Superadmin, di bawah tabel nomor.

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

#### Antrean pesan WhatsApp

Judul tab dan halaman “Antrean pesan WhatsApp”. Judul isi halaman tampak mulai 1024 px. Breadcrumb “WhatsApp ▸ Antrean pesan WhatsApp” dan item “WhatsApp” tetap aktif di sidebar. Bar waktu pemeriksaan memakai zona klinik dan tombol ghost “Muat ulang” dengan ikon yang sama seperti halaman WhatsApp.

- Dua kartu bertumpuk dengan judul “Menunggu dikirim” dan “Gagal terkirim”, tanpa subjudul. Keduanya memakai [Data Table](../../design/04-components/04-data-table.md) tanpa cari dan urut. Yang menunggu tanpa paginator, yang gagal memakai paginator server dengan pemilih jumlah baris.
- Kolom “Menunggu dikirim” mulai 768 px: Jenis, Penerima, Cabang, Status, Jadwal kirim, Aksi. “Penerima” memuat nama pasien di baris atas dan nomor tersamar di bawahnya (`text-muted-foreground`, `tabular-nums`). “Status” memuat badge dan di bawahnya catatan kecil “percobaan ke-{n}” (kelas teks yang sama dengan catatan “(memakai nomor utama)” di tabel nomor). Badge tidak membungkus. Ikuti urutan kirim dari server. Hanya pemberitahuan dengan `can_send_now` yang menampilkan “Kirim sekarang”. OTP dan pemberitahuan tanpa kaitan tampil dengan satu “—” untuk Penerima dan “—” untuk Cabang. Kode OTP tidak tampil.
- Kolom “Gagal terkirim” mulai 768 px: Jenis, Penerima, Cabang, Status, Gagal pada, Aksi; Penerima dan Status disusun seperti tabel menunggu. Nomor tersamar menunjukkan tujuan pengiriman sebelumnya. Bila `can_resend` benar, tampil “Kirim ulang” dan dialog konfirmasi. Bila tidak, kolom aksi menampilkan `resend_blocked_reason` dari server, termasuk “Jadwal mundur sudah berubah” ([backend.md](backend.md) §7). Bila `resend_blocked_reason` kosong, kolom aksi menampilkan satu “—” abu-abu; alasannya sudah tertulis di kolom Status.
- Pesan yang ditutup layanan karena aplikasi menjawab “tidak boleh” ([spec.md](spec.md) §4.20) tampil di daftar yang sama dengan `not_sent_reason` terisi: badge “Tidak dikirim” bernada netral (label dari server, bukan “Gagal”), dan mulai 768 px catatan kecil di bawah badge berisi teks alasan, menggantikan “percobaan ke-{n}” (kelas teks sama, tanpa label). Di bawah 768 px sel Status hanya berisi badge, dan alasan menjadi baris rincian berlabel “Alasan:” selebar kartu di bawah “Gagal pada”, supaya nama dan nomor tetap satu baris. Baris tanpa `not_sent_reason` tidak berubah. Tabel “Menunggu dikirim” tidak memuat prop itu dan tidak berubah. Kolom bersama di `admin/whatsapp-message-columns.tsx` hanya bercabang bila baris membawa `not_sent_reason`.
- Kolom Cabang tetap tampil bagi kedua peran. Kepala kolom Aksi hanya terbaca pembaca layar. Nilai kosong “—”. Badge memakai label server dan [peta nada pengiriman](../../design/04-components/02-cards-alerts-badges.md#82-status-lain).
- Percobaan (catatan “percobaan ke-{n}” di kolom Status; di ponsel baris berlabel “Percobaan:”): baris `queued` memakai “ke-{attempt + 1}” karena menampilkan percobaan berikutnya. Baris `attempted` memakai “ke-{attempt}” karena mengirim pada percobaan itu. Baris gagal memakai “ke-{attempt}” untuk percobaan terakhir. Arti hitungan antrean di layanan berasal dari `whatsapp-service/src/message-store.ts`, yang menaikkan `attempt` saat mengambil pesan untuk dikirim.
- “Kirim sekarang” langsung mengirim permintaan. Untuk “Kirim ulang”, dialog memulai fokus pada “Kembali” (`outline`) sebelum tombol “Kirim ulang” (`default`). Kembali dan Esc menutup dialog serta mengembalikan fokus ke pemicu yang masih tersedia. Tombol aksi nonaktif dan menampilkan Spinner selama memproses. Permintaan mempertahankan posisi gulir. Hasil mengikuti toast server, dan dialog menutup setelah server menjawab.
- Pembaruan data hanya lewat “Muat ulang” dan jawaban aksi. Hitung mundur di peramban memakai satu timer per halaman dan waktu `checkedAt` ditambah waktu yang berlalu sejak data diterima di peramban. Hitung mundur tidak memindah fokus atau posisi gulir dan timer dibersihkan saat tabel dilepas. Kontrak dan sumber daftar menunggu dari layanan serta daftar gagal dari database aplikasi ada di [backend.md](backend.md) §5.

## 3. Komponen domain

Halaman `resources/js/pages/admin/whatsapp.tsx` memakai komponen berikut di `resources/js/components/admin/`.

- `whatsapp-number-table.tsx` memakai [Data Table](../../design/04-components/04-data-table.md), Badge, Button dan DropdownMenu.
- `whatsapp-session-dialogs.tsx` menampilkan [dialog konfirmasi](../../design/04-components/05-overlays-feedback.md) sambung ulang dan hapus sesi.
- `whatsapp-qr-dialog.tsx` menampilkan dialog QR dan menyediakan alert gangguan layanan untuk halaman dan dialog.
- `whatsapp-delivery-table.tsx` mengikuti [Pengaturan admin](../11-admin-settings/ui.md) §3.

Halaman `resources/js/pages/admin/whatsapp-queue.tsx` memakai:
- `whatsapp-queue-table.tsx` dan `whatsapp-failed-table.tsx` untuk kolom, aksi, dan paginasi Data Table.
- `whatsapp-message-columns.tsx` untuk kolom bersama kedua tabel (Jenis, Penerima, Cabang, Status) dan `COLUMN_PADDING`; `whatsapp-send-now-button.tsx` untuk tombol “Kirim sekarang”.
- `whatsapp-countdown.ts` untuk hitung mundur dan teks jadwal.
- `whatsapp-resend-dialog.tsx` untuk konfirmasi pengiriman ulang.
- `WhatsappServiceAlert` dari `whatsapp-qr-dialog.tsx` untuk gangguan saat memuat pesan menunggu.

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

Baris `failed` yang ditutup karena jawaban “tidak boleh” ([spec.md](spec.md) §4.20) memakai label “Tidak dikirim” dari server, bukan “Gagal”.

Aturan: label tidak memakai "Terkirim" atau "Sampai", karena sistem hanya tahu pesan diterima klien WhatsApp, bukan sampai atau dibaca.

**Label status sambungan** (`WhatsappConnectionState::label()`, `app/Enums/WhatsappConnectionState.php`): Tersambung, Terputus, Perlu scan QR. "Belum diatur" untuk cabang tanpa nomor sendiri bukan nilai enum, melainkan keadaan baris tabel ([spec.md](spec.md) §6).

Judul, breadcrumb dan `h1` memakai “WhatsApp”. Waktu pemeriksaan berbunyi “Diperiksa pada {tanggal jam zona klinik}”. Judul kolom dan aksi mengikuti §2. Pesan toast aksi per sesi ada di tabel berikut. Sumber teksnya `lang/id/whatsapp.php:39–49` dan pemanggilnya `app/Http/Controllers/Admin/WhatsappConnectionController.php:54-103`.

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

**Antrean pesan WhatsApp**

| Tempat | Teks |
|---|---|
| Judul halaman dan breadcrumb akhir | Antrean pesan WhatsApp |
| Tautan dari WhatsApp | Lihat antrean |
| Waktu pemeriksaan | Diperiksa pada {tanggal jam zona klinik} |
| Judul kartu | Menunggu dikirim · Gagal terkirim |
| Jadwal `attempted` | — |
| Jadwal pengirim belum tersambung | menunggu WhatsApp tersambung |
| Jadwal pengirim tersambung, waktu tersisa | dikirim dalam {m}:{ss}, misalnya “dikirim dalam 0:12” |
| Jadwal pengirim tersambung, waktu habis | segera dikirim |
| Waktu gagal | Gagal pada {tanggal jam zona klinik}, misalnya “Gagal pada 10 Nov 2036, 16.55 WIB” |
| Label status pesan yang tidak dikirim | Tidak dikirim |
| Catatan alasan di bawah badge (mulai 768 px, tanpa label) | {teks alasan dari server}, misalnya “Jadwal mundur sudah berubah” |
| Baris rincian alasan (ponsel, di bawah “Gagal pada”) | Alasan: {teks alasan dari server}, misalnya “Alasan: Jadwal mundur sudah berubah” |
| Pengganti aksi bila alasan sudah tertulis di kolom Status | — |
| Label paginasi | Halaman daftar pesan gagal |
| Aksi baris | Kirim sekarang · Kirim ulang |
| Nama aksesibel aksi baris | Kirim sekarang pesan {nama pasien} · Kirim ulang pesan {nama pasien} |
| Judul konfirmasi | Kirim ulang pesan ke {nama pasien}? |
| Isi konfirmasi | Pesan disusun ulang dari data pendaftaran sekarang dan dikirim ke nomor penerima yang tersimpan saat ini. |
| Tombol dialog | Kembali · Kirim ulang |

Menit ditulis tanpa nol di depan dan detik dua digit. Waktu pemeriksaan dan waktu gagal memakai `formatDateTimeWithZone` dari [format tanggal](../../design/05-ux-writing.md#15-format-tanggal-jam-angka-dan-nomor-hp). Teks jenis pesan, toast, dan alasan pengiriman ulang yang diblokir berasal dari server, lihat [backend.md](backend.md) §7 “Teks petugas Antrean pesan”. Label status pengiriman mengikuti tabel di atas, teks alasan “Tidak dikirim” berasal dari server ([backend.md](backend.md) §7), dan judul kolom mengikuti §2.

### B. Teks milik domain lain

Teks yang dimiliki domain lain dan hanya ditautkan:
- Teks gagal OTP untuk pasien, "Sedang mengirim kode…", dan teks tanpa nomor bantuan: [01-auth-account/ui.md](../01-auth-account/ui.md) §4; kutipan rancangan di [backend.md](backend.md) §7.
- Pola teks pesan WhatsApp per jenis perubahan, petunjuk kolom Alasan, teks lonceng gagal kirim, gangguan dan pemulihan sambungan nomor, serta gangguan dan pemulihan layanan: [09-notifications/ui.md](../09-notifications/ui.md) §4. Perilaku pemeriksaan: [spec.md](spec.md) §4.15. Penerima: [09-notifications/spec.md](../09-notifications/spec.md) §4.9.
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

**Antrean pesan WhatsApp**
- Saat layanan tidak terjangkau, alert “Status tidak dapat diperiksa” memuat pesan server dan menggantikan tabel menunggu. Tabel gagal dan “Muat ulang” tetap tersedia.
- Menunggu kosong: “Belum ada pesan yang menunggu dikirim.” Gagal kosong: “Belum ada pesan yang gagal terkirim.” Kepala kolom serta animasi kosong bawaan Data Table tetap tampil. Daftar gagal tetap berpaginator saat kosong.
- Saat “Muat ulang” berjalan, data yang sudah dimuat tetap tampil. Tidak ada skeleton ulang.
- Saat pengirim terputus atau perlu scan QR, pesan yang masih antre menampilkan teks jadwal menunggu sambungan. Baris yang sedang dikirim menampilkan “—” di jadwal.

## 6. Responsif (390/768/1440)

Pada tabel nomor WhatsApp di bawah 768 px, nama dan badge berada di baris pertama. Nilai berikutnya berlabel “Nomor:”, “Nama akun:”, “Terakhir tersambung:” dan “Gagal kirim 24 jam:”. Aksi rata kanan. Mulai 768 px tampil kepala tabel. Tinggi aksi baris 44 px di ponsel dan 32 px mulai 768 px.

Seperti pada tabel Pengguna dan Kondisi gigi, judul kolom dan isi sel dapat membungkus di antara kata pada semua lebar. Ini termasuk catatan “(memakai nomor utama)” di kolom Status. Jarak kepala dan sel mengikuti [varian tabel `viewport` saat sidebar muncul](../../design/04-components/03-tables-lists.md#tabel-dan-bingkai-gulir). Semua tombol baris terlihat tanpa menggeser tabel bila nama cabang muat atau dapat membungkus di antara kata. Bila satu kata dalam nama cabang atau Nama akun lebih lebar dari kolom, pengguna mungkin perlu menggeser tabel di dalam bingkai untuk melihat aksi; nama cabang satu kata sepanjang 33 huruf masih muat mulai 1440 px. Kata tersebut tetap utuh. Mulai 1280 px, tombol aksi dan menu titik tiga tampil sebaris. Di bawah 1280 px, menu titik tiga dapat turun ke bawah tombol.

Gambar QR berukuran 256 px dengan ruang putih 16 px di luar gambar. Dialog dapat digulir secara vertikal. Halaman tidak bergulir mendatar pada 390, 768 dan 1440 px. [Test Browser](tests.md) §2 memeriksa fokus, ukuran dan kontras.

Pada Antrean pesan WhatsApp di bawah 768 px, nama pasien dan badge tampil paling atas. Rincian lain berlabel, diikuti aksi rata kanan. Di ponsel nomor, percobaan, dan alasan tetap berlabel “Nomor:” (sama dengan rincian nomor di halaman WhatsApp), “Percobaan:”, dan “Alasan:”. Alasan baris “Tidak dikirim” tampil sebagai baris rincian sendiri selebar kartu di bawah “Gagal pada” dan tidak berada di sel Status, sehingga nama dan label serta nilai nomor tetap satu baris di 390 px; mulai 768 px baris itu tidak tampil dan alasan menjadi catatan di bawah badge Status; label dan nilai nomor muat satu baris di samping badge pada 390 px, kecuali pada baris tabel gagal berstatus “WhatsApp terputus” (nilai turun ke bawah label, tetap utuh dan tidak menimpa badge), dan pada 320 px nilai boleh turun ke bawah labelnya tanpa halaman bergulir mendatar. Di ponsel nomor tersamar memakai ukuran dan tinta rincian biasa, sedangkan mulai 768 px kecil dan abu-abu. “ke-{n}” tidak dipenggal di semua lebar. Mulai 768 px, nama dan nomor berada di satu kolom Penerima, percobaan menjadi catatan di bawah badge Status, dan angka sejajar dengan `tabular-nums`. Susunan ini sama di 768, 1024, 1280 dan 1440 px, dan tombol aksi tampil langsung tanpa menu turun. Tombol aksi baris `outline` ukuran `sm` mengikuti target sentuh [pola tabel responsif](../../design/04-components/03-tables-lists.md#aksi-baris). Pemeriksaan Browser mencakup 390, 768, 1024, 1280 dan 1440 px, termasuk fokus pada baris dan dialog.

## Keputusan & alasan

- D-890 — User menghapus kartu Sehat/Bermasalah pada 19 Des 2026. Status dan kegagalan tampil per nomor. Pengiriman OTP tetap khusus Superadmin. Perubahan props dijelaskan di [spec.md](spec.md) §7.
- D-891 — User memilih jalur menu yang sama bagi kedua peran. Rincian di [sidebar](../../design/03-layout-navigation-sidebar.md).
- D-892 — “Lihat antrean” hadir bersama halaman tujuan Antrean pesan WhatsApp agar tautannya langsung bisa dipakai.
- D-893 — Satu aksi terlihat per baris, sisanya di menu sesuai pola tabel. Aksi yang memutus sesi meminta konfirmasi.
- D-894 — Dialog mengikuti rute QR per sesi agar Muat ulang tetap memeriksa sesi yang dipilih, tanpa polling.
- D-895 — Teks petugas di §4–5 menyebut objek dan akibat tindakan. Label “Scan QR” mengikuti keputusan user 19 Des 2026.
- D-896 — Aksi per sesi menggantikan jalur lama. Rincian di [spec.md](spec.md) §7.
- D-897 — Empat nada badge mengikuti [peta status](../../design/04-components/02-cards-alerts-badges.md) §8. Nilai kosong dibedakan dari nol dan cabang tanpa sesi menyebut pemakaian nomor utama.
- D-898 — Pada 20 Des 2026, orchestrator memilih pola tabel Pengguna dan Kondisi gigi untuk mempertahankan tujuh kolom. Judul dan isi sel boleh membungkus di semua lebar. Aksi sebaris mulai 1280 px dan menu boleh turun di bawah lebar itu. Saat semua teks dipaksa satu baris, tujuh kolom tidak muat di layar laptop 1024–1416 px sehingga tombol terdorong keluar bingkai (peninjau 3, R-1 dan R-2). Jarak sel tetap mengikuti jarak tablet hingga 1279 px karena lebar bingkai pada 1024 px sama dengan pada 768 px (sekitar 686 px) dan jarak 12 px menambah sekitar 52 px sehingga tombol keluar dari bingkai. Pada 20 Des 2026, orchestrator menerima kemungkinan gulir di dalam bingkai untuk nama cabang atau Nama akun dengan kata yang melebihi lebar kolom (nama cabang satu kata 33 huruf masih muat mulai 1440 px) karena `wrap-anywhere` memenggal “Bukittinggi” pada 768 px. Pilihan ini selaras dengan D-270 di [Data Table](../../design/04-components/04-data-table.md#keputusan--alasan).
- D-907 — Susunan dua kartu dan Data Table memakai pola halaman WhatsApp agar petugas membaca status, percobaan, tujuan, dan akibat aksi di tempat yang sudah dikenal.
- D-909 — Muat ulang dilakukan secara manual. Hitung mundur memakai waktu pemeriksaan server dan selang waktu peramban agar selisih jam perangkat tidak berpengaruh.
- D-911 — Data yang ada tetap terlihat saat penyegaran. Alert hanya menggantikan blok menunggu yang gagal dimuat, karena daftar gagal dibaca terpisah dari database aplikasi.
- D-912 — Teks jadwal membedakan pesan yang sedang diproses, pengirim yang belum tersambung, hitung mundur dan giliran yang sudah tiba.
- D-913 — Kirim sekarang langsung memajukan pesan yang sudah antre. Kirim ulang meminta konfirmasi karena membuat pesan baru. Dialog menyebut nomor penerima yang tersimpan saat ini karena nomor lama di tabel hanya mencatat pengiriman sebelumnya.
- D-914 — Pada 22 Des 2026, orchestrator menggabungkan sel yang berpasangan agar tombol “Kirim sekarang” dan “Kirim ulang” tetap tampil langsung di setiap lebar mulai 768 px. Bingkai tabel sekitar 644 px di 768 dan 1024 px, sedangkan delapan kolom membutuhkan 712–774 px. Menu turun tidak dipakai karena menyembunyikan satu-satunya aksi baris dan tetap tidak muat (sekitar 642–682 px). Penggabungan Nama pasien dengan Nomor tujuan, serta Percobaan dengan Status, membuat tabel menunggu sekitar 613–630 px (630 px dengan cabang “Tangerang Selatan”), di dalam bingkai. Tidak ada isi yang hilang. Di ponsel label nomor dipendekkan menjadi “Nomor:”, seperti halaman WhatsApp, agar label dan nilai muat satu baris di samping badge pada 390 px (keputusan orchestrator 22 Des 2026). Pengecualian: pada baris tabel gagal berstatus “WhatsApp terputus” nilai nomor boleh turun ke bawah label di 390 px, karena badge 129,7 px menyisakan ruang 148,3 px sedangkan label dan nilai butuh sekitar 150,3 px (kurang sekitar 2 px); tidak ada isi yang hilang, dan mengubah badge atau jarak sel akan menyentuh komponen bersama (keputusan orchestrator 22 Des 2026).
- D-969 — Label “Tidak dikirim”, teks alasan, dan “—” di kolom Aksi bila alasannya sama dengan penolakan Kirim ulang; rincian dan alasan di [spec.md](spec.md) §7.
- D-972 — Badge “Tidak dikirim” bernada `neutral`, bukan `danger`; alasan: pesan itu sengaja tidak dikirim karena kabarnya sudah tidak berlaku, bukan kegagalan kirim, sehingga warna bahaya hanya tersisa untuk “Gagal” dan “WhatsApp terputus” (keputusan mandor paket PK-69, 22 Des 2026).
- D-973 — Di ponsel alasan “Tidak dikirim” menjadi baris rincian berlabel “Alasan:” di bawah “Gagal pada”, bukan catatan di sel Status; alasan: catatan yang panjang di samping badge melebarkan kolom Status sehingga nama dan nomor terpenggal, melanggar D-914 (label dan nilai nomor satu baris di 390 px); keputusan mandor paket PK-69, 22 Des 2026, di dalam aturan responsif yang ada.
