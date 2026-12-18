# Domain 11 — Pengaturan Admin: ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: layar apa yang dimiliki domain ini (Pengaturan sistem, Teks persetujuan, status WhatsApp admin), apa susunan, komponen, teks, keadaan, dan perilaku di 390/768/1440 px. |
| Sumber kebenaran | `resources/js/pages/admin/{settings,whatsapp}.tsx`, `resources/js/pages/admin/consent-texts/{index,show}.tsx`, `resources/js/components/admin/{settings-section,audit-retention-section,audit-retention-shorten-dialog,help-contact-section,consent-text-table,consent-text-editor,consent-text-preview,consent-text-activate,whatsapp-status-card,whatsapp-delivery-table,whatsapp-pairing-reset-dialog,admin-list-section}.tsx`, `resources/js/components/consents/consent-text-body.tsx`, `resources/js/components/{nav-items,nav-groups}.ts`, `database/seeders/ConsentTextSeeder.php`, `lang/id/whatsapp.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md), [01-auth-account/ui.md](../01-auth-account/ui.md), [02-access-organization/ui.md](../02-access-organization/ui.md), [03-schedule-sessions/ui.md](../03-schedule-sessions/ui.md), [design/03-layout-navigation.md](../../design/03-layout-navigation.md), [design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md), [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md), [design/05-ux-writing.md](../../design/05-ux-writing.md), [design/06-accessibility.md](../../design/06-accessibility.md) |

Berkas ini memisahkan **A. Keadaan sekarang (kode)** dan **B. Rancangan disetujui user (belum di kode)**. Rancangan adalah layar yang sudah disetujui user; kodenya pekerjaan terpisah (lihat [09-open-items.md](../../09-open-items.md)). Route, nama berkas page, nama komponen, dan teks yang belum ditetapkan ditandai `[VERIFIKASI saat tiket]`. Nilai warna, jarak, dan radius hanya dari token ([design/02-design-tokens.md](../../design/02-design-tokens.md)).

## 1. Halaman

### A. Keadaan sekarang

| Layar | Route (nama) | Berkas page | Izin menu |
|---|---|---|---|
| Pengaturan sistem | `GET /admin/settings` (`admin.settings.index`); simpan kuota satu cabang `PATCH /admin/settings/session-quotas/{branch}` (`admin.settings.session-quotas.update`) dan terapkan ke semua cabang `PATCH /admin/settings/session-quotas` (`admin.settings.session-quotas.update-all`, Superadmin); simpan masa simpan catatan aktivitas `PATCH /admin/settings/audit-retention` (`admin.settings.audit-retention.update`); simpan Kontak bantuan `PATCH /admin/settings/help-contact` (`admin.settings.help-contact.update`) | `resources/js/pages/admin/settings.tsx` | `settings.manage` (Superadmin); Admin cabang (role `admin` dan `branches.manage`) hanya seksi kuota |
| Teks persetujuan: daftar versi | `GET /admin/consent-texts` (`admin.consent-texts.index`) | `resources/js/pages/admin/consent-texts/index.tsx` | `consent-texts.manage` |
| Teks persetujuan: detail dan editor satu versi | `GET /admin/consent-texts/{consentText}` (`admin.consent-texts.show`); simpan versi baru `POST` (`store`); aktifkan `POST` (`activate`) | `resources/js/pages/admin/consent-texts/show.tsx` | `consent-texts.manage` |
| WhatsApp (status koneksi, QR, pengiriman OTP, Pairing ulang) | `GET /admin/whatsapp` (`admin.whatsapp.show`); `POST /admin/whatsapp/pairing-reset` (`admin.whatsapp.pairing-reset`) | `resources/js/pages/admin/whatsapp.tsx` | `whatsapp.manage` |

Judul halaman (`<Head title>`) dan breadcrumb: "Pengaturan sistem", "Teks persetujuan" (detail: "Teks persetujuan versi n"; breadcrumb "Beranda › Teks persetujuan › Versi n"), "WhatsApp" (`settings.tsx`, `index.tsx:33`, `show.tsx:98-111`, `whatsapp.tsx:56`). Judul tab menjadi "{judul} · {nama klinik}" ([spec.md](spec.md) §4.A.6).

**Menu.** Item berada di grup menu Administrasi sebagai satu simpul bersarang: "Pengaturan sistem" (ikon `SlidersHorizontal`, `data-test="nav-admin-settings"`) dengan anak "Kondisi gigi" (milik [07-odontogram](../07-odontogram/ui.md)), "Teks persetujuan" (ikon `ScrollText`, `nav-admin-consent-texts`, aktif juga untuk `/admin/consent-texts/`), dan "WhatsApp" (ikon `MessageCircle`, `nav-admin-whatsapp`). Tiap item tampil menurut izinnya sendiri: `settings.manage`, `consent-texts.manage`, `whatsapp.manage` (`resources/js/components/nav-items.ts`; `resources/js/components/nav-groups.ts`). Pengecualian: bagi Admin cabang (role `admin` dan `branches.manage`) "Pengaturan sistem" tampil sebagai item biasa tanpa anak ke `/admin/settings`, karena anaknya berizin Superadmin (D-625). Urutan dan aturan grup: [design/03-layout-navigation-sidebar.md](../../design/03-layout-navigation-sidebar.md) §2.1 Sidebar.

**Kredensial QR.** QR pairing hanya dikirim ke halaman `admin/whatsapp` dan hanya saat status Perlu pairing; gambar berasal dari data URL di props, tidak disimpan di penyimpanan browser (`whatsapp-status-card.tsx:263-293`). Kontrak pengiriman data: [backend.md](backend.md) §5.

Domain ini tidak memiliki halaman pendaftaran atau Lupa sandi. Halaman Lupa sandi memuat teks bantuan petugas dan dimiliki [01-auth-account/ui.md](../01-auth-account/ui.md); layar Audit log dimiliki [10-reports-audit/ui.md](../10-reports-audit/ui.md).

### B. Rancangan disetujui

| Layar | Siapa melihat | Isi | Route dan berkas page |
|---|---|---|---|
| Baris "Pengiriman WhatsApp" di seksi Masa simpan catatan aktivitas (Pengaturan sistem) | Superadmin | Satu baris tambahan dengan pilihan masa simpan yang sama (bawaan 1 tahun, bukan kelompok terkunci), satu pekerjaan dengan paket WhatsApp ([12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md) §1.B). Seksinya sendiri sudah ada (§2.A). | `[VERIFIKASI saat tiket]` |

Layar WhatsApp baru (tabel per nomor dan "Antrean pesan WhatsApp") dimiliki [12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md) §1.B dan §2.B; halaman `admin/whatsapp` di bagian A berubah bentuk bila layar itu berjalan (kode terpisah). Hak per aksi: [spec.md](spec.md) §4.B.4. Lonceng peringatan sambungan bermasalah dan pulih (nomor utama ke Superadmin; nomor cabang ke Admin cabang itu dan Superadmin) dimiliki [09-notifications/ui.md](../09-notifications/ui.md) dan [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md); domain ini hanya menautkan.

Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md).

## 2. Susunan

### A. Keadaan sekarang

Semua halaman memakai kerangka admin yang sama: satu `h1` (tampil mulai 1024 px di isi halaman; di bawah 1024 px judul ada di top bar), lalu isi dengan jarak vertikal `space-y-6`.

**Pengaturan sistem** (`settings.tsx`). Superadmin: tiga seksi `SettingsSection` bertumpuk: "Kuota per cabang", "Masa simpan catatan aktivitas", lalu "Kontak bantuan". Admin cabang: hanya seksi "Kuota per cabang" dengan baris cabangnya (props masa simpan dan Kontak bantuan tidak dikirim, [backend.md](backend.md) §5.A). `SettingsSection` (`settings-section.tsx`): baris label di kiri (judul `h2` dan deskripsi abu) dan panel kartu di kanan (radius 16, tanpa bayangan; padding 20, ponsel 16). Mulai 768 px dua kolom 1/3 : 2/3 (`md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]`), di bawahnya bertumpuk.

**Seksi Kuota per cabang** (`session-quota-section.tsx`, `session-quota-table.tsx`, `session-quota-dialog.tsx`; `id="session-quota"`, `data-test` `settings-section-session-quota`). Panel berisi, bagi Superadmin saja, tombol outline "Terapkan ke semua cabang" (`data-test="apply-session-quota-all-button"`, selebar penuh di ponsel dan rata kanan mulai 768 px), lalu Data Table satu baris per cabang dalam tata letak kontainer ([design/04-components/04-data-table.md](../../design/04-components/04-data-table.md) §Layout container; `data-test="session-quota-table"`, baris `session-quota-row-{id}`; urut seperti prop `sessionQuotas`, tanpa paginasi dan tanpa kolom cari). Kolom: **Cabang** (nama cabang, dengan keterangan perubahan di bawahnya: "Diubah {nama}, {d MMM yyyy, HH.mm}" menurut zona cabang lewat `formatDateTime`, atau "Belum pernah diubah"; `data-test="session-quota-updated-{id}"`), **Kuota awal**, **Batas maksimal** (angka berlebar tetap; judul kolom angka satu baris, tidak terlipat), dan kolom **Aksi** (judul hanya untuk pembaca layar) berisi tombol ghost "Ubah" (`aria-label="Ubah kuota {cabang}"`, `data-test="edit-session-quota-{id}"`, 44 px di ponsel dan 32 px mulai 768 px). Bentuknya mengikuti lebar panel, bukan lebar layar: panel yang lebih sempit dari 35rem (ponsel, dan panel dua kolom di 768 px) menampilkan baris sebagai kartu, panel yang lebih lebar menampilkan tabel. Di bentuk tabel kolom Cabang (identitas) mendapat seluruh sisa lebar; keterangan perubahan berada di bawah nama cabang di sel yang sama, tanggal-jamnya tidak terpotong, dan tabel tidak bergulir mendatar. Di bentuk kartu keterangan itu menjadi baris terakhir, di bawah Batas maksimal. Tanpa cabang: "Belum ada cabang." (`data-test="session-quota-empty"`).

**Dialog kuota** (`SessionQuotaDialog`, `data-test="session-quota-dialog"`, pola `Dialog` seperti dialog pengecualian jam buka). Judul "Ubah kuota {cabang}" (tanpa deskripsi) atau "Terapkan kuota ke semua cabang" (dengan deskripsi). Dua isian angka (`#initial_capacity` "Kuota awal" dan `#max_capacity` "Batas maksimal", `inputmode="numeric"`, `max-w-xs` mulai 768 px), masing-masing dengan galat di bawah isian lalu teks bantu, `aria-describedby` "galat bantuan", `aria-invalid` saat bergalat, dan fokus ke isian bergalat pertama (`FocusFirstError`). Dialog "Ubah" mulai dari nilai baris, dialog terapkan mulai dari bawaan (`quotaDefaults`, hanya dikirim ke Superadmin). Tombol "Simpan kuota" atau "Terapkan ke semua cabang" (`data-test="save-session-quota-button"`, spinner dan nonaktif selama proses) dan "Kembali" (`cancel-session-quota-button`). Dikirim lewat `router.patch` dengan `preserveScroll`; sukses menutup dialog dan toast datang dari server; galat tidak menutup dialog. Radix membuang isi dialog saat tertutup, jadi membuka lagi mulai dari nilai awal tanpa galat lama. Fokus kembali ke pemicu (tombol "Ubah" atau tombol terapkan) saat dialog ditutup.

