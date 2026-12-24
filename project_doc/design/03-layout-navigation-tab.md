# Design 03 — Tab dan menu bagian pasien (bagian 7)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: kapan memakai tab, bagaimana tab pil, tab bergaris dan tab ber-URL bekerja, dan bagaimana `staff/patients/show` disusun dua kolom dengan menu bagian tegak. |
| Sumber kebenaran | `resources/js/components/ui/tabs.tsx`, `resources/js/components/patients/patient-tabs.tsx`, `resources/js/components/delegations/delegations-layout.tsx`, `resources/js/components/odontogram/tooth-inspector-tabs.tsx`, `resources/js/components/visits-history/patient-history-tabs.tsx`, `resources/js/pages/staff/patients/show.tsx`; penjaga `tests/Browser/ScheduleManagementFlowTest.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [03-layout-navigation.md](03-layout-navigation.md) · [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) · [02-design-tokens.md](02-design-tokens.md) · [04-components/04-data-table.md](04-components/04-data-table.md) · [06-accessibility.md](06-accessibility.md) · [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) · [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) |

Berkas pecahan dari [03-layout-navigation.md](03-layout-navigation.md); nomor bagian (§7, §7a) tetap. Rujukan "§2.1" menunjuk [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md); rujukan "§3" dan "§6" menunjuk berkas induk.

## 7. Tab

### Tab pil

- Satu baris tab berikon 16 px di bawah header.
- Pita tab: `bg-tab-strip` dan `rounded-tab-strip` (22 px), daftar `gap-1 p-1.5` ([02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) §7.3 dan [02-design-tokens.md](02-design-tokens.md) §8; [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md)).
- Item: *pill* `rounded-full`, 14 px/500, tinggi 44 px di bawah 768 px dan 40 px pada 768 px atau lebih.
- Tab aktif: `bg-tab-active` berteks putih dan `--shadow-tab`. Tab lain: teks `--muted-foreground`, hover `--card`.
- Di ponsel baris tab **bergulir horizontal di dalam barisnya sendiri**.
- **Penerapan belum seragam** `[TERBUKA OQ-144: penyeragaman tinggi tab ponsel 44/40 px dan satu komponen tab bersama]` ([OQ-144](../09-open-items.md#oq-144)). Pemakai saat ini:
  - `staff/visits/show` (di bawah 1024 px) dan `staff/patients/show` (di bawah 1280 px) memakai pita dan tinggi 44/40 px.
  - `change-request-status-tabs` dan `staff/schedules` memakai tinggi 40 px tanpa pita (aktif tanpa `--shadow-tab`, hover `--accent`).
  - `patient-history-tabs` memakai 44/40 px tanpa pita.
  - `patient-tabs` memakai menu tegak mulai 1280 px (§7a).
  Sampai ada keputusan, tiap layar memakai pola dan ukuran yang sudah dipakainya; tidak ada komponen tab bersama.

### Tab bergaris

- **Komponen:** `components/ui/tabs.tsx` (`Tabs`, `TabsList`, `TabsTrigger`, `TabsContent`) di atas `@radix-ui/react-tabs`. `TabsList`: `flex items-end gap-8 border-b border-border`, tanpa latar. `TabsTrigger`: `inline-flex items-center gap-1.5`, teks `text-base font-medium`; **aktif** `text-foreground` dengan garis bawah tebal 3 px (`after:h-0.75 bg-foreground`, menimpa garis `border-b` daftar); **tidak aktif** `text-muted-foreground`, hover `text-foreground`; berat huruf sama di dua keadaan agar lebar tab tidak berubah. Tinggi `h-11` (44 px) di ponsel, `md:h-10` (40 px) pada 768 px atau lebih. `TabsContent` memakai `tabIndex={-1}`: panel selalu diawali kolom cari atau kontrol, jadi urutan Tab = tab aktif → isi panel. Panel yang hanya berisi bacaan dan bisa digulir (tab "Riwayat" detail gigi) memakai `tabIndex={0}`. Fokus: `focus-visible:outline-2 outline-offset-2 outline-ring`.
- **Pengendalian:** di halaman Delegasi tab dikendalikan URL (`value` = `pending ?? view`, `view` dari `readListView`; `onValueChange` → `router.get` dengan `listViewQuery`, `preserveState`, `preserveScroll`) dengan **state optimistis** `pending`: tab terpilih berpindah seketika dan dilepas di `onFinish`. Satu klik tidak boleh mengirim dua kunjungan: Radix memanggil `onValueChange` dua kali dalam satu event (mouseDown memanggil `focus()`, lalu `onFocus` memilih lagi), sehingga penolak sinkron `chosen` (`useRef`) menyertai state. Panel tab tidak aktif dirender kosong dan tersembunyi.
- **Pil perhatian** (angka yang perlu ditindaklanjuti di dalam tab): komponen milik [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md) §Pil perhatian.
- **Dipakai:** `staff/delegations` (`components/delegations/delegations-layout.tsx`); pemicunya ber-`data-test` `delegations-tab-delegasi` dan `delegations-tab-permintaan`. Panel kanan layar detail gigi odontogram (`components/odontogram/tooth-inspector-tabs.tsx`) juga memakainya, dengan tab "Kondisi" dan "Riwayat" ([../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §3.3): tab ini dikendalikan state layar, tanpa URL, karena layar detail gigi sendiri tidak punya URL. Halaman lain belum memakai tab bergaris ini (`staff/assistants` memakai segmen `ListViewSwitch`; `staff/schedules` memakai tab sendiri).

### Tab ber-URL

Kapan tab dipakai dan kapan halaman terpisah:

- **Tab** = beberapa sisi dari **satu objek** (detail pasien: Ringkasan, Kunjungan, Lampiran, Kontrol; odontogram dilihat di detail kunjungan).
- **Halaman terpisah** = tujuan berbeda (menu). Tab tidak dipakai untuk menggantikan menu; tujuan yang berkaitan dikelompokkan sebagai induk ▸ anak di sidebar (§2.1).
- Setiap tab punya URL sendiri (query `?tab=`) agar bisa dibuka langsung dan tombol kembali browser berfungsi. Pengecualian: tab panel detail gigi (Tab bergaris di atas), karena layarnya tidak punya URL.

Mekanisme yang terverifikasi (Inertia React 3.11.0):

- Tiap tab adalah `<Link>` Inertia biasa (kunjungan GET) ke URL halaman yang sama dengan query, mis. `index({ query: { tab: 'exceptions' } })` dari Wayfinder, ditambah `preserveScroll`. Kunjungan menambah entri riwayat browser secara bawaan (`replace: false`); kunjungan ke URL yang sama otomatis `replace` (dokumentasi Inertia v3: [Links](https://inertiajs.com/docs/v3/the-basics/links) dan [Manual visits](https://inertiajs.com/docs/v3/the-basics/manual-visits)).
- Tab aktif dibaca dari URL halaman (`usePage().url`, query `tab`); nilai kosong atau tak dikenal jatuh ke tab pertama. Server tidak perlu membaca `tab` (props sama untuk semua tab).
- Markup: `<nav aria-label="…">` berisi tautan dengan `aria-current="page"` pada tab aktif (bukan `role="tablist"`, karena tiap tab adalah URL atau kunjungan sendiri). Aturan semantik navigasi: [06-accessibility.md](06-accessibility.md) §Fokus keyboard.
- Dokumentasi Inertia tidak menjelaskan pemulihan halaman saat tombol Kembali; perilakunya dibuktikan Browser test `tests/Browser/ScheduleManagementFlowTest.php`: buka tab kedua → URL memuat `?tab=exceptions` → tombol Kembali memulihkan tab pertama; membuka URL ber-`?tab=` langsung menampilkan tab itu.
- Bila server mengalihkan ke URL tanpa `?tab=` setelah simpan (mis. `staff.schedules.index`), halaman memulihkan URL tab dengan `router.replace({ url, preserveScroll: true, preserveState: true })` (kunjungan sisi klien tanpa permintaan server); dibuktikan test yang sama (URL tetap `?tab=exceptions` setelah simpan pengecualian). Pemakaian di jadwal: [../domains/03-schedule-sessions/ui.md](../domains/03-schedule-sessions/ui.md) §3.

### 7a. `staff/patients/show` dua kolom: panel profil dan menu tegak

Ambang lebar dirujuk ke komponen: `resources/js/components/patients/patient-tabs.tsx` (komentar baris 66–67 dan kelas `xl:` baris 94–96 dan di bawahnya). Nilainya **1280 px (`xl`)**.

- **1280 px atau lebih:** dua kolom berdampingan, atas sejajar. Kiri = **panel profil** (satu `Card`, lebar 320 px, `xl:w-80`); kanan = isi bagian yang dipilih (`data-test="patient-content"`, `min-w-0 flex-1`). Wadah flex memakai `gap-3 md:gap-4`. Pada 1024 px kolom isi hanya sekitar 384 px (panel 288 px + sidebar 248 px) sehingga tabel Kunjungan terpotong di bingkainya dan "Lihat kunjungan" tertutup; karena itu ambangnya bukan 1024 px.
- **Di bawah 1280 px (termasuk 1024–1279 px):** satu kolom. Panel di atas isi, selebar kolom yang sama; menu bagian menjadi **satu baris yang bergulir horizontal di dalam barisnya sendiri** (pola tab pil, tanpa menambah scroll halaman). Saat halaman dibuka di bagian selain Ringkasan, pita digulir lewat `scrollLeft` pitanya (bukan `scrollIntoView`, yang bisa ikut menggulir halaman; tanpa animasi) sehingga pil `aria-current="page"` terlihat penuh di tengah pita; mulai 1280 px tidak ada efek.
- **Isi panel, berurutan (urutan DOM = urutan visual, tanpa `order-*`):**
  1. avatar inisial 56 px (`size-14`, hiasan, `aria-hidden`), nama, meta "umur · jenis kelamin" (bagian kosong dibuang; akun keluarga ada di blok "Kontak & akun"), badge No. RM. Nama sebagai h1 hanya pada 1024 px atau lebih (di bawah 1024 px h1 ada di top bar; tetap `lg:block` walau dua kolom baru mulai 1280 px). Di bawah 1024 px nama lengkap juga tampil di kotak profil, di samping avatar, sebagai paragraf `<p>` (bukan heading) `text-xl font-semibold break-words lg:hidden`: boleh turun baris dan tidak terpotong; salinan ini `aria-hidden` agar pembaca layar tidak mendengar nama dua kali (nama yang sama sudah dibaca h1 top bar). Mulai 1280 px avatar ditumpuk di atas nama (`xl:flex-col`) agar nama panjang tidak pecah di tengah kata; di bawah 1280 px avatar di samping nama;
  2. aksi: menu "Lainnya" lalu tombol utama "Daftarkan ke sesi" (satu tombol utama per panel; hanya bila `auth.user.can_walk_in`; "Lainnya" tetap di kiri untuk semua peran agar posisinya konsisten, tanpa `justify-end` bagi dokter);
  3. **menu bagian** `Ringkasan | Kunjungan | Lampiran | Kontrol` (`<nav aria-label="Bagian pasien">`);
  4. blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin) lalu "Kontak & akun" (Nomor HP, Alamat, Akun keluarga): daftar label–nilai `dl`, **tidak bisa dilipat**, nilai kosong "—". Kedua blok berdampingan pada 768–1279 px (`md:grid-cols-2 xl:grid-cols-1`) dan bertumpuk di lebar lainnya (di bawah 768 px dan 1280 px atau lebih).
- **Garis seksi selebar kartu:** `Card` panel `gap-0 p-0` (termasuk `md:p-0`); tiap seksi (profil + aksi, menu bagian, blok informasi) memegang padding sendiri `p-4 md:p-5`, dan seksi kedua dan seterusnya memakai `border-t` sehingga garis menyentuh tepi dalam kartu (tiga seksi bergaris penuh pada 1280 px atau lebih). Garis seksi menu bagian hanya ada mulai 1280 px (di bawahnya menu berupa pita pil tanpa garis tambahan). Saat blok informasi berdampingan (768–1279 px) garis ada di **wadah grid**, bukan per blok, agar garis utuh; saat bertumpuk blok "Kontak & akun" membawa `border-t` sendiri.
- **Menu tegak (1280 px atau lebih, `xl:flex-col`):** item setinggi 40 px dengan `rounded-lg px-3 text-sm font-medium`, jarak `gap-3`, ikon dan chevron kanan `size-4`. Bagian aktif memakai `bg-primary-soft font-semibold text-foreground` dan `aria-current="page"`; bagian lain memakai `text-foreground hover:bg-accent`. Di bawah 1280 px, DOM yang sama memakai pita tab pil tanpa chevron. Cincin fokus `--ring`. Tanpa hak klinis (`can_view_clinical` false; Admin) menu tidak dirender sama sekali dan `?tab=` klinis jatuh ke Ringkasan.
- **Isi tab Kunjungan, Lampiran dan Kontrol, urutan judul → cari → tabel:** kolom isi kanan memuat satu `<section>` per tab (`patient-visit-history`, `medical-file-list`, `staff-follow-up-list`) dengan urutan DOM = urutan tampilan di semua lebar: judul tab (h2 "Kunjungan", "Lampiran", "Jadwal kontrol") **paling atas**, lalu bar atas `DataTableToolbar` (di ponsel: kolom cari selebar layar, lalu "Urutkan menurut" dan "Baris per halaman"; mulai 768 px: "Baris per halaman" kiri dan cari kanan dalam satu baris), lalu tabel dan baris bawah paginasi. Hanya tiga tab profil ini yang berurutan demikian; halaman lain yang memakai `DataTableToolbar` menaruh kolom cari di atas tabel. Isi tab: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) §3 (identitas pasien) dan [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) §3.
- **Tetap:** URL `?tab=`, izin, data identitas, dialog dan sheet (Ubah identitas, Pindahkan, Tautkan, Reset password), fokus kembali ke "Lainnya" setelah dialog tertutup.

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Penyeragaman tinggi tab ponsel (44/40 px per pemakai) dan satu komponen tab bersama | [OQ-144](../09-open-items.md#oq-144); §7 Tab pil |
| Tab pil tidak seragam (lihat juga [OQ-144](../09-open-items.md#oq-144)) | [OQ-41](../09-open-items.md#oq-41) |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-333 — halaman Delegasi memakai tab bergaris "Delegasi" dan "Permintaan" dengan pencarian per tab dan penanda perhatian menurut peran (§7 Tab bergaris); alasan tidak tertulis.
- D-340, D-343, D-344 — detail pasien dua kolom mulai 1280 px (bukan 1024 px) dengan menu tegak; alasan: pada 1024 px kolom isi hanya sekitar 384 px sehingga tabel Kunjungan terpotong dan tombol "Lihat kunjungan" tertutup.
- D-392 — nama pasien juga di kotak profil di bawah 1024 px dan urutan judul → cari → tabel di tab riwayat pasien; alasan tidak tertulis selain urutan DOM = urutan tampilan di semua lebar.
