# Laporan penyelarasan kalender asisten dan aksesibilitas

| Kunci | Isi |
|---|---|
| Tujuan | Mencatat perubahan, bukti baca, dan hasil pemeriksaan penyelarasan kalender asisten dan rujukan aksesibilitas. |
| Sumber kebenaran | Spec worker A §K, register keputusan user, peta migrasi, `app/Http/Resources/CalendarAppointmentDetailResource.php`, dan `app/Http/Resources/AssistantCalendarResource.php` |
| Diselaraskan pada | `52c8d6b` untuk pembandingan kode, `eed5048` sebagai basis dokumen B dan C |
| Baca bersama | [Spesifikasi kalender](../domains/08-assistant-calendar/spec.md), [Aksesibilitas](../design/06-accessibility.md), [Ketentuan Antrean](../domains/05-queue/spec.md) |

## Bukti baca

- `AGENTS.md` §7 mewajibkan workspace baru buatan Orca untuk pekerjaan yang mengubah berkas. `SOUL.md` A1 mewajibkan bertanya saat sumber bertentangan. `CLAUDE.md` berisi `@AGENTS.md`. `DESIGN.md` memusatkan nilai token di `project_doc/design/02-design-tokens.md`. `project_doc/README.md` mencantumkan D-402 untuk pembagian test Feature, Vitest, dan Browser.
- `kontrak-struktur.md` §4 mewajibkan empat kunci metadata. §8 mewajibkan identitas git user dan satu alur integrasi lokal dokumen. `rencana-disetujui.md` menunda pemindahan hasil ke `project_doc/` dan akar repo sampai ada arahan user.
- Register §3 memuat D-413 untuk risiko sandi awal bersama, D-490 untuk pemecahan UI kalender menjadi tiga berkas, D-529 untuk cakupan praktik kartu di kalender, dan D-537 untuk nama model penelusur. D-520 menetapkan penanda per sesi. D-533 menetapkan saat penanda berakhir, D-534 menetapkan batas per blok jadwal, D-535 mempertahankan nilai toleransi tersimpan saat jadwal dipersingkat, dan D-536 membedakan sesi lintas tengah malam dari sesi lewat.
- Peta P09-075 membawa dialog Pindahkan dan alasan wajib dari `project_doc/design/04-components.md:795–813`. Pp03-sd1-159 membawa kontrak pindah dan mencatat penetapan alasan wajib serta pemberitahuan ke pemilik Pendaftaran. P11-DL2-480 menutup OQ-72 melalui D-434. P09-112 dan P09-113 membawa perilaku keyboard, fokus, dan gerak kalender.
- Domain 08 `spec.md` §4.7 memetakan aksi ke route pemilik. `ui.md` §2.11 merancang kartu pengingat. `ui-calendar-grid.md` §3.1 menempatkan penanda di pita. `ui-panels.md` §3.10 memakai flag aksi dari server. `backend.md` §5 memisahkan props sesi dan JSON detail. `data.md` §2 mencatat sesi lintas tengah malam pada dua kolom. `tests.md` §2 mencatat test yang sudah ada dan pekerjaan test terpisah.
- Domain 03 `spec.md:123–132` memiliki penanda jadwal mundur dan menautkan hari sesi ke Antrean. Domain 05 `spec.md:65–75,119–137` membedakan lewat jam praktik dalam hari sesi dan pasien tersisa saat sesi lewat. Domain 04 `spec.md:164,221–225` menetapkan hak Pindah jadwal dari kartu serta dua jenis isi kartu. `ui.md:120` menjelaskan kapan kartu muncul dan barisnya keluar.
- `teruskan-b-d533-d536.md` butir 4 menyerahkan penyelarasan kalender kepada A. `kesepakatan-keterlambatan.md` §c.6 mengarahkan penanda ke pita dan panel kalender. `catatan-09-open-items.md:113` menetapkan OQ-157 untuk penanda aktif sidebar dan OQ-158 untuk tinggi sel pemilih tanggal mulai 768 px.
- `CalendarAppointmentDetailResource.php:75–94` menilai status, izin, dan syarat aksi tanpa memeriksa hari sesi. `AssistantCalendarResource.php:99–109,137–144,169` memakai `is_running`, menghitung `finished` untuk ketersediaan tindakan, dan membentuk flag kotak tanpa pembatasan hari sesi.
- `project_doc/09-implementation-plan.md` §0 menempatkan pekerjaan test pada tiket yang membuat fitur. `project_doc/06-code-style.md` §F4 menetapkan format pesan commit berbahasa Indonesia.

## Diff per berkas dan cakupan peta

