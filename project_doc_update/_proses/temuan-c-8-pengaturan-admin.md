# Temuan C — 8. Pengaturan admin

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk pengaturan sistem dan teks persetujuan berversi (domain 11), untuk diputuskan user |
| Sumber kebenaran | `app/Http/Requests/Admin/`, `app/Actions/Admin/`, `app/Actions/Consents/`, `database/seeders/` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 8. Pengaturan admin

### T-C055 — Seed teks persetujuan versi 1 langsung aktif dan masih berisi tempat kosong, tetapi dokumen menyebutnya draf
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.9 (baris 562, 566) dan `project_doc/01-prd.md` OQ-18 (baris 1374) serta §12.7 (baris 1140).
- Bukti kode: `database/seeders/ConsentTextSeeder.php:13,28,30` (`firstOrCreate` versi 1, `is_active` bernilai true, butir kontak memuat "[alamat klinik]" dan "[nomor kontak klinik]") dan `database/seeders/DatabaseSeeder.php:14–20` (seeder ini dipanggil tanpa pembatasan lingkungan, termasuk production).
- Jenis: dokumen-tidak-lengkap.
- Uraian: dokumen menyebut `published_by_user_id` bernilai null untuk "seed draf" dan seed versi 1 sebagai draf PRD §12.7, sehingga terkesan tidak aktif. Kode membuat versi 1 langsung aktif di semua lingkungan, dan teksnya masih memuat dua tempat kosong untuk alamat dan kontak klinik. Pasien di lingkungan mana pun dapat diminta menyetujui teks itu sampai Superadmin menerbitkan versi baru. OQ-18 menyatakan teks resmi diganti Superadmin lewat aplikasi, dengan telaah hukum sebelum data nyata.
- Opsi: (a) Tulis di dokumen bahwa seed versi 1 aktif dan masih memuat tempat kosong, serta jadikan penggantian teks syarat sebelum data nyata. (b) Ubah seeder agar versi 1 nonaktif atau terbatas pada lingkungan non-production, di tiket terpisah. (c) Isi tempat kosong dengan data klinik lewat keputusan user.
- Rekomendasi: (a) sekarang, lalu (b) atau (c) sebelum data nyata, karena teks dengan tempat kosong tidak layak tampil sebagai persetujuan resmi.
- Dampak bila dibiarkan: pembaca mengira persetujuan aktif hanya dibuat manual, dan pasien dapat menyetujui teks yang belum lengkap.
- Asal & tujuan: P5-04 → `domains/11-admin-settings/data.md` (seeder). Persetujuan saat daftar milik B: `domains/01-auth-account/spec.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): tulis keadaan sebenarnya, teks persetujuan versi 1 aktif di semua lingkungan dengan tempat kosong alamat dan nomor kontak klinik; penggantian teks menjadi syarat sebelum data nyata, caranya diputuskan sebelum data nyata; D-465)

### T-C056 — Batas atas 65535 pada semua masukan kuota belum tercatat dan tidak punya keputusan
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.1, §4.3 dan §4.12 (baris 217, 247, 659); `project_doc/01-prd.md` §6.3 SCHED-07 (baris 416).
- Bukti kode: `app/Http/Requests/Admin/UpdateSystemSettingRequest.php:24`, `app/Http/Requests/Staff/UpdateSessionRequest.php:24`, `app/Http/Requests/Staff/StoreManualSessionRequest.php:27`, `app/Http/Requests/Staff/SavePracticeScheduleRequest.php:35`, `app/Http/Requests/Staff/CompleteAssignmentOnboardingRequest.php:37`, `lang/id/system-settings.php:13` dan `database/migrations/2026_11_09_070002_create_appointment_sessions_table.php:18` (kolom `unsignedSmallInteger`).
- Jenis: dokumen-tidak-lengkap.
- Uraian: lima masukan kuota (kuota default pengaturan, sesi manual, ubah sesi, jadwal praktik, onboarding) memakai aturan `min:1` dan `max:65535`; pesan galat menyebut "maksimal 65535". Angka itu sama dengan batas tipe kolom. Dokumen skema menulis "integer ≥ 1" dan PRD tidak menyebut batas atas; dokumen testing hanya menyebut batas 1 dan 65535 sebagai kasus uji pengaturan. Tidak ada keputusan yang menetapkan batas bisnis kuota per sesi.
- Opsi: (a) Tulis 1 sampai 65535 sebagai batas teknis mengikuti tipe kolom di semua dokumen tujuan. (b) User menetapkan batas bisnis yang lebih masuk akal, lalu kode diubah di tiket terpisah. (c) Biarkan.
- Rekomendasi: (a), dan (b) bila user ingin batas yang lebih kecil, karena angka 65535 sudah berlaku seragam di kode tetapi tanpa dasar tertulis.
- Dampak bila dibiarkan: pembaca menulis validasi berbeda dari kode, dan batas tanpa dasar tetap tidak tercatat.
- Asal & tujuan: P5-03 → `domains/11-admin-settings/spec.md` (aturan `system_settings`). Kuota sesi dan jadwal milik B: `domains/03-schedule-sessions/data.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (b), bukan rekomendasi C: batas kuota maksimal 10 pasien per sesi dan bisa diubah, dalam bentuk tabel per cabang; Superadmin menetapkan bawaan, menerapkan ke semua atau satu cabang, dan melihat kuota serta perubahan semua cabang; Admin cabang hanya mengubah cabangnya; kode diubah di pekerjaan terpisah; D-466)
