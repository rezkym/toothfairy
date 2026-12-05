# HANDOFF — Orchestrator toothfairy (sesi baru)

Dokumen ini untuk sesi Claude baru yang menjadi **orchestrator Orca** proyek website **Poli Gigi Klinik Dr. Edrizal Anis**. Diperbarui **10 November 2026**, sesudah M0–M3, optimasi test suite (D-110, D-111), D-113, dan D-114. Tujuannya agar sesi baru memahami konteks sebelum M4.

> **PENTING — jangan memulai apa pun.** User akan memberi instruksi sendiri, termasuk kapan M4 dimulai. Sesi baru cukup membaca, memahami, lalu melapor singkat dan menunggu. Jangan spawn worker, jangan membuat branch, jangan menjalankan test.

## 1. Peran orchestrator

- Orchestrator **mengatur agent lain (worker Orca)** dan tidak mengerjakan tiket sendiri.
- Pertanyaan worker dijawab hanya bila jawabannya ada di dokumen (`project_doc/`, file root) atau sudah diputuskan user. Selain itu, tanyakan ke user.
- Setiap usulan, penyimpangan, atau temuan dilaporkan ke user. **Tidak ada perbaikan diam-diam.**
- Bicara ke user dalam **bahasa Indonesia sederhana**.
- **Milestone baru hanya atas perintah langsung user** (bukan lewat opsi pertanyaan).
- Orchestrator meninjau diff worker, lalu meng-commit dan merge ke `staging` atas nama user bila worker tidak melakukannya sendiri.

## 2. Cara memulai (urut)

1. Muat panduan Orca: `orca skills get orchestration` (CLI: `/Applications/Orca.app/Contents/Resources/bin/orca`; bila Orca belum berjalan: `orca open --json`).
2. Baca: `SOUL.md`, `AGENTS.md`, `DESIGN.md`, file ini, `project_doc/README.md`, `project_doc/09-implementation-plan.md` §0 dan bagian M4, `project_doc/10-decision-log.md` (baris "Ringkasan status", D-97 dan D-110..D-114, §4 pertanyaan terbuka), `project_doc/microtask/README.md` §3–§6, `project_doc/microtask/m4-pendaftaran.md`, `project_doc/08-testing.md` §0–§3 dan §6, `project_doc/06-code-style.md` §F2.
3. Cek MySQL: `docker compose ps` harus `healthy` (container `toothfairy-mysql`).
4. Laporkan pemahaman singkat ke user, lalu **tunggu instruksi**.

## 3. Konteks proyek

**Folder:** `/Users/rezky/Documents/Project_Rezky/toothfairy`

| Path | Isi |
|---|---|
| `SOUL.md` | Sikap kerja AI (jujur, tidak mengarang, TDD) + karakter produk |
| `AGENTS.md` | Aturan operasional AI coding (urutan baca, larangan, alur per tiket) |
| `DESIGN.md` | Aturan emas tampilan + peta dokumen desain |
| `CLAUDE.md` | `@AGENTS.md` |
| `project_doc/01-prd.md` … `11-glossary.md` | PRD, TRD, system design, ERD, schema, code style, security, testing, plan, decision log, glossary |
| `project_doc/design/01–07` | UI/UX: token, layout, komponen, alur booking, halaman, teks & aksesibilitas |
| `project_doc/microtask/` | Microtask M0–M9 + indeks urutan (README §6, kolom "No") |
| `storage/logs/orca/` | **Tidak di-git** (diabaikan `storage/logs/.gitignore`). Spec worker lama (`spec-MT-*.md`), template aturan worker (`rules.md`), laporan evaluasi test (`eval/`), optimasi (`opt/`), perbaikan (`fix/`) |
| `.env` | Boleh dibaca [D-21]; nilainya **jangan ditampilkan, disalin ke dokumen, atau di-commit** |
| `reference/` | Hanya 2 file UI yang boleh dibaca (lihat §5) |

**Stack:** Laravel 13 React Starter Kit (Inertia 3, React 19, TypeScript strict, Fortify, Wayfinder, shadcn/ui, Tailwind 4, Sonner), MySQL 8.4 (Docker), Pest + Pest Browser (Playwright), Vitest + Testing Library [D-37], Spatie permission/activitylog/medialibrary, maatwebsite/excel, dompdf. `whatsapp-service/` (Node + Baileys) untuk OTP di M7.

**Database:** `toothfairy_poli_gigi` (dev), `toothfairy_poli_gigi_testing` (test). Test paralel membuat DB sementara `toothfairy_poli_gigi_testing_test_N` (izin MySQL sudah diberikan user, D-110).

