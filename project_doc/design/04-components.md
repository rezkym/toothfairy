# Design 04 — Komponen

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diselaraskan dengan hasil M12 (D-252..D-263) pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 November 2026 — §1 (tinggi tombol baris tabel), §7.1–§7.7 diselaraskan dengan Data Table semua daftar, bar atas, pemilih tanggal [D-285..D-299]; 30 November 2026 — §7.4 dan §7.1a: bar info dihapus, paginasi pindah ke baris bawah dengan pola bawaan shadcn [D-304]; 2 Desember 2026 — §7.1, §7.1a, §7.4, §7.5, §7.7: bar atas dua baris, "Baris per halaman" pindah ke baris atas [D-331]; 1 Desember 2026 — §7.1 dan §7.1a: animasi Lottie di tabel kosong [D-305] |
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
- **Tab pil** (navigasi tab ber-URL): pita `bg-tab-strip` `rounded-tab-strip`, daftar `gap-1 p-1.5`; item `h-11 md:h-10 rounded-full px-4 text-sm font-medium`; aktif `bg-tab-active text-primary-foreground shadow-tab`; tidak aktif `text-muted-foreground hover:bg-card hover:text-foreground`; cincin fokus D-114; bergulir horizontal di dalam pitanya. `patient-tabs` di `staff/patients/show` memakai tab pil di bawah 1280px (pil aktif digulir ke tampilan) dan **menu tegak** mulai 1280px [D-340, D-342, D-343, D-344, `03` §7a]. Pita tab ber-URL juga diterapkan di `pages/staff/visits/show.tsx` (`components/odontogram/tooth-surface-picker.tsx`, segmented pemilih permukaan gigi yang bukan tab ber-URL, juga memakai `bg-tab-strip`). `[TERBUKA]` `components/change-requests/change-request-status-tabs.tsx` dan `pages/staff/schedules/index.tsx` masih memakai item `h-10` tanpa pita dan tanpa `shadow-tab`; `components/visits-history/patient-history-tabs.tsx` memakai item `h-11 md:h-10` tanpa pita dan tanpa `shadow-tab`; usulan jalur A: satu komponen tab pil bersama (belum diputuskan). Segmented `ToggleGroup` di filter laporan dan dialog pindah akun memakai `bg-tab-active` untuk item aktif.
- **Selaras kode:** tombol nonaktif memakai `disabled:opacity-50` (bukan latar `--muted`, D-237 butir 6); `Input` dan `Select` `rounded-md` (10px). Tinggi tombol/isian: lihat butir Ukuran di atas (D-238 butir 3).
- Pengecualian: di `staff/reports/index` Ekspor adalah aksi utama (design/06, D-212).

## 2. Form

### 2.1 Field (`ui/input`, `ui/select`, `ui/textarea`, `ui/checkbox`, `ui/radio-group`, `ui/label`, `input-error` kit)

- **Label di atas field**, 14px/500 `--foreground`, jarak 8px. Placeholder **bukan** pengganti label.
- **Isian:**
  - latar putih, border `--input`, radius kontrol, tinggi 40px (ponsel 44px) — `ui/input` dan trigger `ui/select` ukuran default memakai `h-11 md:h-10` (bawaan kit 36px diperbaiki, MT-T11.6-01, D-238 butir 3; `Select` ukuran `sm` tetap `h-8`);
  - teks 16px (wajib 16px di ponsel [DL-52]), placeholder `--placeholder`. Kolom cari daftar (`SearchField`) 16px di semua lebar, juga mulai 768px [D-300].
  - **Select dengan nilai panjang [D-334]:** trigger `min-w-0` dan elemen nilai `truncate` (satu baris, dipotong "…"), sehingga nilai seperti "drg. Nama Panjang M.Kom. · Cabang Utama" tidak melebarkan trigger melewati sheet/dialog (dulu `line-clamp-1` + `flex` saling membatalkan, wadah gulir sheet bisa digeser ke samping); teks lengkap tetap di DOM dan nama aksesibel trigger. **Daftar pilihan:** `SelectItem` membungkus teks panjang ke baris berikut (tidak terpotong), `SelectContent` dibatasi `max-w-(--radix-select-content-available-width)` (var Radix) sehingga tidak melewati layar di 390px. Tanpa nilai piksel mentah. **Pengecualian disengaja:** pemilih yang desainnya membungkus teks (pemilih "Sesi" antrean dan "Posisi di antrean" dialog Pulihkan, design/03 §6) menimpa dengan `*:data-[slot=select-value]:text-clip *:data-[slot=select-value]:whitespace-normal` pada trigger (twMerge menghapus `truncate`); jangan memakai `line-clamp-none` (tidak lagi menimpa apa pun).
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
| **Kartu info** | PNG P11 | Kotak ikon netral 40px + judul 16px/600 + deskripsi 14px abu, satu baris; grid 2 kolom (desktop) / 1 kolom (ponsel); semua kartu dalam satu baris sama tinggi; dibuat dengan `Card` | Info sesi (dokter, cabang, jam), info cabang. (Identitas pasien di `staff/patients/show` tidak lagi kartu info: daftar label–nilai di panel profil [D-340]) |
| **Kartu angka** | PNG P12 | `Card` `border-0 bg-muted`, padding 12 (≥768px 16), `gap-3`. Dashboard petugas (`pages/staff/dashboard.tsx`): label dalam **cip putih** (`rounded-lg bg-card px-2.5 py-1 text-xs font-semibold shadow-xs`) di kiri atas dan angka `text-3xl` 600 `tabular-nums` rata kanan; laporan dan antrean petugas: `Card` `gap-0 border-0 bg-muted p-4` dengan angka `text-2xl` 700 `tabular-nums`. **Tanpa** ikon berwarna, **tanpa** sparkline, **tanpa** persen hijau otomatis [TASTE §5]. `[TERBUKA]` dua gaya angka (30px/600 vs 24px/700) | Dashboard petugas (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai), laporan, antrean |
| **Sumur key-value** | MP4 detik 7 | Latar `--muted`, radius 10, baris 32–40px: ikon 16px + label abu di kiri, nilai `--foreground` di kanan | Ringkasan booking di sheet sukses, detail booking |

**Varian kartu data [Keputusan USER 11 Nov 2026, D-144]:** kartu info yang nilainya adalah **data utama** halaman (~~identitas pasien di `staff/patients/show`~~ [diganti D-340: daftar label–nilai di panel profil, nilai tetap 14px `--foreground`], info pendaftaran di `patient/appointments/show` dan `staff/appointments/show`) memakai nilai **14px berwarna teks utama `--foreground`**, bukan abu; judul tetap 16px/600. Dasar: DESIGN.md aturan emas 1 "keterbacaan menang". Kartu info yang nilainya hanya keterangan pendukung tetap memakai deskripsi abu seperti baris tabel di atas.

Aturan grid kartu:

- Jumlah kolom dipilih dari **jumlah item**: 4 angka = 4 kolom (desktop) / 2×2 (ponsel), bukan 3 kolom dengan satu yatim [TASTE §4.2].
- Kartu dalam satu baris punya tepi bawah yang sama.

### 3.1 Panel profil, daftar label–nilai, dan kartu Ringkasan pasien [D-340, D-341, D-342, D-343, D-344]