**Masa simpan catatan aktivitas** (`audit-retention-section.tsx`, `audit-retention-shorten-dialog.tsx`; kontrak props [backend.md](backend.md) §5.A). `SettingsSection` dengan `id="audit-retention"` tepat di bawah seksi kuota: baris label kiri dan panel kartu kanan seperti seksi kuota. Panel berisi daftar `ul` dengan 16 baris menurut urutan prop `auditRetention` (15 kelompok catatan aktivitas, lalu baris "Pengiriman WhatsApp" paling bawah dengan bentuk baris yang sama, tanpa pemisah tambahan), dipisah garis `--rule`, bukan Data Table. Tiap baris: label kelompok (14 px/500) dan kontrol; mulai 768 px label di kiri dan kontrol di kanan (lebar 192 px), di bawah 768 px label di atas dan kontrol selebar baris. Empat kelompok terkunci (`medical-records`, `medical-files`, `medical-edit-rights`, `system-settings`) menampilkan teks "Selamanya" dan badge netral "Terkunci", tanpa pilihan. Sebelas kelompok lain dan baris "Pengiriman WhatsApp" memakai `Select` dengan enam pilihan tetap (1, 2, 3, 5, 10 tahun, Selamanya); pemicu setinggi kontrol (`CONTROL_SIZE`: 44 px di bawah 768 px, 40 px dari 768 px) dan tiap pilihan `min-h-11 md:min-h-10`. Seksi ini tidak punya tombol utama atau tombol Simpan: tiap pilihan terkirim saat dipilih. Memperpanjang (termasuk ke Selamanya) langsung terkirim lewat `PATCH` tanpa dialog. Memperpendek, termasuk dari Selamanya, membuka dialog konfirmasi dan baru terkirim dengan `confirm_shorten` setelah dikonfirmasi. Nilai `Select` selalu mengikuti prop dari server, sehingga dialog yang dibatalkan membiarkan `Select` di nilai lama. Selama permintaan berjalan semua `Select` nonaktif. Menyimpan tidak menghapus apa pun; catatan lama dihapus hanya oleh pembersihan harian pukul 03.00 ([spec.md](spec.md) §4.B.3).

