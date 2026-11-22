# Catatan jalur I (T12.8a) — M12: dokumen desain diselaraskan dengan hasil M12 [D-243]

Dokumen saja (tanpa kode, test, atau perintah build). Dasar: D-252..D-263, catatan jalur A, D, E1, E2, F1, F2a, F2b, G, dan kode di `staging` `4c2f632`. Pengecualian aturan 10 jalur ini: berkas desain milik jalur I boleh diubah. `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md`, `design/03-layout-navigation.md`, kode, dan test **tidak** diubah.

## 1. Yang dikerjakan (per berkas)

Branch `docs/t12-8a-dokumen-desain` dari `feature-m12i` (`staging` = `feature-m12i` = `4c2f632`, tidak ada merge masuk). Satu commit per berkas (hash di laporan `worker_done`).

| Berkas | Ringkasan perubahan |
|---|---|
| `DESIGN.md` | Aturan emas 2, 3, 7 ditulis ulang untuk tema D-252 (hanya merujuk token: `--app-gradient`/`bg-app`, `--primary`, `--brand-pink`, bayangan dari `02` §8); bagian referensi dan peta dokumen diperbarui. Aturan keterbacaan, 44px, status = teks + warna tidak diubah |
| `design/02-design-tokens.md` | §2–§5 token tema baru (nilai dari `app.css`, kontras dihitung ulang); §6.2 pengecualian angka; §7.1 gutter; §7.2 tinggi tab/pil; §7.3 radius (12/28/22px dan peta kelas); §8 bayangan, gradien (daftar tertutup), kaca; §9 ikon; §10 gerak (D-240 + pengecualian odontogram D-261); §12 pemetaan CSS; **§13 baru** token `--odo-*` (41 token) |
| `design/04-components.md` | §1 tombol (gradien, radius, tab pil); §2.1 password; §3 kartu (Card wajib, lembar konten, kartu angka); §4 alert; §7.1 tabel `ui/table`, §7.2, **§7.4 paginasi, §7.5 kolom cari, §7.6 Tampilkan selengkapnya, §7.7 pola halaman daftar (baru)**; §8.3 lonceng; **§12 ditulis ulang** (12.1–12.5: grafik baru, pil, pengalih rahang, jenis gigi, tombol gigi D-263, penanda titik, layar detail, panel probing, legenda, aksi) |
| `design/06-screens.md` | Kerangka auth; `staff/patients/index` (tabel langsung, Kunjungan terakhir); tab `staff/patients/show`; `patient/visits/index`, `patient/follow-ups/index`; `staff/{approvals,change-requests,sessions,schedules,assistants,delegations,queue,reports}`; `staff/visits/show`; `patient/visits/show`; `admin/{users,branches,doctors,tooth-conditions,consent-texts,audit-log,whatsapp}`; label `aria` paginasi dikoreksi sesuai kode |
| `design/07-ux-writing-accessibility.md` | §2 kata baku baru; **§2a baru** (label, placeholder, kalimat tanpa hasil, `aria-label` paginasi per halaman); §5: kontras, target 2.5.8 D-263, gerak D-261, keyboard |
| `design/01-reference-analysis.md` | Hanya keputusan adopsi yang kini keliru: P1, P2, P4, P5, P8, P12, P14, baris "Ask AI" (uraian PNG/MP4 apa adanya tidak diubah) |
| `design/05-booking-flow.md` | **Tidak diubah** (diperiksa: hanya merujuk token; satu penyebutan "teal muda MP4" menguraikan video referensi, bukan aturan) |
| `design/README.md` | Baris indeks 02, 04, 07; label `[BRAND]`; baris status 22 Nov |

## 2. Audit: pernyataan yang keliru (berkas:baris pada `4c2f632` → perbaikan)

