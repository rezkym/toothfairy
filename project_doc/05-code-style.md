# 05 — Gaya kode, bahasa, dan alur kerja

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana kode PHP (Laravel), TypeScript/React, dan Node ditulis di proyek ini, bagaimana nama diberikan, apa yang dilarang, dan bagaimana pemeriksaan lokal, commit, branch, serta review berjalan. |
| Sumber kebenaran | `pint.json`, `phpstan.neon`, `vite.config.ts` (blok `lint` dan `fmt`), `tsconfig.json`, `whatsapp-service/tsconfig.json`, `composer.json` dan `package.json` (`scripts`), `app/`, `resources/js/`, `whatsapp-service/src/`, `.github/workflows/tests.yml` (hanya untuk merujuk perintah) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [05-code-style-laravel.md](05-code-style-laravel.md) (§3), [05-code-style-react.md](05-code-style-react.md) (§4), [README.md](README.md) (peta tugas, aturan dokumen, indeks istilah), [AGENTS.md](../AGENTS.md), [SOUL.md](../SOUL.md), [02-architecture.md](02-architecture.md) §Struktur folder dan §Alur request, [03-data-model.md](03-data-model.md), [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis, [06-testing.md](06-testing.md), [07-environments.md](07-environments.md), [09-open-items.md](09-open-items.md), [design/05-ux-writing.md](design/05-ux-writing.md) |

Baca berkas ini sebelum menulis kode. Ikuti aturan proyek saat kebiasaan pribadi berbeda. Peta folder dan contoh kelas per lapisan ada di [02-architecture.md](02-architecture.md) §Struktur folder. Aturan dokumen ada di [README.md](README.md) §Aturan dokumen.

Alat pemeriksa wajib (bersih tanpa peringatan): Pint preset `laravel` (`pint.json:2`), Larastan level 7 (`phpstan.neon:13`), `vp check` (lint + format, `denyWarnings` di `vite.config.ts:53`), `tsc --noEmit` (`package.json:12`). Inventaris paket dan versi alat ada di [07-environments.md](07-environments.md) dan [02-architecture.md](02-architecture.md) §Stack.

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

Sikap kerja lengkap ada di [SOUL.md](../SOUL.md). Ringkasan nilai yang berlaku untuk kode:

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

Contoh benar (`app/Actions/Appointments/ApproveAppointment.php:59–64`): urutan guard otorisasi, transisi status, lalu aturan sesi; tiap pelanggaran berhenti di tempat dengan galat yang jelas.

```php
Gate::forUser($approver)->authorize('approve', $currentAppointment);
$currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Registered);

if (! $session->isOpenForApproval()) {
    throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
}
```

Contoh lain ada di `app/Integrations/WhatsappServiceClient.php:139–141` (return awal bila pesan tidak ditemukan).

### 1.4 Komentar

- Kode menjelaskan apa; komentar hanya menjelaskan mengapa (alasan bisnis, rujukan ID kebutuhan, jebakan teknis). Contoh: `ApproveAppointment.php:45` dan `:97`.
- Rujuk ID kebutuhan (`BOOK-03`, `AUTH-11`) bila aturan tidak jelas dari kode.
- Tanpa komentar yang mengulang kode dan tanpa TODO tanpa pemilik.
- PHPDoc hanya untuk informasi yang tidak bisa diungkapkan tipe native (mis. `@return list<string>`, `@param Builder<Appointment>`), seperti `app/Models/Appointment.php:80`.
- Rujukan dokumen di komentar dan judul test ditulis dengan path berkas lengkap relatif `project_doc/` termasuk `.md`, lalu `§` dan nomor bagian bila judulnya bernomor, atau teks judul bila tidak bernomor. Nomor pendek dan nama dokumen lama tidak dipakai; ID kebutuhan, TC, dan D-xx tetap. Contoh: `domains/04-booking/ui.md §2.1` (judul bernomor) dan `design/04-components/04-data-table.md §Paginasi` (judul tidak bernomor). Rujukan lama dibaca lewat [Penanda dokumen lama](README.md#penanda-dokumen-lama).

### 1.5 Penanganan error

| Situasi | Cara | Contoh di kode |
|---|---|---|
| Input atau aturan bisnis yang bisa diperbaiki pengguna | `ValidationException::withMessages([...])` dengan pesan Indonesia dari `lang/id/*.php`; tampil di dekat isian (status 422 untuk JSON, 302 dengan `errors` untuk Inertia) | `ApproveAppointment.php:62–64`; `AppointmentStatus.php:147–161` |
| Tanpa izin atau peran | Policy menolak: 403 | `AppointmentPolicy.php:46–48` |
| Di luar lingkup (data yang pemanggil tidak berhak tahu keberadaannya) | Policy `Response::denyAsNotFound()` atau `findOrFail` dengan binding terlingkup: 404 | `AppointmentPolicy.php:50–51` |
| Gagal integrasi (WhatsApp) | Lempar exception spesifik. Layanan menangani coba ulang dan UI menampilkan status jujur. | `WhatsappServiceClient.php:350–356` (`WhatsappServiceUnavailable`) |
| Bug atau kondisi mustahil | Biarkan exception muncul (tidak ditangkap) agar terlihat di log | — |

Pesan untuk pengguna: bahasa Indonesia, sopan, menyebut apa yang bisa dilakukan, dan tidak membocorkan data pribadi. Teks baku UI: [design/05-ux-writing.md](design/05-ux-writing.md). Aturan 403 vs 404 di sisi keamanan: [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis; pola test: [06-testing-konvensi.md](06-testing-konvensi.md) §Status HTTP penolakan: 403 dan 404.

## 2. Bahasa dan penamaan

Istilah domain dan enum tidak didefinisikan di sini: nilai enum dan label tampilannya milik `domains/<NN-nama>/spec.md` §6; label UI baku milik [design/05-ux-writing.md](design/05-ux-writing.md); istilah komponen milik `design/04-components/*`; istilah navigasi milik [design/03-layout-navigation.md](design/03-layout-navigation.md) §Istilah navigasi. [README.md](README.md) §Indeks istilah hanya menautkan.

### 2.1 Bahasa

| Lapisan | Bahasa | Contoh |
|---|---|---|
| Dokumen proyek | Indonesia | dokumen ini |
| Nama di kode (class, function, variabel, tabel, kolom, enum, route name, permission) | Inggris | `ApproveAppointment` (`app/Actions/Appointments/ApproveAppointment.php:20`), `pending_approval` (`app/Enums/AppointmentStatus.php:9`), `staff.appointments.approve` (`routes/staff.php:42,76`) |
| Teks yang tampil di layar (label, pesan galat, notifikasi) | Indonesia | `'Menunggu Persetujuan'` (`AppointmentStatus.php:22`) |
| Komentar kode | Indonesia atau Inggris, konsisten per berkas; hanya menjelaskan mengapa | `ApproveAppointment.php:45` |

### 2.2 Konvensi nama

Nama deskriptif, boleh panjang, tanpa singkatan yang tidak umum.

| Jenis | Konvensi | Contoh di kode |
|---|---|---|
| Variabel | Kata benda, camelCase (PHP dan TS) | `$nextQueueNumber` (`ApproveAppointment.php:73`) |
| Boolean | Awalan `is`, `has`, `can`, `should` | `isOpenForApproval()` (`app/Models/AppointmentSession.php:161`), `hasActivePractice()` (`:148`) |
| Function / method | Kata kerja + objek | `ensureCanTransitionTo()` (`AppointmentStatus.php:147`), `nextQueueNumber()` (`app/Models/AppointmentSession.php:231`) |
| Collection / array | Jamak | `$sessions` (`ApproveAppointment.php:46`), `$practices` (`AppointmentApprovalController.php:36`) |
| Class | Kata benda, PascalCase | `AppointmentPolicy` (`app/Policies/AppointmentPolicy.php:11`), `ClinicClock` (`app/Support/ClinicClock.php:7`) |
| Action | KataKerja + Objek, satu method `handle()` | `app/Actions/Appointments/ApproveAppointment.php:20,32` |
| Enum | Case PascalCase, nilai snake_case, di `app/Enums/` | `case PendingApproval = 'pending_approval';` (`AppointmentStatus.php:9`) |
| Konstanta PHP | SCREAMING_SNAKE_CASE | `PER_PAGE_OPTIONS` (`app/Support/ListPagination.php:17`) |
| Berkas React | kebab-case, sama dengan nama komponen | `resources/js/components/follow-ups/follow-up-status-badge.tsx:7` |
| Komponen React | PascalCase | `FollowUpStatusBadge` (`resources/js/components/follow-ups/follow-up-status-badge.tsx:7`) |
| Hook | `use` + kata benda atau kerja | `usePolling` (`resources/js/hooks/use-polling.ts:57`) |
| Tipe props | `<Komponen>Props` bila dipisah dari fungsi; tipe sebaris boleh untuk props pendek | `resources/js/components/follow-ups/follow-up-status-badge.tsx:7–15` (sebaris) |
| Route name | `area.resource.action` | `staff.appointments.approve` (`routes/staff.php:76`) |
| Kolom DB | snake_case, satuan di nama | `session_duration_minutes` (`database/migrations/2026_11_09_070000_create_practice_schedules_table.php:18`) |
| Timestamp | `*_at` (datetime), `*_on` (date) | `approved_at` (`ApproveAppointment.php:77`), `due_on` (`database/migrations/2026_11_12_013015_create_follow_ups_table.php:16`) |
| Tabel DB | Jamak, snake_case; FK `<model>_id`, `<peran>_user_id` | `approved_by_user_id` (`ApproveAppointment.php:76`); aturan DB umum: [03-data-model.md](03-data-model.md) §Aturan DB umum |

Singkatan yang boleh: `id`, `url`, `otp`, `fdi`, `nik`, `pdf`, `csv`, `xlsx`, `uuid`, `http`, `api`. Selain itu tulis lengkap.

### 2.3 Nama kelas, berkas, route, dan test per jenis

| Jenis | Pola nama | Contoh di kode |
|---|---|---|
| Controller | `<Resource><Aksi>Controller` di `app/Http/Controllers/<Area>/` | `app/Http/Controllers/Staff/AppointmentApprovalController.php:31` |
| FormRequest | `<Aksi><Resource>Request` | `app/Http/Requests/Staff/ApproveAppointmentRequest.php:9` |
| Policy | `<Model>Policy` | `app/Policies/AppointmentPolicy.php:11` |
| Resource | `<Audiens/Isi>Resource` | `app/Http/Resources/PatientVisitResource.php:21` |
| Command | `<Aksi>Command`; signature `app:<kata-kerja>-<objek>` | `GenerateSessionsCommand`, `app:generate-sessions` (`app/Console/Commands/GenerateSessionsCommand.php:8–10`) |
| Notifikasi | Kata kerja lampau + objek | `AppointmentApproved` (`app/Notifications/AppointmentApproved.php:8`) |
| Test Pest | Deskripsi `it('...')` bahasa Indonesia, kode Inggris, ID kebutuhan di awal deskripsi bila relevan | `tests/Feature/Appointments/CreateOnlineAppointmentTest.php:64`. Aturan penulisan ada di [06-testing-konvensi.md](06-testing-konvensi.md) §Penulisan test PHP (Pest) |
| Test Vitest | `*.test.tsx` di samping komponen | `resources/js/hooks/use-polling.test.tsx:1` |

Permission Spatie: `resource.action`, huruf kecil, kebab-case untuk kata majemuk (mis. `appointments.manage`, `medical-records.view`; `database/seeders/RoleAndPermissionSeeder.php:22`, `:27`). Permission hanya menjawab "boleh melakukan jenis aksi ini"; batas dokter, cabang, dan pasien diperiksa di Policy. Daftar role, permission, dan matriks akses milik [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md); aturan yang disetujui menetapkan hak dari role dan lingkupnya (cabang Admin, profil dokter, penugasan asisten).

Enum backed `string` ada di `app/Enums/`; label UI diambil dari `label()` bila enum memilikinya ([05-code-style-laravel.md](05-code-style-laravel.md) §3.10). Tipe data dan enum di database: [03-data-model.md](03-data-model.md) §Aturan DB umum.

### 2.4 Pesan validasi

Pesan validasi Indonesia dirakit dari kalimat dasar per aturan di `lang/id/validation.php` (pola `:Attribute wajib disetujui.`, `lang/id/validation.php:15`), nama atribut yang terbaca di bagian `attributes` (`lang/id/validation.php:200`), dan parameter aturan di FormRequest. Pakai `attributes()` bila nama atribut khusus perlu dipetakan ke label terjemahan dan `messages()` bila aturan memerlukan kunci terjemahan khusus. Contohnya `app/Http/Requests/Admin/UpdateBranchRequest.php:38–41` dan `app/Http/Requests/Admin/SessionQuotaRequest.php:22–33`. Simpan kalimatnya di `lang/id/*.php` terkait. Dua pengecualian literal yang sudah disetujui ada di `app/Support/PhoneNumber.php:24` untuk nomor HP dan `app/Enums/AppointmentStatus.php:153–160` untuk transisi status. Kata baku dan pola kalimat ada di [design/05-ux-writing.md](design/05-ux-writing.md).

## 3. Laravel

Aturan kode PHP dan Laravel (gaya dasar, route, controller, Action, FormRequest, Policy, model, daftar berpaginasi, enum, resource, database, konfigurasi, job, waktu) ada di [05-code-style-laravel.md](05-code-style-laravel.md).

## 4. React + TypeScript

Aturan kode TypeScript dan React (gaya dasar, struktur komponen, penulisan kelas dan token, atribut `style`, komponen kit dan Data Table, data, form, navigasi, state, aksesibilitas) ada di [05-code-style-react.md](05-code-style-react.md).

## 5. Node (whatsapp-service)

Kontrak HTTP, idempotensi, dan path kode service: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §8 Path kode.

- TypeScript `strict`, ESM, hanya sintaks yang dapat dihapus tipenya (tanpa `enum` dan `namespace`; `erasableSyntaxOnly`), impor relatif memakai ekstensi `.ts` (`whatsapp-service/tsconfig.json:6–9`). Node (`engines` `>=24`) menjalankan `.ts` langsung tanpa langkah build: `node --env-file-if-exists=.env src/server.ts` (`whatsapp-service/package.json:5–8,19–21`). Contoh impor: `import('./whatsapp-connection.ts')` (`src/server.ts:311–312`), `import { maskPhone } from '../src/mask-phone.ts'` (`test/mask-phone.test.ts:4`).
- Pakai union string, bukan enum: `export type ConnectionState = 'connected' | 'disconnected' | 'needs_pairing';` (`src/whatsapp-connection.ts:11`).
- Berkas kecil per tanggung jawab; tanpa framework: server memakai `node:http` (`src/server.ts:1–2`).
- `async/await`; setiap `catch` mencatat error terklasifikasi (`errorClass`, `src/http-routes.ts:115–117`) dan mengembalikan respons yang jelas (contoh `catch` yang menjawab 503 `queue_unavailable`: `src/queue-routes.ts:113–127`); tidak ada promise yang dibiarkan tanpa penanganan (`src/server.ts:240–246` menangkap kegagalan handler dan menjawab 500).
- Konfigurasi dari environment divalidasi saat start; service menolak start bila secret kosong atau konfigurasi tidak valid (`readConfig`, `src/server.ts:52–86`; penolakan `rejectConfig` `:275–278`).
- Log tanpa isi OTP dan tanpa nomor lengkap: log lewat satu fungsi `consoleLog` berbentuk JSON (`whatsapp-service/src/server.ts:260–273`), dan nomor disamarkan dengan `maskPhone` (`src/mask-phone.ts:10–16`, `6281234567890` menjadi `6281****7890`). Satu fungsi log itu adalah satu-satunya pemakai `console.log` di service.
- Test memakai `node:test` dan `node:assert/strict`. Awali pemanggilan `describe` dan `test` dengan `void` agar memenuhi lint promise (`whatsapp-service/test/mask-phone.test.ts:8–9`). Pemeriksaan tipe ada di §7.2. Perintah test ada di [06-testing.md](06-testing.md) §Cara menjalankan.
- Tipe lokal `qrcode` sebatas API yang dipakai (`whatsapp-service/src/types/qrcode.d.ts:1–5`).
- Lint tipe-aware dari `npm run check` mencakup TypeScript service (`vite.config.ts:40–55`).
- Aturan instalasi paket (termasuk `.npmrc` dan `--ignore-scripts`) dan persiapan dependensi service: [07-environments.md](07-environments.md) §Lokal, Aturan instalasi paket.

## 6. Larangan

| Larangan | Keterangan | Dijaga oleh |
|---|---|---|
| Dead code | Kode dikomentari, fungsi, komponen, route, atau prop tak terpakai, import tak terpakai, `console.log`, `dd()`, `dump()`, `ray()` tersisa: hapus, riwayat ada di git | Lint (`vp check`), review; tidak ada `dd(` atau `ray(` di `app/` dan `routes/` |
| Silent failure | `catch` kosong, `catch` yang hanya `return null` atau `false` tanpa log dan tanpa pemberitahuan, `@` error suppression, `?? ''` untuk menutupi data yang seharusnya ada; galat dilempar ke atas atau dicatat dan ditampilkan jujur | Review; tidak ada `catch` kosong di `app/`, `resources/js/`, dan `whatsapp-service/src/` |
| Magic number atau string untuk aturan bisnis | Pakai enum, konstanta, atau `config('clinic.*')` | Review; `config/clinic.php` |
| Over-engineering | Repository pattern, Service generik, interface untuk satu implementasi, `BaseAction`, design pattern tanpa kebutuhan nyata | Review |
| Spaghetti | Fungsi dengan lebih dari satu tanggung jawab, `if` bersarang lebih dari dua tingkat, controller berisi query dan aturan bisnis (kecuali halaman baca, [05-code-style-laravel.md](05-code-style-laravel.md) §3.4), komponen React di atas ±200 baris yang mencampur fetch, logika, dan tampilan | Review |
| Fitur yang tidak diminta | Fitur atau perubahan perilaku di luar dokumen tanpa usulan yang disetujui. Fitur bawaan kit yang dikeluarkan mencakup 2FA, passkeys, verifikasi email, reset sandi via email, dan hapus akun sendiri (`config/fortify.php:137–139`). | Review dan test negatif di [06-testing.md](06-testing.md) §Strategi. |
| Menonaktifkan pemeriksaan | `@phpstan-ignore`, `// @ts-ignore`, `any`, `eslint-disable`, kecuali ada komentar alasan dan tidak ada alternatif wajar | Pint, Larastan, `vp check`, `tsc` |
| Mengedit berkas hasil generator | `resources/js/routes/**`, `resources/js/actions/**`, `resources/js/wayfinder/**` ([05-code-style-react.md](05-code-style-react.md) §4.6) | `.gitignore:10–12`, `vite.config.ts:47–50` |
| Inline style di luar pengecualian | [05-code-style-react.md](05-code-style-react.md) §4.4 | Review, penjaga sumber |
| Kelas `dark:` | Hanya mode terang | `tests/Feature/Settings/AppearanceRemovedTest.php:53` |
| Nilai mentah di komponen | Warna hex atau rgb, ukuran piksel arbitrer, bayangan sendiri ([05-code-style-react.md](05-code-style-react.md) §4.3) | Penjaga sumber, checklist §7.3 |
| `env()` di luar `config/*.php` | [05-code-style-laravel.md](05-code-style-laravel.md) §3.13 | Review |
| `Model::unguard()`, `$guarded`, `$fillable` | Pakai `#[Fillable([...])]` ([05-code-style-laravel.md](05-code-style-laravel.md) §3.8) | Review |
| Method `static` di Action | Sulit diuji dan disuntik ([05-code-style-laravel.md](05-code-style-laravel.md) §3.5) | Review |
| `request()`, `auth()`, `session()` di Action | Kecuali adaptor kontrak framework ([05-code-style-laravel.md](05-code-style-laravel.md) §3.5) | Review |
| Raw SQL dengan interpolasi string | Selalu binding | Review |
| Hapus permanen data medis (hard delete) | Aturan: [04-security-privacy.md](04-security-privacy.md) dan [03-data-model.md](03-data-model.md) | Review; aturan retensi di [04-security-privacy.md](04-security-privacy.md) §Audit |
| Menambah paket Composer atau npm tanpa persetujuan | Inventaris di [02-architecture.md](02-architecture.md) §Stack dan [07-environments.md](07-environments.md) | Review |
| Memaksa instalasi (`--ignore-platform-reqs`) | | Review |
| Mematikan test agar hijau atau mengubah harapan test agar cocok dengan kode | Bila dokumen keliru atau tidak jelas, tanya user ([06-testing.md](06-testing.md) §Strategi) | Review |

Aturan perilaku AI ada di [AGENTS.md](../AGENTS.md).

## 7. Alur kerja dan checklist review

### 7.1 Sebelum menulis kode

1. Baca [README.md](README.md) (peta tugas), spec domain terkait (`domains/<NN-nama>/spec.md`), dan berkas ini.
2. Cek apakah sudah ada Action, komponen, atau hook yang bisa dipakai ulang.
3. Bila ada yang tidak jelas atau dua sumber bertentangan: berhenti dan tanya user; jangan mengarang. Bila ingin improve: catat sebagai usulan di [09-open-items.md](09-open-items.md) dan beri tahu user ([README.md](README.md) §Aturan dokumen).
4. Test ditulis lebih dulu dan dipastikan merah ([06-testing.md](06-testing.md) §Strategi).

### 7.2 Pemeriksaan lokal sebelum menyatakan selesai

Di Mac hanya test yang berkaitan dengan perubahan yang dijalankan, paling banyak 2 proses; suite penuh hanya di GitHub Actions lewat PR (§7.5). Perintah menjalankan test, daftar larangan di Mac, dan cara membaca hasil CI: [06-testing.md](06-testing.md) §Cara menjalankan dan §CI.

Pemeriksaan statis (semua wajib hijau sebelum push):

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run check
npm run types:check
npm --prefix whatsapp-service run typecheck   # bila menyentuh service
```

Pint memeriksa format PHP (`composer.json:65–67` menjalankan varian paralelnya). Larastan memakai batas memori 1G di perintah langsung dan di `composer types:check` (`composer.json:74–76`). Formatter mengecualikan `project_doc/**`, `*.md`, `docker-compose.yml`, dan `docker-compose.staging.yml` (`vite.config.ts:64–73`). Perbaikan otomatis tersedia lewat `vendor/bin/pint` dan `npm run check:fix` (`package.json:11`). Untuk menyiapkan keluaran Wayfinder sebelum pemeriksaan TypeScript, lihat [07-environments.md](07-environments.md) §Lokal.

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

Contoh di riwayat repo:

- `2ca8e7b`: `fix(kalender): kembalikan fokus ke pemicu hanya bila fokus hilang saat tumpukan panel tertutup [D-399]`
- `bb23313`: `chore(git): gabungkan test/rampingkan-sisa ke staging`

Rujukan standar tersedia di [Conventional Commits 1.0.0](https://www.conventionalcommits.org/en/v1.0.0/). Penanda perubahan tidak kompatibel belum diputuskan: [OQ-156](09-open-items.md#oq-156) (§7.6).

### 7.5 Branch dan alur menuju `staging`

Semua pekerjaan baru (paket pelacakan, perbaikan, dokumen, dan eksperimen) dikerjakan di branch yang dibuat dari `pre-staging` terbaru. Satu branch per paket di [tabel pelacakan](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah), bernama `<tipe>/<paket-kebab-case>` (mis. `feat/g1-hak-akses`); pekerjaan di luar tabel memakai satu branch per tiket atau per pokok pekerjaan, bernama `<tipe>/<id-tiket>-<ringkasan-kebab-case>`.

- Tipe sama dengan commit (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`).
- ID tiket huruf kecil; titik pada ID tiket diganti tanda hubung. Contoh: `feat/t1-5-registrasi-hp` (tiket T1.5). Branch lama yang memakai titik di ID (mis. `docs/t8.6-seeder-sesi-uji`) tetap sah menurut Git dan tidak diganti nama; branch baru memakai tanda hubung.
- Branch tetap: `main`, `staging`, dan `pre-staging`. `pre-staging` adalah tempat transit: dibuat dari `staging` bila belum ada, dan di awal tiap gelombang dimajukan ke `staging` dengan fast-forward tanpa force (`git push origin origin/staging:refs/heads/pre-staging`). Langkah ini hanya boleh bila `git rev-list origin/staging..origin/pre-staging` kosong; bila tidak, berhenti dan lapor. Paket digabung ke sana satu per satu beserta penyelesaian konfliknya sebelum masuk `staging`.
- Paket yang prasyaratnya ada di gelombang yang sama baru dimulai setelah paket prasyarat itu masuk `pre-staging`; branch paketnya dibuat dari `pre-staging` sesudahnya.
- Bila `pre-staging` berubah setelah PR paket dibuka, mandor menggabungkan `pre-staging` terbaru ke branch paket dengan merge biasa (tanpa rebase), konflik diselesaikan tukang, dan CI harus hijau lagi sebelum PR digabung. Persetujuan user tidak perlu diulang bila perubahannya hanya penyelesaian konflik; mandor melaporkannya.
- Merge selalu `--no-ff`, kecuali fast-forward `pre-staging` ke `staging` di awal gelombang. Tanpa rebase, force, atau amend. Membangun merge tanpa checkout dengan `git merge-tree` dan `git commit-tree` diperbolehkan.
- Setiap kali `staging` di GitHub bertambah, orchestrator utama menyamakan folder utama di Mac dengan `staging` secara fast-forward, lalu memasang paket dan menjalankan migrasi bila berubah. Bila ada berkas lokal yang bentrok, berhenti dan tanya user.

Alur:

| Situasi | Alur | Izin |
|---|---|---|
| Paket di tabel pelacakan | Branch paket dari `pre-staging`, push, PR ke `pre-staging`, CI GitHub hijau (run dipantau), user menyetujui hasil paket, orchestrator merge `--no-ff` ke `pre-staging` | Membuat branch dan push branch paket diizinkan; merge ke `pre-staging` hanya setelah user menyetujui hasil paket |
| Akhir gelombang | PR status gelombang ke `pre-staging` ([08-roadmap-status.md](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)), tinjauan gabungan oleh peninjau dan CI hijau pada PR `pre-staging` ke `staging`, lalu merge `--no-ff` | Hanya atas izin user; tidak ada paket yang langsung ke `staging` |
| Pekerjaan di luar tabel pelacakan (perbaikan, dokumen, eksperimen) | Sama dengan baris paket: branch dari `pre-staging`, PR ke `pre-staging`, CI hijau, hasil disetujui user, merge `--no-ff`; masuk `staging` bersama gelombang | Sama dengan baris paket |
| Ke `main` | Hanya atas izin user | Push dan merge ke `main` hanya atas izin user |

Menggabung ke `pre-staging` dan dari `pre-staging` ke `staging` selalu lewat PR dengan CI hijau, karena push langsung tidak menjalankan CI (pemicu CI: [07-environments.md](07-environments.md#ci-github)). Tidak ada PR langsung ke `staging`; satu-satunya pengecualian adalah pekerjaan yang membuat aturan ini, karena dibuat sebelum aturan berlaku dan sebelum `pre-staging` ada. Peran dan rantai kerja: [AGENTS.md](../AGENTS.md) §7.

Tidak ada tanpa izin user: mengubah riwayat git (rebase, force, amend commit yang sudah ada). Pemeriksaan lokal sebelum push: §7.2.

Git memeriksa bentuk nama ref menurut [aturan nama ref Git](https://git-scm.com/docs/git-check-ref-format).

### 7.6 Hal terbuka

- [OQ-156](09-open-items.md#oq-156): penanda perubahan tidak kompatibel pada pesan commit (`!`, footer `BREAKING CHANGE:`, atau keduanya) belum diputuskan.
- Pembersihan asersi kelas Tailwind di test ada di [OQ-110](09-open-items.md#oq-110).
- Ambang lebar panel inspector odontogram (17,5 rem) ada di [OQ-120](09-open-items.md#oq-120).
- Daftar pekerjaan kode terpisah ada di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah). Inventaris paket dan alat ada di [07-environments.md](07-environments.md).

## 8. Keputusan & alasan

**Bahasa, penamaan, prinsip**

- D-01 — dokumen berbahasa Indonesia, nama di kode Inggris, label UI Indonesia, agar penamaan seragam dan istilah UI sesuai pengguna.
- D-17 — hanya mode terang; halaman appearance dan varian `.dark` kit dihapus.
- D-36 (6g) — angka aturan bisnis dipusatkan di `config/clinic.php` (alasan tidak tertulis di sumber).
- D-113 — pesan validasi Indonesia dirakit dari kalimat dasar dan nama field yang terbaca, agar perakitan pesan standar dapat ditelusuri.
- D-444 — Policy menolak tanpa izin atau peran dengan 403 dan menyamarkan data di luar lingkup dengan 404 untuk melindungi keberadaan data.
- D-428 — operasi pada akun sendiri (ubah profil, sandi) cukup dijaga login dan akun sesi (dan sandi lama untuk sandi), karena target operasi selalu akun sesi.
- D-439 — hak akses hanya dari role dan lingkupnya, izin langsung per akun dihapus, agar hak tidak tersebar; operasi khusus Superadmin tetap mensyaratkan role.
- DL-01 — keluarkan fitur kit di luar kebutuhan produk untuk membatasi kode dan test yang harus dipelihara.
- DL-32 — gunakan Resource whitelist agar atribut sensitif model tidak ikut terkirim.
- DL-03 — dilarang Repository pattern, Service generik, dan abstraksi tanpa kebutuhan nyata (KISS, YAGNI).
- DL-35 — pelanggaran aturan bisnis dipetakan ke `ValidationException` agar galat tampil di dekat isian tanpa penanganan khusus.
- DL-40 — lazy loading dicegah di selain produksi dan tanggal memakai `CarbonImmutable`, agar N+1 terdeteksi sejak dini dan tidak ada mutasi waktu tak sengaja.
- D-469 — zona waktu aplikasi langsung UTC di `config/app.php` (`APP_TIMEZONE` tidak dipakai), jam sesi memakai zona cabang, pembersihan memakai zona klinik, dan peta folder serta contoh kelas milik [02-architecture.md](02-architecture.md) §Struktur folder (alasan tidak tertulis di sumber).
- D-475 — tempat pasien Tidak Hadir dikembalikan ke kuota dan petugas boleh memulihkan melebihi kuota dengan peringatan; diterapkan D-639 dan D-640, rujukannya di [05-code-style-laravel.md](05-code-style-laravel.md) §3.10 (alasan tidak tertulis di sumber).
- D-473 — dokumen mengikuti keadaan aplikasi (mis. skala kalender 80 px, bukan 96 px) dan aturan yang masih berlaku dari keputusan lama dibawa; ambang inspector odontogram 17,5 rem diputuskan terpisah.
- D-468 — format bulan pendek dipusatkan di `format-date.ts` (tampilan tetap); sumber dilebur ditautkan per topik.
- D-549 — rujukan dokumen di komentar dan judul test memakai path berkas lengkap dan bagiannya (§1.4), karena nomor pendek berpindah arti saat dokumen dinomori ulang, sedangkan nama berkas lengkap akan putus terang-terangan.
- D-470 — dokumentasikan kontrak pencatat kejadian, tipe `authorize()` dan pemisahan polling dari jam lokal, serta pertahankan aturan commit dan branch.

**Alat dan paket**

- D-42 — dokumen proyek (`project_doc/**`, `*.md`, `docker-compose*.yml`) dikecualikan dari formatter `vp check` (`vite.config.ts:64–73`); formatter tidak boleh mengubah dokumen.
- D-72 — batas memori PHPStan 1G karena crash konsisten pada 128M menghalangi pemeriksaan; berlaku di perintah dan skrip Composer.
- D-195 (e) — pemeriksaan statis akar mencakup TypeScript service WhatsApp (alasan tidak tertulis di sumber).
- D-196 (f) — `.npmrc` akar `ignore-scripts=true` dipertahankan (alasan tidak tertulis di sumber; analisis skrip paket tidak dibawa).
- D-278 (5) — batas percobaan login dipusatkan di `config/clinic.php` dan ketidakteraturan kecil diselaraskan, tanpa mengubah perilaku.
- D-251 (7) — konstanta ukuran kontrol yang berlebihan pada kit dihapus karena ukuran 44/40 sudah bawaan; sumber aturan ukuran dipertahankan.
- D-381 — paket sortable dan utilities tercakup izin agar kalender memakai komponen yang sama dalam mode urutan.
- D-282 (3) — UI nomor HP memakai komponen kit yang sudah ada, tanpa komponen atau paket baru (alasan tidak tertulis di sumber).

**Komponen, token, dan gaya**

- D-252 — gradasi, kaca, dan bayangan hanya lewat token terdaftar; tema hasil eksperimen yang disetujui adalah acuan.
- D-255 — semua daftar berbentuk tabel yang berpaginasi dan bisa dicari; cakupan data pencarian tidak berubah (alasan tidak tertulis di sumber).
- D-265 — urut kolom diproses di server lewat `ListSort` dengan whitelist, karena tabel buatan manual per halaman tidak sesuai harapan user dan yang diminta tabel headless dengan kolom terdefinisi.
- D-285 — semua tabel daftar memakai Data Table (`useDataTable` + `DataTable`), bukan hanya delapan halaman pertama (alasan tidak tertulis di sumber).
- D-286 — paginasi dan jumlah baris per halaman dihitung di server, dengan `ListPagination` sebagai pusat pilihan jumlah baris, bawaan 10 (alasan tidak tertulis di sumber).
- D-287 — cari otomatis 300 ms tanpa tombol "Cari" lewat satu hook, dengan `replace: true` agar tombol Kembali tidak melewati tiap pencarian.
- D-294 — Data Table memakai primitif kit sebagai dasar navigasi paginasi (alasan tidak tertulis di sumber).
- D-303 — penjaga sumber bersama juga mencakup kolom cari dan pemilih tanggal (alasan tidak tertulis di sumber).
- D-404 — jenis komponen kit ditandai `data-variant` atau `data-tone`; test membaca tanda itu, bukan kelas warna, agar test tidak rapuh terhadap penyesuaian warna.
- D-385 (2) — asersi kelas Tailwind sah hanya untuk kelas tata letak yang tertulis dan penjaga token atau kit; pembersihan lainnya [OQ-110](09-open-items.md#oq-110).
- D-261 (2–4), D-278 (4) — odontogram punya pengecualian terbatas untuk style, komponen khusus, dan kontrol native (kit tanpa `radio-group`, paket baru tidak diizinkan); cakupannya diperluas ke kontrol dan properti yang dipakai.
- D-228 — warna kondisi gigi dari data klinik lewat `--condition-color`.
- D-310 (10), D-314, D-316 — kalender asisten boleh `style` hanya untuk variabel `--slot-*` dan `transform`/`transition` dari `@dnd-kit`; skala tetap 80 px per jam; sensor keyboard dan pengecualian style dari dnd-kit diizinkan.
- D-455 — Spasi membuka panel pada kotak tanpa `can_drag`, sesuai kode `appointment-card.tsx:96–101`.
- D-383 — enam komponen kalender besar dipecah ke subkomponen atau hook tanpa mengubah perilaku, DOM, kelas, atau teks.
- D-389 — aturan pindah jadwal, pengganti menunggu, dan syarat setujui sesi dipusatkan satu konstanta, relasi, dan method; pengecualian `setInterval` kalender dicatat.
- D-426 — notasi token dan kelas tata letak berbasis skala atau rumus dipakai konsisten; kelas grid standar bila setara, agar peninjau tidak menganggap semua tanda kurung siku melanggar.
- D-420 — penghapusan primitif paginasi tanpa pemakai dan test khususnya mencegah pola navigasi yang sudah ditinggalkan masuk ke tabel baru.
- D-422 — varian dan ekspor kit yang terbukti tidak terpakai dihapus; varian bawaan Badge tetap.
- D-532 — varian Button `secondary` dipertahankan karena varian terdaftar di kit dan masih dipakai (penanda pilihan cepat aktif di Pemilih tanggal); sisa D-422 tetap.
- D-423 — ukuran arbitrer kit diganti skala setara, atau token bernama bila cek visual menuntut ukuran tetap; ukuran lain di `sidebar.tsx` menunggu [OQ-154](09-open-items.md#oq-154).
- D-425 — transisi tinggi odontogram memakai durasi dan kurva odontogram bernama setelah cek visual (selesai lewat D-1093).
- D-449 — bayangan 1 px dan rumus jarak grafik gigi dirapikan memakai token resmi (selesai lewat D-1094); D-450 — nilai cadangan, jeda animasi, dan rumus turunan dicatat sesuai kode di dokumen token.
- D-454 — Kedua tahap perapian konstanta piksel kalender selesai lewat D-1092 (ukuran dari skala spasi) dan D-1160 (perkiraan lebar teks dari tabel huruf). Lihat [token dan skala kalender](design/02-design-tokens-ukuran.md#74-token-dan-skala-kalender-sesi-asisten).
- D-457 — penjaga token kalender diperluas ke `panels/` dan grid arbitrer panel walk-in diperbaiki dalam satu pekerjaan kode, dengan cek 390, 768, 1440.

**Git dan alur kerja**

- D-22 — commit hanya atas nama user, tanpa trailer atau penyebutan AI (alasan tidak tertulis di sumber).
- D-35 — membuat branch dan merge branch tiket ke `staging` diizinkan, branch dibuat dari `staging` dengan nama `<tipe>/<id-tiket>-<ringkasan>`, dan mengubah riwayat tetap perlu izin (alasan tidak tertulis di sumber); dipersempit D-575 dan D-576.
- D-380 — `pre-staging` sebagai tempat menggabungkan beberapa workspace sekaligus; merge `pre-staging` ke `staging` hanya atas izin user, agar konflik diselesaikan sebelum masuk `staging`; diperjelas D-576.
- D-401 — pemeriksaan lokal ringan di Mac (hanya test yang berkaitan, maksimal 2 proses) dan suite penuh hanya di GitHub Actions; push branch kerja diizinkan untuk PR ke `staging`; alasan: Mac 8 GB menjadi panas bila suite penuh dijalankan; tujuan PR diganti sebagian D-576.
- D-474 — tiap topik punya satu dokumen pemilik dan bila dua sumber bertentangan AI berhenti dan melapor tanpa urutan menang otomatis, karena user menilai dokumen yang tidak sinkron sebagai masalah serius; aturan lengkap di [README.md](README.md) §Aturan dokumen.
- D-576 — Semua pekerjaan baru (paket, perbaikan, dokumen, eksperimen) dikerjakan di branch dari `pre-staging`, digabung ke sana lewat PR dengan CI hijau setelah user menyetujui hasilnya, dan `pre-staging` masuk `staging` lewat PR di akhir gelombang atas izin user, tanpa PR langsung ke `staging` kecuali pekerjaan yang membuat aturan ini; `pre-staging` disamakan dengan `staging` di awal gelombang lewat fast-forward tanpa force bila tidak punya commit yang belum ada di `staging`, paket yang berprasyarat dalam gelombang yang sama menunggu prasyaratnya masuk `pre-staging`, dan bila `pre-staging` berubah mandor menggabungkannya ke branch paket; ini mempersempit D-35, memperjelas D-380, dan mengganti tujuan PR `staging` pada D-401; alasan: keputusan user 13 Des 2026 (hasil tiap paket diperiksa user, gabungan diuji di `pre-staging` sebelum `staging`, dan push langsung ke `pre-staging` tidak menjalankan CI).
- D-1131 — folder utama di Mac disamakan setiap kali `staging` bertambah, sedangkan perubahan berkas tetap dikerjakan di workspace Orca; alasan: keputusan user 25 Des 2026, supaya folder utama tidak tertinggal dari GitHub.
