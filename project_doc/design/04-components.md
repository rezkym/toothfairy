# Design 04 — Komponen

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diselaraskan dengan hasil M12 (D-252..D-263) pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276] |
| Sumber | `[PNG]`, `[MP4]`, komponen shadcn/ui kit `[KIT]`, tasteskill *app screens* `[TASTE]`, `[PRD §11.5]`, `[DL-47]`, `[DL-48]`, `[D-252]`, `[D-255]`, `[D-261]`, `[D-263]`, kode `resources/js/components/ui/*` |
| Prinsip | Pakai komponen shadcn yang sudah ada di `resources/js/components/ui/` [KIT]; ubah **lewat token** (`02`), bukan dengan menulis ulang komponen. Komponen domain baru hanya bila dipakai ≥ 2 tempat atau logikanya khusus domain (YAGNI). |

Setiap komponen interaktif wajib punya state: **default, hover, fokus-keyboard, ditekan, nonaktif, memuat** (bila memicu request).

Aturan fokus berlaku untuk semua komponen:

- Fokus keyboard = cincin `--ring` 2px dengan jarak 2px (`focus-visible`).
  - Penerapan [D-114]: outline, bukan `box-shadow` — `focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring` (jarak transparan). Berlaku juga untuk tombol destructive dan field invalid; penanda error tetap border `--danger-solid` + pesan (§2.1).
- Fokus tidak boleh dihilangkan.

## 1. Tombol (`ui/button`)

| Varian | Tampilan | Kapan |
|---|---|---|
| `default` (utama) | Isi gradien `bg-primary-gradient` (titik tengah `--primary`), teks `--primary-foreground` 14px/500, bayangan `--shadow-primary`; hover `brightness-95`; tekan `brightness-90` | **Satu per layar/panel**: aksi yang paling mungkin dilakukan (Daftar, Setujui, Simpan) |
| `outline` (sekunder) | Latar `--card`, border `--input`, teks `--foreground`; hover `--accent` | Aksi alternatif (Batal, Daftar lagi, Ekspor) |
| `ghost` (tersier) | Tanpa latar, teks `--foreground`; hover `--accent` | Aksi kecil di baris/daftar (Lihat, Ubah) |
| `destructive` | Isi `--danger-solid`, teks `--primary-foreground` (putih) | Aksi merusak/menolak **di dalam dialog konfirmasi** (Batalkan pendaftaran, Tolak, Cabut). Di halaman biasa, pemicunya berupa `outline` bertuliskan merah `--danger-foreground` |
| `link` | Teks `--primary`, tanpa garis bawah; garis bawah saat hover | Tautan di dalam kalimat |

- **Ukuran:** default 40px (ponsel 44px), `sm` 32px hanya di dalam baris tabel desktop, `icon` 40×40 di desktop dan 44×44 di ponsel. Kelas: default `h-11 md:h-10`, `icon` `size-11 md:size-10`; `sm` (`h-8`) dan `lg` (`h-10`) tidak berubah. [bawaan kit 36px **diperbaiki** di `ui/button`: default (`h-11 md:h-10`, MT-T11.6-01, D-238 butir 3) dan `icon` (`size-11 md:size-10`, D-245 butir 2, dasar DESIGN.md aturan 10)]
- **Toggle / segmented (`ui/toggle`, dipakai lewat `ui/toggle-group`):** ukuran bawaan sama dengan tombol — 44px di ponsel, 40px mulai 768px; kelas `default` `h-11 px-2 min-w-11 md:h-10 md:min-w-10` (~~bawaan kit `h-9 min-w-9` 36px~~ diperbaiki D-251 butir 4, MT-T11.10-03, dasar D-238 butir 3/D-245); `sm` (`h-8`) dan `lg` (`h-10`) tidak berubah (pola Button), saat ini tanpa pemakai. Pemakai (dialog pindah akun pasien, saklar mode odontogram, filter laporan) sudah memasang `h-11 … md:h-10` sendiri dan tampilannya tidak berubah.
- **`CONTROL_SIZE` (`h-11 md:h-10`, `components/form-sheet.tsx`):** hanya untuk elemen yang **memerlukannya**. Pada `Button`/`Input` ukuran bawaan sudah sama persis, jadi pemasangannya berlebihan dan **dihapus** (D-251 butir 7, MT-T11.10-05: 148 pemakaian di 66 file; kelas akhir setara). Satu pemakai yang dipertahankan: `SelectTrigger` di strip tanggal booking (`components/booking/date-strip.tsx`), karena bawaan `SelectTrigger` memakai varian atribut (`data-[size=default]:h-11`) sehingga kelas akhirnya berbeda bila dihapus. Elemen non-`ui` atau ukuran lain yang butuh 44/40 memakai konstanta ini.
- **Radius:** `default` `rounded-xl` (12px); `sm` dan `lg` `rounded-md` (10px) (`02` §7.3).
- **Ikon:** 16px, jarak 8px ke teks. Panah "→" di tombol utama seperti PNG **hanya** untuk aksi yang berpindah halaman.
- **Memuat:** label tetap, ikon spinner 16px menggantikan ikon kiri, tombol nonaktif, lebar tidak berubah.
- **Nonaktif:**
  - `disabled:opacity-50` dan `disabled:pointer-events-none` (`ui/button`; latar `--muted` tidak dipakai, D-237 butir 6, lihat butir "Selaras kode" di bawah);
  - alasan nonaktif harus terlihat di dekatnya (alert/teks bantuan), seperti tombol "Book appointment" di MP4.
- **Tab pil** (navigasi tab ber-URL): pita `bg-tab-strip` `rounded-tab-strip`, daftar `gap-1 p-1.5`; item `h-11 md:h-10 rounded-full px-4 text-sm font-medium`; aktif `bg-tab-active text-primary-foreground shadow-tab`; tidak aktif `text-muted-foreground hover:bg-card hover:text-foreground`; cincin fokus D-114; bergulir horizontal di dalam pitanya. Pita tab ber-URL hanya diterapkan di `pages/staff/visits/show.tsx` (`components/odontogram/tooth-surface-picker.tsx`, segmented pemilih permukaan gigi yang bukan tab ber-URL, juga memakai `bg-tab-strip`). `[TERBUKA]` `components/patients/patient-tabs.tsx`, `components/change-requests/change-request-status-tabs.tsx`, dan `pages/staff/schedules/index.tsx` masih memakai item `h-10` tanpa pita dan tanpa `shadow-tab`; `components/visits-history/patient-history-tabs.tsx` memakai item `h-11 md:h-10` tanpa pita dan tanpa `shadow-tab`; usulan jalur A: satu komponen tab pil untuk kelima tempat (belum diputuskan). Segmented `ToggleGroup` di filter laporan dan dialog pindah akun memakai `bg-tab-active` untuk item aktif.
- **Selaras kode:** tombol nonaktif memakai `disabled:opacity-50` (bukan latar `--muted`, D-237 butir 6); `Input` dan `Select` `rounded-md` (10px). Tinggi tombol/isian: lihat butir Ukuran di atas (D-238 butir 3).
- Pengecualian: di `staff/reports/index` Ekspor adalah aksi utama (design/06, D-212).

## 2. Form

### 2.1 Field (`ui/input`, `ui/select`, `ui/textarea`, `ui/checkbox`, `ui/radio-group`, `ui/label`, `input-error` kit)

- **Label di atas field**, 14px/500 `--foreground`, jarak 8px. Placeholder **bukan** pengganti label.
- **Isian:**
  - latar putih, border `--input`, radius kontrol, tinggi 40px (ponsel 44px) — `ui/input` dan trigger `ui/select` ukuran default memakai `h-11 md:h-10` (bawaan kit 36px diperbaiki, MT-T11.6-01, D-238 butir 3; `Select` ukuran `sm` tetap `h-8`);
  - teks 16px (wajib 16px di ponsel [DL-52]), placeholder `--placeholder`.
- **Teks bantuan** (opsional) di bawah field: 14px `--muted-foreground`.
- **Error:**
  - border `--danger-solid`;
  - pesan di **bawah field** 14px `--danger-foreground` dengan ikon 16px;
  - field diberi `aria-invalid` dan `aria-describedby` ke pesan [PRD §11.5];
  - setelah submit gagal, fokus pindah ke field error pertama.
- **Wajib vs opsional:** tandai yang **opsional** dengan "(opsional)" di label. Field wajib tanpa tanda, karena kebanyakan field wajib. Contoh: identitas pasien tambahan bersifat opsional [PRD §9.4].
- **Nonaktif/hanya-baca:** latar `--muted`, teks `--foreground`.
- **Nomor HP:**
  - `inputmode="tel"`, `autocomplete="tel"`;
  - contoh format di teks bantuan ("Contoh: 0812 3456 7890");
  - normalisasi di server [DL-14];
  - nomor yang sudah tersimpan **ditampilkan** `0812 3456 7890` lewat `formatPhone`, termasuk di isian hanya-baca (`Input` `readOnly`) dan nilai awal isian ubah nomor; server tetap menyimpan `62…` [D-282];
  - isian hanya-baca "Nomor HP" di `settings/profile` diberi `className="bg-muted text-foreground"` pada `Input` itu saja (kelas token yang sama dengan latar `--muted` lain di proyek), agar tidak tampak seperti isian yang bisa diketik; jalur mengubah nomor = tombol "Ubah nomor HP" [D-283].
- **Password:** tombol tampil/sembunyikan berikon mata dengan `aria-label`; `Button` varian `ghost` ikon setinggi input (44px ponsel, 40px ≥768px), input `pr-11 md:pr-10` (T12.1-03).
- **OTP 6 digit:** satu input `inputmode="numeric"`, `autocomplete="one-time-code"`, huruf 24px `tabular-nums`, jarak huruf lebar. Bukan 6 kotak terpisah (lebih sederhana dan mendukung tempel).

### 2.2 Tata letak form

- Satu kolom. Di desktop, field pendek yang berpasangan boleh dua kolom (mis. jam mulai + jam selesai).
- Jarak antarfield 16px. Jarak dari judul/deskripsi ke field pertama 24px.
- Tombol aksi di bawah form, rata kanan di desktop (utama paling kanan), penuh lebar dan bertumpuk di ponsel (utama paling atas).
- **Satu model simpan per halaman**: satu tombol Simpan per form. Tidak dicampur dengan simpan-otomatis [TASTE §8.2].

## 3. Kartu

| Komponen | Asal | Spesifikasi | Dipakai untuk |
|---|---|---|---|
| **Kartu dasar** (`ui/card`) | PNG P5/P11 | Putih `--card`, border `--border`, radius 16 (`rounded-2xl`), `gap-4`, padding 20 (ponsel 16), **tanpa bayangan**. **Semua kartu wajib `Card`**; varian lewat `className` (`border-0 bg-muted`, `border-0 bg-brand-pink-soft`); `<section>` landmark = `<Card role="region" aria-labelledby>`; penjaga: `lib/kit-adoption-jalur-a.test.tsx` (A), `lib/kit-adoption-jalur-f2a.test.tsx` (F2a) | Wadah seksi (default `ui/card`: `flex flex-col gap-4 rounded-2xl border p-4 shadow-none md:p-5`, D-240, T12.1-03) |
| **Lembar konten** | PNG P5 | Putih `--card`, **tanpa border**, `shadow-sheet`; radius `rounded-3xl` (24px) di ponsel, `--radius-sheet` (28px) ≥768px; padding 16/24/32 (`02` §7.1); `data-test="content-sheet"` di `layouts/app/app-sidebar-layout.tsx` dan `layouts/patient/patient-mobile-layout.tsx` | Satu lembar per halaman, membungkus semua kartu (rincian tata letak: `03`) |
| **Kartu info** | PNG P11 | Kotak ikon netral 40px + judul 16px/600 + deskripsi 14px abu, satu baris; grid 2 kolom (desktop) / 1 kolom (ponsel); semua kartu dalam satu baris sama tinggi; dibuat dengan `Card` | Ringkasan identitas pasien, info sesi (dokter, cabang, jam), info cabang |
| **Kartu angka** | PNG P12 | `Card` `border-0 bg-muted`, padding 12 (≥768px 16), `gap-3`. Dashboard petugas (`pages/staff/dashboard.tsx`): label dalam **cip putih** (`rounded-lg bg-card px-2.5 py-1 text-xs font-semibold shadow-xs`) di kiri atas dan angka `text-3xl` 600 `tabular-nums` rata kanan; laporan dan antrean petugas: `Card` `gap-0 border-0 bg-muted p-4` dengan angka `text-2xl` 700 `tabular-nums`. **Tanpa** ikon berwarna, **tanpa** sparkline, **tanpa** persen hijau otomatis [TASTE §5]. `[TERBUKA]` dua gaya angka (30px/600 vs 24px/700) | Dashboard petugas (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai), laporan, antrean |
| **Sumur key-value** | MP4 detik 7 | Latar `--muted`, radius 10, baris 32–40px: ikon 16px + label abu di kiri, nilai `--foreground` di kanan | Ringkasan booking di sheet sukses, detail booking |