| Pola | Komponen | Aturan |
|---|---|---|
| **Panel profil** | `components/patients/patient-profile-panel.tsx` (`data-test="patient-profile-panel"`) | **Satu** `Card` (tanpa `Card` bersarang; `gap-0 p-0 md:p-0`, lebar 320px `xl:w-80` di ≥1280px) berisi tiga seksi yang memegang padding sendiri `p-4 md:p-5` dan, mulai seksi kedua, `border-t` selebar kartu [D-344 butir 1]: (1) avatar inisial 56px (`Avatar` + `AvatarFallback` `bg-muted`, hiasan `aria-hidden`) — **di atas nama mulai 1280px** (`xl:flex-col`), di samping nama di bawahnya [D-344 butir 2] —, nama (h1 terlihat mulai `lg`, D-46), meta, badge No. RM, dan aksi; (2) menu bagian (garis atas hanya ≥1280px; di bawahnya pita pil yang digulir `scrollLeft` agar pil aktif terlihat, tanpa `scrollIntoView` [D-344 butir 3]); (3) dua blok daftar label–nilai. Satu tombol utama ("Daftarkan ke sesi"); "Lainnya" tetap `outline` ikon (`size-11 md:size-10`) di kiri untuk semua peran [D-344 butir 4] |
| **Daftar label–nilai** | `components/patients/patient-info-list.tsx` (`patient-info-identity`, `patient-info-contact`) | Judul blok h2 16px/600 + `dl`; baris `flex items-start justify-between gap-4`; label (`dt`) 14px `--muted-foreground` dan `shrink-0`; nilai (`dd`) rata kanan 14px `--foreground`, `min-w-0 break-words`; NIK dan tanggal lahir `tabular-nums`, HP pasien dan akun `whitespace-nowrap`; padding `p-4 md:p-5` per blok; garis seksi `border-t` ada di wadah grid saat blok berdampingan (768–1279px) dan di blok "Kontak & akun" saat bertumpuk (<768px dan ≥1280px) [D-344 butir 1]; **tidak bisa dilipat** (tanpa tombol atau `aria-expanded`); nilai kosong "—" |
| **Kartu Ringkasan** | `components/patients/patient-summary.tsx` (`patient-upcoming`, `patient-recent-visits`) | Dua `Card` `gap-3` dengan `role="region"` dan `aria-labelledby` ke h2 16px/600. Baris pendaftaran: tanggal lengkap + jam (zona cabang) tebal, "dokter · cabang" abu, badge `status_label` di kanan dengan tone `APPOINTMENT_STATUS_TONE` (§5.1) dan garis kiri 4px dari tone itu, di atas `--muted` (`02` §4); seluruh baris satu tautan ke `staff/appointments/show` bila `can_view`, bila tidak teks biasa. Baris kunjungan: latar `--muted`, **garis kiri 4px `border-l-input`** (di `--muted` kontras 3,20:1, di putih 3,44:1; keduanya ≥3:1 untuk elemen grafis, WCAG 1.4.11), tanggal ringkas tebal + "dokter · cabang" abu, satu tautan ke `staff/visits/show`. "Lihat semua kunjungan" = `TextLink` (`min-h-11 lg:min-h-10`) ke `?tab=visits`, bukan tombol |

Aturan emas yang berlaku: `Card` tanpa bayangan, status = teks + warna (tidak warna saja), nilai hanya dari token (tanpa hex, piksel, atau kelas arbitrer), target sentuh ≥44px di ponsel.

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
- **Daftar penuh [D-291, D-294; menggantikan "kolom cari → total → tabel → `Pagination`"]:** urutan blok dari atas **[D-331, mengganti urutan satu bar D-291]**: **baris 1** filter halaman + "Reset" (`DataTableToolbar`; hanya halaman yang punya filter; §7.5) → **baris 2 = baris atas tabel** `DataTableTopRow` ("Baris per halaman" di kiri, kolom cari milik toolbar di kanan; di ponsel kolom cari di baris sendiri sesudah filter, lalu "Urutkan menurut" kiri dan "Baris per halaman" kanan; ringkasan pilihan di baris sendiri di bawahnya bila ada) → tabel (tanpa data: judul tetap + satu baris kalimat) → **baris bawah** `DataTablePagination` (rentang "1–10 dari N" di kiri; "Halaman x dari y", `« ‹ › »` di kanan, **tanpa** "Baris per halaman"; §7.4) [D-304, D-331; ~~"Baris per halaman" di baris bawah~~ diganti D-331; ~~bar info `DataTableInfoBar` di atas tabel dan paginasi bernomor~~ diganti D-304]. Pola ini dikemas `AdminListSection` (`components/admin/admin-list-section.tsx`) untuk halaman admin Dokter, Cabang, Teks persetujuan, dan WhatsApp: bar atas + hook + tabel + kalimat kosong + paginasi (§7.7) [D-289]. **Tanpa teks jumlah di atas daftar** ("32 pendaftaran", "{n} pasien", "{n} sesi", "{n} catatan", "{n} pengguna", "{n} lampiran/kunjungan/jadwal kontrol" di tab dan panel dihapus; hanya rentang "1–10 dari N" di baris bawah yang tersisa) [D-288]; fokus yang dulu jatuh ke total kini jatuh ke wadah daftar (`approval-list`, `change-request-list`). **Tidak disentuh:** "{n} lampiran" di detail kunjungan pasien (`components/visits-history/patient-visit-file-list.tsx:37`, D-192), yang bukan daftar Data Table. Tabel tanpa paginator (antrean, kondisi gigi, tiga panel `staff/visits/show`) tanpa baris bawah.
- **Tanpa data / tanpa hasil [D-273]:** tabel **tidak hilang**: judul kolom tetap tampil (≥768px; di ponsel `sr-only`) dan satu baris isi `TableEmpty` berisi pesan halaman; tanpa kata kunci = kalimat "Belum ada …"; dengan kata kunci = kalimat "tidak ada yang cocok" (teks per halaman: `07` §2a). `TableEmpty` (`ui/table`, props `columnCount`, isi bebas): `TableRow variant="empty"` (`block md:table-row`, tanpa hover) + sel `colSpan={columnCount}` dan `col-span-full` (menjangkau seluruh grid ponsel), `px-3 py-8 text-center text-muted-foreground max-md:block`, `data-slot="table-empty"` (`components/ui/table.tsx:135`). **`max-md:block` [D-290, memutuskan usulan D-277 dan bagian pertama OQ-56 (k)]:** di <768px sel menjadi blok selebar bingkai sehingga pesan kosong rata tengah di dalam bingkai; tanpa itu sel `table-cell` di dalam baris `block` menyusut sesuai isi dan pesan pendek tampak bergeser dari tengah (terukur 7px untuk "Tidak ada versi yang cocok. Periksa kata kunci." di 390px; dengan `max-md:block` 0px). Halaman memberi `<p data-test="…-empty">` tanpa kelas tampilan (diurus sel). Semua tabel daftar memakai `DataTable`, yang memasang `TableEmpty` sendiri di `TableBody` dan menerima kalimat kosong lewat prop `emptyState` (§7.1a); jumlah kolom = kolom + kolom pilih (bila ada). Pengecualian satu-satunya: `ReportTable` (`staff/reports`, bukan Data Table [D-285 (4)]) tetap ber-layout tabel di ponsel (baris `table-row`, bukan `block`), sehingga baris kosongnya memakai `TableRow variant="empty"` + `TableCell colSpan` dengan `data-slot="table-empty"` yang sama, bukan `TableEmpty` (`components/reports/report-table.tsx:69`).
- **Ringkasan di dashboard:** maks 5 baris + link "Lihat semua" di header kartu, tanpa paginasi [TASTE §7.8] — **hanya bila halaman tujuan "Lihat semua" ada** di `design/06`. Pengecualian: "Pendaftaran mendatang" di Beranda pasien menampilkan semua baris tanpa link, karena tidak ada halaman daftar pendaftaran pasien [D-36].
- **Animasi tabel kosong [D-305]:** `DataTable` memasang di dalam `TableEmpty`, **di atas** kalimat kosong (yang tidak berubah), animasi Lottie dekoratif `components/data-table/data-table-empty-animation.tsx` (`data-slot="table-empty-animation"`, `aria-hidden`, `loop` + `autoplay`; `size-28` = 112px di ponsel, `md:size-36` = 144px mulai 768px, rata tengah) dalam tumpukan `flex flex-col items-center gap-3`. Aset lokal `resources/js/assets/lottie/empty-table.json` (tanpa permintaan ke lottie.host); dimuat lazy (`React.lazy` + `Suspense`, fallback kotak kosong `size-28 md:size-36` agar tinggi baris tetap). Berlaku semua Data Table, termasuk antrean dan panel `staff/visits/show`; `ReportTable` tidak.
- Checkbox per baris: hanya pada tabel dengan aksi massal, yaitu Persetujuan dan Antrean [D-271 (4), mengembalikan butir "hanya bila ada aksi massal" yang sempat digantikan D-265]; Pasien, Permintaan perubahan, Sesi, Asisten, Undangan, Delegasi, dan Audit log tanpa checkbox (`selectable: false`); semua tabel lain (daftar admin, jadwal, riwayat, panel kunjungan, dan tabel laporan) juga tanpa checkbox (§7.1a; D-299 j6).