**Seksi Kontak bantuan** (`help-contact-section.tsx`, Superadmin): `SettingsSection` yang sama, panel berisi dua field dan satu tombol "Simpan" sendiri (`data-test="save-help-contact-button"`, selebar penuh di ponsel dan rata kanan mulai 768 px). Urutan: label "Nomor bantuan klinik", field (`inputmode="tel"`, `#help_contact_phone`, `data-test="help-contact-phone-field"`, `max-w-xs` mulai 768 px), teks bantuan, galat; label "Jam layanan (opsional)", field (`#help_contact_hours`, `data-test="help-contact-hours-field"`), teks bantuan, galat. Tanpa input `key` tersembunyi. Seksi ketiga: tepat di bawah seksi Masa simpan catatan aktivitas.

**Daftar teks persetujuan** (`consent-texts/index.tsx:35-63`): header berisi `h1` dan tombol utama "Buat versi baru" (ikon `Plus`; selebar penuh di ponsel, rata kanan mulai 768 px; tidak tampil bila daftar kosong), paragraf penjelas, lalu `ConsentTextTable` (kolom cari otomatis dan Data Table berpaginasi). Kolom: Versi, Judul, Dibuat, Diterbitkan, Status, dan satu kolom aksi tersembunyi dari tampilan ("Aksi" hanya untuk pembaca layar) berisi tombol ghost "Buka". Di ponsel setiap baris menjadi kartu tiga baris: baris 1 versi, judul, status; baris 2 "Dibuat: …"; baris 3 "Diterbitkan: …"; tombol "Buka" di sisi kanan (`consent-text-table.tsx:54-115`). Urutan baris mengikuti server: versi terbesar dulu; tanpa urut kolom.

**Detail versi** (`consent-texts/show.tsx:34-87`): header memuat `h1` "Teks persetujuan versi n", badge status, dan satu baris meta "Dibuat … · Diterbitkan …" (bagian Diterbitkan hanya bila ada); tombol "Aktifkan" (outline, bukan tombol utama) di sisi kanan hanya pada versi nonaktif. Di bawahnya dua kolom: **editor** (alert info, field Judul, field Isi teks 16 baris, tombol utama "Simpan sebagai versi baru") dan **pratinjau** "seperti yang dilihat pasien" (kartu dengan lebar maksimal 440 px agar pemenggalan baris sama dengan kartu persetujuan pasien; judul, meta "Versi baru", kotak isi bergulir `max-h-80` yang dapat difokus keyboard). Dua kolom mulai 1280 px (`xl:grid-cols-2`), di bawahnya bertumpuk (editor di atas, pratinjau di bawah). Pratinjau berubah saat mengetik; isi dirender komponen yang sama dengan halaman persetujuan pasien (`consent-text-body.tsx`).

**WhatsApp** (`whatsapp.tsx:58-80`): dua kartu bertumpuk.
1. **Status koneksi** (`whatsapp-status-card.tsx:90-191`): judul "Status koneksi", ringkasan besar (ikon, "Sehat" atau "Bermasalah", baris "Alasan: …" bila Bermasalah), badge koneksi, "Diperiksa pada {tanggal jam zona klinik}", tombol ghost "Muat ulang" dan tombol outline merah "Pairing ulang" (hanya saat Terhubung atau Terputus) di sisi kanan; blok akun pengirim (nomor dan nama) hanya saat Terhubung; satu baris keterangan kegagalan OTP 24 jam; lalu, menurut keadaan, alert layanan, alert terputus, atau blok QR dengan langkah. Blok QR: gambar QR (latar putih, padding 16, isi 256 px) dan di sampingnya judul "Pindai kode QR", empat langkah bernomor, dan catatan; berdampingan mulai 768 px, bertumpuk di ponsel (`PairingQr`, `:264-293`).
2. **Pengiriman terakhir** (`whatsapp-delivery-table.tsx:125-163`): judul, keterangan, kolom cari otomatis, lalu Data Table berpaginasi dengan lima kolom: Waktu, Nomor tujuan, Percobaan, Status, Kode galat. Di ponsel baris menjadi kartu: baris 1 nomor dan status, baris 2 waktu dan "Percobaan ke-n", baris 3 kode galat.

Tidak ada tombol utama di halaman WhatsApp: "Pairing ulang" adalah tombol outline yang membuka dialog konfirmasi.

### B. Rancangan disetujui

- **Masa simpan:** seksinya sudah ada (§2.A); yang menyusul hanya baris "Pengiriman WhatsApp" (bawaan 1 tahun, bukan kelompok terkunci) di seksi yang sama, satu pekerjaan dengan paket WhatsApp.
- Susunan layar WhatsApp baru: [12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md) §2.B.

## 3. Komponen domain

### A. Keadaan sekarang

Komponen berada di `resources/js/components/admin/` kecuali disebut lain. Komponen umum yang dipakai (Data Table, `AdminListSection`, `Dialog`, `Alert`, `Badge`, `Button`, `Card`, `Input`, `Textarea`) dan pola tabel: [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md).

