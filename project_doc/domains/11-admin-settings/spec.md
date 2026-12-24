# Domain 11 — Pengaturan Admin: spec

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa batas, aturan, status, dan istilah pengaturan sistem, teks persetujuan data berversi, dan halaman status WhatsApp untuk admin. |
| Sumber kebenaran | `app/Http/Controllers/Admin/{SystemSettingController,BranchSessionQuotaController,ConsentTextController,WhatsappConnectionController}.php`, `app/Actions/Admin/`, `app/Actions/Consents/`, `app/Policies/{SystemSettingPolicy,ConsentTextPolicy}.php`, `app/Enums/{SystemSettingKey,ConsentType}.php`, `app/Support/{WhatsappStatusData,BranchSessionQuotas}.php`, `app/Models/BranchSessionQuota.php`, `database/seeders/{ConsentTextSeeder,BranchSessionQuotaSeeder,RoleAndPermissionSeeder}.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [01-auth-account/spec.md](../01-auth-account/spec.md), [02-access-organization/spec.md](../02-access-organization/spec.md), [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [07-odontogram/spec.md](../07-odontogram/spec.md), [09-notifications/spec.md](../09-notifications/spec.md), [10-reports-audit/spec.md](../10-reports-audit/spec.md), [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md), [04-security-privacy.md](../../04-security-privacy.md), [07-environments.md](../../07-environments.md), [09-open-items.md](../../09-open-items.md) |

Cara membaca berkas domain ini: setiap berkas memisahkan dua hal.
- **Keadaan sekarang (kode):** apa yang ada di repo pada `52c8d6b`, dengan `path:baris`.
- **Rancangan disetujui user (belum di kode):** aturan yang sudah **disetujui user**, bukan usulan. Kodenya pekerjaan terpisah; keadaan kode ditulis berdampingan dengan aturannya dan ditandai "belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md)". Nama tabel, kolom, kelas, dan teks yang belum ditetapkan ditandai `[VERIFIKASI saat tiket]`.

Jangan menulis atau membaca rancangan seolah kodenya sudah berubah.

## 1. Batas domain

**Termasuk**
- Halaman `admin/settings` (pengaturan sistem; tiga seksi: kuota per cabang, masa simpan catatan aktivitas, dan Kontak bantuan; Admin cabang hanya melihat seksi kuota) dan penyimpanan nilainya (`branch_session_quotas` untuk kuota; `system_settings` untuk masa simpan dan Kontak bantuan).
- Teks persetujuan data berversi: daftar versi, simpan versi baru, aktifkan, rollback, dan data `consent_texts`; enum `ConsentType`.
- Halaman `admin/whatsapp` memuat [tabel nomor dan dialog sesi](../12-whatsapp-service/ui.md). Tabel pengiriman OTP hanya tampil untuk Superadmin.
- Hak halaman mengikuti §2.

**Tidak termasuk (hanya ditautkan)**

| Hal | Pemilik |
|---|---|
| Aturan kuota per sesi, jadwal, lama sesi (menit), toleransi terlambat; form jadwal dan sesi yang memakai nilai bawaan | [03-schedule-sessions](../03-schedule-sessions/spec.md) |
| Gerbang persetujuan saat request (`EnsureConsentIsCurrent`), halaman `/consent`, centang saat daftar, `AcceptConsent`, tabel `consents`, teks pemakaian "Kontak bantuan" di Lupa sandi dan pesan gagal OTP | [01-auth-account](../01-auth-account/spec.md) |
| Kolom "Nomor kontak cabang", model hak akses (role, izin, Admin cabang), seeder izin | [02-access-organization](../02-access-organization/spec.md) |
| Halaman Kondisi gigi `admin/tooth-conditions` | [07-odontogram](../07-odontogram/spec.md) |
| Halaman Bank tindakan `admin/treatments` | [06-clinical-records](../06-clinical-records/spec-bank-tindakan.md) |
| Service Node, klien, catatan pengiriman, multi-sesi, tabel WhatsApp per nomor, Antrean pesan WhatsApp, peringatan sambungan | [12-whatsapp-service](../12-whatsapp-service/spec.md) |
| Layar Audit log, daftar kelompok audit, pembersihan harian, pelaksanaan masa simpan | [10-reports-audit](../10-reports-audit/spec.md) |
| Aturan retensi umum, privasi, secret, ancaman | [04-security-privacy.md](../../04-security-privacy.md) |
| Lonceng dan notifikasi | [09-notifications](../09-notifications/spec.md) |
| Nama variabel `.env` (`APP_NAME`) dan dampaknya pada cookie dan cache | [07-environments.md](../../07-environments.md) §.env |
| Teks UI umum, tabel, paginasi, pencarian | [design/05-ux-writing.md](../../design/05-ux-writing.md), [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md) |

## 2. Peran yang terlibat

**Keadaan sekarang:** halaman teks persetujuan hanya dapat dibuka role `superadmin` yang memegang izin `consent-texts.manage`. Halaman WhatsApp dapat dibuka Superadmin (izin `whatsapp.manage`) dan Admin cabang (role `admin`, izin `branches.manage`, hanya nomor cabangnya; §4.B.4, D-880). Halaman Pengaturan sistem dapat dibuka Superadmin (izin `settings.manage`) dan Admin cabang (role `admin`, izin `branches.manage`); Admin cabang hanya mendapat seksi kuota cabangnya (§4.A.1, D-625). Seeder memberi `settings.manage`, `consent-texts.manage`, dan `whatsapp.manage` **hanya** kepada role `superadmin` (`database/seeders/RoleAndPermissionSeeder.php:36,37,39`). Tidak ada pintasan role: Superadmin yang izinnya dicabut mendapat 403 ([backend.md](backend.md) §4). Pasien, dokter, dan asisten tidak punya akses ke ketiga halaman.

| Layar | Superadmin | Admin (cabang) | Dokter, asisten, pasien |
|---|---|---|---|
| Pengaturan sistem (`admin/settings`) | lihat dan ubah semua seksi | hanya seksi kuota cabangnya: lihat dan ubah | tidak |
| Teks persetujuan (`admin/consent-texts`) | lihat, simpan versi baru, aktifkan | tidak | tidak |
| WhatsApp (`admin/whatsapp`) | semua nomor: tabel, QR, sambung ulang, hubungkan, hapus sesi; tabel pengiriman OTP | hanya nomor cabangnya: tabel, QR, sambung ulang, hubungkan, hapus sesi | tidak |

**Aturan hak:** teks persetujuan, kondisi gigi, nomor utama WhatsApp, masa simpan, dan Kontak bantuan hanya untuk Superadmin lewat role; izin langsung per akun tidak ada (model hak akses dimiliki [02-access-organization](../02-access-organization/spec.md)). Pengecualian: kuota per cabang dapat diubah Admin cabang untuk cabangnya dan sudah berlaku di kode (§4.A.1, §4.A.2, D-625); WhatsApp per nomor dapat diubah Admin cabang untuk cabangnya (§4.B.4, D-880). `SystemSettingPolicy` mengizinkan halaman dan kuota cabangnya bagi Admin cabang; `ToothConditionPolicy` dan `ConsentTextPolicy` mensyaratkan role `superadmin` dan izinnya; `WhatsappConnectionPolicy` memisahkan nomor utama (Superadmin) dari nomor cabang (Superadmin atau Admin cabang yang memegangnya) ([backend.md](backend.md) §4).

Hak Admin cabang atas cabangnya (akun dokter dan asisten, dokter dan hubungannya ke cabang, zona waktu, status, dan jam buka cabang, undangan asisten) dan batasnya dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang); teks persetujuan dan kondisi gigi tetap hanya Superadmin, dan pengaturan sistem hanya Superadmin kecuali seksi kuota cabangnya; WhatsApp mengikuti aturan hak di atas.

## 3. Kebutuhan

ID kebutuhan di kolom pertama dipakai sebagai rujukan dari berkas lain.

| ID | Kebutuhan (ringkas) | Keadaan di domain ini |
|---|---|---|
| OPS-02 | Identitas pengirim dan status diketahui petugas. | Tabel menampilkan nomor tersamar, nama akun dan status per sesi (§4.A.5). |
| OPS-03 | Status pengiriman OTP tercatat. | Tabel "Pengiriman terakhir" menampilkan catatan `whatsapp_delivery_attempts` (§4.A.5). Antrean dan pencatatannya dimiliki 12. |
| OPS-04 | Sambungan terputus diketahui dan dapat dipulihkan. | Petugas dapat memilih Sambung ulang atau Scan QR sesuai [hak per nomor](../12-whatsapp-service/spec.md) §2. Lonceng sambungan bermasalah dan pulih mengikuti [12-whatsapp-service](../12-whatsapp-service/spec.md) §4.15 dan [09-notifications](../09-notifications/spec.md) §4.9. |
| OPS-07 | Kapasitas default dan kebijakan operasional dapat diatur lewat aplikasi tanpa mengedit database. | Domain ini memegang pengaturan **kuota per cabang** (§4.A.2). Pengaturan cabang dan status dokter dimiliki [02-access-organization](../02-access-organization/spec.md). |
| OPS-08 | Saat service WhatsApp gagal, pasien diberi informasi dan diarahkan ke pemulihan berbantuan. | Dimiliki [01-auth-account](../01-auth-account/spec.md) dan [12-whatsapp-service](../12-whatsapp-service/spec.md). Domain ini menyediakan nomor bantuan klinik: pengaturannya sudah ada di Pengaturan sistem (§4.A.2a); pemakaiannya di jalur gagal OTP dimiliki [01-auth-account](../01-auth-account/spec.md). |
| AUTH-10 | Lupa password lewat OTP WhatsApp atau bantuan asisten bila OTP gagal. | Dimiliki [01-auth-account](../01-auth-account/spec.md). Domain ini menyediakan nomor bantuan klinik: pengaturannya sudah ada di Pengaturan sistem (§4.A.2a); pemakaiannya di jalur lupa sandi dan bantuan dimiliki [01-auth-account](../01-auth-account/spec.md). |
| OPS-09 | Superadmin mengubah teks persetujuan data lewat aplikasi; versi baru, satu versi aktif, persetujuan terikat versi, tercatat di audit. | §4.A.3 dan §4.A.4. |
| AUTH-15 | Registrasi mewajibkan centang persetujuan; waktu, versi teks, dan akun tercatat; akun buatan petugas menyetujui saat login pertama; teks dikelola Superadmin dan berversi. | Pengelolaan teks dan versinya di domain ini (§4.A.3); centang, pencatatan bukti, dan alur login pertama dimiliki [01-auth-account](../01-auth-account/spec.md). |
| SCHED-07 | Kapasitas default per sesi dapat diubah per sesi dan per dokter. | Dimiliki [03-schedule-sessions](../03-schedule-sessions/spec.md). Domain ini hanya menyimpan kuota awal dan batas maksimal per cabang (§4.A.2). |
| OPS-01, OPS-05 | Service Node terpisah; audit mencatat aksi penting. | OPS-01 dimiliki [12-whatsapp-service](../12-whatsapp-service/spec.md). OPS-05: domain ini menulis audit kelompok `system-settings`, `consents`, `whatsapp` (§4.A); layar dan retensi audit dimiliki [10-reports-audit](../10-reports-audit/spec.md). |

Catatan ID: OPS-06 dihapus. Kasus uji TC-32 (Baileys disconnected) dan TC-53 (Superadmin mengubah teks persetujuan) dipetakan di [tests.md](tests.md) §1.

## 4. Aturan bisnis

### A. Keadaan sekarang (kode)

**4.A.1 Hak halaman.** Pengaturan sistem lewat `SystemSettingPolicy` (`app/Policies/SystemSettingPolicy.php`): halaman dapat dibuka Superadmin (role `superadmin` dan izin `settings.manage`) dan Admin cabang (role `admin` dan izin `branches.manage`); Admin cabang hanya mendapat seksi kuota cabangnya (§4.A.2, D-623, D-625), sedangkan masa simpan dan Kontak bantuan hanya Superadmin. Teks persetujuan: `consent-texts.manage` lewat `ConsentTextPolicy` (`app/Policies/ConsentTextPolicy.php:10-28`). Hak WhatsApp mengikuti [gerbang per nomor](../12-whatsapp-service/backend.md) §4. Teks persetujuan, nomor WhatsApp utama, dan seksi masa simpan serta Kontak bantuan hanya milik role Superadmin; tanpa pintasan role; tamu diarahkan ke login. Aksi tulis memakai FormRequest yang mengulang otorisasi ([backend.md](backend.md) §2, §4).

**4.A.2 Pengaturan sistem (kuota per cabang).**
- Kuota awal dan batas maksimal disimpan per cabang di `branch_session_quotas` ([data.md](data.md) §1.A), dibaca lewat `BranchSessionQuotas`; aturannya (bawaan 5 dan 10, kuota awal tidak melebihi batas maksimal, validasi pada form petugas) dimiliki [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) §4 "Kuota" [D-623, D-624, D-626]. Tabel `system_settings` hanya menyimpan tiga kunci: `audit_retention` (§4.B.3), `help_contact_phone`, dan `help_contact_hours` (§4.A.2a).
- Superadmin melihat dan mengubah kuota semua cabang, dan "Terapkan ke semua cabang" mengganti kuota awal dan batas maksimal semua cabang dengan satu nilai. Admin cabang melihat dan mengubah kuota cabangnya sendiri; ia tidak mendapat tombol terapkan ke semua cabang, tidak menerima data masa simpan dan Kontak bantuan, dan cabang lain mendapat 404 (terapkan ke semua cabang 403) [D-625].
- Nilai: bilangan bulat; kuota awal sedikitnya 1, batas maksimal sedikitnya 1 dan paling besar 65535 (batas kolom); kuota awal yang melebihi batas maksimal ditolak: "Kuota awal tidak boleh melebihi batas maksimal." ([backend.md](backend.md) §2).
- Menyimpan nilai yang sama dengan nilai berlaku tidak menulis apa pun (tanpa ubah waktu, pengubah, audit); "Terapkan ke semua cabang" melewati cabang yang nilainya sudah sama (`UpdateBranchSessionQuota.php`, `ApplySessionQuotaToAllBranches.php`).
- Nilai berbeda: ditulis bersama `updated_by_user_id` dan satu baris audit `update_branch_session_quota` (properti `branch_id`, `before`, `after`) dalam satu transaksi; audit gagal membatalkan nilai. Catatan itu masuk kelompok `system-settings`, terlihat hanya Superadmin ([10-reports-audit/spec.md](../10-reports-audit/spec.md) §3, §4.2).
- Perubahan hanya memengaruhi isian awal dan batas untuk simpanan **baru**; jadwal dan sesi yang sudah ada tidak berubah (teks deskripsi seksi: [ui.md](ui.md) §2; pembaca nilai: `SessionController.php`, `PracticeScheduleController.php`, `AssignmentOnboardingController.php` lewat prop `branchQuotas`).
- Cabang tanpa baris kuota tampil dengan bawaan dan tanpa tanda "Diubah"; baris dibuat saat pertama kali diubah.

**4.A.2a Kontak bantuan.**
- Dua pengaturan milik Superadmin di seksi "Kontak bantuan" pada `admin/settings`: **"Nomor bantuan klinik"** (`help_contact_phone`) dan **"Jam layanan"** (`help_contact_hours`, opsional). Dipakai di halaman Lupa sandi dan di pesan gagal kirim OTP: "Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>."; bila nomor bantuan kosong: "Hubungi petugas klinik." Teks pemakaian dan pemakaiannya dimiliki [01-auth-account](../01-auth-account/spec.md); kolom "Nomor kontak cabang" (opsional, diisi Admin cabang atau Superadmin; dipakai di teks pemberitahuan, kosong = kontak bantuan) dimiliki [02-access-organization](../02-access-organization/spec.md).
- **Penyimpanan.** Dua kunci di `system_settings`, tanpa tabel baru dan tanpa seeder. Baris yang belum ada berarti "belum diisi": props `helpContact` menampilkan `null` untuk kunci itu (tidak 404, berbeda dengan baris kuota yang selalu terbaca lewat bawaan). Disimpan lewat route sendiri `PATCH /admin/settings/help-contact` dengan `SystemSettingPolicy` yang sama; ([backend.md](backend.md) §1, §2).
- **Format nomor.** Disimpan apa adanya setelah dipangkas spasi tepi (tanpa normalisasi ke `62…`); hanya angka, spasi, tanda hubung, dan satu tanda `+` di depan; 8 sampai 15 angka; maksimal 30 karakter. Satu aturan bersama `App\Rules\ContactPhone` dipakai Nomor bantuan klinik dan Nomor kontak cabang. Jam layanan: teks bebas, maksimal 100 karakter.
- **Kosong.** Nomor bantuan klinik **wajib** saat seksi disimpan. Jam layanan boleh dikosongkan: tersimpan sebagai `null` dan dibaca sama dengan belum diisi ([data.md](data.md) §1.A). Nilai kosong atau hanya spasi diperlakukan kosong; jam layanan dipangkas.
- **Audit.** Satu baris `update_system_setting` kelompok `system-settings` dengan properti `keys` (daftar nama kunci yang berubah), tanpa nilai sebelum dan sesudah. Nomor tidak pernah masuk audit, log, atau pesan galat. Menyimpan nilai yang sama tidak menulis apa pun. Audit dan nilai ditulis dalam satu transaksi.
- **Tidak termasuk:** pemakaian nomor di Lupa sandi dan pesan gagal OTP ([01-auth-account](../01-auth-account/spec.md)) dan di pesan WhatsApp ([12-whatsapp-service](../12-whatsapp-service/spec.md)).

**4.A.3 Teks persetujuan berversi (OPS-09).**
- Saat ini hanya satu jenis: `privacy_notice` ("Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi", §6).
- **Simpan = versi baru.** Setiap penyimpanan membuat versi baru dengan nomor versi terbesar jenis itu + 1, nonaktif, tanpa penerbit dan waktu terbit. Versi yang sudah tersimpan tidak pernah diubah atau dihapus; tidak ada route ubah, hapus, atau nonaktifkan (`CreateConsentTextVersion.php:16-37`; `routes/admin.php:37-40`).
- **Aktifkan.** Mengaktifkan satu versi menonaktifkan versi aktif lain pada jenis itu; `published_by_user_id` dan `published_at` diisi (ditimpa pada aktivasi ulang; riwayatnya di audit). Versi yang sudah menjadi satu-satunya aktif: tanpa tulis dan tanpa audit (`PublishConsentText.php:16-37`).
- **Rollback.** Mengaktifkan kembali versi lama boleh (keputusan user). Tidak ada cara menonaktifkan tanpa pengganti; tanpa versi aktif, halaman persetujuan dan gerbang menjawab 404 (`EnsureConsentIsCurrent.php:24-26`).
- **Aktivasi bekerja pada versi yang tersimpan**, bukan isi editor: bila judul atau isi di editor diubah dan belum disimpan, tombol Aktifkan nonaktif (`consent-text-activate.tsx:151-158`).
- **Persetujuan ulang.** Gerbang `EnsureConsentIsCurrent` membandingkan ID versi aktif pada **setiap** request berlogin dengan bukti `consents` akun itu; akun tanpa bukti untuk versi aktif dialihkan ke `/consent` (`EnsureConsentIsCurrent.php:24-32`). Akibatnya sesi yang sedang aktif pun diminta menyetujui ulang segera, termasuk Superadmin yang baru mengaktifkan (lebih ketat daripada rumusan PRD "saat login berikutnya"; sejalan TC-53). Bukti lama tetap terikat versi lamanya (`consents` unik per akun dan teks; [01-auth-account/data.md](../01-auth-account/data.md)).
- **Bukti persetujuan.** Persetujuan pengguna disimpan bersama versi teks yang disetujui, waktu, dan alamat IP (`consents`: `AcceptConsent.php:11-19`); tabelnya dimiliki [01-auth-account](../01-auth-account/data.md). Akun yang dibuat petugas menyetujui teks ini saat login pertama, bersamaan dengan penggantian kata sandi sementara (aturan PRD; alurnya dimiliki [01-auth-account](../01-auth-account/spec.md)).
- **Rollback tidak meminta ulang yang sudah pernah menyetujui versi itu**: pengguna yang sudah punya bukti untuk versi tersebut langsung lolos. Karena itu kalimat dialog dan toast berbeda untuk versi yang pernah diterbitkan (`published_at` tidak null, dibaca sebelum aktivasi: `ConsentTextController.php:61-69`; teks di [ui.md](ui.md) §4).
- **Isi teks.** Disimpan apa adanya (tanpa `strip_tags`), maksimal 20000 karakter; judul maksimal 200 karakter. Format sederhana: paragraf dipisah baris kosong, daftar bernomor `1.`, tebal `**…**`; HTML mentah tampil sebagai teks dan tidak pernah dijalankan (`StoreConsentTextRequest.php:13,25-26`; `consent-text-body.tsx:4-11`).
- **Audit.** Kelompok `consents`: `create_consent_text` (properti `consent_type`, `version`) dan `publish_consent_text` (+ `previous_version`), pelaku = Superadmin, `performedOn` = versi (`CreateConsentTextVersion.php:31-33`; `PublishConsentText.php:32-35`).
- **Daftar.** Urut jenis lalu versi terbesar dulu; kata cari mencocokkan judul, dan kata cari berisi angka saja juga mencocokkan nomor versi persis; tombol "Buat versi baru" menuju versi aktif (bila tidak ada, versi pertama daftar; bila daftar kosong, tombol tidak tampil) (`ListConsentTexts.php:19-34`).

**4.A.4 Teks versi 1 yang aktif ([OQ-18](../../09-open-items.md#oq-18)).**
- Seeder membuat versi 1 jenis `privacy_notice` dengan `is_active = true` di **semua lingkungan**, termasuk production (`ConsentTextSeeder.php:13-32`; `DatabaseSeeder.php:14-21`).
- Butir 7 teks memuat penanda yang belum diganti: "[alamat klinik]" dan "[nomor kontak klinik]" (`ConsentTextSeeder.php:28`). Teks lengkap: [ui.md](ui.md) §4.
- Teks ini adalah draf. Teks resmi dimasukkan Superadmin lewat `admin/consent-texts` (simpan versi baru lalu aktifkan). Seed ulang tidak menimpa teks dan versi aktif pilihan admin (`tests/Feature/Database/ConsentTextSeederTest.php:45`).
- **Aturan disetujui:** mengganti teks versi 1 adalah **syarat sebelum data nyata dipakai**. Cara penggantian (mis. nonaktif atau khusus server uji, atau mengisi data klinik) diputuskan sebelum data nyata. Telaah hukum teks resmi masih terbuka ([OQ-18](../../09-open-items.md#oq-18)). Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md) ([OQ-18](../../09-open-items.md#oq-18)).

**4.A.5 Halaman status WhatsApp (`admin/whatsapp`).**
- Halaman membaca `sessions()` tanpa cache setiap kali dibuka, dicari atau dimuat ulang. Tidak ada polling. Hanya rute QR yang meminta gambar untuk sesi berstatus `needs_pairing`. Respons memakai `Cache-Control: no-store` ([backend.md](backend.md) §5).
- Status, nomor tersamar, nama akun, waktu sambungan dan jumlah kegagalan per pengirim mengikuti [tabel nomor](../12-whatsapp-service/ui.md) §2. "Gagal kirim 24 jam" mencakup semua jenis pesan per pengirim, kecuali pesan pemberitahuan yang ditutup karena aplikasi menjawab "tidak boleh" ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.20).
- **Tabel "Pengiriman terakhir"**: khusus Superadmin, pengiriman kode OTP, terbaru lebih dulu (waktu sama diurut id turun); berpaginasi di server dan dapat dicari menurut kode galat dan label status; nomor tujuan tidak dapat dicari (`ListWhatsappDeliveries.php:22-32`).
- Gangguan layanan menggantikan tabel nomor dengan alert. Pengiriman OTP tetap tersedia bagi Superadmin karena dibaca dari database.
- **Pasien melihat hasil kirim** di Verifikasi kode, termasuk kegagalan setelah pemeriksaan awal layanan lolos, dengan teks gagal dan kontak bantuan (aturan dimiliki [01-auth-account](../01-auth-account/spec.md) dan [12-whatsapp-service](../12-whatsapp-service/spec.md)). Petugas tetap melihat kegagalan di halaman ini (keterangan 24 jam).
- **Langkah memindai QR** diambil dari panduan resmi WhatsApp (alasannya di §7; teks di [WhatsApp](../12-whatsapp-service/ui.md) §4).

**4.A.6 Nama klinik di layar.** Satu sumber: `APP_NAME` → `config('app.name')` (`config/app.php:16`) → props bersama `name` (`app/Http/Middleware/HandleInertiaRequests.php:54`) → judul tab "{judul} · {nama klinik}" (`resources/js/app.tsx:7-12`) dan merek aplikasi. Pesan WhatsApp kode pemulihan memakai parameter `:clinic` dari nilai yang sama (`lang/id/otp.php:9`). Dua hal **tidak** mengikuti `APP_NAME`: teks persetujuan versi 1 (isinya menyebut "Poli Gigi Klinik Dr. Edrizal Anis", `ConsentTextSeeder.php:22`) dan nama klinik di database (dimiliki [02-access-organization](../02-access-organization/data.md)). Dampak `APP_NAME` pada cookie sesi dan awalan cache: [07-environments.md](../../07-environments.md) §.env. Tag `<title>` di `resources/views/app.blade.php:24` juga memakai `config('app.name', 'Laravel')`; cadangan "Laravel" ganda dikerjakan terpisah ([09-open-items.md](../../09-open-items.md)).

### B. Rancangan disetujui user (belum di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md))

**4.B.3 Masa simpan catatan aktivitas.**
- Aturan masa simpan dimiliki [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4: kelompok yang diatur, empat kelompok terkunci selamanya, bawaan, pilihan durasi, baris "Pengiriman WhatsApp", pemindahan catatan hak ubah rekam medis, audit perubahan, dan penghapusan yang hanya terjadi di pekerjaan harian. Daftar kelompok dan labelnya: berkas yang sama §6.1. Domain ini tidak mengulangnya.
- **Milik domain ini (layar, props, validasi):**
  - Hanya Superadmin yang membuka dan menyimpan pengaturan ini.
  - Layar berada di Pengaturan sistem: satu baris per kelompok dengan pilihan masa simpan, ditambah baris terakhir "Pengiriman WhatsApp" yang memakai pilihan yang sama dan mengatur catatan pengiriman WhatsApp, bukan kelompok audit; kelompok terkunci ditandai dan tidak dapat diubah ([ui.md](ui.md) §2.A, §4.A).
  - Validasi: nilai yang diterima hanya 1, 2, 3, 5, 10 tahun atau Selamanya, tanpa angka bebas; kelompok terkunci dan nama lain di luar dua belas kelompok serta `whatsapp-deliveries` ditolak di server ([backend.md](backend.md) §2.B).
  - Memendekkan masa simpan: layar menampilkan peringatan dengan perkiraan jumlah catatan yang akan terhapus dan meminta konfirmasi; menyimpan pengaturan tidak menghapus apa pun ([ui.md](ui.md) §2.A, §4.A; props di [backend.md](backend.md) §5.A).
- Keadaan kode sekarang di domain ini: backend dan layar sudah ada. `PATCH admin/settings/audit-retention` (`admin.settings.audit-retention.update`) menyimpan satu kelompok per permintaan; `GET admin/settings` mengirim prop `auditRetention` (17 baris: 16 kelompok, lalu "Pengiriman WhatsApp", dengan perkiraan jumlah catatan); bentuk simpan, pembersihan, dan audit di [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4 "Keadaan kode sekarang" ([backend.md](backend.md) §1.A, §2.A, §3.A, §5.A). Layar seksi "Masa simpan catatan aktivitas" di Pengaturan sistem sudah ada (`audit-retention-section.tsx`, [ui.md](ui.md) §2.A), termasuk baris "Pengiriman WhatsApp". Pembersihan catatan pengirimannya berjalan di perintah terpisah ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6.A).
- [OQ-10](../../09-open-items.md#oq-10) (kebijakan retensi) tetap terbuka: [09-open-items.md](../../09-open-items.md) ([OQ-10](../../09-open-items.md#oq-10)). Aturan umum retensi: [04-security-privacy.md](../../04-security-privacy.md). Butir teknis yang ditetapkan saat tiket: §8 "Terbuka teknis".

**4.B.4 Hak WhatsApp per nomor.**
- Nomor utama (OTP): hanya Superadmin yang mengelola.
- Nomor cabang: Admin cabang boleh melihat status, memindai QR, menyambung ulang, menghubungkan (cabang yang belum punya sesi), dan **menghapus sesi** untuk cabangnya, dan melihat antrean pemberitahuan cabangnya (sisi server sudah di kode, [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.19); Superadmin untuk semua cabang. Hak ini khusus WhatsApp; hak Admin cabang lain dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang).
- [Hak per aksi](../12-whatsapp-service/spec.md) §2 berlaku untuk [tabel dan dialog sesi](../12-whatsapp-service/ui.md) §1–2. Antrean pesan: sisi server dan halaman `resources/js/pages/admin/whatsapp-queue.tsx` sudah ada ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.19).

## 5. Status & transisi

**Versi teks persetujuan** (satu jenis; status dibaca dari `is_active` dan `published_at`):

| Status | Arti | Ciri data |
|---|---|---|
| Nonaktif, belum pernah terbit | draf tersimpan | `is_active = false`, `published_at` null |
| Aktif | versi yang berlaku | `is_active = true`; satu per jenis |
| Nonaktif, pernah terbit | versi lama yang digantikan | `is_active = false`, `published_at` terisi |

| Dari | Peristiwa | Ke | Sumber |
|---|---|---|---|
| (tidak ada) | Simpan versi baru | Nonaktif, belum pernah terbit | `CreateConsentTextVersion.php:22-29` |
| Nonaktif (belum pernah terbit) | Aktifkan | Aktif; versi aktif sebelumnya menjadi Nonaktif, pernah terbit | `PublishConsentText.php:28-30` |
| Nonaktif (pernah terbit) | Aktifkan (rollback) | Aktif; versi aktif sebelumnya menjadi Nonaktif, pernah terbit | `PublishConsentText.php:28-30` |
| Aktif | Aktifkan lagi | tetap Aktif, tanpa tulis dan tanpa audit | `PublishConsentText.php:24-26` |

Tidak ada transisi ke "terhapus" atau "nonaktif tanpa pengganti".

**Status koneksi WhatsApp** mengikuti [status sesi](../12-whatsapp-service/spec.md) §5–6. Label pada tabel berasal dari `state_label`. Cabang tanpa sesi memakai “Belum diatur”.

**Pengaturan sistem:** tidak ada status; satu nilai yang ditimpa.

## 6. Istilah & enum

| Istilah | Definisi |
|---|---|
| Teks persetujuan | Pemberitahuan privasi dan persetujuan penggunaan data pribadi, berversi, dikelola Superadmin (`consent_texts`). Satu-satunya sebutan di layar: "Teks persetujuan" untuk daftar dan menu, "Persetujuan" untuk tindakan pengguna. |
| Versi | Nomor urut teks per jenis (1, 2, 3, ...), tidak pernah berubah isinya. Tampil "Versi n". |
| Versi aktif | Versi yang berlaku bagi semua pengguna; tepat satu per jenis. |
| Rollback | Mengaktifkan kembali versi lama. |
| Kuota per cabang | Kuota awal dan batas maksimal kuota satu sesi untuk satu cabang (`branch_session_quotas`), diubah di seksi "Kuota per cabang" pada Pengaturan sistem. Definisi dan penegakannya dimiliki [03-schedule-sessions §6](../03-schedule-sessions/spec.md#6-istilah--enum) (kuota awal cabang, batas maksimal kuota). |
| Kontak bantuan | Nomor bantuan klinik (dan jam layanan opsional) yang diatur Superadmin (§4.A.2a). |
| Masa simpan | Didefinisikan di [Laporan dan audit](../10-reports-audit/spec.md#62-istilah); layar pengaturannya di §4.B.3. |
| Kelompok terkunci | Didefinisikan di [Laporan dan audit](../10-reports-audit/spec.md#62-istilah). |

**`ConsentType`** (`app/Enums/ConsentType.php`; kolom `consent_texts.consent_type`; tabel `consents` tidak punya kolom ini, jenis diikat lewat `consent_text_id`). Definisi hanya di domain ini; [01-auth-account](../01-auth-account/spec.md) menautkan.

| Nilai | Label (`label()`) |
|---|---|
| `privacy_notice` | Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi (`ConsentType.php:12`) |

**`SystemSettingKey`** (`app/Enums/SystemSettingKey.php`; kolom `system_settings.key`). Enum ini tidak punya `label()`.

| Nilai | Arti |
|---|---|
| `audit_retention` | masa simpan catatan aktivitas per kelompok dan catatan pengiriman WhatsApp (peta `log_name` atau `whatsapp-deliveries` → `1`, `2`, `3`, `5`, `10`, atau `null` = Selamanya; tanpa seeder); ditulis lewat route masa simpan sendiri |
| `help_contact_phone` | Nomor bantuan klinik (nilai teks; tanpa baris = belum diisi) |
| `help_contact_hours` | Jam layanan (nilai teks; tanpa baris atau `null` = tidak diisi) |

`WhatsappConnectionState` dan `WhatsappDeliveryState` (nilai, label, status) didefinisikan di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §6; halaman ini memakainya apa adanya (`state_label`, `delivery_state_label`).

## 7. Keputusan & alasan

- D-30 — `ConsentType` hanya dipakai pada `consent_texts.consent_type`: tabel `consents` mengikat versi dan jenis lewat `consent_text_id`.
- D-52 — `SystemSetting.key` berupa kunci primer string tanpa cast enum: Laravel melarang cast kunci primer; kunci divalidasi lewat enum di FormRequest.
- D-53 — Seeder memakai `firstOrCreate`: seed ulang mempertahankan pengaturan dan versi aktif pilihan admin; teks versi 1 berisi draf pemberitahuan PRD §12.7 apa adanya.
- D-108 — `admin/settings` hanya mengirim data yang terdaftar (kuota per cabang; masa simpan dan Kontak bantuan hanya Superadmin), tanpa bypass role, audit kunci `system_settings` tanpa `subject` karena kunci primer string sedangkan `subject_id` bigint; kuota per cabang disimpan di tabel sendiri dengan batas 1..65535 dan audit `update_branch_session_quota` (D-623 sampai D-626 di [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)).
- D-109 — Teks dan susunan halaman pengaturan (seksi kuota, galat di bawah field, toast dari flash server) ditetapkan satu kali agar seksi berikutnya memakai komponen yang sama.
- D-202 — Halaman status WhatsApp dijaga izin `whatsapp.manage` (caranya diganti ability `manage-whatsapp` oleh D-583), tanpa polling dan tanpa endpoint JSON, dan "Paksa pairing ulang" benar-benar memutus sesi lama: muat ulang saja tidak memulihkan koneksi yang tertaut ke perangkat lama. Diubah D-890.
- D-203 — Langkah memindai QR memakai versi aman dari panduan resmi WhatsApp (https://faq.whatsapp.com/1317564962315842/: buka WhatsApp di ponsel klinik, ketuk menu Lainnya atau Pengaturan lalu Perangkat tertaut, ketuk Tautkan perangkat, arahkan ponsel ke kode QR): frasa khusus iPhone tidak terverifikasi. Diubah D-890.
- D-216 — Versi teks persetujuan tidak pernah berubah, nomor = versi terbesar + 1 dengan kunci baris, aktivasi mengunci semua versi jenis itu, dan aktivasi versi lama (rollback) boleh karena keputusan user.
- D-217 — Editor, pratinjau seperti yang dilihat pasien, dan dialog Aktifkan berada di halaman detail versi; "Buat versi baru" menuju versi aktif karena versi aktif bisa berada di halaman daftar lain.
- D-220 — Aktivasi versi yang pernah diterbitkan memakai kalimat sendiri karena pengguna yang pernah menyetujuinya tidak diminta ulang; teks resmi dimasukkan lewat `admin/consent-texts` menjelang go-live.
- D-223 — Pembeda "pernah diterbitkan" dibaca dari `published_at` sebelum aktivasi menimpanya, agar dialog dan toast memakai kalimat yang sesuai.
- D-241 — Halaman WhatsApp menampilkan status Sehat/Bermasalah dan akun pengirim, dan pasien tidak diberi tahu bila OTP gagal setelah cek layanan lolos: masalah diketahui dari halaman ini; bagian pasien tidak diberi tahu diganti D-809. Diubah D-890.
- D-246 — Status besar tetap hanya mengikuti koneksi dan jumlah OTP gagal 24 jam hanya keterangan: pilihan user, dapat ditinjau ulang setelah pemakaian nyata.
- D-255 — Daftar admin berpaginasi dan dicari di server, dan nomor tujuan OTP tidak dapat dicari karena data pribadi.
- D-257 — Harapan ukuran tampilan ponsel mengikuti lembar inset: tombol dan bar aksi selebar lembar, bukan layar penuh.
- D-278 — Satu nama klinik di layar dari `APP_NAME`: teks persetujuan versi 1 dan nama klinik di database tidak diubah karena sudah disetujui pasien.
- D-433 — Judul tab mengikuti `APP_NAME` sesuai kode, dan cadangan "Laravel" ganda dikerjakan terpisah.
- D-439 — Hak akses hanya dari role (izin langsung per akun dihapus) dan operasi khusus Superadmin mensyaratkan role, termasuk pengaturan sistem, teks persetujuan, kondisi gigi, dan WhatsApp: sudah di kode (D-577, D-578 di [02-access-organization/spec.md](../02-access-organization/spec.md#7-keputusan--alasan)).
- D-440 — Admin cabang diarahkan boleh mengelola cabangnya sendiri; rinciannya (D-546) dimiliki domain 02 dan tidak mengubah layar pengaturan di domain ini.
- D-546 — Hak Admin cabang atas cabangnya dimiliki domain 02, sedangkan pengaturan sistem, teks persetujuan, dan kondisi gigi tetap hanya Superadmin; alasan: D-546 tidak memberi Admin cabang hak atas ketiganya; pengecualian kuota cabang untuk Admin cabang: D-623..D-626.
- D-451 — Masa simpan catatan aktivitas diatur Superadmin per kelompok dengan empat kelompok terkunci selamanya, dua belas kelompok bawaan 365 hari, peringatan saat memendekkan, dan penghapusan tetap di jadwal 03:00.
- D-603 — Masa simpan disimpan lewat rute tersendiri `PATCH admin/settings/audit-retention` (satu kelompok per permintaan; kelompok terkunci dan nilai di luar pilihan ditolak 422; memperpendek wajib `confirm_shorten`) dan kunci `audit_retention` tidak boleh lewat rute kuota; D-604 — layar membaca prop `auditRetention` (16 baris kelompok dengan perkiraan jumlah catatan; baris ke-17 dari D-826); alasan dan bentuk lengkap di [10-reports-audit/spec.md](../10-reports-audit/spec.md) §7 (D-602, D-603, D-604).
- D-605 — Seksi "Masa simpan catatan aktivitas" di Pengaturan sistem berupa daftar baris (16 kelompok, lalu satu baris Pengiriman WhatsApp dari D-826; bukan Data Table) menurut urutan prop `auditRetention`: empat kelompok terkunci menampilkan "Selamanya" dan badge "Terkunci" tanpa pilihan, dua belas lainnya dan Pengiriman WhatsApp memakai Select enam pilihan; memperpanjang langsung terkirim, memperpendek (termasuk dari Selamanya) membuka dialog destruktif berisi perkiraan jumlah catatan dan baru terkirim dengan `confirm_shorten`; hasil selalu toast dari server. Dialog berisi dua kalimat dan keduanya dipertahankan: kalimat pertama menyebut akibatnya (perkiraan catatan yang dihapus pukul 03.00 dan tidak bisa dikembalikan), kalimat kedua adalah jalan keluarnya (sebelum jam itu pengaturan masih dapat dikembalikan; [design/05-ux-writing.md](../../design/05-ux-writing.md) §2). Istilah di layar "catatan aktivitas" sementara menu tetap "Audit log". Bila kunci `estimates` untuk pilihan yang lebih pendek tidak ada, layar melempar galat saat render (galat kontrak backend, bukan angka tebakan 0 dan bukan kalimat tanpa angka). Alasan: keputusan orchestrator atas rancangan mandor paket `G1-rekam-medis`, 14 Des 2026; teks akhir dan susunan di [ui.md](ui.md) §2.A dan §4.A.
- D-465 — Teks persetujuan versi 1 aktif di semua lingkungan dengan penanda "[alamat klinik]" dan "[nomor kontak klinik]": penggantian adalah syarat sebelum data nyata, dan caranya diputuskan sebelum itu.
- D-466 — Kuota maksimal 10 pasien per sesi dalam tabel per cabang adalah pilihan user (bukan rekomendasi): Superadmin menerapkan bawaan massal atau satu cabang, Admin cabang hanya cabangnya.
- D-478 — Hasil kirim OTP nyata ditampilkan ke pasien dengan teks gagal yang memuat nomor bantuan: pemilik alurnya 01 dan 12.
- D-479 — Kontak bantuan adalah fitur baru karena pasien butuh nomor yang bisa dihubungi saat OTP gagal; diatur Superadmin di pengaturan sistem.
- D-481 — Nomor utama (OTP, Superadmin) dan nomor per cabang, dan Admin cabang boleh mengelola WhatsApp cabangnya termasuk menghapus sesi: pengecualian atas "WhatsApp hanya Superadmin" yang diminta user.
- D-482 — Peringatan sambungan, baris masa simpan "Pengiriman WhatsApp" (bawaan 1 tahun, bukan kelompok terkunci; diterapkan D-825, D-826), dan halaman "Antrean pesan WhatsApp".
- D-483 — Service WhatsApp memiliki antrean dan database sendiri: pemilik kontraknya 12; halaman admin menyesuaikan.
- D-488 — Kolom lama sesi (menit) dan toleransi pasien terlambat dimiliki domain 03 ([03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); batas toleransi: D-522 di sana): domain ini hanya menautkan.
- D-565 — Tabel kuota per cabang menampilkan kolom kuota awal di samping batas maksimal, menggantikan seksi global lama "Kuota default sesi", dan tiap baris menunjukkan siapa dan kapan terakhir mengubah dengan riwayat lengkap di catatan aktivitas tanpa lonceng; alasan: keputusan user 13 Des 2026 (Superadmin cukup melihat tanda perubahan di tabel, lonceng akan mengganggu). Aturan kuota awal per cabang milik D-564 di [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).
- D-760 — Pada tabel kuota per cabang, siapa dan kapan terakhir mengubah ditulis di bawah nama cabang, bukan di kolom sendiri; pada bentuk kartu letaknya tetap di baris terakhir; alasan: keputusan user 16 Des 2026, supaya nama cabang yang panjang tidak turun berbaris-baris di layar sekitar 1280 px.
- D-610 — Kontak bantuan disimpan sebagai dua kunci `system_settings` (`help_contact_phone`, `help_contact_hours`) tanpa tabel dan seeder baru, baris hilang berarti belum diisi, disimpan lewat route PATCH sendiri dengan `SystemSettingPolicy` yang sama dan diaudit `update_system_setting` di `system-settings`; alasan: kuota semula satu kunci wajib dengan route sendiri sehingga kontak bantuan tidak dicampur ke dalamnya.
- D-611 — Nomor kontak disimpan apa adanya setelah dipangkas, hanya angka, spasi, tanda hubung, dan `+` di depan, 8–15 angka, maksimal 30 karakter, memakai satu `ContactPhone` bersama; jam layanan teks bebas maksimal 100; alasan: nomor dibaca dan dihubungi manusia, bukan dicocokkan, sehingga tidak dinormalkan ke `62…`.
- D-623, D-624, D-625, D-626 — Kuota per cabang: hak Admin cabang atas kuota awal dan batas maksimal cabangnya, tabel `branch_session_quotas` dengan pembaca tunggal, rute dan audit baru, serta batas pada form petugas ditulis di [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) §7; domain ini memiliki layar, props, rute, dan audit-nya ([ui.md](ui.md), [backend.md](backend.md)).
- D-612 — Nomor kontak tidak pernah masuk audit, log, atau pesan galat; audit kontak bantuan hanya memuat nama kunci yang berubah, audit cabang memuat penanda `contact_phone_changed` tanpa nilai, dan perubahan nomor saja tetap menulis audit; alasan: nomor itu data kontak yang tidak perlu tersebar di catatan aktivitas.
- D-613 — Nomor bantuan klinik wajib saat seksi disimpan, sedangkan Jam layanan dan Nomor kontak cabang opsional dan boleh dikosongkan; alasan: tanpa nomor bantuan pasien hanya mendapat "Hubungi petugas klinik", sehingga seksi tanpa nomor tidak berarti.
- D-614 — Seksi Kontak bantuan diletakkan di bawah seksi Masa simpan catatan aktivitas, karena aturan susunan yang sudah disetujui menaruh Masa simpan tepat di bawah kuota.
- D-538 — Pertanyaan terbuka OQ-137 dihapus: Admin cabang hanya mengubah kuota cabangnya sendiri, ditulis sebagai aturan, karena user memutuskan arah itu; diterapkan D-623..D-626 (tabel `branch_session_quotas`).
- D-825 — Masa simpan catatan pengiriman WhatsApp tersimpan di kunci `audit_retention` yang sama (D-602, [04-security-privacy.md](../../04-security-privacy.md) §Kelompok dan masa simpan butir 8) dengan kunci peta `whatsapp-deliveries`, bukan kunci `system_settings` baru; daftar 16 kelompok (`groups()`, `CONFIGURABLE`) tidak berubah, sehingga `activitylog:clean`, filter Jenis log, dan pembatasan audit tidak berubah. Alasan: satu kunci sudah tertulis di dokumen (04 butir 8, [data.md](data.md) §1.A) dan bentuk peta sudah menampung kunci tambahan; ditetapkan saat tiket PK-44.13 ([ui.md](ui.md) §1.A).
- D-826 — Baris "Pengiriman WhatsApp" adalah baris ke-17 dan terakhir prop `auditRetention` dengan bentuk baris yang sama (`log_name` `whatsapp-deliveries`, `label` "Pengiriman WhatsApp", `locked` false, `retention`, `estimates` dari `whatsapp_delivery_attempts.created_at` untuk semua jenis catatan), tanpa pemisah tambahan, lewat rute `PATCH admin/settings/audit-retention` yang sama; toast dan judul dialog memakai pola yang ada dengan label itu; perubahan diaudit `update_audit_retention` di `system-settings` dengan `log_name` `whatsapp-deliveries`. Alasan: memakai pola baris, rute, dan dialog yang sudah disetujui (D-603..D-605) tanpa layar atau rute baru; ditetapkan saat tiket PK-44.13 ([ui.md](ui.md) §1.A, §2.A, §5, §6).
- D-829 — Judul seksi "Masa simpan catatan aktivitas" dan keterangannya tidak berubah; baris tambahan memakai label "Pengiriman WhatsApp" yang sudah disetujui ([ui.md](ui.md) §4.A). Alasan: tidak ada teks baru yang disetujui dan dokumen tidak meminta perubahan judul.

## 8. Hal terbuka

Tautan: [09-open-items.md](../../09-open-items.md) §OQ.

Terbuka yang sudah bernomor (dirujuk apa adanya):
- [OQ-18](../../09-open-items.md#oq-18) — teks resmi pemberitahuan privasi dan telaah hukum sebelum data nyata (§4.A.4).
- [OQ-10](../../09-open-items.md#oq-10) — kebijakan retensi catatan aktivitas (§4.B.3).
- [OQ-47](../../09-open-items.md#oq-47) butir (e) — service WhatsApp dihubungi setiap kali halaman `admin/whatsapp` berganti halaman daftar atau dicari, tanpa cache (§4.A.5).

**Daftar pekerjaan kode** (TDD, PR menurut [05-code-style.md](../../05-code-style.md#75-branch-dan-alur-menuju-staging); tanpa urutan mengikat, urutan tiket dan nomor di [09-open-items.md](../../09-open-items.md)):
- Mengganti teks persetujuan versi 1 sebelum data nyata.

**Terbuka teknis** (diputuskan saat tiket, `[VERIFIKASI saat tiket]`): tidak ada.

**Hal terbuka bernomor** (daftar tetap di [09-open-items.md](../../09-open-items.md) §OQ)
1. [OQ-138](../../09-open-items.md#oq-138): Cara penggantian teks persetujuan versi 1 (nonaktif atau khusus server uji, atau isi data klinik) sebelum data nyata (§4.A.4; telaah hukum tetap [OQ-18](../../09-open-items.md#oq-18)).
