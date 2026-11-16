# M10 — Fase 2: perbaikan lanjutan (microtask)

Sumber: keputusan user D-237 (16 Nov 2026) atas temuan M9 tahap 1 ([`../serah-terima/01-laporan-hasil-test.md`](../serah-terima/01-laporan-hasil-test.md) §8). Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- M10 hanya berisi pekerjaan yang sudah disetujui user. Tidak ada fitur di luar keputusan tercatat.
- Microtask M10 ditulis setelah penyelarasan dokumen dengan kode (D-237 butir 6) selesai. Pekerjaan yang sudah disetujui user:
  - K-02 "Ganti nomor HP" akun nonaktif oleh Superadmin (D-237 butir 2);
  - K-04 tombol "Cabut undangan" untuk dokter (D-237 butir 4);
  - batas percobaan kode undangan asisten (D-238 butir 1);
  - tinggi tombol dan kolom isian 44px di ponsel (D-238 butir 3).
- Audit log untuk dokter dan asisten, halaman galat, dan alert ubah jadwal pindah ke M11 ([`m11-fase-2-lanjutan.md`](m11-fase-2-lanjutan.md), D-239).
- Sisa M9 (T9.2–T9.5) dikerjakan setelah semua fitur rampung (D-237 butir 7).
- **T10.0 (kerapian kode, D-240) dikerjakan lebih dulu**, sebelum microtask M10 lainnya. Refactor tanpa mengubah perilaku dan tanpa mengubah harapan test lama.

**Status pelaksanaan:** T10.0 selesai (MT-T10.0-01, MT-T10.0-02, MT-T10.0-03 selesai). Pekerjaan M10 lainnya, M11, dan sisa M9 belum dikerjakan.

## Menunggu diskusi dengan user

Butir berikut belum dikerjakan dan belum punya microtask. Rinciannya ada di [`../10-decision-log.md`](../10-decision-log.md) §4.

| OQ | Topik |
|---|---|
| OQ-25 | K-01 pintasan antrean/detail pendaftaran → halaman kunjungan |
| OQ-26 | K-03 rombak penuh odontogram (tindakan per gigi) |
| OQ-27 | Peran Admin berbasis cabang; siapa saja yang boleh mencabut undangan asisten |
| OQ-28 | K-05 halaman awal Admin / akun tanpa role |
| OQ-29 | K-06 pemberitahuan bila OTP gagal terkirim |
| OQ-30 | K-07 akun pasien sekaligus staf saat mengunduh lampiran |
| OQ-31 | K-08 audit tambah/ubah cabang |
| OQ-32 | Persiapan go-live |
| OQ-33 | Bukti TDD lama dan sisa kode starter kit |

---

### MT-T10.0-01 — Kerapian kode backend (refactor tanpa ubah perilaku)

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 2; `06-code-style.md` A3, B2, B3, B4, B13
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) Bagian A–B; [`03-system-design.md`](../03-system-design.md) bagian walk-in, antrean, notifikasi; [`08-testing.md`](../08-testing.md) §0–§3
- **Pekerjaan:**
  1. Pindahkan transaksi + kunci dari `app/Http/Controllers/Staff/WalkInController.php` (pembuatan pendaftaran walk-in) dan `app/Http/Controllers/Staff/QueueController.php` (panggil pasien berikutnya) ke Action (KataKerja+Objek). Controller hanya memanggil Action.
  2. `app/Http/Controllers/NotificationController.php`: logika tandai dibaca/tandai semua dibaca dipindah ke Action kecil, dengan route model binding bila tidak mengubah respons (404 tetap 404).
  3. `app/Notifications/ManualPasswordResetIssued.php`: konversi zona lewat ClinicClock, bukan `setTimezone(config(...))`. Teks dan nilai keluaran sama persis.
  4. Ganti nama `app/Actions/Admin/DoctorHasUnfinishedAppointments.php` (nama diganti MT-T10.0-01) menjadi nama kata kerja (mis. `CheckDoctorHasUnfinishedAppointments`) beserta semua pemakainya.
  5. `config/auth.php`: hapus broker reset password email lama (`password_reset_tokens`) **hanya bila** terbukti tidak dipakai Fortify/aplikasi; bila dipakai, biarkan dan laporkan.
  6. `tests/Feature/Access/IdorTest.php`: hapus `withoutVite()` yang tidak perlu (3 tempat) tanpa mengubah harapan test.
