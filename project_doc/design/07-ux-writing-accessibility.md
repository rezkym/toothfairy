# Design 07 — Teks UI & Aksesibilitas

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | `[PRD §11.5]`, `[D-01]`, karakter produk di `SOUL.md` bagian B, WCAG 2.1 AA, `[DL-52]` |

## 1. Suara dan nada

Pengguna: pasien segala usia (termasuk lansia dan orang tua yang mendaftarkan anak), serta petugas klinik yang bekerja cepat.

| Prinsip | Benar | Salah |
|---|---|---|
| Kalimat pendek, satu gagasan | "Kuota sesi ini sudah penuh." | "Mohon maaf, dikarenakan kapasitas sesi yang Anda pilih telah mencapai batas maksimum, maka…" |
| Sapaan "Anda", sopan tanpa berlebihan | "Password Anda berhasil diubah." | "Selamat!! Password kamu udah ganti 🎉" |
| Tidak menyalahkan pengguna | "Nomor HP atau password salah." (pesan netral 07-security §2) | "Anda salah memasukkan password." |
| Katakan apa yang terjadi **dan** apa yang bisa dilakukan | "Sesi ini sudah penuh. Pilih sesi lain di bawah." | "Error 422." |
| Istilah dari glossary, konsisten di semua layar | "Pendaftaran", "Menunggu Persetujuan", "No. RM" | Campur "booking/appointment/reservasi" di teks UI |
| Bahasa Indonesia baku sehari-hari; istilah teknis diterjemahkan | "Kode verifikasi", "Masuk", "Keluar" | "OTP code", "Login", "Logout" (kecuali kata yang sudah umum: "password") |
| Tanpa emoji, tanpa tanda seru beruntun | "Pendaftaran terkirim." | "Pendaftaran terkirim!!! ✅" |

Istilah "booking" dipakai **di kode dan dokumen teknis**; teks UI memakai **"pendaftaran"**.

## 2. Kata baku tombol dan aksi

| Aksi | Teks tombol | Jangan |
|---|---|---|
| Mendaftar ke sesi (pasien) | Daftar | Book, Submit, Kirim |
| Mendaftarkan pasien (petugas) | Daftarkan pasien | Simpan |
| Menyimpan form | Simpan | OK, Submit |
| Menutup dialog tanpa aksi | Kembali | Batal (rancu dengan "batalkan pendaftaran"), Tidak |
| Membatalkan pendaftaran `registered` | Batalkan pendaftaran | Hapus |
| Menarik pendaftaran `pending_approval` | Tarik pendaftaran | Batal |
| Mengubah jadwal | Ubah jadwal | Reschedule |
| Persetujuan | Setujui / Tolak | Approve / Reject, Terima |
| Antrean | Check-in · Panggil · Selesai · Tandai Tidak Hadir · Pulihkan ke antrean · Atur urutan | Proses, Next |
| Masuk/keluar | Masuk · Keluar | Login, Logout, Sign in |
| Ekspor | Ekspor PDF · Ekspor Excel (XLSX) · Ekspor CSV | Download |
| Menutup sheet/toast | Dialog dan sheet: Tutup (ikon ×, teks tersembunyi "Tutup" untuk pembaca layar). Toast: tombol tutup bawaan Sonner, label masih "Close toast" (`04-components.md` §9.1 catatan). | — |
| Sidebar (tombol ikon, `aria-label` + tooltip) [D-46] | Desktop: Ciutkan menu · Lebarkan menu. Ponsel/tablet: Buka menu (judul sheet tersembunyi: "Menu") | Toggle sidebar |

Tombol berisi **kata kerja + objek** bila objeknya tidak jelas dari konteks ("Batalkan pendaftaran", bukan "Ya").

## 3. Tanggal, jam, angka [PRD §11.5, 03-system-design §2.2 `ClinicClock`]

| Data | Format | Contoh |
|---|---|---|
| Tanggal lengkap | `EEEE, d MMMM yyyy` (locale `id`) | Selasa, 10 November 2026 |
| Tanggal ringkas (tabel, strip) | `d MMM yyyy` / `EEE d` | 10 Nov 2026 / Sel 10 |
| Jam | 24 jam, pemisah titik | 08.00 |
| Rentang sesi | `HH.mm–HH.mm` + singkatan zona | 08.00–12.00 WIB |
| Waktu relatif (notifikasi, terakhir diperbarui) | Hari ini/Kemarin + jam; "Diperbarui 14.32.05" | Hari ini, 14.32 |
| Bilangan | Pemisah ribuan titik | 1.250 |
| Nomor antrean | Angka tanpa nol di depan | 7 |
| Nomor HP tampil | Dikelompokkan, mulai `0` | 0812 3456 7890 |
| Nomor HP tersamar (OTP) | 4 digit awal + 4 akhir | 0812••••7890 |

