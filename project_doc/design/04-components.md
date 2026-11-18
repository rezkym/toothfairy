# Design 04 — Komponen

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | `[PNG]`, `[MP4]`, komponen shadcn/ui kit `[KIT]`, tasteskill *app screens* `[TASTE]`, `[PRD §11.5]`, `[DL-47]`, `[DL-48]` |
| Prinsip | Pakai komponen shadcn yang sudah ada di `resources/js/components/ui/` [KIT]; ubah **lewat token** (`02`), bukan dengan menulis ulang komponen. Komponen domain baru hanya bila dipakai ≥ 2 tempat atau logikanya khusus domain (YAGNI). |

Setiap komponen interaktif wajib punya state: **default, hover, fokus-keyboard, ditekan, nonaktif, memuat** (bila memicu request).

Aturan fokus berlaku untuk semua komponen:

- Fokus keyboard = cincin `--ring` 2px dengan jarak 2px (`focus-visible`).
  - Penerapan [D-114]: outline, bukan `box-shadow` — `focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring` (jarak transparan). Berlaku juga untuk tombol destructive dan field invalid; penanda error tetap border `--danger-solid` + pesan (§2.1).
- Fokus tidak boleh dihilangkan.

## 1. Tombol (`ui/button`)

| Varian | Tampilan | Kapan |
|---|---|---|
| `default` (utama) | Isi `--primary`, teks putih 14px/500; hover `--primary-hover`; tekan `--primary-active` | **Satu per layar/panel**: aksi yang paling mungkin dilakukan (Daftar, Setujui, Simpan) |
| `outline` (sekunder) | Latar putih, border `--input`, teks `--foreground`; hover `--accent` | Aksi alternatif (Batal, Daftar lagi, Ekspor) |
| `ghost` (tersier) | Tanpa latar, teks `--foreground`; hover `--accent` | Aksi kecil di baris/daftar (Lihat, Ubah) |
| `destructive` | Isi `--danger-solid`, teks putih | Aksi merusak/menolak **di dalam dialog konfirmasi** (Batalkan pendaftaran, Tolak, Cabut). Di halaman biasa, pemicunya berupa `outline` bertuliskan merah `--danger-foreground` |
| `link` | Teks `--primary`, tanpa garis bawah; garis bawah saat hover | Tautan di dalam kalimat |

- **Ukuran:** default 40px (ponsel 44px), `sm` 32px hanya di dalam baris tabel desktop, `icon` 40×40 di desktop dan 44×44 di ponsel. Kelas: default `h-11 md:h-10`, `icon` `size-11 md:size-10`; `sm` (`h-8`) dan `lg` (`h-10`) tidak berubah. [bawaan kit 36px **diperbaiki** di `ui/button`: default (`h-11 md:h-10`, MT-T11.6-01, D-238 butir 3) dan `icon` (`size-11 md:size-10`, D-245 butir 2, dasar DESIGN.md aturan 10)]
- **Toggle / segmented (`ui/toggle`, dipakai lewat `ui/toggle-group`):** ukuran bawaan sama dengan tombol — 44px di ponsel, 40px mulai 768px; kelas `default` `h-11 px-2 min-w-11 md:h-10 md:min-w-10` (~~bawaan kit `h-9 min-w-9` 36px~~ diperbaiki D-251 butir 4, MT-T11.10-03, dasar D-238 butir 3/D-245); `sm` (`h-8`) dan `lg` (`h-10`) tidak berubah (pola Button), saat ini tanpa pemakai. Pemakai (dialog pindah akun pasien, saklar mode odontogram, filter laporan) sudah memasang `h-11 … md:h-10` sendiri dan tampilannya tidak berubah.
- **`CONTROL_SIZE` (`h-11 md:h-10`, `components/form-sheet.tsx`):** hanya untuk elemen yang **memerlukannya**. Pada `Button`/`Input` ukuran bawaan sudah sama persis, jadi pemasangannya berlebihan dan **dihapus** (D-251 butir 7, MT-T11.10-05: 148 pemakaian di 66 file; kelas akhir setara). Satu pemakai yang dipertahankan: `SelectTrigger` di strip tanggal booking (`components/booking/date-strip.tsx`), karena bawaan `SelectTrigger` memakai varian atribut (`data-[size=default]:h-11`) sehingga kelas akhirnya berbeda bila dihapus. Elemen non-`ui` atau ukuran lain yang butuh 44/40 memakai konstanta ini.
- **Radius:** `--radius-control`.
- **Ikon:** 16px, jarak 8px ke teks. Panah "→" di tombol utama seperti PNG **hanya** untuk aksi yang berpindah halaman.
- **Memuat:** label tetap, ikon spinner 16px menggantikan ikon kiri, tombol nonaktif, lebar tidak berubah.
- **Nonaktif:**
  - latar `--muted`, teks `--muted-foreground` (tetap terbaca 6.95:1, **bukan** abu pudar tak terbaca [TASTE §8.1]);
  - alasan nonaktif harus terlihat di dekatnya (alert/teks bantuan), seperti tombol "Book appointment" di MP4.
