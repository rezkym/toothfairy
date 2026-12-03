# Design 01 — Analisis Referensi UI

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; keputusan adopsi tema diselaraskan dengan D-252 pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276] |
| Referensi utama | `reference/main_dashboard_ui_reference.png` (1088×810) — **patokan utama** tampilan seluruh aplikasi |
| Referensi alur | `reference/book_appointment_ui_reference.mp4` (720×720, 12,8 detik) — patokan UI & alur **pendaftaran (booking)** |
| Aturan | Referensi menunjukkan **gaya dan pola**, bukan isi. Teks, data, nama produk, logo, dan fitur di referensi **tidak** disalin. Fitur yang tidak ada di PRD **dibuang**. Bila referensi bertentangan dengan keterbacaan, keterbacaan menang [D-16] |

Isi `reference/` lainnya **belum dibaca** dan tidak boleh dijadikan acuan tanpa izin user.

## 1. PNG — patokan utama

### 1.1 Uraian per elemen

| No | Elemen di PNG | Ciri yang diamati |
|---|---|---|
| P1 | Logo + nama produk kiri atas | Ikon kecil berwarna + nama produk teks hitam ±24px |
| P2 | Rail navigasi kiri | Ikon saja, tiap ikon dalam lingkaran putih ±40px; item aktif = lingkaran putih dengan ikon lebih tegas; di bawah: Pengaturan dan Keluar |
| P3 | Top bar kanan atas | Tombol ikon bulat (lonceng notifikasi bertitik merah, pesan bertitik merah) + *pill* user: avatar, nama, chevron |
| P4 | Latar halaman | Gradasi sangat lembut (mint ke krem) |
| P5 | Lembar konten | Satu lembar putih besar, sudut ±24px, menempel ke kanan dan bawah |
| P6 | Breadcrumb | Teks abu kecil "Find Program > M.Fin…", item terakhir lebih tegas |
| P7 | Header objek | Kotak ikon netral (logo objek) + judul ±22–24px semibold + badge abu kecil + baris meta abu dengan ikon lokasi |
| P8 | Angka & aksi kanan header | Label abu "Per year" + angka tebal "$10,800"; di bawahnya **satu** tombol utama terisi warna (oranye) dengan panah |
| P9 | Tab | Satu baris tab berikon; tab aktif = *pill* hitam berteks putih; tab lain teks abu |
| P10 | Judul seksi | Teks semibold ±14–16px tanpa garis bawah ("Eligibility Overview") |
| P11 | Kartu info 2 kolom | Kartu putih ber-border lembut: kotak ikon netral di kiri, judul semibold, deskripsi abu |
| P12 | Kartu angka 3 kolom | Kartu berlatar abu-sangat-muda: chip nama di kiri atas, label kecil kanan atas, **angka besar tebal** kanan; garis pemisah; baris kaki label + nilai |
| P13 | Daftar dokumen | Kartu berisi baris: kotak ikon netral, judul semibold, deskripsi abu; pemisah tipis antarbaris |
| P14 | Gaya umum | Border 1px sangat lembut, hampir tanpa bayangan, banyak ruang kosong teratur, satu font sans geometris |

### 1.2 Keputusan adopsi PNG

| Elemen | Keputusan | Dipakai di aplikasi sebagai | Sumber |
|---|---|---|---|
| P1 | **Adaptasi** | Nama produk berupa teks saja di top bar aplikasi: satu nama klinik dari shared prop `name` (`components/app-top-bar.tsx`; dulu dua baris "Poli Gigi" + "Klinik Dr. Edrizal Anis", D-278 butir 3), tanpa logo gambar [D-46]. Kerangka publik (`layouts/public-layout.tsx`) juga hanya teks nama (`components/app-logo.tsx`); kotak ikon logo bawaan starter kit dibuang [D-281] | `03-layout-navigation.md` §2.2 |
| P2 | **Adaptasi** | Sidebar **ikon + tulisan**, bisa diciutkan jadi ikon saja (gaya P2). Item aktif = pil `--card` berbayang lembut (`--shadow-soft`) + ikon `--foreground`; hover = `--sidebar-hover` (putih translusen) [D-252] | [D-16] — 10+ halaman staf sulit dihafal bila ikon saja |
| P3 | **Adaptasi** | Lonceng notifikasi bertitik (jumlah belum dibaca, poll 10 dtk) + *pill* user. Tombol "pesan" **dibuang** | Tidak ada fitur chat di PRD |
| P4 | **Adaptasi** | Latar gradien lembut sage → krem (`--app-gradient`, kelas `bg-app`) mengikuti PNG | [D-252] (menggantikan latar polos dan larangan gradasi D-16) |
| P5 | **Adopsi** | Lembar konten putih berbayang lembut, radius 28px (≥768px) / 24px (ponsel); di ponsel lembar berjarak 8px dari tepi layar [D-252, D-257] | `02-design-tokens.md` §7 |
| P6 | **Adopsi** | Breadcrumb untuk halaman detail (≥ 2 tingkat) | `03-layout-navigation.md` §5 |
| P7 | **Adopsi** | Header objek: pasien (No. RM sebagai badge), sesi, booking | `03-layout-navigation.md` §5, `04-components.md` §3 |
| P8 | **Adaptasi** | Angka penting kanan header (mis. "Sisa kuota 3 dari 5", "Nomor antrean 7") + **satu** tombol utama berwarna **oranye** (`--primary-gradient`) seperti PNG | [D-252]; satu aksi utama per layar [TASTE] |
| P9 | **Adopsi** | Tab *pill* gelap untuk halaman bertab (detail pasien, kunjungan, pengaturan admin) | `03-layout-navigation.md` §7 |
| P10 | **Adopsi** | Judul seksi `text-card-title` | `02-design-tokens.md` §6 |
| P11 | **Adopsi** | Kartu info (ringkasan identitas pasien, info sesi, info cabang) | `04-components.md` §3 |
| P12 | **Adopsi** | Kartu angka (dashboard petugas, laporan): label dalam cip putih, angka tebal. **Tanpa** chip warna-warni | `04-components.md` §3 |
| P13 | **Adopsi** | Daftar baris (lampiran, tindak lanjut, notifikasi, riwayat kunjungan) | `04-components.md` §7 |
| P14 | **Adopsi** | Border lembut, `Card` tanpa bayangan, lembar konten berbayang lembut, satu font | `02-design-tokens.md` §6, §8 |

