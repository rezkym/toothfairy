# Teks UI: bahasa, kata baku, dan pola pesan

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: kata, nada, dan pola pesan apa yang dipakai di layar aplikasi, dan bagaimana tanggal, jam, angka, dan nomor ditulis. |
| Sumber kebenaran | `lang/id/*.php` (teks dari server), `resources/js/components/data-table/data-table-text.ts`, `resources/js/components/date-range-filter.tsx`, `resources/js/components/date-picker-filter.tsx`, `resources/js/lib/format-date.ts`, `resources/js/lib/format-phone.ts`, `resources/js/app.tsx`, `resources/views/app.blade.php`, `resources/js/components/live/freshness-indicator.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [06-accessibility.md](06-accessibility.md) · [03-layout-navigation.md](03-layout-navigation.md) §Istilah navigasi · [04-components/README.md](04-components/README.md) · [04-components/04-data-table.md](04-components/04-data-table.md) · [02-design-tokens.md](02-design-tokens.md) · [../05-code-style.md](../05-code-style.md) §Aturan bahasa & penamaan · [../04-security-privacy.md](../04-security-privacy.md) §Privasi · [../README.md](../README.md) §Indeks istilah |

## Daftar isi

1. [Sumber](#1-sumber) · 2. [Suara dan nada](#2-suara-dan-nada) · 3. [Aturan bahasa](#3-aturan-bahasa) · 4. [Kata baku tindakan](#4-kata-baku-tindakan) · 5. [Pola cari, paginasi dan keadaan kosong](#5-pola-cari-paginasi-dan-keadaan-kosong) · 6. [Teks Data Table](#6-teks-data-table) · 7. [Teks pemilih tanggal](#7-teks-pemilih-tanggal) · 8. [Pola pesan](#8-pola-pesan) · 9. [Pola pesan dan halaman galat](#9-pola-pesan-dan-halaman-galat) · 10. [Rujukan aturan galat yang disetujui](#10-rujukan-aturan-galat-yang-disetujui) · 11. [Pesan validasi](#11-pesan-validasi) · 12. [Pesan kesegaran](#12-pesan-kesegaran) · 13. [Label status](#13-label-status) · 14. [Teks UI baku lain](#14-teks-ui-baku-lain) · 15. [Format tanggal, jam, angka dan nomor HP](#15-format-tanggal-jam-angka-dan-nomor-hp) · 16. [Judul halaman, label aksi dan label navigasi](#16-judul-halaman-label-aksi-dan-label-navigasi) · 17. [Privasi di layar](#17-privasi-di-layar) · 18. [Hal terbuka](#18-hal-terbuka) · 19. [Keputusan & alasan](#19-keputusan--alasan)

## 1. Sumber

Dokumen ini adalah pemilik tunggal untuk aturan bahasa UI, kata baku tindakan, pola pesan, dan format tanggal/jam/angka/nomor. Hal milik berkas lain hanya ditautkan.

| Topik | Pemilik | Catatan |
|---|---|---|
| Teks yang hanya dipakai satu halaman atau satu domain | `domains/<x>/ui.md` §4 Teks UI khusus domain | Pola umum ada di sini |
| Nilai dan label enum (status, sumber, jenis) | `domains/<x>/spec.md` §6 | Aturan umum: §13 |
| Istilah komponen (Badge, Alert, Dialog, Data Table, lonceng) | [04-components/](04-components/README.md) | Teks di dalam komponen yang dipakai bersama ditulis di sini (§6, §7, §12) |
| Istilah navigasi (menu, sidebar, menu avatar, tab) | [03-layout-navigation.md](03-layout-navigation.md) §Istilah navigasi | Label tombol ikon: §14.1 |
| Nilai warna, ukuran huruf, kontras | [02-design-tokens.md](02-design-tokens.md) | |
| Aksesibilitas (nama aksesibel, fokus, pengumuman) | [06-accessibility.md](06-accessibility.md) | |
| Gaya kode dan penamaan di kode (bahasa Inggris) | [../05-code-style.md](../05-code-style.md) §Aturan bahasa & penamaan | |
| Teks pesan galat dari server per fitur | `lang/id/<modul>.php`, dikutip di kontrak fitur (`domains/<x>/backend.md` §7 Kode galat & pesan) | |

## 2. Suara dan nada

Pengguna: pasien segala usia (termasuk lansia dan orang tua yang mendaftarkan anak) dan petugas klinik yang bekerja cepat. Produk bersuara tenang dan ramah: orang yang datang ke dokter gigi sering cemas, dan teks tidak menambah cemas.

| Prinsip | Benar | Salah |
|---|---|---|
| Kalimat pendek, satu gagasan, kata kerja jelas | "Kuota sesi ini sudah penuh." | "Mohon maaf, dikarenakan kapasitas sesi yang Anda pilih telah mencapai batas maksimum, maka…" |
| Sapaan "Anda", sopan tanpa berlebihan | "Password Anda berhasil diubah." (`lang/id/auth.php:9`) | "Selamat!! Password kamu udah ganti" |
| Tidak menyalahkan pengguna | "Nomor HP atau password salah." (`lang/id/auth.php:5`; sama untuk nomor tidak terdaftar dan password salah) | "Anda salah memasukkan password." |
| Katakan apa yang terjadi **dan** apa yang bisa dilakukan | "Sesi ini sudah penuh. Pilih sesi lain di bawah." | "Error 422." |
| Istilah konsisten di semua layar | "Pendaftaran", "Menunggu Persetujuan", "No. RM" | Campur "booking/appointment/reservasi" di teks UI |
| Bahasa Indonesia baku sehari-hari; istilah teknis diterjemahkan | "Masuk", "Keluar", "Kode OTP" | "Login", "Logout", "OTP code", "Kode verifikasi" |
| Tanpa emoji dan tanpa tanda seru beruntun | "Pendaftaran terkirim." | "Pendaftaran terkirim!!!" |

Aturan tambahan:

- Nama pasien selalu disebut di kartu, baris, notifikasi, dan toast yang menyangkut pasien, terutama di akun keluarga, agar anggota keluarga tidak tertukar. Contoh: "Pendaftaran Siti Aminah disetujui. Nomor antrean 7." (`lang/id/appointments.php:13`).
- Efisien untuk petugas: informasi penting di baris pertama, aksi utama di posisi tetap ([03-layout-navigation.md](03-layout-navigation.md) §Header halaman).
- Tidak ada istilah Inggris di teks tampak. Pengecualian kata yang sudah umum ("password", "check-in", "walk-in", "No. RM"). Nama aksesibel juga berbahasa Indonesia. Keadaan kode sekarang yang menyimpang: nama aksesibel dan judul "Toggle sidebar" pada `SidebarRail` (`resources/js/components/ui/sidebar.tsx:324,327`) dan label tombol tutup toast bawaan Sonner (§8, §18).

## 3. Aturan bahasa

### 3.1 Bahasa dan istilah

- Dokumen berbahasa Indonesia, nama di kode berbahasa Inggris, label UI berbahasa Indonesia ([../05-code-style.md](../05-code-style.md) §Aturan bahasa & penamaan).
- "Booking" dipakai di kode dan dokumen teknis; teks UI memakai **"pendaftaran"**.
- Status internal boleh berbeda dari label UI selama perilaku dan label yang ditetapkan produk terpenuhi. Contoh: nilai `pending_approval` tampil "Menunggu Persetujuan". Pemetaan nilai ke label ada di `spec.md` §6 domain pemilik enum ([04-booking/spec.md](../domains/04-booking/spec.md) §5 Status & transisi).
- Istilah baru, istilah berubah, atau istilah yang pindah domain tidak ditambahkan di sini tanpa keputusan; indeks istilah ada di [../README.md](../README.md) §Indeks istilah.

### 3.2 "Kode OTP"

- Sebutan untuk pasien di layar, di pesan, dan di teks gagal adalah **"Kode OTP"** (keputusan user: "OTP" sudah menjadi bahasa yang dipahami pengguna). Contoh benar: label isian "Kode OTP" (`resources/js/pages/auth/verify-otp.tsx:125`), diuji `resources/js/pages/auth/verify-otp.test.tsx:85`.
- "Kode verifikasi" tidak dipakai.
- Istilah "pengiriman OTP" dipakai untuk statistik admin ("{n} pengiriman OTP gagal dalam 24 jam terakhir", `resources/js/components/admin/whatsapp-status-card.tsx:257–261`); pemilik teksnya: [../domains/11-admin-settings/ui.md](../domains/11-admin-settings/ui.md) dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md).
- Layar dan test memakai "Kode OTP" sekarang; tidak ada pekerjaan kode terkait.

### 3.3 Teks netral untuk pemulihan lewat WhatsApp

Satu kutipan lengkap, persis seperti di aplikasi (`lang/id/otp.php:4`): **"Jika nomor terdaftar, kode dikirim lewat WhatsApp."** Teks ini netral supaya respons tidak memberi tahu apakah nomor terdaftar. Versi pendek tidak dipakai di dokumen mana pun. Pemilik alur: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md).

### 3.4 Nama klinik: satu sumber

- Nama klinik di layar dan di judul tab berasal dari satu sumber: shared prop `name`, yang diisi `config('app.name')` (`app/Http/Middleware/HandleInertiaRequests.php:54`) dari variabel `APP_NAME`. Nilai bawaan di `config/app.php:16`. Tidak ada `VITE_APP_NAME` dan tidak ada nama klinik yang ditulis tetap di komponen.
- Judul tab mengikuti `APP_NAME`: bukan teks tetap. Rumus judul: §16.1.
- **Belum diterapkan di kode; pekerjaan terpisah, lihat [../09-open-items.md](../09-open-items.md):** judul awal Blade masih punya cadangan nama kedua `config('app.name', 'Laravel')` (`resources/views/app.blade.php:24`) padahal `config/app.php:16` sudah memberi nilai bawaan. Aturan yang disetujui: cadangan "Laravel" dihapus dan judul awal memakai `config('app.name')`. Sisi test: [../06-testing.md](../06-testing.md) (§Konvensi, kelemahan test judul tab). Sisi `.env`: [../07-environments.md](../07-environments.md) §.env (`APP_NAME`).

### 3.5 Kapitalisasi

- Label tombol, judul, dan badge memakai huruf besar di awal kalimat ("Batalkan pendaftaran"), bukan Title Case. Label status memakai kapital tiap kata sesuai enum ("Menunggu Persetujuan", "Tidak Hadir"; sumber: `spec.md` §6).
- Pengecualian kapital seluruhnya: label "LANGKAH {n}" di stepper wizard kalender (teks sumber "Langkah {n}", ditampilkan kapital lewat `uppercase`): [../domains/08-assistant-calendar/ui-panels.md](../domains/08-assistant-calendar/ui-panels.md). Nilai ukuran huruf: [02-design-tokens.md](02-design-tokens.md) §6.2 Skala tipografi.
- Angka memakai `tabular-nums` ([02-design-tokens.md](02-design-tokens.md)). Gaya angka kartu KPI dashboard (dua gaya) terbuka: OQ-126 ([../09-open-items.md](../09-open-items.md), `../09-open-items.md#oq-126`).

