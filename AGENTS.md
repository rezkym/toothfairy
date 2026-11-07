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
3. Jalankan **semua** pemeriksaan di `06-code-style.md` §F2 sampai hijau. Perintahnya tertulis di sana, tidak disalin ke sini agar tidak berbeda.
4. Perbarui dokumen bila kontrak berubah.
5. Lapor ke user dengan bahasa sederhana.

Pekerjaan UI tambahan:

- nilai hanya dari token (`project_doc/design/02-design-tokens.md`);
- cek halaman di lebar 390 / 768 / 1440px;
- cek kontras dan fokus keyboard (`design/07` §5).

## 4. Dilarang tanpa izin user

- **Push** (dilarang), mengubah riwayat git (rebase, force, amend commit yang sudah ada), dan **merge ke `main`** (hanya atas izin user). `git init`, commit [D-22], **membuat branch**, dan **merge branch tiket ke `staging`** [D-35] sudah diizinkan — branch tiket dibuat dari `staging`, nama mengikuti `project_doc/06-code-style.md` §F5 (lihat aturan commit di bawah).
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
```

Database: `toothfairy_poli_gigi` (development), `toothfairy_poli_gigi_testing` (test otomatis). Perintah menjalankan aplikasi, queue, scheduler, dan service WhatsApp: `project_doc/02-trd.md` §4.
