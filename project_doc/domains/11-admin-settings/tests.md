# Domain 11 — Pengaturan Admin: tests

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test mana yang membuktikan pengaturan sistem, teks persetujuan berversi, dan halaman WhatsApp admin, apa yang wajib diuji (keamanan dan tampilan), dan pola khusus domain ini. |
| Sumber kebenaran | `tests/Feature/Admin/{SystemSettingManagementTest,ConsentTextManagementTest,BranchConsentTextListTest,WhatsappConnectionTest}.php`, `tests/Feature/Consents/ConsentTextVersionTest.php`, `tests/Feature/Database/{ConsentTexts,Consents,SystemSettings}SchemaTest.php`, `tests/Feature/Database/{ConsentText,SystemSetting}SeederTest.php`, `tests/Unit/Enums/`, `tests/Browser/`, `resources/js/**/*.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md), [01-auth-account/tests.md](../01-auth-account/tests.md), [02-access-organization/tests.md](../02-access-organization/tests.md), [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md), [06-testing.md](../../06-testing.md), [09-open-items.md](../../09-open-items.md) |

Berkas ini memisahkan **A. Keadaan sekarang** dan **B. Rancangan disetujui (belum ada test)**. Test untuk rancangan ditulis lebih dulu dan harus merah sebelum kodenya (TDD); harapannya diambil dari rancangan yang disetujui, bukan dari perilaku kode. Test yang belum ada tidak ditulis seolah sudah ada. Perintah menjalankan test, konvensi Pest, Vitest, dan Browser: [06-testing.md](../../06-testing.md).

## 1. TC PRD → berkas test

### A. Keadaan sekarang

| TC | Skenario PRD | Level | Berkas test |
|---|---|---|---|
| TC-53 | Superadmin mengubah teks persetujuan data: versi baru aktif; persetujuan lama tetap terikat versi lama; pengguna diminta menyetujui ulang | Feature, Vitest, Browser | **Aktivasi dan versi (domain ini):** `tests/Feature/Admin/ConsentTextManagementTest.php:119` (aktifkan: hanya satu aktif, penerbit, waktu, toast, audit `publish_consent_text`), `:151` (rollback boleh dan diaudit), `:166` (kalimat toast berbeda untuk versi pernah diterbitkan), `:195` (versi yang sudah aktif: tanpa tulis dan tanpa audit); `tests/Browser/ConsentTextManagementFlowTest.php:110` (dialog Aktifkan, konfirmasi mengganti versi aktif, pelaku diminta menyetujui ulang). **Persetujuan ulang saat request:** tiga test TC-53 di `tests/Feature/Consents/ConsentTextVersionTest.php` — `:242` (simpan lalu aktifkan; pengguna diminta setuju ulang dan bukti lama tetap terikat versi lama), `:268` (login berikutnya berakhir di persetujuan), `:279` (rollback menilai ulang bukti per versi aktif dan tiap langkah tercatat di audit `consents`). Test gerbang lain di berkas itu (`:21,34,45,53,63,76,83,178,209`) dimiliki [01-auth-account/tests.md](../01-auth-account/tests.md) §1 |
| TC-53 (kalimat aktivasi versi lama) | Aktivasi kembali versi lama memakai kalimat dialog dan toast yang berbeda | Feature, Vitest, Browser | `ConsentTextManagementTest.php:166`; `resources/js/components/admin/consent-text-activate.test.tsx:98` (dialog versi pernah diterbitkan: satu kalimat baru persis, tanpa kalimat lama dan tanpa kalimat pelaku) dan `:113` (`previouslyPublished=false` eksplisit memakai kalimat lama); `tests/Browser/ConsentTextManagementFlowTest.php:248` (dialog rollback muat di 390/768/1440 px) |
| TC-32 | Baileys disconnected atau WhatsApp logout: status ditampilkan; fallback bantuan | Feature, Vitest, Browser | Sisi halaman admin (domain ini): `tests/Feature/Admin/WhatsappConnectionTest.php` (status terputus `:74`, galat layanan `:94`, secret kosong `:111`, QR gagal diambil `:120`). Retry job, service Node, dan alur layar dipetakan di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §1 |

**ID kebutuhan → berkas test**

| ID | Dibuktikan oleh |
|---|---|
| OPS-07 | `tests/Feature/Admin/SystemSettingManagementTest.php` (GET `:24`; simpan dan audit `:34`; no-op `:55`; input tidak sah `:64`; kunci asing `:84`; hilang 404 `:135`; audit gagal `:143`), `tests/Browser/SystemSettingFlowTest.php`, `resources/js/pages/admin/settings.test.tsx`, `tests/Feature/Database/SystemSettingsSchemaTest.php`, `tests/Feature/Database/SystemSettingSeederTest.php`, `tests/Unit/Enums/SystemSettingKeyTest.php` |
| Kontak bantuan (D-610..D-613) | `tests/Feature/Admin/HelpContactSettingTest.php` (rute, props `helpContact` null sebelum diisi, simpan dan toast, pangkas tanpa normalisasi 62, kunci asing diabaikan, audit hanya `keys` tanpa nomor dan jam, nilai sama tanpa tulis, jam dikosongkan, input tidak sah tanpa gema nilai, 403 untuk role selain Superadmin, gerbang tamu dan sandi sementara, audit gagal membatalkan nilai, rute kuota menolak kunci kontak), `tests/Feature/Database/BranchContactPhoneSchemaTest.php`, `tests/Browser/SystemSettingFlowTest.php` (seksi Kontak bantuan: simpan dan toast, galat di bawah field dengan fokus, keyboard, tiga lebar), `resources/js/pages/admin/settings.test.tsx` (seksi Kontak bantuan) |
| SCHED-07 (nilai bawaan dibaca ulang) | `SystemSettingManagementTest.php:159`: perubahan bawaan terbaca di form jadwal, sesi, dan onboarding tanpa mengubah jadwal dan sesi yang ada (aturan kuota dimiliki [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md)) |
| Masa simpan catatan aktivitas (layar; backend dan prop: baris "Masa simpan per kelompok (backend)" di §1.B) | `resources/js/components/admin/audit-retention-section.test.tsx` (15 baris menurut urutan prop; empat kelompok terkunci "Selamanya" + badge "Terkunci" tanpa Select; enam pilihan; ukuran kontrol; memperpanjang langsung `PATCH` tanpa dialog dan tanpa `confirm_shorten`; memperpendek, termasuk dari Selamanya, membuka dialog dan baru mengirim dengan `confirm_shorten: true`; Kembali dan Esc membatalkan dan fokus kembali ke Select; Select nonaktif selama permintaan; galat di bawah baris dan di dalam dialog; kunci `estimates` hilang melempar galat saat render), `audit-retention-shorten-dialog.test.tsx` (judul, dua kalimat isi dengan angka id-ID dan `tabular-nums`, teks n=0, tombol, fokus awal Kembali, spinner, alert galat), `pages/admin/settings.test.tsx` (seksi di bawah seksi kuota), `tests/Browser/AuditRetentionSettingsTest.php` (tiga lebar: tanpa scroll horizontal, satu `h1`, 15 baris dengan 11 Select dan 4 terkunci, tinggi Select 44/40 px, label di kiri atau di atas kontrol; alur keyboard saja dengan fokus di Kembali, Esc, konfirmasi, dan toast server; memperpanjang lewat keyboard) |
| OPS-09 | `ConsentTextManagementTest.php` (21 test), `ConsentTextVersionTest.php` (bagian aktivasi dan rollback), `BranchConsentTextListTest.php:84,97,110,122,135` (daftar, cari, tujuan "Buat versi baru", tanpa N+1), `tests/Feature/Database/ConsentTextsSchemaTest.php`, `tests/Feature/Database/ConsentTextSeederTest.php`, `tests/Feature/Database/ConsentTextFactoryVersionTest.php` (versi factory memakai aturan aplikasi: terbesar + 1; `ConsentType` hanya punya satu nilai, jadi urutan per jenis belum dapat diuji dengan jenis kedua), `tests/Unit/Enums/ConsentTypeTest.php`, Browser `ConsentTextManagementFlowTest.php`, Vitest komponen `consent-text-*` |
| AUTH-15 (pengelolaan teks) | idem OPS-09; bukti per akun dan versi (`tests/Feature/Database/ConsentsSchemaTest.php`) dan alur daftar/login dimiliki [01-auth-account/tests.md](../01-auth-account/tests.md) |
| OPS-02, OPS-03, OPS-04 (sisi halaman) | `WhatsappConnectionTest.php` (status, QR, tabel pengiriman, pairing ulang); ringkasan, akun pengirim, dan daftar pengiriman dipetakan di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §1 |

`BranchConsentTextListTest.php` juga memuat test daftar `admin/branches` (`:37,48,61,71,76`); itu dimiliki [02-access-organization/tests.md](../02-access-organization/tests.md).

### B. Rancangan disetujui

Test berikut **belum ada** dan ditulis bersama kodenya (pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md)):

| Butir | Test yang diharapkan |
|---|---|
| Kuota maksimal 10 per sesi | nilai 10 diterima dan 11 ditolak di kelima FormRequest ([backend.md](backend.md) §2); pesan galat baru; dataset `1, 12, 65535` dan `terlalu besar` (65536) di `SystemSettingManagementTest.php:53,81` berubah mengikuti batas baru (kasus `terlalu besar` 65536 ada di `:81`) |
| Tabel kuota per cabang | Superadmin melihat semua cabang dan menerapkan bawaan ke semua atau satu cabang; Admin cabang hanya cabangnya (cabang lain 404); data jadwal dan sesi lama tidak berubah; perubahan diaudit; layar di 390/768/1440 px |
| Hak hanya dari role | pemegang izin langsung non-Admin **ditolak** pada pengaturan sistem, teks persetujuan, dan WhatsApp; tiga test yang dulu mengizinkannya (di `SystemSettingManagementTest`, `ConsentTextManagementTest`, `WhatsappConnectionTest`) sudah diganti menjadi kasus ditolak 403. Pemilik tes model hak: [02-access-organization/tests.md](../02-access-organization/tests.md) |
| Pemakaian Kontak bantuan | tampil di Lupa sandi dan pesan gagal OTP; kosong memakai "Hubungi petugas klinik." (tes tampilan dimiliki [01-auth-account/tests.md](../01-auth-account/tests.md); pekerjaan PK-17a) |
| Masa simpan per kelompok (backend) | Sudah diuji di `tests/Feature/Admin/AuditRetentionUpdateTest.php`, `AuditRetentionPropsTest.php`, `CleanAuditLogsTest.php`; rincian di [10-reports-audit/tests.md](../10-reports-audit/tests.md): empat kelompok terkunci menolak perubahan; pilihan di luar 1/2/3/5/10 tahun/Selamanya ditolak; memendekkan wajib `confirm_shorten`; perkiraan jumlah pada prop; penghapusan hanya di pekerjaan harian 03:00; perubahan diaudit di `system-settings`; kunci `audit_retention` ditolak lewat rute kuota. Layar sudah ada: §1.A |
| Hak Admin cabang pada WhatsApp | Admin cabang boleh status, QR, sambung ulang, hapus sesi, antrean cabangnya; nomor utama hanya Superadmin; cabang lain 404 (pemilik tes layar: [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §3.B) |
| Penggantian teks versi 1 | sebelum data nyata: cek bahwa teks aktif tidak lagi memuat "[alamat klinik]" dan "[nomor kontak klinik]" (bentuk cek menunggu cara penggantian diputuskan) |

## 2. Test wajib keamanan/tampilan

### A. Keadaan sekarang — keamanan

| Aturan | Test |
|---|---|
| Role lain tanpa izin ditolak 403 (dataset `patient`, `doctor`, `assistant`, `admin`), tanpa perubahan dan tanpa audit | `SystemSettingManagementTest.php:92-103`; `ConsentTextManagementTest.php:267-285`; `WhatsappConnectionTest.php:211` (service tidak dihubungi) dan `:335` (pairing ulang) |
| Superadmin tanpa izin tidak mendapat bypass role | `SystemSettingManagementTest.php:113`; `ConsentTextManagementTest.php:302`; `WhatsappConnectionTest.php:231` dan `:349` |
| Tamu diarahkan login; sandi sementara dan tanpa persetujuan digerbang | `SystemSettingManagementTest.php:121`; `ConsentTextManagementTest.php:260,314`; `WhatsappConnectionTest.php:238,358` |
| Dataset IDOR: `admin.consent-texts.show` dan `admin.consent-texts.activate` | `tests/Feature/Access/IdorTest.php:684-685` |
| Props pengaturan hanya kunci terdaftar (tanpa `updated_by_user_id` dan kunci lain) | `SystemSettingManagementTest.php:24` |
| Props teks persetujuan whitelist (daftar tanpa `body` dan penerbit; detail dengan `body`) | `ConsentTextManagementTest.php:33,55` |
| Props WhatsApp tanpa OTP, hash, nomor penuh, `request_id`, id tantangan | `WhatsappConnectionTest.php:184` |
| Format nomor: nomor pengirim tampil terkelompok `0812 3456 7890` (simpan `62…`); nomor tujuan tersamar `0812••••7890` dan nomor penuh tidak muncul | `resources/js/components/admin/whatsapp-status-card.test.tsx:244`; `resources/js/components/admin/whatsapp-delivery-table.test.tsx:128`; `resources/js/pages/admin/whatsapp.test.tsx:115,118`; `WhatsappConnectionTest.php:161,192`; `tests/Unit/Support/PhoneNumberTest.php:57` (`PhoneNumber::mask`). Normalisasi nomor dan perubahan HP oleh admin: [01-auth-account/tests.md](../01-auth-account/tests.md) dan [02-access-organization/tests.md](../02-access-organization/tests.md) |
| Audit tulis lengkap (aktor, kelompok, aksi, properti whitelist) dan audit gagal membatalkan perubahan | `SystemSettingManagementTest.php:34,143`; `ConsentTextManagementTest.php:69,119,329`; `WhatsappConnectionTest.php:264,325` |
| Versi tidak pernah berubah atau hilang: tidak ada route ubah, hapus, nonaktifkan | `ConsentTextManagementTest.php:245` |
| Nomor versi = terbesar + 1; isi disimpan apa adanya; batas 200 dan 20000 diterima persis; input tidak sah ditolak tanpa simpan | `ConsentTextManagementTest.php:91,100,110,225,233` |
| Isi teks tidak pernah dieksekusi (HTML mentah tampil sebagai teks) | `ConsentTextManagementTest.php:100`; `resources/js/components/admin/consent-text-preview.test.tsx:77`; `resources/js/components/consents/consent-text-body.test.tsx:41`; Browser `ConsentTextManagementFlowTest.php:59` |
| Satu versi aktif; data lama dengan dua aktif dirapikan; aktivasi versi yang sudah aktif = no-op | `ConsentTextManagementTest.php:119,141,195` |
| Persetujuan terikat versi: bukti lama tidak membuka akses sesudah versi baru aktif | `ConsentTextVersionTest.php:63,242,279` |
| Halaman WhatsApp hanya-baca (tanpa tulis database dan audit pada GET) | `WhatsappConnectionTest.php:200,370` |
| QR hanya saat `needs_pairing`, `no-store`, tidak diminta saat terhubung atau terputus | `WhatsappConnectionTest.php:60,74,84` |
| TC-32 (sisi halaman): status terputus tampil dengan label "Terputus" tanpa QR; layanan tidak terjangkau tampil sebagai `serviceError` jujur tanpa status dan tanpa QR, tabel pengiriman tetap tampil | `WhatsappConnectionTest.php:74` (terputus), `:94` (galat layanan); skenario dan test lain: §1.A baris TC-32 |
| Audit pairing ulang tanpa QR, nomor, URL, secret dan tanpa menulis tabel pengiriman | `WhatsappConnectionTest.php:325` |
| Daftar teks persetujuan: cari `q`, urut, `new_version_target_id`, tanpa N+1 | `BranchConsentTextListTest.php:84,97,110,122,135` |
| Skema dan seeder: kolom, indeks unik, FK `restrict`, seed ulang mempertahankan pilihan admin | `ConsentTextsSchemaTest.php`, `SystemSettingsSchemaTest.php`, `ConsentTextSeederTest.php:45`, `SystemSettingSeederTest.php:27`, `tests/Feature/Database/DatabaseSeederTest.php:18-22` |
| Enum | `tests/Unit/Enums/ConsentTypeTest.php` (nilai dan label), `tests/Unit/Enums/SystemSettingKeyTest.php` |

Tiga test yang memakai izin langsung di `SystemSettingManagementTest`, `ConsentTextManagementTest`, dan `WhatsappConnectionTest` kini menguji bahwa pemegang izin langsung tanpa role Superadmin ditolak 403 (D-439, D-577). Model hak akses dimiliki [02-access-organization](../02-access-organization/spec.md).

### A. Keadaan sekarang — tampilan

Tes komponen (Vitest, `resources/js/`):

| Berkas | Cakupan | Baris |
|---|---|---|
| `pages/admin/settings.test.tsx` | urutan seksi kuota, masa simpan, lalu Kontak bantuan; tombol submit per seksi (kuota 1, Kontak bantuan 1, masa simpan 0) dan total dua di halaman; judul, `h1`, seksi kuota (label dan deskripsi kiri, field kanan) dan tombol Simpan; nilai awal dari props dan kunci sebagai input tersembunyi; field tidak `invalid` tanpa galat dan menunjuk bantuan; galat `value` hilang setelah diperbaiki dan `aria` kembali ke bantuan; galat `key` di atas tombol; seksi Kontak bantuan: judul, label, bantuan, penanda opsional, nilai awal dari props, galat di bawah isian dengan `aria-invalid`, `aria-describedby` berurutan galat lalu bantuan (tanpa galat hanya bantuan) untuk Nomor bantuan dan Jam layanan, dan fokus ke isian bergalat pertama | `:103,139,154,165,187,210,224,244,273,302,311,327,340,363` |
| `components/admin/audit-retention-section.test.tsx`, `components/admin/audit-retention-shorten-dialog.test.tsx` | seksi dan dialog masa simpan catatan aktivitas; rincian di §1.A baris "Masa simpan catatan aktivitas (layar)" | - |
| `pages/admin/consent-texts/index.test.tsx` | tombol "Buat versi baru" menuju id dari server walau barisnya di halaman lain; tanpa tujuan tombol tidak tampil; tabel dan paginasi dari paginator server tanpa teks total (rentang di baris bawah); judul, `h1`, kalimat penjelas | `:81,91,99,119,135` |
| `pages/admin/consent-texts/show.test.tsx` | versi aktif (badge, meta, editor dan pratinjau terisi, Simpan nonaktif dengan alasan, tanpa Aktifkan); draf belum terbit; Aktifkan nonaktif saat editor berubah; pratinjau berubah saat mengetik judul | `:87,105,130,146,178` |
| `components/admin/consent-text-table.test.tsx` | kepala kolom (termasuk "Aksi" hanya untuk pembaca layar); baris aktif; baris nonaktif dan "—" bila belum terbit; urutan sesuai props; `ui/table` dan skop kolom; keadaan kosong (judul enam kolom tetap, satu baris pesan) | `:70,87,116,127,146,160` |
| `components/admin/consent-text-editor.test.tsx` | alert info, label, bantuan format, jenis tersembunyi; ketikan memanggil `onTitleChange` dan `onBodyChange`; tombol aktif/nonaktif dengan alasan terhubung `aria-describedby`; galat `title` dan `body` dengan fokus ke galat pertama; galat jenis sebagai alert; POST ke `store` dengan scroll terjaga | `:70,106,120,136,150,172,185` |
| `components/admin/consent-text-preview.test.tsx` | judul `h2`, meta "Versi baru", isi; dirender komponen halaman pasien; bingkai bergulir dan fokus keyboard dan lebar kartu pasien; teks penjelas saat kosong; HTML mentah tampil sebagai teks | `:15,34,51,70,77` |
| `components/admin/consent-text-activate.test.tsx` | tombol outline; nonaktif dengan alasan; dialog (judul, kalimat, fokus awal Kembali, aksi bukan destruktif); kalimat rollback; POST `activate` tanpa badan; selama proses nonaktif dan galat di dalam dialog tanpa toast; sukses menutup dialog; Kembali menutup tanpa kirim | `:44,58,73,98,113,124,136,167,181` |
| `components/consents/consent-text-body.test.tsx` | paragraf dan tebal; daftar bernomor `ol`; HTML mentah sebagai teks | `:20,29,41` |
| `pages/admin/whatsapp.test.tsx`, `components/admin/whatsapp-status-card.test.tsx`, `components/admin/whatsapp-delivery-table.test.tsx` | halaman, kartu status, dan tabel WhatsApp; dipetakan di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §2 | - |
| `components/app-sidebar.test.tsx` | item menu Pengaturan sistem (`settings.manage`, sesudah Dokter), Teks persetujuan, dan WhatsApp menurut izinnya | `:227-257` |

Tes ujung-ke-ujung (Browser, `tests/Browser/`):

| Berkas | Cakupan | Baris |
|---|---|---|
| `AuditRetentionSettingsTest.php` | seksi masa simpan di 390/768/1440 px (tanpa scroll horizontal, satu `h1`, 15 baris, Select 44/40 px, penempatan label dan kontrol); keyboard saja: Tab ke Select, dialog memperpendek berfokus di "Kembali", Esc mengembalikan fokus ke Select tanpa mengubah data, konfirmasi dengan Enter menyimpan dan toast dari server; memperpanjang lewat keyboard tanpa dialog | `:41,82,121` |
| `SystemSettingFlowTest.php` | seksi Kontak bantuan (simpan dan toast, galat di bawah field dengan fokus, keyboard, tiga lebar, panel sejajar seksi kuota); label kiri dan panel kanan mulai 768 px, ponsel bertumpuk; simpan menampilkan toast dan nilai tersimpan; galat dengan `aria-invalid`, `aria-describedby`, dan fokus; keyboard (Tab ke Simpan, Enter mengirim, fokus terlihat); tanpa scroll horizontal, satu `h1`, target sentuh 44 px di bawah 768 px dan 40 px dari 768 px; menu Pengaturan sistem membuka halaman | `:41,61,77,93,112,136,150,167,182,199` |
| `ConsentTextManagementFlowTest.php` | pratinjau berubah saat mengetik dan memakai format halaman pasien; simpan membuat versi baru nonaktif dan pindah ke detail; dialog Aktifkan (kalimat design/06, fokus awal Kembali, Esc mengembalikan fokus, konfirmasi mengganti versi aktif); keyboard; daftar tanpa scroll horizontal dan kartu tiga baris di ponsel (kolom Dibuat dan Diterbitkan di baris 2 dan 3, `consent-text-table.tsx:75,83`; nama test di `:167` masih menyebut "daftar dua baris"); detail dua kolom mulai 1280 px; dialog rollback muat di 390/768/1440 px | `:59,86,110,136,167,196,248` |
| `WhatsappConnectionFlowTest.php`, `WhatsappHealthSummaryFlowTest.php` | alur layar WhatsApp; dipetakan di [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §2 | - |
| `TableFrameEmptyStateTest.php` | keadaan kosong tabel `admin/consent-texts` dan `admin/whatsapp` (tabel tetap, satu baris pesan) | `:236-237,350` |

Aturan tampilan yang diuji di semua layar domain: tanpa scroll horizontal di 390/768/1440 px, tepat satu `h1` terlihat, tinggi kontrol ≥44 px di bawah 768 px dan ≥40 px dari 768 px ([ui.md](ui.md) §6), kontras dan fokus keyboard ([design/06-accessibility.md](../../design/06-accessibility.md)).

### B. Rancangan disetujui

Layar baru (tabel kuota per cabang, baris Pengiriman WhatsApp) wajib diuji di tiga lebar, dengan keyboard, fokus, dan kontras, memakai pola yang sama dengan layar di atas. Test layar WhatsApp baru: [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §2.B.

## 3. Pola khusus domain

### A. Keadaan sekarang

**Pola test pengaturan sistem.** Kunci baris di `beforeEach` dibuat lewat `SystemSetting::factory()` bernilai 5 dan pengguna Superadmin dibuat dengan persetujuan terkini (`->withCurrentConsent()`) agar lolos gerbang (`SystemSettingManagementTest.php:17-22`). Validasi diuji dengan dataset (nilai tak sah → kolom dan pesan Indonesia) memakai `patchJson` dan memeriksa tidak ada tulis dan tidak ada audit (`:64-83`).

**Test yang mengunci batas 65535.** Dataset nilai diterima `1, 12, 65535, '15'` (`SystemSettingManagementTest.php:53`) dan kasus `terlalu besar` 65536 dengan pesan "Kuota default maksimal 65535." (`:81`). Itu keadaan kode sekarang; harapan berubah bersama batas kuota yang disetujui (§1.B).

**Test pemakaian nilai bawaan.** `SystemSettingManagementTest.php:159` membuat jadwal (kapasitas 3), sesi (kapasitas 4), dan penugasan asisten, menyimpan bawaan baru lewat `PATCH`, lalu memastikan tiga halaman Staff (`staff.schedules.index`, `staff.sessions.index`, `staff.onboarding.show`) membaca nilai baru dan data lama tidak berubah.

**`withoutVite()` dan `component(…, false)`.** `tests/Feature/Admin/WhatsappConnectionTest.php` memakai `withoutVite()` dan `component('admin/whatsapp', false)` (`:55-56,63-66`); `WhatsappHealthSummaryTest.php:20` memakai `withoutVite()`. Teks persetujuan dan pengaturan sistem tidak memakainya (halaman React sudah ada; komentar kepala `ConsentTextManagementTest.php:19-21` menyebut pelepasannya). Aturan pemakaian argumen `false` pada `component(…, false)` dan `withoutVite()` pada test halaman dimiliki [06-testing.md](../../06-testing.md) §Konvensi; pemakaian di berkas ini belum mengikuti aturan itu (pekerjaan kode terpisah, lihat [09-open-items.md](../../09-open-items.md)). Pemeriksaan keberadaan halaman sudah dijaga pengaturan `ensure_pages_exist` Inertia (`config/inertia.php`).

**Ukuran ponsel lembar inset (teks persetujuan).** Test Browser menghitung lebar isi ponsel dari konstanta: `CONSENT_PHONE_INSET = 8` dan `CONSENT_PHONE_SHEET_PADDING = 16` (`tests/Browser/ConsentTextManagementFlowTest.php:19-21`); lebar tombol dan bar aksi di bawah 768 px harus ≥ `390 − 2 × (8 + 16) − 2` = 340 px (`:191,232-235`). Tata letak lembar inset dimiliki [design/03-layout-navigation.md](../../design/03-layout-navigation.md) §2.3 Lembar konten.

**Daftar admin berpaginasi dan dapat dicari.** Pola uji paginasi (bawaan 10 baris per halaman, `ListPagination::PER_PAGE`), cari `q` (judul dan nomor versi persis), batas `q` 100 karakter atau larik ditolak 422, dan jumlah query tetap (tanpa N+1; `Model::preventLazyLoading` aktif di non-production): `tests/Feature/Admin/BranchConsentTextListTest.php:84-135`. Pola umum dan bukti jumlah query: [06-testing.md](../../06-testing.md) §Konvensi; pembantu keadaan kosong `resources/js/components/ui/empty-table-expectation.ts` dipakai `consent-text-table.test.tsx`.

**Seeder dan teks versi 1.** `ConsentTextSeederTest.php:7` memeriksa teks draf versi 1 aktif apa adanya (termasuk penanda "[alamat klinik]" dan "[nomor kontak klinik]"), `:35` seed ulang tidak menggandakan, `:45` seed ulang mempertahankan pilihan admin. Test tidak memeriksa bahwa penanda sudah diganti.

**Tes balapan.** Tidak ada test di `tests/Concurrency/` untuk aktivasi atau simpan versi serentak; kunci baris ([data.md](data.md) §3) hanya diuji berurutan. `[VERIFIKASI saat tiket]` bila tes aktivasi serentak diinginkan.

### B. Rancangan disetujui

Pola untuk test baru: hak per role (dataset role seperti `:92-103`), cabang lain 404, no-op tanpa audit, dan audit gagal membatalkan perubahan; untuk layar baru: tiga lebar dan target sentuh seperti `SystemSettingFlowTest.php:112`. Daftar test yang diharapkan: §1.B.
