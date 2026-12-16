# Tampilan jadwal dan sesi

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan layar jadwal umum, pengelolaan jadwal, dan pengelolaan sesi. |
| Sumber kebenaran | `resources/js/pages/{public/schedule,staff/schedules/index,staff/sessions/index}.tsx`, `resources/js/components/{schedules,sessions,booking}/`, `lang/id/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Aturan bisnis](spec.md), [Props server](backend.md#5-resource--props-inertia), [Kerangka dan navigasi](../../design/03-layout-navigation.md), [Teks UI](../../design/05-ux-writing.md) |

## 1. Halaman

| Rute | Page | Isi |
|---|---|---|
| `public.schedule` | `resources/js/pages/public/schedule.tsx` | “Jadwal dokter”, pemilih cabang, dokter, tanggal, kartu sesi umum, dan tautan “Masuk untuk mendaftar” ke login. |
| `staff.schedules.index` | `resources/js/pages/staff/schedules/index.tsx` | “Jadwal”, tiga tab dan sheet pengelolaan. |
| `staff.sessions.index` | `resources/js/pages/staff/sessions/index.tsx` | “Sesi”, filter, daftar sesi, serta sheet buat/ubah. |

## 2. Susunan

### Jadwal publik

- `PublicLayout` membungkus halaman publik. Judul serta aksi utama “Masuk untuk mendaftar” berada di header. Login tidak membawa sesi atau pilihan filter. Filter Cabang hanya tampil bila tersedia cabang.
- Mengganti cabang mengirim `branch_id` saja dan server memilih dokter serta tanggal bawaan. Mengganti dokter atau tanggal membawa pilihan yang lain. GET Inertia mempertahankan scroll serta state dan mengganti entri riwayat.
- `SessionPicker` menempatkan dokter, tanggal, kemudian kartu sesi pada layar kecil. Pada layar lebar strip tanggal mendahului dokter. Kartu umum bersifat informatif. Alur pemilihan untuk mendaftar dimiliki [Pendaftaran](../04-booking/ui.md).

### Jadwal staf

- Tab ber-URL `routine` (bawaan dan fallback nilai tak dikenal), `exceptions`, dan `late-tolerance`. Tautan Inertia mempertahankan scroll, memakai `aria-current="page"` untuk tab aktif, dan mendukung tombol Kembali browser. Pencarian dapat berjalan tanpa menulis tab bawaan ke URL. [Pola navigasi](../../design/03-layout-navigation.md)
- Jadwal rutin menampilkan “Tambah jadwal” dan Pengecualian menampilkan “Tambah pengecualian”. Aksi tambah membutuhkan pilihan praktik. Keduanya berbagi pencarian dan masing-masing punya ukuran halaman serta paginator sendiri. Setelah menyimpan pengecualian, klien mengembalikan `?tab=exceptions` dengan `router.replace`.
- Tab Toleransi keterlambatan selalu tersedia, memakai ikon `Timer` dan `data-test="tab-late-tolerance"`. Satu blok dan tombol Simpan per dokter, tanpa tombol tambah pada header. Selama dokter belum punya jadwal mingguan aktif atau sesi bukan Dibatalkan (`late_tolerance_limit_minutes` kosong), isian dan tombol Simpan nonaktif dan teks bantu “Buat jadwal praktik dulu” tampil di bawah isian, dihubungkan lewat `aria-describedby`. Dengan batas, teks bantu “Maksimal {n} menit.” tampil di bawah isian, dan galat batas “Toleransi keterlambatan maksimal {n} menit, sepanjang jam praktik atau sesi terpanjang dokter ini.” tampil di bawah isian dengan pola galat form lain ([Spec](spec.md#toleransi-pasien-terlambat)). Urutan `aria-describedby`: galat, catatan lintas cabang, lalu teks bantu.
- Formulir Tambah jadwal dan Buat sesi manual menampilkan isian “Toleransi keterlambatan (menit)” bila toleransi dokter yang dipilih masih kosong ([Spec](spec.md#toleransi-pasien-terlambat)): bilangan bulat, ditempatkan di bawah isian kuota (dan petunjuk batas kuotanya) sebelum kotak lain, dengan galat di bawahnya (“Toleransi keterlambatan wajib diisi.” atau pesan batas) dan fokus pindah ke isian itu. Isian hilang bila dokter yang dipilih sudah bertoleransi, dan formulir Ubah tidak memilikinya.
- Tombol dan dialog “Jadwal mundur” serta tanda jadwal mundur ada di halaman antrean, kalender asisten, kartu pasien, dan layar antrean umum. Tampilannya dimiliki [Antrean](../05-queue/ui.md) dan [kalender asisten](../08-assistant-calendar/spec.md), sedangkan aturannya ada di [Spec](spec.md#jadwal-mundur). Halaman ini tidak memiliki layar jadwal mundur.

### Sesi staf

- Judul, breadcrumb dan judul tab memakai “Sesi”. “Buat sesi manual” di header membuka sheet. Bar filter terdiri dari Tanggal, Dokter, Cabang, dan Reset, dengan pencarian dan pemilihan jumlah baris pada Data Table. Filter diterapkan lewat URL saat diubah. Cabang mengikuti dokter yang dipilih, dan tanggal kembali ke hari ini saat Reset.
- Daftar menampilkan Tanggal, Jam, Dokter, Cabang, Terisi, Status dan aksi Ubah. Pengurutan tersedia di Tanggal, Dokter dan Cabang. Tidak ada pilihan baris. Terisi memakai angka berlebar tetap serta rata kanan di tabel. Waktu dan tanggal sesi tampil menurut zona cabang bersangkutan.
- Penyimpanan sesi mengembalikan klien ke filter dan pengurutan aktif melalui `visitFilters`. Sheet mengambil model terbaru dari props berdasarkan ID baris.
- Daftar “perlu ditangani” bagi petugas untuk sesi berpasien yang tidak disentuh perubahan jadwal atau jam buka ([Spec](spec.md#perubahan-pola-jadwal-mingguan)) adalah kartu pengingat di dashboard petugas. Rancangannya dimiliki [Pendaftaran](../04-booking/ui.md#27-dashboard-petugas-staffdashboard); halaman ini tidak memiliki daftar terpisah. Kartunya sudah ada (jenis sesi berpasien: butir 1a di sana). Layar pengaturan jam buka cabang sudah ada dan dimiliki [Organisasi](../02-access-organization/ui.md#27-pengaturan-jam-buka-cabang).
- Peringatan asisten dua cabang ([Spec](spec.md#asisten-dan-sesi-di-dua-cabang), D-649, D-650) tampil kepada yang menyimpan jadwal, sesi, atau penugasan sebagai satu toast `warning` (komponen toast yang ada, [design/04-components/05-overlays-feedback.md §7](../../design/04-components/05-overlays-feedback.md)) berisi kalimat berhasil biasa lalu kalimat peringatan; simpanannya tetap berhasil dan dialog atau sheet menutup seperti biasa. Teks persisnya di [teks galat §10](../../design/05-ux-writing-galat.md#peringatan-bentrok-tugas-asisten).

## 3. Komponen domain

- `ScheduleTable` memakai Hari, Jam, Durasi sesi, Cabang, Dokter, Kuota default, Status, dan Aksi. `ExceptionTable` memakai Tanggal, Alasan, Cabang, Dokter dan Aksi. Kolom Dokter pada kedua tabel hanya tampil bila pilihan memiliki lebih dari satu dokter. Pengecualian memformat tanggal lokal tanpa penggeseran tanggal dan memakai `ExpandableText` untuk alasan panjang. Kedua tabel memiliki aksi Ubah dengan nama aksesibel yang menyebut jadwal atau tanggal.
- `ScheduleSheet` mengisi hari/jam, durasi, dan kuota (isian Kuota default lewat `QuotaCapacityField`, lihat butir `SessionSheet`). Kotak Aktif tersedia saat ubah. `ExceptionSheet` mengisi tanggal dan alasan opsional, dengan petunjuk privasi yang tetap terhubung lewat `aria-describedby` saat ada galat. Dokter/cabang menjadi pilihan berurutan saat tambah dan deskripsi tetap saat ubah. Sheet Ubah jadwal serta Tambah/Ubah pengecualian menampilkan peringatan sesi berpendaftar. Komponen field bersama ada di `components/schedules/practice-fields.tsx` (prop opsional `onBranchChange(branchId | null)` dan `onDoctorChange(doctorId | null)` melaporkan cabang dan dokter terpilih, termasuk pilihan otomatis satu opsi), `schedule-sheet.tsx`, `quota-capacity-field.tsx`, dan `late-tolerance-field.tsx` (isian toleransi untuk sheet tambah, lihat bagian Jadwal staf).
- `SessionSheet` memisahkan pembuatan manual dan pengubahan, memberi deskripsi dokter dan cabang saat ubah, serta mengisi jam dan tanggal dalam zona cabang. Isian Kuota (`QuotaCapacityField`, dipakai juga `ScheduleSheet` dan `OnboardingScheduleSheet`) terisi kuota awal cabang pilihan dari prop `branchQuotas` dan berganti saat cabang diganti; atribut `max` dan teks bantu "Maksimal {n} pasien per sesi di cabang ini." memakai batas maksimal cabang (`aria-describedby`: galat, lalu bantuan) [D-626]. Saat ubah, kuota memiliki petunjuk jumlah pendaftar pemakai kuota yang mendahului teks bantu batas. `AffectedAppointments` adalah seksi baca-saja di atas field form jika daftar terisi, tanpa tombol, tautan, atau aksi. Tiap baris: baris 1 nama pasien (membungkus bila panjang) dan badge status, ditambah badge “Tanpa akun” bernada `warning` bagi pasien yang tidak punya akun (badge turun di bawah nama bila tidak muat); baris 2 nomor referensi dan nomor HP (lewat `formatPhone`, tidak terpotong di tengah) atau “Nomor HP belum ada.” bila kosong. Bila sedikitnya satu baris tanpa akun, satu kalimat keterangan tampil di atas daftar. Badge “Terdampak” muncul setelah badge status dalam sel Status, juga untuk sesi Dibatalkan yang punya pendaftaran batal karena sesi itu. Galat `state` “Sesi tidak dapat dibatalkan karena {nama} sedang diperiksa…” (pasien Sedang Diperiksa menahan pembatalan) tampil di bawah isian Status dengan `aria-describedby` dan fokus ke isian itu. Aturan isi daftar: [Spec §4](spec.md#perubahan-sesi-dan-pasien-terdampak) [D-645].
- `LateTolerancePanel` menampilkan nama dokter, nilai aktif, form bernilai awal atau kosong, dan pengubah terakhir bila ada audit. Waktu pengubah memakai prop `clinicTimezone`. Pesan cakupan lintas cabang dihubungkan ke input melalui `aria-describedby` tanpa menampilkan identitas cabang di luar lingkup. Keadaan nonaktif, teks bantu batas maksimum, dan galat batas ada di komponen ini dan mengikuti [aturan toleransi](spec.md#toleransi-pasien-terlambat). Isian toleransi untuk formulir jadwal dan sesi manual pertama adalah `LateToleranceField` (`components/schedules/late-tolerance-field.tsx`), dipakai `ScheduleSheet` dan `SessionSheet`.
- `DateStrip` menerima `dates, bookingWindow, value, onChange`. Kartu memakai grup radio dan keyboard. Panah pekan menggeser rentang tampil, pemilih Bulan menggeser ke awal rentang bulan, dan bantuan horizon tampil pada rentang terakhir dengan `aria-describedby` pada panah berikut. Kartu tanggal membedakan tidak ada sesi, sisa positif dan penuh.
- `DoctorChips` menerima `doctors, branchName, value, onChange`. Grup memakai `radiogroup` dan item memakai `role="radio"` dengan `aria-checked`. Panah dapat berpindah melingkar dan pilihan dokter tunggal ditetapkan dari server. Inisial mengabaikan awalan `drg.`. Keterangan membawa nama cabang dan jumlah sisa, termasuk nol.
- `LiveSessionCard` memakai `useSessionSummary` dan menampilkan indikator di kaki kartu tanpa live region untuk angka kuota. `withSummary` menerima data untuk ID sesi yang sama dan versi yang sekurang-kurangnya sama dengan props. Kontrak ringkasan dimiliki [Antrean](../05-queue/backend.md). Format waktu dan label komponen bersama mengikuti [pustaka komponen desain](../../design/04-components/README.md).

## 4. Teks UI khusus domain

| Letak | Teks |
|---|---|
| Publik | “Jadwal dokter”, “Cabang”, “Masuk untuk mendaftar”. |
| Strip tanggal | “Pekan sebelumnya”, “Pekan berikutnya”, “Pilih tanggal” untuk label grup radio, “Bulan”, “Hari ini”, “Pendaftaran paling jauh {horizon_months} bulan ke depan”, “Tidak ada sesi”, “{n} sisa”, “Penuh”. |
| Pengelolaan jadwal | “Jadwal rutin”, “Pengecualian”, “Toleransi keterlambatan”, “Tambah jadwal”, “Ubah jadwal”, “Tambah pengecualian”, “Ubah pengecualian”. |
| Alasan pengecualian | “Alasan (opsional)”, “Tanpa alasan”, “Jangan menulis NIK, alamat, atau data medis.” |
| Peringatan jadwal | “Sesi yang sudah punya pendaftar tidak diubah otomatis.” Teks ini tetap sesuai untuk sesi berpasien. Sesi mendatang yang kosong akan dibatalkan setelah pola berubah (hanya yang slotnya tidak ada lagi di pola baru, D-681), jadwal dinonaktifkan, atau pengecualian ditambah ([Spec](spec.md#perubahan-pola-jadwal-mingguan)), sehingga teks peringatan perlu ditinjau saat aturan itu dikerjakan. |
| Peringatan asisten | Satu toast `warning` sesudah kalimat berhasil, mis. “Jadwal rutin berhasil ditambahkan. Asisten Rina juga bertugas untuk drg. Budi di cabang Bukittinggi pada jam ini.” Tiga bentuk kalimat, batas tiga kalimat lalu “Ada {n} bentrok tugas asisten lainnya.”: [teks galat §10](../../design/05-ux-writing-galat.md#peringatan-bentrok-tugas-asisten). |
| Pengelolaan sesi | “Buat sesi manual”, “Ubah sesi”, “Kuota”, “{n} pendaftar memakai kuota.”, “Maksimal {n} pasien per sesi di cabang ini.”, galat “Kuota maksimal {n} pasien per sesi di cabang ini.”. Label status dari [Spec §6](spec.md#6-istilah--enum). |
| Dampak sesi | “Terdampak”, “Pendaftar terdampak”, “Pendaftaran berikut terdampak perubahan jam, tanggal, atau status sesi ini.”, “Tanpa akun”, “Nomor HP belum ada.”, dan keterangan “Pasien tanpa akun belum diberi tahu otomatis. Hubungi lewat nomor HP.” (tampil bila sedikitnya satu baris tanpa akun) [D-645]. |
| Toleransi dokter | “Toleransi keterlambatan (menit)”, “Toleransi saat ini: {n} menit”, “Toleransi saat ini: Belum diatur”, “Terakhir diubah oleh {nama} pada {tanggal}”, “Terakhir diubah pada {tanggal}”, “Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik.” Juga “Buat jadwal praktik dulu” untuk isian yang nonaktif, “Maksimal {n} menit.” sebagai teks bantu, dan galat “Toleransi keterlambatan maksimal {n} menit, sepanjang jam praktik atau sesi terpanjang dokter ini.”; pada formulir Tambah jadwal dan Buat sesi manual galat wajib “Toleransi keterlambatan wajib diisi.” Teks galat final ada di [teks galat](../../design/05-ux-writing-galat.md). Galat lama sesi: “Durasi sesi maksimal {n} menit, sepanjang jam praktik jadwal ini.” (isian Durasi sesi) dan “Lama sesi maksimal {n} menit, sepanjang jam buka cabang pada {hari, tanggal}.” (isian Jam selesai). |
| Galat jam buka dan horizon | Pada isian jam mulai jadwal, baris onboarding, dan sesi: “Jam praktik berada di luar jam buka cabang pada hari {hari} ({buka}–{tutup}). Silakan pilih jam lain.”, “Cabang tutup pada hari {hari}. Silakan pilih hari lain.”, “Jam sesi berada di luar jam buka cabang pada {hari, tanggal} ({buka}–{tutup}). Silakan pilih jam lain.”, “Cabang tutup pada {hari, tanggal}. Silakan pilih tanggal lain.”, “Jam buka cabang ini belum diatur. Minta Admin mengisi jam buka cabang lebih dulu.”; pada isian tanggal sesi: “Tanggal sesi paling lambat {hari, tanggal}.” Tampil lewat komponen isian yang sudah ada (`TimeField` dan isian tanggal `SessionSheet`; onboarding per baris), tanpa tampilan baru. Teks persisnya di [teks galat §10](../../design/05-ux-writing-galat.md). |
| Pencarian | “Cari nama dokter atau cabang” pada Jadwal rutin dan Sesi. Pada Pengecualian, “Cari alasan, nama dokter, atau cabang”. |
| Paginasi | “Halaman daftar jadwal rutin”, “Halaman daftar pengecualian”, “Halaman daftar sesi”. |

Toast sukses berasal dari `lang/id/schedules.php`, `lang/id/sessions.php`, dan `lang/id/doctor-settings.php`. Galat di [Backend §7](backend.md#7-kode-galat--pesan). Teks pemberitahuan perubahan sesi dan pola konfirmasi kirim yang disetujui mengikuti [Pemberitahuan](../09-notifications/ui.md).

## 5. Keadaan (memuat/kosong/galat)

- Jadwal rutin kosong menampilkan “Belum ada jadwal rutin. Tambah jadwal agar pasien dapat mendaftar.”. Pengecualian kosong memakai “Belum ada pengecualian jadwal.”. Pencarian kosong menampilkan “Tidak ada jadwal yang cocok. Periksa kata kunci.” atau “Tidak ada pengecualian yang cocok. Periksa kata kunci.” sesuai tab.
- Sesi kosong menampilkan “Belum ada sesi pada tanggal ini.”. Hasil pencarian kosong memakai “Tidak ada sesi yang cocok. Periksa kata kunci.”. Tabel staf mempertahankan bingkai, struktur tabel dan satu sel kosong yang membentang. “Belum ada praktik aktif yang dapat Anda atur.” tampil jika tidak ada pilihan praktik di Jadwal atau Sesi. Tombol tambah nonaktif dalam kondisi itu.
- Jadwal umum tanpa sesi menampilkan “Belum ada sesi pada tanggal ini.”. Setelah props awal, kartu yang tampil polling tiap dua detik dan berhenti saat tab tersembunyi. Sebelum respons pertama, nilai prop tetap terlihat dan indikator mempunyai status memuat. Indikator memperlihatkan waktu pembaruan atau keadaan basi dengan aksi “Muat ulang”. Limiter publik bersama 120 permintaan per menit per IP, sehingga lebih dari empat kartu dapat terkena 429. [Arsitektur polling](../../02-architecture.md#polling)
- Galat form tampil di bawah field dengan hubungan aksesibel. Sheet memfokuskan field galat pertama dan memulihkan fokus saat ditutup. Form toleransi juga memfokuskan field yang galat. Selama dokter belum punya jadwal atau sesi, isian toleransi nonaktif dan menampilkan “Buat jadwal praktik dulu” ([Spec](spec.md#toleransi-pasien-terlambat)).

## 6. Responsif (390/768/1440)

| Lebar | Perilaku kode yang dirujuk oleh [tes tampilan](tests.md#2-test-wajib-keamanantampilan) |
|---|---|
| 390 px | Aksi utama publik selebar konten. Tabel staf tampil sebagai daftar dengan bingkai dan header tabel tersembunyi. Tab bergulir di barisnya, tanpa menggulir seluruh halaman. Chip dokter mendahului tanggal. |
| 768 px | Aksi utama publik di kanan judul. Tabel masuk tata letak kolom pada breakpoint `md`. Chip dokter tetap mendahului tanggal. |
| 1440 px | Judul halaman staf ada di lembar konten. Strip tanggal publik mendahului chip dokter. Form/sheet dan tabel mengikuti ukuran komponen desain. |

Pola fokus, target sentuh, dan label aksesibel mengikuti [Aksesibilitas](../../design/06-accessibility.md).
