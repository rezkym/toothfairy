# Project Documentation — toothfairy

Dokumen acuan pengembangan **Website Pendaftaran & Operasional Poli Gigi Klinik Dr. Edrizal Anis**. Proyek dikerjakan dengan bantuan AI (*vibe coding*), sehingga dokumen ini menjadi **satu-satunya sumber kebenaran**: AI dan developer tidak boleh mengarang hal yang tidak tertulis di sini.

## Urutan baca

| No | File | Isi | Kapan dibaca |
|---|---|---|---|
| 01 | [`01-prd.md`](01-prd.md) | Product Requirements v1.6 [D-394] — kebutuhan produk & 64 keputusan diskusi (+ penyesuaian keputusan user v1.3; v1.4 diselaraskan dengan kode `staging` `d37ed82` [D-276]; v1.5 kalimat persetujuan halaman Daftar memakai nama klinik dari `APP_NAME` [D-278, D-280]) | Selalu, sebagai sumber requirement |
| 02 | [`02-trd.md`](02-trd.md) | Technical Requirements — stack, versi, penyesuaian starter kit, `.env`, scheduler, NFR teknis | Sebelum setup & memilih teknologi |
| 03 | [`03-system-design.md`](03-system-design.md) | Arsitektur, struktur folder, alur request, transisi status, polling, kontrak WhatsApp, notifikasi | Sebelum menulis fitur |
| 04 | [`04-erd.md`](04-erd.md) | Diagram relasi entitas | Saat memahami data |
| 05 | [`05-backend-schema.md`](05-backend-schema.md) | Spesifikasi tabel/kolom/index/constraint + aturan transaksi | Sebelum membuat migration/model |
| 06 | [`06-code-style.md`](06-code-style.md) | Clean code Laravel/React/Node, penamaan, larangan, checklist review | **Sebelum menulis kode apa pun** |
| 07 | [`07-security.md`](07-security.md) | Kontrol keamanan, privasi, OTP, file, audit | Fitur auth, medis, file, admin |
| 08 | [`08-testing.md`](08-testing.md) | Strategi test, pemetaan TC-01..TC-54 ke file test (TC-37 dihapus, D-26) | Setiap tiket |
| 09 | [`09-implementation-plan.md`](09-implementation-plan.md) | Milestone M0–M13 dan tiket berurutan; M13 (Fase 4: Data Table TanStack untuk delapan daftar, dokter tidak walk-in; **selesai** (T13.1–T13.11), keputusan D-265..D-275; rencana `microtask/m13-fase-4.md`); M12 (Fase 3: eksperimen masuk `staging`, tabel/paginasi/cari, UI kit, menu) **selesai**, keputusan D-252..D-264; T10.0 selesai (MT-T10.0-01..03 selesai) [D-240]. M11 selesai (T11.1–T11.10; MT-T10.6-01 dikerjakan jalur M11, D-247; T11.8 audit log dokter/asisten D-250 dan T11.10 tujuh temuan kecil D-251 selesai 18 Nov 2026); M10 selesai (T10.5–T10.7 dikerjakan jalur M11, D-247–D-249); sisa M9 ditunda (D-241) | Memilih pekerjaan berikutnya |
| 10 | [`10-decision-log.md`](10-decision-log.md) | Keputusan user & usulan tim (status Disetujui/Diusulkan) | Sebelum mengerjakan tiket yang terdampak usulan |
| 11 | [`11-glossary.md`](11-glossary.md) | Istilah, nama enum/role/permission, label UI | Saat memberi nama apa pun |
| — | [`design/`](design/README.md) | Kebutuhan UI/UX: analisis referensi, design token, layout, komponen, toast, alur booking, kebutuhan per halaman, teks UI & aksesibilitas | **Sebelum membuat tampilan apa pun** |
| — | [`microtask/`](microtask/README.md) | Pecahan tiket M0–M13 menjadi 288 baris microtask pada indeks (M13: `microtask/m13-fase-4.md` untuk T13.1–T13.7; T13.8–T13.11 tercatat di catatan jalur H–L, `microtask/jalur/m13-h-catatan.md` … `m13-l-catatan.md`) (jumlah per milestone di `microtask/README.md`), dengan indeks, dependensi dan status blokir (MT-T11.8-01..03 D-250, MT-T11.10-01..06 D-251, M12 D-252..D-256, M13 D-265, D-271, D-273, D-274; MT-T13.1-05, MT-T13.3-03/-04, MT-T13.4-03/-04, MT-T12.1-05/-06 susulan). | Memilih pekerjaan berikutnya untuk satu agent |
| — | [`microtask/jalur/`](microtask/jalur/m12-a-catatan.md) | Catatan per jalur paralel (M10–M13; M13: [`m13-a`](microtask/jalur/m13-a-catatan.md) … [`m13-l`](microtask/jalur/m13-l-catatan.md)): bukti merah/hijau, test yang harapannya berubah "lama → baru + D-xx", tabel verifikasi, dan kebutuhan perubahan dokumen; bahan T12.8 (M12) dan T13.7 (M13) untuk menyelaraskan dokumen ini | Saat menyelaraskan dokumen setelah satu jalur selesai |

