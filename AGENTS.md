# AGENTS.md — Aturan Kerja untuk AI Coding

Website pendaftaran & operasional **Poli Gigi Klinik Dr. Edrizal Anis**. Laravel 13 + Inertia + React (starter kit resmi), MySQL 8.4 di Docker, service `whatsapp-service/` (Node.js + Baileys) untuk OTP.

Sikap kerja (jujur, tidak mengarang, bertanya bila ragu, tidak ada improve diam-diam) ada di [`SOUL.md`](SOUL.md) — **wajib dibaca dulu**.

## 1. Sumber kebenaran

Semua keputusan ada di `project_doc/`. Bila sesuatu tidak tertulis di sana, **jangan mengarang** — tanyakan ke user.

Urutan baca sebelum mulai bekerja:

1. [`SOUL.md`](SOUL.md) — sikap kerja.
2. [`project_doc/README.md`](project_doc/README.md) — indeks dan arti label sumber.
3. [`project_doc/09-implementation-plan.md`](project_doc/09-implementation-plan.md) — tiket berikutnya dan aturan eksekusinya (§0).
4. Dokumen yang dirujuk tiket. Selalu termasuk:
   - [`06-code-style.md`](project_doc/06-code-style.md) sebelum menulis kode;
   - [`11-glossary.md`](project_doc/11-glossary.md) sebelum memberi nama;
   - [`10-decision-log.md`](project_doc/10-decision-log.md) untuk status usulan.
5. **Pekerjaan tampilan:** [`DESIGN.md`](DESIGN.md) + [`project_doc/design/`](project_doc/design/README.md).

Bila dokumen bertentangan: PRD > decision log (Disetujui) > dokumen lain. Laporkan pertentangannya ke user.

## 2. Arti label sumber (ringkas)

| Label | Perlakuan |
|---|---|
| `[PRD …]`, `[D-xx]` | Keputusan; ikuti |
| `[DL-xx]` | Usulan tim — **cek status** di decision log; hanya kerjakan bila **Disetujui** |
| `[KIT]` | Fakta isi starter kit yang sudah dicek |
| `[VERIFIKASI]` | Wajib dicek saat implementasi, lalu perbarui dokumennya |
| `[TERBUKA OQ-xx]` | Belum diputuskan — jangan diisi tebakan; tanya user bila tiket membutuhkannya |

## 3. Alur kerja per tiket

Ikuti `09-implementation-plan.md` §0. Ringkasnya:

1. Baca → cek decision log → **tulis test lebih dulu dan pastikan merah** (TDD [D-36]). Harapan test diambil dari PRD/dokumen, bukan dari perilaku kode.
2. Implementasi sesuai code style sampai test hijau. **Dilarang** mengubah harapan test agar cocok dengan kode; bila dokumen keliru/tidak jelas, tanya user (`project_doc/08-testing.md` §0).
3. Jalankan pemeriksaan lokal ringan di `06-code-style.md` §F2 sampai hijau (di Mac hanya test yang berkaitan dengan perubahan; **suite penuh hanya di GitHub Actions** [D-401]). Perintahnya tertulis di sana, tidak disalin ke sini agar tidak berbeda.
4. Perbarui dokumen bila kontrak berubah.
5. Dorong (push) branch kerja, buka PR ke `staging`, dan tunggu CI GitHub hijau sebelum orchestrator merge [D-401] (`06-code-style.md` §F5).
6. Lapor ke user dengan bahasa sederhana.

Pekerjaan UI tambahan:

- nilai hanya dari token (`project_doc/design/02-design-tokens.md`);
- cek halaman di lebar 390 / 768 / 1440px;
- cek kontras dan fokus keyboard (`design/07` §5).

## 4. Dilarang tanpa izin user