### 7.1a Data Table (`components/data-table`) [D-265]

**Keadaan kosong [D-305]:** `DataTable` menaruh animasi Lottie dekoratif (lazy, aset lokal, 112px/144px, rata tengah) di atas `emptyState` untuk semua tabel kosong; rincian di §7.1.

**Semua tabel daftar** memakai Data Table [D-285, memperluas D-265 dari delapan halaman]; dibangun di atas `@tanstack/react-table` v9 (headless) dan `ui/table`. Halaman dan tabelnya (dicek dengan `rg -l "DataTable\b|useDataTable" resources/js`):

| Kelompok | Halaman / tabel (komponen) | Cari, paginasi, urut |
|---|---|---|
| Delapan daftar asal [D-265] | `staff/queue` (`components/queue/queue-table.tsx`); `staff/approvals` (`appointments/approval-table.tsx`); `staff/patients` (`patients/patient-table.tsx`); `staff/change-requests` (`change-requests/change-request-table.tsx`); `staff/sessions` (`sessions/session-table.tsx`); `staff/assistants` (`assistants/assistant-table.tsx`, `invite-table.tsx`); `staff/delegations` (`delegations/delegation-table.tsx`, `delegation-request-table.tsx`, `assistant-delegation-table.tsx`, `my-delegation-request-list.tsx`); `admin/audit-log` (`admin/audit-log-table.tsx`) | Cari dan paginasi (baris bawah) kecuali antrean; urut kolom sesuai whitelist `ListSort` (antrean tanpa urut) |
| Admin [D-285, D-289] | `admin/users` (`admin/user-table.tsx`); `admin/doctors`, `admin/branches`, `admin/consent-texts`, `admin/whatsapp` (pengiriman terakhir) lewat `AdminListSection` (§7.7); `admin/tooth-conditions` (`admin/tooth-condition-table.tsx`) | Cari dan paginasi (baris bawah); **Kondisi gigi tanpa cari dan paginasi** (daftar referensi kecil) |
| Jadwal [D-285, D-289] | `staff/schedules`: jadwal rutin (`schedules/schedule-table.tsx`) dan pengecualian (`schedules/exception-table.tsx`, menggantikan daftar baris `exception-list`) | Cari dan paginasi (baris bawah) per daftar |
| Riwayat [D-285, D-289] | tab Kunjungan, Lampiran, Kontrol di `staff/patients/show` (`visits-history/staff-visit-history-table.tsx`, `medical-files/patient-medical-file-table.tsx`, `follow-ups/staff-patient-follow-up-table.tsx`); `patient/visits` (`visits-history/patient-visit-table.tsx`); `patient/follow-ups` (`follow-ups/patient-follow-up-table.tsx`) | Cari otomatis minimal 2 huruf dan paginasi (baris bawah) |
| Panel `staff/visits/show` [D-289 (2)] | tab Lampiran (`medical-files/medical-file-list.tsx`), tab Kontrol (`follow-ups/staff-follow-up-list.tsx`), "Riwayat kunjungan dari dokter lain" (`visits-history/staff-visit-history-list.tsx`) | **Tanpa cari dan paginasi** (dimuat utuh) |

- **Pengecualian [D-285 (4)]:** `staff/reports` tetap tabel laporan `ui/table` yang bergulir sendiri (`components/reports/report-table.tsx`, D-210 a; bar atas tanpa cari, §7.5) dan `patient/family-members` tetap kartu anggota keluarga (§7.2, bukan daftar berpaginasi). Ringkasan di dashboard (§7.1) dan daftar baris panel notifikasi (§8.3) bukan tabel daftar.
- **Fitur TanStack [D-265, D-286]:** `rowSortingFeature` (manual), `rowSelectionFeature`, dan **`rowPaginationFeature` dengan `manualPagination`** (`components/data-table/data-table-features.ts`; `use-data-table.ts`: `pageIndex = current_page − 1`, `pageSize = per_page`, `pageCount = last_page`, `rowCount = total`, `onPaginationChange` → `router.get`). Tanpa fitur filter atau pemilih kolom TanStack. Halaman dan jumlah baris tetap dihitung server. `defaultColumn: { enableSorting: false }` (`use-data-table.ts:116`): daftar baru tanpa urut kolom; whitelist `ListSort` tidak ditambah [D-285 (3)]. Test penjaga `lib/data-table-adoption.test.tsx` memindai semua 19 area tabel daftar (D-265, D-285, D-294; 26 test), dan berkas bar atas bersama (`search-field.tsx`, `date-range-filter.tsx`, `date-picker-filter.tsx`, `date-filter-popover.tsx`, `ui/calendar.tsx`, `ui/popover.tsx`) dijaga `components/data-table/data-table-source.test.tsx` [D-303]; `[VERIFIKASI]` halaman tambahan D-285 terjawab (30 Nov 2026, dipindai).

