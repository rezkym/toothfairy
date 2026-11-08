# Design 06 — Kebutuhan per Halaman

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diperbarui D-36 (7 November 2026) |
| Cakupan | **Semua** halaman di pohon `03-system-design.md` §2.3 |
| Cara baca | Isi fungsional halaman **tidak** disalin dari PRD; kolom "Tujuan" merujuk ID PRD. Halaman ini hanya menetapkan **komposisi tampilan** memakai pola di `03-layout-navigation.md` dan komponen di `04-components.md` |

Aturan untuk setiap halaman (tidak diulang di tabel):

- satu `h1` berupa kata benda (`03-layout-navigation.md` §5);
- **maksimal satu tombol utama**;
- state memuat/kosong/galat mengikuti `04-components.md` §10;
- status selalu berupa badge berteks (`04-components.md` §5);
- tanggal dan jam dalam zona cabang (`07-ux-writing-accessibility.md` §3);
- versi ponsel tanpa scroll horizontal halaman.

Format setiap entri:

| Kolom | Isi |
|---|---|
| **Tujuan** | ID PRD yang dilayani halaman |
| **Komposisi** | Susunan blok dari atas ke bawah |
| **Aksi utama** | Satu tombol utama |
| **Kosong / catatan** | Teks state kosong, aturan khusus |
| **Ponsel** | Perbedaan di layar <768px (bila ada) |

## 1. Auth & persetujuan (kerangka auth)

Kerangka: kartu putih 440px di tengah layar mint, logo + nama klinik di atas kartu, `h1` 20–24px di dalam kartu. Rincian [D-47]:

- Latar layar `--background` (mint); blok merek + kartu di tengah layar (horizontal dan vertikal); gutter layar 16px di semua lebar.
- Merek di atas kartu, rata tengah: teks "Poli Gigi" 16px/600 + "Klinik Dr. Edrizal Anis" 12px/500 `--muted-foreground` [D-46], berupa link ke beranda, **tanpa ikon/logo gambar** sampai user memberi file logo. Jarak merek → kartu 24px.
- Kartu: `--card`, lebar maksimal 440px (ponsel: selebar layar dikurangi gutter), radius `--radius-card` 16px (`rounded-2xl`), border 1px `--border`, **tanpa bayangan**; padding 20px (ponsel <768px 16px).
- Di dalam kartu: `h1` 24px (ponsel <768px 20px)/600 + deskripsi 14px `--muted-foreground`, rata tengah; jarak ke isi form 24px.
- Implementasi: `resources/js/layouts/auth/auth-card-layout.tsx`, dipakai `resources/js/layouts/auth-layout.tsx` untuk semua halaman `auth/*` (MT-T0.9-07). Layout kit `auth-simple-layout` dan `auth-split-layout` tidak dipakai lagi tetapi belum dihapus.

