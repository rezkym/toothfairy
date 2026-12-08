# Laporan penulis integrasi (L-001..L-032, D-538..D-543)

Tugas `task_aa154041c6a0`. Workspace `a-integrasi`, branch `rezkym/a-integrasi`. Hanya `project_doc_update/` yang diubah.

## 1. Bukti baca

- `AGENTS.md`, `CLAUDE.md` akar workspace: commit hanya atas nama user, tanpa trailer Co-Authored-By (D-22); `CLAUDE.md` hanya mengimpor `AGENTS.md`.
- Laporan peninjau lintas dokumen (bagian 3, tabel L-001..L-032): dibaca per baris untuk setiap temuan yang dikerjakan.
- Register D-538..D-543 dari brief (dibaca kata per kata).
- `README.md` §Aturan dokumen butir 4, §Mencatat; `09-open-items.md` "Cara memakai", daftar pekerjaan kode; `_root/*.md` (AGENTS 145 baris / 14.217 B sebelum diubah).
- Setiap berkas yang diubah dibaca bagian terkaitnya sebelum diubah.

## 2. Tabel temuan

| Temuan | Status | Berkas | Ringkasan |
|---|---|---|---|
| L-001 | Selesai | design/06-accessibility.md | Frasa tautan OQ-81 dihapus. |
| L-002 | Selesai | domains/06-clinical-records/data.md | Anchor factory → `06-testing-konvensi.md#factory-dan-data-uji`. |
| L-003 | Selesai | domains/09-notifications/spec.md | "(jawaban user atas OQ-22)" → "(jawaban user)". |
| L-004 | Selesai | 33 berkas | Semua sebutan OQ-NN → `[OQ-NN](…/09-open-items.md#oq-NN)`. Semua OQ yang disebut masih terbuka di 09; tidak ada nomor yang dihapus. Duplikat dirapikan di 05-code-style, 05-code-style-react, 04-booking/spec. |
| L-005 | Selesai | 09-open-items.md + 11 berkas pemilik | Pemilik 25 OQ diselaraskan dengan dokumen yang memuatnya; baris hal terbuka ditambah di dokumen pemilik untuk OQ-40/41/43/44/46/56/58/60/70/90/91. Pemilik OQ-26 → 08-roadmap-status#yang-ditunda. |
| L-006 | Selesai | 02-architecture, 03-data-model, 04-security-privacy, 02-access-organization/spec | 26 tautan `#oq` → `#pekerjaan-kode-terpisah`. |
| L-007 | Selesai | 09, 01-product, 02/03/11 spec | OQ-137 dihapus beserta semua tautan; kuota per cabang ditulis sebagai rancangan disetujui, kode sekarang satu kuota global (D-538). |
| L-008 | Selesai | 09, 01-product, 10-reports-audit/spec | OQ-13 dihapus dari 09; rujukan diarahkan ke OQ-160. |
| L-009 | Selesai | 12-whatsapp-service/spec, 01-auth-account/spec | Baris "Kode OTP" menautkan pemilik. |
| L-010, L-011 | Selesai | 04-booking/spec | "Dokter murni" dan "Nomor antrean" menautkan pemilik. |
| L-012, L-013 | Selesai | 11-admin-settings/spec | "Masa simpan" dan "Kelompok terkunci" menautkan 10. |
| L-014 | Selesai | 12-whatsapp-service/spec | "Kontak bantuan" menautkan 11, tujuan §4.11 (usulan menulis §4.4; saya cek, bagian yang memuat definisinya §4.11). |
| L-015 | Selesai | 02 spec, 02 spec-aturan-operasional, 02 data, 01-product, 06-testing, 03 spec | Satu istilah "Toleransi pasien terlambat (pengaturan dokter)", milik 03 §6 (D-540). Heading 4.7 diganti nama, anchor diperbarui. Label UI tidak diubah. |
| L-016 | Selesai | 01-auth-account/spec §6 | Baris "Kunjungan terakhir" (dicek di `StaffPatientListResource.php`, `patient-table.tsx`). |
| L-017 | Selesai | 06-clinical-records/spec §6 | Baris "Izin tampilan". |
| L-018 | Selesai | 03 spec §6 | Baris "Sesi sejak awal hari ini (zona cabang)". |
| L-019 | Selesai | design/04-components/01-buttons-forms.md | Istilah "Pemicu Select membungkus". |
| L-020 | Selesai | 05-queue/spec | Baris "Ruang tetap (antrean)". |
| L-021 | Selesai | 03, 05, 08, 01, 09 + tests | D-541 dan D-542 (lihat bagian 3). |
| L-022 | Selesai | 05-queue/spec | Pengecualian Tandai Tidak Hadir bagi pasien tersisa ditautkan di kalimat tombol kalender. |
| L-023 | Selesai | 04-booking/spec §4.7 dan §4.13 | Pengecualian Pindah jadwal Menunggu berlaku juga di panel detail kalender. |
| L-024 | Selesai | 04 §4.6, 05, 08 spec/ui-panels/tests, 04 tests, 09 | D-539 (lihat bagian 3). |
| L-025 | Selesai | 09-open-items | Butir pekerjaan kode untuk angka tindakan "dari teks bebas, belum sah" ditambah. |
| L-026 | Selesai | 01-product | Pengantar tabel "Disetujui, belum diterapkan" dijelaskan sebagai ringkasan; daftar lengkap di 09. |
| L-027 | Selesai | README butir 4 dan §Mencatat, `_root/AGENTS.md` §1 | Rumusan lengkap di README; AGENTS meringkas dan menaut. |
| L-028 | Selesai | 04-booking/spec §4.10 | Daftar pemicu diganti tautan ke 09-notifications §4.4. |
| L-029 | Selesai | 01, 02-architecture, 04-security-privacy, checklist, 12 spec, 09 | Angka jeda OTP tidak disalin; menaut AUTH-11. |
| L-030 | Selesai | 01-product | Angka pemantauan WhatsApp (3 menit, 1 tahun) diganti rujukan ke pemilik. |
| L-031 | Selesai | README, `_root/*` | D-543 (lihat bagian 3 dan 4). |
| L-032 | Selesai | design/04/03-tables-lists, 09-notifications spec dan ui | Rujukan D-420 dan D-160 dihapus dari badan aturan; baris D-466 di 02 spec sudah hilang lewat L-007. |

