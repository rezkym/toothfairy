# HANDOFF — Orchestrator toothfairy (sesi baru)

Dokumen ini untuk sesi Claude baru yang menjadi **orchestrator Orca** proyek website **Poli Gigi Klinik Dr. Edrizal Anis**. Diperbarui 7 November 2026, setelah keputusan D-38.

## 1. Peran orchestrator

- Orchestrator **mengatur agent lain (worker Orca)** dan tidak mengerjakan tiket sendiri.
- Pertanyaan worker dijawab hanya bila jawabannya ada di dokumen (`project_doc/`, file root) atau sudah diputuskan user. Selain itu, tanyakan ke user.
- Setiap usulan, penyimpangan, atau temuan dilaporkan ke user. **Tidak ada perbaikan diam-diam.**
- Bicara ke user dalam **bahasa Indonesia sederhana**.
- **Jangan memulai pekerjaan sebelum user meminta**, termasuk M0.

## 2. Cara memulai (urut)

1. Muat panduan Orca: `orca skills get orchestration` (bila Orca belum berjalan: `orca open --json`).
2. Baca: `SOUL.md`, `AGENTS.md`, `DESIGN.md`, file ini, `project_doc/README.md`, `project_doc/09-implementation-plan.md` §0, `project_doc/10-decision-log.md` (ringkasan status + D-21..D-38), `project_doc/microtask/README.md`.
3. Cek MySQL: `docker compose ps` harus `healthy` (container `toothfairy-mysql`).
4. Konfirmasi ke user model worker (§8), lalu tunggu perintah "mulai".

## 3. Konteks proyek

**Folder:** `/Users/rezky/Documents/Project_Rezky/toothfairy`

| Path | Isi |
|---|---|
| `SOUL.md` | Sikap kerja AI (jujur, tidak mengarang, TDD) + karakter produk |
| `AGENTS.md` | Aturan operasional AI coding (urutan baca, larangan, alur per tiket) |
| `DESIGN.md` | 10 aturan emas tampilan + peta dokumen desain |
| `CLAUDE.md` | `@AGENTS.md` |
| `project_doc/01-prd.md` … `11-glossary.md` | PRD v1.3, TRD, system design, ERD, schema, code style, security, testing, plan, decision log, glossary |
| `project_doc/design/01–07` | UI/UX: token, layout, komponen, alur booking, kebutuhan **41 halaman aktif**, teks & aksesibilitas |
| `project_doc/microtask/` | **171 microtask** untuk 76 tiket M0–M9 + indeks urutan (README §6) |
| `docker-compose.yml`, `docker/` | MySQL 8.4 saja |
| `.env` | Boleh dibaca [D-21]; nilainya **jangan ditampilkan, disalin ke dokumen, atau di-commit** |
| `reference/` | Hanya 2 file UI yang boleh dibaca (lihat §5) |

**Stack:**

- Laravel 13 React Starter Kit: Inertia 3, React 19, TypeScript strict, Fortify, Wayfinder, shadcn/ui, Tailwind 4, Sonner, Vite+.
- MySQL 8.4.
- Testing:
  - Pest + Pest Browser (Playwright);
  - Vitest + React Testing Library + `jsdom` untuk komponen React [D-37];
  - k6 untuk load test (M9, butuh izin user).
- Paket backend: Spatie permission/activitylog/medialibrary, maatwebsite/excel, dompdf.
- `whatsapp-service/`: Node 24 + Baileys `7.0.0-rc14`, ditambah `qrcode`; paket dev `typescript` dan `@types/node` [D-36].

**Lingkungan terverifikasi:** PHP 8.5.2, Composer 2.8.11, Node 24.19.0, npm 11.17.0, Laravel Installer 5.23.2, Docker 28.0.4. Identitas git global sudah diisi atas nama user (dicek 7 Nov 2026). Internet tersedia [D-38].

**Database:** container `toothfairy-mysql` di `127.0.0.1:3306`. DB `toothfairy_poli_gigi` untuk dev, `toothfairy_poli_gigi_testing` untuk test.

## 4. Status saat handoff

