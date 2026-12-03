# Design 04 — Komponen

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diselaraskan dengan hasil M12 (D-252..D-263) pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 November 2026 — §1 (tinggi tombol baris tabel), §7.1–§7.7 diselaraskan dengan Data Table semua daftar, bar atas, bar info, paginasi bernomor, dan pemilih tanggal [D-285..D-299]; 30 November 2026 — §14–§19 baru: kalender sesi asisten, stepper wizard, panel bertumpuk, panel detail/riwayat/walk-in [D-306..D-311]; 1 Desember 2026 — kalender asisten v2: §14 ditulis ulang (pita sesi, kotak satu baris, kotak menunggu, drag, panel daftar sesi, dialog Pindahkan), §6 varian `inline`, §7.3 catatan drag, §15.2 stepper lembut, §16.2 celah 12px, §17 kaki pending dan "Pindahkan…", §18 kartu riwayat [D-313..D-321] |
| Sumber | `[PNG]`, `[MP4]`, komponen shadcn/ui kit `[KIT]`, tasteskill *app screens* `[TASTE]`, `[PRD §11.5]`, `[DL-47]`, `[DL-48]`, `[D-252]`, `[D-255]`, `[D-261]`, `[D-263]`, `[D-285..D-299]`, kode `resources/js/components/ui/*` dan `resources/js/components/data-table/*` |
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

- **Ukuran:** default 40px (ponsel 44px), `sm` 32px hanya di dalam baris tabel **mulai 768px** (di bawah 768px tombol aksi di baris tabel tetap 44px), `icon` 40×40 di desktop dan 44×44 di ponsel. Kelas: default `h-11 md:h-10`, `icon` `size-11 md:size-10`; `sm` (`h-8`) dan `lg` (`h-10`) tidak berubah. **Tombol aksi di baris tabel [D-297]** memakai `h-11 md:h-8` (44px di bawah 768px, 32px mulai 768px) di semua tabel, termasuk panel dan tab yang kini tabel (D-289), mis. "Unduh" dan "Lihat kunjungan" (`components/medical-files/patient-medical-file-table.tsx`, `components/visits-history/staff-visit-history-table.tsx`) dan `REVOKE_BUTTON_CLASS` (`components/assistants/revoke-cells.tsx`). Kata "desktop" di kalimat lama berarti baris tabel mulai 768px. [bawaan kit 36px **diperbaiki** di `ui/button`: default (`h-11 md:h-10`, MT-T11.6-01, D-238 butir 3) dan `icon` (`size-11 md:size-10`, D-245 butir 2, dasar DESIGN.md aturan 10)]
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
  - teks 16px (wajib 16px di ponsel [DL-52]), placeholder `--placeholder`. Kolom cari daftar (`SearchField`) 16px di semua lebar, juga mulai 768px [D-300].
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

**Varian `inline` khusus kalender asisten [D-319 (4)]:** prop `variant?: 'default' | 'inline'` (bawaan `default`, perilaku di atas tidak berubah untuk tiga pemakaian lain). `inline`: segar sama; **basi** = satu baris tanpa `Alert` dan tanpa mengubah tinggi: ikon `AlertTriangle` 16px `--warning-foreground` (`aria-hidden`) + "Belum diperbarui sejak 14.31" (12px `--muted-foreground`; tanpa data: "Data belum dapat dimuat") + `Button` `link` `sm` "Muat ulang" (44px area sentuh di ponsel); wadah `role="status"` sehingga diumumkan sekali saat menjadi basi. Teks `07` §2d. Letak: §14.2.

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
  - sel 48px di ≥768px (`md:h-12`), teks 14px, padding sel `md:px-2 lg:px-3`; di bawah 768px baris (`<tr>`, grid) setinggi minimal 64px (`min-h-16`). Tinggi baris **diukur pada baris (`tr`)**, bukan pada tautan atau tombol di dalamnya; bila baris di ponsel nyata kurang dari 64px, kode yang diperbaiki, bukan harapannya [D-298];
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
- **Daftar penuh [D-291, D-294; menggantikan "kolom cari → total → tabel → `Pagination`"]:** urutan blok dari atas: **bar atas** `DataTableToolbar` (kolom cari berikon, filter halaman, "Reset"; §7.5) → **bar info** `DataTableInfoBar` ("1–10 dari N · Baris per halaman", ringkasan pilihan, "Urutkan menurut" di ponsel; §7.4) → tabel (tanpa data: judul tetap + satu baris kalimat) → **paginasi bernomor** `DataTablePagination` (§7.4). Pola ini dikemas `AdminListSection` (`components/admin/admin-list-section.tsx`) untuk halaman admin Dokter, Cabang, Teks persetujuan, dan WhatsApp: bar atas + hook + tabel + kalimat kosong + paginasi (§7.7) [D-289]. **Tanpa teks jumlah di atas daftar** ("32 pendaftaran", "{n} pasien", "{n} sesi", "{n} catatan", "{n} pengguna", "{n} lampiran/kunjungan/jadwal kontrol" di tab dan panel dihapus; hanya rentang "1–10 dari N" di bar info yang tersisa) [D-288]; fokus yang dulu jatuh ke total kini jatuh ke wadah daftar (`approval-list`, `change-request-list`). **Tidak disentuh:** "{n} lampiran" di detail kunjungan pasien (`components/visits-history/patient-visit-file-list.tsx:37`, D-192), yang bukan daftar Data Table. Tabel tanpa paginator (antrean, kondisi gigi, tiga panel `staff/visits/show`) tanpa bar info dan paginasi.
- **Tanpa data / tanpa hasil [D-273]:** tabel **tidak hilang**: judul kolom tetap tampil (≥768px; di ponsel `sr-only`) dan satu baris isi `TableEmpty` berisi pesan halaman; tanpa kata kunci = kalimat "Belum ada …"; dengan kata kunci = kalimat "tidak ada yang cocok" (teks per halaman: `07` §2a). `TableEmpty` (`ui/table`, props `columnCount`, isi bebas): `TableRow variant="empty"` (`block md:table-row`, tanpa hover) + sel `colSpan={columnCount}` dan `col-span-full` (menjangkau seluruh grid ponsel), `px-3 py-8 text-center text-muted-foreground max-md:block`, `data-slot="table-empty"` (`components/ui/table.tsx:135`). **`max-md:block` [D-290, memutuskan usulan D-277 dan bagian pertama OQ-56 (k)]:** di <768px sel menjadi blok selebar bingkai sehingga pesan kosong rata tengah di dalam bingkai; tanpa itu sel `table-cell` di dalam baris `block` menyusut sesuai isi dan pesan pendek tampak bergeser dari tengah (terukur 7px untuk "Tidak ada versi yang cocok. Periksa kata kunci." di 390px; dengan `max-md:block` 0px). Halaman memberi `<p data-test="…-empty">` tanpa kelas tampilan (diurus sel). Semua tabel daftar memakai `DataTable`, yang memasang `TableEmpty` sendiri di `TableBody` dan menerima kalimat kosong lewat prop `emptyState` (§7.1a); jumlah kolom = kolom + kolom pilih (bila ada). Pengecualian satu-satunya: `ReportTable` (`staff/reports`, bukan Data Table [D-285 (4)]) tetap ber-layout tabel di ponsel (baris `table-row`, bukan `block`), sehingga baris kosongnya memakai `TableRow variant="empty"` + `TableCell colSpan` dengan `data-slot="table-empty"` yang sama, bukan `TableEmpty` (`components/reports/report-table.tsx:69`).
- **Ringkasan di dashboard:** maks 5 baris + link "Lihat semua" di header kartu, tanpa paginasi [TASTE §7.8] — **hanya bila halaman tujuan "Lihat semua" ada** di `design/06`. Pengecualian: "Pendaftaran mendatang" di Beranda pasien menampilkan semua baris tanpa link, karena tidak ada halaman daftar pendaftaran pasien [D-36].
- Checkbox per baris: hanya pada tabel dengan aksi massal, yaitu Persetujuan dan Antrean [D-271 (4), mengembalikan butir "hanya bila ada aksi massal" yang sempat digantikan D-265]; Pasien, Permintaan perubahan, Sesi, Asisten, Undangan, Delegasi, dan Audit log tanpa checkbox (`selectable: false`); semua tabel lain (daftar admin, jadwal, riwayat, panel kunjungan, dan tabel laporan) juga tanpa checkbox (§7.1a; D-299 j6).

### 7.1a Data Table (`components/data-table`) [D-265]

**Semua tabel daftar** memakai Data Table [D-285, memperluas D-265 dari delapan halaman]; dibangun di atas `@tanstack/react-table` v9 (headless) dan `ui/table`. Halaman dan tabelnya (dicek dengan `rg -l "DataTable\b|useDataTable" resources/js`):

| Kelompok | Halaman / tabel (komponen) | Cari, paginasi, urut |
|---|---|---|
| Delapan daftar asal [D-265] | `staff/queue` (`components/queue/queue-table.tsx`); `staff/approvals` (`appointments/approval-table.tsx`); `staff/patients` (`patients/patient-table.tsx`); `staff/change-requests` (`change-requests/change-request-table.tsx`); `staff/sessions` (`sessions/session-table.tsx`); `staff/assistants` (`assistants/assistant-table.tsx`, `invite-table.tsx`); `staff/delegations` (`delegations/delegation-table.tsx`, `delegation-request-table.tsx`, `assistant-delegation-table.tsx`, `my-delegation-request-list.tsx`); `admin/audit-log` (`admin/audit-log-table.tsx`) | Cari dan paginasi bernomor kecuali antrean; urut kolom sesuai whitelist `ListSort` (antrean tanpa urut) |
| Admin [D-285, D-289] | `admin/users` (`admin/user-table.tsx`); `admin/doctors`, `admin/branches`, `admin/consent-texts`, `admin/whatsapp` (pengiriman terakhir) lewat `AdminListSection` (§7.7); `admin/tooth-conditions` (`admin/tooth-condition-table.tsx`) | Cari dan paginasi bernomor; **Kondisi gigi tanpa cari dan paginasi** (daftar referensi kecil) |
| Jadwal [D-285, D-289] | `staff/schedules`: jadwal rutin (`schedules/schedule-table.tsx`) dan pengecualian (`schedules/exception-table.tsx`, menggantikan daftar baris `exception-list`) | Cari dan paginasi bernomor per daftar |
| Riwayat [D-285, D-289] | tab Kunjungan, Lampiran, Kontrol di `staff/patients/show` (`visits-history/staff-visit-history-table.tsx`, `medical-files/patient-medical-file-table.tsx`, `follow-ups/staff-patient-follow-up-table.tsx`); `patient/visits` (`visits-history/patient-visit-table.tsx`); `patient/follow-ups` (`follow-ups/patient-follow-up-table.tsx`) | Cari otomatis minimal 2 huruf dan paginasi bernomor |
| Panel `staff/visits/show` [D-289 (2)] | tab Lampiran (`medical-files/medical-file-list.tsx`), tab Kontrol (`follow-ups/staff-follow-up-list.tsx`), "Riwayat kunjungan dari dokter lain" (`visits-history/staff-visit-history-list.tsx`) | **Tanpa cari dan paginasi** (dimuat utuh) |

- **Pengecualian [D-285 (4)]:** `staff/reports` tetap tabel laporan `ui/table` yang bergulir sendiri (`components/reports/report-table.tsx`, D-210 a; bar atas tanpa cari, §7.5) dan `patient/family-members` tetap kartu anggota keluarga (§7.2, bukan daftar berpaginasi). Ringkasan di dashboard (§7.1) dan daftar baris panel notifikasi (§8.3) bukan tabel daftar.
- **Fitur TanStack [D-265, D-286]:** `rowSortingFeature` (manual), `rowSelectionFeature`, dan **`rowPaginationFeature` dengan `manualPagination`** (`components/data-table/data-table-features.ts`; `use-data-table.ts`: `pageIndex = current_page − 1`, `pageSize = per_page`, `pageCount = last_page`, `rowCount = total`, `onPaginationChange` → `router.get`). Tanpa fitur filter atau pemilih kolom TanStack. Halaman dan jumlah baris tetap dihitung server. `defaultColumn: { enableSorting: false }` (`use-data-table.ts:116`): daftar baru tanpa urut kolom; whitelist `ListSort` tidak ditambah [D-285 (3)]. Test penjaga `lib/data-table-adoption.test.tsx` memindai semua 19 area tabel daftar (D-265, D-285, D-294; 26 test), dan berkas bar atas bersama (`search-field.tsx`, `date-range-filter.tsx`, `date-picker-filter.tsx`, `date-filter-popover.tsx`, `ui/calendar.tsx`, `ui/popover.tsx`) dijaga `components/data-table/data-table-source.test.tsx` [D-303]; `[VERIFIKASI]` halaman tambahan D-285 terjawab (30 Nov 2026, dipindai).

- **Server-driven:** data, urutan, dan halaman datang dari server. Urut, cari, filter, halaman, dan jumlah baris mengubah query string lewat `router.get` (`preserveState`, `preserveScroll`); `page` daftar itu kembali ke 1 saat urut, cari, filter, atau jumlah baris berubah; kunci lain (`q`, `date`, `doctor_id`, `per_page`, kunci daftar lain) terbawa. Keadaan urut dibaca dari URL yang sedang berlaku; `page=1` dan jumlah baris bawaan tidak ditulis ke URL. Paginasi memakai `DataTablePagination` bernomor (§7.4) di atas primitif `ui/pagination`; fitur paginasi TanStack yang dipakai hanya untuk keadaan halaman, data tetap dari server [D-286, D-294].
- **Bagian:** `useDataTable` (hook; `getRowId`, `getRowLabel`, `selectable: false` mematikan kolom pilih, `paginator` = `meta` dan `links` Laravel), `DataTable` (tabel, ringkasan pilihan, bar info dan paginasi lewat prop `pagination={{ label, testId? }}`, slot `emptyState`, prop `showSortSelect` bawaan `true`), `DataTableToolbar` (bar atas, §7.5; dipasang sekali per halaman; antrean tidak memasangnya; `url` toolbar membawa query tetap halaman, mis. `status` di permintaan perubahan; `pageKeys` = semua kunci halaman paginator yang dibuang saat cari dan Reset), `DataTableInfoBar` (§7.4), `DataTablePagination` (§7.4), `DataTableFilterSelect` (§7.5a), kunci query per daftar (`DataTableKeys = { page, sort, direction, perPage? }`; bawaan `page`, `sort`, `direction`, `per_page`; halaman multi-daftar memberi nama sendiri `<daftar>_page`, `<daftar>_sort`, `<daftar>_direction`, `<daftar>_per_page`, mis. `assistants_*`, `invites_*`, `schedules_*`, `exceptions_*`, `delegations_*`, `requests_*`, `my_delegations_*`, `my_requests_*`) [D-286 (4)]. Halaman yang memegang **dua** `DataTable` dengan satu paginator (`staff/approvals`: `useApprovalTable` memberi paginator halaman yang sama ke tabel prioritas dan tabel lainnya; kedua tabel tanpa prop `pagination` dan `showSortSelect={false}`) memasang `DataTableInfoBar` dan `DataTablePagination` sendiri sekali memakai model tabel kedua (`approval-info`, `approval-pagination`), bar info tepat di atas kedua tabel dan paginasi di bawahnya (`pages/staff/approvals/index.tsx`) [D-265 jalur C, D-291 (3)].
- **Kolom:** didefinisikan sekali (module scope) dengan `createDataTableColumnHelper`. `id` kolom yang dapat diurutkan = kunci whitelist `ListSort` di server; hanya kolom ber-`enableSorting: true` yang dapat diurutkan; `header` kolom itu wajib teks. `meta`: `cell` (kelas `<td>` termasuk penempatan grid ponsel `col-start-*`, `row-start-*`), `head` (kelas `<th>`; mis. pembungkus judul urut pada tabel padat di 768px: `[&_button]:h-auto [&_button]:whitespace-normal`, jalur E), `testId` (sufiks `data-test` sel), `hideHeader` (judul kolom Aksi hanya untuk pembaca layar). Sel panjang memakai `ExpandableText` di definisi kolom. `dataTableFeatures` tidak punya `tableMeta`, sehingga penangan aksi dan keadaan halaman dibaca sel lewat context kecil per tabel (antrean, persetujuan, sesi, asisten, delegasi; hook melempar di luar provider). Halaman dengan kolom bersyarat (mis. Kunjungan terakhir bagi yang boleh membaca klinis, `staff/patients`) memegang dua susunan kolom berreferensi tetap di module scope dan memilih salah satunya per render. Tab status (`staff/change-requests`) tetap tautan; pindah tab mereset urut, cari, dan halaman.
- **Urut kolom (desktop/tablet ≥768px):** judul kolom yang dapat diurutkan berupa `Button` ghost `sm` berikon (`ChevronsUpDown` belum diurutkan, `ArrowUp` menaik, `ArrowDown` menurun) dengan `aria-label` "Urutkan {judul}"; `aria-sort` (`ascending`/`descending`/`none`) ada pada `<th>`. Siklus: menaik → menurun → urutan bawaan halaman.
- **Urut kolom (ponsel <768px):** `<thead>` `sr-only`, sehingga tombol judul disembunyikan (tombol tak terlihat yang dapat difokus melanggar WCAG 2.4.7) dan diganti `Select` berlabel "Urutkan menurut" di atas daftar, berisi "Urutan bawaan" dan tiap kolom yang dapat diurutkan, "{judul}, menaik" dan "{judul}, menurun". Select tidak tampil bila tidak ada kolom yang dapat diurutkan.
- **Pilih baris:** hanya Persetujuan dan Antrean memakai kolom pilih; semua tabel lain (Pasien, Permintaan perubahan, Sesi, Asisten, Delegasi, Audit log, daftar admin, jadwal, riwayat, dan panel kunjungan) memanggil `useDataTable` dengan `selectable: false` (tanpa kolom pilih, tanpa `getRowLabel`, tanpa ringkasan "n dari m baris dipilih", baris memakai grid bawaan `ui/table`) [D-271 (4)]. Untuk tabel dengan kolom pilih: kolom pertama (desktop) berisi `Checkbox`; header = "Pilih semua baris di halaman ini"; tiap baris "Pilih {nama}". Di ponsel menjadi kolom grid tambahan di kanan (baris `grid-cols-[minmax(0,1fr)_auto_auto]`, sel `max-md:-col-start-2`), sehingga `col-start-1`/`col-start-2` milik halaman tidak bergeser; halaman dengan grid sendiri menambah satu kolom `auto` lewat `rowProps.className`. Area sentuh 44px di ponsel dan 40px mulai md (kotak visual tetap kecil); klik pada area itu tidak membuka baris yang `interactive`. Ringkasan "n dari m baris dipilih" (m = baris halaman ini; 14px `--muted-foreground` `tabular-nums`, tanpa live region agar polling tidak mengganggu [D-158]) di **kiri bar info** di atas tabel [D-291 (3); menggantikan "di bawah tabel, di atas paginasi"]; pada tabel tanpa paginator (antrean) tetap di bawah tabel. Pilihan adalah keadaan tampilan: terikat id baris sehingga bertahan saat data diperbarui (polling) dan di-reset saat URL berubah (pindah halaman, urut, cari). `useDataTable().select` juga memberi `ids` (id baris terpilih yang masih ada di data, urutan baris) dan `clear()` (mengosongkan pilihan) untuk aksi massal [D-271]; `DataTable` sendiri tidak berubah. `selectable: false` mematikan kolom dan ringkasannya. Kolom pilih memakan 56px (64px di ≥1024px) lebar tabel di tablet (No. RM dan jam sesi di Persetujuan boleh patah baris di lebar sedang, ≥900px tetap satu baris [D-270 butir 3]); lebar 768/1024px selebihnya `[TERBUKA OQ-51]`. Aksi untuk kotak centang hanya dua, di Persetujuan dan Antrean (bullet "Bilah aksi pilihan" di bawah) [D-271; menjawab OQ-48b, OQ-50].
- **Bilah aksi pilihan [D-271]** (`components/appointments/selected-appointments-{bar,dialog,text}`; dipakai `approval-selected-actions` dan `components/queue/queue-selected-actions`; hanya `staff/approvals` "Setujui yang dipilih" dan `staff/queue` "Tandai tidak hadir"). **Bilah:** `Card` `role="region"` `aria-label` "Aksi untuk baris yang dipilih" (`data-test="selected-appointments-bar"`), **tidak dirender bila tidak ada baris terpilih**; isi "{n} dipilih" (14px/500 `tabular-nums`) + tombol aksi (`ui/button`, tinggi kontrol bawaan kit: 44px ponsel, 40px mulai md); ponsel: teks dan tombol bertumpuk penuh lebar, ≥768px satu baris (teks kiri, tombol kanan). Bukan live region (polling antrean tidak boleh memicu pengumuman, D-158). Letak: Persetujuan di atas kedua tabel, di atas bar info (teks jumlah "n pendaftaran" sudah dihapus [D-288]), **satu bilah yang menghitung gabungan pilihan kedua tabel** (pilihan tetap terpisah per tabel; `useApprovalTable` dipanggil halaman, tabel prioritas lebih dulu); Antrean di atas tabel, memakai pilihan satu-satunya tabel. Tombol "Setujui yang dipilih" = utama (`default`); "Tandai tidak hadir" = `outline` dengan teks `text-danger-foreground` (pemicu aksi merusak di halaman biasa, §1). **Semua id terpilih dikirim**; backend melewati dan melaporkan baris yang tidak memenuhi syarat (tombol tidak dinonaktifkan menurut status baris, karena data layar bisa basi). **Dialog konfirmasi** (§8.1; `ui/dialog`): judul menyebut jumlah ("Setujui 5 pendaftaran?" / "Tandai 5 pasien tidak hadir?"), satu kalimat akibat, tombol "Kembali" (fokus awal) dan aksi ("Setujui" `default`; "Tandai Tidak Hadir" `destructive`). Daftar id **disalin saat dialog dibuka** sehingga polling atau pilihan baru tidak menggeser isinya. Saat memproses tombol aksi `disabled` + `Spinner`; galat validasi tampil sebagai `Alert` danger di dalam dialog (tanpa toast ganda, §9.4). Sukses: dialog menutup, pilihan di-reset (`clear()` kedua tabel di Persetujuan), toast ringkasan dari flash server (§9.3; `success` bila semua diproses, `warning` bila ada yang dilewati), `preserveScroll`. **Fokus setelah dialog menutup:** pemicu bila masih ada (dialog dibatalkan), selain itu Persetujuan → wadah daftar (`approval-list`, `tabIndex=-1`; dulu paragraf total `approval-count`, dihapus D-288), Antrean → kotak "Pilih semua baris di halaman ini" (pemicu sudah hilang karena bilah tidak dirender lagi). Teks: `design/07` §2c.
- **Keadaan kosong [D-273, menggantikan D-265 "slot menggantikan tabel dan paginasi"; menjawab OQ-52]:** `DataTable` selalu merender tabel; tanpa baris, `emptyState` (milik halaman, teks per halaman: `07` §2a) tampil di dalam `TableEmpty` dengan `columnCount` = kolom + kolom pilih. Tombol urut di judul kolom tetap ada; "Urutkan menurut" (ponsel) dan ringkasan "n dari m baris dipilih" tidak dirender; kotak "Pilih semua baris di halaman ini" tetap ada tetapi nonaktif dan tidak tercentang (kolom sejajar). **Paginasi dan bar info dirender seperti biasa, selalu tampil** (rentang "0 dari N" bila di luar batas; tombol yang tidak berlaku nonaktif) [D-290, menjawab OQ-52].
- **Tanpa elemen native:** hanya `ui/table`, `ui/button`, `ui/checkbox`, `ui/select`, `ui/label`, `ui/pagination`, `search-field`, dan (pemilih tanggal) `ui/popover`, `ui/calendar`; ikon `lucide-react`; teks Data Table di satu berkas (`data-table-text.ts`); teks pemilih tanggal berupa konstanta di `date-range-filter.tsx` dan `date-picker-filter.tsx` (§7.5b).
- **Sel dan tombol di dalam baris:** nama pasien yang membuka detail = `RowOpenButton` (§7.1); pada permintaan perubahan dan audit log tombol itu tidak punya `onClick` sendiri: klik atau Enter naik ke `onClick` baris sehingga mouse dan keyboard satu jalur; kotak pilih dan catatan `ExpandableText` menghentikan klik. `RowOpenButton` memakai `md:h-auto`: ukuran bawaan kit memberi `md:h-10` yang tidak ditimpa `h-auto` tanpa awalan, sehingga nama yang patah baris di 768px keluar dari kotak tombol dan menimpa baris di bawahnya [jalur C, MT-T13.3-04]. Tautan nama pasien di `staff/patients` (`Button asChild` berisi `Link`) memakai area klik yang sama: `min-h-11` di ponsel (44px) dan `md:min-h-6` mulai 768px (24px, WCAG 2.2 AA 2.5.8; sebelumnya 20px) [D-271 (5)]; tautan nama baris di ≥768px dikecualikan dari harapan 40px di `ControlSizeCleanupTest`. Chip "Field" (delegasi/permintaan) boleh membungkus teks panjang (`rounded-lg`, `whitespace-normal`) agar tabel 8 kolom muat di 768px [jalur E].
- **Teks UI [D-265, D-286, D-287, D-291, D-292, D-294] (untuk `design/07` §2):** "Urutkan menurut", "Urutan bawaan", "Urutkan {judul}", "{judul}, menaik", "{judul}, menurun", "Pilih semua baris di halaman ini", "Pilih {nama}", "{n} dari {m} baris dipilih"; Tahap 2: "Reset", "Baris per halaman", rentang "1–10 dari N", "Ke halaman N", "Halaman lainnya", "Halaman x dari y", pemilih tanggal (§7.5b). Daftar lengkap dan teks persis: `07` §2b.