| Komponen (berkas) | Dipakai di | Isi dan props utama |
|---|---|---|
| `SessionQuotaSection`, `SessionQuotaTable`, `SessionQuotaDialog`, `session-quota-types.ts` (`session-quota-*.tsx`) | Pengaturan sistem | `SessionQuotaSection`: props `rows` (`SessionQuotaRow[]` = prop `sessionQuotas`), `defaults` (`quotaDefaults`, opsional: tidak ada untuk Admin cabang), `canApplyToAll`; tombol terapkan hanya bila `canApplyToAll` dan `defaults` ada; memegang target dialog dan pemicu fokus. `SessionQuotaTable`: `rows`, `emptyState`, `onEdit(branchId)`; kolom di module scope, aksi lewat context. `SessionQuotaDialog`: `target` (baris, atau `{ all: bawaan }` untuk terapkan ke semua cabang), `open`, `onOpenChange`, `onCloseAutoFocus`; `router.patch` ke `admin.settings.session-quotas.update` atau `.update-all` lewat Wayfinder |
| `HelpContactSection` (`help-contact-section.tsx`) | Pengaturan sistem | prop `helpContact` (`{ help_contact_phone, help_contact_hours }`, masing-masing teks atau `null`); form `PATCH help-contact` lewat Wayfinder; `SettingsSection` `id="help-contact"` (`data-test` `settings-section-help-contact`); `FocusFirstError` ke isian bergalat pertama; setelah simpan form dimuat ulang dari props baru |
| `SettingsSection` (`settings-section.tsx`) | Pengaturan sistem | `id`, `title`, `description`, `children`; baris label kiri + panel kartu kanan; `data-test` `settings-section-{id}`, `settings-section-label`, `settings-section-panel` |
| `AuditRetentionSection` (`audit-retention-section.tsx`) | Pengaturan sistem | `rows` (prop `auditRetention`, 16 baris); mengekspor tipe `AuditRetentionRow`; memegang keadaan memproses, galat baris, dan dialog; `PATCH` lewat `router.patch` dengan `preserveScroll`; `data-test` `audit-retention-row-{log_name}`, `-label-`, `-control-`, `-select-` |
| `AuditRetentionShortenDialog` (`audit-retention-shorten-dialog.tsx`) | seksi masa simpan | `target` (`logName`, `label`, `retention`, `estimate`), `open`, `processing`, `error`, `onConfirm`, `onOpenChange`, `onCloseAutoFocus`; tipe `ShortenTarget`; hanya tampilan, permintaan dikirim `AuditRetentionSection` |
| `ConsentTextTable` (`consent-text-table.tsx`) | daftar teks persetujuan | `texts` (paginator), `q`; mengekspor tipe `ConsentTextRow` (`id`, `consent_type`, `version`, `title`, `is_active`, `published_at`, `created_at`) |
| `ConsentTextEditor` (`consent-text-editor.tsx`) | detail versi | `consentType`, `title`, `body`, `changed`, `onTitleChange`, `onBodyChange`; form `POST store`; keadaan judul dan isi dimiliki halaman agar pratinjau hidup |
| `ConsentTextPreview` (`consent-text-preview.tsx`) | detail versi | `title`, `body`; kartu pratinjau pasien |
| `ConsentTextActivate` (`consent-text-activate.tsx`) | detail versi (versi nonaktif) | `id`, `version`, `disabled`, `previouslyPublished`; tombol "Aktifkan" + dialog konfirmasi; `POST activate` tanpa badan |
| `ConsentTextBody` (`components/consents/consent-text-body.tsx`) | pratinjau dan halaman persetujuan pasien (milik [01-auth-account](../01-auth-account/ui.md)) | `body`, `className`; paragraf, daftar bernomor, tebal; semua teks dirender sebagai node React |
| `AdminListSection` (`admin-list-section.tsx`) | daftar teks persetujuan, tabel pengiriman WhatsApp | kolom cari otomatis, Data Table berpaginasi, keadaan kosong; milik [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md) |
| `WhatsappStatusCard` (`whatsapp-status-card.tsx`) | halaman WhatsApp | `connection`, `account`, `summary`, `deliveryFailures`, `qr`, `serviceError`, `checkedAt`, `timeZone`, `onReload`, `onPairingReset` |
| `WhatsappDeliveryTable` (`whatsapp-delivery-table.tsx`) | halaman WhatsApp | `deliveries` (paginator), `q`; tipe `WhatsappDelivery` |
| `WhatsappPairingResetDialog` (`whatsapp-pairing-reset-dialog.tsx`) | halaman WhatsApp | `open`, `onOpenChange`, `onCloseAutoFocus`; `POST pairing-reset` badan kosong |

Perilaku penting:
- **Badge status** mengikuti nada tetap di [design/04-components/](../../design/04-components/): koneksi `connected` success, `disconnected` danger, `needs_pairing` warning (`whatsapp-status-card.tsx:51-55`); pengiriman `queued` neutral, `attempted` info, `accepted_by_client` success, `failed` dan `connection_disconnected` danger (`whatsapp-delivery-table.tsx:28-34`); versi teks Aktif success, Nonaktif neutral (`consent-text-table.tsx:90`).
- **Dialog Aktifkan:** fokus awal di "Kembali" (bukan tombol aksi), fokus kembali ke tombol pemicu saat ditutup; selama proses tombol konfirmasi nonaktif; galat tampil sebagai alert di dalam dialog (tanpa toast); sukses menutup dialog dan toast datang dari server (`consent-text-activate.tsx:21-97,135-141`).
- **Dialog Pairing ulang:** fokus awal di "Kembali"; setelah ditutup fokus kembali ke tombol pemicu, atau ke judul "Status koneksi" bila tombol sudah hilang (status berubah menjadi Perlu pairing) agar fokus tidak jatuh ke `body` (`whatsapp.tsx:82-93`; `whatsapp-pairing-reset-dialog.tsx:48-90`).
- **Galat form** (Pengaturan sistem, editor teks): galat server tampil di bawah field dengan `aria-invalid` dan `aria-describedby`, dan fokus pindah ke field berisi galat pertama (`FocusFirstError`, `errorProps`; `session-quota-dialog.tsx`, `help-contact-section.tsx:45,62,95`, `consent-text-editor.tsx:45-107`).
- **Dialog Perpendek masa simpan:** fokus awal di "Kembali" (bukan tombol aksi); Esc atau "Kembali" membatalkan, `Select` tetap di nilai lama, dan fokus kembali ke `Select` kelompok itu; saat memilih pilihan yang lebih pendek, `Select` tidak merebut kembali fokus ke pemicunya (fokus awal dialog menang). Tombol konfirmasi destruktif, nonaktif dengan spinner selama proses; galat server tampil sebagai alert danger di dalam dialog, tanpa toast ganda; sukses menutup dialog dan toast datang dari server. Perkiraan jumlah dibaca dari `estimates` baris itu; bila kunci pilihan yang lebih pendek tidak ada, komponen melempar `Error` saat render (galat kontrak backend, kegagalan keras: tidak menebak 0 dan tidak mengganti dengan kalimat tanpa angka).
- **Waktu** ditampilkan zona klinik lewat `formatDateTime` dan `clinicTimezone`; nomor pengirim lewat `formatPhone` (simpan `62…`, tampil `0…` dikelompokkan 4-4-sisa; [01-auth-account](../01-auth-account/spec.md) memiliki aturan nomor HP).