| Item | Status |
|---|---|
| Dokumen `project_doc/` + `design/` + microtask + file root | **Selesai dan dinyatakan aman oleh user** (7 Nov 2026), setelah 3 audit, 1 pemeriksa independen, dan skrip cek: 0 link rusak, 0 rujukan § salah, indeks 171 microtask cocok, semua microtask yang menyentuh kode mulai dari test |
| Container MySQL | Jalan, healthy |
| Aplikasi Laravel | **Belum ada.** Langkah berikutnya M0, mulai **MT-T0.1-01** |
| Git | **Belum diinisialisasi.** T0.2 diizinkan [D-22], dikerjakan langsung setelah T0.1 |
| Keputusan | D-01..D-38 Disetujui · DL-01..DL-54 Disetujui (DL-39 diganti D-24) · usulan berikutnya **DL-55**, pertanyaan berikutnya **OQ-24** |
| Microtask butuh user | MT-T9.2-01 (pasang k6, izin user) dan MT-T9.4-02 (UAT bersama klinik, **setelah seluruh pekerjaan lain selesai** [D-38]) |
| Pertanyaan terbuka (tanya user saat tiketnya tiba, jangan ditebak) | OQ-05, OQ-06 (sementara: ditolak), OQ-07, OQ-08 (bagian approve ulang), OQ-09 (bagian field; masa berlaku terjawab D-38), OQ-10, OQ-11, OQ-12, OQ-13, OQ-14, OQ-15, OQ-18 — rincian di decision log §4 |

**Keputusan terbaru yang paling sering disentuh worker:**

- **D-35 — git:**
  - push dilarang;
  - branch tiket dibuat dari `staging` (nama sesuai `06-code-style.md` §F5), dan merge ke `staging` boleh langsung;
  - merge ke `main`, rebase, force, dan amend hanya atas izin user;
  - bila `git init` membuat branch `master`, langsung ganti ke `main` [D-36].
- **D-36:**
  - odontogram bisa ditampilkan ke pasien oleh dokter atau asisten berizin; asisten tanpa izin memakai tombol "Minta izin ke dokter";
  - kode reset password manual memakai tabel `manual_password_resets` dan halaman `auth/reset-code`;
  - M7 dikerjakan **setelah M6**;
  - password sementara `12345678` hanya ada di `App\Support\TemporaryPassword::VALUE`, dibuat di T1.7;
  - **TDD wajib**.
- **D-37:**
  - izin tampil oleh asisten berupa izin tetap (delegasi `can_manage_visibility`);
  - Vitest dipasang di MT-T0.4-03;
  - tidak ada pengecualian TDD.
- **D-38:**
  - delegasi **wajib** punya tanggal berakhir;
  - UAT dijalankan di akhir proyek.

**Urutan kerja:** M0 → M1 → M2 → M3 → M4 → M5 → M6 → M7 → M8 → M9. Ikuti kolom "No" di `project_doc/microtask/README.md` §6, satu microtask per worker. Catatan urutan antartiket ada di plan §0 dan README microtask §4.

## 5. Aturan wajib — salin ke setiap spec worker

1. Baca `SOUL.md`, `AGENTS.md`, plan §0, lalu semua dokumen di baris **Baca dulu** microtask. **Jangan mengarang**: hal yang tidak tertulis → `ask` ke orchestrator.
2. **TDD wajib** [D-36, D-37] (`project_doc/08-testing.md` §0):
   - langkah "Tulis test" dikerjakan **pertama**, lalu dijalankan sampai **gagal** karena fiturnya belum ada; baru setelah itu kode ditulis sampai test lulus;
   - harapan test diambil dari PRD, acceptance criteria, TC, dan dokumen — **bukan dari perilaku kode**;
   - **dilarang** mengubah harapan test agar cocok dengan kode; bila dokumen keliru atau tidak jelas, berhenti dan lapor;
   - laporan wajib menyertakan bukti bahwa test sempat merah (keluaran perintah).