File di root repo:

| File | Isi |
|---|---|
| [`../README.md`](../README.md) | Pintu masuk proyek di GitHub: tujuan, fitur per peran, teknologi, arsitektur, alur pengembangan, tautan dokumen; tanpa cara setup [D-397] |
| [`../SOUL.md`](../SOUL.md) | Karakter AI pembantu + karakter produk [D-14] |
| [`../AGENTS.md`](../AGENTS.md) | Aturan kerja operasional untuk AI coding |
| [`../DESIGN.md`](../DESIGN.md) | Pintu masuk desain: 10 aturan emas + peta `design/` |
| [`../CLAUDE.md`](../CLAUDE.md) | Satu baris `@AGENTS.md` agar Claude Code memuat aturan yang sama [DL-51] |

## Label sumber di semua dokumen

| Label | Arti |
|---|---|
| `[PRD §x]` / `[PRD AUTH-01]` / `[PRD Q50]` | Berasal dari `01-prd.md` (bagian, requirement ID, atau nomor keputusan diskusi) |
| `[D-xx]` | Keputusan user, lihat decision log §1 |
| `[DL-xx]` | Usulan tim; **cek statusnya** di decision log §2 sebelum dikodekan |
| `[KIT]` | Fakta isi `laravel/react-starter-kit` yang sudah dicek |
| `[VERIFIKASI]` | Belum dicek langsung; wajib dicek saat implementasi lalu dokumen diperbarui |
| `[TERBUKA OQ-xx]` | Belum diputuskan; jangan diisi tebakan |

## Aturan memperbarui dokumen

1. Perubahan kontrak (schema, enum, route, permission, alur) → perbarui dokumen terkait **dalam pekerjaan yang sama** dengan kodenya.
2. Setiap keputusan/usulan baru → entri baru di `10-decision-log.md`; jangan mengubah keputusan lama diam-diam.
3. Bila dua dokumen bertentangan: PRD (keputusan terbaru user) > decision log (Disetujui) > dokumen 02–09, 11. Laporkan pertentangan ke user lalu perbaiki dokumennya.
4. `01-prd.md` hanya diubah atas permintaan user (naikkan versi PRD).

## Riwayat