- Tombol berwarna oranye/gradasi seperti PNG/MP4 **tidak** dipakai.
- **Selaras kode (D-237 butir 6):** `ui/button` bawaan kit memakai `rounded-md` (8px, bukan 10px) dan tombol nonaktif memakai `disabled:opacity-50` (bukan latar `--muted`); `Input` dan `Select` juga `rounded-md`. Tinggi tombol/isian: lihat butir Ukuran di atas (D-238 butir 3).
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
  - normalisasi di server [DL-14].
- **Password:** tombol tampil/sembunyikan berikon mata dengan `aria-label`.
- **OTP 6 digit:** satu input `inputmode="numeric"`, `autocomplete="one-time-code"`, huruf 24px `tabular-nums`, jarak huruf lebar. Bukan 6 kotak terpisah (lebih sederhana dan mendukung tempel).

### 2.2 Tata letak form

- Satu kolom. Di desktop, field pendek yang berpasangan boleh dua kolom (mis. jam mulai + jam selesai).
- Jarak antarfield 16px. Jarak dari judul/deskripsi ke field pertama 24px.
- Tombol aksi di bawah form, rata kanan di desktop (utama paling kanan), penuh lebar dan bertumpuk di ponsel (utama paling atas).
- **Satu model simpan per halaman**: satu tombol Simpan per form. Tidak dicampur dengan simpan-otomatis [TASTE §8.2].

## 3. Kartu

| Komponen | Asal | Spesifikasi | Dipakai untuk |
|---|---|---|---|
| **Kartu dasar** (`ui/card`) | PNG P5/P11 | Putih, border `--border`, radius 16, padding 20 (ponsel 16), **tanpa bayangan** | Wadah seksi (default `ui/card`: `rounded-2xl p-4 md:p-5 shadow-none`, diselaraskan MT-T10.0-02 [D-240]; kedua pemakai tetap menimpa dengan nilai yang sama, sehingga tampilan tetap) |
| **Kartu info** | PNG P11 | Kotak ikon netral 40px + judul 16px/600 + deskripsi 14px abu, satu baris; grid 2 kolom (desktop) / 1 kolom (ponsel); semua kartu dalam satu baris sama tinggi | Ringkasan identitas pasien, info sesi (dokter, cabang, jam), info cabang |
| **Kartu angka** | PNG P12 | Latar `--muted`, tanpa border, radius 16, padding 16. Label 14px abu di kiri atas, angka 24px/700 `tabular-nums` di kanan atau di bawah label; garis `--rule`; baris kaki label + nilai 12–14px. **Tanpa** ikon berwarna, **tanpa** sparkline, **tanpa** persen hijau otomatis [TASTE §5] | Dashboard petugas (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai), laporan |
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
  - border 1px `-border` sewarna, radius 10, padding 12–16;
  - judul 14px/600 + satu kalimat 14px yang menyebut **apa yang terjadi dan apa yang bisa dilakukan**;
  - opsional: tombol/daftar pilihan di dalamnya (seperti "Open times that fit" di MP4).
