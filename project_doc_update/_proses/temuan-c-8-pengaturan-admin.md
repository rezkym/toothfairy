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

### T-C075 — Batas atas 65535 juga dipakai untuk isian menit (toleransi terlambat dan durasi sesi), belum tercatat dan belum punya keputusan
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §3.4 `doctors` (baris 94: `late_after_minutes`, "Validasi ≥ 1") dan §4.1 `practice_schedules` (baris 216: `session_duration_minutes`, "≥ 1 [PRD SCHED-13]"); `project_doc/01-prd.md` §6.3 SCHED-13 (baris 422: "nilai tervalidasi (bilangan positif)") dan §4.3 (baris 221, toleransi satu nilai per dokter). Tidak satu pun dokumen ini menyebut batas atas untuk kedua isian.
- Bukti kode: `app/Http/Requests/Staff/UpdateDoctorLateToleranceRequest.php:21` dan `app/Http/Requests/Staff/CompleteAssignmentOnboardingRequest.php:27` (`late_after_minutes`: `integer`, `min:1`, `max:65535`); `app/Http/Requests/Staff/SavePracticeScheduleRequest.php:34` dan `app/Http/Requests/Staff/CompleteAssignmentOnboardingRequest.php:36` (`session_duration_minutes`: `integer`, `min:1`, `max:65535`); kolom `database/migrations/2026_11_08_052239_create_doctors_table.php:16` (`unsignedSmallInteger`, nullable) dan `database/migrations/2026_11_09_070000_create_practice_schedules_table.php:18` (`unsignedSmallInteger`). Pesan galat memakai nama isian "toleransi keterlambatan" dan "durasi sesi" (`lang/id/validation.php:266`, `:262`, `:255`); tidak ada pesan khusus yang menyebut angka 65535 untuk menit (berbeda dengan kuota di `lang/id/system-settings.php:13`). Batas lain yang terbukti hanya: jam selesai harus setelah jam mulai (`SavePracticeScheduleRequest.php:55–57`) dan `GenerateSessions.php:63–66` berhenti membuat sesi bila satu sesi melewati jam selesai, sehingga durasi lebih panjang dari blok jadwal menghasilkan nol sesi tanpa galat.
- Jenis: dokumen-tidak-lengkap (sama dengan T-C056: dokumen tidak menyebut batas atas, kode memakai batas tipe kolom; tidak ada pertentangan dengan dokumen).
- Uraian: dua isian menit memakai aturan `min:1` dan `max:65535`, angka yang sama dengan batas tipe kolom. Dokumen skema hanya menulis "≥ 1" dan PRD hanya menulis "bilangan positif". Saudara T-C056 (D-466 hanya mengatur kuota); batas menit belum diputuskan. Contoh awam: 65.535 menit kira-kira 45 hari, tidak masuk akal sebagai toleransi terlambat maupun durasi satu sesi, sehingga salah ketik seperti 9999 menit tersimpan tanpa galat. Khusus durasi sesi, nilai yang melebihi blok jadwal tidak ditolak dan hanya membuat jadwal tidak menghasilkan sesi.
- Opsi: (a) Tulis 1 sampai 65535 sebagai batas teknis mengikuti tipe kolom di dokumen tujuan. (b) User menetapkan batas bisnis untuk toleransi terlambat dan durasi sesi (angka dari user), lalu kode diubah di pekerjaan terpisah. (c) Biarkan.
- Rekomendasi: (b), perbaikan akar yang patuh aturan proyek (batas bisnis tertulis, bukan pengecualian). Alasan: searah dengan D-466 untuk kuota, dan angka teknis tanpa makna bisnis membiarkan salah ketik tersimpan. Angka batas ditetapkan user.
- Dampak bila dibiarkan: pembaca menulis validasi berbeda dari kode, dan toleransi atau durasi yang tidak masuk akal bisa tersimpan (toleransi sangat besar menunda penandaan terlambat; durasi sangat besar membuat jadwal tidak menghasilkan sesi).
- Asal & tujuan: permintaan A (msg_eeb60312334b, butir 4; hasil sesi Bagian 7–12 "Di luar cakupan" 1) → `domains/03-schedule-sessions/data.md` (milik B; toleransi terlambat ditempatkan di domain 03 menurut T-C069/D-471).
- Status: Menunggu user