| Berkas:baris | Pernyataan lama | Perbaikan |
|---|---|---|
| `DESIGN.md`:9, 17, 18, 22 | brand pink/mint/teal; latar polos mint, tanpa gradasi/kaca; teal untuk aksi; kartu tanpa bayangan | Ditulis ulang (D-252) |
| `02`:22–52, 27 | tabel warna teal/mint, `--primary-hover`, kontras lama | Token baru + kontras baru (§2–§4) |
| `02`:69 | netral `neutral-solid/soft/border` | Dihapus; hanya `--neutral-foreground` |
| `02`:153–166 | radius sheet 24, `--radius` 10px, `--radius-card/control/chip` | §7.3 baru (12px, 28px, 22px, peta kelas) |
| `02`:173–175 | bayangan hanya melayang; dilarang gradasi, kaca | §8 baru (token bayangan, daftar gradien, kaca) |
| `02`:184, 191 | kotak ikon radius kontrol; gerak: reduced-motion tidak diterapkan | Radius kontrol diganti rujukan §7.3; §10: D-240 + D-261 (odontogram) |
| `02`:229–231 | `--sidebar` = `--brand-mint`; alias teal/mint | §12 ditulis ulang |
| `02` §6.2 pengecualian angka | "32px/40px satu-satunya ukuran di atas 24px" | Diganti daftar ukuran nyata (30px dashboard; 28/22px odontogram) |
| `04`:21 | tombol utama `--primary` + `--primary-hover` | Gradien `--primary-gradient`, `brightness` |
| `04`:36–37 | "tombol oranye/gradasi tidak dipakai"; `rounded-md` 8px | Dihapus; radius 12/10px |
| `04`:74 | kartu putih tanpa bayangan (tanpa `gap`) | `Card` `gap-4`, tanpa bayangan, wajib `Card`; baris Lembar konten baru |
| `04`:76 | kartu angka label abu + angka 24px/700 | Cip putih + angka 30px/600 (dashboard); 24px/700 (laporan, antrean) |
| `04`:187 | header tabel menempel | Tidak diterapkan di mana pun → tertulis apa adanya + `[TERBUKA]` |
| `04`:205 | paginasi "dengan rentang" tanpa komponen | §7.4 `Pagination` |
| `04`:322 | lonceng `bg-card` 40/44px, titik 8px | Kaca 44px, titik 10px bercincin |
| `04`:354 | rujukan `--radius-card` | Diganti "16px" |
| `04`:425–427, 443, 452, 455 | `tooth-button` 40×40; `tooth-condition-dialog`; garis 4px | §12.2 (D-263), §12.3 layar detail, titik 6px |
| `06`:30–34 | layar auth mint, `--radius-card` | Latar `bg-app`, 16px |
| `06`:83 | `staff/patients/index` "belum mencari…" | Tabel langsung (D-255) |
| `06`:90 | grafik laporan "tanpa gradasi" | "tanpa gradien di dalam grafik" |
| `06`:96, 108 | `admin/users` param `search`, rentang "…dari 26 pengguna" | `q`; rentang tanpa kata benda |
| `06` (admin, operasional) | daftar tanpa paginasi/cari; WhatsApp "10 terakhir" | Ditambah per halaman |
| `07`:121, 131–132 | kontras `--input` 3.49, `--ring` 5.24; gerak tidak diterapkan | Dihitung ulang; D-263 dan D-261 |
| `01`:38, 40, 44, 50, 103 | adopsi teal, latar polos, kartu tanpa bayangan, "gradasi dilarang" | Disesuaikan D-252 |
| `README`:36 | `[BRAND]` teal/mint | Diperbarui |

Kata kunci lama pada berkas milik jalur ini (`rg -w -i "teal|mint|007599|F0F9F8|brand-teal|brand-mint|primary-hover|search-first|belum mencari|tooth-button|tooth-condition-dialog|radius-control|radius-card|radius-chip|gradasi"`) tersisa **hanya** di: `01` baris 21, 60–67, 81 dan `05` baris 98 (menguraikan referensi PNG/MP4 yang memang bergradasi/teal), `02` baris 32 dan `README` baris 36 (menyebut nama token yang dihapus), `02` §7.3 (menyatakan nama `--radius-card/-control/-chip` tidak ada).

## 3. Tabel verifikasi token (dokumen ↔ kode)

Sumber nilai: `resources/css/app.css` `:root`; hex terukur di browser: `tests/Browser/DesignTokenTest.php`. Dicocokkan dengan skrip (bukan dibaca mata): 38 token tema **semua cocok**, tidak ada yang berbeda.