### B. Rancangan disetujui

`SettingsSection` dipakai ulang untuk seksi baru (seksi kuota, masa simpan, dan Kontak bantuan memakainya). Komponen layar WhatsApp baru: [12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md) §3.

## 4. Teks UI khusus domain

Teks baku umum (tombol, galat umum, kolom cari, paginasi, pemilih tanggal) ada di [design/05-ux-writing.md](../../design/05-ux-writing.md). Tidak ada halaman domain ini yang memakai pemilih tanggal (daftar teks persetujuan dan tabel pengiriman hanya memakai kolom cari); teks baku pemilih tanggal dan daftar halaman yang memakainya ada di berkas itu `[VERIFIKASI saat berkas design ditulis: nama bagian teks pemilih tanggal]`.

### A. Keadaan sekarang

**Pengaturan sistem: kuota per cabang** (`session-quota-*.tsx`; `lang/id/system-settings.php`)

| Elemen | Teks |
|---|---|
| Judul halaman, `h1`, breadcrumb | Pengaturan sistem (tanpa paragraf di bawah `h1`) |
| Judul seksi | Kuota per cabang |
| Deskripsi seksi | Kuota awal terisi otomatis di form sesi, jadwal praktik, dan onboarding. Batas maksimal adalah kuota terbesar untuk satu sesi. Mengubah nilai tidak mengubah sesi dan jadwal yang sudah ada. |
| Kolom tabel | Cabang / Kuota awal / Batas maksimal / Aksi (hanya pembaca layar) |
| Keterangan di bawah nama cabang | Diubah {nama}, {d MMM yyyy, HH.mm} / Belum pernah diubah |
| Tombol baris | Ubah (`aria-label` "Ubah kuota {cabang}") |
| Tombol di atas tabel (Superadmin) | Terapkan ke semua cabang |
| Tabel kosong | Belum ada cabang. |
| Judul dialog | Ubah kuota {cabang} / Terapkan kuota ke semua cabang |
| Deskripsi dialog terapkan | Kuota awal dan batas maksimal semua cabang diganti dengan nilai ini. Sesi dan jadwal yang sudah ada tidak berubah. |
| Label field | Kuota awal / Batas maksimal |
| Bantuan field | Terisi otomatis di form sesi dan jadwal baru. Tidak boleh melebihi batas maksimal. / Kuota terbesar untuk satu sesi. |
| Tombol dialog | Simpan kuota / Terapkan ke semua cabang; Kembali |
| Toast sukses | Kuota {cabang} disimpan. / Kuota semua cabang disimpan. |
| Galat | Isi kuota awal. / Kuota awal harus berupa bilangan bulat. / Kuota awal minimal 1. / Kuota awal tidak boleh melebihi batas maksimal. / Isi batas maksimal. / Batas maksimal harus berupa bilangan bulat. / Batas maksimal minimal 1. / Batas maksimal paling besar 65535. |

**Isian Kuota di form petugas** (sheet Buat sesi manual, Ubah sesi, Tambah/Ubah jadwal, dan sheet jadwal onboarding; komponen `QuotaCapacityField`, `components/schedules/quota-capacity-field.tsx`; kontrak [03-schedule-sessions](../03-schedule-sessions/ui.md), D-626): terisi kuota awal cabang pilihan dan berganti saat cabang diganti; atribut `max` = batas maksimal cabang; bantuan "Maksimal {n} pasien per sesi di cabang ini." (`#{id}-max-help`); sheet Ubah sesi menambah "{n} pendaftar memakai kuota." (`#capacity-hint`). `aria-describedby`: galat, bantuan pendaftar, lalu bantuan batas maksimal. Galat server: "Kuota maksimal {n} pasien per sesi di cabang ini."

**Pengaturan sistem: masa simpan catatan aktivitas** (`audit-retention-section.tsx`, `audit-retention-shorten-dialog.tsx`; `lang/id/system-settings.php`)

| Elemen | Teks |
|---|---|
| Judul seksi | Masa simpan catatan aktivitas |
| Deskripsi seksi | Catatan aktivitas yang lebih lama dari masa simpannya dihapus setiap hari pukul 03.00. Empat kelompok disimpan selamanya dan tidak dapat diubah. |
| Label kelompok | dari server apa adanya (label sekarang: `lang/id/audit-log.php:32-47`; daftar dan urutan di [10-reports-audit/spec.md](../10-reports-audit/spec.md) §6.1; aturan terkunci dan bawaan di berkas itu §4.4) |
| Kelompok terkunci | Selamanya + badge netral Terkunci |
| Pilihan | 1 tahun, 2 tahun, 3 tahun, 5 tahun, 10 tahun, Selamanya (tanpa angka bebas) |
| Nama aksesibel pilihan | Masa simpan {label kelompok} |
| Judul dialog | Perpendek masa simpan {label kelompok}? |
| Isi dialog, ada catatan yang terdampak | Sekitar {n} catatan yang lebih lama dari {pilihan} akan dihapus pada pembersihan berikutnya pukul 03.00 dan tidak bisa dikembalikan. Sebelum jam itu, Anda masih dapat mengembalikan pengaturan ini. |
| Isi dialog, tidak ada catatan yang terdampak | Tidak ada catatan yang saat ini lebih lama dari {pilihan}. Catatan yang melewati batas baru akan dihapus pada pembersihan harian pukul 03.00 dan tidak bisa dikembalikan. |
| Tombol dialog | Kembali (outline); Perpendek masa simpan (destruktif) |
| Toast sukses (dari server) | Masa simpan {label kelompok} disimpan. |
| Galat | pesan server apa adanya ([backend.md](backend.md) §7.A): di bawah baris kelompok (memperpanjang) atau alert danger di dalam dialog (memperpendek) |

