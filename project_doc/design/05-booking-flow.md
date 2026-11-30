# Design 05 — Alur Pendaftaran (Booking)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276] |
| Sumber | `book_appointment_ui_reference.mp4` `[MP4]` (uraian di `01-reference-analysis.md` §2), `[D-15]`, `[DL-50]`, aturan bisnis `03-system-design.md` §5.1–5.2, `[PRD §5.3, §5.4, §11.1, §11.2, BOOK-*]` |
| Halaman | Pasien: `patient/booking/create`. Petugas: `staff/walk-in/create`. Satu set komponen `components/booking/*`, dua varian |

## 1. Ringkasan dua varian [D-15]

| Bagian | Pasien (online) | Petugas (walk-in) |
|---|---|---|
| Pilih pasien | Anggota keluarga dalam akunnya (default: pasien `self`) | Cari pasien (nama, HP, No. RM, NIK), buat akun sementara, tambah anggota keluarga, atau pasien tanpa akun [PRD §5.2, §11.2] |
| Dokter & cabang | Semua dokter/cabang yang punya sesi | Hanya dokter/cabang dalam scope petugas [PRD ACCESS-07] |
| Hasil | `pending_approval`, belum ada nomor antrean [PRD BOOK-14] | Langsung `registered` + nomor antrean [PRD Q61] |
| Sesi penuh | Alert + sesi alternatif | Alert + sesi alternatif (maks 5, dokter & cabang sama) [DL-42] |
| Sheet sukses | Ringkasan miliknya saja | Ringkasan + daftar antrean sesi itu (baris baru disorot) |
| Identitas pasien lain | **Tidak pernah tampil** [PRD §11.5] | Tampil (petugas berwenang) |

## 2. Tata letak desktop (≥1024px) — dua panel seperti MP4

```
┌ Header: h1 "Daftar ke dokter"  ·  kalimat konteks ───────────── [Kembali] ┐
├──────────────────────────────────────────────┬────────────────────────────┤
│ PANEL KIRI  "Pilih sesi"            (kartu)  │ PANEL KANAN "Detail        │
│  ‹  [Sen 9] [Sel 10] [Rab 11] … [Min 15]  ›  │  pendaftaran"     (kartu,  │
│     8 sisa   Penuh   3 sisa   Tidak ada sesi │  menempel saat digulir)    │
│  Bulan: [November 2026 ▾]                    │  Pasien  [Siti Aminah ▾]   │
│  [● drg. Rina · Cabang Utama · 5 sisa]       │  Dokter  drg. Rina         │
│  [  drg. Budi · Cabang Utama · 2 sisa]       │  Cabang  Cabang Utama      │
│                                              │  Sesi    Sel 10 Nov,       │
│  ┌ Sesi pagi  08.00–12.00 ─── 3 dari 5 ┐     │          08.00–12.00       │
│  │ Cabang Utama            sisa kuota  │     │  (alert bila ada masalah)  │
│  └─────────────────────────────────────┘     │  Sebelum mendaftar         │
│  ┌ Sesi sore  16.00–20.00 ─── Penuh    ┐     │   ✓ …  ✓ …  ⓘ …            │
│  └─────────────────────────────────────┘     │  [        Daftar        ]  │
└──────────────────────────────────────────────┴────────────────────────────┘
```

- Proporsi kolom `1fr 380px`, jarak 16px.
- Panel kanan `position: sticky` di bawah top bar.

## 3. Komponen dan state

### 3.1 Strip tanggal (`date-strip`) — MP4 detik 2

**Kartu tanggal**

- Ukuran 64×76px, radius 16.
- Isi: nama hari 12px abu, angka tanggal 20px/600 `tabular-nums`, dan keterangan 12px:

| Keterangan | Tampilan |
|---|---|
| "8 sisa" | `--muted-foreground` |
| "Penuh" | abu |
| "Tidak ada sesi" | abu, kartu tidak bisa dipilih |

**State kartu tanggal**