### 7.2 Daftar baris (PNG P13)

- Baris 64–72px:
  - kotak ikon netral 40px (atau avatar inisial);
  - jarak 12px;
  - judul 16px/600 + deskripsi 14px abu;
  - kanan: badge/nilai/aksi.
- Pemisah `--rule` dari tepi teks sampai tepi kanan.
- Dipakai untuk: anggota keluarga, baris di panel notifikasi (§8.3), serta lampiran dan kontrol berikutnya di detail kunjungan pasien (`patient/visits/show`: `patient-visit-file-list`, `PatientFollowUpRow`). ~~lampiran, riwayat kunjungan, tindak lanjut~~ sebagai daftar data **diganti tabel** [D-289].
- ~~**Daftar baris yang berpaginasi dan bisa dicari [D-255, keputusan orchestrator jalur F1, user dapat mengubah menjadi tabel]:** tab Kunjungan/Lampiran/Kontrol di `staff/patients/show`, `patient/visits/index`, dan `patient/follow-ups/index` tetap daftar baris … dibungkus `Card`, memakai `SearchField` dan `Pagination`~~ **diganti D-289:** tab Kunjungan, Lampiran, Kontrol di `staff/patients/show`, `patient/visits`, dan `patient/follow-ups` kini Data Table bergaris (bukan `<ul>` berbungkus `Card`; baris `<tr>`), begitu juga pengecualian jadwal (`components/schedules/exception-table.tsx`; `exception-list.tsx` dihapus, `data-test` `exception-list` → `exception-table`) dan tiga panel `staff/visits/show` (§7.1a). Aksi (sakelar visibilitas, "Unduh", "Ubah", menu titik tiga, "Lihat kunjungan") pindah ke kolom; avatar inisial nama pasien tetap di kolom Pasien `patient/visits`. Wadah `patient-visits` dan `patient-follow-ups` kini `<table>`, wadah panel `<section>` (dulu `Card` role region). **Tetap daftar baris:** `patient/family-members` (kartu anggota keluarga, tanpa paginasi/cari karena jumlahnya kecil [D-285 (4)]).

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
- **Reorder:** mode "Atur urutan" dengan tombol naik/turun per baris (bisa keyboard) + kolom alasan wajib sebelum simpan [PRD QUEUE-02]. Seret-lepas (drag-and-drop) **tidak** wajib (YAGNI); bila ditambah kelak, tetap harus bisa dengan keyboard. **[Kalender asisten v2 memakai drag `@dnd-kit` untuk urut ulang dan pindah sesi, D-316, §14.11–§14.12; layar Antrean ini tetap tombol naik/turun.]**
- **Selesai [D-154, MT-T5.3-03]:** "Tandai Tidak Hadir" (bila `actions.mark_no_show`) dan "Pulihkan ke antrean" (bila `actions.restore`) = item menu baris setelah "Lihat detail"; tombol rekomendasi baris `late` kini dipasang. Dialog Tidak Hadir (destructive, fokus awal "Kembali") dan dialog Pulihkan (pemilih "Posisi di antrean": "Paling akhir" / "Setelah nomor N · nama"). Mode "Atur urutan" mengganti tabel dengan panel berisi baris `reorder.appointment_ids` saja, tombol ikon "Naikkan/Turunkan {nama}", fokus mengikuti baris + pengumuman `aria-live`, alasan inline "Alasan perubahan urutan" lalu "Kembali" / "Simpan urutan"; selama mode, "Panggil berikutnya" nonaktif beralasan. Teks persis: D-154.
- **Polling [D-158, MT-T5.5-02]:** tabel, kartu angka, dan "Sedang dilayani" ter-poll 2 dtk tanpa live region; polling tetap jalan saat mode "Atur urutan"/dialog terbuka, tetapi panel dan dialog memakai salinan baris saat dibuka sehingga urutan yang disusun, isi dialog, dan fokus tidak berubah.

### 7.4 Bar info dan paginasi bernomor (`components/data-table/data-table-info-bar`, `data-table-pagination`, `ui/pagination`) [D-255, D-286, D-290, D-294]

~~Komponen `Pagination` tautan server dengan dua tombol "Sebelumnya"/"Berikutnya", hanya tampil bila `last_page > 1`, tanpa nomor halaman, `PER_PAGE = 20`~~ **diganti D-286, D-290, D-291, D-294.** Paginasi kini dua bagian: **bar info di atas tabel** dan **paginasi bernomor di bawah tabel**; keduanya hanya ada bila tabel punya paginator (antrean, kondisi gigi, dan tiga panel `staff/visits/show` tanpa keduanya).

- **Bar info** (`DataTableInfoBar`, `data-test` `{tabel}-info`, tepat di atas tabel): satu baris `flex-wrap`. **Kanan:** rentang "1–10 dari N" (14px `--muted-foreground` `tabular-nums`, tanpa kata benda; `rangeLabel`: "0 dari N" bila halaman kosong atau di luar batas), titik pemisah dekoratif, lalu label "Baris per halaman" + `Select` (`w-20`, 44px ponsel / 40px mulai 768px) berisi **10, 20, 25, 30, 40, 50** (`PAGE_SIZE_OPTIONS`, `data-table-pagination.tsx:27`; cermin `ListPagination::PER_PAGE_OPTIONS`, keduanya harus sama). **Kiri:** ringkasan pilihan ("{n} dari {m} baris dipilih", bila ada kolom pilih) dan, di ponsel (<768px), "Urutkan menurut". Mengganti jumlah baris kembali ke halaman 1. Di ponsel bar turun baris dan tidak ada kontrol yang disembunyikan [D-291 (3)(4)].
- **Jumlah baris:** bawaan **10** (`ListPagination::PER_PAGE`, sebelumnya 20 [D-213 butir g]), maksimum **50** (`MAX_PER_PAGE`); kunci query `per_page` (halaman multi-daftar `<daftar>_per_page`). Nilai di luar pilihan (mis. `?per_page=3`, `51`) dijawab server dengan bawaan 10 tanpa galat sehingga pemilih selalu terisi; nilai bukan bilangan bulat ditolak validasi [D-286 (2), D-299 j13].
- **Paginasi bernomor** (`DataTablePagination`, `data-test` `{tabel}-pagination`, `aria-label` nav "Halaman daftar {objek}" per halaman: `07` §2a, tepat di bawah tabel): `« ‹ Sebelumnya 1 … 4 [5] 6 … 12 Berikutnya › »`. Nomor yang tampil = halaman pertama dan terakhir + satu tetangga halaman aktif (`pageItems(current, count, siblings = 1)`); celah tepat satu halaman diisi nomornya, celah lebih lebar menjadi elipsis berisi teks `sr-only` "Halaman lainnya". Halaman aktif `aria-current="page"` (tombol `outline`, lainnya `ghost`); tombol nomor ber-`aria-label` "Ke halaman N"; tombol lain "Ke halaman pertama", "Ke halaman sebelumnya", "Ke halaman berikutnya", "Ke halaman terakhir". Tombol berupa `<button type="button">`, bukan tautan (halaman diganti lewat `router.get` dari TanStack, tidak lewat `href`).
- **Pola lebar [D-294 (2)]:** di bawah 640px `‹ Halaman 5 dari 12 ›` tanpa nomor (agar tidak bergulir ke samping); mulai **640px** nomor halaman dan teks "Sebelumnya"/"Berikutnya" tampil; mulai **768px** tombol pertama/terakhir («/») ikut tampil. Tombol 44px di ponsel dan 40px mulai 768px (`size-11 md:size-10`, `min-w-11 md:min-w-10`, `ui/pagination`).
- **Selalu tampil [D-290, menggantikan "hanya tampil bila `last_page > 1`" dan D-273 (2); menjawab OQ-52]:** paginasi tampil setiap kali tabel punya paginator, termasuk satu halaman, nol baris, dan halaman di luar batas (mis. `?page=99`: tombol yang tidak berlaku nonaktif, rentang "0 dari {total}"); jalan kembali dari halaman di luar batas = tombol "Ke halaman terakhir" (mulai 768px) atau nomor halaman terakhir (mulai 640px).
- **`ui/pagination`** (`components/ui/pagination.tsx`) hadir lagi sebagai primitif shadcn dengan teks Indonesia (`Pagination`, `PaginationContent`, `PaginationItem`, `PaginationLink`, `PaginationPrevious`, `PaginationNext`, `PaginationEllipsis`) [D-294 (4)]; tipe `PaginationMeta` dan `PaginationLinks` tetap di `components/paginated.ts`, `DEFAULT_PAGE_SIZE = 10`. ~~props `meta`/`links`/`label` tautan server~~ komponen lama tidak ada lagi. Hanya `DataTablePagination` yang memakainya.
- ~~**Tanpa nomor halaman dan elips** `[TERBUKA]` (usulan jalur D)~~ **terjawab D-294:** paginasi bernomor dengan elips seperti di atas.
- ~~Satu konstanta `ListPagination::PER_PAGE = 20`~~ diganti bawaan 10 dan pilihan di atas [D-286].

### 7.5 Bar atas dan kolom cari (`DataTableToolbar`, `SearchField`) [D-255, D-287, D-291]

**Bar atas** (`DataTableToolbar`, `components/data-table/data-table-toolbar.tsx`, `data-test` bawaan `data-table-toolbar` atau milik halaman) = satu baris `flex-wrap` di atas tabel, urutan DOM = urutan tampilan: kolom cari berikon → filter halaman (slot `filters`) → "Reset". Di ponsel bar turun baris dan **tidak ada kontrol yang disembunyikan**; di layar lebar tetap satu baris selama muat [D-291 (1)(4)]. Komponen filter per halaman hanya mengisi slot `filters` (mis. `SessionFilters`, `ApprovalFilters`, `AuditLogFilters`, `ReportFilters`; `UserFilters` merender `DataTableToolbar` dengan cari `q` + Role); tidak ada salinan logika toolbar per halaman [D-291 (5)]. Tanpa prop `search` bar hanya memuat filter (Laporan, D-295). `DataTableFilterItem` membungkus satu kontrol di slot: ponsel tumbuh mengisi baris (`basis-40`, dua kolom bila muat), mulai 768px selebar isinya; `wide` (rentang tanggal) satu baris sendiri di ponsel (`basis-full sm:basis-64`). Laporan: di bawah 768px keempat filter pilihan selebar penuh, satu per baris, agar "{label}: Semua" tidak terpotong (`report-filters.tsx`, wadah `grid basis-full md:contents`) [D-302].