Angka {n} berformat id-ID (`1.234`) dan `tabular-nums`; {pilihan} ditulis "3 tahun". Dua kalimat isi dialog dipertahankan karena kalimat kedua adalah jalan keluar bagi pengguna ([design/05-ux-writing.md](../../design/05-ux-writing.md) §2; alasan di [spec.md](spec.md) §7). Istilah di layar "catatan aktivitas", sedangkan menu tetap "Audit log".

**Pengaturan sistem: seksi Kontak bantuan** (`help-contact-section.tsx`; `lang/id/system-settings.php`, `lang/id/contact-phone.php`, `lang/id/validation.php`)

| Elemen | Teks |
|---|---|
| Judul seksi | Kontak bantuan |
| Deskripsi seksi | Nomor yang dapat dihubungi pasien bila kode OTP gagal dikirim. Sebelum diisi, pasien diminta menghubungi petugas klinik. |
| Label dan bantuan nomor | Nomor bantuan klinik. Sebaiknya bukan nomor WhatsApp yang dipakai sistem. Contoh: 0751 123456. |
| Label dan bantuan jam | Jam layanan (opsional). Contoh: Senin–Sabtu, 08.00–16.00 WIB. |
| Tombol | Simpan |
| Toast sukses | Pengaturan berhasil disimpan. |
| Galat | Isi nomor bantuan klinik. / Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka. / Nomor bantuan klinik maksimal 30 karakter. / Jam layanan maksimal 100 karakter. |

**Teks persetujuan: daftar** (`index.tsx`, `consent-text-table.tsx`)

| Elemen | Teks |
|---|---|
| Judul halaman, `h1`, breadcrumb | Teks persetujuan |
| Tombol utama | Buat versi baru |
| Paragraf penjelas | Hanya satu versi yang aktif. Versi yang sudah tersimpan tidak dapat diubah; perubahan disimpan sebagai versi baru. |
| Cari | label "Cari teks persetujuan", placeholder "Judul atau nomor versi" |
| Kepala kolom | Versi, Judul, Dibuat, Diterbitkan, Status, Aksi (hanya untuk pembaca layar) |
| Sel versi | Versi {n} |
| Sel belum terbit | — (abu) |
| Label ponsel | Dibuat: , Diterbitkan: |
| Badge | Aktif, Nonaktif |
| Tombol baris | Buka (nama aksesibel "Buka versi {n}") |
| Daftar kosong | Belum ada versi teks persetujuan. |
| Tidak ada hasil cari | Tidak ada versi yang cocok. Periksa kata kunci. |
| Label paginasi | Halaman daftar versi teks persetujuan |

**Teks persetujuan: detail dan editor** (`show.tsx`, `consent-text-editor.tsx`, `consent-text-preview.tsx`; `lang/id/consent-texts.php`)

| Elemen | Teks |
|---|---|
| Judul halaman dan `h1` | Teks persetujuan versi {n} |
| Breadcrumb | Beranda › Teks persetujuan › Versi {n} |
| Meta | Dibuat {tanggal jam} · Diterbitkan {tanggal jam} (bagian kedua hanya bila ada) |
| Alert info editor | Versi yang sudah tersimpan tidak dapat diubah. Perubahan di bawah disimpan sebagai versi baru dan berlaku setelah Anda mengaktifkannya. |
| Label | Judul; Isi teks |
| Bantuan format | Format sederhana: pisahkan paragraf dengan baris kosong, awali baris dengan 1. untuk daftar bernomor, dan tulis **tebal** dengan dua tanda bintang. |
| Tombol utama | Simpan sebagai versi baru |
| Alasan tombol nonaktif | Ubah judul atau isi untuk menyimpan versi baru. |
| Tombol outline | Aktifkan |
| Alasan Aktifkan nonaktif | Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan hanya versi yang sudah tersimpan. |
| Pratinjau: judul bagian | Pratinjau |
| Pratinjau: keterangan | Tampilan untuk pasien. Berubah saat Anda mengetik. |
| Pratinjau: meta | Versi baru |
| Pratinjau: judul kosong | Judul belum diisi |
| Pratinjau: isi kosong | Isi teks belum diisi. |
| Galat jenis | Jenis persetujuan tidak dikenal. |

**Dialog Aktifkan** (`consent-text-activate.tsx:56-94`; `lang/id/consent-texts.php`)

| Keadaan | Judul dialog | Deskripsi dialog | Toast sukses |
|---|---|---|---|
| Versi belum pernah diterbitkan | Aktifkan versi {n} teks persetujuan? | Semua pengguna akan diminta menyetujui ulang. Anda juga akan diminta menyetujui ulang segera setelah ini. | Versi {n} teks persetujuan diaktifkan. Semua pengguna akan diminta menyetujui ulang. |
| Versi pernah diterbitkan (rollback) | Aktifkan versi {n} teks persetujuan? | Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya. | Versi {n} teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya. |

Tombol dialog: "Kembali" (outline) dan "Aktifkan versi {n}". Toast setelah simpan: "Versi {n} teks persetujuan berhasil disimpan. Aktifkan agar berlaku." Kalimat dialog memuat "Anda juga akan diminta menyetujui ulang" karena pelaku langsung diarahkan ke halaman persetujuan oleh gerbang, sehingga toast tidak terlihat (`consent-text-activate.tsx:47-48`).

**Isi draf teks persetujuan versi 1** (`database/seeders/ConsentTextSeeder.php:16-29`; teks yang aktif di semua lingkungan, tujuh butir; penanda `[alamat klinik]` dan `[nomor kontak klinik]` belum diganti). Judul: "Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi".