| Token | Hex di `design/02` | Nilai di `app.css` | Hex terukur (`DesignTokenTest`) | Cocok |
|---|---|---|---|---|
| `--primary` | `#C94500` | `#c94500` | `#C94500` | ya |
| `--primary-foreground` | `#FFFFFF` (= `--white`) | `var(--white)` | `#FFFFFF` | ya |
| `--background` | `#DBE2DA` | `#dbe2da` | `#DBE2DA` | ya |
| `--brand-pink` | `#F3A2BE` | `oklch(0.7994 0.1016 357.3)` | `#F3A2BE` | ya |
| `--brand-pink-soft` | `#FCE7EF` | `oklch(0.947 0.0251 352.47)` | `#FCE7EF` | ya |
| `--primary-active` | `#9A3400` | `#9a3400` | `#9A3400` | ya |
| `--primary-soft` | `#FFF0E6` | `#fff0e6` | `#FFF0E6` | ya |
| `--foreground` | `#1C1C1F` | `#1c1c1f` | `#1C1C1F` | ya |
| `--muted-foreground` | `#55555A` | `#55555a` | `#55555A` | ya |
| `--placeholder` | `#6B6B70` | `#6b6b70` | `#6B6B70` | ya |
| `--card`, `--popover` | `#FFFFFF` | `var(--white)` | `#FFFFFF` | ya |
| `--muted` | `#F7F7F6` | `#f7f7f6` | `#F7F7F6` | ya |
| `--secondary` | `#F3F3F2` | `#f3f3f2` | `#F3F3F2` | ya |
| `--accent` | `#F2F2F1` | `#f2f2f1` | `#F2F2F1` | ya |
| `--border` | `#EBEBEA` | `#ebebea` | `#EBEBEA` | ya |
| `--rule` | `#F1F1F0` | `#f1f1f0` | `#F1F1F0` | ya |
| `--input` | `#8A8A8F` | `#8a8a8f` | `#8A8A8F` | ya |
| `--ring` | `#C94500` | `var(--primary)` | `#C94500` | ya |
| `--tab-active` | `#232227` | `#232227` | `#232227` | ya |
| `--neutral-foreground` | `#3A3A3F` | `#3a3a3f` | `#3A3A3F` | ya |
| `--info-*`, `--success-*`, `--warning-*`, `--danger-*` (16 token), `--destructive` | tabel §5 | `oklch(...)` | sama dengan §5 | ya (17 baris) |
| `--radius` | 12px | `12px` | — (tidak diukur di browser) | ya |
| `--radius-sheet`, `--radius-tab-strip` | 28px, 22px | `28px`, `22px` | — | ya |
| 41 token `--odo-*` | §13 | `odontogram.css` `:root` | — | ya (dicocokkan skrip: nama + hex; nilai non-hex sama persis) |
| Titik gradien tombol | `#DA560F`, `#B93E00` | `--primary-gradient` | — | ya |
| Ujung gradien latar | `#CFDFDB`, `#EEE3D5` | `--app-gradient` | — | ya |

**Rasio kontras** (rumus WCAG 2.1, skrip Node pada hex di atas; angka yang sama dengan catatan A pada pasangan yang dihitung A): putih/`--primary` 4.84; putih/`--primary-active` 7.33; `--foreground` di putih 17.00, `--background` 12.87, `--muted` 15.86, `--primary-soft` 15.27, `--secondary` 15.31, `--accent` 15.18; `--muted-foreground` di putih 7.41, `--background` 5.61, `--muted` 6.91, `--secondary` 6.68, `--primary-soft` 6.66; `--placeholder` di putih 5.30, `--muted` 4.94; `--input` di putih 3.44, `--muted` 3.20, `--background` 2.60; putih/`--tab-active` 15.79; `--neutral-foreground`/`--muted` 10.55; `--foreground`/`--brand-pink` 8.68, `--brand-pink-soft` 14.42; `--muted-foreground`/`--brand-pink-soft` 6.29; teks `--primary` di putih 4.84, `--muted` 4.52, `--secondary` 4.36, `--primary-soft` 4.35, `--background` 3.67 (ujung gradien 3.51–3.83); putih di titik gradien tombol 3.95 (atas) / 5.60 (bawah). Pasangan status (info/success/warning/danger) tidak dihitung ulang: hex tidak berubah oleh D-252.

## 4. Rujukan silang dicek

