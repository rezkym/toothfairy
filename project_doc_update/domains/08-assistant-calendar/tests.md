# Kalender asisten — test

**Tujuan:** Memetakan kebutuhan kalender asisten ke berkas test, menyatakan test wajib keamanan dan tampilan, dan mencatat pola uji khusus kalender (jam beku, polling, drag, penjaga token).
**Sumber kebenaran:** `tests/Feature/Calendar/`, `tests/Feature/Access/IdorTest.php`, `tests/Feature/Appointments/DashboardPendingApprovalsTest.php`, `tests/Feature/Staff/StaffDashboardTest.php`, `tests/Browser/AssistantCalendar*.php`, `resources/js/components/assistant-calendar/**/*.test.tsx`.
**Diselaraskan pada:** `52c8d6b`
**Baca bersama:** [`spec.md`](spec.md), [`backend.md`](backend.md), [`ui.md`](ui.md), `../../06-testing.md` (aturan umum, pola Browser), `../05-queue/tests.md`, `../04-booking/tests.md`.

Jumlah test dan jumlah berkas tidak ditulis di dokumen ini; daftar berkas dan nama test di kode adalah sumbernya. Test dijalankan menurut aturan umum di `../../06-testing.md` (lokal hanya yang terkait; suite penuh di CI).

## 1. TC PRD → berkas test

| Kebutuhan / TC | Yang dibuktikan | Berkas |
|---|---|---|
| Halaman kalender asisten (`spec.md` §3 KAL-01) | Asisten murni mendapat `staff/assistant-dashboard` dengan props kontrak; dokter, admin, Superadmin, dan akun ganda tetap `staff/dashboard`; varian lama mengabaikan query kalender | `tests/Feature/Calendar/AssistantCalendarPageTest.php` (tiga test pertama), `tests/Feature/Staff/StaffDashboardTest.php` |
| Parameter dan sumbu (KAL-02) | Validasi `date`, `view`, `doctor_id`; bawaan Hari/Minggu; sumbu floor/ceil; sumbu bawaan 8–17; zona sumbu = cabang pertama; sesi lintas tengah malam; Cuti dipetakan ke irisan hari | `AssistantCalendarPageTest.php` |
| Kotak dan kotak menunggu (KAL-03) | Urutan `sort_order` lalu `id`; status baris antrean saja; pending terpisah, urut `created_at` lalu `id`; `can_reorder`/`can_reschedule`/`can_drag` per status; pengganti menunggu menghalangi pindah | `tests/Feature/Calendar/AssistantCalendarV2Test.php` |
| Walk-in dan tujuan pindah (KAL-04) | `walk_in` dan `move_target` tersedia hanya bila sesi terbuka, belum selesai, ada sisa kuota, dan izin ada; alasan dari bahasa server berurutan | `AssistantCalendarPageTest.php`, `AssistantCalendarV2Test.php` |
| Detail dan aksi (KAL-05) | Whitelist tanpa NIK/HP/e-mail/alamat/akun; `actions` per status dan Policy; `complete_reason`; `call` salah bila ada pasien lain Sedang Diperiksa; jadwal lama untuk permintaan pindah jadwal | `CalendarAppointmentDetailTest.php`, `CalendarPendingDetailTest.php` |
| Wizard pemeriksaan (KAL-06) | Mode `direct`, `request_change`, `unavailable`; `has_content`; delegasi sebagian dan penuh; `can_manage_visibility`, `can_manage_files`; kunci kontrak tanpa `record_version` dan `latest_change_request` | `CalendarAppointmentDetailTest.php` |
| Riwayat kunjungan (KAL-07) | Kosong bila tidak ada kunjungan lain; kunjungan pendaftaran ini dikecualikan; maksimal 10 + `total`; hanya dalam cakupan; tanpa `internal_note` | `CalendarVisitHistoryTest.php` |
| Otorisasi JSON panel dan TC-36 (cakupan pasangan tepat) | Tamu ke login; tanpa `appointments.manage` 403; di luar cakupan 404; riwayat tanpa `medical-records.view` 403; dokter praktik lain dan Admin cabang lain 404 tanpa data pasien | `CalendarAppointmentEndpointAccessTest.php`, `tests/Feature/Access/IdorTest.php:273–289` (dataset `route JSON kalender asisten`, satu `it()` dua route) |
| BOOK-17 (pengingat) | Hitungan menunggu pada sesi hari ini atau berjalan dalam cakupan; pasangan dokter+cabang tepat; pencabutan langsung tercermin; akun ganda memakai dashboard lama | `AssistantCalendarPageTest.php` (BOOK-17), `tests/Feature/Appointments/DashboardPendingApprovalsTest.php:109` |
| REPORT-01 (rekap per peran) | Dokter/admin: kartu angka dan daftar sesi; asisten murni lewat kalender dengan rekap "N janji temu"; akun ganda dashboard lama | `tests/Feature/Staff/StaffDashboardTest.php` (`component('staff/assistant-dashboard')` untuk asisten murni; baris ±125 `[VERIFIKASI]` belum dicek ulang) |
| QUEUE-02 (urut ulang dengan alasan) | Drag dalam sesi, "Atur urutan" di panel daftar sesi, dialog "Ubah urutan" | `tests/Browser/AssistantCalendarV2Test.php`, `panels/session-list-panel.test.tsx` |
| MED-04, MED-06, MED-08 (permintaan perubahan, delegasi, visibilitas dari wizard) | Mode wizard sesuai izin dan delegasi; simpan sebagian berurutan PATCH lalu permintaan | `CalendarAppointmentDetailTest.php`, `tests/Browser/AssistantCalendarTest.php`, `panels/exam-wizard-panel.test.tsx` |
| NFR-01 (tanpa gulir halaman di 390/768/1440) | Browser 390/768/1440 tanpa gulir mendatar halaman; ±8 jam terlihat di 1440×900 | `tests/Browser/AssistantCalendarTest.php`, `AssistantCalendarV2Test.php` |
| NFR-08 (query konstan) | Anggaran query halaman, penyusun, detail, pending, riwayat (nilai di [`data.md`](data.md) §2) | `AssistantCalendarPageTest.php`, `CalendarAppointmentDetailTest.php`, `CalendarPendingDetailTest.php`, `CalendarVisitHistoryTest.php` |