| Halaman | Tujuan | Komposisi | Aksi utama | Kosong / catatan |
|---|---|---|---|---|
| `auth/login` | AUTH-02, AUTH-03 | Field Nomor HP, Password; link "Lupa password?" di kanan label password; link "Belum punya akun? Daftar" di bawah | Masuk | Gagal login: alert danger di atas field, pesan netral "Nomor HP atau password salah" (tidak membocorkan nomor terdaftar). Terkunci rate limit: alert warning dengan sisa waktu. Teks [D-61]: h1 "Masuk", deskripsi "Masukkan nomor HP dan password Anda.", tombol "Masuk", link "Belum punya akun? Daftar"; tanpa kotak "Ingat saya"; link "Lupa password?" menunggu halaman OTP (MT-T7.3-03) |
| `auth/register` | AUTH-01, AUTH-04, AUTH-15 | Nama lengkap, Nomor HP, Password, Ulangi password, kotak centang persetujuan (teks pendek + link "Baca selengkapnya" membuka dialog teks persetujuan aktif) | Daftar akun | Tanpa layar OTP [PRD AUTH-04]. Tombol nonaktif sampai centang persetujuan, dengan teks bantuan. Teks [D-59]: h1 "Daftar akun", deskripsi "Isi data berikut untuk membuat akun pasien."; label centang PRD §12.7; bantuan "Centang persetujuan di atas untuk melanjutkan."; dialog = judul teks + "Versi {n}" + tombol "Kembali"; link "Sudah punya akun? Masuk" |
| `auth/forgot-password` | AUTH-10, §5.7 | Field Nomor HP; teks "Kode dikirim lewat WhatsApp" | Kirim kode | Setelah kirim: pesan netral "Jika nomor terdaftar, kode dikirim" [`03-system-design.md` §5.6]. Di bawah tombol: link "Punya kode reset dari klinik?" → `auth/reset-code` [D-36]. Service WhatsApp mati: alert warning "Pengiriman kode sedang bermasalah. Hubungi asisten klinik." [PRD OPS-08] |
| `auth/verify-otp` | §5.7 | Teks "Kode dikirim ke 0812••••7890"; input OTP 6 digit (`04-components.md` §2.1); hitung mundur "Kirim ulang dalam 0:59"; sisa percobaan | Verifikasi | Kode salah: pesan di bawah field + sisa percobaan. Terkunci/kedaluwarsa: alert danger + tombol "Minta kode baru" |
| `auth/reset-code` [D-36] | AUTH-14, §12.2 (reset manual, D-24) | Teks "Masukkan kode reset yang diberikan petugas klinik."; field Nomor HP; field Kode reset (8 karakter, huruf besar otomatis, `tabular-nums`); teks bantuan "Kode berlaku 15 menit dan hanya bisa dipakai sekali." | Lanjutkan | Gagal: pesan netral di bawah field "Kode tidak valid atau sudah tidak berlaku. Minta kode baru ke petugas klinik." (tidak membedakan nomor/kode/kedaluwarsa). Terkunci rate limit: alert warning dengan sisa waktu. Berhasil → `auth/reset-password` |
| `auth/reset-password` | §5.7, D-36 | Password baru, Ulangi password; aturan password di teks bantuan | Simpan password | Dipakai dua alur: setelah OTP (`auth/verify-otp`) dan setelah kode reset manual (`auth/reset-code`). Sukses → login, toast success |
| `auth/change-temporary-password` | AUTH-07, §12.2 | Alert info: "Akun Anda memakai password sementara. Buat password baru untuk melanjutkan."; Password baru, Ulangi | Simpan dan lanjutkan | Tanpa menu/navigasi lain; hanya link "Keluar" [`03-layout-navigation.md` §8]. Teks [D-63]: h1 "Buat password baru", tanpa deskripsi, label "Password baru" / "Ulangi password"; "Keluar" = tombol POST bergaya link, di dalam kartu setelah form |
| `auth/accept-consent` | AUTH-15, OPS-09 | Judul teks persetujuan + versi + tanggal berlaku; teks dalam wadah bergulir `max-w-prose` 16px; centang "Saya telah membaca dan menyetujui" | Setuju dan lanjutkan | Bila versi baru: alert info "Teks persetujuan diperbarui pada …". Kontrak backend D-64 di `03-system-design.md` §2.2; tanggal berlaku tidak ditampilkan bila `published_at = null`. Teks halaman: D-65 |

## 2. Publik

| Halaman | Tujuan | Komposisi | Aksi utama | Kosong / catatan |
|---|---|---|---|---|
| `public/schedule` | §11.1 Beranda/jadwal, DL-43 | Kerangka publik; `h1` "Jadwal dokter"; pemilih cabang + `session-picker` (strip tanggal, chip dokter, kartu sesi) **tanpa** panel kanan; sisa kuota ter-poll | "Masuk untuk mendaftar" (ke login, lalu kembali ke booking dengan sesi terpilih) | Tidak menampilkan data pasien. Kosong: "Belum ada sesi pada tanggal ini." |

## 3. Portal pasien