Skrip memeriksa semua rujukan `design/0N §x` dan `` `0N` §x`` pada berkas milik jalur ini: 97 rujukan ke `design/01`–`07`, **tidak ada yang patah** (satu temuan skrip, `03-system-design.md §10`, adalah rujukan ke berkas lain dan benar). Penomoran bagian dipertahankan (§1–§12 di `02` dan `04` tetap; subbagian baru: `02` §13, `04` §7.4–§7.7 dan §12.1–§12.5, `07` §2a). Rujukan dari dokumen lain ke "`04` §12", "`04` §7.1", "`02` §7.3" tetap valid. Catatan kecil: komentar `tests/Browser/PatientShellTest.php`:9 menulis "design/02 §2" untuk `--card`/`--border` yang kini ada di `02` §4 (bukan perubahan wajib).

## 5. `[VERIFIKASI]` dan `[TERBUKA]` yang tersisa di dokumen

`[TERBUKA]` (tidak dipilih sendiri; butuh keputusan user/orchestrator):

1. **Kontras di bawah batas** (`02` §2–§4, `07` §5): teks `--primary` di atas `--background` (3.67), `--primary-soft` (4.35), `--secondary` (4.36); `--input` di atas `--background` (2.60, non-teks <3); putih di titik teratas gradien tombol (3.95). D-252 menyatakan aturan kontras tetap; temuan ini sudah ada di catatan A tanpa keputusan.
2. **Tab pil tidak seragam** (`04` §1, `02` §7.2): hanya `staff/visits/show` yang memakai pita `bg-tab-strip` (item 44/40px); `patient-tabs`, `patient-history-tabs`, `change-request-status-tabs`, `staff/schedules` masih `h-10` tanpa pita. Usulan A: satu komponen untuk enam tempat.
3. **Gaya angka kartu angka** (`04` §3, `02` §6.2): dashboard petugas 30px/600, laporan dan antrean 24px/700.
4. **Header tabel menempel** (`04` §7.1): tidak diterapkan di mana pun; hapus butir atau buat tiket (usulan D).
5. **Paginasi tanpa nomor halaman, kolom cari tanpa tombol "Hapus"** (`04` §7.4, §7.5): usulan D/F1/F2a.
6. **`ExpandableText`** tanpa opsi jeda baris, tombol `nowrap` (`04` §7.6): catatan F2b.
7. **Dua gaya kalimat tanpa hasil dan label/placeholder cari** (`07` §2a): F1 "… tidak ditemukan. Periksa ejaan kata kunci." + label bersebutan objek; F2 "Tidak ada … yang cocok. Periksa kata kunci." Label `aria-label` paginasi juga belum satu pola.
8. **Pil odontogram 32px di ≥1024px** (`04` §12.1, `07` §5): D-263 hanya menetapkan ukuran tombol gigi; 32px ≥ 24px (WCAG 2.5.8) tetapi di bawah "tinggi kontrol 40px".
9. **"Ajukan perubahan" data periodontal** (`04` §12.4): belum diputuskan (D-253).
10. **Container query `@min-[17.5rem]/inspector`** belum jadi token (`02` §13): catatan E2.

`[VERIFIKASI]`:

1. `02` §2: rujukan lama "tanda di logo = pink" tidak ditemukan di kode (kotak logo memakai `--sidebar-primary`); proporsi warna ≤5% belum diukur ulang pada tema baru.
2. `02` §4: kontras `--sidebar-hover` tidak dihitung (latar gradien).
3. `02` §7.1: baris spasi lain (jarak antarkartu/antarseksi/label→field) tidak diukur ulang di tema D-252; `02` §7.3: radius kotak ikon netral belum diukur ulang.
4. `02` §13: `--odo-pending` hanya dicatat nilai dan pemakaiannya; kontras bukan penanda tunggal.
5. Untuk worker `design/03`: lebar/tinggi pil pengguna top bar: catatan A menulis 48px, kode `app-top-bar.tsx:78` memakai `h-11` (44px) — worker `design/03` memeriksa.

## 6. Kebutuhan perubahan `design/03-layout-navigation.md` (tidak diubah di sesi ini)

Sumber: catatan A (MT-T12.1-02/06), D, keputusan D-257, D-259, D-260, D-262.

