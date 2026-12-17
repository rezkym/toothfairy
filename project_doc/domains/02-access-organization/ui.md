# Akses & organisasi — UI

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: halaman, susunan, komponen, teks UI, keadaan, dan perilaku responsif apa yang dimiliki domain akses & organisasi (cabang, dokter, pengguna, asisten & undangan, onboarding, halaman keterangan akun). |
| Sumber kebenaran | `resources/js/pages/admin/{branches,doctors,users}.tsx`, `resources/js/pages/staff/assistants/index.tsx`, `resources/js/pages/staff/onboarding/show.tsx`, `resources/js/pages/dashboard.tsx`, `resources/js/components/{branches,doctors,assistants,onboarding}/`, `resources/js/components/admin/user-*.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md) (sidebar, kerangka, tabel↔daftar), [../../design/04-components/README.md](../../design/04-components/README.md) (Data Table, sheet, dialog), [../../design/05-ux-writing.md](../../design/05-ux-writing.md) (teks baku umum) |

## 1. Halaman (route → berkas page)

| Route (nama) | URL | Page | Pengguna |
|---|---|---|---|
| `admin.branches.index` | `/admin/branches` | `pages/admin/branches.tsx` | Superadmin (semua cabang), Admin cabang (cabangnya) |
| `admin.doctors.index` | `/admin/doctors` | `pages/admin/doctors.tsx` | Superadmin, Admin cabang |
| `admin.users.index` | `/admin/users` | `pages/admin/users.tsx` | Superadmin, Admin cabang (dokter dan asisten di cabangnya) |
| `staff.assistants.index` | `/staff/assistants` | `pages/staff/assistants/index.tsx` | Dokter |
| `staff.onboarding.index`, `staff.onboarding.show` | `/staff/onboarding`, `/staff/onboarding/{assignment}` | `pages/staff/onboarding/show.tsx` | Asisten dengan penugasan belum dikonfigurasi atau tanpa penugasan |
| `dashboard` (keterangan akun) | `/dashboard` | `pages/dashboard.tsx` | Akun tanpa cabang, tanpa peran, atau tanpa akses halaman |
| (sheet di halaman Cabang) pengaturan jam buka cabang | `/admin/branches` | tanpa halaman sendiri; `components/branches/branch-opening-hours-sheet.tsx`, dibuka dari `pages/admin/branches.tsx` | Superadmin (semua cabang), Admin cabang (cabangnya) ([spec.md §4.2](spec.md#42-matriks-hak-akses)) |

Judul tab (`<Head>`), judul halaman (h1) dan breadcrumb sama dengan label menu: "Cabang", "Dokter", "Pengguna", "Asisten", "Onboarding". Di bawah 1024px h1 ada di top bar; h1 halaman hanya tampil mulai 1024px. Letak menu di sidebar per peran milik [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md); pengguna di kerangka onboarding hanya melihat satu item menu "Onboarding" tanpa tombol Keluar di sidebar.

## 2. Susunan

Bagian ini menggambarkan layar yang ada sekarang. Hak Admin cabang untuk membuat akun dokter dan asisten, menambah dokter, mengubah zona waktu dan status cabang, dan mengundang asisten ([spec.md §4.3](spec.md#43-admin-cabang), D-627, D-628) memakai halaman, sheet, dan dialog yang sudah ada tanpa halaman atau menu baru; tombol dan isian untuk hak itu tampil menurut flag dari server.

### 2.1 `admin/branches`

Header: h1 "Cabang" dan tombol utama "Tambah cabang" (hanya Superadmin). Di bawahnya satu tabel berpaginasi dan bisa dicari. Kolom: "Nama", "Alamat" (dipotong dengan "selengkapnya" bila panjang), "Zona waktu", "Status" (badge "Aktif" bertone sukses / "Nonaktif" bertone netral, label sama dengan label status akun), "Aksi" (satu menu titik tiga per baris seperti tabel Dokter dan Pengguna, `aria-label` "Menu {nama cabang}", setinggi 44 px di bawah 768 px dan 32 px mulai 768 px; butirnya "Ubah" dan, hanya pada baris yang `can_manage_opening_hours`-nya true dari server, "Jam buka"). Satu tombol menyisakan lebar untuk nama cabang sehingga nama tidak terpecah di tengah kata di 390, 768, dan 1440 px. Tanpa urut kolom. Pencarian: label "Cari cabang", placeholder "Nama atau alamat cabang". Sheet ubah/tambah dimiliki halaman.

### 2.2 `admin/doctors`

Header: h1 "Dokter" dan tombol utama "Tambah dokter" (Superadmin dan Admin cabang; flag `can_create`; pilihan cabang di sheet bagi Admin cabang hanya cabang yang ia pegang). Tabel kolom: "Nama" (baris 1 nama tampil, baris 2 nama akun abu-abu), "Cabang" (satu chip netral per cabang praktik), "Toleransi keterlambatan" ("Belum diatur" bila null), "Asisten" (jumlah), "Status", "Aksi" (menu titik tiga `aria-label` "Menu {nama tampil}"). Pencarian: "Cari dokter", placeholder "Nama dokter".

Menu baris:

| Pelaku | Isi menu |
|---|---|
| Superadmin | "Ubah cabang praktik"; pemisah; "Nonaktifkan" / "Aktifkan kembali" (status dokter); "Undangan asisten" |
| Admin cabang | "Ubah cabang praktik"; pemisah; satu butir per cabang di baris: "Nonaktifkan di {cabang}" / "Aktifkan kembali di {cabang}"; "Undangan asisten" |

"Undangan asisten" hanya tampil bila dokter punya cabang di baris. Admin cabang hanya melihat dokter yang berpraktik di cabangnya dan chip cabangnya sendiri.

### 2.3 `admin/users`

Header: h1 "Pengguna" dan tombol utama "Tambah pengguna" (Superadmin dan Admin cabang; flag `can_create`). Di bawah header, bagi Admin cabang, satu catatan: "Menampilkan akun dokter dan asisten di cabang Anda." Filter: pencarian "Cari pengguna" (placeholder "Nama atau nomor HP") dan filter "Role" (pilihan "Semua role" + role; Admin cabang hanya Dokter dan Asisten). Tabel kolom: "Nama", "Nomor HP" (format tampil `0812 3456 7890`), "Role" (satu chip per role; untuk Admin ditambah chip cabang, "Belum ada cabang" bila kosong), "Status" (badge), "Login terakhir" ("Belum pernah masuk" bila kosong; di ponsel diawali "Login terakhir: "), "Aksi" (menu titik tiga `aria-label` "Menu {nama}").

Menu baris (butir tampil menurut flag dari server `can_update_access`, `can_reset_password`, `can_change_phone`, `can_update_status`):

| Butir | Syarat |
|---|---|
| "Ubah role dan izin" | `can_update_access` (hanya Superadmin) |
| "Reset password" | `can_reset_password` (dialog kode milik [../01-auth-account/ui.md](../01-auth-account/ui.md)) |
| "Ganti nomor HP" | `can_change_phone` (hanya akun nonaktif, hanya Superadmin) |
| "Nonaktifkan" / "Aktifkan kembali" | `can_update_status` |

### 2.4 `staff/assistants/index`

Header: h1 "Asisten" dan tombol "Buat undangan". Bila dokter tidak punya cabang praktik aktif, tombol dinonaktifkan dan di dekatnya tampil teks yang meminta menghubungi admin ("Belum ada cabang praktik aktif. Hubungi admin …"). Satu bar pencarian (placeholder "Cari nama asisten atau cabang") di atas dua daftar:

- **Asisten**: kolom "Nama", "Cabang", "Status" (badge `AssignmentStatus`: "Perlu Konfigurasi" bertone peringatan, "Aktif" sukses, "Dicabut" netral), "Sejak", "Aksi" (header `sr-only`; tombol "Cabut" untuk penugasan `active`/`pending_configuration`).
- **Undangan**: kolom "Kode" (selalu `********`), "Cabang", "Status" (badge `InviteStatus`), "Kedaluwarsa", "Aksi" (tombol pembatalan untuk undangan yang dapat dicabut).

Susunan responsif ada di §6.

### 2.5 `staff/onboarding/show`

Kerangka terbatas. Judul "Onboarding", keterangan "Selesaikan semua langkah berikut sebelum mulai bekerja …", lalu tiga langkah berurutan, tiap langkah berstatus ikon + teks ("Selesai" atau "Belum selesai"):

1. **Masukkan kode undangan** — tanpa penugasan: isian "Kode undangan" (huruf besar, tanpa isi otomatis) dan tombol "Gunakan kode". Dengan penugasan: "Undangan dari {nama tampil} di {cabang} sudah diterima."
2. **Toleransi keterlambatan dokter** — nilai sekarang ("Belum diatur" bila null), isian "Toleransi keterlambatan (menit)", kotak centang "Saya sudah meninjau toleransi keterlambatan ini."
3. **Jadwal praktik** — daftar jadwal lokal (hari, jam, "Durasi sesi {n} menit · Kuota default {n}"), tombol "Tambah jadwal" dan "Ubah jadwal {hari} {jam}", keterangan bahwa perubahan disimpan saat onboarding diselesaikan, kotak centang "Saya sudah meninjau jadwal praktik ini."

Galat dari server tampil di bawah elemen yang bersangkutan: galat durasi sesi (“Durasi sesi maksimal {n} menit, sepanjang jam praktik jadwal ini.”) di bawah baris jadwal dan di isian “Durasi sesi (menit)” saat sheet baris itu dibuka, dan galat batas toleransi di bawah isian toleransi dengan fokus pindah ke isian itu; tidak ada yang tersimpan sampai semuanya lolos ([../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#jadwal-dan-penerbitan), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#toleransi-pasien-terlambat)).

Langkah 2 dan 3 terkunci dengan petunjuk "Masukkan kode undangan lebih dulu." sampai langkah 1 selesai. Tombol akhir "Selesaikan onboarding". Jadwal disimpan bersama toleransi dalam satu permintaan (`staff.onboarding.complete`); endpoint jadwal biasa diblokir gerbang onboarding.

### 2.6 `dashboard` (keterangan akun)

Satu kartu: judul dan pesan dari server menurut `reason` (teks di §4), dan tautan "Pengaturan akun". Berlaku untuk tiga keadaan: tanpa cabang, tanpa peran, tanpa akses.

### 2.7 Pengaturan jam buka cabang

Aturan dan hak di [spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang), tabel di [data.md §1.10](data.md#110-jam-buka-cabang), endpoint dan bentuk JSON di [backend.md §1.4](backend.md#14-jam-buka-cabang) dan §5. Tidak ada layar jam buka di [design/](../../design/03-layout-navigation.md); sheet dan dialognya memakai pola sheet dan dialog yang ada ([design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md)). **Mengubah jam buka, termasuk mengisinya pertama kali, membatalkan sesi kosong mendatang di luar jam buka baru dan menandai yang berpasien** ([spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang) butir 7); layar tidak menyebut akibat ke sesi.

- **Pintu masuk:** butir "Jam buka" di menu baris tabel cabang ([§2.1](#21-adminbranches)), tampil per baris menurut flag `can_manage_opening_hours` dari server. Membukanya menampilkan sheet "Jam buka {nama cabang}" (440px dari kanan; layar penuh dari bawah di ponsel) dengan deskripsi "Waktu setempat cabang: {WIB/WITA/WIT — zona}" agar jelas jam apa yang diisi. Isi dimuat dari endpoint JSON saat sheet dibuka (keadaan memuat dan galat di §5).
- **Bagian "Jam buka mingguan":** di atasnya, bila cabang belum punya baris jam buka sama sekali, kalimat netral "Jam buka belum diatur." Tujuh baris Senin sampai Minggu; tiap baris adalah grup (`role="group"`, `aria-labelledby` ke teks khusus pembaca layar "Jam buka {hari}") supaya isian "Jam buka" dan "Jam tutup" yang berulang tujuh kali terdengar bersama harinya, dan punya kotak centang buka/tutup (label nama hari, teks "Buka" atau "Tutup" di dekatnya; kotak centang, bukan saklar, karena nilainya baru tersimpan lewat tombol Simpan, [design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §6) dan dua isian jam `TimeInput` ([design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §9) "Jam buka" dan "Jam tutup" yang aktif hanya bila hari buka. Hari yang baru dibuka tidak diisi jam bawaan; petugas mengisinya. Satu tombol utama "Simpan jam buka" ada di footer sheet bersama "Kembali" (susunan `SheetActions` seperti sheet lain) dan hanya tampil setelah data termuat; hari tutup dikirim tanpa jam.
- **Bagian "Pengecualian tanggal":** tombol outline "Tambah pengecualian" dan daftar urut tanggal. Daftar adalah daftar baris di dalam sheet seperti daftar undangan di sheet "Undangan asisten" ([design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md) §Daftar baris), bukan tabel: baris 1 tanggal ringkas `d MMM yyyy`, baris 2 jenis "Tutup" atau "Buka HH.MM–HH.MM", baris ketiga keterangan bila ada. Aksi di kanan: satu aksi utama "Ubah" (`aria-label` "Ubah pengecualian {tanggal}") dan menu titik tiga (`aria-label` "Menu pengecualian {tanggal}") berisi "Hapus" (destruktif), hanya untuk tanggal yang belum lewat; yang sudah lewat tampil dengan lencana "Sudah lewat" tanpa aksi. Kosong: "Belum ada pengecualian tanggal."
- **Dialog tambah/ubah ("Tambah pengecualian" / "Ubah pengecualian"):** "Tanggal" (isian tanggal berkalender `DateField`, [design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §9; "hari ini" di kalender mengikuti zona waktu cabang; tanpa batas di browser, tanggal yang sudah lewat ditolak server), "Jenis" (dua pilihan "Tutup" dan "Buka lebih lama" dalam satu kelompok segmen seperti pilihan di dialog pindah akun; bawaan "Tutup"), "Jam buka" dan "Jam tutup" (isian jam `TimeInput`, hanya untuk "Buka lebih lama", bantuan "Harus mencakup jam buka mingguan hari itu dan lebih panjang darinya."), "Keterangan (opsional)" maks 255 karakter dengan teks bantu "Jangan menulis NIK, alamat, atau data medis." ([design/05-ux-writing.md](../../design/05-ux-writing.md) §14.3; nilainya tampil di Audit log), tombol utama "Simpan pengecualian" dan "Kembali". Galat dan bantuan ditautkan `aria-describedby` berurutan galat lalu bantuan.
- **Dialog hapus:** judul "Hapus pengecualian {tanggal}?", isi "Jam buka tanggal itu kembali mengikuti jam buka mingguan."; "Kembali" (fokus awal) dan "Hapus pengecualian" (destruktif). Galat bisnis dari server (tanggal sudah lewat) tampil sebagai peringatan di dalam dialog tanpa toast ganda.
- Hari tanpa baris jam buka berarti tutup, dan cabang tanpa baris sama sekali berstatus "belum diatur"; layar menampilkan keadaan itu apa adanya ([§4.14](spec-aturan-operasional.md#414-jam-buka-cabang)).

## 3. Komponen domain

Pola umum Data Table, sheet, dan dialog milik [../../design/04-components/README.md](../../design/04-components/README.md). Komponen khusus domain:

| Komponen | Berkas | Fungsi |
|---|---|---|
| `BranchTable`, `BranchSheet`, `branch-columns` | `components/branches/` | Tabel cabang; sheet tambah/ubah. Sheet berisi "Nama cabang", "Alamat", "Nomor kontak cabang (opsional)" (bantuan "Kosongkan bila cabang tidak punya nomor sendiri. Contoh: 0751 123456."; galat format "Nomor kontak cabang hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka." dan "Nomor kontak cabang maksimal 30 karakter."; kolom tidak ada di tabel daftar), pemilih "Zona waktu" ("WIB — Asia/Jakarta", "WITA — Asia/Makassar", "WIT — Asia/Jayapura") dan kotak centang "Cabang aktif". Pilihan zona hanya tiga zona itu; zona lain yang tersimpan pada cabang tidak ditambahkan sebagai pilihan. Pergantian zona yang ditolak karena cabang punya sesi mendatang tampil sebagai galat di bawah isian Zona waktu saat menyimpan ([spec-aturan-operasional.md §4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)); tidak ada tampilan kunci tambahan. Sheet ubah sama untuk Superadmin dan Admin cabang (cabangnya): zona waktu dan status dapat diubah keduanya (D-628). |
| `DoctorTable`, `doctor-columns`, `DoctorRowMenu` | `components/doctors/` | Tabel dan menu baris dokter (§2.2). |
| `DoctorSheet`, `BranchField` | `components/doctors/` | Sheet "Tambah dokter": "Nama lengkap", "Nomor HP" (bantuan "Contoh: 0812 3456 7890"), "Nama tampil" (bantuan "Nama yang dilihat pasien, mis. drg. Heidi"), "Spesialisasi", "Cabang praktik" (kotak centang cabang aktif; bagi Admin cabang hanya cabang yang ia pegang; "Belum ada cabang aktif. Tambah cabang dulu." bila kosong). Sandi sementara tidak ditampilkan. |
| `DoctorBranchesSheet` | `components/doctors/` | Sheet "Ubah cabang praktik {nama tampil}" (himpunan cabang aktif; bagi Admin cabang hanya cabang yang ia pegang, dan pilihan awal hanya pasangan yang aktif; hubungan dengan cabang lain tidak tampil dan tidak berubah). |
| `DoctorPracticeDialog` | `components/doctors/` | Dialog konfirmasi aktif/nonaktif praktik satu cabang (§4). |
| `DoctorStatusDialog` | `components/doctors/` | Dialog konfirmasi status dokter global (§4). |
| `DoctorInvitesSheet` | `components/doctors/` | Sheet "Undangan asisten {nama tampil}" berisi undangan tertunda dari JSON (§4, §5); bagi Admin cabang (flag `can_invite`) footer memakai susunan `SheetActions` (utama "Buat undangan", yang membuka `InviteDialog` untuk dokter itu, dan "Kembali"); bagi yang lain footer hanya "Kembali". |
| `UserTable`, `user-columns`, `user-cells`, `UserFilters`, `UserScopeNote` | `components/admin/` | Tabel, sel (chip role/cabang, menu baris), filter, catatan lingkup Admin cabang. |
| `UserSheet` | `components/users/` | Sheet "Tambah pengguna" (asisten): "Nama lengkap", "Nomor HP"; bagi Admin cabang yang memegang lebih dari satu cabang aktif ditambah Select "Cabang" (wajib; hanya cabang yang ia pegang; bantuan "Pilih cabang yang Anda kelola."; galat dan bantuan terhubung lewat `aria-describedby`); satu cabang → tanpa isian, terisi otomatis (D-627). |
| `UserAccessSheet` | `components/admin/` | Sheet "Ubah role dan izin {nama}": role (kotak centang role yang dapat diubah; Dokter dan Pasien terkunci/tersembunyi), pilihan cabang untuk Admin, tanpa bagian izin tambahan (catatan di bawah). |
| `UserStatusDialog` | `components/admin/` | Dialog konfirmasi status akun (§4); galat 422 tampil di dalam dialog tanpa toast. |
| `UserPhoneSheet`, `user-phone-menu` | `components/admin/` | Sheet "Ganti nomor HP {nama}" (isian "Nomor HP baru" dan "Alasan"). |
| `AssistantTable`, `InviteTable`, `assistant-columns`, `invite-columns`, `AssistantsViewSwitch` | `components/assistants/` | Dua tabel dan segmen "Asisten (n)" / "Undangan (n)". |
| `InviteDialog` | `components/assistants/` | Dialog "Buat undangan asisten" lalu dialog "Kode undangan" (tampil sekali). Dipakai dokter (halaman Asisten) dan Admin cabang (sheet undangan dokter; isian "Cabang" disembunyikan bila hanya satu cabang yang dapat dipilih). |
| `RevokeDialog`, `RevokeInviteDialog` | `components/assistants/` | Dialog cabut asisten dan pembatalan undangan. |
| `BranchOpeningHoursSheet`, `OpeningExceptionDialog`, `DeleteOpeningExceptionDialog`, `opening-hours-types` | `components/branches/` | Sheet "Jam buka {cabang}" (§2.7) dengan editor tujuh hari (kotak centang buka/tutup), tombol di footer `SheetActions`, dan daftar baris pengecualian; dialog tambah/ubah pengecualian; dialog konfirmasi hapus. Memuat data lewat `fetch` JSON dan menyimpan lewat Inertia (`router.put/post/patch/delete`); tipe bentuk JSON di `opening-hours-types.ts`. |
| `OnboardingStep`, `OnboardingScheduleSheet`, `onboarding-options` | `components/onboarding/` | Langkah onboarding dan sheet "Tambah jadwal"/"Ubah jadwal" (isian "Hari", "Jam mulai", "Jam selesai", "Durasi sesi (menit)", "Kuota default"). |

Sheet akses pengguna: hanya role dan (bagi Admin) cabang; tidak ada bagian "Izin tambahan" dan tidak ada prop `permission_options`, karena izin langsung per akun tidak ada ([spec.md §4.1](spec.md#41-model-hak-akses)). Judul "Ubah role dan izin {nama}" dan toast "Role dan izin {nama} berhasil disimpan." tidak berubah (D-580). PUT hanya mengirim `roles` dan `branch_ids`.

## 4. Teks UI khusus domain

Teks baku umum (tombol, tanggal, kalimat kosong umum) ada di [../../design/05-ux-writing.md](../../design/05-ux-writing.md). Teks khusus domain:

| Konteks | Teks |
|---|---|
| Kosong, daftar cabang | "Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal." |
| Kosong, daftar dokter | "Belum ada dokter. Tambah dokter agar pasien bisa mendaftar ke jadwalnya." |
| Kosong, pengguna (Admin cabang) | "Belum ada dokter atau asisten di cabang Anda." |
| Kosong, pengguna (hasil filter) | "Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role." |
| Kosong, asisten | "Belum ada asisten. Buat undangan agar asisten dapat bergabung." |
| Kosong, asisten (hasil cari) | "Tidak ada asisten yang cocok. Periksa kata kunci." |
| Kosong, undangan | "Belum ada undangan." |
| Kosong, undangan (hasil cari) | "Tidak ada undangan yang cocok. Periksa kata kunci." |
| Kosong, undangan tertunda di sheet dokter | "Tidak ada undangan tertunda." |
| Label paginasi | "Halaman daftar cabang", "Halaman daftar dokter", "Halaman daftar pengguna", "Halaman daftar asisten", "Halaman daftar undangan" |
| Dialog status dokter (nonaktifkan) | judul "Nonaktifkan dokter {nama tampil}?"; isi "Dokter ini tidak lagi tampil di jadwal pasien dan tidak dibuatkan sesi baru. Akun dan jadwalnya tetap tersimpan."; tombol "Nonaktifkan dokter" |
| Dialog status dokter (aktifkan) | judul "Aktifkan kembali dokter {nama tampil}?"; isi "Dokter ini tampil lagi di jadwal pasien dan sesi baru diterbitkan sesuai jadwalnya."; tombol "Aktifkan kembali" |
| Dialog praktik (nonaktifkan) | judul "Nonaktifkan praktik {dokter} di {cabang}?"; isi menyatakan dokter tidak lagi tampil di jadwal pasien cabang itu, tidak dibuatkan sesi baru di sana, dan pelaku tidak dapat mengoperasikan praktik itu lagi; tombol "Nonaktifkan praktik" |
| Dialog praktik (aktifkan) | judul "Aktifkan kembali praktik {dokter} di {cabang}?"; isi "Dokter ini tampil lagi di jadwal pasien cabang ini dan sesi baru diterbitkan sesuai jadwalnya."; tombol "Aktifkan kembali" |
| Dialog status akun (nonaktifkan) | judul "Nonaktifkan akun {nama}?"; isi "Akun ini tidak akan bisa masuk dan semua sesi masuknya diakhiri. Data dan riwayatnya tetap tersimpan."; tombol "Nonaktifkan akun" |
| Dialog status akun (aktifkan) | judul "Aktifkan kembali akun {nama}?"; isi "Akun ini dapat masuk lagi dengan password yang sama."; tombol "Aktifkan kembali akun" |
| Sheet ganti HP | bantuan alasan "Jangan menulis NIK, alamat, atau data medis." |
| Sheet akses | "Admin hanya mengelola cabang yang dipilih. Pilih …"; "Admin tidak dapat digabung dengan Superadmin."; cabang nonaktif tampil "{cabang} (nonaktif)" dengan keterangan bahwa kaitan tetap dipertahankan; "Pilih minimal satu cabang untuk Admin."; "Belum ada cabang aktif. Tambah cabang dulu." |
| Dialog undangan | judul "Buat undangan asisten"; isian "Cabang praktik" (placeholder "Pilih cabang") dan "Masa berlaku (hari)"; tombol "Buat undangan"; galat jaringan "Gagal membuat undangan. Periksa koneksi lalu coba lagi." |
| Dialog kode undangan | judul "Kode undangan"; "Kode hanya ditampilkan sekali." dan "Kode hanya untuk satu asisten."; pemberitahuan layar-baca "Kode disalin." |
| Dialog batalkan undangan | judul "Batalkan undangan?"; isi menyebut cabang dan batas berlaku undangan; tombol "Batalkan undangan" |
| Dialog cabut asisten | judul "Cabut asisten {nama}?"; tombol "Cabut asisten"; galat penugasan sudah dicabut tampil di dalam dialog sebagai peringatan (`data-test="revoke-error"`) |
| Sheet undangan dokter | judul "Undangan asisten {nama tampil}"; deskripsi "Undangan yang masih menunggu diterima."; memuat "Memuat undangan" (layar-baca), galat "Gagal memuat undangan." dengan tombol "Coba lagi"; baris "Berlaku sampai …"; tombol `aria-label` "Batalkan undangan {cabang}"; footer: "Buat undangan" (hanya Admin cabang) dan "Kembali" |
| Galat zona waktu cabang (di bawah isian Zona waktu) | "Pilih zona waktu WIB, WITA, atau WIT." (zona di luar tiga); "Zona waktu tidak dapat diganti karena cabang ini masih punya sesi yang belum berakhir." (cabang punya sesi yang belum berakhir) |
| Halaman keterangan akun | judul dan pesan per `reason` di [backend.md §7](backend.md#7-kode-galat--pesan) |
| Jam buka cabang | Menu baris "Menu {nama cabang}" dengan butir "Ubah" dan "Jam buka"; judul sheet "Jam buka {nama cabang}"; deskripsi "Waktu setempat cabang: {zona}"; "Memuat jam buka" (layar-baca), galat "Gagal memuat jam buka." dengan "Coba lagi"; "Jam buka belum diatur."; judul bagian "Jam buka mingguan" dan "Pengecualian tanggal"; label "Jam buka", "Jam tutup", "Tanggal", "Jenis", "Keterangan (opsional)" dengan bantuan "Jangan menulis NIK, alamat, atau data medis."; tombol "Simpan jam buka", "Tambah pengecualian", "Ubah" dan "Menu pengecualian {tanggal}" (butir "Hapus") pada baris, "Simpan pengecualian", "Kembali", "Hapus pengecualian"; kosong "Belum ada pengecualian tanggal."; lencana "Sudah lewat"; teks dialog hapus di §2.7; toast di [backend.md §7](backend.md#7-kode-galat--pesan); galat validasi di [backend.md §7](backend.md#7-kode-galat--pesan). |

Teks nomor HP: format tampil `0812 3456 7890` (bantuan isian "Contoh: 0812 3456 7890"); validasi memakai pesan bahasa Indonesia dari `lang/id/validation.php`.

## 5. Keadaan (memuat/kosong/galat)

| Keadaan | Perilaku |
|---|---|
| Kosong | Kalimat di §4; header tabel tetap tampil, kalimat di bawahnya. Daftar pengguna Superadmin tidak pernah kosong tanpa filter (akun sendiri selalu ada); Admin cabang dapat kosong. |
| Galat validasi 422 | Pesan di bawah isian dengan `aria-invalid` dan `aria-describedby`, fokus ke isian galat pertama. Galat konfirmasi (status akun, status dokter/praktik, cabut penugasan) tampil **di dalam dialog**, bukan toast. |
| Sukses | Toast dari server (daftar di [backend.md §7](backend.md#7-kode-galat--pesan)); tabel dimuat ulang dengan mempertahankan posisi gulir dan keadaan. |
| Kode undangan | Diambil lewat JSON (`fetch` ber-CSRF); kode hanya ada di keadaan dialog, tidak masuk props atau cache. Gagal jaringan → pesan di dialog. |
| Sheet undangan dokter | Memuat dari `admin.doctors.assistant-invites.index` saat dibuka: keadaan memuat, galat dengan "Coba lagi", kosong. |
| Daftar undangan/asisten setelah cabut | Dokter kembali ke daftar yang sama (segmen, halaman, pencarian, urutan dipertahankan lewat kunci query daftar putih; kunci asing dibuang); Admin/Superadmin kembali ke halaman asal. |
| Fokus | Setelah sheet/dialog ditutup fokus kembali ke pemicunya (tombol "Tambah …", tombol "Ubah …" baris, atau menu baris). |
| Tanpa cabang praktik aktif (dokter) | Tombol "Buat undangan" nonaktif dengan penjelasan di dekatnya. |
| Sheet jam buka cabang | Memuat dari `admin.branches.opening-hours.show` saat dibuka: keadaan memuat, galat dengan "Coba lagi", dan "Jam buka belum diatur." untuk cabang tanpa jam. Galat validasi di bawah isian hari yang bersangkutan dengan fokus ke isian galat pertama; toast sukses dari server dan data dimuat ulang tanpa menutup sheet (isian jam mingguan yang belum disimpan tidak hilang saat pengecualian berubah). Dialog pengecualian dan hapus: fokus kembali ke pemicunya, atau ke "Tambah pengecualian" bila barisnya sudah hilang; sheet kembali ke menu baris "Menu {nama cabang}". |

## 6. Responsif (390/768/1440)

| Lebar | Perilaku |
|---|---|
| 390px | Tabel menjadi daftar dua baris (aturan umum [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md)): cabang = baris 1 nama + status, baris 2 alamat · zona waktu; dokter = nama + status, lalu cabang dan "Asisten {n}"; pengguna = nama + status, lalu nomor, role, "Login terakhir: …". Tombol utama selebar layar (tinggi 44px). Menu baris `size-11`. `staff/assistants`: satu daftar sekali waktu lewat segmen "Asisten (n)" / "Undangan (n)"; undangan diakses dengan `?tab=undangan`; h2 seksi `sr-only`. |
| 768px | Bentuk tabel/daftar tabel admin mengikuti aturan umum (tabel mulai 768px). `staff/assistants`: Asisten (kiri) dan Undangan (kanan) berdampingan, sejajar, sama lebar, satu bar cari, tiap kolom dengan judul, tabel, dan paginasinya sendiri; segmen tidak tampil; tombol paginasi « » terlihat. |
| 1440px | Admin: tabel penuh. `staff/assistants`: bentuk tiap daftar mengikuti **lebar kolomnya**, bukan lebar layar: kolom ≥ 560px = tabel biasa (judul kolom terlihat, tombol urut); kolom < 560px = daftar ringkas (judul kolom `sr-only`, baris grid, kontrol "Urutkan menurut" menggantikan tombol urut). Pada 1440px kolom lebih sempit dari 560px sehingga daftar ringkas; pada 1600px tabel biasa. `?tab=undangan` tidak mengubah tata letak ≥ 768px. |

Tabel Cabang: satu menu titik tiga per baris (44 px di 390 px, 32 px mulai 768 px). Sheet jam buka cabang: di 390px layar penuh dari bawah dengan kontrol setinggi 44px; mulai 768px sheet 440px dari kanan dengan kontrol 40px; tanpa gulir samping di 390, 768, dan 1440px baik di halaman maupun di sheet dan dialognya (diuji Browser, [tests.md](tests.md) §2).

Aturan target sentuh dan kontras: [../../design/06-accessibility.md](../../design/06-accessibility.md).
