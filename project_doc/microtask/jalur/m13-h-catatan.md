# Catatan jalur H (T13.8) — M13 [D-271, D-272]

Diisi **hanya** oleh worker jalur H. Branch jalur: `feature/m13-h` (dari `staging`); folder `feature-m12a`, DB `toothfairy_poli_gigi_wt_m12a`, port app 8020 / Vite 5190 (tidak dipakai: pengukuran lewat Browser test Pest, server milik plugin pada port acak). Log dan 18 potret: `storage/logs/orca/m13-h/` (di-ignore git).

## MT-T13.8-01 — Backend aksi massal

- **Dikerjakan:** dua endpoint POST `{ids}` (`staff.appointments.approve-selected`, `staff.appointments.no-show-selected`), `SelectedAppointmentsRequest` (dasar) + dua FormRequest, `ApplyToSelectedAppointments` (Action), `SelectedAppointmentsResult`, `SelectedAppointmentOutcome`, dua metode controller, teks `lang/id/{appointments,queue,validation}.php`. Kontrak: `03-system-design.md` "Aksi massal pendaftaran terpilih".
- **Keputusan yang diikuti:** D-271 (1)–(3); **D-272** (urutan `created_at`, `id` menaik; test `D-272, Q61`); Policy dan Action satu-satu dipakai per baris (transaksi per baris, audit dan notifikasi sama); id di luar lingkup = alasan sama dengan id tidak ada (`appointments.selected_not_found`); batas `ids` = `ListPagination::PER_PAGE`.
- **Bukti merah:** Pest 29 test → 29 error `Route [staff.appointments.approve-selected] not defined.` / `…no-show-selected` (`red-pest-2.log`) (log awal `red-pest-1-ringkas.log`: 13 + 10 kegagalan route belum ada, 2 `Collection::modelKeys does not exist`, dan 4 `Duplicate entry … queue_number` saat menyiapkan data test; tiga jenis terakhir dibaca sebagai galat penyiapan/helper awal, bukan harapan perilaku). **Hijau:** 29/29, 258 assertion (`final-pest.log`); Concurrency 2/2 dengan `phpunit.xml` asli (`concurrency-1.log`, DB `toothfairy_poli_gigi_testing` dibuktikan di dalam test dan skrip).
- **Tanpa N+1:** `Appointment::operableBy(...)->whereKey($ids)` satu query; test selisih query (6 id − 2 id = 4 × biaya satu Action) membuktikan lapisan massal menambah 0 query per baris.
- **Test lama berubah:** tidak ada di backend.

## MT-T13.8-02 — Tampilan

- **Dikerjakan:** `useDataTable().select.{ids,clear}` (`DataTable` tidak diubah); `useApprovalTable` dipanggil halaman Persetujuan (dua tabel, satu bilah menghitung gabungan); komponen `selected-appointments-{bar,dialog,text}`, `approval-selected-actions`, `queue-selected-actions`; `queue-table` memasang bilah. Aksi satu-satu, `data-test` lama, polling, urut/cari/paginasi, `is_priority` tidak berubah.
- **Test lama yang berubah (D-267 b; harapan perilaku sama):** `approval-data-table.test.tsx`, `approval-table-kit.test.tsx`, `approval-table.test.tsx`: `ApprovalTable` → `ApprovalTableHarness` (model tabel kini dibuat halaman, bukan tabel; dasar D-271 butir 1 tentang pilihan dua tabel Persetujuan).
- **Bukti:** Vitest merah (modul belum ada; `11 failed | 1 passed`; `select.ids` 6 gagal; `red-vitest-{1,2,3}.log`) → hijau 305/305 di 41 berkas (`final-vitest.log`). Browser `SelectedAppointmentsActionsTest` 4/4 (112 assertion; run pertama 4 gagal karena build lama belum memuat bilah, lalu hijau setelah `npm run build`; `browser-{1,2}.log`, `final-browser.log`). Potret: `potret/m13-h-{approvals,queue}-{bar,dialog,toast}-{390,768,1440}.png`; pengukuran `scrollWidth <= innerWidth`, tinggi kontrol ≥44px (<768) / ≥40px (≥768) dan fokus pasca-aksi dilakukan di dalam test.