- **Opsi `layout="container"` [D-330]:** bawaan `viewport` (bentuk tabel mulai layar 768px, tidak berubah). Dengan `layout="container"` akar DataTable menjadi `@container` dan patokan bentuk berpindah dari layar ke **lebar kolom DataTable**: kelas `md:` pada tabel, judul, baris, sel, tombol urut, "Urutkan menurut", dan baris atas diganti varian `@table:`/`@max-table:` (token `--container-table` = 35rem, `02` §11) lewat context `TableLayoutProvider`/`useTableLayout` (`components/ui/table-layout.tsx`); sel `px-2` tetap (tanpa `lg:px-3`). Dipakai `AssistantTable` dan `InviteTable` (dua tabel berdampingan di `staff/assistants`) dan, **[D-332]**, keempat tabel `staff/delegations` (`DelegationTable`, `DelegationRequestTable`, `AssistantDelegationTable`, `MyDelegationRequestList`); definisi kolomnya memakai `@table:` bukan `md:`. Halaman yang memasang `DataTableTopRow`/`DataTablePagination` sendiri (Persetujuan) berada di luar provider dan tidak berubah.
- **[DIGANTI D-333, 2 Des 2026 — tidak lagi dipakai; `staff/delegations` kembali ke tabel bawaan dengan semua kolom, tanpa `@table:hidden`, `DETAIL_ONLY_META`, tombol "Detail", dan `delegation-detail-dialog.tsx`, berkas dan testnya dihapus]** Kolom disembunyikan di bentuk tabel + tombol "Detail" [D-332]: `ColumnMeta.head`/`cell` memuat `@table:hidden` (kelas terakhir menang atas `@table:table-cell` lewat `cn`) untuk Field, Cabang, dan Alasan di keempat tabel `staff/delegations`; data tetap ada di DOM dan terlihat di bentuk ringkas. Kolom Aksi yang hanya berisi Detail memakai `hidden @table:table-cell` pada `<th>` dan `<td>` (kosong di bentuk ringkas). Tombol teks "Detail": `Button variant="outline"` (ukuran bawaan, sama dengan "Cabut"; R5 P2), `h-11 md:h-8`, `hidden @table:inline-flex`; tanpa ikon. Dialog detail `delegation-detail-dialog.tsx`: `ui/dialog` standar, `<dl>` satu kolom label–nilai dengan garis tipis `border-rule` antarbaris (tanpa kartu bersarang, ikon, atau warna aksen), badge status dan chip yang sama dengan tabel, satu tombol "Tutup" outline; header rata kiri di semua lebar.
- **Server-driven:** data, urutan, dan halaman datang dari server. Urut, cari, filter, halaman, dan jumlah baris mengubah query string lewat `router.get` (`preserveState`, `preserveScroll`); `page` daftar itu kembali ke 1 saat urut, cari, filter, atau jumlah baris berubah; kunci lain (`q`, `date`, `doctor_id`, `per_page`, kunci daftar lain) terbawa. Keadaan urut dibaca dari URL yang sedang berlaku; `page=1` dan jumlah baris bawaan tidak ditulis ke URL. Paginasi memakai `DataTablePagination` (baris bawah, §7.4) di atas primitif `ui/pagination`; fitur paginasi TanStack yang dipakai hanya untuk keadaan halaman, data tetap dari server [D-286, D-294].
- **Bagian:** `useDataTable` (hook; `getRowId`, `getRowLabel`, `selectable: false` mematikan kolom pilih, `paginator` = `meta` dan `links` Laravel), `DataTable` (tabel, baris atas `DataTableTopRow` ("Urutkan menurut" ponsel, "Baris per halaman", kolom cari dari toolbar, ringkasan pilihan; D-331), baris bawah paginasi lewat prop `pagination={{ label, testId? }}`, slot `emptyState`, prop `showSortSelect` bawaan `true`), `DataTableToolbar` (bar atas, §7.5; dipasang sekali per halaman; antrean tidak memasangnya; `url` toolbar membawa query tetap halaman, mis. `status` di permintaan perubahan; `pageKeys` = semua kunci halaman paginator yang dibuang saat cari dan Reset), `DataTableTopRow` (baris atas, di `data-table.tsx`: "Urutkan menurut" ponsel, `DataTablePerPage` = "Baris per halaman" [D-331], kolom cari yang dipinjamkan `DataTableToolbar` lewat `SearchSlotProvider`, ringkasan pilihan), `DataTablePerPage` (`data-table-per-page.tsx`, "Baris per halaman" milik tabel; `PAGE_SIZE_OPTIONS`), `DataTablePagination` (baris bawah, §7.4; ~~`DataTableInfoBar`~~ dihapus D-304), `DataTableFilterSelect` (§7.5a), kunci query per daftar (`DataTableKeys = { page, sort, direction, perPage? }`; bawaan `page`, `sort`, `direction`, `per_page`; halaman multi-daftar memberi nama sendiri `<daftar>_page`, `<daftar>_sort`, `<daftar>_direction`, `<daftar>_per_page`, mis. `assistants_*`, `invites_*`, `schedules_*`, `exceptions_*`, `delegations_*`, `requests_*`, `my_delegations_*`, `my_requests_*`) [D-286 (4)]. Halaman yang memegang **dua** `DataTable` dengan satu paginator (`staff/approvals`: `useApprovalTable` memberi paginator halaman yang sama ke tabel prioritas dan tabel lainnya; kedua tabel tanpa prop `pagination` dan `showSortSelect={false}`) memasang `DataTableTopRow` (ringkasan pilihan + "Urutkan menurut", sekali di atas kedua tabel) dan `DataTablePagination` (`approval-pagination`, sekali di bawahnya) sendiri memakai model tabel kedua (`pages/staff/approvals/index.tsx`) [D-265 jalur C, D-304 (3); ~~D-291 (3) bar info `approval-info`~~ diganti].
- **Kolom:** didefinisikan sekali (module scope) dengan `createDataTableColumnHelper`. `id` kolom yang dapat diurutkan = kunci whitelist `ListSort` di server; hanya kolom ber-`enableSorting: true` yang dapat diurutkan; `header` kolom itu wajib teks. `meta`: `cell` (kelas `<td>` termasuk penempatan grid ponsel `col-start-*`, `row-start-*`), `head` (kelas `<th>`; mis. pembungkus judul urut pada tabel padat di 768px: `[&_button]:h-auto [&_button]:whitespace-normal`, jalur E), `testId` (sufiks `data-test` sel), `hideHeader` (judul kolom Aksi hanya untuk pembaca layar). Sel panjang memakai `ExpandableText` di definisi kolom. `dataTableFeatures` tidak punya `tableMeta`, sehingga penangan aksi dan keadaan halaman dibaca sel lewat context kecil per tabel (antrean, persetujuan, sesi, asisten, delegasi; hook melempar di luar provider). Halaman dengan kolom bersyarat (mis. Kunjungan terakhir bagi yang boleh membaca klinis, `staff/patients`) memegang dua susunan kolom berreferensi tetap di module scope dan memilih salah satunya per render. Tab status (`staff/change-requests`) tetap tautan; pindah tab mereset urut, cari, dan halaman.
- **Urut kolom (desktop/tablet ≥768px):** judul kolom yang dapat diurutkan berupa `Button` ghost `sm` berikon (`ChevronsUpDown` belum diurutkan, `ArrowUp` menaik, `ArrowDown` menurun) dengan `aria-label` "Urutkan {judul}"; `aria-sort` (`ascending`/`descending`/`none`) ada pada `<th>`. Siklus: menaik → menurun → urutan bawaan halaman.
- **Urut kolom (ponsel <768px):** `<thead>` `sr-only`, sehingga tombol judul disembunyikan (tombol tak terlihat yang dapat difokus melanggar WCAG 2.4.7) dan diganti `Select` berlabel "Urutkan menurut" di atas daftar, berisi "Urutan bawaan" dan tiap kolom yang dapat diurutkan, "{judul}, menaik" dan "{judul}, menurun". Select tidak tampil bila tidak ada kolom yang dapat diurutkan.
- **Pilih baris:** hanya Persetujuan dan Antrean memakai kolom pilih; semua tabel lain (Pasien, Permintaan perubahan, Sesi, Asisten, Delegasi, Audit log, daftar admin, jadwal, riwayat, dan panel kunjungan) memanggil `useDataTable` dengan `selectable: false` (tanpa kolom pilih, tanpa `getRowLabel`, tanpa ringkasan "n dari m baris dipilih", baris memakai grid bawaan `ui/table`) [D-271 (4)]. Untuk tabel dengan kolom pilih: kolom pertama (desktop) berisi `Checkbox`; header = "Pilih semua baris di halaman ini"; tiap baris "Pilih {nama}". Di ponsel menjadi kolom grid tambahan di kanan (baris `grid-cols-[minmax(0,1fr)_auto_auto]`, sel `max-md:-col-start-2`), sehingga `col-start-1`/`col-start-2` milik halaman tidak bergeser; halaman dengan grid sendiri menambah satu kolom `auto` lewat `rowProps.className`. Area sentuh 44px di ponsel dan 40px mulai md (kotak visual tetap kecil); klik pada area itu tidak membuka baris yang `interactive`. Ringkasan "n dari m baris dipilih" (m = baris halaman ini; 14px `--muted-foreground` `tabular-nums`, tanpa live region agar polling tidak mengganggu [D-158]) di **baris atas** di atas tabel, di bawah baris "Baris per halaman"/cari; kartu aksi massal Persetujuan (D-271) sesudah baris atas, bukan sebelumnya [D-304 (3), D-331 (4); ~~"kiri bar info" D-291 (3)~~ diganti; tetap di atas tabel, tidak ikut pindah ke bawah]; pada tabel tanpa paginator (antrean) tetap di bawah tabel. Pilihan adalah keadaan tampilan: terikat id baris sehingga bertahan saat data diperbarui (polling) dan di-reset saat URL berubah (pindah halaman, urut, cari). `useDataTable().select` juga memberi `ids` (id baris terpilih yang masih ada di data, urutan baris) dan `clear()` (mengosongkan pilihan) untuk aksi massal [D-271]; `DataTable` sendiri tidak berubah. `selectable: false` mematikan kolom dan ringkasannya. Kolom pilih memakan 56px (64px di ≥1024px) lebar tabel di tablet (No. RM dan jam sesi di Persetujuan boleh patah baris di lebar sedang, ≥900px tetap satu baris [D-270 butir 3]); lebar 768/1024px selebihnya `[TERBUKA OQ-51]`. Aksi untuk kotak centang hanya dua, di Persetujuan dan Antrean (bullet "Bilah aksi pilihan" di bawah) [D-271; menjawab OQ-48b, OQ-50].
- **Bilah aksi pilihan [D-271]** (`components/appointments/selected-appointments-{bar,dialog,text}`; dipakai `approval-selected-actions` dan `components/queue/queue-selected-actions`; hanya `staff/approvals` "Setujui yang dipilih" dan `staff/queue` "Tandai tidak hadir"). **Bilah:** `Card` `role="region"` `aria-label` "Aksi untuk baris yang dipilih" (`data-test="selected-appointments-bar"`), **tidak dirender bila tidak ada baris terpilih**; isi "{n} dipilih" (14px/500 `tabular-nums`) + tombol aksi (`ui/button`, tinggi kontrol bawaan kit: 44px ponsel, 40px mulai md); ponsel: teks dan tombol bertumpuk penuh lebar, ≥768px satu baris (teks kiri, tombol kanan). Bukan live region (polling antrean tidak boleh memicu pengumuman, D-158). Letak: Persetujuan di atas kedua tabel, di atas baris atas ringkasan pilihan (teks jumlah "n pendaftaran" sudah dihapus [D-288]), **satu bilah yang menghitung gabungan pilihan kedua tabel** (pilihan tetap terpisah per tabel; `useApprovalTable` dipanggil halaman, tabel prioritas lebih dulu); Antrean di atas tabel, memakai pilihan satu-satunya tabel. Tombol "Setujui yang dipilih" = utama (`default`); "Tandai tidak hadir" = `outline` dengan teks `text-danger-foreground` (pemicu aksi merusak di halaman biasa, §1). **Semua id terpilih dikirim**; backend melewati dan melaporkan baris yang tidak memenuhi syarat (tombol tidak dinonaktifkan menurut status baris, karena data layar bisa basi). **Dialog konfirmasi** (§8.1; `ui/dialog`): judul menyebut jumlah ("Setujui 5 pendaftaran?" / "Tandai 5 pasien tidak hadir?"), satu kalimat akibat, tombol "Kembali" (fokus awal) dan aksi ("Setujui" `default`; "Tandai Tidak Hadir" `destructive`). Daftar id **disalin saat dialog dibuka** sehingga polling atau pilihan baru tidak menggeser isinya. Saat memproses tombol aksi `disabled` + `Spinner`; galat validasi tampil sebagai `Alert` danger di dalam dialog (tanpa toast ganda, §9.4). Sukses: dialog menutup, pilihan di-reset (`clear()` kedua tabel di Persetujuan), toast ringkasan dari flash server (§9.3; `success` bila semua diproses, `warning` bila ada yang dilewati), `preserveScroll`. **Fokus setelah dialog menutup:** pemicu bila masih ada (dialog dibatalkan), selain itu Persetujuan → wadah daftar (`approval-list`, `tabIndex=-1`; dulu paragraf total `approval-count`, dihapus D-288), Antrean → kotak "Pilih semua baris di halaman ini" (pemicu sudah hilang karena bilah tidak dirender lagi). Teks: `design/07` §2c.
- **Keadaan kosong [D-273, menggantikan D-265 "slot menggantikan tabel dan paginasi"; menjawab OQ-52]:** `DataTable` selalu merender tabel; tanpa baris, `emptyState` (milik halaman, teks per halaman: `07` §2a) tampil di dalam `TableEmpty` dengan `columnCount` = kolom + kolom pilih. Tombol urut di judul kolom tetap ada; "Urutkan menurut" (ponsel) dan ringkasan "n dari m baris dipilih" tidak dirender; kotak "Pilih semua baris di halaman ini" tetap ada tetapi nonaktif dan tidak tercentang (kolom sejajar). **Baris bawah paginasi dirender seperti biasa, selalu tampil** (rentang "0 dari N" bila di luar batas; tombol yang tidak berlaku nonaktif) [D-290, menjawab OQ-52].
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
- **Reorder:** mode "Atur urutan" dengan tombol naik/turun per baris (bisa keyboard) + kolom alasan wajib sebelum simpan [PRD QUEUE-02]. Seret-lepas (drag-and-drop) **tidak** wajib (YAGNI); bila ditambah kelak, tetap harus bisa dengan keyboard.
- **Selesai [D-154, MT-T5.3-03]:** "Tandai Tidak Hadir" (bila `actions.mark_no_show`) dan "Pulihkan ke antrean" (bila `actions.restore`) = item menu baris setelah "Lihat detail"; tombol rekomendasi baris `late` kini dipasang. Dialog Tidak Hadir (destructive, fokus awal "Kembali") dan dialog Pulihkan (pemilih "Posisi di antrean": "Paling akhir" / "Setelah nomor N · nama"). Mode "Atur urutan" mengganti tabel dengan panel berisi baris `reorder.appointment_ids` saja, tombol ikon "Naikkan/Turunkan {nama}", fokus mengikuti baris + pengumuman `aria-live`, alasan inline "Alasan perubahan urutan" lalu "Kembali" / "Simpan urutan"; selama mode, "Panggil berikutnya" nonaktif beralasan. Teks persis: D-154.
- **Polling [D-158, MT-T5.5-02]:** tabel, kartu angka, dan "Sedang dilayani" ter-poll 2 dtk tanpa live region; polling tetap jalan saat mode "Atur urutan"/dialog terbuka, tetapi panel dan dialog memakai salinan baris saat dibuka sehingga urutan yang disusun, isi dialog, dan fokus tidak berubah.