- **File boleh diubah/dibuat:** file di butir 1–6, Action baru di `app/Actions/**`, test Unit/Feature baru untuk Action baru, dokumen yang menyebut nama kelas/alur yang berubah (`03`, `05`, `06`, `08`)
- **Bergantung pada:** D-240
- **Bukti selesai:** semua test lama hijau tanpa perubahan harapan; F2 penuh hijau; dokumen yang menyebut nama lama diperbarui.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti di `08-testing.md` §4 MT-T10.0-01.

### MT-T10.0-02 — Kerapian kode tampilan (refactor tanpa ubah perilaku)

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 2; `06-code-style.md` A2, C1, C4, C6
- **Baca dulu:** [`06-code-style.md`](../06-code-style.md) Bagian C; [`DESIGN.md`](../../DESIGN.md); [`design/04-components.md`](../design/04-components.md)
- **Pekerjaan:**
  1. `resources/js/components/sessions/session-options.ts` dan `resources/js/components/queue/queue-options.ts`: format tanggal tampilan memakai `resources/js/lib/format-date.ts` (tambah fungsi helper bila perlu). Teks keluaran sama persis.
  2. Hapus `useCallback`/`useMemo` yang tidak diperlukan di `resources/js/hooks/use-initials.tsx` dan `resources/js/components/visits-history/patient-visit-odontogram.tsx`.
  3. `resources/js/pages/staff/walk-in/create.tsx`: perbaiki dependensi hook agar `eslint-disable` tidak perlu; bila memang perlu, tulis alasannya di komentar.
  4. Hapus komentar usang "menunggu T4.9-02" di `resources/js/components/booking/booking-summary-sheet.tsx`.
  5. `resources/js/components/ui/card.tsx`: samakan default dengan dokumen **hanya bila** semua pemakaian sudah menimpa nilai yang sama (tanpa perubahan tampilan). Bila tidak, biarkan dan laporkan.
- **File boleh diubah/dibuat:** file di butir 1–5, `lib/format-date.ts`, test Vitest terkait (tambah kasus helper bila perlu, tanpa mengubah harapan lama), dokumen yang terdampak
- **Bergantung pada:** MT-T10.0-01
- **Bukti selesai:** Vitest, Browser test, dan F2 penuh hijau tanpa perubahan harapan; tampilan 390/768/1440 tidak berubah.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti di `08-testing.md` §4 MT-T10.0-02.

### MT-T10.0-03 — Periksa ulang dan selaraskan project_doc setelah T10.0

- **Tiket induk:** T10.0
- **Requirement / TC:** D-240 butir 1–2
- **Baca dulu:** D-237, D-240; laporan MT-T10.0-01/02
- **Pekerjaan:**
  1. Telusuri seluruh `project_doc/**` dan `DESIGN.md`: rujukan ke nama kelas/fungsi/alur yang berubah di MT-T10.0-01/02.
  2. Hapus/beri catatan janji `prefers-reduced-motion` dan token gerak di `design/02-design-tokens.md` §10 dan `design/07-ux-writing-accessibility.md` §5 (D-240 butir 1).
  3. Catat pengecualian yang sudah diputuskan di `06-code-style.md`: `lib/json-post.ts` (C3; D-83, D-204, D-205), `style` variabel CSS `--condition-color` (C2; D-228), contoh B4 (`RescheduleAppointment`, D-131) dan B5 (`authorize()` boleh `Response`).
- **File boleh diubah/dibuat:** `project_doc/**` (kecuali entri D-xx lama), `DESIGN.md` bila ada butir
- **Bergantung pada:** MT-T10.0-02
- **Bukti selesai:** tidak ada rujukan nama lama di `project_doc/`; tabel markdown utuh.
- **Blokir:** Siap
- **Status pelaksanaan:** selesai; bukti: commit dokumen `docs(status): selaraskan indeks dan status T10.0 (MT-T10.0-03)` dan laporan `storage/logs/orca/sync/trace-T10.0-03.md`.