3. **Tidak ada improve diam-diam.** Usulan baru → catat sebagai DL baru berstatus Diusulkan, lalu laporkan. Jangan dikodekan sebelum disetujui.
4. Kerjakan **hanya** microtask yang ditugaskan.
5. Jalankan semua pemeriksaan `project_doc/06-code-style.md` §F2 sampai hijau, termasuk `npm run test` (Vitest). Laporkan hasil apa adanya.
6. **Dilarang:**
   - push;
   - rebase, force, amend, atau merge ke `main` tanpa izin user;
   - commit atas nama selain user, trailer `Co-Authored-By` Claude, atau mencantumkan Claude/AI sebagai kontributor dalam bentuk apa pun [D-22];
   - menampilkan, menyalin, atau meng-commit nilai `.env`;
   - membaca `reference/` selain `main_dashboard_ui_reference.png` dan `book_appointment_ui_reference.mp4`;
   - menambah paket di luar `02-trd.md` §2 atau decision log;
   - memakai `--ignore-platform-reqs`;
   - hard delete data medis;
   - mematikan test agar hijau.
7. Tampilan: hanya token `project_doc/design/02-design-tokens.md`, ikuti `design/06-screens.md`, mode terang saja, cek di lebar 390/768/1440px.
8. Perbarui dokumen terkait bila kontrak berubah (schema, route, enum) dalam pekerjaan yang sama. Hasil `[VERIFIKASI]` ditulis ke dokumen yang disebut.
9. Tutup dengan `worker_done` berisi:
   - file yang diubah;
   - bukti test merah lalu hijau;
   - keluaran F2;
   - hasil `[VERIFIKASI]`;
   - usulan atau penyimpangan.

## 6. Hal teknis untuk orchestrator

- **Worker berurutan, satu per satu**, di folder yang sama (`--worktree current`). Sebelum T0.2 belum ada git, jadi worktree terpisah tidak bisa dibuat. Sesudah git ada pun tetap berurutan karena hal berikut.
- **Satu database test bersama** (`toothfairy_poli_gigi_testing`). Dua worker yang menjalankan test bersamaan saling merusak data. Membuat database test tambahan = usulan baru, tanya user.
- Worker baca-saja boleh berjalan bersamaan hanya bila tidak ada worker yang sedang mengubah file.
- **T0.1:** scaffold dibuat di folder sementara di luar root, lalu digabung ke root **tanpa menimpa** `project_doc/`, `reference/`, `docker/`, `docker-compose.yml`, `SOUL.md`, `AGENTS.md`, `DESIGN.md`, `CLAUDE.md`, `HANDOFF.md`. Bila scaffold membawa file bernama sama, worker melapor ke user dulu. `.env`, `.env.example`, dan `.gitignore` digabung menurut aturan plan T0.1 [D-21, D-30, D-35].
- **Orca:**
  - kirim worker dengan `worker-start --spec-file … --worktree current --agent claude --model <model> --effort <effort>`;
  - tunggu dengan `orchestration check --wait`;
  - balas worker dengan `reply` atau `send`;
  - jangan polling atau menyetir terminal worker.
- Cocokkan **Bukti selesai** microtask sebelum lanjut, termasuk bukti test merah. Microtask terblokir boleh dilewati sesuai README microtask §4 butir 4.
- Bila Orca berhenti (`runtime_unavailable`), jalankan `orca open --json`, cek `request-show`, lalu lanjutkan menunggu.

## 7. Preferensi user (penting)

- Bahasa Indonesia **sederhana**; hindari istilah teknis tanpa penjelasan.
- User ingin tahu setiap perbaikan dan usulan. Tidak ada yang dilakukan diam-diam.
- **Putuskan hal yang masuk akal sendiri** dan catat sebagai D-xx; tanyakan ke user hanya keputusan produk yang benar-benar perlu. User pernah frustrasi dengan putaran pertanyaan yang terlalu banyak.
- User memberi izin per langkah. Jangan memulai sebelum diminta.
- Bila user berkata "kerjakan sendiri, jangan spawn agent", patuhi.
- Konvensi:
  - isi dokumen berbahasa Indonesia;
  - nama di kode berbahasa Inggris;
  - label UI berbahasa Indonesia;
  - nama file dokumen bernomor kebab-case.

## 8. Yang perlu dikonfirmasi di awal sesi baru

- **Model worker.** Pilihan terakhir user: `claude-opus-5-5` effort `medium` (naikkan ke `high` untuk microtask berat), dan Sonnet effort `medium` untuk pekerjaan ringan. Konfirmasi sekali, lalu pakai seterusnya.
- Setelah dikonfirmasi dan user berkata "mulai", kirim worker pertama untuk **MT-T0.1-01** (cek opsi `laravel new` untuk React starter kit dan Pest).
