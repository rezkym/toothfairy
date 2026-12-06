# Temuan C — 5. Kalender asisten

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk kalender sesi asisten (domain 08), untuk diputuskan user |
| Sumber kebenaran | `resources/js/components/assistant-calendar/`, `resources/js/pages/staff/assistant-dashboard.tsx`, `tests/Browser/AssistantCalendar*.php` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 5. Kalender asisten

### T-C044 — Konstanta ukuran piksel di geometri kalender belum tercatat sebagai pengecualian aturan
- Dokumen lama & bagian: `project_doc/design/04-components.md` §Aturan emas (baris 99) dan §14.4 "Aturan muat" (baris 660–661), `project_doc/design/02-design-tokens.md` §7.4 (baris 197, 210) dan `project_doc/06-code-style.md` §C6 (baris 458–464).
- Bukti kode: `resources/js/components/assistant-calendar/calendar-geometry.ts:21,36–42,66–115` (27 deklarasi konstanta berakhiran `_PX`, termasuk `TEXT_XS_CHAR_PX = 5.6`, `CARD_CHROME_PX = 62` dan enam angka di `STATUS_TEXT_PX` pada baris 98–105), `resources/css/app.css:249` dan `resources/js/components/assistant-calendar/calendar-geometry.test.tsx:216–220`.
- Jenis: dokumen-bertentangan.
- Uraian: aturan emas dan paragraf pembuka design/02 §7.4 menyatakan nilai hanya dari token dan tidak ada piksel mentah. Dokumen yang sama (design/02 baris 210, design/04 baris 661) mengakui konstanta `calendar-geometry.ts` sebagai "bukan token CSS", tanpa menyatakannya sebagai pengecualian aturan. Kode memuat 27 angka piksel untuk aturan muat pita dan ukuran teks hasil ukur, sebagian bukan kelipatan 4 (mis. 5,6; 9; 42; 53; 58; 62; 83; 101; 114). Hanya `CALENDAR_HOUR_PX = 80` berpasangan dengan token `--calendar-hour-height` dan dijaga test. Berkaitan dengan T-C003 dan T-C007 (kelompok 1): keduanya juga menyangkut ukuran tetap yang ditulis langsung.
- Opsi: (a) Catat daftar konstanta terukur sebagai pengecualian resmi di dokumen desain dan biarkan kode; ini mengecualikan aturan emas sehingga perlu keputusan user. (b) Kode diperbaiki bertahap di tiket terpisah: konstanta kelipatan 4 dibaca dari token saat jalan, angka hasil ukur teks diganti pengukuran DOM; tahap kedua besar dan menyentuh `calendar-geometry.test.tsx`. (c) Biarkan dan catat sebagai utang teknis.
- Rekomendasi: (b), dimulai dari konstanta kelipatan 4, karena tidak mengubah perilaku dan tidak menambah pengecualian aturan. Tahap kedua menunggu keputusan user.
- Dampak bila dibiarkan: aturan emas dilanggar tanpa catatan pengecualian dan design/02 tidak konsisten dengan dirinya sendiri.
- Asal & tujuan: P4b-02 + P1-06 → `design/02-design-tokens.md` dan `design/04-components/` (kalender; komponen domain pindah ke `domains/08-assistant-calendar/ui.md`).
- Status: Terjawab (6 Des 2026, jawaban user: (b) perbaikan bertahap di pekerjaan kode terpisah: (1) konstanta kelipatan 4 dibaca dari token desain tanpa ubah perilaku, (2) lebar teks diukur DOM dijadwalkan setelah user setuju; D-454)