- Alert ditempatkan **di dekat sumber masalah**. Bukan banner di atas halaman, kecuali masalah tingkat halaman (koneksi polling gagal).
- Alert danger memakai `role="alert"`; lainnya `role="status"`.

## 5. Badge status (`ui/badge` + `components/appointments/appointment-status-badge`)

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

### 7.1 Tabel

- **Header:**
  - 14px/500 `--muted-foreground`, huruf biasa;
  - tanpa latar pita, tanpa garis tebal;
  - tinggi 40px;
  - menempel di atas saat tabel panjang digulir.
- **Baris:**
  - 48px, teks 14px;
  - pemisah `--rule` 1px;
  - **tanpa zebra**;
  - hover `--accent`.
- **Kolom:**
  - Kolom identitas (nama pasien) paling lebar dan tidak pernah terpotong lebih dulu.
  - Angka **rata kanan** `tabular-nums`.
  - Tanggal ditulis lengkap dalam zona cabang (`07-ux-writing-accessibility.md` §3).
- **Isi sel:** hanya identitas dan angka kunci yang berwarna `--foreground`; sisanya abu. Nilai kosong = "—" abu.
- **Aksi baris:**
  - satu aksi yang paling sering → tombol `ghost`/`outline` `sm` di kolom paling kanan dengan posisi tetap;
  - aksi lain → menu titik tiga.

  Tidak ada deretan 4 tombol per baris.
- **Daftar penuh:**
  - total di atas tabel ("32 pendaftaran");
  - paginasi di bawah dengan rentang ("1–20 dari 32").
- **Ringkasan di dashboard:** maks 5 baris + link "Lihat semua" di header kartu, tanpa paginasi [TASTE §7.8] — **hanya bila halaman tujuan "Lihat semua" ada** di `design/06`. Pengecualian: "Pendaftaran mendatang" di Beranda pasien menampilkan semua baris tanpa link, karena tidak ada halaman daftar pendaftaran pasien [D-36].
- Checkbox per baris hanya bila ada aksi massal. Tidak ada aksi massal di PRD → tidak ada checkbox.

### 7.2 Daftar baris (PNG P13)

- Baris 64–72px:
  - kotak ikon netral 40px (atau avatar inisial);
  - jarak 12px;
  - judul 16px/600 + deskripsi 14px abu;
  - kanan: badge/nilai/aksi.
- Pemisah `--rule` dari tepi teks sampai tepi kanan.
- Dipakai untuk: lampiran, riwayat kunjungan, tindak lanjut, anggota keluarga, dan baris di panel notifikasi (§8.3).

### 7.3 Baris antrean (komponen domain `components/queue/queue-table`)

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
   - titik `--brand-pink` 8px di kiri untuk yang belum dibaca (+ teks tersembunyi "Belum dibaca" untuk pembaca layar; pengecualian kontras titik [D-36], daftar "Batas" kontras di awal `02-design-tokens.md` (sebelum §1));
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
- Lonceng: tombol bulat `bg-card` 44px (`size-11`, desktop `lg:size-10` 40px), ikon `Bell` 20px, tooltip "Notifikasi" (design/02 §9), titik 8px `bg-danger-solid` bila ada belum dibaca; **angka hanya di `aria-label`** ("Notifikasi, 3 belum dibaca") dan di badge header panel — mengikuti design/03 §2.2 dan design/02 §5 (tanpa badge saturasi berteks putih).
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