| State | Tampilan |
|---|---|
| Normal | Putih + border `--border` |
| Terpilih | Isi `--primary`, teks putih (persis MP4) |
| Hari ini | Titik `--brand-pink` 6px di atas angka + `aria-label` "Hari ini" (pengecualian kontras titik [D-36]) |
| Tidak ada sesi | Latar `--muted`, teks `--muted-foreground`, `aria-disabled` |

**Navigasi**

- Panah ‹ › menggeser 7 hari.
- Pemilih bulan untuk loncat.
- Rentang dibatasi **hari ini s.d. hari ini + 12 bulan** [PRD Q46]. Panah dinonaktifkan di batas, dengan teks bantuan "Pendaftaran paling jauh {N} bulan ke depan"; {N} = `bookingWindow.horizon_months` (= `config('clinic.booking_horizon_months')`, bawaan 12), bukan angka tertulis [D-278 butir 2].

**Keyboard dan ponsel**

- Strip berperan sebagai `radiogroup`; panah kiri/kanan berpindah tanggal.
- Di ponsel strip bergulir horizontal (menampilkan ±4,5 kartu sebagai petunjuk ada lanjutan).

### 3.2 Chip dokter (`doctor-chip`) — MP4 detik 2

- *Pill* 44px (`h-11`): avatar inisial + "drg. Nama" 14px/500 + "Cabang · x sisa" 12px abu.
- Terpilih: latar `--primary-soft` + border `--primary`.
- Pilihan tunggal (`radiogroup`).
- Bila hanya ada satu dokter, chip tetap tampil sebagai informasi (terpilih otomatis).

### 3.3 Kartu sesi (`session-card`) — pengganti linimasa MP4

> **Diganti sebagian oleh D-306:** hanya untuk dashboard asisten (`staff/assistant-dashboard`), sesi tampil sebagai blok di kalender per jam (`04` §14). Teks di bawah tetap berlaku untuk booking pasien (`patient/booking/create`), jadwal publik, dan halaman walk-in `staff/walk-in/create`; panel walk-in di kalender (`04` §19, D-309) memakai form walk-in yang sama.

**Isi**

- Baris 1: nama/label sesi (bila ada) + jam "08.00–12.00" (zona cabang) 16px/600.
- Baris 2: cabang 14px abu.
- Kanan: sisa kuota `remaining-capacity` ("3 dari 5" 16px/600 `tabular-nums` + label "sisa kuota" 12px abu).

**State kartu sesi**

| State | Tampilan | Bisa dipilih |
|---|---|---|
| Tersedia | Putih, border `--border`; hover `--accent` | Ya |
| Terpilih | Latar `--primary-soft`, border kiri 3px `--primary` (meniru kartu janji teal muda MP4) | — |
| Kuota tinggal 1 | Seperti tersedia + teks `--warning-foreground` "Tinggal 1" | Ya |
| Penuh | Latar `--muted`, badge neutral "Penuh" | Tidak (bisa difokus untuk dibaca; `aria-disabled`) |
| Ditutup / dibatalkan / sudah selesai | Latar `--muted`, badge sesuai `SessionState` | Tidak |
| Sudah terdaftar (pasien terpilih sudah punya pendaftaran aktif di sesi ini) | Border `--danger-solid` putus-putus + teks "Siti Aminah sudah terdaftar di sesi ini" (meniru kotak konflik MP4) | Tidak |
| Sedang berjalan | Badge brand "Sedang berjalan"; tetap bisa dipilih selama `now < ends_at` dan sesi `open` [PRD BOOK-12] | Ya |

**Data dan pembaruan**