## 2. MP4 — alur booking

### 2.1 Uraian per langkah (waktu ±0,5 detik)

| Detik | Yang terjadi |
|---|---|
| 0–1 | Pembuka: layar aplikasi buram membesar |
| 1–2 | **Halaman "Book appointment"**: judul + satu kalimat konteks ("pasien X, rujukan dr. Y, minta jam setelah 11"). Tombol "Back" kanan atas |
| 2 | **Panel kiri "Choose a time"**: subjudul abu; tombol filter kecil; **strip tanggal 7 kartu** (hari, angka besar, deretan titik ketersediaan; hari terpilih = kartu teal penuh berteks putih; Sabtu/Minggu abu "Closed"); panah kiri/kanan. Di bawahnya **chip dokter** terpilih ("Dr. Olivia Bennett · 3 open today", tepi teal) dan chip alternatif ("Any cardiologist · Earliest Wed 9:00 AM"). Lalu **linimasa per jam**: janji terisi (kartu teal muda + garis kiri teal + avatar + nama + jam), slot kosong (kotak putus-putus "Open … fits a 45 min visit"), blok abu ("Lunch and charting") |
| 2 | **Panel kanan "Appointment details"**: status "Not booked yet"; kartu pasien (avatar, nama, umur, tgl lahir); field berlabel di atas: Visit type, Clinician, Date and time, Duration + Room (dua kolom) |
| 3–4 | **Konflik**: waktu yang diminta tampil sebagai kotak merah putus-putus di linimasa ("Requested 11:15 to 12:00, overlaps 15 min · Conflicts with …" + label "Conflict"). Field "Date and time" ber-border merah. **Alert merah** di panel kanan: ikon peringatan, judul "Overlaps …", satu kalimat cara menyelesaikan; sub-bagian "Open times that fit 45 min" berisi **3 tombol waktu** (jam + keterangan kecil). Bagian "Before you book" berupa checklist (centang hijau = siap, ikon oranye = belum) dengan keterangan kanan. Tombol "Add to waitlist" (outline) dan "Book appointment" (**nonaktif**) |
| 4–5 | Kursor memilih "10:30 AM": field waktu berubah, alert hilang, tombol "Book appointment" menjadi teal aktif |
| 6 | Klik "Book appointment" |
| 6–7 | Slot di linimasa menjadi **kartu teal penuh** ("James Holloway, new patient · booked just now"); **sheet kanan** muncul dari kanan dengan judul "Appointment booked" + ikon centang hijau + cap waktu konfirmasi + tombol tutup (×) |
| 7–10 | Isi sheet: kartu tanggal (kotak teal "OCT 27" + "Tuesday, October 27 · 10:30–11:15, arrive by 10:15"); baris key-value berikon (Clinician, Location, Visit, Coverage) dalam sumur abu; kartu pasien; "Sent to James" (4 baris berikon + pill status "Done"/"Scheduled"); "Dr. Bennett, today" (daftar jadwal dokter hari itu, baris baru disorot teal muda + pill "Booked now"; baris "Open 45 min free"); catatan kecil siapa yang membooking |
| 10–12,8 | Tombol bawah sheet: "Book another" (outline) dan "Done" (teal). Video memperkecil ke tampilan utuh |

### 2.2 Pola yang diambil dari MP4