- `resources/js/components/ui/sonner.tsx`: `position="top-right"`, `visibleToasts={3}`, `closeButton`, `richColors={false}`; latar lewat variabel Sonner `--normal-bg: var(--card)`, `--normal-text: var(--card-foreground)`, `--normal-border: var(--border)`; `toastOptions.classNames`: toast `rounded-2xl` (= `--radius-card` 16px, design/02 §7.3) + `shadow-float`, border per jenis `border-{success|info|warning|danger}-border`, judul `text-sm font-semibold`, deskripsi `text-sm text-muted-foreground`. Ikon lucide 20px (`size-5`) berwarna `-solid`, nama ikon sama dengan alert §4: success `circle-check`, info `info`, warning `triangle-alert`, error `circle-alert`.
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
| **Kosong** | Bingkai dan judul kartu tetap; satu kalimat yang menjelaskan dan, bila ada, satu aksi. Contoh: "Belum ada pendaftaran yang menunggu persetujuan." / "Belum ada anggota keluarga. [Tambah anggota]". Tanpa ilustrasi dan emoji |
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

Komponen yang sudah direncanakan di `03-system-design.md` §2.3 dipakai ulang: `appointment-status-badge`, `remaining-capacity`, dan `session-picker` (komposisi `date-strip` + `doctor-chip` + daftar `session-card`).

## 12. Odontogram (`components/odontogram/*`) [PRD §6.6A, D-12]

Dokumen ini hanya mengatur **tata letak dan state**, bukan simbol/warna kondisi.

**Tata letak**

- Empat kuadran FDI dalam dua baris (rahang atas 18→11 | 21→28, rahang bawah 48→41 | 31→38).
- Pengalih "Permanen / Susu / Campuran" berupa segmented control kecil [PRD ODONTO-01].
- Nomor gigi 12px di atas/bawah tiap gigi.

**Tombol gigi** (`tooth-button`):

- minimal 40×40px (desktop/tablet);
- fokus keyboard dengan panah kiri/kanan;
- `aria-label` = "Gigi 36, Karies, permukaan oklusal".

**Kondisi**

- Warna dan simbol kondisi berasal dari **pengaturan klinik** (`tooth_conditions.color/symbol`).
- **Selama kosong**, gigi menampilkan **singkatan label teks** dan legenda di bawah grafik memuat label lengkap [D-12].
- Warna tidak pernah berdiri sendiri: legenda teks selalu ada.

**Ukuran layar**

- **Ponsel:** grafik bergulir horizontal di dalam bingkainya sendiri, minimal **dapat dibaca** [PRD ODONTO-08]. Pengeditan diutamakan di desktop/tablet.

**Edit dan riwayat**

- Klik gigi membuka `tooth-condition-dialog`: pilih kondisi, permukaan (`ToothSurface`) atau "seluruh gigi", catatan.
- Tombol simpan mengikuti hak edit:
  - dokter: "Simpan";
  - asisten tanpa delegasi: "Ajukan perubahan" [PRD ODONTO-06].
- Riwayat per kunjungan berupa daftar baris (§7.2).

**Perilaku yang diputuskan [D-180, MT-T6.5-02; singkatan = keputusan user 12 Nov 2026]**

