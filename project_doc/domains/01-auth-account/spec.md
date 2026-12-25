# Akun dan autentikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan siklus akun, identitas pasien dan pemulihan akses. |
| Sumber kebenaran | `routes/web.php`, `routes/settings.php`, `routes/staff.php`, `app/Actions/{Auth,Fortify,Otp,Patients,Consents}/`, `app/Policies/PatientPolicy.php`, `app/Enums/`, keputusan produk di §7 |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Backend](backend.md), [Data](data.md), [UI](ui.md), [Tes](tests.md), [Keamanan dan privasi](../../04-security-privacy.md) |

## 1. Batas domain

Registrasi, login dan sesi, persetujuan pengguna saat Daftar dan Masuk, sandi sementara, pemulihan sandi, pengaturan akun, identitas serta kepemilikan pasien, dan bagian identitas halaman Pasien petugas. Teks persetujuan yang diterbitkan dikelola di [pengaturan admin](../11-admin-settings/spec.md). Akun petugas, peran dan cabang dikelola di [akses dan organisasi](../02-access-organization/spec.md). Pencarian di panel walk-in dan pendaftaran mengikuti [pendaftaran](../04-booking/spec.md). Riwayat klinis dan No. RM mengikuti [rekam klinis](../06-clinical-records/spec.md). Layanan pengiriman dan pesan perubahan pendaftaran mengikuti [layanan WhatsApp](../12-whatsapp-service/spec.md) dan [pemberitahuan](../09-notifications/spec.md).

## 2. Peran yang terlibat