### 7.4 Baris bawah tabel: rentang dan paginasi; "Baris per halaman" di baris atas (`components/data-table/data-table-pagination`, `data-table-per-page`, `ui/pagination`) [D-255, D-286, D-290, D-304, D-331]

~~Bar info di atas tabel (rentang dan "Baris per halaman") dan paginasi bernomor `« ‹ Sebelumnya 1 … 5 … Berikutnya › »` (D-291 (3), D-294 (1)–(3))~~ **diganti D-304 (keputusan user 30 Nov 2026).** Sebelumnya: ~~komponen `Pagination` tautan server dengan dua tombol "Sebelumnya"/"Berikutnya", hanya tampil bila `last_page > 1`, tanpa nomor halaman, `PER_PAGE = 20`~~ diganti D-286, D-290. Kini **satu baris bawah** dengan pola bawaan Data Table shadcn, hanya ada bila tabel punya paginator (antrean, kondisi gigi, dan tiga panel `staff/visits/show` tanpa baris bawah). Tidak ada lagi bar info di atas tabel.

- **Baris bawah** (`DataTablePagination`, wadah `div` `data-test` = `pagination.testId`, bawaan `{data-test tabel}-pagination`, tepat di bawah tabel): **kiri** rentang `1–10 dari 46` (`data-slot="pagination-range"`, 14px `--muted-foreground` `tabular-nums`, tanpa kata benda; `rangeLabel`: "0 dari N" bila halaman kosong atau di luar batas). **Kanan:** `<nav aria-label="Halaman daftar {objek}">` (primitif `Pagination`; kelas tengah `mx-auto justify-center` ditimpa) berisi teks "Halaman 2 dari 5" (`data-slot="pagination-page"`, 14px/500 `tabular-nums`) dan **empat tombol ikon** `Button variant="outline" size="icon"` berikon `ChevronsLeft`, `ChevronLeft`, `ChevronRight`, `ChevronsRight` (`aria-hidden`) ber-`aria-label` "Ke halaman pertama", "Ke halaman sebelumnya", "Ke halaman berikutnya", "Ke halaman terakhir". **Tanpa nomor halaman, tanpa elipsis, tanpa tulisan "Sebelumnya"/"Berikutnya"**; tombol berupa `<button type="button">`, bukan tautan (halaman diganti lewat `router.get` dari TanStack). Tombol yang tidak berlaku `disabled`. 
- **"Baris per halaman" di baris atas tabel [D-331; ~~di baris bawah, D-304 (1)–(2)~~ diganti]:** `DataTablePerPage` (`components/data-table/data-table-per-page.tsx`) = label "Baris per halaman" + `Select` (label di atas pemilih di ponsel dan kolom sempit, sebaris di kirinya mulai 768px atau kolom 35rem; `w-20`, teks 16px ponsel / 14px mulai 768px, 44px ponsel / 40px mulai 768px) berisi **10, 20, 25, 30, 40, 50** (`PAGE_SIZE_OPTIONS`, diekspor modul ini; cermin `ListPagination::PER_PAGE_OPTIONS`, keduanya harus sama), label terhubung ke pilihan (`<label for>`). Milik tabel (tiap tabel di halaman multi-daftar punya sendiri dengan kunci `<daftar>_per_page`), dirender `DataTableTopRow`; di kolom sempit `layout="container"` (<560px) letaknya di kanan, sebaris dengan "Urutkan menurut" di kiri (D-331 (11)); tanpa paginator tidak dirender. Mengganti jumlah baris kembali ke halaman 1; nilai bawaan (10) tidak ditulis ke URL. Letak: §7.5.
- **Pola lebar baris bawah [D-304 (1), D-331]:** mulai **768px** satu baris `1–10 dari 46 ················ Halaman 2 dari 5   [«][‹][›][»]`. Di bawah 768px **dua baris**: `1–10 dari 46` lalu `Halaman 2 dari 5 ········ [‹] [›]`; tombol « dan » (`hidden md:inline-flex`) hanya mulai 768px; tidak ada scroll horizontal di 390px. Urutan Tab: « ‹ › » (tombol nonaktif dilewati); "Baris per halaman" ada sebelum tabel (§7.5).
- **Mode container [D-330]:** di dalam `DataTable layout="container"` baris bawah **selalu dua baris** (kelas satu baris `md:flex md:items-center md:gap-x-6` dan `md:w-auto md:justify-end` tidak dipasang); tombol « » tetap `hidden md:inline-flex` (layar 768px) dan ukuran tombol tetap `size-11 md:size-8`.
- **Ukuran [D-304 (4), D-297]:** tombol paginasi **44px di ponsel (<768px), 32px mulai 768px** (`size-11 md:size-8`), sama dengan tombol aksi baris tabel; pemilih "Baris per halaman" (kini di baris atas, D-331) tetap ukuran kontrol bawaan (44/40). ~~40px mulai 768px (`size-11 md:size-10`, D-294 (2))~~ diganti.
- **Jumlah baris:** bawaan **10** (`ListPagination::PER_PAGE`, sebelumnya 20 [D-213 butir g]), maksimum **50** (`MAX_PER_PAGE`); kunci query `per_page` (halaman multi-daftar `<daftar>_per_page`). Nilai di luar pilihan (mis. `?per_page=3`, `51`) dijawab server dengan bawaan 10 tanpa galat sehingga pemilih selalu terisi; nilai bukan bilangan bulat ditolak validasi [D-286 (2), D-299 j13].
- **Selalu tampil [D-290, menggantikan "hanya tampil bila `last_page > 1`" dan D-273 (2); menjawab OQ-52]:** baris bawah tampil setiap kali tabel punya paginator, termasuk satu halaman, nol baris, dan halaman di luar batas (mis. `?page=99`: rentang "0 dari {total}", tombol yang tidak berlaku nonaktif); jalan kembali dari halaman di luar batas: **di bawah 768px = tombol ‹** "Ke halaman sebelumnya" (TanStack `setPageIndex` menjepit indeks ke `pageCount - 1`, jadi dari `?page=99` dengan `last_page` 12 mendarat di halaman 12; dikunci Vitest `data-table.test.tsx`), **mulai 768px juga » "Ke halaman terakhir"** (`canLast = current !== pageCount`) [D-304].
- **Ringkasan pilihan dan "Urutkan menurut"** (bukan bagian baris bawah) tetap **di atas tabel**, di baris atas `DataTableTopRow` (§7.1a).
- **`ui/pagination`** (`components/ui/pagination.tsx`) tetap sebagai primitif shadcn dengan teks Indonesia (`Pagination`, `PaginationContent`, `PaginationItem`, `PaginationLink`, `PaginationPrevious`, `PaginationNext`, `PaginationEllipsis`) [D-294 (4)]; `DataTablePagination` hanya memakai `Pagination` (elemen `<nav>`) dan `Button`, bagian primitif lain tidak dipakai dan tidak dihapus [D-304 (5)]. Tipe `PaginationMeta` dan `PaginationLinks` tetap di `components/paginated.ts`, `DEFAULT_PAGE_SIZE = 10`.
- ~~**Tanpa nomor halaman dan elips** `[TERBUKA]` (usulan jalur D)~~ **terjawab D-304:** tanpa nomor halaman dan elipsis (D-294 (1) yang bernomor diganti).
- ~~Satu konstanta `ListPagination::PER_PAGE = 20`~~ diganti bawaan 10 dan pilihan di atas [D-286].

