# Antrean — UI

| Kunci | Isi |
|---|---|
| Tujuan | Mendokumentasikan layar dan komponen antrean, teks khusus dan perilaku saat pembaruan data. |
| Sumber kebenaran | `resources/js/pages/staff/queue/show.tsx`, `resources/js/components/queue/`, `resources/js/components/appointments/queue-today-card.tsx`, `resources/js/components/booking/live-session-card.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [kontrak data](backend.md#5-resource--props-inertia), [navigasi](../../design/03-layout-navigation.md), [Data Table](../../design/04-components/04-data-table.md), [aksesibilitas](../../design/06-accessibility.md) |

## 1. Halaman

Path page berada di `resources/js/pages/`.

| Route | Page | Bagian antrean |
|---|---|---|
| `staff.queue.show`, GET `/staff/queue` | `staff/queue/show.tsx` | Halaman “Antrean” per sesi. Tautan dari navigasi petugas dan dari [dashboard petugas](../04-booking/ui.md). |
| `dashboard`, GET `/dashboard` untuk pasien | `patient/dashboard.tsx` | “Antrean hari ini” untuk pendaftaran yang memenuhi syarat, satu kartu per pendaftaran. |
| `patient.appointments.show`, GET `/appointments/{appointment}` | `patient/appointments/show.tsx` | Seksi “Antrean hari ini” bila pendaftaran memenuhi syarat. |
| `patient.booking.create`, GET `/booking` | `patient/booking/create.tsx` | Ringkasan untuk kartu sesi yang dipilih. |
| `public.schedule`, GET `/jadwal` | `public/schedule.tsx` | Ringkasan untuk setiap kartu sesi yang tampil. |

Alur booking dan isi detail lainnya ada di [UI pendaftaran](../04-booking/ui.md). Pengelolaan dan tampilan jadwal umum ada di [UI sesi](../03-schedule-sessions/ui.md). Untuk panel kalender asisten lihat [UI kalender](../08-assistant-calendar/ui.md).

## 2. Susunan

- Judul dokumen, breadcrumb dan judul halaman “Antrean”. Di header tampil dokter, cabang, tanggal dan jam sesi menurut zona cabang. Nomor “Sedang dilayani” dan tombol “Panggil berikutnya” berada di sisi aksi utama; bila petugas boleh memasang jadwal mundur, tombol “Jadwal mundur” (outline) berdiri tepat di kirinya dalam satu baris di semua lebar, dan di ponsel “Panggil berikutnya” mengisi sisa lebar. Tombol “Panggil berikutnya” dinonaktifkan jika ada pemeriksaan aktif, tidak ada yang Menunggu, ada aksi sedang diproses atau sedang mengatur urutan. Alasan terkait tombol lewat `aria-describedby`.
- Pemilih “Sesi” muncul bila lebih dari satu opsi, di bawah header. Opsi memakai rentang jam dan zona, dokter serta cabang, dengan akhiran “ (sedang berjalan)” bila relevan. Pemilihan memperbarui query `session_id`.
- Tepat di bawah header dan di atas pemilih sesi, bila sesi punya jadwal mundur aktif, tampil baris tanda (`queue-delay-bar.tsx`, kartu `border-0 bg-muted` seperti kartu angka) berisi badge peringatan berikon `ClockAlert` “Jadwal mundur sekitar {N} menit”, alasan (untuk “Lainnya”: “Lainnya: {catatan}”), “Dipasang {nama}, {jam} {zona cabang}”, serta tombol “Ubah” dan “Hapus” bila petugas boleh mengelola (mulai 768 px di kanan, di ponsel sebaris di bawah teks dengan lebar sama). Tanpa tanda, baris tidak dirender dan tidak menyisakan jarak. Tombol “Jadwal mundur” hanya tampil selama belum ada tanda dan membuka dialog pemasangan (isian dan batasnya milik [Jadwal dan sesi](../03-schedule-sessions/spec.md#4-aturan-bisnis)); pada sesi tanpa pasien aktif tombol tidak aktif dengan keterangan server “Belum ada pasien di sesi ini.” di ruang keterangan di bawah “Panggil berikutnya”, ditautkan lewat `aria-describedby`. Hak memasang dan hari sesi mengikuti aturan di domain 03. Tombol “Jadwal mundur” dan “Ubah” butuh formulir (`delayForm`, ikut halaman, tidak ikut polling) dan tidak tampil bila halaman tidak memilikinya; “Hapus” hanya butuh hak mengelola. Pemasangan dan penghapusan tidak memakai live region.
- Setelah `ends_at` dan selama hari sesi belum berakhir, bila masih ada pasien Terdaftar, Terlambat atau Menunggu, tampil tanda “Melewati jam praktik, N pasien belum dilayani” di atas kartu angka ([spec §4](spec.md#lewat-jam-praktik)). Setelah hari sesi berakhir, sesi keluar dari pilihan halaman ini dan pasien yang tersisa ditangani lewat kartu “perlu ditangani” di dashboard petugas ([spec §4](spec.md#sisa-pasien-setelah-sesi-lewat), [UI pendaftaran](../04-booking/ui.md#27-dashboard-petugas-staffdashboard)). Kartu “perlu ditangani” untuk pasien tersisa sudah ada (PK-38); tanda “Melewati jam praktik” masih rancangan dan belum ada di aplikasi.
- Empat kartu angka “Terdaftar”, “Menunggu”, “Terlambat”, dan “Selesai” tampil di atas bagian tabel. Indikator kesegaran dan tombol “Atur urutan” berada di atas tabel. Ruang untuk tombol itu dan alasan “Panggil berikutnya” dicadangkan agar pembaruan data tidak mendorong tabel; ruang alasan setinggi empat baris teks (`min-h-[4lh]`) karena alasan server terpanjang yang bisa tampil di sana butuh empat baris di 390, 768 dan 1440 px.
- `QueueTable` memakai Data Table dengan bingkai dan pesan kosong di dalam tabel. Kolom data “No.”, “Pasien”, “Status”, “Waktu” dan kolom aksi. Pilihan baris memakai ID. Tabel mempertahankan urutan operasional dari server dan tidak menawarkan urut kolom, pencarian atau paginasi. Baris pemeriksaan aktif memakai permukaan `--primary-soft`. Sel Pasien menampilkan nama dan “No. RM”. Waktu mengutamakan check-in, lalu waktu disetujui, dengan zona cabang.

## 3. Komponen domain

| Komponen | Kontrak |
|---|---|
| `now-serving-number.tsx` | “Sedang dilayani” dengan angka tabular dan “—” saat kosong. |
| `queue-columns.tsx`, `queue-row-menu.tsx` | Tombol aksi `outline` ditampilkan mengikuti flag server “Check-in”, “Panggil”, “Selesai”. Nama pasien disertakan pada label aksesibel. Menu “Menu {nama}” memuat “Lihat detail”, “Buka pemeriksaan” bila `visit_url` tersedia, serta aksi Tidak Hadir atau Pulihkan sesuai flag. |
| `late-recommendation.tsx` | Peringatan `role="status"` pada sel Pasien di bawah No. RM untuk baris Terlambat. Pesan memakai teks umum tanpa angka menit. Tombol mengikuti ketersediaan handler dan membuka dialog Tidak Hadir. |
| `mark-no-show-dialog.tsx` | Konfirmasi bernama pasien. “Kembali” menerima fokus awal. |
| `restore-to-queue-dialog.tsx` | Konfirmasi bernama pasien dengan pemilih “Posisi di antrean”. Bawaan “Paling akhir”, atau “Setelah nomor N · nama” dari baris acuan yang sah. Tombol “Pulihkan ke antrean” mengirim posisi pilihan. Bila server menjawab sesi penuh (`confirm_full_session`), isi dialog yang sama berganti menjadi konfirmasi “Sesi sudah penuh”; “Tetap pulihkan” mengirim ulang permintaan yang sama dengan posisi pilihan dan `confirm_full_session: true`, “Kembali” dan Esc menutup tanpa perubahan. |
| `queue-selected-actions.tsx` | Bilah untuk baris terpilih dan dialog konfirmasi “Tandai tidak hadir”. Semua ID pilihan dikirim dan hasil parsial dijelaskan dalam toast backend. |
| `queue-reorder-panel.tsx` | Muncul bila ada minimal dua baris yang bisa diurutkan dan tombol “Atur urutan” dipilih. Menggantikan tabel dengan salinan baris yang dapat dipindah memakai kontrol naik/turun. Fokus mengikuti baris yang dipindah dan pembaca layar menerima pengumuman posisi. “Alasan perubahan urutan” tampil inline, maksimal 255 karakter, dengan validasi wajib di server. “Simpan urutan” mengirim daftar lengkap. “Kembali” membuang susunan lokal. |
| `queue-today-card.tsx` | Kartu portal pasien dengan latar `--brand-pink-soft`, nama pasien, badge status dari server, angka “Nomor Anda” dan “Sedang dilayani”, serta indikator kesegaran di kaki. Beranda memakai `LiveQueueTodayCard` untuk tiap pendaftaran yang memenuhi syarat. Bila sesi punya jadwal mundur aktif, teks jadwal mundur untuk pasien (§4, `patientDelayText` di `queue-today.ts`) tampil 14 px di bawah blok “Nomor Anda” dan “Sedang dilayani” dan di atas indikator kesegaran, tanpa alasan; nilainya dari polling. Berlaku di Beranda dan detail pendaftaran. |
| `live-session-card.tsx` | Di jadwal publik, setiap `LiveSessionCard` membaca ringkasan sesi dan memberi indikator kesegaran di kaki. Di booking, `SelectedSessionLive` berada di bawah kartu terpilih dan memperbarui indikator serta pengumuman sisa kuota. Kartu ringkasan (`SessionCard` dengan prop `showDelay`) memuat teks jadwal mundur untuk pasien (§4) bila sesi punya jadwal mundur aktif, hanya baca, tanpa alasan dan tanpa identitas; teks tampil 14 px di kolom kiri kartu, di bawah cabang dan badge. `showDelay` dipasang di `LiveSessionCard` (jadwal publik) dan lewat `SessionPicker` di halaman mendaftar pasien; halaman walk-in petugas tidak memasangnya. Di halaman mendaftar hanya kartu terpilih yang dipoll, kartu lain memakai nilai saat halaman dimuat. |
| `queue-delay-bar.tsx`, `session-delay-dialog.tsx`, `remove-session-delay-dialog.tsx` | Baris tanda (§2), dialog “Pasang jadwal mundur” atau “Ubah jadwal mundur”, dan dialog “Hapus jadwal mundur?” (teks §4). Dialog pasang memuat “Mundur (menit)” (fokus awal), “Alasan” (pilih dari tiga alasan, tanpa pilihan awal saat memasang), “Catatan” (hanya untuk alasan “Lainnya”, 255 karakter), dan kotak centang “Terapkan juga ke sesi berikutnya {dokter} hari ini” yang hanya dirender bila ada sesi berikutnya dan awalnya tidak tercentang, juga saat mengubah. Saat mengubah, isian berawal dari tanda aktif dan disalin ketika dialog dibuka; polling tidak menggantinya. Batas menit tidak dihitung ulang di klien: server menolak, galat `minutes`, `reason`, `note` tampil di bawah isiannya dengan fokus ke galat pertama, galat lain tampil sebagai alert di dalam dialog. Dialog hapus memberi fokus awal ke “Kembali”. |

Halaman `QueueShow` mengembalikan fokus setelah aksi ke tombol aksi baris yang sama atau menu baris. Untuk jadwal mundur: menutup dialog tanpa menyimpan mengembalikan fokus ke pemicu; sesudah memasang, fokus ke “Ubah”; sesudah menghapus, ke “Jadwal mundur”, atau ke judul header (`tabIndex={-1}`) bila tombol itu tidak ada atau tidak aktif. Mekanismenya `onCloseAutoFocus` dialog dengan hasil terakhir dicatat di `delayOutcome` (D-715). Setelah Panggil berikutnya, fokus mengikuti baris pasien yang dipanggil. Dialog mengembalikan fokus ke pemicu atau menu baris jika pemicu hilang. Atur urutan mengembalikan fokus ke tombol pembuka. Konfirmasi massal yang berhasil mengosongkan pilihan dan mengarahkan fokus ke kotak “Pilih semua baris di halaman ini”. Lihat [aturan aksesibilitas](../../design/06-accessibility.md).

## 4. Teks UI khusus domain

| Konteks | Teks aplikasi |
|---|---|
| Rekomendasi | “Belum check-in setelah batas toleransi. Tandai tidak hadir?” dan tombol “Tandai Tidak Hadir”. |
| Tidak Hadir tunggal | “Tandai {nama} tidak hadir?” dan “Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.” |
| Tidak Hadir tunggal, pasien tersisa setelah sesi lewat (D-699) | “Tandai {nama} tidak hadir?” dan “Tempat pasien di kuota sesi langsung dibuka kembali. {kalimat server}”; kalimat server (`queue.no_show_remaining_notice`) = “Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.” Dipakai kartu “perlu ditangani”, panel detail kalender, dan halaman detail pendaftaran. |
| Tidak Hadir massal | “Tandai {jumlah} pasien tidak hadir?” dan “Tempat pasien di kuota sesi langsung dibuka kembali. Pasien yang tidak dapat ditandai akan dilewati dan dilaporkan.” |
| Pulihkan | “Pulihkan {nama} ke antrean?” dan “Status menjadi Menunggu. Nomor antrean tidak berubah.” |
| Pulihkan, sesi penuh (D-640) | Judul “Sesi sudah penuh”, isi = pesan server apa adanya (“Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan {nama} ke antrean.”, tidak tampil dobel sebagai Alert), tombol “Kembali” (outline, fokus awal) dan “Tetap pulihkan” (satu-satunya tombol utama). |
| Atur urutan | “Pindahkan pasien dengan tombol naik atau turun. Nomor antrean tidak berubah. Pasien yang sedang diperiksa, selesai, atau tidak hadir tidak ikut diatur.” |
| Alasan urut ulang | Label “Alasan perubahan urutan”, tanpa placeholder. |
| Tombol panggil saat mengurutkan | “Simpan atau tinggalkan pengaturan urutan dulu untuk memanggil pasien.” |
| Galat aksi halaman | “Aksi antrean tidak dapat dilakukan”. |
| Aksi di luar hari sesi atau pada sesi Dibatalkan | Ditolak server (aturan [spec §4](spec.md#hari-sesi-dan-sesi-dibatalkan)) dan tampil sebagai galat aksi halaman di atas. Teks persis: "Aksi ini hanya bisa dilakukan pada hari sesi, {hari, tanggal}." (mis. "Senin, 10 November 2036") di luar hari sesi, dan "Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan." pada sesi Dibatalkan, di bawah judul alert "Aksi antrean tidak dapat dilakukan". Tombol di detail kalender disembunyikan untuk tanggal lain (milik [kalender asisten](../08-assistant-calendar/ui.md)). Tandai Tidak Hadir bagi pasien tersisa setelah sesi lewat tidak ditolak ([spec §4](spec.md#sisa-pasien-setelah-sesi-lewat)). |
| Panggil ditolak: dokter masih punya pasien Sedang Diperiksa | Pesan menyebut pasien yang tertinggal dan meminta petugas menandainya Selesai dulu. Teks persis ditetapkan saat tiket. |
| Panggil ditolak: pasien sedang diperiksa di sesi lain | “{nama pasien} sedang diperiksa di {nama cabang}. Tunggu sampai pemeriksaan itu selesai.” dengan nama cabang apa adanya, misalnya “Siti Aminah sedang diperiksa di Payakumbuh. Tunggu sampai pemeriksaan itu selesai.” Teks persis: `lang/id/queue.php` kunci `patient_in_service_elsewhere` (D-638) dan [../../design/05-ux-writing-galat.md](../../design/05-ux-writing-galat.md). |
| Galat urut ulang | “Urutan tidak dapat disimpan”. |
| Jadwal mundur: pasien dan layar antrean umum | “Pelayanan diperkirakan mundur sekitar {N} menit. Terima kasih atas kesabaran Anda.” {N} mengikuti isian petugas. Kalimat ini baku dan dipakai persis di kartu “Antrean hari ini”, detail pendaftaran pasien, kartu ringkasan sesi di jadwal publik dan pendaftaran, dan layar antrean umum. Teks tenang, tanpa menyalahkan, dan tanpa alasan; alasan dan catatan (termasuk catatan wajib pada alasan “Lainnya”) hanya dilihat petugas, tidak pernah pasien atau layar umum, dan petugas tidak dapat mengganti kalimat untuk pasien. Pesan WhatsApp jadwal mundur memakai teks sendiri ([09-notifications/spec.md](../09-notifications/spec.md) §4.6). |
| Jadwal mundur: baris tanda petugas | Badge “Jadwal mundur sekitar {N} menit”; alasan (“Dokter terlambat datang”, “Pasien sebelumnya lama”, atau “Lainnya: {catatan}”); “Dipasang {nama}, {jam} {zona cabang}”; tombol “Ubah” dan “Hapus”. |
| Jadwal mundur: dialog petugas | Pasang: judul “Pasang jadwal mundur”; ubah: “Ubah jadwal mundur”. Deskripsi “Pasien di sesi ini melihat perkiraan menitnya, tanpa alasan.” Label “Mundur (menit)”, bantuan “Maksimal {N} menit, sepanjang jam praktik hari itu.”; label “Alasan”, teks petunjuk “Pilih alasan”; label “Catatan”, bantuan “Wajib diisi, hanya dilihat petugas. Jangan menulis NIK, alamat, atau data medis.”; kotak “Terapkan juga ke sesi berikutnya {nama dokter} hari ini”; tombol “Kembali” dan “Simpan”. Hapus: judul “Hapus jadwal mundur?”, isi “Pasien di sesi ini tidak lagi melihat perkiraan mundur. Sesi lain tidak berubah.”, tombol “Kembali” dan “Hapus”. Toast dan pesan tolak server: [backend §7](backend.md#7-kode-galat--pesan). |
| Lewat jam praktik | “Melewati jam praktik, {N} pasien belum dilayani”. |

Aturan kuota Tidak Hadir dan konfirmasi pemulihan: [spec §4](spec.md#tidak-hadir-dan-pemulihan). Pesan server dan toast ada di [backend §7](backend.md#7-kode-galat--pesan). Kaidah bahasa dan teks lintas domain ada di [UX writing](../../design/05-ux-writing.md).

Teks bantu toleransi lintas cabang ditampilkan pada [halaman jadwal](../03-schedule-sessions/ui.md#4-teks-ui-khusus-domain).

## 5. Keadaan (memuat/kosong/galat)

- Tanpa sesi, angka sedang dilayani, tombol panggil dan pemilih sesi tidak ditampilkan. Empat hitungan nol dan pesan “Tidak ada sesi hari ini.” tampil di tabel. Sesi terpilih tanpa pendaftaran menampilkan “Belum ada pasien terdaftar di sesi ini.” di tabel.
- Jadwal mundur dan tanda lewat jam praktik tampil dari data yang sama dengan antrean dan ikut polling yang ada (tanda lewat jam praktik belum ada di aplikasi); pasien dan layar umum menerima menit jadwal mundur saja, tanpa alasan. Saat tidak ada jadwal mundur aktif, teks dan badge tidak tampil dan tidak ada tempat kosong.
- Antrean petugas memasok lima field [props](backend.md#5-resource--props-inertia) sebagai data awal. Polling berjalan jika sesi dipilih dan diterapkan hanya pada sesi yang sama dengan versi minimal setara props halaman. Sesudah aksi sendiri, props yang lebih baru langsung terlihat. Selama dialog atau pengurutan, polling tetap berjalan dan salinan isi dialog/panel dipertahankan.
- Kartu pasien memakai props untuk badge dan identitas awal. Angka yang belum tersedia memakai skeleton hingga data datang. Setelah respons ada, angka kosong memakai “—”. Kartu jadwal publik mempertahankan nilai awal hingga respons pertama.
- `FreshnessIndicator` berada di atas tabel petugas, di kaki kartu pasien dan publik, dan di bawah kartu sesi terpilih. Indikator memakai zona cabang. Data terakhir tetap tampil bila basi, disertai indikator dan “Muat ulang” yang meminta pembaruan komponen. Aturan bersama, interval dan perilaku tab tersembunyi ada di [arsitektur polling](../../02-architecture.md#polling). Varian inline milik [kalender asisten](../08-assistant-calendar/ui.md).
- Saat polling, fokus dan posisi elemen fokus dipertahankan. Pengumuman `aria-live="polite"` berlaku untuk nilai “Sedang dilayani” di kartu pasien dan teks tersembunyi “Sisa kuota sekarang N” pada kartu booking terpilih. Pengumuman kuota hanya saat nilai berubah, dengan nilai minimum tampilan 0. Kartu jadwal publik tidak memiliki live region untuk angka.
- Galat aksi tunggal tampil di alert di atas tabel atau dalam dialog asal. Galat alasan urut tampil dekat input, galat daftar di panel. Setelah sukses, flash toast memberi hasil tanpa menduplikasi galat.
- Jadwal publik dengan lebih dari empat kartu dapat terkena 429 karena tiap kartu memiliki polling sendiri dan semua permintaan berbagi limiter. Indikator dapat menunjukkan data basi. Ini keterbatasan yang dicatat di `live-session-card.tsx`.

## 6. Responsif (390/768/1440)

| Lebar | Antrean petugas |
|---|---|
| 390 px | Judul di top bar. Blok nomor dan tombol utama di bawah info sesi, tombol selebar blok. Kartu hitungan 2×2. Baris menjadi grid dengan nama, waktu atau status, lalu aksi bila ada. Kotak pilih di kolom paling kanan. Kontrol urutan dan konfirmasi bertumpuk saat sempit. |
| 768 px | Empat kartu hitungan sebaris. Header membagi rincian sesi dan aksi. Tabel menampilkan judul kolom dan komposisi desktop. |
| 1440 px | Judul “Antrean” tampil dalam halaman. Header, tabel dan kontrol menggunakan komposisi desktop. |

Di tiga lebar ini, tombol “Jadwal mundur” dan “Panggil berikutnya” muat dalam satu baris tanpa gulir mendatar atau teks terpotong; baris tanda dengan catatan 255 karakter membungkus rapi dan “Ubah” serta “Hapus” sama lebar di ponsel; dialog tidak menggulir mendatar. Tanda lewat jam praktik ditata di tiga lebar ini saat tiketnya dan dicek bersama kontras dan fokus keyboard ([tests.md §2](tests.md#pekerjaan-test-terpisah)).

Nama panjang di pemilih sesi dan posisi Pulihkan boleh membungkus agar tetap terbaca. Rujuk [aturan pembungkus Select](../../design/04-components/01-buttons-forms.md), bukti tiga lebar dan fokus di [tests.md §2](tests.md#2-test-wajib-keamanantampilan), serta pembahasan lebar tablet pada [OQ-51](../../09-open-items.md#oq-51).