> **Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi**
>
> Dengan membuat akun dan mencentang persetujuan ini, saya menyatakan bahwa:
>
> 1. **Data yang diberikan.** Saya memberikan data pribadi saya, dan data anggota keluarga yang saya daftarkan melalui akun ini, secara sukarela kepada Poli Gigi Klinik Dr. Edrizal Anis ("Klinik"). Data tersebut dapat meliputi nama, nomor HP, data identitas (seperti NIK, tanggal lahir, jenis kelamin, alamat), data pendaftaran dan antrean, serta data kesehatan gigi dan mulut yang dicatat oleh tenaga medis.
> 2. **Tujuan penggunaan.** Data digunakan untuk: (a) pendaftaran, penjadwalan, dan antrean; (b) pelayanan pemeriksaan dan perawatan gigi; (c) pencatatan rekam medis; (d) tindak lanjut dan jadwal kontrol; (e) pemulihan akun melalui kode OTP WhatsApp; dan (f) laporan operasional internal Klinik.
> 3. **Perlindungan dan akses.** Data disimpan secara aman dan hanya dapat diakses oleh dokter dan petugas Klinik yang berwenang sesuai tugasnya. Klinik tidak menjual data saya dan tidak memberikannya kepada pihak lain, kecuali diwajibkan oleh peraturan perundang-undangan.
> 4. **Anggota keluarga.** Jika saya mendaftarkan anggota keluarga, saya menyatakan berwenang melakukannya (sebagai orang tua/wali atau telah mendapat izin dari yang bersangkutan) dan memahami bahwa informasi pendaftaran dan ringkasan pemeriksaan mereka akan tampil di akun saya. Anggota keluarga dapat meminta dipindahkan ke akun sendiri melalui petugas Klinik.
> 5. **Hak saya.** Saya berhak mengakses, memperbaiki, dan meminta informasi atas data saya, serta menarik persetujuan ini, sesuai ketentuan hukum yang berlaku. Penarikan persetujuan tidak menghapus rekam medis yang wajib disimpan Klinik menurut peraturan.
> 6. **Perubahan.** Klinik dapat memperbarui pemberitahuan ini. Jika ada perubahan, saya akan diminta membaca dan menyetujui versi terbaru.
> 7. **Kontak.** Pertanyaan atau permintaan terkait data pribadi dapat disampaikan kepada petugas Klinik di [alamat klinik] atau [nomor kontak klinik].