| Halaman | Tujuan | Komposisi | Aksi utama | Kosong / catatan | Ponsel |
|---|---|---|---|---|---|
| `patient/dashboard` (Beranda) | §11.1 Dashboard pasien, BOOK-06, BOOK-19, QUEUE-11 | (1) Sapaan nama pemilik akun tanpa emoji. (2) **Kartu "Antrean hari ini"** bila ada booking hari ini: latar `--brand-pink-soft`, "Nomor Anda **7**" + "Sedang dilayani **4**" (32px/700, ter-poll 2 dtk, indikator kesegaran), nama pasien, status. (3) "Pendaftaran mendatang" seluruh anggota keluarga: daftar baris (nama pasien **selalu disebut**, dokter, tanggal, badge status), **semua** pendaftaran mendatang ditampilkan, urut tanggal, tanpa link "Lihat semua" (tidak ada halaman daftar pendaftaran pasien) [D-36]. (4) Kartu "Kontrol berikutnya" | Daftar ke dokter | Kosong: "Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean." Antrean tidak menampilkan identitas pasien lain [PRD §11.5] | Kartu antrean paling atas |
| `patient/booking/create` | BOOK-01..05, BOOK-14 | `05-booking-flow.md` varian pasien | Daftar | — | `05-booking-flow.md` §7 |
| `patient/appointments/show` | §11.1 Detail booking, BOOK-08..10 | Header objek: "Pendaftaran BK-…" + badge status + angka kanan "Nomor antrean" (atau "—" saat menunggu persetujuan); kartu info (pasien, dokter, cabang, sesi); blok antrean ter-poll bila hari ini; alasan penolakan/pembatalan bila ada (alert); riwayat status (daftar baris dari `appointment_events`) | Sesuai status: "Ubah jadwal" (registered, sebelum cutoff) — aksi lain sekunder: "Batalkan pendaftaran" / "Tarik pendaftaran" (outline merah + dialog) | Lewat cutoff: tombol batal **tidak tampil**, diganti teks "Batas pembatalan sudah lewat (60 menit sebelum sesi). Hubungi petugas." | Tombol menempel di bawah |
| `patient/family-members/index` | §5.1A, AUTH-16, AUTH-18 | Daftar baris anggota: avatar inisial, nama, hubungan, No. RM (badge neutral), tanggal lahir bila ada; menu baris "Lengkapi identitas" (form di sheet) | Tambah anggota | Hubungan memakai label `FamilyRelationship`. Kosong (hanya diri sendiri): kalimat "Tambahkan anggota keluarga agar bisa didaftarkan dari akun ini." | — |
| `patient/visits/index` (Riwayat) | §11.1 Riwayat kunjungan, MED-07 | Tab tautan `Kunjungan \| Kontrol` (`03-layout-navigation.md` §3); filter anggota keluarga (chip); daftar baris: tanggal, pasien, dokter, cabang | — | Kosong: "Belum ada riwayat kunjungan." | — |
| `patient/visits/show` | MED-07, MED-12, FILE-05, ODONTO-07 | Header objek: tanggal kunjungan + dokter; alert info "Untuk informasi medis lengkap, silakan minta ke petugas klinik." [PRD MED-12, T6.11, D-36]; kartu per field yang **ditandai terlihat pasien** (default: Ringkasan pemeriksaan, Rekomendasi perawatan); **odontogram** (chart hanya-baca) tampil hanya bila ditandai terlihat [PRD ODONTO-07, D-36]; lampiran yang terlihat (daftar baris + tombol unduh); kontrol berikutnya | — | Field tersembunyi (termasuk odontogram yang tidak ditandai terlihat) **tidak** disebut sama sekali. Teks alert MED-12 masih draf; prosedur formal menunggu [TERBUKA OQ-10] | — |
| `patient/follow-ups/index` | §11.1 Tindak lanjut | Tab tautan `Kunjungan \| Kontrol` (tab "Kunjungan" ditambahkan di T6.9 saat `patient/visits/index` dibuat [D-36]); daftar baris: tanggal kontrol, pasien, rekomendasi singkat, badge `FollowUpStatus` | Daftar ke dokter (untuk kontrol terdekat) | Kosong: "Belum ada jadwal kontrol." | — |