**Varian kartu data [Keputusan USER 11 Nov 2026, D-144]:** kartu info yang nilainya adalah **data utama** halaman (identitas pasien di `staff/patients/show`, info pendaftaran di `patient/appointments/show` dan `staff/appointments/show`) memakai nilai **14px berwarna teks utama `--foreground`**, bukan abu; judul tetap 16px/600. Dasar: DESIGN.md aturan emas 1 "keterbacaan menang". Kartu info yang nilainya hanya keterangan pendukung tetap memakai deskripsi abu seperti baris tabel di atas.

Aturan grid kartu:

- Jumlah kolom dipilih dari **jumlah item**: 4 angka = 4 kolom (desktop) / 2×2 (ponsel), bukan 3 kolom dengan satu yatim [TASTE §4.2].
- Kartu dalam satu baris punya tepi bawah yang sama.

## 4. Alert inline (`ui/alert`)

| Varian | Latar / teks / ikon | Pakai untuk |
|---|---|---|
| `info` | `--info-soft` / `--info-foreground` / ikon `info` | Penjelasan aturan (mis. "Aturan sementara: ubah jadwal paling lambat 60 menit sebelum sesi" [DL-45]) |
| `success` | `--success-soft` / `--success-foreground` / `circle-check` | Konfirmasi yang harus tetap terlihat di halaman (jarang; umumnya pakai toast) |
| `warning` | `--warning-soft` / `--warning-foreground` / `triangle-alert` | Perlu perhatian, tidak memblokir (pendaftaran menunggu untuk sesi hari ini [PRD BOOK-17], data belum segar) |
| `danger` | `--danger-soft` / `--danger-foreground` / `circle-alert` | Memblokir aksi: kuota penuh, sudah terdaftar, sesi ditutup |

- Struktur:
  - border 1px `-border` sewarna, radius 12 (`rounded-lg`), padding 12–16;
  - judul 14px/600 + satu kalimat 14px yang menyebut **apa yang terjadi dan apa yang bisa dilakukan**;
  - opsional: tombol/daftar pilihan di dalamnya (seperti "Open times that fit" di MP4).
- Alert ditempatkan **di dekat sumber masalah**. Bukan banner di atas halaman, kecuali masalah tingkat halaman (koneksi polling gagal).
- Alert danger memakai `role="alert"`; lainnya `role="status"`.

## 5. Badge status (`ui/badge` + tone dari `APPOINTMENT_STATUS_TONE`, `components/sessions/session-options.ts`)

Spesifikasi umum [TASTE §7.6]:

- *Pill* 24px, teks 12px/500, padding 8–10px, `white-space: nowrap` (tidak pernah terpotong).
- Opsional titik 6px berwarna `-solid` di kiri teks.
- **Teks label selalu ada** dan berasal dari server (`status_label`) [06-code-style C2]. Warna hanya pelengkap [PRD §11.5].
- Satu badge status per baris.

**Nada** (`tone`):

| Tone | Latar / teks |
|---|---|
| `neutral` | `--muted` / `--neutral-foreground` |
| `info` | `--info-soft` / `--info-foreground` |
| `success` | `--success-soft` / `--success-foreground` |
| `warning` | `--warning-soft` / `--warning-foreground` |
| `danger` | `--danger-soft` / `--danger-foreground` |
| `brand` | `--primary-soft` / `--foreground` |
| `brand-solid` | `--primary` / putih — **khusus "Sedang Diperiksa"**, karena hanya satu pasien per sesi [DL-36], sehingga tidak menjadi deretan blok tebal |

### 5.1 `AppointmentStatus` (11-glossary §5.1)

| Nilai | Label | Tone | Alasan |
|---|---|---|---|
| `pending_approval` | Menunggu Persetujuan | `warning` | Perlu tindakan petugas |
| `rejected` | Ditolak | `danger` | Hasil negatif yang harus dibaca pasien |
| `registered` | Terdaftar | `info` | Pasti, belum datang |
| `waiting` | Menunggu | `brand` | Sudah check-in |
| `in_service` | Sedang Diperiksa | `brand-solid` | Satu-satunya yang sedang dilayani |
| `completed` | Selesai | `success` | |
| `late` | Terlambat | `warning` | Perlu perhatian; bersama label "Rekomendasi: Tidak Hadir" untuk petugas [PRD Q44] |
| `no_show` | Tidak Hadir | `danger` | |
| `cancelled` | Dibatalkan | `neutral` | Selesai tanpa perlu tindakan |

`pending_approval` dan `late` sama-sama `warning`; keduanya dibedakan oleh **teks**.

### 5.2 Status lain (11-glossary §5.3–5.4)

| Enum | Nilai → tone |
|---|---|
| `SessionState` | `open` → success · `closed` → neutral · `cancelled` → danger. Tambahan hitungan (bukan enum): "Penuh" → neutral, "Sedang berjalan" → brand, "Selesai" → neutral |
| `AccountStatus` | `active` → success · `inactive` → neutral |
| `InviteStatus` | `pending` → warning · `accepted` → success · `expired` → neutral · `revoked` → neutral |
| `AssignmentStatus` | `pending_configuration` → warning · `active` → success · `revoked` → neutral |
| `DelegationStatus` | `active` → success · `revoked` → neutral · kedaluwarsa (dihitung dari `valid_until`) → neutral |
| `ChangeRequestStatus` | `pending` → warning · `approved` → success · `rejected` → danger · `conflict` → danger |
| `DelegationRequestStatus` | `pending` → warning · `approved` → success · `rejected` → danger [D-32, D-36] |
| `FollowUpStatus` | `scheduled` → info · `completed` → success · `cancelled` → neutral |
| `OtpStatus` | Tidak ditampilkan ke pengguna akhir; di audit log: `pending` → warning · `verified` → info · `used` → neutral · `expired` → neutral · `locked` → danger |
| `WhatsappConnectionState` (status koneksi di `admin/whatsapp`) | `connected` (Terhubung) → success · `disconnected` (Terputus) → danger · `needs_pairing` (Perlu pairing) → warning [D-36] |
| `WhatsappDeliveryState` | `queued` (Dalam antrean) → neutral · `attempted` (Sedang dikirim) → info · `accepted_by_client` (Diterima layanan WhatsApp) → success · `failed` (Gagal) → danger · `connection_disconnected` (WhatsApp terputus) → danger [D-20] |
| `AppointmentSource` | Bukan badge status: teks kecil "Online" / "Langsung (petugas)" di baris kedua |

## 6. Indikator kesegaran data (`components/live/freshness-indicator`) [PRD §11.5, LIVE-06, D-157]

Dipakai pada setiap blok yang di-poll: sisa kuota, nomor sedang dilayani, status booking, antrean petugas. Kondisinya mengikuti `isStale` dan `lastUpdatedAt` dari hook polling (`03-system-design.md` §7).

| Keadaan | Tampilan |
|---|---|
| Segar | Teks 12px `--muted-foreground` `tabular-nums`: "Diperbarui 14.32.05" + titik 6px `--success-solid` (dekoratif, `aria-hidden`) |
| Basi (gagal ≥ 2 kali, data > 3× interval, atau sesi berakhir) | Alert `warning` kecil di dalam blok: "Data belum diperbarui sejak 14.31. Periksa koneksi internet." + tombol ghost "Muat ulang". Angka lama tetap tampil (tidak dikosongkan) |
| Basi, belum pernah ada data (`lastUpdatedAt` null) | Alert `warning` yang sama: "Data belum dapat dimuat. Periksa koneksi internet." + "Muat ulang" |
| Memuat pertama | Balok skeleton `--muted` setinggi teks 12px (`h-4`, tanpa lompat layout) + teks tersembunyi "Memuat data"; akar `aria-busy="true"` (skeleton blok = §10, urusan halaman) |

Tidak boleh ada klaim "real-time/langsung" bila data basi.

**Props** (`FreshnessIndicatorProps`): `lastUpdatedAt: string | null` (ISO dari `usePolling`), `isStale: boolean`, `timeZone: string` (wajib dari halaman: `branch_timezone` sesi yang tampil di blok itu; halaman tanpa sesi memakai shared prop `clinicTimezone`, D-73), `onRetry: () => void` (biasanya `refresh` dari `usePolling`), `className?`. Keadaan **diturunkan** dari props (tanpa prop `isLoading`): `lastUpdatedAt === null` dan tidak basi = memuat pertama. Jam diformat lewat `formatTimeWithSeconds` ("14.32.05") dan `formatTime` ("14.31") di `lib/format-date.ts`, titik sebagai pemisah (design/07 §3), tanpa singkatan zona. Atribut uji: `data-test="freshness-indicator"` dengan `data-state="loading|fresh|stale"`, titik `data-test="freshness-dot"`.

**Tata letak:** komponen tidak menentukan tempatnya; halaman menempatkannya di kaki/kanan atas blok yang di-poll (MT-T5.5-02) dan mengatur lebar lewat `className`. Alert basi memenuhi lebar tempatnya (`py-2`, isi `flex-wrap`); tombol "Muat ulang" `h-11` di ponsel, `h-8` di ≥768px (target sentuh §1).

**Aksesibilitas** (design/07 §5): teks "Diperbarui …" **bukan** live region (berubah tiap 2 dtk). Alert basi memakai `role="status"` bawaan `ui/alert` (polite) sehingga diumumkan **sekali** saat muncul, bukan tiap poll; teks "sejak HH.mm" tidak berubah selama basi. Tombol "Muat ulang" dapat dioperasikan keyboard dengan cincin fokus D-114. Polling tidak memindah fokus atau scroll.

Skeleton memakai `ui/skeleton` dengan `className="bg-muted"` (bawaan kit `bg-primary/10` tidak sesuai §10; `ui/skeleton.tsx` tidak diubah).

**Letak di halaman [D-158, MT-T5.5-02]:** antrean petugas = satu baris di atas tabel (indikator kiri, "Atur urutan" kanan; ponsel bertumpuk); kartu "Antrean hari ini" pasien = kaki kartu; booking = tepat di bawah kartu sesi terpilih, di luar tombol kartu; jadwal publik = kaki tiap kartu. Keadaan "Galat memuat blok" §10 tidak dibuat terpisah untuk blok ter-poll: basi ditangani indikator ini saja agar pesan tidak ganda.

## 7. Tabel (`ui/table`) dan daftar baris

### 7.1 Tabel (`ui/table`) [D-255]