- Sisa kuota kartu yang **terpilih** diperbarui lewat polling `/polling/sessions/{session}/summary` tiap 2 dtk + indikator kesegaran (`04-components.md` §6).
- Kartu lain diperbarui saat tanggal/dokter berganti (reload parsial Inertia).
- Sumber data daftar sesi = props halaman booking [VERIFIKASI bentuk props di tiket T4.2; catat di `03-system-design.md`].
- **Terpasang [D-158, MT-T5.5-02]:** kartu terpilih memakai `capacity`/`remaining_capacity` summary (versi ≥ props), `is_full`/`can_book` diturunkan dengan rumus `03-system-design.md` §2.2, sehingga kartu berubah "Penuh" dan tombol Daftar nonaktif dengan alasan yang sudah ada; alert "Kuota tinggal 1" muncul dari aturan yang sudah ada; alert "sudah penuh" + alternatif tetap dari 422 server. Indikator + live region sr-only "Sisa kuota sekarang N" tepat di bawah kartu terpilih (di luar tombol kartu). Jadwal publik (tanpa kartu terpilih) mem-poll setiap kartu tampil, indikator di kaki kartu, tanpa live region.

### 3.4 Panel kanan "Detail pendaftaran"

**Isi panel**

1. **Pasien**
   - Pasien: select anggota keluarga — "Siti Aminah (Diri sendiri) · RM-2026-00012".
   - Petugas: kolom cari + hasil berupa daftar baris + tombol "Pasien baru".
   - Bila pasien belum dipilih (petugas), field lain nonaktif dengan teks "Pilih pasien dulu".
2. **Ringkasan pilihan**: sumur key-value (dokter, cabang, tanggal lengkap + jam + zona) — hanya-baca, mengikuti pilihan di panel kiri.
3. **Alert masalah** (bila ada, §4).
4. **Sebelum mendaftar** (`booking-checklist`), meniru "Before you book" di MP4. Baris 32px berikon 16px:

| Baris | Ikon / tampilan |
|---|---|
| "Pasien: Siti Aminah" | ikon `--success-solid` bila sudah dipilih |
| "Pendaftaran perlu disetujui petugas. Nomor antrean diberikan setelah disetujui" | ikon info; varian pasien saja |
| "Pembatalan paling lambat 60 menit sebelum sesi dimulai" | ikon info [PRD BR-04] |
| "Identitas pasien sudah dicek" | checkbox wajib; varian petugas saja [PRD §5.2] |

5. **Tombol**: satu tombol utama penuh lebar.
   - Pasien: "Daftar".
   - Petugas: "Daftarkan pasien".
   - Tombol **nonaktif** selama: belum ada sesi terpilih, belum ada pasien, ada alert danger, atau checkbox petugas belum dicentang. Alasan nonaktif selalu terlihat (teks bantuan di atas tombol, mis. "Pilih sesi dulu").
   - Tombol "Add to waitlist" MP4 **tidak** ada.

## 4. Masalah dan jalan keluarnya (urutan = validasi server `03-system-design.md` §5.1)

Klien boleh mendeteksi lebih awal dari data yang dimiliki (kuota 0, sudah terdaftar). **Server tetap memutuskan** (transaksi + kunci); pesan 422 dari server ditampilkan di tempat yang sama [DL-35].

| Kode masalah | Pemicu | Tampilan | Jalan keluar |
|---|---|---|---|
| Sesi tidak dibuka | `state ≠ open` atau `now ≥ ends_at` | Kartu sesi berubah state; alert danger "Sesi ini sudah ditutup" | Pilih sesi lain |
| Lewat 12 bulan | `starts_at > now + 12 bulan` | Tanggal tidak bisa dipilih (dicegah di strip) | — |
| Sudah terdaftar | Pasien punya pendaftaran aktif di sesi itu [PRD BOOK-03] | Kartu sesi ber-border danger + alert danger "Siti Aminah sudah terdaftar di sesi ini (Menunggu Persetujuan)" (tautan "Lihat pendaftaran" ditunda sejak D-118 butir 3 dan belum dibuat) | Ganti pasien atau sesi |
| Kuota penuh | Kuota habis, termasuk **berubah penuh saat sedang mengisi** (polling) [PRD BOOK-04] | Alert danger berisi pesan server (`lang/id/appointments.php`, `capacity_full`: "Kuota sesi ini sudah penuh. Silakan pilih sesi lain.") + **"Sesi lain yang masih tersedia"**: maks 5 tombol sesi (tanggal + jam + sisa) [DL-42], meniru "Open times that fit" | Klik tombol → sesi itu langsung terpilih, alert hilang |
| Tidak ada sesi alternatif | Daftar alternatif kosong | Alert danger + kalimat "Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain." | — |
| Kuota tinggal sedikit | Sisa 1 saat dipilih | Alert warning (tidak memblokir) "Kuota tinggal 1. Segera kirim pendaftaran." | — |
| Gagal jaringan/server | Request gagal | Toast error (tetap tampil); isian tidak hilang; tombol aktif lagi | Coba lagi |