Kebutuhan PRD §11.1 "Notifikasi" (daftar pesan dalam aplikasi, ditandai telah dibaca) dipenuhi oleh **panel lonceng** di top bar untuk semua role, bukan halaman tersendiri [D-19] — spesifikasi `04-components.md` §8.3.

## 4. Petugas (asisten & dokter)

| Halaman | Tujuan | Komposisi | Aksi utama | Kosong / catatan |
|---|---|---|---|---|
| `staff/dashboard` | REPORT-01, BOOK-17, §11.2 Dokter/cabang tugas | (1) Alert warning bila ada pendaftaran menunggu untuk sesi hari ini/berjalan: "5 pendaftaran menunggu untuk sesi hari ini" + "Tinjau" [PRD BOOK-17]. (2) **Kartu angka** 4 kolom: Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai hari ini. (3) "Sesi hari ini": daftar baris per sesi (dokter, cabang, jam, terisi/kapasitas, nomor dilayani, badge sesi) + aksi "Buka antrean". (4) "Dokter & cabang yang Anda tangani": daftar baris dokter + cabang (chip) — untuk dokter berisi cabang praktiknya [PRD §11.2] | Buka antrean (sesi terdekat) | Tanpa sesi hari ini: "Tidak ada sesi hari ini." + link "Lihat jadwal" |
| `staff/approvals/index` | BOOK-14, BOOK-16, BOOK-17 | Filter (dokter, cabang, tanggal); grup "Sesi hari ini/berjalan" di atas (alert warning kecil per grup); tabel: pasien + No. RM, sumber, sesi, diajukan, badge; klik baris → **sheet** detail (pasien, sesi, sisa kuota, riwayat) | Per baris: "Setujui" (outline sm); di sheet: "Setujui" (utama) + "Tolak" (outline merah → dialog alasan) | Kosong: "Tidak ada pendaftaran yang menunggu persetujuan." Setujui → toast success menyebut nomor antrean. Sheet detail memuat tautan "Lihat detail" ke `staff/appointments/show` [D-28] |
| `staff/appointments/show` (detail pendaftaran petugas) [D-28] | BOOK-10, §11.2 | Header objek: "Pendaftaran BK-…" + badge status + angka kanan "Nomor antrean" (atau "—" saat menunggu persetujuan); kartu info (pasien + No. RM, dokter, cabang, sesi, sumber); alasan penolakan/pembatalan bila ada (alert); riwayat status (daftar baris dari `appointment_events`). Dibuka dari baris antrean (`staff/queue/show`) dan persetujuan (`staff/approvals/index`); tidak ada di menu sidebar | "Batalkan pendaftaran" (outline merah → dialog **alasan wajib**) [PRD BOOK-10, `03-system-design.md` §5.2]; "Ubah jadwal" (sekunder → halaman booking mode ubah jadwal, `05-booking-flow.md` §6) [D-35] | Tombol batal hanya tampil untuk status yang boleh dibatalkan petugas (`03-system-design.md` §5.3). Pembatalan petugas tidak terikat cutoff 60 menit. Tombol "Ubah jadwal" mengikuti aturan reschedule petugas (`03-system-design.md` §5.2, T4.7) |
| `staff/walk-in/create` | §5.2, BOOK-18 | `05-booking-flow.md` varian petugas | Daftarkan pasien | — |
| `staff/queue/show` | QUEUE-01..12 | Header objek: sesi (dokter · cabang · jam) + angka kanan "Sedang dilayani **4**" + pemilih sesi (bila > 1 hari ini); kartu angka kecil: Terdaftar, Menunggu, Terlambat, Selesai; **tabel antrean** (`04-components.md` §7.3) ter-poll 2 dtk + indikator kesegaran; tombol sekunder "Atur urutan" | **Panggil berikutnya** (nonaktif bila masih ada `in_service`, dengan alasan) [DL-36] | Kosong: "Belum ada pasien terdaftar di sesi ini." Polling tidak memindah fokus/scroll [PRD §11.5]. Menu baris memuat "Lihat detail" → `staff/appointments/show` [D-28] |
| `staff/schedules/index` | SCHED-01..07, §11.3 Praktik saya | Tab: `Jadwal rutin \| Pengecualian \| Toleransi keterlambatan`; jadwal rutin: tabel hari, jam, cabang, kuota default; pengecualian: daftar baris tanggal + alasan | Tambah jadwal | Perubahan yang memengaruhi sesi berpendaftar → alert warning "Sesi yang sudah punya pendaftar tidak diubah otomatis" [`03-system-design.md` §6] |
| `staff/sessions/index` | SCHED-08..12 | Filter tanggal/dokter/cabang; tabel: tanggal, jam, dokter, cabang, terisi/kapasitas (`tabular-nums`), badge sesi; baris "terdampak" diberi badge warning | Buat sesi manual | Ubah kuota di sheet; kuota < pendaftar aktif → error di bawah field [PRD SCHED-09] |
| `staff/patients/index` | §11.2 Catatan | Kolom cari (nama, HP, No. RM, NIK) di atas tabel; tabel: nama + No. RM, akun (nomor HP pemilik), kunjungan terakhir | — (halaman pencarian) | Belum mencari: kalimat "Cari pasien dengan nama, nomor HP, No. RM, atau NIK." Tidak ditemukan: kalimat + link "Daftarkan walk-in" |
| `staff/patients/show` | §11.2 Catatan & lampiran, §5.1A | Header objek pasien (PNG P7): nama, badge No. RM, meta (umur, jenis kelamin, akun keluarga); **tab pill**: `Ringkasan \| Kunjungan \| Lampiran \| Kontrol` (tanpa tab Odontogram — odontogram dilihat di `staff/visits/show` [D-36]; tab Kunjungan diisi T6.9, Lampiran T6.7, Kontrol T6.8); Ringkasan = kartu info identitas (2 kolom); menu "Lainnya": Ubah identitas (form di sheet, diaudit [PRD AUTH-18, D-28]), Pindahkan ke akun lain (dialog), Tautkan ke akun, Reset password (dialog dengan isian wajib "Cara verifikasi" + "Alasan"; hanya untuk pasien yang punya akun) [D-24] → setelah dibuat, dialog menampilkan **kode reset sekali** (24px `tabular-nums`, tombol "Salin") + "Berlaku 15 menit, sekali pakai. Serahkan langsung ke pemilik akun." + "Kode hanya ditampilkan sekali" [D-36] | Daftarkan ke sesi (ke walk-in dengan pasien terisi) | Identitas opsional kosong = "—" |
| `staff/visits/show` | MED-01..12, ODONTO, FILE, §11.3 Kunjungan & Visibilitas | Header objek kunjungan (pasien, dokter, tanggal) + tombol sekunder "Cetak PDF" di kanan header (ringkasan kunjungan + odontogram, internal, dicatat audit) [PRD ODONTO-09, T6.10, D-36]; tab: `Pemeriksaan \| Odontogram \| Lampiran \| Kontrol \| Visibilitas`; Pemeriksaan = form field medis per kartu, tiap field berlabel "Terlihat pasien"/"Tersembunyi"; catatan internal diberi latar `--muted` + label "Catatan internal — tidak pernah terlihat pasien"; riwayat dari dokter lain di daftar baris [PRD ACCESS-12] | Dokter/delegasi: "Simpan". Asisten tanpa delegasi: "Ajukan perubahan" + alert info "Perubahan perlu persetujuan dokter" | Konflik versi → alert danger [PRD §7.4]. Tab Visibilitas [D-25, D-36]: switch per field termasuk **"Odontogram"** (default tersembunyi [PRD ODONTO-07]; bukan untuk `internal_note`) aktif hanya untuk dokter kunjungan atau asisten dengan delegasi "Boleh mengatur apa yang dilihat pasien". Asisten tanpa izin melihat switch hanya-baca + alert info "Anda belum punya izin mengatur apa yang dilihat pasien." + tombol sekunder **"Minta izin ke dokter"** → sheet permintaan delegasi (`staff/delegations/index`) dengan dokter + cabang kunjungan ini dan centang "Boleh mengatur apa yang dilihat pasien" sudah terisi [D-32, D-36]; switch per lampiran mengikuti permission `medical-files.manage` (tidak berubah) |
| `staff/change-requests/index` | MED-03..05, §11.3 Approval klinis | Filter status (tab tautan `Menunggu \| Selesai`); tabel: pasien, field, pengaju, waktu, badge; detail di sheet: **perbandingan sebelum/sesudah** dua kolom (lama `--danger-soft`, baru `--success-soft`, dengan label teks "Sebelum"/"Sesudah"), alasan | Dokter: "Setujui" (di sheet) + "Tolak" (outline merah → dialog) | Asisten melihat pengajuannya sendiri beserta alasan penolakan |
| `staff/assistants/index` | §4.3, §11.3 Undangan asisten | Tabel asisten: nama, cabang, badge `AssignmentStatus`, sejak; seksi "Undangan": daftar baris kode (tersamar), cabang, badge `InviteStatus`, kedaluwarsa | Buat undangan → dialog: pilihan **masa berlaku** 1–30 hari (bawaan 7 hari) [D-23] → setelah dibuat, dialog menampilkan **kode sekali** (24px `tabular-nums`, tombol "Salin") + peringatan "Kode hanya ditampilkan sekali" dan "Kode hanya untuk satu asisten" [DL-37, D-23] | Cabut = dialog konfirmasi menyebut nama asisten |
| `staff/onboarding/show` | §4.3, §11.2 Onboarding | Kerangka onboarding (`03-layout-navigation.md` §8); langkah bernomor **sebagai daftar berurutan** (`<ol>`): (1) masukkan kode undangan, (2) toleransi keterlambatan dokter, (3) jadwal praktik; status tiap langkah dengan ikon + teks | Selesaikan onboarding | Tidak bisa dilewati [PRD §11.2] |
| `staff/delegations/index` | §4.4, §11.3 Delegasi, D-32 | **Dokter:** seksi "Permintaan" di atas (bila ada yang menunggu): daftar baris asisten, field diminta (chip neutral), cabang, berlaku sampai, centang visibilitas, alasan, badge `DelegationRequestStatus`; detail di sheet dengan "Setujui" + "Tolak" (outline merah → dialog catatan). Lalu tabel delegasi: asisten, field yang didelegasikan (chip neutral), cabang, berlaku sampai, badge. **Asisten:** tabel delegasi miliknya + daftar permintaannya (status, catatan penolakan) | Dokter: Beri delegasi (form di sheet: asisten, field checklist tanpa Catatan internal [D-36], centang "Boleh mengatur apa yang dilihat pasien" [D-25], cabang, berlaku sampai — wajib [D-38]). Asisten: **Minta izin edit** (form di sheet: dokter + cabang dari assignment aktif, field checklist (tanpa Catatan internal; boleh kosong bila centang izin tampilan dipilih), berlaku sampai **wajib** [D-38], centang "Boleh mengatur apa yang dilihat pasien", alasan wajib) [D-32, D-36] | Cabut = dialog (dokter). Dokter menyetujui isi permintaan **apa adanya**, tidak mengubahnya [D-32]. |
| `staff/reports/index` | REPORT-01..10 | Bar filter satu baris: periode (`Hari \| Minggu \| Bulan` segmented) + rentang tanggal + cabang + dokter + status + sumber; kartu angka (Terdaftar, Selesai, Dibatalkan, Terlambat, Tidak Hadir, Pasien baru, Kunjungan ulang); tabel per dokter/cabang (angka rata kanan); bila ada grafik: satu warna `--primary`, tanpa gradasi (skill dataviz saat implementasi) | Ekspor (menu: PDF, Excel (XLSX), CSV) | Data tindakan kosong: "Tidak ada data" [PRD REPORT-07]. Angka ekspor = angka layar |

