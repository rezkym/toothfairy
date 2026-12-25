# Design 02 — Token khusus: odontogram, pengecualian skala, kontrak cetak PDF (bagian 13 sampai 15)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa token `--odo-*` odontogram, nilai kode mana yang bukan token resmi (cadangan, jeda animasi, ukuran arbitrer kit) dan apa kontrak cetak kedua PDF. |
| Sumber kebenaran | `resources/css/odontogram.css`, `resources/js/components/odontogram/`, `resources/js/components/ui/{tooltip,checkbox,select,dropdown-menu,sidebar,dialog}.tsx`, `resources/views/pdf/visit-summary.blade.php`, `resources/views/pdf/operational-report.blade.php`; penjaga `resources/js/components/odontogram/arch-layout.test.tsx`, `resources/js/lib/design-tokens.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [02-design-tokens.md](02-design-tokens.md) (induk) · [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) · [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) · [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) · [../domains/10-reports-audit/backend.md](../domains/10-reports-audit/backend.md) · [../05-code-style.md](../05-code-style.md) |

Berkas pecahan dari [02-design-tokens.md](02-design-tokens.md); nomor bagian (§13, §14, §15) tetap. Rujukan "§2" sampai "§6", "§8" dan "§10" menunjuk berkas induk.

## 13. Token odontogram (`resources/css/odontogram.css`)

Semua nilai tinggal di blok `:root` `odontogram.css` (tidak ada hex di komponen odontogram di luar berkas itu). Warna lain di odontogram merujuk token tema (§2–§5). Kelas `odo-*` dan animasinya juga di berkas itu. Pemakaian komponen: [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §3.

| Kelompok | Token → nilai | Pemakaian |
|---|---|---|
| Warna gigi (enamel) | `--odo-enamel-light` `#FBFAF6`, `--odo-enamel-mid` `#EBE5D8`, `--odo-enamel-shade` `#CDC3AE`, `--odo-enamel-side` `#5A4626` | Gradien mahkota gigi |
| Warna gigi (akar, leher, tepi) | `--odo-root-edge` `#D8C193`, `--odo-root-light` `#EFE0BF`, `--odo-root-center` `#F5EACF`, `--odo-root-mid` `#E1CDA4`, `--odo-root-edge-far` `#C9B183`, `--odo-cervical` `#EAD8B0`, `--odo-apex` `#9B7A43`, `--odo-fossa` `#B9AD96`, `--odo-groove` `#8C7A5C`, `--odo-tooth-edge` `#8C8170` | Akar, leher, ujung akar, alur/fosa, garis tepi gigi (ilustrasi anatomi, bukan penanda status) |
| Warna sementara | `--odo-pending` `#EF6B5E` | Seleksi sementara (draf belum diterapkan), berdenyut; `PENDING_COLOR` di `odontogram-style.ts`. Di atas putih 3.03; `[VERIFIKASI]` kontras tidak dijadikan penanda tunggal: arti disampaikan teks |
| Teks | `--odo-text-label` 13 px, `--odo-text-title-lg` 28 px, `--odo-text-title-md` 22 px | Label pil/pengalih, judul panel kanan layar detail, judul panel probing. Batas bawah 12 px (§6.2) tetap |
| Permukaan | `--odo-surface-border` `#C4C4BF` (putih 1.75:1), `--odo-surface-shadow` | Batas dan bayangan wadah grafik (`odo-surface`); bukan satu-satunya penanda elemen interaktif; kontrol kecil memakai `--input` (3.44:1 di putih) |
| Bayangan gigi | `--odo-tooth-filter`, `--odo-tooth-filter-active` (halo putih), `--odo-tooth-filter-detail` | Bayangan gigi diam, disorot dan tampak detail |
| Tata letak | `--odo-shared-columns` (`21.25rem minmax(0, 1fr)`), `--odo-probe-cell-height` (`clamp(28rem, calc(100svh - 14rem), 36rem)`), `--odo-probe-sheet-max-height` (`calc(100svh - 4.5rem)`), `--odo-sheet-tooth-mm` 5 px, `--odo-detail-columns` (`3.5rem minmax(0, 1fr) minmax(17rem, 20rem)`), `--odo-detail-sticky-top` 4.75 rem, `--odo-legend-columns` (`repeat(auto-fill, minmax(15rem, 1fr))`), `--odo-measured-sample-shadow` | Dipakai lewat kelas `lg:grid-cols-(--…)`, `h-(--…)` dan seterusnya |
| Ukuran grafik (kembar konstanta TS) | `--odo-stack-gap` 0,6 (mm), `--odo-midline-pad` 0,6 (mm), `--odo-chip-slot` 18 px, `--odo-flag-legend` 96 px, `--odo-inner-pad` 16 px, `--odo-flag-dot-gap` 3 px | Sumber nilai = `arch-layout.ts`; kesamaan TS ↔ CSS dikunci `arch-layout.test.tsx`. `--odo-stack-gap` dipakai kelas `.odo-tooth-stack` dan `--odo-midline-pad` dipakai `.odo-midline-end` serta `.odo-midline-start`; rumus `calc(var(--odo-mm) * …)` ditulis di kelas itu, bukan sebagai token `:root`, karena `--odo-mm` baru ditentukan di grafik |
| Kurva animasi | `--odo-ease-enter` `cubic-bezier(0.22, 1, 0.36, 1)`, `--odo-ease-move` `cubic-bezier(0.4, 0, 0.2, 1)`, `--odo-ease-pop` `cubic-bezier(0.34, 1.56, 0.64, 1)`, `--odo-ease-region` `cubic-bezier(0.2, 0.9, 0.3, 1.15)` | §10 |
| Durasi | `--odo-duration-panel` 300 ms | Perubahan tinggi panel detail gigi (`animated-height.tsx`), dengan kurva `--odo-ease-enter` |