Teks ini adalah draf sampai teks resmi ditetapkan ([OQ-18](../../09-open-items.md#oq-18), lihat [09-open-items.md](../../09-open-items.md)); mengganti teks versi 1 adalah syarat sebelum data nyata ([spec.md](spec.md) §4.A.4). Nama klinik di teks ini tertulis tetap dan tidak mengikuti `APP_NAME`.

**WhatsApp: kartu status** (`whatsapp-status-card.tsx`; `lang/id/whatsapp.php`)

| Elemen | Teks |
|---|---|
| Judul halaman, `h1`, breadcrumb | WhatsApp |
| Judul kartu | Status koneksi |
| Ringkasan | Sehat / Bermasalah; baris "Alasan: {Terputus / Perlu pairing / Layanan tidak dapat dihubungi}" |
| Badge koneksi | Terhubung / Terputus / Perlu pairing (label dari server) |
| Waktu periksa | Diperiksa pada {tanggal jam zona klinik} |
| Tombol | Muat ulang (ghost); Pairing ulang (outline, tulisan merah) |
| Blok akun | Nomor pengirim; Nama akun; nilai tak diketahui: tidak diketahui |
| Keterangan gagal 24 jam | "Tidak ada pengiriman OTP gagal dalam 24 jam terakhir." atau "{n} pengiriman OTP gagal dalam 24 jam terakhir · terakhir {tanggal jam}" |
| Alert layanan (danger) | judul "Status tidak dapat diperiksa"; isi = pesan server apa adanya ([backend.md](backend.md) §7) |
| Alert terputus (warning) | WhatsApp klinik terputus. Layanan mencoba menyambung kembali secara otomatis. Bila tetap terputus, gunakan Pairing ulang. |
| QR belum ada | Kode QR belum tersedia. Tunggu beberapa detik, lalu muat ulang halaman. |
| Blok QR: judul | Pindai kode QR |
| Blok QR: teks alternatif gambar | Kode QR untuk menautkan WhatsApp klinik |
| Blok QR: langkah (sumber: panduan resmi WhatsApp `https://faq.whatsapp.com/1317564962315842/`) | 1. Buka WhatsApp di ponsel klinik. 2. Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut. 3. Ketuk Tautkan perangkat. 4. Arahkan ponsel ke kode QR ini untuk memindainya. |
| Blok QR: catatan | Kode QR berganti secara berkala. Bila gagal dipindai, muat ulang halaman ini. |

**WhatsApp: tabel pengiriman** (`whatsapp-delivery-table.tsx`)

| Elemen | Teks |
|---|---|
| Judul kartu | Pengiriman terakhir |
| Keterangan | Pengiriman kode OTP, terbaru lebih dulu. |
| Cari | label "Cari pengiriman", placeholder "Status atau kode galat" |
| Kepala kolom | Waktu, Nomor tujuan, Percobaan, Status, Kode galat |
| Sel percobaan | ke-{n} (ponsel: "Percobaan ke-{n}") |
| Label status | Dalam antrean, Sedang dikirim, Diterima layanan WhatsApp, Gagal, WhatsApp terputus (dari server; tanpa kata "Terkirim" atau "Sampai") |
| Sel kode galat kosong | — |
| Kosong | Belum ada pengiriman kode OTP. |
| Tidak ada hasil cari | Tidak ada pengiriman yang cocok. Periksa kata kunci. |
| Label paginasi | Halaman daftar pengiriman OTP |

**WhatsApp: dialog dan toast Pairing ulang** (`whatsapp-pairing-reset-dialog.tsx`; `lang/id/whatsapp.php:4-6`)

| Elemen | Teks |
|---|---|
| Judul dialog | Paksa pairing ulang? |
| Deskripsi | Tautan WhatsApp klinik saat ini akan diputus dan kode OTP tidak bisa dikirim sampai kode QR baru dipindai. Pasien yang lupa password akan diarahkan menghubungi asisten klinik. |
| Tombol | Kembali (outline); Paksa pairing ulang (destruktif) |
| Toast sukses | Pairing ulang dimulai. Pindai kode QR baru dengan WhatsApp klinik. |
| Toast peringatan | Pairing ulang dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel klinik, lalu pindai kode QR baru. |
| Toast galat | Pairing ulang gagal dimulai. Periksa status layanan lalu coba lagi. |

Kalimat dialog sekarang menyebut "asisten klinik" (`resources/js/components/admin/whatsapp-pairing-reset-dialog.tsx:61-64`).

**Label menu:** Pengaturan sistem, Teks persetujuan, WhatsApp (`nav-items.ts:196,213,222`).

### B. Rancangan disetujui

Teks yang sudah disetujui; teks lain `[VERIFIKASI saat tiket]`.

| Elemen | Teks |
|---|---|
| Teks gagal OTP di Lupa sandi dan verifikasi (dimiliki [01-auth-account](../01-auth-account/ui.md)) | Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: <nomor>. Bila nomor bantuan kosong: Hubungi petugas klinik. |
| Baris tambahan | Pengiriman WhatsApp (bawaan 1 tahun) |

## 5. Keadaan (memuat/kosong/galat)

**A. Keadaan sekarang**

| Layar | Memuat | Kosong | Galat |
|---|---|---|---|
| Pengaturan sistem | Tombol simpan dialog kuota dan tombol Simpan seksi Kontak bantuan menampilkan spinner dan nonaktif selama proses; seksi masa simpan: semua `Select` nonaktif selama permintaan berjalan, dan tombol konfirmasi dialog menampilkan spinner | Kuota: "Belum ada cabang." (cabang tanpa baris tampil dengan bawaan). Kontak bantuan belum diisi: field kosong dan tanpa pesan. Masa simpan: selalu 16 baris | Kuota: galat `initial_capacity` dan `max_capacity` di bawah isiannya di dalam dialog. Kontak bantuan: galat di bawah isian yang bersangkutan. Toast sukses "Kuota {cabang} disimpan." atau "Kuota semua cabang disimpan." setelah simpan kuota dan "Pengaturan berhasil disimpan." setelah simpan Kontak bantuan. Masa simpan: galat server di bawah baris kelompok dengan `aria-invalid` dan `aria-describedby` (memperpanjang) atau alert danger di dalam dialog (memperpendek); toast sukses dari server |
| Daftar teks persetujuan | Tabel dimuat dari server per halaman (paginasi dan cari memuat ulang halaman) | Kalimat "Belum ada versi teks persetujuan." dalam satu baris yang menjangkau semua kolom; judul semua kolom dan tabel tetap tampil; tombol "Buat versi baru" tidak tampil | "Tidak ada versi yang cocok. Periksa kata kunci." saat pencarian kosong; galat `q` di kolom cari |
| Detail versi | Tombol Simpan dan konfirmasi menampilkan spinner selama proses | Tidak berlaku | Galat `title`, `body` di bawah field dengan fokus ke galat pertama; galat jenis sebagai alert danger; galat aktivasi sebagai alert di dalam dialog |
| WhatsApp: kartu status | Muat ulang membaca ulang halaman; tidak ada polling dan tidak ada indikator langsung | Terputus: alert warning; Perlu pairing tanpa QR: "Kode QR belum tersedia…" | Layanan tidak terjangkau: alert danger "Status tidak dapat diperiksa" berisi pesan server, tanpa badge, tanpa QR, tanpa Pairing ulang, Muat ulang tetap; QR gagal diambil: badge tetap tampil bersama alert galat |
| WhatsApp: tabel pengiriman | Spinner pada tombol konfirmasi dialog selama pairing ulang | "Belum ada pengiriman kode OTP." dalam satu baris yang menjangkau lima kolom | "Tidak ada pengiriman yang cocok. Periksa kata kunci." |

Hasil aksi Pairing ulang selalu berupa toast dari server (sukses, peringatan, galat); masalah layanan sesudahnya tampil di tempat lewat alert pada halaman status ([backend.md](backend.md) §7). Status dibaca sebagai teks: ringkasan Sehat/Bermasalah tidak berada di live region.

**B. Rancangan disetujui:** keadaan layar baris Pengiriman WhatsApp `[VERIFIKASI saat tiket]`; galat validasi mengikuti pola di atas.

## 6. Responsif (390/768/1440)

**A. Keadaan sekarang.** Semua halaman diuji di 390, 768, dan 1440 px: tanpa scroll horizontal, tepat satu `h1` terlihat (≥1024 px di isi halaman, di bawahnya di top bar), kontrol memenuhi tinggi sentuh: **≥44 px di bawah 768 px, ≥40 px dari 768 px** (tombol dan field; tombol aksi baris tabel ≥32 px dari 768 px), lihat [tests.md](tests.md) §2.

| Layar | 390 px | 768 px | 1440 px |
|---|---|---|---|
| Pengaturan sistem (tiga seksi; Admin cabang satu seksi) | label di atas, panel di bawahnya; tombol Simpan dan "Terapkan ke semua cabang" selebar penuh; tabel kuota menjadi kartu dan dialog muat tanpa scroll horizontal; seksi masa simpan: label kelompok di atas dan `Select` selebar baris (44 px) | label kiri, panel kanan; tombol Simpan dan "Terapkan ke semua cabang" rata kanan; tabel kuota menjadi kartu bila panel lebih sempit dari 35rem dan tabel penuh bila lebih lebar, dengan tombol Ubah 32 px dan judul kolom angka satu baris; seksi masa simpan: label kelompok di kiri dan `Select` 192 px (40 px) di kanan | sama dengan 768 px |
| Daftar teks persetujuan | tombol "Buat versi baru" selebar lembar (`390 − 2×(inset 8 + padding lembar 16)` ≈ 342 px); tabel menjadi kartu tiga baris, tinggi baris ≥64 px, kepala tabel tersembunyi dari tampilan | tabel enam kolom; tombol rata kanan | sama dengan 768 px |
| Detail versi | editor lalu pratinjau bertumpuk; tombol Simpan dan Aktifkan selebar lembar; dialog muat dalam layar tanpa teks terpotong | bertumpuk | dua kolom mulai 1280 px (dicek di 1280 dan 1440), puncak kedua kolom sejajar |
| WhatsApp | kartu bertumpuk; QR dan langkah bertumpuk; tabel pengiriman menjadi kartu tiga baris; tombol Muat ulang dan Pairing ulang ≥44 px | QR dan langkah berdampingan; tabel pengiriman penuh | sama dengan 768 px |

Isi gambar QR selalu 256 px di semua lebar (padding putih 16 px dan border di luar itu). Pratinjau teks persetujuan selebar maksimal 440 px, dan ukuran huruf field Isi teks 16 px. Tabel pengiriman: kepala tabel tampil hanya mulai 768 px. Kontras teks ringkasan Sehat dan Bermasalah terhadap kartu putih ≥4,5:1 ([design/06-accessibility.md](../../design/06-accessibility.md)).

**B. Rancangan disetujui:** layar baru (baris Pengiriman WhatsApp) mengikuti aturan ukuran sentuh dan tanpa scroll horizontal yang sama di tiga lebar; susunan rinci `[VERIFIKASI saat tiket]`.
