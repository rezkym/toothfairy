---
name: mulai-gelombang
description: Prosedur orchestrator utama toothfairy untuk menjalankan satu gelombang atau paket pekerjaan kode terpisah (PK-xx) dari tabel pelacakan, dari memulai mandor sampai menggabung ke pre-staging dan staging. Pakai saat user berkata "mulai gelombang N", "eksekusi gelombang", "jalankan paket ...", "lanjut paket berikutnya", atau "gabung ke staging". Use for starting a wave or package, running foremen, and merging via pre-staging.
---

# Mulai gelombang (orchestrator utama)

Skill ini hanya prosedur. Aturan ada di dokumen pemiliknya dan hanya ditautkan di sini; bila ada beda, dokumen yang benar.

## Baca dulu (utuh)

1. [`AGENTS.md`](../../../AGENTS.md) §3, §4, §7 (peran, rantai bertanya, model per pekerjaan, kapasitas, workspace).
2. [`project_doc/05-code-style.md`](../../../project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging) §7.5 (branch, PR, merge).
3. [`project_doc/08-roadmap-status.md`](../../../project_doc/08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah) §Pelacakan (gelombang, paket, prasyarat keras, status) dan [`project_doc/09-open-items.md`](../../../project_doc/09-open-items.md) (teks tiap PK).
4. Panduan Orca yang terpasang: `orca skills get orchestration` dan `orca skills get orca-cli`, ditambah referensi yang disebut panduan, dibaca utuh.

## Langkah

1. **Awal gelombang.** Pastikan semua prasyarat keras gelombang berstatus `di staging`, dan `origin/pre-staging` sama dengan `origin/staging`. Bila `pre-staging` belum ada, buat dari `staging` hanya bila user mengizinkan; bila tidak sama, berhenti dan lapor ke user.
2. **Tetapkan paket.** Bila kolom Paket di tabel masih "ditetapkan sebelum gelombang dimulai", usulkan pembagian paket (berkas tidak bertabrakan, prasyarat urut) dan tanyakan ke user; catat hasilnya di tabel 08 pada branch dokumen.
3. **Tulis brief mandor** per paket di `storage/logs/orca/<paket>/brief.md` (tidak di-commit): daftar PK, dokumen pemilik, prasyarat, berkas yang boleh diubah, bukti selesai, dan laporan akhir menurut AGENTS §7. Rancangan besar ditaruh di folder yang sama. Aturan dan kontrak hanya di `project_doc/`.
4. **Mulai mandor** (maksimal 2 bersamaan, hanya bila berkas tidak bertabrakan):
   `orca orchestration worker-start --environment local --worktree new-child --name <paket> --base-branch origin/pre-staging --agent claude --model claude-opus-5-5 --effort high --spec-file <brief>`.
5. **Tunggu tanpa polling.** Jawab `ask` mandor dari dokumen; bila termasuk daftar "wajib naik ke user" (AGENTS §7), teruskan ke user dengan bahasa sederhana.
6. **Periksa silang** hasil `worker_done`: tinjauan peninjau (Opus 5.5 medium, baca-saja) ada, CI hijau (nomor run), perilaku sesuai dokumen, keputusan kecil layak. Boleh menugasi peninjau lain bila ragu.
7. **Teruskan ke user** dengan laporan menurut AGENTS §7 (ringkasan perilaku, tangkapan layar 390 / 768 / 1440px bila ada UI, run CI, hasil peninjau, keputusan kecil). Status tabel 08 menjadi `review user`.
8. **Setelah user menyetujui paket:** merge PR paket ke `pre-staging` dengan `--no-ff` (CI hijau pada PR), ubah status menjadi `di pre-staging`.
9. **Akhir gelombang:** minta peninjau meninjau gabungan `pre-staging`, tunggu CI hijau pada PR `pre-staging` ke `staging`, lalu minta izin user. Hanya atas izin: merge `--no-ff`, status menjadi `di staging`.
10. **Bersihkan.** `orca orchestration worker-release` segera setelah `worker_done` diterima.

## Larangan

Push atau merge ke `main`; rebase, force, amend; menggabung paket langsung ke `staging`; menulis kode sendiri; menyentuh folder utama (kerja lewat workspace Orca); menulis aturan baru di skill ini.
