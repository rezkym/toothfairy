# Catatan jalur A (T12.1) — M12 [D-243]

Diisi **hanya** oleh worker jalur A, satu bagian per microtask. Isinya dituangkan ke dokumen bersama di T12.8. Sumber nilai token: tema pada branch eksperimen `experimental/odontogram-interaktif` `893e658` (tema pada `experiment/ui-mirip-referensi` identik; dicek dengan `git diff`).

---

## MT-T12.1-01 — Token tema dan CSS odontogram terpisah

- **Branch / commit:** `refactor/t12-1-01-token-tema`; hash merge ke `feature-m12a` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `resources/js/lib/design-tokens.test.tsx` (Vitest; bentuk disetujui orchestrator). Lokasi di `resources/js/lib` karena `vite.config.ts` hanya memuat `resources/js/**/*.test.tsx` (berkas itu bukan milik jalur A). Awal: 5 dari 8 test gagal ("app.css mengimpor odontogram.css", "token tema baru ada" → `--background` masih `var(--brand-mint)`, "token lama teal/mint sudah dihapus", "satu nama token per nilai", "odontogram.css memuat --odo-*" → berkas belum ada). Dua test "nilai warna mentah hanya di dalam blok definisi token" dan "setiap var(--x) terdefinisi" lulus pada keadaan awal dan menjadi penjaga (gagal bila CSS eksperimen disalin mentah).
- **Test lama yang harapannya berubah (D-254 butir b, dasar D-252):** `tests/Browser/DesignTokenTest.php`, hanya nilai/baris yang gagal karena tema (bukti gagal: `storage/logs/orca/m12-a/mt01-designtoken-lama-merah.log`, berkas lama dijalankan terhadap CSS baru):
  - latar halaman: `document.body` `#F0F9F8` → `document.documentElement` `#DBE2DA` (latar kini dipasang di `<html>` lewat `bg-app`; `body` transparan);
  - tombol login `#007599` → `#C94500`;
  - tabel token: dihapus `--brand-teal`, `--brand-mint` (token dihapus, lihat bawah) dan `--sidebar-hover` (kini putih transparan `rgb(255 255 255 / 0.55)`, tidak bisa dibaca sebagai hex buram); nilai baru `--primary #C94500`, `--ring #C94500`, `--background #DBE2DA`, `--primary-hover #B33D00`, `--primary-active #9A3400`, `--primary-soft #FFF0E6`, `--foreground #1C1C1F`, `--muted-foreground #55555A`, `--placeholder #6B6B70`, `--muted #F7F7F6`, `--secondary #F3F3F2`, `--accent #F2F2F1`, `--border #EBEBEA`, `--rule #F1F1F0`, `--input #8A8A8F`, `--tab-active #232227`, `--neutral-solid #55555A`, `--neutral-soft #F5F5F4`, `--neutral-foreground #3A3A3F`, `--neutral-border #EBEBEA`; status dan brand pink tidak berubah;
  - `--radius` `10px` → `12px`.
  Judul test `DL-47` → `D-252` pada empat test yang berubah; test font (DL-46) dan bayangan `--shadow-float` tidak berubah.
- **Token lama → baru** (nilai hex acuan `design/02`; baru = kode eksperimen):

  | Token | Lama | Baru |
  |---|---|---|
  | `--background` | `#F0F9F8` (alias `--brand-mint`) | `#dbe2da`, dipakai bersama gradien `--app-gradient` lewat `bg-app` di `<html>` |
  | `--foreground` | `#111827` | `#1c1c1f` |
  | `--primary`, `--ring`, `--sidebar-primary` | `#007599` (alias `--brand-teal`) | `#c94500` (`--ring` = `var(--primary)`) |
  | `--primary-hover` / `--primary-active` / `--primary-soft` | `#00627F` / `#005068` / `#E0F2F6` | `#b33d00` / `#9a3400` / `#fff0e6` |
  | `--secondary` / `--accent` | `#EEF4F4` (keduanya) | `#f3f3f2` / `#f2f2f1` |
  | `--muted` / `--muted-foreground` | `#F3F6F6` / `#4B5563` | `#f7f7f6` / `#55555a` |
  | `--placeholder` | `#6B7280` | `#6b6b70` |
  | `--border` / `--rule` / `--input` | `#E3EAE9` / `#EEF3F2` / `#7E8C8B` | `#ebebea` / `#f1f1f0` / `#8a8a8f` |
  | `--tab-active` | `#111827` | `#232227` |
  | `--neutral-solid` / `-soft` / `-foreground` / `-border` | `#4B5563` / `#F3F6F6` / `#374151` / `#E3EAE9` | `var(--muted-foreground)` (`#55555a`) / `#f5f5f4` / `#3a3a3f` / `var(--border)` (`#ebebea`) |
  | `--radius` | `10px` | `12px` |
  | `--sidebar` | `var(--brand-mint)` | `transparent` |
  | `--sidebar-hover` (`--sidebar-accent`) | `#E4F0EF` | `rgb(255 255 255 / 0.55)` |
  | `--card`, `--popover`, `--primary-foreground` | `oklch(1 0 0)` ditulis tiga kali | `var(--white)`; `--white: oklch(1 0 0)` token baru (satu nama per nilai) |
  | Status (`info`, `success`, `warning`, `danger`), `--brand-pink`, `--brand-pink-soft`, `--overlay`, `--destructive`, `--shadow-float` | — | tidak berubah |
  | **Baru** | — | `--radius-sheet` 28px (lembar ≥768px), `--radius-tab-strip` 22px; bayangan `--shadow-sheet`, `-soft`, `-tab`, `-glass`, `-primary` (bayangan oranye merujuk `--primary` dan `--primary-active` lewat `color-mix`); kaca `--glass`, `--glass-hover`, `--glass-border`; gradien `--app-gradient`, `--primary-gradient` (titik tengah = `var(--primary)`), `--tab-strip-gradient`; utilitas `bg-app`, `bg-primary-gradient`, `bg-tab-strip` |

  Alasan `--radius-sheet` dan `--radius-tab-strip`: eksperimen memakai `rounded-[28px]` dan `rounded-[22px]` (ukuran mentah) di layout dan tab; token dibuat supaya komponen tidak memuat ukuran piksel mentah (aturan jalur). Pemakai `rounded-tab-strip`: berkas tab milik F1/F2.