## MT-T13.8-03 — Dokumen (dikerjakan dan di-commit pada jalur ini)

| Berkas | Perubahan |
|---|---|
| `03-system-design.md` | bagian baru "Aksi massal pendaftaran terpilih [D-271, D-272]" (route, body, izin, Action, urutan, hasil, respons, konkurensi) |
| `design/04-components.md` | §7.1a: `select.ids`/`clear`, butir "Bilah aksi pilihan [D-271]"; dua kalimat "belum ada aksi massal" di butir "Pilih baris" diganti |
| `design/06-screens.md` | baris `staff/approvals/index` dan `staff/queue/show`: aksi massal |
| `design/07-ux-writing-accessibility.md` | §2c baru: semua teks bilah, dialog, toast, alasan; aksesibilitas |
| `08-testing.md` | baris Concurrency, bagian MT-T13.8-01..03 |

## Kebutuhan perubahan dokumen di luar kepemilikan jalur H (untuk jalur G/orchestrator)

- `design/04-components.md` §7.1 butir "Checkbox per baris: … walau belum ada aksi massal [D-265 …]": kini kotak pilih hanya Persetujuan dan Antrean (D-271 butir 4, jalur I); tidak saya ubah karena tumpang tindih dengan pekerjaan jalur I.
- `11-glossary.md` baris "Pilih baris": hapus "belum ada aksi massal (OQ-48)"; tambah istilah "Aksi massal" / "Bilah aksi pilihan" (`SelectedAppointmentsBar`, `ApplyToSelectedAppointments`, `SelectedAppointmentsResult`).
- `07-security.md` §5 (baris "Urut kolom daftar"): kalimat "tidak ada aksi massal dan tidak ada data yang dikirim atau diubah" tidak benar lagi untuk Persetujuan dan Antrean; tambahkan baris kontrol: aksi massal memakai Policy per baris, id di luar lingkup = alasan sama dengan id tidak ada (TC-36), `ids` dibatasi 20.
- `10-decision-log.md`: OQ-48b, OQ-50 sudah terjawab D-271; D-272 sudah tercatat.
- `design/05`/PRD: tidak ada perubahan.

## `[VERIFIKASI]`

- Bentuk flash toast Inertia untuk aksi massal: `Inertia::flash('toast', {type, message})` (sama aksi satu-satu); terbukti Browser (toast `success` dan `warning`).
- Route dua segmen (`appointments/approve-selected`) tidak bentrok dengan `appointments/{appointment}/approve`: dibuktikan test hijau.

## Usulan / penyimpangan

- `components/appointments/approval-table-harness.tsx` adalah berkas pembantu test yang berada di folder komponen (dipakai tiga test lama agar kasusnya tidak berubah). Usulan: pindah ke folder khusus test bila proyek menyediakannya; tidak ada konvensi yang saya temukan, jadi tidak diubah.
- Pada aksi massal Antrean, tombol tidak dinonaktifkan menurut status baris terpilih (semua id dikirim, backend melewati dan melaporkan) — sesuai persetujuan orchestrator.
- Teks tombol batal dialog "Kembali" (pola dialog yang sudah ada, `design/04` §8.1), bukan "Batal" seperti kata brief.

## Hasil F2 penuh (23 Nov 2026, kunci `/tmp/toothfairy-f2.lock`, setelah `staging` terbaru termuat)

- Pint lulus; PHPStan `--memory-limit=1G` 0 error; `npm run check` 0 error (2 peringatan lama di `whatsapp-service/src/server.ts`, bukan berkas jalur H); `npm run types:check` lulus.
- Pest paralel `Unit,Feature,Browser` (konfigurasi jalur `phpunit.lane.xml`): **6.108/6.108**, 53.218 assertion. Concurrency serial dengan `phpunit.xml` asli: **9/9**, 464 assertion. Vitest: **1.605/1.605** (211 berkas). Log: `storage/logs/orca/m13-h/f2-*.log`.
- WhatsApp service tidak disentuh (tidak ada typecheck/test service).
