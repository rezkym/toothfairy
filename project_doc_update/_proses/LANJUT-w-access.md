# LANJUT — worker w-access (domain 02-access-organization)

Dibuat 6 Des 2026 atas perintah JEDA dari orchestrator B (disk eksternal akan dicabut).

Task: `task_047fc6b198fe` · dispatch `ctx_eb0dc9049957` · terminal `term_1ae985f6-88c7-4c05-ad8e-339809c50566`
Worktree: `/Volumes/Work/Project/Orca/toothfairy/w-access` (branch `rezkym/w-access`, kode staging 52c8d6b)

## Status berkas

| Berkas | Status |
|---|---|
| `project_doc_update/domains/02-access-organization/spec.md` | BELUM ditulis (folder domain belum dibuat) |
| `.../backend.md` | BELUM ditulis |
| `.../data.md` | BELUM ditulis |
| `.../ui.md` | BELUM ditulis |
| `.../tests.md` | BELUM ditulis |
| Laporan `/private/tmp/claude-501/s/749564821581/scratchpad/g2/laporan-w-access.md` | BELUM ditulis |

Tidak ada berkas setengah jadi. Tidak ada perubahan kode. Tidak ada commit / git add.

## Yang sudah selesai

Seluruh fase membaca (bahan wajib baca 9 butir, kode domain 02: routes admin/staff, Policy, Action, FormRequest, Resource, migrasi, seeder, factory, lang, komponen UI, daftar test) dan seluruh catatan kerja. Ringkasan temuan ada di ringkasan percakapan sesi ini (transkrip: `/Users/rezky/.claude/projects/-Volumes-Work-Project-Orca-toothfairy-w-access/e0f35eae-c6b9-4f95-9bbe-da1a9114c984.jsonl`).

Berkas kerja sementara (di scratchpad lama, bisa hilang): `/private/tmp/claude-501/s/749564821581/scratchpad/g2/tmp-w-access/` — `baris-peta.md` (327 baris peta yang tujuannya domain 02), `compact.txt`, `c2.txt` (ringkasan per baris), `txt.sh` (ekstrak teks UI). Bila hilang, ekstrak ulang baris peta migrasi dari peta di `project_doc_update/_proses/`.

Catatan: folder `project_doc_update/` di worktree ini saat ini hanya berisi `_proses`, `tmp-w-access`, `tmp-w-auth`, `tmp-w-booking`, `tmp-w-clinical`; `domains/` belum ada.

## Langkah berikutnya

1. Baca ulang brief (BAGIAN UMUM U1–U8 + BAGIAN KHUSUS K1–K6) dan `kontrak-struktur.md` §4 (urutan bagian per berkas).
2. Buat `project_doc_update/domains/02-access-organization/` lalu tulis berurutan: `data.md` → `backend.md` → `ui.md` → `spec.md` → `tests.md` (masing-masing ≤ ~50 KB; tests.md paling berisiko — bila akan lewat, `orca orchestration ask` dengan usulan pemecahan).
3. Tulis laporan (struktur U7; §2 memuat SEMUA 327 baris peta).
4. Pemeriksaan U6: `wc -c`; tautan relatif; `rg -n 'sebelumnya|diubah D-|\[diubah|dulu |diganti'` kosong; `rg -n 'D-[0-9]+'` hanya di §7 spec.
5. Kirim satu `worker_done --outcome succeeded` dengan `--report-path`. Jangan commit.

## Keputusan penulisan yang sudah dipegang

- Selisih kode vs keputusan (izin langsung non-Admin di UserPolicy/BranchPolicy/DoctorPolicy; `ASSIGNABLE_PERMISSIONS`/`permission_options`; WhatsApp `can:whatsapp.manage`; policy Setting/ToothCondition/ConsentText berbasis permission; kolom "Nomor kontak cabang" D-479 belum ada) ditulis sebagai aturan + keadaan sekarang + kalimat "Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md)."
- OQ baru kandidat (untuk laporan §5): "Admin cabang boleh apa pun di cabangnya" (D-440); "bentuk 'Superadmin tahu perubahan' batas kuota cabang" (D-466; mungkin duplikat 03); toleransi terlambat fleksibel & efek domino (D-488; milik 03/05, hanya ditautkan). OQ-08 dan OQ-68 sudah bernomor.
- Batas domain: toleransi keterlambatan (kolom + onboarding di 02; route/rumus di 03/05); tabel `users`/`AccountStatus`/reset manual di 01; delegasi edit medis di 06; audit di 10; WhatsApp di 11/12; kuota & durasi di 03.
- Jangan tulis nilai `TemporaryPassword::VALUE`.

## Pertanyaan belum dijawab

Tidak ada `ask` yang tertunda.