| Tanggal | Perubahan |
|---|---|
| 2026-11-06 | `PRD_Website_Pendaftaran_Poli_Gigi_Dr_Edrizal_v1.2.md` dipindah ke `01-prd.md` (isi identik). Dokumen 02–11 dibuat (baseline v1.0). Container MySQL `toothfairy-mysql` dibuat. |
| 2026-11-06 | Folder `design/` (01–07) + `SOUL.md`, `AGENTS.md`, `DESIGN.md`, `CLAUDE.md` dibuat (D-14..D-18, DL-46..DL-52); TRD, system design, code style, testing, implementation plan disesuaikan. |
| 2026-11-06 | OQ-22 dijawab (D-19: panel notifikasi di tempat, halaman notifikasi pasien dihapus; DL-53 Diusulkan), OQ-23 dijawab (D-20: label status WhatsApp). |
| 2026-11-06 | Folder `microtask/` dibuat: 73 tiket M0–M9 dipecah menjadi 163 microtask (README + 10 file per milestone). Dokumen lain tidak diubah. |
| 2026-11-06 | Keputusan user D-21..D-33 dicatat dan semua dokumen + microtask diselaraskan: `.env` boleh dibaca (D-21); git diizinkan, commit hanya atas nama user (D-22); undangan 1–30 hari, sekali pakai (D-23); reset manual tanpa SOP oleh dokter/asisten/Superadmin, DL-39 diganti (D-24); visibilitas oleh asisten berdelegasi (D-25); satu topik dikeluarkan dari MVP, nomor OPS-06/NFR-16/TC-37/T8.5 ditandai dihapus (D-26); PRD v1.3 (D-27); 12 celah diberi tiket, termasuk tiket baru T2.8, T4.10, T5.7 dan halaman `staff/appointments/show` (D-28); urutan tiket (D-29); perbaikan glossary & `.env.example` (D-30); DL-53 disetujui (D-31); DL-54 disetujui + tiket T6.3a (D-32); konfirmasi D-33. ID microtask T5.1 bergeser (MT-T5.1-01 = migration `visits`). Microtask 163 → 169 (tiket baru T2.8, T4.10, T5.7, T6.3a). |
| 2026-11-07 | D-34: 4 temuan kecil penyelarasan diperbaiki — `users.email` nullable di T1.2; judul MT-T3.1-03 tanpa `\|`; migration `appointments` (MT-T4.1-01) dipindah sebelum T3.2; catatan instal k6 di `02-trd.md` §4. Jumlah microtask tetap 169. |
| 2026-11-07 | D-35: 5 jawaban user — membuat branch boleh (konvensi `06-code-style.md` §F5), branch tetap `staging` (dari `main` setelah T0.2), branch tiket dari `staging` dan merge ke `staging` boleh langsung, push tetap dilarang, merge ke `main` hanya atas izin user; password sementara akun dokter/asisten buatan Superadmin = `12345678` (konstanta yang sama dengan akun pasien sementara); tombol "Ubah jadwal" di `staff/appointments/show`; baris komentar `.env.example` lama dipertahankan; nama key undangan `invite_valid_days_*` final. Jumlah microtask tetap 169. |
| 2026-11-07 | D-36: hasil audit keselarasan A/B/C diperbaiki — odontogram bisa ditampilkan dokter/asisten berizin + permintaan izin tampilan; token reset manual (`manual_password_resets`, halaman `auth/reset-code`); M7 setelah M6; konstanta tunggal `App\Support\TemporaryPassword::VALUE` di T1.7; TDD wajib dan penempatan test diperbaiki; 13 rekomendasi orchestrator disetujui; ERD, TRD (paket service), key `config/clinic.php`, rujukan §, dan teks usang diperbaiki. Microtask 169 → 170 (T7.5 dipecah). |
| 2026-11-07 | D-37: izin tampil oleh asisten = izin tetap (dikonfirmasi); Vitest + React Testing Library ditambahkan untuk test-first komponen React (microtask baru MT-T0.4-03, total 171), pengecualian TDD dihapus; satu agent pemeriksa baca-saja diizinkan. |
| 2026-11-07 | D-38: delegasi wajib punya tanggal berakhir (bagian OQ-09); UAT bersama klinik setelah seluruh pekerjaan selesai; internet tersedia. HANDOFF diperbarui untuk sesi baru. |
| 2026-11-16 | Penyelarasan dokumen dengan kode (D-237 butir 6, D-238): kode menjadi patokan dan dokumen disesuaikan lewat anotasi dan teks pengganti; isi microtask dan D-xx lama tidak ditulis ulang. Tiga butir yang kodenya perlu diperbaiki (batas percobaan kode undangan, audit log dokter/asisten, tinggi tombol/isian) dikerjakan di Fase 2: batas percobaan dan tinggi tombol di M10, audit log di M11 (D-238, D-239). |
| 2026-11-22 | M12 jalur J (T12.8b): dokumen sistem diselaraskan dengan hasil M12 (D-252..D-263) — `05` dan `04` (tabel `periodontal_measurements`, `patient_dentition_preferences`, enum, cast surface), `03` (kontrak dua `PUT` baru, props `odontogram_detail`/`odontogram_dentition`, props daftar berpaginasi `{data, links, meta}` + `filters.q`, `app/Support`, keluarga request pencarian, komponen kit), `06` (§B7a daftar berpaginasi, pengecualian `style` odontogram D-261, tema D-252), `07`, `08` (§3a pola test M12, test baru, harapan berubah), `11` (istilah periodontal, jenis gigi). Dokumen desain (`DESIGN.md`, `design/*`) dikerjakan jalur I; rincian dan sisa `[VERIFIKASI]` di `microtask/jalur/m12-j-catatan.md`. |
| 2026-11-23 | M13 jalur G (T13.7): dokumen diselaraskan dengan hasil M13 (D-265..D-270) — `design/04` (§7.1a Data Table, §7.3 antrean dengan ruang tetap, §7.7), `design/06` (delapan halaman: urut kolom, pilih baris), `design/07` (§2b teks Data Table dan `getRowLabel`; §5 `aria-sort`, area sentuh, perhentian Tab), `design/03` §6, `03` ("Urut kolom daftar": kunci query, whitelist per halaman, galat validasi 302 + `errors.sort` untuk GET biasa dan 422 untuk JSON; props audit log `logs {data, meta, links}`; `app/Support/ListSort`; `components/data-table`), `06` (§B7a, §C2), `07` (urut kolom tidak membocorkan data klinis), `08` (§3a butir 9–11, jalur M13 T13.3–T13.7, harapan test yang berubah, F2 per jalur), `11`, `DESIGN.md`. Rincian dan daftar koreksi untuk dokumen milik orchestrator: `microtask/jalur/m13-g-catatan.md`. |
| 2026-11-23/24 | M13 jalur H–L (T13.8–T13.11): aksi massal, target sentuh, tabel bergaris dan keadaan kosong, seeder uji pendaftaran dan kunjungan; keputusan D-271..D-275; OQ-48b, OQ-50, OQ-52, OQ-53 terjawab. |
| 2026-11-24 | Penyelarasan seluruh dokumen dengan kode `staging` `d37ed82` [D-276]: PRD v1.4, `02`–`08`, `11`, `design/*`, `DESIGN.md`; berkas arsip (`microtask/m*-*.md`, `microtask/jalur/*`, `serah-terima/*`) tidak diubah. |
| 2026-11-25 | Perbaikan temuan penyelarasan [D-278..D-281]: satu sumber nama klinik (`APP_NAME`), merek kerangka publik teks saja (tanpa ikon logo, area sentuh tautan merek 44/40px), nomor HP walk-in terformat, angka batas pendaftaran dari config, batas login ke config, kerapian kecil; PRD v1.5; dokumen teknis dan desain diselaraskan (rincian: `08-testing.md` bagian D-278). |
| 2026-11-30 | Integrasi Data Table [D-285..D-299]: `ready-to-staging` dan `experimental/datatable-shadcn` digabung di branch `chore/integrasi-staging-datatable`; keputusan semua tabel daftar menjadi Data Table, paginasi bawaan 10 + `per_page`, cari otomatis tanpa tombol "Cari", teks jumlah daftar dihapus, bar atas, pemilih tanggal dengan pilihan cepat, paginasi bernomor, paket `react-day-picker` + `@radix-ui/react-popover`, hapus fungsi mati, ukuran tombol dan baris tabel (D-285..D-299; OQ-60..OQ-61); dokumen diselaraskan, termasuk `08-testing.md` §3b dan catatan `microtask/jalur/integrasi-dt-catatan.md`. Test lama diselaraskan setelah dokumen; status masuk `staging` dicatat orchestrator setelah merge. |
| 2026-12-03 | Integrasi `pre-staging` [D-380..D-389]: tiga branch (datatable `experimental/delegasi-tab`, profil pasien `experimental/profil-pasien-dua-kolom`, kalender asisten v2 `experimental/kalender-asisten-v2`) digabung berurutan ke branch tetap `pre-staging` (D-380); paket `@dnd-kit/sortable` dan `@dnd-kit/utilities` disahkan (D-381); perapian gelombang 1 tanpa mengubah perilaku: props kalender yang tidak dipakai dihapus (D-382), enam komponen kalender dipecah (D-383), logika "sesi sejak awal hari ini" disatukan (D-384), test lebar Browser dan asersi kelas diselaraskan (D-385), JSON detail dan riwayat kalender masuk matriks IDOR (D-386), pengecualian Select membungkus punya tiga pemakai (D-387), komentar yang kini salah diperbaiki (D-388), pelanggaran aturan tertulis lain dirapikan (D-389); OQ-110 mencatat saran peninjau yang belum dikerjakan; "Ringkasan status" `10-decision-log.md` ditulis ulang (keputusan berikutnya D-390, OQ-111, DL-60); catatan status di `09-implementation-plan.md`; rujukan `08-testing.md` §3c/§3d kalender menjadi §3i/§3j. Status: di `pre-staging`; penggabungan ke `staging` menunggu izin user. |
| 2026-12-04 | Grup container staging `toothfairy_staging` [D-394]: `docker-compose.staging.yml`, `docker/staging/`, `whatsapp-service/Dockerfile`, `.env.staging.example`; `HOST` service WhatsApp dari env; seeder demo juga di `staging` (production tetap tidak); TRD §1, §2.3, §4 "Staging dengan Docker", §5; keputusan berikutnya D-396. Dikerjakan di `experimental/docker-staging`. Lanjutan W1b [D-394 butir 5, D-395]: kata sandi minimal 8 karakter tanpa syarat tambahan di semua mode termasuk production (`07-security.md` §2); PRD dinaikkan ke v1.6 (data demo fiktif juga di staging, tidak pernah di production, atas izin user). |
| 2026-12-04 | Rilis staging `v0.0.1-alpha` ke GitHub [D-397]: `README.md` root baru, workflow `.github/workflows/tests.yml` diganti agar menjalankan F2 penuh (MySQL 8.4, PHP 8.5, Node 24); `02-trd.md` §4 "CI GitHub Actions", `08-testing.md` §4 dan §6, `10-decision-log.md` D-397 (keputusan berikutnya D-398), teks versi Baileys di diagram `03-system-design.md` §1 menjadi 7.0.1. |
| 2026-12-05 | Akar dua test yang gagal di GitHub [D-398]: test nama cabang D-53 memakai pola `$_ENV`/`$_SERVER`/`putenv` (harapan tetap), preload huruf subset latin di `app.blade.php` + aturan pemuatan huruf di `design/02` §6.1, test kartu info membandingkan tinggi hanya kartu yang sebaris (dan mengukur setelah huruf termuat), langkah CI "Catat huruf di runner"; `10-decision-log.md` D-398 (keputusan berikutnya D-399), `08-testing.md` §4 dan §6, `02-trd.md` §4. Dikerjakan di `experimental/ci-akar-dua-test`. |
| 2026-12-05 | Test ringan di laptop, suite penuh hanya di GitHub [D-401]: `AGENTS.md` §3/§4, `SOUL.md` A3, `06` §F2/§F5, `08` §6 (angka terukur CI), `09` §0 butir 5; push branch kerja diizinkan, alur PR → CI hijau → merge `--no-ff` ke `staging` oleh orchestrator. |
| 2026-12-05 | Lapisan test halaman [D-402]: `08` §0 (baris jenis test per pekerjaan) dan §3 D-111 butir 1 — isi halaman diuji Vitest halaman + Feature `assertInertia`; Browser hanya alur kritis, tata letak terhitung, keyboard/fokus, integrasi. Tidak ada test diubah. |
| 2026-12-05 | CI dipecah [D-403]: `.github/workflows/tests.yml` menjadi job `cek`, `php`, `browser` (3 shard `--shard=i/3`, `--processes=4`) dan `ci` penutup; artifact junit/tangkapan layar per job; `02` §4 "CI GitHub Actions" dan `08` §6 diselaraskan. |
| 2026-12-05 | Tanda jenis komponen kit [D-404]: `data-variant` pada `Button`, `Alert`, `PaginationLink`; `data-tone`/`data-variant` pada `Badge`; test Vitest dan Browser membaca tanda itu, bukan kelas warna; `06` §C6/§E, `08` §3 dan §3a butir 6, OQ-110 (RT-S1) diperbarui. |
| 2026-12-05 | Perampingan test Browser selesai [D-405]: `it()` Browser 854 → 531, pola K1/`tabUntilFocused`/`*_SETTLED`/larangan `->screenshot()` tanpa asersi/sabotase `.tsx` wajib `npm run build`/warna terhitung lewat probe token menjadi aturan; `08` §3 butir 10–15, §3l (peta rujukan Browser), §4 "D-401..D-405", §6 (angka terukur CI); `02-trd` §4 (hasil run `47527226386`); OQ-110 (RT-S5 sebagian, RF-2 terselesaikan). |

## Infrastruktur lokal yang sudah ada

```bash
docker compose up -d      # MySQL 8.4 — 127.0.0.1:3306, container toothfairy-mysql
docker compose ps         # status harus "healthy"
```

Database: `toothfairy_poli_gigi` (development) dan `toothfairy_poli_gigi_testing` (automated test). Kredensial di `.env` root (tidak di-commit; contoh di `.env.example`).
