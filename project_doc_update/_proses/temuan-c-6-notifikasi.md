# Temuan C — 6. Notifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk notifikasi dalam aplikasi (domain 09), untuk diputuskan user |
| Sumber kebenaran | `app/Notifications/`, `app/Http/Resources/NotificationResource.php`, `resources/js/components/notifications/` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 6. Notifikasi

### T-C052 — Tujuan tautan notifikasi permintaan delegasi kini memuat parameter tab
- Dokumen lama & bagian: `project_doc/03-system-design.md` §9 (baris 1994, keputusan D-173) dan baris 415–416 (kontrak halaman delegasi); `project_doc/10-decision-log.md` §1 D-333 (baris 365).
- Bukti kode: `app/Http/Resources/NotificationResource.php:90–97`, `tests/Feature/Notifications/MarkNotificationReadTest.php:226–233` dan `resources/js/components/delegations/delegations-layout.tsx:34,46,73`.
- Jenis: dokumen-usang.
- Uraian: dokumen menulis tautan notifikasi permintaan delegasi sebagai `staff.delegations.index` (`/staff/delegations`). Kode menambahkan `tab=permintaan`, sehingga tautan membuka tab Permintaan; test mengharapkan `/staff/delegations?tab=permintaan` dan komponen tata letak membaca parameter itu. Tautan tetap hanya diberikan bila pengguna lolos `viewAny` pada Policy delegasi.
- Opsi: (a) Tulis di dokumen notifikasi bahwa notifikasi permintaan delegasi membuka tab Permintaan. (b) Biarkan, karena parameter tab adalah rincian tampilan.
- Rekomendasi: (a), supaya tautan notifikasi, test dan dokumen sama.
- Dampak bila dibiarkan: kecil; pembaca dan test dapat berbeda pendapat soal bentuk tautan.
- Asal & tujuan: P5-05 → `domains/09-notifications/backend.md` (tautan per jenis notifikasi). Tab delegasi sendiri milik B: `domains/06-clinical-records/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) notifikasi permintaan delegasi membuka /staff/delegations?tab=permintaan, hanya untuk yang lolos viewAny; D-460)