### 7.5 Bar atas dan kolom cari (`DataTableToolbar`, `SearchField`) [D-255, D-287, D-291]

**Bar atas** (`DataTableToolbar`, `components/data-table/data-table-toolbar.tsx`, `data-test` bawaan `data-table-toolbar` atau milik halaman) = **dua baris [D-331; ~~satu baris `flex-wrap`: cari → filter → Reset, D-291 (1)~~ diganti]**, urutan DOM = urutan tampilan di kedua lebar. **Baris 1:** filter halaman (slot `filters`, `flex-wrap`) + "Reset" — hanya bila halaman punya filter. **Baris 2** (baris atas tabel, `DataTableTopRow`): "Baris per halaman" di kiri, kolom cari berikon di kanan (`md:w-96`); tepi sejajar tepi bingkai tabel (selisih ≤1px). Halaman tanpa filter: hanya baris 2, "Reset" (hanya bila cari aktif) di kiri kolom cari. Urutan Tab ≥768px: filter → Reset → Baris per halaman → Cari → tabel → paginasi. **Ponsel (<768px):** filter (+ Reset), kolom cari selebar layar, lalu per tabel "Urutkan menurut" kiri dan "Baris per halaman" kanan (44px); **tidak ada kontrol yang disembunyikan** [D-291 (4)]; urutan Tab ponsel: filter → Reset → Cari → Urutkan menurut → Baris per halaman → tabel. **Halaman multi-tabel dengan satu cari bersama:** baris cari sendiri di atas, rata kanan (selebar layar di ponsel); "Baris per halaman" di atas tiap tabel, milik tabelnya: di bentuk tabel (kolom ≥560px pada `layout="container"`) di kiri; di kolom sempit (daftar ringkas, <560px) di kanan sebaris dengan "Urutkan menurut" di kiri, tepi kanan pemilih sejajar tepi kanan kolom [D-331 (11), jawaban OQ-81, user 2 Des 2026]. **Mekanisme:** toolbar yang membungkus tabel (children) meminjamkan kolom cari ke baris atas tabel lewat context (`SearchSlotProvider`); kolom cari dirender sekali, dipilih `useIsPhone()` (matchMedia 767px) — melewati batas saat mengetik memasang ulang kolom (isian belum terkirim hilang). Satu toolbar membungkus satu tabel berpaginasi. Komponen filter per halaman hanya mengisi slot `filters` (mis. `SessionFilters`, `ApprovalFilters`, `AuditLogFilters`, `ReportFilters`; `UserFilters` merender `DataTableToolbar` dengan cari `q` + Role); tidak ada salinan logika toolbar per halaman [D-291 (5)]. Tanpa prop `search` bar hanya memuat filter (Laporan, D-295). `DataTableFilterItem` membungkus satu kontrol di slot: ponsel tumbuh mengisi baris (`basis-40`, dua kolom bila muat), mulai 768px selebar isinya; `wide` (rentang tanggal) satu baris sendiri di ponsel (`basis-full sm:basis-64`). Laporan: di bawah 768px keempat filter pilihan selebar penuh, satu per baris, agar "{label}: Semua" tidak terpotong (`report-filters.tsx`, wadah `grid basis-full md:contents`) [D-302].