Ukuran memakai KB desimal. Kolom peta menghitung baris lama yang baru dibawa oleh pekerjaan ini terhadap semua baris dengan tujuan langsung ke berkas tersebut. Tugas ini menyelaraskan dokumen yang sudah ada. Migrasi lama tetap pada hasil B/C, termasuk penempatan isi UI ke berkas pecahan sesuai D-490.

| Berkas dalam `project_doc_update/` | KB | Baris peta baru / tujuan | Bagian dan perubahan |
|---|---:|---:|---|
| `design/06-accessibility.md` | 28,37 | 0 / 82 | Hal terbuka. Pasang nomor OQ-157 dan OQ-158 dari register OQ. |
| `domains/08-assistant-calendar/spec.md` | 46,73 | 0 / 84 | §4.7, §4.8, §4.14, §7 dan §8. Jelaskan hari sesi yang diperpanjang, dua aksi untuk pasien tersisa, Selesai untuk Sedang Diperiksa, kartu, dan penanda. Catat selisih kode dan tautkan pekerjaan terpisah (D-434, D-453, D-494, D-514, D-520, D-523, D-524, D-529, D-533, D-536). |
| `domains/08-assistant-calendar/backend.md` | 22,88 | 0 / 32 | §5. Cocokkan penjelasan props, flag kotak, dan aksi JSON detail dengan kode sekarang dan rancangan (D-529, D-533, D-536). |
| `domains/08-assistant-calendar/data.md` | 10,36 | 0 / 0 | §2. Tautkan aturan hari sesi dari penjelasan hari kolom (D-536). |
| `domains/08-assistant-calendar/ui.md` | 34,95 | 0 / 148 | §2.11 dan §5. Tautkan kedua jenis isi kartu ke dashboard Pendaftaran dan batas aksi Terlambat ke spesifikasi kalender (D-514, D-529, D-536). |
| `domains/08-assistant-calendar/ui-calendar-grid.md` | 31,01 | 0 / 0 | §3.1 dan §3.6. Tautkan syarat penanda dan pembatasan urut ulang pasien tersisa (D-523, D-533, D-536). |
| `domains/08-assistant-calendar/ui-panels.md` | 18,63 | 0 / 0 | §3.10. Bedakan tombol pada kode sekarang dari rancangan detail pasien tersisa dan pasien Sedang Diperiksa (D-494, D-533, D-536). |
| `domains/08-assistant-calendar/tests.md` | 19,98 | 0 / 34 | §2. Uraikan test yang diperlukan untuk perpanjangan hari sesi, penanda, kedua jenis isi kartu, izin dan aksi setelah sesi lewat (D-494, D-523, D-529, D-533, D-536). |
| `_proses/laporan-a-selaras.md` | 11,9 | 0 / 0 | Bukti baca, perubahan, pemeriksaan, dan temuan. |

Tidak ada baris peta yang dihapus atau sengaja dilewatkan dari perubahan yang ditugaskan. P11-DL2-480 tetap berstatus tidak disalin sebagai OQ, karena OQ-72 sudah terjawab. Pp03-sd1-159 tetap ditangani di dokumen pemilik, dengan tautan dari §4.7 kalender sesuai catatan peta.

## Pemeriksaan

- `python3 /tmp/toothfairy-a-selaras-check.py` memeriksa path relatif dan anchor heading/HTML seluruh berkas Markdown yang berubah terhadap basis `eed5048`. Hasilnya 0 tautan rusak di luar pengecualian spec §3.4. Tautan ke `09-open-items.md`, termasuk OQ-157, OQ-158, dan pekerjaan kode terpisah, menunggu berkas dari worker A yang memegangnya.
- `git diff --check` dan `git diff --cached --check` memeriksa whitespace. Ruang lingkup diff diperiksa dengan `git diff --name-only eed5048`.
- `wc -c` memastikan setiap berkas yang diubah berukuran di bawah 50 KB. Tidak ada pemecahan berkas.
- Pemeriksaan sisa penanda memakai perintah berikut. Tidak ada hasil untuk “OQ baru”, “nomor belum diberikan”, atau “OQ-xxx”. Ada satu rujukan yang sudah bernomor, OQ-112, dan 13 contoh format D-xx.

```sh
rg -n -i --hidden --glob '!**/_proses/**' '\bOQ baru\b|nomor belum diberikan|menunggu keputusan user|\b(?:OQ|D)[-–‑](?:xxx|xx|\?\?\?|…|\.\.\.)' project_doc_update
```

### Sisa penanda di luar `_proses/`

