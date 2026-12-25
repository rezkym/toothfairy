# Akses & organisasi — spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: siapa boleh melakukan apa (role, permission, matriks hak akses), bagaimana klinik, cabang, dokter, admin per cabang, undangan & penugasan asisten, onboarding, dan pengguna dikelola, serta aturan, status, istilah, dan keputusan di baliknya. |
| Sumber kebenaran | `app/Policies/`, `app/Actions/Admin/`, `app/Actions/Assistants/`, `database/seeders/RoleAndPermissionSeeder.php`, `app/Console/Commands/CreateSuperadminCommand.php`, `routes/admin.php`, `routes/staff.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec-aturan-operasional.md](spec-aturan-operasional.md) (lanjutan §4), [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [../../04-security-privacy.md](../../04-security-privacy.md), [../01-auth-account/spec.md](../01-auth-account/spec.md), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |

Spesifikasi domain ini dipecah per tema agar berkas tetap kecil: berkas ini memuat batas, peran, kebutuhan, §4.1–§4.4, status, istilah & enum, keputusan, dan hal terbuka; aturan §4.5–§4.14 ada di [spec-aturan-operasional.md](spec-aturan-operasional.md).

Berkas ini memuat **aturan yang berlaku**. Bila aplikasi belum mengikuti sebuah aturan yang sudah diputuskan, aturan ditulis lebih dulu, lalu keadaan aplikasi dan pekerjaan kode terpisah disebut di tempat yang sama (rinci di [backend.md §4.8](backend.md#48-aturan-yang-diputuskan-dan-keadaan-kodenya)).

## 1. Batas domain

**Termasuk:**

- role dan permission (Spatie) dan **matriks hak akses** (definisi di §6; matriks di §4.2);
- klinik, cabang, dan Admin per cabang;
- jam buka cabang (tabel, layar, dan hak pengaturan);
- dokter dan cabang praktik dokter;
- undangan dan penugasan asisten, serta onboarding asisten;
- kelola pengguna (`admin/users`): membuat akun asisten, mengatur role dan cabang Admin, mengaktifkan/menonaktifkan akun, mengganti nomor HP akun nonaktif, kewenangan reset sandi manual;
- inisialisasi akun Superadmin pertama dan seeder role/klinik/akun demo;
- halaman keterangan untuk akun tanpa cabang, tanpa peran, atau tanpa akses halaman.

**Tidak termasuk (ditautkan):**

| Hal | Pemilik |
|---|---|
| Tabel `users`, `AccountStatus`, login, sandi sementara dan wajib ganti, alur kode reset manual, persetujuan data, aturan penerima pemberitahuan WhatsApp | [../01-auth-account/spec.md](../01-auth-account/spec.md) |
| Jadwal praktik, sesi, kuota, durasi sesi, route dan panel toleransi pasien terlambat, validasi kuota per cabang, aturan semua sesi di dalam jam buka cabang, aturan bentrok sesi dan rumus interval | [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| Rumus Terlambat/Tidak Hadir, antrean | [../05-queue/spec.md](../05-queue/spec.md) |
| Delegasi edit rekam medis, aturan klinis akun dokter-sekaligus-asisten | [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |
| Audit log: masa simpan per kelompok; tampilan dan hak lihat | [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan) (masa simpan); [../10-reports-audit/spec.md](../10-reports-audit/spec.md) (tampilan, hak lihat) |
| Pengaturan sistem, kondisi gigi, teks persetujuan | [../11-admin-settings/spec.md](../11-admin-settings/spec.md) |
| Bank tindakan | [../06-clinical-records/spec-bank-tindakan.md](../06-clinical-records/spec-bank-tindakan.md) (di sini hanya baris hak di §4.2) |
| Halaman dan tabel WhatsApp, nomor utama/cabang, kontak bantuan, antrean pesan | [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) (di sini hanya baris hak di §4.2 dan [§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)) |
| Aturan umum otorisasi berlapis, 403/404, privasi | [../../04-security-privacy.md](../../04-security-privacy.md) |
| Menu sidebar per peran, kerangka halaman | [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md) |

## 2. Peran yang terlibat

| Peran (role) | Label | Ringkasan di domain ini |
|---|---|---|
| `patient` | Pasien | Tidak mengelola organisasi. Role dijaga data pasien; tidak diubah dari `admin/users`. |
| `assistant` | Asisten | Bekerja hanya pada pasangan **dokter + cabang** dari undangan yang ia terima (penugasan `active`). Wajib onboarding pada penugasan pertama. |
| `doctor` | Dokter | Profil dokter (`doctors`); mengundang dan mencabut asistennya; mengurus jadwal, persetujuan, antrean praktik sendiri di cabang tempat ia praktik. Role dijaga profil dokter; tidak diubah dari `admin/users`. |
| `admin` | Admin (Admin cabang) | Dibatasi cabang yang ditetapkan Superadmin. Tanpa akses rekam medis. Tanpa cabang = tidak berwenang apa pun. |
| `superadmin` | Superadmin | Mengelola semua cabang, akun, role, dokter, dan konfigurasi sistem. Membaca semua data medis tanpa mengubahnya; setiap pembukaan dicatat. |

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
| ACCESS-02 | Superadmin ada sejak instalasi; Admin opsional. Jalur inisialisasi Superadmin tidak bergantung pada akun Admin: perintah `app:create-superadmin` ([§4.13](spec-aturan-operasional.md#413-inisialisasi-dan-seeder)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-03 | Dokter membuat kode undangan untuk asisten. Hanya dokter berwenang membuat undangan dan melihat statusnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-04 | Penugasan dokter–asisten many-to-many: satu dokter banyak asisten dan sebaliknya, tanpa duplikasi penugasan aktif. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-05 | Pada penugasan pertama ke dokter, asisten wajib mengisi atau meninjau dan mengonfirmasi toleransi pasien terlambat (pengaturan dokter) dan konfigurasi jadwal praktik; onboarding tidak selesai bila salah satu belum lengkap atau belum dikonfirmasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-06 | Dokter dapat mencabut akses asisten; asisten yang dicabut segera kehilangan akses atas data dan aksi baru dokter itu. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-07 | Akses dibatasi menurut dokter, cabang, kepemilikan pasien, dan tindakan klinis; mengubah ID di URL/API tidak membuka data di luar lingkup. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-08 | Superadmin mengelola akun, izin (role), cabang, konfigurasi, dan audit; setiap perubahan privilege dicatat; akses konten klinis memerlukan kebijakan khusus (hanya baca dan dicatat, [06 §2](../06-clinical-records/spec.md)). Admin cabang mengelola cabangnya sesuai matriks §4.2. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-09 | Tidak ada akses otomatis hanya karena label Admin: hak Admin adalah paket role `admin` ditambah cabang yang ditetapkan Superadmin; Admin tanpa cabang tidak berwenang apa pun. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-10 | Dokter dapat mendelegasikan aksi edit medis terbatas kepada asisten terkait. Aturan milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md); pencabutan berantai saat penugasan dicabut ada di [§4.10](spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-11 | Dokter tanpa asisten dapat menjalankan seluruh fungsi operasional asisten untuk praktiknya sendiri, kecuali walk-in dan pengubahan jadwal janji pasien oleh petugas ([§4.5](spec-aturan-operasional.md#45-dokter-asisten-dan-akun-berperan-ganda)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-12 | Dokter boleh melihat riwayat kunjungan dan catatan medis pasien dari dokter lain; mengedit catatan kunjungan dokter lain tidak diizinkan kecuali lewat izin edit ([§4.5](spec-aturan-operasional.md#45-dokter-asisten-dan-akun-berperan-ganda)). Aturan milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-01 | Satu klinik dengan banyak cabang sejak awal; semua jadwal, sesi, dan laporan dapat ditautkan ke `branch_id`. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-02 | Banyak dokter dapat aktif dan ditambahkan kapan saja tanpa perubahan skema atau kode. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| SCHED-14 | Toleransi pasien terlambat disimpan per dokter (satu nilai berlaku); asisten/dokter berwenang dapat mengubahnya; riwayat perubahan tersimpan ([§4.7](spec-aturan-operasional.md#47-toleransi-pasien-terlambat-pengaturan-dokter)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| OPS-07 | Pengaturan cabang, status dokter, dan kebijakan operasional tersedia sesuai permission tanpa mengedit database manual. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| BR-09 | Toleransi pasien terlambat adalah pengaturan milik dokter (satu nilai), wajib diisi/dikonfirmasi asisten pada penugasan pertama atau oleh dokter sendiri bila tanpa asisten. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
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
3. **Operasi khusus Superadmin mensyaratkan role `superadmin`** (bukan sekadar izin): membuat cabang, mengubah role dan cabang Admin serta mengatur akun Admin lain, mengubah status dokter global, mengganti nomor HP akun nonaktif, pengaturan sistem (masa simpan catatan aktivitas dan kontak bantuan), kondisi gigi, teks persetujuan, hak Superadmin atas [bank tindakan](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa), serta nomor utama WhatsApp. Admin cabang boleh, hanya untuk cabangnya: melihat Bank tindakan dan mengelola tindakan cabangnya ([hak per aksi](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa)), membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu, status, dan jam buka cabangnya, dan mengundang asisten ([§4.3](#43-admin-cabang)). Pengecualian lain: kuota awal dan batas maksimal cabangnya, lewat halaman Pengaturan sistem yang bagi Admin cabang hanya memuat seksi kuota ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang), D-623, D-625), dan WhatsApp per cabang yang diputuskan ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)) oleh Admin cabang.
4. Dokter tetap mengurus praktik sendiri di cabang tempat ia praktik (tanpa walk-in); asisten hanya pasangan dokter + cabang dari undangan; Superadmin hanya membaca rekam medis, Admin tanpa rekam medis.
5. Tabel role/permission dan label ada di §6; pemetaan role→permission ditetapkan `RoleAndPermissionSeeder`.

Gerbang role Superadmin diperiksa di Policy dan FormRequest: role `superadmin` **dan** izinnya (Superadmin yang izinnya dicabut tetap ditolak 403); akun tanpa role atau berrole lain yang memegang izin tidak lolos. Daftar pemeriksanya ada di [backend.md §4.8](backend.md#48-aturan-yang-diputuskan-dan-keadaan-kodenya). Lingkup audit `all` hanya milik Superadmin; akun tanpa role petugas mendapat 403 di halaman audit.

### 4.2 Matriks hak akses

Legenda: ✓ boleh; ✗ tidak. "Keadaan sekarang" hanya ditulis bila berbeda dari aturan.

| Aksi | Superadmin | Admin cabang | Dokter | Asisten | Pasien |
|---|---|---|---|---|---|
| Buat cabang baru | ✓ semua | ✗ | ✗ | ✗ | ✗ |
| Ubah data cabang | ✓ semua (nama, alamat, zona waktu, status) | cabangnya (nama, alamat, zona waktu, status) | ✗ | ✗ | ✗ |
| Buat akun petugas (asisten) | ✓ | ✓ untuk cabangnya | ✗ | ✗ | ✗ |
| Reset sandi, nonaktif/aktif akun | ✓ (Superadmin utama tidak tersentuh) | dokter dan asisten di cabangnya | ✗ | ✗ | ✗ |
| Ganti nomor HP akun nonaktif | ✓ | ✗ | ✗ | ✗ | ✗ |
| Ubah role dan cabang Admin; atur akun Admin lain | ✓ | ✗ | ✗ | ✗ | ✗ |
| Tambah dokter (beserta akun dokternya), hubungkan cabang, status dokter global | ✓ semua | tambah dokter dengan cabang praktik di cabangnya; hubungkan dan lepas hanya cabangnya untuk dokter yang terlihat di daftarnya (pasangan aktif atau nonaktif di cabangnya); aktif/nonaktif praktik dokter di cabangnya; status dokter global dan data akun dokter yang dipakai cabang lain ✗ | ✗ | ✗ | ✗ |
| Jadwal, sesi, kuota, toleransi | ✓ semua | praktik di cabangnya | praktik sendiri di cabang tempat ia praktik | pasangan dokter+cabang dari undangan (penugasan `active`) | ✗ |
| Persetujuan pendaftaran, antrean | ✓ semua | cabangnya | praktik sendiri | pasangan dokter+cabang | melihat antrean sendiri |
| Jam buka cabang (isi dan ubah) | ✓ semua cabang | cabangnya | ✗ | ✗ | ✗ |
| Jadwal mundur (pasang, ubah, hapus) | ✓ semua | cabangnya | praktik sendiri | pasangan dokter+cabang | ✗ |
| Walk-in, ubah jadwal janji pasien | ✓ | cabangnya | ✗ | pasangan dokter+cabang | booking sendiri dan keluarga |
| Undang asisten | ✗ | ✓ untuk cabangnya (termasuk membatalkan undangan cabangnya) | ✓ untuk dirinya | menerima undangan | ✗ |
| Rekam medis dan odontogram | baca semua cabang, tidak mengubah; tiap pembukaan dicatat | ✗ | isi/ubah; lihat riwayat dokter lain | lihat, ajukan perubahan, edit lewat delegasi | bagian yang dibuka dokter |
| Laporan | ✓ semua | cabangnya | praktiknya | pasangan dokter+cabang | ✗ |
| Audit log | ✓ semua | cabangnya, tanpa log medis | praktiknya + log medis pasien yang ia tangani | praktik dokter yang dibantu, tanpa log medis | ✗ |
| Pengaturan sistem (masa simpan catatan aktivitas, kontak bantuan), kondisi gigi, teks persetujuan | ✓ | ✗ | ✗ | ✗ | ✗ |
| Bank tindakan ([hak per aksi](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa)) | ✓ | cabangnya | ✗ | ✗ | ✗ |
| WhatsApp: nomor utama (scan QR, sambung ulang, hapus sesi), kontak bantuan aplikasi, masa simpan pengiriman | ✓ | ✗ | ✗ | ✗ | ✗ |
| WhatsApp: nomor cabang (status, scan QR, sambung ulang, hapus sesi), antrean pesan pemberitahuan, nomor kontak cabang | ✓ semua cabang | cabangnya | ✗ | ✗ | ✗ |
| Kuota per cabang (kuota awal dan batas maksimal; seksi di Pengaturan sistem) | ✓ semua cabang dan terapkan ke semua cabang | cabangnya (kuota awal dan batas maksimal) | ✗ | ✗ | ✗ |
| Cari pasien (walk-in) | seluruh klinik, identitas saja | sama | tidak berlaku (dokter tidak walk-in) | sama | tidak berlaku |

Catatan matriks:

- Cakupan Admin cabang ("cabangnya") sama dengan lingkup di §4.3.
- Masa simpan per kelompok milik [../../04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan); hak lihat audit per kelompok milik [../10-reports-audit/spec.md](../10-reports-audit/spec.md); hak lihat tidak berubah oleh aturan masa simpan.
- Cari pasien walk-in memakai cakupan seluruh klinik dengan identitas saja; aturan milik [../04-booking/spec.md](../04-booking/spec.md).
- Baris WhatsApp: halaman, tabel, dan antrean pesan milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md). Hak per nomor ditegakkan `WhatsappConnectionPolicy` lewat ability `view-whatsapp`, `manage-whatsapp-main`, dan `manage-whatsapp-branch` yang dipanggil FormRequest: Superadmin (role `superadmin` dan izin `whatsapp.manage`) semua nomor; Admin cabang (role `admin`, izin `branches.manage`, dan cabang yang ia pegang) hanya nomor cabangnya (cabang lain atau yang tidak ada 404); nomor utama bagi Admin cabang 403; Admin tanpa cabang dan peran lain 403 (D-880). Role Admin tidak memegang `whatsapp.manage`. Baris antrean pesan dan nomor kontak cabang belum di kode.
- Baris "Kuota per cabang": validasi dan bentuk tabel milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), layar milik [../11-admin-settings/ui.md](../11-admin-settings/ui.md). Admin cabang membuka Pengaturan sistem untuk mengatur kuota cabangnya; anak menunya Bank tindakan dan WhatsApp. Akses ke kuota cabang lain mendapat 404 dan tindakan "terapkan ke semua cabang" mendapat 403.
- Baris Admin cabang untuk membuat akun, menambah dokter, mengubah data cabang (zona waktu dan status), dan mengundang asisten sudah berlaku di aplikasi (D-627, D-628, §4.3). Admin cabang tidak mengatur akun Admin lain dan tidak membaca atau mengubah rekam medis.
- Baris jadwal mundur: aturan pasangnya milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#jadwal-mundur); izin dasarnya sama dengan baris antrean (`AppointmentSessionPolicy::manageDelay`).
- Zona waktu cabang diubah Superadmin atau Admin cabang (cabangnya) dan hanya bila cabang belum punya sesi mendatang, termasuk sesi Dibatalkan ([§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)).
- Jam buka cabang (per hari dan pengecualian per tanggal): Superadmin semua cabang, Admin cabang hanya cabangnya ([§4.14](spec-aturan-operasional.md#414-jam-buka-cabang)); baris Jam buka cabang di matriks. Pengaturannya sudah ada (`BranchPolicy::manageOpeningHours`); mengubah jam buka otomatis membatalkan sesi kosong mendatang di luar jam buka baru dan menandai yang berpasien (kartu "perlu ditangani" untuk sesi berpasien yang terkena sudah ada, [../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a); jam buka sudah dipakai untuk menolak jadwal dan sesi di luar jam buka, batas lama sesi di luar blok jadwal dokter, dan penyaringan generator (domain 03, D-503, D-647, D-674..D-680).

### 4.3 Admin cabang

1. **Penetapan:** hanya Superadmin menetapkan satu atau lebih cabang aktif untuk akun ber-role `admin` lewat sheet "Ubah role dan izin" (`admin/users`). Admin wajib punya ≥ 1 cabang; cabang hanya berlaku untuk role `admin`; Admin tidak boleh digabung `superadmin`; izin Admin hanya dari paket role (butir 2). Kaitan ke cabang yang kemudian dinonaktifkan dipertahankan.
2. **Paket izin role `admin`** (10): `appointments.manage`, `patients.manage`, `patients.move-account`, `schedules.manage`, `queue.manage`, `reports.view`, `reports.export`, `users.manage`, `branches.manage`, `audit-log.view`. Tanpa izin klinis.
3. **Lingkup cabang:** praktik (dokter × cabang) aktif di cabang yang dipegang. Objek di luar lingkup mendapat 404.
4. **Yang boleh:** ubah nama, alamat, zona waktu (tunduk aturan zona waktu di [§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)), dan status cabangnya; membuat akun dokter dan asisten ([§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik), [§4.8](spec-aturan-operasional.md#48-kelola-pengguna-adminusers)); menambah dokter dan menghubungkannya ke cabangnya; mengisi dan mengubah jam buka cabangnya ([§4.14](spec-aturan-operasional.md#414-jam-buka-cabang)); membuat undangan asisten di cabangnya ([§4.9](spec-aturan-operasional.md#49-undangan-asisten)); aktifkan/nonaktifkan praktik dokter di cabangnya (aturan penolakan sama dengan Superadmin, [§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)); reset sandi dan nonaktif/aktif akun dokter/asisten di cabangnya; membatalkan undangan asisten di cabangnya; melihat daftar dokter dan pengguna di cabangnya; operasional jadwal, sesi, persetujuan, antrean, walk-in, ubah jadwal janji, jadwal mundur, laporan di cabangnya (aturan milik 03, 04, 05, 10); melihat audit cabangnya tanpa log medis; mengubah kuota awal dan batas maksimal cabangnya lewat Pengaturan sistem ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)); mengelola WhatsApp cabangnya ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)); melihat Bank tindakan serta menambah dan mengubah tindakan cabangnya ([hak per aksi](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa)).
5. **Yang tidak boleh:** membuat cabang; mengatur akun Admin lain, termasuk mengubah role atau cabang Admin (hanya Superadmin, supaya Admin cabang tidak dapat menaikkan haknya sendiri); membaca atau mengubah rekam medis; mengubah status dokter global; mengganti nomor HP akun nonaktif; pengaturan sistem selain seksi kuota cabangnya (masa simpan catatan aktivitas dan kontak bantuan), kondisi gigi, teks persetujuan; nomor utama WhatsApp; mengubah tindakan bawaan dan tindakan tambahan Superadmin ([bank tindakan](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa)).
6. **Admin tanpa cabang:** semua kemampuan ditolak terpusat (403); props izin kosong; halaman pertama menampilkan keterangan "Belum ada cabang" (§6, [ui.md §2.6](ui.md#26-dashboard-keterangan-akun)).
7. **Akun ganda Admin + dokter:** membatalkan undangan asisten dokter lain di cabang yang dikelolanya sebagai Admin diperbolehkan; di luar cabangnya mendapat 404.
8. **Daftar pengguna Admin cabang:** hanya akun dokter (pasangan aktif di cabangnya) dan asisten (penugasan `active` di cabangnya, atau akun yang dibuat untuk cabangnya dan belum pernah punya penugasan, `users.created_for_branch_id`, D-627); tanpa Admin, Superadmin, pasien, dan akun sendiri. Atas akun itu Admin cabang hanya melihat, menonaktifkan atau mengaktifkan, dan mereset sandi; tidak mengubah role atau cabang Admin.

9. **Dokter yang juga praktik di cabang lain:** Admin cabang hanya mengatur hubungan dokter itu dengan cabangnya (menghubungkan, melepas, dan mengaktifkan atau menonaktifkan praktik di cabangnya). Data akun dan identitas dokter yang juga dipakai cabang lain, serta status dokter global, tetap hanya diubah Superadmin. Reset sandi dan menonaktifkan atau mengaktifkan akun dokter di cabangnya tetap mengikuti [§4.8](spec-aturan-operasional.md#48-kelola-pengguna-adminusers) butir 5.

**Keadaan aplikasi untuk butir 4, 5, dan 9:** sudah mengikuti aturan (D-627, D-628). `BranchPolicy::create` tetap hanya Superadmin; `DoctorPolicy::create`, `UserPolicy::create`, dan `UpdateBranch` (nama, alamat, nomor kontak, zona waktu, status) terbuka bagi Admin cabang untuk cabangnya; `DoctorPolicy::updateBranches` terbuka bagi Admin cabang untuk dokter yang terlihat di daftarnya dan hanya menyentuh hubungan dengan cabang yang ia pegang; `DoctorPolicy::updateStatus`, `UserPolicy::updateAccess`, dan `UserPolicy::changePhone` tetap hanya Superadmin; undangan asisten oleh Admin lewat `DoctorAssistantInvitePolicy::createForDoctor` ([§4.9](spec-aturan-operasional.md#49-undangan-asisten)). Bagi Admin cabang, halaman Pengaturan sistem hanya memuat seksi kuota cabangnya. Anak menu Pengaturan sistem adalah Bank tindakan dan WhatsApp. Admin cabang dapat melihat status, memindai QR, menyambung ulang, menghubungkan nomor dan menghapus sesi WhatsApp cabangnya ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)).

### 4.4 Superadmin dan Superadmin utama

1. Superadmin wajib ada sejak instalasi. Superadmin membaca semua rekam medis tanpa dapat mengubahnya, dan setiap pembukaan dicatat ([06](../06-clinical-records/spec.md)). Superadmin dapat memulihkan operasional praktik (bertindak sebagai pemilik praktik mana pun) tanpa mengubah isi klinis.
2. **Superadmin utama** = akun Superadmin pertama (`users.is_primary_superadmin`). Tidak dapat diubah, dinonaktifkan, atau di-reset dari aplikasi oleh siapa pun, termasuk Superadmin lain. Superadmin lain (bukan utama) hanya dapat dikelola oleh Superadmin lain. Akun sendiri tidak dapat dikelola lewat `admin/users`.
3. **Superadmin aktif terakhir** tidak dapat dicabut role-nya atau dinonaktifkan.
4. **Aturan sasaran bersama** (`UserPolicy::canManage`): bukan akun sendiri; Superadmin sebagai sasaran hanya oleh Superadmin lain terhadap Superadmin yang bukan utama.
5. Ubah role/cabang Admin dan ganti nomor HP mensyaratkan role `superadmin`; membuat akun mensyaratkan role `superadmin` atau, untuk akun dokter dan asisten, Admin cabang di cabangnya (§4.1, §4.3).

Aturan §4.5 sampai §4.14 berada di berkas lanjutan [spec-aturan-operasional.md](spec-aturan-operasional.md) (pemecahan per tema; tidak ada isi dibuang):

| Bagian | Isi |
|---|---|
| [§4.5](spec-aturan-operasional.md#45-dokter-asisten-dan-akun-berperan-ganda) | Dokter, asisten, dan akun berperan ganda |
| [§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik) | Kelola cabang, dokter, dan cabang praktik |
| [§4.7](spec-aturan-operasional.md#47-toleransi-pasien-terlambat-pengaturan-dokter) | Toleransi pasien terlambat (pengaturan dokter) |
| [§4.8](spec-aturan-operasional.md#48-kelola-pengguna-adminusers) | Kelola pengguna (`admin/users`) |
| [§4.9](spec-aturan-operasional.md#49-undangan-asisten) | Undangan asisten |
| [§4.10](spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding) | Penugasan asisten dan onboarding |
| [§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang) | Hak khusus: kuota per cabang, WhatsApp cabang, nomor kontak cabang |
| [§4.12](spec-aturan-operasional.md#412-audit) | Audit |
| [§4.13](spec-aturan-operasional.md#413-inisialisasi-dan-seeder) | Inisialisasi dan seeder |
| [§4.14](spec-aturan-operasional.md#414-jam-buka-cabang) | Jam buka cabang |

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

`doctor_branches.is_active`, `doctors.is_active`, dan `branches.is_active` berpindah bebas antara aktif dan nonaktif lewat aksi di [§4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik) (kecuali ditolak aturan penolakan). Status akun (`AccountStatus`) milik [../01-auth-account/spec.md §6](../01-auth-account/spec.md#6-istilah--enum); aturan menonaktifkan akun di [§4.8](spec-aturan-operasional.md#48-kelola-pengguna-adminusers).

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
| Praktik | Pasangan dokter + cabang sebagai satuan hak operasi. Praktik sah bila pasangan, dokter, dan cabang aktif; dokter nonaktif menutup praktiknya di semua jalur. Predikat `User::canOperatePractice` dan scope `DoctorBranch::scopeOperableBy` memakai satu syarat yang sama. Daftar klinis asisten (kunjungan, permintaan perubahan rekam medis) dan opsi dokter pada delegasi edit memakai syarat yang sama ([spec-aturan-operasional.md §4.5](spec-aturan-operasional.md#45-dokter-asisten-dan-akun-berperan-ganda)). |
| Jam buka cabang | Jam buka tiap hari dalam seminggu milik cabang, dibaca dalam zona waktu cabang ([§4.14](spec-aturan-operasional.md#414-jam-buka-cabang)). Tabel dan pengaturannya sudah ada; baru dipakai aturan lama sesi (domain 03, D-647). |
| Pengecualian jam buka | Penyimpangan jam buka cabang pada satu tanggal: tutup (libur) atau buka lebih lama; mengalahkan jam mingguan pada tanggal itu. Sudah ada di aplikasi; baru dipakai aturan lama sesi (domain 03, D-647). |
| Undangan / kode join | Kode 8 karakter yang dibuat dokter, atau Admin cabang untuk dokter di cabangnya, untuk mengajak asisten; masa berlaku 1–30 hari (bawaan 7), sekali pakai. |
| Penugasan (assignment) | Relasi dokter–asisten per cabang (many-to-many), berstatus `AssignmentStatus`. |
| Onboarding | Langkah wajib asisten pada penugasan pertama: undangan, toleransi dokter, jadwal praktik. |
| Toleransi pasien terlambat (pengaturan dokter) | Didefinisikan di [Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum); kolomnya (`late_after_minutes`) milik tabel dokter domain ini ([data.md](data.md)). |
| Superadmin utama | Akun Superadmin pertama; tidak dapat diubah dari aplikasi dan tidak dapat disentuh akun lain. |
| Admin cabang | Akun `admin` yang memegang satu atau lebih cabang; paket izin operasional; halaman cabang, dokter, pengguna, audit terbatas cabangnya. |
| Admin tanpa cabang | Akun `admin` tanpa baris cabang; semua kemampuan ditolak (403); hanya profil/ganti sandi dan halaman keterangan. |
| Dokter murni | Akun `doctor` tanpa `assistant`, `admin`, `superadmin`: tidak mendaftarkan walk-in dan tidak mengubah jadwal janji pasien. |
| Lingkup cabang | Batas data/aksi Admin cabang: praktik di cabang yang dipegang; di luar lingkup 404. |
| Akun di cabangnya | Bagi Admin cabang: dokter dengan pasangan aktif di cabangnya, asisten dengan penugasan `active` di cabangnya, atau asisten yang dibuat untuk cabangnya (`users.created_for_branch_id`) dan belum pernah punya penugasan di cabang mana pun (D-627); bukan Admin, Superadmin, atau pasien. |
| Akun ganda | Satu akun memegang beberapa role. |
| Nomor kontak cabang | Kolom opsional data cabang (`branches.contact_phone`) untuk kontak di teks pemberitahuan; kosong = kontak bantuan klinik ([§4.11](spec-aturan-operasional.md#411-hak-khusus-kuota-per-cabang-whatsapp-cabang-nomor-kontak-cabang)). |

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

Nama `sumber.aksi`; Policy memeriksa batas data. Kolom "Role bawaan" adalah pemetaan seeder dan satu-satunya sumber hak: izin tidak diberikan langsung per akun, jadi tidak ada label izin di layar. Artinya mengikuti penggunaan di kode.

| Izin | Mengizinkan | Role bawaan |
|---|---|---|
| `appointments.book-own` | Pendaftaran pasien dalam akun sendiri | patient |
| `appointments.manage` | Pendaftaran orang lain, persetujuan, penolakan, pembatalan, ubah jadwal oleh petugas | assistant, doctor, admin, superadmin |
| `patients.manage` | Identitas dan akun pasien, reset manual | assistant, doctor, admin, superadmin |
| `patients.move-account` | Memindahkan pasien ke akun lain | assistant, doctor, admin, superadmin |
| `schedules.manage` | Jadwal, pengecualian, sesi, kuota, durasi, toleransi | assistant, doctor, admin, superadmin |
| `queue.manage` | Check-in, panggil, status, urutan, tidak hadir, pemulihan antrean | assistant, doctor, admin, superadmin |
| `medical-records.view` | Membaca catatan medis dalam lingkup (Superadmin: semua cabang) | assistant, doctor, superadmin |
| `medical-records.edit` | Menyunting langsung catatan medis dan odontogram | doctor |
| `medical-records.request-change` | Mengajukan perubahan medis dan permintaan delegasi | assistant |
| `medical-files.manage` | Unggah, visibilitas, dan unduh lampiran | assistant, doctor |
| `assistants.manage` | Undangan, penugasan, delegasi, keputusan permintaan delegasi | doctor |
| `reports.view` | Membaca dasbor laporan dalam lingkup | assistant, doctor, admin, superadmin |
| `reports.export` | Ekspor PDF, CSV, XLSX | assistant, doctor, admin, superadmin |
| `users.manage` | Pengelolaan akun sesuai batas peran, lingkup, dan status Superadmin utama | admin, superadmin |
| `branches.manage` | Pengelolaan klinik, cabang, dan dokter sesuai batas Superadmin/Admin cabang; [bank tindakan](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa) bagi Admin cabang | admin, superadmin |
| `settings.manage` | Pengaturan sistem, kondisi gigi, dan [bank tindakan](../06-clinical-records/spec-bank-tindakan.md#3-siapa-boleh-apa) | superadmin |
| `consent-texts.manage` | Teks persetujuan | superadmin |
| `audit-log.view` | Membaca audit log menurut peran dan lingkup | assistant, doctor, admin, superadmin |
| `whatsapp.manage` | Status dan pemasangan ulang WhatsApp (nomor utama dan semua cabang); Admin cabang memakai role `admin` dan izin `branches.manage` untuk cabangnya, bukan izin ini | superadmin |

Catatan: izin `users.manage` dan `branches.manage` dipegang role `admin` dan `superadmin`, tetapi operasi khusus Superadmin mensyaratkan role (§4.1). Admin tidak mewarisi izin klinis; izin klinis role `superadmin` hanya `medical-records.view`. Perubahan izin tidak pernah mengubah data klinis.

### 6.4 Enum

Label persis seperti di `app/Enums/`.

| Enum | Nilai → label | Kolom |
|---|---|---|
| `InviteStatus` | `pending` → Menunggu; `accepted` → Diterima; `expired` → Kedaluwarsa; `revoked` → Dicabut | `doctor_assistant_invites.status` |
| `AssignmentStatus` | `pending_configuration` → Perlu Konfigurasi; `active` → Aktif; `revoked` → Dicabut | `doctor_assistant_assignments.status` |

`AccountStatus` didefinisikan di [../01-auth-account/spec.md §6](../01-auth-account/spec.md#6-istilah--enum); `ConsentType` di [../11-admin-settings/spec.md §6](../11-admin-settings/spec.md#6-istilah--enum). Badge status cabang memakai label sama dengan `AccountStatus`: "Aktif" dan "Nonaktif".

## 7. Keputusan & alasan

Keputusan terbaru (berlaku):

- D-695 — gerbang onboarding asisten membaca tabel penugasan dengan satu query (bukan dua), tanpa mengubah arah pengalihan, 403 selain GET/HEAD, atau flash; alasan: halaman kalender asisten sudah memakai 14 dari 14 query yang dianggarkan ([08-assistant-calendar/data.md](../08-assistant-calendar/data.md)), dan kartu "perlu ditangani" jenis pasien tersisa (PK-38) butuh satu query tambahan; batas tidak dinaikkan.
- D-627 — akun asisten yang dibuat Admin cabang menyimpan cabang pembuatnya di kolom `users.created_for_branch_id` (nullable, FK `branches` restrict; akun lama dan akun buatan Superadmin berisi null, data lama tidak diubah), dan "akun di cabangnya" bagi Admin cabang diperluas dengan asisten yang `created_for_branch_id`-nya cabang itu dan belum pernah punya baris penugasan di cabang mana pun (status apa pun); begitu akun punya satu baris penugasan apa pun, penanda itu tidak dipakai lagi selamanya, akun yang semua penugasannya `revoked` tidak kembali ke cabang pembuat, dan kolom tidak dikosongkan; Admin dengan lebih dari satu cabang aktif wajib memilih cabang saat menambah asisten (satu cabang terisi otomatis, Superadmin tanpa cabang); Admin cabang tetap hanya melihat, menonaktifkan atau mengaktifkan, dan mereset sandi akun itu, tidak mengubah role atau cabang Admin; definisi lingkupnya satu sumber di `UserPolicy::inBranchScope` yang dipakai juga `ListUsers`; alasan: asisten baru belum punya penugasan, jadi tanpa penanda akunnya tidak muncul di daftar Pengguna cabang pembuatnya dan tidak dapat diurus Admin cabang itu (keputusan user 14 Des 2026).
- D-628 — mekanisme hak baru Admin cabang: (1) undangan asisten dibuat dari sheet "Undangan asisten {dokter}" lewat tombol "Buat undangan" yang membuka dialog undangan yang sama dengan jalur dokter (masa berlaku 1–30 hari, bawaan 7), rute `POST /admin/doctors/{doctor}/assistant-invites` (`admin.doctors.assistant-invites.store`), terikat satu dokter dan satu cabang yang dipegang Admin tempat dokter itu berpraktik aktif (lebih dari satu → isian Cabang wajib, satu → terisi otomatis), `created_by_user_id` Admin, kode dan audit sama dengan jalur dokter, hak lewat `DoctorAssistantInvitePolicy::createForDoctor` (dokter yang tidak berpraktik di cabang Admin 404, Superadmin 403); (2) "menambah dokter dan menghubungkannya" berarti membuat akun dokter baru dari sheet "Tambah dokter" (pilihan cabang dibatasi cabang yang ia pegang) dan mengatur hubungan dokter yang terlihat di daftarnya dengan cabang yang ia pegang lewat sheet cabang praktik; "terlihat" berarti pasangan aktif atau nonaktif di cabang yang ia pegang, sehingga dokter yang pernah dilepas dapat dihubungkan lagi, sedangkan lingkup akun di daftar Pengguna tetap pasangan aktif; hubungan dengan cabang lain dipertahankan di server, dan menghubungkan dokter yang belum terlihat tetap jalur Superadmin; (3) id cabang di luar lingkup pada isian ditolak 422 (`validation.exists`, untuk undangan `assistants.unavailable_branch`) dan objek di luar lingkup pada URL 404; (4) menu sidebar tidak berubah, hanya tombol dan isian di halaman yang sudah ada; (5) teks layar hanya petugas: "Tambah dokter" dan "Tambah pengguna" memakai teks yang sudah dipakai Superadmin, isian baru "Cabang" dengan bantuan "Pilih cabang yang Anda kelola.", tombol "Buat undangan", dan isian zona waktu serta status di sheet ubah cabang tampil seperti untuk Superadmin; (6) audit: bila akun asisten dibuat untuk cabang, `create_temporary_account` memuat `branch_id` dan `assign_role` memuat `scope.branch_id`, dan bila pelakunya Admin cabang, `before/after.branch_ids` dan `scope.branch_ids` pada `update_doctor_branches` hanya berisi cabang dalam lingkupnya (Superadmin tetap penuh); alasan: catatan itu harus tampil di audit cabang pembuat dan tidak boleh membuka id cabang lain.
- D-618 — jam buka cabang disimpan di dua tabel `branch_opening_hours` (satu baris per cabang per hari ISO, jam wajib) dan `branch_opening_exceptions` (satu baris per cabang per tanggal, jam kosong bila tutup, pembuat tercatat) dengan FK restrict, dan dibaca aturan sesi lewat satu kelas `BranchOpeningHours` dengan tiga keadaan (belum diatur, tutup, buka) tanpa cache; alasan: bentuk data dan satu pintu baca dibuat sekarang agar paket aturan sesi tidak menebak.
- D-619 — jam buka diatur lewat lima route di grup admin (baca JSON, simpan tujuh hari sekaligus, tambah/ubah/hapus pengecualian) dengan `BranchPolicy::manageOpeningHours` yang aturannya sama dengan `update` dan tanpa mengubah `viewAny`, `create`, maupun `update`; alasan: hak Admin cabang atas cabangnya mengikuti aturan yang sudah berlaku dan perluasan hak lain tetap di paket lain.
- D-620 — setiap simpan jam buka yang mengubah sesuatu menulis satu audit di kelompok `branches` dalam transaksi yang sama (peta tujuh hari atau isi pengecualian, termasuk keterangannya, sebagai `before` dan `after`), dan simpan tanpa perubahan tidak menulis apa pun; alasan: jejak perubahan jam operasional cabang harus utuh tanpa baris kosong.
- D-621 — jam buka diatur dari sheet "Jam buka {cabang}" yang dibuka dari butir "Jam buka" di menu titik tiga baris halaman Cabang (bagian jam mingguan dengan kotak centang buka/tutup dan tombol simpan di footer sheet, serta bagian pengecualian tanggal berupa daftar baris dengan aksi "Ubah" dan menu "Hapus", dialog terpisah untuk tambah/ubah dan hapus), bukan halaman baru; alasan: selaras dengan halaman sejenis dan design system 04-components (menu baris seperti tabel Dokter dan Pengguna, kotak centang untuk nilai yang baru tersimpan lewat tombol, daftar baris di dalam sheet, footer `SheetActions`), hak tampil aksi ditentukan server per baris, dan isian Keterangan memuat petunjuk privasi baku karena nilainya tampil di Audit log.
- D-622 — tanggal pengecualian paling awal hari ini menurut tanggal lokal cabang, pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus, dan "buka lebih lama" harus mencakup jam mingguan hari itu dan lebih panjang darinya; alasan: sejarah libur tidak ditulis ulang dan pengecualian yang tidak memperpanjang jam buka tidak berarti.
- D-439 — izin langsung per akun dihapus; hak hanya dari role, lingkup cabang/profil/penugasan; operasi khusus Superadmin mensyaratkan role; matriks §4.2 disepakati user (membatalkan pilihan "pemegang izin non-Admin tetap global").
- D-577 — gerbang role Superadmin pada paket PK-07 juga mencakup pengaturan sistem, kondisi gigi, teks persetujuan, dan route WhatsApp (hanya Superadmin), dengan satu pengecualian: kuota awal dan batas maksimal cabang sendiri bagi Admin cabang (D-625); perluasan hak Admin cabang lain dikerjakan di paket lain; diperluas D-627 dan D-628; alasan: brief paket menetapkan batas itu dan menolak melonggarkan Admin cabang sebelum waktunya.
- D-578 — gerbang memeriksa role `superadmin` DAN izinnya, sehingga Superadmin yang izinnya dicabut tetap ditolak; alasan: aturan lama "Superadmin tanpa izin tidak mendapat bypass" dipertahankan.
- D-579 — izin langsung yang masih ada dilepas satu kali lewat migration data berjejak audit (satu `update_user_access` per akun tanpa pelaku), idempoten, dan `down()` tidak mengembalikan; alasan: mengembalikan izin langsung melanggar D-439 dan jejak pelepasan harus bisa diperiksa.
- D-580 — judul sheet "Ubah role dan izin" dan toast "Role dan izin :name berhasil disimpan." dipertahankan walau sheet hanya mengubah role dan cabang Admin; yang hilang hanya bagian "Izin tambahan" dan props `permission_options`; alasan: teks yang terlihat pengguna tidak diubah tanpa keputusan user.
- D-582 — jalur daftar klinis asisten (kunjungan, permintaan perubahan rekam medis) dan opsi dokter pada delegasi edit memakai syarat praktik sah yang sama dengan `canOperatePractice` (pasangan, dokter, dan cabang aktif), sedangkan histori dan riwayat milik dokter pemilik tetap terbaca; alasan: D-511 menutup praktik dokter nonaktif di semua jalur, dan daftar yang masih terbuka setelah detail tertutup membuka data klinis di luar lingkup.
- D-583 — gerbang halaman WhatsApp (status dan paksa pairing ulang) adalah ability `manage-whatsapp` di `WhatsappConnectionPolicy` (role `superadmin` dan izin `whatsapp.manage`) yang dipanggil FormRequest lewat Gate, karena halaman itu tidak punya model dan 05-code-style-laravel.md §3.6 melarang logika izin ditulis di FormRequest. Diubah D-880 dan D-896.
- D-440 — Admin cabang diarahkan boleh mengelola cabangnya sendiri; rinciannya menjadi aturan lewat D-546, dengan kutipan user bahwa Admin cabang "seharusnya boleh melakukan apapun di sistem cabangnya".
- D-546 — Admin cabang boleh membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu, status, dan jam buka cabangnya, dan mengundang asisten, tetapi tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain; alasan: user memilih "Ya, dengan batas", dan akun Admin hanya diatur Superadmin supaya Admin cabang tidak dapat menaikkan haknya sendiri, sedangkan untuk dokter yang praktik di banyak cabang Admin cabang hanya mengatur hubungan dengan cabangnya karena data akunnya dipakai cabang lain.
- D-466 — batas kuota maksimum per sesi dibuat per cabang dalam tabel; Superadmin semua/satu cabang, Admin cabang hanya cabangnya (pengecualian atas aturan Superadmin-saja); diperjelas D-623 (Admin cabang mengubah kuota awal dan batas maksimal cabangnya).
- D-481 — Admin cabang boleh status, scan QR, sambung ulang, hapus sesi, dan antrean pemberitahuan WhatsApp cabangnya; nomor utama hanya Superadmin; keputusan ini sendiri tidak memberi hak di luar WhatsApp.
- D-880 — gerbang Admin cabang untuk WhatsApp meniru `SystemSettingPolicy`: role `admin` + izin `branches.manage` + `administersBranch($branch)`; `whatsapp.manage` tidak ditambahkan ke role Admin. Nomor utama bagi Admin cabang 403; cabang yang tidak dipegang atau tidak ada 404 (`Response::denyAsNotFound()`); peran lain dan Admin tanpa cabang 403. Rincian: [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §7 dan [../12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4.
- D-479 — kolom opsional "Nomor kontak cabang" diisi Admin cabang atau Superadmin untuk teks pemberitahuan.
- D-611, D-612, D-613 — format, kerahasiaan di audit, dan sifat opsional Nomor kontak cabang diputuskan bersama Kontak bantuan; alasan dan rumusan ada di [../11-admin-settings/spec.md](../11-admin-settings/spec.md) §7.
- D-429 — akun Superadmin pertama dibuat dengan `app:create-superadmin` saat instalasi; seeder hanya peran dan akun demo.
- D-414 — seeder demo hanya di local, testing, staging, tidak di production.
- D-413 — sandi awal bersama untuk akun buatan petugas dan akun demo adalah risiko yang diterima user.
- D-485 — akun dokter-sekaligus-asisten boleh menyunting rekam medis pasien dokter lain lewat izin edit dari dokter itu.
- D-444 — tanpa izin/peran 403, di luar lingkup 404, sesuai pola Policy aplikasi.
- D-488 — toleransi terlambat tidak diberi angka baru sampai sesi diskusi khusus; batas durasi sesi mengikuti jam praktik (pekerjaan kode terpisah).
- D-489 — sesi dokter yang sama tidak boleh bentrok di jalur mana pun, termasuk onboarding (aturan milik domain 03).
- D-491 — jadwal pasien yang bentrok ditolak (anti-bentrok sisi pasien; aturan milik domain 04, onboarding hanya menaut).
- D-497 — zona waktu cabang hanya WIB, WITA, atau WIT dan hanya boleh diganti bila cabang belum punya sesi mendatang, supaya jam sesi, pasien, dan sesi hasil generator tidak bergeser atau bertumpuk.
- D-607 — "sesi mendatang" berarti sesi cabang yang `ends_at`-nya belum lewat, status apa pun, dan kunci zona diperiksa di `UpdateBranch` setelah baris cabang dikunci agar satu aturan memegang kunci dan tidak ada pemeriksaan ganda.
- D-608 — zona di luar WIB, WITA, WIT ditolak walau sama dengan nilai yang tersimpan, tanpa jalan pintas untuk cabang lama; validasi zona IANA lama dipertahankan lebih dulu (`bail`), baru aturan tiga zona dengan pesan sendiri, agar zona yang bukan IANA tetap memakai pesan bawaannya.
- D-609 — penolakan zona terkunci hanya tampil sebagai galat di isian Zona waktu saat menyimpan, tanpa props atau tampilan kunci tambahan, supaya layar tetap sederhana.
- D-519 — semua sesi mendatang menghalangi ganti zona, termasuk yang Dibatalkan, karena sesi Dibatalkan tetap tersimpan dengan jam menurut zona cabang dan ikut bergeser bila zona diganti.
- D-516 — Dokter tetap bisa praktik tanpa asisten, jadi bentrok asisten cukup diperingatkan.
- D-531 — Peringatan bentrok asisten hanya untuk cabang lain dan tampil kepada asisten yang menerima undangan, karena bentrok di cabang yang sama tidak menyulitkan asisten dan ia pihak yang menyimpan.
- D-520 — Hak memasang jadwal mundur sama dengan hak menjalankan antrean praktik itu, karena orang yang menjalankan antrean yang tahu pelayanan sedang mundur.
- D-545 — Admin cabang boleh memasang, mengubah, dan menghapus jadwal mundur hanya di cabangnya, karena matriks hak sudah memberinya persetujuan pendaftaran dan antrean di cabangnya.
- D-503 — jam buka cabang per hari dan pengecualian per tanggal disetujui sebagai pengaturan baru milik domain ini (tabel, layar, hak), sedangkan aturan semua sesi di dalam jam buka milik domain 03, supaya sesi tidak dapat dibuat di luar waktu cabang beroperasi.
- D-515 — hari tanpa baris jam buka berarti tutup, cabang tanpa baris sama sekali "belum diatur", dan pengecualian per tanggal boleh diubah atau dihapus selama tanggal belum lewat, supaya arti data kosong tidak ditebak dan kesalahan input dapat dikoreksi.
- D-511 — dokter nonaktif menutup praktiknya di semua jalur dengan menyamakan `canOperatePractice` dengan `scopeOperableBy`, supaya satu aturan menentukan praktik yang sah.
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
- D-76, D-77 — kelola cabang: daftar, tambah, ubah terbatas lewat Policy, validasi zona waktu, tabel dengan status dan satu tombol "Ubah", pemilih tiga zona Indonesia.
- D-78, D-79 — pembuatan dokter atomik (akun, role, profil, cabang aktif, audit); halaman "Dokter" dengan sheet tambah dan tanpa sandi sementara di layar.
- D-80, D-81 — kelola pengguna membatasi daftar dan tambah asisten lewat Policy dengan audit pembuatan akun sementara; halaman "Pengguna" dengan sheet tambah.
- D-82 — hak operasi praktik bagi pemilik atau asisten aktif pada praktik yang sah (pasangan, dokter, dan cabang aktif), dengan pengecualian pemulihan operasional Superadmin.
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
- D-255, D-265, D-285, D-289 — daftar berpaginasi dan bisa dicari; props berupa satu Resource collection dengan `data`, `meta`, `links`; urutan bawaan daftar Asisten (nama asisten A–Z, lalu `id`) dan daftar Undangan (`id` turun) tetap, dengan `id` sebagai pemecah seri, supaya paginasi stabil.
- D-266 — dokter murni tidak membuat walk-in dan tidak memindah jadwal pasien; asisten dan admin yang mengurusnya.
- D-284 — uji keyboard menu ubah cabang praktik tidak bergantung pada dua ketikan dalam satu detik.
- D-330 — Asisten dan Undangan berdampingan mulai 768px, segmen di ponsel; bentuk mengikuti lebar kolom.
- DL-05 — role dan permission memakai daftar izin Spatie yang ditetapkan.
- DL-27 — tabel `clinics` tanpa kolom status.
- DL-37, DL-38 — kode undangan 8 karakter tampil sekali dan disimpan SHA-256; Superadmin membuat akun dokter/asisten, asisten bergabung lewat kode.
- DL-59 — Superadmin utama dilindungi, aturan aksi pengguna menurut pelaku; Superadmin mengubah cabang praktik dan status dokter.
- D-473 — dokumen mengikuti aplikasi saat ini: jumlah izin role Admin dan perilaku test Browser kelola pengguna ditulis sesuai kode, bukan sesuai rancangan lama.
- D-560 — Aturan dan isi layar hak Admin cabang (akun dokter dan asisten, dokter, zona waktu dan status cabang, undangan asisten) dan layar jam buka cabang disetujui user, dan susunan layar serta menunya dibuat mengikuti design system saat tiket lalu diperiksa user saat meninjau hasil paket; alasan: keputusan user 13 Des 2026 (rancangan tidak perlu dibahas dua kali).
- D-540 — Istilah “Toleransi pasien terlambat (pengaturan dokter)” didefinisikan di domain 03; domain ini hanya menautkannya, karena kolomnya milik tabel dokter dan arti istilahnya milik jadwal dan sesi.
- D-1065 — Onboarding, terima undangan, buat undangan, aktif/nonaktif praktik, dan cabut penugasan mengunci dokter sebelum praktik dan penugasan; alasan: keputusan user 25 Des 2026; membalik onboarding saja membuat tiga jalur lain berlawanan dengannya, dan cabut penugasan sudah terbalik.

## 8. Hal terbuka

| Hal | Rujukan |
|---|---|
| Pendekatan persetujuan setelah penerimaan undangan (approval dokter atas asisten yang bergabung) | [OQ-08](../../09-open-items.md#oq-08) |
| Kalender dan dashboard akun yang sekaligus dokter dan asisten | [OQ-68](../../09-open-items.md#oq-68) |