- **Push ke `main`** dan **merge ke `main`** (hanya atas izin user), serta mengubah riwayat git (rebase, force, amend commit yang sudah ada). **Push branch kerja diizinkan** [D-401] untuk membuka PR ke `staging`; alurnya: branch kerja di-push → PR ke `staging` → CI GitHub hijau (run dipantau) → orchestrator merge `--no-ff` ke `staging` lalu push `staging`. **Dilarang** menjalankan suite test penuh di Mac atau membebani CPU dengan beban buatan [D-401]. `git init`, commit [D-22], **membuat branch**, dan **merge branch tiket ke `staging`** [D-35] sudah diizinkan — branch tiket dibuat dari `staging`, nama mengikuti `project_doc/06-code-style.md` §F5 (lihat aturan commit di bawah). Penggabungan beberapa workspace sekaligus dilakukan di branch tetap `pre-staging` (`06-code-style.md` §F5), dan merge `pre-staging` → `staging` **hanya atas izin user** [D-380]; izin D-35 (branch tiket → `staging`) tidak berubah.
- Menyalin nilai `.env` ke dokumen, menampilkannya ke user/laporan, atau meng-commit `.env`. Membaca `.env` **boleh** selama tahap pengembangan [D-21]. Contoh variabel ada di `.env.example`.
- Membaca isi folder `reference/` **selain**:
  - `reference/main_dashboard_ui_reference.png`;
  - `reference/book_appointment_ui_reference.mp4`.
- Menambah paket Composer/npm yang tidak tercantum di `02-trd.md` §2 atau decision log.
- Menambah fitur/halaman yang tidak ada di PRD atau `design/06-screens.md`.
- Menghapus data medis secara permanen (hard delete), memaksa instalasi (`--ignore-platform-reqs`), mematikan test agar hijau.

**Aturan commit [D-22]:** setiap commit **hanya atas nama user** (identitas dari `git config` user). **Dilarang** menambah trailer `Co-Authored-By` Claude atau mencantumkan Claude/AI sebagai kontributor dalam bentuk apa pun (pesan commit, trailer, nama/email author).

## 5. Usulan baru

- Tulis di `project_doc/10-decision-log.md` §2 dengan nomor **DL berikutnya** (lihat baris "Ringkasan status" di file itu), status **Diusulkan**, lalu laporkan ke user.
- Pertanyaan terbuka baru → OQ berikutnya di §4 file yang sama.

## 6. Infrastruktur lokal

```bash
docker compose up -d     # MySQL 8.4, container toothfairy-mysql, 127.0.0.1:3306
docker compose ps        # harus "healthy"

docker compose -f docker-compose.staging.yml up -d --build   # staging (grup toothfairy_staging, http://localhost:8080) [D-394]; langkah lengkap: 02-trd.md §4
```

Database: `toothfairy_poli_gigi` (development), `toothfairy_poli_gigi_testing` (test otomatis). Perintah menjalankan aplikasi, queue, scheduler, dan service WhatsApp: `project_doc/02-trd.md` §4.

## 7. Orkestrasi AI dan pembagian model (aturan ketat)

Aturan user (30 Nov 2026). Wajib diikuti tanpa pengecualian. Bila sebuah butir tidak bisa dipenuhi, berhenti dan tanya user.

**Orchestrator**

- Orchestrator **selalu** memakai **Claude Opus 5.5, effort high** (`claude-opus-5-5`). Ini berlaku juga untuk orchestrator pengganti saat handoff orchestrator: sesi pengganti dimulai dengan model dan effort yang sama.
- Orchestrator hanya merencanakan, menulis spec, meninjau, merge ke `staging`, mencatat, dan melapor ke user. Pekerjaan diserahkan ke worker.

**Pembagian model worker**

