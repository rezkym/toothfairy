# AGENTS.md — Aturan Kerja untuk AI Coding

Website pendaftaran & operasional **Poli Gigi Klinik Dr. Edrizal Anis**. Laravel 13 + Inertia + React (starter kit resmi), MySQL 8.4 di Docker, service `whatsapp-service/` (Node.js + Baileys) untuk pengiriman WhatsApp. Stack lengkap: [`02-architecture.md`](project_doc/02-architecture.md#stack).

Sikap kerja (jujur, tidak mengarang, bertanya bila ragu, tidak ada improve diam-diam) ada di [`SOUL.md`](SOUL.md). Baca berkas itu lebih dulu.

Berkas ini sengaja pendek: memuat aturan kerja dan menautkan sisanya. Isi lengkap tiap hal ada di dokumen pemiliknya.

## 1. Sumber kebenaran

Semua keputusan ada di `project_doc/`. Bila sesuatu tidak tertulis di sana, jangan mengarang; tanyakan ke user.

Urutan baca sebelum mulai bekerja:

1. [`SOUL.md`](SOUL.md) — sikap kerja.
2. [`README.md`](project_doc/README.md) — peta "tugas → dokumen yang dibaca", aturan dokumen, label sumber, indeks istilah.
3. [`08-roadmap-status.md`](project_doc/08-roadmap-status.md) — status milestone/fitur dan apa yang ditunda; [`09-open-items.md`](project_doc/09-open-items.md) — hal terbuka (OQ), usulan yang menunggu user, dan pekerjaan kode terpisah.
4. Dokumen pemilik topik tiket (`domains/NN-<nama>/spec.md`, lalu `backend.md`, `data.md`, `ui.md`, `tests.md` sesuai kebutuhan). Selalu termasuk:
   - [`05-code-style.md`](project_doc/05-code-style.md) sebelum menulis kode (pemeriksaan statis di §7.2);
   - [`06-testing.md`](project_doc/06-testing.md) §Cara menjalankan sebelum menjalankan test;
   - indeks istilah di [`README.md`](project_doc/README.md) sebelum memberi nama — definisi ada di domain pemilik istilah;
   - bagian "Keputusan & alasan" dokumen pemilik, dan [`09-open-items.md`](project_doc/09-open-items.md) untuk usulan yang belum disetujui.
5. **Pekerjaan tampilan:** [`DESIGN.md`](DESIGN.md) + [`design/README.md`](project_doc/design/README.md).

### Aturan dokumen

- Setiap hal punya satu dokumen pemilik; tempat lain hanya menautkan.
- Keputusan ditulis di dokumen pemilik, di samping aturannya.
- Setiap perubahan aplikasi memperbarui dokumen pemilik di perubahan yang sama.
- Bila dokumen bertentangan, atau bertentangan dengan kode, dan tidak ada keputusan yang menyelesaikannya, berhenti dan lapor ke user; tidak ada urutan menang otomatis. Rumusan lengkap ada di [`README.md`](project_doc/README.md) §Aturan dokumen butir 4.

## 2. Label sumber dan perlakuannya

Arti label dan cara memakainya: [`README.md`](project_doc/README.md) §Label sumber. Perlakuan oleh AI:

- Keputusan yang berlaku ditulis sebagai aturan di dokumen pemilik dan di bagian "Keputusan & alasan"-nya; ikuti.
- Usulan yang masih menunggu ada di [`09-open-items.md`](project_doc/09-open-items.md); hanya kerjakan yang sudah **disetujui**.
- `[VERIFIKASI]`: wajib dicek saat implementasi, lalu perbarui dokumennya.
- `[TERBUKA OQ-xx]`: belum diputuskan — jangan diisi tebakan; tanya user bila tiket membutuhkannya.

## 3. Alur kerja per tiket

1. Baca → pastikan pekerjaan yang menjadi dasarnya sudah selesai (status di [`08-roadmap-status.md`](project_doc/08-roadmap-status.md)) → cek [`09-open-items.md`](project_doc/09-open-items.md) → **tulis test lebih dulu dan pastikan merah** (TDD). Harapan test diambil dari dokumen pemilik topik, bukan dari perilaku kode.
2. Implementasi sesuai code style sampai test hijau. **Dilarang** mengubah harapan test agar cocok dengan kode, dan test yang sudah ada tidak dikurangi (bila ragu, dipertahankan); bila dokumen keliru/tidak jelas, tanya user ([`06-testing.md`](project_doc/06-testing.md#alur-tdd)).
3. Jalankan pemeriksaan lokal ringan sampai hijau: pemeriksaan statis di [`05-code-style.md`](project_doc/05-code-style.md#72-pemeriksaan-lokal-sebelum-menyatakan-selesai), test di [`06-testing.md`](project_doc/06-testing.md#cara-menjalankan). Di Mac hanya test yang berkaitan dengan perubahan; **suite penuh hanya di GitHub Actions**. Perintahnya tertulis di dokumen itu, tidak disalin ke sini agar tidak berbeda.
4. Perbarui dokumen pemilik bila kontrak berubah (lihat Aturan dokumen).
5. Dorong (push) branch paket, buka PR ke `pre-staging`, dan tunggu CI GitHub hijau; orchestrator menggabungkannya setelah user menyetujui hasil paket ([`05-code-style.md`](project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging); CI: [`07-environments.md`](project_doc/07-environments.md#ci-github)). Pekerjaan di luar paket pelacakan (perbaikan, dokumen, eksperimen) memakai alur yang sama.
6. Lapor ke user dengan bahasa sederhana.

Pekerjaan UI tambahan:

- nilai hanya dari token ([`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md));
- cek halaman di lebar 390 / 768 / 1440px;
- cek kontras dan fokus keyboard ([`design/06-accessibility.md`](project_doc/design/06-accessibility.md)).

## 4. Dilarang tanpa izin user

- Push ke `main` dan merge ke `main` (hanya atas izin user), serta mengubah riwayat git (rebase, force, amend commit yang sudah ada).
- Menjalankan suite test penuh di Mac atau membebani CPU dengan beban buatan.
- Yang sudah diizinkan: `git init`, commit, membuat branch, dan push branch kerja untuk membuka PR. Nama dan asal branch, tujuan PR, dan siapa yang menggabungkan: [`05-code-style.md`](project_doc/05-code-style.md#75-branch-dan-alur-menuju-staging) (lihat aturan commit di bawah).
- Menggabungkan paket ke `pre-staging` hanya setelah user menyetujui hasil paket; menggabungkan `pre-staging` ke `staging` hanya atas izin user. Tidak ada paket yang langsung masuk `staging`.
- Hal yang wajib naik ke user: daftar di [§7](#7-orkestrasi-ai-dan-pembagian-model-aturan-ketat) (rantai bertanya).
- Menyalin nilai `.env` ke dokumen, menampilkannya ke user/laporan, atau meng-commit `.env`. Membaca `.env` boleh selama tahap pengembangan. Contoh variabel ada di `.env.example`; aturan secret: [`04-security-privacy.md`](project_doc/04-security-privacy.md#secret), nama variabel: [`07-environments.md`](project_doc/07-environments.md#env).
- Membaca isi folder `reference/` **selain**:
  - `reference/main_dashboard_ui_reference.png`;
  - `reference/book_appointment_ui_reference.mp4`.
- Menambah paket Composer/npm yang tidak tercantum di [`07-environments.md`](project_doc/07-environments.md#inventaris-paket-langsung) (stack: [`02-architecture.md`](project_doc/02-architecture.md#stack)) atau di bagian "Keputusan & alasan" dokumen pemilik.
- Menambah fitur/halaman yang tidak ada di [`01-product.md`](project_doc/01-product.md), di `spec.md` domain, atau di `ui.md` domain.
- Melanggar larangan kode (kode mati, kegagalan diam-diam, angka ajaib untuk aturan bisnis, rekayasa berlebih, fitur tak diminta, menonaktifkan pemeriksa): daftar lengkap di [`05-code-style.md`](project_doc/05-code-style.md#6-larangan).
- Menghapus data medis secara permanen (hard delete), memaksa instalasi (`--ignore-platform-reqs`; aturan instalasi: [`07-environments.md`](project_doc/07-environments.md#aturan-instalasi-paket)), mematikan test agar hijau.

Aturan commit: setiap commit hanya atas nama user (identitas dari `git config` user). **Dilarang** menambah trailer `Co-Authored-By` Claude atau mencantumkan Claude/AI sebagai kontributor dalam bentuk apa pun (pesan commit, trailer, nama/email author). Format pesan: [`05-code-style.md`](project_doc/05-code-style.md#74-commit).

Halaman depan GitHub: `README.md` di akar repo berisi tujuan proyek dan keterangan umum lain, kecuali cara setup. Prosedur setup tidak ditulis di sana; README hanya menautkan petunjuk setup di [`07-environments.md`](project_doc/07-environments.md#lokal). Tidak ada berkas README tambahan untuk tujuan ini.

## 5. Usulan baru

- Tulis di [`09-open-items.md`](project_doc/09-open-items.md) (bagian usulan yang menunggu user) dengan nomor **DL berikutnya**, status **Diusulkan**, lalu laporkan ke user. Tidak ada berkas decision log terpisah.
- Pertanyaan terbuka baru → OQ berikutnya di [`09-open-items.md`](project_doc/09-open-items.md).
- Nomor berikutnya mengikuti nomor terakhir yang tertulis di [`09-open-items.md`](project_doc/09-open-items.md); nomor yang sudah dipakai tidak dipakai ulang.

## 6. Infrastruktur lokal

Menjalankan MySQL, aplikasi, queue, scheduler, dan service WhatsApp: [`07-environments.md`](project_doc/07-environments.md#lokal). Staging dengan Docker: [`07-environments.md`](project_doc/07-environments.md#docker-staging).

## 7. Orkestrasi AI dan pembagian model (aturan ketat)

Aturan user; wajib diikuti tanpa pengecualian. Bila sebuah butir tidak bisa dipenuhi, berhenti dan tanya user.

**Orchestrator**

- Orchestrator utama dan mandor selalu memakai Claude Opus 5.6, effort high (`claude-opus-5-6`). Ini berlaku juga untuk pengganti saat handoff: sesi pengganti dimulai dengan model dan effort yang sama.
- Orchestrator utama hanya merencanakan gelombang, memulai mandor, memeriksa silang hasilnya, menggabungkan ke `pre-staging` dan `staging` sesuai izin, mencatat status, dan melapor ke user. Pekerjaan diserahkan ke mandor.
- Mandor memegang satu paket pekerjaan dari tabel pelacakan ([`08-roadmap-status.md`](project_doc/08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)): membaca dokumen, menulis spec kerja, menjalankan tukang, memastikan TDD, memperbarui dokumen pemilik dan status, membuka PR paket, dan melapor. Mandor tidak menulis kode sendiri.
- Tukang adalah worker yang dijalankan mandor menurut tabel di bawah; peninjau (Opus 5.6 medium, baca-saja) wajib meninjau hasil paket sebelum mandor melapor.
- Prosedur rinci: skill [`mulai-gelombang`](.claude/skills/mulai-gelombang/SKILL.md) (orchestrator utama) dan [`mandor`](.claude/skills/mandor/SKILL.md) (mandor).

**Pembagian model worker**

| Pekerjaan | Model (Orca `--agent` / `--model` / `--effort`) |
|---|---|
| Menulis kode, biasa | Prioritas: GPT Sol 6.2 medium (`codex` / `gpt-6.2-sol` / `medium`). Cadangan bila kuota Codex habis: Claude Sonnet 5.6 medium (`claude` / `claude-sonnet-5-6` / `medium`) |
| Menulis kode, kompleks | Prioritas: GPT Astra 6.3 low (`codex` / `gpt-6.3-astra` / `low`). Cadangan bila kuota Codex habis: Claude Sonnet 5.6 high (`claude` / `claude-sonnet-5-6` / `high`) |
| Menulis kode, sangat kompleks | Claude Opus 5.6 medium (`claude` / `claude-opus-5-6` / `medium`) |
| Menelusuri berkas/folder (pencarian dan penelusuran) | Urutan prioritas: (1) Gemini 4 Hydrogen medium atau high (`antigravity` / `gemini-4-hydrogen` / `medium` atau `high`); (2) Claude Haiku 5.5 (`claude` / `claude-haiku-5-5` / effort sesuai kebutuhan, **maksimal `high`**); (3) GPT Terra 6.1 low (`codex` / `gpt-6.1-terra` / `low`) |
| Menjalankan test | Prioritas: GPT Terra 6.1 low (`codex` / `gpt-6.1-terra` / `low`). Cadangan bila kuota Codex habis: Claude Haiku 5.5 (`claude` / `claude-haiku-5-5` / effort sesuai kebutuhan, **maksimal `high`**) |
| Meninjau (baca-saja, mis. sebelum merge ke `staging`) | Claude Opus 5.6 medium (`claude` / `claude-opus-5-6` / `medium`) |
| Menganalisa gambar/video (tangkapan layar, video referensi, cek visual hasil UI) | Claude Opus 5.6 medium (`claude` / `claude-opus-5-6` / `medium`) |

- Untuk baris yang punya prioritas Codex (menulis kode biasa, menulis kode kompleks, dan menjalankan test): Codex dipakai lebih dulu sampai kuota pemakaiannya habis (worker gagal dimulai atau berhenti karena batas pemakaian); selanjutnya model cadangan Claude pada baris yang sama, dan kembali ke Codex setelah kuota pulih. Baris lain memakai model yang tertulis dan tidak punya cadangan; baris penelusuran memakai urutan prioritasnya sendiri (butir berikut).
- GPT Astra 6.3 dengan effort medium atau lebih tinggi tidak dipakai tanpa persetujuan orchestrator utama, karena boros kuota.
- Penelusuran berkas/folder: model berikutnya pada urutan dipakai bila model sebelumnya tidak tersedia atau kuotanya habis, dan kembali ke model yang lebih tinggi setelah tersedia lagi.
- Gemini 4 Hydrogen **hanya** untuk pencarian dan penelusuran berkas/folder; tidak dipakai untuk menulis kode atau dokumen, menjalankan test, meninjau, maupun menganalisa gambar/video. Model `antigravity` lain tidak dipakai.
- "Menulis kode" mencakup setiap pekerjaan yang mengubah berkas di repo (kode, test, dokumen).
- Worker penelusur/test **tidak memperbaiki** kode. Hasil test dilaporkan ke yang menjalankannya (mandor); mandor meneruskannya ke tukang penulis bila masih perlu perbaikan.
- Worker peninjau hanya membaca dan menulis laporannya sendiri; temuan diteruskan mandor ke tukang penulis.
- Haiku 5.5, semua model GPT, dan Gemini 4 Hydrogen **tidak dipakai** untuk menganalisa gambar/video. Bila hasil analisa visual sudah terlanjur dibuat model lain, hasil itu diverifikasi ulang oleh Opus 5.6 medium sebelum dipakai.

**Rantai bertanya dan yang wajib naik ke user**

- Pertanyaan naik berurutan: tukang → mandor → dokumen → orchestrator utama → user. Tiap tingkat menjawab dari dokumen pemilik lebih dulu dan hanya meneruskan yang tidak terjawab.
- Wajib naik ke user (tidak diputuskan di bawah): mengubah aturan atau keputusan yang sudah disetujui; menambah fitur, halaman, atau layar yang tidak ada di dokumen; menghapus data; menambah paket Composer/npm; hal yang menyangkut privasi data pasien; teks yang terlihat pasien yang belum tertulis di dokumen.
- Keputusan kecil di dalam aturan yang sudah ada diputuskan mandor, dicatat, dan dimasukkan ke laporan.

**Spec, kapasitas, dan laporan**

- Spec sesuai besar pekerjaan: pekerjaan kecil cukup satu berkas spec yang menunjuk dokumen pemilik; pekerjaan besar memakai folder rancangan di `storage/logs/orca/<paket>/` yang tidak di-commit. Aturan dan kontrak hanya ditulis di `project_doc/`, tidak di spec.
- Paling banyak 3 mandor bersamaan, dan hanya bila berkas yang diubah tidak bertabrakan; paling banyak 2 proses test di seluruh mesin; suite penuh hanya di GitHub.
- Orchestrator utama memberi tiap paket rentang nomor D di brief; "Nomor berikutnya" di [`09-open-items.md`](project_doc/09-open-items.md) hanya diubah PR status akhir gelombang ([`08-roadmap-status.md`](project_doc/08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)).
- Bila user meminta perubahan atas hasil paket, PR tetap terbuka dan catatan user dikirim ke mandor yang sama; mandor dilepas hanya setelah paketnya digabung atau dibatalkan. Bila user membatalkan paket, PR ditutup tanpa merge dan status di tabel pelacakan tetap `belum`.
- Laporan mandor memuat: ringkasan perilaku dalam bahasa sederhana; tangkapan layar 390 / 768 / 1440px bila ada UI; nomor run CI hijau; hasil peninjau; daftar keputusan kecil; status baru di tabel pelacakan.

**Selalu memakai skill Orca**

- Semua delegasi memakai skill Orca (`orchestration` dan `orca-cli`), bukan subagent di luar Orca.
- Sebelum memulai, muat panduan yang sesuai versi Orca yang terpasang dan baca **utuh**: `orca skills get orchestration`, `orca skills get orca-cli`, ditambah referensi yang disebut panduan untuk situasinya (`orca skills get orchestration --reference references/<berkas>.md`).
- Ikuti praktik terbaik di panduan itu: spec lengkap (tujuan, berkas yang boleh diubah, bukti selesai), tidak memantau dengan skrip polling, berkomunikasi lewat `orchestration send`/`reply`, worker selesai dengan `worker_done`.

**Workspace baru untuk setiap perubahan berkas**

- Pekerjaan yang mengubah berkas selalu dikerjakan di workspace (worktree) baru buatan Orca, tidak di folder utama:
  `orca orchestration worker-start --environment local --worktree new-child --name <nama> --base-branch <branch-asal> --agent <agent> --model <model> --effort <effort> --spec-file <spec>`; `<branch-asal>` adalah `origin/pre-staging` untuk semua pekerjaan baru.
- Orchestrator utama membuat mandor. Tukang bekerja berurutan di workspace mandor, atau sebagai `new-child` bila berjalan bersamaan dan berkasnya tidak bertabrakan; mandor menggabungkannya ke branch paket dengan merge biasa.
- Jangan membuat checkout sendiri (`git worktree add`); biarkan Orca yang membuatnya.
- Worker yang hanya membaca atau menjalankan test tanpa mengubah berkas boleh memakai `--worktree current`.

**Struktur bertingkat (nested)**

- Delegasi ke worker (`orca orchestration worker-start`) dilacak orchestrator: worker bertanya lewat `ask` dan melapor dengan `worker_done`.
- Delegasi ke sesi biasa (`orca worktree create --agent …` atau `orca agent launch`) adalah penyerahan penuh tanpa laporan balik.
- Pola yang dianjurkan: `new-child` membuat workspace worker bersarang di bawah workspace yang memulainya. Bila sebuah sesi yang didelegasikan memulai worker-nya sendiri, worker itu juga dibuat `new-child` di bawah workspace sesi tersebut, sehingga di Orca terlihat bertingkat (orchestrator → sesi → worker).
- Jangan membuat workspace tanpa induk (`new-top-level`/`--no-parent`) kecuali user memintanya.

## 8. Keputusan & alasan

Rujukan D-xx hanya di bagian ini.

- D-14 — karakter AI dan produk ditulis di `SOUL.md` bersama `AGENTS.md` dan `DESIGN.md` di akar repo; alasan: user memintanya sebelum pengembangan dimulai.
- D-21 — `.env` boleh dibaca selama pengembangan, nilainya tidak boleh masuk Git atau dokumen; alasan tidak tertulis di sumber.
- D-22 — commit hanya atas nama user, tanpa atribusi AI; alasan tidak tertulis di sumber.
- D-35 — membuat branch dan merge branch tiket ke `staging` diizinkan; push ke `main` tetap hanya atas izin user; alasan tidak tertulis di sumber; dipersempit D-575 dan D-576.
- D-36 — TDD: test ditulis lebih dulu dari dokumen dan harapannya tidak diubah agar cocok dengan kode; alasan tidak tertulis di sumber.
- D-380 — `pre-staging` adalah branch tetap untuk menggabung beberapa workspace, dan merge-nya ke `staging` hanya atas izin user; alasan tidak tertulis di sumber; diperjelas D-575 dan D-576.
- D-397 — halaman depan GitHub berisi tujuan proyek dan hal lain kecuali cara setup; alasan tidak tertulis di sumber.
- D-401 — di Mac hanya test terkait dan suite penuh hanya di GitHub Actions, dengan alur PR → CI hijau → merge `--no-ff`; alasan: suite penuh membuat Mac 8 GB panas dan test Browser mendominasi waktu proses.
- D-474 — satu pemilik per topik; bila dokumen bertentangan berhenti dan lapor, tanpa urutan menang otomatis; alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius.
- D-537 — penelusur/test Codex memakai `gpt-6.1-terra`; alasan: `gpt-6.2-terra` tidak ada di daftar model Codex mesin ini, sedangkan `gpt-6.1-terra` ada; diganti D-574.
- DL-51 — berkas aturan akar bernama huruf besar dan `CLAUDE.md` memuat `@AGENTS.md`; alasan: alat mencari `AGENTS.md` secara otomatis.
- D-543 — Berkas ini tanpa header metadata dan dibentuk ringkas (judul dan butir, tebal hanya untuk larangan keras), karena dimuat otomatis setiap sesi AI; rumusan aturan dokumen dimiliki README dan di sini hanya diringkas dan ditautkan.
- D-574 — penulis kode biasa dan penelusur/test memakai Codex `gpt-6.3-astra` lebih dulu sampai kuotanya habis lalu model cadangan Claude pada baris yang sama, menggantikan D-537 dan `gpt-6.2-sol`; alasan: keputusan user 13 Des 2026, dan `gpt-6.3-astra` ada di daftar model Codex mesin ini; pilihan model dan effort diganti D-978.
- D-575 — Pekerjaan kode dikerjakan per paket oleh mandor dengan tukang, hasil tiap paket diperiksa user sebelum digabung, rantai bertanya naik berurutan sampai user, dan prosedurnya ditulis di dua skill; ini mempersempit D-35 (merge ke `staging` tidak lagi langsung dari branch kerja) dan memperjelas D-380; alasan: keputusan user 13 Des 2026 (rencana tidak berubah, pekerjaan terpisah per paket, user memeriksa tiap hasil, dan gabungan diuji di `pre-staging` sebelum `staging`).
- D-701 — paling banyak 3 mandor bersamaan; syarat berkas tidak bertabrakan, batas 2 proses test di seluruh mesin, dan suite penuh hanya di GitHub tidak berubah; alasan: keputusan user 17 Des 2026, pekerjaan yang bisa berjalan bersamaan selesai lebih cepat dan user menerima pemakaian kuota yang lebih besar.
- D-795 — penelusuran berkas/folder memakai Gemini 4 Hydrogen (medium atau high) lebih dulu, Gemini 4 Neon medium untuk penelusuran yang sangat kompleks, lalu Haiku 5.5, lalu GPT Astra 6.3; kedua model Gemini hanya untuk penelusuran; menjalankan test tidak berubah; mempersempit D-574 untuk penelusuran; alasan: keputusan user 17 Des 2026; diganti D-977 untuk model Gemini 4 Neon.
- D-977 — model `antigravity` yang dipakai hanya Gemini 4 Hydrogen (medium atau high) dan khusus pencarian, Opus 5.5 diganti Opus 5.6, dan Sonnet 5.5 diganti Sonnet 5.6; alasan: keputusan user 23 Des 2026, karena model `antigravity` lain sudah tidak bisa digunakan.
- D-978 — Codex tetap pilihan pertama tetapi hemat: kode biasa `gpt-6.2-sol` medium, kode kompleks `gpt-6.3-astra` low, test dan penelusuran cadangan `gpt-6.1-terra` low; alasan: keputusan user 20 Des 2026 karena `gpt-6.3-astra` medium boros kuota, disetujui untuk ditulis di sini 23 Des 2026.
