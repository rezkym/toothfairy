# 05 — Gaya kode, bahasa, dan alur kerja

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana kode PHP (Laravel), TypeScript/React, dan Node ditulis di proyek ini, bagaimana nama diberikan, apa yang dilarang, dan bagaimana pemeriksaan lokal, commit, branch, serta review berjalan. |
| Sumber kebenaran | `pint.json`, `phpstan.neon`, `vite.config.ts` (blok `lint` dan `fmt`), `tsconfig.json`, `whatsapp-service/tsconfig.json`, `composer.json` dan `package.json` (`scripts`), `app/`, `resources/js/`, `whatsapp-service/src/`, `.github/workflows/tests.yml` (hanya untuk merujuk perintah) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [05-code-style-laravel.md](05-code-style-laravel.md) (§3), [05-code-style-react.md](05-code-style-react.md) (§4), [README.md](README.md) (peta tugas, aturan dokumen, indeks istilah), [_root/AGENTS.md](_root/AGENTS.md), [_root/SOUL.md](_root/SOUL.md), [02-architecture.md](02-architecture.md) §Struktur folder dan §Alur request, [03-data-model.md](03-data-model.md), [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis, [06-testing.md](06-testing.md), [07-environments.md](07-environments.md), [09-open-items.md](09-open-items.md), [design/05-ux-writing.md](design/05-ux-writing.md) |

Berkas ini wajib dibaca sebelum menulis kode. Peta folder dan contoh kelas per lapisan ada di [02-architecture.md](02-architecture.md) §Struktur folder dan tidak diulang di sini. Contoh kode ditulis dengan `path:baris` dan diambil dari repo; aturan yang tidak punya contoh "salah" di kode ditulis tanpa contoh salah. Aturan dokumen (satu pemilik per topik, berhenti dan lapor bila dua sumber bertentangan): [README.md](README.md) §Aturan dokumen.

Alat pemeriksa wajib (bersih tanpa peringatan): Pint preset `laravel` (`pint.json:2`), Larastan level 7 (`phpstan.neon:13`), `vp check` (lint + format, `denyWarnings` di `vite.config.ts:53`), `tsc --noEmit` (`package.json:11`). Inventaris paket dan versi alat ada di [07-environments.md](07-environments.md) dan [02-architecture.md](02-architecture.md) §Stack.

## Daftar isi

Berkas ini dipecah menurut batas ukuran per berkas; isi tidak dibuang.

| Bagian | Isi | Berkas |
|---|---|---|
| 1 | Prinsip | [05-code-style.md](05-code-style.md) |
| 2 | Bahasa dan penamaan | [05-code-style.md](05-code-style.md) |
| 3 | Laravel (route, controller, Action, FormRequest, Policy, model, daftar, enum, resource, job, waktu) | [05-code-style-laravel.md](05-code-style-laravel.md) |
| 4 | React + TypeScript (komponen, token, `style`, komponen kit, data, form, navigasi) | [05-code-style-react.md](05-code-style-react.md) |
| 5 | Node (whatsapp-service) | [05-code-style.md](05-code-style.md) |
| 6 | Larangan | [05-code-style.md](05-code-style.md) |
| 7 | Alur kerja dan checklist review (pemeriksaan lokal, commit, branch) | [05-code-style.md](05-code-style.md) |
| 8 | Keputusan & alasan (semua bagian) | [05-code-style.md](05-code-style.md) |

## 1. Prinsip

### 1.1 Sikap kerja

Sikap kerja lengkap ada di [_root/SOUL.md](_root/SOUL.md). Ringkasan nilai yang berlaku untuk kode:

| Nilai | Artinya |
|---|---|
| Tidak mengarang | Setiap pernyataan teknis punya sumber (dokumen, kode, hasil perintah). Yang belum dicek ditulis `[VERIFIKASI]`, yang belum diputuskan ditulis sebagai hal terbuka. |
| Bertanya bila ragu | Requirement tidak jelas, bertentangan, atau bertafsir ganda: tanya user, bukan menebak. |
| Tidak improve diam-diam | Perbaikan atau tambahan di luar permintaan dicatat sebagai usulan di [09-open-items.md](09-open-items.md) (bagian usulan yang menunggu user) dan dilaporkan; kode yang bergantung padanya dikerjakan setelah disetujui. |
| Melapor apa adanya | Test gagal dilaporkan gagal beserta keluarannya; langkah dilewati dilaporkan dilewati. |
| Menjaga rahasia | Nilai `.env` tidak ditulis ke dokumen, laporan, atau commit; hanya nama variabel. |
| Sederhana lebih dulu | KISS, DRY, YAGNI (§1.2). Tanpa kode mati dan tanpa lapisan abstraksi "untuk jaga-jaga". |
| Test adalah bukti | Test ditulis dari dokumen (TDD) dan dijalankan merah sebelum kode fitur; harapan test tidak diubah agar cocok dengan kode. Alur: [06-testing.md](06-testing.md) §Strategi. |

### 1.2 Lima prinsip

| Prinsip | Artinya dalam proyek ini |
|---|---|
| KISS | Pilih solusi paling sederhana yang benar; pakai fitur bawaan Laravel, React, dan kit sebelum menulis sendiri. |
| DRY | Satu aturan bisnis ditulis di satu tempat (enum, Action, `ClinicClock`, config). Duplikasi kecil di tampilan boleh bila menyatukannya membuat kode sulit dibaca. |
| YAGNI | Hanya bangun yang diminta dokumen produk. Tanpa abstraksi untuk kebutuhan yang belum ada. |
| Readable | Kode dibaca seperti kalimat; nama menjelaskan maksud. |
| Maintainable | Mengubah satu aturan cukup mengubah satu berkas, dan ada test yang menjaganya. |

### 1.3 Fungsi dan alur

- Satu fungsi satu tugas. Target 20 baris logika; lebih dari 40 baris dipecah atau diberi alasan jelas.
- Early return atau guard clause, bukan `if` bersarang.
- Paling banyak 3–4 parameter; lebih dari itu kirim objek atau array tervalidasi (`FormRequest::validated()`).
- Tidak mengubah parameter input secara diam-diam.
- Tanpa flag argument; buat dua method yang jelas.

Contoh benar (`app/Actions/Appointments/ApproveAppointment.php:36–41`): urutan guard otorisasi, transisi status, lalu aturan sesi; tiap pelanggaran berhenti di tempat dengan galat yang jelas.

```php
Gate::forUser($approver)->authorize('approve', $currentAppointment);
$currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Registered);

if (! $session->isOpenForApproval()) {
    throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
}
```

Contoh lain: `app/Jobs/SendPasswordResetOtp.php:60–62` (return awal bila tantangan OTP sudah tidak berlaku).

### 1.4 Komentar

- Kode menjelaskan apa; komentar hanya menjelaskan mengapa (alasan bisnis, rujukan ID kebutuhan, jebakan teknis). Contoh: `ApproveAppointment.php:25` dan `:67`.
- Rujuk ID kebutuhan (`BOOK-03`, `AUTH-11`) bila aturan tidak jelas dari kode.
- Tanpa komentar yang mengulang kode dan tanpa TODO tanpa pemilik.
- PHPDoc hanya untuk informasi yang tidak bisa diungkapkan tipe native (mis. `@return list<string>`, `@param Builder<Appointment>`), seperti `app/Models/Appointment.php:80`.

### 1.5 Penanganan error

| Situasi | Cara | Contoh di kode |
|---|---|---|
| Input atau aturan bisnis yang bisa diperbaiki pengguna | `ValidationException::withMessages([...])` dengan pesan Indonesia dari `lang/id/*.php`; tampil di dekat isian (status 422 untuk JSON, 302 dengan `errors` untuk Inertia) | `ApproveAppointment.php:39–41`; `AppointmentStatus.php:95–108` |
| Tanpa izin atau peran | Policy menolak: 403 | `AppointmentPolicy.php:46–48` |
| Di luar lingkup (data yang pemanggil tidak berhak tahu keberadaannya) | Policy `Response::denyAsNotFound()` atau `findOrFail` dengan binding terlingkup: 404 | `AppointmentPolicy.php:50–51` |
| Gagal integrasi (WhatsApp) | Lempar exception spesifik; job menangani retry; UI menampilkan status jujur | `SendPasswordResetOtp.php:64–72` (`WhatsappServiceUnavailable`) |
| Bug atau kondisi mustahil | Biarkan exception muncul (tidak ditangkap) agar terlihat di log | — |

Pesan untuk pengguna: bahasa Indonesia, sopan, menyebut apa yang bisa dilakukan, dan tidak membocorkan data pribadi. Teks baku UI: [design/05-ux-writing.md](design/05-ux-writing.md). Aturan 403 vs 404 di sisi keamanan: [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis; pola test: [06-testing-konvensi.md](06-testing-konvensi.md) §Status HTTP penolakan: 403 dan 404.

## 2. Bahasa dan penamaan

Istilah domain dan enum tidak didefinisikan di sini: nilai enum dan label tampilannya milik `domains/<NN-nama>/spec.md` §6; label UI baku milik [design/05-ux-writing.md](design/05-ux-writing.md); istilah komponen milik `design/04-components/*`; istilah navigasi milik [design/03-layout-navigation.md](design/03-layout-navigation.md) §Istilah navigasi. [README.md](README.md) §Indeks istilah hanya menautkan.

### 2.1 Bahasa

| Lapisan | Bahasa | Contoh |
|---|---|---|
| Dokumen proyek | Indonesia | dokumen ini |
| Nama di kode (class, function, variabel, tabel, kolom, enum, route name, permission) | Inggris | `ApproveAppointment`, `pending_approval`, `staff.appointments.approve` |
| Teks yang tampil di layar (label, pesan galat, notifikasi) | Indonesia | `'Menunggu Persetujuan'` (`AppointmentStatus.php:22`) |
| Komentar kode | Indonesia atau Inggris, konsisten per berkas; hanya menjelaskan mengapa | `ApproveAppointment.php:25` |

### 2.2 Konvensi nama

Nama deskriptif, boleh panjang, tanpa singkatan yang tidak umum.

| Jenis | Konvensi | Contoh di kode |
|---|---|---|
| Variabel | Kata benda, camelCase (PHP dan TS) | `$nextQueueNumber` (`ApproveAppointment.php:45`) |
| Boolean | Awalan `is`, `has`, `can`, `should` | `isOpenForApproval()` (`app/Models/AppointmentSession.php:56`), `hasActivePractice()` (`:46`) |
| Function / method | Kata kerja + objek | `ensureCanTransitionTo()` (`AppointmentStatus.php:95`), `lateDeadline()` (`app/Support/ClinicClock.php:33`) |
| Collection / array | Jamak | `$sessions` (`ApproveAppointment.php:26`), `$practices` (`AppointmentApprovalController.php:34`) |
| Class | Kata benda, PascalCase | `AppointmentPolicy`, `ClinicClock` |
| Action | KataKerja + Objek, satu method `handle()` | `ApproveAppointment` |
| Enum | Case PascalCase, nilai snake_case, di `app/Enums/` | `case PendingApproval = 'pending_approval';` (`AppointmentStatus.php:9`) |
| Konstanta PHP | SCREAMING_SNAKE_CASE | `PER_PAGE_OPTIONS` (`app/Support/ListPagination.php:17`) |
| Berkas React | kebab-case, sama dengan nama komponen | `follow-up-status-badge.tsx` |
| Komponen React | PascalCase | `FollowUpStatusBadge` |
| Hook | `use` + kata benda atau kerja | `usePolling` (`resources/js/hooks/use-polling.ts`) |
| Tipe props | `<Komponen>Props` bila dipisah dari fungsi; tipe sebaris boleh untuk props pendek | `follow-up-status-badge.tsx:7–15` (sebaris) |
| Route name | `area.resource.action` | `staff.appointments.approve` (`routes/staff.php:69`) |
| Kolom DB | snake_case, satuan di nama | `late_after_minutes` (`database/migrations/2026_11_08_052239_create_doctors_table.php:16`) |
| Timestamp | `*_at` (datetime), `*_on` (date) | `approved_at` (`ApproveAppointment.php:49`), `due_on` (`lang/id/validation.php:203`) |
| Tabel DB | Jamak, snake_case; FK `<model>_id`, `<peran>_user_id` | `approved_by_user_id` (`ApproveAppointment.php:48`); aturan DB umum: [03-data-model.md](03-data-model.md) §Aturan DB umum |

Singkatan yang boleh: `id`, `url`, `otp`, `fdi`, `nik`, `pdf`, `csv`, `xlsx`, `uuid`, `http`, `api`. Selain itu tulis lengkap.

### 2.3 Nama kelas, berkas, route, dan test per jenis

| Jenis | Pola nama | Contoh di kode |
|---|---|---|
| Controller | `<Resource><Aksi>Controller` di `app/Http/Controllers/<Area>/` | `Staff/AppointmentApprovalController` |
| FormRequest | `<Aksi><Resource>Request` | `Staff/ApproveAppointmentRequest` |
| Policy | `<Model>Policy` | `AppointmentPolicy` |
| Resource | `<Audiens/Isi>Resource` | `PatientVisitResource` |
| Command | `<Aksi>Command`; signature `app:<kata-kerja>-<objek>` | `MarkLateAppointmentsCommand`, `app:mark-late-appointments` (`app/Console/Commands/MarkLateAppointmentsCommand.php:10`) |
| Notifikasi | Kata kerja lampau + objek | `AppointmentApproved` |
| Test Pest | Deskripsi `it('...')` bahasa Indonesia, kode Inggris, ID kebutuhan di awal deskripsi bila relevan | aturan penulisan: [06-testing-konvensi.md](06-testing-konvensi.md) §Penulisan test PHP (Pest) |
| Test Vitest | `*.test.tsx` di samping komponen | `resources/js/hooks/use-polling.test.tsx` |

Permission Spatie: `resource.action`, huruf kecil, kebab-case untuk kata majemuk (mis. `appointments.manage`, `medical-records.view`; `database/seeders/RoleAndPermissionSeeder.php:22`). Permission hanya menjawab "boleh melakukan jenis aksi ini"; batas dokter, cabang, dan pasien diperiksa di Policy. Daftar role, permission, dan matriks akses milik [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md); hak berasal dari role dan lingkupnya (cabang Admin, profil dokter, penugasan asisten), tidak dari izin langsung per akun (lihat §8).

Enum backed `string` ada di `app/Enums/`; label UI diambil dari `label()` bila enum memilikinya ([05-code-style-laravel.md](05-code-style-laravel.md) §3.10). Tipe data dan enum di database: [03-data-model.md](03-data-model.md) §Aturan DB umum.

### 2.4 Pesan validasi

Pesan validasi Indonesia dirakit dari kalimat dasar per aturan di `lang/id/validation.php` (pola `:Attribute wajib disetujui.`, `lang/id/validation.php:15`), nama atribut yang terbaca di bagian `attributes` (`lang/id/validation.php:198`), dan parameter aturan di FormRequest. Pesan khusus yang tidak bisa dirakit ditulis literal di berkas `lang/id/*.php` terkait, bukan di FormRequest. Kata baku dan pola kalimat: [design/05-ux-writing.md](design/05-ux-writing.md).

## 3. Laravel

Aturan kode PHP dan Laravel (gaya dasar, route, controller, Action, FormRequest, Policy, model, daftar berpaginasi, enum, resource, database, konfigurasi, job, waktu) ada di [05-code-style-laravel.md](05-code-style-laravel.md).

## 4. React + TypeScript

Aturan kode TypeScript dan React (gaya dasar, struktur komponen, penulisan kelas dan token, atribut `style`, komponen kit dan Data Table, data, form, navigasi, state, aksesibilitas) ada di [05-code-style-react.md](05-code-style-react.md).

## 5. Node (whatsapp-service)

Kontrak HTTP, idempotensi, dan path kode service: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §8 Path kode.

- TypeScript `strict`, ESM, hanya sintaks yang dapat dihapus tipenya (tanpa `enum` dan `namespace`; `erasableSyntaxOnly`), impor relatif memakai ekstensi `.ts` (`whatsapp-service/tsconfig.json:6–9`). Node (`engines` `>=24`) menjalankan `.ts` langsung tanpa langkah build: `node --env-file-if-exists=.env src/server.ts` (`whatsapp-service/package.json:6–8`). Contoh impor: `import('./whatsapp-connection.ts')` (`src/server.ts:546–547`), `import { maskPhone } from '../src/mask-phone.ts'` (`test/mask-phone.test.ts:4`).
- Pakai union string, bukan enum: `export type ConnectionState = 'connected' | 'disconnected' | 'needs_pairing';` (`src/whatsapp-connection.ts:9`).
- Berkas kecil per tanggung jawab; tanpa framework: server memakai `node:http` (`src/server.ts:3–11`).
- `async/await`; setiap `catch` mencatat error terklasifikasi (`errorClass`, `src/server.ts:107–109`) dan mengembalikan respons yang jelas (`src/server.ts:293–297`); tidak ada promise yang dibiarkan tanpa penanganan (`src/server.ts:494–503` menangkap kegagalan handler dan menjawab 500).
- Konfigurasi dari environment divalidasi saat start; service menolak start bila secret kosong atau konfigurasi tidak valid (`readConfig`, `src/server.ts:71–105`; penolakan `:535–540`).
- Log tanpa isi OTP dan tanpa nomor lengkap: log lewat satu fungsi `consoleLog` berbentuk JSON (`src/server.ts:513–526`), dan nomor disamarkan dengan `maskPhone` (`src/mask-phone.ts:10–16`, `6281234567890` menjadi `6281****7890`). Satu fungsi log itu adalah satu-satunya pemakai `console.log` di service.
- Test memakai `node:test` dan `node:assert/strict`; pembungkus `describe` dan `test` diawali `void` (`test/mask-phone.test.ts:8–9`) agar lolos aturan lint promise tanpa penanganan. Perintah: `npm --prefix whatsapp-service run typecheck` dan `npm --prefix whatsapp-service test` (`package.json:7–8`). Cara menjalankan: [06-testing.md](06-testing.md) §Cara menjalankan.
- Pemeriksaan statis akar (`npm run check`) ikut memeriksa `whatsapp-service/**/*.ts` (konfigurasi `vite.config.ts` tidak mengecualikan folder itu) [VERIFIKASI: tidak dijalankan pada penulisan dokumen ini].
- Skrip pemasangan paket tidak dijalankan: `.npmrc` di akar repo berisi `ignore-scripts=true` (`.npmrc:1`) dan CI memasang service dengan `--ignore-scripts` (`.github/workflows/tests.yml:70`). [VERIFIKASI: belum diuji apakah npm memakai `.npmrc` akar untuk perintah yang dijalankan di dalam `whatsapp-service/`; `whatsapp-service/.npmrc` tidak ada.] Aturan instalasi: [07-environments.md](07-environments.md) §Lokal.

## 6. Larangan

| Larangan | Keterangan | Dijaga oleh |
|---|---|---|
| Dead code | Kode dikomentari, fungsi, komponen, route, atau prop tak terpakai, import tak terpakai, `console.log`, `dd()`, `dump()`, `ray()` tersisa: hapus, riwayat ada di git | Lint (`vp check`), review; tidak ada `dd(` atau `ray(` di `app/` dan `routes/` |
| Silent failure | `catch` kosong, `catch` yang hanya `return null` atau `false` tanpa log dan tanpa pemberitahuan, `@` error suppression, `?? ''` untuk menutupi data yang seharusnya ada; galat dilempar ke atas atau dicatat dan ditampilkan jujur | Review; tidak ada `catch` kosong di `app/`, `resources/js/`, dan `whatsapp-service/src/` |
| Magic number atau string untuk aturan bisnis | Pakai enum, konstanta, atau `config('clinic.*')` (`5`, `60`, `12`, `'pending_approval'` tidak muncul sebagai literal di logika) | Review; `config/clinic.php` |
| Over-engineering | Repository pattern, Service generik, interface untuk satu implementasi, `BaseAction`, design pattern tanpa kebutuhan nyata | Review |
| Spaghetti | Fungsi dengan lebih dari satu tanggung jawab, `if` bersarang lebih dari dua tingkat, controller berisi query dan aturan bisnis (kecuali halaman baca, [05-code-style-laravel.md](05-code-style-laravel.md) §3.4), komponen React di atas ±200 baris yang mencampur fetch, logika, dan tampilan | Review |
| Fitur yang tidak diminta | Fitur atau perubahan perilaku di luar dokumen tanpa usulan yang disetujui | Review; [09-open-items.md](09-open-items.md) |
| Menonaktifkan pemeriksaan | `@phpstan-ignore`, `// @ts-ignore`, `any`, `eslint-disable`, kecuali ada komentar alasan dan tidak ada alternatif wajar; saat ini tidak ada pemakaian di `app/`, `routes/`, `config/`, `database/`, `bootstrap/`, `resources/js/` (di luar `components/ui/`), dan `whatsapp-service/src/` | Pint, Larastan, `vp check`, `tsc` |
| Mengedit berkas hasil generator | `resources/js/routes/**`, `resources/js/actions/**`, `resources/js/wayfinder/**` ([05-code-style-react.md](05-code-style-react.md) §4.6) | `.gitignore:10–12`, `vite.config.ts:47–50` |
| Inline style di luar pengecualian | [05-code-style-react.md](05-code-style-react.md) §4.4 | Review, penjaga sumber |
| Kelas `dark:` | Hanya mode terang | `tests/Feature/Settings/AppearanceRemovedTest.php:53` |
| Nilai mentah di komponen | Warna hex atau rgb, ukuran piksel arbitrer, bayangan sendiri ([05-code-style-react.md](05-code-style-react.md) §4.3) | Penjaga sumber, checklist §7.3 |
| `env()` di luar `config/*.php` | [05-code-style-laravel.md](05-code-style-laravel.md) §3.13 | Review |
| `Model::unguard()`, `$guarded`, `$fillable` | Pakai `#[Fillable([...])]` ([05-code-style-laravel.md](05-code-style-laravel.md) §3.8) | Review |
| Method `static` untuk logika bisnis | Sulit diuji dan disuntik ([05-code-style-laravel.md](05-code-style-laravel.md) §3.5) | Review |
| `request()`, `auth()`, `session()` di Action | Kecuali adaptor kontrak framework ([05-code-style-laravel.md](05-code-style-laravel.md) §3.5) | Review |
| Raw SQL dengan interpolasi string | Selalu binding | Review |
| Hapus permanen data medis (hard delete) | Aturan: [04-security-privacy.md](04-security-privacy.md) dan [03-data-model.md](03-data-model.md) | Review; `CleanAuditLogs::RETAINED_LOG_NAMES` (`app/Actions/Admin/CleanAuditLogs.php:16`) |
| Menambah paket Composer atau npm tanpa persetujuan | Inventaris di [02-architecture.md](02-architecture.md) §Stack dan [07-environments.md](07-environments.md) | Review |
| Memaksa instalasi (`--ignore-platform-reqs`) | | Review |
| Mematikan test agar hijau atau mengubah harapan test agar cocok dengan kode | Bila dokumen keliru atau tidak jelas, tanya user ([06-testing.md](06-testing.md) §Strategi) | Review |

Aturan perilaku AI (push, merge, baca folder tertentu, orkestrasi) ada di [_root/AGENTS.md](_root/AGENTS.md).

## 7. Alur kerja dan checklist review

### 7.1 Sebelum menulis kode

1. Baca [README.md](README.md) (peta tugas), spec domain terkait (`domains/<NN-nama>/spec.md`), dan berkas ini.
2. Cek apakah sudah ada Action, komponen, atau hook yang bisa dipakai ulang.
3. Bila ada yang tidak jelas atau dua sumber bertentangan: berhenti dan tanya user; jangan mengarang. Bila ingin improve: catat sebagai usulan di [09-open-items.md](09-open-items.md) dan beri tahu user ([README.md](README.md) §Aturan dokumen).
4. Test ditulis lebih dulu dan dipastikan merah ([06-testing.md](06-testing.md) §Strategi).

### 7.2 Pemeriksaan lokal sebelum menyatakan selesai

Pemeriksaan dibagi dua tempat: di Mac hanya pemeriksaan ringan yang berkaitan dengan perubahan; suite penuh hanya di GitHub Actions. Mac pengembang menjadi panas bila suite penuh dijalankan.

Pemeriksaan statis di Mac (semua wajib hijau sebelum push):

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run check
npm run types:check
npm --prefix whatsapp-service run typecheck   # bila menyentuh service
```

Perintah ini sama dengan skrip `composer lint:check` (`composer.json:66–68`) dan `composer types:check` (`:75–77`), serta langkah di CI (`.github/workflows/tests.yml:78`, `:81`, `:91`, `:94`, `:107`). Perbaikan otomatis format: `vendor/bin/pint` dan `npm run check:fix`.

Test yang berkaitan dengan perubahan dijalankan serial atau paling banyak `--processes=2`. Perintah rinci (berkas atau folder test, `--filter`, test Browser per halaman, Concurrency serial, Vitest per berkas, test WhatsApp) ada di [06-testing.md](06-testing.md) §Cara menjalankan dan tidak disalin di sini.

Larangan di Mac: suite penuh (`php artisan test` atau `--parallel` tanpa path atau filter, `--testsuite=Browser` penuh, `npm run test` penuh untuk perubahan kecil), lebih dari `--processes=2`, dan beban CPU buatan. Skrip Composer bawaan `test` dan `ci:check` (`composer.json:69–83`) menjalankan `php artisan test` penuh, jadi tidak dipakai di Mac.

Suite penuh berjalan di GitHub Actions (`.github/workflows/tests.yml`): pemeriksaan kode, test PHP (Unit, Feature, Concurrency), test Browser per shard, dan satu status penutup `ci`; daftar job dan cara membaca hasil: [06-testing.md](06-testing.md) §CI dan [07-environments.md](07-environments.md) §CI GitHub. Test yang gagal hanya di GitHub dicari akarnya (log run, artifact), bukan dilonggarkan.

### 7.3 Checklist review

- [ ] Nama jelas sesuai §2; tanpa singkatan aneh; istilah domain sesuai [README.md](README.md) §Indeks istilah.
- [ ] Tanpa dead code, debug output, komentar kode lama, import tak terpakai.
- [ ] Tanpa `catch` kosong; galat tidak ditelan.
- [ ] Aturan bisnis hanya di satu tempat; tanpa magic number.
- [ ] Otorisasi diperiksa di server (Policy) termasuk scope; 403 untuk tanpa izin dan 404 untuk di luar lingkup ([05-code-style-laravel.md](05-code-style-laravel.md) §3.7).
- [ ] Data ke frontend lewat Resource whitelist; tanpa field sensitif bocor.
- [ ] Query tanpa N+1; agregasi di SQL.
- [ ] Transaksi dan kunci untuk operasi kuota, antrean, dan penomoran.
- [ ] Test untuk jalur sukses, gagal, dan otorisasi.
- [ ] UI hanya token (tanpa hex atau ukuran mentah), komponen kit dipakai ([05-code-style-react.md](05-code-style-react.md) §4.5), satu tombol utama per layar, status berupa teks, keadaan memuat/kosong/galat ada.
- [ ] Daftar berpaginasi dan cari memakai `ListPagination`, `ListSearch`, `ListSort`, dan keluarga `SearchListRequest` ([05-code-style-laravel.md](05-code-style-laravel.md) §3.9); jumlah query tidak tumbuh seiring jumlah baris.
- [ ] UI dicek di lebar 390, 768, dan 1440 px tanpa scroll horizontal; fokus keyboard terlihat; label dan galat terhubung ([design/06-accessibility.md](design/06-accessibility.md)).
- [ ] Dokumen pemilik topik diperbarui di perubahan yang sama bila kontrak berubah ([README.md](README.md) §Aturan dokumen).

### 7.4 Commit

Format: `<tipe>(<modul>): <ringkasan bahasa Indonesia, kalimat perintah>`.

- Tipe: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`.
- Modul wajib (nama area atau domain, mis. `booking`, `delegasi`, `git`, `update`).
- Satu commit satu perubahan logis.
- Commit hanya atas nama user (identitas dari `git config`). **Dilarang** menambah trailer `Co-Authored-By` atau mencantumkan Claude, Codex, atau AI lain sebagai kontributor dalam bentuk apa pun (pesan, trailer, nama atau email author). Bila alat menambah trailer otomatis, hapus sebelum commit.

Contoh dari riwayat repo: `test(delegasi): per-page 390px dipakai dengan klik nyata di Browser keyboard [D-402]` (`275c5c4`), `chore(git): gabungkan test/rampingkan-sisa ke staging` (`bb23313`), `docs(update): perbaiki 06-testing sesuai tinjauan G3 (nama pecahan 06-testing-*)` (`ce393fd`).

Rujukan standar: [Conventional Commits 1.0.0](https://www.conventionalcommits.org/en/v1.0.0/). Aturan proyek lebih ketat daripada standar itu (modul wajib, enam tipe, ringkasan berbahasa Indonesia, satu perubahan logis, larangan atribusi AI). Penanda perubahan tidak kompatibel (`!` sebelum titik dua atau footer `BREAKING CHANGE:`) belum diatur: lihat §Hal terbuka di bawah.

### 7.5 Branch dan alur menuju `staging`

Branch dibuat dari `staging`, satu branch per tiket. Format nama: `<tipe>/<id-tiket>-<ringkasan-kebab-case>`.

- Tipe sama dengan commit (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`).
- ID tiket huruf kecil; titik pada ID tiket diganti tanda hubung. Contoh: `feat/t1-5-registrasi-hp` (tiket T1.5). Branch lama yang memakai titik di ID (mis. `docs/t8.6-seeder-sesi-uji`) tetap sah menurut Git dan tidak diganti nama; branch baru memakai tanda hubung.
- Branch tetap: `main`, `staging`, dan `pre-staging`. `pre-staging` adalah tempat menggabungkan beberapa workspace sekaligus beserta penyelesaian konfliknya sebelum masuk `staging` (merge `--no-ff` berurutan, gerbang pemeriksaan per langkah).

Alur:

| Situasi | Alur | Izin |
|---|---|---|
| Satu branch kerja menuju `staging` | Push branch kerja, buka PR ke `staging`, tunggu CI GitHub hijau (run dipantau), orchestrator merge `--no-ff` ke `staging` lalu push `staging` ([_root/AGENTS.md](_root/AGENTS.md)) | Membuat branch, push branch kerja, dan merge branch tiket ke `staging` diizinkan |
| Beberapa workspace sekaligus | Branch fitur atau experimental, `pre-staging` (merge `--no-ff` berurutan, gerbang per langkah), `staging` (`--no-ff`), `main` | Merge `pre-staging` ke `staging` hanya atas izin user; tiket biasa tidak wajib lewat `pre-staging` |
| Ke `main` | Hanya atas izin user | Push dan merge ke `main` hanya atas izin user |

Tidak ada tanpa izin user: mengubah riwayat git (rebase, force, amend commit yang sudah ada). Pemeriksaan lokal sebelum push: §7.2.

Rujukan standar: [GitHub flow](https://docs.github.com/en/get-started/using-github/github-flow) (nama branch pendek dan deskriptif) dan [aturan nama ref Git](https://git-scm.com/docs/git-check-ref-format). Format proyek lebih ketat (tipe, ID tiket, tanda hubung) dan tetap sah menurut Git.

### 7.6 Hal terbuka

- Penanda perubahan tidak kompatibel pada pesan commit (`!` atau `BREAKING CHANGE:`) diputuskan tersendiri: OQ baru, nomor diberikan [09-open-items.md](09-open-items.md) (bagian §OQ).
- Pembersihan asersi kelas Tailwind di test: OQ-110 ([09-open-items.md](09-open-items.md) §OQ).
- Ambang lebar panel inspector odontogram (17,5 rem): OQ-120 ([09-open-items.md](09-open-items.md) §OQ).
- Pekerjaan kode terpisah yang ditulis di bagian ini ([05-code-style-laravel.md](05-code-style-laravel.md) §3.10, [05-code-style-react.md](05-code-style-react.md) §4.3), beserta pekerjaan terpisah lain yang berkaitan dengan gaya kode (mencopot paket yang terbukti tidak dipakai, mencopot Chisel, menghapus command `inspire`, memperbaiki komentar PHPStan di workflow, menghapus entri `.gitattributes` usang, menyelaraskan identitas `composer.json` dan `package-lock.json`): dicatat di [09-open-items.md](09-open-items.md); inventaris paket dan alat milik [07-environments.md](07-environments.md).

## 8. Keputusan & alasan

Format: `D-xx — alasan satu kalimat`. Keputusan ini sengaja dan tidak boleh "diperbaiki balik" tanpa keputusan baru.

**Bahasa, penamaan, prinsip**

- D-01 — dokumen berbahasa Indonesia, nama di kode Inggris, label UI Indonesia, agar penamaan seragam dan istilah UI sesuai pengguna.
- D-17 — hanya mode terang; halaman appearance dan varian `.dark` kit dihapus.
- D-36 (6g) — angka aturan bisnis dipusatkan di `config/clinic.php` (alasan tidak tertulis di sumber).
- D-113 — pesan validasi Indonesia dirakit dari kalimat dasar dan nama field yang terbaca, agar perakitan pesan standar dapat ditelusuri.
- D-444 — tanpa izin atau peran = 403, di luar lingkup = 404, sesuai pola Policy yang ada dan praktik OWASP; aplikasi tidak diubah, dokumen diselaraskan.
- D-428 — operasi pada akun sendiri (ubah profil, sandi) cukup dijaga login dan akun sesi (dan sandi lama untuk sandi), karena target operasi selalu akun sesi.
- D-439 — hak akses hanya dari role dan lingkupnya, izin langsung per akun dihapus, agar hak tidak tersebar; operasi khusus Superadmin tetap mensyaratkan role.
- DL-03 — dilarang Repository pattern, Service generik, dan abstraksi tanpa kebutuhan nyata (KISS, YAGNI).
- DL-35 — pelanggaran aturan bisnis dipetakan ke `ValidationException` agar galat tampil di dekat isian tanpa penanganan khusus.
- DL-40 — lazy loading dicegah di selain produksi dan tanggal memakai `CarbonImmutable`, agar N+1 terdeteksi sejak dini dan tidak ada mutasi waktu tak sengaja.
- D-469 — UTC langsung di `config/app.php` (`APP_TIMEZONE` tidak dipakai); jam sesi memakai zona cabang, pembersihan memakai zona klinik, dan peta folder serta contoh kelas dipindah ke `02-architecture.md`.
- D-475 — Tidak Hadir melepas kuota dan pemulihan boleh melampaui kuota setelah peringatan dan konfirmasi; kode belum diubah (pekerjaan terpisah).
- D-473 — dokumen mengikuti keadaan aplikasi (mis. skala kalender 80 px, bukan 96 px) dan aturan yang masih berlaku dari keputusan lama dibawa; ambang inspector odontogram 17,5 rem diputuskan terpisah.
- D-468 — format bulan pendek dipusatkan di `format-date.ts` (kode terpisah, tampilan tetap); sumber dilebur ditautkan per topik.
- D-470 — pencatat riwayat pendaftaran adalah pembantu, bukan pola Action; aturan `authorize()` ditulis tanpa jumlah request; `usePolling` hanya untuk data server dan jam lokal kalender dicatat terpisah; aturan nama branch dan format commit proyek dipertahankan; pencopotan paket tak terpakai, Chisel, `inspire`, komentar PHPStan, `.gitattributes`, dan identitas manifest adalah pekerjaan kode terpisah.

**Alat dan paket**

- D-42 — dokumen proyek (`project_doc/**`, `*.md`, `docker-compose*.yml`) dikecualikan dari formatter `vp check` (`vite.config.ts:64–73`); formatter tidak boleh mengubah dokumen.
- D-72 — batas memori PHPStan 1G karena crash konsisten pada 128M menghalangi pemeriksaan; berlaku di perintah dan skrip Composer.
- D-195 (e) — pemeriksaan statis akar mencakup TypeScript service WhatsApp (alasan tidak tertulis di sumber).
- D-196 (f) — `.npmrc` akar `ignore-scripts=true` dipertahankan (alasan tidak tertulis di sumber; analisis skrip paket tidak dibawa).
- D-278 (5) — batas percobaan login dipusatkan di `config/clinic.php` dan ketidakteraturan kecil diselaraskan, tanpa mengubah perilaku.
- D-251 (7) — konstanta ukuran kontrol yang berlebihan pada kit dihapus karena ukuran 44/40 sudah bawaan; sumber aturan ukuran dipertahankan.
- D-282 (3) — UI nomor HP memakai komponen kit yang sudah ada, tanpa komponen atau paket baru, agar tidak ada komponen kembar.

**Komponen, token, dan gaya**

- D-252 — gradasi, kaca, dan bayangan hanya lewat token terdaftar; tema hasil eksperimen yang disetujui menggantikan larangan lama.
- D-285 — semua tabel daftar memakai Data Table; D-265 — urut kolom di server lewat `ListSort` dengan whitelist; D-286 — jumlah baris per halaman dipusatkan di `ListPagination` (bawaan 10); D-287 — cari otomatis 300 ms tanpa tombol, `replace: true`, satu hook; D-255 — pencarian dan paginasi daftar satu pola; alasan: satu cara agar perilaku seragam dan kolom klinis tidak bocor lewat urutan atau cari.
- D-404 — jenis komponen kit ditandai `data-variant` atau `data-tone`; test membaca tanda itu, bukan kelas warna, agar test tidak rapuh terhadap penyesuaian warna.
- D-385 (2) — asersi kelas Tailwind sah hanya untuk kelas tata letak yang tertulis dan penjaga token atau kit; pembersihan lainnya OQ-110.
- D-261 (2–4), D-278 (4) — odontogram punya pengecualian terbatas untuk style, komponen khusus, dan kontrol native (kit tanpa `radio-group`, paket baru tidak diizinkan); cakupannya diperluas ke kontrol dan properti yang dipakai.
- D-228 — warna kondisi gigi dari data klinik lewat `--condition-color`.
- D-310 (10), D-314, D-316 — kalender asisten boleh `style` hanya untuk variabel `--slot-*` dan `transform`/`transition` dari `@dnd-kit`; skala tetap 80 px per jam; sensor keyboard dan pengecualian style dari dnd-kit diizinkan.
- D-455 — Spasi membuka panel pada kotak tanpa `can_drag`, sesuai kode `appointment-card.tsx:92–97`.
- D-383 — enam komponen kalender besar dipecah ke subkomponen atau hook tanpa mengubah perilaku, DOM, kelas, atau teks.
- D-389 — aturan pindah jadwal, pengganti menunggu, dan syarat setujui sesi dipusatkan satu konstanta, relasi, dan method; pengecualian `setInterval` kalender dicatat.
- D-426 — notasi token dan kelas tata letak berbasis skala atau rumus dipakai konsisten; kelas grid standar bila setara, agar peninjau tidak menganggap semua tanda kurung siku melanggar.
- D-420 — primitif paginasi kit tanpa pemakai dihapus beserta test khususnya (pekerjaan terpisah).
- D-422 — varian dan ekspor kit yang terbukti tidak terpakai dihapus; varian bawaan Badge tetap (pekerjaan terpisah).
- D-423 — ukuran arbitrer kit diganti skala setara, atau token bernama bila cek visual menuntut ukuran tetap (pekerjaan terpisah).
- D-425 — transisi tinggi odontogram memakai durasi dan kurva odontogram bernama setelah cek visual (pekerjaan terpisah).
- D-449 — bayangan 1 px dan rumus jarak grafik gigi dirapikan memakai token resmi (pekerjaan terpisah); D-450 — nilai cadangan, jeda animasi, dan rumus turunan dicatat sesuai kode di dokumen token.
- D-454 — konstanta piksel kalender dirapikan bertahap: kelipatan 4 dari token tanpa ubah perilaku, lalu pengukuran teks DOM setelah user setuju.
- D-457 — penjaga token kalender diperluas ke `panels/` dan grid arbitrer panel walk-in diperbaiki dalam satu pekerjaan kode, dengan cek 390, 768, 1440.

**Git dan alur kerja**

- D-22 — commit hanya atas nama user, tanpa trailer atau penyebutan AI, agar kepemilikan riwayat jelas.
- D-35 — membuat branch dan merge branch tiket ke `staging` diizinkan; branch dibuat dari `staging` dengan nama `<tipe>/<id-tiket>-<ringkasan>` agar tiket mudah dilacak; mengubah riwayat tetap perlu izin.
- D-380 — `pre-staging` sebagai tempat menggabungkan beberapa workspace sekaligus; merge `pre-staging` ke `staging` hanya atas izin user, agar konflik diselesaikan sebelum masuk `staging`.
- D-401 — pemeriksaan lokal ringan di Mac (hanya test yang berkaitan, maksimal 2 proses) dan suite penuh hanya di GitHub Actions; push branch kerja diizinkan untuk PR ke `staging`; alasan: Mac 8 GB menjadi panas bila suite penuh dijalankan.
- D-474 — satu pemilik per topik dan berhenti-dan-lapor bila dua sumber bertentangan; aturan lengkap di README.
