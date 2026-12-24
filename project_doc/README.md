# project_doc — peta baca

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: berkas mana yang dibaca untuk tugas apa, aturan apa yang berlaku untuk semua dokumen, apa arti label sumber, dan di mana tiap istilah didefinisikan. |
| Sumber kebenaran | Seluruh berkas di folder ini; kode utama tiap topik tercatat di header berkas pemilik topik |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README-indeks-istilah.md](README-indeks-istilah.md) · [AGENTS.md](../AGENTS.md) · [SOUL.md](../SOUL.md) · [09-open-items.md](09-open-items.md) · [05-code-style.md](05-code-style.md) |

Folder ini adalah dokumentasi proyek **Website Pendaftaran dan Operasional Poli Gigi Klinik Dr. Edrizal Anis**. Pembaca utamanya AI (Claude, Codex) yang mengerjakan tiket, jadi berkasnya kecil, satu topik per berkas, dan tiap istilah didefinisikan sekali. Mulai dari bagian "Peta baca", lalu buka hanya berkas yang disebut untuk tugas Anda.

## Peta baca

### Tugas ke berkas

Baca berkas di kolom "Baca dulu" sebelum mulai; kolom "Lalu" untuk bila tugas menyentuhnya. `<NN-nama>` adalah folder domain di [Struktur folder](#struktur-folder).

| Tugas | Baca dulu | Lalu |
|---|---|---|
| Memulai sesi kerja AI | [AGENTS.md](../AGENTS.md) (aturan kerja), [SOUL.md](../SOUL.md) (sikap kerja), [CLAUDE.md](../CLAUDE.md) (pengimpor untuk Claude Code), bagian [Aturan dokumen](#aturan-dokumen) | [09-open-items.md](09-open-items.md) |
| Memahami produk dan ruang lingkup | [01-product.md](01-product.md) | [08-roadmap-status.md](08-roadmap-status.md) untuk status dan yang ditunda |
| Tiket backend satu domain (mis. pendaftaran) | `domains/<NN-nama>/spec.md`, lalu `backend.md` dan `data.md` domain itu | [05-code-style.md](05-code-style.md) dan [05-code-style-laravel.md](05-code-style-laravel.md), [02-architecture.md](02-architecture.md), [03-data-model.md](03-data-model.md), [04-security-privacy.md](04-security-privacy.md) |
| Tiket tampilan satu domain | `domains/<NN-nama>/ui.md`, [design/README.md](design/README.md), [DESIGN.md](../DESIGN.md) | [design/02-design-tokens.md](design/02-design-tokens.md), [design/03-layout-navigation.md](design/03-layout-navigation.md), [design/04-components/README.md](design/04-components/README.md), [design/05-ux-writing.md](design/05-ux-writing.md), [design/06-accessibility.md](design/06-accessibility.md), [05-code-style-react.md](05-code-style-react.md) |
| Pekerjaan tampilan umum (komponen, token, layout) | [DESIGN.md](../DESIGN.md), [design/README.md](design/README.md), bagian [Aturan desain](#aturan-desain) | berkas desain yang ditunjuk `design/README.md` |
| Menulis teks layar atau pesan | [design/05-ux-writing.md](design/05-ux-writing.md) | [design/05-ux-writing-galat.md](design/05-ux-writing-galat.md), `ui.md` domain (teks khusus domain) |
| Menulis atau menjalankan test | `tests.md` domain, [06-testing.md](06-testing.md) | [06-testing-konvensi.md](06-testing-konvensi.md); untuk test Browser [06-testing-pola-browser.md](06-testing-pola-browser.md) |
| Migrasi, model, atau perubahan tabel | `data.md` domain, [03-data-model.md](03-data-model.md) | [02-architecture.md](02-architecture.md) |
| Keamanan, privasi, data medis, file | [04-security-privacy.md](04-security-privacy.md), [04-security-privacy-checklist.md](04-security-privacy-checklist.md) | [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md), [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) |
| OTP, login, service WhatsApp | [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md), [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md) | [07-environments-whatsapp.md](07-environments-whatsapp.md) |
| Menjalankan lokal, staging, CI, mengisi `.env` | [07-environments.md](07-environments.md) | [07-environments-docker-staging.md](07-environments-docker-staging.md), [07-environments-ci.md](07-environments-ci.md), [07-environments-env.md](07-environments-env.md) |
| Memberi nama (kelas, berkas, route, variabel, enum) | [05-code-style.md](05-code-style.md) §2 ([2.2 konvensi nama](05-code-style.md#22-konvensi-nama), [2.3 pola nama per jenis](05-code-style.md#23-nama-kelas-berkas-route-dan-test-per-jenis)) | [Indeks istilah](#indeks-istilah) |
| Mencari tempat sebuah istilah didefinisikan | [Indeks istilah](#indeks-istilah) | spec domain §6 yang ditunjuk |
| Menambah atau mengubah istilah | bagian [Aturan dokumen](#aturan-dokumen) (istilah didefinisikan sekali) | spec domain pemilik §6, lalu perbarui [README-indeks-istilah.md](README-indeks-istilah.md) |
| Mencatat hal terbuka, usulan, atau keputusan baru | bagian [Aturan dokumen](#aturan-dokumen) (mencatat) | [09-open-items.md](09-open-items.md); keputusan di bagian "Keputusan & alasan" dokumen pemilik |
| Menemukan selisih dokumen dan aplikasi yang butuh kode | [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah) | dokumen pemilik topik |
| Menulis atau memecah dokumen | bagian [Aturan dokumen](#aturan-dokumen) | berkas template yang sejenis |
| Melihat isi atau keputusan dokumen lama | bagian [Riwayat](#riwayat) | [Penanda dokumen lama](#penanda-dokumen-lama) untuk lokasi baru |

### Pemilik topik

Bila dua dokumen bertentangan, pemilik topik di bawah inilah yang diikuti sementara (lihat [Aturan dokumen](#aturan-dokumen)).

| Topik | Dokumen pemilik |
|---|---|
| Produk, ruang lingkup, peran, kebutuhan non-fungsional | [01-product.md](01-product.md) |
| Stack, struktur folder, lapisan request, polling, scheduler, queue | [02-architecture.md](02-architecture.md) |
| Aturan database umum, relasi lintas domain, transaksi dan locking | [03-data-model.md](03-data-model.md) |
| Ancaman, auth, otorisasi berlapis, privasi, file, audit, secret | [04-security-privacy.md](04-security-privacy.md) |
| Gaya kode, bahasa, penamaan | [05-code-style.md](05-code-style.md) |
| Strategi dan cara menjalankan test | [06-testing.md](06-testing.md) |
| Lingkungan, deploy, CI, nama variabel `.env` | [07-environments.md](07-environments.md) |
| Status milestone dan fitur | [08-roadmap-status.md](08-roadmap-status.md) |
| Hal terbuka dan usulan yang menunggu user | [09-open-items.md](09-open-items.md) |
| Akun, identitas pasien, pemulihan akses | [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md) |
| Role, permission, klinik, cabang, dokter, asisten, pengguna | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) |
| Jadwal praktik, sesi, kuota | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) |
| Pendaftaran, persetujuan, pembatalan, walk-in, dashboard petugas | [domains/04-booking/spec.md](domains/04-booking/spec.md) |
| Antrean sesi | [domains/05-queue/spec.md](domains/05-queue/spec.md) |
| Kunjungan, catatan medis, delegasi edit, lampiran, No. RM | [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md) |
| Bank tindakan | [domains/06-clinical-records/spec-bank-tindakan.md](domains/06-clinical-records/spec-bank-tindakan.md) |
| Odontogram, data periodontal, katalog kondisi gigi | [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md) |
| Kalender asisten | [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md) |
| Notifikasi in-app dan pemberitahuan WhatsApp perubahan pendaftaran | [domains/09-notifications/spec.md](domains/09-notifications/spec.md) |
| Laporan operasional dan audit log | [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) |
| Pengaturan sistem, teks persetujuan, status WhatsApp admin | [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) |
| Service WhatsApp dan pengiriman OTP | [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) |
| Nilai token, tata letak, komponen, teks UI, aksesibilitas | [design/README.md](design/README.md) (indeks pemilik per topik desain) |
| Layar per halaman | `ui.md` domain pemilik |

Bila sebuah hal terasa cocok di dua domain dan pemiliknya tidak jelas, jangan memutuskan sendiri: catat sebagai hal terbuka di [09-open-items.md](09-open-items.md) dan laporkan ke user.

## Struktur folder

```
project_doc/
├── README.md                    peta baca, aturan dokumen, label sumber, riwayat
├── README-indeks-istilah.md     indeks istilah (lanjutan README.md)
├── 01-product.md                produk
├── 02-architecture*.md          arsitektur
├── 03-data-model.md             database umum
├── 04-security-privacy*.md      keamanan dan privasi
├── 05-code-style*.md            gaya kode, bahasa, penamaan
├── 06-testing*.md               test
├── 07-environments*.md          lingkungan dan deploy
├── 08-roadmap-status.md         status
├── 09-open-items.md             hal terbuka
├── domains/NN-<nama>/           spec · backend · data · ui · tests (12 domain)
└── design/                      README, 01–06, 04-components/
```

Empat berkas aturan kerja AI (`AGENTS.md`, `SOUL.md`, `CLAUDE.md`, `DESIGN.md`) ada di akar repo, bukan di folder ini (lihat [Berkas aturan kerja AI di akar repo](#berkas-aturan-kerja-ai-di-akar-repo)).

Berkas di bawah ini adalah seluruh isi folder ini. Tabel ini dibuat dari daftar berkas yang ada, termasuk berkas pecahan (pola D-490: awalan nama berkas yang sama dengan berkas induk). Berkas pecahan dibaca bersama berkas induknya.

### Berkas di akar

| Berkas | Tujuan |
|---|---|
| [01-product.md](01-product.md) | Visi, masalah, ruang lingkup dan non-goal, peran ringkas, NFR dan KPI, definisi selesai |
| [02-architecture.md](02-architecture.md) | Stack, struktur folder, lapisan request, polling, scheduler, queue |
| [02-architecture-keputusan.md](02-architecture-keputusan.md) | Keputusan di balik arsitektur dan alasannya (lanjutan 02-architecture.md) |
| [03-data-model.md](03-data-model.md) | Aturan database umum, pemilik tabel, relasi lintas domain, FK sirkular, transaksi dan locking |
| [04-security-privacy.md](04-security-privacy.md) | Kontrol keamanan dan privasi lintas aplikasi |
| [04-security-privacy-checklist.md](04-security-privacy-checklist.md) | Daftar kontrol keamanan dengan status dan bukti test |
| [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md) | Keputusan di balik aturan keamanan dan alasannya |
| [05-code-style.md](05-code-style.md) | Gaya kode, aturan bahasa dan penamaan, larangan, pemeriksaan lokal, commit, branch, review |
| [05-code-style-laravel.md](05-code-style-laravel.md) | Gaya kode PHP dan Laravel |
| [05-code-style-react.md](05-code-style-react.md) | Gaya kode TypeScript dan React |
| [06-testing.md](06-testing.md) | Strategi test, level, CI, cara menjalankan; peta test wajib per domain |
| [06-testing-konvensi.md](06-testing-konvensi.md) | Konvensi menulis test (Pest, Vitest, factory, seeder uji, asersi) |
| [06-testing-pola-browser.md](06-testing-pola-browser.md) | Pola test Pest Browser (Playwright) |
| [07-environments.md](07-environments.md) | Lokal, staging, produksi dan `.env` (nama variabel saja) |
| [07-environments-ci.md](07-environments-ci.md) | Job GitHub Actions per push dan pull request |
| [07-environments-docker-staging.md](07-environments-docker-staging.md) | Grup Docker staging dari nol dan bedanya dengan produksi |
| [07-environments-env.md](07-environments-env.md) | Daftar variabel `.env` (nama saja, tanpa nilai) |
| [07-environments-whatsapp.md](07-environments-whatsapp.md) | Menyiapkan service WhatsApp per lingkungan |
| [08-roadmap-status.md](08-roadmap-status.md) | Status milestone dan fitur, yang ditunda |
| [09-open-items.md](09-open-items.md) | OQ terbuka dan usulan DL yang menunggu user, pekerjaan kode terpisah |
| [README-indeks-istilah.md](README-indeks-istilah.md) | Indeks istilah: tautan ke tempat definisi tiap istilah (lanjutan README.md) |

### Berkas aturan kerja AI di akar repo

Empat berkas ini ada di akar repo, di luar folder `project_doc/`.

| Berkas | Tujuan |
|---|---|
| [AGENTS.md](../AGENTS.md) | Aturan kerja AI coding |
| [SOUL.md](../SOUL.md) | Sikap kerja AI dan karakter produk |
| [CLAUDE.md](../CLAUDE.md) | Pengimpor `AGENTS.md` untuk Claude Code |
| [DESIGN.md](../DESIGN.md) | Pintu masuk desain: aturan emas dan peta `design/` |

### `domains/` — satu folder per domain

Urutan bagian tetap di tiap berkas domain: `spec.md` (batas domain, peran, kebutuhan, aturan, status, istilah dan enum, keputusan, hal terbuka), `backend.md`, `data.md`, `ui.md`, `tests.md`. Bila bagian tidak berlaku, ditulis "Tidak ada.".

| Domain | Berkas | Isi |
|---|---|---|
| **01-auth-account** | [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/01-auth-account/backend.md](domains/01-auth-account/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/01-auth-account/data.md](domains/01-auth-account/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/01-auth-account/ui.md](domains/01-auth-account/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/01-auth-account/tests.md](domains/01-auth-account/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **02-access-organization** | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/02-access-organization/spec-aturan-operasional.md](domains/02-access-organization/spec-aturan-operasional.md) | Aturan bisnis dokter, asisten, cabang, undangan, penugasan, onboarding (lanjutan §4 spec) |
|  | [domains/02-access-organization/backend.md](domains/02-access-organization/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/02-access-organization/data.md](domains/02-access-organization/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/02-access-organization/ui.md](domains/02-access-organization/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/02-access-organization/tests.md](domains/02-access-organization/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **03-schedule-sessions** | [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/03-schedule-sessions/backend.md](domains/03-schedule-sessions/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/03-schedule-sessions/data.md](domains/03-schedule-sessions/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/03-schedule-sessions/ui.md](domains/03-schedule-sessions/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **04-booking** | [domains/04-booking/spec.md](domains/04-booking/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/04-booking/backend.md](domains/04-booking/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/04-booking/data.md](domains/04-booking/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/04-booking/ui.md](domains/04-booking/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/04-booking/tests.md](domains/04-booking/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **05-queue** | [domains/05-queue/spec.md](domains/05-queue/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/05-queue/backend.md](domains/05-queue/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/05-queue/data.md](domains/05-queue/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/05-queue/ui.md](domains/05-queue/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/05-queue/tests.md](domains/05-queue/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **06-clinical-records** | [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/06-clinical-records/spec-bank-tindakan.md](domains/06-clinical-records/spec-bank-tindakan.md) | Bank tindakan: asal tindakan, hak, aturan nama, data bawaan, catatan aktivitas, keputusan |
|  | [domains/06-clinical-records/backend.md](domains/06-clinical-records/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/06-clinical-records/data.md](domains/06-clinical-records/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/06-clinical-records/ui.md](domains/06-clinical-records/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/06-clinical-records/tests.md](domains/06-clinical-records/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **07-odontogram** | [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/07-odontogram/backend.md](domains/07-odontogram/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/07-odontogram/data.md](domains/07-odontogram/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/07-odontogram/ui.md](domains/07-odontogram/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/07-odontogram/tests.md](domains/07-odontogram/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **08-assistant-calendar** | [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/08-assistant-calendar/backend.md](domains/08-assistant-calendar/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/08-assistant-calendar/data.md](domains/08-assistant-calendar/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/08-assistant-calendar/ui.md](domains/08-assistant-calendar/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/08-assistant-calendar/ui-calendar-grid.md](domains/08-assistant-calendar/ui-calendar-grid.md) | Pita sesi, kotak janji temu, drag, dialog Pindahkan (lanjutan ui) |
|  | [domains/08-assistant-calendar/ui-panels.md](domains/08-assistant-calendar/ui-panels.md) | Panel sesi, detail, wizard pemeriksaan, riwayat, walk-in (lanjutan ui) |
|  | [domains/08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **09-notifications** | [domains/09-notifications/spec.md](domains/09-notifications/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/09-notifications/backend.md](domains/09-notifications/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/09-notifications/data.md](domains/09-notifications/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/09-notifications/ui.md](domains/09-notifications/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/09-notifications/tests.md](domains/09-notifications/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **10-reports-audit** | [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/10-reports-audit/spec-audit-aksi.md](domains/10-reports-audit/spec-audit-aksi.md) | Aksi domain lain yang ditulis ke audit log (lanjutan §4.3 spec) |
|  | [domains/10-reports-audit/backend.md](domains/10-reports-audit/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/10-reports-audit/data.md](domains/10-reports-audit/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/10-reports-audit/ui.md](domains/10-reports-audit/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/10-reports-audit/tests.md](domains/10-reports-audit/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **11-admin-settings** | [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/11-admin-settings/backend.md](domains/11-admin-settings/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/11-admin-settings/data.md](domains/11-admin-settings/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/11-admin-settings/ui.md](domains/11-admin-settings/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/11-admin-settings/tests.md](domains/11-admin-settings/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |
| **12-whatsapp-service** | [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) | Batas, aturan bisnis, status, istilah dan enum, keputusan |
|  | [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) | Route, FormRequest, Action, Policy, props, kode galat |
|  | [domains/12-whatsapp-service/data.md](domains/12-whatsapp-service/data.md) | Tabel, invarian, transaksi dan locking, ERD |
|  | [domains/12-whatsapp-service/ui.md](domains/12-whatsapp-service/ui.md) | Halaman, susunan, komponen, teks UI, keadaan, responsif |
|  | [domains/12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md) | TC ke berkas test, test wajib keamanan dan tampilan, pola |

### `design/` — tampilan dan pengalaman pengguna

| Berkas | Tujuan |
|---|---|
| [design/01-principles-brand.md](design/01-principles-brand.md) | Tujuan dan prinsip tampilan, acuan visual, merek |
| [design/02-design-tokens.md](design/02-design-tokens.md) | Pemilik nilai token: warna, huruf, bayangan, gerak, breakpoint |
| [design/02-design-tokens-khusus.md](design/02-design-tokens-khusus.md) | Token odontogram, nilai kode di luar token, kontrak cetak PDF (lanjutan token) |
| [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md) | Spasi, tinggi kontrol, radius, token kalender sesi (lanjutan token) |
| [design/03-layout-navigation.md](design/03-layout-navigation.md) | Istilah navigasi, kerangka halaman, top bar, header halaman, tabel di layar kecil, breakpoint |
| [design/03-layout-navigation-sidebar.md](design/03-layout-navigation-sidebar.md) | Sidebar, menu bersarang, pohon menu per peran (lanjutan layout) |
| [design/03-layout-navigation-tab.md](design/03-layout-navigation-tab.md) | Tab pil, tab bergaris, tab ber-URL, profil pasien dua kolom (lanjutan layout) |
| [design/04-components/01-buttons-forms.md](design/04-components/01-buttons-forms.md) | Tombol, form, isian |
| [design/04-components/02-cards-alerts-badges.md](design/04-components/02-cards-alerts-badges.md) | Kartu, alert, badge status, pil perhatian, indikator kesegaran |
| [design/04-components/03-tables-lists.md](design/04-components/03-tables-lists.md) | Tabel bergaris dan daftar baris |
| [design/04-components/04-data-table.md](design/04-components/04-data-table.md) | Data Table: bar atas, paginasi, pilih baris, tata letak |
| [design/04-components/05-overlays-feedback.md](design/04-components/05-overlays-feedback.md) | Dialog, sheet, toast, lonceng, keadaan memuat, kosong, galat |
| [design/04-components/README.md](design/04-components/README.md) | Indeks komponen dan pemiliknya, aturan seluruh kit |
| [design/05-ux-writing.md](design/05-ux-writing.md) | Gaya teks UI, kata baku, format tanggal dan angka |
| [design/05-ux-writing-galat.md](design/05-ux-writing-galat.md) | Teks keadaan gagal, peringatan, pesan validasi (lanjutan teks UI) |
| [design/06-accessibility.md](design/06-accessibility.md) | Aksesibilitas WCAG 2.1 AA: kontras, fokus, target sentuh, semantik, gerak |
| [design/README.md](design/README.md) | Indeks dokumen desain, cara memakai token, aturan desain, layar per domain |

## Aturan dokumen

Dokumen di folder ini adalah acuan. Hal yang tidak tertulis di sini tidak boleh diasumsikan: tanyakan ke user. Tidak ada perubahan diam-diam: setiap keputusan dan usulan di luar yang tertulis dicatat (lihat "Mencatat" di bawah).

### Satu pemilik, berhenti dan lapor

1. **Setiap hal punya satu dokumen pemilik** (lihat [Pemilik topik](#pemilik-topik)). Dokumen lain menautkan ke pemilik, tidak menyalin isinya.
2. **Keputusan ditulis di dokumen pemilik**, di samping aturan yang diatur keputusan itu, pada bagian "Keputusan & alasan".
3. **Perubahan aplikasi memperbarui dokumen pemilik dalam perubahan yang sama** dengan kodenya, bila kontrak berubah (skema, enum, route, permission, alur, teks baku).
4. **Bila dua dokumen bertentangan, atau dokumen bertentangan dengan kode, dan tidak ada keputusan yang menyelesaikannya, tidak ada urutan menang otomatis.** AI berhenti di butir itu, melapor ke user, dan mencatatnya sebagai hal terbuka di [09-open-items.md](09-open-items.md). Sementara itu AI mengikuti dokumen pemilik topik menurut tabel [Pemilik topik](#pemilik-topik), dan tidak "memperbaiki" salah satu sisi diam-diam.
5. **Jangan memperbaiki balik hal yang sengaja diputuskan.** Alasan keputusan yang masih berlaku ada di bagian "Keputusan & alasan" dokumen pemilik; baca alasannya sebelum mengubah aturan di sampingnya.

### Kebutuhan dan penerimaan

- ID kebutuhan lama (mis. `AUTH-11`, `BOOK-03`, `TC-15`) dipertahankan di `spec.md` §3 dan `tests.md` domain sebagai jejak dari kebutuhan ke test.
- Kriteria penerimaan berlaku di server **dan** UI, kecuali disebut hanya salah satunya. Hak akses dan pembatasan dokter dan cabang selalu berlaku walau tidak diulang di setiap baris.
- Isi [01-product.md](01-product.md) (kebutuhan dan keputusan produk) hanya diubah atas permintaan user.
- Hal terbuka (OQ) yang menjadi syarat sebuah fitur harus diputuskan sebelum fitur atau deployment yang bergantung padanya diaktifkan. Usulan (DL) yang masih menunggu user belum boleh dikodekan.

### Menulis dokumen

1. **Header metadata** di setiap berkas: tabel Tujuan, Sumber kebenaran, Diselaraskan pada, Baca bersama. Contoh: awal berkas ini. Pengecualian: empat berkas aturan AI di akar repo ([daftar](#berkas-aturan-kerja-ai-di-akar-repo); `AGENTS.md`, `SOUL.md`, `DESIGN.md`, `CLAUDE.md`) tidak memakai header ini, karena dimuat otomatis setiap sesi AI dan harus ringkas; `CLAUDE.md` hanya berisi `@AGENTS.md`.
2. **Template berkas domain** (urutan bagian tetap; bagian yang tidak berlaku ditulis "Tidak ada." agar AI tidak menebak):
   - `spec.md`: 1 Batas domain · 2 Peran yang terlibat · 3 Kebutuhan · 4 Aturan bisnis · 5 Status dan transisi · 6 Istilah & enum · 7 Keputusan & alasan · 8 Hal terbuka;
   - `backend.md`: 1 Route · 2 FormRequest · 3 Action · 4 Policy dan otorisasi · 5 Resource dan props Inertia · 6 Job, Command, Notification, Scheduler · 7 Kode galat dan pesan · 8 Path kode;
   - `data.md`: 1 Tabel milik domain · 2 Invarian · 3 Transaksi dan locking · 4 ERD · 5 Seeder dan factory;
   - `ui.md`: 1 Halaman · 2 Susunan · 3 Komponen domain · 4 Teks UI khusus domain · 5 Keadaan · 6 Responsif;
   - `tests.md`: 1 TC PRD ke berkas test · 2 Test wajib keamanan dan tampilan · 3 Pola khusus domain.
3. **Tulis keadaan saat ini.** Dilarang anotasi riwayat seperti "[diubah D-xx]", "sebelumnya …", "diganti …". Rujukan D-xx hanya di bagian "Keputusan & alasan", berformat `D-xx — alasan satu kalimat`.
4. **Link, jangan menyalin.** Hal milik dokumen lain cukup ditautkan dengan tautan relatif; setiap tautan dan anchor harus ada.
5. **Istilah didefinisikan sekali.** Tempat definisi menurut jenis istilah:

   | Jenis | Definisi di |
   |---|---|
   | Istilah dan enum satu domain | `domains/<NN-nama>/spec.md` §6 Istilah & enum |
   | Role dan permission | [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) |
   | Aturan bahasa dan penamaan kode | [05-code-style.md](05-code-style.md) §2 ([§2.1 bahasa](05-code-style.md#21-bahasa), [§2.2 konvensi nama](05-code-style.md#22-konvensi-nama), [§2.3 pola nama per jenis](05-code-style.md#23-nama-kelas-berkas-route-dan-test-per-jenis), [§2.4 pesan validasi](05-code-style.md#24-pesan-validasi)) |
   | Label UI baku dan kata baku tindakan | [design/05-ux-writing.md](design/05-ux-writing.md) |
   | Istilah komponen dan istilah navigasi | [design/04-components/README.md](design/04-components/README.md) (pemilik tiap komponen), [design/03-layout-navigation.md](design/03-layout-navigation.md#istilah-navigasi) |

   Istilah baru, istilah yang berubah arti, atau istilah yang pindah domain dicatat di tempat definisinya lalu ditambahkan ke [README-indeks-istilah.md](README-indeks-istilah.md); tempat lain menautkan ke definisi itu.
6. **Ukuran: sekitar 50 KB per berkas.** Berkas yang melewatinya dibagi per tema dengan awalan nama berkas induk (pola D-490: `ui-*.md`, `spec-*.md`, dan seterusnya), saling bertautan, tanpa membuang isi. Berkas induk menautkan pecahannya di "Baca bersama", dan pecahan baru ditambahkan ke tabel [Struktur folder](#struktur-folder).
7. **Bahasa (D-01):** dokumen berbahasa Indonesia, nama di kode berbahasa Inggris, label UI berbahasa Indonesia. Kalimat pendek dan jelas.
8. **Nama berkas (D-02):** nomor lalu kebab-case, mis. `04-security-privacy.md`.
9. **Setiap angka dan nama punya sumber** di kode, di dokumen pemilik, atau di keputusan. Yang belum dicek ditulis `[VERIFIKASI]`; yang belum diputuskan ditulis `[TERBUKA OQ-xx]` (lihat [Label sumber](#label-sumber)).

### Mencatat

- **Keputusan baru** (dari user): tulis di "Keputusan & alasan" dokumen pemilik sebagai `D-xx — alasan satu kalimat`. Penomoran D, DL, dan OQ **dilanjutkan** dari nomor terakhir; nomor D-406 sampai D-412 sudah dialokasikan ke pekerjaan GA (Google Analytics) dan tidak dipakai ulang.
  Nomor D, DL, dan OQ berikutnya dilihat di [09-open-items.md](09-open-items.md#cara-memakai).
- **Hal terbuka baru:** beri nomor OQ berikutnya di [09-open-items.md](09-open-items.md) (nomor, pertanyaan, dokumen pemilik), lalu tandai tempat yang bergantung padanya dengan `[TERBUKA OQ-xx]` dan tautan `09-open-items.md#oq-nnn`. Jangan mengisi jawabannya dengan tebakan.
- **Usulan (improve di luar yang diminta):** tulis sebagai usulan dengan status Diusulkan di [09-open-items.md](09-open-items.md), lalu laporkan ke user. Kode yang bergantung pada usulan baru dikerjakan setelah disetujui.
- **Requirement tidak jelas atau dua sumber bertentangan:** berhenti dan tanya user; jangan mengarang.
- **Selisih dokumen dan aplikasi yang sudah diputuskan** dan butuh perubahan kode dicatat di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah).

## Aturan desain

Pekerjaan tampilan membaca [DESIGN.md](../DESIGN.md) (aturan emas) dan [design/README.md](design/README.md) (indeks dokumen desain) lebih dulu. Ringkasnya, tanpa menyalin isinya:

- **Nilai hanya dari token.** Warna, huruf, spasi, tinggi kontrol, radius, bayangan, gerak, breakpoint: [design/02-design-tokens.md](design/02-design-tokens.md) dan pecahannya; cara memakainya di [design/README.md](design/README.md#cara-memakai-token).
- **Pemilik per topik desain:** nilai di berkas token; kerangka dan navigasi di [design/03-layout-navigation.md](design/03-layout-navigation.md); komponen di [design/04-components/README.md](design/04-components/README.md); teks di [design/05-ux-writing.md](design/05-ux-writing.md); aksesibilitas di [design/06-accessibility.md](design/06-accessibility.md); layar di `ui.md` domain. Daftar aturan desain dan penanganan dokumen desain yang bertentangan: [design/README.md](design/README.md#aturan-desain).
- **Pola atau token baru** tidak dibuat diam-diam; usulkan lewat [09-open-items.md](09-open-items.md).
- **Pemeriksaan tampilan:** lebar 390, 768, dan 1440 px, kontras, dan fokus keyboard (butir 6 di [design/README.md](design/README.md#aturan-desain)).
- **Label sumber desain** (`[BRAND]`, `[PNG]`, `[MP4]`, `[TASTE]`): [design/README.md](design/README.md#label-sumber-desain).

## Label sumber

Label menandai asal dan status sebuah pernyataan.

| Label | Arti | Perlakuan |
|---|---|---|
| `[PRD …]` (mis. `[PRD §x]`, `[PRD AUTH-01]`) | Berasal dari PRD lama | Isi yang berlaku sudah ada di dokumen pemilik; ID kebutuhan dipertahankan sebagai jejak. PRD lama dilihat lewat [Riwayat](#riwayat) |
| `[D-xx]` atau `D-xx` | Keputusan user | Berlaku. Ditulis di "Keputusan & alasan" dokumen pemilik; ikuti dan jangan "perbaiki balik" |
| `[DL-xx]` atau `DL-xx` | Usulan tim | Yang tertulis di "Keputusan & alasan" sudah disetujui dan berlaku. Usulan yang masih menunggu ada di [09-open-items.md](09-open-items.md); kerjakan hanya setelah user menyetujui |
| `[KIT]` | Fakta isi `laravel/react-starter-kit` yang sudah dicek | Ikuti |
| `[VERIFIKASI]` | Belum dicek langsung | Wajib dicek saat dikerjakan, lalu dokumen diperbarui |
| `[TERBUKA OQ-xx]` | Belum diputuskan | Jangan diisi tebakan; pertanyaannya ada di [09-open-items.md](09-open-items.md) (`#oq-nnn`); tanya user bila tugas membutuhkannya |

## Indeks istilah

Daftar lengkap ada di [README-indeks-istilah.md](README-indeks-istilah.md) (berkas pecahan README, pola D-490): satu baris per istilah, urut abjad, berisi tautan ke berkas dan bagian tempat istilah **didefinisikan**. Definisi tidak ditulis di indeks.

Cara memakai: cari istilah di indeks, buka tautannya, baca definisinya di sana. Istilah yang tidak ada di indeks tidak punya definisi tertulis: jangan menebak artinya; tanyakan ke user dan ikuti aturan "Istilah didefinisikan sekali" di [Aturan dokumen](#aturan-dokumen).

Isi indeks (323 baris):

| Jenis | Jumlah |
|---|---|
| istilah | 156 |
| enum | 32 |
| istilah komponen | 26 |
| izin | 19 |
| nilai kondisi gigi bawaan | 15 |
| istilah navigasi | 13 |
| nilai `AppointmentStatus` | 9 |
| nilai `MedicalRecordField` | 9 |
| nilai `PeriodontalSite` | 6 |
| label UI | 5 |
| nilai `AdditionalToothSurface` | 5 |
| nilai `ToothSurface` | 5 |
| penamaan | 5 |
| role | 5 |
| nilai `Dentition` | 3 |
| nilai `SessionState` | 3 |
| nilai `AppointmentEventType` | 2 |
| nilai `AppointmentSource` | 2 |
| kelas notifikasi | 1 |
| tabel | 1 |
| kolom | 1 |

## Riwayat

Riwayat dokumen lama **tidak disalin** ke folder ini. Dokumentasi lama (isi `project_doc/` sebelum diganti dokumen ini, termasuk decision log, `microtask/`, dan `serah-terima/`) dan berkas akar lama (`AGENTS.md`, `SOUL.md`, `CLAUDE.md`, `DESIGN.md`) tidak ada lagi di pohon kerja; titik riwayatnya adalah commit `52c8d6b` (staging). Cara melihatnya:

```bash
git show 52c8d6b:project_doc/<berkas>
git show 52c8d6b:AGENTS.md
git ls-tree -r --name-only 52c8d6b project_doc
```

Berkas kerja penyusunan dokumen ini (peta migrasi, temuan, laporan) ada di riwayat git branch `docs/project-doc-update` (commit `898ebb7`) dan tidak dibaca saat bekerja.

Keputusan yang masih berlaku sudah ditulis sebagai aturan di dokumen pemilik beserta bagian "Keputusan & alasan". Keputusan yang sudah diganti dan catatan proses (git, CI, orkestrasi, riwayat tiket) tidak disalin; bila perlu, cari di riwayat.

### Penanda dokumen lama

Kode, test, dan catatan lama masih dapat menyebut dokumen lama dengan nomor pendek (mis. `design/06 §5`, `08 §5A`, `PRD §7.5`). Tabel ini menunjukkan ke mana isi tiap dokumen lama pindah.

| Rujukan lama | Berkas lama (`52c8d6b`) | Lokasi baru |
|---|---|---|
| `01`, `PRD` | `01-prd.md` | Visi, ruang lingkup, peran, kebutuhan non-fungsional: [01-product.md](01-product.md). Kebutuhan fungsional (ID `AUTH-`, `BOOK-`, dan seterusnya): `spec.md` tiap folder di [domains/](domains/). Keamanan dan privasi: [04-security-privacy.md](04-security-privacy.md). Pertanyaan (Q) yang masih terbuka: [09-open-items.md](09-open-items.md). Arsitektur dan polling: [02-architecture.md](02-architecture.md) |
| `02`, `TRD` | `02-trd.md` | Stack dan arsitektur: [02-architecture.md](02-architecture.md). Alat, versi, lokal, CI, `.env`: [07-environments.md](07-environments.md) dan [07-environments-ci.md](07-environments-ci.md), [07-environments-env.md](07-environments-env.md). Service WhatsApp: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md). NFR dan ruang lingkup: [01-product.md](01-product.md). Cara menjalankan test dan CI: [06-testing.md](06-testing.md) |
| `03` | `03-system-design.md` | Kontrak backend dan alur per fitur: `backend.md` (juga `spec.md`, `data.md`, `tests.md`) tiap folder di [domains/](domains/). Susunan halaman dan struktur frontend: `ui.md` domain dan [02-architecture.md](02-architecture.md). Otorisasi dan privasi: [04-security-privacy.md](04-security-privacy.md) |
| `04`, `ERD` | `04-erd.md` | [03-data-model.md](03-data-model.md) (relasi antartabel) dan `data.md` tiap folder di [domains/](domains/) |
| `05`, `schema` | `05-backend-schema.md` | `data.md` tiap folder di [domains/](domains/) (kolom, indeks, aturan) dan [03-data-model.md](03-data-model.md); aturan bisnis di `spec.md` domain |
| `06` | `06-code-style.md` | [05-code-style.md](05-code-style.md), [05-code-style-laravel.md](05-code-style-laravel.md), [05-code-style-react.md](05-code-style-react.md); aturan kerja AI: [../AGENTS.md](../AGENTS.md); konvensi test: [06-testing-konvensi.md](06-testing-konvensi.md) |
| `07` | `07-security.md` | [04-security-privacy.md](04-security-privacy.md), [04-security-privacy-checklist.md](04-security-privacy-checklist.md), [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md); aturan akses per domain di `spec.md` dan `backend.md` domain |
| `08` | `08-testing.md` | Aturan umum: [06-testing.md](06-testing.md), [06-testing-konvensi.md](06-testing-konvensi.md), [06-testing-pola-browser.md](06-testing-pola-browser.md). Skenario test: `tests.md` tiap folder di [domains/](domains/). Aturan yang diuji per fitur juga ada di `spec.md`, `ui.md`, dan `data.md` domain. Catatan merah/hijau dan run CI tidak disalin |
| `09` | `09-implementation-plan.md` | Status milestone dan fitur: [08-roadmap-status.md](08-roadmap-status.md). Aturan yang ada di dalam tiket: dokumen domain di [domains/](domains/) (`spec.md`, `backend.md`, `data.md`, `ui.md`, `tests.md`). Aturan eksekusi tiket: [../AGENTS.md](../AGENTS.md) dan [06-testing.md](06-testing.md). Urutan tiket, bukti, dan riwayat tidak disalin; lihat riwayat |
| `10` | `10-decision-log.md` | Keputusan yang berlaku: aturan di dokumen pemilik dan bagian "Keputusan & alasan"-nya. Pertanyaan dan usulan terbuka: [09-open-items.md](09-open-items.md). Keputusan yang sudah diganti dan catatan proses tidak disalin; lihat riwayat |
| `11`, `glossary` | `11-glossary.md` | [README-indeks-istilah.md](README-indeks-istilah.md) (letak definisi) dan bagian istilah `spec.md` domain pemilik |
| `README` | `README.md` | [README.md](README.md) (aturan dokumen, peta baca, label sumber) |
| `design/01` | `design/01-reference-analysis.md` | [design/01-principles-brand.md](design/01-principles-brand.md) |
| `design/02` | `design/02-design-tokens.md` | [design/02-design-tokens.md](design/02-design-tokens.md), [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md), [design/02-design-tokens-khusus.md](design/02-design-tokens-khusus.md) |
| `design/03` | `design/03-layout-navigation.md` | [design/03-layout-navigation.md](design/03-layout-navigation.md), [design/03-layout-navigation-sidebar.md](design/03-layout-navigation-sidebar.md), [design/03-layout-navigation-tab.md](design/03-layout-navigation-tab.md) |
| `design/04` | `design/04-components.md` | Komponen umum (tombol, form, kartu, badge, tabel, Data Table, dialog, sheet, toast, memuat/kosong/galat): folder [design/04-components/](design/04-components/README.md). Komponen domain: kalender asisten, wizard pemeriksaan, dan panel bertumpuk (§14–§19 lama) di [domains/08-assistant-calendar/ui.md](domains/08-assistant-calendar/ui.md), [ui-calendar-grid.md](domains/08-assistant-calendar/ui-calendar-grid.md), dan [ui-panels.md](domains/08-assistant-calendar/ui-panels.md); odontogram (§12) di [domains/07-odontogram/ui.md](domains/07-odontogram/ui.md); baris antrean (§7.3) di [domains/05-queue/ui.md](domains/05-queue/ui.md); panel notifikasi (§8.3) di [domains/09-notifications/ui.md](domains/09-notifications/ui.md); komponen booking (§11) di [domains/04-booking/ui.md](domains/04-booking/ui.md); tabel laporan dan audit di [domains/10-reports-audit/ui.md](domains/10-reports-audit/ui.md). Sidebar (§13): [design/03-layout-navigation.md](design/03-layout-navigation.md). Teks: [design/05-ux-writing.md](design/05-ux-writing.md). Fokus dan target sentuh: [design/06-accessibility.md](design/06-accessibility.md) |
| `design/05` | `design/05-booking-flow.md` | Alur pendaftaran pasien dan walk-in: [domains/04-booking/ui.md](domains/04-booking/ui.md) dan [domains/04-booking/spec.md](domains/04-booking/spec.md) |
| `design/06` | `design/06-screens.md` | Tidak ada satu berkas: layar tiap halaman ada di `ui.md` tiap folder di [domains/](domains/). Berkas [design/06-accessibility.md](design/06-accessibility.md) yang bernomor sama berisi aksesibilitas, bukan daftar layar; aturan akses dan privasi layar di [04-security-privacy.md](04-security-privacy.md) dan `backend.md` domain |
| `design/07` | `design/07-ux-writing-accessibility.md` | Teks UI umum: [design/05-ux-writing.md](design/05-ux-writing.md), [design/05-ux-writing-galat.md](design/05-ux-writing-galat.md). Teks khusus satu halaman (termasuk kalender asisten, §2d lama): bagian "4. Teks UI khusus domain" di `ui.md` domain. Aksesibilitas (§5, §5a lama): [design/06-accessibility.md](design/06-accessibility.md). Privasi di layar (§6 lama): [04-security-privacy.md](04-security-privacy.md) |
| `design/README` | `design/README.md` | [design/README.md](design/README.md) |
| `microtask/` | `microtask/` (44 berkas) | Tidak disalin; lihat riwayat |
| `serah-terima/` | `serah-terima/` | Tidak disalin; lihat riwayat |
| `HANDOFF.md` | `HANDOFF.md` di akar repo | Tidak disalin dan dihapus dari repo; lihat riwayat |

Nomor bagian (`§`) lama tidak berpadanan satu lawan satu dengan bagian baru, jadi isi lama dibaca dengan perintah di atas. Kode dan test merujuk dokumen dengan format di [05-code-style.md](05-code-style.md#14-komentar) §1.4.

## Keputusan & alasan

- D-474 — tiap hal punya satu dokumen pemilik dan bila dokumen bertentangan AI berhenti dan melapor tanpa urutan menang otomatis, karena user menilai dokumen yang tidak sinkron sebagai masalah serius.
- D-473 (butir 12.6) — aturan halaman depan GitHub ditulis di `AGENTS.md` di akar repo tanpa berkas baru, karena user memilih panduan kerja AI sebagai tempatnya.
- D-473 (butir 12.8) — penomoran D, DL, dan OQ dilanjutkan dari nomor terakhir dan nomor D-406 sampai D-412 tidak dipakai ulang, karena nomor itu sudah dialokasikan ke pekerjaan GA (Google Analytics).
- D-490 — berkas yang melewati sekitar 50 KB dibagi per tema dengan awalan nama berkas induk, saling bertautan, tanpa membuang isi, karena berkas besar dibaca AI hanya sepotong-potong; indeks istilah memakai pola ini.
- D-02 — nama berkas dokumen memakai nomor dan kebab-case, agar penamaan berkas dokumentasi seragam.
- D-01 — dokumen berbahasa Indonesia, nama di kode Inggris, label UI Indonesia, agar penamaan seragam dan istilah UI sesuai pengguna.
- D-543 — Empat berkas aturan AI di akar repo (AGENTS, SOUL, DESIGN, CLAUDE) tidak memakai header metadata karena dimuat otomatis setiap sesi AI dan harus ringkas; bentuk `AGENTS.md` mengikuti praktik resmi berkas aturan AI (judul dan butir, lugas, tautan ke README tanpa menyalin isinya).
- D-549 — rujukan dokumen lama di kode dan test dibetulkan ke lokasi baru dengan nama berkas lengkap, penanda lama → baru ada di [Penanda dokumen lama](#penanda-dokumen-lama), dan `HANDOFF.md` dihapus dari repo, karena nomor pendek lama diam-diam menunjuk dokumen baru yang isinya lain sehingga AI dapat mengikuti aturan yang salah (keputusan user, 11 Des 2026).
- D-550 — aturan lama yang hilang saat migrasi 10 Des (rumus sesi penuh dan bisa dipesan, pemicu aksi merusak, alasan tombol nonaktif, penanda "(opsional)", perbandingan isian wizard, tampilan teks persetujuan dan isian kode reset, urutan izin sebelum cek HP, karakter mirip kode reset, umur pasien, kontrak POST JSON) dipulihkan ke dokumen pemilik tanpa mengubah makna, dan kontrol 5 "bukti identitas" PRD lama §12.2 tetap tidak dipakai (risiko diterima), karena aturan itu masih dipakai kode dan test tetapi tidak tertulis lagi setelah migrasi 10 Des (keputusan user, 11 Des 2026).
