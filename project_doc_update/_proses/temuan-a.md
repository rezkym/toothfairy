# Temuan A — 01-product dan berkas akar (`_root/`)

| Kunci | Isi |
|---|---|
| Tujuan | Mencatat selisih yang ditemukan penulis `a-produk-root` saat menulis `01-product.md` dan berkas `_root/`, beserta statusnya. |
| Sumber kebenaran | `~/.codex/models_cache.json` (daftar model Codex mesin ini), `AGENTS.md` akar §7, `HANDOFF.md` akar, `project_doc/microtask/`, `project_doc/11-glossary.md`, `project_doc/01-prd.md` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Laporan penulis](laporan-a-produk-root.md) · [Indeks dokumen lama](../../project_doc/README.md) |

## Cara membaca

**Jenis** menunjukkan apakah dokumen usang, aturan tertulis dilanggar, sumber bertentangan, uraian belum lengkap, atau ada alasan lain. **Status Terjawab** memuat tanggal dan ringkasan jawaban. **Status Tidak perlu tindakan** berarti faktanya sudah diperiksa dan tidak ada yang perlu diputuskan user.

## Ringkasan

| No | Judul | Kelompok | Jenis | Domain tujuan | Rekomendasi singkat |
|---|---|---|---|---|---|
| T-A001 | Nama model penelusur Codex di aturan orkestrasi | 1 | dokumen-usang | `_root/AGENTS.md` | Pakai `gpt-6.1-terra` |
| T-A002 | Tautan ke `HANDOFF.md` dari `project_doc/microtask/` | 1 | lain (diperiksa, tidak rusak) | `_root/AGENTS.md`, `01-product.md` | Tidak perlu tindakan |
| T-A003 | Glosarium lama menyebut `01-prd.md` v1.5 | 1 | dokumen-usang | `01-product.md`, `README.md` | Tidak perlu tindakan |

## Kelompok 1 — Rujukan dan nama yang diperiksa

### T-A001 — Nama model penelusur Codex di aturan orkestrasi

- ID sementara: A-01
- Domain/berkas tujuan (usulan): `_root/AGENTS.md` §7
- Dokumen lama & bagian: `AGENTS.md` akar §7, tabel pembagian model worker, baris "Menelusuri berkas/folder dan menjalankan test" (nama `gpt-6.2-terra` dengan tanda `[VERIFIKASI]`).
- Bukti kode: `~/.codex/models_cache.json` pada mesin ini memuat `gpt-6.2-sol`, `gpt-6.1-terra` dan `gpt-6.1-sol`, tetapi tidak memuat `gpt-6.2-terra`.
- Jenis: dokumen-usang
- Uraian: Aturan lama menyebut penelusur/test Codex memakai `gpt-6.2-terra` dan memberi tanda `[VERIFIKASI]` agar namanya dicek. Pengecekan menunjukkan nama itu tidak ada di daftar model Codex. Nama yang ada untuk kelas yang sama adalah `gpt-6.1-terra`. Nama yang salah membuat peluncuran worker penelusur gagal.
- Opsi: (a) Pakai `gpt-6.1-terra` dan hapus tanda `[VERIFIKASI]`. (b) Tunggu sampai `gpt-6.2-terra` tersedia, tetap ditandai `[VERIFIKASI]`. (c) Pakai model lain untuk penelusur.
- Rekomendasi: (a), karena nama itu terbukti ada di mesin ini dan kelasnya sama.
- Dampak bila dibiarkan: Worker penelusur/test berbasis Codex tidak bisa diluncurkan sesuai aturan.
- Status: Terjawab (2026-12-08, jawaban user: pakai `gpt-6.1-terra`; D-537). Diterapkan di `_root/AGENTS.md` §7: tabel model dan kalimat larangan analisa gambar/video, tanpa `[VERIFIKASI]`.

### T-A002 — Tautan ke `HANDOFF.md` dari `project_doc/microtask/`

- ID sementara: A-02
- Domain/berkas tujuan (usulan): `_root/AGENTS.md`, `01-product.md`
- Dokumen lama & bagian: `project_doc/microtask/README.md` baris 12 dan 66; `project_doc/microtask/m0-scaffold-fondasi.md` baris 30 dan 33 (tautan `../../HANDOFF.md` dan rujukan `HANDOFF.md` §5 dan §6).
- Bukti kode: `grep -rn "HANDOFF" project_doc/microtask` menemukan empat rujukan. `HANDOFF.md` ada di akar repo, sehingga `../../HANDOFF.md` dari `project_doc/microtask/` menunjuk berkas yang ada. Bagian `## 5. Aturan wajib` dan `## 6. Hal teknis untuk orchestrator` ada di berkas itu.
- Jenis: lain (diperiksa, tidak rusak)
- Uraian: Dugaan awal menyebut tautan itu rusak. Pemeriksaan menunjukkan tautannya tidak rusak pada struktur lama. Folder `microtask/` tidak disalin ke struktur baru, sehingga rujukan itu tidak terbawa ke dokumen baru. Berkas `_root/` dan `01-product.md` tidak merujuk `HANDOFF.md`.
- Opsi: (a) Tidak ada tindakan. (b) Catat nasib `HANDOFF.md` akar bila nanti dipindah atau dihapus.
- Rekomendasi: (a), karena tidak ada rujukan yang rusak di dokumen baru.
- Dampak bila dibiarkan: Tidak ada.
- Status: Tidak perlu tindakan (2026-12-08; folder `microtask/` tidak disalin sesuai kontrak struktur §2.5). Nasib `HANDOFF.md` akar di luar cakupan penulis ini.

### T-A003 — Glosarium lama menyebut `01-prd.md` v1.5

- ID sementara: A-03
- Domain/berkas tujuan (usulan): `01-product.md`, `README.md` (indeks istilah)
- Dokumen lama & bagian: `project_doc/11-glossary.md` baris 6 ("Sumber utama": `01-prd.md` v1.5); `project_doc/01-prd.md` baris 6 (versi dokumen 1.6, 4 Desember 2026).
- Bukti kode: Tidak ada kode. Perbandingan dua berkas di atas.
- Jenis: dokumen-usang
- Uraian: Glosarium menyebut PRD v1.5, sedangkan PRD sudah v1.6. Selisihnya hanya nomor versi; isi istilah tidak terpengaruh. `01-product.md` tidak memakai nomor versi PRD, dan tanggal dokumen baru dicatat lewat "Diselaraskan pada" di header, sehingga selisih ini tidak terbawa.
- Opsi: (a) Tidak ada tindakan, karena glosarium dilebur ke indeks istilah. (b) Perbarui nomor versi di glosarium lama.
- Rekomendasi: (a), karena dokumen lama tidak diubah dan dokumen baru tidak memuat nomor versi.
- Dampak bila dibiarkan: Tidak ada pada dokumen baru.
- Status: Tidak perlu tindakan (2026-12-08; glosarium dilebur dan `01-product.md` tidak memakai nomor versi PRD).