Aturan yang dimiliki domain lain dan dites di sana (kalender hanya memanggil): persetujuan dan penolakan, pindah jadwal dan notifikasinya, kuota Tidak Hadir kembali ke sesi (`../04-booking/tests.md`, `../05-queue/tests.md`); pencarian pasien di panel walk-in (`../04-booking/tests.md`).

## 2. Test wajib keamanan/tampilan

### Keamanan

1. JSON detail dan riwayat tidak memuat NIK, nomor HP, e-mail, alamat, tanggal lahir, akun, `internal_note`, atau `odontogram` (`CalendarAppointmentDetailTest.php`, `AssistantCalendarPageTest.php`, `CalendarVisitHistoryTest.php`).
2. Dua route JSON panel masuk matriks IDOR dan menjawab 404 untuk dokter praktik lain, Admin cabang lain, dan ID yang tidak ada, tanpa membocorkan nomor referensi atau identitas, dan tanpa menulis `appointment_events` atau `activity_log` (`IdorTest.php:273–289`).
3. Cakupan: dokter, cabang, dan sesi di luar cakupan atau sesi dibatalkan tidak terkirim; sesi di luar cakupan tidak pernah menjadi tujuan pindah (`AssistantCalendarPageTest.php`, `AssistantCalendarV2Test.php`).
4. Dokter murni tidak dapat memindahkan jadwal: `move_target` forbidden, `can_reschedule` salah, `actions.reschedule` salah (`AssistantCalendarV2Test.php`, `CalendarPendingDetailTest.php`).
5. Tanpa `queue.manage` kotak dan sesi tidak dapat diurutkan tetapi pindah jadwal tetap boleh (`AssistantCalendarV2Test.php`).
6. Anggaran query pada lima titik (`data.md` §2) menjaga tidak ada N+1 terhadap dokter, sesi, pasien, lampiran, permintaan, delegasi, dan kunjungan.
7. Jadwal lama pada permintaan pindah jadwal dikirim sebagai ringkasan tanpa id, identitas, catatan, atau alasan pembatalan, termasuk bila jadwal lama di luar cakupan pengguna (`CalendarPendingDetailTest.php`; kasus di luar cakupan bertanda `[VERIFIKASI]` pada judul test di kode).

### Tampilan (Browser, `tests/Browser/AssistantCalendarTest.php` dan `AssistantCalendarV2Test.php`)

