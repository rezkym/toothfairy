# Catatan jalur I (T13.9) — M13 [D-243, D-267, D-271]

Diisi **hanya** oleh worker jalur I. Branch jalur: `feature/m13-i` (dari `staging` `2e53d1a`); folder `feature-m12b`, DB `toothfairy_poli_gigi_wt_m12b`, port 8021 (tidak dipakai: pengukuran lewat Pest Browser yang menjalankan servernya sendiri). Sumber: D-271 (4) kotak centang disembunyikan di halaman tanpa aksi massal, D-271 (5) target sentuh, OQ-50, OQ-53. Jawaban orchestrator atas `ask` 1 (`msg_ea900b6eee4a`): rencana disetujui (Q1 = A `min-h-11 md:min-h-6`, Q2 `md:min-h-6`, Q3 perluas pengukuran + satu pengecualian, Q4 hack lebar delegasi dibiarkan, Q5 izin mengubah `design/07` §2b, `design/03` §6, `DESIGN.md`, `11-glossary`).

## Pengukuran awal (sebelum perubahan)

Probe Pest Browser sementara (`tests/Browser/ZProbeM13iTest.php`, **tidak di-commit**, dihapus; hasil JSON di `storage/logs/orca/m13-m12b/probe-*.json`), data 2–3 baris per halaman, lebar 390/768/1440. Semua halaman tanpa scroll horizontal. Elemen terlihat di bawah 44px (390) atau 40px (≥768), selain kotak pilih (area sentuh label 44/40, elemen `<button role="checkbox">` 16×16):

| Lebar | Temuan |
|---|---|
| 390 | **Satu** kontrol: tautan nama pasien `patient-name-link-{id}` (Pasien) **24px**. Di luar tabel: tab status "Menunggu"/"Selesai" (Permintaan perubahan) 40px — tercatat `[TERBUKA]` di `design/03`, bukan tautan nama baris, tidak diubah |
| 768 / 1440 | Tautan nama pasien **20px** (bukan 24px seperti tertulis di catatan jalur G dan D-271 (5): `Button` link `text-sm`, tanpa `min-h`); `RowOpenButton` (`view-change-request-*`, `view-approval-*`, `view-delegation-request-*`) 24px (`md:min-h-6`; di 768 nama yang patah baris sudah ≥40); tombol aksi baris ukuran `sm` (Cabut, Batalkan, Detail, Lihat, Ubah) 32px (`h-8`, dikecualikan aturan lama, `design/04` §1) |
| 390 (lain) | `RowOpenButton` 44px (`min-h-11`), `ExpandableText` "Tampilkan selengkapnya" 44/40, "Urutkan menurut" 44px — tidak perlu diubah. **`row-open-button.tsx` tidak disentuh** |

## MT-T13.9-01 — Kotak pilih disembunyikan

- **Branch:** `feat/t13-9-01-sembunyikan-kotak-pilih` (dari `feature/m13-i`); commit test `6c0eff3`, commit kode `d35141e`; merge `3dbbcc5`.
- **Kode:** `selectable: false` (dan `getRowLabel` dibuang, tipenya `never`) pada sepuluh pemanggil `useDataTable`: `patient-table`, `change-request-table`, `session-table`, `assistant-table`, `invite-table`, `delegation-table`, `delegation-request-table`, `assistant-delegation-table`, `my-delegation-request-list`, `audit-log-table`. Komponen Data Table tidak diubah: `select = null` sudah mematikan kolom pilih, ringkasan "n dari m baris dipilih" (ada di dalam `{select && …}` di `data-table.tsx`), dan kelas `SELECTABLE_ROW_CLASS`. Satu kelas grid yang hanya ada demi kotak pilih: `audit-log-table.tsx` `ROW_CLASS` `grid-cols-[auto_minmax(0,1fr)_auto_auto]` → `grid-cols-[auto_minmax(0,1fr)_auto]`; halaman lain memakai grid bawaan `ui/table`. Impor/variabel tak terpakai dibuang (`sessionLabel` di `session-table`, `usePage`/`auditLogLabel`/`clinicTimezone` di `audit-log-table`; `sessionLabel` tetap dipakai kolom Ubah). `pages/**` tidak berubah selain satu komentar di `pages/admin/audit-log.tsx`.
- **Merah (TDD):** `storage/logs/orca/m13-m12b/mt01-red-vitest.log` — `Test Files 9 failed | 8 passed (17); Tests 17 failed | 131 passed (148)`; `mt01-red-browser.log` — `tests 16, passed 10, failed 6` (`AuditLogDataTableFlowTest` 2, `StaffPatientIndexTest` 1, `StaffSessionAssistantDelegationTableTest` 4 — empat kasus sesi/asisten/delegasi dokter/delegasi asisten). **Dua harapan audit log terlewat dari daftar merah** (kepala kolom 6 dan kelas grid `…_auto_auto]`): saya baru melihatnya setelah kode diubah (2 gagal); harapannya turun langsung dari D-271 (4) (kolom pilih tiada: 6 → 5 kolom, 4 → 3 kolom grid), bukan dari perilaku kode; harapan lain di berkas itu tidak diubah.
- **Hijau:** Vitest sempit (patients, pages/staff, change-requests, sessions, assistants, delegations, admin, pages/admin) 53 berkas 388 test; Browser 11 berkas (`AuditLogDataTableFlowTest`, `StaffSessionAssistantDelegationTableTest`, `StaffPatientIndexTest`, `AuditLogFlowTest`, `AssistantInviteFlowTest`, `StaffChangeRequestsIndexTest`, `StaffDelegationsIndexTest`, `AssistantDelegationsIndexTest`, `ControlSizeCleanupTest`, `AdminAuditLogFlowTest`, `SessionManagementFlowTest`) 137 test, 2255 assertion (`mt01-green-browser.log`).
- **Test lama berubah (lama → baru + D-271 (4), D-267 b):** lihat tabel di `08-testing.md` blok "T13.9". Ringkas: kasus "pilih baris/ringkasan/pilihan bertahan" → "tanpa kotak pilih dan tanpa ringkasan"; helper judul kolom tak menyaring kolom pilih; audit log 6 → 5 kepala kolom dan 4 → 3 kolom grid; `StaffPatientIndexTest` "alur keyboard saja" tiga perhentian Tab tambahan → satu ("Urutkan Pasien"); `tbody button:not([role="checkbox"])` → `tbody button` (tiga berkas); `ControlSizeCleanupTest` audit log: `assertPresent('[data-slot="checkbox"]')` → baris tabel. Harapan perilaku lain (isi sel, urut, `aria-sort`, paginasi, tanpa scroll horizontal, fokus) tidak dilonggarkan.

