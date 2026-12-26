# Kalender asisten — antarmuka: grid kalender

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana pita sesi, kotak janji temu, kotak menunggu persetujuan, drag, dan dialog Pindahkan dimuat dan berperilaku di grid kalender asisten. |
| Sumber kebenaran | `resources/js/components/assistant-calendar/` (grid, geometri, drag, dialog Pindahkan), `resources/css/app.css`, `resources/js/types/assistant-calendar.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [ui.md](ui.md), [ui-panels.md](ui-panels.md), [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [tests.md](tests.md), [../../design/02-design-tokens.md](../../design/02-design-tokens.md), [../../design/05-ux-writing.md](../../design/05-ux-writing.md), [../../design/06-accessibility.md](../../design/06-accessibility.md) |

Bagian ini adalah lanjutan §3 Komponen domain dari [ui.md](ui.md).

### 3.1 Pita sesi (rentang waktu sesi di kolom)

Pita adalah kelompok **tanpa permukaan**: tanpa latar, garis, radius, atau bayangan. Satu-satunya permukaan di grid adalah kotak pasien (§3.4, §3.5) dan blok Tidak tersedia/Cuti ([ui.md](ui.md) §2.7).

- **Posisi:** `--slot-top` dan `--slot-height` dari `start_minute`/`end_minute` × 80 px ÷ 60. Wadah lajur `inset-x-0.5` dan tiap sesi `px-0.5`, jadi kotak berjarak 4 px dari pembatas kolom dan 4 px antar-lajur. Sesi beririsan berdampingan maksimal 4 lajur.
- **Tampilan:** `flex flex-col gap-1 py-1` (ponsel dengan kontrol tunggal `py-0`; ringkasan kolom sempit `py-0.5`); tanpa `overflow-hidden` (supaya cincin fokus kotak tidak terpotong); tanpa gulir di dalam sesi.
- **Baris kepala** `h-4` (16 px): kiri **label sesi** "09.30–10.00 · 5/5" (jam zona cabang, tanpa singkatan zona bila sama dengan sumbu; terisi/kapasitas termasuk pending), 12 px/500 `--muted-foreground` `tabular-nums`, satu baris, elipsis, tanpa latar; kanan tombol teks bila letaknya "kepala". Cabang, status sesi, "Sedang berjalan", "Penuh", dan "Berlanjut…" ada di `title` dan `aria-label` sesi dan di kepala panel daftar sesi.
- **Isi:** kotak janji temu urut `sort_order` lalu `id`, lalu kotak menunggu urut waktu daftar. Jarak kepala→kotak dan antar-kotak 4 px (`gap-1`).
- **Sesi kosong tidak digambar saat diam.** Pita tanpa satu kotak pun (kotak janji temu tampil + kotak menunggu; `isEmptySession`, `calendar-drag.ts`) tidak dirender di Hari dan Minggu, desktop dan ponsel, termasuk sesi yang sudah lewat: tanpa pita, label, slot, tombol teks, teks alasan, maupun perhentian Tab. Sesi berisi pending saja atau pasien berstatus akhir (Selesai, Tidak Hadir) tetap tampil. Tempat sesi kosong berlatar kolom biasa (garis jam), bukan pola Tidak tersedia; celah Tidak tersedia dihitung dari semua sesi. Kolom yang semua sesinya kosong tetap tampil (header + kolom) tanpa teks tambahan. Walk-in ke sesi kosong lewat menu "Daftar walk-in" (`staff/walk-in/create`).
- **Lajur beririsan:** saat diam dihitung hanya dari sesi yang tampil (pita berisi tidak menyisakan lajur lowong untuk sesi kosong tersembunyi); saat drag dihitung dari semua pita yang dirender (termasuk pita samar, §3.6), sehingga sesi beririsan berbagi lajur dan bergeser bila ada sesi kosong beririsan.

#### Aturan muat (deterministik dari tinggi sesi `H`, px = menit × 80 ÷ 60)

Konstanta di `resources/js/components/assistant-calendar/calendar-geometry.ts` (baris 73–84 dan 86–124): kepala `HEAD_PX` 16; padding `PADDING_PX` 8 (4 atas + 4 bawah); jarak `GAP_PX` 4; kotak `BOX_PX` 32 desktop / 44 ponsel; tombol teks di bawah `MORE_PX` 16 desktop / 44 ponsel; lebar minimal tombol teks sebaris `CHIP_MIN_PX` 24 desktop / 44 ponsel; slot "Daftarkan" `SLOT_PX` 24 desktop / 44 ponsel; ringkasan `SUMMARY_PX` 40; nama minimal `NAME_MIN_PX` 48. Angka `_PX` adalah konstanta JS bernama, bukan token CSS; ukuran unsur di atas dihitung dari satu dasar langkah yang disamakan dengan token `--spacing` lewat test.

**Perkiraan lebar teks.** Lebar label jam, tombol teks sesi, ringkasan, dan penanda ditaksir dengan menjumlahkan lebar tiap huruf lalu membulatkan hasilnya ke atas. Tabel `text-xs-glyph-px.json` di folder kalender berisi lebar huruf Plus Jakarta Sans `text-xs` (12 px pada ukuran huruf dasar 16 px), bobot 500, dengan `tabular-nums`. Huruf di luar tabel memakai lebar terbesar di tabel. Bingkai kalender dan salinan kotak yang diseret memakai utilitas `exact-glyphs` (`text-rendering: geometricPrecision`) supaya browser menggambar dengan lebar huruf pecahan, sehingga tabel berlaku di macOS dan Linux; Windows belum diukur. Tabel memuat lebar terbesar dari macOS dan Linux, karena Linux membulatkan lebar huruf ke satuan font. Utilitas itu juga mengatur tombol di dalamnya (kotak pasien, "Daftarkan", "+N", ringkasan), karena browser tidak mewariskan aturan ini ke tombol. Contoh: "09.00 · 5/5" = 61 px, "09.00–12.00 · 3/5" = 101 px, dan "Mundur 40 menit" = 95 px. Teks tidak diukur saat halaman berjalan. Perkiraan sama sebelum dan sesudah font termuat, sehingga kotak tidak bergeser. Konstanta ukuran kotak dan status (`STATUS_TEXT_PX`, `CARD_CHROME_PX`, `DIGIT_PX`, `STATUS_GAP_PX`, `PENDING_*`, `RESCHEDULE_TEXT_PX`) memakai nilai tetap yang sudah dicocokkan dengan Plus Jakarta Sans.

**Ukuran huruf browser.** Sebelum masuk aturan muat, lebar kolom terukur dibagi dengan (ukuran huruf dasar halaman ÷ 16) karena ukuran unsur kalender memakai rem. Pengukuran oleh `observeWidth` di `calendar-grid-column.tsx` memakai pembagian ini saat kolom terpasang dan saat diukur ulang oleh `ResizeObserver`. Bila ukuran huruf dasar tidak terbaca atau tidak sah, `rootFontScale` di `spacing-px.ts` memakai dasar 16 px. Pada ukuran huruf dasar 16 px, lebar yang dipakai sama dengan lebar terukur.

`n` = banyak pendaftaran (berantrean lalu menunggu), `A` = `H` − 8:

1. **Kepala tampil** bila kepala + 1 kotak muat (`16 + 4 + B ≤ A`); walk-in tidak memengaruhi kepala atau kotak.
2. **Kotak ditambah selama muat** (minimal 1 bila `A ≥ B`).
3. **Kotak tersembunyi → tombol teks "+{n−k} lainnya"**: di bawah kotak terakhir (baris sendiri) bila `jarak + MORE` muat; bila tidak, di kanan baris kepala (desktop, kepala tampil); bila tanpa kepala atau di ponsel, sebaris di kanan kotak terakhir (setinggi kotak). Ponsel tidak menaruh tombol teks di kepala 16 px karena targetnya harus 44 px nyata.
4. **Walk-in tanpa kotak tersembunyi:** slot "Daftarkan" di sisa ruang bila sisa ≥ `jarak + SLOT` (28 desktop, 48 ponsel); bila tidak, tombol teks "Daftarkan" di kepala (desktop) atau sebaris (tanpa kepala atau ponsel).
5. **Sesi lebih pendek dari padding + kotak** (`A < B`; desktop ±20 menit): label kiri + satu tombol teks "{n} pasien".
6. **Label jam + kuota di setiap sesi:** bila kepala tidak muat, label kiri "16.00 · 5/5" (jam mulai + kuota) sebaris di kiri kotak pertama, lalu kotak, lalu tombol teks; tepat satu dari kepala atau label kiri tampil. **Kolom sempit** (`narrow`: Minggu, atau Hari dengan sesi tampil lain yang beririsan, dihitung dari keadaan diam agar kotak tidak berubah saat drag dimulai) yang kepala + 1 kotaknya tidak muat: label di atas + tombol teks "{n} pasien" tanpa kotak, padding 2 px (2 + 16 + 4 + 16 + 2 = 40). Sesi berisi pending: "{n} pasien · Belum disetujui" bila muat, bila tidak "{n} pasien" (jumlah tidak pernah digantikan); nama aksesibel "Lihat {n} pasien di sesi {jam}–{jam}, terisi {f} dari {k}" + ", {p} belum disetujui". Ponsel: area sentuh 44 px lewat `after:absolute after:inset-x-0 after:-inset-y-0.5`.
7. **Tanpa pendaftaran (`n = 0`):** tanpa walk-in = kepala bila muat (hanya dipakai pita samar saat drag, §3.6). Dengan walk-in = kepala + slot bila keduanya muat; bila tidak, label kiri + tombol teks "Daftarkan". Karena sesi kosong tidak digambar saat diam, kasus ini tidak muncul di kalender saat diam.
8. **Ponsel, sesi lebih pendek dari 52 px** (`A < 44`; 30 menit = 40 px): tanpa padding atas-bawah, satu baris kontrol setinggi sesi (area sentuh 44 px lewat `after:-inset-y-0.5`): `n ≥ 2` = 1 kotak + "+N" sebaris; `n = 1` dengan walk-in = label kiri + 1 kotak, tanpa tombol.
9. **Lebar minimum nama:** nama setiap kotak tampil ≥ 48 px di semua lebar layar. Lebar kotak diperkirakan dari angka terukur: lebar lajur (lebar kolom setelah penyesuaian ukuran huruf ÷ jumlah lajur saat diam) − padding pita 4 − label kiri (perkiraan lebar teks menurut tabel huruf, atau lebar sel bila memuat penanda) − 4 (kotak pertama) − tombol teks sebaris (perkiraan lebar teks menurut tabel huruf + 8, minimal 24 desktop / 44 ponsel) − 4 (kotak terakhir) = `cardPx`. Nama = `cardPx` − dasar kotak (62 + 9 per angka nomor; kotak menunggu 58 / 68) − teks status (jarak 6 + lebar terukur per status 53/62/101/58/42/64; badge 100 / 114) bila tampil. **Urutan lipat**, langkah berikut hanya bila sebelumnya tidak cukup: (a) "+N lainnya" → "+N"; (b) label kiri berupa jam mulai + kuota; (c) teks status kotak yang tidak muat menjadi `sr-only`, **seragam per sesi** (bila satu kotak tampil tidak muat, semua kotak sesi itu tanpa teks status atau badge menunggu persetujuan; `sessionShowsStatus`); (d) kotak terakhir dilipat ke "+N" (letak dihitung ulang: di bawah bila muat); (e) bila kotak tinggal 0, bentuk ringkasan (label di atas + "N pasien"; " · Belum disetujui" hanya bila muat).
10. **Ponsel, sesi berpasien tidak pernah punya tombol teks "Daftarkan"** (kotak nama didahulukan; walk-in tidak pernah melipat kotak). Slot sendiri 44 px muncul bila masih ada sisa ruang setelah semua kotak tampil. Bila sesi punya "+N" atau "N pasien", panel daftar sesi yang dibukanya memuat "Daftarkan pasien" ([ui-panels.md](ui-panels.md) §3.9). Bila semua kotak tampil tanpa slot, tidak ada jalur walk-in di kalender untuk sesi itu; walk-in lewat menu "Daftar walk-in".

**Sifat yang dijaga test** (`calendar-geometry.test.tsx`): sesi yang menerima walk-in punya tepat satu jalur fokus menuju walk-in (slot atau tombol teks) di desktop; di ponsel sesi berpasien paling banyak satu dan tanpa tombol "Daftarkan"; kotak tampil + tersembunyi = `n`; kepala tampil tepat bila kepala + 1 kotak muat; setiap kotak tampil menyisakan ≥48 px nama; sesi ≥ padding + kotak yang berisi pendaftaran selalu menampilkan ≥1 kotak; tinggi yang dipakai tidak pernah melebihi `A`; "di kepala" hanya bila kepala tampil dan hanya desktop, "sebaris" hanya tanpa kepala atau di ponsel.

#### Contoh terhitung (aturan tinggi saja; lebar belum diketahui)

| Sesi | Pendaftaran, walk-in | Desktop | Ponsel |
|---|---|---|---|
| 30 menit (40 px) | 0, ya | label kiri + "Daftarkan" di label | label kiri + "Daftarkan" sebaris |
| 30 menit | 0, tidak | kepala | kepala |
| 30 menit | 1, ya | label kiri + 1 kotak + "Daftarkan" di label | label kiri + 1 kotak, tanpa tombol |
| 30 menit | 5, tidak | label kiri + 1 kotak + "+4 lainnya" sebaris | label kiri + 1 kotak + "+4" sebaris |
| 30 menit, kolom sempit | 3, ya/tidak | kepala + "3 pasien" di bawah, tanpa kotak | sama |
| 45 menit (60 px) | 2, tidak | kepala + 1 kotak + "+1" di kepala | label kiri + 1 kotak + "+1" sebaris |
| 1 jam (80 px) | 0, ya | kepala + slot | kepala + slot |
| 1 jam | 1, ya | kepala + 1 kotak + "Daftarkan" di kepala | kepala + 1 kotak, tanpa tombol |
| 1 jam | 2, tidak | kepala + 1 kotak + "+1" di bawah | kepala + 1 kotak + "+1" sebaris |
| 1,5 jam (120 px) | 2, ya | kepala + 2 kotak + "Daftarkan" di kepala | kepala + 2 kotak |
| 2 jam (160 px) | 2, ya | kepala + 2 kotak + slot | kepala + 2 kotak (sisa 40 < 48, slot tidak muat) |
| 2 jam | 5, tidak | kepala + 3 kotak + "+2" di bawah | kepala + 2 kotak + "+3" sebaris |
| 3 jam (240 px) | 3, ya | kepala + 3 kotak + slot | kepala + 3 kotak + slot |
| 3 jam | 5, ya | kepala + 5 kotak + slot | kepala + 4 kotak + "+1" sebaris |
| 3 jam | 7, ya | kepala + 6 kotak + "+1" di kepala | kepala + 4 kotak + "+3" sebaris |
| 20 menit (≈27 px, desktop) | 3, tidak / 0, ya | label kiri + "3 pasien" / label kiri + "Daftarkan" | — |

Di layar, langkah 9 dapat melipat lebih jauh dari tabel ini (mis. 3 jam 4 pasien + walk-in di ponsel = kepala + 4 kotak, tanpa tombol). Cek tangan: 1 jam, 1, tidak → 16 + 4 + 32 = 52 dari 72, sisa 20 (cukup untuk teks alasan walk-in 4 + 16); 3 jam, 5, ya → 16 + 5 × 32 + 5 × 4 = 196, sisa 36 ≥ 28 → slot.

#### Penanda jadwal mundur dan jam praktik terlewati

Aturan: [spec.md](spec.md) §4.14. Kedua penanda sudah di kode: jadwal mundur (PK-30, D-717) dan "Melewati jam praktik" (PK-37). Tempat penanda di grid ini:

| Penanda | Tempat | Tampil bila |
|---|---|---|
| Jadwal mundur | Pita sesi (di kepala pita sesudah label jam, atau baris kedua label kiri) | Sesi berpasien punya tanda aktif menurut [spec.md §4.14](spec.md#414-keterlambatan-jadwal-mundur-dan-jam-praktik-terlewati) |
| "Melewati jam praktik, N pasien belum dilayani" | Pita sesi (di kepala pita sesudah label jam dan penanda jadwal mundur, atau baris kedua label kiri) | Sesi memenuhi [aturan penanda Antrean](../05-queue/spec.md#lewat-jam-praktik): server mengirim `past_hours_unserved_count` ([backend.md §5](backend.md)) |

**Penanda jadwal mundur (D-717).**

- Bentuk: ikon `ClockAlert` `size-3` (12 px, `aria-hidden`) dan teks 12 px/500 `--warning-foreground` `tabular-nums`, tanpa latar, garis, atau pil karena pita tidak punya permukaan. Bukan `AlarmClock`: ikon itu milik status Terlambat. Warna sama dengan teks peringatan lain, jadi bukan token baru. Berkas: `session-label-cell.tsx` (`data-test` `calendar-session-delay-{id}`).
- Di kepala pita, tepat sesudah label jam, satu baris. Urutan lipat, berhenti di bentuk pertama yang muat menurut perkiraan lebar yang sama dengan aturan muat (`estimateTextPx`, konstanta bernama untuk ikon dan jarak di `calendar-geometry.ts`): (1) "09.00–12.00 · 5/5" + ikon + "Mundur 40 menit"; (2) "09.00–12.00 · 5/5" + ikon + "40 menit"; (3) label jam mulai "09.00 · 5/5" + ikon + "40 menit"; (4) label jam mulai + ikon saja, hanya bila ketiganya tidak muat. Urutan ini untuk sesi tanpa penanda "Melewati jam praktik"; bila sesi juga melewati jam praktik, berlaku kolom "Keduanya" di penanda berikutnya, dan di lajur yang tidak muat dua ikon hanya ikon lewat jam praktik yang tampil. Bentuk tidak pernah dipilih dengan cara menghapus kuota dari label: kuota tetap ada di teks label. Di lajur beririsan Minggu (sekitar 70 px) label jam + kuota terpotong elipsis, dengan atau tanpa penanda (tanpa penanda tampil "11.30–14.…", dengan penanda "11.30 · …"); jam mulai, ikon, dan tombol "{n} pasien" tetap terbaca, dan teks lengkap beserta kuota ada di `aria-label` dan `title` pita serta di panel daftar pasien sesi ("Terisi 12/20", dibuka dari tombol "{n} pasien"); panel detail pendaftaran tidak memuat kuota.
- Bila kepala tidak tampil (label kiri): penanda menjadi baris kedua 16 px di bawah label kiri, "ikon + 40 menit" atau ikon saja, di dalam tinggi kotak 32 px (44 px di ponsel). Lebar sel label kiri = yang terlebar dari kedua baris, dan lebar itu masuk hitungan ruang nama: nama pasien tetap ≥ 48 px.
- Tinggi pita, jumlah kotak pasien, dan tombol teks sesi tidak berubah dibanding sesi yang sama tanpa tanda; satu-satunya pengaruh penanda adalah lipatan lebar di atas.
- `aria-label` dan `title` pita selalu memuat ", jadwal mundur sekitar 40 menit" sesudah ", sedang berjalan" pada semua bentuk, termasuk ikon saja. Pita samar saat drag (sesi tanpa pasien) tidak punya penanda.
- Kontras: `--warning-foreground` di atas putih 7,09:1 dan di atas `--muted` 6,61:1 (dihitung dari token `oklch(0.4732 0.1247 46.2)`; ikon berwarna sama, syarat ikon 3:1 terpenuhi). Rangkuman kontras kalender: [ui.md §6.3](ui.md#63-aksesibilitas).
- Penanda mengikuti penyegaran kalender yang ada ([spec.md](spec.md) §4.13); tidak ada polling tambahan dan tidak ada live region.

**Penanda "Melewati jam praktik".**

- Bentuk: ikon `TimerOff` `size-3` (12 px, `aria-hidden`) dan teks 12 px/500 `--warning-foreground` `tabular-nums`, kelas yang sama persis dengan penanda jadwal mundur: tanpa latar, garis, atau pil. Kalimat penuh satu sumber dengan bar Antrean (`pastPracticeHoursText` di `resources/js/components/sessions/session-options.ts`). Tone dan ikon status Terlambat pada kotak janji temu tetap seperti §3.4. Berkas: `session-label-cell.tsx` (`data-test` `calendar-session-past-hours-{id}`); bentuk teks `pastHoursMarkText` di `calendar-text.ts`; aturan muat `fitSessionBoxes` (masukan `SessionPastHours`, hasil `pastHoursMark`) di `calendar-geometry.ts`.
- Urutan dalam sel: label → jadwal mundur → lewat jam praktik. Di kepala satu baris (`gap-x-1` di antara label dan penanda); label memakai jam mulai "09.00 · 5/5" bila salah satu penanda meminta bentuk jam mulai.
- Urutan lipat di kepala, berhenti di bentuk pertama yang muat menurut perkiraan lebar yang sama (`estimateTextPx`; lebar = label + tiap penanda: jarak 4 + ikon 12 + jarak 4 + teks; ruang = lebar lajur − padding pita − tombol teks di kanan). Lebar belum terukur: bentuk pertama.

| Langkah | Hanya lewat jam praktik | Keduanya (jadwal mundur + lewat jam praktik) |
|---|---|---|
| 1 | "09.00–12.00 · 5/5" + ikon + "Melewati jam praktik, 3 pasien belum dilayani" | "09.00–12.00 · 5/5" + ikon + "40 menit" + ikon + "3 belum dilayani" |
| 2 | "09.00–12.00 · 5/5" + ikon + "3 belum dilayani" | "09.00 · 5/5" + ikon + "40 menit" + ikon + "3" |
| 3 | "09.00 · 5/5" + ikon + "3 belum dilayani" | "09.00 · 5/5" + ikon + ikon |
| 4 | "09.00 · 5/5" + ikon + "3" | "09.00 · 5/5" + ikon lewat jam praktik saja (bila dua ikon tidak muat) |
| 5 | "09.00 · 5/5" + ikon saja (bila keempatnya tidak muat) | — |

- Bila kepala tidak tampil (label kiri berkotak): kedua penanda di baris kedua 16 px di bawah label kiri, dipisah `gap-x-1`, tanpa kalimat penuh. Lebar sel label kiri = yang terlebar dari baris label dan baris penanda, dan lebar itu masuk hitungan ruang nama (nama pasien tetap ≥ 48 px). Bentuk yang dicoba sebelum kotak dilipat: hanya lewat jam praktik "ikon + 3" lalu ikon saja; keduanya "ikon + 40 menit, ikon + 3", lalu "ikon, ikon + 3", lalu dua ikon, lalu ikon lewat jam praktik saja.
- Pita terlalu pendek untuk kotak (label kiri satu baris + tombol teks): ikon saja di baris label (ikon lewat jam praktik, atau ikon jadwal mundur + ikon lewat jam praktik), label jam mulai, tanpa cek lebar.
- Di lajur beririsan Minggu 1440 (sekitar 72 px) label "09.00 · 5/5" (±60 px) dengan dua ikon (+32 px) tidak muat, jadi hanya ikon lewat jam praktik yang tampil dan label terpotong elipsis seperti penanda jadwal mundur di atas; teks lengkap ada di nama aksesibel.
- Tinggi pita, jumlah kotak pasien, dan tombol teks sesi tidak berubah dibanding sesi yang sama tanpa penanda; satu-satunya pengaruh penanda adalah lipatan lebar di atas. Sesi tanpa angka dirender tanpa elemen penanda.
- `aria-label` dan `title` pita memuat ", melewati jam praktik, 3 pasien belum dilayani" sesudah bagian jadwal mundur (bila ada) dan sebelum ", penuh", pada semua bentuk, termasuk ikon saja. Pita samar saat drag (sesi tanpa pasien) tidak punya penanda.
- Kontras sama dengan penanda jadwal mundur: `--warning-foreground` 7,09:1 di atas putih dan 6,61:1 di atas `--muted`; ikon berwarna sama.
- Penanda mengikuti penyegaran kalender yang ada ([spec.md](spec.md) §4.13): angka berubah atau hilang tanpa muat ulang. Tidak ada polling tambahan dan tidak ada live region.

### 3.2 Tombol teks sesi

`Button` `variant="ghost"` `size="sm"` dengan `h-4 px-1 rounded-sm text-xs font-medium text-muted-foreground tabular-nums`; tanpa border, latar, atau pil; hover `--accent`; fokus memakai cincin bawaan `Button`.

| Jenis | Teks | Nama aksesibel |
|---|---|---|
| Kelebihan | "+{N} lainnya"; kolom sempit (Minggu, lajur beririsan) dan ponsel: "+{N}" | "Lihat {N} pasien lain di sesi {jam}–{jam}" |
| Ringkasan | "{n} pasien" (+ " · Belum disetujui" bila ada pending dan muat) | "Lihat {n} pasien di sesi {jam}–{jam}, terisi {f} dari {k}" (+ ", {p} belum disetujui") |
| Daftarkan | "Daftarkan" | "Buka daftar pasien sesi {jam}–{jam} untuk mendaftarkan pasien" |

- Sebaris dengan kotak: meregang setinggi kotak (`self-stretch`); di bawah kotak di ponsel `h-11`; **ponsel `min-w-11`** (lebar minimal 44 px; target ≥44×44 dan aturan muat menghitung lebarnya 44 + jarak 4); mulai 768 px tanpa lebar minimal.
- N termasuk kotak menunggu yang tersembunyi. Semua tombol teks membuka panel daftar pasien sesi ([ui-panels.md](ui-panels.md) §3.9).
- Tombol "Daftarkan" di kepala atau label kiri (desktop) tampak saat hover atau fokus sesi (`opacity-0` → `opacity-100`) dan **bertumpuk di sel label**: label dan tombol berbagi satu sel `grid` (`col-start-1 row-start-1`); tombol `w-full justify-start rounded-none bg-card px-0 hover:bg-card hover:text-foreground`. Saat diam tidak memakan lebar; saat tampak menutup label selebar sel tanpa huruf terpotong dan tanpa z-index.
- Tombol di bawah kotak tanpa padding kiri (tepi teks rata dengan label dan kotak).
- Sorot hasil tersembunyi: bila kotak hasil walk-in, pindah sesi, atau urut ulang tersembunyi di tombol "+N", tombol itu disorot "Baru" (isian `--brand-pink-soft`, teks "+N lainnya · Baru"), menerima fokus, nama aksesibelnya ditambah ", Baru", dan wilayah `aria-live` (`calendar-hidden-result-live`) mengumumkan "{nama} ada di daftar +{N} sesi {jam}–{jam}".

### 3.3 Slot "Daftarkan" dan teks alasan walk-in

- **Bisa daftar** (`walk_in.available` dan slot muat): `Button` ghost selebar sesi **24 px** (`h-6`) di sisa ruang di bawah kotak, garis putus-putus 1 px `--input`, `rounded-sm`, ikon `Plus` 16 px + "Daftarkan" 12 px `--muted-foreground`. Desktop: tampak hanya saat hover sesi atau fokus di dalam sesi (`group-hover`/`group-focus-within`/`focus-visible`; hover slot: latar `--card`, garis `--muted-foreground`); selalu fokusabel dengan nama "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}"; klik membuka panel walk-in ([ui-panels.md](ui-panels.md) §3.13). Ponsel: selalu tampak, tanpa garis, `h-11` (44 px nyata).
- **Tidak bisa** (`walk_in.reason`): tanpa kontrol; teks alasan 12 px dirender bila sisa ruang ≥20 px (jarak 4 + `h-4`; `SessionFit.spareHeight`), tampak saat hover atau fokus, `aria-disabled`; selalu ada di `title` dan `aria-label` sesi. Teks alasan dari server, tidak ditulis ulang di klien.
- `opacity` hanya dipakai untuk unsur yang muncul saat hover atau fokus ("Daftarkan", teks alasan, aksi cepat kotak menunggu); saat tampak teksnya penuh.

### 3.4 Kotak janji temu

`button` satu baris (satu pasien = satu kotak) yang membuka panel detail.

| Bagian | Spesifikasi |
|---|---|
| Ukuran | Tinggi 32 px (`h-8`) desktop, 44 px (`min-h-11`) ponsel; `shrink-0`; padding `px-2 py-1.5`; `rounded-sm` (8 px) |
| Latar | `-soft` tone status dari `CALENDAR_STATUS_TONE` (`calendar-status.ts`): Terdaftar `--info-soft`, Menunggu `--warning-soft`, Sedang Diperiksa `--primary-soft`, Selesai `--success-soft`, Terlambat `--danger-soft`, Tidak Hadir `--muted`. Peta kalender menimpa tone bersama `APPOINTMENT_STATUS_TONE` untuk `waiting`, `late`, dan `no_show`; badge halaman lain tetap memakai peta bersama. Tanpa border; langsung di atas kolom putih |
| Ikon status | Lucide 16 px tanpa kotak, warna teks tone, `aria-hidden`: Terdaftar `Clock` `--info-foreground` (kontras 8,01 di `--info-soft`); Menunggu `Hourglass` `--warning-foreground` (6,84); Sedang Diperiksa `Stethoscope` `--primary-active` (6,58); Selesai `Check` `--success-foreground` (6,81); Terlambat `AlarmClock` `--danger-foreground` (7,60); Tidak Hadir `UserX` `--neutral-foreground` (10,55). Arti tetap dari teks status. **Terlambat: ikon dan warna tetap seperti kode sekarang** |
| Nomor | `queue_number` 14 px/600 `tabular-nums` `--foreground`, tanpa label "No." |
| Nama | 14 px/500 `--foreground`, satu baris, elipsis; Sedang Diperiksa 600; nama lengkap di `aria-label` dan `title` |
| Status (kanan) | Titik 6 px warna `-solid` tone (`aria-hidden`) + `status_label` server 12 px/500 warna `-foreground` tone; tanpa pil. Teks status seragam per sesi (§3.1 langkah 9 (c)): bila satu kotak sesi tidak muat, semua kotak sesi itu menampilkan ikon status di kiri dan penanda di kanan, dengan `status_label` `sr-only`. Penanda di kanan berupa titik atau ikon sorot sesuai baris Sorot "Baru". `title` kotak berisi "{nama} · {status_label}" dan berakhiran ", Baru" selama disorot. Ini pengecualian khusus kalender atas aturan "status = teks + warna" di `DESIGN.md`: status tetap berteks di `title`, `aria-label`, sr-only, dan panel |
| Sedang Diperiksa | Tint `--primary-soft` + nama 600 + ikon `--primary-active`; tanpa garis kiri |
| Tidak ditampilkan | No. RM, chip sumber, label "No.", kotak ikon, badge berisi warna, border berwarna (semuanya tetap di `aria-label`, `title`, dan panel detail). Tidak ada jam per pasien, harga, atau tombol aksi di kotak |
| Aktif (panel terbuka) | Cincin 2 px `--primary` (`ring-2 ring-primary`); `aria-expanded` |
| Fokus | Roving tabindex satu perhentian Tab di seluruh kalender; cincin `--ring` |
| Hover | Cincin 1 px `--input` (`ring-1 ring-input`), latar status tetap; kursor `grab` bila `can_drag`, selain itu `pointer` |
| Sempit (Minggu 144 px, lajur beririsan) | Nama elipsis; teks status disembunyikan (`status_label` `sr-only`); di lebar <120 px (`tiny`: Minggu ≥2 lajur, Hari ≥3 lajur, dihitung dari lebar minimum kolom ÷ jumlah lajur, bukan diukur saat jalan) hanya nomor + inisial nama |
| Sorot "Baru" | Kotak hasil walk-in, pindah sesi, atau urut ulang disorot dan menerima fokus. Untuk hasil yang tersembunyi di "+N", lihat §3.2. Bentuk sorot dipilih per kotak sesudah aturan muat. Bila nama masih mendapat ≥48 px setelah dikurangi teks status yang tampil dan ruang untuk badge "Baru" (45 px + jarak 8 px = 53 px), atau bila lebar kotak belum terukur, badge `--brand-pink-soft` bertuliskan "Baru" tampil di kanan nama. Di kotak yang lebih sempit, latar kotak memakai `--brand-pink-soft` dan ikon `Sparkles` menggantikan titik status tanpa tulisan "Baru". Ikon memakai `size-3` (12 px), `text-foreground`, dan `aria-hidden`. Margin `-mx-0.75` (−3 px per sisi) membuatnya memakai ruang selebar titik 6 px. Ikon status kiri, nomor, dan teks status yang tampil tetap ada. Setelah 30 detik (`use-highlighted-appointments.ts:4`), kotak kembali ke tampilan biasa. Sepanjang sorot, kotak lain, label, dan tombol sesi tetap di tempatnya. |
| `aria-label` | "No. {n}, {nama pasien}, {status_label}, {source_label}" + ", Baru" selama disorot, pada semua lebar. |

Pada latar sorot `--brand-pink-soft`, kontras `--foreground` adalah 14,42:1 dan kontras ikon status di kiri 6,0–9,6:1. Latar ini hampir sama terang dengan `--danger-soft` dan `--primary-soft`, sehingga ikon `Sparkles` wajib terlihat di kotak sempit untuk membedakan sorot.

Kontras `--foreground` di atas semua `-soft` ≥14 (`--primary-soft` 15,27). Angka kontras di §3.4 dan §3.5 berasal dari token di [../../design/02-design-tokens.md](../../design/02-design-tokens.md); tidak dihitung ulang dari kode `[VERIFIKASI]`.

Aturan yang menentukan status mana yang dapat diseret atau dipindah (`STAFF_MOVABLE_STATUSES`, penanda pengganti menunggu, syarat sesi terbuka untuk persetujuan) dipusatkan dalam konstanta dan satu relasi bersama: [backend.md](backend.md) §3 Action dan §5 Resource & props Inertia.

### 3.5 Kotak menunggu persetujuan

| Bagian | Spesifikasi |
|---|---|
| Bingkai | Latar `--card`, **border 2 px putus-putus `--input`** (`border-2 border-dashed`; kontras 3,44:1), `rounded-sm`, tinggi sama kotak biasa; tanpa `opacity`. Satu-satunya kotak bergaris di grid |
| Isi | Ikon `Hourglass` 16 px `--muted-foreground`, tanpa nomor, nama 14 px/500 `--foreground`, di kanan badge "Belum disetujui" (`ui/badge` tone `warning`, kontras 6,84). Permintaan pindah jadwal (`is_reschedule_request`): label "Pindah jadwal" (12 px/500 `--muted-foreground`, ikon `CalendarClock` 14 px `aria-hidden`) sebelum badge |
| Penanda utuh | Penanda tidak pernah menyusut di tengah huruf: badge `shrink-0`, **utuh atau `hidden`**; label "Pindah jadwal" `shrink-0`, `whitespace-nowrap` (`sr-only` bila tidak muat); ikon `CalendarClock` 16 px selalu utuh. Tampak atau tidaknya diputuskan dari lebar kotak perkiraan (§3.1 langkah 9) dan **seragam per sesi**: badge bila nama ≥48 px dengan badge (dasar 58 + 100; pindah jadwal 68 + 114) dan setiap kotak lain di sesi itu juga menampilkan teks status; teks "Pindah jadwal" per kotak hanya bila badge tampak dan juga muat (+83). Bila badge tidak muat tampil satu penanda: menunggu biasa = titik 6 px `--warning-solid` tanpa pil; pindah jadwal = ikon kalender. Nama satu-satunya yang menyusut. `title` "{nama} · Belum disetujui" (+ " · Pindah jadwal") |
| Posisi | Setelah semua kotak berantrean di sesinya, urut `submitted_at` lalu `id`; ikut aturan muat dan dihitung dalam "+N lainnya" |
| Aksi cepat | Saat hover atau fokus kotak (atau fokus di dalamnya), dua tombol ikon di kanan menggantikan badge, 28 px (`size-7`) desktop / 44 px ponsel, hanya bila `can_approve`/`can_reject`: **Setujui** (`Check`, `outline`, `aria-label` "Setujui {nama}") dan **Tolak** (`X`, `ghost`, `aria-label` "Tolak {nama}"). Setujui membuka dialog `WhatsappSendDialog` "Setujui pendaftaran {nama}?" (pilihan Kirim WhatsApp, "Kembali" fokus awal; D-847, [../09-notifications/ui.md](../09-notifications/ui.md) §3.3), lalu `POST approve`; Tolak membuka `RejectDialog` (judul "Tolak pendaftaran {nama}?", "Pasien akan menerima notifikasi beserta alasannya.", field "Alasan penolakan" wajib, "Kembali" fokus awal, "Tolak" `destructive`). Di ponsel tombol aksi tidak tampil di kotak; klik kotak membuka panel detail yang selalu memuat Setujui/Tolak di kaki |
| Drag | Tidak bisa (kursor `pointer`, tanpa sensor) |
| `aria-label` | "{nama}, menunggu persetujuan, sesi {jam}–{jam}" (+ ", permintaan pindah jadwal") |
| Galat | 422 approve atau reject: toast `error` dengan pesan server (pada approve toast tetap tampil, `duration: Infinity`) lalu kalender dimuat ulang; 403/404: panel detail menutup tumpukan, selain itu toast akses hilang lalu muat ulang. Galat `whatsapp_*` tampil di dalam dialog Setujui yang tetap terbuka. Satu hook Setujui bersama (`panels/use-approve-appointment.tsx`; mengembalikan `request` pembuka dialog dan elemen `dialog`) dipakai kotak menunggu, panel detail, panel daftar sesi, dan dashboard asisten; reload berkala dijeda selama dialog terbuka atau menyimpan |

### 3.6 Drag kotak janji temu

`DndContext` satu per bingkai kalender dengan `MouseSensor` (jarak ≥4 px), `TouchSensor` (tekan-tahan 250 ms, toleransi 5 px), dan `KeyboardSensor`; `DragOverlay` untuk hantu. `MouseSensor` dipakai, bukan `PointerSensor`, agar sentuhan yang bergeser 4 px tidak memulai drag dan bentrok dengan gulir. Dari atribut `@dnd-kit` hanya `aria-describedby` yang dipasang ke kotak (`role`, `tabIndex`, `aria-roledescription` tidak dipasang; `tabIndex` tetap roving). Hanya kotak `can_drag` yang punya sensor; kotak menunggu, Sedang Diperiksa, Selesai, dan Tidak Hadir tidak.

Di sesi lewat, drag dan dialog mengikuti [batas aksi di spec.md §4.7–4.8](spec.md#47-aksi-dari-kalender): `can_reorder` sesi dan kotak bernilai false (`AssistantCalendarResource` memakai `! $passed`), sehingga urut ulang tidak ditawarkan, dan `can_reschedule` memakai `staffMayMove` (D-696, D-697). Yang belum: `ReorderQueue` di server belum menolak urut ulang pada sesi lewat; penolakan server itu pekerjaan terpisah.

| Fase | Tampilan dan aturan |
|---|---|
| Diam | Kursor `grab` saat hover kotak `can_drag`; tanpa pegangan khusus |
| Mulai | Gerak ≥4 px (pointer), tekan-tahan 250 ms dengan toleransi 5 px (sentuh), atau Spasi pada kotak terfokus (keyboard). Kursor `grabbing`. Kotak asal menjadi bayangan di tempatnya (latar `--muted`, border putus-putus `--input`, teks tetap penuh). Hantu (`DragOverlay`) = kotak yang sama, `--shadow-float`, `scale` 1,02, tanpa rotasi. Reload dijeda |
| Di atas pita sesi sama | Sah bila `can_reorder` kotak dan sesi: garis sisip 2 px `--primary` di antara kotak; kotak tersembunyi di "+N" tetap di belakang posisi tampil terakhir. Teks di hantu "Urutan ke-{p}" |
| Di atas pita sesi lain | Sah bila `can_reschedule` kotak dan `move_target.available` sesi tujuan: rentang sesi diberi cincin 2 px `--primary` + latar `--primary-soft` + `rounded-sm` (satu-satunya saat sesi punya permukaan). Teks di hantu "Pindah ke {jam}–{jam} (sisa {n})". Tujuan masuk akhir antrean |
| Di atas tujuan terlarang | Penuh, ditutup, sudah lewat, tidak tersedia/Cuti, di luar pita, atau kotak tanpa hak itu: rentang sesi tidak menyala, kursor `not-allowed`, hantu bergaris `--destructive` + teks `move_target.reason` |
| Sesi kosong saat drag | Setelah drag benar-benar dimulai, sesi kosong yang tujuan sah muncul sebagai **pita samar** (slot putus-putus): tanpa latar, `rounded-sm`, `px-1.5`, garis 1 px putus-putus `--input` di semua sisi (kontras 3,44:1), label "{jam}–{jam} · {terisi}/{kapasitas}" (`--muted-foreground`), tanpa tombol atau alasan, bukan perhentian Tab, tanpa `opacity`. Di bawah pointer atau fokus keyboard tampil sama dengan pita tujuan sah lain (cincin 2 px `--primary` + `--primary-soft`). Sesi kosong tidak sah tetap tersembunyi. Pita samar tetap tampil selama dialog Pindahkan terbuka dan hilang seketika bila dialog ditutup tanpa pindah; saat sukses pita ditahan sampai kalender baru tiba lalu tampil sebagai pita biasa berisi pengganti tanpa kedip |
| Lepas di posisi yang sama | Urut ulang tanpa perubahan dianggap batal: tanpa dialog |
| Lepas di terlarang atau Esc | Kotak kembali ke asal (animasi 200 ms dari `--motion-drop-duration`, kurva `--motion-panel-ease`; `dropAnimation` membaca token saat jalan, 0 pada reduced motion); tanpa dialog; reload dilanjutkan |
| Lepas di tujuan sah | Hantu hilang, bayangan tetap, `MoveAppointmentDialog` terbuka (`source = 'drag'`, `initialIntent` terisi) |
| Sukses | Urut ulang: toast flash server. Pindah sesi: toast dibuat klien "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (jalur JSON reschedule tidak mengirim flash). Kalender dimuat ulang; kotak (pada pindah sesi: kotak pengganti) disorot "Baru" dan menerima fokus; hasil tersembunyi di "+N" ikut aturan §3.2 |
| Galat 422 | Dialog tetap terbuka dengan `Alert` `danger` + pesan server; kapasitas penuh menampilkan sesi alternatif (maksimal 5 tombol; memilih = mengganti sesi tujuan di dialog); kotak di kalender kembali ke asal |

- **Keyboard:** `keyboardCodes` eksplisit `{start: ['Space'], end: ['Space', 'Enter'], cancel: ['Escape', 'Tab']}` dan `coordinateGetter` kustom (atas/bawah = urutan, kiri/kanan = sesi). Spasi mengambil; panah atas/bawah mengubah posisi di sesi; panah kiri/kanan berhenti hanya di pita asal dan pita tujuan sah (pita terlarang dilewati; alasannya diumumkan saat pointer berada di atasnya); kembali ke pita asal = posisi kembali ke awal; Enter atau Spasi melepas (membuka dialog); Esc membatalkan dan menjaga fokus di kotak; Tab membatalkan lalu memindahkan fokus ke elemen berikutnya secara manual (`restoreFocus` `@dnd-kit` dimatikan). Enter pada kotak yang tidak sedang di-drag membuka panel detail. Aturan lengkap tombol: [spec.md](spec.md) §4.9.
- **Penyangga tombol keyboard:** sensor keyboard `@dnd-kit` memasang pendengar `keydown` lewat `setTimeout(0)` setelah drag dimulai, sehingga tombol pada jeda itu hilang. Karena itu `bufferEarlyKeys` (`use-calendar-drag.ts`) menahan tombol di fase tangkap lalu mengirimnya ulang ke elemen aktif setelah sensor siap; hanya tombol `KEYBOARD_CODES` dan panah yang ditahan, tombol dengan Ctrl/Meta/Alt dilewatkan, dan antrean dibuang bila drag sudah tidak aktif saat dikirim ulang.
- **Pengumuman (`aria-live="polite"`, `announcements` `@dnd-kit`)**: teks di [ui.md](ui.md) §4. Instruksi lewat `screenReaderInstructions` dan `aria-describedby` kotak.
- **Alternatif tanpa drag:** tombol "Pindahkan…" di panel detail dan per baris di panel daftar sesi membuka dialog yang sama (`source = 'button'`). Halaman mencari pendaftaran itu di props kalender terbaru; bila tidak ditemukan, dialog tidak dibuka.
- **`style`:** posisi hantu dan kotak sortable memakai `transform`/`transition` dari `@dnd-kit` (pengecualian gaya; [ui.md](ui.md) §3.14).

### 3.7 Dialog Pindahkan (`MoveAppointmentDialog`)

Satu komponen untuk drag dan tombol "Pindahkan…" (`ui/dialog`, lebar maksimal 480 px, `--shadow-float`). Dirender halaman; reload dijeda selama terbuka.

| Bagian | Spesifikasi |
|---|---|
| Judul | Urut ulang: "Ubah urutan {nama}?"; pindah sesi: "Pindahkan {nama} ke sesi {jam}–{jam}?" (+ ", {tanggal pendek}" bila beda hari); dari tombol sebelum memilih: "Pindahkan {nama}" |
| Pilihan (hanya `source = 'button'`, atau untuk mengubah pilihan drag) | Kotak tanpa `can_reschedule` (mis. Menunggu) dari tombol langsung berisi pemilih posisi saja. Selain itu grup radio "Tujuan": (a) "Tetap di sesi ini, ubah urutan" + "Posisi di antrean" (`Select`: "Paling depan", "Setelah nomor {n} · {nama}", …; hanya bila `can_reorder`); (b) daftar sesi tujuan dari tampilan yang sedang terbuka (`targetSessions`, unik per `id`): satu radio per sesi "{jam}–{jam} · {doctor_name} · {cabang} · sisa {n}" (tanggal pendek di Minggu), sesi `move_target.available` false nonaktif dengan alasannya; (c) tautan "Pilih tanggal lain" (`Button` `link`) ke route `staff.walk-in.create` dengan `reschedule_appointment_id` (`/staff/walk-in/create?reschedule_appointment_id={id}`; `use-move-dialog.ts:128–130`, `move-appointment-dialog.test.tsx:99,441–443`). Pemilih "Posisi di antrean" memakai kelas konstanta bernama `SELECT_TRIGGER_WRAP` ditambah `md:py-1.5` (`panels/move-position-select.tsx:4,38`; konstanta di `resources/js/components/schedules/practice-fields.tsx:27`); konstanta yang sama dipakai `components/queue/restore-to-queue-dialog.tsx:191` dan `pages/staff/queue/show.tsx:578`; aturan Select milik [../../design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) dan [../05-queue/ui.md](../05-queue/ui.md) |
| Kalimat akibat | Urut ulang: "Urutan antrean sesi ini berubah. Nomor antrean tidak berubah." Pindah sesi: "Nomor antrean akan berubah: pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi." |
| Alasan | `Textarea` "Alasan perubahan urutan" atau "Alasan pindah jadwal", wajib, maksimal 255, galat di bawah field |
| Pesan WhatsApp | Hanya pindah sesi: fieldset "Pesan WhatsApp ke pasien" di bawah Alasan dan petunjuk WhatsApp di bawah Alasan bila Kirim (D-845, D-847, [../09-notifications/ui.md](../09-notifications/ui.md) §3.3); "Pindahkan" juga nonaktif selama pratinjau penerima memuat atau gagal bila Kirim terpilih. Urut ulang di sesi yang sama tidak mengirim pesan dan tidak menampilkan pilihan |
| Tombol | Kiri "Kembali" (`outline`, fokus awal); kanan "Simpan urutan" atau "Pindahkan" (`default`; nonaktif bila tujuan atau alasan kosong; spinner saat mengirim) |
| Kirim | Urut ulang: `router.post` reorder (`ordered_appointment_ids` lengkap, `reason`); pindah: `postJson` reschedule (`appointment_session_id`, `reason`); kontrak di [backend.md](backend.md) |
| Galat | 422 di tempat (`Alert` `danger` di atas tombol; kapasitas penuh + sesi alternatif "Sesi lain yang masih ada kuota" sebagai tombol pengganti tujuan); 403/404: dialog tutup + toast `error` "Anda tidak lagi punya akses ke pendaftaran ini." |
| Tinggi | `max-h-11/12 overflow-hidden`; hanya isi tengah yang bergulir (`data-test="move-dialog-body"`, `min-h-0 overflow-y-auto`); judul, kalimat akibat, dan kaki tetap terlihat |
| Sukses | `onMoved(highlightAppointmentId, result)` dengan `MoveResult = {kind: 'reorder'} \| {kind: 'reschedule'; booking}`; fokus ke kotak hasil. Panel yang terbuka: pindah sesi mengganti id lama di entri tumpukan (detail/wizard/riwayat) dengan id pengganti `result.booking.appointment.id`; urut ulang memuat ulang panel detail lewat prop lokal `detailReloadToken` tanpa memasang ulang panel |
| Galat klien setelah 201 | Pindah sudah terjadi di server: galat dicatat `console.error`, toast sukses "{nama} sudah dipindah. Kalender dimuat ulang.", dialog tutup, `router.reload()`. Galat jaringan sebelum respons: toast "Gagal menyimpan…" dan dialog tetap terbuka |
| Esc / Kembali | Tutup tanpa request; kotak hasil drag kembali ke asal; fokus ke pemicu (kotak atau tombol "Pindahkan…") |

`[VERIFIKASI]` dua hal pada dialog belum dipastikan: (1) untuk kotak Menunggu dari tombol, posisi awal = posisi saat ini dan "Simpan urutan" aktif begitu alasan diisi walau posisi tidak berubah (terkirim sebagai urut ulang tanpa perubahan dan tercatat di audit); (2) bila `onMoved` melempar setelah toast sukses, dua toast sukses tampil. Keduanya hal terbuka ([OQ-125](../../09-open-items.md#oq-125)): [spec.md](spec.md) §8.
