# UI — 04-booking

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: halaman, susunan, komponen, teks UI, keadaan, dan perilaku responsif untuk pendaftaran pasien, walk-in, persetujuan, detail pendaftaran, beranda pasien, dan dashboard petugas. |
| Sumber kebenaran | `resources/js/pages/patient/booking/create.tsx`, `resources/js/pages/patient/dashboard.tsx`, `resources/js/pages/patient/appointments/show.tsx`, `resources/js/pages/staff/walk-in/create.tsx`, `resources/js/pages/staff/approvals/index.tsx`, `resources/js/pages/staff/appointments/show.tsx`, `resources/js/pages/staff/dashboard.tsx`, `resources/js/components/booking/`, `resources/js/components/appointments/`, `resources/js/components/dashboard/`, `lang/id/dashboard.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [../08-assistant-calendar/ui.md](../08-assistant-calendar/ui.md) (panel walk-in di kalender, dashboard asisten), [../05-queue/ui.md](../05-queue/ui.md) (antrean, kartu "Antrean hari ini"), [../03-schedule-sessions/ui.md](../03-schedule-sessions/ui.md) (jadwal publik), [../../design/03-layout-navigation.md](../../design/03-layout-navigation.md), [../../design/05-ux-writing.md](../../design/05-ux-writing.md), [../../design/04-components/README.md](../../design/04-components/README.md) |

Nilai visual (warna, ukuran, radius, bayangan) hanya dari token di [../../design/02-design-tokens.md](../../design/02-design-tokens.md). Istilah komponen umum (badge status, sheet, dialog, tabel dan Data Table, pemilih tanggal) dimiliki `design/04-components/`; berkas ini hanya memuat pemakaiannya di domain pendaftaran.

## 1. Halaman

| Route (nama) | Berkas halaman | Pemakai |
|---|---|---|
| `home` (`/`) | tanpa halaman; `HomeController` mengalihkan | Tamu ke `login`, pengguna login ke `dashboard` |
| `dashboard` (`/dashboard`) | `patient/dashboard.tsx` (pasien), redirect ke `staff.dashboard` (petugas), atau halaman keterangan `dashboard` | Semua pengguna login |
| `patient.booking.create` (`/booking`) | `pages/patient/booking/create.tsx` | Pasien: daftar baru dan ubah jadwal (`?reschedule_appointment_id=`) |
| `patient.appointments.show` | `pages/patient/appointments/show.tsx` | Pasien: detail, batal atau tarik |
| `staff.dashboard` | `pages/staff/dashboard.tsx` (dokter, admin); `pages/staff/assistant-dashboard.tsx` untuk asisten murni (milik [08](../08-assistant-calendar/ui.md)) | Petugas |
| `staff.approvals.index` | `pages/staff/approvals/index.tsx` | Petugas: daftar persetujuan |
| `staff.appointments.show` | `pages/staff/appointments/show.tsx` | Petugas: detail, batal, ubah jadwal, pintasan |
| `staff.walk-in.create` | `pages/staff/walk-in/create.tsx` | Petugas bukan dokter murni: walk-in dan ubah jadwal petugas (`?reschedule_appointment_id=`) |

Halaman galat (403/404/419/500/503) dan keterangan nama route lain: [../../design/05-ux-writing.md](../../design/05-ux-writing.md). Detail pendaftaran tidak ada di menu sidebar; dicapai dari beranda pasien, baris antrean, dan daftar persetujuan.

## 2. Susunan

### 2.1 Pendaftaran pasien (`patient/booking/create`) dan walk-in (`staff/walk-in/create`)

Dua halaman memakai satu set komponen dalam dua varian (pasien dan petugas).

| Bagian | Pasien (online) | Petugas (walk-in) |
|---|---|---|
| Pilih pasien | Pemilih anggota keluarga dalam akunnya; bawaan pasien `self` | Cari pasien (nama, HP, No. RM, NIK), atau buat pasien: akun sementara, pasien tanpa akun, atau tambah ke akun keluarga |
| Dokter dan cabang | Semua dokter dan cabang yang punya sesi | Hanya praktik dalam lingkup petugas |
| Hasil | `pending_approval`, belum bernomor antrean | Langsung `registered` dengan nomor antrean |
| Kuota penuh | Alert "Kuota sesi ini sudah penuh. Silakan pilih sesi lain." tanpa daftar alternatif; pasien memilih sesi lain sendiri | Alert + daftar "sesi lain yang masih tersedia" (maksimal 5; dokter dan cabang sama) |
| Sheet sukses | Ringkasan miliknya saja | Ringkasan + daftar antrean sesi itu |
| Identitas pasien lain | Tidak pernah tampil | Tampil (petugas berwenang) |

**Desktop (>= 1024px):** header (h1 + kalimat konteks + tombol "Kembali" di kanan, `data-test="booking-back"`) di atas dua panel, kolom `1fr 380px`, jarak 16px.

- **Panel kiri "Pilih sesi":** strip tanggal, pemilih bulan, chip dokter, lalu kartu sesi.
- **Panel kanan "Detail pendaftaran":** menempel di bawah top bar saat digulir. Isi berurutan:
  1. pasien (pemilih keluarga atau pencarian);
  2. ringkasan pilihan baca-saja (dokter, cabang, tanggal lengkap + jam + zona);
  3. alert masalah (bila ada);
  4. checklist "Sebelum mendaftar";
  5. satu tombol utama penuh lebar.
- Header tombol "Kembali" membawa ke `/dashboard`.

**Ponsel dan tablet (< 1024px):** satu kolom berurutan: pilih pasien, chip dokter, strip tanggal, daftar kartu sesi, detail + alert + checklist. Tombol utama menempel di bawah layar (di atas bottom nav pasien) dengan ringkasan pilihan 12px di atasnya, mis. "Sel 10 Nov · 08.00–12.00 · drg. Rina". Alert masalah tampil tepat di bawah kartu sesi yang bermasalah. Sheet sukses tampil penuh layar dari bawah. Pada ponsel, pilih cabang (pola jadwal publik) tampil di panel kiri setelah pasien dipilih.

**Tombol utama dan alasan nonaktif.** Tombol nonaktif selama belum ada sesi terpilih, belum ada pasien, ada alert danger, atau (petugas) kotak "Identitas pasien sudah dicek" belum dicentang. Alasannya selalu terlihat sebagai teks bantuan di atas tombol (§4). Tidak ada tombol daftar tunggu.

**Mode ubah jadwal** (halaman sama, kedua varian): pasien dikunci (teks baca-saja "{nama} ({hubungan}) · {RM}"); dokter dan cabang terisi dari pendaftaran lama; kartu "Jadwal saat ini" tepat di bawah header; judul dan tombol kirim "Ubah jadwal". Varian pasien menampilkan alert info `reschedule-notice`; varian petugas menampilkan dialog konfirmasi sebelum memindahkan. Sheet sukses: lihat §3.

**Sukses.** Server mengirim flash `booking` (pasien) atau `walkInBooking` (petugas); halaman membuka `booking-summary-sheet` tanpa toast. Sisa kuota kartu terpilih ikut respons server (tidak menunggu polling). Saat sheet ditutup ("Daftar lagi", tombol tutup, atau Esc), sesi terpilih dikosongkan, pasien dan filter tetap, dan fokus kembali ke pemicu.

**Polling sisa kuota.** Kartu sesi terpilih diperbarui dari ringkasan sesi publik tiap 2 detik dengan indikator kesegaran dan live region sr-only "Sisa kuota sekarang N"; polling berhenti saat tab tersembunyi. Kartu lain diperbarui saat tanggal atau dokter berganti. Bila sisa menjadi 0 saat mengisi, kartu berubah "Penuh" dan tombol nonaktif dengan alasan yang sudah ada. Aturan polling umum: [../../02-architecture.md](../../02-architecture.md).

### 2.2 Beranda pasien (`patient/dashboard`)

Judul tab dan h1 "Beranda" (h1 hanya >= 1024px); sapaan "Halo, {nama}" (bukan h1); tombol utama "Daftar ke dokter" di header. Isi berurutan:

1. **Antrean hari ini** (milik [05](../05-queue/ui.md)): satu kartu per pendaftaran hari ini yang berstatus Terdaftar, Menunggu, Sedang Diperiksa, atau Terlambat; berisi nama pasien + badge, "Nomor Anda", "Sedang dilayani", dan indikator kesegaran. Nilai dari `polling.my-appointments.show`. Bila sesi punya jadwal mundur aktif, kartu menampilkan keterangan jadwal mundur untuk pasien di bawah "Sedang dilayani", tanpa alasan; teks dan komponennya dimiliki [../05-queue/ui.md](../05-queue/ui.md#3-komponen-domain).
2. **Pendaftaran mendatang:** seluruh pendaftaran mendatang semua anggota keluarga, urut tanggal, tanpa tautan "Lihat semua". Tiap baris satu tautan utuh ke detail pendaftaran (`data-test="upcoming-appointment-link-{id}"`): avatar inisial, nama pasien (selalu disebut), "dokter · cabang", tanggal lengkap + jam + zona, badge `status_label` (tanpa nomor referensi).
3. **Kontrol berikutnya** (milik [06](../06-clinical-records/ui.md)).

Keadaan kosong: lihat §5. Antrean tidak pernah menampilkan identitas pasien lain.

### 2.3 Detail pendaftaran pasien (`patient/appointments/show`)

- Title dan breadcrumb "Beranda › Pendaftaran {nomor referensi}". Desktop: h1 "Pendaftaran {nomor referensi}". Ponsel dan tablet: h1 top bar "Pendaftaran" + tombol Kembali ke Beranda, dan nomor referensi lengkap sebagai paragraf di badan halaman tepat di bawah judul (tidak dipotong).
- Header objek: badge `status_label`, nama pasien, angka kanan "Nomor antrean" (atau "—" saat menunggu persetujuan).
- Kartu info berurutan: Pasien, Dokter, Cabang, Jadwal (baris 1 tanggal lengkap, baris 2 rentang jam + zona cabang); grid 2 kolom >= 768px, 1 kolom di bawahnya; nilai 14px berwarna teks utama.
- Blok "Antrean hari ini" (kartu yang sama dengan beranda, termasuk keterangan jadwal mundur untuk pasien tanpa alasan bila sesi punya jadwal mundur aktif) bila sesi hari ini dan status bernomor aktif, di antara kartu info dan blok aksi.
- Alert (hanya bila ada isi): danger "Pendaftaran ditolak" + alasan; info "Pendaftaran dibatalkan" + alasan; info "Permintaan ubah jadwal menunggu persetujuan" bila ada pengganti menunggu.
- Blok aksi di antara kartu info dan "Riwayat status" (§3.3).
- "Riwayat status": daftar berurutan dari server; tiap baris badge status tujuan + alasan bila ada + waktu dengan zona cabang (mis. "9 Nov 2026, 10.15 WIB"). Tanpa nama pelaku.
- Ponsel (< 768px): aksi dalam bar yang menempel di atas bottom nav, tombol penuh lebar; teks batas pembatalan tidak menempel.

### 2.4 Detail pendaftaran petugas (`staff/appointments/show`)

- Breadcrumb "Beranda › Pendaftaran" (Beranda menuju `staff.dashboard`). Judul seperti sisi pasien (nomor referensi di badan halaman pada < 1024px).
- Kartu info berurutan: Pasien (nama + baris "No. RM …"), Dokter, Cabang, Sesi (tanggal lengkap + rentang jam + zona), Sumber; kartu Sumber melebar dua kolom >= 768px. Nama pasien menjadi tautan "Buka halaman pasien {nama}" bila `patient_url` ada.
- Alert danger/info untuk alasan penolakan atau pembatalan; alert info "Ada permintaan ubah jadwal yang menunggu persetujuan" dengan isi "Ubah jadwal ditahan sampai permintaan itu disetujui atau ditolak." bila `has_pending_reschedule`.
- Riwayat status seperti sisi pasien, tanpa nama pelaku.
- Blok aksi (tidak menempel; penuh lebar < 768px) setelah kartu info: "Buka pemeriksaan" (tombol utama dan satu-satunya yang utama; hanya bila `visit_url` ada), "Ubah jadwal" (outline; hanya bila `can_reschedule`, hak dari server termasuk pasien Menunggu pada sesi yang sudah lewat, D-697), "Tandai Tidak Hadir" (outline merah; hanya bila `can_mark_no_show`, yaitu pasien tersisa setelah sesi lewat; dialog yang sama dengan layar Antrean dengan kalimat akibat dari server, D-699), "Batalkan pendaftaran" (outline merah; hanya bila `can_cancel`, tidak untuk pasien tersisa, D-696).

### 2.5 Persetujuan (`staff/approvals/index`)

- Judul, title, dan h1 "Persetujuan pendaftaran".
- Bar atas: kolom cari otomatis `q` (label sr-only "Cari", placeholder "Cari nama pasien atau No. RM"), filter dokter ("Semua dokter"), cabang ("Semua cabang"), tanggal (pilihan cepat Hari ini/Besok + kalender; kosong = semua tanggal), "Reset" bila cari atau filter aktif. Baris atas Data Table memuat "Baris per halaman" dan ringkasan pilihan; baris bawah memuat paginasi ("Halaman daftar persetujuan"; 10 per halaman bawaan; pilihan 10/20/25/30/40/50). Komponen Data Table: [../../design/04-components/README.md](../../design/04-components/README.md).
- Dua tabel berkolom sama: grup prioritas "Sesi hari ini/berjalan" (alert warning "Sesi hari ini/berjalan" + "{n} pendaftaran menunggu untuk sesi hari ini atau yang sedang berjalan. Setujui atau tolak sebelum sesi berakhir.") lalu "Sesi lainnya". Tanpa teks jumlah "{n} pendaftaran".
- Kolom: Pasien (nama + No. RM), Sumber, Sesi (tanggal · jam zona cabang; baris 2 "{dokter} · {cabang}"), Diajukan (`d MMM yyyy, HH.mm` + zona cabang), Status (badge `status_label` warning), Aksi ("Setujui", `aria-label` "Setujui pendaftaran {nama}"). Kolom yang dapat diurutkan: Pasien, Sesi, Diajukan (urut di server); prioritas selalu lebih dulu. Ponsel: satu "Urutkan menurut".
- Klik baris membuka **sheet detail** (§3.2); kotak pilih tidak membuka sheet. Kotak pilih ("Pilih {nama pasien}") di kanan; ringkasan pilihan gabungan kedua tabel "n dari m baris dipilih".
- Aksi massal: bilah "{n} dipilih" + tombol utama "Setujui yang dipilih" di atas kedua tabel (hanya bila ada baris terpilih) → dialog "Setujui {n} pendaftaran?" ("Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan."; tombol Kembali / Setujui). Hasil berupa toast; pilihan di-reset dan fokus kembali ke wadah daftar. Label bilah (aksesibilitas): "Aksi untuk baris yang dipilih".
- Pendaftaran pengganti yang asalnya sudah Dibatalkan atau Tidak Hadir diberi catatan "pendaftaran asal sudah berakhir" (teks dari server) di baris dan sheet.

### 2.6 Walk-in: pemilihan identitas (`staff/walk-in/create`)

Kolom pasien di panel kanan menawarkan: cari pasien (seluruh klinik), "Buat akun sementara", "Pasien tanpa akun", "Tambah ke akun keluarga".

- Dua tombol "Cari" berbeda: "Cari pasien" (mencari pasien yang sudah ada, tombol cari manual) dan "Cari akun keluarga" (placeholder "Nama atau nomor HP pemilik akun", tombol "Cari akun", mencari akun pemilik untuk mode keluarga). Pencarian otomatis di tabel daftar lain tidak berhubungan dengan dua tombol ini.
- Hasil pencarian pasien ber-`aria-label` "Hasil pencarian pasien"; hasil akun "Hasil pencarian akun". Tiap baris menampilkan nama, No. RM, HP, dan "Tanpa akun" atau "Akun {nama pemilik} ({hubungan})". Nomor HP pada pemilih akun ditampilkan berkelompok dalam format lokal.
- Isian pasien baru: "Nama lengkap", "Nomor HP" (kecuali anggota keluarga), serta "NIK (opsional)" dan "Tanggal lahir (opsional)" untuk "Pasien tanpa akun" dan "Tambah ke akun keluarga". "Tanggal lahir (opsional)" adalah isian tanggal berkalender `DateField` ([design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §9) dengan pilihan bulan dan tahun dari 1900 sampai tahun berjalan, "hari ini" menurut zona klinik, dan "Hapus tanggal" untuk mengosongkannya; tanpa batas di browser. Aturan isian di [backend.md §2](backend.md#2-formrequest); aturan identitas milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
- Bila data pasien baru mirip pasien lain, "Daftarkan pasien" membuka dialog "Kemungkinan pasien yang sama" ([../01-auth-account/ui.md §5](../01-auth-account/ui.md#5-keadaan)).
- Kotak wajib "Identitas pasien sudah dicek".

### 2.7 Dashboard petugas (`staff/dashboard`)

h1, judul tab, dan breadcrumb "Dashboard". Susunan berurutan:

1. **Pengingat** bila N > 0: alert warning berjudul "{N} pendaftaran menunggu untuk sesi hari ini" dengan tombol outline "Tinjau" (ke daftar persetujuan; penuh lebar di ponsel). N = 0: tanpa alert dan tanpa placeholder.
1a. **Perlu ditangani, jenis sesi berpasien** (PK-26, D-529, D-693) tepat di bawah Pengingat dan sebelum kartu angka; hanya bagi pemegang `schedules.manage`, dan hanya bila ada baris (tanpa baris: tanpa alert dan tanpa placeholder). `Alert` `warning` berjudul "Perlu ditangani" (data-test `dashboard-needs-attention`), subjudul kecil "Sesi berpasien terdampak perubahan jadwal", lalu satu baris `ul/li` per sesi: kalimat tanpa nama pasien "{tanggal lengkap} · {jam–jam zona} · {dokter} · {cabang} · {n} pendaftaran · {alasan}" (contoh: "Rabu, 12 November 2036 · 09.00–10.00 WIB · drg. Sari · Padang · 2 pendaftaran · Jadwal rutin diubah"; alasan = label `attention_reason`: "Jadwal rutin diubah", "Jadwal rutin dinonaktifkan", "Dokter tidak praktik pada tanggal ini", "Di luar jam buka cabang"; n = hanya pendaftaran pemakai kuota) dan tombol outline "Lihat sesi" (penuh lebar di ponsel, seperti "Tinjau") ke halaman Sesi dengan saringan `date`, `doctor_id`, `branch_id` sesi itu (`staff.sessions.index`). Paling banyak lima baris, urut mulai sesi lalu id; bila lebih, kalimat "{n} lainnya tampil setelah baris di atas ditangani." Sesi keluar dari kartu hanya bila tidak lagi punya pendaftaran pemakai kuota, sesinya Dibatalkan, hari sesinya berakhir ([D-635](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan)), atau penanda `attention_reason`-nya dikosongkan karena petugas menggeser sesinya atau penyebabnya dibatalkan (D-670; [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-pola-jadwal-mingguan)). Komponen: `components/dashboard/needs-attention-card.tsx` memakai `needs-attention-session-list.tsx` (daftar yang sama dipakai panel kalender), teks di `needs-attention-text.ts`. Kunci props `needsAttention.sessions` {`rows`, `total`}; kunci `needsAttention.sessions` tidak ada bila pengguna tanpa `schedules.manage` (kunci `needsAttention` sendiri ada selama pengguna memegang `schedules.manage` atau `queue.manage`, dan tidak ada bila tidak memegang keduanya). 

1b. **Perlu ditangani, jenis pasien tersisa setelah sesi lewat** (PK-38, D-698, D-699): bagian kedua di `Alert` yang sama (kartu tampil bila salah satu jenis punya isi), hanya bagi pengguna yang boleh menjalankan antrean praktik itu (`queue.manage`; di kalender asisten kartu seluruhnya hanya bagi pemegang `schedules.manage`, spec §4.13 butir 6), subjudul kecil "Pasien yang tersisa setelah sesi lewat" (jenis sesi tetap "Sesi berpasien terdampak perubahan jadwal"). Satu `li` per pasien: nama (14 px, `font-medium`, membungkus bila panjang), "No. {n}" (`tabular-nums`), `Badge` status (nada status pendaftaran), lalu baris "{tanggal lengkap} · {jam–jam zona} · {dokter} · {cabang}". Aksi: "Pindah jadwal" (tombol outline berupa tautan ke halaman ubah jadwal petugas; hanya bila `can_reschedule`, jadi tidak untuk dokter murni) dan "Tandai Tidak Hadir" (outline merah, sesudah Pindah jadwal), dua-duanya penuh lebar di ponsel. Dua tombol sejajar di kanan teks hanya di ≥1280 px; di bawah itu (termasuk 768 px) teks memakai lebar penuh dan tombol berderet di bawahnya, supaya nama dan baris meta tidak terjepit; jarak teks ke tombol 8 px di semua lebar. "Tandai Tidak Hadir" membuka dialog konfirmasi dengan teks "Tempat pasien di kuota sesi langsung dibuka kembali. {no_show_notice}" (kalimat kedua dari server: "Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir."). Paling banyak lima baris urut mulai sesi, urutan antrean, lalu id; bila lebih, "{n} lainnya tampil setelah baris di atas ditangani." Kunci props `needsAttention.appointments` {`rows`, `total`, `no_show_notice`}, tidak ada bila pengguna tanpa `queue.manage`; tanpa prop atau entri muat-ulang baru. Komponen: `needs-attention-appointment-list.tsx` (dipakai kartu dan panel kalender), dialog dimiliki kartu atau panel lewat `use-no-show-dialog.tsx` agar fokus kembali ke pemicu, atau ke tujuan yang masih ada bila barisnya hilang: kartu dashboard ke wadah kartu, dan bila baris terakhir sudah hilang sehingga kartu kosong (dialog tetap terpasang tanpa tampilan) ke wadah isi halaman (`data-test` `dashboard-content`, `tabIndex=-1`, pola `staff/appointments/show.tsx`); panel kalender ke badan panel.
2. **Kartu angka** (4 kolom >= 768px, 2 x 2 di ponsel): "Menunggu persetujuan", "Terdaftar hari ini", "Sedang menunggu", "Selesai hari ini". Definisi: [spec.md §4.13](spec.md#413-dashboard-petugas). Angka 24px/700 `tabular-nums`, label 14px abu pada kartu `bg-muted` bersudut besar.
3. **Sesi hari ini** (hanya bila punya `queue.manage`): baris per sesi: dokter, cabang, jam zona, "Terisi x/y", "Dilayani {nomor atau —}", badge `state_label`, penanda "Sedang berjalan", dan tombol outline "Buka antrean" (`queue_url`). Tombol utama tunggal "Buka antrean" + panah di header (sejajar h1 >= 1024px) menuju sesi `nextQueueSessionId`. Kosong: "Tidak ada sesi hari ini." + tautan "Lihat jadwal" (hanya bila punya `schedules.manage`).
4. **Dokter dan cabang yang Anda tangani:** baris avatar inisial + nama (16/600) + chip cabang. Kosong: "Belum ada dokter atau cabang yang Anda tangani."

**Kartu pengingat “perlu ditangani”: jenis sesi berpasien (butir 1a) dan jenis pasien tersisa (butir 1b).** Memuat dua jenis isi ([spec.md §4.13.6](spec.md#413-dashboard-petugas)): sesi berpasien yang tidak disentuh perubahan jadwal atau jam buka (aturan sesi di [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-pola-jadwal-mingguan)), dan pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat (aturan perilaku di [Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat)). Mengikuti pola Pengingat di butir 1, dan tampil hanya bila ada isi yang perlu ditangani. Sesi berpasien keluar dari kartu dengan sendirinya bila tidak lagi punya pendaftaran yang memakai kuota, tanggalnya sudah lewat, atau penandanya dikosongkan setelah sesinya digeser atau penyebabnya dibatalkan, dan kartu tidak punya tombol tandai selesai. Pasien yang tersisa setelah sesi lewat hanya punya dua aksi, “Tandai Tidak Hadir” dan “Pindah jadwal”, tanpa Panggil dan tanpa Selesai (Pindah jadwal juga untuk pasien Menunggu; aksi hanya tampil bila pengguna memegang haknya, dan tidak untuk dokter murni); alasan dan pemberitahuan pada Pindah jadwal mengikuti [spec.md §4.7](spec.md#47-ubah-jadwal) dan [§4.10](spec.md#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu), dan barisnya keluar dari kartu setelah pasien ditandai Tidak Hadir atau dipindah. Kartu yang sama juga tampil di kalender asisten bagi pemegang `schedules.manage` ([../08-assistant-calendar/ui.md](../08-assistant-calendar/ui.md)). Teks, letak, isi baris, dan tujuan tautan tertulis di butir 1a dan 1b.

Tanpa polling. Asisten murni tidak melihat halaman ini; ia diarahkan ke kalender ([../08-assistant-calendar/ui.md](../08-assistant-calendar/ui.md)).

### 2.8 Halaman keterangan `dashboard`

Untuk akun yang belum bisa memakai aplikasi (Admin tanpa cabang, tanpa role, tanpa izin halaman). Lembar rata tengah: judul + satu kalimat dari server (`lang/id/dashboard.php`) dan satu tautan outline "Pengaturan akun" (tanpa tombol utama).

| `reason` | Judul | Kalimat |
|---|---|---|
| `no_branch` | Belum ada cabang | Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin. |
| `no_role` | Belum ada peran | Akun Anda belum memiliki peran. Hubungi Superadmin. |
| `no_access` | Belum ada akses | Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin. |

## 3. Komponen domain

Berkas di `resources/js/components/` (nama komponen umum di `design/04-components/`).

### 3.1 Komponen booking (`components/booking/`)

| Komponen | Isi dan aturan |
|---|---|
| `date-strip` | Strip kartu tanggal 64x76px. Kartu: nama hari, angka tanggal, keterangan ("N sisa", "Penuh", "Tidak ada sesi"). Terpilih berlatar `--primary` teks putih; hari ini bertitik pink kecil dengan `aria-label` "Hari ini"; tanggal tanpa sesi tidak dapat dipilih (`aria-disabled`). Panah "Pekan sebelumnya" dan berikutnya menggeser 7 hari; pemilih "Bulan" untuk loncat. Rentang: hari ini sampai batas horizon; di batas, panah nonaktif dan teks bantuan "Pendaftaran paling jauh {N} bulan ke depan" dengan {N} = `bookingWindow.horizon_months`. Deretan kartu adalah `radiogroup` dengan label tersembunyi "Pilih tanggal"; panah kiri/kanan berpindah tanggal. Ponsel: bergulir horizontal (sekitar 4,5 kartu terlihat sebagai petunjuk). |
| `doctor-chip` | Pill 44px: avatar inisial, "drg. Nama", "Cabang · x sisa". Grup `radiogroup` berlabel "Pilih dokter"; satu dokter terpilih otomatis. Terpilih: latar `--primary-soft` + border `--primary`. |
| `session-card` / `live-session-card` | Baris 1: label sesi + jam; baris 2: cabang; kanan: "N dari M" + "sisa kuota". Dengan prop `showDelay` (dipasang di `live-session-card` dan di pemilih sesi halaman pendaftaran pasien, tidak di walk-in petugas), sesi yang punya jadwal mundur aktif menampilkan kalimat jadwal mundur untuk pasien di kolom kiri kartu, tanpa alasan ([../05-queue/ui.md §4](../05-queue/ui.md#4-teks-ui-khusus-domain)). Keadaan: tersedia (dapat dipilih); terpilih; "Tinggal 1" (teks peringatan, tetap dapat dipilih); Penuh (badge, tidak dapat dipilih, tetap dapat difokus dan dibaca, `aria-disabled`); ditutup, dibatalkan, selesai (badge menurut `SessionState`); "sudah terdaftar" (border putus-putus danger + teks "{nama} sudah terdaftar di sesi ini", tidak dapat dipilih); "Sedang berjalan" (badge brand; tetap dapat dipilih selama sesi `open` dan belum selesai). |
| `session-picker` | Daftar kartu sesi per pilihan. |
| `booking-checklist` | "Sebelum mendaftar". Baris: "Pasien: {nama}" (ikon sukses bila terpilih); varian pasien: "Pendaftaran perlu disetujui petugas. Nomor antrean diberikan setelah disetujui"; semua varian: "Pembatalan paling lambat {N} menit sebelum sesi dimulai"; varian petugas: kotak wajib "Identitas pasien sudah dicek" (tanpa baris persetujuan). |
| `booking-summary-sheet` | Sheet samping (§3.4). |
| `walk-in-patient-field` | Pemilihan identitas pasien varian petugas (§2.6); varian `locked` untuk mode ubah jadwal. |
| `reschedule-current-card` | Kartu "Jadwal saat ini": Pasien, Dokter, Cabang, Jadwal (tanggal lengkap + jam + zona), "No. referensi"; baca-saja. |
| `reschedule-notice` | Alert info varian pasien: judul "Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas. Bila ditolak, jadwal lama tidak berubah."; isi "Aturan sementara: ubah jadwal paling lambat {N} menit sebelum sesi lama dimulai, yaitu {tanggal lengkap · jam zona}." |
| `reschedule-confirm-dialog` | Dialog petugas "Pindahkan {nama pasien} ke {tujuan}?" dengan kalimat akibat "Jadwal lama {nomor} langsung dibatalkan dan pasien mendapat nomor antrean baru."; kolom "Alasan pindah jadwal" (`Textarea`, wajib, maksimal 255; tombol "Ubah jadwal" nonaktif selama alasan kosong; D-434, D-634); dialog tetap terbuka selama kirim; fokus awal pada "Kembali"; galat 422 `reason` tampil di bawah kolom di dalam dialog dan fokus pindah ke kolom itu (galat yang sudah ada saat dialog dibuka tidak mengubah fokus awal "Kembali"; design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis), galat lain tampil di alert panel setelah dialog ditutup. Dialog memuat fieldset "Pesan WhatsApp ke pasien" (Kirim / Jangan kirim, penerima) dan petunjuk WhatsApp di bawah kolom Alasan bila Kirim (D-845, D-847; [../09-notifications/ui.md](../09-notifications/ui.md) §3.3); galat `whatsapp_*` tampil sebagai Alert danger di dalam dialog yang tetap terbuka (`data-test="reschedule-whatsapp-error"`). |

### 3.2 Komponen persetujuan (`components/appointments/approval-*`)

- **Sheet detail persetujuan:** judul nama pasien; deskripsi "{nomor referensi} · Diajukan {tanggal jam zona}" + badge status; tautan "Lihat detail" (`data-test="approval-sheet-detail-link"`) di header menuju detail petugas; bagian "Sisa kuota", riwayat ("Belum ada riwayat." bila kosong); footer tombol "Setujui". "Setujui" nonaktif (baris dan sheet) bila sesi bukan `open` atau sudah selesai, dengan teks bantu "Sesi sudah ditutup atau selesai. Pendaftaran ini hanya …" (teks lengkap dari komponen). Untuk pengganti yang asalnya sudah berakhir: "Permintaan ubah jadwal ini tetap menunggu keputusan Anda. Kuota sesi ini masih terpakai sampai Anda menyetujui atau menolaknya."
- **Dialog tolak** (`reject-dialog`): judul "Tolak pendaftaran {nama}?"; deskripsi "Pasien akan menerima notifikasi beserta alasannya."; isian "Alasan penolakan" (Input maks 255, galat di bawah isian dengan fokus, galat lain alert danger); petunjuk WhatsApp di bawah isian bila Kirim (D-845); fieldset "Pesan WhatsApp ke pasien" di bawah isian (D-847, [../09-notifications/ui.md](../09-notifications/ui.md) §3.3); tombol "Kembali".
- **Setujui satu pendaftaran** (baris dan sheet): membuka dialog `WhatsappSendDialog` "Setujui pendaftaran {nama}?" dengan kalimat "Pasien mendapat nomor antrean di sesi ini.", pilihan kirim, dan tombol "Kembali" (fokus awal) / "Setujui" (D-847). Galat `whatsapp_*` tampil di dalam dialog; galat lain menutup dialog dan tampil di alert sheet seperti sebelumnya.
- Aksi massal: `selected-appointments-bar` dan `selected-appointments-dialog` (§2.5).

### 3.3 Komponen detail pendaftaran (`components/appointments/`)

- `appointment-actions` (pasien): tombol outline bertuliskan merah "Batalkan pendaftaran" (status `registered`) atau "Tarik pendaftaran" (`pending_approval`) bila `can_cancel` (tinggi 44px ponsel, 40px lain); tombol utama "Ubah jadwal" (tautan ke `patient.booking.create?reschedule_appointment_id=`) sebelum tombol batal bila `registered` dan `can_reschedule` (tidak tampil bila ada pengganti menunggu). Bila `cancellation_cutoff_passed`: tombol batal diganti paragraf 14px abu (bukan alert) "Batas pembatalan sudah lewat ({N} menit sebelum sesi). Hubungi petugas."
- `cancel-appointment-dialog` (pasien): judul "Batalkan pendaftaran {nama}?" dengan kalimat "Kuota sesi akan dibuka untuk pasien lain."; atau "Tarik pendaftaran {nama}?" dengan "Permintaan pendaftaran ini tidak akan diproses petugas."; tombol "Kembali" + tombol sesuai aksi. Galat 422 (`appointment_session_id`/`status`) tampil sebagai alert danger (`data-test="cancel-error"`) di dalam dialog; dialog tetap terbuka; tanpa toast ganda. Sukses: dialog menutup, toast dari server ("Pendaftaran {nama} ditarik." atau "dibatalkan.").
- `staff-appointment-actions` dan `staff-cancel-appointment-dialog`: lihat §2.4. Dialog petugas: judul "Batalkan pendaftaran {nama pasien}?"; deskripsi "Pemilik akun pasien akan menerima notifikasi beserta alasannya."; isian wajib "Alasan pembatalan" dengan teks bantu (`aria-describedby`) "Jangan menulis NIK, alamat, atau data medis."; tombol "Kembali" dan "Batalkan pendaftaran". Aturan yang diputuskan: kolom Alasan (batal, tolak, dan pindah jadwal oleh petugas) memuat petunjuk "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." (teks persis milik [../09-notifications/ui.md](../09-notifications/ui.md)). Petunjuk itu tampil sebagai teks bantu kedua setelah petunjuk privasi, hanya bila Kirim terpilih dan ada nomor tujuan (D-845); fieldset pilihan kirim ada di dialog yang sama (D-847, [../09-notifications/ui.md](../09-notifications/ui.md) §3.3).
- `appointment-info-cards`, `staff-appointment-info-cards`, `appointment-detail-header`, `staff-appointment-detail-header`, `appointment-notices`, `staff-appointment-notices`, `appointment-status-history`: bagian detail (§2.3, §2.4).
- `upcoming-appointment-list`, `queue-today-card`: beranda (§2.2).
- `remaining-capacity`: indikator sisa kuota dengan live region.

### 3.4 Sheet sukses (`booking-summary-sheet`)

| Bagian | Pasien | Petugas |
|---|---|---|
| Judul | "Pendaftaran terkirim" | "Pasien terdaftar" |
| Subjudul | "Menunggu persetujuan petugas · dikirim {jam}" | "Didaftarkan oleh {nama} · {jam}" |
| Kartu tanggal | Kotak `--primary` berisi bulan singkat + tanggal, dan "Selasa, 10 November 2026 · 08.00–12.00 WIB" | Sama |
| Rincian | Pasien, Dokter, Cabang, "No. referensi" | Sama + "No. RM" |
| Status | Badge Menunggu Persetujuan + "Nomor antrean diberikan setelah disetujui. Kami kabari lewat notifikasi di aplikasi." | Badge Terdaftar + Nomor antrean (24px/700) |
| Daftar sesi | Tidak ada | "Antrean sesi ini": nomor, nama, status; baris baru berlatar `--primary-soft` dengan badge "Baru" (isian pink muda bertuliskan teks gelap) |
| Tombol | "Daftar lagi" (outline). Mode ubah jadwal: judul "Permintaan ubah jadwal terkirim"; tombol utama "Lihat pendaftaran" menuju detail pendaftaran lama menggantikan "Daftar lagi" | "Daftarkan pasien lain" (outline) dan "Selesai" (utama). Mode ubah jadwal: judul "Jadwal dipindahkan", subjudul "Dipindahkan oleh {nama} · {jam}" |

Tombol "Daftar lagi", tombol tutup, dan Esc sama-sama menutup sheet. Tidak ada toast saat sheet terbuka.

## 4. Teks UI khusus domain

Teks baku umum (tombol, format tanggal, galat teknis, nada bahasa) ada di [../../design/05-ux-writing.md](../../design/05-ux-writing.md). Teks yang khusus domain ini (persis seperti di komponen):

### 4.1 Halaman pendaftaran dan walk-in

| Tempat | Teks |
|---|---|
| Judul pasien | "Daftar ke dokter"; mode ubah jadwal "Ubah jadwal" |
| Kalimat konteks pasien | "Pilih pasien, dokter, dan sesi. Pendaftaran dikirim ke petugas untuk disetujui." ; ubah jadwal "Pilih sesi baru untuk {nama}. Permintaan dikirim ke petugas untuk disetujui." |
| Judul petugas | "Daftar walk-in"; mode ubah jadwal "Ubah jadwal" |
| Kalimat konteks petugas | "Cari atau buat pasien, lalu pilih dokter dan sesi. Pasien langsung terdaftar dan mendapat nomor antrean." ; ubah jadwal "Pilih sesi baru untuk {nama}. Jadwal lama langsung dibatalkan setelah dipindahkan." |
| Panel | "Pilih sesi" (kiri), "Detail pendaftaran" (kanan) |
| Tombol utama | "Daftar" (pasien), "Daftarkan pasien" (petugas), "Ubah jadwal" (mode ubah jadwal, kedua varian) |
| Alasan tombol nonaktif (pasien) | Berurutan: "Pilih pasien dulu", "Pilih sesi dulu", "Pilih sesi lain atau ganti pasien dulu" (juga untuk sesi terpilih yang tidak dapat didaftar) |
| Alasan tombol nonaktif (petugas) | "Pilih pasien dulu", "Lengkapi data pasien baru dulu", "Pilih sesi dulu", "Pilih sesi lain atau ganti pasien dulu", `Centang "Identitas pasien sudah dicek" dulu` |
| Pilihan pasien | `Siti Aminah (Diri sendiri) · RM-2026-00012`; placeholder "Pilih pasien dulu" |
| Ringkasan sesi | "Selasa, 10 November 2026 · 08.00–12.00 WIB"; kosong "—" |
| Alert sesi tutup | "Sesi ini sudah ditutup" |
| Alert kuota tinggal 1 (peringatan, tidak memblokir) | "Kuota tinggal 1. Segera kirim pendaftaran." |
| Alert galat server (422) | Pesan server apa adanya sebagai judul alert danger (kunci `patient_id` atau `appointment_session_id`); kuota penuh: "Kuota sesi ini sudah penuh. Silakan pilih sesi lain." |
| Alert pasien sudah terdaftar | "{nama} sudah terdaftar di sesi ini ({status})" |
| Alert jam beririsan dengan pendaftaran aktif lain pasien ([spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)) | Pesan penolakan dari server, tampil apa adanya. Halaman pendaftaran pasien dan halaman walk-in menampilkannya di alert galat `patient_id` yang sudah ada; kalender asisten (alert `move-error` di dialog Pindahkan), sheet persetujuan, dan dialog pulihkan antrean (alert `restore-error`) menampilkan pesan server lewat penanganan galat masing-masing. Kelima tempat sudah dicek di layar 390, 768, dan 1440 px: pesan server tampil persis, tanpa toast, dan pendaftaran tidak berubah. Pasien: "{nama} sudah punya pendaftaran lain di jam yang sama: {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}. Pilih sesi lain." Petugas: sama dengan "{nomor referensi}, " setelah titik dua (teks dan contoh: [spec.md §4.3.7](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)). Tidak ada perubahan tampilan. |
| Alert alternatif (petugas) | Judul "Sesi lain yang masih tersedia": maksimal 5 tombol sesi (tanggal + jam + sisa); klik tombol langsung memilih sesi itu dan menutup alert. Kosong: "Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain." |
| Gagal jaringan atau server | Toast galat tetap tampil: "Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi."; isian tetap, tombol aktif lagi |
| Pasien terkunci (ubah jadwal) | `data-test="booking-patient-locked"`: "{nama} ({hubungan}) · {RM}" |
| Bantuan batas horizon | "Pendaftaran paling jauh {N} bulan ke depan" (N dari konfigurasi) |

### 4.2 Label tersembunyi deretan tanggal pendaftaran

Deretan kartu tanggal di halaman pendaftaran pasien dan walk-in adalah `radiogroup` dengan `aria-label` tersembunyi **"Pilih tanggal"** (`components/booking/date-strip.tsx`). Frasa "Pilih tanggal" **hanya dilarang untuk tombol filter tanggal di halaman daftar**; larangan itu tidak berlaku untuk label tersembunyi ini. Aturan filter tanggal di daftar: [../../design/05-ux-writing.md](../../design/05-ux-writing.md).

### 4.3 Kolom Alasan dan pemberitahuan WhatsApp

Alasan yang diisi petugas pada tolak, batal, dan pindah jadwal ikut dikirim ke WhatsApp pasien (aturan di [spec.md §4.10](spec.md#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu)). Petunjuk di kolom Alasan yang diputuskan: "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." Teks yang tampil sekarang pada dialog batal petugas: "Jangan menulis NIK, alamat, atau data medis." (§3.3). Teks persis dan pop-up konfirmasi "Kirim" milik [../09-notifications/ui.md](../09-notifications/ui.md).

### 4.4 Detail dan dashboard

| Tempat | Teks |
|---|---|
| Beranda kosong | "Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan nomor antrean." |
| Beranda | "Halo, {nama}", "Pendaftaran mendatang", "Antrean hari ini", "Nomor Anda", "Sedang dilayani" |
| Kartu Antrean hari ini dan kartu sesi (jadwal publik dan halaman mendaftar pasien) bila ada jadwal mundur | Kalimat baku untuk pasien, tanpa alasan; teks dan pemiliknya: [../05-queue/ui.md §4](../05-queue/ui.md#4-teks-ui-khusus-domain). |
| Riwayat | "Riwayat status"; kosong "Belum ada riwayat status." |
| Alert detail | "Pendaftaran ditolak", "Pendaftaran dibatalkan", "Permintaan ubah jadwal menunggu persetujuan" (pasien) / "Ada permintaan ubah jadwal yang menunggu persetujuan" (petugas) |
| Dashboard | "Dashboard"; kartu "Menunggu persetujuan", "Terdaftar hari ini", "Sedang menunggu", "Selesai hari ini"; "Sesi hari ini"; "Buka antrean"; "Tinjau"; "Lihat jadwal" |
| Persetujuan kosong | "Tidak ada pendaftaran yang menunggu persetujuan."; tanpa hasil pencarian: "Tidak ada pendaftaran yang cocok. Periksa kata kunci." |
| Pencarian pasien walk-in | Kosong: "Pasien tidak ditemukan. Periksa ejaan atau daftarkan sebagai pasien baru."; galat: "Gagal mencari pasien. Periksa koneksi lalu coba lagi."; akun kosong: "Akun tidak ditemukan." |

Pesan galat dan teks toast dari server (`lang/id/appointments.php`): [backend.md §7](backend.md#7-kode-galat--pesan).

## 5. Keadaan (memuat/kosong/galat)

| Halaman | Memuat | Kosong | Galat |
|---|---|---|---|
| Pendaftaran pasien dan walk-in | Daftar sesi dari props (reload parsial Inertia saat tanggal atau dokter berganti); tombol nonaktif dengan alasan | Tanggal tanpa sesi: kartu "Tidak ada sesi", tidak dapat dipilih; daftar sesi kosong menurut jadwal publik | Alert danger di tempat yang bermasalah dengan jalan keluar (pilih sesi lain, ganti pasien); galat jaringan lewat toast tetap |
| Beranda pasien | Dirender server; kartu antrean ter-poll dengan indikator kesegaran (bila data basi, ditulis basi) | §4.4 | Halaman galat umum |
| Detail pendaftaran | Dirender server; antrean ter-poll bila hari ini | Riwayat kosong §4.4 | Galat 422 aksi tampil sebagai alert di dalam dialog |
| Persetujuan | Data Table dari server | §4.4 | Galat validasi filter (kolom urut tidak sah) sebagai galat validasi; dokter atau cabang di luar lingkup = 404 |
| Dashboard petugas | Dirender server, tanpa polling | Tanpa sesi, tanpa dokter: §2.7 | Admin tanpa cabang diarahkan ke halaman keterangan (§2.8) |

Polling tidak memindah fokus atau scroll.

## 6. Responsif (390/768/1440)

| Lebar | Perilaku |
|---|---|
| 390 px (ponsel) | Pendaftaran satu kolom dengan tombol utama menempel di atas bottom nav (pasien) dan ringkasan pilihan 12px di atasnya; strip tanggal bergulir horizontal; sheet sukses penuh layar dari bawah; target sentuh >= 44px; tabel persetujuan menjadi daftar dua baris dengan kotak pilih di kanan dan satu "Urutkan menurut"; bar aksi detail pendaftaran menempel di atas bottom nav; kartu dashboard 2 x 2; tidak ada scroll horizontal halaman |
| 768 px (tablet) | Satu kolom pendaftaran (dua panel mulai 1024px); kartu info detail 2 kolom; kartu dashboard 4 kolom; tabel tetap bergaris |
| 1440 px (desktop) | Dua panel pendaftaran `1fr 380px`, panel kanan menempel; h1 tampil; tombol "Kembali" di kanan header; tombol utama dashboard sejajar h1 |

Pemeriksaan kontras, fokus keyboard, dan lebar uji: [../../design/06-accessibility.md](../../design/06-accessibility.md); test: [tests.md §2.2](tests.md#22-tampilan-dan-aksesibilitas).