- Semua tanggal/jam dikonversi ke **zona cabang** (`branch_timezone` dari Resource [06-code-style B9]).
- Saat ubah jadwal dan cutoff, selalu tampilkan **tanggal lengkap + jam + zona** [PRD §11.5].
- Fungsi format dikumpulkan di `resources/js/lib/format-date.ts` (sudah direncanakan di `03-system-design.md` §2.3). Tidak ada format tanggal manual di komponen.

## 4. Pola pesan

| Jenis | Pola | Contoh |
|---|---|---|
| Validasi field | Apa yang salah + bentuk yang benar | "Nomor HP tidak valid. Contoh: 0812 3456 7890." |
| Aturan bisnis (422) | Fakta + jalan keluar | "Siti Aminah sudah terdaftar di sesi ini. Pilih sesi lain." |
| Sukses (toast) | Objek + hasil, sebut nama pasien | "Pendaftaran Siti Aminah disetujui. Nomor antrean 7." |
| Gagal teknis | Apa yang gagal + langkah | "Gagal menyimpan. Periksa koneksi lalu coba lagi." |
| Kosong | Apa yang belum ada + (opsional) aksi | "Belum ada anggota keluarga." |
| Konfirmasi | Judul pertanyaan bernama objek + satu kalimat akibat | "Tolak pendaftaran Siti Aminah?" / "Pasien akan menerima notifikasi beserta alasannya." |
| Tidak berizin (403) | Netral, tanpa detail | "Anda tidak memiliki akses ke halaman ini." (diterapkan MT-T11.5-01 [OQ-35, D-245]: halaman `errors/show`, tabel di bawah) |

**Teks halaman galat [OQ-35, D-239, D-245, MT-T11.5-01]** (`lang/id/errors.php`; satu tombol utama "Kembali ke Beranda"; netral, tanpa detail teknis; kalimat 404 sama untuk rute tak ada dan lingkup/IDOR):

| Status | Judul (h1, juga `<title>`) | Kalimat |
|---|---|---|
| 403 | Akses ditolak | Anda tidak memiliki akses ke halaman ini. |
| 404 | Halaman tidak ditemukan | Halaman yang Anda cari tidak ada atau sudah dipindahkan. |
| 419 | Halaman kedaluwarsa | Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi. |
| 500 | Terjadi kesalahan | Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi. |
| 503 | Layanan sedang tidak tersedia | Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi. |

Teks 404/500/503 ditetapkan D-245 (usulan worker, disetujui orchestrator atas penyerahan user); teks 403 dari tabel pola di atas. **Teks 419 ditetapkan D-251 butir 2** (keputusan user, MT-T11.10-02): satu tombol utama "Kembali ke Beranda" sama dengan status lain; respons JSON 419 tidak berubah.

**Teks halaman keterangan `dashboard` [OQ-28, D-241 butir 1, MT-T10.6-01, D-247]** (`lang/id/dashboard.php`; aksi: tautan outline "Pengaturan akun"):

| Kasus | Judul (h2) | Kalimat |
|---|---|---|
| Admin tanpa cabang (`no_branch`) | Belum ada cabang | Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin. |
| Akun tanpa role (`no_role`) | Belum ada peran | Akun Anda belum memiliki peran. Hubungi Superadmin. |
| Berperan tetapi tanpa izin halaman (`no_access`) | Belum ada akses | Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin. |

Kalimat `no_branch` dan `no_role` dari spesifikasi; judul semua kasus dan kalimat `no_access` = usulan disetujui orchestrator.

**Teks catatan pendaftaran asal selesai di daftar persetujuan [OQ-38, D-246 butir 1, MT-T11.4-02]:** baris tabel (teks warning kecil + ikon `aria-hidden`, di bawah No. RM): "Pendaftaran asal sudah Dibatalkan." / "Pasien tidak hadir di pendaftaran asal."; sheet detail (alert warning, tanpa `role=alert`): judul = kalimat yang sama, keterangan "Permintaan ubah jadwal ini tetap menunggu keputusan Anda. Kuota sesi ini masih terpakai sampai Anda menyetujui atau menolaknya." Status berupa teks, bukan warna saja; kontras ≥ 4,5:1 diuji.