1. **Satu halaman, dua panel:** kiri memilih waktu, kanan detail + konfirmasi. Tidak ada wizard berpindah halaman di desktop.
2. **Strip tanggal** dengan indikator ketersediaan di tiap tanggal.
3. **Chip dokter** dengan ringkasan ketersediaan.
4. **Masalah ditampilkan di tempat dan disertai jalan keluar:**
   - field ber-border merah;
   - alert dengan satu kalimat solusi;
   - tombol pilihan alternatif yang langsung bisa diklik.
5. **Tombol utama nonaktif selama ada masalah**, dengan alasan yang terlihat (alert), bukan nonaktif tanpa penjelasan.
6. **Checklist "sebelum mendaftar"** di atas tombol utama.
7. **Konfirmasi sukses di sheet samping** berisi ringkasan, bukan halaman baru. Ada dua aksi: "daftar lagi" dan "selesai".
8. **Item yang baru dibuat disorot** di daftar (teal muda + pill "baru").

### 2.3 Tabel adaptasi ke domain Poli Gigi [D-15, DL-50]

| Di video | Di aplikasi kita | Alasan |
|---|---|---|
| Linimasa slot per jam | **[Diganti sebagian oleh D-306, hanya untuk dashboard asisten `staff/assistant-dashboard`: kalender per jam dengan kolom per dokter dan sesi sebagai blok; `design/04` §14. Booking pasien dan walk-in tetap sebagai berikut.]** **Daftar kartu sesi** per hari: jam mulai–selesai (zona cabang), cabang, sisa kuota "3 dari 5 tersisa", status Penuh/Ditutup | Booking berbasis **sesi + kuota**, bukan slot jam [PRD BOOK-01, §7.2] |
| Strip 7 hari + titik ketersediaan | **Dipakai.** Titik diganti tulisan kecil sisa kuota total hari itu ("8 sisa" / "Penuh" / "Tidak ada sesi"); geser per minggu sampai 12 bulan + pemilih bulan | [PRD Q46] batas 12 bulan |
| Hari "Closed" | "Tidak ada sesi" (abu, tidak bisa dipilih) | Mengikuti jadwal dokter [PRD SCHED] |
| Chip dokter "3 open today" | Chip dokter: nama + cabang + "x sisa" (sisa kuota dokter pada tanggal yang dipilih, sama dengan `05` §3.2) | |
| Chip "Any cardiologist" | **Dibuang** | PRD tidak meminta "dokter mana saja" |
| Panel "Appointment details" | Panel **"Detail pendaftaran"**: pasien (pilih anggota keluarga / hasil cari petugas), dokter, cabang, sesi terpilih | [PRD §5.3, §5.1A] |
| Visit type, Duration, Room | **Dibuang** | Tidak ada di PRD |
| Konflik jam bertumpuk | Masalah domain kita: **kuota penuh**, **pasien sudah terdaftar di sesi ini**, **sesi ditutup/sudah selesai**, **di luar 12 bulan** → alert danger di panel kanan + kartu sesi terkait ber-border merah | Urutan validasi `03-system-design.md` §5.1 |
| "Open times that fit" | **Sesi alternatif**: maks 5 sesi terdekat, dokter & cabang sama, masih ada kuota, berupa tombol yang langsung memilih sesi itu | [PRD BOOK-18, DL-42] |
| Checklist "Before you book" | **"Sebelum mendaftar"**:<br>• nama pasien yang didaftarkan (anggota keluarga);<br>• aturan batal ≤ 60 menit sebelum sesi;<br>• pendaftaran online perlu persetujuan petugas.<br>Petugas: identitas pasien sudah dicek | [PRD BR-04, BOOK-14, §11.5] |
| Add to waitlist | **Dibuang** | Tidak ada daftar tunggu di PRD |
| Tombol "Book appointment" | "Daftar" (pasien) / "Daftarkan pasien" (petugas) | `07-ux-writing-accessibility.md` |
| Sheet "Appointment booked" | **Pasien:** "Pendaftaran terkirim" + badge **Menunggu Persetujuan**; nomor antrean **belum ada**, kalimat "Nomor antrean diberikan setelah disetujui petugas".<br>**Petugas:** "Pasien terdaftar" + badge **Terdaftar** + nomor antrean | [PRD BOOK-14, Q61] |
| "Sent to James" (SMS, link form, reminder) | **Dibuang** | Tidak ada notifikasi WhatsApp/SMS selain OTP [PRD §3.2] |
| "Dr. Bennett, today" (jadwal dokter berisi nama pasien lain) | **Petugas:** daftar antrean sesi itu, baris baru disorot.<br>**Pasien:** tidak ada daftar orang lain; hanya ringkasan pendaftarannya | Privasi: portal pasien tidak menampilkan identitas pasien lain [PRD §11.5] |
| Avatar foto pasien | Inisial nama dalam lingkaran `--secondary` | PRD tidak menyimpan foto pasien |
| Tombol "Ask AI" ungu bergradasi | **Dibuang** | Di luar scope |
| Book another / Done | "Daftar lagi" / "Selesai" | |

Rincian alur dan semua state: `05-booking-flow.md`.
