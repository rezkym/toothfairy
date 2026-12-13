# 09 — Hal terbuka dan pekerjaan kode terpisah

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang belum diputuskan user (OQ), usulan apa yang menunggu persetujuan, dan pekerjaan kode apa yang sudah diputuskan tetapi belum dikerjakan. |
| Sumber kebenaran | `project_doc/10-decision-log.md` lama (commit `52c8d6b`) §2 dan §4 (OQ lama), keputusan user D-413 sampai D-548 (OQ baru dan pekerjaan kode), kesepakatan per topik yang disetujui user, kode di `52c8d6b` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md), [08-roadmap-status.md](08-roadmap-status.md), [01-product.md](01-product.md), [04-security-privacy.md](04-security-privacy.md), [06-testing.md](06-testing.md), [07-environments.md](07-environments.md) |

## Cara memakai

- OQ terbuka tidak boleh diisi dengan tebakan. Bila sebuah pekerjaan membutuhkan jawabannya, tanyakan ke user.
- Setiap OQ punya anchor `oq-NNN` dan satu dokumen pemilik. Dokumen lain hanya menautkan ke sini dan tidak menyalin isinya.
- Rumusan "opsi" dan "rekomendasi" hanya ada bila bahan sumber merumuskannya; bila tidak ada, OQ ditulis tanpa opsi.
- Nomor berikutnya: **D-559**, **DL-61**, **OQ-163**.
- Cara menambah OQ: pakai nomor berikutnya (**OQ-163**), buat anchor bernama `oq-163` (elemen `a` dengan atribut `id`), tulis pertanyaan, dokumen pemilik, dan batas waktu bila ada. Satu OQ untuk satu pertanyaan.
- OQ yang sudah dijawab user dihapus dari sini; jawabannya menjadi aturan di dokumen pemilik dan baris di "Keputusan & alasan" dokumen itu.
- Sebagian OQ lama dan OQ baru membahas hal yang berdekatan (kontras, tab, tabel). Tiap nomor tetap berdiri sendiri; tautan "lihat juga" menunjukkan keterkaitannya.

<a id="oq"></a>

## OQ terbuka

### Produk, arsitektur, dan lingkungan

<a id="oq-14"></a>
**OQ-14 — Infrastruktur publik, biaya, dan hosting.** Hosting produksi, retensi log, dan biaya belum diputuskan. Pemilik: [07-environments.md](07-environments.md) §Produksi. Keputusan terkait: D-472. Wajib diputuskan sebelum: peluncuran produksi.

<a id="oq-15"></a>
**OQ-15 — Kontrak API final.** Kontrak API belum dibekukan. Pemilik: [02-architecture.md](02-architecture.md). Keputusan terkait: belum ada.

<a id="oq-111"></a>
**OQ-111 — Risiko sesi login `database` pada permintaan paralel.** Sesi ditulis ulang tiap permintaan tanpa kunci, sehingga dua permintaan paralel dari satu sesi dapat saling menimpa dan flash dapat hilang. Data medis tidak terdampak. Opsi: ukur dulu seberapa sering terjadi (mis. lewat test Browser), lalu putuskan; belum ada rekomendasi lain. Pemilik: [02-architecture.md](02-architecture.md) §Alur request butir 9. Keputusan terkait: D-510. Tidak ada perubahan kode sekarang.

<a id="oq-112"></a>
**OQ-112 — Target performa belum terbukti.** Target PRD (NFR-04, NFR-06, NFR-08, TC-31 bagian performa, TC-38) belum pernah diuji karena uji beban belum ada (`tests/Load` belum dibuat). Pemilik: [06-testing.md](06-testing.md). Keputusan terkait: D-463, D-473 (12.24). Sebaiknya diputuskan dan diuji sebelum data nyata.

<a id="oq-133"></a>
**OQ-133 — Pemeriksaan teknis testing yang masih dugaan.** Tujuh hal belum diperiksa pada kode: batas waktu `StaffQueueShowTest`; Esc menutup panel teratas; cara menjalankan `npm run test -- <path>`; `parseMultipartBody` pada server uji Pest Browser; kotak centang TanStack; versi paket Pest Browser dan Playwright; cara memasang k6. Pemilik: [06-testing.md](06-testing.md). Keputusan terkait: D-473 (12.23).

<a id="oq-156"></a>
**OQ-156 — Penanda perubahan tidak kompatibel di pesan commit.** Apakah pesan commit memakai `!` atau `BREAKING CHANGE`. Pemilik: [05-code-style.md](05-code-style.md). Keputusan terkait: belum ada.

### Auth dan akun (domain 01)

<a id="oq-12"></a>
**OQ-12 — Verifikasi klaim akun pasien offline saat penautan.** Pencegahan pasien ganda saat pembuatan sudah diputuskan; yang terbuka adalah cara memverifikasi bahwa orang yang menautkan akun memang pemilik data pasien offline. Pemilik: [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md). Keputusan terkait: D-493, D-517, D-518.