- **§2.1 sidebar** (baris 41, 47–48): tombol ciutkan/tombol menu = tombol kaca bulat 44px; item = pil (`rounded-full`, tinggi `h-11 lg:h-10`), aktif = latar `--sidebar-hover` putih translusen + bayangan lembut, ikon ~18px berwarna `--foreground` (bukan `--primary`), tanpa border; sidebar transparan di atas `bg-app`; rail ikon dengan lingkaran 44px; hitungan badge di kanan. Menu bersarang dan pohon per peran (D-259, D-262; jalur H).
- **§2.2 top bar** (baris 130): lonceng kaca 44px di semua lebar; judul merek 18px/700 (verifikasi); pil pengguna putih berbayang `--shadow-soft` (periksa tinggi: 44px di kode); titik notifikasi 10px bercincin.
- **§2.3 lembar konten** (baris 24, 139–140): putih tanpa border, radius `--radius-sheet` 28px (≥768px) / `rounded-3xl` 24px (ponsel), `--shadow-sheet`; gutter kanan/bawah 20px, kiri 4px (desktop), 16px (tablet), 8px (ponsel); padding 16/24/32 (`02` §7.1).
- **§3 bottom nav pasien** (baris 177): latar `bg-card/90` + `backdrop-blur-xl` dan garis atas `--border` (bukan "tanpa bayangan" semata); ruang bawah isi 64px; lembar ponsel berjarak 8px dari tepi layar; bar aksi `patient/appointments/show` selebar lembar, bukan layar [D-257]; `settings/*` bagi pasien memakai kerangka pasien sehingga bottom nav tetap tampil [D-260, menjawab butir "masih menunggu" di §3.1]; item bottom nav (5 item, Kontrol keluar) mengikuti D-262.
- **§5 breadcrumb:** 12px/500, halaman akhir 600.
- **§6 tabel ↔ daftar:** tambah kalimat bahwa pembungkus `overflow-x-auto` dipasang pemanggil, bukan `ui/table` (D-210 a); baris-baris lain sudah sesuai `ui/table` (`04` §7.1).
- **§7 tab:** pita `bg-tab-strip` (`rounded-tab-strip`, `p-1.5`), item 44px ponsel / 40px ≥768px, aktif `bg-tab-active` + `shadow-tab` (baris 263 "tinggi 40px, jarak 4px" berubah); empat halaman belum menerapkannya (lihat `[TERBUKA]` 2).

## 7. Dokumen lain yang butuh perubahan (bukan milik jalur I; tidak diubah)

Hanya ringkasan; rincian ada di catatan jalur masing-masing.

- `06-code-style.md`: §C2 (pengecualian `style` untuk `--odo-*`, D-261 butir 2); §C6 (kontrol native odontogram D-261 butir 4; "tanpa gradasi, tanpa `dark:`" di C6 bagian D-252); penjaga `lib/kit-adoption-jalur-a.test.tsx`, `lib/kit-adoption-jalur-f2a.test.tsx`.
- `08-testing.md`: daftar test baru/berubah per jalur; stub `ResizeObserver` untuk komponen ber-`ExpandableText`; pola bukti N+1; acuan golden `odontogram-geometry.golden.ndjson.gz` dan `arch-layout.test.tsx`; harapan lebar ponsel layar − 2 × (8 + 16) [D-257].
- `03-system-design.md`: props baru (paginator `{data, links, meta}` + `filters.q`; `odontogram_detail`, `odontogram_dentition`), daftar `app/Support` (`ListPagination`, `ListSearch`), request (`SearchListRequest`, `PatientSearchListRequest`, `Admin\PagedSearchListRequest`), komponen kit baru.
- `11-glossary.md`: layar detail gigi, panel probing, situs, pemeriksaan periodontal, kolom gigi, slot chip, baris titik, garis gusi, dasar poket.
- `lang/id/validation.php`: atribut `'search' => 'kata kunci'` mati sejak `search` diganti `q` (usulan F2a).
- Catatan jalur G: dokumen bersama tidak menyebut kelas yang diganti; bila catatan F1/F2b dipakai sebagai sumber, pakai nama baru `SearchListRequest`/`PatientSearchListRequest`/`ListSearch::pattern()`.

## 8. Usulan dan penyimpangan

- **Penyimpangan:** tidak ada dari spesifikasi. Dua hal yang saya putuskan hanya mengikuti kode (bukan pilihan desain): (a) `aria-label` paginasi di `06` memakai teks di kode, bukan teks catatan F2b yang berbeda untuk empat halaman; (b) `design/05` tidak diubah.
- **Perlu keputusan user/orchestrator:** butir `[TERBUKA]` 1–10 di atas. Yang paling berdampak: nomor 1 (kontras tema), 2 (tab pil), 7 (gaya kalimat dan label cari).
- Tidak ada keputusan baru ditulis; `10-decision-log.md` tidak disentuh.