1. Lebar 390, 768, dan 1440 tanpa gulir mendatar pada halaman; Minggu memuat tujuh kolom di bingkai 1440 tanpa geser.
2. Skala 80 px per jam; ±8 jam terlihat di 1440×900; pita tanpa region gulir; kotak 32 px (desktop) dan 44 px (ponsel); celah panel bertumpuk 12 px dan intip 112 px.
3. Sesi tanpa latar, garis, atau radius; latar kotak memakai token `-soft` status; sesi kosong tidak terlihat saat diam dan muncul samar saat drag.
4. Aturan muat: label sesi beririsan utuh; nama setiap kotak ≥ `NAME_MIN_PX` (48 px) pada 390/768/1440; ringkasan selalu menyebut jumlah "N pasien"; teks status tampak di semua kotak sesi atau tidak sama sekali; sumbu Hari mengikuti kolom yang tampil.
5. Keyboard: Tab ke kotak, panah antar kotak, Enter membuka panel Detail, Esc menutup panel teratas dan fokus kembali ke pemicu; drag keyboard (Spasi mengambil, panah mengubah urutan atau sesi, Enter melepas ke dialog, Esc membatalkan); pengumuman `aria-live` diperiksa lewat region `DndLiveRegion`.
6. Drag pointer: urut ulang dalam sesi, pindah ke sesi dokter lain, tujuan terlarang tidak menyala dan kotak kembali, sesi kosong sebagai sasaran, pembatalan menghilangkan sesi kosong lagi.
7. Polling: reload berkala tidak memutus panel yang terbuka dan memperbarui kotak di belakangnya; reload dijeda selama dialog Pindahkan dan selama drag, lalu berjalan lagi setelah "Kembali".
8. Alur klik: kotak → Detail (skeleton lalu isi) → wizard langkah 1 → Lanjut → langkah 2 → riwayat bertumpuk → Batal; simpan wizard `direct` sebagian memicu PATCH lalu permintaan perubahan dan tombol berubah menjadi "Edit catatan pemeriksaan"; aksi status dari dropdown mengubah kotak tanpa pindah halaman; pindah sesi dari "Pindahkan…" menampilkan pendaftaran pengganti dan panel Detail tetap terbuka.
9. Walk-in: slot "Daftarkan" tampak saat hover atau fokus → panel walk-in → daftar pasien → ringkasan hasil; kuota penuh menampilkan alasan server saat hover atau fokus dan selalu di `title`/`aria-label`.
10. Stepper wizard: keadaan akhir setelah Lanjut, `aria-current` hanya pada langkah aktif, dan reduced motion mematikan gerak.

Test Browser untuk perilaku tombol Spasi dan Enter pada kotak janji temu menurut aturan di `spec.md` §4 (Spasi membuka panel pada kotak tanpa `can_drag`, Spasi mengambil kotak `can_drag`, Enter membuka panel di luar drag, Spasi/Enter melepas dan Esc/Tab membatalkan saat drag): belum ada, direncanakan sebagai satu test Browser; lihat `09-open-items.md`. Test Browser keyboard yang ada memeriksa sisi pengambilan pada kotak `can_drag` (`AssistantCalendarV2Test.php` keyboard "Spasi mengambil").

Penjaga token (Vitest, `calendar-source.test.tsx`): memeriksa kelas Tailwind dan token pada berkas langsung di folder kalender dan `pages/staff/assistant-dashboard.tsx` (`calendar-source.test.tsx:8–21`, hanya entri berkas). Folder `panels/` (puluhan berkas) tidak dipindai dan satu grid arbitrer masih ada di `panels/walk-in-panel.tsx:124`; keduanya pekerjaan kode terpisah, lihat `09-open-items.md`.

Bagian keterlambatan (menunggu hasil sesi keterlambatan): test tone dan ikon status Terlambat di kalender, `can_reorder`/`can_reschedule` untuk status Terlambat (`AssistantCalendarV2Test.php:67`, dataset per status), dan `actions.check_in`/`actions.restore` untuk Terlambat (`CalendarAppointmentDetailTest.php:94`) mencatat keadaan sekarang; harapannya dapat berubah setelah sesi keterlambatan.

## 3. Pola khusus domain