| Berkas dan baris di `project_doc_update/` | Isi yang cocok |
|---|---|
| `02-architecture-keputusan.md:12` | Format: `D-xx — alasan`. "Alasan tidak tertulis" berarti sumber keputusan tidak menyebut alasan. |
| `03-data-model.md:268` | Format: `D-xx — alasan`. "Alasan tidak tertulis" berarti sumber keputusan tidak menyebut alasan. |
| `04-security-privacy-keputusan.md:12` | Format: `D-xx — alasan satu kalimat`. Keputusan di bagian ini jangan "diperbaiki balik". |
| `07-environments.md:247` | Format: `D-xx — alasan satu kalimat`. Bagian ini mencegah aturan yang sengaja diputuskan "diperbaiki balik". |
| `design/01-principles-brand.md:114` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/02-design-tokens.md:239` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/02-design-tokens-khusus.md:95` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/02-design-tokens-ukuran.md:120` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/03-layout-navigation.md:248` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/03-layout-navigation-sidebar.md:157` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `design/03-layout-navigation-tab.md:75` | Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini. |
| `domains/07-odontogram/spec.md:255` | Format: `D-xx — alasan satu kalimat`. Alasan yang tidak tertulis di sumber dinyatakan demikian. |
| `domains/08-assistant-calendar/spec.md:273` | Format: `D-xx — alasan`. |
| `domains/10-reports-audit/tests.md:112` | **Tanpa uji beban.** Folder `tests/Load/` tidak ada dan tidak ada skrip k6. Target performa rekap (REPORT-09, NFR-08, TC-31 bagian performa, TC-38) belum terbukti dan tidak diuji; jangan menulis bahwa target terpenuhi. Target dan jadwal pengukuran menunggu keputusan user (OQ-112; spec.md §8). |

## Keputusan dan jawaban A

D-22 (author commit), D-434 (alasan pindah), D-453 (pemberitahuan pindah), D-474 (tautan ke pemilik), D-490 (pecahan dokumen), D-494 (hari sesi dan sesi Dibatalkan), D-496 dan D-509 (aturan Panggil), D-514 dan D-529 (kartu), D-520 dan D-523–D-524 (penanda), D-533 (akhir tanda), D-536 (lintas tengah malam dan pasien tersisa).

Pertanyaan `msg_565824594607`: apakah Selesai tetap tersedia untuk Sedang Diperiksa setelah hari sesi berakhir? A memilih (a) dalam `msg_058dedad1a91`: hanya dua aksi bagi pasien tersisa Terdaftar, Terlambat, atau Menunggu. Selesai tetap tersedia di panel detail untuk pasien Sedang Diperiksa sesuai domain 05. A juga menegaskan dua aksi tersebut tersedia di panel detail sesuai hak, selain di kartu.

## Ketidakkonsistenan dan di luar cakupan

- `domains/03-schedule-sessions/spec.md:130` menyatakan tanda hilang saat tanggal lokal berganti. Belum ada kalimat yang menerapkan akhir hari sesi yang diperpanjang pada sesi lintas tengah malam, atau menyebut bahwa tanda tidak relevan pada sesi tanpa pasien. Kalender mencatat kedua dampak tersebut sesuai §K.3.2. Perlu penyelarasan pada dokumen pemilik oleh A/B.
- `domains/04-booking/spec.md:164,223` menyebut pengecualian Pindah jadwal pasien Menunggu dari kartu. Jawaban A juga mencakup panel detail kalender. Rancangan kalender memberi dua permukaan bagi kasus yang sama. Pastikan pekerjaan kode menerapkan pengecualian yang sama pada keduanya.
- `domains/05-queue/spec.md:72` menyatakan tombol Tandai Tidak Hadir pada detail disembunyikan di luar hari sesi. Baris 136 memuat pengecualian untuk pasien tersisa setelah sesi lewat. Kalender mengikuti pengecualian itu secara eksplisit. Kalimat ringkas pada baris 72 dapat diselaraskan oleh A/B.
- Domain pemilik B dan berkas 09 berada di luar cakupan worker ini. Bentuk props, posisi komponen, dan implementasi tetap pekerjaan kode terpisah. Test dan build aplikasi tidak dijalankan karena tugas ini hanya mengubah dokumen.

## Commit

Satu commit lokal `docs(update): selaraskan kalender asisten dan rujukan aksesibilitas`, memakai identitas `git config` user dan tanpa trailer. Ringkasan `git show --stat` mencakup satu berkas aksesibilitas, tujuh berkas domain 08, dan laporan ini. Hash persis dicantumkan di pesan selesai. Hash turut dihitung dari isi laporan, sehingga Git menjadi sumbernya dan dapat menampilkannya bersama author, pesan, dan statistik lewat `git log -1 --format=fuller --stat -- project_doc_update/_proses/laporan-a-selaras.md`.