- **Token dihapus + bukti:** `--brand-teal` dan `--brand-mint` (tidak lagi dirujuk token mana pun karena `--primary`, `--background`, `--sidebar` bernilai baru). Bukti `rg -n "brand-teal|brand-mint" resources app tests routes database lang config` setelah perubahan: hanya `design-tokens.test.tsx` (penjaga "sudah dihapus") dan `DesignTokenTest.php` (baris diperbarui di atas; setelah pembaruan baris itu hilang). `--brand-pink`, `--brand-pink-soft` **dipertahankan** (dipakai `bg-brand-pink` di `notification-bell`, `date-strip`, `bg-brand-pink-soft` di `booking-summary-sheet`).
- **Pemindahan ke `resources/css/odontogram.css`:** seluruh `--odo-*` dan kelas `odo-*` (±1.350 baris dari `app.css` eksperimen baris 268 ke akhir). Perubahan hanya penataan, perilaku tidak berubah: (1) semua blok `:root` odontogram digabung satu di awal berkas; (2) lima nilai warna mentah di luar definisi menjadi token `--odo-tooth-filter`, `--odo-tooth-filter-active`, `--odo-tooth-filter-detail` (tiga `drop-shadow` gigi), `#000` pada mask menjadi `black` (mask hanya memakai alfa); (3) kurva animasi yang diulang menjadi token `--odo-ease-enter`, `--odo-ease-move` (yang sudah ada tetapi tidak dipakai di 13 tempat), `--odo-ease-pop`, `--odo-ease-region`; (4) penanda `EXP-ODO-*`, `R6b`, `R7a..d` pada komentar dibuang. `app.css` meng-`@import './odontogram.css'`. **Berkas ini diserahkan ke jalur E1 setelah A merge.** Pada `staging` belum ada TSX yang memakai kelas `odo-*` (komponen ada di E1/E2), sehingga CSS-nya belum dipakai sampai E1/E2 merge; test (a) "var(--x) terdefinisi" baru mengunci `var(--odo-*)` penuh setelah E1/E2 merge.
- **Catatan untuk E1:** `odontogram.css` masih berisi blok `@media (prefers-reduced-motion: reduce)` (±8 tempat) padahal D-240 menyatakan dukungan itu tidak diterapkan; tidak diubah (di luar tugas A). Keputusan di tangan orchestrator/E1.
- **Kontras tema baru (dihitung WCAG 2.1; dasar `design/07` §5):** putih di atas `--primary` 4,84 ✔; putih di atas `--primary-hover` 5,86 ✔, `--primary-active` 7,33 ✔; `--foreground` di atas `--background` 12,87 ✔; `--muted-foreground` di atas putih 7,41, di atas `--background` 5,61 ✔; `--placeholder` di atas putih 5,30 ✔; `--input` di atas putih 3,44 ✔ (non-teks ≥3); `--ring` (`--primary`) di atas putih 4,84 ✔. **Di bawah batas (temuan, tidak diperbaiki; butuh keputusan):** teks `--primary` di atas `--background` 3,67 (<4,5 untuk teks; berlaku bila ada link/teks oranye langsung di latar); teks `--primary` di atas `--primary-soft` 4,35 (<4,5); `--input` di atas `--background` 2,60 (<3 untuk non-teks bila kontrol tanpa latar putih); putih di atas titik teratas gradien tombol `#da560f` 3,95 (teks ada di tengah tombol, titik tengah 4,84).
- **Kebutuhan perubahan dokumen bersama (dituangkan di T12.8):**
  - `DESIGN.md`: aturan emas 2 ("latar polos mint, tanpa gradasi/kaca") → latar gradien sage-krem + kaca untuk lonceng/tombol menu; aturan 3 ("teal untuk aksi, mint untuk latar, pink hanya isian") → oranye untuk aksi, latar `--background` + gradien; aturan 7 ("kartu tanpa bayangan") → lembar/kartu boleh bayangan lembut (`shadow-sheet`, `shadow-soft`).
  - `design/02-design-tokens.md`: §2 (brand teal/mint dihapus; oranye `--primary`), §3 (turunan oranye), §4 (netral hangat, `--sidebar-hover` translusen, `--tab-active`), §7.3 (`--radius` 12px; `--radius-sheet` 28px, `--radius-tab-strip` 22px), §8 (bayangan: `sheet`, `soft`, `tab`, `glass`, `primary`; gradien dan kaca tidak lagi dilarang; overlay tetap), §12 (nama token baru, `bg-app`/`bg-primary-gradient`/`bg-tab-strip`, `--white`, pemisahan `odontogram.css`); semua angka kontras di §2–§5 (dihitung ulang di atas).
  - `design/04`: tombol utama gradien oranye (di MT-02 akan ditambah detail).