**Teks Admin per cabang [D-242, D-244 butir 1–5, P2/P5, MT-T10.2-02..MT-T10.4-04; jalur M10]** (teks baru, dilaporkan ke user; sumber persis: `lang/id/*.php` dan komponen; kalimat dialog sudah diverifikasi sesuai perilaku nyata):
- **Sheet akses `admin/users` (Superadmin):** "Admin hanya mengelola cabang yang dipilih. Pilih minimal satu cabang."; "Cabang nonaktif tetap terkait dan tidak dapat diubah dari sini."; "{nama} (nonaktif)"; "Belum ada cabang aktif. Tambah cabang dulu."; "Pilih minimal satu cabang untuk Admin."; "Cabang hanya berlaku untuk role Admin."; "Admin tidak menerima izin tambahan. Izin Admin mengikuti paket role dan cabangnya." (juga 422 server: "Admin tidak menerima izin tambahan; izin Admin mengikuti paket role dan cabangnya."); "Admin tidak dapat digabung dengan Superadmin."; "Belum ada cabang" (chip Admin tanpa cabang).
- **`admin/users` untuk Admin cabang:** "Menampilkan akun dokter dan asisten di cabang Anda." dan (daftar kosong tanpa filter) "Belum ada dokter atau asisten di cabang Anda.".
- **`admin/branches` untuk Admin cabang:** "Zona waktu dan status cabang hanya dapat diubah Superadmin." (sheet terbatas); 422 server "Zona waktu cabang hanya dapat diubah Superadmin." dan "Status cabang hanya dapat diubah Superadmin.".
- **`admin/doctors` untuk Admin cabang:** menu "Nonaktifkan di {cabang}" / "Aktifkan kembali di {cabang}"; chip "{cabang} (nonaktif)"; dialog "Nonaktifkan praktik {dokter} di {cabang}?" — "Dokter ini tidak lagi tampil di jadwal pasien cabang ini dan tidak dibuatkan sesi baru di sana. Anda tidak dapat mengoperasikan praktik ini sampai diaktifkan lagi." (tombol "Kembali", "Nonaktifkan praktik"); "Aktifkan kembali praktik {dokter} di {cabang}?" — "Dokter ini tampil lagi di jadwal pasien cabang ini dan sesi baru diterbitkan sesuai jadwalnya." (tombol "Kembali", "Aktifkan kembali"); toast "Praktik {nama} di {cabang} dinonaktifkan." / "Praktik {nama} di {cabang} diaktifkan kembali."; galat penolakan: "Cabang {cabang} masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu." dan "Cabang {cabang} masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.".
- **`admin/audit-log` untuk Admin cabang:** "Menampilkan catatan yang berkaitan dengan cabang Anda."; label menu tetap "Audit log".
- **`admin/audit-log` untuk dokter, asisten, dan akun ganda [D-250 butir 3, MT-T11.8-02; jalur M10]** (teks baru, dilaporkan ke user; sumber persis: `components/admin/audit-log-scope-note.tsx`): `branches`: "Menampilkan catatan yang berkaitan dengan cabang Anda." (tidak berubah (MT-T10.4-04)); `practice [doctor]`: "Menampilkan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (tanpa bagian ", termasuk akses rekam medis …" bila `can_view_medical_logs` false (dokter tanpa profil): "Menampilkan riwayat perubahan praktik Anda."); `practice [assistant]`: "Menampilkan riwayat perubahan praktik dokter yang Anda bantu."; `practice [doctor, assistant]`: "Menampilkan riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `branches_practice [doctor]`: "Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `branches_practice [assistant]`: "Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik dokter yang Anda bantu."; `branches_practice [doctor, assistant]`: "Menampilkan catatan yang berkaitan dengan cabang Anda, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `all`: tanpa kalimat. Label menu tetap "Audit log".
- **Toleransi keterlambatan (P5):** "Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik." (teks bantu muted, `aria-describedby`).

**Teks sheet "Ganti nomor HP" di `admin/users` [D-237 butir 2, D-220 butir 3, D-248, MT-T10.7-02]:** judul "Ganti nomor HP {nama}"; keterangan "Nomor HP sekarang {nomor terformat}. Nomor lama akan bebas dipakai mendaftar."; label "Nomor HP baru" (contoh "Contoh: 0812 3456 7890") dan "Alasan"; petunjuk di bawah Alasan "Jangan menulis NIK, alamat, atau data medis." (terhubung `aria-describedby`; teks alasan tampil di audit log); tombol "Simpan" + "Kembali"; toast "Nomor HP {nama} berhasil diganti."; galat 422 `phone`/`reason` di bawah field (pesan server, mis. "Nomor HP tidak valid. Contoh: 0812 3456 7890.", "Nomor baru sama dengan nomor sekarang."), `account_status` = alert danger di dalam sheet ("Nomor HP hanya dapat diganti untuk akun yang nonaktif."). Keterangan nomor sekarang = usulan disetujui orchestrator.