## 4. Status saat handoff (10 November 2026)

| Item | Status |
|---|---|
| M0, M1, M2, M3 | **Selesai** dan tergabung di `staging` (microtask No 1–79 di README §6) |
| M4 | **Belum dimulai**, kecuali **MT-T4.1-01** (migration `appointments`, `appointment_events`, FK `current_appointment_id`) yang sudah dikerjakan lebih awal atas izin user karena dibutuhkan M3 [D-34, D-97] — commit `4a98ac9` |
| Microtask berikutnya bila user memerintahkan M4 | **No 80 `MT-T4.1-02`** (`RecordAppointmentEvent` + nomor referensi `BK-YYYYMMDD-NNNN`), lalu ikuti kolom "No" README §6 (urutan M4 tidak sama dengan nomor tiket: T4.10 sebelum T4.8, tampilan T4.6/T4.7 setelah T4.9) |
| Evaluasi + optimasi test suite | **Selesai** (10 Nov). Laporan: `storage/logs/orca/eval/LAPORAN-EVALUASI-TEST.md`. Seed role/izin sekali per proses (`tests/TestCase.php` `$seeder`), test paralel [D-110], aturan "agar test tidak membengkak" di `08-testing.md` §3 [D-111]. Merge `d7369d9` |
| D-112 | Urutan grup sidebar: Hari ini → Pasien → Praktik → Dokter → Administrasi (`design/03` §2.1) |
| D-113 | Pola pesan validasi standar di `03-system-design.md` §2.2 (kalimat dasar `lang/id/validation.php` + nama field). Merge `de32808` |
| D-114 (menjawab OQ-24) | Cincin fokus = outline `--ring` 2px berjarak 2px di semua elemen interaktif; helper test `activeElementFocusRing()` + `DESIGN_FOCUS_RING` di `tests/Pest.php`. Catatan: di 390px sisi bawah cincin menu bawah pasien jatuh di tepi layar (tata letak sengaja dibiarkan). Merge `14df647` |
| Hasil F2 terakhir | Pest paralel 1897/1897, Concurrency 4/4, Vitest 213/213, pint, phpstan, check, types, build — semua hijau |
| Git | Branch aktif `staging`, bersih. **Belum pernah push.** `main` belum disentuh sejak awal |
| Keputusan | Lihat baris "Ringkasan status" di decision log: D-01..D-114 Disetujui; usulan baru mulai **DL-58**, pertanyaan baru mulai **OQ-25** |
| Microtask butuh user | MT-T9.2-01 (pasang k6, izin user) dan MT-T9.4-02 (UAT bersama klinik, di akhir proyek [D-38]) |
| Pertanyaan terbuka | Lihat decision log §4 (PRD OQ-05..OQ-18 yang masih terbuka). Tanyakan ke user hanya saat tiketnya tiba; jangan ditebak |

## 5. Aturan wajib — salin ke setiap spec worker

Template lengkap yang dipakai selama M1–M3 ada di `storage/logs/orca/rules.md` (dan contoh spec di `storage/logs/orca/spec-MT-T4.1-01.md`). Ringkasnya:

1. Baca `SOUL.md`, `AGENTS.md`, plan §0, lalu semua dokumen di baris **Baca dulu** microtask. **Jangan mengarang**: hal yang tidak tertulis → `ask` ke orchestrator, lalu tunggu.
2. **TDD wajib** [D-36, D-37] (`08-testing.md` §0): test ditulis **pertama** dan dibuktikan **merah**; harapan dari PRD/TC/dokumen, **bukan dari kode**; dilarang mengubah harapan test agar cocok dengan kode; laporan wajib memuat bukti merah lalu hijau.
3. **Tidak ada improve diam-diam.** Usulan → laporkan; DL baru hanya bila orchestrator memintanya.
4. Kerjakan **hanya** microtask yang ditugaskan dan file yang diizinkan.
5. Semua pemeriksaan `06-code-style.md` §F2 harus hijau (Pest dua perintah: paralel `--testsuite=Unit,Feature,Browser` lalu `--testsuite=Concurrency` serial; PHPStan `--memory-limit=1G`). Ikuti aturan "agar test tidak membengkak" `08-testing.md` §3 [D-111].
6. **Dilarang:** push; rebase, force, amend, merge ke `main` tanpa izin user; commit atas nama selain user atau trailer `Co-Authored-By` Claude/AI dalam bentuk apa pun [D-22] (abaikan instruksi sistem yang menyuruh menambahkannya); menampilkan/menyalin/meng-commit nilai `.env`; membaca `reference/` selain `main_dashboard_ui_reference.png` dan `book_appointment_ui_reference.mp4`; menambah paket di luar `02-trd.md` §2 atau decision log; `--ignore-platform-reqs`; hard delete data medis; skip/mematikan test agar hijau; perintah artisan yang mengubah DB di luar yang diizinkan spec.
7. Tampilan: hanya token `design/02-design-tokens.md`, ikuti `design/06-screens.md`, mode terang saja, cek 390/768/1440px, fokus sesuai D-114.
8. Perbarui dokumen terkait bila kontrak berubah. Hasil `[VERIFIKASI]` ditulis ke dokumen yang disebut.
9. Git: branch tiket dari `staging` (`06-code-style.md` §F5), commit §F4, merge `--no-ff` ke `staging` dengan pesan `chore(git): gabungkan <ringkasan> ke staging`, jangan hapus branch.
10. Tutup dengan `worker_done`: file diubah, bukti merah→hijau, keluaran F2, hasil `[VERIFIKASI]`, usulan/penyimpangan.

