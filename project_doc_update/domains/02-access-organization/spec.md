# Akses & organisasi — spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: siapa boleh melakukan apa (role, permission, matriks hak akses), bagaimana klinik, cabang, dokter, admin per cabang, undangan & penugasan asisten, onboarding, dan pengguna dikelola, serta aturan, status, istilah, dan keputusan di baliknya. |
| Sumber kebenaran | `app/Policies/`, `app/Actions/Admin/`, `app/Actions/Assistants/`, `database/seeders/RoleAndPermissionSeeder.php`, `app/Console/Commands/CreateSuperadminCommand.php`, `routes/admin.php`, `routes/staff.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [../../04-security-privacy.md](../../04-security-privacy.md), [../01-auth-account/spec.md](../01-auth-account/spec.md), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |

Berkas ini memuat **aturan yang berlaku**. Bila aplikasi belum mengikuti sebuah aturan yang sudah diputuskan, aturan ditulis lebih dulu, lalu keadaan aplikasi dan pekerjaan kode terpisah disebut di tempat yang sama (rinci di [backend.md §4.8](backend.md#48-keadaan-sekarang-yang-belum-sesuai-aturan-yang-diputuskan)).

## 1. Batas domain

**Termasuk:**

- role dan permission (Spatie) dan **matriks hak akses** (definisi di §6; matriks di §4.2);
- klinik, cabang, dan Admin per cabang;
- dokter dan cabang praktik dokter;
- undangan dan penugasan asisten, serta onboarding asisten;
- kelola pengguna (`admin/users`): membuat akun asisten, mengatur role dan cabang Admin, mengaktifkan/menonaktifkan akun, mengganti nomor HP akun nonaktif, kewenangan reset sandi manual;
- inisialisasi akun Superadmin pertama dan seeder role/klinik/akun demo;
- halaman keterangan untuk akun tanpa cabang, tanpa peran, atau tanpa akses halaman.

**Tidak termasuk (ditautkan):**

| Hal | Pemilik |
|---|---|
| Tabel `users`, `AccountStatus`, login, sandi sementara dan wajib ganti, alur kode reset manual, persetujuan data, aturan penerima pemberitahuan WhatsApp | [../01-auth-account/spec.md](../01-auth-account/spec.md) |
| Jadwal praktik, sesi, kuota, durasi sesi, route dan panel toleransi keterlambatan, validasi kuota per cabang | [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| Rumus Terlambat/Tidak Hadir, antrean | [../05-queue/spec.md](../05-queue/spec.md) |
| Delegasi edit rekam medis, aturan klinis akun dokter-sekaligus-asisten | [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |
| Audit log: masa simpan per kelompok; tampilan dan hak lihat | [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan) (masa simpan); [../10-reports-audit/spec.md](../10-reports-audit/spec.md) (tampilan, hak lihat) |
| Pengaturan sistem, kondisi gigi, teks persetujuan | [../11-admin-settings/spec.md](../11-admin-settings/spec.md) |
| Halaman dan tabel WhatsApp, nomor utama/cabang, kontak bantuan, antrean pesan | [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) (di sini hanya baris hak di §4.2 dan §4.11) |
| Aturan umum otorisasi berlapis, 403/404, privasi | [../../04-security-privacy.md](../../04-security-privacy.md) |
| Menu sidebar per peran, kerangka halaman | [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md) |

## 2. Peran yang terlibat

| Peran (role) | Label | Ringkasan di domain ini |
|---|---|---|
| `patient` | Pasien | Tidak mengelola organisasi. Role dijaga data pasien; tidak diubah dari `admin/users`. |
| `assistant` | Asisten | Bekerja hanya pada pasangan **dokter + cabang** dari undangan yang ia terima (penugasan `active`). Wajib onboarding pada penugasan pertama. |
| `doctor` | Dokter | Profil dokter (`doctors`); mengundang dan mencabut asistennya; mengurus jadwal, persetujuan, antrean praktik sendiri di cabang tempat ia praktik. Role dijaga profil dokter; tidak diubah dari `admin/users`. |
| `admin` | Admin (Admin cabang) | Dibatasi cabang yang ditetapkan Superadmin. Tanpa akses rekam medis. Tanpa cabang = tidak berwenang apa pun. |
| `superadmin` | Superadmin | Mengelola semua cabang, akun, role, dokter, dan konfigurasi sistem. Tanpa akses rekam medis. |

Peran turunan dan kondisi khusus (definisi di §6):

- **Akun ganda**: satu akun boleh memegang beberapa role (mis. dokter + asisten, Admin + dokter). Tugas operasional dari setiap role dipegang; hak klinis ditentukan Policy klinis ([../06-clinical-records/spec.md](../06-clinical-records/spec.md)). `admin` dan `superadmin` tidak boleh digabung.
- **Dokter murni**: role `doctor` tanpa `assistant`, `admin`, `superadmin`.
- **Admin tanpa cabang**: role `admin` tanpa baris cabang (dan tanpa role dokter/asisten/Superadmin).
- **Superadmin utama**: Superadmin pertama; tidak dapat diubah dari aplikasi.

## 3. Kebutuhan

Kolom "Diuji di" menautkan ke [tests.md §1](tests.md#1-tc-prd--berkas-test) (pemetaan ke berkas test yang ada).

| ID | Kebutuhan | Diuji di |
|---|---|---|
| ACCESS-01 | Role dan permission memakai Spatie Laravel Permission. Seeder membuat role inti dan permission; server memblokir aksi tanpa izin. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-02 | Superadmin ada sejak instalasi; Admin opsional. Jalur inisialisasi Superadmin tidak bergantung pada akun Admin: perintah `app:create-superadmin` (§4.13). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-03 | Dokter membuat kode undangan untuk asisten. Hanya dokter berwenang membuat undangan dan melihat statusnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-04 | Penugasan dokter–asisten many-to-many: satu dokter banyak asisten dan sebaliknya, tanpa duplikasi penugasan aktif. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-05 | Pada penugasan pertama ke dokter, asisten wajib mengisi atau meninjau dan mengonfirmasi toleransi keterlambatan dokter dan konfigurasi jadwal praktik; onboarding tidak selesai bila salah satu belum lengkap atau belum dikonfirmasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-06 | Dokter dapat mencabut akses asisten; asisten yang dicabut segera kehilangan akses atas data dan aksi baru dokter itu. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-07 | Akses dibatasi menurut dokter, cabang, kepemilikan pasien, dan tindakan klinis; mengubah ID di URL/API tidak membuka data di luar lingkup. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-08 | Superadmin mengelola akun, izin (role), cabang, konfigurasi, dan audit; setiap perubahan privilege dicatat; akses konten klinis memerlukan kebijakan khusus. Admin cabang mengelola cabangnya sesuai matriks §4.2. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-09 | Tidak ada akses otomatis hanya karena label Admin: hak Admin adalah paket role `admin` ditambah cabang yang ditetapkan Superadmin; Admin tanpa cabang tidak berwenang apa pun. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-10 | Dokter dapat mendelegasikan aksi edit medis terbatas kepada asisten terkait. Aturan milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md); pencabutan berantai saat penugasan dicabut ada di §4.10. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-11 | Dokter tanpa asisten dapat menjalankan seluruh fungsi operasional asisten untuk praktiknya sendiri, kecuali walk-in dan pengubahan jadwal janji pasien oleh petugas (§4.5). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-12 | Dokter boleh melihat riwayat kunjungan dan catatan medis pasien dari dokter lain; mengedit catatan kunjungan dokter lain tidak diizinkan kecuali lewat izin edit (§4.5). Aturan milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-01 | Satu klinik dengan banyak cabang sejak awal; semua jadwal, sesi, dan laporan dapat ditautkan ke `branch_id`. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-02 | Banyak dokter dapat aktif dan ditambahkan kapan saja tanpa perubahan skema atau kode. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Toleransi keterlambatan disimpan per dokter (satu nilai berlaku); asisten/dokter berwenang dapat mengubahnya; riwayat perubahan tersimpan (§4.7). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| OPS-07 | Pengaturan cabang, status dokter, dan kebijakan operasional tersedia sesuai permission tanpa mengedit database manual. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BR-09 | Toleransi keterlambatan adalah pengaturan milik dokter (satu nilai), wajib diisi/dikonfirmasi asisten pada penugasan pertama atau oleh dokter sendiri bila tanpa asisten. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BR-10 | Dokter dapat mengundang beberapa asisten; asisten dapat menangani beberapa dokter. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BR-17 | Data cabang tersedia sejak awal; pilot satu klinik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BR-28 | Dokter tanpa asisten menjalankan sendiri fungsi asisten untuk praktiknya, kecuali walk-in dan ubah jadwal janji pasien oleh petugas. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-11 | Banyak dokter dan cabang: tidak ada kebocoran antar lingkup. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-12 | Dokter membuat undangan dan asisten menerima; asisten tidak memperoleh akses sebelum menerima. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-13 | Onboarding tanpa toleransi atau jadwal ditolak. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-14 | Toleransi tunggal per dokter: perubahan oleh asisten lain menggantikan nilai lama dan keduanya tercatat. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-36 | Mengubah ID di URL di luar lingkup dokter/cabang ditolak tanpa kebocoran data. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| TC-50 | Dokter tanpa asisten menjalankan jadwal, persetujuan, dan antrean tanpa penugasan asisten. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |

Keputusan diskusi (ID lama dipertahankan):

| ID | Isi | Diuji di |
|---|---|---|
| Q6 | Pasien, Asisten, Dokter, dan Superadmin memakai kontrol akses berbasis role. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| Q11 | Admin opsional; role inti dan Superadmin disiapkan saat inisialisasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| Q12 | Klinik mendukung banyak dokter dan menunjuk drg. Heidi Mariska sebagai PIC. | belum ada test |
| Q18, Q31 | Pilot satu klinik, struktur cabang tersedia sejak awal. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| Q33 | Toleransi tidak memakai default global; dikonfirmasi saat onboarding bersama jadwal praktik. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| Q37 | Dokter mengundang asisten dalam relasi many-to-many. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| Q60 | Dokter tanpa asisten menangani tugas operasional praktiknya, dengan pengecualian walk-in dan ubah jadwal janji pasien. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |

## 4. Aturan bisnis

### 4.1 Model hak akses

1. **Hak hanya berasal dari role**, ditambah lingkup: cabang yang dipegang Admin, profil dokter, dan penugasan asisten. **Izin langsung per akun tidak ada.** Akun tanpa role tidak punya akses.
2. Izin Spatie saja tidak cukup: setiap permintaan juga memeriksa kepemilikan, `branch_id`, `doctor_id`, penugasan aktif, status, dan visibilitas ([../../04-security-privacy.md](../../04-security-privacy.md)).
3. **Operasi khusus Superadmin mensyaratkan role `superadmin`** (bukan sekadar izin): membuat cabang, membuat akun petugas, membuat dokter, menghubungkan cabang dokter dan mengubah status dokter global, mengubah role dan cabang Admin, mengubah zona waktu dan status cabang, pengaturan sistem, kondisi gigi, teks persetujuan, serta nomor utama WhatsApp. Pengecualian yang diputuskan: batas kuota per cabang (§4.11) dan WhatsApp per cabang (§4.11) oleh Admin cabang.
4. Dokter tetap mengurus praktik sendiri di cabang tempat ia praktik (tanpa walk-in); asisten hanya pasangan dokter + cabang dari undangan; Superadmin dan Admin tanpa rekam medis.
5. Tabel role/permission dan label ada di §6; pemetaan role→permission ditetapkan `RoleAndPermissionSeeder`.

**Keadaan aplikasi:** aplikasi masih memungkinkan pemberian izin langsung per akun non-Admin (sheet "Ubah role dan izin", 13 izin yang dapat ditetapkan), dan beberapa Policy memeriksa izin, bukan role (daftar di [backend.md §4.8](backend.md#48-keadaan-sekarang-yang-belum-sesuai-aturan-yang-diputuskan)). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md): hilangkan pemberian izin langsung (aksi, request, props, UI, test), lepaskan izin langsung yang ada satu kali dengan audit, pasang syarat role pada Policy operasi khusus Superadmin, dan hapus lingkup audit `all` bagi pemegang izin tanpa role.

### 4.2 Matriks hak akses

Legenda: ✓ boleh; ✗ tidak. "Keadaan sekarang" hanya ditulis bila berbeda dari aturan.

| Aksi | Superadmin | Admin cabang | Dokter | Asisten | Pasien |
|---|---|---|---|---|---|
| Buat cabang baru | ✓ semua | ✗ | ✗ | ✗ | ✗ |
| Ubah data cabang | ✓ semua (nama, alamat, zona waktu, status) | nama dan alamat cabangnya | ✗ | ✗ | ✗ |
| Buat akun petugas (asisten) | ✓ | ✗ | ✗ | ✗ | ✗ |
| Reset sandi, nonaktif/aktif akun | ✓ (Superadmin utama tidak tersentuh) | dokter dan asisten di cabangnya | ✗ | ✗ | ✗ |
| Ganti nomor HP akun nonaktif | ✓ | ✗ | ✗ | ✗ | ✗ |
| Ubah role dan cabang Admin | ✓ | ✗ | ✗ | ✗ | ✗ |
| Tambah dokter, hubungkan cabang, status dokter global | ✓ | aktif/nonaktif praktik dokter di cabangnya | ✗ | ✗ | ✗ |
| Jadwal, sesi, kuota, toleransi | ✓ semua | praktik di cabangnya | praktik sendiri di cabang tempat ia praktik | pasangan dokter+cabang dari undangan (penugasan `active`) | ✗ |
| Persetujuan pendaftaran, antrean | ✓ semua | cabangnya | praktik sendiri | pasangan dokter+cabang | melihat antrean sendiri |
| Walk-in, ubah jadwal janji pasien | ✓ | cabangnya | ✗ | pasangan dokter+cabang | booking sendiri dan keluarga |
| Undang asisten | ✗ | ✗ (membatalkan undangan cabangnya ✓) | ✓ untuk dirinya | menerima undangan | ✗ |
| Rekam medis dan odontogram | ✗ | ✗ | isi/ubah; lihat riwayat dokter lain | lihat, ajukan perubahan, edit lewat delegasi | bagian yang dibuka dokter |
| Laporan | ✓ semua | cabangnya | praktiknya | pasangan dokter+cabang | ✗ |
| Audit log | ✓ semua | cabangnya, tanpa log medis | praktiknya + log medis pasien yang ia tangani | praktik dokter yang dibantu, tanpa log medis | ✗ |
| Pengaturan sistem, kondisi gigi, teks persetujuan | ✓ | ✗ | ✗ | ✗ | ✗ |
| WhatsApp: nomor utama (scan QR, sambung ulang, hapus sesi), kontak bantuan aplikasi, masa simpan pengiriman | ✓ | ✗ | ✗ | ✗ | ✗ |
| WhatsApp: nomor cabang (status, scan QR, sambung ulang, hapus sesi), antrean pesan pemberitahuan, nomor kontak cabang | ✓ semua cabang | cabangnya | ✗ | ✗ | ✗ |
| Batas kuota per cabang | ✓ semua/satu cabang | cabangnya | ✗ | ✗ | ✗ |
| Cari pasien (walk-in) | seluruh klinik, identitas saja | sama | tidak berlaku (dokter tidak walk-in) | sama | tidak berlaku |

Catatan matriks:

- Cakupan Admin cabang ("cabangnya") sama dengan lingkup di §4.3.
- Masa simpan per kelompok milik [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan); hak lihat audit per kelompok milik [../10-reports-audit/spec.md](../10-reports-audit/spec.md); hak lihat tidak berubah oleh aturan masa simpan.
- Cari pasien walk-in memakai cakupan seluruh klinik dengan identitas saja; aturan milik [../04-booking/spec.md](../04-booking/spec.md).
- Baris WhatsApp: halaman, tabel, dan antrean pesan milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md). Aplikasi belum mengikuti baris WhatsApp cabang (route masih hanya untuk role `superadmin`); pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Baris "Batas kuota per cabang": validasi dan bentuk tabel milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Aplikasi belum memiliki batas per cabang; pekerjaan kode terpisah.
- Keadaan sekarang untuk baris yang menyebut Superadmin saja: pemegang izin (`branches.manage`, `users.manage`, dan sebagainya) non-Admin masih lolos Policy (lihat §4.1).
- Arah "Admin cabang boleh melakukan apa pun di sistem cabangnya" belum menjadi aturan; matriks di atas adalah keadaan yang berlaku (§8).

### 4.3 Admin cabang

1. **Penetapan:** hanya Superadmin menetapkan satu atau lebih cabang aktif untuk akun ber-role `admin` lewat sheet "Ubah role dan izin" (`admin/users`). Admin wajib punya ≥ 1 cabang; cabang hanya berlaku untuk role `admin`; Admin tidak boleh digabung `superadmin`; Admin tidak menerima izin tambahan. Kaitan ke cabang yang kemudian dinonaktifkan dipertahankan.
2. **Paket izin role `admin`** (10): `appointments.manage`, `patients.manage`, `patients.move-account`, `schedules.manage`, `queue.manage`, `reports.view`, `reports.export`, `users.manage`, `branches.manage`, `audit-log.view`. Tanpa izin klinis.
3. **Lingkup cabang:** praktik (dokter × cabang) aktif di cabang yang dipegang. Objek di luar lingkup mendapat 404.
4. **Yang boleh:** ubah nama dan alamat cabangnya; aktifkan/nonaktifkan praktik dokter di cabangnya (aturan penolakan sama dengan Superadmin, §4.6); reset sandi dan nonaktif/aktif akun dokter/asisten di cabangnya; membatalkan undangan asisten di cabangnya; melihat daftar dokter dan pengguna di cabangnya; operasional jadwal, sesi, persetujuan, antrean, walk-in, ubah jadwal janji, laporan di cabangnya (aturan milik 03, 04, 05, 10); melihat audit cabangnya tanpa log medis; mengubah batas kuota cabangnya (§4.11); mengelola WhatsApp cabangnya (§4.11).
5. **Yang tidak boleh:** membuat cabang, akun, atau dokter; mengubah role atau cabang Admin; mengubah zona waktu dan status cabang (ditolak dengan galat validasi, bukan diabaikan diam-diam); membuat undangan asisten; membuka rekam medis; pengaturan sistem, kondisi gigi, teks persetujuan.
6. **Admin tanpa cabang:** semua kemampuan ditolak terpusat (403); props izin kosong; halaman pertama menampilkan keterangan "Belum ada cabang" (§6, [ui.md §2.6](ui.md#26-dashboard-keterangan-akun)).
7. **Akun ganda Admin + dokter:** membatalkan undangan asisten dokter lain di cabang yang dikelolanya sebagai Admin diperbolehkan; di luar cabangnya mendapat 404.
8. **Daftar pengguna Admin cabang:** hanya akun dokter (pasangan aktif di cabangnya) dan asisten (penugasan `active` di cabangnya); tanpa Admin, Superadmin, pasien, dan akun sendiri.

Arah yang belum diputuskan (Admin cabang boleh membuat dokter/asisten, menambah dokter, mengubah zona waktu/status cabangnya, membuat undangan, mengakses rekam medis, mengatur Admin lain): bukan aturan, lihat §8.

### 4.4 Superadmin dan Superadmin utama

1. Superadmin wajib ada sejak instalasi; tidak membuka rekam medis. Superadmin dapat memulihkan operasional praktik (bertindak sebagai pemilik praktik mana pun) tanpa membuka isi klinis.
2. **Superadmin utama** = akun Superadmin pertama (`users.is_primary_superadmin`). Tidak dapat diubah, dinonaktifkan, atau di-reset dari aplikasi oleh siapa pun, termasuk Superadmin lain. Superadmin lain (bukan utama) hanya dapat dikelola oleh Superadmin lain. Akun sendiri tidak dapat dikelola lewat `admin/users`.
3. **Superadmin aktif terakhir** tidak dapat dicabut role-nya atau dinonaktifkan.
4. **Aturan sasaran bersama** (`UserPolicy::canManage`): bukan akun sendiri; Superadmin sebagai sasaran hanya oleh Superadmin lain terhadap Superadmin yang bukan utama.
5. Ubah role/cabang Admin, ganti nomor HP, dan membuat akun mensyaratkan role `superadmin` (§4.1).

### 4.5 Dokter, asisten, dan akun berperan ganda

1. **Dokter tanpa asisten** menjalankan seluruh fungsi operasional asisten untuk praktiknya sendiri (jadwal, toleransi, persetujuan, check-in, antrean). Pengecualian: pendaftaran walk-in dan pengubahan jadwal janji pasien oleh petugas dijalankan asisten atau admin, bukan dokter murni; akun yang juga asisten, admin, atau superadmin tetap memegang tugas role itu. Perluasan pengecualian ke tugas lain tidak diputuskan; tugas operasional dokter lain tetap seperti sekarang.
2. **Asisten** hanya bekerja pada pasangan dokter + cabang dari undangan yang ia terima. Contoh: asisten untuk dr. Andi di Padang dan dr. Budi di Bukittinggi tidak mengakses dr. Andi di Bukittinggi kecuali diundang.
3. **Hak operasi praktik** berlaku bagi pemilik praktik atau asisten dengan penugasan aktif pada pasangan praktik dan cabang aktif, dengan pengecualian pemulihan operasional Superadmin. Pendaftaran baru ke praktik nonaktif ditolak untuk semua pelaku.
4. **Akun dokter sekaligus asisten** boleh menyunting rekam medis pasien dokter lain lewat izin edit yang diberikan dokter itu kepada asistennya; catatan riwayat menulis jalur sebagai asisten. Aturan klinis dan audit milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md). Aplikasi belum mengikuti aturan ini: Policy klinis mendahulukan peran dokter sehingga jalur delegasi tidak dipakai oleh akun ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md). Terkait kalender/dashboard akun ganda: lihat §8.
5. Dokter melihat riwayat kunjungan dokter lain (ACCESS-12); aturan milik 06.

### 4.6 Kelola cabang, dokter, dan cabang praktik

**Cabang**

1. Organisasi = satu klinik, banyak cabang. Cabang dibuat Superadmin pada klinik tunggal; nama wajib (maks 150), alamat opsional, zona waktu zona IANA yang valid (bawaan `Asia/Jakarta`; pilihan tampil: WIB, WITA, WIT), status aktif bawaan.
2. Mengubah zona waktu dan status cabang hanya Superadmin. Admin cabang hanya nama dan alamat cabangnya.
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
4. **Terima:** akun ber-role `assistant`; kode dipangkas dan diubah ke huruf besar; kode salah, kedaluwarsa, dicabut, sudah terpakai, atau praktik/dokter/cabang tidak aktif memberi satu pesan yang sama ("Kode undangan tidak dapat digunakan. …"). Penugasan aktif/menunggu konfigurasi untuk pasangan yang sama ditolak ("Anda sudah bergabung dengan praktik ini."). Dibatasi **5 percobaan per menit per akun**. Penerimaan memakai kunci per pasangan praktik; dua kode berbeda untuk asisten yang sama diserialkan.
5. **Pembatalan:** dokter pemilik, Admin pemegang cabang undangan, atau Superadmin; hanya undangan yang masih dapat dicabut (menunggu, belum kedaluwarsa, belum terpakai). Admin cabang lain 404; Admin tanpa cabang 403.
6. Semua tindakan undangan diaudit (`access`) tanpa memuat kode.

### 4.10 Penugasan asisten dan onboarding

1. **Penugasan** terbentuk saat asisten menerima undangan, berstatus `pending_configuration`. Asisten belum boleh beroperasi sebelum onboarding selesai. Penerimaan ulang untuk pasangan yang pernah dicabut memakai baris penugasan lama.
2. **Onboarding** (wajib pada penugasan `pending_configuration`): asisten (a) menerima undangan, (b) mengisi atau meninjau dan mengonfirmasi toleransi dokter (§4.7), (c) membuat atau meninjau dan mengonfirmasi jadwal praktik dokter di cabang itu (minimal satu jadwal aktif). Ketiganya disimpan dalam satu transaksi; gagal di salah satu membatalkan semuanya. Hasil: penugasan `active`, `configured_at` terisi.
3. **Gerbang:** sebelum onboarding selesai, asisten hanya dapat membuka halaman onboarding, menerima undangan, mengganti sandi sementara, menyetujui persetujuan data, dan keluar; halaman lain mengarahkan ke onboarding ([backend.md §4.6](backend.md#46-gerbang-onboarding-asisten)).
4. Akun asisten yang punya beberapa penugasan: onboarding berurutan per penugasan `pending_configuration`; selama masih ada penugasan `pending_configuration`, asisten diarahkan ke onboarding penugasan itu (urut id), walaupun punya penugasan `active`; asisten baru bebas bekerja bila tidak ada penugasan pending dan ada minimal satu `active`.
5. **Pencabutan penugasan:** oleh dokter pemilik; penugasan → `revoked` (`revoked_at`), tanpa hapus baris. Asisten kehilangan akses seketika atas pasangan itu; lingkup lain tidak terpengaruh. Semua delegasi edit medis `Active` pada pasangan dokter+asisten+cabang yang sama ikut dicabut (termasuk yang kedaluwarsa) dalam transaksi yang sama (aturan delegasi milik 06). Cabut ulang ditolak.
6. Durasi sesi dan kuota default yang diisi saat onboarding mengikuti aturan jadwal milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); larangan bentrok sesi dokter berlaku juga pada onboarding (aturan di [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)). Aplikasi belum menegakkan batas kuota maksimum, batas durasi terhadap jam praktik, dan larangan bentrok; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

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

## 5. Status & transisi

### 5.1 `InviteStatus` (undangan)

```
pending ──terima──► accepted
pending ──dicabut (dokter/Admin/Superadmin)──► revoked
pending ──expires_at lewat──► (dibaca sebagai) expired
```

`expired` dihitung saat dibaca, bukan ditulis. Hanya `pending` yang belum kedaluwarsa dan belum terpakai dapat dicabut. `accepted`, `revoked`, dan `expired` adalah akhir.

### 5.2 `AssignmentStatus` (penugasan)

```
(terima undangan) ──► pending_configuration ──onboarding selesai──► active
active | pending_configuration ──dicabut dokter──► revoked
revoked ──terima undangan baru (baris sama)──► pending_configuration
```

### 5.3 Praktik, dokter, cabang

`doctor_branches.is_active`, `doctors.is_active`, dan `branches.is_active` berpindah bebas antara aktif dan nonaktif lewat aksi di §4.6 (kecuali ditolak aturan penolakan). Status akun (`AccountStatus`) milik [../01-auth-account/spec.md §6](../01-auth-account/spec.md#6-istilah--enum); aturan menonaktifkan akun di §4.8.

## 6. Istilah & enum

### 6.1 Istilah

| Istilah | Definisi |
|---|---|
| Klinik | Satu organisasi (pilot satu baris, `clinics`). |
| Cabang | Lokasi praktik klinik (`branches`) dengan zona waktu dan status aktif. |
| Dokter | Profil dokter (`doctors`) terhubung ke satu akun (`User`). |
| Asisten (asisten dokter) | Akun ber-role `assistant`, terhubung ke dokter lewat penugasan per cabang. |
| Petugas | Asisten **atau** dokter yang menjalankan tugas operasional. |
| Cabang praktik | Pasangan dokter–cabang (`doctor_branches`); aktif atau nonaktif. |
| Praktik | Pasangan dokter + cabang sebagai satuan hak operasi. Dua jalur kode memeriksa keabsahannya dengan syarat berbeda: predikat `User::canOperatePractice` (`app/Models/User.php:126`) memeriksa pasangan dan cabang aktif; scope `DoctorBranch::scopeOperableBy` (`app/Models/DoctorBranch.php:21`) memeriksa pasangan, dokter, dan cabang aktif. Menunggu keputusan user: apakah status dokter nonaktif juga menutup praktik di jalur `canOperatePractice`; lihat [09-open-items](../../09-open-items.md#oq). |
| Undangan / kode join | Kode 8 karakter yang dibuat dokter untuk mengajak asisten; masa berlaku 1–30 hari (bawaan 7), sekali pakai. |
| Penugasan (assignment) | Relasi dokter–asisten per cabang (many-to-many), berstatus `AssignmentStatus`. |
| Onboarding | Langkah wajib asisten pada penugasan pertama: undangan, toleransi dokter, jadwal praktik. |
| Toleransi keterlambatan | Menit (`late_after_minutes`) per dokter; satu nilai berlaku untuk semua pihak. |
| Superadmin utama | Akun Superadmin pertama; tidak dapat diubah dari aplikasi dan tidak dapat disentuh akun lain. |
| Admin cabang | Akun `admin` yang memegang satu atau lebih cabang; paket izin operasional; halaman cabang, dokter, pengguna, audit terbatas cabangnya. |
| Admin tanpa cabang | Akun `admin` tanpa baris cabang; semua kemampuan ditolak (403); hanya profil/ganti sandi dan halaman keterangan. |
| Dokter murni | Akun `doctor` tanpa `assistant`, `admin`, `superadmin`: tidak mendaftarkan walk-in dan tidak mengubah jadwal janji pasien. |
| Lingkup cabang | Batas data/aksi Admin cabang: praktik di cabang yang dipegang; di luar lingkup 404. |
| Akun di cabangnya | Bagi Admin cabang: dokter dengan pasangan aktif di cabangnya atau asisten dengan penugasan `active` di cabangnya; bukan Admin, Superadmin, atau pasien. |
| Akun ganda | Satu akun memegang beberapa role. |
| Nomor kontak cabang | Kolom opsional data cabang untuk kontak di teks pemberitahuan; belum ada di aplikasi (§4.11). |

Istilah "nomor utama", "nomor cabang", "kontak bantuan", dan "antrean pesan" didefinisikan di [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) dan [../11-admin-settings/spec.md](../11-admin-settings/spec.md).

### 6.2 Role (Spatie, guard `web`)

| Kode | Label UI | Keterangan |
|---|---|---|
| `patient` | Pasien | Diberikan saat pendaftaran atau pembuatan akun pasien oleh petugas. |
| `assistant` | Asisten | Dapat diubah dari `admin/users`. |
| `doctor` | Dokter | Dikunci; dijaga profil dokter. |
| `admin` | Admin | Dibatasi cabang yang ditetapkan. Dapat diubah dari `admin/users`. |
| `superadmin` | Superadmin | Dapat diubah dari `admin/users`; Superadmin pertama lewat `app:create-superadmin`. |

Label di `UpdateUserAccess::ROLE_LABELS`; role yang dapat diubah dari halaman pengguna: `assistant`, `admin`, `superadmin`.

### 6.3 Permission (19, `RoleAndPermissionSeeder`)

Nama `sumber.aksi`; Policy memeriksa batas data. Kolom "Role bawaan" adalah pemetaan seeder. Artinya mengikuti penggunaan di kode; label UI (kolom 4) hanya ada untuk 13 izin yang muncul di sheet akses.

| Izin | Mengizinkan | Role bawaan | Label UI |
|---|---|---|---|
| `appointments.book-own` | Pendaftaran pasien dalam akun sendiri | patient | — |
| `appointments.manage` | Pendaftaran orang lain, persetujuan, penolakan, pembatalan, ubah jadwal oleh petugas | assistant, doctor, admin, superadmin | Mengelola pendaftaran pasien |
| `patients.manage` | Identitas dan akun pasien, reset manual | assistant, doctor, admin, superadmin | Mengelola data pasien |
| `patients.move-account` | Memindahkan pasien ke akun lain | assistant, doctor, admin, superadmin | Memindahkan pasien ke akun lain |
| `schedules.manage` | Jadwal, pengecualian, sesi, kuota, durasi, toleransi | assistant, doctor, admin, superadmin | Mengelola jadwal dan sesi |
| `queue.manage` | Check-in, panggil, status, urutan, tidak hadir, pemulihan antrean | assistant, doctor, admin, superadmin | Mengelola antrean |
| `medical-records.view` | Membaca catatan medis dalam lingkup | assistant, doctor | — |
| `medical-records.edit` | Menyunting langsung catatan medis dan odontogram | doctor | — |
| `medical-records.request-change` | Mengajukan perubahan medis dan permintaan delegasi | assistant | — |
| `medical-files.manage` | Unggah, visibilitas, dan unduh lampiran | assistant, doctor | — |
| `assistants.manage` | Undangan, penugasan, delegasi, keputusan permintaan delegasi | doctor | — |
| `reports.view` | Membaca dasbor laporan dalam lingkup | assistant, doctor, admin, superadmin | Melihat laporan |
| `reports.export` | Ekspor PDF, CSV, XLSX | assistant, doctor, admin, superadmin | Mengekspor laporan |
| `users.manage` | Pengelolaan akun sesuai batas peran, lingkup, dan status Superadmin utama | admin, superadmin | Mengelola pengguna |
| `branches.manage` | Pengelolaan klinik, cabang, dan dokter sesuai batas Superadmin/Admin cabang | admin, superadmin | Mengelola cabang dan dokter |
| `settings.manage` | Pengaturan sistem dan kondisi gigi | superadmin | Mengelola pengaturan sistem |
| `consent-texts.manage` | Teks persetujuan | superadmin | Mengelola teks persetujuan |
| `audit-log.view` | Membaca audit log menurut peran dan lingkup | assistant, doctor, admin, superadmin | Melihat log audit |
| `whatsapp.manage` | Status dan pemasangan ulang WhatsApp | superadmin | Mengelola koneksi WhatsApp |

Catatan: izin `users.manage` dan `branches.manage` dipegang role `admin` dan `superadmin`, tetapi operasi khusus Superadmin mensyaratkan role (§4.1). Admin tidak mewarisi izin klinis. Perubahan izin tidak pernah mengubah data klinis.

### 6.4 Enum

Label persis seperti di `app/Enums/`.

| Enum | Nilai → label | Kolom |
|---|---|---|
| `InviteStatus` | `pending` → Menunggu; `accepted` → Diterima; `expired` → Kedaluwarsa; `revoked` → Dicabut | `doctor_assistant_invites.status` |
| `AssignmentStatus` | `pending_configuration` → Perlu Konfigurasi; `active` → Aktif; `revoked` → Dicabut | `doctor_assistant_assignments.status` |

`AccountStatus` didefinisikan di [../01-auth-account/spec.md §6](../01-auth-account/spec.md#6-istilah--enum); `ConsentType` di [../11-admin-settings/spec.md §6](../11-admin-settings/spec.md#6-istilah--enum). Badge status cabang memakai label sama dengan `AccountStatus`: "Aktif" dan "Nonaktif".

## 7. Keputusan & alasan

Keputusan terbaru (berlaku):

- D-439 — izin langsung per akun dihapus; hak hanya dari role, lingkup cabang/profil/penugasan; operasi khusus Superadmin mensyaratkan role; matriks §4.2 disepakati user (membatalkan pilihan "pemegang izin non-Admin tetap global").
- D-440 — arah "Admin cabang boleh apa pun di cabangnya" dicatat sebagai arah, tidak dieksekusi dan bukan aturan sampai dirinci.
- D-466 — batas kuota maksimum per sesi dibuat per cabang dalam tabel; Superadmin semua/satu cabang, Admin cabang hanya cabangnya (pengecualian atas aturan Superadmin-saja).
- D-481 — Admin cabang boleh status, scan QR, sambung ulang, hapus sesi, dan antrean pemberitahuan WhatsApp cabangnya; nomor utama hanya Superadmin; tidak diperluas di luar WhatsApp.
- D-479 — kolom opsional "Nomor kontak cabang" diisi Admin cabang atau Superadmin untuk teks pemberitahuan.
- D-429 — akun Superadmin pertama dibuat dengan `app:create-superadmin` saat instalasi; seeder hanya peran dan akun demo.
- D-414 — seeder demo hanya di local, testing, staging, tidak di production.
- D-413 — sandi awal bersama untuk akun buatan petugas dan akun demo adalah risiko yang diterima user.
- D-485 — akun dokter-sekaligus-asisten boleh menyunting rekam medis pasien dokter lain lewat izin edit dari dokter itu.
- D-444 — tanpa izin/peran 403, di luar lingkup 404, sesuai pola Policy aplikasi.
- D-488 — toleransi terlambat tidak diberi angka baru sampai sesi diskusi khusus; batas durasi sesi mengikuti jam praktik (pekerjaan kode terpisah).
- D-489 — sesi dokter yang sama tidak boleh bentrok di jalur mana pun, termasuk onboarding (aturan milik domain 03).
- D-491 — jadwal pasien yang bentrok ditolak (anti-bentrok sisi pasien; aturan milik domain 04, onboarding hanya menaut).
- D-469 — zona waktu tiga sumber (aplikasi UTC, cabang untuk jam sesi, klinik untuk pembersihan) dan letak gerbang middleware dituliskan di dokumen arsitektur.
- D-451 — jejak lima aksi delegasi edit medis, termasuk pencabutan berantai penugasan, disimpan selamanya (kelompok milik 10).

Keputusan lama yang masih berlaku:

- D-23 — masa berlaku undangan dipilih dokter 1–30 hari (bawaan 7), sekali pakai; onboarding tetap wajib.
- D-33, D-35 — `max_uses`/`used_count` tetap; konfigurasi `invite_valid_days_default|min|max` final.
- D-51 — `Clinic` dan `Branch` punya relasi dua arah sesuai ERD.
- D-53 — seeder klinik, cabang pilot, pengaturan, dan teks persetujuan awal dapat dijalankan ulang tanpa menimpa pengaturan admin.
- D-54 — command Superadmin memvalidasi masukan dan membuat akun aktif wajib ganti sandi beserta role dalam satu transaksi.
- D-73 — props bersama memuat role dan izin efektif; akses menu keluarga mengikuti Policy.
- D-74, D-75 — factory dokter memberi role dokter dan toleransi null tanpa cabang; `assistantOf` membuat penugasan aktif, factory penugasan biasa `pending_configuration`.
- D-76, D-77 — kelola cabang: daftar, tambah, ubah terbatas lewat Policy, validasi zona waktu, tabel dengan status dan satu tombol "Ubah", pemilih tiga zona Indonesia ditambah zona IANA yang dipakai cabang.
- D-78, D-79 — pembuatan dokter atomik (akun, role, profil, cabang aktif, audit); halaman "Dokter" dengan sheet tambah dan tanpa sandi sementara di layar.
- D-80, D-81 — kelola pengguna membatasi daftar dan tambah asisten lewat Policy dengan audit pembuatan akun sementara; halaman "Pengguna" dengan sheet tambah.
- D-82 — hak operasi praktik bagi pemilik atau asisten aktif pada praktik dan cabang aktif, dengan pengecualian pemulihan operasional Superadmin.
- D-83 — undangan memakai kode sekali pakai ter-hash dan disamarkan, dengan pemeriksaan lingkup, masa berlaku, dan penguncian saat menerima.
- D-84, D-86, D-87 — halaman "Asisten" dengan daftar asisten dan undangan; pencabutan penugasan mengubah status tanpa menghapus baris; dialog cabut dengan galat di dalam dialog.
- D-88, D-393, D-394 — seeder demo dengan data fiktif (nama Faker `id_ID` tanpa awalan, dikenali lewat nomor fixture), hanya di lingkungan yang diizinkan.
- D-92, D-94 — onboarding: satu transaksi dengan gerbang otorisasi khusus; tiga langkah berurutan, kerangka terbatas, flash dipertahankan saat pengalihan.
- D-136 — halaman pertama dipilih menurut kombinasi role, izin, dan kondisi akses.
- D-205 — dialog kode reset memegang kode hanya di state dialog; flag izin dari Policy (milik domain 01).
- D-206 — Superadmin demo fiktif bersandi sementara wajib ganti, tanpa profil dokter/pasien.
- D-213 — role dokter dan pasien dikunci dari halaman pengguna, set role dikirim lengkap, mencabut Superadmin aktif terakhir ditolak; bagian izin langsung batal oleh D-439.
- D-214 — daftar pengguna dengan pencarian, filter role, dialog status akun; sheet izin langsung batal oleh D-439.
- D-220, D-221 — Superadmin utama dilindungi dari perubahan akun oleh siapa pun; aturan sasaran menurut pelaku; bagian pemegang `users.manage` non-Superadmin batal oleh D-439.
- D-222, D-229, D-231 — Superadmin mengubah cabang praktik dan status dokter; divalidasi terhadap jadwal dan pendaftaran belum selesai, dikunci transaksi dan diaudit; aksi lewat menu, sheet, dan dialog yang mengembalikan fokus.
- D-232 — pendaftaran baru ke praktik nonaktif ditolak semua pelaku.
- D-237 — Superadmin boleh mengganti HP akun nonaktif dengan alasan dan audit, kecuali Superadmin utama, serta memperbarui pasien diri sendiri.
- D-238 — penerimaan undangan dibatasi lima percobaan per menit per akun.
- D-241, D-242 — Admin per cabang: lingkup cabang, undangan dibatalkan dokter pemilik/Admin cabang/Superadmin, audit tambah/ubah cabang, paket izin operasional tanpa akses rekam medis, hak ubah cabang sendiri dan status praktik dokter, status dan reset sandi dokter/asisten cabangnya; Admin tanpa cabang tidak berwenang.
- D-244 — `admin_branches` pivot unik dengan FK restrict dan pelepasan diaudit; lingkup Admin ditegakkan terpusat lewat paket izin, gerbang tanpa cabang, dan predikat praktik terotorisasi; pilihan "pemegang izin non-Admin tanpa role tetap global" batal oleh D-439.
- D-247 — Admin tanpa cabang hanya melihat profil/ganti sandi dan halaman keterangan.
- D-251 — akun ganda Admin + dokter dapat mencabut undangan dokter lain di cabang yang ia kelola sebagai Admin.
- D-255, D-285, D-289 — daftar berpaginasi dan bisa dicari; props berupa satu Resource collection dengan `data`, `meta`, `links`.
- D-266 — dokter murni tidak membuat walk-in dan tidak memindah jadwal pasien; asisten dan admin yang mengurusnya.
- D-284 — uji keyboard menu ubah cabang praktik tidak bergantung pada dua ketikan dalam satu detik.
- D-330 — Asisten dan Undangan berdampingan mulai 768px, segmen di ponsel; bentuk mengikuti lebar kolom.
- DL-05 — role dan permission memakai daftar izin Spatie yang ditetapkan.
- DL-27 — tabel `clinics` tanpa kolom status.
- DL-37, DL-38 — kode undangan 8 karakter tampil sekali dan disimpan SHA-256; Superadmin membuat akun dokter/asisten, asisten bergabung lewat kode.
- DL-59 — Superadmin utama dilindungi, aturan aksi pengguna menurut pelaku; Superadmin mengubah cabang praktik dan status dokter.
- D-473 — dokumen mengikuti aplikasi saat ini: jumlah izin role Admin dan perilaku test Browser kelola pengguna ditulis sesuai kode, bukan sesuai rancangan lama.

## 8. Hal terbuka

| Hal | Rujukan |
|---|---|
| Arah "Admin cabang boleh melakukan apa pun di sistem cabangnya": membuat dokter/asisten (dokter yang juga praktik di cabang lain), menambah dokter dan menghubungkan cabang, zona waktu dan status cabangnya, apakah mencakup rekam medis, membuat undangan asisten, menambah cabang, mengatur Admin lain di cabang yang sama | OQ baru: arah hak Admin cabang; lihat [../../09-open-items.md](../../09-open-items.md#oq) |
| Bentuk "Superadmin tahu bila batas kuota cabang berubah" dan apakah kuota bawaan sistem ikut per cabang | OQ baru: pemberitahuan perubahan batas kuota cabang; lihat [../../09-open-items.md](../../09-open-items.md#oq) |
| Toleransi keterlambatan fleksibel, efek domino, penandaan Terlambat, sesi lewat jam | Menunggu hasil sesi diskusi keterlambatan; lihat [../../09-open-items.md](../../09-open-items.md#oq) |
| Pendekatan persetujuan setelah penerimaan undangan (approval dokter atas asisten yang bergabung) | [OQ-08](../../09-open-items.md#oq) |
| Kalender dan dashboard akun yang sekaligus dokter dan asisten | [OQ-68](../../09-open-items.md#oq) |
| Pekerjaan kode terpisah yang menunggu: hilangkan izin langsung; syarat role pada Policy Superadmin; hak WhatsApp cabang; batas kuota per cabang; kolom nomor kontak cabang; jalur edit rekam medis akun dokter-sekaligus-asisten; batas durasi sesi dan larangan bentrok pada onboarding | [../../09-open-items.md](../../09-open-items.md#oq) |