1. **Jam beku.** `calFreezeClock()` (`tests/Browser/AssistantCalendarHelpers.php:56`) dipanggil di `beforeEach` berkas Browser kalender: `travelTo` ke 12.00 WIB pada tanggal WIB hari ini (`CAL_FROZEN_TIME = '12:00:00'`), berlaku untuk server dan setiap permintaan browser karena Pest Browser melayani dari proses PHP yang sama. Masa sesi diperpanjang ke 24 jam (`session.lifetime`) agar cookie `XSRF-TOKEN` tidak dibuang browser (jam nyata) setelah 14.00.
2. **Polling lebih lama dari batas assertion.** Interval polling kalender 10 detik (`POLLING_INTERVAL_SLOW_MS`, `hooks/use-polling.ts:5`) melebihi batas assertion Pest Browser 5 detik; test polling memakai `wait(11)` agar tepat satu siklus penuh (`AssistantCalendarV2Test.php:573–575`), bukan jeda tebakan. Test jeda polling membuktikan isian dialog dan hantu drag tetap utuh sepanjang satu siklus.
3. **Drag di Pest Browser.** Plugin tidak membuka API mouse tingkat rendah. Helper `tests/Browser/AssistantCalendarHelpers.php` membaca properti privat Pest (`$this->page`, `$this->guid`) lewat closure (`:208–209`) dan membaca pengumuman `@dnd-kit` dari elemen berawalan id `DndLiveRegion` (`CAL_DND_LIVE`, `:68`). Ketergantungan ini rapuh terhadap pembaruan Pest Browser dan harus dicek ulang saat paket dinaikkan.
4. **Keadaan "selesai bergerak".** Berkas yang membuka dialog atau sheet menunggu keadaan akhir lewat konstanta `*_SETTLED` (ekspresi JS): elemen ada, atribut `data-state="open"`, dan animasi di dalam elemen sudah berhenti; bukan jeda tetap. `CAL_DIALOG_SETTLED` (`:253`) memeriksa dialog Pindahkan dan memastikan hantu drag sudah hilang. Esc pada "Kembali" menutup dialog Pindahkan saja; panel Detail di belakangnya tetap terbuka.
5. **Selector.** Elemen diacu lewat `data-test` (mis. `calendar-frame`, `calendar-panel-detail`, `move-appointment-dialog`, `calendar-drag-ghost`, `calendar-empty`); konstanta `CAL_*` di helper adalah satu-satunya tempat string selector berulang. `CAL_ACTIVE` membaca `data-test` elemen yang fokus.
6. **Vitest drag keyboard.** Test drag keyboard memakai timer palsu yang dimajukan secara pasti dan `waitFor` tanpa jeda tetap (`calendar-drag.test.tsx`, `calendar-grid-drag.test.tsx`), karena penyangga tombol keyboard menahan kode papan ketik dan panah lalu membuangnya bila drag tidak aktif.
7. **Vitest geometri.** `calendar-geometry.test.tsx` menjaga invarian aturan muat (`fitSessionBoxes`, `foldToWidth`, `dayAxis`, `assignLanes`, `columnGaps`): isi tidak pernah melebihi tinggi sesi, nama kotak ≥ 48 px, dan hasil tidak bergantung pada jumlah pasien tersembunyi. `calendar-grid*.test.tsx`, `calendar-toolbar.test.tsx`, `calendar-url.test.tsx`, `appointment-card.test.tsx`, `pending-appointment-card.test.tsx`, `use-calendar-reload.test.tsx`, dan `assistant-dashboard*.test.tsx` mengelompokkan sisanya; folder `panels/` memiliki test per panel dan dialog (`appointment-detail-panel`, `exam-wizard-panel`, `exam-stepper`, `move-appointment-dialog`, `session-list-panel`, `visit-history-panel`, `walk-in-panel`, `use-panel-stack`, `calendar-panels*`, `use-approve-appointment`).
8. **Pemulihan fokus.** Regresi fokus dijaga: menutup panel, tumpukan panel, dan pemicu fokus terakhir (`use-panel-stack.test.tsx`, `calendar-panels-stack`, `assistant-dashboard-focus-race.test.tsx`); saat tumpukan kosong, fokus hanya dipulihkan ke pemicu bila fokus hilang, pindah ke `body`, atau masih berada di panel.
9. **Peran dalam test.** Asisten dibuat dengan factory `User::factory()->assistantOf($doctor, $branch)` (assignment aktif); akun ganda dengan tambahan `assignRole('doctor')`. Data uji berasal dari factory dan helper Browser, bukan dari seeder uji visual (`data.md` §5).
10. **Tanpa angka tetap di dokumen.** Dokumen ini tidak menyebut jumlah test atau jumlah kasus; yang dijaga adalah daftar perilaku di §2 dan nama test di berkas.