- **Kolom cari** (`SearchField`, `components/search-field.tsx`): `<form role="search">` berisi `Label` **`sr-only`** (nama aksesibel, mis. "Cari pasien"), `Input type="search"` berlatar `--card` dengan **ikon cari** (`Search` 16px) di dalam kolom di kiri, dan placeholder; **tanpa tombol "Cari"** [D-287 (1), menggantikan tombol `outline` "Cari" dan `max-w-180`]. Lebar: penuh di ponsel, `md:w-96` (384px) mulai 768px (`data-table-toolbar.tsx:71`). Saat memuat, ikon cari berganti spinner `aria-label` "Memuat hasil" di tempat yang sama (tata letak tidak bergeser).
- **Cari otomatis** [D-287]: kata cari dikirim **300 ms** setelah berhenti mengetik (`LIST_SEARCH_DEBOUNCE_MS`, `components/list-search.ts`); **Enter** mengirim langsung. Kata yang sama dengan yang berlaku atau sedang diminta tidak dikirim ulang; kata kosong atau hanya spasi dikirim sebagai kosong sehingga `q` dibuang dan daftar penuh tampil. Kunjungan memakai `preserveState`, `preserveScroll`, dan `replace: true` (tombol Kembali tidak melewati tiap pencarian). Parameter `q` (audit log: `causer`, filter "Pengguna" D-218). Filter lain bertahan lewat prop `params`; `page` semua daftar dibuang sehingga hasil kembali ke halaman 1. Logika jeda hanya di `useDebouncedSearch` (`hooks/use-debounced-search.ts`), dipakai `SearchField` dan filter "Pengguna" audit log. **Balapan cari + filter [D-287 (4)]:** bila pengguna mengetik lalu dalam jeda mengganti filter, jeda dibatalkan; setelah kunjungan filter selesai, kata cari terkini dikirim sekali lagi dengan filter baru.
- **Minimal 2 huruf [D-287 (2)]** di halaman pasien, riwayat, dan kontrol (`staff/patients`, tab `staff/patients/show`, `patient/visits`, `patient/follow-ups`): `PATIENT_LIST_SEARCH_MIN_LENGTH = 2` (cermin `PatientSearchListRequest::MIN_LENGTH`); kata cari tidak kosong yang lebih pendek tidak dikirim.
- **"Reset" [D-291 (1), menutup `[TERBUKA]` "tanpa tombol Hapus" (usulan D, F1, F2a)]:** tombol `ghost` berikon X (`data-test` `{data-test bar}-reset`, teks "Reset") yang **tampil hanya bila kunci cari atau salah satu `filterKeys` ada di URL**. Membuang kata cari, `filterKeys`, dan kunci halaman semua daftar; mempertahankan urut dan `per_page`; `replace: true`; setelah selesai fokus pindah ke kolom cari. Kembali ke daftar penuh tidak lagi berarti "kosongkan kolom lalu Cari".
- **Batas panjang** (satu sumber di `components/list-search.ts`, kembar `app/Http/Requests/SearchListRequest`): bawaan 100 karakter (`LIST_SEARCH_MAX_LENGTH`; `q` boleh kosong); daftar pasien, riwayat, dan kontrol 150 (`PATIENT_LIST_SEARCH_MAX_LENGTH`; `PatientSearchListRequest`: min 2, pesan "Ketik minimal 2 huruf.") [jalur G].
- **Galat server** untuk `q` tampil di bawah kolom (`InputError`, `aria-invalid`, `aria-describedby`) dan fokus pindah ke kolom (§2.1).
- Kata `LIKE` dianggap teks (`%`, `_`, `\` di-escape). Cakupan data pencarian tiap halaman: `06-screens.md`; pencarian pasien petugas tetap seluruh klinik, identitas saja [D-128, D-132].
- Label dan placeholder per halaman: `07` §2a. **Tidak berlaku** untuk pencarian pasien di halaman walk-in (`components/booking/walk-in-patient-field.tsx`, pemilih pasien, bukan daftar): tombol "Cari" tetap [D-287 (5), D-129 butir 2b].

### 7.5a Filter pilihan berlabel (`DataTableFilterSelect`) [D-291]

- Komponen `DataTableFilterSelect` (`components/data-table/data-table-filter-select.tsx`) di slot `filters` bar atas: **label di dalam pemicu**, teks pemicu "{label}: {nilai}" (`filterTriggerLabel`), mis. "Dokter: Semua", "Role: Semua", "Jenis log: Semua", "Cabang: Semua". Daftar pilihan tetap "Semua dokter", "Semua role", "Semua jenis log" (`allLabel`); di pemicu pilihan "semua" tampil "Semua" (`ALL_FILTER_VALUE`). Memilih "Semua" membuang parameter dari URL.
- **Aksesibilitas:** tanpa `Label` terlihat di atas kontrol; nama aksesibel = `aria-label` pemicu = label ("Dokter"), nilai dibacakan dari isi pemicu (peran combobox tidak mengambil nama dari isi). Galat server di bawah pemicu (`InputError`, `aria-invalid`, `aria-describedby`, §2.1).
- **Ukuran:** teks 16px, tinggi 44px di ponsel dan 40px mulai 768px (`SELECT_TRIGGER`), `min-w-0 md:w-auto md:max-w-72`. Langsung berlaku saat berubah, tanpa tombol Terapkan; kembali ke halaman 1; kata cari, urut, dan jumlah baris terbawa.
- Status Permintaan perubahan tetap **tab tautan** "Menunggu" dan "Selesai" (`components/change-requests/change-request-status-tabs.tsx`), bukan filter berlabel [D-177; D-299 i7]. Chip anggota keluarga di `patient/visits` tetap di atas bar atas, bukan bagian bar, dan tidak membawa `q`/`per_page` saat dipindah [D-299 i8, j5].

### 7.5b Pemilih tanggal (`DateRangeFilter`, `DatePickerFilter`) [D-292, D-293, D-299]

- **Kerangka bersama** `DateFilterPopover` (`components/date-filter-popover.tsx`, berkas sendiri yang dipakai `DateRangeFilter` dan `DatePickerFilter` [D-303]; sebelumnya di `date-range-filter.tsx`): satu tombol `outline` berlabel di dalam — "{label}: {nilai}", mis. "Tanggal: 7 hari terakhir" — berikon kalender di kiri dan chevron di kanan, membuka popover (`ui/popover`, bayangan `--shadow-float`) berisi grup **"Pilihan cepat"** (`role="group"`; di kiri mulai 768px, di atas dalam tiga kolom di ponsel; tombol `aria-pressed`, yang aktif berlatar `--secondary`, tebal, dan bercentang mulai 768px) dan kalender (kanan). **Esc** menutup dan fokus kembali ke tombol (Radix Popover). Galat server di bawah tombol (`aria-invalid`, `aria-describedby`). Tombol penuh lebar di ponsel, selebar isinya mulai 768px; tinggi tombol bawaan kit (44px / 40px).
- **Rentang** `DateRangeFilter` (Audit log: `date_from`/`date_to` dikirim sebagai pasangan, boleh dikosongkan; Laporan: `required`, `maxDays` 366): pilihan cepat **Hari ini, 7 hari terakhir, 14 hari terakhir, 30 hari terakhir, 90 hari terakhir** (N hari terakhir = hari ini − (N−1) … hari ini) dan **Kustom**. Kalender mode `range`: **dua bulan mulai 768px, satu bulan di ponsel** (`numberOfMonths`), Senin di awal pekan, locale Indonesia. Klik tanggal X lalu Y = rentang X–Y (urutan dibalik otomatis); klik tanggal yang sama dua kali = satu hari. Kalimat bantuan setelah tanggal pertama diklik (`aria-live="polite"` di bawah kalender): "Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari." Pilihan cepat atau rentang lengkap **langsung berlaku dan menutup popover**; nilai yang sama tidak dikirim ulang. Teks tombol = nama pilihan cepat bila rentang sama persis ("Tanggal: 7 hari terakhir"), selain itu rentang ("Tanggal: 1 Nov – 12 Nov 2026"; satu hari "12 Nov 2026"; tahun berbeda "28 Des 2026 – 3 Jan 2027"; `formatCalendarRange`); tanpa nilai "Tanggal: Semua tanggal". **"Hapus tanggal"** (`ghost`, di bawah kalender) hanya bila ada nilai **dan** filter tidak `required`. **`maxDays`:** pilihan cepat yang lebih panjang dari `maxDays` nonaktif; kalender membatasi pilihan ±(maxDays−1) hari dari tanggal pertama.
- **Satu tanggal** `DatePickerFilter` (`components/date-picker-filter.tsx`): kerangka dan kalender yang sama, mode `single`, pilihan cepat **Hari ini** dan **Besok**; teks tombol = nama pilihan cepat atau tanggal ringkas ("Tanggal: 12 Nov 2026"). Persetujuan tidak `required`: "Semua tanggal" + "Hapus tanggal", kosong = semua tanggal [D-121]; Sesi `required` (selalu ada satu tanggal, tanpa "Hapus tanggal"). Id `#filter-date`, `#filter-doctor`, `#filter-branch` di Sesi tetap ada, kini tombol/combobox.
- **"Hari ini"** menurut zona klinik (shared prop `clinicTimezone`); helper `todayInZone`, `addCalendarDays`, `calendarDateToLocal`, `localToCalendarDate`, `formatCalendarRange` di `lib/format-date.ts`.
- **Kalender** (`components/ui/calendar.tsx`, di atas `react-day-picker` v10; paket dan alasan: D-293): **sel 44px di ponsel dan 36px mulai 768px** (`--cell-size: --spacing(11)` dan `md:--cell-size: --spacing(9)`, `calendar.tsx:32`; 36px di bawah tinggi kontrol 40px tetapi memenuhi WCAG 2.2 AA 2.5.8 ≥24px, menurut catatan sesi tabel [D-299 i3]). **Penanda hari ini** = isian `--brand-pink-soft` bertuliskan teks gelap `--foreground` (`calendar.tsx:114`; bukan teks pink, DESIGN.md aturan 3) [D-299 i1]. Ujung rentang `--primary` bertuliskan `--primary-foreground`, tengah rentang `--primary-soft` bertuliskan `--foreground` (teks primer di atas primer-lembut di bawah 4.5:1); hari di luar bulan dan hari nonaktif `--muted-foreground`; fokus = cincin `--ring` bawaan `Button` (D-114).
- **Isian tanggal di form dan sheet tidak berubah** — `follow-up-sheet`, `exception-sheet`, `session-sheet`, `family-member-sheets` tetap `type="date"` [D-292 (5)].
- **Teks UI:** `07` §2b.

### 7.6 Tampilkan selengkapnya (`ExpandableText`) [D-255]

- Komponen `ExpandableText` (`components/expandable-text.tsx`) untuk sel teks panjang (alamat, alasan, catatan): teks dipotong dua baris (`line-clamp-2`); tombol `Button` varian `link` **"Tampilkan selengkapnya"** / **"Tampilkan lebih sedikit"** muncul **hanya bila teks benar-benar terpotong** (diukur `scrollHeight > clientHeight`, diukur ulang lewat `ResizeObserver` karena lebar 390 dan 1440px berbeda). Setelah dibuka, tombol tetap ada.
- Aksesibel: `aria-expanded`, `aria-controls` ke teks; teks lengkap selalu ada di DOM.
- Catatan perilaku: jeda baris di teks tidak dipertahankan `[TERBUKA]` (catatan F2b: `ExpandableText` perlu opsi bila jeda baris penting); tombol tidak membungkus (`nowrap`) sehingga memaksa lebar kolom minimum di tabel padat — pemanggil menimpa dengan kelas turunan (mis. sel Alasan di tabel permintaan delegasi).

### 7.7 Pola halaman daftar [D-255]

- **Halaman admin:** `AdminListSection` (`components/admin/admin-list-section.tsx`) = bar atas (`DataTableToolbar` dengan kolom cari `q`) → `useDataTable` + `DataTable` dengan bar info dan paginasi bernomor (§7.4) → kalimat kosong di dalam tabelnya (D-273): "Belum ada …" (prop `emptyText`) bila tanpa `q`, "Tidak ada {objek} yang cocok. Periksa kata kunci." bila ada; tanpa teks jumlah [D-288, D-289]. Dipakai `admin/{branches,doctors,consent-texts,whatsapp}`; aksi baris lewat context milik tabelnya masing-masing. `admin/users` memakai `UserFilters` (bar atas: cari `q` + filter berlabel "Role: Semua" + Reset, §7.5a) dan `UserTable`; props `users` = `{data, meta, links}` (Resource collection) dan `filters: {q, role}` [D-289 (4)]. `admin/audit-log` memakai **Data Table** (§7.1a, D-265) dengan bar atas sendiri: kolom cari "Pengguna" (kunci `causer`, bukan `q`), filter berlabel "Jenis log: Semua", dan rentang tanggal `DateRangeFilter` (§7.5b), lalu Reset; filter yang berganti membawa `sort`/`direction` dan `per_page` yang berlaku dan mengembalikan halaman ke 1; props `logs` = `{data, meta, links}` seperti halaman daftar lain.
- **Halaman dengan lebih dari satu daftar** (`staff/delegations`, `staff/assistants`, `staff/schedules`): satu `DataTableToolbar` menyaring semua daftar halaman itu (`pageKeys` memuat kunci halaman semua daftar); tiap daftar punya bar info, paginasi, dan nama halaman paginator sendiri (`delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`, `assistants_page`, `invites_page`, `schedules_page`, `exceptions_page`) sehingga tidak saling menimpa, serta kunci jumlah baris sendiri (`<daftar>_per_page`: `assistants_per_page`, `invites_per_page`, `delegations_per_page`, `requests_per_page`, `my_delegations_per_page`, `my_requests_per_page`, `schedules_per_page`, `exceptions_per_page`) [D-286 (4)]; cari membawa kunci lain dan membuang semua `*_page`. Daftar yang dapat diurutkan punya juga kunci urut sendiri (`<daftar>_sort`, `<daftar>_direction`, mis. `assistants_sort`, `invites_direction`, `my_requests_sort`); `q` membuang semua `*_page` tetapi mempertahankan semua `*_sort`/`*_direction` [D-265]. `staff/schedules` membawa `?tab=` bersama kunci tersebut (hanya bila sudah ada di URL; tab bawaan Jadwal rutin tidak ditulis ke URL saat cari [D-301]); tab Toleransi keterlambatan tanpa bar atas.
- **Tanpa paginasi/cari:** `staff/queue` (dibatasi per sesi; tetap Data Table tanpa urut, cari, paginasi, §7.3), `admin/tooth-conditions` (daftar referensi kecil, `get()` di `ToothConditionController`; Data Table tanpa cari dan paginasi [D-285 (2)]), dan tiga panel `staff/visits/show` (dimuat utuh; Data Table tanpa cari dan paginasi [D-289 (2)]). Bukan Data Table: `staff/reports` (agregat; `ui/table` bergulir sendiri; bar atas tanpa cari dan tanpa bar info/paginasi [D-295]) dan `patient/family-members` (kartu, §7.2) [D-285 (4)].
- **Urutan awal** ditetapkan server secara deterministik (nama lalu `id`, atau terbaru dulu); urut kolom hanya pada Data Table yang kolomnya ber-`enableSorting: true` (§7.1a, D-265) dan tetap berakhir pada urutan awal itu sebagai kunci terakhir (`ListSort`); daftar yang ditambah D-285 tanpa urut kolom (`ui/table` sendiri tidak punya kontrol urut oleh pengguna). Tanpa N+1 (eager loading, agregasi di SQL; dibuktikan test jumlah query per halaman).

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

- **[Keadaan 11 Nov 2026; diubah D-293 (30 Nov 2026): kini `ui/popover.tsx` dan `@radix-ui/react-popover` ada, dipasang untuk pemilih tanggal (§7.5b); panel notifikasi tetap memakai `@radix-ui/react-dialog` seperti di bawah (`components/notifications/notification-bell.tsx`), tidak dipindah ke `ui/popover`.]** `ui/popover.tsx` **tidak ada** di kit dan paket `@radix-ui/react-popover` tidak ada di `package.json` maupun `node_modules`. Generator shadcn (style `new-york`, `components.json`) akan memasang paket npm baru di luar `02-trd.md` §2, jadi **tidak dipakai** (AGENTS §4). Penggantinya: `Root`/`Trigger`/`Content`/`Title` dari `@radix-ui/react-dialog` (sudah terpasang) dalam mode modal, **tanpa Portal dan Overlay**, panel diposisikan di wrapper `relative` lonceng. Trigger memberi `aria-haspopup="dialog"` + `aria-expanded`; Esc/klik luar menutup dan fokus kembali ke lonceng; fokus terkurung di panel; tanpa kunci scroll (kunci scroll Radix ada di Overlay).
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

## 14. Kalender sesi asisten (`components/assistant-calendar/*`) [D-306, D-307, D-309, D-310; v2: D-313..D-321]

Halaman `staff/assistant-dashboard` (hanya peran asisten, D-307). Anatomi visual dari V3 §2.1 (kalender referensi per jam) dan audit A1 (v2, `storage/logs/orca/kalender-asisten-v2/A1-AUDIT.md` §5–§9); isi dan istilah dari domain kita. **Kartu sesi untuk booking pasien dan walk-in tidak berubah** (`session-card`, §11). Nilai ukuran/warna: `02` §4 (`--now-line`), §7.4 (geometri), §7.5 (gerak), §8 (`--unavailable-pattern`). Kontrak data: `03` §2.2 "Kalender dashboard asisten" dan "Kontrak kalender asisten v2". Tipe: `resources/js/types/assistant-calendar.ts`.

**Catatan revisi v2 (1 Des 2026):** §14.1, §14.2, §14.4, §14.5, dan §14.9 **ditulis ulang**; teks v1 dihapus dari bagian itu karena diganti keputusan yang disebut di judul tiap bagian (teks v1 tetap di riwayat git, commit `122406a`). §14.11–§14.13 baru. Bagian lain diubah di tempat dengan tanda "[diganti D-3xx]".

### 14.1 Susunan halaman [diganti D-315, D-319]

Dari atas, di dalam lembar konten (`03` §2.3):

1. `h1` "Dashboard" **`sr-only`** (tetap ada untuk pembaca layar, `<title>`, dan breadcrumb; tidak tampak, di semua lebar) [D-319 (5)];
2. **toolbar** (§14.2);
3. baris kesegaran kecil di bawah toolbar (§14.2);
4. **bingkai kalender** (§14.3–§14.8).

**Tanpa banner BOOK-17** [D-315]: pengingat pendaftaran menunggu dipenuhi oleh **kotak menunggu** di kalender (§14.5a) dan tombol **"N menunggu"** di toolbar. Tidak ada kartu angka dan daftar "Sesi hari ini" (D-307). Kalender mulai ±y=200 di 1440×900 (A1 §9).

### 14.2 Toolbar [diganti D-315, D-319]

**Satu baris di ≥1280px (`xl`); dua baris di bawahnya** (baris 1: navigasi tanggal; baris 2: tampilan + filter + menunggu). Tidak ada kontrol yang disembunyikan. Urutan DOM = urutan tampilan:

| Posisi | Elemen | Spesifikasi |
|---|---|---|
| Kiri | **"N janji temu"** | Tetap seperti v1: kotak ikon 40px `--primary-soft` + ikon `CalendarDays` `--primary` (pengecualian `02` §9, D-312 U4 (d)), angka `text-2xl` 700 `tabular-nums`, label 14px `--muted-foreground`. N = `appointment_count` (pending **tidak** dihitung). Live region `aria-live="polite"` `aria-atomic="true"` pada angka, diumumkan hanya saat berubah karena polling (R0 W2) |
| Tengah | **Hari ini**, **‹ ›** | Seperti v1 (`Button` `outline`; panah `aria-label` "Hari sebelumnya"/"Hari berikutnya", Week "Pekan …"; 44px ponsel, 40px ≥768px); "Hari ini" nonaktif bila `date` = `calendar.today` |
| Tengah | **Tanggal sebagai judul** | Teks 20px/600 `--foreground` ("Selasa, 1 Desember 2026", `formatLongDate` zona sumbu; Week: rentang "30 Nov – 6 Des 2026") yang **juga pemicu pemilih tanggal**: `Button` `ghost` (tanpa bingkai field) + ikon `ChevronDown` 16px membuka popover kalender yang sama dengan `DatePickerFilter` (§7.5b, `required`); `aria-label` "Tanggal: {tanggal lengkap}, ubah tanggal". Memilih tanggal = kunjungan Inertia `date` (seperti v1). Popover ini **tanpa** pilihan cepat "Hari ini/Besok" milik `DatePickerFilter` (toolbar sudah punya tombol "Hari ini"); kalendernya sama (K2-LAPORAN §7) |
| Kanan | **Hari / Minggu** | Seperti v1 (`ToggleGroup` segmented, `radiogroup`) |
| Kanan | **Dokter** | Seperti v1 (`DataTableFilterSelect`; perilaku Week D-311 (6a)). **Di ponsel (<768px) pada Hari wajib satu dokter** (D-319 (7)). **Pelaksanaan K2 (tafsiran disetujui orchestrator, D-324):** di ponsel pemilih dokter **tanpa pilihan "Semua dokter"**, memakai `ui/select` kit dengan kelas `SELECT_TRIGGER`/`SELECT_ITEM` (karena `DataTableFilterSelect` selalu memuat "Semua"); kolom **disaring di klien** ke dokter terpilih, atau dokter pertama bila filter kosong; **tanpa perubahan URL otomatis** saat ukuran layar berubah |
| Kanan | **"N menunggu"** [D-315] | `Button` `outline` `sm` (32px ≥768px, 44px ponsel) berisi titik 8px `--warning-solid` (`aria-hidden`) + "{N} menunggu" `tabular-nums`; tautan ke `staff.approvals.index`; `aria-label` "{N} pendaftaran menunggu persetujuan, buka Persetujuan". N = `pendingApprovalsReminderCount` (D-123). **Disembunyikan bila 0.** Jalan pintas untuk pending di tanggal/dokter lain yang tidak tampil |

**Kesegaran** [D-319 (4)]: satu baris **di bawah toolbar, rata kanan**, 12px `--muted-foreground`, tinggi tetap (`min-h-5`): segar = titik `--success-solid` + "Diperbarui 10.03.08"; basi = ikon `AlertTriangle` 16px `--warning-foreground` + "Belum diperbarui sejak 10.03" + `Button` `link` `sm` "Muat ulang" — **sebaris, tanpa kotak `Alert`, tanpa mengubah tinggi** (≥ 768px). **Pengecualian ponsel (R2-REVIEW R11, D-325):** di < 768px tautan "Muat ulang" setinggi 44px (`min-h-11 md:min-h-0`, target sentuh `07` §5), jadi baris kesegaran **boleh membesar ke 44px saat basi**; target sentuh menang atas tinggi tetap. Lewat **varian `inline` `FreshnessIndicator`** (§6) yang **hanya dipakai kalender**; tiga pemakaian lain (`queue-today-card`, `live-session-card`, `staff/queue/show`) tetap varian bawaan. `timeZone` = zona sumbu; reload periodik 10 detik (seperti v1, `03` §2.2), dijeda selama drag/dialog/simpan (D-316 (7)).

Tanpa tombol "Filters" referensi, tanpa ikon aktivitas/gear/pencarian global (tidak ada di PRD).

### 14.3 Bingkai, header kolom, dan sumbu jam

- **Bingkai kalender:** seperti v1 — `Card` tanpa padding (`rounded-2xl`, border `--border`, `overflow-x-auto`), satu-satunya kontainer gulir mendatar; hanya kolom sumbu jam menempel kiri; header tidak menempel vertikal (D-311 (6b)); tinggi mengikuti isi; isi interaktif berjarak ≥4px dari tepi bingkai.
- **Header kolom:** seperti v1 (avatar gradien `doctor_id % 5`, nama dokter 14px/600 dengan nama lengkap di `title`, "Pasien hari ini: **N**"; Week: hari + tanggal + "N pasien", hari ini `--brand-pink-soft`).
- **Sumbu jam [diganti D-314]:** satu jam = **`--calendar-hour-height` 80px tetap** (`02` §7.4); **tidak ada lagi skala dinamis** (aturan sesi terpendek D-312 U6, `hourHeightStyle`, `HEADER_UNITS`, `CARD_UNITS` dicabut); satu skala untuk pita, garis jam, dan garis waktu. ±8 jam terlihat di 1440×900. Label jam penuh `w-14` `tabular-nums`, label penutup tetap (D-311 (6d)); rentang tampil: **Minggu** = `axis` server (seperti v1); **Hari [D-378 (c), D-379]** = dihitung di klien dari **kolom yang tampil** (`dayAxis`, `calendar-geometry.ts`): jam bulat `floor(awal sesi pertama)` .. `ceil(akhir sesi terakhir)` dari semua sesi kolom itu, **termasuk sesi kosong yang disembunyikan** (D-328/D-329: pita samar saat drag tetap di dalam sumbu), dipotong 0–24, **tanpa jam tambahan** (aturan sama dengan server; keputusan user "mulai dari sesi pertama" dilaksanakan begini karena server sudah mulai di sesi pertama, jawaban orchestrator `msg_fdfefccf5cee`). Memperbaiki ponsel Hari satu dokter (kolom difilter di klien, sumbu server dari semua dokter). Tanpa sesi di kolom yang tampil = `axis` server (pola "Tidak ada sesi"/Cuti tetap). Garis/bubble jam sekarang di luar sumbu tidak digambar (seperti sebelumnya); polling menghitung ulang sumbu dari props. **Celah panjang di antara sesi tetap** (skala rata 80px/jam, blok "Tidak tersedia"; jawaban user, D-378). Garis jam penuh **1px `--border`**, **tanpa garis setengah jam** [diganti D-361; sebelumnya `--table-border` 1px + setengah jam putus-putus `--rule`]; pembatas kolom 1px `--border`; header kolom ponsel `px-4` (teks 16px dari tepi layar, D-361). **Label jam sumbu disembunyikan** (`invisible`, tetap di DOM) bila **gelembung jam sekarang bertumpuk dengan kotak teks label** (A1 #15; §14.7) [D-379 (d), K5 putaran 2; dulu "< 16px dari garis jam", yang membiarkan gelembung menimpa teks pada 12–21 menit lewat jam bulat]: teks label jam biasa 4–20px di bawah garisnya (`pt-1`, `text-xs`), label penutup 4–20px di atas garis akhir (`pb-1`); gelembung ±8px + ruang kosong 2px (`HOUR_LABEL_OFFSET_PX`, `HOUR_LABEL_HEIGHT_PX`, `NOW_BUBBLE_HALF_PX`, `NOW_LABEL_GAP_PX`, `nowCoversHourLabel`). Label jam biasa tersembunyi ±4 menit sebelum s.d. 22 menit setelah jamnya; label penutup 0–22 menit sebelum jam akhir.

### 14.4 Sesi tanpa wadah ("pita sesi") [diganti D-360..D-371; sebelumnya D-313, D-317, D-318; sesi kosong D-328, D-329]

**D-360 (keputusan user 2 Des 2026):** tidak ada lagi pita abu. Istilah "pita sesi" di dokumen ini kini berarti **rentang waktu sesi di kolom** (kelompok tanpa permukaan), bukan kotak berlatar. Satu-satunya permukaan di grid adalah kotak pasien (§14.5/§14.5a) dan blok Tidak tersedia/Cuti (§14.6).

- **Sesi kosong tidak digambar [D-328]:** pita tanpa satu kotak pun (janji temu tampil + pending; `isEmptySession`, `calendar-drag.ts`) **tidak dirender saat diam** di Hari dan Minggu, desktop dan ponsel, termasuk sesi yang sudah lewat: tanpa pita, label, area/chip "Daftarkan", teks alasan, maupun perhentian Tab. Sesi berisi pending saja atau pasien berstatus akhir (Selesai, Tidak Hadir) tetap tampil. Server tetap mengirim semua sesi (`03` §2.2). Tempat sesi kosong berlatar kolom biasa (garis jam), **bukan** pola "Tidak tersedia": celah §14.6 tetap dihitung dari semua sesi. Kolom yang semua sesinya kosong tetap tampil (header + kolom) tanpa teks baru. **Lajur sesi beririsan [diganti D-329]:** saat diam dihitung **hanya dari sesi yang tampil**, jadi pita berisi tidak menyisakan lajur lowong untuk sesi kosong tersembunyi (lebar penuh bila tidak ada sesi tampil lain yang beririsan); saat drag dihitung dari **semua pita yang dirender** (termasuk pita samar §14.11), sehingga sesi beririsan berbagi lajur. Pergeseran saat drag dimulai hanya terjadi bila ada sesi kosong beririsan, dan diterima (D-329). Walk-in ke sesi kosong lewat menu "Daftar walk-in" (`staff/walk-in/create`, `03-layout-navigation` §2.1). Akibatnya area/chip "Daftarkan" di pita **tanpa pendaftaran** (baris `n = 0` aturan muat dan tabel contoh "0, ya") tidak lagi tampil di kalender; aturan muat murni `fitSessionBoxes` tetap utuh dan baris `n = 0` tanpa walk-in kini hanya dipakai pita samar saat drag (label bila muat).

- **Posisi:** `--slot-top`/`--slot-height` dari `start_minute`/`end_minute` × `--calendar-hour-height` ÷ 60 (D-314). Wadah lajur `inset-x-0.5` di kolom dan tiap sesi `px-0.5`, jadi **kotak berjarak 4px dari pembatas kolom dan 4px antar-lajur** [D-361]; sesi beririsan berdampingan maks. 4 lajur (seperti v1, D-311 (6c)).
- **Tampilan [D-362]:** wadah sesi **tanpa latar, garis, radius, atau bayangan**; `flex flex-col gap-1 py-1` (ponsel kontrol tunggal `py-0`; ringkasan kolom sempit `py-0.5`, D-372), **tanpa `overflow-hidden`** agar cincin fokus kotak tidak terpotong (D-374). **Baris kepala** `h-4` (16px): kiri **label sesi** "09.30–10.00 · 5/5" (jam zona cabang, tanpa singkatan zona bila sama dengan sumbu; `filled_capacity`/`capacity`, termasuk pending), 12px/500 **`--muted-foreground` 7.41 di putih** `tabular-nums`, satu baris, elipsis, **tanpa latar**; kanan tombol teks bila letaknya "kepala" (aturan muat). Cabang, status sesi, "Sedang berjalan", "Penuh", dan "Berlanjut…" tetap di **`title`** dan **`aria-label`** sesi ("Sesi {jam}–{jam} {zona}, {doctor_name}, {cabang}, {state_label}, terisi {n} dari {m}"; `07` §2d) dan kepala panel daftar sesi (§14.12).
- **Isi:** kotak janji temu (§14.5) satu per pendaftaran, **urut `sort_order` lalu `id`** (D-317 (i)), lalu kotak menunggu (§14.5a) urut waktu daftar (D-313 (ii)). Jarak kepala→kotak dan antar-kotak **4px** (`gap-1`) [D-362; sebelumnya 8px]. **Tidak ada gulir di dalam sesi** (tanpa `overflow-y-auto`, tanpa `tabindex` region) [D-313].
- **Aturan muat [D-371; menggantikan aturan D-325]**, deterministik dari tinggi sesi `H` (px, = menit × 80 ÷ 60):
  - **Ukuran** (konstanta `calendar-geometry.ts`, `02` §7.4): kepala `HEAD_PX` 16 · padding `PADDING_PX` 8 (4 atas + 4 bawah) · jarak `GAP_PX` 4 · kotak `BOX_PX` 32 desktop / 44 ponsel · tombol teks di bawah `MORE_PX` 16 desktop / 44 ponsel · slot "Daftarkan" `SLOT_PX` 24 desktop / 44 ponsel.
  - **Langkah** (`n` = banyak pendaftaran, berantrean lalu menunggu; `A` = `H` − 8):
    1. **Kepala tampil bila kepala + 1 kotak muat** (`16 + 4 + B ≤ A`); walk-in tidak memengaruhi kepala atau kotak.
    2. **Kotak ditambah selama muat** (minimal 1 bila `A ≥ B`).
    3. **Kotak tersembunyi → tombol teks "+{n−k} lainnya"**: **di bawah kotak terakhir** (baris sendiri) bila `jarak + MORE` muat; bila tidak **di kanan baris kepala** (desktop, kepala tampil); bila tanpa kepala **atau di ponsel**, **sebaris di kanan kotak terakhir** (setinggi kotak). Ponsel tidak menaruh tombol teks di kepala 16px karena targetnya harus 44px nyata, dan perluasan `after:` akan menimpa kotak di dekatnya [D-371].
    4. **Walk-in tanpa kotak tersembunyi:** **slot "Daftarkan"** di sisa ruang bila sisa ≥ `jarak + SLOT` (28 desktop, 48 ponsel); bila tidak, tombol teks **"Daftarkan"** di kepala (desktop) atau sebaris (tanpa kepala/ponsel).
    5. **Sesi lebih pendek dari padding + kotak** (`A < B`, desktop ±20 menit): label kiri + satu tombol teks "{n} pasien".
    6. **Label jam + kuota di setiap sesi [D-372]:** bila kepala di atas tidak muat (langkah 1), **label kiri "16.00 · 5/5"** (jam mulai + kuota) sebaris di kiri kotak pertama, lalu kotak, lalu tombol teks; tepat satu dari kepala/label kiri tampil. **Kolom sempit** (`narrow`: Week, atau Hari dengan sesi tampil lain yang beririsan, dihitung dari keadaan **diam** agar kotak tidak berubah saat drag dimulai) yang kepala + 1 kotaknya tidak muat: **label di atas + tombol teks "{n} pasien" tanpa kotak**, padding 2px (2 + 16 + 4 + 16 + 2 = 40); teks tombol `--foreground`; sesi berisi pending: **"{n} pasien · Belum disetujui" bila muat**, bila tidak "{n} pasien" (jumlah tidak pernah digantikan, D-377; dulu teks "Belum disetujui" saja); nama aksesibel "Lihat {n} pasien di sesi {jam}–{jam}, terisi {f} dari {k}" + ", {p} belum disetujui"; ponsel: `after:absolute after:inset-x-0 after:-inset-y-0.5` (relatif ke wadah sesi) = area sentuh 44px.
  - **Tanpa pendaftaran (`n = 0`):** tanpa walk-in = kepala bila muat (hanya dipakai sesi kosong saat drag, D-328). Dengan walk-in = kepala + slot bila keduanya muat; bila tidak **label kiri + tombol teks "Daftarkan"** [D-372; dulu slot tanpa kepala].
  - **Ponsel, sesi lebih pendek dari 52px** (`A < 44`; 30 menit = 40px): tanpa padding atas-bawah, **satu baris kontrol setinggi sesi** (area sentuh 44px lewat `after:-inset-y-0.5`, §14.9): `n = 0` dengan walk-in = tombol "Daftarkan"; `n = 0` tanpa walk-in = kepala; `n ≥ 2` = **1 kotak + "+N" sebaris**; `n = 1` dengan walk-in = **label kiri + 1 kotak, tanpa tombol** [D-378 (a); D-375 dulu bentuk ringkasan label + "1 pasien"; sebelumnya kotak + "Daftarkan" sebaris].
    7. **Lebar minimum nama [D-375; urutan dan angka D-377]:** nama setiap kotak yang tampil **≥ `NAME_MIN_PX` (48px)** di semua lebar layar. Lebar kotak diperkirakan deterministik dari angka **terukur**: lebar lajur (kolom terukur ÷ lajur saat diam) − padding pita 4 − label kiri (huruf × 5,6 + 4) − 4 (kotak pertama) − tombol teks sebaris (huruf × 5,6 + 4 + 8, min. 24) − 4 (kotak terakhir) = `cardPx`. Nama = `cardPx` − dasar kotak (62 + 9 per angka nomor; kotak menunggu 58 / 68) − teks status (jarak 6 + lebar terukur per status; badge 100 / 114) bila tampil. **Urutan lipat D-377**, langkah berikut hanya bila sebelumnya tidak cukup: (a) "+N lainnya" → "+N"; (b) label kiri sudah jam mulai + kuota; (c) teks status kotak yang tidak muat → `sr-only` (**seragam per sesi** [D-378 (b)]: bila satu kotak tampil tidak muat, semua kotak sesi itu tanpa teks status/badge, `sessionShowsStatus`; dulu per kotak D-377); (d) kotak terakhir dilipat ke "+N" (letak dihitung ulang: di bawah bila muat); (e) bila kotak tinggal 0, **bentuk ringkasan** (label di atas + "N pasien", seperti langkah 6; + " · Belum disetujui" hanya bila muat). **Ponsel [D-378 (a); menggantikan D-375]: sesi berpasien tidak pernah punya tombol teks "Daftarkan"** (kotak nama didahulukan, walk-in tidak pernah melipat kotak); slot sendiri 44px bila muat di sisa ruang; bila sesi punya "+N"/"N pasien", panel daftar sesi yang dibukanya memuat "Daftarkan pasien" (§14.12); bila semua kotak tampil tanpa slot, **tidak ada jalur walk-in di kalender** untuk sesi itu: walk-in lewat menu "Daftar walk-in" (`staff/walk-in/create`, sudah ada; tanpa titik masuk baru). Contoh (K4r4): Hari 768 (lajur ±273px) sesi 30 menit 5 pasien = label kiri + 1 kotak + **"+4"** (langkah a; teks status kotak itu sr-only bila nama < 48 dengan status), sesi 4 jam = kotak selebar lajur **dengan teks status**; Hari 1440 (±344px) = label kiri + 1 kotak + "+4 lainnya" dengan status; Minggu 390 sesi 1 jam 1 pasien + walk-in = kepala + 1 kotak bernama [D-378 (a); D-375: label + "1 pasien"].
  - **Sifat yang dijaga test** (`calendar-geometry.test.tsx`): (a) sesi yang menerima walk-in punya **tepat satu jalur fokus** menuju walk-in (slot **atau** tombol teks; semua tombol teks membuka panel daftar sesi yang memuat "Daftarkan pasien") di desktop dan di sesi tanpa pasien; **ponsel, sesi berpasien: paling banyak satu**, tanpa tombol "Daftarkan", dan bila tanpa jalur semua kotak tampil [D-378 (a)]. **Slot "+ Daftarkan" 44px di ponsel boleh tetap ada** di sesi berpasien bila sesi masih punya ruang **setelah semua kotak tampil** (tidak pernah mengurangi kotak; jalur satu-satunya) [disetujui orchestrator, D-379 (a), K5 putaran 2 atas R5-REVIEW temuan 1: maksud user hanya melarang tombol yang menggusur kotak nama; contoh: 3 jam 3 pasien + walk-in = kepala + 3 kotak + slot]; (b) kotak tampil + tersembunyi = `n`; (c) kepala tampil tepat bila kepala + 1 kotak muat, walk-in tidak mengubah kepala/kotak (desktop **dan ponsel**, D-378 (a)); (g) di setiap lebar lajur setiap kotak tampil menyisakan ≥ 48px nama, ponsel tanpa "Daftarkan" di sesi berpasien (D-378 (a)); (d) sesi ≥ padding + kotak berisi pendaftaran selalu menampilkan ≥ 1 kotak; (e) tinggi yang dipakai (kepala, kotak, "+N" di bawah, slot) tidak pernah melebihi `A`; (f) "di kepala" hanya bila kepala tampil dan hanya desktop, "sebaris" hanya tanpa kepala atau di ponsel.
  - **Contoh terhitung** (diuji `it.each`):

    | Sesi | Pendaftaran, walk-in | Desktop | Ponsel |
    |---|---|---|---|
    | 30 menit (40px) [D-372] | 0, ya | label kiri + "Daftarkan" di label | label kiri + "Daftarkan" sebaris (kontrol tunggal) |
    | 30 menit | 0, tidak | kepala | kepala |
    | 30 menit | 1, ya | label kiri + 1 kotak + "Daftarkan" di label | label kiri + 1 kotak, tanpa tombol [D-378 (a)] |
    | 30 menit | 5, tidak | label kiri + 1 kotak + "+4 lainnya" sebaris (kolom sempit: lihat baris di bawah) | label kiri + 1 kotak + "+4" sebaris [D-373] |
    | 30 menit, kolom sempit [D-372] | 3, ya/tidak | kepala + "3 pasien" di bawah, tanpa kotak | sama (area sentuh seluruh sesi) |
    | 45 menit (60px) | 2, tidak | kepala + 1 kotak + "+1" di kepala | label kiri + 1 kotak + "+1" sebaris (kolom sempit: kepala + "2 pasien") |
    | 1 jam (80px) | 0, ya | kepala + slot | kepala + slot |
    | 1 jam | 1, ya | kepala + 1 kotak + "Daftarkan" di kepala | kepala + 1 kotak, tanpa tombol [D-378 (a)] |
    | 1 jam | 2, tidak | kepala + 1 kotak + "+1" di bawah | kepala + 1 kotak + "+1" sebaris |
    | 1,5 jam (120px) | 2, ya | kepala + 2 kotak + "Daftarkan" di kepala | kepala + 2 kotak [D-378 (a)] |
    | 2 jam (160px) | 2, ya | kepala + 2 kotak + slot | kepala + 2 kotak (sisa 40 < 48, slot tidak muat) [D-378 (a)] |
    | 2 jam | 5, tidak | kepala + 3 kotak + "+2" di bawah | kepala + 2 kotak + "+3" sebaris |
    | 3 jam (240px) | 3, ya | kepala + 3 kotak + slot | kepala + 3 kotak + slot |
    | 3 jam | 5, ya | kepala + 5 kotak + slot | kepala + 4 kotak + "+1" sebaris |
    | 3 jam | 7, ya | kepala + 6 kotak + "+1" di kepala | kepala + 4 kotak + "+3" sebaris |
    | 20 menit (≈27px, desktop) | 3, tidak / 0, ya | label kiri + "3 pasien" / label kiri + "Daftarkan" | — |

    "Di label" [D-372] = tombol "Daftarkan" desktop bertumpuk di sel label (kepala atau label kiri), tampak saat hover/fokus. Di kolom Hari tombol kelebihan bertuliskan "+N lainnya"; di kolom sempit (Week/lajur) dan ponsel "+N" (D-366, D-373). Tabel ini = aturan tinggi saja (lebar belum diketahui); di layar, langkah 7 [D-375] dapat melipat lebih jauh (D-378 (a): 3 jam 4 pasien + walk-in ponsel = kepala + 4 kotak, tanpa tombol; dulu D-375 kepala + 3 kotak + "+1" di bawah).

    Cek tangan: 1 jam, 1, tidak → 16 + 4 + 32 = 52 dari 72, sisa 20 (cukup untuk teks alasan walk-in 4 + 16); 3 jam, 5, ya → 16 + 5 × 32 + 5 × 4 = 196, sisa 36 ≥ 28 → slot.
  - **Lapisan [D-369; menggantikan V5 C2 dan V5b N2]:** tidak ada lagi `relative z-20` + latar pada label, daftar kotak, atau tombol teks. Garis waktu sekarang digambar **sebelum** sesi di DOM (tanpa z-index), jadi **kotak opak menutupnya** dan teks tidak tampak tercoret; garis tampak di sela kotak dan ruang kosong (§14.7); sumbu jam `z-30`.
- **Tombol teks ("+N lainnya" / "N pasien" / "Daftarkan") [D-366]:** shadcn **`Button` `variant="ghost"` `size="sm"`** dengan `h-4 px-1 rounded-sm text-xs font-medium text-muted-foreground tabular-nums`: **tanpa border, latar, atau pil**; hover `--accent`; fokus cincin bawaan `Button`. Teks "**+{N} lainnya**" (menggantikan "+N pasien"); di **kolom sempit** (Week, lajur beririsan: varian `narrow`/`tiny`) cukup "**+{N}**" agar kotak tetap memuat nama. Sebaris: meregang setinggi kotak (`self-stretch`); ponsel di bawah: `h-11`. `aria-label` tetap lengkap: "Lihat {N} pasien lain di sesi {jam}–{jam}" ("Lihat {N} pasien di sesi …" untuk tombol tunggal; "Daftarkan": "Buka daftar pasien sesi {jam}–{jam} untuk mendaftarkan pasien"); membuka **panel daftar pasien sesi** (§14.12). N termasuk kotak menunggu tersembunyi. Tombol "Daftarkan" di kepala/label kiri desktop **tampak saat hover/fokus di sesi** (`opacity-0` → `opacity-100`) dan **bertumpuk di sel label** [D-372, R4 no. 1]: label dan tombol di satu sel `grid` (`col-start-1 row-start-1`), tombol `w-full justify-start rounded-none bg-card px-0 hover:bg-card hover:text-foreground` (tanpa padding kiri: tepi teks rata dengan label yang ditutupnya, D-376; sudut lurus: sudut membulat 8px pada tombol 16px membiarkan ujung huruf label mengintip), jadi saat diam tidak memakan lebar dan saat tampak menutup label selebar sel dengan latar permukaan grid, tanpa huruf terpotong, tanpa pergeseran, tanpa `z-index`. **Ponsel tidak punya tombol teks "Daftarkan" di sesi berpasien** [D-378 (a); D-375 dulu: tidak sebaris kotak]: slot 44px bila muat; bila tidak, jalur walk-in lewat "+N"/"N pasien" → panel daftar sesi bila ada, selain itu menu "Daftar walk-in". **Ponsel** memakai "+{N}" ringkas [D-373]. Tombol di bawah kotak **tanpa padding kiri** (tepi teks rata dengan label dan kotak, D-374). Sorot "Baru" (OQ-73): isian `--brand-pink-soft` + "· Baru". **Label sesi tetap teks biasa.**
- **Ruang kosong / slot "Daftarkan" [D-367; diubah dari D-309, D-318 (6), D-325]:** saat diam sisa ruang sesi **kosong** (tidak ada apa-apa). **Bisa daftar** (`walk_in.available` dan slot muat): `Button` ghost selebar sesi **24px** (`h-6`) di bawah kotak, **garis putus-putus 1px `--input`** (3.44:1 ✔), `rounded-sm`, ikon `Plus` 16px + "Daftarkan" 12px `--muted-foreground`, **tampak hanya saat hover sesi atau fokus di dalam sesi** (`opacity-0` → `opacity-100` pada `group-hover`/`group-focus-within`/`focus-visible`; hover slot: latar `--card`, garis `--muted-foreground`). **Pengecualian `opacity`** (putaran 2, R2a T11) tetap: hanya untuk unsur yang muncul saat hover/fokus. Selalu fokusabel dengan nama lengkap "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}" (`07` §2d); klik membuka panel walk-in (§19). **Ponsel:** "+ Daftarkan" selalu tampak, tanpa garis, `h-11` (44px nyata). **Tidak bisa** (`walk_in.reason`): tidak ada kontrol; teks alasan dirender bila sisa ruang **≥ 20px** (jarak 4 + `h-4`; `SessionFit.spareHeight`, V5c N10), tampak saat hover/fokus, `aria-disabled`; selalu ada di `title`/`aria-label` sesi.
- **Saat drag:** lihat §14.11 [D-368] (tujuan sah menyala, terlarang tidak; sesi kosong sah tampil sebagai slot putus-putus [D-328]).
- **Week view:** sama, per hari.

### 14.5 Kotak janji temu [diganti D-313, D-318; menggantikan "Kartu pasien" D-310 butir 1, D-312 U4 (a)]

`button` satu baris (satu pasien = satu kotak), membuka panel detail (§17). Anatomi A1 §6:

| Bagian | Spesifikasi |
|---|---|
| Ukuran | Tinggi **32px** (`h-8`) desktop, **44px** (`min-h-11`) ponsel; `shrink-0`; padding 6px 8px; **satu radius `rounded-sm`** (8px, `--radius-sm`, `02` §7.3; sama item menu/kontrol kecil) [D-363; sebelumnya diturunkan dari radius pita] |
| Latar [D-363] | `-soft` tone status dari **peta khusus kalender** `CALENDAR_STATUS_TONE` (`calendar-status.ts`): Terdaftar `--info-soft`, Menunggu `--warning-soft`, Sedang Diperiksa `--primary-soft`, Selesai `--success-soft`, Terlambat `--danger-soft`, Tidak Hadir `--muted`. **Kalender menimpa tone bersama `APPOINTMENT_STATUS_TONE` untuk `waiting`/`late`/`no_show`**, alasan: keputusan user D-360 ("biru Terdaftar, hijau Selesai, kuning Menunggu") dan oranye `--primary` hanya untuk satu status; badge halaman lain tetap memakai peta bersama (§5.1). **Tanpa border**, langsung di atas kolom putih (jarak 4px) |
| Ikon status | Lucide 16px **tanpa kotak**, warna teks tone: Terdaftar `Clock` `--info-foreground` (**8.01** di `--info-soft`), Menunggu `Hourglass` `--warning-foreground` (**6.84**), Sedang Diperiksa `Stethoscope` `--primary-active` (**6.58** di `--primary-soft`), Selesai `Check` `--success-foreground` (**6.81**), Terlambat `AlarmClock` `--danger-foreground` (**7.60**), Tidak Hadir `UserX` `--neutral-foreground` (**10.55** di `--muted`); `aria-hidden`. Arti tetap dari teks status [D-363] |
| Nomor | `queue_number` 14px/600 `tabular-nums` `--foreground`, tanpa label "No." |
| Nama | 14px/**500** `--foreground` (≥14 di semua `-soft`; 15.27 di `--primary-soft`), satu baris, elipsis; nama lengkap di `aria-label` dan `title`; Sedang Diperiksa **600** [D-364] |
| Status (kanan) | Titik 6px warna `-solid` tone (`aria-hidden`) + `status_label` server 12px/500 **warna `-foreground` tone** (angka kontras sama baris Ikon); tanpa latar pil [D-363]. **Teks status seragam per sesi [D-378 (b), D-379; menggantikan per kotak D-377 (3)]:** tampak di **semua** kotak sesi bila setiap kotak tampil di sesi itu tetap menyisakan nama ≥ 48px dengan status tampil (lebar perkiraan, §14.4 langkah 7 (c), `statusFits`; kotak menunggu: badge, §14.5a); bila satu kotak tidak muat, **semua** kotak sesi itu hanya ikon + titik (`status_label` `sr-only`). Ikon tiap status berbeda bentuk; teks status ada di panel dan `title`. `title` kotak **selalu** "{nama} · {status_label}". **Pengecualian DESIGN aturan emas 5 ("Status = teks + warna") khusus kalender** [D-378 (b), keputusan user]: status tetap berteks di `title`, `aria-label`, sr-only, dan panel, tetapi tidak selalu tampak di kotak; `DESIGN.md` sendiri tidak diubah |
| Sedang Diperiksa [D-364] | Tint `--primary-soft` + nama 600 + ikon `--primary-active`; **garis kiri 3px dibuang** (tell "left bar", app-screens §14); tanpa lapis tambahan |
| Dibuang dari kotak [D-318 (2)] | No. RM, chip sumber, label "No.", kotak ikon `-solid`, badge berisi warna, border berwarna (tetap di `aria-label`, `title`, dan panel detail) |
| Aktif (panel terbuka) | Cincin 2px `--primary` (`ring-2 ring-primary`), bukan border tebal; `aria-expanded` |
| Fokus | Roving tabindex (§14.11 dan `07` §5); cincin `--ring` D-114 |
| Hover [D-363] | **Cincin 1px `--input`** (`ring-1 ring-input`), latar status tetap (dulu `--accent` menghapus warna status); kursor `grab` bila `can_drag`, selain itu `pointer` |
| Sempit (Week 144px `min-w-36` [D-325, F3], lajur beririsan) | Nama elipsis; **teks status disembunyikan**, titik tetap + `status_label` `sr-only`; di lebar < 120px hanya nomor + inisial nama. **`title` kotak "{nama} · {status_label}"** di varian sempit/sangat sempit (teks status tidak tampak; R4 no. 4, D-374). **Varian sangat sempit (`tiny`, < 120px) ditentukan secara deterministik** dari lebar minimum kolom ÷ jumlah lajur (Week ≥ 2 lajur, Hari ≥ 3 lajur), **bukan** dari pengukuran lebar saat jalan (tafsiran K2 disetujui orchestrator, D-324); sejak F3 dihitung dari lebar kolom Minggu baru 144px (K2 putaran perbaikan, D-325) |
| `aria-label` | "No. {n}, {nama pasien}, {status_label}, {source_label}" (`07` §2d) |

Kontras teks `--foreground` di atas `-soft` ≥14 ✔ (`--primary-soft` 15.27). Kotak tidak menampilkan jam per pasien (D-306, D-313), harga, atau tombol aksi (aksi di panel). Sorot "Baru" setelah walk-in/pindah sesi: isian `--brand-pink-soft` bertuliskan "Baru" di kanan nama (seperti v1, `05` §5).

### 14.5a Kotak menunggu persetujuan [D-315; A1 §7]

| Bagian | Spesifikasi |
|---|---|
| Bingkai | Latar `--card`, **border 2px putus-putus `--input`** (`border-2 border-dashed`; nilai awal "1.5px" tidak ada di skala Tailwind v4 yang hanya menerima bilangan bulat, dan nilai arbitrer dilarang, jadi dipakai 2px: tafsiran K2 disetujui orchestrator, D-324) (3.44:1 ✔ ≥3, bentuk membawa arti), `rounded-sm` (8px, sama kotak biasa), tinggi sama kotak biasa; **tanpa `opacity`** pada kotak atau teks (A1 #29) |
| Isi | Ikon `Hourglass` 16px `--muted-foreground` · **tanpa nomor** (BOOK-14) · nama 14px/500 `--foreground` · di kanan **badge "Belum disetujui"** (`ui/badge` tone `warning`: `--warning-soft`/`--warning-foreground` 6.84 ✔) · **Permintaan pindah jadwal [D-323]:** bila `is_reschedule_request`, label kecil **"Pindah jadwal"** (12px/500 `--muted-foreground`, ikon `CalendarClock` 14px `aria-hidden`) sebelum badge; di kotak sempit label disingkat menjadi ikon saja dengan teks `sr-only`. **Penanda utuh [D-375; menggantikan N1 D-326 dan N8 D-327]:** kotak menunggu memakai `@container`. Penanda **tidak pernah menyusut di tengah huruf** (§5): badge `shrink-0` **utuh atau tidak tampak sama sekali** (`hidden`); label "Pindah jadwal" `shrink-0`, teks `whitespace-nowrap` (`sr-only` bila tidak muat), **ikon `CalendarClock` 16px selalu utuh**. Tampak/tidaknya diputuskan dari **lebar kotak perkiraan** [D-377; dulu container query 16rem/24rem] dan **seragam per sesi** [D-378 (b)]: badge bila nama ≥ 48 dengan badge (dasar 58 + 100, pindah jadwal 68 + 114) **dan** setiap kotak lain di sesi itu juga menampilkan teks status (di varian sempit kotak biasa tidak pernah bertuliskan status, jadi sesi campuran di Minggu/lajur memakai penanda tunggal); teks "Pindah jadwal" per kotak, hanya bila badge tampak dan juga muat (+83). Saat badge tidak muat tampak **satu penanda utuh**: menunggu biasa = **titik 6px `--warning-solid` tanpa pil**; pindah jadwal = ikon kalender. **Nama satu-satunya yang menyusut** (mendapat sisa ruang). `title` kotak "{nama} · Belum disetujui" (+ " · Pindah jadwal"); `aria-label` tetap |
| Posisi | Setelah semua kotak berantrean di sesinya, urut `submitted_at` lalu `id` (D-313 (ii)); ikut aturan muat §14.4 dan dihitung dalam "+N lainnya". **[D-365]** Tetap satu-satunya kotak bergaris di grid (permintaan user D-315); tanpa sesi berlatar, garis 2px `--input` berdiri langsung di atas kolom putih |
| Aksi cepat | Saat **hover atau fokus** kotak (atau fokus di dalamnya): dua tombol ikon di kanan menggantikan badge, 28px (`size-7`) desktop, 44px ponsel: **Setujui** (`Check`, `outline`, `aria-label` "Setujui {nama}") dan **Tolak** (`X`, `ghost`, `aria-label` "Tolak {nama}"); hanya bila `can_approve`/`can_reject`. Setujui = `POST approve` langsung (bukan aksi merusak) dengan spinner di tombol; Tolak = **dialog alasan yang sudah ada, dipakai ulang tanpa diubah:** `RejectDialog` (`components/appointments/reject-dialog.tsx`; `router.post` `staff.appointments.reject`, `rejection_reason` wajib, "Kembali" fokus awal, "Tolak" `destructive`, teks `07` §2d); `onRejected` → muat ulang kalender. Di ponsel (tanpa hover) tombol aksi tidak tampil di kotak; klik kotak membuka panel detail yang selalu memuat Setujui/Tolak di kaki (§17) |
| Drag | Tidak bisa (kursor `pointer`, tanpa sensor) |
| `aria-label` | "{nama}, menunggu persetujuan, sesi {jam}–{jam}" (+ ", permintaan pindah jadwal" bila `is_reschedule_request`, D-323) |
| Galat | 422 approve (sesi ditutup/berakhir) atau reject: toast `error` dengan pesan server; kalender dimuat ulang. **Satu hook Setujui bersama** (`panels/use-approve-appointment.ts`, R2 R5, P2 putaran perbaikan, D-325) dipakai kotak menunggu, panel detail, dan panel daftar sesi: `POST approve` tanpa body; 422 = toast `error` yang tetap tampil (`duration: Infinity`) lalu muat ulang; 403/404 = `onAccessLost` bila diberi (panel detail menutup tumpukan), selain itu toast akses hilang lalu muat ulang |

### 14.6 Blok "Tidak tersedia" dan "Cuti" [D-310 butir 3; R0 W3; pola dilembutkan D-318]

Celah di luar sesi, bukan kontrol. **Diganti D-370:** blok `bg-unavailable` **selebar kolom** (`inset-x-0`, **tanpa radius**, tanpa inset 4px), label teks kecil "Tidak tersedia" / "Tidak ada sesi" / "Cuti · {cabang}" **12px/500 `--muted-foreground` di tengah atas** (`pt-2`), **tanpa chip berlatar** (dulu `rounded-full bg-muted` di tengah), alasan Cuti di bawahnya (12px, maks. 2 baris). `aria-label` dan `aria-hidden` seperti v1. **Diubah D-318:** pola `bg-unavailable` memakai **garis `--border` tiap 12px** (A1 #28, `02` §8), lebih lembut daripada garis `--table-border` tiap 8px agar tidak bersaing dengan kotak. Istilah "blok sesi" di bagian ini dibaca "pita sesi" (§14.4).

### 14.7 Garis waktu sekarang

**Diganti D-369:** garis **1px** (`h-px`) `--now-line` selebar kolom **di belakang kotak** (digambar sebelum sesi, tanpa z-index; kotak opak menutupnya sehingga teks status tidak tampak tercoret), melintas bersih di sela kotak, ruang kosong, dan blok Tidak tersedia tanpa tambalan latar; kontras `--now-line` ≥3:1 terhadap putih dan semua `-soft` (`02`: 14.18–15.79). Titik 8px, bubble jam `tabular-nums`, `pointer-events-none`, `aria-hidden`, bingkai `isolate` seperti v1. Tabrakan dengan teks header blok (A1 #15) hilang karena pita tanpa header; label jam sumbu yang dekat bubble disembunyikan (§14.3).

### 14.8 Week view

`view=week`: 7 kolom hari untuk satu dokter (seperti v1), kolom **`min-w-36` (144px)** [diganti F3, D-325; sebelumnya `min-w-40`]; sesi tanpa wadah, kotak (varian sempit §14.5), Tidak tersedia, Cuti, garis waktu, dan drag sama dengan Day (anatomi D-360..D-371); tombol teks "+N lainnya" di kolom sempit diringkas "+N" (D-366); sesi yang kepala + 1 kotaknya tidak muat (30 menit) tampil **label + "N pasien" tanpa kotak** (D-372). **Terverifikasi K2 putaran perbaikan F3 (BR2 `msg_42e97ffac9c7`):** 7 × 160px tidak muat di 1440, jadi kolom diperkecil: sumbu 56 + 7 × 144 = **1064px ≤ bingkai ±1102px** di 1440 (A1 #24 terjawab). **Di bawah 1440 bingkai boleh bergulir mendatar** di dalam bingkai (halaman tetap tanpa scroll horizontal). Toolbar Minggu di 1440 tetap satu baris (V5 B4). **N4 (V5b, D-326):** judul rentang **utuh** (kelompok kiri `xl:shrink-0 xl:min-w-max`), hitungan `whitespace-nowrap shrink-0`, yang menyusut adalah kontrol kanan (`min-w-0`) dan pemilih dokter.

### 14.9 Ponsel (<768px) dan tablet [diganti D-319 (7)]

- **Hari di ponsel = satu dokter per layar:** filter Dokter wajib satu (bawaan dokter pertama; "Semua dokter" kembali ke dokter pertama, seperti Week); kolom dokter **selebar bingkai** (bukan `min-w-64` yang terpotong); halaman tidak bergulir mendatar. Week di ponsel tetap 7 kolom bergulir di dalam bingkai (seperti v1).
- **Toolbar 2 baris:** baris 1 tanggal-judul + ‹ › + Hari ini; baris 2 Hari/Minggu + Dokter ("N menunggu" pindah ke baris kecil di bawahnya, N3 D-326, lihat "Toolbar ponsel"); hitungan "N janji temu" dan kesegaran satu baris kecil di bawahnya. Di ponsel hitungan "N janji temu" tampil kecil (14px) di baris kesegaran, **tanpa kotak ikon** (tafsiran K2, D-324). Pemilih dokter ponsel tanpa "Semua dokter" (§14.2).
- **Target 44px [D-366/D-371]:** kotak `min-h-11`; tombol teks "+N lainnya"/"Daftarkan" **44px nyata** (sebaris setinggi kotak, di bawah `h-11`; ponsel tidak memakai letak kepala; **ponsel tanpa tombol "Daftarkan" di sesi berpasien**, D-378 (a)); slot "+ Daftarkan" `h-11` selalu tampak; tombol aksi pending 44px. Pita yang lebih pendek dari 52px (sesi 30 menit = 40px): pita tanpa padding atas-bawah, satu kontrol setinggi pita (40px), **area sentuhnya diperluas** ke 44px dengan pseudo-elemen `after:absolute after:-inset-y-0.5` (2px atas-bawah; kelas skala, tanpa nilai arbitrer; BR2 mengecek ketukan di batas dua pita 30 menit berurutan, R2a T16); aturan muat §14.4 memakai `B` = chip = 44. **Slot "Daftarkan" ponsel** kini `h-11` nyata [D-371; menggantikan perluasan `after:-inset-y-2.5` D-325, yang menimpa kotak di dekatnya pada jarak 4px]. Pita 30 menit ponsel: satu baris = 1 kotak + "+N" sebaris; 1 pasien + walk-in = label kiri + 1 kotak bernama, area sentuh kotak seluruh pita (§14.4, D-378 (a); D-375 dulu label + "1 pasien"). Nama kotak ≥ 48px (§14.4 langkah 7). **[D-328]** Pita 30 menit tanpa pendaftaran (dulu satu kontrol "Daftarkan") tidak lagi digambar.
- **Toolbar ponsel (< 768px) [K2 putaran perbaikan B2/B5 lalu N3, D-326; menjawab OQ-74]:** tetap **2 baris**: baris 1 = **tanggal pendek** 16px "Sel, 1 Des 2026" (`formatWeekdayShort` + `formatShortDate`; Minggu: rentang) + panah + "Hari ini" (`shrink-0`, **`px-2`** [D-329; sebelumnya `px-3`]; judul `min-w-0 flex-1` + elipsis, padding **`px-1!`** agar padding bawaan tombol ber-ikon `has-[>svg]:px-3` tidak menimpa [D-329]; jarak baris 1 **`gap-1`** [D-329]; judul pendek terlebar "Kam, 20 Agu 2026" utuh di 390, dicek Browser); baris 2 = Hari/Minggu (`px-2`) + pemilih dokter **selebar sisa** (`flex-1`, pemicu menampilkan nama dokter saja, nama aksesibel tetap "Dokter", elipsis + `title`). **Elipsis nilai pemilih dokter (V5c N9, sisa N4; K2 putaran perbaikan 3, D-327):** nilai `Select` (`[data-slot=select-value]`, `flex` bawaan) dipaksa `block! truncate` dari pembungkus kalender lewat kelas turunan (desktop `**:data-[slot=select-value]:…`, pemicu ponsel `*:data-[slot=select-value]:…`); komponen `data-table` tidak diubah. Berlaku juga di toolbar Minggu 1440 ("Dokter: drg. Demo Fiktif…"). **"N menunggu" pindah ke baris kecil** di bawahnya bersama hitungan "N janji temu" dan kesegaran. `aria-label` tanggal tetap lengkap. Cek manual K2 di 390: judul utuh, pemilih dokter ±221px, tanpa scroll horizontal. Kolom satu dokter `w-full`/`min-w-0` selebar bingkai.
- Drag sentuh: tekan-tahan 250ms (§14.11); "Pindahkan…" di panel detail adalah jalur utama di ponsel.
- Panel (§16) penuh layar. Diuji di 390 / 768 / 1440px (`08` §3).

### 14.10 Keadaan

Seperti v1 (tanpa skeleton memuat pertama; memuat ulang mempertahankan isi, fokus, dan scroll; kosong "Belum ada dokter yang Anda tangani."; tanpa sesi "Tidak ada sesi pada tanggal ini."). **Diubah D-319:** galat memuat / basi = baris kesegaran sebaris di bawah toolbar (§14.2), bukan `Alert`.

### 14.11 Drag kotak janji temu [D-316, D-317; A1 §8; pita samar D-328, D-329]

Dengan `@dnd-kit/core` (`DndContext` satu per bingkai kalender, **`MouseSensor`** (≥ 4px) + `TouchSensor` (tekan-tahan 250ms, toleransi 5px) + `KeyboardSensor`, `DragOverlay` untuk hantu). **`MouseSensor`, bukan `PointerSensor`** (tafsiran K2 disetujui orchestrator, D-324): `PointerSensor` juga menangkap sentuhan dan akan memulai drag setelah jari bergeser 4px, sehingga bentrok dengan gulir; perilaku tabel di bawah tetap terpenuhi. Dari atribut `@dnd-kit` hanya **`aria-describedby`** yang dipasang ke kotak: `role`, `tabIndex`, dan `aria-roledescription` ("draggable", bahasa Inggris) tidak dipasang, dan `tabIndex` tetap roving. Hanya kotak `can_drag` yang punya sensor; pending, Sedang Diperiksa, Selesai, dan Tidak Hadir tidak.

| Fase | Tampilan dan aturan |
|---|---|
| Diam | Kursor `grab` saat hover kotak `can_drag`; tanpa pegangan khusus |
| Mulai | Setelah gerak ≥4px (pointer) atau tekan-tahan 250ms dengan toleransi 5px (sentuh), atau **Spasi** pada kotak terfokus (keyboard). Kursor `grabbing`. Kotak asal menjadi **bayangan** di tempatnya (latar `--muted`, border putus-putus `--input`, teks tetap penuh). **Hantu** (`DragOverlay`) = kotak yang sama, `--shadow-float`, `scale` 1,02, tanpa rotasi. Polling dijeda (D-316 (7)) |
| Di atas pita sesi **sama** | Sah bila `can_reorder` dan sesi `can_reorder`: **garis sisip 2px `--primary`** di antara kotak menunjukkan posisi baru (di antara kotak yang tampil; kotak tersembunyi di "+N" tetap di belakang posisi tampil terakhir). Teks bantu kecil di hantu "Urutan ke-{p}" |
| Sesi kosong saat drag [D-328, D-329] | Setelah drag benar-benar dimulai (pointer, sentuh, atau Spasi), sesi kosong yang **tujuan sah** (`isValidTarget`: `can_reschedule` kotak + `move_target.available` sesi) muncul sebagai **slot putus-putus** [D-368]: **tanpa latar**, `rounded-sm`, `px-1.5`, garis 1px **putus-putus `--input`** di **semua** sisi, tanpa garis kiri 2px pita biasa [diganti D-329; awalnya `--border` 1.19:1, kini 3.44:1 di putih], label kecil "{jam}–{jam} · {terisi}/{kapasitas}" (mis. "13.00–14.00 · 0/5", `--muted-foreground` **7.41** di putih), tanpa "Daftarkan", chip, atau alasan, bukan perhentian Tab, `aria-label`/`title` pita seperti biasa, tanpa `opacity`. Di bawah pointer/fokus keyboard tampil **sama dengan pita tujuan sah lain** (cincin 2px `--primary` + `--primary-soft`). Sesi kosong tidak sah tetap tersembunyi. Panah kiri/kanan berhenti di pita ini (berhenti keyboard dihitung dari data, termasuk sesi kosong); pengumuman memakai teks `07` §2d yang ada. Lepas di pita ini = dialog Pindahkan yang sama; **pita tetap tampil samar selama dialog terbuka**, lalu hilang seketika bila dialog ditutup tanpa pindah (Esc/"Kembali"); sukses = pita **tetap ditahan** setelah dialog tertutup sampai kalender baru tiba, lalu tampil sebagai pita biasa berisi pengganti, **tanpa kedip** [D-329]. Bila tujuan diganti di dalam dialog, pita samar yang ditahan tetap sesi yang dilepas (dampak kecil, D-329 (5)). Batal drag (Esc, Tab, lepas di luar pita) = pita samar hilang. Saat drag lajur dihitung dari semua pita yang dirender: sesi tampil yang beririsan dengan pita samar menyempit berbagi lajur saat drag dimulai, dan kembali saat batal (§14.4, D-329). `@dnd-kit` mengukur droppable yang baru dipasang saat drag dengan strategi bawaan, jadi `measuring` tidak diubah |
| Di atas pita sesi **lain** | Sah bila `can_reschedule` dan `move_target.available` dari sesi tujuan: rentang sesi diberi **cincin 2px `--primary`** + latar `--primary-soft` + `rounded-sm` (satu-satunya saat sesi punya permukaan, D-368); teks bantu di hantu "Pindah ke {jam}–{jam} (sisa {n})". Tujuan masuk **akhir antrean** (tanpa garis sisip) |
| Di atas tujuan **terlarang** | Penuh, ditutup, sudah lewat, tidak tersedia/Cuti, di luar pita, atau kotak tanpa hak itu (mis. Menunggu ke sesi lain): rentang sesi **tidak menyala** (tetap tanpa permukaan), kursor `not-allowed`, hantu diberi border `--destructive` + teks dari `move_target.reason` (mis. "Kuota penuh.") |
| Lepas di tujuan sah | Hantu hilang, bayangan tetap, **`MoveAppointmentDialog`** (§14.13) terbuka dengan `source = 'drag'` dan `initialIntent` terisi |
| Lepas di posisi yang sama | Urut ulang tanpa perubahan posisi dianggap **batal**: tanpa dialog (tafsiran K2, D-324) |
| Lepas di terlarang / Esc | Kotak kembali ke asal (animasi **`--motion-drop-duration`** 200ms, kurva `--motion-panel-ease`; `dropAnimation` `DragOverlay` membaca nilai token, `02` §7.5; reduced motion langsung); tanpa dialog; polling dilanjutkan |
| Sukses | Urut ulang: toast flash server. **Pindah sesi: toast dibuat klien** karena jalur JSON reschedule tidak mengirim flash (`msg_654afe766f3e`, D-324): "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (`{zona}` = singkatan zona cabang tujuan, mis. WIB/WITA/WIT; R2-REVIEW R8) (`07` §2d). Kalender dimuat ulang; kotak (atau kotak **pengganti** pada pindah sesi) disorot "Baru" dan menerima fokus (pola fokus walk-in §16.3). **Urut ulang juga menyorot "Baru" dan memfokus kotak yang dipindah** (K2 F1, BR2 `msg_42e97ffac9c7`, D-325). **Kotak hasil tersembunyi di chip "+N"** (walk-in, pindah, atau urut ulang) [keputusan orchestrator `msg_ab62182788b8`, menjawab OQ-73, D-326]: **chip pita itu disorot "Baru"** (isian `--brand-pink-soft`, teks "+N lainnya · Baru", D-366), **menerima fokus** lewat jalur fokus kotak hasil, `aria-label` chip + ", Baru" (R2c S2 (a), D-327), dan wilayah `aria-live` (`calendar-hidden-result-live`) mengumumkan "{nama} ada di daftar +{N} sesi {jam}–{jam}" (`07` §2d) |
| Galat 422 | Dialog tetap terbuka dengan `Alert` `danger` + pesan server; kapasitas penuh menampilkan **sesi alternatif DL-42** (maks 5 tombol; memilih = ganti sesi tujuan di dialog); kotak di kalender kembali ke asal |

- **Keyboard (`07` §5a) [D-316 (f)]:** `KeyboardSensor` dengan **`keyboardCodes` eksplisit** (bukan bawaan `@dnd-kit`, yang juga memulai dengan Enter): `{start: ['Space'], end: ['Space', 'Enter'], cancel: ['Escape', 'Tab']}`; panah memakai **`coordinateGetter` kustom** (atas/bawah = urutan, kiri/kanan = sesi; keputusan orchestrator turunan, R2a T10). **Enter pada kotak yang tidak sedang di-drag = buka panel detail**; Spasi tidak pernah membuka panel. **Wajib test** (Vitest K2 + Browser BR2): Spasi pada kotak tidak membuka panel, Enter pada kotak diam tidak memulai drag, Tab saat mengambil membatalkan. Fokus pada kotak → **Spasi** ambil ("Diambil. {nama}, sesi {jam}–{jam}, urutan ke-{p}."); **panah atas/bawah** pindah posisi di sesi; **panah kiri/kanan** pindah ke pita sesi tujuan berikutnya/sebelumnya pada kolom yang sama lalu kolom sebelah (hanya tujuan sah yang dilewati sebagai berhenti; terlarang diumumkan alasannya); **Enter** lepas (membuka dialog); **Esc** batal. Semua diumumkan lewat `announcements` `@dnd-kit` (`aria-live="polite"`, teks `07` §2d); instruksi lewat `screenReaderInstructions` dan `aria-describedby` kotak. Spasi pada kotak **bukan** lagi membuka panel (Enter tetap membuka panel saat tidak sedang mengambil). **Pelaksanaan K2 (tafsiran disetujui orchestrator, D-324):** panah kiri/kanan **hanya berhenti** di pita asal dan pita tujuan sah; pita terlarang dilewati (alasannya diumumkan saat pointer berada di atasnya); kembali ke pita asal = posisi kembali ke posisi awal. **Tab** membatalkan lalu **memindah fokus ke elemen berikutnya secara manual** (sensor `@dnd-kit` menahan Tab dengan `preventDefault`); `restoreFocus` `@dnd-kit` dimatikan agar Esc menjaga fokus di kotak tanpa lompat.
- **Alternatif tanpa drag (WCAG 2.5.7):** tombol **"Pindahkan…"** di panel detail (§17) dan per baris di panel daftar sesi (§14.12) membuka dialog yang sama (`source = 'button'`). Halaman mencari pendaftaran itu di **props kalender terbaru**; bila tidak ditemukan (mis. sudah hilang karena polling), dialog tidak dibuka (tafsiran K2, D-324).
- **Penyangga tombol keyboard (K2 F4, D-325):** sensor keyboard `@dnd-kit` memasang pendengar `keydown` di `document` lewat `setTimeout(0)` setelah drag dimulai, sehingga tombol yang ditekan dalam jeda itu hilang (panah) atau dijalankan bawaan peramban (Tab memindah fokus tanpa membatalkan). Karena itu, saat drag keyboard dimulai tombol **ditahan di fase tangkap lalu dikirim ulang** setelah sensor siap (`bufferEarlyKeys`, `use-calendar-drag.ts`). **Pengerasan S1 (R2b, K2 putaran perbaikan 2, D-326):** hanya tombol `KEYBOARD_CODES` + panah yang ditahan; tombol dengan Ctrl/Meta/Alt dilewatkan; antrean dibuang bila drag sudah tidak aktif saat dikirim ulang (tidak memulai drag baru). Tombol tetap **dikirim ulang ke elemen aktif**, bukan ke `document`: saran R2b (a) dicoba lalu dibatalkan karena membuat test v1 "Esc menutup panel teratas" gagal 3/3 pada run Browser gabungan (penyebabnya belum dipastikan; K2-LAPORAN "Putaran perbaikan 2").
- **`style`:** posisi hantu dan kotak sortable memakai `transform`/`transition` yang dihasilkan `@dnd-kit` (pengecualian `06-code-style.md` §C2, D-316 (d)); nilai lain tetap kelas/token.

### 14.12 Panel daftar pasien sesi [D-313, D-317 (iv)]

Panel di tumpukan (§16; entri `session-list`, `SessionListPanelProps`), dibuka **hanya** dari tombol teks sesi ("+N lainnya", "N pasien", atau "Daftarkan", §14.4, D-366). Lebar dan gerak panel sama §16. Isi dibaca dari props kalender terbaru (`03` §2.2, tanpa endpoint).

- **Kepala:** judul "Pasien sesi {jam}–{jam}" (`h2`, `tabIndex=-1`) + baris meta 14px `--muted-foreground`: "{doctor_name} · {cabang} · {tanggal}" dan badge sesi + "Terisi {n}/{m}"; tombol `>`/"×" (§16.3). **Pelaksanaan P2 (D-324):** server hanya mengirim `state_label`, jadi badge status sesi = `state_label` server, sedangkan "Sedang berjalan" dan "Penuh" adalah **teks klien** (`panel-text.ts`, `07` §2d); **semua badge kepala ber-tone `neutral`** karena dokumen tidak menyebut tone (P2-LAPORAN §6 no. 3). Panel menerima props lokal `isFirst` dan `onOpenWalkIn` (`03` §2.2).
- **Daftar:** semua kotak sesi (anatomi §14.5/§14.5a, **tinggi 44px** di semua lebar, varian lebar: nomor, nama, status teks, sumber `source_short_label` dan No. RM boleh tampil di baris kedua karena ruang cukup), urut `sort_order` lalu pending; klik/Enter membuka panel detail di atasnya. Daftar `ol` ber-`aria-label` "Pasien sesi {jam}–{jam}". Pending punya Setujui/Tolak seperti §14.5a (selalu tampak di panel). Baris pending di panel memakai **border 2px putus-putus `--input`** (`border-2 border-dashed`), **sama dengan kotak menunggu di kalender** (R2-REVIEW R10, P2 putaran perbaikan, D-325; sebelumnya 1px). **Ponsel (< 768px, P2 B6):** baris `flex-wrap`, tombol buka `basis-full md:basis-0`, aksi (Pindahkan, Setujui/Tolak) `ml-auto` turun ke baris kedua rata kanan; isi panel `overflow-x-hidden` (tanpa gulir mendatar). Dialog Tolak yang dibuka dari panel ini menjeda polling (`onSavingChange`, R2 R4).
- **"Daftarkan pasien"** (`outline`) di bawah daftar bila `walk_in.available` (membuka panel walk-in di atasnya); selain itu alasan `walk_in.reason` 14px.
- **"Atur urutan"** (`outline`, hanya bila sesi `can_reorder` dan ≥2 kotak `can_reorder`): masuk mode urut ulang (pola §7.3 antrean): hanya kotak `can_reorder` yang bisa dipindah, kotak lain tetap di posisinya dan bertanda "Tidak bisa dipindah"; tiap baris punya **pegangan drag** (`GripVertical`, `@dnd-kit/sortable`, sensor pointer + keyboard; `aria-label` "Seret {nama}"). **Keyboard pegangan memakai tombol bawaan `@dnd-kit`** (Spasi atau Enter mengambil), bukan `keyboardCodes` eksplisit §14.11, karena pegangan bukan kotak yang membuka panel; aturan `keyboardCodes` eksplisit hanya untuk kotak kalender (P2-LAPORAN §6 no. 4, D-324) **dan** tombol ikon "Naikkan {nama}"/"Turunkan {nama}" (44px ponsel, 32px ≥768px); fokus mengikuti baris yang dipindah + pengumuman `aria-live`; kolom **"Alasan perubahan urutan"** (wajib, maks 255); tombol "Kembali" (keluar mode tanpa simpan) dan **"Simpan urutan"** (`default`) → `POST staff/queue/{session}/reorder` dengan seluruh id `can_reorder` (D-316 (c)). Selama mode, panel memanggil `onSavingChange(true)` (polling dijeda) dan memakai salinan urutan saat mode dibuka. 422 (daftar berubah): `Alert` `danger` + "Muat ulang".
- **"Pindahkan…"** per baris (menu titik tiga baris atau tombol ikon `MoveRight` `aria-label` "Pindahkan {nama}") bila `can_drag` → `onMoveRequest`.

### 14.13 Dialog Pindahkan (`MoveAppointmentDialog`) [D-316]

Satu komponen untuk drag dan tombol "Pindahkan…" (`MoveAppointmentDialogProps`), `ui/dialog` §8.1 (lebar maks 480px, `--shadow-float`). Dirender halaman; polling dijeda selama terbuka.

| Bagian | Spesifikasi |
|---|---|
| Judul | Urut ulang: "Ubah urutan {nama}?" · pindah sesi: "Pindahkan {nama} ke sesi {jam}–{jam}?" (+ ", {tanggal pendek}" bila beda hari) · dari tombol sebelum memilih: "Pindahkan {nama}" |
| Pilihan (hanya `source = 'button'`, atau untuk mengubah pilihan drag) | **Kotak tanpa `can_reschedule` (mis. Menunggu, D-316 (3)) dari tombol langsung berisi pemilih posisi saja**, tanpa grup Tujuan, sesi lain, atau "Pilih tanggal lain" (V5 C5, P2 putaran perbaikan, D-325). Selain itu grup radio "Tujuan": (a) **"Tetap di sesi ini, ubah urutan"** + pilih "Posisi di antrean" (`Select`: "Paling depan", "Setelah nomor {n} · {nama}", …, hanya bila `can_reorder`); (b) daftar **sesi tujuan** dari tampilan yang sedang terbuka (`targetSessions`, **unik per `id`**: sesi lintas tengah malam di Week muncul sekali): satu baris radio per sesi "{jam}–{jam} · {doctor_name} · {cabang} · sisa {n}" (tanggal pendek di Week); sesi `move_target.available` false tampil nonaktif dengan alasannya; (c) tautan **"Pilih tanggal lain"** (`Button` `link`) ke halaman ubah jadwal lama (`otherDateHref`) |
| Kalimat akibat | Urut ulang: "Urutan antrean sesi ini berubah. Nomor antrean tidak berubah." · pindah sesi: "**Nomor antrean akan berubah:** pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi." (fakta `03` §2.2) |
| Alasan | `Textarea` "Alasan" (urut ulang: "Alasan perubahan urutan"; pindah: "Alasan pindah jadwal"), **wajib**, maks 255, galat di bawah field |
| Tombol | Kiri "Kembali" (`outline`, **fokus awal**, karena pindah sesi membatalkan jadwal lama); kanan "Simpan urutan" atau "Pindahkan" (`default`, nonaktif bila tujuan atau alasan kosong; spinner saat mengirim) |
| Kirim | Urut ulang: `router.post` reorder (`ordered_appointment_ids` lengkap, `reason`); pindah: `postJson` reschedule (`appointment_session_id`, `reason`) (`03` §2.2) |
| Galat | 422 di tempat (`Alert` `danger` di atas tombol; kapasitas penuh + sesi alternatif DL-42 sebagai tombol yang mengganti tujuan); 403/404: dialog tutup + toast `error` "Anda tidak lagi punya akses ke pendaftaran ini." |
| Tinggi | Dialog `max-h-11/12 overflow-hidden`; **hanya isi tengah yang bergulir** (`data-test="move-dialog-body"`, `min-h-0 overflow-y-auto`), judul, kalimat akibat, dan kaki tetap terlihat; "Kembali" di kaki sehingga fokus awal tidak menggulir (V5 B10, P2 putaran perbaikan, D-325) |
| Sukses | `onMoved(highlightAppointmentId, result)` dengan `MoveResult = {kind: 'reorder'} \| {kind: 'reschedule'; booking}` (P2 putaran perbaikan B8; tipe `assistant-calendar.ts`); fokus ke kotak hasil (§14.11). **Panel yang terbuka (B8, D-325):** pindah sesi = entri tumpukan yang membawa id lama (detail/wizard/riwayat) **diganti id pengganti** `result.booking.appointment.id`, sehingga panel memuat pendaftaran pengganti; urut ulang = panel detail **dimuat ulang tanpa memasang ulang panel**: halaman menaikkan prop lokal **`detailReloadToken`** (`CalendarPanelsExtraProps` di `panels/calendar-panels.tsx`, bukan kontrak bersama) dan panel memanggil `detail.reload()`; `key` pemasang ulang dihapus (R2b S4, K2 putaran perbaikan 2 atas izin orchestrator, D-326). Tanpa panel terbuka tidak ada yang dimuat ulang |
| Galat klien setelah 201 (R2 R6) | Pindah sudah terjadi di server: galat dicatat `console.error`, toast sukses **"{nama} sudah dipindah. Kalender dimuat ulang."** (`move.movedReload`), dialog tutup, `router.reload()`. Galat jaringan sebelum respons: toast "Gagal menyimpan…" dan dialog tetap terbuka. Catatan R2b C6: bila `onMoved` melempar setelah toast sukses, dua toast sukses tampil (kasus bug saja) |
| Catatan (R2b C4) | Untuk kotak Menunggu dari tombol, posisi awal = posisi saat ini dan "Simpan urutan" aktif begitu alasan diisi walau posisi tidak berubah (terkirim urut ulang tanpa perubahan, tercatat di audit). Belum diubah; usulan R2b: nonaktifkan kirim bila posisi sama |
| Esc / Kembali | Tutup tanpa request; kotak hasil drag kembali ke asal; fokus ke pemicu (kotak atau tombol "Pindahkan…") |

## 15. Stepper wizard pemeriksaan (`components/assistant-calendar/panels/exam-stepper`) [D-308, V3 §2.4]

Anatomi **persis** referensi V3 §2.4, dengan teks Indonesia (`07` §2d) dan warna dari token (biru referensi → `--primary`/`--ring`; hijau → `--success-solid`; tidak ada hex referensi).

### 15.1 Susunan wizard (dari atas ke bawah, di dalam panel wizard)

1. **Header** — judul "Catatan Pemeriksaan" (`text-section` 20px/600) di kiri; tombol bulat `>` (`ChevronRight`, `Button` `ghost` ikon, `aria-label` "Tutup panel") di kanan; garis pemisah `--border` di bawah. Tidak ikut tergulir.
2. **Stepper** (§15.2) — tidak ikut tergulir.
3. **Kotak info** (§15.3) — tidak ikut tergulir.
4. **Isi langkah** — satu-satunya area yang **bergulir** (`overflow-y-auto`, `tabindex="0"` bila isi melebihi tinggi, `aria-label` "Isi langkah {n}").
5. **Footer** (§15.5) — menempel di bawah, garis pemisah `--border` di atasnya. Tidak ikut tergulir.

### 15.2 Stepper (4 langkah) [D-312 U1, U4 (e); warna dan gerak diganti D-320]

Empat kolom sama lebar. Tiap kolom, urutan vertikal: **lingkaran** → label **"LANGKAH n"** → **judul langkah**.

| Langkah | Judul | Ikon (lucide, 16–20px) |
|---|---|---|
| 1 | Keluhan & Pemeriksaan | `ClipboardList` |
| 2 | Diagnosis & Tindakan | `Stethoscope` |
| 3 | Obat & Lampiran | `Pill` |
| 4 | Ringkasan & Visibilitas | `ClipboardCheck` |

(Judul penuh langkah 4 di isi: "Ringkasan, Rekomendasi & Visibilitas"; di stepper disingkat agar muat dua baris; diterima D-312 U5.) **Label "LANGKAH n" berhuruf kapital seperti referensi [D-312 U1]:** sumber teks "Langkah n" ditampilkan kapital lewat `uppercase`, `text-caption` 12px/500 `--muted-foreground` (**7.41** ✔ di atas putih, `02` §4), **tanpa jarak huruf lebar** dan tidak di bawah 12px. Ini **pengecualian khusus stepper** terhadap `02` §6.2 (D-16, "tidak ada label kecil huruf kapital"), alasan: user meminta stepper sama persis referensi; label lain tetap huruf biasa. Judul = 14px/600 `--foreground`, boleh dua baris, rata tengah.

**[Tabel Lingkaran dan Garis penghubung di bawah diganti D-320; lihat "Stepper lembut v2" setelahnya. Label "LANGKAH n", judul, ikon, dan susunan kolom tetap.]** **Lingkaran** (`size-8` = 32px, ikon 16px; tidak interaktif, jadi di luar aturan target sentuh). Warna biru referensi dipetakan ke token proyek: **biru → `--primary`/`--ring`** (oranye proyek), hijau → `--success-solid`:

| Keadaan | Tampilan | Kontras |
|---|---|---|
| **Belum** | Latar `--card`, border 1px `--input`, ikon `--muted-foreground` | border `--input` di putih 3.44 ✔ (≥3); ikon 7.41 ✔ |
| **Aktif** | Latar **`--primary`** (solid, **bukan** gradien), ikon putih `--primary-foreground`, dikelilingi **cincin putus-putus** 2px **`--ring`** berjarak 3px (`outline-dashed outline-2 outline-ring outline-offset-2`; bentuk cincin D-114 tetapi putus-putus dan dekoratif); `aria-current="step"` pada kolom aktif | ikon putih di `--primary` 4.84 ✔; cincin `--ring` di putih 4.84 ✔ (≥3) |
| **Selesai** | Latar **`--success-solid`**, ikon centang `Check` putih; teks tersembunyi "selesai" | putih di `--success-solid` 5.02 ✔ |

**Garis penghubung** (tinggi 2px; panjang ±60% jarak antar-lingkaran dengan jarak di kedua ujung; di antara dua lingkaran):

| Keadaan garis | Warna |
|---|---|
| Belum dilalui | `--table-border` (dekoratif, 1.56:1; posisi dan lingkaran membawa arti) |
| Langkah kiri **selesai** | `--success-solid` (garis selesai berwarna success) |
| Tepat di kanan langkah **aktif** | **terisi sebagian**: ±50% `--primary` lalu sisanya `--table-border` (dua `div` bertumpuk, **bukan** `linear-gradient` baru, agar tidak melanggar daftar gradien tertutup `02` §8) |

Di langkah 1 garis 1→2 sebagian `--primary`; di langkah 2 garis 1→2 `--success-solid` dan 2→3 sebagian `--primary`; saat **Simpan** diklik (langkah 4 selesai) semua lingkaran dan garis hijau sesaat sebelum panel menutup (V3 42,3 dtk).

**Stepper lembut v2 [D-320; A1 §5] — menggantikan tabel Lingkaran dan Garis penghubung di atas:**

| Keadaan | Lingkaran | Kontras |
|---|---|---|
| **Belum** | Tetap: latar `--card`, border 1px `--input`, ikon `--muted-foreground` | 3.44 ✔ / 7.41 ✔ |
| **Aktif** | Latar **`--primary-soft`**, border **2px `--primary`**, ikon `--primary`; cincin putus-putus **1px** `--primary` berjarak 2px (`outline-1 outline-offset-2 outline-dashed outline-primary`), **dekoratif** (`outline-dashed`, warna `--primary` lewat kelas token tanpa opacity pada teks); `aria-current="step"` | ikon `--primary` di `--primary-soft` **4.35** ✔ (≥3 ikon) |
| **Selesai** | Latar **`--success-soft`**, border **1px** **`--success-border`**, centang `Check` **`--success-solid`**; teks tersembunyi "selesai" | centang di `--success-soft` **4.79** ✔ (≥3 ikon) |

| Garis | Tampilan |
|---|---|
| Belum dilalui | `--table-border` 2px (dekoratif) |
| Selesai | `--success-border` 2px (dekoratif; arti dari lingkaran) |
| Berjalan (kanan langkah aktif) | Lapisan `--primary` 2px di atas garis dasar, `origin-left`; bukan lagi "±50% dua `div` statis". **Tafsiran A (`msg_b31c959ead58`, D-324):** saat langkah aktif, lapisan berdiri di **`scaleX` 1/2** (setengah, `--primary`); saat **Lanjut** lapisan **mengisi ke 1** lalu warnanya berganti `--success-border` (garis Selesai). Warna lapisan berganti terpisah dari `scaleX`; tanpa animasi `width` |

**Nilai 1px (`msg_cfac8d13ef19`, D-324):** border Selesai dan cincin Aktif ditulis 1.5px di D-320, tetapi 1.5px tidak ada di skala Tailwind (nilai arbitrer dilarang), jadi dipakai **1px**. **Centang tergambar:** path SVG `pathLength=1` + utilitas **`stroke-draw`** (`@utility` di akhir `resources/css/app.css`, `02` §10/§12) yang aktif lewat atribut `data-drawn="true"`.

**Gerak (Lanjut n→n+1), total ±450ms:** (1) 0–150ms isi langkah lama memudar keluar (`--motion-step-duration`, tetap); (2) 0–200ms lingkaran n **crossfade** warna (latar, border, ikon) ke Selesai dan ikon berganti **centang yang tergambar** (`stroke-dashoffset` panjang penuh → 0) selama **`--motion-stepper-duration` 200ms**; (3) 100–400ms garis n→n+1 **mengisi** (`scaleX`) selama **`--motion-stepper-fill` 300ms**; (4) 250–450ms lingkaran n+1 crossfade Belum → Aktif + `scale` 0,92→1 (200ms) dan cincin memudar masuk; (5) 150–300ms isi langkah baru memudar masuk (tetap). Semua dengan `--motion-panel-ease` (tanpa pantulan). **Sebelumnya (n+1→n):** kebalikannya (garis menyusut ke kiri, lingkaran n+1 kembali Belum, lingkaran n crossfade Selesai → Aktif, centang memudar keluar). Hanya `transform`, `opacity` (elemen dekoratif), `background-color`, `border-color`, `color`, dan `stroke-dashoffset`; tanpa `width`. **`prefers-reduced-motion: reduce`:** semua durasi 0 (kelas `motion-reduce:transition-none motion-reduce:animate-none`): status langsung berganti, garis langsung penuh/kosong, centang langsung tampil. Fokus tetap ke judul langkah. **Jeda per keadaan yang dipasang P2 (P2-LAPORAN §2 butir 2):** Lanjut = lingkaran lama 0ms → garis 100ms (warna Selesai 400ms) → lingkaran baru 250ms dengan `zoom-in-92`, garis berikutnya 250ms; Sebelumnya = kebalikannya; saat panel baru dibuka **tanpa jeda**. Saat **Simpan** sukses semua lingkaran Selesai sesaat sebelum panel menutup (tetap).

**Sub-langkah "1 — 2":** referensi memakainya hanya di langkah 2 (Medical service/Cosmetic service). **Tidak dipakai di wizard ini** (isi langkah 2 satu halaman); anatomi dicatat untuk bila langkah dipecah kelak: dua lingkaran kecil 20px bernomor + garis pendek; aktif border/angka gelap, selesai border/angka `--success-solid`.

### 15.3 Kotak info

`Alert` varian `info` (§4: `--info-soft`/`--info-foreground`, ikon `Info`), `rounded-lg`, **tidak ikut tergulir**, ada di **semua** langkah. Teks menurut mode (`wizard.mode`, `07` §2d): `direct` "Isian diambil dari catatan yang sudah tersimpan. Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan." (bila `request_fields` kosong: "…Perubahan Anda langsung disimpan sesuai delegasi dokter."); `request_change` "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan."; `unavailable` memakai `Alert` `warning` (bukan info) berisi alasan (D-308 butir d) + tautan "Buka halaman kunjungan" (`visit_url`).

### 15.4 Isi tiap langkah

Satu kolom; label di atas field (`Label`, §2.1); field = `Textarea` (`ui/textarea`, 16px di ponsel). Nilai awal = catatan yang tersimpan (`wizard.record`). **Tiga keadaan field menurut mode [D-312 U2]:** field di `wizard.direct_fields` = **simpan langsung** (tanpa penanda tambahan); field di `wizard.request_fields` = **dikirim sebagai permintaan** (teks bantuan 14px `--muted-foreground` "Dikirim ke dokter sebagai permintaan." dan `Badge` `warning` "Menunggu dokter" di samping label **bila nilainya berubah**); field di luar kedua daftar = `readOnly`, latar `--muted`, bantuan "Hanya-baca." Mode `request_change` murni: semua field `request_fields`; mode `direct`: campuran sesuai daftar.

| Langkah | Isi |
|---|---|
| 1. Keluhan & Pemeriksaan | `complaint` "Keluhan"; `findings` "Hasil pemeriksaan" |
| 2. Diagnosis & Tindakan | `diagnosis` "Diagnosis"; `treatment` "Tindakan"; tombol `outline` "Lihat riwayat kunjungan" (ikon `History`) yang membuka **panel ketiga** (§18). Tidak ada odontogram |
| 3. Obat & Lampiran | `medication` "Obat/resep"; **Lampiran**: daftar berkas kunjungan (nama, ukuran, "Tampil ke pasien"/"Tidak tampil ke pasien") dan input unggah (JPG, JPEG, PNG, PDF; maks `config('clinic.medical_file_max_kilobytes')`); hanya bila `wizard.can_manage_files` — selain itu keterangan "Anda tidak punya izin mengelola lampiran." |
| 4. Ringkasan & Visibilitas | `summary` "Ringkasan pemeriksaan"; `recommendation` "Rekomendasi perawatan"; **Visibilitas**: satu `Switch` per bagian catatan ("Tampilkan ke pasien", dari `fields[].is_visible_to_patient`), hanya aktif bila `wizard.can_manage_visibility`, selain itu hanya-baca dengan keterangan; **"Alasan perubahan"** (`Textarea`, wajib) **hanya bila ada field `request_fields` yang berubah** (mode `direct` maupun `request_change`) |

`internal_note` dan kontrol/odontogram **tidak ada** (D-308). Galat validasi server tampil di bawah field (§2.1), fokus ke field galat pertama; galat gabungan `change_request` sebagai `Alert` `danger` di atas isi.

### 15.5 Footer

Garis pemisah di atasnya; tiga bagian `flex`:

| Langkah | Kiri | Tengah | Kanan |
|---|---|---|---|
| **1** | "Batal" (`ghost`) | — (tidak ada "Sebelumnya") | **"Lanjut"** (`default`, melebar ±50%) |
| **2–3** | "Batal" (`ghost`) | "Sebelumnya" (`outline`, ±37%) | **"Lanjut"** (`default`, ±37%) |
| **4 (akhir)** | "Batal" | "Sebelumnya" | **"Simpan"** (`default`; **nonaktif** bila mode `unavailable`, dengan alasan terlihat di kotak info) |

- **Satu tombol utama per panel** (aturan 4 DESIGN.md): "Lanjut"/"Simpan".
- **Panah:** "Lanjut" menampilkan ikon `ArrowRight` 16px **hanya saat hover atau fokus keyboard**; tanpa panah pada keadaan diam dan pada "Simpan" (pengecualian atas §1 "panah → hanya untuk pindah halaman": ini pindah langkah, mengikuti V3 §2.4). Tekan = `brightness-90` (bawaan tombol).
- **"Batal":** menutup wizard bila tidak ada isian yang berubah; bila ada, dialog konfirmasi (§8.1) "Buang isian yang belum disimpan?" (kalimat akibat "Perubahan pada catatan pemeriksaan {nama pasien} tidak akan disimpan.", tombol "Kembali" dengan fokus awal dan "Buang" `destructive`).
- **Simpan [D-312 U2]:** rantai berurutan (kontrak penuh, urutan, polling, dan galat: `03` §2.2 "Penyimpanan wizard"): (1) `PATCH` catatan untuk field `direct_fields` yang berubah (atau `PATCH {}` untuk membuat catatan pertama bila hanya ada perubahan `request_fields` dan catatan belum ada); (2) **sesudahnya** `POST` permintaan perubahan untuk field `request_fields` yang berubah (`proposed_values` + `reason`; butuh catatan yang sudah ada); (3) `PUT` visibilitas per sakelar yang berubah. Mode `request_change` murni hanya (2). Lampiran diunggah saat dipilih (tidak menunggu Simpan). Selama rantai: tombol Simpan `Spinner` dan `disabled`, panel memanggil `onSavingChange(true)`.
- **Setelah Simpan:** lingkaran 4 hijau → wizard menutup (§16) → panel detail menampilkan `Alert` `info` **ringkasan**: "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." (bagian kosong dihilangkan) + toast flash server per permintaan → tombol panel detail menjadi hijau "Edit catatan pemeriksaan ✓" (§17).
- **Bila permintaan (2) gagal setelah (1) sukses:** bagian (1) **tetap tersimpan**; `Alert` `danger` di atas isi wizard "Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. {galat}"; isian `request_fields` **tetap ada** dan Simpan berikutnya hanya mengirim yang belum (PATCH terlewat karena tidak ada beda). Wizard tidak menutup.
- Navigasi: "Lanjut" tidak memvalidasi isi (semua field boleh kosong, MED-02) kecuali kolom "Alasan perubahan" saat Simpan.
- Pergantian langkah: isi lama **memudar keluar → kosong → isi baru memudar masuk**, **tanpa skeleton** (V3 §2.5), total ≤0,5 dtk: tiap fade memakai **`--motion-step-duration` 150ms** (`02` §7.5), jadi keluar + masuk = 300ms (`panels/exam-wizard-panel.tsx:180`; keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; P#4); mengikuti `prefers-reduced-motion` (langsung ganti). Fokus pindah ke judul langkah (`h3`, `tabIndex=-1`).

## 16. Panel bertumpuk (`components/assistant-calendar/panels/calendar-panels.tsx`, ekspor bernama `CalendarPanels`) [D-310 butir 8 dan 9; V3 §2.2, §2.5]

Panel melayang dari tepi kanan: **detail** (§17) → **wizard** (§15) → **riwayat kunjungan** (§18); atau **walk-in** (§19). **Aturan tumpukan v2 [D-313; putaran 2, R2a T5]** (bawah → atas): **panel daftar pasien sesi** (§14.12) selalu paling bawah bila ada; **detail** di atasnya (atau paling bawah bila dibuka dari kotak), lalu wizard/riwayat; **walk-in** berdiri sendiri (dari area "Daftarkan") atau tepat di atas panel daftar sesi (tombol "Daftarkan pasien"). Entri `session-list` ada di union `CalendarPanelEntry`; `openSessionList` diimplementasikan K2 di `use-calendar-panels.ts`, panelnya P2. **Jalur impor [R0]:** `import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels'` (milik P; props `CalendarPanelsProps`, `@/types/assistant-calendar`); stub K selama F1 sudah dihapus dan halaman memakai panel ini (`03` §2.2). Halaman membuka panel **satu per satu lewat klik** (tanpa state awal ≥2 panel; `03` §2.2). Dibangun dari `@radix-ui/react-dialog` (sudah terpasang; tanpa paket baru), satu `Dialog` per panel dalam tumpukan, bukan `ui/sheet` bawaan (overlay Sheet menutup layar sekali dan tidak memuat panel kedua yang tetap terlihat).

### 16.1 Ukuran dan posisi

- **Lebar panel: 540px (`w-135`) di ≥768px** [alasan: sheet `FormSheet` 440px (§8.2) terlalu sempit untuk stepper empat kolom berjudul dua baris dan grid dua kolom panel detail; 540px = ±45% jendela 1210px di V3 dan tetap ≤50% pada 1280px; satu lebar yang sama untuk semua panel membuat hitungan geser sederhana]; **penuh layar di <768px** (`inset-0`, tanpa radius).
- Tinggi ±92% tinggi layar (`top-4 bottom-4` = 16px dari tepi atas/bawah), jarak kanan `right-4` (16px), `rounded-2xl` (§7.3), bayangan `--shadow-float`, latar `--card`. Panel menimpa top bar (`z` di atas lembar).
- **Overlay:** satu `--overlay` polos di belakang **seluruh tumpukan** (hanya dipasang panel pertama); panel di bawahnya tidak diberi redup tambahan dan **tidak mengecil** (V3 §2.5).

### 16.2 Tumpukan dan geser

- **Panel pertama** masuk **dari kanan** (geser ke kiri) selama `--motion-panel-duration` dengan `--motion-panel-ease`; overlay memudar masuk sedikit lebih dulu.
- **Celah antar-panel [D-321 (10)]:** antara tepi kanan panel teratas dan tepi kiri bagian "intip" panel di bawahnya ada **celah 12px** (`--spacing(3)`; geser panel teratas ditambah 12px ke kiri, kelas skala, tanpa nilai arbitrer); lebar intip tetap ±112px (`w-28`); bayangan `--shadow-float` dan radius 16px tetap, sehingga panel bawah terbaca sebagai kartu terpisah (A1 #12). Menggantikan posisi v1 yang membuat kedua tepi bersentuhan (`panel-layer.tsx:40-44`, E4 §5). Hanya ≥768px (ponsel tanpa intip).
- **Panel kedua dan ketiga** muncul **di sisi kiri panel di bawahnya** (mulai transparan), lalu **bergeser ke kanan** sambil makin jelas ke posisi panel teratas (jarak kanan 16px + lebar "intip" di bawah); **panel di bawahnya terdorong ke kanan** hingga hanya tepi kirinya terlihat selebar **`w-28` (112px, ±10% jendela di V3)** — rel ikon dan sedikit isi — sisanya keluar layar. **Hanya satu panel lama terlihat**; panel yang lebih dalam keluar layar sepenuhnya.
- **Penutupan** panel teratas: bergeser **ke kiri sambil memudar**, panel di bawahnya meluncur kembali ke posisi penuh; durasi dan kurva sama.
- **Panel lama tetap terpasang** (state wizard tidak hilang saat panel riwayat dibuka di atasnya) tetapi `inert` + `aria-hidden` (Radix) dan **bagian "intip" tidak interaktif** (tidak diperagakan V3; kembali hanya lewat `>`, Esc, atau tombol di panel).
- **Ponsel (<768px): tanpa "intip":** tiap panel penuh layar; panel baru masuk dari kanan dan menutupi panel di bawahnya (yang tetap terpasang tetapi `inert`, tersembunyi setelah animasi); tutup = geser balik. Satu panel terlihat.
- **Reduced motion:** `prefers-reduced-motion: reduce` mematikan semua geser dan memudar (`02` §10): panel langsung muncul/hilang di posisi akhir; urutan DOM, fokus, dan "intip" tidak berubah.

### 16.3 Menutup, Esc, dan fokus

- **Tombol `>`** (`ChevronRight`, `aria-label` "Tutup panel") di kanan atas panel **bertumpuk** (wizard, riwayat, walk-in) menutup **hanya panel teratas** dan kembali ke panel di bawahnya. Panel **pertama** (detail) memakai tombol "×" (`X`, `aria-label` "Tutup") yang menutup seluruh tumpukan dan overlay.
- **Esc** menutup **hanya panel teratas** (Radix `DismissableLayer`: Esc diproses lapisan teratas). Esc di wizard dengan isian berubah memicu dialog konfirmasi yang sama dengan "Batal" (§15.5) — dialog itu menjadi lapisan teratas, Esc berikutnya menutup dialog dulu. Klik di overlay menutup **seluruh tumpukan** hanya bila tidak ada isian wizard berubah; bila ada, dialog konfirmasi.
- **Fokus:** saat panel terbuka, fokus pindah ke **judul panel** (`h2`, `tabIndex=-1`) — bukan ke kontrol pertama; fokus terkurung di panel teratas (Radix Dialog modal); saat ditutup, fokus **kembali ke pemicunya**: panel detail → kartu pasien (atau ruang kosong) yang dibuka; wizard → tombol "Isi catatan pemeriksaan" (**tombol pembuka diteruskan dari klik** lewat `event.currentTarget` ke `CalendarPanels` dan disimpan per lapisan, karena klik di Safari atau lewat alat otomatis tidak memfokuskan tombol dan `document.activeElement` jatuh ke judul; cadangan lama tetap: elemen fokus saat dibuka, lalu judul panel teratas; `calendar-panels.tsx:171-185`, `detail-footer.tsx:49`; V4 T6, P putaran 3); riwayat → tombol "Lihat riwayat kunjungan"/ikon rel; walk-in → ruang kosong yang diklik. **Pengecualian walk-in sukses [keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; V4 N2, K putaran 6]:** `onChanged(id)` dari panel walk-in mengisi `pendingFocusId`; begitu kartu pendaftaran baru muncul di grid ia **digulir ke area tampak** (`scrollIntoView({ block: 'nearest' })`) dan **menerima fokus**: bila panel masih terbuka, kartu itu menjadi **pemicu fokus-kembali** (`useCalendarPanels.setTrigger`), bila tumpukan sudah kosong langsung difokus (`pages/staff/assistant-dashboard.tsx:105-118`, `calendar-grid.tsx:95-106`). `onChanged()` tanpa id tidak berubah (fokus ke pemicu semula). Polling kalender tidak memindah fokus panel.
- Tidak ada `ui/popover` di dalam panel yang meluber keluar panel (referensi: daftar treatment meluber menutupi footer, V3 §2.4): `Select` memakai portal bawaan `ui/select` dan tidak menutupi footer wizard.
- **Penyimpanan dan galat akses [R0 S3]:** selama rantai simpan panel memanggil `onSavingChange(true/false)` (K menjeda reload kalender, `03` §2.2); respons **403/404** di tengah jalan menutup seluruh tumpukan dan menampilkan toast `error` (fokus kembali ke pemicu); 422 ditangani di tempat.
- Atribut: tiap panel `role="dialog"` `aria-labelledby` judul; tumpukan diberi `data-test="calendar-panels"`, panel `data-test="calendar-panel-{detail|wizard|history|walk-in}"`.

## 17. Panel detail pendaftaran (`panels/appointment-detail-panel`) [D-310 butir 2, 5, 6; D-312 U3; V3 §2.2]

Dibuka dari kartu pasien. Data dimuat **saat dibuka** dari `GET staff/calendar/appointments/{appointment}` (JSON, `03` §2.2); selama memuat: **skeleton `Skeleton className="bg-muted"`** seukuran isi (kartu pasien, tiga baris info, grid umum) — referensi tidak memakai skeleton (V3 §2.2), tetapi `§10` mewajibkannya untuk blok yang dimuat. Galat: `Alert` `danger` "Gagal memuat detail pendaftaran." + "Coba lagi" (`ghost`); 404 di luar scope: panel menutup dan toast `error` "Pendaftaran tidak ditemukan." (tidak membocorkan keberadaan).

**Susunan (dari atas):**

| Bagian | Isi |
|---|---|
| **Rel ikon kiri** (strip `--muted`, tiga tombol bulat `Button` `outline` ikon 44px) | (1) `History` "Riwayat kunjungan" → panel ketiga (§18); (2) `Paperclip` "Lampiran" → membuka wizard langsung di langkah 3 (nonaktif bila wizard belum aktif, alasan di tooltip); (3) `UserRound` "Profil pasien" → tautan ke `patient_url` — **hanya dirender bila `patient_url` bukan null** (D-132). Semua `aria-label`+tooltip (`02` §9). **Di ponsel (<768px) rel berubah mendatar** (`flex-row`, garis bawah; ≥768px vertikal, garis kanan; `panels/detail-rail.tsx:48`) agar tidak memakan lebar panel penuh layar [keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; P§6.7] |
| **Header** | "No. Referensi" (12px abu) + `reference_number` (16px/600) + titik pemisah + chip sumber dengan **`source_label` lengkap** ("Online" / "Langsung (petugas)"; kartu kalender memakai `source_short_label`, D-312 U3 (4)); kanan: tombol "×" (§16.3) |
| **Kartu pasien** | `Avatar` inisial 40px; "Nama pasien" abu 12px + `patient_name` 16px/600 + No. RM; kanan: **dropdown Status** (`ui/dropdown-menu`; pemicu = badge status + chevron, label `status_label`) berisi **hanya aksi yang diizinkan server** (`actions`): "Check-in", "Panggil", "Tandai Tidak Hadir", "Pulihkan ke antrean", "Batalkan pendaftaran"; semua memakai route lama (`03` §2.2); "Batalkan" dan "Tidak Hadir" membuka dialog konfirmasi (§8.1; batal dengan alasan wajib, `07` §2d). **"Selesai" tidak ada di dropdown** (tombol terpisah di kaki panel, di bawah). Tanpa aksi tersedia: pemicu hanya badge tanpa menu |
| **Baris info** | **Satu kolom di ponsel; mulai `sm` dua kolom:** Sesi dan No. antrean berdampingan, "Dokter & cabang" `sm:col-span-2` (`appointment-detail-panel.tsx:225,246`; V4 T5), tiap kotak kotak ikon netral 40px (`02` §9): **Sesi** "08.00–12.00 WIB" (+ tanggal) · **No. antrean** "No. 3" · **Dokter & cabang** "drg. Rina · Cabang Utama". Menggantikan baris Payment/Bill/Send Reminder (D-310 butir 2); tidak ada baris catatan bibir/alergi di kartu pasien (tidak ada datanya) |
| **Alasan** (bila ada) | `Alert` `info`/`danger`: `rejection_reason` / `cancellation_reason` (satu-satunya catatan tingkat pendaftaran) |
| **Ringkasan simpan** (bila baru menyimpan) | `Alert` `info` "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." (§15.5); hilang saat panel ditutup |
| **Informasi umum** | Grid dua kolom, label 12px abu + nilai: Nama lengkap, No. RM, Cabang, Dokter, Sumber, Status. **Tanpa** NIK, nomor HP, e-mail, alamat, tanggal lahir (whitelist D-132: tidak ada di JSON detail) |
| **Kaki panel** (garis di atasnya), dari atas | (1) Dua tombol **putus-putus** (`border-dashed`, `min-h-11` ≥44px, `h-auto`, teks boleh terbungkus `whitespace-normal`, `min-w-0`) **bertumpuk satu kolom di ponsel dan berdampingan sama lebar mulai `sm`** (kaki `grid-cols-1`, baris tombol `grid-cols-1 sm:grid-cols-2`; `detail-footer.tsx:12,34-35`; V4 T4, kaki tidak meluber): **catatan pemeriksaan** dan **"Buka halaman kunjungan"** (tautan ke `visit_url`; nonaktif bila `visit_url` null). (2) **"Selesai"** — tombol besar **penuh lebar** terpisah seperti "Finish" referensi [D-312 U3 (3)]. (3) Baris keterangan di bawahnya |

**Dialog batal dan galat akses di panel [keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; P#5, P#6]:** "Batalkan pendaftaran" dan "Tandai Tidak Hadir" membuka dialog yang **ditulis khusus di `panels/`** (`status-confirm-dialog.tsx`), bukan `StaffCancelAppointmentDialog`, karena panel perlu callback sukses untuk memuat ulang detail dan memakai teks `07` §2d: batal "Kuota sesi akan dibuka untuk pasien lain." (`panels/panel-text.ts:46`), tidak hadir memakai teks yang sama dengan `MarkNoShowDialog`. Respons **403** pada aksi status memakai teks akses hilang yang sama dengan 404, "Anda tidak lagi punya akses ke pendaftaran ini." (`panels/panel-visit.ts:12-13`); teks 403 "Anda tidak punya izin menyimpan catatan ini." hanya untuk simpan catatan di wizard (`panel-visit.ts:17-18`). Keduanya menutup tumpukan + toast `error` (§16.3).

**Pendaftaran menunggu persetujuan di panel detail [D-315]:** dropdown Status tidak memuat aksi antrean; baris No. antrean "—"; **jadwal lama [D-323]:** bila `reschedule_from` tidak null, di bawah baris info tampil kotak info netral berjudul **"Jadwal lama"** (sumur `--muted`, kotak ikon `CalendarClock`): "{jam}–{jam} {zona} · {tanggal pendek}", "{doctor_name} · {branch_name}", "{reference_number} · {status_label}", lalu **`note` dari server apa adanya** (tidak dirender bila null) (14px `--muted-foreground`; mis. "Jadwal lama dibatalkan bila permintaan ini disetujui."); judul panel tetap "Detail Pendaftaran" dengan label "Pindah jadwal" di header; **kaki panel** berisi **"Setujui"** (`default`, tombol utama panel, penuh lebar 44px, bila `actions.approve`; `POST approve`, sesudah sukses detail dimuat ulang dan `onChanged()`) dan **"Tolak"** (`outline` bertuliskan merah, bila `actions.reject`; dialog alasan §14.5a) **menggantikan** tombol catatan pemeriksaan dan "Selesai" (tidak relevan sebelum disetujui). Tanpa flag: keterangan alasan server bila ada.

**Tombol "Pindahkan…" [D-316 (6)]:** `Button` `outline` (ikon `MoveRight`) di baris tombol putus-putus kaki panel (atau baris sendiri di atas "Selesai"), tampil bila `actions.reorder` atau `actions.reschedule`; memanggil `CalendarPanelsProps.onMoveRequest(id, tombol)` sehingga halaman membuka `MoveAppointmentDialog` (§14.13, `source = 'button'`). Ini jalur utama non-drag (WCAG 2.5.7) dan di ponsel. Sesudah pindah sesi berhasil, panel detail **diganti pendaftaran pengganti**; sesudah urut ulang, detail dimuat ulang (B8, §14.13, D-325).

**Tombol catatan pemeriksaan [D-312 U3 (2)]:**

| Keadaan | Tampilan |
|---|---|
| Belum ada isi (`wizard.has_content` false) | **"Isi catatan pemeriksaan"**: `outline` putus-putus, border `--primary`, teks dan ikon `--primary` di atas `--card` (**4.84** ✔); membuka wizard (§15). Nonaktif bila `wizard.active` false (alasan `wizard.reason` di teks bantuan di bawahnya, mis. "Catatan pemeriksaan bisa diisi setelah pasien dipanggil.") |
| Sudah ada isi (`has_content` true) | **Hijau penuh**: latar `--success-solid`, teks putih (**5.02** ✔ ≥4.5), ikon `Check` 16px di kanan teks, tulisan **"Edit catatan pemeriksaan"** (V3 §2.6, "Edit Medical Checkup ✓"); hover `brightness-95`, tekan `brightness-90`, cincin fokus `--ring`; tetap membuka wizard |

**Tombol "Selesai" [D-312 U3 (3)]:** `Button` `default` (tombol utama panel, gradien `--primary-gradient`) penuh lebar, 44px. **Aktif hanya bila `actions.complete`** (server); klik = `POST` `complete` tanpa dialog (bukan aksi merusak). Saat **nonaktif** (`disabled:opacity-50`): di bawahnya baris keterangan (ikon `Info` 16px + 14px `--muted-foreground`) berisi **`actions.complete_reason` apa adanya dari server** (pemetaan: `03` §2.2); frontend **tidak** menurunkan teks atau aturan. Saat aktif keterangan tidak dirender. Dengan ini panel punya **satu tombol utama** (aturan 4 DESIGN.md): "Selesai"; tombol catatan dan "Buka halaman kunjungan" adalah `outline`/hijau sekunder dan dropdown Status bukan tombol utama.

## 18. Panel riwayat kunjungan (`panels/visit-history-panel`) [D-308, D-311 butir 3; MED-11]

Panel **ketiga** (di atas wizard) atau di atas detail (dari rel ikon). Dimuat saat dibuka dari `GET staff/calendar/appointments/{appointment}/visit-history`; skeleton `bg-muted` (tiga entri). Judul "Riwayat Kunjungan" + nama pasien; tombol `>` (§16.3).

- **[Diganti D-321 (9): bentuk timeline garis + titik diganti kartu; isi tiap entri tetap.]** **Kartu per kunjungan [D-321]:** latar isi panel `--muted`; tiap kunjungan satu `Card` putih (border `--border`, `rounded-2xl` 16px, padding 16px, tanpa bayangan), jarak antar-kartu 12px; di kiri kartu **tanggal dua baris** (bulan singkat 12px `--muted-foreground`, mis. "Nov"; tanggal 20px/600 `--foreground` `tabular-nums`, mis. "10"; tahun di `aria-label`/teks lengkap), di kanan isi berikut. Isi lama: **Timeline vertikal** terbaru dulu (maks 10 kunjungan): garis kiri 2px `--table-border`, titik 8px per entri (`--foreground`; kunjungan terbaru `--primary`), di kanan titik: tanggal lengkap "Selasa, 10 November 2026" (zona cabang, `formatLongDate`) + jam, "drg. Rina · Cabang Utama" (14px abu), lalu bagian catatan tiap kunjungan sebagai daftar label–nilai: Keluhan, Hasil pemeriksaan, Diagnosis, Tindakan, Obat/resep, Ringkasan pemeriksaan, Rekomendasi perawatan. Bagian kosong tidak ditampilkan; seluruhnya kosong: "Catatan kunjungan ini belum diisi." Teks panjang memakai `ExpandableText` (§7.6).
- **Visibilitas dan privasi:** tampil **hanya** apa yang boleh dibaca asisten di kode sekarang (scope praktik, `Visit::clinicallyViewableBy`, D-167/D-191) dan **tanpa `internal_note`** (D-308 butir f). Bagian catatan **tidak** disaring menurut `is_visible_to_patient` (itu untuk portal pasien, MED-08); petugas dalam scope membaca isi klinis kunjungan yang boleh dibukanya. Kunjungan dari praktik di luar scope tidak muncul sama sekali. Tidak ada nomor HP/NIK.
- Tiap entri: tautan "Buka kunjungan" (`visit_url`, bila ada) berupa `Button` `link`.
- Kosong: "Belum ada kunjungan sebelumnya." Galat: `Alert` `danger` "Gagal memuat riwayat kunjungan." + "Coba lagi".

## 19. Panel walk-in (`panels/walk-in-panel`) [D-309]

Dibuka dari klik **ruang kosong** di dalam blok sesi dengan kuota tersisa (§14.4). **Entri tumpukan [R0 W5]:** `{type: 'walk-in', session: CalendarSession | CalendarWalkInAlternative}` — entri **membawa ringkasan sesinya sendiri** (dokter, cabang, jam, kuota), sehingga panel tidak bergantung pada prop `sessions` dan tetap bekerja untuk sesi alternatif yang tidak tampil di kalender (tipe: `@/types/assistant-calendar`). Memakai **form dan route walk-in yang ada** (tidak membuat route baru): komponen `components/booking/walk-in-patient-field.tsx` (cari pasien, akun sementara, anggota keluarga, pasien tanpa akun; tombol "Cari" tetap, D-287 (5)) dan checklist `booking-checklist` varian petugas. Susunan, dari atas: judul "Daftarkan pasien" + tombol `>` (atau "×" bila panel pertama) → **ringkasan sesi terisi dan hanya-baca** (sumur key-value §3: Dokter, Cabang, Sesi "08.00–12.00 WIB", Tanggal, "Sisa kuota N") → pilih pasien → alert masalah (kuota penuh dengan sesi alternatif DL-42, sudah terdaftar) → checklist "Identitas pasien sudah dicek" (wajib) → satu tombol utama **"Daftarkan pasien"** (nonaktif bila belum ada pasien atau checklist belum dicentang, alasan terlihat `05` §3.4).

- Simpan = `POST staff/walk-in` lewat `postJson` (`resources/js/lib/json-post.ts:25`; `Accept: application/json`, `03` §2.2): sukses `201 {booking}` → panel menampilkan ringkasan sukses (isi mengikuti sheet petugas `05` §5: "Pasien terdaftar", badge **Terdaftar**, "Nomor antrean N", "Daftarkan pasien lain"/"Selesai") di dalam panel yang sama, kalender dimuat ulang (`onChanged(id pendaftaran baru)`), dan kartu baru disorot (`--primary-soft` + isian `--brand-pink-soft` "Baru", `05` §5). Galat 422 kapasitas = `Alert` `danger` + `alternativeSessions` (maks 5 tombol sesi; memilih salah satu **tidak** pindah ke sesi di kalender: panel mengganti `session` pada entri dengan `CalendarWalkInAlternative` yang dipilih dan membuka kembali form; ringkasan sesi memakai `doctor_name`, `branch_name`, `starts_at`/`ends_at`, dan `remaining_capacity` dari entri itu).
- **Deteksi dini "sudah terdaftar" tidak ada di panel** (panel tidak menerima `activeAppointments` seperti halaman walk-in); keadaan itu hanya muncul sebagai galat 422 dari server setelah "Daftarkan pasien" [P-LAPORAN §7 #8, keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311]. Pembentuk body `walkInPayload` menyalin `payload()` halaman walk-in: OQ-69. Setelah sukses, fokus dan gulir ke kartu baru: lihat pengecualian di §16.3.
- Tidak ada wizard dan tidak ada langkah (bukan panel pemeriksaan).
