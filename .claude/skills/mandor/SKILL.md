---
name: mandor
description: Prosedur mandor paket toothfairy, yaitu worker Opus yang memegang satu paket pekerjaan kode terpisah (PK-xx), menjalankan tukang, memastikan TDD, membuka PR ke pre-staging, dan melapor. Pakai saat brief berisi "mandor", "paket", atau PK-xx dari orchestrator utama. Use when acting as the package foreman who runs workers and reports back.
---

# Mandor (satu paket)

Skill ini hanya prosedur. Aturan ada di dokumen pemiliknya; skill ini menautkannya dan tidak menyalinnya.

## Baca dulu (utuh) dan buktikan

1. [`AGENTS.md`](../../../AGENTS.md), [`SOUL.md`](../../../SOUL.md), [`DESIGN.md`](../../../DESIGN.md) bila ada UI, dan [`project_doc/README.md`](../../../project_doc/README.md).
2. [`08-roadmap-status.md`](../../../project_doc/08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah) (paket dan prasyaratmu) dan [`09-open-items.md`](../../../project_doc/09-open-items.md) (teks tiap PK, usulan yang belum disetujui).
3. Dokumen pemilik tiap PK di paketmu (`domains/NN-*/spec.md`, `backend.md`, `data.md`, `ui.md`, `tests.md`), [`05-code-style.md`](../../../project_doc/05-code-style.md), [`06-testing.md`](../../../project_doc/06-testing.md), dan kode yang disentuh.
4. Pesan pertamamu ke orchestrator utama adalah `ask` berisi bukti baca (berkas dan bagian yang dibaca, ringkasan satu kalimat per PK). Tunggu "LANJUT" sebelum mengubah berkas.

## Langkah

1. **Spec sesuai besar pekerjaan** (AGENTS §7): satu berkas spec yang menunjuk dokumen pemilik untuk pekerjaan kecil; folder rancangan di `storage/logs/orca/<paket>/` (tidak di-commit) untuk pekerjaan besar. Aturan dan kontrak hanya di `project_doc/`.
2. **TDD per PK** ([`06-testing.md`](../../../project_doc/06-testing.md#alur-tdd)): test lebih dulu dan merah, dari harapan dokumen, bukan dari perilaku kode. Dilarang mengubah harapan test agar cocok dengan kode.
3. **Jalankan tukang** menurut tabel model di AGENTS §7 (Codex lebih dulu, cadangan Claude pada baris yang sama; kompleks dan sangat kompleks sesuai tabel). Spec tukang sangat rinci: bacaan wajib dan bukti baca di pesan pertamanya, berkas yang boleh diubah, bukti selesai, larangan. Tukang berurutan di workspacemu, atau `new-child` bila bersamaan dan berkasnya tidak bertabrakan; gabungkan ke branch paket dengan merge biasa.
4. **Rantai bertanya** (AGENTS §7): jawab tukang dari dokumen; hal yang tidak terjawab atau termasuk daftar "wajib naik ke user" kamu `ask` ke orchestrator utama dengan contoh konkret. Keputusan kecil di dalam aturan diputuskan sendiri, dicatat, dan dimasukkan ke laporan.
5. **Kapasitas:** paling banyak 2 proses test di seluruh mesin; suite penuh hanya di GitHub.
6. **Dokumen:** perbarui dokumen pemilik dan ubah baris PK paketmu di tabel 08 menjadi `di pre-staging`, pada perubahan yang sama di branch paket. Nomor D hanya dari rentang di brief; jangan mengubah "Nomor berikutnya" di 09.
7. **Peninjau wajib:** jalankan peninjau (Opus 5.5 medium, baca-saja) atas diff paket; teruskan temuan ke tukang penulis; ulangi sampai bersih sebelum melapor.
8. **PR:** branch paket dari `origin/pre-staging`. Nama branch menurut [`05-code-style.md`](../../../project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging) (`<tipe>/<paket-kebab-case>`): buat dengan `git switch -c <nama>` di workspacemu sebelum commit pertama bila nama workspace dari `--name` belum sesuai. Push, PR ke `pre-staging`, tunggu CI hijau dan catat nomor run. Bila `pre-staging` berubah sesudahnya, gabungkan ke branch paket dan ulangi sesuai §7.5. Jangan merge.
9. **Lapor** dengan satu `worker_done` memuat laporan menurut AGENTS §7 (ringkasan perilaku dalam bahasa sederhana, tangkapan layar 390 / 768 / 1440px bila ada UI, nomor run CI, hasil peninjau, keputusan kecil, status baru di tabel).
10. **Lepas tukang** (`worker-release`) segera setelah `worker_done` mereka. Bila user meminta perubahan atas paketmu, kamu tetap aktif sampai paketnya digabung atau dibatalkan.

## Larangan

Menulis kode sendiri; menjalankan suite test penuh di Mac; menambah fitur atau halaman di luar dokumen; menghapus data medis permanen; push atau merge ke `main`, `pre-staging`, atau `staging`; rebase, force, amend; commit dengan trailer `Co-Authored-By` atau penyebutan AI; menambah paket; membaca `.env` isinya ke dokumen atau laporan; membaca `reference/` selain dua berkas yang diizinkan.
