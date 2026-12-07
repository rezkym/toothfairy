# Akses & organisasi — spesifikasi: aturan operasional

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: aturan bisnis dokter, asisten, cabang, toleransi, pengguna, undangan, penugasan, onboarding, hak khusus, audit, inisialisasi, dan jam buka cabang (lanjutan §4 dari spesifikasi domain ini). |
| Sumber kebenaran | `app/Policies/`, `app/Actions/Admin/`, `app/Actions/Assistants/`, `app/Console/Commands/CreateSuperadminCommand.php`, `database/seeders/`, `routes/admin.php`, `routes/staff.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) (induk: batas, peran, kebutuhan, §4.1–§4.4, status, istilah, keputusan, hal terbuka), [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |

Berkas ini lanjutan §4 dari [spec.md](spec.md); pemecahan per tema, tidak ada isi dibuang. Nomor bagian (§4.5–§4.14) dipertahankan. Entri "Keputusan & alasan" untuk bagian ini ada di [spec.md §7](spec.md#7-keputusan--alasan).

## 4. Aturan bisnis (lanjutan)

### 4.5 Dokter, asisten, dan akun berperan ganda

1. **Dokter tanpa asisten** menjalankan seluruh fungsi operasional asisten untuk praktiknya sendiri (jadwal, toleransi, persetujuan, check-in, antrean). Pengecualian: pendaftaran walk-in dan pengubahan jadwal janji pasien oleh petugas dijalankan asisten atau admin, bukan dokter murni; akun yang juga asisten, admin, atau superadmin tetap memegang tugas role itu. Perluasan pengecualian ke tugas lain tidak diputuskan; tugas operasional dokter lain tetap seperti sekarang.
2. **Asisten** hanya bekerja pada pasangan dokter + cabang dari undangan yang ia terima. Contoh: asisten untuk dr. Andi di Padang dan dr. Budi di Bukittinggi tidak mengakses dr. Andi di Bukittinggi kecuali diundang.
3. **Hak operasi praktik** berlaku bagi pemilik praktik atau asisten dengan penugasan aktif pada praktik yang sah, yaitu pasangan dokter–cabang, dokter, dan cabang yang semuanya aktif, dengan pengecualian pemulihan operasional Superadmin. Dokter nonaktif menutup praktiknya di semua jalur: predikat `User::canOperatePractice` disamakan dengan scope `DoctorBranch::scopeOperableBy`. Pendaftaran baru ke praktik nonaktif ditolak untuk semua pelaku.
   Kode saat ini: `canOperatePractice` (`app/Models/User.php:126`) hanya menuntut pasangan dan cabang aktif; `scopeOperableBy` (`app/Models/DoctorBranch.php:21`) menuntut pasangan, dokter, dan cabang aktif. Sebagian Policy menambah syarat `doctor.is_active` sendiri di samping `canOperatePractice` (mis. `AppointmentSessionPolicy.php:24,50`, `AppointmentPolicy.php:50,98,125`, `PracticeSchedulePolicy.php:27`, `PatientPolicy.php:114`); Policy lain dan Action memakai `canOperatePractice` saja (`VisitPolicy.php:39,92,164`, `MedicalChangeRequestPolicy.php:36`, `DoctorPolicy.php:68`, `StaffVisibilityResource.php:38`, `GrantMedicalEditDelegation.php:28`, `RequestMedicalEditDelegation.php:30`), sehingga dokter nonaktif masih lolos pada jalur-jalur itu. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
4. **Akun dokter sekaligus asisten** boleh menyunting rekam medis pasien dokter lain lewat izin edit yang diberikan dokter itu kepada asistennya; catatan riwayat menulis jalur sebagai asisten. Aturan klinis dan audit milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md). Aplikasi belum mengikuti aturan ini: Policy klinis mendahulukan peran dokter sehingga jalur delegasi tidak dipakai oleh akun ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Terkait kalender/dashboard akun ganda: lihat §8.
5. Dokter melihat riwayat kunjungan dokter lain (ACCESS-12); aturan milik 06.

### 4.6 Kelola cabang, dokter, dan cabang praktik

**Cabang**

1. Organisasi = satu klinik, banyak cabang. Cabang dibuat Superadmin pada klinik tunggal; nama wajib (maks 150), alamat opsional, zona waktu salah satu dari `Asia/Jakarta` (WIB, bawaan), `Asia/Makassar` (WITA), atau `Asia/Jayapura` (WIT), status aktif bawaan. Zona lain tidak diterima.
2. Mengubah zona waktu dan status cabang hanya Superadmin. Admin cabang hanya nama dan alamat cabangnya. Zona waktu hanya boleh diganti bila cabang belum punya sesi mendatang; semua sesi mendatang menghalangi, termasuk yang berstatus Dibatalkan. Selain itu penggantian ditolak dengan penjelasan.
   Kode saat ini: `StoreBranchRequest.php:21` dan `UpdateBranchRequest.php:23` menerima zona IANA mana pun yang valid, dan `UpdateBranch.php:13,25` menulis zona tanpa memeriksa sesi cabang. Pemilih zona di sheet cabang masih menambahkan zona IANA lain yang sedang dipakai cabang ([ui.md §3](ui.md#3-komponen-domain)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
3. Zona waktu cabang menentukan jam sesi cabang. Tiga sumber zona waktu (zona aplikasi UTC untuk generator, zona cabang untuk jam sesi, zona klinik untuk pembersihan audit dan cadangan kalender) dijelaskan di [../../02-architecture.md](../../02-architecture.md).
4. Tambah dan ubah cabang diaudit (`branches`: `create_branch`, `update_branch`). Cabang tidak dihapus.

**Dokter**

5. Dokter dibuat Superadmin dalam satu transaksi: akun bersandi sementara (wajib ganti saat masuk pertama), role `doctor`, profil, dan ≥ 1 cabang praktik aktif; diaudit. Toleransi dokter baru `null` (belum diatur).
6. **Cabang praktik** (`doctor_branches`): Superadmin menetapkan himpunan cabang aktif dokter; melepas = `is_active=false`, menghubungkan kembali mengaktifkan baris lama. Aktif/nonaktif praktik satu cabang: Superadmin dan Admin cabang (di cabangnya).
7. **Penolakan melepas atau menonaktifkan praktik di satu cabang:** ada jadwal rutin aktif dokter itu di cabang tersebut, atau ada pendaftaran belum selesai (status `PendingApproval`, `Registered`, `Waiting`, `InService`, `Late`) pada sesi yang belum berakhir di cabang itu. **Menonaktifkan dokter global:** ditolak bila ada pendaftaran belum selesai pada sesi yang belum berakhir; jadwal rutin tidak menghalangi.
8. **Akibat nonaktif:** dokter (atau praktik di satu cabang) tidak tampil di jadwal pasien dan tidak dibuatkan sesi baru; akun, jadwal, dan riwayat tetap tersimpan. Mengaktifkan kembali: tampil lagi dan sesi baru diterbitkan sesuai jadwal.
9. Menambah dokter tidak memerlukan perubahan skema atau kode (SCHED-02).

### 4.7 Toleransi keterlambatan dokter

1. Nilai disimpan di `doctors.late_after_minutes` (menit), **satu nilai per dokter** yang berlaku untuk semua pihak; `null` = belum dikonfigurasi dan tidak ada nilai bawaan global.
2. Pada penugasan pertama, asisten wajib mengisi nilai, atau bila sudah terisi meninjau dan mengonfirmasi (boleh mengubah), sebagai bagian onboarding (§4.10). Dokter tanpa asisten mengisi sendiri.
3. Mengubah nilai menggantikan nilai lama untuk semua pihak; riwayat (siapa, kapan, nilai lama dan baru) ada di log aktivitas kelompok `doctor-settings`. Route dan panel perubahan di luar onboarding milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).
4. **Keadaan sekarang:** isian menerima bilangan bulat 1–65535 menit. Rumus Terlambat dan penandaannya (endpoint berlogin dan scheduler tiap menit; ringkasan antrean umum hanya membaca) milik [../05-queue/spec.md](../05-queue/spec.md).

Menunggu hasil sesi diskusi keterlambatan (toleransi fleksibel menurut asisten, efek domino, penandaan Terlambat, sesi lewat jam); lihat [09-open-items](../../09-open-items.md#oq). Tidak ada aturan baru yang berlaku.

### 4.8 Kelola pengguna (`admin/users`)

1. **Akun yang dibuat:** hanya akun asisten (nama dan nomor HP); bersandi sementara, wajib ganti saat masuk pertama; role `assistant`; diaudit. Akun dokter dibuat lewat kelola dokter (§4.6), akun pasien lewat pendaftaran atau petugas (domain 01). Pembuat: Superadmin (keadaan aplikasi: pemegang izin non-Admin juga, §4.1).
2. **Role yang dapat diubah dari halaman ini:** `assistant`, `admin`, `superadmin`. Role `doctor` dan `patient` dikunci (dijaga data terkait). Set role dikirim lengkap; role lain milik akun dipertahankan. Role `assistant` tidak dapat dicabut dari akun yang masih punya penugasan `active` atau `pending_configuration`. Hanya Superadmin yang mengubah role.
3. **Nonaktif/aktif akun:** menonaktifkan memutar `remember_token` dan mengakhiri semua sesi login akun itu; ditolak bila Superadmin aktif terakhir atau dokter dengan pendaftaran belum selesai pada sesi yang belum berakhir. Akun nonaktif tidak dapat masuk; data dan riwayat tetap tersimpan. Mengaktifkan kembali: masuk dengan sandi yang sama.
4. **Ganti nomor HP akun nonaktif:** hanya Superadmin, hanya akun berstatus `inactive` (status dibaca ulang di bawah kunci), bukan Superadmin utama dan bukan akun sendiri; alasan wajib (maks 255 karakter); nomor baru berbeda dari yang sekarang dan unik global. Memperbarui `users.phone` dan nomor pasien diri sendiri; nomor lama bebas dipakai mendaftar; nomor tidak dicatat di audit, alasan dicatat. Keunikan `users.phone` milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
5. **Reset sandi manual:** kewenangan: Superadmin atas akun lain (bukan Superadmin utama, bukan diri sendiri); Admin cabang atas dokter/asisten di cabangnya; reset akun sendiri ditolak (Superadmin 403; Admin cabang 404 karena akun sendiri di luar lingkup). Alur kode, cara verifikasi, alasan, dan masa berlaku milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
6. **Lingkup daftar:** Superadmin semua akun (filter nama, nomor HP, role); Admin cabang §4.3 butir 8. Perubahan hanya diaudit bila ada perubahan nyata.
7. Pencarian: kata kunci berisi angka/pemisah nomor dicocokkan ke nomor HP ternormalisasi, selain itu ke nama.

### 4.9 Undangan asisten

1. **Pembuat:** hanya dokter pemilik (role `doctor`, izin `assistants.manage`, profil dokter aktif) pada cabang praktik aktif miliknya. Tidak ada jalur Superadmin atau Admin untuk membuat undangan.
2. **Kode:** 8 karakter acak dari `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`; hanya hash SHA-256 disimpan; kode asli tampil **satu kali** pada respons pembuatan (tanpa cache), disamarkan `********` di daftar.
3. **Masa berlaku:** dipilih dokter 1–30 hari, bawaan 7 hari; sekali pakai (`max_uses` 1).
4. **Terima:** akun ber-role `assistant`; kode dipangkas dan diubah ke huruf besar; kode salah, kedaluwarsa, dicabut, sudah terpakai, atau praktik/dokter/cabang tidak aktif memberi satu pesan yang sama ("Kode undangan tidak dapat digunakan. …"). Penugasan aktif/menunggu konfigurasi untuk pasangan yang sama ditolak ("Anda sudah bergabung dengan praktik ini."). Dibatasi **5 percobaan per menit per akun**. Penerimaan memakai kunci per pasangan praktik; dua kode berbeda untuk asisten yang sama diserialkan. Bentrok lintas cabang tidak menolak penerimaan; penerimaan menampilkan peringatan (§4.10 butir 7).
5. **Pembatalan:** dokter pemilik, Admin pemegang cabang undangan, atau Superadmin; hanya undangan yang masih dapat dicabut (menunggu, belum kedaluwarsa, belum terpakai). Admin cabang lain 404; Admin tanpa cabang 403.
6. Semua tindakan undangan diaudit (`access`) tanpa memuat kode.

### 4.10 Penugasan asisten dan onboarding

1. **Penugasan** terbentuk saat asisten menerima undangan, berstatus `pending_configuration`. Asisten belum boleh beroperasi sebelum onboarding selesai. Penerimaan ulang untuk pasangan yang pernah dicabut memakai baris penugasan lama.
2. **Onboarding** (wajib pada penugasan `pending_configuration`): asisten (a) menerima undangan, (b) mengisi atau meninjau dan mengonfirmasi toleransi dokter (§4.7), (c) membuat atau meninjau dan mengonfirmasi jadwal praktik dokter di cabang itu (minimal satu jadwal aktif). Ketiganya disimpan dalam satu transaksi; gagal di salah satu membatalkan semuanya. Hasil: penugasan `active`, `configured_at` terisi.
3. **Gerbang:** sebelum onboarding selesai, asisten hanya dapat membuka halaman onboarding, menerima undangan, mengganti sandi sementara, menyetujui persetujuan data, dan keluar; halaman lain mengarahkan ke onboarding ([backend.md §4.6](backend.md#46-gerbang-onboarding-asisten)).
4. Akun asisten yang punya beberapa penugasan: onboarding berurutan per penugasan `pending_configuration`; selama masih ada penugasan `pending_configuration`, asisten diarahkan ke onboarding penugasan itu (urut id), walaupun punya penugasan `active`; asisten baru bebas bekerja bila tidak ada penugasan pending dan ada minimal satu `active`.
5. **Pencabutan penugasan:** oleh dokter pemilik; penugasan → `revoked` (`revoked_at`), tanpa hapus baris. Asisten kehilangan akses seketika atas pasangan itu; lingkup lain tidak terpengaruh. Semua delegasi edit medis `Active` pada pasangan dokter+asisten+cabang yang sama ikut dicabut (termasuk yang kedaluwarsa) dalam transaksi yang sama (aturan delegasi milik 06). Cabut ulang ditolak.
6. Durasi sesi dan kuota default yang diisi saat onboarding mengikuti aturan jadwal milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); larangan bentrok sesi dokter berlaku juga pada onboarding (aturan di [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)). Aplikasi belum menegakkan batas kuota maksimum, batas durasi terhadap jam praktik, dan larangan bentrok; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
7. **Bentrok asisten lintas cabang (peringatan):** dokter tetap dapat praktik tanpa asisten, sehingga bentrok asisten tidak pernah menolak penugasan atau sesi dokter. Bila, dengan penugasan baru itu, asisten juga ditugaskan ke dokter lain di cabang lain yang punya sesi beririsan dengan sesi dokter pada pasangan praktik yang baru, menerima undangan tetap berhasil dan pihak yang menyimpan melihat peringatan "Asisten X juga bertugas untuk dokter Y di cabang Z pada jam ini". Asisten melihat kedua sesi dan memilih sendiri; tidak ada data yang diubah otomatis. Penugasan di cabang yang sama tidak menimbulkan peringatan. Isi peringatan, jalur lain (jadwal mingguan, penyimpanan jadwal saat onboarding, generator, sesi manual, geser sesi), perlakuan generator (tidak melewati sesi karena bentrok asisten), dan rumus interval milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); rumus interval hanya ada di [data jadwal](../03-schedule-sessions/data.md#2-invarian). Dasar pemeriksaan peringatan (status penugasan yang dihitung dan status sesi yang dibandingkan) adalah catatan teknis yang ditetapkan saat tiket. Kode saat ini: pembuatan undangan tidak dapat diperiksa karena kode undangan belum terikat pada asisten tertentu; hanya penerimaan undangan yang mengenal asistennya.
   Kode saat ini: `AcceptAssistantInvite::handle` (`app/Actions/Assistants/AcceptAssistantInvite.php:20–36`) tidak memeriksa penugasan atau sesi asisten di cabang lain dan tidak menampilkan peringatan; indeks unik penugasan hanya `(doctor_id, assistant_user_id, branch_id)` (`database/migrations/2026_11_08_063001_create_doctor_assistant_assignments_table.php:21`). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

### 4.11 Hak khusus: kuota per cabang, WhatsApp cabang, nomor kontak cabang

1. **Batas kuota per cabang** (pengecualian atas aturan Superadmin-saja): batas maksimum kuota per sesi (10) dalam bentuk tabel per cabang; Superadmin menetapkan bawaan dan menerapkan massal ke semua atau satu cabang serta melihat kuota semua cabang dan perubahannya; Admin cabang hanya mengubah cabangnya. Validasi dan data milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Aplikasi belum memiliki batas ini.
2. **WhatsApp:** nomor utama (OTP) hanya Superadmin. Admin cabang boleh melihat status, scan QR, sambung ulang, hapus sesi, dan melihat/mengelola antrean pemberitahuan **cabangnya**, tanpa antrean OTP; tidak diperluas ke hal lain di luar WhatsApp. Tabel hak lengkap milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md); aturan penerima pemberitahuan milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
3. **Nomor kontak cabang:** kolom opsional data cabang, diisi Admin cabang (cabangnya) atau Superadmin; dipakai di teks pemberitahuan WhatsApp; kosong → kontak bantuan aplikasi (milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md)). Aplikasi belum memiliki kolom ini (lihat [data.md §1.2](data.md#12-branches)).

### 4.12 Audit

Perubahan di domain ini ditulis ke log aktivitas: `branches` (`create_branch`, `update_branch`), `access` (`assign_role`, `update_user_access`, `update_account_status`, `update_doctor_branches`, `update_doctor_branch_status`, `update_doctor_status`, `create_assistant_invite`, `accept_assistant_invite`, `revoke_assistant_invite`, `revoke_assignment`, `complete_assignment_onboarding`), `auth` (`create_temporary_account`, `change_phone`). Isi tidak memuat nomor HP, kode, atau data klinis. Masa simpan per kelompok: [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan); hak lihat audit: [../10-reports-audit/spec.md](../10-reports-audit/spec.md) (hak lihat tidak berubah oleh aturan masa simpan). Lima aksi delegasi edit medis, termasuk pencabutan berantai dari `revoke_assignment`, masuk kelompok "Hak ubah rekam medis", yaitu aturan masa simpan di [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan); jejak delegasinya dijelaskan di [../06-clinical-records/spec.md](../06-clinical-records/spec.md).

### 4.13 Inisialisasi dan seeder

1. **Akun Superadmin pertama** dibuat dengan `php artisan app:create-superadmin` saat instalasi (interaktif, §6 backend). Seeder hanya menyiapkan role, permission, klinik/cabang pilot, dan (di `local`, `testing`, `staging`) akun demo.
2. **Akun demo** (1 Superadmin utama, 1 Admin, 2 dokter, 2 asisten, 5 pasien, nomor fixture `62800000…`) hanya di `local`, `testing`, `staging`; tidak pernah di production. Seeder berhenti diam-diam di lingkungan lain.
3. Sandi awal bersama untuk akun buatan petugas dan akun demo adalah risiko yang diterima ([../../04-security-privacy.md](../../04-security-privacy.md)); nilainya tidak ditulis di dokumen.
4. Seeder role dan klinik idempoten dan mempertahankan pengaturan admin.

### 4.14 Jam buka cabang

1. Tiap cabang punya **jam buka** untuk setiap hari dalam seminggu dan **pengecualian per tanggal**: tutup (libur) atau buka lebih lama dari jam hari itu. Jam dan tanggal dibaca dalam zona waktu cabang ([§4.6](#46-kelola-cabang-dokter-dan-cabang-praktik)), mengikuti pola jadwal praktik.
2. Jam buka diisi oleh admin. Pembagian hak persisnya antara Superadmin dan Admin cabang mengikuti arah hak Admin cabang yang masih terbuka ([spec.md §8](spec.md#8-hal-terbuka)); dokumen ini tidak menetapkannya sebelum arah itu diputuskan.
3. Domain ini memiliki tabel ([data.md §1.10](data.md#110-jam-buka-cabang-rancangan)), layar ([ui.md §2.7](ui.md#27-pengaturan-jam-buka-cabang-rancangan)), dan hak pengaturannya. Aturan yang memakai jam buka milik domain jadwal: semua sesi (jadwal mingguan, generator, sesi manual, geser sesi) wajib berada di dalam jam buka cabang pada tanggal itu, dan tanggal sesi manual paling jauh sejauh horizon pemesanan ([../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)).
4. **Arti baris kosong:** hari yang tidak punya baris jam buka berarti TUTUP. Cabang yang tidak punya baris jam buka sama sekali berstatus "belum diatur"; sesi baru cabang itu ditolak sampai jam buka diisi, dan seeder mengisi jam buka cabang agar aturan ini terpenuhi.
5. **Mengubah dan menghapus pengecualian:** pengecualian per tanggal boleh diubah atau dihapus selama tanggalnya belum lewat; tanggal yang sudah lewat tidak dapat diubah atau dihapus.
6. **Akibat ke sesi:** memperpendek jam buka atau menandai tanggal tutup membatalkan otomatis sesi kosong di luar jam buka (status Dibatalkan, tidak dihapus), sedangkan sesi berpasien tidak disentuh dan masuk daftar "perlu ditangani". Aturan itu milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); di sini hanya ditautkan.
7. Status rancangan: aplikasi belum memiliki tabel, layar, maupun pemeriksaan jam buka, dan tidak ada layar jam buka di [design/](../../design/03-layout-navigation.md). Pola komponen umum ditautkan ke [komponen](../../design/04-components/README.md) dan teks galat ke [penulisan UI](../../design/05-ux-writing.md). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
