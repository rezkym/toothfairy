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

1. **Awal gelombang.** Pastikan prasyarat keras dari gelombang sebelumnya berstatus `di staging`. Samakan `pre-staging` dengan `staging` menurut [`05-code-style.md`](../../../project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging) §7.5: hanya bila `git rev-list origin/staging..origin/pre-staging` kosong, jalankan `git push origin origin/staging:refs/heads/pre-staging` (fast-forward tanpa force; bila `pre-staging` belum ada, push yang sama membuatnya). Bila tidak kosong, berhenti dan lapor ke user.
2. **Tetapkan paket.** Bila kolom Paket di tabel masih "ditetapkan sebelum gelombang dimulai", putuskan pembagian paket (berkas tidak bertabrakan, prasyarat urut) dan laporkan ke user; tidak perlu bertanya. Penulisannya di tabel dikerjakan PR status gelombang ([`08-roadmap-status.md`](../../../project_doc/08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)), bukan oleh orchestrator.
3. **Tulis brief mandor** per paket di `storage/logs/orca/<paket>/brief.md` (tidak di-commit): daftar PK, dokumen pemilik, prasyarat, berkas yang boleh diubah, rentang nomor D milik paket itu, bukti selesai, dan laporan akhir menurut AGENTS §7. Rancangan besar ditaruh di folder yang sama. Aturan dan kontrak hanya di `project_doc/`.
4. **Mulai mandor** (maksimal 3 bersamaan, hanya bila berkas tidak bertabrakan; paket yang prasyaratnya ada di gelombang yang sama dimulai setelah paket prasyarat itu masuk `pre-staging`, lihat §7.5):
   `orca orchestration worker-start --environment local --worktree new-child --name <paket> --base-branch origin/pre-staging --agent claude --model claude-opus-5-6 --effort high --spec-file <brief>`.
5. **Tunggu tanpa polling.** Jawab `ask` mandor dari dokumen; bila termasuk daftar "wajib naik ke user" (AGENTS §7), teruskan ke user dengan bahasa sederhana.
6. **Periksa silang** hasil `worker_done`: tinjauan peninjau (Opus 5.6 medium, baca-saja) ada, CI hijau (nomor run), perilaku sesuai dokumen, keputusan kecil layak. Boleh menugasi peninjau lain bila ragu.
7. **Teruskan ke user** dengan laporan menurut AGENTS §7 (ringkasan perilaku, tangkapan layar 390 / 768 / 1440px bila ada UI, run CI, hasil peninjau, keputusan kecil). Keadaan "menunggu user" hanya dilaporkan, tidak ditulis di tabel.
   - **Bila user meminta perubahan:** PR paket tetap terbuka; kirim catatan user ke mandor yang sama (`orca orchestration send`) dan ulangi dari langkah 5 setelah mandor selesai. Bila mandor sudah terlanjur dilepas, mulai mandor baru di workspace paket yang sama dengan `orca orchestration worker-start --worktree branch:<branch paket> …` (flag lain seperti langkah 4; cek `orca orchestration worker-start --help`).
   - **Bila user membatalkan paket:** tutup PR tanpa merge; status tabel tetap `belum`.
8. **Setelah user menyetujui paket:** pastikan CI hijau pada PR paket (setelah `pre-staging` terbaru digabung bila berubah, lihat §7.5), lalu merge PR paket ke `pre-staging` dengan `--no-ff`. Barisnya sudah berstatus `di pre-staging` lewat PR itu.
9. **Akhir gelombang:** jalankan worker dokumen untuk satu PR kecil ke `pre-staging` yang mengubah baris gelombang itu menjadi `di staging`, memperbarui "Nomor berikutnya" dan kolom Paket gelombang berikutnya (aturan: tabel 08); gabungkan setelah CI hijau. Minta peninjau meninjau gabungan `pre-staging`, tunggu CI hijau pada PR `pre-staging` ke `staging`, lalu minta izin user. Hanya atas izin: merge `--no-ff`.
10. **Bersihkan.** `orca orchestration worker-release` setelah paket mandor itu digabung atau dibatalkan (bukan segera setelah `worker_done` bila PR masih menunggu user). Worker dokumen dan peninjau dilepas segera setelah `worker_done`.

## Larangan

Push atau merge ke `main`; rebase, force, amend; menggabung paket langsung ke `staging`; menulis kode atau berkas sendiri (termasuk status tabel); mengerjakan perubahan di folder utama (kerja lewat workspace Orca; menyamakan folder utama dengan `staging` diizinkan menurut [`05-code-style.md`](../../../project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging)); menulis aturan baru di skill ini.