## 5. Admin & Superadmin

| Halaman | Tujuan | Komposisi | Aksi utama | Kosong / catatan |
|---|---|---|---|---|
| `admin/users` | §11.4, ACCESS | Cari + filter role; tabel: nama, nomor HP, role (chip), badge `AccountStatus`, login terakhir | Tambah pengguna | Nonaktifkan = dialog. Menu baris "Reset password" untuk **semua akun** (dialog dengan isian wajib "Cara verifikasi" + "Alasan") [D-24] → dialog kode reset sekali tampil, sama seperti `staff/patients/show` [D-36] |
| `admin/branches` | SCHED | Tabel cabang: nama, alamat, zona waktu | Tambah cabang | — |
| `admin/doctors` | SCHED, §4.3 | Tabel dokter: nama, cabang (chip), toleransi keterlambatan, jumlah asisten | Tambah dokter | — |
| `admin/settings` | §11.4 Konfigurasi | Halaman pengaturan: baris label (judul + deskripsi abu, kiri) + panel field (kanan) per seksi [TASTE §8.2]; satu tombol Simpan per seksi | Simpan (per seksi) | Hanya parameter aman yang terdaftar di `system_settings` |
| `admin/tooth-conditions` | ODONTO-02, D-12 | Tabel 15 kondisi: kode (abu kecil), label, simbol, warna (kotak 16px + nilai teks), aktif; ubah di sheet | Tambah kondisi | Simbol/warna kosong = teks "Belum diatur" (bukan kosong) [D-12] |
| `admin/consent-texts` | OPS-09 | Daftar versi: versi, tanggal, badge "Aktif"/neutral; editor teks di halaman detail; **pratinjau** teks seperti yang dilihat pasien | Simpan sebagai versi baru → lalu "Aktifkan" (dialog: "Semua pengguna akan diminta menyetujui ulang") | Satu versi aktif [PRD OPS-09] |
| `admin/audit-log` | §12.5 | Filter (jenis log, pengguna, rentang); tabel: waktu, pengguna, aksi, objek; detail sebelum/sesudah di sheet | — | Isi klinis tetap butuh izin eksplisit [PRD §11.4] |
| `admin/whatsapp` | OPS-02, OPS-04 | Kartu status koneksi: badge `WhatsappConnectionState` (Terhubung/Terputus/Perlu pairing, glossary §5), nomor pengirim, terakhir aktif; bila perlu pairing: gambar QR (dari service, paket `qrcode` [D-36]) + langkah; tabel pengiriman terakhir dengan badge `WhatsappDeliveryState` | Pairing ulang (bila status menuntut) | Tanpa isi OTP dan nomor penuh di layar [07-security] |

Catatan PRD §11.4:

- **Role & permission** (tiket T8.3) dikelola dari `admin/users`: role tampil sebagai chip dan diubah di sheet. Pohon halaman tidak memuat halaman role terpisah. Bila T8.3 ternyata membutuhkannya, tambahkan ke `03-system-design.md` §2.3 dan file ini lewat usulan baru, jangan diam-diam.

## 6. Pengaturan akun (bawaan kit, diubah)

| Halaman | Tujuan | Komposisi | Aksi utama | Catatan |
|---|---|---|---|---|
| `settings/profile` | AUTH-05, AUTH-14 | Nama; Nomor HP (hanya-baca + tombol "Ubah nomor HP" → konfirmasi password [PRD AUTH-14]) | Simpan | Tanpa email, tanpa hapus akun [TRD §3]. Teks halaman: D-67 |
| `settings/security` (nama halaman kit) | AUTH-05 | Password saat ini, Password baru, Ulangi | Simpan password | Teks halaman: D-67 |
| ~~`settings/appearance`~~ | — | **Dihapus** [D-17] | — | — |