| Keputusan | Status | Di mana |
|---|---|---|
| D-538 | Selesai | 11 spec §4.B.1 dan §7; 09 (butir kuota per cabang) |
| D-539 | Selesai | 04 spec §4.6 butir 4 (tabel: "kecuali butir 4"), §4.13; 05 spec; 08 spec, ui-panels, tests; 04 tests; 09 |
| D-540 | Selesai | 03 spec §6 dan §7; 02 spec §7 |
| D-541 | Selesai | 03 spec (jadwal mundur), 03 tests, 05 backend, 01-product, 08, 09 |
| D-542 | Selesai | 03 spec/backend/data/tests, 05 spec/ui, 08 spec, 01-product, 09 |
| D-543 | Selesai | README §Menulis dokumen butir 1 dan §Keputusan; `_root/AGENTS.md`, SOUL, DESIGN |

Baris "D-5xx — alasan" ditambah di "Keputusan & alasan" 01, 02 spec, 03, 04, 05, 08, 11, README, `_root/AGENTS.md`. 09 "Cara memakai": "Nomor berikutnya: D-544, DL-61, OQ-162"; sumber D-413..D-543.

## 3. Pengecualian jadwal mundur dan Batalkan (ringkas)

- Tanda jadwal mundur hilang saat semua pasien selesai dilayani atau hari sesi berakhir; sesi lintas tengah malam sampai `ends_at`.
- Tanda hanya bisa dipasang bila sesi punya pasien Terdaftar/Terlambat/Menunggu/Sedang Diperiksa; kalau tidak, tombol tidak aktif dengan keterangan "Belum ada pasien di sesi ini."
- Pasien tersisa setelah sesi lewat: hanya Tandai Tidak Hadir dan Pindah jadwal; Batalkan tidak ditawarkan.

## 4. Perubahan bentuk `_root/` (sebelum → sesudah → alasan)

