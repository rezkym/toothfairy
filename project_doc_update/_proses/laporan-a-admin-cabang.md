# Laporan: penerapan D-544, D-545, D-546

Penulis: worker PENULIS di bawah Orchestrator A. Hanya `project_doc_update/` yang diubah; kode tidak disentuh.

## Bukti baca

- `AGENTS.md` (akar): push ke `main` dilarang tanpa izin; commit hanya atas nama user tanpa trailer `Co-Authored-By` (D-22).
- `SOUL.md`: setiap improve di luar permintaan dicatat sebagai usulan, bukan dikerjakan diam-diam.
- `CLAUDE.md`: hanya berisi `@AGENTS.md`.
- `DESIGN.md` (akar): 10 aturan emas; nilai tampilan hanya dari token, menu tidak dirancang di luar dokumen.
- `_root/AGENTS.md`: rujukan D-xx hanya di bagian "Keputusan & alasan"; berkas ini tanpa header metadata (D-543).
- `kontrak-struktur.md`: header metadata wajib (Tujuan, Sumber kebenaran, Diselaraskan pada, Baca bersama); target ukuran ±50 KB; dilarang anotasi riwayat.
- Register D-544/D-545/D-546, D-440, D-466, D-481, D-497, D-519, D-520, D-538 dibaca kata per kata (D-544: "bukan catatan aktivitas, tidak ikut pembersihan otomatis, tidak dihapus permanen, hanya tunduk OQ-10").
- `kesepakatan-keterlambatan.md` §c.2 butir 1 dan 6, §c.8 butir 1, §f.5, §f.6, §i.2 ("1. Ya, sesuai rekomendasi anda") dan §i.3 ("Admin cabang boleh melakukan yang anda sebutkan kecuali membaca atau merubah rekam medis").
- `README.md` §Mencatat: OQ yang dijawab dihapus; jawaban menjadi aturan di dokumen pemilik dan baris "Keputusan & alasan".
- `09-open-items.md` "Cara memakai": nomor berikutnya sebelumnya D-544/DL-61/OQ-162; OQ-159 berisi tujuh hal (a–g) dan menyebut dua pengecualian (kuota, WhatsApp).
- Berkas terkait dibaca: 02 spec/spec-aturan-operasional/backend/ui/tests/data, 03 spec/data/backend/tests, 10 spec/spec-audit-aksi/tests, 11 spec/backend/data, 05 spec, 01-product, 03-data-model, 04-security-privacy (+keputusan), design/03-layout-navigation-sidebar. Kode di WS dicek untuk rujukan: `BranchPolicy.php:19`, `DoctorPolicy.php:21`, `UserPolicy.php:20`, `UpdateBranchRequest.php:37–42`.

## Jawaban A atas pertanyaan (dipakai)

1. Jam buka cabang ikut pola D-546 (Admin cabang hanya cabangnya).
2. Reset sandi dan nonaktif/aktif akun dokter lintas cabang tetap aturan lama (D-242); "Superadmin saja" hanya untuk data akun/identitas dokter yang dipakai cabang lain dan status dokter global.
3. Mekanisme akun asisten buatan Admin cabang tidak dirancang; celahnya dicatat di 09.
4. Nama tabel riwayat jadwal mundur disamakan ke `session_delay_histories`.

## Tabel perubahan