## 4. Kata baku tindakan

Tombol berisi **kata kerja + objek** bila objeknya tidak jelas dari konteks ("Batalkan pendaftaran", bukan "Ya").

| Aksi | Teks tombol | Jangan |
|---|---|---|
| Mendaftar ke sesi (pasien) | Daftar | Book, Submit, Kirim |
| Mendaftarkan pasien (petugas) | Daftarkan pasien | Simpan |
| Pintasan walk-in di kepala halaman `staff/patients/index` (hanya bila `auth.user.can_walk_in`, `resources/js/pages/staff/patients/index.tsx:33`; tidak untuk dokter) | Daftar walk-in | Tambah pasien |
| Menyimpan form | Simpan | OK, Submit |
| Menutup dialog tanpa aksi | Kembali | Batal (rancu dengan "Batalkan pendaftaran"), Tidak |
| Membatalkan pendaftaran `registered` | Batalkan pendaftaran | Hapus |
| Menarik pendaftaran `pending_approval` | Tarik pendaftaran | Batal |
| Mengubah jadwal | Ubah jadwal | Reschedule |
| Persetujuan | Setujui · Tolak | Approve, Reject, Terima |
| Antrean | Check-in · Panggil · Selesai · Tandai Tidak Hadir · Pulihkan ke antrean · Atur urutan | Proses, Next |
| Masuk dan keluar | Masuk · Keluar | Login, Logout, Sign in |
| Mencari di daftar | Tanpa tombol: kolom cari otomatis (§5) | Temukan, Go, Filter |
| Mengosongkan cari dan filter | Reset (§6) | Hapus, Bersihkan, Hapus filter |
| Pindah halaman daftar | Ikon « ‹ › » dengan nama aksesibel "Ke halaman pertama/sebelumnya/berikutnya/terakhir"; teks "Halaman x dari y" (§6) | Prev/Next, Lanjut, "Sebelumnya", "Berikutnya" pada tabel |
| Jumlah baris per halaman dan rentang | Baris per halaman · "1–10 dari 46" | Tampilkan N entri, Page size |
| Filter pilihan di bar atas | "{label}: {nilai}" di pemicu, mis. "Dokter: Semua" | Label terpisah di atas pemicu |
| Pemilih tanggal di halaman daftar | "Tanggal: {nilai}", pilihan cepat, "Hapus tanggal" (§7) | "Reset tanggal"; frasa "Pilih tanggal" pada tombol filter |
| Teks panjang di sel | Tampilkan selengkapnya · Tampilkan lebih sedikit | Selengkapnya, Lihat semua |
| Ringkasan pasien `staff/patients/show` | Judul blok panel: Identitas · Kontak & akun. Judul kartu: Pendaftaran mendatang · Kunjungan terakhir. Tautan: Lihat semua kunjungan. Nama aksesibel menu bagian: Bagian pasien. Teks Ringkasan milik [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) | Detail pasien, Riwayat terakhir, Lihat semua (tanpa objek), Tidak ada data |
| Unduh berkas yang sudah ada (lampiran) | Unduh, nama aksesibel "Unduh {nama berkas}" (`resources/js/components/medical-files/medical-file-list.tsx:76–86`, `patient-medical-file-table.tsx:69–78`) | Download, Ekspor |
| Hasil yang dibuat sistem (laporan) | Ekspor PDF · Ekspor Excel (XLSX) · Ekspor CSV (`resources/js/components/reports/report-export-menu.tsx:17–19`) | Download, Unduh |
| Menutup dialog dan sheet | Ikon ×, teks tersembunyi "Tutup" (`resources/js/components/ui/dialog.tsx:66`, `sheet.tsx:75`) | Close |

Aturan pasangan **"Unduh"/"Ekspor"**: "Unduh" untuk berkas yang sudah ada dan tinggal diambil; "Ekspor" untuk hasil yang dibuat sistem saat diminta. Layar baru tidak memakai "Ekspor" untuk unduhan lampiran biasa.

Pengecualian label per konteks:

- **Walk-in memiliki dua tombol "Cari".** Pencarian pasien di panel walk-in dan pemilih akun keluarga sama-sama memakai tombol bertuliskan "Cari" (`resources/js/components/booking/walk-in-patient-field.tsx:245–253,325–333,578–586`); pemilih akun bernama aksesibel "Cari akun". Aturan "cari otomatis tanpa tombol" (§5) berlaku untuk daftar Data Table, bukan untuk pencarian manual walk-in; kedua tombol "Cari" itu bukan sisa yang boleh dihapus. Rincian di [../domains/04-booking/ui.md](../domains/04-booking/ui.md) dan [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md).
- **Panel probing odontogram** memakai "Sebelumnya" dan "Gigi {n}" sebagai label aksi antar gigi (`resources/js/components/odontogram/probing-footer.tsx:31–55`). Larangan "Sebelumnya" untuk paginasi tabel tidak berlaku di panel ini. Rincian: [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §4 Teks UI khusus domain.
- Label odontogram di layar detail gigi: Grafik (kembali ke grafik) · Kosongkan · Batal · Terapkan (mengubah draf, belum menyimpan) · Sembunyikan/Tampilkan (legenda). "Simpan" hanya pada tombol tab, tidak di layar detail gigi. Rincian: [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §4.
- Footer wizard pemeriksaan kalender memakai "Batal · Sebelumnya · Lanjut · Simpan" (di sana "Batal" menutup wizard, "Kembali" tetap untuk menutup dialog): [../domains/08-assistant-calendar/ui-panels.md](../domains/08-assistant-calendar/ui-panels.md).
- Deretan tanggal pendaftaran pasien memiliki label tersembunyi untuk pembaca layar; larangan frasa "Pilih tanggal" **hanya** untuk tombol filter tanggal halaman daftar (§7). Label deretan tanggal pendaftaran dicatat di [../domains/04-booking/ui.md](../domains/04-booking/ui.md); keadaan kode: grup radio tanggal bernama aksesibel "Pilih tanggal" (`resources/js/components/booking/date-strip.tsx:161–169`).

## 5. Pola cari, paginasi dan keadaan kosong

Pola bersama semua Data Table (komponen: [04-components/04-data-table.md](04-components/04-data-table.md) §Toolbar dan paginasi):

- **Tanpa tombol "Cari":** cari otomatis setelah jeda (300 ms), Enter mengirim langsung. Kolom cari berikon, placeholder, dan label yang hanya terbaca pembaca layar (nama aksesibel; §6).
- Rentang paginasi "1–10 dari 32" tanpa kata benda, di kiri baris bawah tabel. "Baris per halaman" di kiri baris atas, kolom cari di kanannya.
- **Tanpa teks jumlah berkata benda di atas daftar** ("32 pasien", "{n} pendaftaran", "{n} lampiran"). Yang tetap ada: rentang "1–10 dari N", "{n} dari {m} baris dipilih", alert prioritas Persetujuan, jumlah di panel notifikasi (`notification-panel-count`), dan "{n} lampiran" di detail kunjungan pasien (`resources/js/components/visits-history/patient-visit-file-list.tsx:37`, bukan daftar Data Table).
- Nama aksesibel navigasi paginasi: "Halaman daftar {objek}" (`aria-label` diberikan tiap halaman; contoh "Halaman daftar persetujuan").
- Kalimat saat kata kunci tidak cocok: "Tidak ada {objek} yang cocok. Periksa kata kunci." (halaman pasien, riwayat, dan kontrol: "{Objek} tidak ditemukan. Periksa ejaan kata kunci."). Kalimat saat belum ada data: "Belum ada …". Teks per halaman: `domains/<x>/ui.md` §4.
- Teks paginasi yang tampak tidak memakai kata "Sebelumnya"/"Berikutnya" dan tidak memakai nomor halaman. **Belum diterapkan di kode; pekerjaan terpisah, lihat [../09-open-items.md](../09-open-items.md):** primitif `PaginationPrevious`/`PaginationNext` di `resources/js/components/ui/pagination.tsx:74–104` (teks tampak "Sebelumnya"/"Berikutnya", baris 86 dan 102) tidak punya pemakai produksi; pencopotan primitif dan test khususnya (`pagination.test.tsx:101–112`) menunggu verifikasi cakupan.

### 5.1 Keadaan kosong

- **Aturan umum:** keadaan kosong memakai kalimat saja, tanpa ilustrasi. Isi: apa yang belum ada + (opsional) aksi, contoh "Belum ada anggota keluarga."
- **Pengecualian:** keadaan kosong Data Table memakai animasi dekoratif di atas kalimat (`resources/js/components/data-table/data-table-empty-animation.tsx`, dimuat lazy oleh `data-table.tsx`). Animasi itu tidak dipasang pada keadaan kosong lain. Aksesibilitasnya: [06-accessibility.md](06-accessibility.md) §Animasi dekoratif.
- Tabel kosong tetap berbentuk tabel: judul kolom tetap tampil, kalimat kosong berada di satu baris isi (`TableEmpty`, rata tengah juga di ponsel), dan baris bawah paginasi selalu tampil pada tabel berpaginator. Tidak ada teks baru untuk keadaan kosong; tiap halaman membedakan "belum ada data" dan "tidak ada yang cocok". Delegasi permintaan dan antrean hanya punya satu kalimat karena seksinya hanya tampil bila ada isi.
- **Kalimat kosong yang diakhiri nama pasien:** "Belum ada kunjungan/lampiran/jadwal kontrol untuk {nama pasien}." (kartu Ringkasan "Kunjungan terakhir" memakai "Belum ada kunjungan untuk {nama pasien}.", kartu "Pendaftaran mendatang" memakai "Belum ada pendaftaran mendatang."). Kalimat ditutup satu titik. Bila nama sudah berakhir titik (gelar atau singkatan, mis. "Budi Santoso, S.E."), titik **tidak digandakan** ("…untuk Budi Santoso, S.E." bukan "…S.E.."); nama lain tetap diakhiri titik ("…untuk Siti Aminah."). Satu pembantu bersama dipakai semua kalimat berpola ini di halaman profil pasien (`sentenceEndingWithName` di `resources/js/components/patients/patient-options.ts`). Kalimat yang menyebut nama di tengah tidak terkena. Test: [../domains/06-clinical-records/tests.md](../domains/06-clinical-records/tests.md) §2.

### 5.2 Aturan pencarian

- Panjang kata kunci `q`: halaman pasien, riwayat, dan kontrol 2–150 karakter dengan pesan "Ketik minimal 2 huruf." (`app/Http/Requests/PatientSearchListRequest.php:8,10,15`); semua daftar lain 0–100 karakter, boleh kosong (`app/Http/Requests/SearchListRequest.php:16,18`). Kolom cari memakai `maxLength` yang sama (`resources/js/components/list-search.ts:2,5`). Karakter `%`, `_`, `\` dianggap teks.
- Teks "Tampilkan selengkapnya"/"Tampilkan lebih sedikit" hanya muncul bila teks terpotong; komponen: [04-components/03-tables-lists.md](04-components/03-tables-lists.md) §Teks panjang.
- Judul kolom yang dapat diurutkan wajib berupa teks (dipakai tombol urut, nama aksesibel, dan pilihan urut di ponsel). Kolom aksi punya judul yang hanya terbaca pembaca layar ("Aksi").

## 6. Teks Data Table

Satu berkas teks: `resources/js/components/data-table/data-table-text.ts`. Semua nilai di bawah disalin dari berkas itu.

**Urut dan pilih baris**

| Elemen | Teks |
|---|---|
| Label pilihan urut di ponsel (<768px) | Urutkan menurut |
| Pilihan pertama | Urutan bawaan |
| Pilihan per kolom | {judul}, menaik · {judul}, menurun |
| Nama aksesibel tombol judul kolom (≥768px) | Urutkan {judul} |
| Nama aksesibel kotak pilih di judul | Pilih semua baris di halaman ini |
| Nama aksesibel kotak pilih per baris | Pilih {nama baris} |
| Ringkasan di bawah tabel | {n} dari {m} baris dipilih |

Kotak pilih hanya ada di Persetujuan dan Antrean (aksi massal), nama barisnya nama pasien ("Pilih {nama pasien}"). Halaman lain tidak punya kotak pilih, sehingga tidak punya nama baris dan ringkasan. Teks bilah aksi massal, dialog, dan toast hasil milik [../domains/04-booking/ui.md](../domains/04-booking/ui.md) dan [../domains/05-queue/ui.md](../domains/05-queue/ui.md) §4; pola fokusnya: [06-accessibility.md](06-accessibility.md) §Dialog aksi massal.

**Bar atas dan baris bawah paginasi**

| Elemen | Teks |
|---|---|
| Tombol yang mengosongkan cari dan filter (hanya bila cari atau filter aktif) | Reset |
| Nama aksesibel kolom cari | Per halaman, mis. "Cari pasien", "Cari" (teks per halaman: `domains/<x>/ui.md` §4) |
| Nama aksesibel indikator memuat di kolom cari | Memuat hasil |
| Pemicu filter pilihan | {label}: {nilai}, mis. "Dokter: Semua", "Cabang: Semua", "Role: Semua", "Jenis log: Semua", "Status: Semua", "Sumber: Semua" |
| Nilai "semua" di pemicu | Semua |
| Pilihan pertama di daftar filter | Semua dokter · Semua cabang · Semua role · Semua jenis log · Semua status · Semua sumber |
| Rentang di kiri baris bawah | 1–10 dari 46 (halaman kosong atau di luar batas: "0 dari 46") |
| Label pilihan jumlah baris | Baris per halaman (pilihan 10, 20, 25, 30, 40, 50) |
| Nama aksesibel tombol paginasi (ikon « ‹ › », tanpa teks tampak) | Ke halaman pertama · Ke halaman sebelumnya · Ke halaman berikutnya · Ke halaman terakhir |
| Teks halaman di baris bawah (semua lebar) | Halaman {x} dari {y} |

Tidak ada nomor halaman, elipsis, "Sebelumnya"/"Berikutnya" tampak, tombol "Cari", kalimat "Isi kedua tanggal untuk memakai rentang.", "Hapus filter", "Tanggal mulai", dan "Tanggal akhir" di Data Table. Nilai tanggal mulai/akhir tetap ada di berkas ekspor dari server. Bukti bahwa Data Table tanpa elipsis dan nomor halaman: `resources/js/components/data-table/data-table-pagination.test.tsx:238`.

Label filter per halaman (teks di pemicu = "{label}: {nilai}"): Persetujuan = Dokter, Cabang, Tanggal; Sesi = Tanggal (wajib), Dokter, Cabang; Pengguna = Role; Audit log = Jenis log, Tanggal dan kolom cari "Pengguna"; Laporan = Periode (Hari · Minggu · Bulan), Tanggal (wajib), Cabang, Dokter, Status, Sumber. Rincian per halaman ada di `domains/<x>/ui.md` §4: [03-schedule-sessions](../domains/03-schedule-sessions/ui.md), [04-booking](../domains/04-booking/ui.md), [02-access-organization](../domains/02-access-organization/ui.md), [10-reports-audit](../domains/10-reports-audit/ui.md), [11-admin-settings](../domains/11-admin-settings/ui.md).

Pencarian Data Table otomatis; dua tombol "Cari" manual di walk-in (pasien dan akun keluarga) dijelaskan di domain alurnya (§4).

## 7. Teks pemilih tanggal

Komponen: `DateRangeFilter` (`resources/js/components/date-range-filter.tsx`) dan `DatePickerFilter` (`resources/js/components/date-picker-filter.tsx`); perilaku: [04-components/04-data-table.md](04-components/04-data-table.md) §Pemilih tanggal.

| Elemen | Teks |
|---|---|
| Pemicu | "Tanggal: {nilai}"; nilai = nama pilihan cepat, rentang "1 Nov – 12 Nov 2026" (tahun berbeda: "28 Des 2026 – 3 Jan 2027"), satu hari "12 Nov 2026", atau "Semua tanggal" |
| Nilai tanpa tanggal (filter tidak wajib) | Semua tanggal |
| Nama aksesibel grup pilihan cepat | Pilihan cepat |
| Pilihan cepat rentang (Audit log, Laporan) | Hari ini · 7 hari terakhir · 14 hari terakhir · 30 hari terakhir · 90 hari terakhir · Kustom |
| Pilihan cepat satu tanggal (Persetujuan, Sesi) | Hari ini · Besok |
| Tombol di bawah kalender (hanya bila ada nilai dan filter tidak wajib) | Hapus tanggal |
| Kalimat bantuan setelah tanggal pertama diklik | Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari. |

- **Larangan frasa "Pilih tanggal" hanya untuk tombol filter tanggal di halaman daftar** (pemicu memakai "Tanggal: {nilai}"). Frasa itu tidak dilarang pada nama aksesibel grup pilihan di alur pendaftaran (§4).
- Format rentang: `formatCalendarRange` (`resources/js/lib/format-date.ts:344–355`).
- Format bulan pendek di dropdown kalender: **belum diterapkan di kode; pekerjaan terpisah, lihat [../09-open-items.md](../09-open-items.md):** aturan yang disetujui memusatkan format bulan tampak di `resources/js/lib/format-date.ts`; keadaan kode sekarang `resources/js/components/ui/calendar.tsx:35–39` membentuknya langsung dengan `toLocaleString("id-ID", { month: "short" })`. Tampilan tidak berubah. Cakupan aturan format tanggal: §15.

## 8. Pola pesan

| Jenis | Pola | Contoh |
|---|---|---|
| Validasi field | Apa yang salah + bentuk yang benar | "Nomor HP tidak valid. Contoh: 0812 3456 7890." |
| Aturan bisnis (422) | Fakta + jalan keluar | "Siti Aminah sudah terdaftar di sesi ini. Pilih sesi lain." |
| Sukses (toast) | Objek + hasil, sebut nama pasien | "Pendaftaran Siti Aminah disetujui. Nomor antrean 7." (`lang/id/appointments.php:13`) |
| Gagal teknis | Apa yang gagal + langkah | "Gagal menyimpan. Periksa koneksi lalu coba lagi." |
| Kosong | Apa yang belum ada + (opsional) aksi | "Belum ada anggota keluarga." |
| Konfirmasi | Judul pertanyaan bernama objek + satu kalimat akibat | "Tolak pendaftaran Siti Aminah?" / "Pasien akan menerima notifikasi beserta alasannya." |
| Tidak berizin (403) | Netral, tanpa detail | "Anda tidak memiliki akses ke halaman ini." (§9) |

### 8.1 Empat jenis toast dan kapan dipakai

Empat jenis toast (`success`, `info`, `warning`, `error`) dikirim lewat `page.flash.toast`; komponennya: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Jenis toast. Pemilihan umpan balik:

| Keadaan | Umpan balik | Catatan teks |
|---|---|---|
| Hasil aksi (berhasil, sebagian, gagal) | Toast | Sebut nama pasien dan hasil; tidak memuat langkah panjang |
| Validasi field | Pesan di bawah field | Pola §11 |
| Aturan bisnis yang memblokir | Alert di tempatnya + pilihan jalan keluar | Tidak diulang sebagai toast (tanpa pesan ganda) |
| Gangguan koneksi atau data basi | Indikator kesegaran sebaris atau alert (§12) | |
| Aksi kritis | Dialog konfirmasi (§8.2) | |

Contoh toast sukses dari server: "Pendaftaran {nama} dibatalkan." dan "Pendaftaran {nama} ditarik." (`lang/id/appointments.php:5,4`, tampil setelah dialog "Batalkan pendaftaran"/"Tarik pendaftaran" di detail pendaftaran pasien; tombol dan dialog: [../domains/04-booking/ui.md](../domains/04-booking/ui.md)). Toast yang menyangkut pasien selalu menyebut nama pasien. Label tombol tutup toast: terbuka (§18).

### 8.2 Pola konfirmasi

- Aksi kritis (batalkan, tolak, cabut, pindah, buang isian) dikonfirmasi lewat dialog. Judul = pertanyaan yang menyebut objek: "Tolak pendaftaran {nama}?", "Cabut asisten {nama}?". Isi = satu kalimat akibat. Isian alasan hanya bila wajib.
- Tombol kiri **"Kembali"** (aksi aman, fokus awal), tombol kanan memakai kata kerja aksinya ("Tolak", "Batalkan pendaftaran", "Cabut asisten"). Urutan dan fokus: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Dialog konfirmasi dan [06-accessibility.md](06-accessibility.md) §Fokus dialog.
- Kolom alasan teks bebas (reset password manual, pembatalan pendaftaran oleh petugas, pemindahan pasien, pengecualian jadwal, ganti nomor HP): lihat §14.3.

## 9. Pola pesan dan halaman galat

### 9.1 Halaman galat

Halaman galat 403, 404, 419, 500, dan 503 merender satu halaman Inertia (`errors/show`) dengan kode HTTP yang sama dan props hanya `{status, title, message}`; satu tombol utama **"Kembali ke Beranda"**. Teks dari `lang/id/errors.php`; tanpa detail teknis, tanpa data. Alur dan layout (kerangka aplikasi untuk pengguna login, kerangka publik selain itu; mode pemeliharaan memakai halaman yang sama): [../02-architecture.md](../02-architecture.md) §Alur request dan [03-layout-navigation.md](03-layout-navigation.md).

| Status | Judul (h1, juga `<title>`) | Kalimat | Sumber |
|---|---|---|---|
| 403 | Akses ditolak | Anda tidak memiliki akses ke halaman ini. | `lang/id/errors.php:5` |
| 404 | Halaman tidak ditemukan | Halaman yang Anda cari tidak ada atau sudah dipindahkan. | `lang/id/errors.php:6` |
| 419 | Halaman kedaluwarsa | Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi. | `lang/id/errors.php:7` |
| 500 | Terjadi kesalahan | Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi. | `lang/id/errors.php:8` |
| 503 | Layanan sedang tidak tersedia | Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi. | `lang/id/errors.php:9` |

- Aturan umum akses: tanpa izin atau peran = 403; data di luar lingkup (pengguna tidak berhak tahu keberadaannya) = 404. Kalimat 404 sama untuk alamat yang tidak ada dan data di luar lingkup, sehingga keberadaan data tidak bocor. Aturan otorisasinya: [../04-security-privacy.md](../04-security-privacy.md) §Otorisasi berlapis.
- Respons JSON 419 tidak berubah (bukan halaman). Status lain (405, 429, 401) memakai halaman bawaan Laravel yang berbahasa Inggris dan di luar cakupan teks ini.
- Test: `tests/Feature/Errors/ErrorPagesTest.php`, `resources/js/pages/errors/show.test.tsx`, `tests/Browser/ErrorPagesFlowTest.php`, `tests/Browser/ExpiredPageErrorTest.php`. Test mode pemeliharaan (503) memakai driver cache `array` per proses: [../06-testing.md](../06-testing.md) §Konvensi.

### 9.2 Galat global

Keadaan halaman global di kerangka: password sementara (wajib ganti), perubahan persetujuan, onboarding, dan galat terlokalisasi. Tata letak dan pengecualian kerangka (alamat tanpa route, status bawaan): [03-layout-navigation.md](03-layout-navigation.md) §Keadaan halaman global; teks per keadaan: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) §5 Keadaan dan [../domains/02-access-organization/ui.md](../domains/02-access-organization/ui.md) §5. Pola teks galat terlokalisasi: halaman galat §9.1; tampilan komponen: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Keadaan galat.

Peringatan batas percobaan (throttle) memakai kalimat dengan hitung mundur dan tampil sebagai alert warning, contoh: "Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik." (`lang/id/auth.php:6`) dan "Terlalu banyak percobaan mengganti password. Coba lagi dalam :seconds detik." (`lang/id/auth.php:4`). Komponen alert: [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md).

### 9.3 Pola galat sebaris

Galat dan data basi pada komponen yang tampil terus (kalender, kartu antrean) ditulis sebaris dengan indikator kesegaran, bukan alert yang mengubah tinggi (§12). Teks galat kalender yang berlaku: "Data belum dapat dimuat" (belum pernah berhasil) dan "Belum diperbarui sejak {HH.MM}" (data basi), tautan "Muat ulang" (`resources/js/components/live/freshness-indicator.tsx:120–125`). Rincian pemakaian di kalender: [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md) §5 Keadaan.

## 10. Rujukan aturan galat yang disetujui

Beberapa aturan yang disetujui menambah pesan galat baru. **Kodenya belum ada; pekerjaan terpisah, lihat [../09-open-items.md](../09-open-items.md).** Bagian ini hanya memuat pola, teks yang tertulis persis di keputusan, dan pemilik aturan. Aturan lengkap ada di domain pemilik; teks final ditulis saat tiket.

**Pola umum pesan galat aturan bisnis:** (1) menyebut **penyebab** dengan kata sehari-hari; (2) menyebut **langkah berikutnya** bila ada; (3) **tanpa data medis** dan tanpa nama pasien lain yang bukan milik akun pengguna (kecuali pesan petugas yang memang perlu menyebut pasien terkait: nama pasien dan janji yang bentrok); (4) tampil di tempatnya (alert di dalam dialog atau panel), bukan hanya toast.

| Aturan | Teks persis yang tertulis | Pemilik aturan |
|---|---|---|
| Simpan catatan klinis ditolak karena sudah diubah orang lain | "Catatan sudah diubah orang lain, muat ulang" | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4; ikut [../domains/07-odontogram/spec.md](../domains/07-odontogram/spec.md) dan [../domains/08-assistant-calendar/spec.md](../domains/08-assistant-calendar/spec.md) (wizard) |
| Geser jam atau tanggal sesi ditolak karena membuat pasien terdaftar bentrok dengan pendaftaran aktif lain miliknya | Teks menyebut nama pasien dan janji yang bentrok. Teks final `[VERIFIKASI saat tiket]` | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4; [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4 |
| Pindah jadwal (mandiri maupun petugas) ditolak karena pendaftaran aktif lain pasien beririsan | Teks pesan penolakan satu pasien satu waktu `[VERIFIKASI saat tiket]` | [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4 |
| Simpan sesi atau jadwal dokter ditolak karena asisten yang ditugaskan beririsan di cabang lain | `[VERIFIKASI saat tiket]` | [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md); [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 |
| Permintaan izin edit baru ditolak karena masih ada permintaan Menunggu untuk asisten + dokter + cabang yang sama | "Permintaan Anda masih menunggu jawaban dokter" | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4 (delegasi edit) |
| Panggil ditolak karena pasien sedang diperiksa di sesi lain | Menyebut cabangnya, mis. "Pasien sedang diperiksa di cabang Padang" (contoh di keputusan; teks final `[VERIFIKASI saat tiket]`) | [../domains/05-queue/spec.md](../domains/05-queue/spec.md) §4 |

Keputusan lain yang memakai pola yang sama dan teksnya ditulis di domain pemilik: pasien tidak boleh punya pendaftaran aktif beririsan di semua jalur ([../domains/04-booking/spec.md](../domains/04-booking/spec.md)); Panggil ditolak selama dokter masih punya pasien Sedang Diperiksa ([../domains/05-queue/spec.md](../domains/05-queue/spec.md)); sesi dokter yang sama tidak boleh bentrok ([../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md)); lama sesi tidak boleh melebihi jam praktik jadwal ([../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md)); kirim kode OTP gagal ("Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>.", kosong: "Hubungi petugas klinik."; [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md)).

## 11. Pesan validasi

Pesan validasi (JSON 422 dan `errors.<field>` Inertia) dirakit dari tiga bahan: kalimat dasar per aturan di `lang/id/validation.php`, label atribut di bagian `attributes` file yang sama (bahasa Indonesia), dan parameter aturan di FormRequest (`:min`, `:max`, `:digits`, `:format`).

- **Kalimat dasar** diambil dari kunci aturan. Aturan bervarian tipe (`min`, `max`, `size`, `between`) memakai varian sesuai tipe nilai: `numeric`, `string`, `array`, `file`.
- **`:Attribute`** (huruf awal kapital) diganti label atribut, jadi pesan selalu diawali huruf besar ("Toleransi keterlambatan wajib diisi."). Kunci `confirmed` memakai `:attribute` setelah kata "Konfirmasi".
- **Atribut khusus FormRequest** lewat `attributes()`: `StoreBranchRequest` dan `UpdateBranchRequest` memetakan field `name` ke `validation.attributes.branch_name` ("nama cabang"), agar tidak menjadi "nama lengkap".
- **Pesan khusus satu fitur** (kalimat yang tidak bisa dirakit dari pola) berada di `lang/id/<modul>.php` atau di `messages()`/`attributes()` FormRequest, dan dikutip di kontrak fiturnya. Contoh: `UpdateSystemSettingRequest::messages()` → `system-settings.*`; `CompleteAssignmentOnboardingRequest::messages()` → `schedules.end_time_after_start`; `AcceptConsentRequest::messages()` → `auth.consent_text_updated`; `StoreAssistantInviteRequest::messages()` → `assistants.unavailable_branch`; `AcceptAssistantInviteRequest::messages()` → `assistants.invalid_code`.
- **Pengecualian teks literal di kode:** `app/Support/PhoneNumber.php` ("Nomor HP tidak valid. Contoh: 0812 3456 7890.") dan `app/Enums/AppointmentStatus.php` ("Status pendaftaran tidak dapat diubah dari … ke ….").
- Nama atribut field ditulis dalam bahasa Indonesia ("nomor HP", bukan "phone"). Pesan validasi pencarian: §5.2.

**Pola aturan** (teks persis dari `lang/id/validation.php`; hanya aturan yang dipakai fitur dan test):

| Aturan | Pola persis | Baris | Contoh hasil |
|---|---|---|---|
| `required` | `:Attribute wajib diisi.` | 144 | Toleransi keterlambatan wajib diisi. |
| `min` (numeric) | `:Attribute minimal :min.` | 112 | Toleransi keterlambatan minimal 1. |
| `min` (string) | `:Attribute minimal :min karakter.` | 113 | Password minimal 8 karakter. |
| `max` (string) | `:Attribute tidak boleh lebih dari :max karakter.` | 104 | Nama lengkap tidak boleh lebih dari 150 karakter. |
| `integer` | `:Attribute harus berupa bilangan bulat.` | 80 | Kuota default harus berupa bilangan bulat. |
| `string` | `:Attribute harus berupa teks.` | 162 | Nama lengkap harus berupa teks. |
| `confirmed` | `Konfirmasi :attribute tidak sama.` | 38 | Konfirmasi password tidak sama. |
| `accepted` | `:Attribute wajib disetujui.` | 15 | Persetujuan penyimpanan dan pemrosesan data wajib disetujui. |
| `in` / `exists` / `enum` | `:Attribute yang dipilih tidak valid.` | 77 / 59 / 58 | Hubungan keluarga yang dipilih tidak valid. |
| `timezone` | `:Attribute harus berupa zona waktu yang valid.` | 163 | Zona waktu harus berupa zona waktu yang valid. |
| `unique` | `:Attribute sudah dipakai.` | 164 | Nomor HP sudah dipakai. |
| `digits` | `:Attribute harus terdiri dari :digits digit.` | 48 | NIK harus terdiri dari 16 digit. |
| `date_format` | `:Attribute harus sesuai format :format.` | 43 | Tanggal lahir harus sesuai format Y-m-d. |

**Atribut** (kunci → label, dari bagian `attributes` di `lang/id/validation.php`):

| Kunci | Label | Baris |
|---|---|---|
| `late_after_minutes` | toleransi keterlambatan | 266 |
| `valid_days` | masa berlaku | 295 |
| `branch_id` | cabang | 285 |
| `branch_ids`, `branch_ids.*` | cabang | 283, 284 |
| `branch_name` (dipakai `attributes()` cabang untuk field `name`) | nama cabang | 278 |
| `day_of_week`, `practice_schedules.*.day_of_week` | hari | 259, 252 |
| `password` | password | 269 |
| `display_name` | nama tampil dokter | 281 |
| `timezone` | zona waktu | 279 |
| `default_capacity`, `practice_schedules.*.default_capacity` | kuota default | 263, 256 |
| `name` | nama lengkap | 267 |
| `phone` | nomor HP | 268 |

**Aturan rujukan:** teks yang dirakit dari satu baris tabel pola + satu label tabel atribut dianggap tertulis di dokumen ini, sehingga test boleh memeriksa teks lengkapnya tanpa kutipan tambahan. Pesan khusus fitur tetap dikutip di kontrak fiturnya. Pesan "Kuota default minimal 1." punya dua sumber dengan kalimat sama: kunci `system-settings.value.min` (`lang/id/system-settings.php`) dan pola `min` numeric + atribut `default_capacity` (jadwal rutin). Aturan di sisi test: [../06-testing.md](../06-testing.md) §Konvensi; aturan bahasa di kode: [../05-code-style.md](../05-code-style.md) §Aturan bahasa & penamaan.

Teks validasi khusus satu domain: ganti nomor HP admin dan undangan asisten di [../domains/02-access-organization/ui.md](../domains/02-access-organization/ui.md) §4; ringkasan status WhatsApp di [../domains/11-admin-settings/ui.md](../domains/11-admin-settings/ui.md) §4 dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md).

## 12. Pesan kesegaran

Data yang diambil berkala (antrean, kuota, nomor dilayani, kalender) selalu memiliki penanda "terakhir diperbarui". Bila koneksi gagal atau data basi, dikatakan basi; tidak pernah mengklaim real-time (LIVE-06). Mekanisme polling: [../02-architecture.md](../02-architecture.md) §Polling. Komponen: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Indikator kesegaran. Pengumuman ke pembaca layar: [06-accessibility.md](06-accessibility.md) §Perubahan dinamis.

| Keadaan | Teks | Sumber |
|---|---|---|
| Memuat pertama | Balok skeleton; teks tersembunyi "Memuat data" | `freshness-indicator.tsx:111–112` |
| Segar | "Diperbarui {HH.MM.SS}" (jam berpemisah titik, mis. "Diperbarui 14.32.05") + tautan "Muat ulang" | `freshness-indicator.tsx:104`, `format-date.ts:99–102` |
| Basi, ada data lama | "Data belum diperbarui sejak {HH.MM}. Periksa koneksi internet." + tombol "Muat ulang"; data lama tetap tampil | `freshness-indicator.tsx:55–57` |
| Basi, belum pernah ada data | "Data belum dapat dimuat. Periksa koneksi internet." + "Muat ulang" | `freshness-indicator.tsx:53–54` |
| Varian sebaris (kalender): basi | "Belum diperbarui sejak {HH.MM}" + "Muat ulang" | `freshness-indicator.tsx:123–125` |
| Varian sebaris: belum pernah ada data | "Data belum dapat dimuat" + "Muat ulang" | `freshness-indicator.tsx:122–123` |

- Data dianggap basi bila gagal dua kali berturut-turut, data lebih tua dari tiga kali interval polling, atau sesi berakhir. Teks tetap "Periksa koneksi internet" juga untuk kasus sesi berakhir (tidak ada teks khusus).
- Teks "Diperbarui" dan "Belum diperbarui" memakai zona cabang sesi, atau zona klinik bila tanpa sesi (§15).
- Polling tidak memindahkan fokus atau scroll.

## 13. Label status

Aturan umum:

- Status selalu disampaikan lewat **teks** (label badge), tidak pernah hanya warna. Aturan tampilan: [06-accessibility.md](06-accessibility.md) §Penanda status; nada badge per status: [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md).
- Label yang tampil berasal dari **server** (`status_label`, `source_label`, `source_short_label`) dan tidak ditulis ulang di frontend. Label sama di semua layar.
- Dua status yang bernada warning dibedakan dengan **teks**, bukan warna.
- Nilai dan label tiap enum ditulis sekali di `spec.md` §6 domain pemilik; dokumen ini tidak menyalinnya.

| Enum atau kelompok | Pemilik nilai dan label |
|---|---|
| Status dan sumber pendaftaran (`AppointmentStatus`, `AppointmentSource`) | [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §6 |
| Status sesi, tingkat keterisian sesi, progres sesi | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §6 |
| Status akun dan OTP (`AccountStatus`, `OtpStatus`) | [../domains/01-auth-account/spec.md](../domains/01-auth-account/spec.md) §6 |
| Status undangan dan penugasan asisten | [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md) §6 |
| Status klinis: delegasi edit ("Kedaluwarsa" termasuk), permintaan perubahan, bidang catatan | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §6 |
| Status koneksi dan pengiriman WhatsApp | [../domains/12-whatsapp-service/spec.md](../domains/12-whatsapp-service/spec.md) §6 |

## 14. Teks UI baku lain

### 14.1 Tombol ikon: nama aksesibel + tooltip

- Tombol ikon memiliki nama aksesibel dan tooltip dengan kata yang sama. Tombol sidebar: desktop "Ciutkan menu" / "Lebarkan menu", ponsel dan tablet "Buka menu" (`resources/js/components/ui/sidebar.tsx:280–283`); judul sheet menu yang hanya terbaca pembaca layar: "Menu".
- Pola nama aksesibel menu bersarang dan badge hitungan: [06-accessibility.md](06-accessibility.md) §Menu bersarang. Label menu avatar dan istilah navigasi lain: [03-layout-navigation.md](03-layout-navigation.md) §Istilah navigasi.

### 14.2 Waktu relatif notifikasi

Waktu notifikasi ditampilkan relatif untuk hari ini atau kemarin dan dalam format tanggal serta jam untuk yang lebih lama, di zona klinik: "Hari ini, 14.32", "Kemarin, 14.32", selebihnya "9 Nov 2026, 14.32" (`resources/js/lib/format-date.ts:152–169`). Isi dan komponen notifikasi: [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md).

### 14.3 Petunjuk privasi di kolom alasan teks bebas

Setiap kolom alasan teks bebas yang nilainya tampil di audit log memakai satu kalimat petunjuk persis: **"Jangan menulis NIK, alamat, atau data medis."** Kalimat berupa teks bantu kecil di bawah kolom Alasan dan terhubung ke kolom lewat `aria-describedby` (urutan: [06-accessibility.md](06-accessibility.md) §Field dan galat). Berlaku di: reset password manual, pembatalan pendaftaran oleh petugas, pemindahan pasien, pengecualian jadwal, dan ganti nomor HP admin. Alasan: identitas dapat terketik di teks bebas. Test per domain: [../domains/01-auth-account/tests.md](../domains/01-auth-account/tests.md) §2, [../domains/04-booking/tests.md](../domains/04-booking/tests.md) §2, [../domains/03-schedule-sessions/tests.md](../domains/03-schedule-sessions/tests.md) §2. Alasan petugas yang ikut dikirim ke pasien lewat WhatsApp: [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md).

### 14.4 Arahan di detail kunjungan pasien

Alert info di bawah header `patient/visits/show` memuat satu kalimat tanpa judul: **"Untuk informasi medis lengkap, silakan minta ke petugas klinik."** (`resources/js/pages/patient/visits/show.tsx:83–88`; MED-12). Alert `role="status"`, tanpa tombol, tautan, atau form (pasien tidak punya jalur permintaan data). Urutan di halaman: header, alert, kartu pertama. Aturan bisnis: [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4; test penjaga privasi: [../domains/06-clinical-records/tests.md](../domains/06-clinical-records/tests.md) §2. Prosedur formal permintaan data menunggu keputusan penghapusan dan akses data nyata: OQ-10 ([../09-open-items.md](../09-open-items.md), `../09-open-items.md#oq-10`).

### 14.5 Anjuran petugas untuk akun sementara

Petugas menyarankan pasien segera masuk dan mengganti password di klinik saat akun sementara dibuat, agar jeda risiko password awal bersama singkat. Ini anjuran lisan prosedur klinik (tidak ada teks UI khusus di kode `[VERIFIKASI]`: pencarian kata "segera" di `resources/js/` dan `lang/id/` tidak menemukan teks anjuran itu). Aturan akun sementara: [../domains/01-auth-account/spec.md](../domains/01-auth-account/spec.md) §4 Aturan bisnis.

### 14.6 Teks khusus domain

Teks yang hanya dipakai satu domain tidak ditulis di sini. Contoh pemilik: kalender asisten (toolbar, pita sesi, kotak janji temu, panel, wizard, dialog Pindahkan) di [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md), [ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md), dan [ui-panels.md](../domains/08-assistant-calendar/ui-panels.md) (istilah "pita sesi" dan "kotak janji temu"); odontogram di [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md); ringkasan WhatsApp dan pengaturan di [../domains/11-admin-settings/ui.md](../domains/11-admin-settings/ui.md).

## 15. Format tanggal, jam, angka dan nomor HP

Semua tanggal dan jam dikonversi ke **zona cabang** (`branch_timezone` dari Resource) atau, bila tanpa sesi, zona klinik (shared prop `clinicTimezone`). Saat ubah jadwal dan cutoff selalu tampilkan **tanggal lengkap + jam + zona**. Fungsi format dikumpulkan di `resources/js/lib/format-date.ts`; tidak ada format tanggal manual di komponen.

### 15.1 Tanggal dan waktu

| Data | Format | Contoh | Fungsi |
|---|---|---|---|
| Tanggal lengkap | `EEEE, d MMMM yyyy` (locale `id`) | Selasa, 10 November 2026 | `formatLongDate`, `formatLongCalendarDate` (`format-date.ts:7,44`) |
| Tanggal ringkas (tabel, strip) | `d MMM yyyy` / `EEE d` | 10 Nov 2026 / Sel 10 | `formatShortDate`, `formatShortDateInZone`, `formatWeekdayShort` (`:21,31,57`) |
| Jam | 24 jam, pemisah titik | 08.00 | `formatTime` (`:90`) |
| Jam + zona | `HH.mm` + singkatan zona | 08.10 WIB | `formatTimeWithZone` (`:95`) |
| Rentang sesi | `HH.mm–HH.mm` + singkatan zona | 08.00–12.00 WIB | `formatTimeRange` (`:202`) |
| Tanggal + jam | `d MMM yyyy, HH.mm` | 9 Nov 2026, 14.32 | `formatDateTime` (`:130`) |
| Tenggat | tanggal + jam + zona | 15 Nov 2026, 19.00 WIB | `formatDateTimeWithZone` (`:194`) |
| Waktu relatif (notifikasi) | Hari ini/Kemarin + jam | Hari ini, 14.32 | `formatRelativeDateTime` (`:152`) |
| Terakhir diperbarui | jam dengan detik | Diperbarui 14.32.05 | `formatTimeWithSeconds` (`:99`) |
| Rentang tanggal filter | satu hari / tahun sama / tahun berbeda | 12 Nov 2026 · 1 Nov – 12 Nov 2026 · 28 Des 2026 – 3 Jan 2027 | `formatCalendarRange` (`:344`) |

- Singkatan zona (WIB, WITA, WIT) berasal dari satu sumber: `zoneAbbreviation` (`format-date.ts:238`) membaca `resources/js/lib/branch-timezones.ts`; zona di luar tiga zona Indonesia tampil tanpa singkatan. Nama zona di teks tidak ditulis tetap "WIB".
- Tanggal kalender `Y-m-d` tanpa jam dibaca sebagai tanggal UTC agar hari tidak bergeser oleh zona (`format-date.ts:21–28,76–84`).
- Judul tab: §16.1. Aturan kolom tanggal di tabel dan pemilih tanggal: §7.

### 15.2 Cakupan aturan format tanggal

Aturan di atas berlaku untuk **tanggal dan jam yang dibaca pengguna**. Di luar cakupan: atribut internal komponen (mis. `data-day` di `calendar.tsx:194`), kunci tanggal internal (`queue-today.ts:17–24`, `session-options.ts:103–116`), dan pemisah ribuan pada laporan dan skala odontogram (format angka tersendiri, §15.3). Format bulan pendek di dropdown kalender kit: §7 (belum diterapkan di kode; pekerjaan terpisah).

### 15.3 Angka, nomor antrean, nomor HP

| Data | Format | Contoh |
|---|---|---|
| Bilangan | Pemisah ribuan titik | 1.250 |
| Nomor antrean | Angka tanpa nol di depan | 7 |
| Nomor HP tampil | Dikelompokkan 4-4-sisa, mulai `0`, lewat `formatPhone` (`resources/js/lib/format-phone.ts:6–13`) di **semua layar** | 0812 3456 7890 |
| Nomor HP tersamar (OTP) | 4 digit awal + 4 digit akhir | 0812••••7890 |

- Yang tersimpan dan dikirim server selalu berbentuk `62…`; yang tampil ke pengguna selalu bentuk lokal berkelompok, termasuk tabel dan kartu pasien, tabel pengguna, sheet "Ganti nomor HP", pemilih akun dan pasien di walk-in, isian hanya-baca "Nomor HP" di `settings/profile`, nilai awal isian `settings/phone`, dan nomor pengirim WhatsApp di `admin/whatsapp` (`null` tetap "tidak diketahui"). Isian yang diketik pengguna boleh berbentuk yang dikenali penormal dan dinormalkan server oleh `PhoneNumber::normalize`. Aturan normalisasi: [../domains/01-auth-account/spec.md](../domains/01-auth-account/spec.md) §4 Aturan bisnis.
- **Format nomor lain:** No. RM, nomor referensi pendaftaran (`BK-YYYYMMDD-NNNN`), dan nomor antrean didefinisikan di domain pemiliknya; indeks istilah di [../README.md](../README.md) §Indeks istilah. Nomor pengirim WhatsApp klinik: [../domains/12-whatsapp-service/spec.md](../domains/12-whatsapp-service/spec.md) §6.
- Gaya angka kartu KPI dan ukuran huruf tabel: [02-design-tokens.md](02-design-tokens.md) §6.2; gaya angka KPI yang dua macam terbuka (OQ-126).

## 16. Judul halaman, label aksi dan label navigasi

### 16.1 Judul tab

- Rumus: `<title>` = **"{h1} · {nama klinik}"** (komponen `Head` Inertia). Nama klinik dari shared prop `name` (= `APP_NAME`), dibaca `resources/js/app.tsx:7–11` lewat callback `title` Inertia; halaman tanpa h1 memakai nama klinik saja.
- Nama klinik satu sumber: §3.4. Aturan aksesibilitas judul: [06-accessibility.md](06-accessibility.md) §Bahasa dan judul halaman.
- Test: `tests/Browser/PageTitleTest.php`; kelemahannya dicatat di [../06-testing.md](../06-testing.md) §Konvensi.

### 16.2 Judul halaman dan label aksi

- Header halaman memuat breadcrumb, judul, meta, angka penting, **satu aksi utama**, menu tambahan. Di layar kecil h1 ada di top bar. Susunan: [03-layout-navigation.md](03-layout-navigation.md) §Header halaman.
- Aksi utama memakai kata kerja + objek (§4); satu tombol utama per layar atau panel, aksi lain outline atau ghost.
- Tombol ekspor laporan memakai "Ekspor" (§4).

### 16.3 Label navigasi

- Label menu (sidebar, bottom nav, menu avatar) dan tab ber-URL ditulis di [03-layout-navigation.md](03-layout-navigation.md) §Istilah navigasi. Label lonceng dan panel notifikasi: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md); isi notifikasi: [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md).
- Hari ini ditandai dengan titik kecil dan teks (tidak hanya warna): [06-accessibility.md](06-accessibility.md) §Informasi selain warna.

## 17. Privasi di layar

- Portal pasien: antrean hanya menampilkan **nomor dan status agregat**, tidak pernah nama pasien lain.
- Akun keluarga: setiap kartu, baris, notifikasi, dan toast menyebut **nama pasien** yang bersangkutan.
- Password tidak pernah ditampilkan kembali; tidak ada fitur "lihat password tersimpan".
- Kode undangan asisten ditampilkan **sekali**.
- OTP tidak pernah tampil di layar admin atau log.
- Field `internal_note` tidak pernah dirender di halaman pasien; label "Catatan internal" hanya di layar petugas.
- Lampiran medis tersimpan di disk privat server, tanpa URL publik, dan diunduh lewat otorisasi: [../04-security-privacy.md](../04-security-privacy.md) §Privasi.

Aturan privasi dan ancaman lengkap: [../04-security-privacy.md](../04-security-privacy.md) §Privasi.

## 18. Hal terbuka

Butir di bawah ini terbuka; tidak diputuskan di dokumen ini. Nomor OQ ada di [../09-open-items.md](../09-open-items.md) §OQ.

- **Gaya angka kartu KPI dan kontras teks di titik atas gradien tombol utama:** OQ-126 (`../09-open-items.md#oq-126`).
- **Penyeragaman teks Data Table:** keadaan sekarang memakai dua gaya kalimat tanpa hasil ("… tidak ditemukan. Periksa ejaan kata kunci." di pasien, riwayat, dan kontrol; "Tidak ada … yang cocok. Periksa kata kunci." di halaman lain), dua gaya label/placeholder cari (label bersebutan objek + placeholder tanpa kata "Cari", atau label "Cari" + placeholder berawalan "Cari …"), dan nama aksesibel paginasi yang belum satu pola. Dokumen ini mencatat keadaan kode apa adanya; OQ baru (lihat laporan, usulan penyeragaman).
- **Label bahasa Indonesia dan ukuran tombol tutup toast:** tombol tutup bawaan Sonner (`closeButton`, `resources/js/components/ui/sonner.tsx:15`) belum diberi label Indonesia; OQ baru.
- **Usulan jeda baris (pemotongan dua baris) untuk teks panjang:** OQ baru (komponen: [04-components/03-tables-lists.md](04-components/03-tables-lists.md) §Teks panjang).
- **Kriteria WCAG 2.2:** [06-accessibility.md](06-accessibility.md) §Hal terbuka.

## 19. Keputusan & alasan

- D-430 — satu kutipan lengkap teks netral ("Jika nomor terdaftar, kode dikirim lewat WhatsApp.") dipakai di dokumen, karena itu teks aplikasi dan versi pendek membuka dua tafsir.
- D-431 — istilah baku untuk pasien adalah "Kode OTP"; alasan user: "Selalu gunakan Kode OTP (kuncinya ada di kata OTP) karena itu sudah menjadi bahasa yang dipahami oleh user". Panduan bahasa yang diubah; layar dan test tetap.
- D-433 — judul tab mengikuti `APP_NAME` (sesuai kode); cadangan nama "Laravel" yang ganda dihapus di pekerjaan kode terpisah, karena nama klinik harus satu sumber.
- D-437 — kedua tombol "Cari" di walk-in dicatat sesuai kode; cari otomatis tabel dan cari manual walk-in berlaku di tempat masing-masing, agar tombol akun tidak dihapus oleh pembacaan "satu-satunya tombol".
- D-438 — larangan frasa "Pilih tanggal" hanya untuk tombol filter tanggal halaman daftar; label deretan tanggal pendaftaran dicatat di domain pendaftaran, karena itu grup pilihan sesi, bukan filter daftar.
- D-448 — label tombol panel probing ("Sebelumnya"/"Gigi NN") dicatat di domain odontogram, dan larangan "Sebelumnya" pada tabel tidak berlaku di sana, karena aksinya antar gigi, bukan paginasi.
- D-458 — teks galat kalender sebaris yang berlaku ("Data belum dapat dimuat" / "Belum diperbarui sejak …") ditulis, karena pembaca membutuhkan teks yang tampil sekarang.
- D-468 — (8.3) format bulan pendek dipindah ke `format-date.ts` di pekerjaan kode terpisah dengan tampilan tetap; (8.5) "Unduh" untuk berkas yang ada dan "Ekspor" untuk hasil yang dibuat sistem, karena keduanya pengalaman berbeda; (8.6) sumber ditautkan per topik dengan titik acuan terbaru.
- D-421 — keadaan kosong umumnya tanpa ilustrasi, dengan pengecualian animasi Data Table (D-305), karena keputusan animasi dan kodenya sudah sejalan.
- D-420 — primitif paginasi kit yang tidak punya pemakai dan test khususnya dicopot di pekerjaan terpisah setelah cakupan diverifikasi, agar teks paginasi lama tidak terbawa ke tabel baru.
- D-422 — varian dan ekspor kit yang terbukti tak terpakai (termasuk `SidebarRail` bernama aksesibel "Toggle sidebar") dicopot di pekerjaan terpisah; varian bawaan Badge tetap.
- D-444 — tanpa izin atau peran = 403 dan di luar lingkup = 404 sebagai aturan umum aplikasi, sesuai pola Policy yang ada dan praktik OWASP.
- D-495 — simpan klinis yang tertimpa ditolak dengan pesan "Catatan sudah diubah orang lain, muat ulang"; teks final ikut dokumen ini saat tiket.
- D-498 — geser sesi ditolak bila membuat pasien terdaftar bentrok; pesan menyebut nama pasien dan janji yang bentrok.
- D-500 — pada pindah jadwal pendaftaran asal tidak dihitung bentrok; teks pesan penolakan ikut dokumen ini saat tiket.
- D-501 — simpan sesi atau jadwal ditolak bila asisten yang ditugaskan beririsan di cabang lain; teks ikut dokumen ini saat tiket.
- D-505 — permintaan izin edit ganda ditolak dengan "Permintaan Anda masih menunggu jawaban dokter".
- D-509 — Panggil ditolak bila pasien sedang diperiksa di sesi lain, dengan pesan yang menyebut cabangnya.
- D-473 — (12.14) toolbar dua baris, cari otomatis, dan pengecualian walk-in dipertahankan sesuai aplikasi; (12.20) label bahasa dan ukuran tombol tutup toast, gaya angka KPI, jeda baris teks panjang, dan penyeragaman teks Data Table dicatat sebagai hal terbuka, karena belum diputuskan.
- D-113 — pesan validasi dirakit dari kalimat dasar, label atribut, dan parameter FormRequest; alasan tidak tertulis di sumber, pola ini mencatat yang sudah berlaku.
- D-46 — teks tombol ikon sidebar: "Ciutkan menu"/"Lebarkan menu" di desktop dan "Buka menu" di ponsel, dengan nama aksesibel dan tooltip yang sama; alasan tidak tertulis di sumber.
- D-160 — waktu notifikasi relatif untuk hari ini dan kemarin, format tanggal + jam untuk yang lebih lama, di zona klinik; alasan tidak tertulis di sumber.
- D-220, D-225, DL-59 — petunjuk satu kalimat di kolom alasan teks bebas, karena identitas dapat terketik di alasan yang tampil di audit log.
- D-245, D-251 — teks halaman galat 403/404/500/503 dan 419 berbahasa Indonesia, netral, tanpa detail teknis, satu tombol "Kembali ke Beranda"; D-251 butir 2 menetapkan teks 419 (keputusan user).
- D-282 — nomor HP tampil selalu dalam bentuk lokal berkelompok di semua layar, sedangkan yang disimpan tetap `62…`.
- D-194 — arahan MED-12 di detail kunjungan pasien berupa satu alert tanpa tombol; prosedur formal menunggu OQ-10.
- D-392 — kalimat kosong yang diakhiri nama pasien tidak menggandakan titik bila nama sudah berakhir titik.
- D-288 — teks jumlah daftar berkata benda dihapus; rentang paginasi dan jumlah terpilih yang tetap.
- D-304, D-331 — paginasi tanpa nomor halaman (ikon « ‹ › » dan "Halaman x dari y"), rentang di kiri baris bawah, "Baris per halaman" di baris atas.
- D-287, D-291 — kolom cari otomatis tanpa tombol "Cari"; filter berlabel di pemicu "{label}: {nilai}".
- D-292 — pemilih tanggal dengan pilihan cepat dan teks "Tanggal: {nilai}".
- PRD §7.3 — status internal boleh berbeda dari label UI selama label produk terpenuhi; alasan tidak tertulis di sumber.
- PRD §12.2 — petugas menyarankan pasien segera masuk dan mengganti password di klinik; risiko password awal bersama diterima klinik (D-413).