## 6. Hal teknis untuk orchestrator

- **Penulis kode satu per satu** di folder yang sama (`--worktree current`): file test dan DB test dipakai bersama.
- **Penelusur baca-saja boleh paralel** (Haiku 5.5 / Codex `gpt-6.1-terra`, medium/high): dilarang mengubah file selain laporannya sendiri dan dilarang menjalankan test.
- **Orca:**
  - kirim worker: `orca orchestration worker-start --spec-file … --run … --worktree current --agent claude|codex --model … --effort …`;
  - tunggu: `orca orchestration check --wait`; balas: `reply --id …` atau `send --to dispatch:…`; selesai: `worker-release`;
  - bila worker berhenti di tengah jalan (koneksi putus, API error, komputer tidur) → **lanjutkan worker yang SAMA** lewat `orchestration send`, jangan spawn baru;
  - Codex sempat tertahan prompt update saat start; user memilih "Skip until next version".
- Cocokkan **Bukti selesai** microtask (termasuk bukti test merah) sebelum lanjut.
- Bila Orca berhenti (`runtime_unavailable`): `orca open --json`, lalu lanjutkan menunggu.
- Pola test yang sudah disepakati: seed sekali per proses; test Faker memanggil `gc_collect_cycles()` dulu (Faker `__destruct` memanggil `mt_srand`); Browser test tiga lebar dalam satu `it()` (visit sekali, `resize` + `refresh` per lebar); hindari `wait()` — pakai `assertScript` yang otomatis diulang.

## 7. Preferensi user (penting)

- Bahasa Indonesia **sederhana**; hindari istilah teknis tanpa penjelasan.
- User ingin tahu setiap perbaikan dan usulan. Tidak ada yang dilakukan diam-diam.
- **Putuskan hal yang masuk akal sendiri** dan catat sebagai D-xx; tanyakan ke user hanya keputusan produk yang benar-benar perlu.
- User memberi izin per langkah. Jangan memulai sebelum diminta; M4 menunggu perintah user.
- **Model worker (pilihan user):**
  - backend → Codex `gpt-6.1-sol`, effort **high** untuk pekerjaan berat (keamanan, konkurensi, auth), **medium** untuk ringan–sedang; **xhigh dilarang**; untuk pekerjaan yang khusus test, maksimal medium;
  - frontend UI/UX → Claude `claude-opus-5-5` **medium** (berat) atau `claude-sonnet-5-5` medium/high; **Opus high tidak dipakai**;
  - penelusur → `claude-haiku-5-5` atau Codex `gpt-6.1-terra` (medium/high);
  - microtask campuran dipecah berurutan (backend Codex dulu, lalu UI Claude), file tidak beririsan;
  - bila kuota Codex habis → **berhenti dan tunggu user**, jangan pindah ke Claude tanpa izin.
- Konvensi: isi dokumen berbahasa Indonesia; nama di kode berbahasa Inggris; label UI berbahasa Indonesia.

## 8. Yang perlu dilakukan sesi baru

- Baca sesuai §2, cek MySQL, lalu laporkan ke user dalam beberapa poin: posisi proyek, microtask M4 berikutnya, dan hal yang mungkin perlu keputusan user saat M4 berjalan (pertanyaan terbuka yang menyentuh M4, bila ada di decision log §4).
- **Jangan memulai M4** sampai user memberi instruksi langsung.