| Keputusan | Berkas:baris (kira-kira) | Ringkasan |
|---|---|---|
| D-544 | `domains/03-schedule-sessions/data.md` §1 (aturan tabel riwayat) | Kalimat masa simpan diganti: data domain sesi, bukan catatan aktivitas, tidak ikut pembersihan, penghapusan kelak hanya mengikuti OQ-10 |
| D-544 | `domains/03-schedule-sessions/spec.md` §4 Jadwal mundur; §7 | Kalimat riwayat disesuaikan; baris D-544 |
| D-544 | `domains/10-reports-audit/spec.md` §4.7, §7, §8; `spec-audit-aksi.md` (baris tabel jadwal mundur dihapus + catatan); `tests.md` | Riwayat bukan catatan aktivitas, tidak masuk kelompok audit dan masa simpan; judul §4.7 disesuaikan |
| D-544 | `03-data-model.md` baris indeks + §Keputusan | Kalimat kelompok masa simpan diganti; nama tabel `session_delay_histories`; baris D-544 |
| D-544 | `04-security-privacy.md` §Audit; `04-security-privacy-keputusan.md` | Satu kalimat tautan; baris D-544 |
| D-544 | `09-open-items.md` pekerjaan kode (jadwal mundur) dan register | Menyebut D-544 |
| D-545 | `domains/02-access-organization/spec.md` §4.2 (baris Jadwal mundur baru), §7 (D-520 tanpa D-440, baris D-545); `spec-aturan-operasional.md` §4.7 butir 5 | Admin cabang boleh pasang/ubah/hapus hanya di cabangnya |
| D-545 | `domains/03-schedule-sessions/spec.md` §2, §4, §7; `backend.md`; `tests.md` | Menaut ke matriks; baris D-545 |
| D-545 | `domains/05-queue/spec.md` §8 | Baris OQ-159 dihapus |
| D-546 | `domains/02-access-organization/spec.md` §4.1 butir 3, §4.2 (matriks + catatan), §4.3 butir 4, 5, 9 + keadaan aplikasi, §4.4 butir 5, §7, §8 | Hak Admin cabang (a, b, c, e, jam buka) hanya cabangnya; bukan d, f, g; aturan dokter lintas cabang; keadaan kode apa adanya |
| D-546 | `spec-aturan-operasional.md` §4.6 butir 2, 5, 6; §4.8 butir 1; §4.9 butir 1; §4.11 butir 2; §4.14 butir 2 | Aturan disesuaikan, keadaan kode dicatat |
| D-546 | `domains/02-access-organization/backend.md` §1.4, §4.5, §4.8; `ui.md` §1, §2; `tests.md` | Baris keadaan sekarang, catatan layar belum ada, baris test belum ada |
| D-546 | `09-open-items.md` | OQ-159 beserta anchor dihapus; butir pekerjaan kode Akses dan organisasi (termasuk celah tiket, jam buka); D-440 diganti; nomor berikutnya D-547, DL-61, OQ-162 |
| D-546 | `01-product.md` (bullet Admin cabang, tabel Disetujui belum diterapkan, Keputusan, Hal terbuka) | Selaras |
| D-546 | `domains/11-admin-settings/spec.md`, `backend.md`, `data.md` | Rujuk ke 02; sisa "arah belum diputuskan" dihapus |
| D-546 | `design/03-layout-navigation-sidebar.md` | Menu Admin cabang tetap keadaan kode; hak D-546 rancangan disetujui belum diterapkan; tanpa merancang menu |
| D-546 | `04-security-privacy.md`, `04-security-privacy-keputusan.md` | Model hak diperbarui; butir "Admin cabang tidak mengatur akun Admin lain"; undangan; baris OQ-159 dihapus |
| D-546 | `domains/10-reports-audit/spec.md` | Dua sisa "arah" diganti tautan ke 02 |
| D-546 | `domains/12-whatsapp-service/spec.md`, 02 §4.11, design sidebar, 11 spec | Kalimat "tidak meluas ke hal lain" diubah menjadi "khusus WhatsApp; hak lain di 02" |

## Pemeriksaan akhir

- Pemeriksa tautan + anchor seluruh `project_doc_update/` di luar `_proses/` (skrip di scratchpad `checklinks.py`, diuji dengan tautan rusak buatan): 107 berkas, 5812 tautan, **0 rusak**.
- Ukuran berkas yang diubah (terbesar): 03 spec 48.321 B, 10 spec 47.001 B, 01-product 46.436 B, 02 spec 45.651 B, 04-security-privacy 45.607 B. Semua di bawah ±50 KB; tidak ada yang dipecah. `domains/04-booking/spec.md` tidak disentuh.
- Grep sisa di luar `_proses/`: "OQ-159" 0, "oq-159" 0, "mengikuti D-440" 0, "menunggu D-440" 0, "schedule_delay_changes" 0. "D-440" tersisa hanya sebagai baris keputusan (01, 02, 09, 11, design/03).
- Rekam medis: 06-clinical-records, 07-odontogram, 04-security-privacy sudah konsisten (Admin cabang tidak membaca atau mengubah rekam medis); tidak ada yang diubah.

## Di luar cakupan

- Celah D-546 untuk tiket kode: akun asisten buatan Admin cabang belum terikat cabang sehingga tidak tampil di daftar pengguna Admin cabang (02 §4.3 butir 8), dan undangan selalu terikat satu dokter. Dicatat satu kalimat di 09; tidak dirancang.
- Test yang ada menguji keadaan sekarang (`AdminBranchOwnManagementTest`, `AdminBranchUserManagementTest`, `AssistantInviteTest`) dan harapannya berubah saat tiket; dicatat di 02 `tests.md`.
- `README-indeks-istilah.md` tidak diubah (tidak ada definisi istilah yang berubah).
- Judul §4.7 di 10 diganti agar sesuai D-544 (tidak ada tautan anchor yang memakainya).
- Tabel baris "Walk-in" dan lainnya di matriks 02 tidak diubah.

## Commit

- Dokumen: `d22335f` (`docs(update): terapkan D-544, D-545, D-546 ...`), atas nama user, tanpa trailer.
- Laporan ini di-commit terpisah setelahnya.