## MT-T13.9-02 — Target sentuh

- **Branch:** `fix/t13-9-02-target-sentuh`; commit test `eaeee3c`, commit kode `016bbd4`; merge `e80859c`.
- **Kode (satu berkas):** `patient-table.tsx` `PatientNameCell` (`Button asChild` berisi `Link`): `min-h-11` (44px di ponsel) dan `md:min-h-6` (24px mulai 768px) ditambahkan; teks tidak berubah (tetap `text-base font-semibold` di ponsel, `md:text-sm md:font-medium`). Tinggi tautan 20 → 24 di ≥768 (**koreksi atas kalimat "tetap 24px"** di D-271 (5) menjadi "diperbaiki ke 24px"; orchestrator memperbarui keputusan).
- **`ControlSizeCleanupTest`:** (1) `CONTROL_HEIGHTS` kini juga mengukur `[data-slot="select-trigger"]` ("Urutkan menurut", hanya terlihat di ponsel) dan area sentuh kotak pilih di dalam tabel (label induk `[data-slot="checkbox"]`); (2) kasus Pasien, walk-in, dan Persetujuan diberi dua pendaftaran menunggu persetujuan (`controlSizeRows()`) sehingga baris Data Table terukur; (3) satu pengecualian baru di ≥768px: tautan nama baris lewat konstanta `ROW_NAME_LINK_SELECTOR` (`patient-name-link-*`, `view-approval-*`) dengan komentar D-271 (5). Tombol urut judul kolom dan tombol aksi baris `sm` (`h-8`, 32px) tetap dikecualikan aturan lama (bukan pelonggaran baru). Harapan 44 (ponsel)/40 (≥768) tidak dilonggarkan. Terbukti benar-benar 44/40: area sentuh kotak pilih di Persetujuan (`size-11 md:size-10`) dan "Urutkan menurut" lulus tanpa mengubah `components/data-table`.
- **Merah:** Vitest `patient-table` `1 failed, 15 passed` (kelas `min-h-11`/`md:min-h-6` belum ada); Browser `ControlSizeCleanupTest` `4 passed, 1 failed`: `/staff/patients lebar 390 — Failed asserting that 24 is identical to 44` (`mt02-red-controlsize.log`). Percobaan pertama salah memilih kotak pilih di luar tabel (halaman walk-in) sehingga `closest('label')` null: diperbaiki dengan membatasi ke `table [data-slot="checkbox"]` sebelum merah dicatat.
- **Hijau:** Vitest `patients` + `pages/staff/patients` 70 test; Browser `ControlSizeCleanupTest` 5/5 dan `StaffPatientIndexTest` (11 test, 272 assertion) (`mt02-green-browser.log`).
- **Ukuran sesudah (probe ulang, 390/768/1440, semua tujuh halaman):** tidak ada kontrol terlihat di bawah 44 (390) kecuali tab status Permintaan perubahan (40px, di luar lingkup); di ≥768px hanya tautan nama baris (24px, pengecualian), `RowOpenButton` (24px, pengecualian) dan tombol aksi `sm` 32px. Tautan nama pasien di 390px: tinggi 44, bagian bawahnya tepat di atas baris No. RM (`overlap: false`, `probe-patients-overlap.json`); cincin fokus tautan = `DESIGN_FOCUS_RING`. Tanpa scroll horizontal di 390/768/1440 pada ketujuh halaman. Potret: `tests/Browser/Screenshots/m13i-{patients,change-requests,sessions,assistants,delegations-doctor,delegations-assistant,audit-log}-{390,768,1440}.png` (di-ignore git; disalin ke `storage/logs/orca/m13-m12b/shots/`).
- **Lebar 768 tanpa kolom pilih:** tabel delegasi (dua tabel) dan semua halaman lain tanpa overflow (`scrollWidth ≤ innerWidth`). Hack lebar jalur E (`SORT_HEAD` judul kolom membungkus, chip Field membungkus) **dibiarkan** (jawaban Q4); usulan pembersihan di bawah.

