# Komponen — kartu, alert, dan badge

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana kartu, lembar konten, kartu info, kartu angka, daftar label–nilai, alert inline, badge status beserta peta tone status, pil perhatian, dan indikator kesegaran data dibangun dan dipakai; apa tokennya, teksnya, dan aksesibilitasnya. |
| Sumber kebenaran | `resources/js/components/ui/card.tsx`, `alert.tsx`, `badge.tsx`; `components/live/freshness-indicator.tsx`; `components/appointments/appointment-info-cards.tsx`; `components/patients/patient-info-list.tsx`; `components/sessions/session-options.ts`; `components/delegations/delegation-options.ts`; `components/delegations/delegations-layout.tsx`; `components/assistants/assistant-options.ts`; `components/change-requests/change-request-options.ts`; `components/follow-ups/follow-up.ts`; `components/admin/whatsapp-number-table.tsx`; `components/admin/whatsapp-delivery-table.tsx`; `components/booking/booking-summary-sheet.tsx`; `resources/js/layouts/app/app-sidebar-layout.tsx`; `pages/staff/dashboard.tsx`; `pages/staff/reports/index.tsx`; `pages/staff/queue/show.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md), [01-buttons-forms.md](01-buttons-forms.md), [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md), [05-overlays-feedback.md](05-overlays-feedback.md), [../02-design-tokens.md](../02-design-tokens.md), [../03-layout-navigation.md](../03-layout-navigation.md), [../05-ux-writing.md](../05-ux-writing.md), [../06-accessibility.md](../06-accessibility.md), [../../02-architecture.md](../../02-architecture.md) |

Warna, radius, bayangan, dan ukuran huruf disebut dengan nama token; nilainya ada di [../02-design-tokens.md](../02-design-tokens.md) dan tidak disalin ke sini. Kelas Tailwind dikutip apa adanya dari kode beserta path:baris.

Kerangka tiap komponen: Kapan dipakai / tidak · Anatomi · Varian & semua keadaan · Token · Teks · Aksesibilitas · Path kode · Test penjaga. Bagian yang tidak berlaku ditulis "Tidak ada."

## 1. Card (kartu dasar)

**Kapan dipakai / tidak.** Setiap wadah seksi yang berdiri sendiri memakai `Card`; tidak ada kartu buatan dengan `div` bertepi. Kartu tidak bersarang di dalam kartu. Satu lembar halaman penuh memakai lembar konten (§2), bukan Card.

**Anatomi.** `Card` dengan bagian opsional `CardHeader`, `CardTitle`, `CardDescription`, `CardContent`, `CardFooter` (`ui/card.tsx:5–62`). Bawaan `Card`: `flex flex-col gap-4 rounded-2xl border p-4 shadow-none md:p-5` berlatar `card` (`card.tsx:9–11`). Bagian-bagian memberi `px-6` sendiri (`card.tsx:22,52,62`).

**Varian dan keadaan.** Varian dibuat lewat `className` pada `Card`, bukan varian kit: `border-0 bg-muted` (kartu angka, catatan internal: `visits/medical-record-card.tsx:37`), `bg-brand-pink-soft` (sorotan). Kartu yang menjadi landmark memakai `role="region"` dan `aria-labelledby` ke judulnya. Kartu tidak punya keadaan hover/fokus sendiri; bila seluruh kartu adalah tautan, tautan di dalamnya yang memegang fokus.

**Token.** `card`, `card-foreground`, `border`, `muted`, `brand-pink-soft`; radius kartu; tanpa bayangan. Lihat [../02-design-tokens.md](../02-design-tokens.md) dan [../02-design-tokens-ukuran.md](../02-design-tokens-ukuran.md) §7.3 Radius.

**Teks.** Judul kartu 16 px tebal (`CardTitle` `font-semibold`); keterangan abu (`CardDescription` `text-muted-foreground text-sm`, `card.tsx:42`). Teks per halaman dimiliki halaman itu.

**Aksesibilitas.** Judul kartu memakai heading yang sesuai urutan halaman; kartu landmark berlabel. Tidak mengandalkan warna latar untuk arti.

**Path kode.** `components/ui/card.tsx`.

**Test penjaga.** `components/ui/card.test.tsx` (radius, padding, tanpa bayangan); `lib/kit-adoption-jalur-a.test.tsx` dan `lib/kit-adoption-jalur-f2a.test.tsx` (berkas yang dipindai memakai `Card`, bukan `div` bertepi buatan).

## 2. Lembar konten

Lembar konten dimiliki [../03-layout-navigation.md](../03-layout-navigation.md) §2.3 Lembar konten (kelas, radius, padding, `data-test="content-sheet"`); berkas ini tidak mengulangnya. Card tidak menggantikan lembar (§1).

## 3. Alert inline

**Kapan dipakai / tidak.** Pesan yang harus tetap terlihat di halaman dan berkaitan dengan bagian halaman itu: penjelasan aturan, peringatan yang tidak memblokir, masalah yang memblokir aksi. Alert diletakkan di dekat sumber masalahnya, bukan sebagai banner di puncak halaman, kecuali masalahnya tingkat halaman (data tidak segar, §9). Hasil aksi sesaat (tersimpan, terkirim) memakai toast ([05-overlays-feedback.md](05-overlays-feedback.md) §7), bukan Alert. Galat satu kolom memakai InputError ([01-buttons-forms.md](01-buttons-forms.md) §5).

**Anatomi.** Kotak `grid` dua kolom: ikon 16 px (`aria-hidden`) di kiri, lalu `AlertTitle` (tebal) dan `AlertDescription` di kolom kanan (`ui/alert.tsx:9,52,58–85`). Tepi 1 px `rounded-lg`, padding `px-4 py-3`, teks `text-sm`.

**Varian dan keadaan.**

| Varian | Latar / teks / tepi | Ikon | `role` |
|---|---|---|---|
| `info` (bawaan) | `info-soft` / `info-foreground` / `info-border` (`alert.tsx:13`) | `Info` | `status` |
| `success` | `success-soft` / `success-foreground` / `success-border` (`:14–15`) | `CircleCheck` | `status` |
| `warning` | `warning-soft` / `warning-foreground` / `warning-border` (`:16–17`) | `TriangleAlert` | `status` |
| `danger` | `danger-soft` / `danger-foreground` / `danger-border` (`:18`) | `CircleAlert` | `alert` |

Hanya `danger` diumumkan segera (`role="alert"`); yang lain `role="status"` (`alert.tsx:48`). Alert tidak punya keadaan interaktif; tombol atau tautan di dalamnya mengikuti [01-buttons-forms.md](01-buttons-forms.md) §1. Contoh pemakaian peringatan percobaan terlalu banyak (throttle): `Alert variant="warning"` berisi pesan galat `throttle` dari server pada halaman keamanan akun (`pages/settings/security.tsx:82–88`).

**Isi.** Judul bila perlu, lalu satu kalimat yang menyebut apa yang terjadi dan apa yang bisa dilakukan pengguna. Daftar pilihan atau tombol boleh ada di dalam `AlertDescription`.

**Token.** Keluarga status `info`, `success`, `warning`, `danger` dengan sufiks `-soft`, `-foreground`, `-border`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Pesan berbahasa Indonesia; pedoman kalimat, nada, dan pesan baku di [../05-ux-writing.md](../05-ux-writing.md).

**Aksesibilitas.** Arti tidak hanya warna: ada ikon dan teks. Hanya `danger` memakai `role="alert"` sehingga alert lain tidak menyela pembaca layar.

**Atribut penanda.** `data-slot="alert"` dan `data-variant` berisi varian yang dirender (`alert.tsx:45–46`).

**Path kode.** `components/ui/alert.tsx`.

**Test penjaga.** `components/ui/alert.test.tsx`.

## 4. Kartu info

**Kapan dipakai / tidak.** Menampilkan satu keterangan beserta ikonnya dalam deretan kartu setara: dokter, cabang, jadwal, pasien di halaman detail pendaftaran pasien (`appointments/appointment-info-cards.tsx`). Untuk deretan label–nilai yang panjang di panel, pakai daftar label–nilai (§6); untuk angka ringkasan, pakai kartu angka (§5).

**Anatomi.** `Card` berarah baris (`h-full flex-row items-start gap-3`): kotak ikon 40 px berlatar `muted` berisi ikon 20 px, lalu judul 16 px tebal (label) dan nilai `text-sm` berwarna `foreground` (`appointment-info-cards.tsx:71–83`). Susunan: daftar `ul` `grid gap-3 md:grid-cols-2 md:gap-4`, satu kolom di ponsel, dua kolom mulai 768 px; kartu yang sebaris sama tinggi (`h-full`) (`:68–72`). Urutan: Pasien, Dokter, Cabang, Jadwal; Jadwal = tanggal lengkap dan rentang jam dengan zona waktu cabang (`:28–64`).

**Varian dan keadaan.** Nilai yang menjadi data utama halaman berwarna `foreground`, bukan abu (`:79`); nilai yang hanya keterangan pendukung boleh `muted-foreground`. Satu varian.

**Token.** `card`, `muted`, `foreground`, `muted-foreground`. **Teks.** Label tertulis di kode (Pasien, Dokter, Cabang, Jadwal); format tanggal dan jam: [../05-ux-writing.md](../05-ux-writing.md). **Aksesibilitas.** Judul `h3` per kartu; ikon `aria-hidden`; nilai panjang membungkus (`break-words`).

**Path kode.** `components/appointments/appointment-info-cards.tsx`. **Test penjaga.** `lib/kit-adoption-jalur-a.test.tsx` (kartu memakai `Card`); test halaman detail pendaftaran pasien dimiliki [../../domains/04-booking/tests.md](../../domains/04-booking/tests.md).

## 5. Kartu angka

**Kapan dipakai / tidak.** Ringkasan beberapa angka di puncak halaman: dashboard petugas, laporan harian, antrean petugas. Jumlah kolom mengikuti jumlah item (empat angka = empat kolom di desktop dan dua kali dua di ponsel), bukan tiga kolom dengan satu yatim. Tanpa ikon berwarna, tanpa sparkline, tanpa persen hijau otomatis.

**Anatomi.** `Card` berlatar `muted` tanpa tepi. Dua gaya ada di kode saat ini:

| Tempat | Susunan | Kelas |
|---|---|---|
| Dashboard petugas (`pages/staff/dashboard.tsx:135–153`) | label di dalam cip putih (`rounded-lg bg-card px-2.5 py-1 text-xs font-semibold shadow-xs`) di kiri atas; angka rata kanan `text-3xl font-semibold tracking-tight tabular-nums`; `Card` `gap-3 border-0 bg-muted p-3 md:p-4` | grid `grid-cols-2 gap-3 md:grid-cols-4 md:gap-4` |
| Antrean petugas (`pages/staff/queue/show.tsx:606–621`) | label `text-sm text-muted-foreground` di atas angka `text-2xl font-bold tabular-nums`; `Card` `gap-0 border-0 bg-muted p-4` | grid `grid-cols-2 gap-3 md:grid-cols-4` |
| Laporan (`pages/staff/reports/index.tsx:229–271`) | sama dengan antrean petugas; `Card` memakai `max-md:last:odd:col-span-2` (`:257`) sehingga kartu ganjil terakhir melebar dua kolom di ponsel; angka diformat `toLocaleString('id-ID')` | tiga grup: "Pendaftaran" (lima kartu) `grid-cols-2 gap-3 md:gap-4` ditambah `md:grid-cols-5` (`:159–164,252`), "Pasien" (dua kartu) `grid-cols-2 gap-3 md:gap-4` (`:165–170,252`), dan "Waktu praktik" (empat kartu) `grid-cols-2 gap-3 md:gap-4` ditambah `md:grid-cols-4` di baris sendiri, sehingga di 390 px dua baris berisi dua kartu dan mulai 768 px satu baris (`:172–177,252`) |

Gaya angka (30 px/600 pada dashboard vs 24 px/700 pada laporan dan antrean) belum diseragamkan: [../../09-open-items.md](../../09-open-items.md#oq-126).

**Token.** `muted`, `card`, `muted-foreground`, `foreground`; angka memakai `tabular-nums`. **Teks.** Label tertulis di kode (dashboard: "Menunggu persetujuan", "Terdaftar hari ini", "Sedang menunggu", "Selesai hari ini", `dashboard.tsx:38–43`). **Aksesibilitas.** Label selalu terbaca teks, bukan hanya posisi; tiap angka punya `data-test` untuk test.

**Path kode.** Tiga halaman di atas. **Test penjaga.** Test halaman masing-masing (dashboard: `pages/staff/dashboard.test.tsx`).

## 6. Sumur label–nilai dan daftar label–nilai

### Sumur label–nilai

**Kapan dipakai / tidak.** Ringkasan singkat label–nilai di dalam sheet atau dialog (ringkasan pendaftaran). Untuk blok informasi pasien di panel profil pakai daftar label–nilai (bagian berikut); untuk deretan kartu setara pakai kartu info (§4).

**Anatomi.** `dl` `grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-lg bg-muted p-4 text-sm`; label `text-muted-foreground`, nilai `font-medium` (`booking/booking-summary-sheet.tsx:196–221`).

**Varian dan keadaan.** Satu tampilan, tanpa keadaan interaktif.

**Token.** `muted`, `muted-foreground`, `foreground`.

**Teks.** Label dan nilai per layar; nomor dan angka memakai `tabular-nums`. Isi per layar: [../../domains/04-booking/ui.md](../../domains/04-booking/ui.md).

**Aksesibilitas.** `dl`/`dt`/`dd` semantik.

**Path kode.** `components/booking/booking-summary-sheet.tsx`.

**Test penjaga.** `components/booking/booking-summary-sheet.test.tsx`; test domain: [../../domains/04-booking/tests.md](../../domains/04-booking/tests.md).

### Daftar label–nilai

**Kapan dipakai / tidak.** Blok informasi pasien di panel profil (`patients/patient-info-list.tsx`). Untuk ringkasan di sheet atau dialog pakai sumur label–nilai (bagian sebelumnya).

**Anatomi dan varian.** Setiap blok adalah `<section>` `space-y-3 p-4 md:p-5` dengan judul `h2` 16 px tebal dan `dl`; baris `flex items-start justify-between gap-4`; label (`dt`) `text-sm text-muted-foreground shrink-0`; nilai (`dd`) rata kanan `text-sm text-foreground`, `min-w-0 break-words` (`:31–57`). Nilai kosong tampil "—" (`:52`). NIK dan tanggal lahir `tabular-nums` (`:79,84`). Dua blok, "Identitas" (NIK, Tanggal lahir, Jenis kelamin) dan "Kontak & akun" (Nomor HP, Alamat, Akun keluarga); wadahnya `grid border-t md:grid-cols-2 xl:grid-cols-1` (`:70`). Blok tidak bisa dilipat (tanpa tombol dan tanpa `aria-expanded`). Panel profil, kartu ringkasan pasien, dan tab riwayat dimiliki domain pasien: [../../domains/06-clinical-records/ui.md](../../domains/06-clinical-records/ui.md) dan [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md); menu bagian pasien (breakpoint 1280 px) ada di `components/patients/patient-tabs.tsx:66–67,94–96`.

**Token.** `muted`, `muted-foreground`, `foreground`.

**Teks.** Judul blok "Identitas" dan "Kontak & akun", label baris, dan "—" untuk nilai kosong tertulis di kode (`patient-info-list.tsx:52,70`).

**Aksesibilitas.** `dl`/`dt`/`dd` semantik; judul blok heading.

**Path kode.** `components/patients/patient-info-list.tsx`.

**Test penjaga.** `components/patients/patient-info-list.test.tsx`.

## 7. Badge status

**Kapan dipakai / tidak.** Menampilkan status atau kategori pendek di baris tabel, kartu, dan header detail. Satu badge status per baris. Teks label selalu ada dan berasal dari server (`status_label`) atau teks tetap di kode; warna hanya pelengkap. Badge tidak dipakai untuk tombol atau tautan.

**Anatomi.** Pil `inline-flex h-6 items-center justify-center rounded-full border px-2 text-xs font-medium w-fit whitespace-nowrap gap-1`, ikon di dalam `size-3` (`ui/badge.tsx:8`): tinggi 24 px, teks tidak pernah terpotong.

**Varian dan keadaan.**

| `tone` | Latar / teks (`badge.tsx`) |
|---|---|
| `neutral` | `muted` / `neutral-foreground` (`:23`) |
| `info` | `info-soft` / `info-foreground` (`:24`) |
| `success` | `success-soft` / `success-foreground` (`:25`) |
| `warning` | `warning-soft` / `warning-foreground` (`:26`) |
| `danger` | `danger-soft` / `danger-foreground` (`:27`) |
| `brand` | `primary-soft` / `foreground` (`:28`) |
| `brand-solid` | `primary` / `primary-foreground` (`:29`); khusus "Sedang Diperiksa" |

Varian bawaan kit `default` (latar `primary`) tetap ada (`:12–13`). Varian `secondary`, `destructive`, dan `outline` kit saat ini masih ada di `badge.tsx:14–19` tetapi tidak dipakai: aturan disetujui bahwa varian kit yang tak terpakai dihapus berikut test khususnya; keadaan kode adalah ketiganya masih ada; belum diterapkan di kode; pekerjaan terpisah, lihat [../../09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah). Bila `tone` dipakai, varian bawaan dimatikan (`variant: null`) agar kelasnya tidak bercampur (`:58–62`). Fokus dan `aria-invalid` mengikuti pola kontrol ([01-buttons-forms.md](01-buttons-forms.md) §1).

**Atribut penanda.** `data-slot="badge"`; `data-tone` bila `tone` dipakai, selain itu `data-variant` (bawaan `default`; tidak ada bila `variant={null}`) (`badge.tsx:52–57`). Test membaca atribut ini, bukan kelas warna; warna yang ditimpa `className` pemakai tidak terbaca dari atribut.

**Penimpaan oleh pemakai.** Dua penimpaan warna yang disengaja, keduanya penanda "Baru" dengan latar `brand-pink-soft`: baris antrean baru di ringkasan pendaftaran memakai `tone="brand"` dengan `className="bg-brand-pink-soft"` (`booking/booking-summary-sheet.tsx:327–333`), dan kotak kalender asisten memakai varian bawaan dengan `className="shrink-0 border-transparent bg-brand-pink-soft text-foreground"` (`assistant-calendar/appointment-card.tsx:155–158`). Badge angka di panel notifikasi memakai `tone="neutral"` (`notifications/notification-bell.tsx:185–191`).

**Token.** Keluarga `info`, `success`, `warning`, `danger` (`-soft`, `-foreground`), `neutral-foreground`, `muted`, `primary`, `primary-soft`, `brand-pink-soft`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Label status berasal dari server; teks tetap seperti "Penuh", "Sedang berjalan", "Selesai", "Baru", "Terdampak" tertulis di kode pemakainya. Padanan istilah status ada di [../05-ux-writing.md](../05-ux-writing.md) dan istilah milik domain di `domains/<x>/spec.md`.

**Aksesibilitas.** Status = teks + warna; dua status yang bertone sama (`pending_approval` dan `late`, keduanya `warning`) dibedakan oleh teks. Kontras pasangan latar-teks tiap tone: [../06-accessibility.md](../06-accessibility.md).

**Path kode.** `components/ui/badge.tsx`. **Test penjaga.** `components/ui/badge.test.tsx`; `components/follow-ups/follow-up-status-badge.test.tsx`.

## 8. Peta tone status

Satu badge status memakai tone dari peta yang tertulis di kode; peta berikut adalah keadaan kode saat ini. Label di tabel adalah teks dari server (kecuali disebut lain); definisi istilah status ada di domain pemilik enum.

### 8.1 Status pendaftaran (`AppointmentStatus`)

Peta `APPOINTMENT_STATUS_TONE` di `components/sessions/session-options.ts:63–82` dan fungsi `appointmentStatusTone` (`:94–98`; status tak dikenal jatuh ke `neutral`):

| Nilai | Tone |
|---|---|
| `pending_approval` | `warning` |
| `rejected` | `danger` |
| `registered` | `info` |
| `waiting` | `brand` |
| `in_service` | `brand-solid` |
| `completed` | `success` |
| `late` | `warning` (aturan Terlambat: [../../domains/05-queue/spec.md](../../domains/05-queue/spec.md)) |
| `no_show` | `danger` |
| `cancelled` | `neutral` |

Garis kiri 4 px baris ringkasan pasien memakai peta pendamping `APPOINTMENT_TONE_BORDER` (`session-options.ts:85–92`): `warning` → `border-l-warning-solid`, `info` → `border-l-info-solid`, `brand` dan `brand-solid` → `border-l-primary`; tone lain memakai `border-l-input`.

**Peta khusus kalender.** Kotak janji temu di kalender asisten memakai peta sendiri `CALENDAR_STATUS_TONE` (`assistant-calendar/calendar-status.ts:60–70`): `registered` info, `waiting` warning, `in_service` brand, `late` danger, `completed` success, `no_show` neutral. Peta ini hanya untuk kalender; badge di halaman lain memakai peta bersama di atas. Rincian kotak kalender: [../../domains/08-assistant-calendar/ui-calendar-grid.md](../../domains/08-assistant-calendar/ui-calendar-grid.md).

### 8.2 Status lain

| Status | Nilai → tone | Sumber di kode |
|---|---|---|
| Sesi (`SessionState`) | `open` success · `closed` neutral · `cancelled` danger | `sessions/session-options.ts:53–60` |
| Kartu sesi (hitungan, bukan enum) | "Selesai" neutral · "Penuh" neutral · "Sedang berjalan" brand; prioritas: ditutup/dibatalkan (label server) > Selesai > Penuh > Sedang berjalan | `booking/session-card.tsx:45–71` |
| Penugasan asisten | `pending_configuration` warning · `active` success · `revoked` neutral | `assistants/assistant-options.ts:29–33` |
| Undangan asisten | `pending` warning · `accepted` success · `expired` neutral · `revoked` neutral | `assistants/assistant-options.ts:34–39` |
| Delegasi | `active` success · `expired` neutral · `revoked` neutral | `delegations/delegation-options.ts:28–35` |
| Permintaan delegasi | `pending` warning · `approved` success · `rejected` danger | `delegations/delegation-options.ts:84–92` |
| Permintaan perubahan medis | `pending` warning · `approved` success · `rejected` danger · `conflict` danger | `change-requests/change-request-options.ts:49–59` |
| Tindak lanjut | `scheduled` info · `completed` success · `cancelled` neutral | `follow-ups/follow-up.ts:45–49` |
| Koneksi WhatsApp | `connected` success · `disconnected` danger · `needs_pairing` warning · `not_configured` neutral | `admin/whatsapp-number-table.tsx:36–41` |
| Pengiriman WhatsApp | `queued` neutral · `attempted` info · `accepted_by_client` success · `failed` danger · `connection_disconnected` danger · “Tidak dikirim” (label server untuk `failed` yang ditutup karena jawaban tidak boleh) neutral | `admin/whatsapp-delivery-table.tsx:28–34`, `admin/whatsapp-message-columns.tsx` |
| Penanda daftar terdampak di sesi | “Terdampak” warning · “Tanpa akun” warning (penanda tindak lanjut petugas; dibedakan dari badge status di sebelahnya oleh teks) | `sessions/session-cells.tsx`, `sessions/affected-appointments.tsx` |
| Akun, aktif/nonaktif | aktif success · nonaktif neutral (pengguna, dokter, cabang, jenis kondisi gigi, tindakan, teks persetujuan) | `admin/user-cells.tsx:65`, `doctors/doctor-columns.tsx:94`, `branches/branch-columns.tsx:98`, `admin/tooth-condition-table.tsx:86`, `admin/treatment-table.tsx:84`, `admin/consent-text-table.tsx:90` |
| Peran pengguna, label bidang perubahan | `neutral` | `admin/user-cells.tsx:28`, `visits/request-change-dialog.tsx:104` |
| Sumber pendaftaran | bukan badge; teks kecil di baris kedua | [../../domains/04-booking/ui.md](../../domains/04-booking/ui.md) |

Enum, nilai, dan arti tiap status dimiliki domain masing-masing (`domains/<x>/spec.md` bagian Istilah & enum); tabel di atas hanya memetakan ke tone.

## 9. FreshnessIndicator (indikator kesegaran data)

**Kapan dipakai / tidak.** Pada setiap blok yang datanya di-poll: sisa kuota, nomor sedang dilayani, status pendaftaran, antrean petugas, kalender asisten. Tidak untuk data yang dimuat sekali. Hook polling, interval, dan aturan versi ada di [../../02-architecture.md](../../02-architecture.md) (bagian Polling); tidak diulang di sini.

**Anatomi.** `FreshnessIndicator` menerima `lastUpdatedAt` (ISO dari `usePolling`, `null` = belum ada data), `isStale`, `timeZone` (zona cabang sesi, atau `clinicTimezone` bila tanpa sesi), `onRetry` (biasanya `refresh` dari `usePolling`), `className`, `variant` (`default` atau `inline`) (`live/freshness-indicator.tsx:8–23`). Keadaan diturunkan dari props.

**Varian dan keadaan.**

| Keadaan | Tampilan |
|---|---|
| Segar (`data-state="fresh"`) | Titik `size-1.5` berwarna `success-solid` (`aria-hidden`) dan teks `text-xs text-muted-foreground tabular-nums` "Diperbarui {jam dengan detik}" (`:92–108`) |
| Basi (`data-state="stale"`) | `Alert variant="warning"` kecil (`py-2`): "Data belum diperbarui sejak {jam}. Periksa koneksi internet." dan tombol `ghost` `sm` "Muat ulang" (`h-11 md:h-8`); data lama tetap tampil di bloknya (`:49–77`) |
| Basi, belum pernah ada data | Alert yang sama dengan pesan "Data belum dapat dimuat. Periksa koneksi internet." (`:50–54`) |
| Memuat pertama (`data-state="loading"`) | Balok skeleton `h-4 w-32 bg-muted` dan teks tersembunyi "Memuat data"; akar `aria-busy="true"` (`:79–90`) |
| `variant="inline"` basi | Satu baris tanpa Alert dan tanpa mengubah tinggi: ikon peringatan, kalimat, dan tautan "Muat ulang"; khusus kalender asisten (`:38–47`; komponen `InlineStale` `:111`) |

Tidak boleh ada klaim "real-time" atau "langsung" saat data basi.

**Token.** `success-solid`, `muted-foreground`, `muted` (skeleton), keluarga `warning` (Alert). **Teks.** Kalimat tertulis di kode di atas; format jam "14.32.05" lewat `formatTimeWithSeconds` dan "14.31" lewat `formatTime` di `lib/format-date` (pemisah titik).

**Aksesibilitas.** Teks "Diperbarui …" sengaja bukan live region karena berubah tiap beberapa detik; Alert basi `role="status"` hanya diumumkan sekali saat muncul; tombol "Muat ulang" dapat dioperasikan keyboard dengan cincin fokus yang sama dengan tombol lain. Polling tidak memindahkan fokus atau posisi gulir.

**Letak di halaman.** Komponen tidak menentukan tempatnya; halaman menempatkannya di kaki atau kanan atas blok yang di-poll dan mengatur lebar lewat `className`. Pemakai: `appointments/queue-today-card.tsx`, `booking/live-session-card.tsx`, `assistant-calendar/calendar-toolbar.tsx`, `pages/staff/queue/show.tsx`. Keadaan galat memuat blok terpisah tidak dibuat untuk blok ter-poll; basi ditangani indikator ini saja.

**Path kode.** `components/live/freshness-indicator.tsx`. **Test penjaga.** `components/live/freshness-indicator.test.tsx`; polling: [../../06-testing.md](../../06-testing.md).

## 10. Pil perhatian

**Kapan dipakai / tidak.** Penanda angka kecil di dalam label tab untuk jumlah yang perlu ditindaklanjuti: pada halaman delegasi, tab "Delegasi" menghitung delegasi aktif yang berakhir dalam 24 jam dan tab "Permintaan" menghitung permintaan yang menunggu. Pil tidak ikut hasil pencarian dan tidak tampil bila angkanya 0. Aturan bisnis penghitungan dimiliki [../../domains/06-clinical-records/spec.md](../../domains/06-clinical-records/spec.md).

**Anatomi.** `TabCountPill`: `inline-flex h-5 min-w-5 items-center justify-center self-start rounded-full bg-destructive px-1.5 text-xs font-medium text-primary-foreground tabular-nums`, `aria-hidden` karena angkanya sudah ada di nama tab (`delegations/delegations-layout.tsx:58–68`). Pil berada di dalam pemicu tab, di kanan label dan naik ke sudut kanan atas (`self-start`), sehingga area klik dan cincin fokus ikut mencakup pil; label boleh bergeser saat pil muncul atau hilang.

**Varian dan keadaan.** Satu tampilan. **Token.** `destructive`, `primary-foreground`. **Teks.** Angka saja; arti dibawa nama tab dan nama aksesibel pemicu yang menambahkan jumlah serta teks keterangan bila angka > 0 (`aria-label` pemicu `delegations-layout.tsx:143–147`; `aria-label="Daftar delegasi"` pada `TabsList` `:133`). **Aksesibilitas.** Pil `aria-hidden`; nama aksesibel tab mengandung jumlah. Tab bergaris sendiri dimiliki [../03-layout-navigation-tab.md](../03-layout-navigation-tab.md) §Tab bergaris.

**Path kode.** `components/delegations/delegations-layout.tsx`.

**Test penjaga.** `pages/staff/delegations/index.test.tsx`; `tests/Browser/StaffDelegationsLayoutTest.php` (pil di dalam pemicu tab, ukuran, dan warna pada tiap lebar).

## Komponen terkait

- Tombol di dalam alert, kartu, dan badge: [01-buttons-forms.md](01-buttons-forms.md).
- Tabel dan daftar baris yang memuat badge status: [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md).
- Toast, dialog, sheet, lonceng: [05-overlays-feedback.md](05-overlays-feedback.md).

## Hal terbuka

- Gaya angka kartu angka (dashboard vs laporan dan antrean) dan evaluasi kontras teks pada titik gradien tombol: [../../09-open-items.md](../../09-open-items.md#oq-126).
- Penghapusan varian Badge `secondary`, `destructive`, `outline`: pekerjaan kode terpisah, [../../09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah).

## Keputusan & alasan

- D-61 — Alert kit memakai varian `info`/`success`/`warning`/`danger` (latar `-soft`, teks `-foreground`, tepi `-border`, `role="alert"` hanya untuk `danger`); varian `default`/`destructive` tidak dipakai karena tidak punya pemakai.
- D-139 — Badge berbentuk pil `rounded-full` setinggi 24 px, teks 12 px/500, `px-2`, `whitespace-nowrap`; sumber keputusan tidak menulis alasan selain menyamakan dengan pola yang sudah ada.
- D-404 — Jenis Badge dan Alert dibaca test dari `data-tone`/`data-variant`, bukan dari kelas warna, karena jenis hanya terlihat dari kelas warna sehingga test terpaksa membaca kelas yang dilarang aturan asersi kelas.
- D-422 — Varian Badge yang tak terpakai (`secondary`, `destructive`, `outline`) dihapus bersama test khususnya, varian bawaan `default` dipertahankan, agar kit hanya memuat yang dipakai.
- D-423 — Ukuran arbitrer kit digantikan padanan skala atau token bernama supaya semua ukuran berasal dari satu skala.
- D-473 — Ukuran atau bentuk yang belum diputuskan (gaya angka kartu angka, kontras gradien) dicatat sebagai butir terbuka, bukan ditebak.