- **Komponen bersama:** `Table`, `TableHeader`, `TableBody`, `TableRow`, `TableHead`, `TableCell` (`components/ui/table.tsx`). Satu varian responsif: **ponsel (<768px) = daftar baris dua baris** (grid `grid-cols-[minmax(0,1fr)_auto]`, tinggi min 64px, header `sr-only`), **mulai 768px = tabel biasa**. Salinan konstanta `CELL`/`HEAD`/`ROW` di tiap halaman sudah dihapus; penempatan sel di grid ponsel (`col-start-*`, `row-start-*`, `col-span-*`) dan kolom grid khusus ditulis pemanggil lewat `className`.
- **Bingkai [D-273]:** `Table` membungkus `<table>` dengan `div[data-slot="table-frame"]` (`rounded-lg border border-table-border overflow-x-auto`; `data-test`, semantik, dan `className` tetap di `<table>`). Satu sumber gaya untuk semua tabel aplikasi; tanpa garis tegak antar kolom. Bingkai adalah **kontainer gulir sendiri**, bukan `overflow-hidden` (kolom pertama menempel di `reports/report-table` tetap bekerja, D-210 a, `03` §6): halaman tidak pernah bergulir horizontal, dan tabel yang lebih lebar dari bingkainya bergulir di dalam bingkai (test lebar memeriksa `scrollWidth <= clientWidth` pada bingkai, bukan hanya halaman). `ReportTable` tidak lagi memasang pembungkus `overflow-x-auto` sendiri (T13.10 tahap 2, jalur K2): bingkai `ui/table` adalah satu-satunya kontainer gulir, dan sel judul kolom pertama yang menempel memakai `bg-card md:bg-muted` agar menyatu dengan latar judul.
- **Cincin fokus tidak boleh terpotong bingkai:** bingkai memotong pada tepi dalamnya, jadi isi interaktif menjaga jarak ≥ 4px (outline 2px + offset 2px, D-114): ponsel baris `px-2` (8px), mulai 768px sel `px-2` dan **kolom pertama `md:first:pl-3` (12px)** karena tombol urut judul memakai `-ml-2`; baris judul `h-10` berisi tombol `h-8` (pas 4px). Kolom pilih `md:pr-0` agar tabel padat 768px (Persetujuan, Antrean) tetap muat bingkai.
- **Header:**
  - `TableHead` 14px/500 `--muted-foreground`, huruf biasa, `scope="col"`, tinggi 40px;
  - **latar halus `--muted` dan garis bawah `--table-border`** mulai 768px [D-273] (di ponsel judul `sr-only`);
  - **tidak menempel (sticky)**: header ikut tergulir bersama halaman; header menempel belum diterapkan di tabel mana pun dan offset terhadap top bar belum terdokumentasi `[TERBUKA]` (usulan jalur D: tiket baru bila diinginkan).
- **Baris:**
  - sel 48px di ≥768px (`md:h-12`), teks 14px, padding sel `md:px-2 lg:px-3`;
  - pemisah `--table-border` 1px [D-273, menggantikan `--rule`]; baris terakhir tanpa garis (bingkai menutup); ponsel: baris `px-2`;
  - **tanpa zebra**;
  - hover `--accent`;
  - `TableRow variant="head"` untuk baris kepala; `interactive` = `cursor-pointer` untuk baris yang bisa dibuka (klik baris hanya pelengkap mouse; keyboard lewat `Button`/tautan di dalam baris, mis. nama di baris = `RowOpenButton` varian `link`, 44px di ponsel).
- **Kolom:**
  - Kolom identitas (nama pasien) paling lebar dan tidak pernah terpotong lebih dulu.
  - Angka **rata kanan** `tabular-nums`.
  - Tanggal ditulis lengkap dalam zona cabang (`07-ux-writing-accessibility.md` §3).
- **Isi sel:** hanya identitas dan angka kunci yang berwarna `--foreground`; sisanya abu. Nilai kosong = "—" abu. Sel berisi teks panjang memakai `ExpandableText` (§7.6).
- **Aksi baris:**
  - satu aksi yang paling sering → tombol `ghost`/`outline` `sm` di kolom paling kanan dengan posisi tetap;
  - aksi lain → menu titik tiga.

  Tidak ada deretan 4 tombol per baris.
- **Daftar penuh:** urutan blok dari atas: kolom cari (§7.5) → total ("32 pendaftaran", teks milik halaman, 14px `--muted-foreground` `tabular-nums`) → tabel (tanpa data: judul tetap + satu baris kalimat) → `Pagination` (§7.4). Pola ini dikemas `AdminListSection` untuk halaman admin (§7.7).
- **Tanpa data / tanpa hasil [D-273]:** tabel **tidak hilang**: judul kolom tetap tampil (≥768px; di ponsel `sr-only`) dan satu baris isi `TableEmpty` berisi pesan halaman; tanpa kata kunci = kalimat "Belum ada …"; dengan kata kunci = kalimat "tidak ada yang cocok" (teks per halaman: `07` §2a). `TableEmpty` (`ui/table`, props `columnCount`, isi bebas): `TableRow variant="empty"` (`block md:table-row`, tanpa hover) + sel `colSpan={columnCount}` dan `col-span-full` (menjangkau seluruh grid ponsel), `px-3 py-8 text-center text-muted-foreground`, `data-slot="table-empty"`. Halaman memberi `<p data-test="…-empty">` tanpa kelas tampilan (diurus sel). Tabel `ui/table` tanpa `DataTable` memasang `TableEmpty` sendiri di `TableBody` dan menerima kalimat kosong lewat prop `emptyState` (wajib): **Pengguna, Cabang, Dokter, Teks persetujuan, WhatsApp (pengiriman terakhir), Kondisi gigi, Jadwal rutin, dan tabel laporan** [T13.10 tahap 2, jalur K2]; jumlah kolom = jumlah `TableHead` (konstanta bernama di tiap berkas; Jadwal rutin +1 bila kolom Dokter tampil). Pengecualian satu-satunya: `ReportTable` tetap ber-layout tabel di ponsel (baris `table-row`, bukan `block`), sehingga baris kosongnya memakai `TableRow variant="empty"` + `TableCell colSpan` dengan `data-slot="table-empty"` yang sama, bukan `TableEmpty`. **[TERBUKA, usulan K2]** di <768px sel `TableEmpty` berupa `table-cell` di dalam baris `block` sehingga menyusut sesuai isi (anonymous table): pesan pendek tampil sedikit bergeser dari tengah (terukur 7px untuk "Tidak ada versi yang cocok. Periksa kata kunci." di 390px); `max-md:block` pada sel `TableEmpty` menjadikannya selebar baris (terukur 0px). Belum dikodekan karena `ui/table` milik jalur K1/orchestrator.
- **Daftar baris pengecualian jadwal** (`components/schedules/exception-list`, §7.2) bukan tabel: kalimat kosongnya (`exception-empty`) tetap kalimat biasa.
- **Ringkasan di dashboard:** maks 5 baris + link "Lihat semua" di header kartu, tanpa paginasi [TASTE §7.8] — **hanya bila halaman tujuan "Lihat semua" ada** di `design/06`. Pengecualian: "Pendaftaran mendatang" di Beranda pasien menampilkan semua baris tanpa link, karena tidak ada halaman daftar pendaftaran pasien [D-36].
- Checkbox per baris: hanya pada tabel dengan aksi massal, yaitu Persetujuan dan Antrean [D-271 (4), mengembalikan butir "hanya bila ada aksi massal" yang sempat digantikan D-265]; Pasien, Permintaan perubahan, Sesi, Asisten, Undangan, Delegasi, dan Audit log tanpa checkbox (`selectable: false`); tabel `ui/table` lain juga tanpa checkbox (§7.1a).

### 7.1a Data Table (`components/data-table`) [D-265]

Dipakai delapan halaman: `staff/queue`, `staff/approvals`, `staff/patients`, `staff/change-requests`, `staff/sessions`, `staff/assistants`, `staff/delegations`, `admin/audit-log`. Dibangun di atas `@tanstack/react-table` v9 (headless) dan `ui/table`; tabel lain tetap `ui/table` langsung [TERBUKA OQ-48]. **TanStack hanya `rowSortingFeature` (manual) dan `rowSelectionFeature`**; tanpa fitur paginasi, filter, atau pemilih kolom TanStack [D-265, D-268 butir 5]. Satu test penjaga (`lib/data-table-adoption.test.tsx`) memastikan delapan halaman itu memakai `DataTable`, bukan `<Table*>`/`<table>`, `SearchField`, atau `Pagination` buatan sendiri.