- **Kolom cari** (`SearchField`, `components/search-field.tsx`): `<form role="search">` berisi `Label` **`sr-only`** (nama aksesibel, mis. "Cari pasien"), `Input type="search"` berlatar `--card` dengan **ikon cari** (`Search` 16px) di dalam kolom di kiri, dan placeholder; **tanpa tombol "Cari"** [D-287 (1), menggantikan tombol `outline` "Cari" dan `max-w-180`]. Lebar: penuh di ponsel (baris sendiri, D-331), `md:w-96` (384px) mulai 768px di kanan baris atas tabel (`data-table-toolbar.tsx`). Saat memuat, ikon cari berganti spinner `aria-label` "Memuat hasil" di tempat yang sama (tata letak tidak bergeser).
- **Cari otomatis** [D-287]: kata cari dikirim **300 ms** setelah berhenti mengetik (`LIST_SEARCH_DEBOUNCE_MS`, `components/list-search.ts`); **Enter** mengirim langsung. Kata yang sama dengan yang berlaku atau sedang diminta tidak dikirim ulang; kata kosong atau hanya spasi dikirim sebagai kosong sehingga `q` dibuang dan daftar penuh tampil. Kunjungan memakai `preserveState`, `preserveScroll`, dan `replace: true` (tombol Kembali tidak melewati tiap pencarian). Parameter `q` (audit log: `causer`, filter "Pengguna" D-218). Filter lain bertahan lewat prop `params`; `page` semua daftar dibuang sehingga hasil kembali ke halaman 1. Logika jeda hanya di `useDebouncedSearch` (`hooks/use-debounced-search.ts`), dipakai `SearchField` dan filter "Pengguna" audit log. **Balapan cari + filter [D-287 (4)]:** bila pengguna mengetik lalu dalam jeda mengganti filter, jeda dibatalkan; setelah kunjungan filter selesai, kata cari terkini dikirim sekali lagi dengan filter baru.
- **Minimal 2 huruf [D-287 (2)]** di halaman pasien, riwayat, dan kontrol (`staff/patients`, tab `staff/patients/show`, `patient/visits`, `patient/follow-ups`): `PATIENT_LIST_SEARCH_MIN_LENGTH = 2` (cermin `PatientSearchListRequest::MIN_LENGTH`); kata cari tidak kosong yang lebih pendek tidak dikirim.
- **"Reset" [D-291 (1), menutup `[TERBUKA]` "tanpa tombol Hapus" (usulan D, F1, F2a)]:** tombol `ghost` berikon X (`data-test` `{data-test bar}-reset`, teks "Reset") yang **tampil hanya bila kunci cari atau salah satu `filterKeys` ada di URL**. Membuang kata cari, `filterKeys`, dan kunci halaman semua daftar; mempertahankan urut dan `per_page`; `replace: true`; setelah selesai fokus pindah ke kolom cari; dengan filter "Reset" ada di baris 1 sesudah filter, tanpa filter di kiri kolom cari [D-331]. Kembali ke daftar penuh tidak lagi berarti "kosongkan kolom lalu Cari".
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