<a id="oq-124"></a>
**OQ-124 — Sesi login ikut terhapus atau aturan kedaluwarsa.** Dua aturan tentang sesi login belum selaras: sesi terhapus bersama akun versus aturan kedaluwarsa sesi. Pemilik: [domains/01-auth-account/spec.md](domains/01-auth-account/spec.md). Keputusan terkait: belum ada.

### Akses dan organisasi (domain 02)

<a id="oq-08"></a>
**OQ-08 — Persetujuan dokter setelah asisten bergabung.** Apakah dokter perlu menyetujui ulang hanya bagian yang ditambah asisten. Pemilik: [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md). Keputusan terkait: D-23.

<a id="oq-09"></a>
**OQ-09 — Cakupan edit dan persetujuan klinis asisten.** Batas apa yang boleh disunting asisten dan apa yang perlu persetujuan. Masa berlaku izin sudah wajib. Pemilik: [domains/06-clinical-records/spec.md](domains/06-clinical-records/spec.md). Keputusan terkait: D-38.

<a id="oq-123"></a>
**OQ-123 — Hak lihat jejak aksi WhatsApp untuk Admin cabang.** Apakah Admin cabang boleh melihat jejak aksi WhatsApp cabangnya. Pemilik: [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md). Keputusan terkait: D-481.

### Privasi, data nyata, dan persetujuan

<a id="oq-10"></a>
**OQ-10 — Retensi, hak salinan, dan penghapusan data nyata.** Berapa lama data disimpan, hak pasien atas salinan rekam medis, dan cara menghapus data nyata. Pemilik: [04-security-privacy.md](04-security-privacy.md). Keputusan terkait: D-418, D-451, D-477. Wajib diputuskan sebelum data nyata.

<a id="oq-18"></a>
**OQ-18 — Teks persetujuan resmi dan telaah hukum.** Teks persetujuan resmi dan telaah hukum (dasar pemrosesan, hak pasien, prosedur insiden, risiko pihak ketiga) belum ada; rujukan PDP dan Permenkes baru baseline. Pemilik: [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md). Keputusan terkait: D-465.

<a id="oq-138"></a>
**OQ-138 — Penggantian teks persetujuan versi 1.** Teks persetujuan versi 1 harus diganti sebelum data nyata. Pemilik: [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md). Keputusan terkait: D-465. Wajib diputuskan sebelum data nyata.

<a id="oq-139"></a>
**OQ-139 — Prosedur cadangan produksi.** Prosedur cadangan dan pemulihan untuk produksi belum ada. Pemilik: [07-environments.md](07-environments.md) §Produksi. Keputusan terkait: D-477. Wajib diputuskan sebelum data nyata.

<a id="oq-161"></a>
**OQ-161 — Tinjauan privasi teks persetujuan untuk pemberitahuan WhatsApp.** Nama pasien, jadwal, dokter, cabang, dan alasan petugas dikirim lewat WhatsApp, tetapi teks persetujuan tidak diubah. Berbeda dari OQ-138 (penggantian teks versi 1). Pemilik: [04-security-privacy.md](04-security-privacy.md). Keputusan terkait: D-453.

### Jadwal dan sesi (domain 03)

<a id="oq-06"></a>
**OQ-06 — Menurunkan kuota di bawah jumlah terisi.** Kebijakan bila kuota diturunkan di bawah jumlah pendaftaran yang sudah ada. Sementara: ditolak. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: belum ada.

<a id="oq-07"></a>
**OQ-07 — Siapa menyetujui reschedule massal.** Bila jadwal yang sudah dipesan berubah, siapa yang menyetujui pemindahan massal. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: belum ada.

<a id="oq-11"></a>
**OQ-11 — Sisa batas minimum kapasitas dan durasi.** Sebagian sudah dijawab (kuota maksimum 10; lama sesi tidak melebihi jam praktik); sisa batas minimum belum. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: D-466, D-488.

<a id="oq-134"></a>
**OQ-134 — Menghapus atau menerbitkan ulang sesi kosong.** Apakah sesi kosong yang dibatalkan boleh dihapus atau diterbitkan ulang. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: D-471, D-98.

<a id="oq-135"></a>
**OQ-135 — Bentuk pemberitahuan perubahan kuota ke Superadmin.** Bagaimana "Superadmin tahu perubahan kuota" diwujudkan. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: D-466.

<a id="oq-136"></a>
**OQ-136 — Kuota bawaan global atau per cabang.** Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: D-466.

<a id="oq-162"></a>
**OQ-162 — Acuan batas lama sesi manual di luar blok jadwal.** Lama sesi dibatasi jam praktik jadwal (blok), dan untuk sesi manual aturan menyebut batas menurut blok praktik tetap berlaku, padahal sesi manual tidak selalu berada di dalam blok jadwal mingguan. Acuan jam praktik untuk sesi manual hanya tertulis untuk batas menit jadwal mundur. Acuan batas lama untuk sesi manual di luar blok tidak tertulis. Pemilik: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md). Keputusan terkait: D-488.

### Pendaftaran dan antrean (domain 04 dan 05)

<a id="oq-05"></a>
**OQ-05 — Batas waktu reschedule mandiri.** Sementara 60 menit sebelum sesi. Pemilik: [domains/04-booking/spec.md](domains/04-booking/spec.md). Keputusan terkait: DL-45.