| Pekerjaan | Model (Orca `--agent` / `--model` / `--effort`) |
|---|---|
| Menulis kode, biasa | GPT Sol 6.2 medium (`codex` / `gpt-6.2-sol` / `medium`) **atau** Claude Sonnet 5.5 medium (`claude` / `claude-sonnet-5-5` / `medium`) |
| Menulis kode, kompleks | Claude Sonnet 5.5 high (`claude` / `claude-sonnet-5-5` / `high`) |
| Menulis kode, sangat kompleks | Claude Opus 5.5 medium (`claude` / `claude-opus-5-5` / `medium`) |
| Menelusuri berkas/folder dan menjalankan test | Claude Haiku 5.5 (`claude` / `claude-haiku-5-5` / effort sesuai kebutuhan, **maksimal `high`**) **atau** GPT Terra 6.2 (`codex` / `gpt-6.2-terra` `[VERIFIKASI]` nama model di Codex / effort sesuai kebutuhan, **maksimal `high`**) |
| Meninjau (baca-saja, mis. sebelum merge ke `staging`) | Claude Opus 5.5 medium (`claude` / `claude-opus-5-5` / `medium`) |
| Menganalisa gambar/video (tangkapan layar, video referensi, cek visual hasil UI) | Claude Opus 5.5 medium (`claude` / `claude-opus-5-5` / `medium`) |

- "Menulis kode" mencakup setiap pekerjaan yang mengubah berkas di repo (kode, test, dokumen).
- Worker penelusur/test **tidak memperbaiki** kode. Hasil test selalu dilaporkan ke orchestrator; orchestrator yang meneruskannya ke worker penulis bila masih perlu perbaikan.
- Worker peninjau hanya membaca dan menulis laporannya sendiri; temuan diteruskan orchestrator ke worker penulis.
- Haiku 5.5 dan GPT Terra 6.2 **tidak dipakai** untuk menganalisa gambar/video. Bila hasil analisa visual sudah terlanjur dibuat model lain, hasil itu diverifikasi ulang oleh Opus 5.5 medium sebelum dipakai.

**Selalu memakai skill Orca**

- Semua delegasi memakai skill Orca (`orchestration` dan `orca-cli`), bukan subagent di luar Orca.
- Sebelum memulai, muat panduan yang sesuai versi Orca yang terpasang dan baca **utuh**: `orca skills get orchestration`, `orca skills get orca-cli`, ditambah referensi yang disebut panduan untuk situasinya (`orca skills get orchestration --reference references/<berkas>.md`).
- Ikuti praktik terbaik di panduan itu: spec lengkap (tujuan, berkas yang boleh diubah, bukti selesai), tidak memantau dengan skrip polling, berkomunikasi lewat `orchestration send`/`reply`, worker selesai dengan `worker_done`.

**Workspace baru untuk setiap perubahan berkas**

- Pekerjaan yang mengubah berkas **selalu** dikerjakan di workspace (worktree) baru buatan Orca, tidak di folder utama:
  `orca orchestration worker-start --environment local --worktree new-child --name <nama> --base-branch staging --agent <agent> --model <model> --effort <effort> --spec-file <spec>`.
- Jangan membuat checkout sendiri (`git worktree add`); biarkan Orca yang membuatnya.
- Worker yang hanya membaca atau menjalankan test tanpa mengubah berkas boleh memakai `--worktree current`.

**Struktur bertingkat (nested)**

- Delegasi ke **worker** (`orca orchestration worker-start`) dilacak orchestrator: worker bertanya lewat `ask` dan melapor dengan `worker_done`.
- Delegasi ke **sesi biasa** (`orca worktree create --agent …` atau `orca agent launch`) adalah penyerahan penuh tanpa laporan balik.
- Pola yang dianjurkan: `new-child` membuat workspace worker **bersarang di bawah** workspace yang memulainya. Bila sebuah sesi yang didelegasikan memulai worker-nya sendiri, worker itu juga dibuat `new-child` di bawah workspace sesi tersebut, sehingga di Orca terlihat bertingkat (orchestrator → sesi → worker).
- Jangan membuat workspace tanpa induk (`new-top-level`/`--no-parent`) kecuali user memintanya.