## Kebutuhan perubahan dokumen

Dikerjakan jalur I (branch `docs/t13-9-03-dokumen-kotak-pilih-target-sentuh`): `design/04` §7.1 dan §7.1a (kotak pilih hanya Persetujuan dan Antrean, area klik nama pasien), `design/06` (enam baris: sesi, pasien, permintaan perubahan, asisten, delegasi, audit log), `design/07` §2b (tabel `getRowLabel` tinggal Persetujuan dan Antrean) dan §5 (baris pilih baris dan baris baru "Tautan nama baris tabel 2.5.5 / 2.5.8"), `design/03` §6, `DESIGN.md`, `11-glossary` ("Tabel data", "Pilih baris", "Nama baris"), `08-testing.md` (blok T13.9, koreksi temuan G).

Untuk orchestrator (bukan milik jalur I):

- `10-decision-log.md` D-271 (5): "tautan nama baris tetap 24px" → **"diperbaiki ke 24px"** (tautan nama pasien terukur 20px di ≥768px; `md:min-h-6`). OQ-48b/OQ-50 sudah terjawab D-271; baris OQ-50 di decision log tidak diubah.
- `design/04` §7.1a: kalimat `[TERBUKA OQ-48b, OQ-50]` ("Kotak centang belum punya aksi") dan "Kolom pilih memakan 56px…" kini hanya berlaku untuk Persetujuan dan Antrean; jalur H menuliskan aksi massalnya (saya tidak menyentuh bagian itu selain awal butir "Pilih baris").
- `design/07` bagian aksi massal dan teks konfirmasi: milik jalur H.
- `09-implementation-plan.md`: T13.9 menunggu status "Selesai" (tidak saya ubah).

## [VERIFIKASI]

- Elemen `<button role="checkbox">` 16×16 tidak diukur (kotak visual kecil sengaja, `design/07` §5); yang diukur area sentuh label induk (44/40), lulus di Persetujuan.
- Komponen `components/data-table/**` (milik H) tidak diubah dan tidak dibaca ulang setelah H berjalan paralel; `ControlSizeCleanupTest` kasus Persetujuan bergantung pada tabel Persetujuan versi `staging` `2e53d1a`. Bila H mengubah tampilan baris Persetujuan (aksi massal), ukurannya diukur ulang saat penggabungan.
- Tab status Permintaan perubahan (`change-request-status-tabs`) 40px di 390px: **usulan**, tidak dikodekan (file di luar kepemilikan jalur I, sudah `[TERBUKA]` di `design/03`).

## Usulan (tidak dikodekan)

- Setelah kotak pilih hilang, hack lebar 768px jalur E dapat dihapus bila terbukti tak perlu: `SORT_HEAD` di `delegation-column-meta.ts` dan chip `Field` membungkus (`rounded-lg whitespace-normal`, `delegation-cells.tsx`) — butuh pengukuran 768px khusus.
- Tab status Permintaan perubahan setinggi 44px di ponsel (sekarang 40px).
- Tombol urut judul kolom (`size="sm"`, 32px di ≥768px) tidak diukur 40px oleh `ControlSizeCleanupTest` karena aturan lama `h-8`; menaikkannya = mengubah `data-table-column-header.tsx` (komponen jalur H).

## F2

Dijalankan 23 Nov 2026 di `feature/m13-i` setelah `staging` (`22f1784`, jalur J) digabung; semua hijau:

- Pint `--test`: lulus; PHPStan `--memory-limit=1G`: tanpa galat.
- Pest paralel (`Unit,Feature,Browser`, database jalur): 6075 test, 52851 assertion, semua lulus.
- Pest Concurrency serial (`phpunit.xml` asli): 7 test, 440 assertion, lulus.
- `vp check`: 589 berkas terformat, tanpa peringatan lint; `types:check`: lulus; Vitest: 206 berkas, 1576 test lulus.
- Test sempit sebelum F2: Vitest tujuh halaman 53 berkas 389 test; Browser 12 berkas lulus (`ControlSizeCleanupTest` 5/5).
- Potret 390/768/1440 tujuh halaman: `storage/logs/orca/m13-m12b/shots/` (21 berkas; folder jalur memakai akhiran `m12b`).
