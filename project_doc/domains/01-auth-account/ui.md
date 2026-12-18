# Tampilan akun dan identitas pasien

| Kunci | Isi |
|---|---|
| Tujuan | Menunjukkan halaman, komponen dan keadaan UI untuk akun, keluarga dan direktori pasien petugas. |
| Sumber kebenaran | `resources/js/pages/{auth,settings,patient/family-members,staff/patients}/`, `resources/js/layouts/`, `resources/js/components/{patients,family-members,password-reset}/`, `lang/id/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [Backend](backend.md), [Navigasi](../../design/03-layout-navigation.md), [Komponen](../../design/04-components/README.md), [Penulisan UI](../../design/05-ux-writing.md) |

## 1. Halaman

Path halaman relatif terhadap `resources/js/pages/`. Metode mutasi dan gerbang ada di [backend §1](backend.md#1-route).

| Route GET | Berkas halaman | Isi |
|---|---|---|
| `login` | `auth/login.tsx` | Masuk dengan nomor HP dan password, tautan pemulihan dan pendaftaran. |
| `register` | `auth/register.tsx` | Daftar, konfirmasi password dan baca/setujui pemberitahuan privasi. |
| `password.request` | `auth/forgot-password.tsx` | Minta Kode OTP lewat WhatsApp atau buka jalur kode reset klinik. |
| `password.otp.verify` | `auth/verify-otp.tsx` | Verifikasi Kode OTP, hasil kirim Kode OTP, status waktu dan sisa percobaan. |
| `password.manual-code` | `auth/reset-code.tsx` | Masukkan nomor HP dan kode reset dari klinik. |
| `password.new` | `auth/reset-password.tsx` | Password baru dan konfirmasi setelah salah satu jalur verifikasi. |
| `temporary-password.edit` | `auth/change-temporary-password.tsx` | Ganti password sementara atau Keluar. |
| `consent.edit` | `auth/accept-consent.tsx` | Teks, versi dan bukti setuju untuk versi aktif. |
| `password.confirm` | `auth/confirm-password.tsx` | Konfirmasi password untuk melanjutkan ke halaman terlindung. |
| `profile.edit` | `settings/profile.tsx` | Nama dan nomor HP akun, dengan aksi perubahan nomor tersendiri. |
| `phone.edit` | `settings/phone.tsx` | Ubah nomor HP setelah konfirmasi password. |
| `security.edit` | `settings/security.tsx` | Ubah password dari akun sesi. |
| `patient.family-members.index` | `patient/family-members/index.tsx` | Daftar anggota dan profil diri sendiri, tambah anggota, lengkapi identitas. |
| `staff.patients.index` | `staff/patients/index.tsx` | Direktori identitas berpaginasi, pencarian dan jalan ke profil. |
| `staff.patients.show` | `staff/patients/show.tsx` | Profil pasien, aksi identitas dan bagian terkait sesuai hak. |

## 2. Susunan

- `AuthCardLayout` menaruh nama klinik di atas kartu dengan judul, deskripsi dan form. Kerangka dipakai bersama oleh semua halaman auth. Gaya kartu, merek, gutter dan token mengikuti [komponen](../../design/04-components/README.md) dan [token](../../design/02-design-tokens.md).
- `settings/layout.tsx` menyediakan Pengaturan akun dengan tab Profil dan Keamanan. Ubah nomor HP mengikuti jalur dari Profil. Akun berperan pasien tanpa peran petugas memakai kerangka pasien dan navigasi bawah pada ponsel. Pemilihan kerangka dan judul halaman pada top bar mengikuti [navigasi](../../design/03-layout-navigation.md).
- Anggota keluarga tampil sebagai baris dengan nama, hubungan, tanggal lahir jika tersedia, penanda No. RM dan menu per pasien. Form tambah dan lengkapi memakai sheet.
- Tabel Pasien menampilkan Pasien (nama dan No. RM), Nomor HP, Akun, Kunjungan terakhir bila diizinkan, dan Aksi. Data Table menggabungkan kendali jumlah baris, pencarian serta paginasi. Hanya kolom Pasien yang dapat diurutkan. Baris per halaman bawaannya 10 dan pencarian berjalan otomatis tanpa tombol Cari.
- Profil petugas menggabungkan identitas, tombol aksi, menu bagian dan rincian pasien dalam satu panel. Isi bagian berada sesudah panel di DOM. Menu berisi Ringkasan, Kunjungan, Lampiran dan Kontrol sesuai izin. Ringkasan punya pendaftaran mendatang dan, bila diizinkan, kunjungan terakhir. Rincian bagian klinis ada di [UI rekam klinis](../06-clinical-records/ui.md).

## 3. Komponen domain

- Login memakai input telepon, password dengan kontrol tampil, tautan Lupa password dan Daftar, tanpa kotak Ingat saya. Daftar memakai isian terpisah untuk konfirmasi password dan kotak persetujuan. Tautan dalam label membuka dialog berisi teks privasi aktif, dengan penutup dialog tersendiri. Persetujuan setelah masuk menampilkan judul, versi, tanggal terbit bila tersedia, dan pemberitahuan versi baru jika akun sudah pernah menyetujui. Teks persetujuan berada di wadah bergulir dengan lebar maksimal bacaan (`max-w-prose`) dan huruf 16 px.
- Ganti password sementara dan Buat password baru menampilkan aturan dari `passwordRules`. Halaman wajib ganti dan persetujuan menyediakan Keluar. Konfirmasi password membuka field password dengan fokus awal. Profil memakai input HP hanya-baca dan tombol outline Ubah nomor HP. Form ubah HP mengisi awal nomor akun untuk ditampilkan, memakai input telepon, dan menyediakan aksi kembali.
- `AddFamilyMemberSheet` memakai nama, pilihan hubungan tanpa Diri sendiri, Nomor HP opsional dan bidang identitas opsional. `IdentityFields` di `family-member-sheets.tsx` digunakan kembali oleh sheet identitas petugas. Menu anggota memiliki nama aksesibel `Menu {nama}`. Isian Nomor HP berada paling atas `IdentityFields` dan hanya tampil untuk anggota keluarga (bukan Diri sendiri atau pasien tanpa akun), berisi nomor dalam bentuk lokal berkelompok. Sheet identitas menampilkan nama, No. RM dan nilai NIK, tanggal lahir, jenis kelamin dan alamat yang tersimpan. Alamat memakai input satu baris. "Tanggal lahir (opsional)" adalah isian tanggal berkalender `DateField` dengan pilihan bulan dan tahun dari 1900 sampai tahun berjalan menurut zona klinik; nilainya tetap terkirim sebagai `birth_date` `Y-m-d`, dan perubahan tanggal pada sheet Tambah anggota membatalkan peringatan pasien mirip seperti perubahan isian lain. Teks isian ada di [design/05-ux-writing.md §7](../../design/05-ux-writing.md#7-teks-pemilih-tanggal). Aturan HP anggota yang disepakati ada di [spesifikasi](spec.md#hp-anggota-dan-penerima-pemberitahuan).
- `PatientList` dan `PatientTable` menggunakan `can_view_detail` untuk menentukan link nama dan tombol Lihat. Akun dan HP hanya ditampilkan dari whitelist Resource. Komponen tabel, cari dan navigasi halaman mengikuti [komponen bersama](../../design/04-components/README.md).
- `PatientProfilePanel`, `PatientTabs`, `PatientInfoList` dan `PatientSummary` menyusun profil. Menu Lainnya memuat Ubah identitas, Pindahkan ke akun lain saat pasien berakun dan pemanggil diizinkan, atau Tautkan ke akun saat pasien offline. Tombol Daftarkan ke sesi mengikuti gerbang walk-in. Tab ber-URL memilih bagian via `tab`. Umur pasien dihitung di UI dari `birth_date` (`YYYY-MM-DD` tanpa zona) dengan prop bersama `clinicTimezone`.
- `AccountTransferDialog` dipakai oleh `MoveAccountDialog` dan `LinkAccountDialog`. Pemilih akun dipakai bersama dengan walk-in. Tautkan meminta nama akun tujuan, hubungan dan centang pemeriksaan identitas. Pindah memerlukan alasan dan menawarkan Akun yang sudah ada atau Buat akun baru. Opsi baru mengganti pemilih akun dengan nama dan HP. Dialog mempertahankan nilai saat galat dan fokus kembali ke pemicu saat selesai.
- Isian Kode reset di `auth/reset-code` memakai huruf 24 px dengan angka lebar sama (`tabular-nums`).
- `ManualResetDialog` meminta Cara verifikasi dan Alasan, lalu menampilkan kode dan masa berlaku satu kali. Tombol salin dan penutup tersedia di keadaan hasil. Isian alasan reset dan pemindahan memperlihatkan petunjuk “Jangan menulis NIK, alamat, atau data medis.”. Penerbitan kode dan keterbatasan target ada di [backend](backend.md#4-policy--otorisasi).

## 4. Teks UI khusus domain

| Layar | Label atau pesan |
|---|---|
| Masuk | “Masukkan nomor HP dan password Anda.”, “Nomor HP”, “Password”, “Lupa password?”, “Masuk”, “Daftar”. |
| Daftar | “Daftar akun”, “Nama lengkap”, “Nomor HP”, “Password”, dan kontrol konfirmasi password. Judul pemberitahuan dan nama klinik berasal dari props halaman. |
| Lupa password | “Kirim kode”, “Punya kode reset dari klinik?”. Setelah cek awal lolos, halaman langsung berpindah ke Verifikasi kode tanpa toast ([D-814](spec.md#7-keputusan--alasan)). |
| Verifikasi kode | Deskripsi kartu: “Masukkan kode dari WhatsApp nomor {nomor tersamar}.” ([D-815](spec.md#7-keputusan--alasan)). Hasil kirim tampil sebagai satu alert di atas isian: selama mengirim, [alert `info`](../../design/04-components/02-cards-alerts-badges.md#3-alert-inline) “Sedang mengirim kode…” tanpa spinner ([D-818](spec.md#7-keputusan--alasan)), dengan penanda kesegaran pemeriksaan di bawahnya; terkirim, alert `info` teks netral “Jika nomor terdaftar, kode dikirim lewat WhatsApp.”; gagal, alert gagal kirim yang sama dengan Lupa password (baris Kegagalan pengiriman OTP). “Kode OTP”, “Kirim ulang kode”, “Minta kode baru”. Pesan batas per menit berbunyi “Terlalu banyak percobaan memasukkan Kode OTP. Coba lagi dalam :seconds detik.”; angka detik berjalan mundur di layar ([§5](#5-keadaan)). |
| Buat password baru | Pesan batas per menit berbunyi “Terlalu banyak percobaan membuat password baru. Coba lagi dalam :seconds detik.”; angka detik berjalan mundur di layar ([§5](#5-keadaan)). |
| Kegagalan pengiriman OTP | Gagal cek awal menampilkan [alert `warning`](../../design/04-components/02-cards-alerts-badges.md#3-alert-inline) di Lupa password: “Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>.”, dengan `<nomor>` berupa tautan telepon (teks persis seperti tersimpan, `href` `tel:` tanpa spasi dan tanda hubung, `+` di depan dipertahankan). Jika nomor bantuan kosong: “Sistem gagal mengirim Kode OTP. Hubungi petugas klinik.”. Bila jam layanan diisi dan nomor ada, alert memuat kalimat kedua “Jam layanan: <jam layanan>”. Kontak bantuan juga tampil tetap di bawah tautan “Punya kode reset dari klinik?” (rata tengah, `text-sm text-muted-foreground`): “Butuh bantuan? Hubungi bantuan klinik: <nomor>.” (nomor tautan telepon) dengan baris “Jam layanan: <jam layanan>” bila jam diisi, atau “Butuh bantuan? Hubungi petugas klinik.” bila nomor kosong; baris ini disembunyikan selama alert gagal kirim tampil agar nomor tidak muncul dua kali. Hasil kirim yang gagal setelah cek awal menampilkan alert yang sama, dengan teks, tautan telepon, dan jam layanan yang sama, di Verifikasi kode (satu komponen `resources/js/components/password-reset/otp-delivery-failed-alert.tsx`). Cara aplikasi menampilkan gangguan ada di §5. |
| Pemulihan manual | “Masukkan kode reset”, “Nomor HP”, “Kode reset”, dan setelah verifikasi “Buat password baru”. |
| Tambah anggota oleh pemilik akun (peringatan mirip) | [Alert `warning`](../../design/04-components/02-cards-alerts-badges.md#3-alert-inline) di atas isian, tanpa data pasien lain: “Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.” Tombol utama berganti menjadi “Tetap tambah anggota”. Bila NIK persis sama dengan pasien lain, teksnya “Data ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik untuk melanjutkan pendaftaran.” dan tombol tetap “Simpan”. |
| Lengkapi identitas oleh pemilik akun, NIK milik pasien lain | Galat di bawah isian NIK: “NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.” |
| Ubah identitas oleh petugas, NIK milik pasien lain | Galat di bawah isian NIK: “NIK ini sudah dipakai pasien lain.” |
| Nomor HP anggota keluarga | Label “Nomor HP (opsional)”, petunjuk “Tidak dipakai untuk masuk ke akun. Contoh: 0812 3456 7890”; galat format “Nomor HP tidak valid. Contoh: 0812 3456 7890.” di bawah isian. Mengubahnya setelah peringatan pasien mirip membatalkan peringatan. |
| Tanggal lahir anggota keluarga dan pasien | Label “Tanggal lahir (opsional)”; isian kosong bertuliskan “Pilih tanggal”, tombol pengosongnya “Hapus tanggal”, sama dengan teks untuk petugas ([design/05-ux-writing.md §7](../../design/05-ux-writing.md#7-teks-pemilih-tanggal)). |
| Batas simpan anggota keluarga | Alert `warning` di atas isian, di sheet Tambah anggota dan Lengkapi identitas: “Terlalu banyak percobaan menyimpan data anggota keluarga. Coba lagi dalam <detik> detik.” |
| Pengaturan | “Profil”, “Keamanan”, “Ubah nomor HP”, “Password saat ini”, “Password baru”, “Ulangi password”, “Simpan password”. |
| Anggota keluarga | “Tambah anggota keluarga”, “Lengkapi identitas”, “Lahir” diikuti tanggal dengan `formatShortDate`. Teks bila hanya ada diri sendiri ialah “Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini.” |
| Daftar Pasien | “Cari pasien”, “Nama, nomor HP, No. RM, atau NIK”, “Detail tidak tersedia”. |
| Profil petugas | “Lainnya”, “Ubah identitas”, “Daftarkan ke sesi”, “Ringkasan”. |
| Dialog akun | “Pindahkan {nama pasien} ke akun lain?”, “Tautkan {nama pasien} ke akun?”, “Akun tujuan”, “Akun yang sudah ada”, “Buat akun baru”. |

Teks bantuan umum, format tanggal, dan label komponen ada di [penulisan UI](../../design/05-ux-writing.md).

## 5. Keadaan

- Tombol kirim dinonaktifkan selama proses. Form mengaitkan galat dengan bidang melalui `aria-invalid` dan `aria-describedby`. Masuk menampilkan limiter atau galat kredensial di atas form dan galat format pada field nomor. Dialog pemindahan dan penautan mengarahkan fokus ke bidang galat pertama dan memakai alert untuk galat umum.
- Permintaan OTP saat ini menampilkan peringatan gangguan cek awal di Lupa password dengan teks kegagalan pengiriman OTP di §4. Pada verifikasi muncul nomor tersamar, sisa percobaan netral, dan hitung mundur kirim ulang yang sama dengan jeda yang sedang berlaku (30, 60, atau 120 detik; 0 bila tidak sedang jeda), juga untuk nomor tak terdaftar. Saat habis atau terkunci, aksi Minta kode baru menuju Lupa password. Kirim ulang juga menuju Lupa password agar nomor diisi. Hasil kirim mula-mula diambil dari props halaman lalu diperiksa tiap 2 detik lewat rute cek, dan pemeriksaan berhenti begitu hasilnya terkirim atau gagal; isian kode tetap bisa dipakai di semua keadaan. Alert mengirim dan terkirim memakai `role="status"`, alert gagal memakai varian `warning` yang sama dengan Lupa password. Waktu dan aturan hasil kirim mengikuti [aturan OTP](spec.md#pemulihan-dengan-kode-otp).
- Saat mencapai batas per menit di Verifikasi kode atau Buat password baru, [alert `warning`](../../design/04-components/02-cards-alerts-badges.md#3-alert-inline) tampil di atas isian dengan sisa detik dari server saat permintaan ditolak. Angka itu berjalan mundur tiap detik di layar dengan kalimat yang sama ([D-593](spec.md#7-keputusan--alasan)); angka awal diambil dari kalimat server dan frasa “{n} detik.” tidak terpecah baris. Saat hitungan mencapai 0 peringatan hilang. Form tetap tersedia sepanjang waktu tanpa aksi “Minta kode baru”. Angka tidak diumumkan pembaca layar tiap detik. Peringatan batas masuk dan kode reset manual menampilkan angka tetap tanpa hitung mundur. Jika Kode OTP terkunci atau kedaluwarsa, alert `danger` dan aksi “Minta kode baru” menggantikan isian.
- Jika bukti reset kedaluwarsa, pengalihan kembali ke jalur OTP atau kode manual disertai peringatan. Reset berhasil membuka sesi akun dan mengarahkan ke dashboard. Galat persetujuan versi basi meminta muat ulang; bukti yang sudah sesuai tidak menampilkan layar persetujuan lagi.
- Halaman Pasien tanpa data menampilkan “Belum ada pasien.”. Pencarian tanpa hasil menampilkan arahan memeriksa ejaan dan tautan walk-in bila dapat dilakukan. Kendali paginasi membawa kata cari. Baris tanpa akses detail tetap dapat menampilkan identitas, dengan catatan tentang cakupan detail bila ada baris demikian.
- Simpan identitas, perubahan akun, perubahan HP dan sandi memberi toast dari server. Pindah ke akun baru juga menampilkan peringatan sandi sementara dari `temporaryAccountMessage`. Akun yang disarankan tidak disimpulkan dari kesamaan HP.
- Dialog petugas saat pasien walk-in mirip pasien lain ([aturan](spec.md#pasien-yang-mirip-dan-nik-unik)) berjudul “Kemungkinan pasien yang sama”. Pengantarnya “Data yang diisi mirip dengan pasien yang sudah terdaftar. Pakai data pasien yang ada bila orangnya sama.”, atau untuk NIK sama “NIK ini sudah dipakai pasien yang sudah terdaftar. Pakai data pasien tersebut, atau kosongkan NIK untuk membuat pasien baru.” Tiap kandidat menampilkan nama, No. RM, HP dan akunnya, dengan tombol outline “Pakai data ini” yang memilih pasien itu di form; petugas lalu menyimpan seperti biasa. Tombol utamanya “Tetap buat pasien baru”, atau untuk NIK sama “Kosongkan NIK”, yang mengosongkan isian dan menutup dialog tanpa mengirim. “Kembali” menutup dialog dan isian tetap ada. Fokus awal di “Kembali”. Komponennya `resources/js/components/booking/similar-patients-dialog.tsx`, dipakai halaman walk-in dan panel kalender.
- Peringatan pasien mirip dan batas simpan di sheet anggota keluarga menerima fokus saat muncul, dan isian yang sudah diketik tetap ada. Peringatan mirip beserta tombol “Tetap tambah anggota” hilang begitu nama, Nomor HP, NIK, atau tanggal lahir diubah. Teksnya ada di [§4](#4-teks-ui-khusus-domain).
- Profil memakai delimiter “—” untuk nilai yang tidak tersedia. Ringkasan aktif menjadi tujuan bila tab tidak dikenal atau tidak tersedia. Tab klinis dibatasi melalui props dan otorisasi server.

## 6. Responsif

| Lebar | Perilaku |
|---|---|
| 390 px | Kartu auth mengikuti lebar layar dengan gutter. Entri Pasien berubah menjadi daftar dua baris dalam bingkai tabel. Panel profil berada di atas isi bagian dan aksi utama mengisi lebar yang tersedia. No. RM anggota berada di bawah nama. |
| 768 px | Direktori merender tabel dengan nomor HP satu baris. Panel profil masih di atas isi bagian, dengan identitas dan informasi sejajar dalam rentang tablet. No. RM anggota berjejer dengan nama. |
| 1440 px | Direktori tetap tabel. Profil petugas memakai dua kolom, panel kiri dan isi bagian kanan, mulai breakpoint `xl`. Judul halaman yang memakai `hidden lg:block` ada di isi halaman. |

Interaksi keyboard, target sentuh dan fokus mengikuti [aksesibilitas](../../design/06-accessibility.md). Cakupan pemeriksaan lintas lebar dicatat pada [tes §2](tests.md#2-test-wajib-keamanantampilan).
