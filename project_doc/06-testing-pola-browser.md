# 06 — Testing: Pola Browser

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana test Pest Browser (Playwright) ditulis: pola K1, penantian, keyboard, warna terhitung, selector, tabel, sheet, jam beku. |
| Sumber kebenaran | `tests/Browser/`, `tests/Pest.php` (helper `tabUntilFocused`, `activeElementFocusRing`, `textColorIsDangerForeground`), `phpunit.xml` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [06-testing.md](06-testing.md) (berkas induk), [06-testing-konvensi.md](06-testing-konvensi.md), [design/06-accessibility.md](design/06-accessibility.md) |

Berkas ini adalah isi bagian **Pola Browser** dari [06-testing.md](06-testing.md); dipecah agar ukuran berkas tetap terbaca.

## Pola Browser

### Prasyarat

- Plugin `pestphp/pest-plugin-browser` (`require-dev`) dan `playwright` (`devDependencies`). Langkah pemasangan yang tercatat [VERIFIKASI]: `composer require pestphp/pest-plugin-browser --dev`, `npm install playwright@latest`, `npx playwright install`. `npx playwright install` mengunduh browser ke cache Playwright **per mesin** (di luar repo); jalankan sekali per mesin, ulangi bila unduhan terputus. `.npmrc` berisi `ignore-scripts=true`, jadi `npm ci` tidak mengunduh browser. Prasyarat mesin: [07-environments.md](07-environments.md) §Lokal.
- Fungsi `visit()` di Pest inti adalah stub: bila plugin belum terpasang ia hanya menampilkan petunjuk instal, jadi keberadaannya bukan tanda plugin ada.
- `tests/Browser/Screenshots` dan `tests/Browser/Traces` diabaikan Git (`.gitignore`).
- Pest Browser menjalankan **aset hasil `npm run build`**, bukan sumber `.tsx`. Jalankan build sebelum test Browser (dan setelah menarik `staging`).
- Plugin Pest Browser dan langkah Playwright yang belum tertutup (nama paket, langkah pemasangan): [VERIFIKASI] diperiksa di pekerjaan terpisah, dicatat di [OQ-133](09-open-items.md#oq-133).

### Kapan Browser dipakai

Browser hanya untuk:

1. alur kritis ujung ke ujung;
2. tampilan terhitung (ukuran, warna, scroll);
3. keyboard dan fokus;
4. integrasi yang tidak dapat dibuktikan Feature atau Vitest.

*Isi* halaman (teks, judul, kolom, kalimat kosong, badge, atribut) bukan alasan menulis test Browser: itu Vitest halaman + Feature `assertInertia`. Berlaku untuk test baru dan test yang disentuh; memangkas atau memindahkan test Browser yang sudah ada adalah pekerjaan terpisah. Bila ragu menggabung atau menghapus test, anggap wajib dipertahankan.

### Pola K1: satu kunjungan, tiga lebar

- Lebar uji: **390** (ponsel), **768**, **1440** (desktop); tinggi bawaan 900 (contoh `resize(1440, 900)`).
- Satu `it()` tanpa dataset lebar. Halaman dan fixture dibuat sekali; tiap lebar berurutan `$page->resize($lebar, 900)` lalu `refresh()` (atau `navigate($url)` bila halaman perlu dibuka ulang per lebar), kemudian seluruh asersi. Setiap `expect` menyebut lebar dalam pesan (`"lebar {$width}"`).
- State yang terbawa antarlebar (data DB, pembatas laju, dialog atau sheet, galat form) dikembalikan atau halaman dibuka ulang.
- Tiga kunjungan (dataset lebar atau tiga `it()`) digabung ke satu `it()` dengan judul yang memuat semua ID sumber. Digabung hanya bila asersi dan fixture sama; `it()` yang membuktikan hal berbeda tidak digabung.
- API viewport: `$page->resize(lebar, tinggi)` atau `visit(...)->on()->mobile()` (perangkat bernama seperti `->on()->iPhone14Pro()`); tanpa `on()`, `visit()` memakai viewport desktop.
- Contoh: `tests/Browser/ResponsiveLayoutTest.php` (halaman utama tiap role: tanpa scroll horizontal, lebar dokumen ≤ lebar layar), `tests/Browser/ButtonOutlineTest.php`.
- Perilaku tabel bergantung pada lebar container tabel (container query), bukan hanya viewport. Test tetap memakai tiga lebar viewport; harapan per ambang container: [design/04-components/04-data-table.md](design/04-components/04-data-table.md) §Layout container; breakpoint: [design/02-design-tokens.md](design/02-design-tokens.md) §11.
- Daftar nilai (mis. 38 token warna) diperiksa dalam satu kunjungan: kumpulkan selisih per nama lalu satu `expect(...)->toBe([])` (contoh `tests/Browser/DesignTokenTest.php`).

### Penantian: tanpa jeda tetap

- Pakai asersi Pest Browser yang diulang otomatis (`assertScript`, `assertSee`, …), bukan `->wait()`. Pengecualian sah hanya dengan alasan tertulis di komentar.
- **Animasi sheet atau dialog:** berkas yang membuka sheet/dialog mendefinisikan konstanta `*_SETTLED` berisi ekspresi JS yang benar bila (a) elemen yang dituju ada (untuk sheet, `data-state="open"`; untuk dialog tertentu tepat satu dialog dan overlay-nya) dan (b) semua animasi **di dalam elemen itu** tidak `running` (`getAnimations({ subtree: true })` pada elemen itu, bukan `document.getAnimations()`). Dipakai lewat `assertScript(NAMA_SETTLED)`, diulang otomatis. Animasi seluruh dokumen tidak dipakai sebagai syarat. Tidak ada `->wait()` untuk animasi. Contoh nama: `INVITES_SHEET_SETTLED`, `INVITE_DIALOG_SETTLED`, `CONTROL_SIZE_SHEET_SETTLED`, `NO_SHOW_DIALOG_SETTLED` (`tests/Browser/StaffQueueShowTest.php:229`), `CAL_DIALOG_SETTLED` (`tests/Browser/AssistantCalendarHelpers.php:253`); contoh per domain: [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §3 dan [05-queue/tests.md](domains/05-queue/tests.md) §3.
- **Klik pada isi yang masih bergerak:** Playwright mengulang klik pada tombol yang belum diam dengan menggulir halaman secara paksa, sehingga posisi gulir sesudahnya bergantung pada kecepatan mesin. Test yang memeriksa apa yang terlihat di layar menunggu animasi elemen **dan** gulir halus halaman selesai sebelum klik pertama (contoh: `PROBING_PANEL_SETTLED` di `tests/Browser/ClinicalVersionConflictTest.php`).
- **Polling kalender:** interval polling kalender 10 detik (`POLLING_INTERVAL_SLOW_MS`) lebih panjang dari batas asersi Pest Browser (5 detik), sehingga test polling kalender memakai `wait(11)` dengan alasan tertulis di komentar (`tests/Browser/AssistantCalendarTest.php:420`; `AssistantCalendarV2Test.php:614,621,627,642`). Interval tidak boleh dipercepat di kode produksi demi test. Rincian: [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §3.
- **Font:** pengukuran tata letak yang bergantung huruf menunggu `document.fonts.ready`; font di-host sendiri dengan `swap` dan preload subset latin. Test preload huruf memeriksa sumber font; test tinggi kartu (termasuk kartu NFR-01) membandingkan tinggi **hanya pada kartu sebaris**, sesudah huruf termuat. Bila huruf bundel belum termuat, tinggi kartu bergantung pada huruf cadangan runner.
- **Konfirmasi UI yang menunggu data:** assertion menunggu keadaan akhir, bukan waktu.

### Keyboard saja

Test yang menyebut "keyboard saja" memulai dari awal halaman dan menekan Tab dengan `tabUntilFocused($page, 'data-test', $max = 80)` (`tests/Pest.php:124`): loop Tab sampai sasaran terfokus, dengan batas atas tetap; pesan gagal menyebut elemen terakhir yang terfokus. Memfokuskan elemen lewat JS (`element.focus()`) **bukan bukti keyboard**; boleh hanya untuk menyiapkan keadaan awal pada test yang bukan tentang urutan Tab, dengan alasan di komentar. Alur booking diselesaikan dengan keyboard saja dan fokus terlihat; error validasi tampil di bawah field dan terhubung `aria-describedby`; dialog menutup dengan Esc; fokus kembali ke pemicu. Standar: [design/06-accessibility.md](design/06-accessibility.md).

**Memilih item menu dengan keyboard:** pindah fokus di menu Radix memakai panah dan `Home`/`End`, bukan ketikan huruf berurutan. Typeahead Radix hanya mengingat huruf selama 1 detik, sedangkan `keys()` Pest menekan satu tombol per aksi Playwright, sehingga hasil ketikan dua huruf bergantung jeda dan bisa salah pilih bila mesin sibuk (item "Undangan asisten" juga berawalan "U"). Setiap perpindahan fokus diperiksa dengan `assertScript('document.activeElement.textContent', '<teks item>')`, yang diulang otomatis sampai nilai akhir. Satu huruf yang unik di menu boleh dipakai (contoh `n` untuk "Nonaktifkan"). `keys()` memfokuskan elemen sasaran lebih dulu, jadi tombol dikirim ke `html > body` agar fokus tetap di item menu. Contoh: `tests/Browser/DoctorStatusBranchFlowTest.php:105–126` (pengelolaan dokter: Enter membuka menu, `ArrowDown` ke "Nonaktifkan", `Home` kembali ke "Ubah cabang praktik", Enter membuka dialog, Tab tetap di dalam dialog, Escape mengembalikan fokus ke menu baris dengan cincin fokus). Test wajib pengelolaan dokter: [02-access-organization/tests.md](domains/02-access-organization/tests.md) §2.

### Cincin fokus dan warna terhitung

- Cincin fokus diperiksa lewat helper bersama di `tests/Pest.php`: `activeElementFocusRing()` dan `DESIGN_FOCUS_RING` (outline solid 2 px, jarak 2 px, warna token `--ring`), dipakai dengan `$page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)`; bukan helper per berkas. Warna dibaca lewat canvas 1×1 agar format browser (oklch atau rgb) tidak berpengaruh. Nilai warna cincin: [design/02-design-tokens.md](design/02-design-tokens.md).
- Warna yang berasal dari token dibandingkan sebagai **warna terhitung** dengan elemen probe sementara berwarna `var(--token)` lalu `getComputedStyle(...).color`, bukan nama kelas Tailwind. Helper bersama: `textColorIsDangerForeground($selector)` (teks merah tombol outline pemicu aksi merusak). Pakai `assertScript(..., true)` karena tombol memakai `transition-colors`. Helper baru untuk token lain mengikuti bentuk yang sama.

### Tangkapan layar dan bukti merah

- `->screenshot()` tanpa asersi dilarang: tangkapan layar tersimpan di `tests/Browser/Screenshots/` yang menjadi artifact kegagalan CI; berdiri sendiri ia menulis berkas pada tiap run dan mencemari artifact. Bukti kegagalan datang dari asersi yang gagal (Pest menyimpan tangkapan layar sendiri).
- Bukti merah test Browser yang membaca `.tsx` memakai sabotase terkompilasi: setelah merusak `.tsx` **wajib `npm run build`** sebelum test, dan sekali lagi setelah memulihkan sumber; log merah harus gagal **di asersi yang dituju**, bukan karena galat lain (aset lama, server, Playwright). Log merah dari sumber yang belum dibangun bukan bukti.

### Selector

- Atribut `data-test` (di Pest Browser `@nama`).
- Tombol utama: `button[data-variant="default"]`. Pemicu menu `DropdownMenuTrigger asChild` memakai `data-slot="dropdown-menu-trigger"`, jadi jangan menambah `[data-slot="button"]`. Contoh pemicu menu Ekspor laporan: `main button.bg-primary` ([10-reports-audit/tests.md](domains/10-reports-audit/tests.md) §2).
- Paginasi: tombol di `[data-test="{id}-pagination"]` lewat nama aksesibel ("Ke halaman pertama/sebelumnya/berikutnya/terakhir", "Ke halaman N"); rentang "1–10 dari N" di `[data-test="{id}-pagination"] [data-slot="pagination-range"]`. Bar info di atas tabel dan selector `-info` tidak ada.
- Kolom cari: `form[role="search"] input` (tanpa tombol Cari di tabel).
- Warna cincin dan nilai token: lihat atas.

### Data Table di Browser

- Judul kolom yang dapat diurutkan tertulis dua kali di `<th>` (tombol ≥ 768 px dan `<span class="md:hidden">` untuk ponsel), sehingga `assertSeeIn('… thead', 'Judul')` melanggar strict mode Playwright. Pakai `thead [aria-label="Urutkan {judul}"]` atau satu `assertScript` atas `thead.textContent`.
- Tombol aksi baris: `tbody button:not([role="checkbox"])` (kotak pilih berperan `role="checkbox"`).
- Klik urut dua kali berurutan menunggu navigasi lebih dulu (`assertQueryStringHas(..., 'asc')` di antara dua klik) karena klik kedua dapat berbalapan dengan navigasi Inertia; arah dibaca setelah navigasi.
- Tabel kosong tetap dirender sebagai tabel: `<Table>` dengan `<TableHeader>` (judul kolom) dan satu baris `TableEmpty` berisi keadaan kosong (`resources/js/components/data-table/data-table.tsx:235–236,264–265`). Judul kolom dan pemilih urut karena itu tetap ada tanpa baris data.
- Paginasi baris bawah: `DataTableBottomBarTest` (1440, 390, 768; tombol 44/32 px; urutan Tab; tanpa `-info`). Bar atas: `DataTableTopBarTest` (390/768/1440 pada `admin/audit-log`, `staff/patients`, `staff/assistants`, `staff/approvals`: letak ≤ 1 px, urutan DOM = tampilan, urutan Tab, target 44 px, label tidak terpotong, per-page ke halaman 1, tanpa gulir, tanpa galat konsol). Pemilih "Baris per halaman" memakai `[data-slot="data-table-per-page"]` dan, di toolbar dua baris, `[data-slot="data-table-controls"] > :nth-child(1) [role="combobox"]`; di ponsel tepi kanan pemilih sama dengan tepi kanan bingkai (juga pada tabel kosong). Perilaku: [design/04-components/README.md](design/04-components/README.md).
- Urutan Tab per halaman: [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §2 (`PatientVisitsTest`, `StaffPatientShowTest`) dan [01-auth-account/tests.md](domains/01-auth-account/tests.md) §3 (`StaffPatientIndexTest`).

### Bingkai tabel dan ukuran target sentuh

- Lebar tabel diperiksa pada bingkai `[data-slot="table-frame"]` (bergulir di dalam bingkai tanpa menggeser halaman); cincin fokus dihitung dari `getBoundingClientRect` elemen terfokus terhadap bingkai. `$page->script()` hanya menerima satu string JS dan tidak meneruskan argumen: sisipkan nilai lewat `sprintf` atau `'('.FN.')('.json_encode($selector).')'`.
- `tests/Browser/TableFrameEmptyStateTest.php`: bingkai berbingkai dan bergulir di dalam, keadaan kosong tetap berbentuk tabel, Tab berulang dengan jarak cincin, paginasi di luar batas (`?page=99`). Perilaku: [design/04-components/README.md](design/04-components/README.md).
- Harapan lebar di ponsel mengikuti lembar inset tema (`px-2` 8 px di `layouts/app/app-sidebar-layout.tsx` ditambah padding lembar `p-4` 16 px per sisi), bukan lebar layar penuh: tombol "Teks persetujuan baru" di 390 px selebar ≥ 390 − 2 × (8 + 16) − 2 px (`tests/Browser/ConsentTextManagementFlowTest.php:16–21,190–191`), dan bar aksi `patient/appointments/show` selebar lembar inset hanya di ponsel (`tests/Browser/PatientAppointmentShowTest.php:438,461`). Aturan tata letak: [design/03-layout-navigation.md](design/03-layout-navigation.md) §2.3 Lembar konten dan §3 Kerangka pasien ponsel (di bawah 1024 px).
- Ukuran target sentuh: di ponsel (390) tautan nama di baris tabel dan kontrol memenuhi 44 px; di ≥ 768 px tautan nama 24 px dikecualikan dari batas 40 px. Pengukuran: `tests/Browser/ControlSizeCleanupTest.php` dengan baris data, diperluas ke pemicu `select` dan kotak pilih. Tabel daftar tidak memakai kotak pilih kecuali halaman yang memang memakai aksi massal. Lebar 768 dan 1024 px untuk tautan nama: [OQ-51](09-open-items.md#oq-51). Standar: [design/06-accessibility.md](design/06-accessibility.md).

### Sheet dan dialog: tanpa gulir samping

Asersi `scrollWidth <= innerWidth` pada dokumen tidak cukup untuk sheet atau dialog. Periksa juga wadah gulir sheet (`scrollWidth <= clientWidth`), tepi kanan tiap field ≤ tepi kanan sheet, dan pakai fixture bernama panjang (±60 karakter). Pada `Select`: `text-overflow: ellipsis` dan daftar pilihan di dalam layar. Contoh `tests/Browser/FormSheetLongSelectTest.php` (probe `LONG_SELECT_PROBE`; sheet Minta izin edit, Beri delegasi, Tambah jadwal, Buat sesi manual; K1 di 390/768/1440). Sheet yang tidak dicakup dan alasannya: sheet dengan opsi pendek atau yang memakai kit yang sama dengan sheet yang sudah dicakup.

Pengecualian pembungkus: tiga test memakai `Select` yang **membungkus** (sesi antrean, posisi pada dialog Pulihkan, nama panjang di 390): lebih dari satu baris, tanpa ellipsis, `whiteSpace: normal`, nama aksesibel memuat nama lengkap, lebar 390/768/1440 dalam loop K1 dengan `LONG_SELECT_SHEET_SETTLED`. Test antrean: [05-queue/tests.md](domains/05-queue/tests.md) §3. Test delegasi dan jadwal: [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §3 dan [03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md) §3. Unit: Vitest `ui/select.test.tsx` (`min-w-0`, `truncate`, `SelectItem` membungkus, lebar maksimum konten).

### Jam beku dan sesi

Test kalender asisten membekukan jam ke 12.00 WIB pada tanggal WIB hari ini lewat `calFreezeClock()` (`tests/Browser/AssistantCalendarHelpers.php:56`, dipanggil di `beforeEach`); `session.lifetime` test 24 jam; jam browser tetap nyata. Data test Browser untuk sesi "hari ini" dibuat tanpa menyeberang tengah malam WIB (D-798): jam mulai tidak digeser dengan `addHours` dari `now()` ke hari berikutnya; dua sesi dokter yang sama dibuat pendek dan berurutan (tidak beririsan, dan sesi kedua mulai sebelum sekarang), bukan digeser jam ke depan. Selector `data-test` kalender (`calendar-frame`, `calendar-panel-*`, `calendar-count`); sesi dibuat pada hari lokal cabang WIB. Rincian: [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §3.

Pola kedua membekukan tanggal peramban: `freezeBrowserDate()` (`tests/Browser/DateFieldHelpers.php:99`, skrip JS di baris 79) mengganti `Date` di halaman sehingga `new Date()` tanpa argumen dan `Date.now()` mengembalikan satu saat tetap. Dipanggil sesudah `refresh()` dan sebelum komponen yang membaca "hari ini" dirender, dan dipasangkan dengan `travelTo()` pada saat yang sama supaya batas `min` dan `max` dari server sejalan dengan "hari ini" di peramban. Saat yang dibekukan dipilih di bulan mendatang supaya cookie sesi tidak kedaluwarsa. Contoh pemakai: `tests/Browser/FormDateFieldFooterTest.php` (`travelTo()` di baris 234, `freezeBrowserDate()` di baris 244).

Memilih tanggal di `DateField` memakai `pickDate()` (`tests/Browser/DateFieldHelpers.php:34`). Selisih ke bulan tujuan dihitung sebagai satu angka total bulan bertanda, `(tahun tujuan − tahun fokus) × 12 + (bulan tujuan − bulan fokus)`. Tahun penuh (hasil bagi 12, dibulatkan ke nol) berpindah dengan keyboard kalender (Shift+PageDown atau Shift+PageUp), jadi tujuan jauh seperti 2036, 2099, atau 2020 tetap cepat. Sisa bulan (kurang dari 12) berpindah dengan mengklik tombol "Ke bulan berikutnya" atau "Ke bulan sebelumnya" di kalender (`button[aria-label=…]` di dalam `[data-slot="popover-content"]`), seperti petugas, dan tiap klik ditunggu sampai kalender menampilkan bulan tujuannya lewat `assertScript`. Alasannya: keyboard kalender tidak memindahkan fokus ke hari di luar `min` atau `max`, sedangkan tombol bulan tidak dibatasi keduanya; isian "Berlaku sampai" delegasi punya `max` hari ini + 30 hari, sehingga PageDown ke bulan yang lewat `max` tidak bergerak. Hari tujuan di luar `min` atau `max` nonaktif, jadi klik harinya gagal. Isian "Berlaku sampai" delegasi hanya punya `max`, sehingga tanggal lampau seperti `2020-01-01` tetap bisa diklik lalu ditolak server dengan galat "Berlaku sampai harus di masa depan." (`StaffDelegationsIndexTest`, `AssistantDelegationsIndexTest`). Dropdown "Pilih tahun" dan "Pilih bulan" (tanggal lahir) dipakai bila ada. Bukti lintas tahun: `tests/Browser/FormDateFieldTest.php` (judul diawali `D-924, D-761`), jam server dan peramban dibekukan di 22 Desember 2036 lalu memilih 1 Januari 2037.

### Polling di Browser

Test polling membuktikan: angka atau antrean berubah tanpa muat ulang; fokus **dan** posisi elemen fokus di viewport tetap setelah ≥ 2 siklus (diukur dari elemen fokus, bukan `scrollY`); mode "Atur urutan" tidak dibuang polling; kartu "Antrean hari ini" `aria-live="polite"` pada angka yang dilayani; tanpa nama pasien lain (`tests/Browser/QueuePollingTest.php`). Tanpa `->wait()`: tunggu ≥ 2 siklus dengan asersi berulang (indikator `[data-test="freshness-indicator"][data-state="fresh"]`). Letak polling di halaman: [05-queue/ui.md](domains/05-queue/ui.md) §5 dan [03-schedule-sessions/ui.md](domains/03-schedule-sessions/ui.md) §5; arsitektur: [02-architecture.md](02-architecture.md) §Polling.

### Navigasi dan akses keyboard

Sidebar bersarang (induk dan anak, chevron, item aktif, izin), tab ber-URL (tautan ber-query, riwayat browser, pemulihan tab setelah simpan), dan fokus sheet diuji dengan kombinasi Vitest (`app-sidebar.test.tsx`, `app-sidebar-nested.test.tsx`) dan Browser asap (klik menu membuka halaman). Aturan komponen: [design/03-layout-navigation-sidebar.md](design/03-layout-navigation-sidebar.md) §2.1 Sidebar dan [design/03-layout-navigation-tab.md](design/03-layout-navigation-tab.md) §7 Tab; semantik navigasi dan fokus sheet: [design/06-accessibility.md](design/06-accessibility.md). Panel profil pasien petugas dan tab: [03-schedule-sessions/ui.md](domains/03-schedule-sessions/ui.md) §3 dan [01-auth-account/ui.md](domains/01-auth-account/ui.md) §2; resolver layout dan menu: [04-booking/ui.md](domains/04-booking/ui.md) §4 dan §6, [06-clinical-records/ui.md](domains/06-clinical-records/ui.md) §1.

### Halaman galat, ukuran kontrol, dan 419

Penanganan 419 (halaman kedaluwarsa) diuji Feature, Vitest, dan Browser (`tests/Browser/ExpiredPageErrorTest.php`); interaksi komponen Toggle dan ukuran kontrol sheet diuji Browser (`tests/Browser/ToggleSizeTest.php`, `ControlSizeCleanupTest.php`). Halaman galat dan 503: lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Pola test khusus lain.

### Keterbatasan alat

- Server uji Pest Browser belum memuat unggahan multi-berkas dengan benar: `LaravelHttpServer::parseMultipartBody` membiarkan `files[0]`/`files[1]` datar sehingga 422 pada `files` selalu terjadi. Multi-berkas dengan toast sukses dibuktikan Feature (`UploadMedicalFileTest`) dan urutan `files.N` oleh Vitest; unggah multi-berkas nyata dan galat per berkas masuk UAT. [VERIFIKASI] keadaan pada versi `pest-plugin-browser` terpasang belum diperiksa; dicatat di [OQ-133](09-open-items.md#oq-133) (lihat [06-testing.md](06-testing.md) §Strategi, Hal terbuka dan pekerjaan terpisah); vendor tidak diubah. Rincian: [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §3.
- Pembantu Browser untuk drag kalender memakai properti privat Pest Browser (`$this->page`, `$this->guid`) dan awalan id `DndLiveRegion` dari `@dnd-kit`, karena Pest tidak membuka API mouse. Periksa ulang saat memperbarui `pest-plugin-browser` atau `@dnd-kit`. Vitest `calendar-grid-drag.test.tsx` memakai timer palsu (`advanceTimersByTime`, `advanceTimersByTimeAsync`) dan `user-event` + `waitFor`, tanpa jeda tetap. Rincian: [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §3.

### Teks panjang di daftar

Daftar yang memakai `ExpandableText` di kolom berlebar otomatis bisa bergoyang: tombol muncul, kolom melebar, teks muat, tombol hilang, dan seterusnya ([Tampilkan selengkapnya](design/04-components/03-tables-lists.md#tampilkan-selengkapnya)). Test penjaganya memakai `tests/Browser/ExpandableTextHelpers.php`:

- `expandableTextPositions()` mencatat posisi dan ukuran elemen tiap frame, tanpa pembulatan, dan dibaca sekali; harapannya satu nilai. Jangan memakai `assertScript`: ia mengulang sampai lulus, sehingga goyang yang berhenti sendiri bisa lolos.
- `expandableTextLines()` mengukur syarat batas sesudah posisi: teks utuh tiga baris, tanpa kata terakhir dua baris, pada lebar paragraf saat itu. Tanpa syarat ini teks contoh bisa bergeser dari batas (font atau lebar berubah) dan test tetap hijau tanpa menjaga apa pun.
- Teks contoh, tanggal, nama, dan cabang yang tampil di tabel ditulis tetap, karena memengaruhi lebar kolom.
- Test baru disimpan hanya bila terbukti merah saat `w-0 min-w-full whitespace-normal` pada tombol dicabut.

## Keputusan & alasan

- D-798 — data test Browser untuk sesi hari ini dibuat tanpa menyeberang tengah malam WIB; alasan: test jadwal umum merah di CI setiap malam setelah 20.30 WIB.
- D-924 — pemilih tanggal Browser test berpindah bulan memakai selisih total bulan, tahun penuh lewat keyboard dan sisa bulan lewat tombol bulan, karena keyboard kalender tidak memindahkan fokus ke hari di luar `max` sehingga tanggal tujuan lintas tahun gagal; alasan: CI PR #75 merah 22 Des 2026 pada empat test delegasi yang memilih hari ini + 10 hari (1 Jan 2027).
- D-1106 — test goyang teks panjang memakai satu pembantu ukur yang dibaca sekali tanpa pembulatan; alasan: `assertScript` mengulang sehingga goyang yang berhenti sendiri bisa lolos, dan dua skrip lama membandingkan hal yang berbeda.