- **Halaman admin:** `AdminListSection` (`components/admin/admin-list-section.tsx`) = bar atas (`DataTableToolbar` dengan kolom cari `q`) → `useDataTable` + `DataTable` dengan baris bawah paginasi (§7.4) → kalimat kosong di dalam tabelnya (D-273): "Belum ada …" (prop `emptyText`) bila tanpa `q`, "Tidak ada {objek} yang cocok. Periksa kata kunci." bila ada; tanpa teks jumlah [D-288, D-289]. Dipakai `admin/{branches,doctors,consent-texts,whatsapp}`; aksi baris lewat context milik tabelnya masing-masing. `admin/users` memakai `UserFilters` (bar atas: cari `q` + filter berlabel "Role: Semua" + Reset, §7.5a) dan `UserTable`; props `users` = `{data, meta, links}` (Resource collection) dan `filters: {q, role}` [D-289 (4)]. `admin/audit-log` memakai **Data Table** (§7.1a, D-265) dengan bar atas sendiri: kolom cari "Pengguna" (kunci `causer`, bukan `q`), filter berlabel "Jenis log: Semua", dan rentang tanggal `DateRangeFilter` (§7.5b), lalu Reset; filter yang berganti membawa `sort`/`direction` dan `per_page` yang berlaku dan mengembalikan halaman ke 1; props `logs` = `{data, meta, links}` seperti halaman daftar lain.
- **Halaman dengan lebih dari satu daftar** (`staff/delegations`, `staff/assistants`; **`staff/schedules` bukan multi-tabel bagi bar atas**: per tab hanya satu tabel yang tampil, toolbar membungkus tabel aktif, D-331 (2)): **[D-333, mengganti D-332] `staff/delegations` bukan lagi halaman multi-tabel berdampingan:** dua **tab bergaris** (§7.8) Delegasi dan Permintaan di semua lebar, masing-masing dengan `DataTableToolbar` yang **membungkus tabelnya sendiri** ("Baris per halaman" kiri dan Cari kanan di baris atas tabel, D-331), kata cari sendiri (`delegations_q`, `requests_q`, `my_delegations_q`, `my_requests_q`), paginasi, urutan, dan per-page sendiri; `?tab=permintaan`; `layout` bawaan `viewport` (§7.1a, bukan `container`). Aturan "satu `DataTableToolbar` menyaring semua daftar" di bawah **tidak berlaku** untuk halaman ini. **[D-330] `staff/assistants`:** dua daftar **berdampingan mulai 768px** (grid `md:grid-cols-2 md:gap-x-4`, `layout="container"`, §7.1a) di bawah satu bar atas selebar halaman; di ponsel segmen "Asisten (n) | Undangan (n)" (`?tab=undangan`) memilih satu daftar (`design/07` §2a, §5).  Selain itu: satu `DataTableToolbar` (tanpa children, baris cari rata kanan di atas, D-331) menyaring semua daftar halaman itu (`pageKeys` memuat kunci halaman semua daftar); tiap daftar punya "Baris per halaman" di baris atasnya [D-331] dan baris bawah paginasi dan nama halaman paginator sendiri (`delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`, `assistants_page`, `invites_page`, `schedules_page`, `exceptions_page`) sehingga tidak saling menimpa, serta kunci jumlah baris sendiri (`<daftar>_per_page`: `assistants_per_page`, `invites_per_page`, `delegations_per_page`, `requests_per_page`, `my_delegations_per_page`, `my_requests_per_page`, `schedules_per_page`, `exceptions_per_page`) [D-286 (4)]; cari membawa kunci lain dan membuang semua `*_page`. Daftar yang dapat diurutkan punya juga kunci urut sendiri (`<daftar>_sort`, `<daftar>_direction`, mis. `assistants_sort`, `invites_direction`, `my_requests_sort`); `q` membuang semua `*_page` tetapi mempertahankan semua `*_sort`/`*_direction` [D-265]. `staff/schedules` membawa `?tab=` bersama kunci tersebut (hanya bila sudah ada di URL; tab bawaan Jadwal rutin tidak ditulis ke URL saat cari [D-301]); tab Toleransi keterlambatan tanpa bar atas.
- **Tanpa paginasi/cari:** `staff/queue` (dibatasi per sesi; tetap Data Table tanpa urut, cari, paginasi, §7.3), `admin/tooth-conditions` (daftar referensi kecil, `get()` di `ToothConditionController`; Data Table tanpa cari dan paginasi [D-285 (2)]), dan tiga panel `staff/visits/show` (dimuat utuh; Data Table tanpa cari dan paginasi [D-289 (2)]). Bukan Data Table: `staff/reports` (agregat; `ui/table` bergulir sendiri; bar atas tanpa cari dan tanpa baris bawah paginasi [D-295]) dan `patient/family-members` (kartu, §7.2) [D-285 (4)].
- **Urutan awal** ditetapkan server secara deterministik (nama lalu `id`, atau terbaru dulu); urut kolom hanya pada Data Table yang kolomnya ber-`enableSorting: true` (§7.1a, D-265) dan tetap berakhir pada urutan awal itu sebagai kunci terakhir (`ListSort`); daftar yang ditambah D-285 tanpa urut kolom (`ui/table` sendiri tidak punya kontrol urut oleh pengguna). Tanpa N+1 (eager loading, agregasi di SQL; dibuktikan test jumlah query per halaman).

### 7.8 Tab bergaris (`ui/tabs`) dan pil perhatian [D-333]

- **Komponen:** `components/ui/tabs.tsx` (`Tabs`, `TabsList`, `TabsTrigger`, `TabsContent`) di atas `@radix-ui/react-tabs` (gaya shadcn). `TabsList`: `flex items-end gap-8 border-b border-border`, tanpa latar. `TabsTrigger`: `inline-flex items-center gap-1.5`, teks `text-base font-medium` [dibesarkan R6 agar mendekati contoh user]; **aktif** `text-foreground` dengan garis bawah tebal 3px (`after:h-0.75 bg-foreground`, skala Tailwind v4, menimpa garis `border-b` daftar); **tidak aktif** `text-muted-foreground`, hover `text-foreground`; berat huruf sama di dua keadaan agar lebar tab tidak berubah. Tinggi `h-11` (44px) di ponsel, `md:h-10` (40px) mulai 768px. `TabsContent` memakai `tabIndex={-1}`: panel selalu diawali kolom cari/kontrol, jadi urutan Tab = tab aktif → isi panel. Fokus: `focus-visible:outline-2 outline-offset-2 outline-ring`. Hanya token dan skala Tailwind.
- **Pengendalian:** tab dikendalikan URL (`value` = `pending ?? view`, `view` dari `readListView`; `onValueChange` → `router.get` dengan `listViewQuery`, `preserveState`, `preserveScroll`) dengan **state optimistis** `pending`: tab terpilih berpindah seketika dan dilepas di `onFinish`. Satu klik tidak boleh mengirim dua kunjungan: Radix memanggil `onValueChange` dua kali dalam satu event (mouseDown memanggil `focus()`, lalu `onFocus` memilih lagi), sehingga penolak sinkron `chosen` (`useRef`) menyertai state. Panel tab tidak aktif dirender kosong dan tersembunyi (tabelnya tidak ada di DOM).
- **Pil perhatian [R6]:** `span` bulat **di dalam `TabsTrigger`**, statis di kanan label (`gap-1.5`) dan naik ke sudut kanan atas (`self-start`), **`bg-destructive text-primary-foreground`** (merah solid), `h-5 min-w-5 px-1.5 text-xs font-medium tabular-nums`, `aria-hidden` (angka masuk `aria-label` tab: "Delegasi, 2 segera berakhir"); area klik dan cincin fokus tab ikut mencakup pil; jarak ke tab sebelahnya ≥8px (`gap-8` pada daftar); label boleh bergeser saat pil muncul atau hilang; **tidak dirender bila angka 0**. Dipakai bila angka itu perlu ditindaklanjuti (bukan sekadar jumlah baris).
- **Dipakai:** `staff/delegations` (`components/delegations/delegations-layout.tsx`, `design/06`). Halaman lain belum memakai tab bergaris ini (`staff/assistants` tetap memakai segmen `ListViewSwitch`, D-330; `staff/schedules` memakai tab sendiri).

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