- **Atribut `style` untuk variabel `--odo-*`:** nilai hasil hitung geometri atau urutan animasi (`--odo-mm`, `--odo-line-k`, `--odo-band-at`, `--odo-region-opacity`, `--odo-delay`, `--odo-i`, `--odo-line-room`, `--odo-detail-mm`, lebar dan jarak turunannya) boleh dipasang lewat `style`; nilai tetapnya tetap token atau konstanta bernama. Warna kondisi gigi: `--condition-color`. `style` juga boleh memuat properti langsung hasil hitungan, ukuran terukur atau warna dari data: `fill` (warna kondisi dari data, `tooth-art-body.tsx`), `opacity` (`tooth-scale.tsx`), `height` (`animated-height.tsx`) dan `strokeWidth` (`tooth-detail-scale.tsx`); tetap tanpa warna atau ukuran mentah yang ditulis langsung ([../05-code-style-react.md](../05-code-style-react.md) §4.4 Atribut `style`).
- **Ukuran tombol gigi dan penanda warna:** [04-components/README.md](04-components/README.md) dan [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §3.
- **Container query inspektur:** `@min-[17.5rem]/inspector` (`tooth-inspector-style.ts:5–6`) belum bisa menjadi token (CSS tidak menerima variabel di query) `[TERBUKA]` [OQ-120](../09-open-items.md#oq-120).

## 14. Nilai turunan, cadangan dan pengecualian skala (keadaan saat ini)

Bagian ini mencatat nilai di kode yang bukan token resmi supaya tidak dianggap kesalahan atau "dirapikan" tanpa keputusan.

### 14.1 Ukuran kit

| Berkas dan baris | Ukuran |
|---|---|
| `components/ui/tooltip.tsx:49` | `rounded-xs` dan pergeseran vertikal `calc(-50% - --spacing(0.5))` |
| `components/ui/checkbox.tsx:15` | `rounded-checkbox`. Nilai ada di [Radius](02-design-tokens-ukuran.md#73-radius) |
| `components/ui/select.tsx:69`, `components/ui/dropdown-menu.tsx:43,231` | Lebar minimum `min-w-32` |

Ukuran pada `ui/dialog.tsx:58`, `ui/select.tsx:91` dan `ui/sidebar.tsx:240,249,250,253` tidak diganti: belum diputuskan apakah masuk lingkup aturan ukuran kit. Pertanyaannya ada di [Tombol dan form](04-components/01-buttons-forms.md#hal-terbuka) ([OQ-154](../09-open-items.md#oq-154)).

### 14.2 Grid dengan nilai kolom arbitrer

Tulis nilai berbasis skala atau rumus, misalnya `--spacing(N)`, kelas skala Tailwind atau `calc()` dari token. Pakai kelas grid standar bila tata letaknya setara. Pakai token bernama hanya bila tidak ada kelas skala setara.

- Alert memakai dua kolom `grid-cols-[--spacing(4)_1fr]` (`ui/alert.tsx:9`).
- Tabel memakai `grid-cols-[minmax(0,1fr)_auto]` (`ui/table.tsx:21`). Susunan kolom fleksibel dan kolom selebar isinya tidak memiliki kelas standar yang setara. Penjaganya `ui/table.test.tsx:135`.
- Ukuran teks kartu antrean memakai `text-[length:--spacing(8)]` (`queue-today-card.tsx:28`).
- Odontogram memakai `grid-cols-[1fr_2fr]` (`tooth-inspector-levels.tsx:227`) dan `grid-cols-[auto_minmax(0,1fr)]` (`tooth-detail-line-guide.tsx:172`). Rasio 1 : 2 dan kolom selebar isi di samping kolom fleksibel tidak memiliki kelas standar yang setara.

### 14.3 Odontogram

| Berkas:baris | Nilai | Keterangan |
|---|---|---|
| `odontogram.css:76–78` | `.odo-arch-inner { --odo-mm: 5px }` | **Nilai cadangan** skala `--odo-mm` sebelum hasil hitung `arch-layout.ts` dipasang lewat `style` |
| `odontogram.css:105` | `--odo-line-delay` bawaan 300 ms pada `.odo-line` | Jeda gambar garis gusi |
| `odontogram.css:116` | 480 ms pada `.odo-line-bone` (`.odo-line-measured` cadangan 480 ms) | Jeda garis tulang |
| `odontogram.css:745–755` | di `.odo-detail-view`: gusi 420 ms, tulang/pita 600 ms | Jeda animasi layar detail |
| `odontogram.css:1443` | `--odo-line-dash: calc(var(--odo-line-k, 1) * 1.01)` | Rumus turunan panjang garis putus (faktor 1,01 menutup celah pembulatan) |
| `components/odontogram/animated-height.tsx:5` | `EDGE_PAD_PX = 8` | Ruang tepi agar isi di tepi tidak terpotong; durasi dan kurva transisinya di §13 |
| `components/odontogram/tooth-inspector-style.ts:5–6` | `@min-[17.5rem]/inspector` | Ambang lebar panel: `[TERBUKA]` [OQ-120](../09-open-items.md#oq-120), keputusan tersendiri |

## 15. Kontrak cetak PDF (netral, bersama)

Dua PDF (dompdf) memakai satu kontrak cetak: `resources/views/pdf/visit-summary.blade.php` (ringkasan kunjungan; blok `<style>` baris 7–22) dan `resources/views/pdf/operational-report.blade.php` (laporan operasional; baris 7–18). Warna mentah diizinkan **khusus PDF** karena dompdf tidak mendukung variabel CSS; ini satu-satunya tempat hex mentah di luar blok token. Cetak **monokrom** (aman untuk printer hitam-putih).

| Unsur | Nilai bersama |
|---|---|
| `@page` | margin `48px 48px 64px 48px` |
| Body | font **DejaVu Sans** (mendukung aksara latin berdiakritik), 11 px, line-height 1,5, warna `#000000` |
| `h1` | 18 px, margin `0 0 2px 0` |
| `h2` | 13 px, margin `22px 0 8px 0`, padding-bawah 4 px, garis bawah 1 px `#000000` |
| Teks sekunder | `#444444` |
| Tabel | border `#999999` 1 px, padding sel `4px 6px` |
| Header tabel odontogram (hanya `visit-summary`) | latar `#eeeeee` |
| Footer | `fixed`, bawah `-40px`, 9 px `#444444`, garis atas 1 px `#999999`, padding-atas 4 px |

Isi, teks dan kolom tiap PDF dimiliki domain pemilik: ringkasan kunjungan di [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) dan laporan di [../domains/10-reports-audit/backend.md](../domains/10-reports-audit/backend.md) §8. Bila salah satu blade berbeda dari tabel di atas, selisih itu dicatat sebagai temuan, bukan disalin ke sini.

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Ambang container odontogram 17,5 rem | [OQ-120](../09-open-items.md#oq-120); §13 |
| Jeda animasi odontogram | [09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah), §14 |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-193 — warna mentah diizinkan khusus PDF; alasan: dompdf tidak mendukung variabel CSS.
- D-261 — gerak odontogram mengikuti `prefers-reduced-motion`; nilai tetap berupa token atau konstanta bernama; nilai hasil hitung geometri atau urutan animasi boleh lewat `style`. Alasan: gerak berkurang mengikuti eksperimen tampilan yang disetujui user; alasan untuk pengecualian `style` tidak tertulis.
- D-278 — `style` boleh memuat `fill`, `opacity`, `height` dan `strokeWidth` hasil hitungan atau data odontogram; alasan tidak tertulis selain nilai berasal dari data atau ukuran terukur.
- D-220 (butir 7), D-228 — warna kondisi gigi di odontogram berasal dari data kondisi lewat `--condition-color` dan `fill` (§13); alasan tidak tertulis.
- D-423 — ukuran arbitrer di komponen kit (tooltip, checkbox, select, dropdown-menu, sidebar) diganti skala setara; bila cek visual menuntut ukuran tetap, dijadikan token bernama; ukuran di `sidebar.tsx` yang tersisa menunggu [OQ-154](../09-open-items.md#oq-154); alasan tidak tertulis.
- D-424 — kontrak cetak PDF netral dan bersama sesuai kedua PDF yang ada; alasan tidak tertulis.
- D-425 — transisi tinggi odontogram memakai durasi dan kurva odontogram bernama setelah cek visual; alasan tidak tertulis. Selesai lewat D-1093.
- D-426 — notasi token dan kelas tata letak berbasis skala atau rumus dipakai konsisten; kelas grid standar bila setara; alasan tidak tertulis.
- D-449 — bayangan 1 px dan rumus jarak grafik gigi memakai token resmi; ambang lebar panel tetap keputusan tersendiri ([OQ-120](../09-open-items.md#oq-120)); alasan tidak tertulis. Bayangan dan jarak selesai dikerjakan lewat D-1094.
- D-450 — nilai cadangan 5 px, jeda animasi 420/480/600 ms dan rumus turunan dicatat sesuai kode (§14.3); alasan tidak tertulis.
- D-1080 — Token `--radius-checkbox` bernilai 4 px. `rounded-sm` di proyek bernilai 8 px sehingga skala tema memerlukan token tersendiri untuk mempertahankan radius kotak centang.
- D-1093 — keputusan user 25 Des 2026: tinggi panel detail gigi bergerak 300 ms (`--odo-duration-panel`) dengan `--odo-ease-enter`, menggantikan `ease-out`; alasan: sama dengan gerak lain di layar gigi. Gerak yang dikurangi tetap mematikan transisinya.
- D-1094 — rumus jarak grafik yang memakai `--odo-mm` ditulis di kelas bernama (`.odo-tooth-stack`, `.odo-midline-end`, `.odo-midline-start`), bukan sebagai token `:root`; alasan: `--odo-mm` baru ditentukan di elemen grafik, sehingga token di `:root` menghasilkan jarak yang salah tanpa galat.
