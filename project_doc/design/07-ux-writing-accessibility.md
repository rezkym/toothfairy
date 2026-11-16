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
| Tidak berizin (403) | Netral, tanpa detail | "Anda tidak memiliki akses ke halaman ini." (belum diterapkan: halaman 403 sekarang bawaan Laravel; lihat `03` §8; tercatat OQ-35) |

- Pesan validasi Laravel memakai `lang/id/validation.php` (tiket T0.3).
- Nama atribut field ditulis dalam bahasa Indonesia ("nomor HP", bukan "phone").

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
