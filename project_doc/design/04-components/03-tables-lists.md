# Tabel dan daftar baris

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan tabel bergaris, daftar baris pendek, dan kontrol yang dipakai di dalam baris. |
| Sumber kebenaran | `resources/js/components/ui/table.tsx`, `resources/js/components/ui/table-layout.tsx`, `resources/js/components/row-open-button.tsx`, `resources/js/components/expandable-text.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Data Table](04-data-table.md) · [Token desain](../02-design-tokens.md) · [Aksesibilitas](../06-accessibility.md) · [Teks UI](../05-ux-writing.md) |

## Tabel dan bingkai gulir

- **Kapan dipakai / tidak.** Gunakan `ui/table` untuk data berkolom. Daftar data aplikasi memakai [Data Table](04-data-table.md) §Pemakaian dan fitur. Tabel agregat Laporan dan daftar baris pendek mengikuti pola di bawah.
- **Anatomi.** **Bingkai tabel** adalah kotak bersudut membulat sekaligus kontainer gulir horizontal. `Table` merender `div[data-slot="table-frame"]` yang membungkus elemen `table`. Atribut pemanggil tetap melekat pada tabel. `TableHeader`/ `TableBody` membungkus `TableRow`, yang berisi `TableHead` atau `TableCell`. Pemanggil menentukan letak sel pada grid lewat kelas kolom dan baris, tanpa menyalin gaya dasar. `ui/table.tsx:18–65,67–164`.
- **Varian & semua keadaan.** Bawaan `viewport`: di bawah `md`, satu rekaman tampil sebagai daftar dua baris dengan grid `grid-cols-[minmax(0,1fr)_auto]`; jika ada kotak pilih, Data Table menambah kolom kanan. Mulai `md` tampil sebagai tabel, dengan kepala berlatar halus, garis antarbadan baris dan tanpa garis tegak atau zebra. Baris terakhir tanpa garis bawah. Baris `body` punya hover; `interactive` memberi kursor tangan. `head` untuk judul dan `empty` untuk pesan kosong tanpa hover. Tinggi baris badan mengikuti `min-h-16` pada bentuk daftar dan `md:h-12` pada sel bentuk tabel. Tinggi baris diukur pada elemen `tr`, bukan pada tautan di dalamnya: test Browser Riwayat kunjungan menuntut paling sedikit 64 px di bawah 768 px dan 48 px mulai 768 px (`tests/Browser/PatientVisitsTest.php:136–137`). Mode `container` mengikuti lebar wadah dan mempertahankan padding sel `px-2` tanpa tambahan `lg:px-3`. `ui/table.tsx:18–65,96–131` dan [Data Table](04-data-table.md) §Layout container. Tabel `viewport` yang hanya muat dengan jarak tablet saat sidebar muncul boleh mempertahankan `px-2` pada kepala dan sel sampai 1279 px (`lg:px-2 xl:px-3`). Kolom pertama tetap memakai `md:first:pl-3`. [Tabel nomor WhatsApp](../../domains/12-whatsapp-service/ui.md#6-responsif-3907681440) memakai varian ini (`resources/js/components/admin/whatsapp-number-table.tsx:195–196`).
- **Varian & semua keadaan — baris kosong.** **Baris kosong tabel** adalah satu baris isi yang memuat pesan halaman dan mempertahankan kepala kolom. `TableEmpty` memasang `TableRow variant="empty"` dan satu `td[data-slot="table-empty"]` dengan `colSpan={columnCount}`. `col-span-full` dan `max-md:block` (atau `@max-table:block`) menjaga pesan rata tengah selebar bingkai. Pemanggil memasok pesan. Laporan tetap berbentuk tabel pada semua lebar dan memakai `TableRow` serta `TableCell` langsung untuk baris kosong. Kolom pertamanya menempel ke kiri saat bingkai bergulir. Untuk paginasi di luar rentang dan animasi tabel kosong, lihat [Data Table](04-data-table.md) §Keadaan kosong dan §Paginasi. `ui/table.tsx:38–64,172–192`, `resources/js/components/reports/report-table.tsx:55–95`, dan [Laporan](../../domains/10-reports-audit/ui.md) §Responsif.
- **Token.** `--table-border` untuk bingkai dan garis baris, `--muted` untuk kepala, `--accent` untuk hover, `--foreground` untuk identitas dan angka penting, `--muted-foreground` untuk kepala, keterangan dan pesan kosong. Gunakan `tabular-nums` dan rata kanan untuk angka. Beri ruang utama pada kolom identitas. Tanggal memakai format dan zona yang ditetapkan di [Teks UI](../05-ux-writing.md) §Format tanggal, jam, angka dan nomor HP. Lihat [Token desain](../02-design-tokens.md) §Warna netral dan §Tipografi serta `ui/table.tsx:18–65,134–149,179–188`, `resources/js/components/reports/report-table.tsx:59–64,84–92`.
- **Teks.** Nilai kosong memakai tanda “—” dengan warna redup. Pesan tabel kosong berasal dari halaman. Teks panjang memakai §Tampilkan selengkapnya. Lihat [Teks UI](../05-ux-writing.md) §Pola cari, paginasi dan keadaan kosong serta contoh sel di `resources/js/components/patients/patient-table.tsx`.
- **Aksesibilitas.** Semantik HTML tetap `table`, `thead`, `tbody`, `tr`, `th`, `td`. `TableHead` memakai `scope="col"`. Kepala tabel biasa tetap terbaca lewat `sr-only` di bentuk daftar. Gulir horizontal berada di bingkai tabel; halaman memakai lebar layar. Sisakan ruang untuk cincin fokus di tepi bingkai: `px-2` pada baris ponsel dan sel desktop, `md:first:pl-3` untuk kolom pertama agar tombol urut dengan `-ml-2` tetap terlihat utuh. Aksi keyboard memakai tombol atau tautan di dalam baris. `ui/table.tsx:18–65,67–164` dan `resources/js/components/data-table/data-table-column-header.tsx:89–105`. Lihat [Aksesibilitas](../06-accessibility.md) §Tabel, kontrol, dan pemilih tanggal.
- **Path kode.** `resources/js/components/ui/table.tsx`, `resources/js/components/ui/table-layout.tsx`. Keduanya berkas di repo (alias `ui` pada `components.json` menunjuk `@/components/ui`), bukan paket npm.
- **Test penjaga.** `resources/js/components/ui/table.test.tsx` memeriksa semantik, bentuk responsif, bingkai, jarak cincin fokus dan baris kosong. `resources/js/test-support/ui/empty-table-expectation.ts` memeriksa judul tetap ada, satu baris isi dan `colSpan`. `tests/Browser/TableFrameEmptyStateTest.php` memeriksa bingkai, fokus, gulir dan keadaan kosong/berisi. Cakupan per domain ada di [Pola Browser](../../06-testing-pola-browser.md) §Bingkai tabel dan ukuran target sentuh.

## Primitif paginasi

- **Kapan dipakai / tidak.** Pembungkus kit `Pagination` dipakai oleh [Data Table](04-data-table.md) §Paginasi (`resources/js/components/data-table/data-table-pagination.tsx:18,86`).
- **Anatomi.** `Pagination` adalah elemen `nav` (`resources/js/components/ui/pagination.tsx:6–14`).
- **Varian & semua keadaan.** Tidak ada.
- **Token.** Tidak ada. Ukuran tombol paginasi ada di [Data Table](04-data-table.md) §Paginasi, butir Token.
- **Teks.** Tidak ada. Teks paginasi ada di [Data Table](04-data-table.md) §Paginasi, butir Teks.
- **Aksesibilitas.** `nav` mendapat nama dari pemanggil; rincian di [Data Table](04-data-table.md) §Paginasi, butir Aksesibilitas.
- **Path kode.** `resources/js/components/ui/pagination.tsx`, berkas di repo (alias `ui` pada `components.json` menunjuk `@/components/ui`), bukan paket npm.
- **Test penjaga.** `resources/js/components/ui/pagination.test.tsx`; penjaga paginasi aktif ada di [Data Table](04-data-table.md) §Paginasi, butir Test penjaga.

## Aksi baris

- **Kapan dipakai / tidak.** Satu aksi utama baris diletakkan di kolom kanan dengan tombol `ghost` atau `outline` ukuran `sm`. Tempatkan aksi tambahan di menu titik tiga. Gunakan `RowOpenButton` untuk nama yang membuka detail dari baris interaktif. Navigasi ke halaman detail boleh memakai tautan pada nama, seperti tabel Pasien. `resources/js/components/patients/patient-table.tsx:25–36,64–76`, `resources/js/components/appointments/approval-columns.tsx:20–35,105–125`.
- **Anatomi.** **RowOpenButton** adalah `Button type="button" variant="link"` dengan teks nama dan `className` tambahan dari pemanggil; pemanggil tidak dapat mengganti `variant` dan `type`. `resources/js/components/row-open-button.tsx:10–23`.
- **Varian & semua keadaan.** Aksi kolom memakai `h-11 md:h-8`. Untuk nama, `h-auto md:h-auto` mengikuti panjang teks yang membungkus dan `min-h-11 md:min-h-6` menyediakan target minimum. Teks nama rata kiri (`justify-start px-0 py-0 text-left`), membungkus (`break-words whitespace-normal`), `text-base font-semibold` di ponsel dan `md:text-sm md:font-medium` mulai 768 px. Klik baris interaktif melengkapi kontrol nama. Kotak pilih dan kontrol lain yang punya aksi sendiri menangani interaksinya di sel. `row-open-button.tsx:15–23`, `resources/js/components/sessions/session-cells.tsx:59`, `resources/js/components/data-table/select-cells.tsx:77–86`.
- **Token.** `--foreground` untuk teks nama (`text-foreground`, `row-open-button.tsx:19`), ukuran mengikuti skala tombol baris dan target tautan nama di [Token desain](../02-design-tokens.md). Lihat juga [Button](01-buttons-forms.md) §Button.
- **Teks.** Pakai nama baris untuk kontrol pembuka. Label tindakan mengikuti [Teks UI](../05-ux-writing.md) §Kata baku tindakan, termasuk “Unduh” untuk berkas yang tersedia dan “Ekspor” untuk hasil buatan sistem. Contoh pemakai “Unduh” terdapat di `resources/js/components/medical-files/medical-file-list.tsx:76–86`; kontrak khusus ada di [Catatan klinis](../../domains/06-clinical-records/ui.md) §Komponen domain.
- **Aksesibilitas.** Fokus dan Enter bekerja pada tombol atau tautan nama. Baris klik memakai jalur yang sama bila tombol mengandalkan propagasi klik, seperti di `resources/js/components/change-requests/change-request-table.tsx:23–28,155` dan `resources/js/components/admin/audit-log-columns.tsx:35–47`. Tinggi minimum tautan nama adalah kelas `min-h-11 md:min-h-6` di `row-open-button.tsx:19` dan `patient-table.tsx:30`. Lihat [Aksesibilitas](../06-accessibility.md) §Tabel, kontrol, dan pemilih tanggal.
- **Path kode.** `resources/js/components/row-open-button.tsx` dan definisi kolom pemanggil.
- **Test penjaga.** `resources/js/components/row-open-button.test.tsx`, `resources/js/components/patients/patient-table.test.tsx`, `tests/Browser/ControlSizeCleanupTest.php`. Cakupan pemakaian RowOpenButton pada Persetujuan ada di [Pendaftaran](../../domains/04-booking/tests.md) §Pola khusus domain.

## Daftar baris dan ringkasan

- **Kapan dipakai / tidak.** Daftar pendek berisi kartu keluarga, notifikasi, lampiran kunjungan untuk pasien, dan kontrol berikutnya. Daftar klinis yang dapat dicari dan daftar pengecualian jadwal memakai [Data Table](04-data-table.md) §Pemakaian dan fitur.
- **Anatomi.** Baris memuat kotak ikon netral atau avatar inisial, teks judul dan deskripsi, lalu badge, nilai, atau aksi mengikuti ruang yang tersedia. Pemisah berawal dari tepi teks pada pola beravatar. Contoh implementasi: `resources/js/components/appointments/upcoming-appointment-list.tsx:62–99`, `resources/js/components/visits-history/patient-visit-file-list.tsx:47–90`.
- **Varian & semua keadaan.** Ringkasan dashboard memakai sampai lima baris dan tautan “Lihat semua” bila halaman tujuan tersedia. [VERIFIKASI] batas umum lima baris belum ditemukan sebagai konstanta atau batas bersama di kode, jadi belum menjadi aturan sampai ada sumbernya. “Pendaftaran mendatang” pada Beranda pasien menampilkan seluruh hasil tanpa tautan itu (`upcoming-appointment-list.tsx:31–63`). Jika kosong, tampilkan pesan halaman tanpa ilustrasi. Rincian memuat dan galat ikut pemanggil, misalnya [Notifikasi](../../domains/09-notifications/ui.md) §Keadaan.
- **Token.** `--rule` untuk pemisah, `--muted` untuk kotak ikon, `--foreground` dan `--muted-foreground` untuk teks. Contoh skala `size-10`, `gap-3`, `min-h-16`, `text-base font-semibold` dan `text-sm` ada di `upcoming-appointment-list.tsx:72–89`. Lihat [Token desain](../02-design-tokens.md).
- **Teks.** Judul, deskripsi dan pesan kosong dimiliki halaman. Pola “Lihat semua” dirujuk di [Teks UI](../05-ux-writing.md) §Kata baku tindakan. Jumlah lampiran pada detail kunjungan pasien berasal dari `patient-visit-file-list.tsx:35–44`.
- **Aksesibilitas.** Gunakan daftar HTML bila implementasi menampilkan kumpulan butir. Ikon dekoratif diberi `aria-hidden`; nama tombol atau tautan memberi konteks tindakan, seperti `Unduh ${file.name}` di `patient-visit-file-list.tsx:47–90`. Tautan pembuka baris Pendaftaran mendatang punya cincin fokus pada `upcoming-appointment-list.tsx:69–72`.
- **Path kode.** Rujuk [Akun keluarga](../../domains/01-auth-account/ui.md) §Komponen domain, [Notifikasi](../../domains/09-notifications/ui.md) §Komponen domain, [Catatan klinis](../../domains/06-clinical-records/ui.md) §Komponen domain, dan [Pendaftaran](../../domains/04-booking/ui.md) §Komponen domain.
- **Test penjaga.** `resources/js/pages/patient/family-members/index.test.tsx`, `resources/js/components/follow-ups/patient-follow-up-list.test.tsx`, `resources/js/components/visits-history/patient-visit-file-list.test.tsx`, `resources/js/components/appointments/upcoming-appointment-list.test.tsx`.

## Tampilkan selengkapnya

- **Kapan dipakai / tidak.** Gunakan `ExpandableText` untuk teks panjang seperti alamat, alasan, atau catatan pada sel dan daftar. Isi singkat tetap terlihat tanpa kontrol tambahan.
- **Anatomi.** Paragraf dengan id lokal dan tombol tautan di bawahnya. `resources/js/components/expandable-text.tsx:11–15,34–56`.
- **Varian & semua keadaan.** Saat terlipat, `line-clamp-2` membatasi tampilan dan `scrollHeight > clientHeight` menentukan apakah tombol perlu muncul. `ResizeObserver` mengukur ulang ketika lebar berubah. Saat terbuka, tombol tetap ada untuk menutup kembali. Jeda baris ikut aturan spasi HTML biasa. **Tombol tidak boleh ikut menentukan lebar kolom** ([D-955](#keputusan--alasan)): kelas `w-0 min-w-full` memberinya lebar intrinsik nol tetapi tetap selebar kolom, dan `whitespace-normal` membuat labelnya membungkus bila kolom sempit (menimpa `whitespace-nowrap` dari gaya dasar). Tanpa itu, tombol yang muncul menaikkan lebar minimum kolom berlebar otomatis, teks menjadi muat dua baris, hasil ukur menjadi "tidak terpotong", tombol dibuang, kolom menyempit lagi, dan seterusnya sehingga baris tabel bergoyang setiap frame (terukur di lebar 768 sampai 1024). Tinggi sentuh dan cincin fokus tombol tidak berubah. `expandable-text.tsx:6–10,44–55`, `resources/js/components/ui/button.tsx`.
- **Token.** Gunakan [Button](01-buttons-forms.md) varian `link` dan token fokusnya. Paragraf memakai `break-words`. `expandable-text.tsx:36–49`.
- **Teks.** “Tampilkan selengkapnya” saat terlipat dan “Tampilkan lebih sedikit” saat terbuka. `expandable-text.tsx:52–54` dan [Teks UI](../05-ux-writing.md) §Kata baku tindakan.
- **Aksesibilitas.** Teks lengkap tetap di DOM. Tombol memakai `aria-expanded` dan `aria-controls` yang menunjuk id paragraf. `expandable-text.tsx:36–54`.
- **Path kode.** `resources/js/components/expandable-text.tsx`.
- **Test penjaga.** `resources/js/components/expandable-text.test.tsx:47–165` memeriksa pengukuran, buka-tutup, asosiasi ARIA, isi DOM, target sentuh dan fokus. Kestabilan tata letak hanya dapat dibuktikan di Browser (jsdom tidak punya lebar kolom), dengan [pembantu ukur](../../06-testing-pola-browser.md#teks-panjang-di-daftar). Test di bawah ada di `tests/Browser/`. Kolom "Terbukti goyang" menyebut lebar tempat test terbukti menangkap goyang bila perbaikan D-955 dicabut, jadi lebar di kolom itu tidak boleh dibuang dari test. Lebar lain tidak terbukti: tetap diam walau perbaikannya dicabut, atau, pada test D-955 di 800 px, goyangnya hanya terukur di Mac dan di mesin CI alamatnya tidak berada di batas dua baris.

| Daftar | Berkas test | Diperiksa (px) | Terbukti goyang (px) |
|---|---|---|---|
| Cabang, menu baris lalu sheet Ubah (test D-955, dua alamat; syarat batas di 768) | `BranchManagementFlowTest.php` | 768, 800, 1024 | 768 |
| Cabang, menu baris (syarat batas di 768) | `BranchTableActionsLayoutTest.php` | 390, 768, 1440 | 768 |
| Permintaan perubahan, kolom Pasien | `StaffChangeRequestsIndexTest.php` | 768, 800, 1024 | 768 |
| Pengecualian jadwal, dengan kolom Dokter | `ScheduleManagementFlowTest.php` | 768, 800, 1024 | 768, 800 |
| Permintaan delegasi, tampilan dokter | `StaffDelegationsIndexTest.php` | 768, 800, 1024 | 768, 800, 1024 |
| Permintaan delegasi, tampilan asisten | `AssistantDelegationsIndexTest.php` | 768, 800, 1024 | 768 |
| Kontrol di halaman pasien petugas | `StaffPatientShowTest.php` | 768, 800, 1024 | 768, 1024 |
| Kontrol sisi pasien | `PatientFollowUpsTest.php` | 768, 800, 1024 | 768, 800, 1024 |

## Hal terbuka

- [OQ-122](../../09-open-items.md#oq-122) — Kepala tabel bergulir bersama badan pada `ui/table.tsx:38–64,84–94`. Kepala yang menempel saat gulir vertikal dan jaraknya terhadap top bar menunggu keputusan.
- [OQ-151](../../09-open-items.md#oq-151) — `ExpandableText` memakai spasi HTML biasa sehingga jeda baris pada teks asli tidak dipertahankan (`expandable-text.tsx:36–49`). Usulan mempertahankan jeda baris pada teks panjang menunggu keputusan. Pembungkusan tombol pada sel sempit sudah diterapkan oleh D-955.

## Keputusan & alasan

- D-210 — Laporan memakai gulir di bingkai tabel agar kolom pertama dapat tetap terlihat.
- D-255 — Tabel berbentuk daftar ringkas di ponsel dan memakai kontrol buka-tutup untuk teks sel panjang.
- D-273 — Bingkai, garis antarbaris dan kepala kolom tetap memberi bentuk tabel ketika datanya kosong.
- D-955 — Tombol "Tampilkan selengkapnya" di `ExpandableText` tidak ikut menentukan lebar kolom (`w-0 min-w-full whitespace-normal`); alasan: tombol yang muncul atau hilang mengubah lebar kolom, hasil ukur terpotong berbalik, dan tata letak berosilasi di lebar 768 sampai 1024 (baris tabel Cabang bergoyang sekitar 20 px per frame), ditemukan dari test PK-44.7 yang kadang gagal di CI run 50089315091 saat alamat acak kebetulan pas; perbaikan di komponen, bukan di test. Izin user 20 Des 2026.
- D-898 — Tabel `viewport` yang hanya muat dengan jarak tablet saat sidebar muncul mempertahankan `px-2` sampai 1279 px; alasan dan pengukuran di [WhatsApp](../../domains/12-whatsapp-service/ui.md#keputusan--alasan).
- D-277 — Jarak isi terhadap bingkai mempertahankan cincin fokus yang terlihat.
- D-289 — Daftar rekaman klinis dan operasional memakai tabel bergaris agar data dan aksi berada di kolom.
- D-290 — Sel kosong menjadi blok selebar bingkai pada bentuk daftar agar pesannya terpusat.
- D-297 — Tombol aksi kolom mengikuti ukuran kontrol baris menurut lebar layar.
- D-420 — Primitif paginasi kit tanpa pemakai produksi dan tes khususnya dihapus; aturan dan keadaan kode ada di [Data Table](04-data-table.md) §Paginasi.
- D-421 — Keadaan kosong umum memakai teks, dengan pengecualian animasi Data Table yang didokumentasikan pada [Data Table](04-data-table.md) §Keadaan kosong.
- D-468 — Kata kerja “Unduh” dan “Ekspor” mengikuti asal berkas yang diberikan kepada pengguna.
- D-473 — Ukuran dan bentuk yang belum diputuskan dicatat di Hal terbuka.