### T-C045 — Dua dokumen berbeda soal tombol Spasi pada kotak yang tidak bisa diseret
- Dokumen lama & bagian: `project_doc/design/04-components.md` §14.11 (baris 780) dan `project_doc/design/07-ux-writing-accessibility.md` §5a (baris 364, 380).
- Bukti kode: `resources/js/components/assistant-calendar/appointment-card.tsx:81,91–96,117–118` dan `tests/Browser/AssistantCalendarV2Test.php:231–240`.
- Jenis: dokumen-bertentangan.
- Uraian: design/04 menyatakan Spasi tidak pernah membuka panel. Design/07 menyatakan kotak tanpa `can_drag` tetap membuka panel dengan Enter atau Spasi. Kode mencegah klik bawaan tombol saat Spasi hanya bila `can_drag` benar; pada kotak tanpa `can_drag` (Menunggu, Selesai, Tidak Hadir) Spasi memicu klik bawaan `<button>` sehingga panel terbuka. Test Browser hanya menguji Spasi pada kotak yang bisa diseret.
- Opsi: (a) Spasi membuka panel pada kotak tanpa `can_drag`, sesuai kode dan design/07; kalimat design/04 diperbaiki. (b) Spasi tidak membuka panel pada semua kotak; kode diubah di tiket terpisah dan test Browser disesuaikan.
- Rekomendasi: (a), karena sesuai kode dan perilaku tombol bawaan serta tidak menambah pengecualian.
- Dampak bila dibiarkan: test atau implementasi berikutnya dapat mengikuti kalimat yang salah.
- Asal & tujuan: P4b-08 → `domains/08-assistant-calendar/ui.md` (keyboard) dan `domains/08-assistant-calendar/spec.md` (aturan drag).
- Status: Terjawab (6 Des 2026, jawaban user: (a) Spasi membuka panel pada kotak tanpa can_drag, kalimat "Spasi tidak pernah membuka panel" dikoreksi; D-455)

### T-C046 — Pintu walk-in di kalender masih ditulis satu jalur "ruang kosong blok sesi"
- Dokumen lama & bagian: `project_doc/design/04-components.md` §19 (baris 985), `project_doc/11-glossary.md` (baris 126). Pembanding yang sudah benar: design/04 §14.4 (baris 651–700).
- Bukti kode: `resources/js/components/assistant-calendar/register-slot.tsx:11–32`, `resources/js/components/assistant-calendar/session-text-button.tsx:63–64`, `resources/js/components/assistant-calendar/panels/session-list-panel.tsx:26,37`, `resources/js/components/nav-groups.ts:98` dan `tests/Browser/AssistantCalendarTest.php:287`.
- Jenis: dokumen-usang.
- Uraian: §19 dan glosarium menyebut walk-in dibuka dari klik ruang kosong di dalam blok sesi. Kode memakai empat jalur: slot "Daftarkan" di pita (tampak saat hover/fokus di desktop), tombol teks "Daftarkan" di kepala pita, tombol "+N" atau "N pasien" yang membuka panel daftar sesi lalu "Daftarkan pasien", dan menu "Daftar walk-in" untuk sesi yang tidak punya jalur di kalender. Istilah "blok sesi" juga sudah diganti "pita sesi" pada §14.4.
- Opsi: (a) Tulis keempat jalur di dokumen domain kalender, lalu koreksi §19 dan glosarium. (b) Kode diubah menjadi satu jalur; ini bertentangan dengan keputusan yang sudah ada (D-378 (a)). (c) Biarkan.
- Rekomendasi: (a), karena kode sesuai keputusan dan hanya dokumen yang usang.
- Dampak bila dibiarkan: pembaca mengira hanya ruang kosong yang membuka walk-in, lalu menulis test atau fitur yang salah.
- Asal & tujuan: P4b-01 → `domains/08-assistant-calendar/ui.md` (pintu walk-in). Menu dan form walk-in (`staff/walk-in/create`) milik B: `domains/04-booking/`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) empat jalan walk-in ditulis, dengan koreksi: jalan ke-4 adalah menu samping "Daftar walk-in" (nav-groups.ts) yang membuka halaman terpisah staff/walk-in/create; istilah "pita sesi"; D-456)