<a id="oq-69"></a>
**OQ-69 — Duplikasi payload walk-in dan hubungan keluarga.** Diterima sementara. Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-90"></a>
**OQ-90 — Tidak Hadir di Pendaftaran mendatang.** Status Tidak Hadir belum ikut daftar pendaftaran mendatang; revisi menunggu penjelasan PRD. Pemilik: [domains/04-booking/spec.md](domains/04-booking/spec.md). Keputusan terkait: belum ada.

### Klinis, odontogram, dan kalender asisten (domain 06, 07, 08)

<a id="oq-26"></a>
**OQ-26 — Rombak odontogram.** Rancangan ulang odontogram penuh belum menjadi tiket. Pemilik: [08-roadmap-status.md](08-roadmap-status.md#yang-ditunda). Keputusan terkait: D-241.

<a id="oq-45"></a>
**OQ-45 — Ajukan perubahan periodontal dan langkah klinis dari video.** Dua hal klinis dari video referensi belum diputuskan. Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: belum ada.

<a id="oq-46"></a>
**OQ-46 — Luapan detail gigi 1024×768 dan tanggal legenda.** Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: belum ada.

<a id="oq-118"></a>
**OQ-118 — Rancangan perbandingan riwayat satu gigi.** Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: D-445. Fitur dikerjakan setelah rancangan disetujui.

<a id="oq-119"></a>
**OQ-119 — Definisi klinis "resesi".** Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: belum ada. Lihat juga [OQ-57](#oq-57).

<a id="oq-120"></a>
**OQ-120 — Ambang container inspektur 17,5 rem.** Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: belum ada.

<a id="oq-121"></a>
**OQ-121 — Tinggi pil odontogram 32 px di layar lebar.** Lihat juga [OQ-47](#oq-47). Pemilik: [domains/07-odontogram/spec.md](domains/07-odontogram/spec.md). Keputusan terkait: belum ada.

<a id="oq-66"></a>
**OQ-66 — Istirahat sebagai data.** Apakah waktu istirahat dicatat sebagai data. Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-67"></a>
**OQ-67 — Catatan pertama oleh asisten tanpa delegasi.** Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-68"></a>
**OQ-68 — Kalender dan dashboard akun ganda, flag `direct_fields`.** Hak sunting sudah dijawab; kalender dan dashboard untuk akun yang merangkap peran serta flag `direct_fields` belum. Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: D-485.

<a id="oq-70"></a>
**OQ-70 — Nama pasien hilang saat dua lajur berbagi kolom Minggu.** Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-91"></a>
**OQ-91 — Flag `can_view`.** Dipertahankan walau hampir selalu `true`. Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-125"></a>
**OQ-125 — Dialog Pindahkan yang mengurut ulang ke posisi sama dan dua toast.** Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

<a id="oq-127"></a>
**OQ-127 — Arti "Pasien hari ini: N".** Pemilik: [domains/08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md). Keputusan terkait: belum ada.

### Laporan dan audit (domain 10)

<a id="oq-61"></a>
**OQ-61 — Nama segmen Periode laporan.** Penamaan Hari/Minggu/Bulan menunggu kebutuhan yang terlihat saat UAT. Pemilik: [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md). Keputusan terkait: belum ada.

<a id="oq-160"></a>
**OQ-160 — Rancangan katalog tindakan.** Pemilik: [domains/10-reports-audit/spec.md](domains/10-reports-audit/spec.md). Keputusan terkait: D-476.

### WhatsApp dan notifikasi (domain 09 dan 12)

<a id="oq-113"></a>
**OQ-113 — Label status sambungan WhatsApp.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: belum ada.

<a id="oq-114"></a>
**OQ-114 — Nasib endpoint lama service dan status `sending` versus `attempted`.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: D-483.

<a id="oq-115"></a>
**OQ-115 — Peran antrean `otp` dan job `SendPasswordResetOtp`.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: D-478.

<a id="oq-116"></a>
**OQ-116 — `.npmrc` di akar versus `npm --prefix whatsapp-service ci`.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: belum ada.

<a id="oq-117"></a>
**OQ-117 — Sumber nama pasien dan cabang di Antrean pesan.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: D-483.

<a id="oq-128"></a>
**OQ-128 — Letak baris hari-tanggal pada lima jenis pesan WhatsApp.** Teks pesan "JADWAL MUNDUR" belum disetujui. Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Keputusan terkait: D-525.

### Desain, aksesibilitas, dan tabel

<a id="oq-40"></a>
**OQ-40 — Kontras tema.** Ringkasan; rincian ada di OQ-126, OQ-142, dan OQ-147. Pemilik: [design/02-design-tokens.md](design/02-design-tokens.md). Keputusan terkait: belum ada.

<a id="oq-41"></a>
**OQ-41 — Tab pil tidak seragam.** Lihat juga [OQ-144](#oq-144). Pemilik: [design/03-layout-navigation-tab.md](design/03-layout-navigation-tab.md). Keputusan terkait: belum ada.

<a id="oq-43"></a>
**OQ-43 — Teks Data Table tidak seragam.** Lihat juga [OQ-149](#oq-149). Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-44"></a>
**OQ-44 — Tombol Hapus di kolom cari, header menempel, jeda ExpandableText.** Lihat juga [OQ-122](#oq-122) dan [OQ-151](#oq-151). Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-47"></a>
**OQ-47 — Butir tampilan sisa (a, b, d–g).** (a) kontras gradien tombol, lihat [OQ-126](#oq-126); (b) tinggi pil odontogram, lihat [OQ-121](#oq-121); (d) pembantu test di folder komponen, lihat [OQ-56](#oq-56); (e) service WhatsApp dipanggil pada tiap pembukaan halaman admin WhatsApp; (f) cabang tidak ikut dicari di daftar dokter admin; (g) penanda bottom nav, lihat [OQ-146](#oq-146). Pemilik: [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md). Keputusan terkait: belum ada.

<a id="oq-51"></a>
**OQ-51 — Lebar tabel di tablet 768 px.** Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-56"></a>
**OQ-56 — Sisa perapian test tampilan.** (f) pembantu test berada di folder komponen; (g) `use-data-table-selection.test.tsx`; (k) tab status 40 px di 390 px, pelonggaran lebar delegasi, dan tombol urut 32 px [VERIFIKASI]. Lihat juga [OQ-47](#oq-47). Pemilik: [06-testing.md](06-testing.md). Keputusan terkait: D-405.

<a id="oq-57"></a>
**OQ-57 — Test ukuran tautan nama baris.** Test target `RowOpenButton` di permintaan perubahan dan delegasi. Lihat juga [OQ-119](#oq-119) untuk istilah "resesi" yang terpisah. Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-58"></a>
**OQ-58 — Pencarian nomor berawalan 0.** Penyatuan aturan pencarian potongan nomor berawalan 0 dengan satu pembantu normalisasi. Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-60"></a>
**OQ-60 — `PaginationMeta` wajib.** Dua kunci sekarang opsional; apakah dijadikan wajib. Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-62"></a>
**OQ-62 — Pembantu tanggal per zona dan label paginasi.** Penyatuan ditunda sampai berkasnya disentuh lagi. Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-63"></a>
**OQ-63 — Konstanta gaya filter dari modul domain.** Pemindahan ditunda sampai berkasnya disentuh lagi. Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-64"></a>
**OQ-64 — Pembacaan nilai filter oleh pembaca layar.** Diuji saat UAT. Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-71"></a>
**OQ-71 — Toast menutup tombol × panel.** Penempatan toast kanan atas belum ditinjau ulang. Pemilik: [design/04-components/05-overlays-feedback.md](design/04-components/05-overlays-feedback.md). Keputusan terkait: belum ada.

<a id="oq-80"></a>
**OQ-80 — Tinggi 32 px tombol aksi daftar ringkas di tablet.** Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: D-297, D-330.

<a id="oq-110"></a>
**OQ-110 — Saran peninjau pre-staging.** Saran peninjau yang belum dikerjakan: sisa RB-S1 sampai S5, RF-S1, RF-S3, RF-S5 sampai S8, RT-S1 sisa, RT-S2 sampai S8, dan RF-3. Bagian Button, Badge, dan Alert sudah selesai. Pemilik: [05-code-style.md](05-code-style.md). Keputusan terkait: D-385, D-388, D-404.

<a id="oq-122"></a>
**OQ-122 — Kepala tabel menempel.** Lihat juga [OQ-44](#oq-44). Pemilik: [design/04-components/03-tables-lists.md](design/04-components/03-tables-lists.md). Keputusan terkait: belum ada.

<a id="oq-126"></a>
**OQ-126 — Kontras teks di titik atas gradien tombol dan gaya angka KPI.** Kontras teks di titik atas gradien tombol 3,95. Lihat juga [OQ-40](#oq-40) dan [OQ-47](#oq-47). Pemilik: [design/02-design-tokens.md](design/02-design-tokens.md). Keputusan terkait: belum ada.

<a id="oq-129"></a>
**OQ-129 — Pop-up aksi banyak pasien.** Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Keputusan terkait: belum ada.

<a id="oq-130"></a>
**OQ-130 — Isian alasan saat ubah jam atau batal sesi.** Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Keputusan terkait: belum ada.

<a id="oq-131"></a>
**OQ-131 — LIVE-01.** Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Keputusan terkait: belum ada.

<a id="oq-132"></a>
**OQ-132 — Titik lonceng 10 px versus 8 px.** Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Keputusan terkait: D-160.

<a id="oq-141"></a>
**OQ-141 — Porsi aksen 5 persen.** Pemilik: [design/01-principles-brand.md](design/01-principles-brand.md). Keputusan terkait: belum ada.

<a id="oq-142"></a>
**OQ-142 — Kontras border tabel dan input.** Border tabel 1,56:1, input 2,60:1. Lihat juga [OQ-40](#oq-40). Pemilik: [design/02-design-tokens.md](design/02-design-tokens.md). Keputusan terkait: belum ada.

<a id="oq-143"></a>
**OQ-143 — Pengukuran gutter, padding, dan jarak.** Pemilik: [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md). Keputusan terkait: belum ada.

<a id="oq-144"></a>
**OQ-144 — Tinggi tab di ponsel dan satu komponen tab.** 44 px versus 40 px, dan penyatuan menjadi satu komponen tab. Lihat juga [OQ-41](#oq-41). Pemilik: [design/03-layout-navigation-tab.md](design/03-layout-navigation-tab.md). Keputusan terkait: belum ada.

<a id="oq-145"></a>
**OQ-145 — Batas form 720 px.** Pemilik: [design/03-layout-navigation.md](design/03-layout-navigation.md). Keputusan terkait: belum ada.

<a id="oq-146"></a>
**OQ-146 — Penanda aktif bottom nav di `/settings/security`.** Lihat juga [OQ-47](#oq-47). Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-147"></a>
**OQ-147 — Kontras teks `--primary`.** Hasil pengukuran: 3,67; 4,35; 4,36; dan 3,51 sampai 3,83. Lihat juga [OQ-40](#oq-40). Pemilik: [design/02-design-tokens.md](design/02-design-tokens.md). Keputusan terkait: belum ada.

<a id="oq-148"></a>
**OQ-148 — Warna dan kontras cincin fokus.** Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-149"></a>
**OQ-149 — Penyeragaman teks Data Table.** Lihat juga [OQ-43](#oq-43). Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

<a id="oq-150"></a>
**OQ-150 — Teks Indonesia untuk Sonner, Spinner "Loading", dan ukuran tombol tutup toast.** Pemilik: [design/05-ux-writing.md](design/05-ux-writing.md). Keputusan terkait: belum ada.

<a id="oq-151"></a>
**OQ-151 — `ExpandableText`.** Lihat juga [OQ-44](#oq-44). Pemilik: [design/04-components/03-tables-lists.md](design/04-components/03-tables-lists.md). Keputusan terkait: belum ada.

<a id="oq-152"></a>
**OQ-152 — Urutan Tab di footer dialog ponsel.** Footer memakai `flex-col-reverse`. Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-153"></a>
**OQ-153 — `Input` dan `Textarea`.** Pemilik: [design/04-components/01-buttons-forms.md](design/04-components/01-buttons-forms.md). Keputusan terkait: belum ada.

<a id="oq-154"></a>
**OQ-154 — Nilai variabel Radix versus aturan ukuran kit.** Pemilik: [design/04-components/01-buttons-forms.md](design/04-components/01-buttons-forms.md). Keputusan terkait: D-423.

<a id="oq-155"></a>
**OQ-155 — WCAG 2.2 AA.** Kriteria 2.4.11, 2.5.7, 2.5.8, dan 3.3.8 belum diputuskan sebagai target. Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: D-467.

<a id="oq-157"></a>
**OQ-157 — Penanda aktif sidebar yang aksesibel.** Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

<a id="oq-158"></a>
**OQ-158 — Tinggi sel kalender pemilih tanggal filter mulai 768 px.** Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

## Usulan menunggu user

Tidak ada. Semua usulan DL-01 sampai DL-59 sudah berstatus Disetujui. Usulan WCAG 2.2 dicatat sebagai [OQ-155](#oq-155).

<a id="pekerjaan-kode-terpisah"></a>

## Pekerjaan kode terpisah

Pekerjaan berikut sudah diputuskan user tetapi belum dikerjakan di kode. Semua butir memakai alur yang sama: test ditulis dulu dan merah (TDD), lalu PR ke `staging`, dan merge setelah CI GitHub hijau. Tidak ada butir yang dimulai tanpa perintah user.

### Keamanan dan konfigurasi

- Cookie sesi aman: `SESSION_SECURE_COOKIE` ditambahkan di contoh konfigurasi (`.env.example`, `.env.staging.example`) dan diperiksa bersama HTTPS. Keputusan terkait: D-415.
- Header keamanan global (HSTS hanya di produksi HTTPS, CSP mode laporan saja, anti-pembingkaian, referrer) dipasang di aplikasi sebagai middleware Laravel, tidak dobel di nginx, dan diuji dengan Pest; aturan: [04-security-privacy.md](04-security-privacy.md#header-keamanan-global). Keputusan terkait: D-416, D-552.
- `LOG_LEVEL` di contoh konfigurasi: lokal `debug`, staging `info`, produksi `info`. Keputusan terkait: D-417, D-427.
- Pembatas laju untuk `POST /verify-otp` dan `POST /reset-password`. Keputusan terkait: D-506.
- Alamat asli pengunjung di kode repo: proxy tepercaya Laravel dari env (bukan semua perantara; daftar kosong = tanpa perantara), pengaturan `real_ip` di `docker/staging/nginx.conf`, dan test bahwa header palsu dari sumber tidak tepercaya diabaikan; nama variabel env ditetapkan saat tiket dan dicatat di [07-environments-env.md](07-environments-env.md). Daftar periksa Produksi tetap berlaku. Keputusan terkait: D-472, D-553.

### Akses dan organisasi

- Perluasan hak Admin cabang untuk cabangnya: membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu (tetap tunduk D-497 dan D-519), status, dan jam buka cabangnya, dan membuat undangan asisten; Admin cabang tetap tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain; untuk dokter yang juga praktik di cabang lain hanya hubungan dengan cabangnya yang berubah. Menyentuh `BranchPolicy`, `DoctorPolicy`, `UserPolicy`, `DoctorAssistantInvitePolicy`, `UpdateBranch`, dan `UpdateBranchRequest`, serta route, menu, dan test yang menguji keadaan sekarang. Celah untuk tiket kode: akun asisten buatan Admin cabang belum terikat cabang sehingga belum tampil di daftar pengguna cabangnya, dan undangan selalu terikat satu dokter; mekanismenya ditetapkan saat tiket. Keputusan terkait: D-440, D-546.
- Hapus izin langsung per akun, pembersihan teraudit, dan gerbang role Superadmin (`UpdateUserAccess.php`, `BranchPolicy`, `DoctorPolicy`, `UserPolicy`, `AuditLogViewerScope`, `UserResource.php` `getAllPermissions`, test P4). Keputusan terkait: D-439.
- Kebijakan WhatsApp per cabang untuk Admin cabang (`routes/admin.php`; 403 atau 404 sesuai aturan). Keputusan terkait: D-481, D-444.
- Zona waktu cabang hanya WIB, WITA, WIT, dan terkunci bila ada sesi mendatang (`UpdateBranchRequest.php`). Keputusan terkait: D-497, D-519.
- Peringatan asisten bentrok lintas cabang. Keputusan terkait: D-516, D-531.
- Dokter nonaktif menutup praktiknya (`User::canOperatePractice`). Keputusan terkait: D-511.
- Izin edit rekam medis paling lama 30 hari dan permintaan izin ganda ditolak. Keputusan terkait: D-502, D-505.
- Akun dokter dan asisten menyunting rekam medis lewat izin edit. Keputusan terkait: D-485.
- Kontak bantuan dan "Nomor kontak cabang". Keputusan terkait: D-479.
- Jam buka cabang (tabel baru dan layar; Admin cabang mengisi hanya cabangnya). Keputusan terkait: D-503, D-515, D-546.
- Kelompok "Hak ubah rekam medis", masa simpan audit per kelompok (`CleanAuditLogs.php`), dan jenis gigi ke kelompok medis. Keputusan terkait: D-451, D-441.

### Auth dan akun

- Alur OTP baru: jeda kirim ulang bertahap dan batas per jam (angkanya di [AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)), anti-enumerasi, teks gagal dengan kontak bantuan, test konkurensi. Keputusan terkait: D-478.
- Nama pasien ikut berubah saat nama Profil diganti. Keputusan terkait: D-486.
- Uji bahwa Profil tidak mengubah pendaftaran. Keputusan terkait: D-432.
- Peringatan pasien mirip dan NIK unik. Keputusan terkait: D-493, D-517, D-518.
- Nomor HP opsional untuk anggota keluarga. Keputusan terkait: D-480.

### Jadwal, sesi, dan pendaftaran

- Sesi satu dokter tidak boleh bentrok (interval setengah terbuka, UTC, kunci per dokter). Keputusan terkait: D-489.
- Lama sesi tidak melebihi jam praktik. Keputusan terkait: D-488.
- Toleransi: nonaktif tanpa jadwal, wajib saat jadwal atau sesi pertama, maksimum jam praktik. Keputusan terkait: D-522, D-535.
- Slot terbit dan generator hanya untuk sesi mendatang. Keputusan terkait: D-492, D-504.
- Ubah jadwal membatalkan sesi kosong, membuat sesi langsung, kartu "perlu ditangani", dan audit. Keputusan terkait: D-507, D-514, D-529, D-530.
- Sesi tidak boleh dibatalkan selama ada pasien Sedang Diperiksa. Keputusan terkait: D-512.
- Sesi batal membatalkan pendaftaran otomatis dan memberi notifikasi. Keputusan terkait: D-436, D-453, D-480.
- Kuota per cabang, dengan Admin cabang hanya mengubah kuota cabangnya (lima FormRequest, `lang/id/system-settings.php`, `admin/settings.tsx`). Keadaan kode sekarang: satu kuota bawaan global di `system_settings`. Keputusan terkait: D-466, D-538.
- Jadwal mundur, pencatatan datanya, dan tampilannya. Tanda hanya dapat dipasang pada sesi yang punya pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa (tombol tidak aktif dengan keterangan "Belum ada pasien di sesi ini."), dan hilang sendiri saat semua pasien selesai dilayani atau hari sesi berakhir. Riwayatnya disimpan sebagai data domain sesi tanpa pembersihan otomatis dan tanpa hapus permanen (D-544), dan Admin cabang boleh memasang, mengubah, dan menghapusnya hanya di cabangnya (D-545). Keputusan terkait: D-520, D-526, D-528, D-533, D-534, D-541, D-542, D-544, D-545.
- Pasien tidak boleh punya pendaftaran aktif yang beririsan. Keputusan terkait: D-491, D-498, D-499, D-500.
- Alasan wajib saat petugas memindahkan jadwal. Keputusan terkait: D-434.
- Aksi antrean hanya pada hari sesi dan menolak sesi batal. Keputusan terkait: D-494.
- Satu pasien per dokter dan menolak Panggil di sesi lain. Keputusan terkait: D-496, D-509.
- Tidak Hadir mengembalikan kuota saat itu juga, dalam transaksi yang sama dengan perubahan status (`AppointmentStatus.php`, `RestoreAppointmentToQueue`). Keputusan terkait: D-475, D-556.
- Ringkasan antrean publik hanya-baca (`SessionSummaryController.php`; ganti harapan `SessionSummaryTest.php`). Keputusan terkait: D-452.
- Rumus Terlambat, lewat jam praktik, tampilan per peran, dan sesi lintas tengah malam beserta kartunya. Keputusan terkait: D-521, D-523, D-524, D-536.
- Pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat hanya punya Tandai Tidak Hadir dan Pindah jadwal di kartu "perlu ditangani", kalender asisten, dan halaman detail pendaftaran; Batalkan tidak ditawarkan. Keputusan terkait: D-536, D-539.
- Laporan empat angka keterlambatan. Keputusan terkait: D-527.

### Klinis dan odontogram

- Penguncian optimistis untuk semua simpanan klinis, dimulai dari test lost update; bentuk penanda sudah ditetapkan (odontogram per kunjungan, periodontal per gigi), nama kolom atau tabel ditetapkan saat tiket. Keputusan terkait: D-495, D-554.
- Test Browser tombol Spasi pada kotak tanpa `can_drag`. Keputusan terkait: D-487.
- Fitur perbandingan riwayat gigi, setelah [OQ-118](#oq-118) disetujui. Keputusan terkait: D-445.
- Laporan dan ekspor menandai angka tindakan "dari teks bebas, belum sah" sampai katalog tindakan ada. Keputusan terkait: D-476.

### WhatsApp dan notifikasi

- Urutan empat belas butir kesepakatan WhatsApp: test balapan OTP; database dan antrean service; multi-sesi; kontrak endpoint dan callback HMAC; catatan pengiriman di Laravel; alur OTP; kontak bantuan; pengirim per cabang dan penerima; teks pesan dan petunjuk Alasan; tabel WhatsApp dan hak Admin cabang; halaman Antrean pesan; peringatan sambungan lebih dari 3 menit; masa simpan "Pengiriman WhatsApp"; dokumen serta `app:whatsapp-setup`, `.env.example`, dan compose. Keputusan terkait: D-453, D-480, D-481, D-482, D-483.
- Pemberitahuan WhatsApp "jadwal mundur", dikerjakan setelah paket WhatsApp per cabang selesai. Keputusan terkait: D-525.

### Desain dan engineering

- Hapus primitif paginasi yang tidak terpakai. Keputusan terkait: D-420.
- Hapus varian Badge `secondary`, `destructive`, `outline`, `SidebarRail`, dan test khususnya; varian Button `secondary` dipertahankan. Keputusan terkait: D-422, D-532.
- Ganti ukuran arbitrer di komponen kit dengan token (`tooltip.tsx`, `checkbox.tsx`, `select.tsx`, dan `dropdown-menu.tsx`; `w-[2px]` di `sidebar.tsx:329` dihapus bersama `SidebarRail`, bukan diganti token; ukuran arbitrer lain di `sidebar.tsx` (`:240,249,250,253`) tidak termasuk pekerjaan ini dan menunggu [OQ-154](#oq-154)). Keputusan terkait: D-423, D-558.
- Beri nama pada transisi tinggi odontogram. Keputusan terkait: D-425.
- Ganti grid arbitrer (`alert.tsx`, `table.tsx`, `tooth-detail-line-guide.tsx`, `tooth-inspector-levels.tsx`, `tooth-inspector.tsx`, `tooth-detail.tsx`, `walk-in-panel.tsx`) dan pasang penjaga token kalender di `panels/`. Keputusan terkait: D-426, D-457.
- Hapus cadangan nama "Laravel" ganda. Keputusan terkait: D-433.
- Bayangan 1 px dan rumus jarak gigi memakai token. Keputusan terkait: D-449.
- Konstanta piksel kalender, tahap 1; tahap 2 (ukur lebar teks lewat DOM) menunggu persetujuan user. Keputusan terkait: D-454.
- Format bulan pendek pindah ke `format-date.ts` (`calendar.tsx`). Keputusan terkait: D-468.
- Bersih-bersih T-C: copot paket tak terpakai (T-C020); pindahkan fixture, harness, dan golden test ke folder fixture (T-C022); copot Chisel (T-C028); hapus perintah `inspire` (T-C029); perbaiki komentar PHPStan di `tests.yml` (T-C030); hapus `.gitattributes` usang (T-C031); samakan identitas `composer.json` dan `package-lock` serta tinjau SQLite (T-C032). Keputusan terkait: D-470.
- Buktikan `not->toContain` bernilai banyak lalu pecah test kebocoran (T-C060); lepas `component(…, false)` di 32 pemakaian pada 19 berkas (T-C061). Keputusan terkait: D-471.
- Seeder (termasuk `NearNowScheduleSeeder`) mematuhi aturan sesi, pendaftaran, dan jam buka cabang; database development, testing, dan staging diisi ulang; dibuktikan test. Keputusan terkait: D-508, D-489, D-491, D-503, D-515.

## Keputusan teknis saat tiket (bukan OQ)

Hal berikut bukan pertanyaan untuk user. Keputusannya diambil tim teknis saat tiket pekerjaannya dikerjakan, dan hasilnya ditulis di dokumen pemilik. Tanda [VERIFIKASI] berarti nilainya harus diperiksa lebih dulu.

- **WhatsApp, angka jeda.** Jeda antarpesan per nomor (detik) dan jumlah maksimal pesan per menit. Prinsip yang sudah disepakati: pesan bergiliran, sekitar 30 pesan dalam sekitar 2 menit. Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Sumber: kesepakatan WhatsApp §f; D-484.
- **WhatsApp, penyambung MySQL.** Nama paket penyambung MySQL, nama database, dan variabel env service [VERIFIKASI]; paket dicatat di daftar paket TRD sebelum dipasang. Pemilik: [domains/12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md). Sumber: kesepakatan WhatsApp §f; D-483, D-484.
- **WhatsApp, memori banyak sesi.** Kebutuhan memori untuk banyak sesi di server sekarang [VERIFIKASI] dengan mengukur. Pemilik: [07-environments.md](07-environments.md). Sumber: kesepakatan WhatsApp §f; D-484.
- **WhatsApp, teks persis per jenis pemberitahuan.** Pola teks sudah disetujui; kata-katanya dirapikan tanpa mengubah isi. Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Sumber: kesepakatan WhatsApp §c.5 dan §f; D-484.
- **WhatsApp, tabel catatan pengiriman.** Memperluas tabel yang ada atau membuat tabel baru. Pemilik: [domains/12-whatsapp-service/data.md](domains/12-whatsapp-service/data.md). Sumber: kesepakatan WhatsApp §f; D-484.
- **Kalimat status WhatsApp "keempat".** Kalimat di tabel status WhatsApp disunting lagi saat endpoint pemberitahuan (D-453) ditambahkan. Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Sumber: D-462.

## Keputusan & alasan

- D-415 — cookie sesi diberi tanda aman agar tidak terkirim lewat HTTP biasa.
- D-416 — header keamanan dipasang di lapisan web server dan aplikasi; lapisan pemasangan diganti D-552 (aplikasi saja).
- D-552 — header keamanan global dipasang di aplikasi dan tidak dobel di nginx; menggantikan lapisan pemasangan pada D-416.
- D-417 — tingkat log dibedakan per lingkungan; D-427 menetapkan nilainya.
- D-439 — izin langsung per akun dihapus; hak ditentukan role.
- D-440 — Admin cabang diarahkan boleh mengelola cabangnya sendiri; dirinci dan menjadi aturan lewat D-546.
- D-444 — penolakan akses lintas cabang memakai 403 atau 404 sesuai aturan.
- D-451 — hak ubah rekam medis dikelompokkan dan masa simpan audit dibedakan per kelompok.
- D-463 — target performa dicatat belum terbukti.
- D-466 — kuota diatur per cabang dengan batas maksimum 10.
- D-544 — riwayat jadwal mundur adalah data domain sesi, tidak ikut pembersihan otomatis, dan hanya tunduk pada [OQ-10](#oq-10).
- D-545 — Admin cabang boleh memasang, mengubah, dan menghapus jadwal mundur hanya di cabangnya.
- D-546 — hak Admin cabang atas cabangnya menjadi aturan; rekam medis, menambah cabang, dan mengatur akun Admin lain tetap di luar hak Admin cabang.
- D-472 — aturan alamat asli pengunjung masuk daftar periksa Produksi; dilengkapi D-553.
- D-553 — alamat asli pengunjung dibaca hanya dari proxy tepercaya yang terdaftar, dan pengaturannya menjadi pekerjaan kode repo.
- D-473 — pemeriksaan teknis dan uji beban dicatat sebagai hal terbuka.
- D-477 — cadangan produksi wajib ada sebelum data nyata.
- D-462 — tabel status WhatsApp disamakan dengan kontrak endpoint; kalimatnya disunting lagi saat endpoint D-453 ditambahkan.
- D-478 — OTP memakai jeda bertahap dan anti-enumerasi.
- D-481 — pengirim dan pairing WhatsApp mengikuti cabang.
- D-483 — service WhatsApp memakai database dan antrean sendiri.
- D-484 — angka jeda dan hal teknis WhatsApp ditetapkan saat tiket, bukan sebagai pertanyaan untuk user.
- D-489 — sesi satu dokter tidak boleh bentrok.
- D-491 — pasien tidak boleh punya pendaftaran aktif yang beririsan.
- D-495 — simpanan klinis memakai penguncian optimistis.
- D-510 — risiko sesi `database` pada permintaan paralel dicatat sebagai OQ-111 dan diukur dulu.
- D-532 — varian Button `secondary` dipertahankan (merevisi D-422).
- D-556 — kuota pasien Tidak Hadir kembali saat itu juga dalam transaksi yang sama dengan perubahan status; OQ-140 ditutup.
- D-413 sampai D-558 lainnya yang dirujuk di butir di atas — alasan tertulis di berkas pemilik domain masing-masing.