**Teks ringkasan status WhatsApp [D-241 butir 2–3, D-246 butir 2, MT-T11.2-02/03]** (`lang/id/whatsapp.php` + komponen kartu): status besar "Sehat" / "Bermasalah"; alasan "Alasan: Terputus", "Alasan: Perlu pairing", "Alasan: Layanan tidak dapat dihubungi"; baris "Nomor pengirim" dan "Nama akun" ("tidak diketahui" bila kosong); keterangan "Tidak ada pengiriman OTP gagal dalam 24 jam terakhir." atau "{n} pengiriman OTP gagal dalam 24 jam terakhir · terakhir {d MMM yyyy, HH.mm}" (tanpa pluralisasi).

- Pesan validasi Laravel memakai `lang/id/validation.php` (tiket T0.3).
- Nama atribut field ditulis dalam bahasa Indonesia ("nomor HP", bukan "phone").

**Teks undangan asisten [D-249, MT-T10.5-02]:** tombol "Batalkan" (aria-label "Batalkan undangan {cabang}"); dialog "Batalkan undangan?" / "Undangan untuk {cabang} (berlaku sampai {tanggal jam zona}) tidak dapat dipakai lagi. Kode yang sudah Anda berikan menjadi tidak berlaku." / "Kembali" + "Batalkan undangan"; toast "Undangan asisten berhasil dicabut."; galat "Undangan ini tidak dapat dicabut."; sheet "Undangan asisten {nama tampil}" / "Undangan yang masih menunggu diterima." / "Tidak ada undangan tertunda." / "Gagal memuat undangan." + "Coba lagi" / "Tutup"; "Memuat undangan" (sr-only); batas percobaan kode "Terlalu banyak percobaan. Coba lagi dalam :seconds detik.".

## 5. Aksesibilitas — WCAG 2.1 AA (wajib)

| Kriteria | Aturan di aplikasi | Cara cek |
|---|---|---|
| Kontras teks 1.4.3 | ≥ 4.5:1 — semua pasangan di `02-design-tokens.md` sudah dihitung | Token saja; dilarang hex mentah |
| Kontras non-teks 1.4.11 | Border kontrol, cincin fokus, ikon bermakna ≥ 3:1 (`--input` 3.49, `--ring` 5.24) | Token |
| Warna bukan satu-satunya penanda 1.4.1 | Status = teks + warna; odontogram = legenda teks; error = ikon + teks | Review |
| Fokus terlihat 2.4.7 | Cincin `--ring` 2px di semua elemen interaktif; tidak ada `outline: none` tanpa pengganti | Pest Browser (tab melalui alur booking) |
| Urutan fokus 2.4.3 | Mengikuti urutan visual; dialog/sheet mengurung fokus dan mengembalikannya | Browser test |
| Keyboard 2.1.1 | Semua aksi bisa tanpa mouse, termasuk strip tanggal, kartu sesi, reorder antrean, odontogram | Browser test |
| Label 1.3.1 / 3.3.2 | Setiap input punya `<label>`; tombol ikon punya `aria-label` | Review + test |
| Pesan error 3.3.1 / 3.3.3 | Di bawah field, terhubung `aria-describedby`; fokus ke error pertama | Browser test |
| Perubahan dinamis 4.1.3 | Angka ter-poll memakai `aria-live="polite"` hanya pada nilai terpilih/penting; error memakai `role="alert"`; **polling tidak memindah fokus/scroll** [PRD §11.5] | Browser test |
| Reflow 1.4.10 | Tidak ada scroll horizontal halaman di lebar 320–390px | Browser test 390px |
| Ukuran teks 1.4.4 | Satuan `rem`; halaman tetap bisa dipakai pada zoom 200% | Manual (UAT) |
| Target sentuh (2.5.5 AAA, diadopsi sebagai aturan) | ≥ 44×44px di ponsel | Token tinggi kontrol |
| Gerak 2.3.3 | Dukungan preferensi pengurangan gerak tidak diterapkan; animasi bawaan komponen tetap [D-240] | Keputusan D-240 |
| Bahasa halaman 3.1.1 | `<html lang="id">` | Review |
| Judul halaman 2.4.2 | `<title>` = "{h1} · Poli Gigi Klinik Dr. Edrizal Anis" (komponen `Head` Inertia) | Review |

## 6. Privasi di layar (turunan PRD §11.5, 07-security)

- Portal pasien: antrean hanya menampilkan **nomor dan status agregat**, tidak pernah nama pasien lain.
- Akun keluarga: setiap kartu, baris, notifikasi, dan toast menyebut **nama pasien** yang bersangkutan.
- Password tidak pernah ditampilkan kembali; tidak ada fitur "lihat password tersimpan".
- Kode undangan asisten ditampilkan **sekali**.
- OTP tidak pernah tampil di layar admin/log.
- Field `internal_note` tidak pernah dirender di halaman pasien; label "Catatan internal" hanya di layar petugas.