- **Server-driven:** data, urutan, dan halaman datang dari server. Urut dan cari mengubah query string lewat `router.get` (`preserveState`, `preserveScroll`); `page` daftar itu kembali ke 1; filter lain (`q`, `date`, `doctor_id`, kunci daftar lain) terbawa. Keadaan urut dibaca dari URL yang sedang berlaku. Paginasi memakai `ui/pagination` (§7.4) dan tautan server; fitur paginasi TanStack tidak dipakai.
- **Bagian:** `useDataTable` (hook; `getRowId`, `getRowLabel`, `selectable: false` mematikan kolom pilih), `DataTable` (tabel, ringkasan pilihan, paginasi lewat prop `pagination={{ label, testId? }}`, slot `emptyState`, prop `showSortSelect` bawaan `true`), `DataTableToolbar` (membungkus `SearchField`, dipasang sekali per halaman; antrean tidak memasangnya; `url` toolbar membawa query tetap halaman, mis. `status` di permintaan perubahan; `pageKeys` = semua kunci halaman paginator yang dibuang saat cari), kunci query per daftar (`page`, `sort`, `direction` bawaan; halaman multi-daftar memberi nama sendiri `<daftar>_page`, `<daftar>_sort`, `<daftar>_direction`, mis. `assistants_*`, `invites_*`). Pagination mandiri `ui/pagination` hanya dipakai halaman yang memegang **dua** `DataTable` dengan satu paginator (`staff/approvals`: kedua `useDataTable` tanpa paginator, `showSortSelect={priority.length === 0}` pada tabel kedua agar "Urutkan menurut" di ponsel tampil sekali) [D-265, jalur C].
- **Kolom:** didefinisikan sekali (module scope) dengan `createDataTableColumnHelper`. `id` kolom yang dapat diurutkan = kunci whitelist `ListSort` di server; hanya kolom ber-`enableSorting: true` yang dapat diurutkan; `header` kolom itu wajib teks. `meta`: `cell` (kelas `<td>` termasuk penempatan grid ponsel `col-start-*`, `row-start-*`), `head` (kelas `<th>`; mis. pembungkus judul urut pada tabel padat di 768px: `[&_button]:h-auto [&_button]:whitespace-normal`, jalur E), `testId` (sufiks `data-test` sel), `hideHeader` (judul kolom Aksi hanya untuk pembaca layar). Sel panjang memakai `ExpandableText` di definisi kolom. `dataTableFeatures` tidak punya `tableMeta`, sehingga penangan aksi dan keadaan halaman dibaca sel lewat context kecil per tabel (antrean, persetujuan, sesi, asisten, delegasi; hook melempar di luar provider). Halaman dengan kolom bersyarat (mis. Kunjungan terakhir bagi yang boleh membaca klinis, `staff/patients`) memegang dua susunan kolom berreferensi tetap di module scope dan memilih salah satunya per render. Tab status (`staff/change-requests`) tetap tautan; pindah tab mereset urut, cari, dan halaman.
- **Urut kolom (desktop/tablet ≥768px):** judul kolom yang dapat diurutkan berupa `Button` ghost `sm` berikon (`ChevronsUpDown` belum diurutkan, `ArrowUp` menaik, `ArrowDown` menurun) dengan `aria-label` "Urutkan {judul}"; `aria-sort` (`ascending`/`descending`/`none`) ada pada `<th>`. Siklus: menaik → menurun → urutan bawaan halaman.
- **Urut kolom (ponsel <768px):** `<thead>` `sr-only`, sehingga tombol judul disembunyikan (tombol tak terlihat yang dapat difokus melanggar WCAG 2.4.7) dan diganti `Select` berlabel "Urutkan menurut" di atas daftar, berisi "Urutan bawaan" dan tiap kolom yang dapat diurutkan, "{judul}, menaik" dan "{judul}, menurun". Select tidak tampil bila tidak ada kolom yang dapat diurutkan.
- **Pilih baris:** hanya Persetujuan dan Antrean memakai kolom pilih; enam halaman lain (Pasien, Permintaan perubahan, Sesi, Asisten, Delegasi, Audit log) memanggil `useDataTable` dengan `selectable: false` (tanpa kolom pilih, tanpa `getRowLabel`, tanpa ringkasan "n dari m baris dipilih", baris memakai grid bawaan `ui/table`) [D-271 (4)]. Untuk tabel dengan kolom pilih: kolom pertama (desktop) berisi `Checkbox`; header = "Pilih semua baris di halaman ini"; tiap baris "Pilih {nama}". Di ponsel menjadi kolom grid tambahan di kanan (baris `grid-cols-[minmax(0,1fr)_auto_auto]`, sel `max-md:-col-start-2`), sehingga `col-start-1`/`col-start-2` milik halaman tidak bergeser; halaman dengan grid sendiri menambah satu kolom `auto` lewat `rowProps.className`. Area sentuh 44px di ponsel dan 40px mulai md (kotak visual tetap kecil); klik pada area itu tidak membuka baris yang `interactive`. Ringkasan "n dari m baris dipilih" (m = baris halaman ini; 14px `--muted-foreground` `tabular-nums`, tanpa live region agar polling tidak mengganggu [D-158]) di bawah tabel, di atas paginasi. Pilihan adalah keadaan tampilan: terikat id baris sehingga bertahan saat data diperbarui (polling) dan di-reset saat URL berubah (pindah halaman, urut, cari). `useDataTable().select` juga memberi `ids` (id baris terpilih yang masih ada di data, urutan baris) dan `clear()` (mengosongkan pilihan) untuk aksi massal [D-271]; `DataTable` sendiri tidak berubah. `selectable: false` mematikan kolom dan ringkasannya. Kolom pilih memakan 56px (64px di ≥1024px) lebar tabel di tablet (No. RM dan jam sesi di Persetujuan boleh patah baris di lebar sedang, ≥900px tetap satu baris [D-270 butir 3]); lebar 768/1024px selebihnya `[TERBUKA OQ-51]`. Aksi untuk kotak centang hanya dua, di Persetujuan dan Antrean (bullet "Bilah aksi pilihan" di bawah) [D-271; menjawab OQ-48b, OQ-50].
- **Bilah aksi pilihan [D-271]** (`components/appointments/selected-appointments-{bar,dialog,text}`; dipakai `approval-selected-actions` dan `components/queue/queue-selected-actions`; hanya `staff/approvals` "Setujui yang dipilih" dan `staff/queue` "Tandai tidak hadir"). **Bilah:** `Card` `role="region"` `aria-label` "Aksi untuk baris yang dipilih" (`data-test="selected-appointments-bar"`), **tidak dirender bila tidak ada baris terpilih**; isi "{n} dipilih" (14px/500 `tabular-nums`) + tombol aksi (`ui/button`, tinggi kontrol bawaan kit: 44px ponsel, 40px mulai md); ponsel: teks dan tombol bertumpuk penuh lebar, ≥768px satu baris (teks kiri, tombol kanan). Bukan live region (polling antrean tidak boleh memicu pengumuman, D-158). Letak: Persetujuan di atas kedua tabel, di bawah total ("n pendaftaran"), **satu bilah yang menghitung gabungan pilihan kedua tabel** (pilihan tetap terpisah per tabel; `useApprovalTable` dipanggil halaman, tabel prioritas lebih dulu); Antrean di atas tabel, memakai pilihan satu-satunya tabel. Tombol "Setujui yang dipilih" = utama (`default`); "Tandai tidak hadir" = `outline` dengan teks `text-danger-foreground` (pemicu aksi merusak di halaman biasa, §1). **Semua id terpilih dikirim**; backend melewati dan melaporkan baris yang tidak memenuhi syarat (tombol tidak dinonaktifkan menurut status baris, karena data layar bisa basi). **Dialog konfirmasi** (§8.1; `ui/dialog`): judul menyebut jumlah ("Setujui 5 pendaftaran?" / "Tandai 5 pasien tidak hadir?"), satu kalimat akibat, tombol "Kembali" (fokus awal) dan aksi ("Setujui" `default`; "Tandai Tidak Hadir" `destructive`). Daftar id **disalin saat dialog dibuka** sehingga polling atau pilihan baru tidak menggeser isinya. Saat memproses tombol aksi `disabled` + `Spinner`; galat validasi tampil sebagai `Alert` danger di dalam dialog (tanpa toast ganda, §9.4). Sukses: dialog menutup, pilihan di-reset (`clear()` kedua tabel di Persetujuan), toast ringkasan dari flash server (§9.3; `success` bila semua diproses, `warning` bila ada yang dilewati), `preserveScroll`. **Fokus setelah dialog menutup:** pemicu bila masih ada (dialog dibatalkan), selain itu Persetujuan → paragraf total (`approval-count`, `tabIndex=-1`), Antrean → kotak "Pilih semua baris di halaman ini" (pemicu sudah hilang karena bilah tidak dirender lagi). Teks: `design/07` §2c.
- **Keadaan kosong [D-273, menggantikan D-265 "slot menggantikan tabel dan paginasi"; menjawab OQ-52]:** `DataTable` selalu merender tabel; tanpa baris, `emptyState` (milik halaman, teks per halaman: `07` §2a) tampil di dalam `TableEmpty` dengan `columnCount` = kolom + kolom pilih. Tombol urut di judul kolom tetap ada; "Urutkan menurut" (ponsel) dan ringkasan "n dari m baris dipilih" tidak dirender; kotak "Pilih semua baris di halaman ini" tetap ada tetapi nonaktif dan tidak tercentang (kolom sejajar). Paginasi dirender seperti biasa.
- **Tanpa elemen native:** hanya `ui/table`, `ui/button`, `ui/checkbox`, `ui/select`, `ui/label`, `ui/pagination`, `search-field`; ikon `lucide-react`; semua teks Data Table di satu berkas (`data-table-text.ts`).
- **Sel dan tombol di dalam baris:** nama pasien yang membuka detail = `RowOpenButton` (§7.1); pada permintaan perubahan dan audit log tombol itu tidak punya `onClick` sendiri: klik atau Enter naik ke `onClick` baris sehingga mouse dan keyboard satu jalur; kotak pilih dan catatan `ExpandableText` menghentikan klik. `RowOpenButton` memakai `md:h-auto`: ukuran bawaan kit memberi `md:h-10` yang tidak ditimpa `h-auto` tanpa awalan, sehingga nama yang patah baris di 768px keluar dari kotak tombol dan menimpa baris di bawahnya [jalur C, MT-T13.3-04]. Tautan nama pasien di `staff/patients` (`Button asChild` berisi `Link`) memakai area klik yang sama: `min-h-11` di ponsel (44px) dan `md:min-h-6` mulai 768px (24px, WCAG 2.2 AA 2.5.8; sebelumnya 20px) [D-271 (5)]; tautan nama baris di ≥768px dikecualikan dari harapan 40px di `ControlSizeCleanupTest`. Chip "Field" (delegasi/permintaan) boleh membungkus teks panjang (`rounded-lg`, `whitespace-normal`) agar tabel 8 kolom muat di 768px [jalur E].
- **Teks UI baru (untuk `design/07` §2):** "Urutkan menurut", "Urutan bawaan", "Urutkan {judul}", "{judul}, menaik", "{judul}, menurun", "Pilih semua baris di halaman ini", "Pilih {nama}", "{n} dari {m} baris dipilih".

### 7.2 Daftar baris (PNG P13)

- Baris 64–72px:
  - kotak ikon netral 40px (atau avatar inisial);
  - jarak 12px;
  - judul 16px/600 + deskripsi 14px abu;
  - kanan: badge/nilai/aksi.
- Pemisah `--rule` dari tepi teks sampai tepi kanan.
- Dipakai untuk: lampiran, riwayat kunjungan, tindak lanjut, anggota keluarga, dan baris di panel notifikasi (§8.3).
- **Daftar baris yang berpaginasi dan bisa dicari [D-255, keputusan orchestrator jalur F1, user dapat mengubah menjadi tabel]:** tab Kunjungan/Lampiran/Kontrol di `staff/patients/show`, `patient/visits/index`, dan `patient/follow-ups/index` tetap daftar baris (baris punya avatar/switch/menu aksi) tetapi dibungkus `Card`, memakai `SearchField` (§7.5) dan `Pagination` (§7.4) bersama. `patient/family-members` tetap daftar baris tanpa paginasi/cari (jumlah anggota kecil).

### 7.3 Baris antrean (komponen domain `components/queue/queue-table`)

- **Bentuk [D-265]:** `QueueTable` memakai `DataTable` (§7.1a) **tanpa** urut kolom, cari, dan paginasi (urutan = `sort_order`, dibatasi per sesi; panel "Atur urutan" tetap). `getRowId` = id pendaftaran dan pilihan baris bertahan saat polling mengganti data; `getRowLabel` = nama pasien; keadaan kosong lewat slot `emptyState`. Kotak pilih berada di kolom depan (≥768px) atau kolom kanan (ponsel). Kolom di module scope; penangan aksi, `processing`, dan zona waktu dibaca sel lewat `QueueRowContext`.
- **Susunan ponsel (390px) [jalur C, terukur]:** kolom pilih 44px menyempitkan kolom nama menjadi ±60–80px bila tiga kolom lama dipertahankan, sehingga daftar dua baris diganti **tiga baris**: (1) nomor | pasien | kotak pilih; (2) waktu | badge status; (3) aksi utama + menu titik tiga, rata kanan. Grid `grid-cols-[3rem_minmax(0,1fr)_auto_auto] gap-x-2`; sel Waktu `max-md:min-h-10` agar tinggi baris tidak berubah saat badge berganti saat polling. Mulai 768px tabel biasa dengan kolom pilih di depan.
- **Ruang tetap saat polling [D-270 butir 2, menggantikan D-269]:** tabel antrean **tidak bergeser** saat polling. Blok alasan "Panggil berikutnya" dan baris tombol "Atur urutan" dirender dalam wadah yang selalu ada dengan tinggi minimum (alasan: tiga baris teks, `3lh`; tombol: tinggi kontrol kit), hanya isinya yang bersyarat. Harga tampilan: ±60px ruang kosong di bawah "Panggil berikutnya" dan ±44px (390px) di atas tabel saat alasan/tombol tidak ada. Yang dijaga hanya perubahan akibat polling pada dua blok itu; keadaan basi (`FreshnessIndicator` "Coba lagi") dan alert galat aksi tidak.
- **Lebar tablet [TERBUKA OQ-51]:** tabel antrean memakai satu baris waktu dan "No. RM" yang boleh patah di bawah ≈900px; di 768px dan 1024px tabel muat wadahnya (688px). Dengan baris Terlambat (kartu rekomendasi, tombol "Tandai Tidak Hadir" tidak patah) di 1024px tabel ±721px dalam wadah 688px dan bergulir di dalam wadahnya (menu titik tiga terpotong); keputusan tampilan belum ada.

- **Kolom:**
  - nomor antrean (24px/700 `tabular-nums`, lebar tetap);
  - nama pasien + No. RM (baris 2);
  - status badge;
  - waktu check-in/approve;
  - aksi utama sesuai status:

| Status | Aksi utama |
|---|---|
| `registered` | Check-in |
| `waiting` | Panggil |
| `in_service` | Selesai |
| `late` | Check-in + rekomendasi |

- Baris `in_service` berlatar `--primary-soft`.
- **Menu baris [OQ-25, D-241 butir 2, MT-T11.1-02]:** menu titik tiga berisi "Lihat detail" (→ `staff/appointments/show`), lalu "Buka pemeriksaan" (→ `staff/visits/show`, **hanya** bila `visit_url` dari server ada: kunjungan sudah ada dan pengguna boleh membukanya; Admin/Superadmin tidak melihatnya), lalu aksi status ("Tandai Tidak Hadir", "Pulihkan ke antrean"). Tautan memakai URL dari server (`visit_url`), bukan dibangun frontend.
- **Rekomendasi Tidak Hadir:** alert `warning` kecil di bawah baris `late`: "Belum check-in setelah batas toleransi. Tandai tidak hadir?" (tanpa angka menit: props baris tidak memuat batas, PRD Q44 hanya contoh [D-151]) + tombol `outline` "Tandai Tidak Hadir" (membuka dialog konfirmasi; tombol baru dirender setelah aksinya dipasang, MT-T5.3-03) [PRD Q44]. Alert berada di sel Pasien, di bawah "No. RM" dalam baris `late` [D-151].
- **Reorder:** mode "Atur urutan" dengan tombol naik/turun per baris (bisa keyboard) + kolom alasan wajib sebelum simpan [PRD QUEUE-02]. Seret-lepas (drag-and-drop) **tidak** wajib (YAGNI); bila ditambah kelak, tetap harus bisa dengan keyboard.
- **Selesai [D-154, MT-T5.3-03]:** "Tandai Tidak Hadir" (bila `actions.mark_no_show`) dan "Pulihkan ke antrean" (bila `actions.restore`) = item menu baris setelah "Lihat detail"; tombol rekomendasi baris `late` kini dipasang. Dialog Tidak Hadir (destructive, fokus awal "Kembali") dan dialog Pulihkan (pemilih "Posisi di antrean": "Paling akhir" / "Setelah nomor N · nama"). Mode "Atur urutan" mengganti tabel dengan panel berisi baris `reorder.appointment_ids` saja, tombol ikon "Naikkan/Turunkan {nama}", fokus mengikuti baris + pengumuman `aria-live`, alasan inline "Alasan perubahan urutan" lalu "Kembali" / "Simpan urutan"; selama mode, "Panggil berikutnya" nonaktif beralasan. Teks persis: D-154.
- **Polling [D-158, MT-T5.5-02]:** tabel, kartu angka, dan "Sedang dilayani" ter-poll 2 dtk tanpa live region; polling tetap jalan saat mode "Atur urutan"/dialog terbuka, tetapi panel dan dialog memakai salinan baris saat dibuka sehingga urutan yang disusun, isi dialog, dan fokus tidak berubah.

### 7.4 Paginasi (`ui/pagination`) [D-255]

- Komponen `Pagination` (`components/ui/pagination.tsx`): props `meta` (`last_page`, `from`, `to`, `total`; objek `pagination` penuh dan `meta` Resource Laravel diterima apa adanya), `links` (`prev`, `next` dari server `withQueryString`, sehingga filter dan `q` ikut), `label` (`aria-label` nav, mis. "Halaman daftar pengguna"); atribut lain (mis. `data-test`) diteruskan ke `<nav>`.
- Hanya tampil bila `last_page > 1`. **Halaman di luar batas [D-273, menjawab OQ-52]** (mis. `?page=99`): Laravel mengirim `from`/`to` `null` dengan `last_page > 1`; paginasi tetap tampil dengan rentang "0 dari {total}" dan "Sebelumnya" menuju halaman sebelumnya (bisa saja masih di luar batas, karena Laravel tidak memotong nomor halaman). Tautan "Halaman terakhir" atau pemotongan nomor halaman di server adalah usulan, belum dikodekan `[TERBUKA]`.
- **Rentang tanpa kata benda:** "1–20 dari 32" (14px `--muted-foreground` `tabular-nums`); total berkata benda ("32 pendaftaran") ada di atas tabel (§7.1), bukan di sini.
- Dua tombol `Button` `outline` **"Sebelumnya"** dan **"Berikutnya"** (44px di ponsel, `flex-1` di ponsel; di ≥768px rentang di kiri, tombol di kanan); nonaktif (`aria-disabled`) bila tautan `null`; berupa `Link` dengan `preserveScroll`.
- **Tanpa nomor halaman dan elips** `[TERBUKA]` (usulan jalur D: nomor halaman beraria-current; belum diputuskan).
- Jumlah baris per halaman: satu konstanta `App\Support\ListPagination::PER_PAGE = 20` untuk semua daftar [D-213 butir g, T12.3-03].

### 7.5 Kolom cari (`SearchField`) [D-255]

