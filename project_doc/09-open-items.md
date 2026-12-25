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
- Nomor berikutnya: **D-1065**, **DL-61**, **OQ-176**, **PK-75**. Nomor D sampai D-1064 sudah dijatahkan (gelombang 1 sampai D-617, gelombang 2 D-618 sampai D-653, gelombang 3 D-654 sampai D-699, penutupan gelombang 3 D-700 sampai D-704, gelombang 4 D-705 sampai D-796, penutupan gelombang 4 D-797 sampai D-799, gelombang 5 D-800 sampai D-974 termasuk penutupannya D-945 sampai D-954 dan paket pemeriksaan sebelum kirim D-960 sampai D-974, perbaikan tinjauan PR #80 D-975 dan D-976, gelombang 6 D-977 sampai D-1054, dan penutupan gelombang 6 D-1055 sampai D-1064) dan tidak dipakai ulang; nomor yang dijatahkan tetapi tidak terpakai: D-629, D-651 sampai D-653, D-673, D-700, D-720 sampai D-729, D-753 sampai D-759, D-773 sampai D-779, D-786 sampai D-794, D-799, D-806, D-813, D-822 sampai D-824, D-830 sampai D-839, D-860 sampai D-879, D-899, D-925 sampai D-929, D-941 sampai D-944, D-956 sampai D-959, D-974, D-979, D-988 sampai D-994, D-1008, D-1009, D-1017 sampai D-1024, D-1036 sampai D-1044, D-1051 sampai D-1054, dan D-1057 sampai D-1064. DL-60 dijatahkan tetapi tidak terpakai. OQ-162 sampai OQ-175 tidak terpakai (OQ-163 sampai OQ-175 dijatahkan ke gelombang 5) dan tidak dipakai ulang.
- Cara menambah OQ: pakai nomor berikutnya (**OQ-176**), buat anchor bernama `oq-176` (elemen `a` dengan atribut `id`), tulis pertanyaan, dokumen pemilik, dan batas waktu bila ada. Satu OQ untuk satu pertanyaan.
- OQ yang sudah dijawab user dihapus dari sini; jawabannya menjadi aturan di dokumen pemilik dan baris di "Keputusan & alasan" dokumen itu.
- Setiap butir di [Pekerjaan kode terpisah](#pekerjaan-kode-terpisah) punya nomor tetap `PK-NN` di awal butir (urutan tulis saat penomoran, bukan urutan pengerjaan). Nomor tidak dipakai ulang dan tidak dihapus walau butirnya selesai; butir yang dipecah memakai huruf (`PK-17a`) dan bagian paket WhatsApp memakai `PK-44.N`. Nomor berikutnya: **PK-75**. Status dan urutan pengerjaan tiap nomor ada di [08-roadmap-status.md](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah); isi butir hanya ditulis di sini.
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

### WhatsApp dan notifikasi (domain 09 dan 12)

<a id="oq-116"></a>
**OQ-116 — `.npmrc` di akar versus `npm --prefix whatsapp-service ci`.** Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md). Keputusan terkait: belum ada.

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
**OQ-62 — Pembantu tanggal per zona.** Penyatuan ditunda sampai berkasnya disentuh lagi. Pemilik: [design/04-components/04-data-table.md](design/04-components/04-data-table.md). Keputusan terkait: belum ada.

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
**OQ-151 — `ExpandableText`.** Lihat juga [OQ-44](#oq-44). Pemilik: [design/04-components/03-tables-lists.md](design/04-components/03-tables-lists.md). Keputusan terkait: D-955 (tombol tidak menentukan lebar kolom dan membungkus di sel sempit; jeda baris teks asli masih terbuka).

<a id="oq-152"></a>
**OQ-152 — Urutan Tab di footer dialog ponsel dan di tombol header antrean ponsel.** Footer dan tombol header antrean (“Jadwal mundur”, “Panggil berikutnya”, [05-queue/ui.md §2](domains/05-queue/ui.md#2-susunan)) memakai `flex-col-reverse`. Pemilik: [design/06-accessibility.md](design/06-accessibility.md). Keputusan terkait: belum ada.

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

Pekerjaan berikut sudah diputuskan user; status tiap butir (`belum`, `di pre-staging`, `di staging`) ada di tabel pelacakan, dan butir berstatus `di staging` sudah dikerjakan di kode, dengan aturan dan keadaannya di dokumen pemilik. Semua butir memakai alur yang sama: test ditulis dulu dan merah (TDD), dikerjakan per paket dan gelombang menurut [08-roadmap-status.md](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah), dan digabung lewat `pre-staging` menurut [AGENTS.md](../AGENTS.md) §3 dan §7 serta [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging). Tidak ada butir yang dimulai tanpa perintah user.

### Keamanan dan konfigurasi

- **PK-01** — Cookie sesi aman: `SESSION_SECURE_COOKIE` ditambahkan di contoh konfigurasi (`.env.example`, `.env.staging.example`) dan diperiksa bersama HTTPS. Keputusan terkait: D-415.
- **PK-02** — Header keamanan global (HSTS hanya di produksi HTTPS, CSP mode laporan saja, anti-pembingkaian, referrer) dipasang di aplikasi sebagai middleware Laravel, tidak dobel di nginx, dan diuji dengan Pest; aturan: [04-security-privacy.md](04-security-privacy.md#header-keamanan-global). Keputusan terkait: D-416, D-552.
- **PK-03** — `LOG_LEVEL` di contoh konfigurasi: lokal `debug`, staging `info`, produksi `info`. Keputusan terkait: D-417, D-427.
- **PK-04** — Pembatas laju untuk `POST /verify-otp` dan `POST /reset-password`. Keputusan terkait: D-506.
- **PK-05** — Alamat asli pengunjung di kode repo: proxy tepercaya Laravel dari env (bukan semua perantara; daftar kosong = tanpa perantara), pengaturan `real_ip` di `docker/staging/nginx.conf`, dan test bahwa header palsu dari sumber tidak tepercaya diabaikan; nama variabel env ditetapkan saat tiket dan dicatat di [07-environments-env.md](07-environments-env.md). Daftar periksa Produksi tetap berlaku. Keputusan terkait: D-472, D-553.
- **PK-68** — `npm audit` di `whatsapp-service` melaporkan satu celah tinggi pada paket `ws` 8.0.0 sampai 8.22.2 (GHSA-37g9-w4hg-h9qr, kehabisan memori lewat balasan pong otomatis tanpa batas) yang masuk lewat Baileys 7.0.1. Baileys menerima `ws` `^8.13.0`, jadi `ws` dapat dinaikkan di `package-lock.json` (`npm audit fix`) tanpa mengubah versi Baileys; dikerjakan hanya setelah izin user ([AGENTS.md](../AGENTS.md) §4). Izin user 18 Des 2026; dikerjakan G5-otp.

### Akses dan organisasi

- **PK-06** — Perluasan hak Admin cabang untuk cabangnya: membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu (tetap tunduk D-497 dan D-519), status, dan jam buka cabangnya, dan membuat undangan asisten; Admin cabang tetap tidak membaca atau mengubah rekam medis, tidak menambah cabang, dan tidak mengatur akun Admin lain; untuk dokter yang juga praktik di cabang lain hanya hubungan dengan cabangnya yang berubah. Aturan dan keadaan aplikasi ada di [02-access-organization/spec.md](domains/02-access-organization/spec.md#43-admin-cabang) dan susunan layarnya di [02-access-organization/ui.md](domains/02-access-organization/ui.md#2-susunan). Keputusan terkait: D-440, D-546, D-560, D-627, D-628.
- **PK-07** — Hapus izin langsung per akun, pembersihan teraudit, dan gerbang role Superadmin (`UpdateUserAccess.php`, `BranchPolicy`, `DoctorPolicy`, `UserPolicy`, `AuditLogViewerScope`, `UserResource.php` `getAllPermissions`, test P4). Keputusan terkait: D-439.
- **PK-08** — Kebijakan WhatsApp per cabang untuk Admin cabang (`routes/admin.php`; 403 atau 404 sesuai aturan). Keadaan kode: `WhatsappConnectionPolicy` dengan tiga ability (`view-whatsapp`, `manage-whatsapp-main`, `manage-whatsapp-branch`); halaman Pengaturan sistem ▸ WhatsApp berupa tabel per nomor, dan Admin cabang mengelola nomor cabangnya sendiri; aturan di [12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §2. Keputusan terkait: D-481, D-444, D-880, D-886.
- **PK-09** — Zona waktu cabang hanya WIB, WITA, WIT, dan terkunci bila ada sesi mendatang (`UpdateBranchRequest.php`). Keputusan terkait: D-497, D-519.
- **PK-10** — Peringatan asisten bentrok lintas cabang di semua jalur yang bisa menimbulkannya: simpan, ubah, dan aktifkan jadwal mingguan, sesi manual, geser sesi, onboarding, dan penerimaan undangan (aturan: [03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md#asisten-dan-sesi-di-dua-cabang)). Berkas jalur simpan sama dengan PK-22 dan PK-26. Keputusan terkait: D-516, D-531.
- **PK-11** — Dokter nonaktif menutup praktiknya (`User::canOperatePractice`). Keputusan terkait: D-511.
- **PK-12** — Izin edit rekam medis paling lama 30 hari dan permintaan izin ganda ditolak. Keputusan terkait: D-502, D-505.
- **PK-13** — Akun dokter dan asisten menyunting rekam medis lewat izin edit. Keputusan terkait: D-485.
- **PK-14** — Kontak bantuan dan "Nomor kontak cabang". Keputusan terkait: D-479.
- **PK-15** — Jam buka cabang (jam mingguan dan pengecualian tanggal; Admin cabang mengisi hanya cabangnya). Aturan: [03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi); layar: [02-access-organization/ui.md](domains/02-access-organization/ui.md#2-susunan). Keputusan terkait: D-503, D-515, D-546, D-560, D-618 sampai D-622.
- **PK-16** — Kelompok "Hak ubah rekam medis", masa simpan audit per kelompok (`CleanAuditLogs.php`), dan jenis gigi ke kelompok medis. Keputusan terkait: D-451, D-441.

### Auth dan akun

- **PK-17** — Alur OTP baru, dipecah dua. **PK-17a:** jeda kirim ulang bertahap dan batas per jam (angkanya di [AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)), anti-enumerasi, teks gagal dengan kontak bantuan, dan test konkurensi; sama dengan bagian 1 paket WhatsApp (PK-44.1). **PK-17b:** coba ulang di layanan dan hasil kirim; sama dengan bagian 6 paket WhatsApp (PK-44.6), dan jalur kirim OTP lama dicopot di pekerjaan yang sama ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md)). Keputusan terkait: D-478, D-570.
- **PK-18** — Nama pasien ikut berubah saat nama Profil diganti. Keputusan terkait: D-486.
- **PK-19** — Uji bahwa Profil tidak mengubah pendaftaran. Keputusan terkait: D-432.
- **PK-20** — Peringatan pasien mirip dan NIK unik. Dialog petugas "pakai data lama / tetap buat" aturan dan isinya disetujui; susunan mengikuti design system saat tiket. Migrasi indeks unik NIK memeriksa duplikat lebih dulu dan gagal dengan daftar duplikat, tanpa mengubah data otomatis; tidak ada fitur gabung pasien. Keputusan terkait: D-493, D-517, D-518, D-562.
- **PK-21** — Nomor HP opsional untuk anggota keluarga. Keputusan terkait: D-480.

### Jadwal, sesi, dan pendaftaran

- **PK-22** — Sesi satu dokter tidak boleh bentrok (interval setengah terbuka, UTC, kunci per dokter). Keputusan terkait: D-489.
- **PK-23** — Lama sesi tidak melebihi jam praktik: jadwal mingguan dan onboarding dibatasi blok jadwal; sesi manual di dalam blok dibatasi blok itu, dan sesi manual di luar blok jadwal mingguan dibatasi jam buka cabang hari itu tanpa batas tambahan ([03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi)). Satu pekerjaan dengan PK-24 (FormRequest sama). Keputusan terkait: D-488, D-563.
- **PK-24** — Toleransi: nonaktif tanpa jadwal, wajib saat jadwal atau sesi pertama, maksimum jam praktik. Satu pekerjaan dengan PK-23. Keputusan terkait: D-522, D-535.
- **PK-25** — Slot terbit dan generator hanya untuk sesi mendatang. Keputusan terkait: D-492, D-504.
- **PK-26** — Ubah jadwal membatalkan sesi kosong, membuat sesi langsung, kartu "perlu ditangani", dan audit. Termasuk pembatalan otomatis sesi kosong saat jam buka cabang menyempit atau tanggal ditandai tutup, dan ubah atau hapus pengecualian jam buka selama tanggalnya belum lewat ([03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi)). Isi kartu disetujui; susunan mengikuti design system saat tiket (satu kartu dengan PK-38). Backend (pembatalan, penanda, penerbitan langsung, audit) dan kartu "perlu ditangani" (dashboard dan kalender) sudah di kode (D-681..D-690, D-693, D-694). Sesi kosong yang slotnya masih ada di pola baru dipertahankan (D-681); jam buka yang diisi pertama kali diperlakukan seperti menyempit (D-684). Keputusan terkait: D-507, D-514, D-529, D-530, D-561.
- **PK-27** — Sesi tidak boleh dibatalkan selama ada pasien Sedang Diperiksa. Satu pekerjaan dengan PK-28a dan PK-28b (jalur batal sama). Keputusan terkait: D-512.
- **PK-28** — Sesi batal membatalkan pendaftaran otomatis dan memberi notifikasi; dipecah tiga. **PK-28a:** pembatalan otomatis pendaftaran aktif dan kuota kembali. **PK-28b:** notifikasi website dengan teks khusus "dibatalkan" dan daftar terdampak yang tetap menampilkan pendaftaran batal beserta nomor HP dan tanda "tanpa akun" ([09-notifications/spec.md](domains/09-notifications/spec.md#410-sesi-dibatalkan-atau-berubah-saluran-pemberitahuan)). **PK-28W:** pesan WhatsApp DIBATALKAN karena sesi dibatalkan lewat pop-up petugas yang dapat mengecualikan pasien dengan isian Alasan opsional; kodenya sudah ada ([09-notifications/spec.md](domains/09-notifications/spec.md#44-pemberitahuan-whatsapp-perubahan-pendaftaran-pemicu-dan-pop-up-petugas), status paket di [08-roadmap-status.md](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)). Keputusan terkait: D-436, D-453, D-480, D-567, D-568, D-857, D-858.
- **PK-29** — Kuota per cabang: tabel dengan kolom kuota awal dan batas maksimal per cabang, tanda siapa dan kapan terakhir mengubah, dan seksi global "Kuota default sesi" diganti tabel itu; Admin cabang hanya mengubah kuota cabangnya. Aturan, bentuk simpan, dan nilai awal cabang baru ada di [03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) dan [11-admin-settings/spec.md](domains/11-admin-settings/spec.md). Keputusan terkait: D-466, D-538, D-564, D-565, D-623 sampai D-626.
- **PK-30** — Jadwal mundur, pencatatan datanya, dan tampilannya. Tanda hanya dapat dipasang pada sesi yang punya pasien Terdaftar, Terlambat, Menunggu, atau Sedang Diperiksa (tombol tidak aktif dengan keterangan "Belum ada pasien di sesi ini."), dan hilang sendiri saat semua pasien selesai dilayani atau hari sesi berakhir. Riwayatnya disimpan sebagai data domain sesi tanpa pembersihan otomatis dan tanpa hapus permanen (D-544), dan Admin cabang boleh memasang, mengubah, dan menghapusnya hanya di cabangnya (D-545). Keputusan terkait: D-520, D-526, D-528, D-533, D-534, D-541, D-542, D-544, D-545, dan D-705 sampai D-719.
- **PK-31** — Pasien tidak boleh punya pendaftaran aktif yang beririsan. Keputusan terkait: D-491, D-498, D-499, D-500.
- **PK-32** — Alasan wajib saat petugas memindahkan jadwal. Keputusan terkait: D-434.
- **PK-33** — Aksi antrean hanya pada hari sesi dan menolak sesi batal. Keputusan terkait: D-494.
- **PK-34** — Satu pasien per dokter dan menolak Panggil di sesi lain. Keputusan terkait: D-496, D-509.
- **PK-35** — Tidak Hadir mengembalikan kuota saat itu juga, dalam transaksi yang sama dengan perubahan status (`AppointmentStatus.php`, `RestoreAppointmentToQueue`). Pemakai kuota dan "aktif satu sesi" (aturan BOOK-03 daftar ulang di sesi yang sama) dipisah menjadi dua predikat: pasien Tidak Hadir tetap ditolak mendaftar ulang di sesi yang sama. Perubahan ini memperbarui docblock `consumesCapacity()`, [04-booking/data.md](domains/04-booking/data.md), glosarium [04-booking/spec.md](domains/04-booking/spec.md), dan menambah test BOOK-03 untuk pasien Tidak Hadir. Keputusan terkait: D-475, D-556.
- **PK-36** — Ringkasan antrean publik hanya-baca (`SessionSummaryController.php`; ganti harapan `SessionSummaryTest.php`). Keputusan terkait: D-452.
- **PK-37** — Rumus Terlambat, lewat jam praktik, tampilan per peran, dan sesi lintas tengah malam beserta kartunya. Bagian sesi lintas tengah malam dikerjakan bersama PK-33 (PK-37d) dan bagian kartunya bersama PK-38 (PK-37e). Keadaan kode: batas Terlambat memuat menit jadwal mundur aktif, dan tanda "Melewati jam praktik" ada di antrean, pita kalender, dan panel detail kalender. Keputusan terkait: D-521, D-523, D-524, D-536, D-780 sampai D-784.
- **PK-38** — Pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah sesi lewat hanya punya Tandai Tidak Hadir dan Pindah jadwal di kartu "perlu ditangani", kalender asisten, dan halaman detail pendaftaran; Batalkan tidak ditawarkan. Isi kartu disetujui; susunan mengikuti design system saat tiket (satu kartu dengan PK-26). Keadaan kode: dikerjakan di paket G3-jadwal (D-696..D-699); sisa: `ReorderQueue` di server belum menolak urut ulang pada sesi lewat (tombolnya sudah tidak tampil; rujukan [08-assistant-calendar/spec.md](domains/08-assistant-calendar/spec.md) §4.7 butir 1 dan §4.8). Keputusan terkait: D-536, D-539, D-561, D-696, D-697, D-698, D-699.
- **PK-39** — Laporan empat angka keterlambatan: sesi yang pernah ditandai jadwal mundur, rata-rata menit jadwal mundur, rata-rata lama pemeriksaan, dan jumlah pemeriksaan yang dimulai setelah jam praktik selesai; ada di halaman Laporan dan ekspor. Keputusan terkait: D-527, D-763, D-764, D-769, D-770.
- **PK-58** — Semua jalur simpan (jadwal mingguan, sesi manual, geser sesi) ditolak di luar jam buka cabang; generator melewati dan mencatatnya; cabang tanpa jam buka berstatus "belum diatur"; tanggal sesi manual paling jauh 12 bulan. Aturan sudah diputuskan; butir ini melengkapi catatan pekerjaan ([03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi)). Pembatalan otomatis saat jam buka menyempit dan ubah atau hapus pengecualian jam buka ada di PK-26. Keputusan terkait: D-503, D-515.
- **PK-62** — Urutan kunci basis data pada onboarding asisten disamakan dengan ubah toleransi dokter dan ubah cabang dokter (dokter lebih dulu, lalu sesi, lalu baris pasien), supaya dua simpanan serentak tidak saling menunggu sampai deadlock. Perilaku tidak berubah. Aturan urutan kunci: [04-booking/data.md](domains/04-booking/data.md#3-transaksi--locking) dan [03-schedule-sessions/data.md](domains/03-schedule-sessions/data.md). Keputusan terkait: D-100, D-631.
- **PK-66** — Ganti nama Profil (`app/Actions/Auth/ChangeProfileName.php`), ubah nomor HP (`app/Actions/Auth/ChangePhone.php`), dan ganti nomor HP akun nonaktif (`app/Actions/Admin/ChangeInactiveUserPhone.php`) mengunci baris pasien lebih dulu lalu akun, seperti `app/Actions/Patients/AssignsPatientAccount.php`. Simpan jenis gigi (`app/Actions/Periodontal/SetPatientDentition.php`) tidak saling menunggu dengan simpan sesi karena catatan aktivitasnya tidak menulis baris praktik, dan kodenya dibiarkan; test dua proses membuktikan satu pertemuan, yaitu simpan jenis gigi dengan geser jam sesi untuk pasien yang sama. Perilaku tidak berubah. Urutan kuncinya ditulis di [01-auth-account/data.md](domains/01-auth-account/data.md#3-transaksi--locking); aturan urutan kunci umum: [03-data-model.md](03-data-model.md#5-transaksi--locking).
- **PK-71** — Superadmin membaca semua data di semua cabang, termasuk rekam medis, dan hanya membaca: semua jalur simpan data medis tetap menolaknya. Setiap pembukaan data medis pasien oleh Superadmin dicatat di catatan aktivitas. Hak Admin cabang tidak berubah. Keadaan kode: dikerjakan di paket G6-akses-superadmin; Superadmin membaca data medis semua cabang tanpa mengubahnya, tiap pembukaan dicatat, dan jalan masuknya menu "Pasien" ([06-clinical-records/spec.md](domains/06-clinical-records/spec.md)). Keputusan terkait: D-439, D-1010 sampai D-1016.

### Klinis dan odontogram

- **PK-40** — Penguncian optimistis untuk semua simpanan klinis, dimulai dari test lost update; bentuk penanda sudah ditetapkan (odontogram per kunjungan, periodontal per gigi), nama kolom atau tabel ditetapkan saat tiket. Keadaan kode: dikerjakan di paket G6-simpanan; simpanan rekam medis, wizard, tindak lanjut, odontogram, dan periodontal mengirim versi yang dibuka dan ditolak bila berbeda ([06-clinical-records/spec.md](domains/06-clinical-records/spec.md) §4.18, [07-odontogram/spec.md](domains/07-odontogram/spec.md) §4.11). Keputusan terkait: D-495, D-554.
- **PK-41** — Test Browser tombol Spasi pada kotak tanpa `can_drag`. Keadaan kode: dikerjakan di paket G6-simpanan (`tests/Browser/AssistantCalendarV2Test.php`). Keputusan terkait: D-487.
- **PK-42** — Fitur perbandingan riwayat satu gigi: tab "Riwayat" di layar detail gigi pada odontogram kunjungan staf; tempat dan isinya diserahkan user ke orchestrator (23 Des 2026). Keadaan kode: dikerjakan di paket G6-riwayat-gigi; riwayat hanya-baca per gigi dari jalur baca tersendiri, dan tiap pembukaan data dokter lain atau oleh Superadmin dicatat ([07-odontogram/spec.md](domains/07-odontogram/spec.md) §4.12). Keputusan terkait: D-445, D-572, D-1045 sampai D-1049.
- **PK-43** — Laporan dan ekspor menandai angka tindakan yang berasal dari teks bebas. Butir ini digabung dengan PK-73. Keadaan kode: dikerjakan di paket G6-pakai-tindakan; angka tindakan dari pilihan bank tindakan sah, dan hanya kunjungan yang tindakannya berupa teks bebas dihitung di satu baris bertanda "dari teks bebas, belum sah" ([10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §4.1). Keputusan terkait: D-476, D-1031.
- **PK-72** — Bank tindakan: tabel baru dan 25 tindakan bawaan dari berkas JSON yang masuk lewat seeder data inti. Superadmin menambah tindakan untuk semua cabang dan Admin cabang untuk cabangnya, tanpa hapus. Termasuk halaman pengelolaannya dan komponen kotak pilihan (paket `cmdk`, disetujui user 23 Des 2026). Aturannya di [spec-bank-tindakan](domains/06-clinical-records/spec-bank-tindakan.md). Keadaan kode: dikerjakan di paket G6-bank-tindakan. Keputusan terkait: D-995 sampai D-1003 dan D-1005.
- **PK-73** — Bank tindakan dipakai di rekam medis, wizard kalender, dan permintaan perubahan. Pilihannya juga tampil di tampilan baca, cetakan, laporan, dan ekspor. Digabung dengan PK-43. Keadaan kode: dikerjakan di paket G6-pakai-tindakan; semuanya sudah memakai pilihan bank tindakan di samping teks tindakan ([06-clinical-records/spec.md](domains/06-clinical-records/spec.md) §4.3, [10-reports-audit/spec.md](domains/10-reports-audit/spec.md) §4.1, [08-assistant-calendar/ui-panels.md](domains/08-assistant-calendar/ui-panels.md) §3.11). Keputusan terkait: D-1025 sampai D-1035.

### WhatsApp dan notifikasi

- **PK-44** — Paket WhatsApp, empat belas bagian berurutan (daftar pemilik: [12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §8; nomor `PK-44.N` mengikuti urutan itu): **44.1** test balapan OTP; **44.2** database dan antrean service; **44.3** multi-sesi; **44.4** kontrak endpoint dan callback HMAC; **44.5** catatan pengiriman di Laravel; **44.6** alur OTP (= PK-17b), termasuk mencopot empat rute lama service; **44.7** kontak bantuan dan "Nomor kontak cabang" (= PK-14); **44.8** pengirim per cabang dan penerima; **44.P** pemicu dan pop-up "Kirim WhatsApp" di enam aksi petugas serta kiriman otomatis, termasuk pilihan satu kali untuk aksi banyak pasien dengan pengecualian pasien ([09-notifications/spec.md](domains/09-notifications/spec.md#44-pemberitahuan-whatsapp-perubahan-pendaftaran-pemicu-dan-pop-up-petugas) butir 3-8); **44.9** teks pesan dan petunjuk Alasan (satu pola dengan teks JADWAL MUNDUR di PK-45); **44.10** tabel WhatsApp dan hak Admin cabang (= PK-08); **44.11** halaman Antrean pesan; **44.12** peringatan sambungan lebih dari 3 menit; **44.13** masa simpan "Pengiriman WhatsApp"; **44.14** dokumen serta `app:whatsapp-setup`, `.env.example`, dan compose. Seluruh bagian sudah ada di kode; teks dan pop-up JADWAL MUNDUR dikerjakan di PK-45 (status paket di [08-roadmap-status.md](08-roadmap-status.md#pelacakan-pekerjaan-kode-terpisah)). Keputusan terkait: D-453, D-480, D-481, D-482, D-483, D-566 sampai D-571, D-730 sampai D-752.
- **PK-45** — Pemberitahuan WhatsApp "jadwal mundur": pop-up sesudah petugas menyimpan menit jadwal mundur dan pesan JADWAL MUNDUR lewat antrean pesan yang sama dengan pemberitahuan lain, termasuk Kirim ulang. Teks pesan disetujui ([09-notifications/spec.md](domains/09-notifications/spec.md#46-isi-pesan-whatsapp)). Keputusan terkait: D-525, D-566.
- **PK-69** — Layanan WhatsApp bertanya ke aplikasi tepat sebelum mengirim tiap pemberitahuan pendaftaran dan menutup pesan yang sudah tidak berlaku; aplikasi menjawab lewat satu aturan "masih berlaku" yang sama dengan tombol Kirim ulang dan keterangan daftar "Gagal terkirim" ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.19 dan §4.20). Keadaan kode: sisi layanan dan sisi aplikasi sudah ditulis di paket G5-periksa-kirim; tampilan "Tidak dikirim" di daftar gagal dikerjakan di paket yang sama. Keputusan terkait: D-960 sampai D-973 (D-972 dan D-973 ada di [12-whatsapp-service/ui.md](domains/12-whatsapp-service/ui.md)).
- **PK-70** — Lonceng saat layanan WhatsApp mati total. Keadaan sekarang: bila layanan tidak menjawab sama sekali, tidak ada lonceng; pemeriksaan sambungan tiap menit (`app:check-whatsapp-connections`) hanya mencatat kode galat ke log aplikasi, dan halaman WhatsApp admin menampilkan galat layanan ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.15). Contoh kejadian: container layanan berhenti pukul 09.00; pemberitahuan yang antre menunggu, dan petugas serta admin baru tahu bila membuka halaman WhatsApp, karena tidak ada lonceng yang memberi tahu. Aturan (siapa dikabari, kapan, dan berapa kali) dan teksnya belum diputuskan; user memutuskannya sebelum pekerjaan ini dimulai. Keputusan terkait: D-918 (keadaan sekarang).

### Desain dan engineering

- **PK-46** — Hapus primitif paginasi yang tidak terpakai. Keadaan kode: dikerjakan di paket G7-komponen-dasar; kit menyediakan pembungkus `Pagination` untuk Data Table. Keputusan terkait: D-420.
- **PK-47** — Hapus varian Badge `secondary`, `destructive`, `outline`, `SidebarRail`, dan test khususnya; varian Button `secondary` dipertahankan. Keadaan kode: dikerjakan di paket G7-komponen-dasar; Badge menyediakan varian `default` dan tone semantik. Ekspor `SidebarRail` sudah dicopot. Keputusan terkait: D-422, D-532.
- **PK-48** — Ganti ukuran arbitrer di komponen kit dengan skala atau token tema. Keadaan kode: dikerjakan di paket G7-komponen-dasar; Tooltip, Checkbox, Select dan DropdownMenu memakai skala atau token tema. Ukuran lain di `dialog.tsx:58`, `select.tsx:91` dan `sidebar.tsx:240,249,250,253` menunggu [OQ-154](#oq-154). Keputusan terkait: D-423, D-558.
- **PK-49** — Beri nama pada transisi tinggi odontogram. Keadaan kode: dikerjakan di paket G7-gigi-kalender; durasi dan kurvanya memakai token odontogram bernama. Keputusan terkait: D-425, D-1093.
- **PK-50** — Ganti grid arbitrer (`alert.tsx`, `table.tsx`, `tooth-detail-line-guide.tsx`, `tooth-inspector-levels.tsx`, `tooth-inspector.tsx`, `tooth-detail.tsx`, `walk-in-panel.tsx`) dan pasang penjaga token kalender di `panels/`. Dipecah tiga: **PK-50a** kit (`alert.tsx`, `table.tsx`), **PK-50b** odontogram (`tooth-detail-line-guide.tsx`, `tooth-inspector-levels.tsx`, `tooth-inspector.tsx`, `tooth-detail.tsx`), **PK-50c** panel walk-in (`walk-in-panel.tsx`) beserta penjaga token kalender di `panels/`. Keadaan kode: PK-50a dikerjakan di paket G7-komponen-dasar (grid Alert memakai skala, rumus grid tabel dipertahankan karena tidak punya kelas setara); PK-50c dikerjakan di paket G7-gigi-kalender (ringkasan sesi memakai token bernama dan penjaga token kalender mencakup `panels/`); PK-50b dikerjakan di paket G7-gigi-kalender (satu kolom memakai kelas standar; grid rasio `1fr_2fr` dan `auto` di samping kolom fleksibel dipertahankan karena tidak punya kelas setara). Keputusan terkait: D-426, D-457.
- **PK-51** — Hapus cadangan nama "Laravel" ganda. Keadaan kode: dikerjakan di paket G7-komponen-dasar; Blade mengambil nama dari konfigurasi. Cadangan email dan Slack disamakan dengan nama aplikasi. Keputusan terkait: D-433.
- **PK-52** — Bayangan 1 px dan rumus jarak gigi memakai token. Keadaan kode: dikerjakan di paket G7-gigi-kalender; penanda baris titik memakai `inset-ring-input` dan rumus jarak gigi ditulis di kelas bernama. Keputusan terkait: D-449, D-1094.
- **PK-53** — Konstanta piksel kalender, tahap 1; tahap 2 (ukur lebar teks lewat DOM) menunggu persetujuan user. Keadaan kode: tahap 1 dikerjakan di paket G7-gigi-kalender; ukuran unsur kalender dihitung dari satu dasar langkah yang disamakan dengan token `--spacing` lewat test. Keputusan terkait: D-454, D-1092.
- **PK-54** — Format bulan pendek pindah ke `format-date.ts` (`calendar.tsx`). Keadaan kode: dikerjakan di paket G7-komponen-dasar; dropdown kalender memakai `formatMonthShort` dengan tanggal lokal. Keputusan terkait: D-468.
- **PK-55** — Bersih-bersih T-C: copot paket tak terpakai (T-C020); pindahkan fixture, harness, dan golden test ke folder fixture (T-C022); copot Chisel (T-C028); hapus perintah `inspire` (T-C029); perbaiki komentar PHPStan di `tests.yml` (T-C030); hapus `.gitattributes` usang (T-C031); samakan identitas `composer.json` dan `package-lock` serta tinjau SQLite (T-C032). Copot hanya paket yang terbukti tanpa pemakai; pin Rollup dicopot hanya bila kebutuhan lintas platform terbukti tidak ada. Keputusan terkait: D-470.
- **PK-56** — Buktikan `not->toContain` bernilai banyak lalu pecah test kebocoran (T-C060); lepas `component(…, false)` di 32 pemakaian pada 19 berkas (T-C061). Keputusan terkait: D-471.
- **PK-57** — Seeder (termasuk `NearNowScheduleSeeder`) mematuhi aturan sesi, pendaftaran, dan jam buka cabang; database development, testing, dan staging diisi ulang; dibuktikan test. Keputusan terkait: D-508, D-489, D-491, D-503, D-515.
- **PK-59** — Urutan `aria-describedby` "galat lalu bantuan" diterapkan di helper bersama `errorProps` (`resources/js/components/form-sheet.tsx`), dan di semua pemakainya yang punya teks bantuan, termasuk isian form delegasi dan isian kuota Pengaturan sistem. Aturan pemilik: [design/06-accessibility.md](design/06-accessibility.md) (galat lalu bantuan); pemakai yang belum mengikuti aturan itu dicatat di PK-63.
- **PK-60** — `MedicalChangeRequestPolicy::approve` memakai pemeriksaan pemilik kunjungan yang sama dengan `VisitPolicy` (`ownsVisit`) dan tidak punya kueri pemilik sendiri. Perilaku tidak berubah; ini perapian dari temuan peninjau paket rekam medis. Keputusan terkait: D-599.
- **PK-61** — Tabel kuota per cabang di Pengaturan sistem: pada bentuk tabel, keterangan "Terakhir diubah" dipindah ke bawah nama cabang, supaya nama cabang yang panjang tidak turun berbaris-baris pada lebar sekitar 1280 px. Disetujui user 16 Des 2026; sudah di kode. Keputusan terkait: D-760. Layar dan tabelnya dimiliki [11-admin-settings/ui.md](domains/11-admin-settings/ui.md) dan aturan tabelnya [design/04-components/03-tables-lists.md](design/04-components/03-tables-lists.md).
- **PK-63** — Hubungan galat dan bantuan untuk pembaca layar yang belum dikerjakan PK-59: pesan galat unggah berkas di form kunjungan (`resources/js/components/assistant-calendar/panels/wizard-files.tsx`) dan dua teks bantuan di form akses pengguna belum terhubung ke isiannya lewat `aria-describedby`. Aturan pemilik: [design/06-accessibility.md](design/06-accessibility.md).
- **PK-64** — Periksa daftar lain yang memakai teks "Tampilkan selengkapnya" (`ExpandableText`) terhadap lebar kolom yang berubah terus; sebabnya sama dengan perbaikan tabel Cabang di paket cabang (kolom berlebar otomatis berubah lebar saat tombol muncul atau hilang, sehingga tombol di sebelahnya bergeser dan test Browser menganggapnya tidak stabil). Berkas yang diperiksa, semuanya di bawah `resources/js/components/`: `assistant-calendar/panels/panel-harness.tsx`, `assistant-calendar/panels/visit-history-panel.tsx`, `change-requests/change-request-table.tsx`, `schedules/exception-columns.tsx`, `delegations/delegation-cells.tsx`, `delegations/delegation-request-columns.tsx`, `follow-ups/staff-follow-up-list.tsx`, `follow-ups/staff-patient-follow-up-table.tsx`, dan `follow-ups/patient-follow-up-table.tsx`. Perbaikan umum di `ExpandableText` sudah dikerjakan (D-955: tombol tidak lagi menentukan lebar kolom); pemeriksaan tiap daftar di atas pada lebar 768 sampai 1024 tetap dikerjakan di tiket ini. Perbaikan tambahan, bila perlu, diputuskan saat tiket.
- **PK-65** — Isian tanggal di formulir diganti dari kontrol bawaan peramban (`type="date"`) ke pemilih tanggal dari kit yang sudah terpasang (`ui/calendar` dengan `react-day-picker` di dalam `ui/popover`), tanpa paket baru. Tujuh tempat, semuanya di bawah `resources/js/components/`: `booking/walk-in-patient-field.tsx`, `branches/opening-exception-dialog.tsx`, `family-members/family-member-sheets.tsx`, `follow-ups/follow-up-sheet.tsx`, `schedules/exception-sheet.tsx`, `sessions/session-sheet.tsx`, dan `delegations/delegation-form-fields.tsx` (`datetime-local`: bagian tanggalnya diganti; bagian jamnya mengikuti isian jam di bawah). Isian jam diketik lewat satu komponen `TimeInput` berupa isian teks numerik 24 jam `HH.mm` (bukan `type="time"`, karena tampil 12 jam di peramban berbahasa Inggris; keputusan user 17 Des 2026, [design/04-components/01-buttons-forms.md](design/04-components/01-buttons-forms.md) §9), tanpa paket baru; tampilan semua isian jam yang ada disamakan di butir ini: `schedules/schedule-sheet.tsx`, `branches/branch-opening-hours-sheet.tsx`, `branches/opening-exception-dialog.tsx`, dan bagian jam di `delegations/delegation-form-fields.tsx`. Disetujui user 17 Des 2026; sudah di kode. Keputusan terkait: D-761, D-762, D-765 sampai D-768. Aturan pemilik tampilannya: [design/04-components/01-buttons-forms.md](design/04-components/01-buttons-forms.md).
- **PK-67** — Fungsi bantu `quotaOf()` dideklarasikan kembar di dua berkas test (`tests/Browser/SystemSettingFlowTest.php:80` dan `tests/Feature/Database/MoveDefaultSessionCapacityMigrationTest.php:24`), sehingga Pest dengan `--filter` tanpa daftar berkas gagal karena fungsi yang sama dideklarasikan dua kali. Perilaku test tidak berubah; satu fungsi bersama atau nama berbeda diputuskan saat tiket.
- **PK-74** — Temuan dari tinjauan gelombang 6 yang ditunda sampai semua gelombang selesai, lalu ditinjau bersama user. Daftarnya dipegang orchestrator di luar repo. Yang aturannya sudah disetujui user: paling banyak 200 tindakan per cabang dan pembatas kecepatan saat menambah atau mengubah bank tindakan, tanpa membatasi dokter yang memilih tindakan. Keputusan terkait: D-1056.

## Keputusan teknis saat tiket (bukan OQ)

Hal berikut bukan pertanyaan untuk user. Keputusannya diambil tim teknis saat tiket pekerjaannya dikerjakan, dan hasilnya ditulis di dokumen pemilik. Tanda [VERIFIKASI] berarti nilainya harus diperiksa lebih dulu.

- **WhatsApp, memori banyak sesi.** Batas bawah sudah terukur; ukuran sesi yang sudah dipasangkan, di container staging, masih perlu diukur. Pemilik: [domains/12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.10. Sumber: kesepakatan WhatsApp §f; D-484.
- **WhatsApp, teks persis per jenis pemberitahuan.** Pola teks sudah disetujui; kata-katanya dirapikan tanpa mengubah isi. Pemilik: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Sumber: kesepakatan WhatsApp §c.5 dan §f; D-484.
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
- D-559 — tiap butir pekerjaan kode terpisah punya nomor tetap `PK-NN` yang tidak dipakai ulang, butir besar dipecah menurut prasyaratnya (PK-17, PK-28, PK-50, dan bagian paket WhatsApp PK-44), dan butir PK-58 serta bagian PK-44.P ditambahkan agar aturan yang sudah diputuskan (jam buka cabang dan pop-up WhatsApp) punya pemilik pekerjaan; alasan: keputusan user 13 Des 2026 (rencana tidak berubah-ubah dan tiap pekerjaan dapat dilacak).
- D-413 sampai D-576 lainnya yang dirujuk di butir di atas — alasan tertulis di berkas pemilik domain masing-masing.