## 5. Sukses — sheet samping (MP4 detik 6–12)

Saat server berhasil:

1. Kartu sesi terpilih memperbarui sisa kuota dari respons server (tidak menunggu polling [PRD LIVE-04]).
2. **Sheet** (`booking-summary-sheet`) terbuka dari kanan dengan isi berikut.

| Bagian | Pasien | Petugas |
|---|---|---|
| Ikon + judul | `clock` warning + "Pendaftaran terkirim" | `circle-check` success + "Pasien terdaftar" |
| Subjudul | "Menunggu persetujuan petugas · dikirim 14.32" | "Didaftarkan oleh Rina (asisten) · 14.32" |
| Kartu tanggal | Kotak `--primary` berisi bulan singkat + tanggal (putih) + "Selasa, 10 November 2026 · 08.00–12.00 WIB" | Sama |
| Sumur key-value | Pasien, Dokter, Cabang, No. referensi `BK-…` | Sama + No. RM |
| Status | Badge **Menunggu Persetujuan** + kalimat "Nomor antrean diberikan setelah disetujui. Kami kabari lewat notifikasi di aplikasi." | Badge **Terdaftar** + **Nomor antrean 7** (24px/700) |
| Daftar sesi | — (tidak ada data orang lain) | "Antrean sesi ini": daftar baris nomor + nama + status; baris baru berlatar `--primary-soft` + badge "Baru" berupa **isian pink muda `--brand-pink-soft` bertuliskan teks gelap `--foreground`** (penanda kecil, DESIGN.md aturan emas 3; bukan tone `brand` karena `--primary-soft` akan menyatu dengan latar baris) (meniru "Booked now" MP4) **[Keputusan USER 11 Nov 2026, D-144]** |
| Tombol | "Daftar lagi" (outline) saja pada pendaftaran biasa; "Lihat pendaftaran" (utama → `patient/appointments/show`) hanya pada sheet "Permintaan ubah jadwal terkirim" (D-143 butir 7); untuk pendaftaran biasa ditunda sejak D-119 butir 1 dan belum dibuat | "Daftarkan pasien lain" (outline) · "Selesai" (utama → kembali ke dashboard antrean) |

**Tidak ada toast** saat sheet terbuka: sheet sudah menjadi konfirmasi, dan satu kejadian cukup dikonfirmasi satu kali.

## 6. Ubah jadwal (reschedule) [PRD §5.4, Q61, DL-31, DL-45]

- **Pintu masuk:** tombol "Ubah jadwal" di detail pendaftaran berstatus `registered` (pasien, `patient/appointments/show`) atau di halaman detail pendaftaran petugas `staff/appointments/show` (dibuka dari baris antrean dan persetujuan) [D-35].
- Membuka halaman booking yang sama dengan:
  - **pasien terkunci**;
  - dokter/cabang terisi dari pendaftaran lama;
  - header berisi kartu "Jadwal saat ini" (sumur key-value, hanya-baca).
- **Pasien:**
  - alert info di panel kanan: "Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas. Bila ditolak, jadwal lama tidak berubah.";
  - aturan sementara batas ubah jadwal 60 menit ditandai teks "Aturan sementara" [DL-45].