### T-C047 — Penjaga token kalender tidak memindai folder `panels/`
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §12 butir 6 dan `project_doc/06-code-style.md` §C6 (baris 458–464).
- Bukti kode: `resources/js/components/assistant-calendar/calendar-source.test.tsx:8–21` (`readdirSync` dengan filter `entry.isFile()` pada folder kalender, ditambah `pages/staff/assistant-dashboard.tsx`); folder `resources/js/components/assistant-calendar/panels/` berisi 60 berkas termasuk test.
- Jenis: lain (celah cakupan test).
- Uraian: penjaga hanya memindai berkas langsung di folder kalender. Folder `panels/` (panel detail, wizard, riwayat, walk-in, pindah jadwal) tidak ikut dipindai, sehingga pelanggaran aturan token di sana tidak tertangkap. Contohnya T-C048 yang lolos karena letaknya di `panels/`.
- Opsi: (a) Perluas pemindaian ke `panels/` dalam tiket terpisah, bersamaan dengan perbaikan T-C048. (b) Biarkan dan andalkan tinjauan. (c) Pindahkan panel ke folder yang dipindai (perubahan struktur).
- Rekomendasi: (a), dikerjakan bersama T-C048 karena perluasan tanpa perbaikan akan langsung merah pada satu kasus itu.
- Dampak bila dibiarkan: pelanggaran token di sekitar 60 berkas panel tidak tertangkap test.
- Asal & tujuan: P4b-04 → `domains/08-assistant-calendar/tests.md` (pola khusus) dan `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) bersama T-C048: penjaga token diperluas ke panels/ secara rekursif dan grid arbitrer panel walk-in diperbaiki dalam satu pekerjaan kode terpisah, cek 390/768/1440; bentuk akhir ditetapkan saat spec tiket; D-457)

### T-C048 — Kelas grid arbitrer di panel walk-in kalender
- Dokumen lama & bagian: `project_doc/design/04-components.md` §Aturan emas (baris 99) dan `project_doc/06-code-style.md` §C6 (baris 458–464).
- Bukti kode: `resources/js/components/assistant-calendar/panels/walk-in-panel.tsx:124` (`grid-cols-[auto_minmax(0,1fr)]`); pencarian kelas arbitrer di folder kalender dan `panels/` tidak menemukan yang lain.
- Jenis: kode-melanggar-dokumen.
- Uraian: ringkasan sesi pada panel walk-in memakai satu kelas grid dengan nilai dalam kurung siku. Aturan emas melarang kelas arbitrer. Pelanggaran ini lolos dari penjaga karena T-C047. Berkaitan dengan T-C007 (kelompok 1): bila aturan notasi grid disepakati di sana, temuan ini dapat berubah.
- Opsi: (a) Ganti dengan kelas skala dalam tiket terpisah, lalu cek di lebar 390, 768 dan 1440. (b) Izinkan nilai arbitrer ini sebagai pengecualian; perlu keputusan user. (c) Biarkan.
- Rekomendasi: (a), karena perubahannya kecil dan tidak menambah pengecualian, dengan memperhatikan keputusan T-C007.
- Dampak bila dibiarkan: penyimpangan kecil, tetapi polanya dapat menyebar karena penjaga tidak memindai folder ini.
- Asal & tujuan: P4b-03 → `domains/08-assistant-calendar/ui.md` (panel walk-in); perbaikan kode di tiket terpisah.
- Status: Terjawab (6 Des 2026, jawaban user: (a) bersama T-C047 dalam satu pekerjaan kode terpisah; tidak ada kelas skala yang setara persis dengan auto minmax(0,1fr), bentuk akhir (mis. variabel bernama) ditetapkan saat spec tiket; dokumen menulis keadaan sekarang + rujukan pekerjaan terpisah; D-457)

### T-C049 — Teks galat memuat kalender di dokumen teks UI tidak ada di kode
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2d (baris 196). Pembanding: `project_doc/design/04-components.md` §14.10 (baris 758–760).
- Bukti kode: `resources/js/components/live/freshness-indicator.tsx:52,122–123` dan `resources/js/components/assistant-calendar/use-calendar-reload.ts:8–10,77,85`. Pencarian teks "Gagal memuat kalender" di `resources/js` dan `lang` tidak menemukan hasil.
- Jenis: dokumen-usang.
- Uraian: design/07 mencantumkan baris galat "Gagal memuat kalender. Periksa koneksi internet." dengan tombol "Muat ulang". Design/04 §14.10 menyatakan galat memuat atau data basi ditampilkan sebagai baris kesegaran sebaris, bukan `Alert`. Kode memakai baris kesegaran dengan teks "Data belum dapat dimuat" dan "Belum diperbarui sejak …"; data dianggap basi bila gagal dua kali berturut-turut atau lebih tua dari tiga kali interval.
- Opsi: (a) Hapus baris lama di design/07 dan tulis teks kesegaran yang berlaku. (b) Tambahkan teks lama ke kode; ini bertentangan dengan design/04 §14.10.
- Rekomendasi: (a), karena kode sudah sesuai design/04 §14.10.
- Dampak bila dibiarkan: penulis test atau UI mengira ada `Alert` galat memuat kalender yang tidak ada.
- Asal & tujuan: P4b-05 → `design/05-ux-writing.md` (teks baku) dan `domains/08-assistant-calendar/ui.md` (keadaan galat).
- Status: Terjawab (6 Des 2026, jawaban user: (a) sama dengan T-C014; D-458)

### T-C050 — Komposisi dashboard asisten di dokumen layar masih memuat banner dan pemilih tanggal lama
- Dokumen lama & bagian: `project_doc/design/06-screens.md` baris `staff/dashboard` (baris 74, kalimat "Komposisi varian asisten"). Pembanding: `project_doc/design/04-components.md` §14.1 (baris 626) dan §14.2 (baris 628).
- Bukti kode: `resources/js/pages/staff/assistant-dashboard.tsx` (tidak merender `Alert` atau banner), `resources/js/components/assistant-calendar/calendar-toolbar.tsx:102–104`, `resources/js/components/assistant-calendar/calendar-date-title.tsx:6–12`.
- Jenis: dokumen-usang.
- Uraian: baris 74 menyebut alert BOOK-17 di atas kalender dan komponen `DatePickerFilter` pada toolbar. Design/04 §14.1 menyatakan tanpa banner BOOK-17 dan pengingat dipenuhi tombol "N menunggu" serta kotak menunggu. Kode hanya menampilkan tombol "N menunggu" bila N lebih dari 0, dan judul tanggal membuka popover kalender biasa. Bagian baris 74 untuk dashboard dokter dan admin tidak termasuk temuan ini.
- Opsi: (a) Tulis ulang komposisi varian asisten sesuai design/04 §14.1–14.2. (b) Biarkan.
- Rekomendasi: (a), karena tidak ada perubahan kode.
- Dampak bila dibiarkan: pembaca dapat membuat banner BOOK-17 di kalender asisten yang sudah dihapus.
- Asal & tujuan: P4b-06 → `domains/08-assistant-calendar/ui.md` (susunan halaman). Bagian dokter dan admin dari baris yang sama: milik B bila masuk domain 04, atau C sesuai peta A.
- Status: Terjawab (6 Des 2026, jawaban user: (a) susunan dashboard asisten ditulis ulang sesuai tampilan sekarang; D-459)

### T-C051 — Angka dan nomor baris test kalender di dokumen testing tidak cocok dengan berkas
- Dokumen lama & bagian: `project_doc/08-testing.md` §3j (baris 446, 461, 463) dan baris 572.
- Bukti kode: `tests/Browser/AssistantCalendarTest.php` (11 pemanggilan `it(` dan satu dataset dua kasus, sehingga 12 kasus; `wait(11)` di baris 367) dan `tests/Browser/AssistantCalendarV2Test.php` (36 pemanggilan `it(`; `wait(11)` di baris 575, 582, 588, 603).
- Jenis: dokumen-usang.
- Uraian: baris 446 menulis "11 test (10 `it()`)" untuk berkas v1, sedangkan kode memuat 11 `it(` dan 12 kasus. Baris 463 menulis 16, lalu 20, lalu 22 test untuk berkas V2, sedangkan baris 572 dan kode menyebut 36. Nomor baris `wait(11)` pada baris 461 (569, 576, 582, 597) bergeser dari kode (575, 582, 588, 603).
- Opsi: (a) Tulis cakupan dan path penjaga tanpa jumlah tetap di dokumen tujuan; riwayat angka tidak dibawa. (b) Catat jumlah pada commit acuan. (c) Biarkan.
- Rekomendasi: (a), seperti T-C034, karena path dan cakupan lebih stabil daripada jumlah kasus.
- Dampak bila dibiarkan: angka usang menyesatkan saat menghitung cakupan.
- Asal & tujuan: P4b-07 → `domains/08-assistant-calendar/tests.md` dan `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): cakupan dan lokasi test kalender tanpa jumlah; riwayat angka tidak dibawa; D-471)

### T-C074 — Tidak ada test yang membuktikan Spasi membuka panel pada kotak tanpa `can_drag`
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §5a (baris 364 dan 380, "kotak tanpa `can_drag` tetap membuka panel dengan Enter atau Spasi"). Pembanding: `project_doc/design/04-components.md` §14.11 (baris 780, "wajib test … Spasi pada kotak tidak membuka panel").
- Bukti kode: `resources/js/components/assistant-calendar/appointment-card.tsx:81,91–96,117–118` (`preventDefault` pada Spasi hanya bila `canDrag`), `tests/Browser/AssistantCalendarV2Test.php:240,253,259,277,586,598,729,751` (delapan pemanggilan `keys($box, ['Space'])`, semuanya pada kotak berstatus Terdaftar yang bisa diseret dan mengharapkan `CAL_GHOST`) dan `resources/js/components/assistant-calendar/calendar-grid-empty.test.tsx:105` (Spasi pada kotak yang diambil).
- Jenis: lain (celah cakupan test).
- Uraian: Berkaitan dengan T-C045 (D-455): user memutuskan Spasi membuka panel pada kotak tanpa `can_drag` (Menunggu, Selesai, Tidak Hadir). Perilaku itu hanya berasal dari klik bawaan `<button>`, dan tidak ada test Browser maupun Vitest yang menekan Spasi pada kotak jenis itu. Kewajiban test di design/04 dan design/07 hanya berbunyi "Spasi pada kotak tidak membuka panel", sehingga test yang ada (`:240` memeriksa `assertMissing(CAL_DETAIL)`) menjaga arah itu pada kotak yang bisa diseret, dan keputusan D-455 belum punya bukti test.
- Opsi: (a) Tambahkan test Browser untuk Spasi pada kotak tanpa `can_drag` (panel terbuka, tidak ada hantu drag), di pekerjaan test terpisah. (b) Catat celah ini di dokumen tests domain kalender tanpa test baru. (c) Biarkan.
- Rekomendasi: (a), karena keputusan D-455 baru terjaga bila ada test yang gagal saat `preventDefault` ikut diterapkan pada semua kotak; ini perbaikan akar tanpa pengecualian aturan dan tidak mengubah kode produksi. Pekerjaannya terpisah dari pekerjaan dokumen ini.
- Dampak bila dibiarkan: perubahan kode berikutnya yang mencegah Spasi pada semua kotak lolos semua test, sehingga D-455 dilanggar tanpa terdeteksi.
- Asal & tujuan: permintaan A (msg_e87848aa6077, butir 3b) → `domains/08-assistant-calendar/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a) sesuai rekomendasi C: tambah satu test Browser Spasi pada kotak tanpa can_drag di pekerjaan test terpisah; program tidak berubah; D-487)