- Tamu mendaftar, masuk, atau memulihkan akun. Pengguna yang masuk menerima persetujuan, mengganti sandi sementara bila diminta, dan mengelola akun sesi.
- Pasien dengan akun mengelola identitas dan anggota keluarga dalam kepemilikannya.
- Dokter dan Asisten berizin mengelola identitas pasien serta menerbitkan kode reset untuk akun pasien dalam lingkup praktik. Akses Superadmin dan Admin cabang mengikuti [matriks peran](../02-access-organization/spec.md) dan penerapannya untuk pasien ada di [backend §4](backend.md#4-policy--otorisasi).

## 3. Kebutuhan

| ID | Kebutuhan | Diuji di |
|---|---|---|
| AUTH-01 | Daftar dengan nama lengkap, nomor HP dan password, disertai isian konfirmasi dan persetujuan. Identitas pasien tambahan bisa diisi kemudian. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-02 | Masuk dengan nomor HP dan password. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-03 | Nomor akun login dinormalisasi dan unik untuk seluruh akun, termasuk akun nonaktif. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-04 | Registrasi mandiri berlangsung tanpa Kode OTP atau pembuktian kepemilikan HP. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-05 | Profil dan identitas opsional dapat diperbarui tanpa mengubah data pendaftaran yang sudah ada. Nama pasien diri sendiri mengikuti nama Profil. | [Tes §1](tests.md#1-tc-prd--berkas-test): `Feature/Settings/ProfileUpdateTest.php` menguji langsung nama pasien diri sendiri yang ikut Profil serta pendaftaran, riwayat, dan sesi yang tetap utuh, simpan yang gagal di tengah jalan yang dibatalkan seluruhnya, dan simpan nama yang sama. |
| AUTH-06 | Akun pasien buatan petugas menyimpan hash sandi awal bersama dan wajib mengganti sandi. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-07 | Akun dengan sandi sementara wajib menyelesaikan penggantian, dengan akses dibatasi selama flag aktif. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-08 | Petugas berwenang dapat membuat akun pasien atau memakai pasien offline dalam [walk-in](../04-booking/spec.md). | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-09 | Petugas dapat memakai profil pasien berakun untuk pendaftaran baru tanpa reset sandi akun. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-10 | Pulihkan sandi dengan Kode OTP dari WhatsApp atau dengan kode reset dari klinik setelah pemeriksaan identitas. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-11 | Kode OTP berlaku 5 menit, maksimal 5 kesalahan. Kirim ulang bertahap 30 → 60 → 120 detik dan paling banyak 5 permintaan per jam per nomor serta per IP, dengan RateLimiter Laravel. Pengiriman dicoba langsung, lalu +5 dan +15 detik bila gagal sementara; kiriman yang melewati batas kirim 20 detik tidak dicoba ulang dan langsung gagal ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.11). | [Perilaku yang tersedia](tests.md#1-tc-prd--berkas-test): jeda bertahap dan batas per jam diuji di `Feature/Otp/PasswordResetOtpTest.php`, `Unit/OtpResendCooldownTest.php`, dan `Unit/ClinicConfigTest.php`. Coba ulang di layanan diuji di `whatsapp-service/test/message-policy.test.ts` dan `message-dispatcher.test.ts`; OTP aplikasi masuk antrean layanan, diuji di `Feature/Otp/PasswordResetOtpDeliveryTest.php`. |
| AUTH-12 | Pasien offline ditautkan lewat pemeriksaan identitas dan aksi petugas yang diaudit. Kesamaan HP saja tidak memindahkan, mengklaim, atau menggabungkan profil. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-13 | Sediakan keluar, rotasi sesi dan pembatas percobaan masuk. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-14 | Perubahan nomor HP dan reset sandi memerlukan otorisasi atau pembuktian identitas sesuai jalurnya. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-15 | Registrasi mewajibkan persetujuan pemrosesan data. Bukti mengikat akun dengan versi. Akun buatan petugas menyetujui versi aktif saat masuk untuk melanjutkan. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-16 | Satu akun mengelola beberapa pasien. Pemilik akun dapat melihat, menambah, melengkapi identitas, dan mendaftarkan anggota lewat [pendaftaran](../04-booking/spec.md). | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-17 | Pemilik kebutuhan No. RM adalah domain 06: lihat [spec klinis](../06-clinical-records/spec.md#413-nomor-rekam-medis-no-rm) dan [tes klinis](../06-clinical-records/tests.md). | [Tes klinis](../06-clinical-records/tests.md) |
| AUTH-18 | Identitas tambahan opsional dan dapat dilengkapi tanpa menghalangi pendaftaran. Perubahan petugas dicatat dalam audit. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| AUTH-19 | Pasien berakun dapat dipindahkan ke akun tujuan baru atau yang sudah ada. Kepemilikan akses berpindah dan No. RM serta riwayat tetap menempel pada pasien. | [Tes §1](tests.md#1-tc-prd--berkas-test) |
| OPS-08 | Cek awal WhatsApp diikuti hasil pengiriman nyata dengan pesan dan waktu seragam. Tampilkan bantuan bila gagal. | [Cek awal dan respons netral](tests.md#1-tc-prd--berkas-test). Kontak bantuan pada pesan gagal cek awal diuji di `Feature/Otp/ForgotPasswordHelpContactTest.php` dan `pages/auth/forgot-password.test.tsx`. Hasil kirim nyata dan anti-enumerasinya diuji di `Feature/Otp/PasswordResetOtpDeliveryTest.php`, `Feature/Polling/PasswordResetOtpDeliveryPollingTest.php`, `pages/auth/verify-otp.test.tsx`, dan `Browser/ForgotPasswordFlowTest.php`. |

## 4. Aturan bisnis

### Registrasi, sesi dan persetujuan

- Buat akun pasien aktif, profil diri sendiri dan bukti persetujuan aktif dalam satu transaksi. Bukti memuat akun, versi melalui FK, waktu dan IP jika tersedia. Penerimaan versi yang sama bersifat idempoten. Sumber teks aktif dan aturan penerbitan versi ada di [pengaturan admin](../11-admin-settings/spec.md).
- Masuk memakai akun aktif. Kesalahan kredensial menggunakan pesan netral. Percobaan masuk dibatasi 5 per menit untuk pasangan nomor ternormalisasi dan IP. Keamanan sesi, IP di balik proxy, dan kontrol penyimpanan sensitif mengikuti [keamanan dan privasi](../../04-security-privacy.md#auth).
- Fortify mengaktifkan registrasi. Pemulihan memakai rute OTP dan kode reset klinik. Password baru minimal delapan karakter dengan validasi yang sama di semua lingkungan. Halaman pertama sesudah masuk mengikuti peran dan gerbang akun. Lihat [akses dan organisasi](../02-access-organization/spec.md).
- Akun buatan petugas dan akun demo staging memakai `TemporaryPassword::VALUE`. Akun buatan petugas wajib mengganti sandi pada login pertama. Risiko dan aturan sandi awal dijelaskan di [keamanan dan privasi](../../04-security-privacy.md#auth). Penggantian dan reset menolak pemakaian nilai sandi sementara sebagai sandi baru.
- Akun dengan `must_change_password` hanya dapat melewati gerbang pada rute ganti sandi sementara, persetujuan, dan keluar. Akses normal juga mensyaratkan persetujuan terhadap teks aktif. Penerbitan versi aktif yang berbeda meminta persetujuan ulang saat pengguna melanjutkan.
- Profil akun menulis nama. Nomor HP akun diubah pada alur tersendiri setelah konfirmasi sandi dan harus tetap unik secara global. Perubahan nomor HP memperbarui nomor pasien diri sendiri dalam transaksi yang sama.
- Perubahan nama Profil juga memperbarui nama pasien diri sendiri, tanpa menulis ulang pendaftaran: simpan Profil menulis nama akun dan nama pasien diri sendiri dalam transaksi yang sama, tanpa catatan audit tambahan.

### Identitas, penautan, dan pemindahan

- Tiap pasien memiliki identitas dan riwayat sendiri. Tambah anggota meminta nama, dengan hubungan dan identitas tambahan opsional. Diri sendiri juga masuk daftar anggota keluarga. Pilihan hubungan untuk anggota baru mengecualikan `self`. Pemilik akun dan petugas yang berwenang dapat melengkapi NIK, tanggal lahir, jenis kelamin dan alamat. Akses keluarga dihitung dari kepemilikan pasien saat permintaan diproses.
- Alur [walk-in](../04-booking/spec.md) bisa memakai profil offline atau membuat akun pasien sementara. Pemakaian ulang pasien yang telah terhubung ke akun tidak mengubah password pemilik.
- Petugas berizin dapat mencari identitas dalam direktori pasien klinik ketika memiliki praktik yang dapat dioperasikan. NIK boleh dipakai sebagai kunci pencarian dan hanya tersedia dalam detail yang berizin. Cakupan detail dan ubah identitas diperiksa lagi terpisah. Lihat [backend §4](backend.md#4-policy--otorisasi) dan [privasi](../../04-security-privacy.md#privasi).
- Tautkan dari profil offline setelah memeriksa identitas dan mengonfirmasi pemeriksaan. Pindahkan profil yang sudah berakun dengan alasan wajib. Pilih hubungan dengan pemilik akun. Tujuan yang sudah ada harus aktif dan berperan `patient`. Hubungan `self` ditolak bila akun tujuan sudah memiliki pasien diri sendiri.
- Pindah ke akun baru membuat akun sementara tanpa membuat pasien baru. Akun tujuan hanya memuat pasien yang dipindahkan, dengan hubungan yang dipilih. Penautan dan pemindahan mengubah kepemilikan dan hubungan pada ID pasien yang tetap, dicatat dalam audit, dan tidak mengirim notifikasi. Pemilik asal kehilangan akses keluarga. Sandi akun yang sudah ada tidak berubah.

### Pasien yang mirip dan NIK unik

- Sebelum membuat pasien, sistem memperingatkan "kemungkinan pasien yang sama" bila salah satu syarat terpenuhi: NIK sama; No. HP dan tanggal lahir sama; atau nama dan tanggal lahir sama. Peringatan berlaku saat menambah anggota keluarga dan saat petugas mendaftarkan pasien walk-in. Daftar akun tidak memicunya karena form itu tidak meminta NIK atau tanggal lahir; walk-in dengan akun sementara juga tidak, karena tidak menerima NIK dan tanggal lahir. Petugas memilih memakai data pasien yang sudah ada atau tetap membuat pasien baru, dengan batas di butir berikut.
- NIK unik bila diisi. NIK boleh kosong. Bila NIK persis sama dengan NIK pasien lain, petugas hanya punya dua pilihan: memakai data pasien lama, atau mengosongkan NIK lalu membuat pasien baru. Pilihan "tetap buat" hanya tersedia untuk pemicu lain: No. HP dan tanggal lahir sama, atau nama dan tanggal lahir sama.
- Jalur yang dilakukan pasien sendiri (tambah anggota oleh pemilik akun) tidak menampilkan data pasien lain, karena menampilkan identitas pasien lain kepada pasien bertentangan dengan aturan privasi ([privasi](../../04-security-privacy.md#privasi)). Pesan peringatannya netral: tanpa nama, No. RM, No. HP, NIK, jumlah, atau pemicunya. Pendaftaran boleh dilanjutkan, kecuali bila NIK persis sama: pasien diminta menghubungi klinik. Teksnya ada di [ui §4](ui.md#4-teks-ui-khusus-domain).
- Tidak ada fitur gabung pasien. Satu pasien tetap satu ID dan satu No. RM; aturan No. RM milik [rekam klinis](../06-clinical-records/spec.md#413-nomor-rekam-medis-no-rm) dan tidak diulang di sini.
- Nama dicocokkan sama persis setelah spasi di tepinya dibuang; huruf besar dan kecil serta huruf beraksen dianggap sama. No. HP dibandingkan dalam bentuk ternormalisasi. Tanpa tanggal lahir, hanya NIK yang dapat memicu. Kandidat yang ditampilkan kepada petugas paling banyak lima: pemilik NIK lebih dulu, lalu pasien yang lebih dulu terdaftar.
- Penegasan "tetap buat" atau "tetap tambah" diperiksa ulang server pada tiap simpan. NIK yang sama selalu ditolak walau penegasan dikirim. Hak pengguna diperiksa sebelum pencarian, sehingga petugas tanpa hak tidak pernah menerima data pasien yang mirip.
- Ubah identitas oleh pemilik akun dan petugas menolak NIK milik pasien lain dan tidak menyimpan apa pun. Menyimpan ulang NIK milik pasien itu sendiri diterima.
- Pemilik akun dapat menyimpan data anggota keluarga paling banyak 10 kali per menit per akun. Tambah anggota dan Lengkapi identitas memakai satu hitungan bersama. Petugas tidak terkena batas ini.
- Penerapannya: [backend §3](backend.md#3-action), [data §1](data.md#1-tabel-milik-domain), dan [UI §4](ui.md#4-teks-ui-khusus-domain) serta [§5](ui.md#5-keadaan).

### HP anggota dan penerima pemberitahuan

Pemilik akun atau petugas dapat mengisi nomor HP anggota keluarga secara opsional. Nomor mengikuti `PhoneNumber`, disimpan ternormalisasi (`62…`), boleh sama dengan nomor lain dan tidak dipakai untuk login atau lupa sandi.

- Pemilik akun mengisinya di Tambah anggota dan Lengkapi identitas; petugas di Ubah identitas pada profil pasien.
- "Anggota keluarga" berarti pasien berakun yang hubungannya bukan Diri sendiri. Server menentukannya dari baris terkunci, bukan dari input; HP yang dikirim untuk Diri sendiri atau pasien tanpa akun diabaikan, bukan galat. Diri sendiri memakai HP akun (tabel di bawah) dan tidak punya isian ini.
- Kosong disimpan `null`; nilai yang sama setelah normalisasi tidak mengubah apa pun. Nomor ikut pemicu kemiripan "HP dan tanggal lahir sama" dengan respons netral yang sama dengan pemicu nama ([aturan](#pasien-yang-mirip-dan-nik-unik)).
- Audit: bila petugas mengubah HP anggota, catatan `update_patient_identity` hanya memuat `phone_changed: true`; nomor lama dan baru tidak disimpan. Pemilik akun tidak diaudit.
- Tambah ke akun keluarga dari alur walk-in tetap tidak menerima HP.

| Profil yang menerima pemberitahuan perubahan pendaftaran | Nomor tujuan |
|---|---|
| Pasien tanpa akun | HP pasien |
| Diri sendiri atau pemilik akun | HP akun |
| Anggota tanpa HP | HP akun induk |
| Anggota ber-HP, jadwal mundur | Anggota dan akun induk tanpa ditanya ([pemberitahuan §4.11](../09-notifications/spec.md#411-pemberitahuan-jadwal-mundur)) |
| Anggota ber-HP, kiriman petugas lainnya | Pilihan pada pop-up, anggota saja atau anggota dan akun induk |
| Anggota ber-HP, kiriman otomatis sistem | Anggota dan akun induk |

Nomor tujuan yang sama menerima satu kiriman. Pemilihan penerima menurut tabel ini dan pengirimannya sudah diterapkan (`AppointmentWhatsappRecipients`, [09-notifications/backend.md](../09-notifications/backend.md) §6.3; PK-44.8, status di [08-roadmap-status](../../08-roadmap-status.md)). Saluran, pop-up dan teks diatur di [pemberitahuan](../09-notifications/spec.md), pengirim di [layanan WhatsApp](../12-whatsapp-service/spec.md).

### Pemulihan dengan Kode OTP

- Jalankan limiter sebelum cek awal status nomor utama aplikasi. Nomor aktif yang terdaftar mendapat tantangan dan kiriman dari nomor utama lewat antrean layanan. Permintaan nomor tak terdaftar tidak mengirim pesan; kesiapan antrean diperiksa sebagai gantinya, dan keduanya memakai jendela tunggu yang sama dan panggilan penilaian yang sama. Saat pengguna meminta kode baru, tantangan aktif yang lama kedaluwarsa, sesi pemulihan hanya memegang permintaan terbaru, dan percobaan kirim kode lama berhenti karena urutan waktu (sisa risiko di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.11 butir 8).
- Verifikasi kode menampilkan keadaan pengiriman (`OtpDeliveryState`) dan memeriksanya tiap 2 detik lewat rute cek tanpa login. Hasil baru diungkap setelah 5 detik untuk semua nomor; pesan yang masih antre atau dicoba ditunggu sampai 60 detik lalu dinyatakan gagal. Untuk nomor terdaftar, hasil sukses mengikuti penerimaan oleh klien WhatsApp dan hasil gagal mengikuti kegagalan akhir; antrean yang menolak pesan juga gagal, sedangkan kodenya tetap berlaku. Nomor tak terdaftar dengan antrean siap saat permintaan mendapat hasil terkirim bila layanan tidak mengenal `request_id` (404). Untuk nomor tak terdaftar, `request_id` yang dikenal layanan membuat hasil tetap sedang mengirim sampai 60 detik lalu gagal jika keadaan itu bertahan. Bagi kedua jenis nomor, galat pemeriksaan status pesan juga membuat hasil tetap sedang mengirim sampai 60 detik lalu gagal bila galat berlanjut. Sesudah permintaan, status nomor utama dan galat pemeriksaannya tidak memengaruhi hasil kedua jenis nomor. Hasil terkirim atau gagal yang sudah pasti, untuk nomor terdaftar maupun tidak, dikunci di sesi pemulihan dan sama saat halaman dimuat ulang. Seragamkan pesan dan waktu bagi kedua jenis nomor: keduanya menjalankan panggilan layanan yang sama tiap penilaian. Lihat [risiko perbedaan waktu dan hasil](../12-whatsapp-service/spec.md) §4.11 butir 5. Gunakan [teks OTP](ui.md#4-teks-ui-khusus-domain) dan kontak bantuan pada Lupa sandi serta semua pesan gagal OTP. Sumber pengaturan kontak milik [pengaturan admin](../11-admin-settings/spec.md). Jeda kirim ulang dan coba ulang mengikuti AUTH-11. Percobaan kirim yang disepakati berjalan di [layanan WhatsApp](../12-whatsapp-service/backend.md).
- Tampilkan kontak bantuan sebagai tautan telepon dan sertakan jam layanan bila diisi pada pengaturan. Petugas yang menerima panggilan dapat membantu lewat jalur verifikasi identitas dan penerbitan kode reset klinik.
- Kode saat ini mengecek kesehatan sambungan di awal, lalu langsung membuka Verifikasi kode tanpa toast saat cek awal lolos. Gagal cek awal menampilkan teks gagal dengan nomor bantuan di Lupa password. Jeda kirim ulang bertahap 30, 60, lalu 120 detik per nomor (tahap menurut urutan permintaan yang diterima dalam satu jam nomor itu, kembali ke 30 detik saat jendela itu berakhir; IP hanya dibatasi 5 per jam) berlaku di limiter `otp-request`, dan hitung mundur di Verifikasi kode membaca sisa jeda dari limiter yang sama; permintaan yang ditolak jeda tidak memakai jatah per jam, sedangkan yang lolos limiter tetapi gagal cek awal tetap memakainya. Gagal setelah cek awal ditampilkan di Verifikasi kode dengan teks gagal dan kontak bantuan yang sama, dan coba ulang berjalan di layanan (langsung, +5, +15 detik).
- Verifikasi memakai Kode OTP enam digit. Ketika benar, token reset berlaku 15 menit dan dipakai sekali dari sesi server. Sisa percobaan dan waktu berlaku dibentuk untuk semua nomor. Reset menulis sandi baru, menghapus sesi lain dan membuat sesi login baru. Lihat [transaksi](data.md#3-transaksi--locking) dan [backend §3](backend.md#3-action).
- `POST /verify-otp` dan `POST /reset-password` masing-masing menerima paling banyak 5 percobaan per menit per IP sesuai [daftar pembatas laju](../../04-security-privacy.md#pembatas-laju). Penolakan karena batas IP mempertahankan sesi pemulihan dan tidak mengurangi sisa percobaan Kode OTP. Pengguna dapat mencoba lagi setelah waktu tunggu selama kode atau bukti verifikasi masih berlaku.

### Pemulihan dengan kode reset dari klinik

- Petugas berizin memeriksa identitas lewat cara alternatif dan mencatat cara verifikasi dan alasan, masing-masing teks bebas hingga 255 karakter. Akun sendiri tidak dapat menjadi sasaran penerbitan. Untuk sasaran akun staf, ikuti [aturan reset akun petugas](../02-access-organization/backend.md).
- Petugas menerima kode sekali tampil dan menyerahkannya kepada pemilik akun. Kode berlaku 15 menit, sekali pakai, maksimal 5 kesalahan. Kode yang diterbitkan lagi mencabut kode aktif yang lama. Pemilik akun memasukkan HP dan kode, lalu mengisi sandi baru. Sistem mengakhiri sesi lain dan mencatat aksi. Bukti audit dan notifikasi tidak memuat kode.
- Endpoint penerbitan kode reset oleh staf dan admin (`staff.patients.password-reset.store`, `admin.users.password-reset.store`) tidak dibatasi laju karena hanya dapat dipakai pengguna masuk yang berizin. Pembatas pada halaman publik Masukkan kode reset (`password.manual-code.store`) tetap berlaku.

## 5. Status & transisi

| Rekaman | Transisi |
|---|---|
| Akun | `active` dapat masuk, `inactive` ditolak. Pengaktifan dan penonaktifan dikelola di [akses dan organisasi](../02-access-organization/spec.md). |
| Sandi sementara | `must_change_password=true` membatasi akses sampai penggantian sandi atau reset yang sah menghapus flag. |
| Persetujuan | Bukti dibuat untuk versi aktif. Bukti versi lain dipertahankan. Pengguna tanpa bukti versi aktif diarahkan ke persetujuan. |
| Tantangan OTP | `pending` → `verified` saat kode benar, `locked` pada kesalahan kelima, atau `expired` saat batas verifikasi tercapai. Permintaan baru juga mengakhiri tantangan `pending` atau `verified` menjadi `expired`. Reset berhasil menandai `used`. |
| Kode reset dari klinik | Berlaku sampai `expires_at`, `used_at` terisi saat sandi ditulis, atau `revoked_at` terisi saat dicabut. Batas kesalahan diperiksa melalui `attempt_count`. |

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Akun | Identitas login dengan nomor HP dan password pada `users`. |
| Pasien | Orang yang diperiksa, disimpan pada `patients`. |
| Pemilik akun atau akun induk | Akun yang mengelola profil pasien. |
| Akun keluarga | Satu akun yang mengelola beberapa profil pasien. |
| Pasien offline | Profil pasien yang belum terhubung ke akun. |
| Persetujuan data | Bukti pengguna menerima versi tertentu. `ConsentType` didefinisikan di [pengaturan admin](../11-admin-settings/spec.md#6-istilah--enum). |
| Kode OTP | Kode pemulihan sandi lewat WhatsApp. Sebutan baku untuk pasien: [design/05 §3.2](../../design/05-ux-writing.md#32-kode-otp). |
| Kode reset dari klinik | Kode delapan karakter untuk pemulihan sandi yang diterbitkan oleh petugas. |
| Password sementara | Sandi awal bersama untuk akun yang dibuat petugas. |
| Nomor HP | `PhoneNumber::normalize` membuang spasi, tanda hubung dan tanda kurung. Masukan berawalan `+62`, `0` atau `8` diseragamkan menjadi `62` diikuti 8–13 digit. |
| Panel profil | `PatientProfilePanel`: kolom kiri halaman detail pasien petugas (`staff/patients/show`), satu kartu berisi profil, aksi, menu bagian, serta blok Identitas dan Kontak & akun. |
| Menu bagian | `PatientTabs`: daftar bagian halaman detail pasien (Ringkasan, Kunjungan, Lampiran, Kontrol) di panel profil. Bagian klinis hanya tampil bila petugas boleh membaca data klinis. |
| Ringkasan | `PatientSummary`: isi bagian Ringkasan pada halaman detail pasien, berupa kartu Pendaftaran mendatang dan Kunjungan terakhir. |
| Kunjungan terakhir | Tanggal kunjungan terbaru pasien dalam lingkup baca klinis petugas (`Visit::clinicallyViewableBy`), dikirim sebagai prop `last_visit: {started_at, timezone}` pada baris `staff/patients/index` (`StaffPatientListResource`); tampil "—" bila belum ada atau di luar lingkup; kolom tidak dikirim bagi pengguna tanpa hak baca klinis. |

| Enum | Nilai → label |
|---|---|
| `AccountStatus` | `active` → Aktif, `inactive` → Nonaktif |
| `Gender` | `male` → Laki-laki, `female` → Perempuan |
| `FamilyRelationship` | `self` → Diri sendiri, `child` → Anak, `spouse` → Pasangan, `parent` → Orang tua, `other` → Lainnya |
| `OtpStatus` | `pending` → Menunggu, `verified` → Terverifikasi, `used` → Terpakai, `expired` → Kedaluwarsa, `locked` → Terkunci |
| `OtpDeliveryState` | Tanpa label (`app/Enums/OtpDeliveryState.php`). Sesi menyimpan nilai awal dan mengunci hasil pasti secara terpisah. Browser hanya menerima hasil penilaian `otpDelivery.state`. `sending` berlaku selama jeda ungkap, saat pesan masih antre atau dicoba, saat pemeriksaan status pesan galat, atau saat layanan mengenal `request_id` nomor tak terdaftar. Jika masih menunggu pada 60 detik, hasilnya `failed`. `sent` berarti klien WhatsApp menerima pesan nomor terdaftar atau layanan menjawab 404 untuk nomor tak terdaftar dengan antrean siap. `failed` juga berlaku bila antrean menolak atau tidak siap, atau pesan nomor terdaftar gagal final atau tidak dikenal. Status nomor utama hanya menentukan kelulusan cek awal. |

Tampilan komponen panel profil, menu bagian dan ringkasan ada di [desain komponen](../../design/04-components/README.md). Istilah navigasi mengikuti [layout dan navigasi](../../design/03-layout-navigation.md).

## 7. Keputusan & alasan

- D-17 — Pengaturan tampilan bawaan kit dihapus karena aplikasi memakai satu tema.
- D-24 — Pemulihan manual mencatat cara verifikasi dan alasan agar penerbitan kode dapat ditelusuri.
- D-28 — Petugas menangani identitas dari daftar dan detail Pasien, dan akun staf buatan Superadmin melewati gerbang sandi sementara.
- D-33 — Pencatatan cara verifikasi dan alasan juga berlaku untuk Superadmin.
- D-35 — Akun yang dibuat petugas memakai satu konstanta sandi awal dengan penggantian wajib.
- D-36 — Kode reset sekali pakai dan berumur pendek mengurangi paparan pemulihan manual, dengan kode asli hanya tersedia saat diterbitkan.
- D-37 — Pembatas reset manual memakai pasangan nomor dan IP untuk membatasi tebakan kode.
- D-44 — Tes fitur bawaan kit yang dicabut menjaga batas fitur autentikasi.
- D-45 — Halaman awal mengarahkan pengguna berdasarkan sesi.
- D-47 — Halaman autentikasi memakai kerangka bersama dengan kartu formulir.
- D-49 — Normalisasi yang sama dipakai sebelum pencarian dan validasi keunikan nomor.
- D-51 — Nomor login wajib dan unik pada tingkat basis data.
- D-58 — Registrasi dan penerimaan versi pertama berhasil atau batal bersama.
- D-59 — Teks aktif dapat dibaca dari dialog sebelum centang persetujuan.
- D-60 — Login HP memakai pipeline Fortify dan pembatas per nomor serta IP, dengan audit yang dibatasi.
- D-61 — Masuk menampilkan galat di atas formulir dan hanya menawarkan masukan yang dipakai alur produk.
- D-62 — Gerbang sandi sementara memakai rute dan pembatas percobaan khusus.
- D-63 — Halaman ganti sandi sementara tetap menyediakan aksi Keluar.
- D-64 — Penerimaan mengikat ID teks yang diperlihatkan kepada pengguna.
- D-65 — Versi dan, bila tersedia, tanggal terbit membantu pengguna mengenali persetujuan yang sedang dibaca.
- D-66 — Pengaturan memakai akun sesi dan formulir tersendiri untuk nama dan sandi.
- D-67 — Tab Pengaturan mempertahankan Profil dan Keamanan dalam bahasa Indonesia.
- D-68 — Ubah nomor akun memakai konfirmasi sandi dan menyelaraskan nomor profil diri sendiri seketika.
- D-69 — Jalur ubah nomor dapat dimulai dari nomor hanya-baca di Profil.
- D-70 — Akses anggota keluarga didasarkan pada kepemilikan pasien.
- D-71 — Formulir anggota keluarga memakai sheet dan tetap menampilkan profil diri sendiri.
- D-73 — Props Inertia membawa izin efektif dan zona klinik untuk kebutuhan UI.
- D-127 — Pembuatan pasien oleh petugas memeriksa cakupan sesi dan mengaudit perubahan secara atomik.
- D-132 — Direktori identitas klinik dan akses detail menerapkan cakupan yang berbeda untuk menjaga privasi.
- D-133 — Daftar dan detail pasien menyediakan pencarian identitas serta kontrol baris sesuai akses.
- D-134 — Pindah atau tautkan akun secara eksplisit dengan pemeriksaan tujuan dan audit.
- D-135 — Dialog bersama untuk pindah dan tautkan mengarahkan petugas ke bidang yang perlu dikoreksi.
- D-145 — Akun baru hasil pemindahan memakai pasien yang sama agar riwayat dan No. RM utuh.
- D-197 — Tantangan OTP mengikat akun dan waktu penggunaan, dengan jejak pengiriman di tabel pemilik layanan.
- D-199 — Permintaan pemulihan memakai cek awal dan respons netral untuk membatasi pengungkapan keberadaan akun.
- D-200 — Token hanya berada di sesi, dipakai sekali, dan indikator percobaan ditampilkan secara netral.
- D-201 — Verifikasi menampilkan waktu tunggu netral dan mengembalikan pengguna ke form nomor untuk meminta kode lagi.
- D-204 — Penerbitan kode reset oleh petugas menolak reset sendiri dan mencatat pemeriksaan identitas.
- D-205 — Kode reset ditampilkan satu kali di dialog penerbitan.
- D-216 — Bukti tetap terikat pada versi teks untuk menentukan apakah pemilik akun harus menyetujui teks aktif.
- D-237 — Penggantian HP akun nonaktif menyelaraskan nomor pasien diri sendiri agar identitas tetap konsisten.
- D-241 — Halaman pertama menampung Admin cabang dan menampilkan keadaan tanpa akses bagi akun tanpa peran.
- D-255 — Direktori langsung menampilkan hasil berpaginasi, dengan data klinis sesuai cakupan baca.
- D-260 — Pengaturan akun di ponsel memakai kerangka pasien agar navigasi utama tetap tersedia.
- D-265 — Pengurutan daftar hanya membuka kolom yang diizinkan server, dan urutan bawaan daftar pasien petugas (`name`, lalu `id` naik) tetap menjadi kunci terakhir, supaya paginasi stabil.
- D-268 — Pencarian akun dipakai bersama oleh dialog pasien petugas dan panel walk-in, dengan gerbang walk-in pada aksi walk-in.
- D-270 — Nomor HP pada daftar pasien petugas tampil satu baris mulai 768 px agar mudah dipindai.
- D-278 — Pembatas login dibaca dari konfigurasi dan nama klinik berasal dari `APP_NAME`.
- D-280 — Persetujuan Daftar menampilkan judul pemberitahuan dan nama klinik dari aplikasi.
- D-282 — Nomor disimpan dalam format normal dan ditampilkan dalam format lokal yang mudah dibaca.
- D-283 — Nomor HP hanya-baca memakai gaya khusus agar tetap terbaca dengan status kontrol yang jelas.
- D-286 — Paginasi dan pencarian memakai kontrol bersama dengan filter yang bertahan saat berpindah halaman.
- D-340 — Panel profil memadukan aksi, navigasi bagian, dan identitas dalam satu kartu.
- D-341 — Ringkasan profil memuat pendaftaran mendatang dan kunjungan terakhir sesuai cakupan akses.
- D-342 — Kartu ringkasan menyediakan status dan keadaan kosong untuk dua kelompok data.
- D-343 — Panel kiri dan isi kanan berdampingan mulai 1280 px agar isi tetap mendapat ruang yang cukup.
- D-344 — Susunan identitas dan perpindahan bagian mengikuti ruang yang tersedia di tiap lebar.
- D-384 — Ringkasan berbagi aturan hari setempat cabang dengan kalender dan antrean.
- D-392 — Nama lengkap, tanda titik nama bergelar dan judul bagian membantu pembaca mengenali pasien dan daftar pada layar kecil.
- D-393 — Data demo memakai identitas fiktif yang dapat dikenali dari pola fixture.
- D-395 — Syarat minimum delapan karakter berlaku di semua lingkungan.
- D-413 — Risiko penggunaan satu sandi awal untuk akun buatan petugas dan akun demo staging diterima, dengan alasan yang tidak tertulis.
- D-414 — Seeder demo diizinkan pada local, testing dan staging.
- D-428 — Login dan identitas akun sesi cukup untuk dua operasi akun sendiri, ditambah sandi saat ini ketika mengubah sandi.
- D-429 — Akun Superadmin awal dibuat melalui perintah inisialisasi, dengan pengelolaan di domain akses.
- D-430 — Satu kutipan utuh menjadi rujukan teks netral OTP.
- D-431 — Label Kode OTP dipakai karena sudah dipahami pasien.
- D-432 — Simpan profil memerlukan uji langsung yang membuktikan data pendaftaran tetap utuh.
- D-444 — Galat akses mengikuti [aturan aplikasi](../../04-security-privacy.md#otorisasi-berlapis) untuk menjaga kerahasiaan objek di luar lingkup.
- D-453 — HP opsional anggota memungkinkan petugas memilih siapa yang menerima perubahan pendaftaran.
- D-472 — Pembatas berbasis IP bergantung pada proxy tepercaya untuk memperoleh alamat pengunjung.
- D-473 — Formulir reset manual membatasi alasan pada 255 karakter sesuai validasi aplikasi.
- D-478 — Pasien perlu melihat hasil kirim dengan waktu dan pesan seragam, serta jeda bertahap untuk mencegah permintaan berlebihan.
- D-479 — Kontak bantuan memberikan jalur pemulihan saat OTP gagal.
- D-480 — Nomor anggota dapat sama dengan nomor akun induk dan tujuan sama menerima satu pesan.
- D-481 — OTP memakai nomor utama aplikasi agar pengelolaan OTP terpisah dari pengirim pemberitahuan cabang.
- D-486 — Nama pasien diri sendiri mengikuti nama Profil agar identitas akun dan pasien konsisten.
- D-493 — Peringatan "kemungkinan pasien yang sama" dan NIK unik mencegah satu orang memegang dua kartu pasien dan dua No. RM, tanpa fitur gabung pasien.
- D-506 — Endpoint publik verifikasi OTP dan reset sandi dibatasi laju per menit, sedangkan penerbitan kode reset oleh staf dan admin tidak dibatasi karena hanya untuk pengguna masuk yang berizin.
- D-591 — Jatah per IP untuk verifikasi dan pembuatan password dihitung terpisah sesuai [keputusan keamanan](../../04-security-privacy-keputusan.md#keputusan--alasan) agar tiap tahap punya kesempatan sendiri.
- D-592 — Pengguna perlu mengetahui tindakan yang dibatasi dan sisa waktu tunggu dalam detik melalui [pesan tiap layar](ui.md#4-teks-ui-khusus-domain) yang disetujui user pada 13 Des 2026.
- D-593 — Peringatan batas per menit tampil di atas isian dengan form tetap tersedia agar pengguna dapat mencoba lagi tanpa meminta kode baru, dan angka detiknya berjalan mundur tiap detik di layar mulai dari angka server lalu peringatan hilang saat mencapai 0, agar pengguna melihat kapan boleh mencoba lagi tanpa memuat ulang halaman (keputusan user, 13 Des 2026).
- D-510 — Penulisan ulang sesi login database tanpa kunci hanya berisiko pada flash dan tidak menyentuh data medis, sehingga frekuensinya diukur dulu ([OQ-111](../../09-open-items.md#oq-111)) sebelum ada perubahan kode.
- D-517 — NIK yang persis sama menandakan orang yang sama, jadi petugas hanya boleh memakai data lama atau mengosongkan NIK, sedangkan "tetap buat" untuk pemicu yang lebih lemah (No. HP atau nama dengan tanggal lahir).
- D-562 — Aturan dan isi dialog petugas "pakai data lama / tetap buat" untuk peringatan pasien mirip disetujui user, dan susunannya dibuat mengikuti design system saat tiket lalu diperiksa user saat meninjau hasil paket; alasan: keputusan user 13 Des 2026 (rancangan tidak perlu dibahas dua kali).
- D-518 — Pasien sendiri tidak boleh melihat data pasien lain, jadi pesan peringatannya netral dan hanya NIK persis sama yang menghentikan pendaftaran dan mengarahkan pasien ke klinik.
- D-654 — Tahap jeda kirim ulang ditentukan oleh jumlah permintaan yang diterima untuk nomor itu dalam jendela satu jam per nomor (jendela yang sama dengan batas 5 per jam): ke-1 jeda 30 detik, ke-2 60 detik, ke-3 dan seterusnya 120 detik, kembali ke 30 detik saat jendela berakhir; jeda hanya per nomor, IP hanya dibatasi 5 per jam, dan nomor dengan format salah hanya terkena batas IP; alasan: AUTH-11 menyebut jeda per nomor tetapi tidak menyebut tahap sesudah 120 detik dan kapan kembali ke awal, sehingga dipakai jendela yang sudah ada agar tidak ada penghitung kedua.
- D-655 — `resendAfterSeconds` di Verifikasi kode adalah sisa jeda sebenarnya dari limiter jeda nomor (0 bila tidak sedang jeda), bukan selisih dari `requested_at`; alasan: jeda tidak lagi tetap dan permintaan yang gagal cek awal juga memakai jeda tanpa menulis sesi, sehingga angka limiter selalu sama dengan yang akan ditolak server, baik nomor terdaftar maupun tidak.
- D-656 — Pesan gagal kirim di Lupa password berupa Alert `warning` dengan nomor bantuan sebagai tautan telepon; kontak bantuan juga tampil tetap di halaman itu, dengan teks dari keputusan user 16 Des 2026 (teks: [ui.md](ui.md) §4); baris bantuan tetap itu disembunyikan selama Alert gagal kirim tampil, karena Alert sudah memuat nomor yang sama; contoh: WhatsApp terputus saat Rina menekan "Kirim kode", Rina melihat nomor klinik di peringatan dan mengetuknya untuk menelepon; alasan: pasien yang gagal menerima kode perlu jalan keluar yang bisa langsung dipakai (AUTH-10, OPS-08).
- D-657 — Aturan tahap dan sisa jeda ada di satu kelas pembantu `app/Support/OtpResendCooldown.php` (bukan Action karena tidak mengubah data), kueri kontak bantuan di satu metode `HelpContactResource::current()` yang dipakai Pengaturan sistem dan Lupa password, dan kelas tampilan TextLink diekspor sebagai `TEXT_LINK_CLASS` untuk tautan `tel:` yang tidak boleh memakai `Link` Inertia; alasan: satu sumber untuk tiap aturan dan tidak ada kueri atau string kelas ganda.
- D-658 — Sinkronisasi nama Profil ke pasien diri sendiri tidak dicatat di audit dan logikanya ada di `app/Actions/Auth/ChangeProfileName.php`, yang meniru `ChangePhone`; alasan: aturannya sama dengan ubah nomor HP, katalog audit tidak memuat aksi ganti nama, dan nama bukan kredensial (disetujui orchestrator, 16 Des 2026).
- D-659 — HP anggota diisi pemilik akun di Tambah anggota dan Lengkapi identitas serta petugas di Ubah identitas, normalisasi dan galat format dilakukan Action setelah Gate (otorisasi 403/404 lebih dulu dari galat format); label "Nomor HP (opsional)" dan keterangan "Tidak dipakai untuk masuk ke akun. Contoh: 0812 3456 7890" adalah keputusan user 16 Des 2026 (teks di [ui.md](ui.md#4-teks-ui-khusus-domain)), sedangkan jalur isiannya disetujui orchestrator, 16 Des 2026; contoh: Rina mengisi HP ibunya di Tambah anggota, lalu petugas mengubahnya di Ubah identitas; alasan: anggota boleh punya nomor sendiri tanpa menjadi kredensial.
- D-660 — Simpan anggota keluarga oleh pemilik akun (Tambah anggota dan Lengkapi identitas) dibatasi 10 kali per menit per akun dengan satu hitungan bersama lewat limiter `family-member-save` (`family_member_saves_per_minute`), kiriman yang ditolak validasi ikut terhitung, route petugas tidak dibatasi, dan peringatannya memakai varian `warning` sesuai [penulisan galat](../../design/05-ux-writing-galat.md) §9.2; teks penolakannya "Terlalu banyak percobaan menyimpan data anggota keluarga. Coba lagi dalam :seconds detik." juga keputusan user 16 Des 2026; contoh: 6 kali tambah dan 4 kali lengkapi dalam satu menit mencapai batas, permintaan ke-11 ditolak; alasan: keputusan user 16 Des 2026: mempersulit menebak data pasien lewat peringatan pasien mirip dan galat NIK.
- D-661 — Form Daftar akun tidak diubah; peringatan pasien mirip berlaku saat menambah anggota keluarga dan saat petugas mendaftarkan pasien walk-in, sedangkan Daftar akun dan walk-in akun sementara tidak memicunya karena tidak meminta NIK atau tanggal lahir; contoh: Budi mendaftar akun dengan nama yang sudah ada, tidak ada peringatan karena tanggal lahir tidak ditanyakan; alasan: keputusan user 16 Des 2026.
- D-662 — Pencarian ada di satu Action `FindSimilarPatients`, dipanggil `CreateWalkInAppointment` untuk pasien offline dan `AddFamilyMember` untuk anggota keluarga (jalur petugas dan pemilik akun), di dalam transaksi yang sama dan sebelum baris apa pun ditulis; `CreatePatient` tidak memeriksa karena seeder dan data uji memakainya langsung. Di jalur petugas Gate `createForStaff` diperiksa sebelum pencarian, dan untuk anggota keluarga akun induk juga dibuktikan sah lebih dulu; pada pasien offline Gate itu diperiksa dua kali (sebelum mencari dan lagi di `CreatePatient` sebelum menyimpan) karena hasil pencarian memuat identitas pasien lain. Nama dibuang spasi tepinya di PHP lalu dibandingkan kolasi kolom, sehingga beda huruf besar/kecil dan huruf beraksen dianggap sama. Penegasan dikirim sebagai `confirm_new_patient`, server selalu memeriksa ulang, dan NIK sama selalu ditolak. NIK dijaga dua lapis: validasi (`Rule::unique` di ubah identitas, pencarian di pembuatan pasien) dan indeks unik database; hanya pelanggaran `patients_nik_unique` yang diterjemahkan menjadi galat `nik` dengan teks jalurnya. Peringatan pemicu lemah tidak dijaga terhadap dua simpanan yang benar-benar bersamaan karena sifatnya peringatan; yang dijaga database hanya NIK. Alasan: satu tempat untuk aturan pencocokan dan tidak ada identitas pasien lain yang terbaca tanpa hak.
- D-663 — Petugas menerima kandidat sebagai JSON 409 di panel kalender dan sebagai flash di halaman walk-in, berisi `similar_patients` (whitelist `WalkInPatientResource` tidak ditambah) dan `similar_reason` (`nik` atau `identity`); NIK pasien lain tidak dikirim; alasan: petugas berizin memang melihat identitas pasien seluruh klinik, dan keadaan ini bukan galat isian sehingga dibedakan dari 422.
- D-664 — Pemilik akun menerima galat netral pada kunci tetap `similar_patient` dan flash `can_confirm_similar` yang hanya benar untuk pemicu lemah; respons kedua pemicu lemah identik dan daftar kandidat tidak diteruskan ke respons, flash, props, atau log; bentuk peringatannya adalah keputusan user 16 Des 2026: simpan pertama ditolak dengan peringatan, tombol utama menjadi "Tetap tambah anggota", penegasan diperiksa ulang server, dan NIK persis sama tanpa tombol lanjut (contoh: Rina menambah anak dengan nama dan tanggal lahir yang sudah terdaftar, melihat peringatan tanpa nama siapa pun, lalu menekan "Tetap tambah anggota"); alasan: pasien tidak boleh mengetahui data pasien lain maupun pemicunya.
- D-665 — Teks dialog petugas ([ui.md §5](ui.md#5-keadaan)) ditetapkan mengikuti [penulisan UI](../../design/05-ux-writing.md): "Pakai data ini" per kandidat dan satu tombol utama "Tetap buat pasien baru" atau "Kosongkan NIK", yang hanya mengosongkan isian tanpa mengirim; alasan: petugas melihat akibat tiap pilihan sebelum menyimpan.
- D-666 — Migration indeks unik NIK berhenti dengan daftar NIK ganda (hanya 4 digit terakhir, ID, dan No. RM; string kosong ganda ditulis "NIK kosong") tanpa mengubah data, dan indeks unik dibuat sebelum indeks lama dihapus; alasan: data pasien dirapikan petugas, bukan otomatis, dan DDL MySQL tidak bisa dibatalkan sehingga tabel tidak boleh sempat tanpa indeks `nik`.
- D-667 — "Anggota keluarga" (yang punya HP sendiri) ialah pasien dengan `account_user_id` terisi dan hubungan bukan Diri sendiri, ditentukan server dari baris terkunci di `UpdatePatientIdentity` (`Patient::isFamilyMember`). HP untuk Diri sendiri dan pasien tanpa akun diabaikan, bukan galat; `PatientResource` hanya mengirim `phone` untuk anggota; walk-in "Tambah ke akun keluarga" tetap tanpa HP; alasan: Diri sendiri memakai HP akun (tabel tujuan di [§HP anggota dan penerima pemberitahuan](#hp-anggota-dan-penerima-pemberitahuan)), disetujui orchestrator, 16 Des 2026.
- D-668 — Audit perubahan HP anggota oleh petugas hanya menandai bahwa nomor berubah (`phone_changed: true`, tanpa nomor lama dan baru; `before` dan `after` tetap hanya memuat NIK, tanggal lahir, jenis kelamin, alamat yang berubah); tidak ada aksi audit baru, pemilik akun tidak diaudit; keputusan user 16 Des 2026, setelah user diberi tahu aturan umum [spec-audit-aksi.md](../10-reports-audit/spec-audit-aksi.md#43-audit-aksi-milik-domain-lain) (properti audit tanpa nomor HP) dan [04-security-privacy.md](../../04-security-privacy.md#kontrol) (tidak ada penulis audit yang menyimpan nomor HP), tanpa pengecualian; contoh: petugas mengganti HP Dodi dari 0812 3456 7890 menjadi 0812 1111 2222, catatan hanya menyimpan penanda "Nomor HP berubah"; alasan: sejalan dengan D-68 (audit ganti HP akun tanpa nomor) dan D-617 (nomor kontak cabang tidak disimpan).
- D-669 — Galat NIK milik pasien lain saat pemilik akun melengkapi identitas berbunyi "NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan." dan tampil di bawah isian NIK tanpa menyimpan apa pun (teks di [ui.md](ui.md#4-teks-ui-khusus-domain)); keputusan user 16 Des 2026; contoh: Rina mengisi NIK anaknya dengan NIK yang sudah dipakai pasien lain, galat tampil di bawah isian NIK dan tidak ada yang tersimpan; alasan: pesan tidak memastikan maupun menampilkan data pasien lain.
- D-814 — Lupa password yang lolos cek awal langsung membuka Verifikasi kode tanpa toast; Verifikasi kode menampilkan satu Alert hasil kirim: `info` dengan spinner dan penanda kesegaran "Sedang mengirim kode…", `info` teks netral, atau Alert gagal kirim yang sama dengan Lupa password (D-656); rujukan aturan waktu D-809 dan nomor tak terdaftar D-810; alasan: keputusan user 18 Des 2026, hasil kirim ditampilkan di halaman tempat kode dimasukkan; spinner diubah D-818.
- D-815 — Deskripsi kartu Verifikasi kode berbunyi "Masukkan kode dari WhatsApp nomor {nomor tersamar}." (teks: [ui.md](ui.md) §4); alasan: keputusan user 18 Des 2026.
- D-818 — alert "Sedang mengirim kode…" memakai Alert info biasa tanpa spinner, dengan penanda kesegaran yang ada; mengubah D-814; alasan: design/04-components tidak punya pola ikon varian berdampingan dengan spinner (temuan peninjau T-2).
- D-555 — Harapan tiga test lama yang masih mengunci aturan lama diganti mengikuti keputusan tertulis saat tiketnya dikerjakan, tanpa mengurangi test (keputusan user, 13 Des 2026); alasan: harapan test diambil dari dokumen (TDD), bukan dari kode. Catatan test: [tests.md](tests.md#1-tc-prd--berkas-test).
- D-1066 — Ganti nama, ganti nomor HP, dan ganti nomor HP akun nonaktif mengunci pasien "diri sendiri" sebelum akun, dan mengulang satu kali bila ada pasien ditautkan di sela; alasan: urutannya sama dengan pendaftaran online dan pindah akun, dan nama akun tidak boleh berbeda dengan nama pasien tanpa galat.

## 8. Hal terbuka

- [OQ-12](../../09-open-items.md#oq-12) — Prosedur verifikasi dan deduplikasi pasien offline saat penautan masih perlu ditetapkan. Pencegahan pasien ganda saat pembuatan pasien sudah diputuskan di [§4](#pasien-yang-mirip-dan-nik-unik). [Daftar OQ](../../09-open-items.md#oq)
- [OQ-124](../../09-open-items.md#oq-124) — Sesi login yang masih aktif ikut terhapus saat sandi diganti atau di-reset dan saat akun dinonaktifkan (`InvalidateOtherSessions`), sedangkan aturan hapus permanen menyebut hanya "sesi login kedaluwarsa" (lihat [Keamanan dan privasi](../../04-security-privacy.md#privasi)).
- [OQ-111](../../09-open-items.md#oq-111) — Sesi login memakai driver database (tabel `sessions`, `config/session.php:21`); payload sesi ditulis ulang pada tiap permintaan tanpa kunci, sehingga flash dapat hilang pada permintaan paralel. Data medis tidak terdampak. Tidak ada perubahan kode sekarang: ukur dulu frekuensinya (mis. lewat test Browser), lalu putuskan. Tabel dijelaskan di [data §1](data.md#1-tabel-milik-domain).