| Berkas | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| SOUL, DESIGN, AGENTS | "…harus disesuaikan (lihat laporan penulisnya)." | "…harus disesuaikan." | `_proses/` tidak boleh dirujuk (D-543). |
| AGENTS pembuka | "Berkas ini sengaja pendek. Isi lengkap tiap hal ada di dokumen pemiliknya; berkas ini hanya memuat aturan kerja dan menautkan sisanya." | "Berkas ini sengaja pendek: memuat aturan kerja dan menautkan sisanya. Isi lengkap tiap hal ada di dokumen pemiliknya." | Lugas; makna sama. |
| AGENTS pembuka | "…— **wajib dibaca dulu**." | "…Baca berkas itu lebih dulu." | Kurangi huruf tebal. |
| AGENTS §1 | "…jangan mengarang** — tanyakan ke user." | "…jangan mengarang; tanyakan ke user." | Lugas. |
| AGENTS §1 Aturan dokumen | Empat butir, butir 4 berisi rumusan sendiri ("…tidak ada urutan menang otomatis. Berhenti, laporkan ke user, catat sebagai hal terbuka… Sementara itu ikuti dokumen pemilik topik…") plus "Aturan lengkap: README §Aturan dokumen." | Tiga butir sama, butir 4 diringkas ("berhenti dan lapor ke user; tidak ada urutan menang otomatis") dan menaut README §Aturan dokumen butir 4. | L-027: satu rumusan, di README. Bagian "catat sebagai hal terbuka" dan "ikuti dokumen pemilik" kini ada di README butir 4, tidak hilang dari dokumen. |
| AGENTS §4 | Satu butir panjang berisi larangan push/merge `main`, riwayat git, suite penuh, izin yang sudah ada, alur PR, `pre-staging`. | Dipecah jadi lima butir pendek, isi sama. | Judul dan butir; kalimat lugas. |
| AGENTS §4, §7 | Tebal pada "boleh", "Aturan commit:", "Halaman depan GitHub.", "selalu", "sesi biasa", "worker", "bersarang di bawah". | Tebal dihapus; larangan keras (**Dilarang**, kata kunci larangan) tetap tebal. | Kurangi penekanan berlebihan. |
| AGENTS §7 pembuka | "Aturan user. Wajib diikuti tanpa pengecualian." | "Aturan user; wajib diikuti tanpa pengecualian." | Lugas. |
| AGENTS §8 | — | Baris D-543. | Aturan baru. |
| CLAUDE.md | `@AGENTS.md` | Tidak berubah. | — |

Aturan tidak ada yang hilang. `_root/AGENTS.md` sekarang 148 baris / 14.137 B (batas resmi 200 baris, 32 KiB). SOUL dan DESIGN: hanya catatan letak.

## 5. Pemeriksaan akhir

- Pemeriksa tautan dan anchor (di luar `_proses/`): 107 berkas, 5.782 tautan, 0 rusak.
- Ukuran terbesar: `domains/04-booking/spec.md` 50.936 B (≈49,7 KiB, di bawah 50 KiB), `design/04-components/04-data-table.md` 49.402 B, `08-assistant-calendar/spec.md` 47.877 B, `03-schedule-sessions/spec.md` 47.536 B. Tidak ada yang dipecah.
- grep: "OQ-137" hanya di baris D-538 (alasan keputusan); "OQ-81" 0; "(lihat laporan penulisnya)" 0; "tanggal lokal cabang berganti" dan "tanggal berganti" untuk jadwal mundur 0.
- "Toleransi keterlambatan" tersisa hanya sebagai label UI (design/05-ux-writing-galat, 03 ui, 02 ui) dan di baris istilah 03 §6 yang menyebut label di layar; disengaja (D-540: label UI tidak diubah).

## 6. Di luar cakupan

- `package-lock.json` berubah ("feature-m12a" → "a-integrasi") karena pembuatan workspace Orca; tidak ikut commit.
- Label UI "Toleransi keterlambatan" berbeda dari istilah baku D-540; perlu keputusan bila label ingin diselaraskan dengan istilah di dokumen.
- `04-booking/spec.md` mendekati batas 50 KB; pecah dengan pola D-490 bila bertambah lagi.
- Atribusi `Co-Authored-By` otomatis dari sistem tidak dipakai di commit karena D-22 dan brief melarangnya.

## 7. Commit

Lihat hash pada pesan `worker_done`.