- Komponen `SearchField` (`components/search-field.tsx`): `<form role="search">` berisi `Label` di atas, `Input type="search"` (berlatar `--card`) dan tombol `outline` **"Cari"**; lebar maks `max-w-180`.
- **Parameter selalu `q`.** Kirim saat tombol atau Enter, **tanpa debounce**. Kata kunci kosong atau hanya spasi → `q` dibuang dan daftar penuh tampil. Filter lain bertahan lewat prop `params`; `page` selalu dibuang sehingga hasil kembali ke halaman 1.
- **Tanpa tombol "Hapus"**; kembali ke daftar penuh = kosongkan kolom lalu "Cari" `[TERBUKA]` (usulan D, F1, F2a).
- **Batas panjang** (satu sumber di `components/list-search.ts`, kembar `app/Http/Requests/SearchListRequest`): bawaan 100 karakter (`LIST_SEARCH_MAX_LENGTH`; `q` boleh kosong); daftar pasien, riwayat, dan kontrol 150 (`PATIENT_LIST_SEARCH_MAX_LENGTH`; `PatientSearchListRequest`: min 2, pesan "Ketik minimal 2 huruf.") [jalur G].
- **Galat server** untuk `q` tampil di bawah kolom (`InputError`, `aria-invalid`, `aria-describedby`) dan fokus pindah ke kolom (§2.1). Saat memproses, tombol nonaktif dengan spinner.
- Kata `LIKE` dianggap teks (`%`, `_`, `\` di-escape). Cakupan data pencarian tiap halaman: `06-screens.md`; pencarian pasien petugas tetap seluruh klinik, identitas saja [D-128, D-132].
- Label dan placeholder per halaman: `07` §2a.

### 7.6 Tampilkan selengkapnya (`ExpandableText`) [D-255]

- Komponen `ExpandableText` (`components/expandable-text.tsx`) untuk sel teks panjang (alamat, alasan, catatan): teks dipotong dua baris (`line-clamp-2`); tombol `Button` varian `link` **"Tampilkan selengkapnya"** / **"Tampilkan lebih sedikit"** muncul **hanya bila teks benar-benar terpotong** (diukur `scrollHeight > clientHeight`, diukur ulang lewat `ResizeObserver` karena lebar 390 dan 1440px berbeda). Setelah dibuka, tombol tetap ada.
- Aksesibel: `aria-expanded`, `aria-controls` ke teks; teks lengkap selalu ada di DOM.
- Catatan perilaku: jeda baris di teks tidak dipertahankan `[TERBUKA]` (catatan F2b: `ExpandableText` perlu opsi bila jeda baris penting); tombol tidak membungkus (`nowrap`) sehingga memaksa lebar kolom minimum di tabel padat — pemanggil menimpa dengan kelas turunan (mis. sel Alasan di tabel permintaan delegasi).

### 7.7 Pola halaman daftar [D-255]

- **Halaman admin:** `AdminListSection` (`components/admin/admin-list-section.tsx`) = kolom cari → total → tabel (kalimat kosong di dalam tabelnya, D-273) → paginasi; `children` berupa fungsi yang menerima kalimat kosong ("Belum ada …" bila tanpa `q`, "Tidak ada {objek} yang cocok. Periksa kata kunci." bila ada) untuk diteruskan ke prop `emptyState` tabel; dipakai `admin/{branches,doctors,consent-texts,whatsapp}`; `admin/users` memakai `Pagination` dengan filter sendiri (peran). `admin/audit-log` memakai **Data Table** (§7.1a, D-265) dengan filter sendiri (jenis log, pelaku `causer`, rentang tanggal; tanpa `q` dan tanpa toolbar cari); filter yang berganti membawa `sort`/`direction` yang berlaku dan mengembalikan halaman ke 1; props `logs` = `{data, meta, links}` seperti halaman daftar lain.
- **Halaman dengan lebih dari satu daftar** (`staff/delegations`, `staff/assistants`, `staff/schedules`): satu `SearchField` (atau `DataTableToolbar`) menyaring semua daftar halaman itu; tiap daftar punya nama halaman paginator sendiri (`delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`, `assistants_page`, `invites_page`, `schedules_page`, `exceptions_page`) sehingga tidak saling menimpa; tautan paginasi membawa `q`. Daftar Data Table punya juga kunci urut sendiri (`<daftar>_sort`, `<daftar>_direction`, mis. `assistants_sort`, `invites_direction`, `my_requests_sort`); `q` membuang semua `*_page` tetapi mempertahankan semua `*_sort`/`*_direction` [D-265].
- **Tanpa paginasi/cari:** `staff/queue` (dibatasi per sesi; tetap Data Table tanpa urut, cari, paginasi, §7.3), `staff/reports` (agregat), `admin/tooth-conditions` (daftar kecil, hanya `Table`), `patient/family-members`.
- **Urutan awal** ditetapkan server secara deterministik (nama lalu `id`, atau terbaru dulu); `ui/table` sendiri tidak punya kontrol urut oleh pengguna — urut kolom ada pada Data Table (§7.1a, D-265) dan tetap berakhir pada urutan awal itu sebagai kunci terakhir (`ListSort`). Tanpa N+1 (eager loading, agregasi di SQL; dibuktikan test jumlah query per halaman).

## 8. Dialog konfirmasi (`ui/dialog`) dan sheet samping (`ui/sheet`)

### 8.1 Dialog — untuk aksi kritis [PRD §11.5]

Aksi yang wajib memakai dialog konfirmasi:

- batal/pindah jadwal;
- tolak pendaftaran;
- tandai tidak hadir;
- cabut delegasi/assignment;
- pindah pasien ke akun lain;
- aktifkan teks persetujuan baru.

Spesifikasi:

- Lebar maks 480px, radius 16, bayangan `--shadow-float`, overlay polos.
- **Judul menyebut objek:** "Batalkan pendaftaran Siti Aminah?" — bukan "Apakah Anda yakin?".
- **Isi:** satu kalimat akibat ("Kuota sesi akan dibuka untuk pasien lain."). Field alasan bila wajib (tolak, batal oleh petugas, reorder).
- **Tombol:**
  - kiri "Kembali" (`outline`), kanan aksi (`destructive` untuk merusak, `default` untuk lainnya);
  - teks tombol = kata kerja aksi ("Batalkan pendaftaran"), bukan "Ya/OK".
- **Fokus:** awal pada tombol "Kembali" untuk aksi merusak. Esc menutup. Fokus kembali ke pemicu setelah tutup.

### 8.2 Sheet samping (MP4 detik 6–12)

- Masuk dari kanan, lebar 440px (ponsel: penuh layar dari bawah), radius 16 di sisi dalam. (Selaras kode: default `ui/sheet` bawaan kit 384px dari kanan; sheet fitur menimpa menjadi 440px dari kanan, dan penuh layar dari bawah di ponsel lewat `side={isPhone ? 'bottom' : 'right'}`; sheet menu navigasi ponsel tetap dari kiri selebar sidebar [D-46].)
- Header: ikon status 20px + judul 20px/600 + cap waktu 12px abu + tombol tutup (×) berlabel "Tutup".
- Isi bergulir; footer tombol menempel di bawah.
- Dipakai untuk:
  - konfirmasi sukses booking (`05-booking-flow.md`);
  - detail cepat pendaftaran di halaman persetujuan, tanpa meninggalkan daftar.

### 8.3 Panel notifikasi (lonceng) [D-19, DL-53, D-31]

Klik lonceng di top bar membuka **panel langsung di bawah lonceng**. Tidak berpindah halaman dan tidak membuka widget/halaman lain. Berlaku untuk semua role. Komponen: `components/notifications/notification-bell` (tombol + panel), memakai primitive `@radix-ui/react-dialog` yang sudah terpasang, bukan `ui/popover` (lihat hasil VERIFIKASI di akhir bagian ini) [D-160].

**Tampilan desktop/tablet**

- Panel 380px lebar, tinggi maks 480px (isi bergulir di dalam panel), radius 16, bayangan `--shadow-float`.
- Rata kanan dengan lonceng, jarak 8px di bawahnya.
- **Kerapian wajib [D-31]:** padding dan jarak di dalam panel hanya dari token spasi `02-design-tokens.md` §7.1 (tanpa angka piksel baru); panel menempel rapi di bawah lonceng dan **tidak keluar layar** di lebar mana pun; dicek di 390 / 768 / 1440px.

**Tampilan ponsel**

- Panel selebar layar (margin 8px), tepat di bawah top bar.
- Tinggi maks 70% layar.
- Tetap panel di tempat, bukan halaman baru.

**Isi panel, dari atas**

1. **Header:** judul "Notifikasi" 16px/600 + jumlah belum dibaca (badge neutral). Di kanan: tombol ghost `sm` "Tandai semua dibaca" (tampil hanya bila ada yang belum dibaca).
2. **Daftar** 20 notifikasi terbaru, baris dua tingkat 64px:
   - titik `--brand-pink` di kiri untuk yang belum dibaca (+ teks tersembunyi "Belum dibaca" untuk pembaca layar; pengecualian kontras titik [D-36], daftar "Batas" kontras di awal `02-design-tokens.md` (sebelum §1));
   - judul 14px — 600 bila belum dibaca, 400 bila sudah — selalu menyebut **nama pasien** [PRD §11.5];
   - satu kalimat 14px abu;
   - waktu relatif 12px abu di kanan ("Hari ini, 14.32").
   - Hover `--accent`. Klik = tandai dibaca + buka objek terkait. Notifikasi tanpa objek tujuan hanya ditandai dibaca, panel tetap terbuka.
3. **Tanpa footer "Lihat semua"**: tidak ada halaman notifikasi [D-19].

**State**

| Keadaan | Tampilan |
|---|---|
| Memuat (saat panel dibuka) | 3 baris skeleton setinggi baris asli |
| Kosong | "Belum ada notifikasi." di tengah panel |
| Gagal memuat | "Gagal memuat notifikasi." + tombol ghost "Coba lagi" di dalam panel |

**Perilaku**

- Lonceng: `aria-haspopup="dialog"`, `aria-expanded`, `aria-label` menyebut jumlah belum dibaca.
- Panel dibuka → fokus ke judul panel.
- Esc atau klik di luar → panel tertutup, fokus kembali ke lonceng.
- Tab bergerak di dalam panel.
- Badge belum dibaca di lonceng langsung diperbarui dari respons server setelah tandai dibaca (tidak menunggu polling 10 dtk [PRD LIVE-04]).
- Notifikasi baru tidak memunculkan toast. Cukup titik dan angka di lonceng, agar layar kerja petugas tidak terganggu.

**Hasil VERIFIKASI dan pemasangan (MT-T5.6-02, 11 Nov 2026) [D-160]**

- `ui/popover.tsx` **tidak ada** di kit dan paket `@radix-ui/react-popover` tidak ada di `package.json` maupun `node_modules`. Generator shadcn (style `new-york`, `components.json`) akan memasang paket npm baru di luar `02-trd.md` §2, jadi **tidak dipakai** (AGENTS §4). Penggantinya: `Root`/`Trigger`/`Content`/`Title` dari `@radix-ui/react-dialog` (sudah terpasang) dalam mode modal, **tanpa Portal dan Overlay**, panel diposisikan di wrapper `relative` lonceng. Trigger memberi `aria-haspopup="dialog"` + `aria-expanded`; Esc/klik luar menutup dan fokus kembali ke lonceng; fokus terkurung di panel; tanpa kunci scroll (kunci scroll Radix ada di Overlay).
- Dipasang di `AppTopBar` (semua role ≥1024px dan petugas/admin <1024px, kiri menu user) dan `PatientTopBar` (pasien <1024px, antara h1 dan avatar), hanya bila `auth.user`; tidak di kerangka publik/auth.
- Lonceng: `Button` `ghost` ikon bulat **kaca** (`bg-glass`, `border-glass-border`, `shadow-glass`, `backdrop-blur`) 44px di semua lebar [T12.1-02/03], ikon `Bell` 20px, tooltip "Notifikasi" (design/02 §9), titik 10px (`size-2.5`) `bg-danger-solid` bercincin 2px `ring-glass-border` bila ada belum dibaca; baris notifikasi = `Button` `ghost`; **angka hanya di `aria-label`** ("Notifikasi, 3 belum dibaca") dan di badge header panel — mengikuti design/03 §2.2 dan design/02 §5 (tanpa badge saturasi berteks putih).
- Pemetaan ukuran → kelas (tanpa nilai piksel arbitrer): lebar 380 = `w-95`, tinggi maks 480 = `max-h-120`, radius 16 = `rounded-2xl`, bayangan `shadow-float`, latar `bg-popover` tanpa border (design/02 §8), jarak 8px = `top-full mt-2 right-0` (≥768px); ponsel (<768px) `fixed inset-x-2 top-14` (margin 8px, tepat di bawah top bar 56px) + `max-h-[70svh]` (satu-satunya nilai arbitrer, persen tinggi layar). Spasi dari §7.1: header `p-4 md:p-5` (padding kartu 16/20), daftar `p-2` + baris `px-2 md:px-3 py-3` (teks dan titik sejajar judul pada 16/20px dari tepi), `min-h-16`, jarak titik–teks–waktu `gap-3`; garis bawah header `border-rule`. Waktu relatif `formatRelativeDateTime` (`lib/format-date.ts`, zona `clinicTimezone`): "Hari ini, 14.32", "Kemarin, 14.32", lebih lama "9 Nov 2026, 14.32".
- Data: angka dari `usePolling` 10 dtk; setelah tandai dibaca dari flash `unread_count` (callback per-visit `onFlash`), nilai yang diterima paling akhir yang tampil. Buka panel = `router.reload({ only: ['notifications'], async: true })`; galat HTTP/jaringan = state "Gagal memuat notifikasi." (modal galat Inertia dicegah). Tandai satu/semua = POST dengan `only: ['notifications']`, `preserveScroll`, `preserveState`, `async` — respons redirect back membawa daftar terbaru + flash dalam satu request (dibuktikan `Browser/NotificationPanelTest`). Baris ber-`url` = tandai dibaca lalu `router.visit(url)` + panel ditutup; sudah dibaca = langsung dibuka; tanpa `url` = panel tetap terbuka. Judul baris = `patient_name`; bila null, kalimat menjadi judul tanpa baris kedua.
- Kerapian D-31 terukur (Browser, K1): 1440 — panel 380px, kanan = kanan lonceng, atas = bawah lonceng + 8px; 768 — sama; 390 — kiri 8px, kanan lebar layar − 8px, atas = bawah top bar (56px), tinggi ≤ 70%; tidak pernah keluar layar, tanpa scroll horizontal.

## 9. Toast — Sonner [KIT, DL-48]

Paket: **`sonner`** (sudah dibawa kit, komponen `ui/sonner` + hook kit `use-flash-toast` [KIT]). Ini paket toast resmi shadcn/ui. **Tidak** menambah paket toast lain.

### 9.1 Konfigurasi `<Toaster />` (satu kali di layout akar)

| Opsi | Nilai | Alasan |
|---|---|---|
| Posisi | `top-right` | Tidak menutupi bottom nav pasien dan tombol utama di bawah form. Di layar sempit (≤ 600px) Sonner melebarkan toast selebar layar dengan tepi 16px (hasil VERIFIKASI di bawah) |
| Toast terlihat sekaligus | 3 | Tumpukan tidak menutupi konten |
| Tombol tutup | Selalu tampil (`closeButton`) | Pengguna bisa menutup sendiri |
| Warna | **Tidak** memakai `richColors` bawaan Sonner; gaya per jenis lewat `toastOptions.classNames` yang memakai token `02-design-tokens.md` §5 | Satu sumber warna |
| Tampilan | Latar `--card`, border `-border` status, radius 16, bayangan `--shadow-float`, ikon status 20px berwarna `-solid`, judul 14px/600, deskripsi 14px `--muted-foreground` | |
| Durasi | success 4 dtk · info 5 dtk · warning 6 dtk · **error tidak hilang otomatis** (sampai ditutup) | Pesan gagal tidak boleh terlewat |
| Jeda saat disentuh/hover | Ya (bawaan Sonner) | |
| Aksesibilitas | Sonner memakai satu region `aria-live="polite"` untuk **semua** jenis, termasuk error (hasil VERIFIKASI Sonner 2.0.8 di bawah; keputusan orchestrator MT-T0.9-04). Sonner 2.0.8 tidak mendukung `assertive` per jenis | |

Hasil VERIFIKASI (MT-T0.9-04, 7 Nov 2026) — sumber: kode terpasang `node_modules/sonner` **2.0.8** (`dist/index.mjs`, CSS yang disisipkan Sonner):

- **Layar sempit:** pada lebar ≤ 600px Sonner membuat wadah toast selebar layar dengan jarak tepi 16px kiri-kanan (`MOBILE_VIEWPORT_OFFSET = '16px'`, toast `width: calc(100% - 2 × 16px)`). Di atas 600px lebar toast 356px dengan jarak tepi 24px. Posisi tetap di atas.
- **`aria-live`:** Sonner hanya punya **satu** region `<section aria-live="polite" aria-relevant="additions text" aria-atomic="false">` untuk semua jenis; tidak ada opsi `assertive` per jenis. Keputusan orchestrator: **semua jenis memakai `polite`** (termasuk error), karena versi terpasang tidak mendukung `assertive`. Baris "error diumumkan tegas" di atas tidak berlaku untuk Sonner 2.0.8.
- Bawaan Sonner: maks toast terlihat 3 (`VISIBLE_TOASTS_AMOUNT`), durasi 4000ms, jeda saat hover/disentuh. `duration: Infinity` membuat toast tidak hilang otomatis.
- Label bawaan Sonner berbahasa Inggris: region `aria-label="Notifications alt+T"` dan tombol tutup `aria-label="Close toast"` (bisa diganti lewat `containerAriaLabel` dan `toastOptions.closeButtonAriaLabel`; belum diganti karena teks Indonesianya belum ditetapkan dokumen).
- Tombol tutup bawaan Sonner berukuran 20×20px di sudut kiri atas toast (bukan 40/44px seperti tombol ikon §7.2 design/02); dibiarkan bawaan.

Penerapan (MT-T0.9-04):

- `resources/js/components/ui/sonner.tsx`: `position="top-right"`, `visibleToasts={3}`, `closeButton`, `richColors={false}`; latar lewat variabel Sonner `--normal-bg: var(--card)`, `--normal-text: var(--card-foreground)`, `--normal-border: var(--border)`; `toastOptions.classNames`: toast `rounded-2xl` (16px, design/02 §7.3) + `shadow-float`, border per jenis `border-{success|info|warning|danger}-border`, judul `text-sm font-semibold`, deskripsi `text-sm text-muted-foreground`. Ikon lucide 20px (`size-5`) berwarna `-solid`, nama ikon sama dengan alert §4: success `circle-check`, info `info`, warning `triangle-alert`, error `circle-alert`.
- CSS Sonner disisipkan tanpa `@layer`, sehingga mengalahkan utilitas Tailwind berlapis. Karena itu kelas di atas memakai pengubah `!` (important) Tailwind v4, dan wadah diberi `font-sans!` (Sonner memaksa font sistem).
- Durasi per jenis diatur di hook `use-flash-toast` (Sonner tidak punya durasi per jenis di `<Toaster />`): success 4000, info 5000, warning 6000, error `Infinity`. Toast dari klien (§9.3 butir 2) harus memberi durasi yang sama saat memanggil `toast.*`.
- `<Toaster />` tetap dipasang sekali di `resources/js/app.tsx` (`withApp`), seperti kit.
- Bukti: `resources/js/components/ui/sonner.test.tsx`, `resources/js/hooks/use-flash-toast.test.tsx` (Vitest).

### 9.2 Empat jenis

| Jenis | Fungsi Sonner | Contoh |
|---|---|---|
| success | `toast.success` | "Pendaftaran disetujui. Nomor antrean 7 untuk Siti Aminah." |
| info | `toast.info` | "Jadwal sesi Selasa diperbarui petugas." |
| warning | `toast.warning` | "Kuota sesi ini tinggal 1." |
| error | `toast.error` | "Gagal menyimpan. Periksa koneksi lalu coba lagi." |

### 9.3 Sumber toast

1. **Flash dari Laravel (utama):**
   - Controller mengirim flash `toast` berisi `type` (`success|info|warning|error`), `message`, dan opsional `description`.
   - Hook `use-flash-toast` kit diperluas dari satu jenis menjadi empat jenis [DL-48].
   - Bentuk data flash mengikuti mekanisme kit (`Inertia::flash`, dikirim di `page.flash`) — hasil VERIFIKASI di `03-system-design.md` §3.
2. **Dari klien:** hanya untuk kejadian yang tidak melewati server. Contoh: polling mendeteksi status booking sendiri berubah menjadi Disetujui → `toast.success`.
3. **Aksi di toast** (opsional, maks satu): mis. "Lihat booking". Tidak untuk "Undo" (tidak ada fitur undo di PRD).

### 9.4 Kapan toast, alert, atau dialog

| Situasi | Pakai |
|---|---|
| Hasil aksi yang sudah selesai (tersimpan, disetujui, dibatalkan) | **Toast** |
| Kesalahan validasi field | **Pesan di bawah field** (bukan toast) |
| Aturan bisnis yang memblokir dan perlu diperbaiki di tempat (kuota penuh, sudah terdaftar) | **Alert inline** danger dekat sumbernya, + toast error **tidak** perlu (jangan dobel) |
| Kesalahan server/koneksi saat aksi | **Toast error** (tetap tampil) |
| Data polling basi | **Indikator kesegaran** di blok (§6), bukan toast berulang |
| Konfirmasi sebelum aksi kritis | **Dialog** (§8.1) |

Teks toast selalu menyebut **nama pasien** bila menyangkut pasien tertentu, agar tidak tertukar antar-anggota keluarga [PRD §11.5].

## 10. Memuat, kosong, galat [TASTE §11, PRD §11.5]

| Keadaan | Tampilan |
|---|---|
| **Memuat pertama** | Skeleton: layout akhir dengan setiap nilai diganti balok abu `--muted` seukuran nilainya (angka 24px → balok 24px, baris tabel tetap 48px). Label dan judul langsung tampil. Tanpa animasi kilau bergradasi (boleh denyut opacity pelan). Tidak ada lompatan layout saat data datang |
| **Memuat ulang** (polling, filter) | Nilai lama tetap tampil; tidak ada skeleton ulang; tidak memindah scroll/fokus |
| **Kosong** | Bingkai dan judul kartu tetap; satu kalimat yang menjelaskan dan, bila ada, satu aksi. Contoh dari kode: "Tidak ada pendaftaran yang menunggu persetujuan." (`staff/approvals`) / "Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean." (Beranda pasien). Tanpa ilustrasi dan emoji |
| **Nol yang nyata** | Ditulis "0" normal, bukan "—" |
| **Galat memuat blok** | Di dalam blok yang gagal: ikon 16px `--danger-solid` + "Gagal memuat antrean. Terakhir berhasil 14.31." + tombol ghost "Coba lagi". Bukan halaman galat penuh |

## 11. Komponen domain booking

Spesifikasi detail di `05-booking-flow.md`. Komponen yang dibuat di folder `resources/js/components/booking/`:

| Komponen | Fungsi |
|---|---|
| `date-strip` | Strip 7 tanggal + panah + pemilih bulan |
| `doctor-chip` | Chip dokter terpilih/alternatif |
| `session-card` | Kartu sesi dengan sisa kuota |
| `booking-checklist` | Daftar "Sebelum mendaftar" |
| `booking-summary-sheet` | Sheet sukses |

Dipakai ulang: tone badge status (`APPOINTMENT_STATUS_TONE`, `components/sessions/session-options.ts`) serta `remaining-capacity` dan `session-picker` (komposisi `date-strip` + `doctor-chip` + daftar `session-card`), keduanya di `components/appointments/`, bukan di `components/booking/`.

## 12. Odontogram (`components/odontogram/*`) [PRD §6.6A, D-12, D-252, D-253, D-261, D-263]

Dokumen ini mengatur **tata letak, ukuran, dan state**; simbol dan warna kondisi berasal dari pengaturan klinik (`tooth_conditions.color/symbol`). Token: `02` §13. Grafik, layar detail, dan panel probing menggantikan grafik, tombol gigi, dan dialog kondisi lama; berkas lama dihapus [D-254]. Kontrol native yang dipertahankan (pil radio, pengalih rahang, tombol gigi, kartu radio/checkbox di layar detail dan panel probing) adalah pengecualian [D-261 butir 4]: kit tidak punya `radio-group`.

### 12.1 Halaman dan susunan

- **Titik masuk:** tab Odontogram di `staff/visits/show` (`OdontogramPanel`: dapat diedit sesuai hak); `patient/visits/show` (`patient-visit-odontogram`: hanya-baca, bila ditandai terlihat pasien [PRD ODONTO-07]).
- **Susunan atas → bawah** (tab dokter): alert (titik awal, galat umum, kondisi tidak tersedia) → **stage** (permukaan putih `rounded-sheet`, `odo-surface`, `p-4 md:p-6`) berisi bar pil → bar rahang dan jenis gigi → grafik; di bawahnya legenda "Keterangan" → daftar "Entri kunjungan ini" → satu tombol utama. Stage berganti isi menjadi **layar detail gigi** (§12.3) saat sebuah gigi dibuka; legenda, daftar entri disembunyikan selama layar detail terbuka.
- **Bar pil** (hanya bila data periodontal tersedia): pil radio "Ringkasan | Pemeriksaan Periodontal" dan pil radio "Dental | Perio | Semua" (kanan). Pil: `<label>` + `<input type="radio">` native, border `--input`, latar `--card`, **aktif = latar `--primary` meluncur, teks putih** (indikator geser, tidak berkedip); tinggi **44px ponsel / 32px ≥1024px** (teks 14px, ≥1024px 13px `--odo-text-label`); cincin fokus hanya bila interaksi terakhir dari keyboard; panah kiri/kanan berpindah pilihan. `[TERBUKA]` pil 32px di ≥1024px di bawah "tinggi kontrol 40px" (`02` §7.2): D-263 hanya menetapkan ukuran tombol gigi; patokan WCAG 2.5.8 (24px) terpenuhi.
- **Bar rahang dan jenis gigi** (teks tenang, bukan pil): pengalih **Rahang** (radio native "Atas | Keduanya | Bawah"; nama aksesibel "Rahang atas/Kedua rahang/Rahang bawah"; aktif = tebal + garis bawah; 44px ponsel / 40px ≥768px) di kiri; di kanan keterangan "**Jenis gigi** · {dasar}" ("dipilih manual" / "otomatis dari umur {n} tahun" / dari gigi tercatat) dan pengalih **Jenis gigi** "Permanen | Susu | Campuran" (`ToggleGroup` kit, garis bawah meluncur, 44px / 40px ≥768px) [D-251 butir 4]. Tombol link "Kembali otomatis" bila pilihan manual dan boleh disimpan; "(tidak disimpan)" bila manual tanpa hak.
- **Dasar jenis gigi [D-253]:** pilihan manual tersimpan per pasien menang; selain itu gabungan saran umur (di bawah 6 tahun Susu, 6–12 Campuran, 13 ke atas Permanen, pada tanggal kunjungan) dan gigi yang sudah tercatat (tidak ada gigi tercatat yang tersembunyi); tanpa keduanya Permanen. **Hanya dokter kunjungan, atau asisten dengan delegasi aktif yang mencakup `odontogram`, yang boleh memilih** (bagian rekam medis, D-258); lainnya hanya untuk tampilan ini.
- **Grafik (`OdontogramArch`):**
  - Permanen = 18→11 | 21→28 atas, 48→41 | 31→38 bawah; Susu = 55→51 | 61→65, 85→81 | 71→75; **Campuran = empat baris**: permanen atas, susu atas, susu bawah, permanen bawah (rata garis tengah).
  - Tiap gigi = kolom: nomor 12px, tombol gigi (dua gambar: tampak bukal dan oklusal; rahang bawah dibalik), chip singkatan setinggi `--odo-chip-slot` di sisi akar, baris titik periodontal (plak/perdarahan/pus) bila lapisan Perio/Semua.
  - Garis gusi merah (pudar = batas normal, belum diukur; tegas = data periodontal) dan garis/area biru (dasar poket) tergambar dari data; warna `--danger-solid`/`--info-solid`. Tanpa data periodontal: hanya garis merah pudar.
  - Skala `--odo-mm` (piksel per mm) diturunkan dari lebar wadah dan tinggi ruang tersisa (agar seluruh grafik terlihat tanpa gulir). **Ponsel:** grafik bergulir horizontal di dalam bingkainya sendiri, tetap dapat dibaca [PRD ODONTO-08]; pengeditan diutamakan di desktop/tablet.
  - Rahang tunggal ("Atas"/"Bawah") dan transisi antarmode dianimasikan (`02` §10, mengikuti `prefers-reduced-motion` [D-261]).

### 12.2 Tombol gigi, chip, dan penanda warna

- **Tombol gigi** = `<button>` native pada grafik [D-261 butir 4], `aria-label` lengkap (label kondisi dan permukaan dari server, mis. "Gigi 36, Karies (berlubang), permukaan Oklusal/Insisal; Tambalan, seluruh gigi" / "Gigi 36, belum ada kondisi"), `data-test="tooth-{n}"`.
- **Ukuran [D-263, keputusan orchestrator berdasar D-252; user dapat mengubah; menggantikan "40×40" D-180/ODONTO-08]:** tombol selebar gigi (tanpa `min-w`, agar mode Campuran tidak tumpang tindih). **Ponsel (390px): lebar dan tinggi ≥ 44px.** **Tablet/desktop: tinggi ≥ 40px dan lebar mengikuti gigi dengan minimum 24px** (patokan WCAG 2.2 butir 2.5.8 Target Size Minimum). Terukur pada gigi 36: 59×234 (390px), 36×152 (768px), 38×157 (1440px); gigi sempit 29–38px lebar di 768/1440px. Ukuran tidak berupa kelas tetap, melainkan hasil `--odo-mm` (`arch-tooth.tsx`); batasnya dikunci Browser test `StaffVisitOdontogramTest` (390/768/1440px).
- **Chip singkatan** di dalam tombol: berisi singkatan kondisi (glossary §6.2; `symbol` klinik menang), seluruh gigi didahulukan, kondisi berbeda lainnya "+N"; latar `--card` bertepi `--glass-border` (normal), `--warning-soft` bertepi `--warning-solid` (kondisi tidak tersedia), `--danger-soft` bertepi `--danger-solid` (galat 422). Chip hanya tampil bila ada kondisi.
- **Hover atau fokus keyboard** menampilkan teks lengkap ("Gigi 36" + "kondisi · permukaan" per entri) di tooltip, **tanpa menggeser** gigi lain.
- **Penanda warna kondisi [D-263, D-228]:** **titik 6px** (`size-1.5`, bulat) di dalam chip, di depan singkatan; warna dari `tooth_conditions.color` lewat variabel `--condition-color` (hanya `#RRGGBB` sah; pengecualian token D-215/D-228); `aria-hidden`, `data-test="tooth-condition-marker"`. Satu titik per gigi = warna kondisi yang singkatannya tampil pertama; kondisi tanpa warna sah atau tidak tersedia → tanpa titik. **Singkatan tetap penanda utama** (WCAG 1.4.1); kontras warna data tidak dijamin karena titik hanya pelengkap. Bentuk lama (garis 4px di tepi bawah tombol, D-220 (7)) diganti. Ukuran titik (6px) hanya tertulis di sini dan di kode; test tidak mengunci ukurannya.
- **Keyboard:** roving tabindex — satu gigi masuk urutan Tab; panah kiri/kanan berpindah gigi dalam urutan visual baris demi baris; Enter/Spasi membuka layar detail gigi; Esc di layar detail mengembalikan fokus ke gigi asal. Portal pasien (hanya-baca): gigi tetap fokus tetapi tidak membuka layar detail.
- **Kondisi tidak tersedia** (dinonaktifkan klinik): tombol bertepi warning (chip warning), badge "Tidak tersedia" di baris entri, alert warning "Kondisi {label} pada gigi {n} sudah tidak tersedia. Ganti kondisinya sebelum menyimpan."; galat 422 server tampil di baris + alert danger, fokus ke gigi bergalat.

### 12.3 Layar detail gigi (`ToothDetail`, menggantikan dialog kondisi gigi)

- **Pembuka:** klik/Enter pada gigi. Isi stage diganti layar detail; fokus kembali ke tombol gigi asal saat ditutup; Esc = kembali.
- **Bar atas kaca** (`--glass-hover`, `--shadow-glass`, blur, menempel di bawah top bar): tombol **"Grafik"** (kembali), "Gigi {n} · {nama gigi}", dan petunjuk papan ketik di ≥1024px (Esc kembali · ↑ ↓ pindah gigi).
- **Meja kerja:** tiga tampak gigi (bukal/labial, oklusal/insisal, lingual/palatal; keterangan menurut jenis gigi) dengan skala nomor kedalaman; kotak permukaan yang dapat dipilih (`ToothSurface` lima permukaan "Seluruh gigi" + permukaan tambahan `AdditionalToothSurface`: akar, servikal bukal/lingual, kelas 4 mesial/distal untuk gigi depan [D-253]); legenda arti garis (`ToothDetailLineGuide`); kartu ringkasan periodontal bila ada data.
- **Panel kanan bertingkat** (`ToothInspector`): (1) "Gigi {n}" — kondisi tercatat (bisa dilipat; "Ubah"/"Hapus entri"/"Kosongkan gigi ini" hanya pada draf), kartu **"Kosongkan"**, dan kelompok kondisi (Hilang atau dicabut, Patologi, Restorasi, Sehat, Lainnya; kelompok berisi satu kondisi langsung jadi kartu kondisi); (2) "‹ kelompok" — kartu kondisi; (3) "‹ kondisi" — ringkasan lokasi, permukaan, "Catatan", tombol **"Batal"** dan **"Terapkan"**. Alur: kelompok → kondisi → permukaan → Terapkan → "Grafik". Cakupan bawaan kondisi Sehat dan Hilang = seluruh gigi.
- **Terapkan hanya mengubah draf**; simpan lewat tombol tab (§12.5). Kartu kondisi, kotak permukaan, dan kontrol probing = `<label>` radio/checkbox native [D-261 butir 4, diperluas D-278 butir 4]. Judul panel kanan 28px (`--odo-text-title-lg`).
- **Hanya-baca:** ringkasan tanpa kartu kondisi.

### 12.4 Panel probing periodontal

- **Pembuka:** pil "Pemeriksaan Periodontal" atau kartu ringkasan periodontal di layar detail. **≥1024px:** panel di kiri grafik (`--odo-shared-columns`, tinggi `--odo-probe-cell-height`) dan grafik diskalakan ke sisi gigi aktif; **<1024px:** sheet dari bawah (`rounded-t-sheet`, tinggi maks `--odo-probe-sheet-max-height`) dengan pratinjau tampak bukal gigi.
- **Isi:** judul "Gigi {n}" (22px, `--odo-text-title-md`) + status simpan otomatis (`role="status"`: "Tersimpan otomatis saat angka diisi." / "Menyimpan…" / "Tersimpan." / "Belum tersimpan. Periksa koneksi lalu coba lagi." + "Coba lagi") + tombol tutup "Tutup pemeriksaan periodontal"; kartu per situs (kedalaman poket, resesi, perdarahan, plak, pus, karang; enam situs per gigi [D-253]); kaki panel: tombol "Gigi sebelumnya: {n}" dan "Gigi {n}" / "Selesai" (urutan klinis, gigi hilang dilewati).
- **Simpan otomatis per gigi**; pengukuran lama ditandai diganti (`superseded_at`), tidak dihapus permanen [D-253]. Hanya-baca: "Hanya-baca.". `[TERBUKA]` "Ajukan perubahan" untuk data periodontal belum diputuskan (D-253).

### 12.5 Legenda, daftar entri, aksi

- **Legenda "Keterangan"** (bisa disembunyikan: tombol "Sembunyikan"/"Tampilkan", `aria-expanded`): singkatan + label lengkap semua kondisi aktif, ditambah kondisi tidak tersedia yang masih tampil "(tidak tersedia)", kolom otomatis minimal 15rem. Warna klinik: kotak `ToothConditionSwatch` 16px di depan singkatan untuk kondisi bewarna sah; bila minimal satu kondisi bewarna sah, kondisi tanpa warna diberi cincin putus-putus 12px dalam slot 16px agar kolom singkatan sejajar; tanpa teks "Belum diatur"; "(tidak tersedia)" tanpa kotak [D-220 (7), D-228 e]. Kolom singkatan 48px (`w-12`) agar simbol 4 karakter (D-227) tidak menempel ke label; simbol 4 huruf terlebar sungguhan (mis. "WWWW") sengaja tidak dijamin muat [D-230 (2), D-231 e]. Di bawahnya catatan arti garis (merah pudar, merah tegas + biru) dan kunci titik Plak · Perdarahan · Pus (distal, tengah, mesial) bila fitur periodontal tersedia.
- **Titik awal:** kunjungan tanpa entri memakai kondisi terakhir (`latest`) sebagai draf awal + alert info "Odontogram kunjungan ini belum disimpan. Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal." (hanya-baca: kalimat kedua saja); baris daftar diberi "Kondisi terakhir · {tanggal lengkap}". Menyimpan titik awal butuh tombol eksplisit.
- **Daftar "Entri kunjungan ini"** (daftar baris §7.2, tiga kolom).
- **Tombol tab:** satu tombol utama — "Simpan" (dokter / asisten berdelegasi odontogram) atau "Ajukan perubahan" (asisten tanpa delegasi, dialog alasan D-177, chip "Odontogram"), rata kanan di desktop dan penuh lebar di ponsel, + status "Ada perubahan yang belum disimpan."; tanpa perubahan → alert "Tidak ada perubahan odontogram yang diajukan.".
- **Riwayat:** saat ini daftar baris "Entri kunjungan ini"; riwayat antarkunjungan penuh menunggu backend (sisa D-180).
- **Halaman pasien (hanya-baca):** kontrol halaman = tombol "Sembunyikan" (legenda) dan "Unduh" (urutan Tab: "Sembunyikan" lalu "Unduh") [`PatientVisitsTest` MED-12]; label "Jenis gigi" dan data periodontal hanya-baca ikut tampil.

## 13. Sidebar dan menu bersarang (`ui/sidebar`, `nav-main`) [D-259, D-262]

Letak, ukuran, dan aturan perilaku menu: `03` §2.1 (tidak diulang di sini). Bagian ini memuat komponennya.

| Komponen | Berkas | Tugas |
|---|---|---|
| `Sidebar`, `SidebarContent`, `SidebarGroup`, `SidebarGroupLabel`, `SidebarMenu`, `SidebarMenuItem` | `components/ui/sidebar.tsx` [KIT, diubah] | Wadah sidebar (≥1024px) atau `Sheet` (<1024px), grup, judul grup, daftar item |
| `SidebarMenuButton` | idem | Item tingkat atas dan tombol induk: pil `rounded-full`, tinggi 44px (40px di ≥1024px), aktif `--card` + `--shadow-soft`, ikon 18px. Dipakai `asChild` di atas `Link` (item biasa dan induk bertautan) atau sebagai `button` (induk tanpa tautan) |
| `SidebarMenuAction` | idem | Tombol chevron pembuka submenu: lingkaran 32px di kanan baris induk (area sentuh diperluas 8px di <768px), `ChevronRight` berputar 90° saat terbuka |
| `SidebarMenuSub`, `SidebarMenuSubItem`, `SidebarMenuSubButton` | idem | Daftar anak: indentasi 16px, garis kiri 1px `--sidebar-border`, item pil 44/40px, ikon 16px, aktif `--card` + `--shadow-soft` |
| `SidebarMenuBadge` | idem | Badge hitungan (via `NavBadge` di `nav-main.tsx`): bulat, `--muted`, teks `--neutral-foreground` |
| `NavMain` (diekspor); `NavLeafItem`, `NavParentItem`, `NavChildItem`, `NavBadge` (internal) | `components/nav-main.tsx` | Merender satu grup: item biasa, induk dengan anak, anak, badge; mengelola state buka/tutup induk dan badge gabungan |
| `useNavGroups`, `nest` | `components/nav-groups.ts` | Menyusun grup dan induk-anak dari peran dan izin pengguna |
| `NavLeaf`, `NavParent`, `NavEntry` | `components/nav-main.tsx` (tipe) | Item biasa; induk (`children`, `href` opsional); gabungan keduanya |

- Induk berisi dua kontrol terpisah: tautan ke halamannya (`SidebarMenuButton` `asChild` + `Link`) dan tombol chevron (`SidebarMenuAction`). Induk tanpa izin halaman memakai `SidebarMenuButton` sebagai `button` (`aria-expanded`) dan chevron keluar dari urutan Tab.
- Anak hanya dirender saat induk terbuka; saat sidebar diciutkan anak, chevron, dan badge disembunyikan lewat `group-data-[collapsible=icon]:hidden`.
- State buka/tutup induk ada di komponen (`useState`), awalnya mengikuti item aktif; tidak ada cookie atau paket baru.
- State komponen yang wajib ada: default, hover (`--sidebar-hover`), fokus-keyboard (aturan fokus di awal dokumen ini), aktif, diciutkan (rail), terbuka/tertutup (induk).
- Label dan teks bantu: `07` §2 (baris Sidebar) dan §5 (aksesibilitas menu bersarang).