- **Mode:** pengalih "Jenis gigi" (segmented control) — Permanen = 18→11 | 21→28 / 48→41 | 31→38; Susu = 55→51 | 61→65 / 85→81 | 71→75; **Campuran = empat baris**: permanen atas, susu atas, susu bawah, permanen bawah (rata garis tengah). Mode hanya tampilan; mode awal dari data (susu + permanen → Campuran, hanya susu → Susu, selain itu Permanen).
- **Tombol gigi:** 44×44 ponsel, 40×40 tablet/desktop; isi = singkatan kondisi (glossary §6.2; `symbol` klinik menang), seluruh gigi didahulukan, kondisi berbeda lainnya "+N" di baris kedua; gigi berisi berlatar `--primary-soft` + tepi `--primary`. **Hover atau fokus keyboard** menampilkan teks lengkap ("Gigi 36" + "kondisi · permukaan" per entri) di tooltip yang melayang, **tanpa menggeser** gigi lain. `aria-label` selalu lengkap: "Gigi 36, Karies (berlubang), permukaan oklusal/insisal; Tambalan, seluruh gigi" / "Gigi 36, belum ada kondisi".
- **Keyboard:** roving tabindex — satu gigi masuk urutan Tab; panah kiri/kanan berpindah gigi dalam urutan visual baris demi baris; Enter/Spasi membuka dialog; Esc mengembalikan fokus ke gigi.
- **Legenda "Keterangan":** singkatan + label lengkap semua kondisi aktif, ditambah kondisi tidak tersedia yang masih tampil "(tidak tersedia)". Warna klinik: kotak `ToothConditionSwatch` 16px di depan singkatan untuk kondisi bewarna sah; slot 16px (kosong bila tanpa warna) hanya ada bila minimal satu kondisi bewarna sah, agar kolom singkatan sejajar; tanpa teks "Belum diatur"; "(tidak tersedia)" tanpa kotak [D-220 (7), D-228 e]. Kolom singkatan selebar 48px (`w-12`) agar simbol 4 karakter (D-227) tidak menempel ke label; simbol 4 huruf terlebar sungguhan (mis. "WWWW") sengaja tidak dijamin muat [D-230 (2), D-231 e].
- **Warna kondisi di tombol gigi [D-220 (7), D-228]:** garis 4px (`h-1`) di tepi bawah **di dalam** tombol (`absolute inset-x-0 bottom-0`, tombol `relative`), `aria-hidden`, `data-test="tooth-condition-marker"`, warna dari `tooth_conditions.color` lewat variabel `--condition-color` (pengecualian token D-215), tepi atas `border-input` agar warna pucat (#FFFFFF) tetap terlihat. **Singkatan tetap penanda utama** (WCAG 1.4.1); latar tombol tidak berubah (`--primary-soft`/warning/danger); ukuran 44/40 dan cincin fokus tidak berubah. Satu garis per gigi = warna kondisi yang singkatannya tampil pertama (seluruh gigi didahulukan); kondisi itu tanpa warna sah (`#RRGGBB`) atau tidak tersedia → tanpa garis. Kontras warna data tidak dijamin 3:1 karena garis hanya penanda pelengkap (arti dibawa singkatan, `aria-label`, legenda teks). Portal pasien sama (`color` per entri `PatientVisitResource`); diff di sheet permintaan perubahan tidak memakai warna.
- **Titik awal:** kunjungan tanpa entri memakai kondisi terakhir (`latest`) sebagai draf awal + alert info "Odontogram kunjungan ini belum disimpan. Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal." (hanya-baca: kalimat kedua saja); baris daftar diberi "Kondisi terakhir · {tanggal lengkap}". Menyimpan titik awal butuh tombol eksplisit.
- **Kondisi tidak tersedia** (dinonaktifkan klinik): tombol gigi bertepi warning, badge "Tidak tersedia" di baris, alert warning "Kondisi {label} pada gigi {n} sudah tidak tersedia. Ganti kondisinya sebelum menyimpan."; galat 422 server tampil di baris + alert danger, fokus ke gigi bergalat.
- **Dialog:** judul "Gigi {n}", daftar entri gigi itu ("Ubah" / "Hapus entri" — hanya draf; entri tersimpan ditandai diganti, tidak dihapus [D-179]), "Kondisi" (radio singkatan + label), "Permukaan" ("Seluruh gigi" + lima permukaan), "Catatan"; "Kembali" + "Terapkan" (mengubah draf, belum ke server). Hanya-baca: daftar + "Kembali".
- **Tombol tab:** satu tombol utama — "Simpan" (dokter / asisten berdelegasi odontogram) atau "Ajukan perubahan" (asisten tanpa delegasi, dialog alasan D-177, chip "Odontogram") + status "Ada perubahan yang belum disimpan."; tanpa perubahan → alert "Tidak ada perubahan odontogram yang diajukan.".
- **Riwayat:** saat ini daftar baris "Entri kunjungan ini"; riwayat antarkunjungan penuh menunggu backend (sisa D-180).