- **Petugas:** dialog konfirmasi "Pindahkan Siti Aminah ke Sel 10 Nov 08.00?" — jadwal lama langsung dibatalkan dalam transaksi yang sama.
- Sheet sukses sama dengan §5, judul "Permintaan ubah jadwal terkirim" (pasien) / "Jadwal dipindahkan" (petugas).
- **Selesai [D-143, MT-T4.7-02]:** teks dan pola persis di decision log D-143 — h1/judul "Ubah jadwal" + kalimat konteks per varian; kartu "Jadwal saat ini" (`components/booking/reschedule-current-card`) di bawah header; pasien terkunci (teks hanya-baca / `walk-in-patient-field` `locked`); alert info pasien `components/booking/reschedule-notice` (judul = kalimat di atas, deskripsi "Aturan sementara: … yaitu {tanggal lengkap · jam zona}." dari `bookingRules` + `reschedule_deadline_at`; **OQ-05 tetap TERBUKA**); tombol kirim "Ubah jadwal"; dialog petugas `components/booking/reschedule-confirm-dialog` (kalimat akibat "Jadwal lama {BK-…} langsung dibatalkan dan pasien mendapat nomor antrean baru.", fokus awal "Kembali"; galat 422 di alert panel); sheet pasien footer "Lihat pendaftaran" → detail pendaftaran lama, sheet petugas subjudul "Dipindahkan oleh …".

## 7. Ponsel & tablet (<1024px)

Satu kolom, berurutan dari atas ke bawah:

1. **Pilih pasien** (pasien: select anggota keluarga; petugas: cari).
2. Chip dokter (bergulir horizontal).
3. Strip tanggal.
4. Daftar kartu sesi.
5. Detail + alert + "Sebelum mendaftar".
6. **Tombol utama menempel di bawah layar** (di atas bottom nav pasien), menampilkan ringkasan pilihan 12px di atasnya ("Sel 10 Nov · 08.00–12.00 · drg. Rina").

- Alert masalah tampil tepat di bawah kartu sesi yang bermasalah (bukan jauh di panel bawah).
- Sheet sukses tampil penuh layar dari bawah.

## 8. Diagram alur

```mermaid
flowchart TD
    A[Buka halaman Daftar] --> B{Varian}
    B -- Pasien --> C[Pilih anggota keluarga]
    B -- Petugas --> C2[Cari / buat pasien]
    C --> D[Pilih dokter]
    C2 --> D
    D --> E[Pilih tanggal di strip]
    E --> F[Pilih kartu sesi]
    F --> G{Masalah terdeteksi?}
    G -- Sudah terdaftar --> H[Alert danger, ganti pasien atau sesi]
    H --> F
    G -- Kuota penuh --> I[Alert danger + maks 5 sesi alternatif]
    I --> F
    G -- Tidak --> J[Checklist Sebelum mendaftar]
    J --> K[Klik Daftar / Daftarkan pasien]
    K --> L{Server 422?}
    L -- Ya --> I
    L -- Gagal jaringan --> M[Toast error, isian tetap]
    M --> K
    L -- Sukses --> N{Varian}
    N -- Pasien --> O[Sheet: Pendaftaran terkirim, Menunggu Persetujuan]
    N -- Petugas --> P[Sheet: Pasien terdaftar + nomor antrean]
```

## 9. Aksesibilitas khusus alur ini

- Urutan fokus mengikuti urutan visual: pasien → dokter → tanggal → sesi → detail → tombol.
- Saat alert masalah muncul akibat polling, **fokus tidak dipindah**; alert diumumkan lewat `role="alert"`.
- Saat sheet sukses terbuka, fokus pindah ke judul sheet. Saat ditutup, fokus kembali ke tombol "Daftar".
- Sisa kuota yang berubah karena polling diumumkan **hanya** untuk sesi terpilih, lewat `aria-live="polite"` ("Sisa kuota sekarang 2"), agar pembaca layar tidak dibanjiri.
