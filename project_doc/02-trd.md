# 02 — TRD (Technical Requirements Document)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; 24 Nov 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 3 Des 2026 — dasar persetujuan paket `@dnd-kit/sortable` dan `@dnd-kit/utilities` [D-381]; 4 Des 2026 — baris seeder uji §4 diselaraskan data demo realistis [D-393]; 4 Des 2026 — grup container staging `toothfairy_staging`: §1, §2.3 (`HOST`), §4 "Staging dengan Docker", §5 [D-394]; 4 Des 2026 — §4 "CI GitHub Actions" [D-397]; 5 Des 2026 — §4 langkah catat huruf dan hasil run `47365742528` [D-398]; 5 Des 2026 — §4 "CI GitHub Actions" dipecah menjadi job `cek`, `php`, `browser` (3 shard), dan `ci` [D-403]; 5 Des 2026 — §4 hasil run terukur (run `47527226386`) [D-405] |
| Sumber | `01-prd.md` v1.6 §8, §13 [D-276, D-280, D-394]; `.github/workflows/tests.yml` [D-397]; keputusan D-01..D-08 (paket service ditambah D-36); fakta terverifikasi dari Packagist/npm/GitHub `laravel/react-starter-kit` (branch `main`) pada 6 Nov 2026 |
| Turunan | `03-system-design.md`, `05-backend-schema.md`, `06-code-style.md` |

Label: `[PRD …]` dari PRD · `[D-xx]` keputusan user · `[KIT]` fakta isi starter kit yang sudah dicek · `[DL-xx]` usulan tim (lihat decision log) · `[VERIFIKASI]` wajib dicek ulang saat scaffold karena belum dicek langsung.

## 1. Lingkungan pengembangan (terverifikasi di mesin developer)

| Komponen | Versi terpasang | Keterangan |
|---|---|---|
| macOS | Darwin 24.3 | |
| PHP | 8.5.2 | Memenuhi syarat kit `php ^8.3` [KIT] |
| Composer | 2.8.11 | |
| Node.js | 24.19.0 | |
| npm | 11.17.0 | Package manager JS yang dipakai (pnpm tidak terpasang); lockfile = `package-lock.json` |
| Laravel Installer | 5.23.2 | |
| Docker / Compose | 28.0.4 / v2.34 | Development: hanya MySQL [D-06]. Staging: grup `toothfairy_staging` berisi enam container (§4 "Staging dengan Docker") [D-394] |
| MySQL | 8.4 (image `mysql:8.4`) | Development: container `toothfairy-mysql`, `127.0.0.1:3306`. Staging: container `mysql` dalam grup `toothfairy_staging`, `127.0.0.1:3307` [D-394] |

## 2. Stack aplikasi

### 2.1 Backend & frontend (satu aplikasi Laravel di root repo) [PRD §8.1, D-05]

| Lapisan | Pilihan | Versi acuan | Sumber |
|---|---|---|---|
| Framework | Laravel | `^13.17` (terbaru 13.40.0) | [KIT] |
| Auth backend | Laravel Fortify | `^1.37.2` | [KIT] |
| Jembatan halaman | Inertia.js (`inertiajs/inertia-laravel` + `@inertiajs/react`) | `^3.0` (terbaru react 3.11.0) | [KIT] |
| Route typed untuk TS | Laravel Wayfinder | `^0.1.14` | [KIT] |
| UI | React | `^19.2` (terbaru 19.3.1) | [KIT] |
| Bahasa frontend | TypeScript `strict: true`, `noImplicitAny: true` | `^5.7.2` di kit | [KIT] |
| Komponen UI | shadcn/ui (style `new-york`, Radix UI), ikon `lucide-react`, toast `sonner` (konfigurasi: `design/04-components.md` §9 [DL-48]) | sesuai kit | [KIT] |
| CSS | Tailwind CSS v4 (`@tailwindcss/vite`) | `^4.0` | [KIT] |
| Build & lint/format JS | Vite+ (`vp dev`, `vp build`, `vp check`) + React Compiler (babel) | `vite-plus 1.4.0` | [KIT] |
| Lint/format PHP | Laravel Pint (preset `laravel`), Larastan level 7 | sesuai kit | [KIT] |
| Testing | Pest + Pest Browser Testing (Playwright) | dipilih saat `laravel new` | [D-04, D-07] Hasil VERIFIKASI: `pestphp/pest-plugin-browser` v5.2.0 + `playwright` 1.65.0, dipasang di MT-T0.4-02 (§2.4; `08-testing.md` §2.1) |
| Test komponen React | Vitest + `@testing-library/react` + `jsdom` (paket dev npm), file `resources/js/**/*.test.tsx` | versi terbaru saat T0.4, dicatat di §2.4 | [D-37] Hasil VERIFIKASI (MT-T0.4-03): Vite+ kit sudah membawa Vitest 5.0.5; dipakai lewat `vp test` (`npm run test`), `vitest` tidak dipasang terpisah — hanya `@testing-library/react` dan `jsdom` (§2.4; `08-testing.md` §2.1) |
| Database | MySQL 8.4 | | [D-06] |

TypeScript dikunci mengikuti versi yang dibawa kit (`^5.7.2`), **bukan** dinaikkan ke TS 7 secara manual, agar kompatibel dengan tooling kit [DL-29].

### 2.2 Paket tambahan yang disepakati [PRD §8.1, Q22–Q23]

| Paket | Fungsi | Versi terbaru (6 Nov 2026) |
|---|---|---|
| `spatie/laravel-permission` | Role & permission | 8.4.0 |
| `spatie/laravel-activitylog` | Audit log | 5.1.3 |
| `spatie/laravel-medialibrary` | Lampiran medis privat | 11.23.x |
| `maatwebsite/excel` | Ekspor XLSX/CSV | 3.1.x (rencana awal); terpasang **4.0.6** — lihat §2.4 |
| `barryvdh/laravel-dompdf` | Ekspor PDF | 3.1.2 |
| `@fontsource-variable/plus-jakarta-sans` (npm) | Font aplikasi di-host sendiri [DL-46] | versi terbaru saat M0, dicatat di §2.4 |
| `@tanstack/react-table` (npm, API v9) | Data Table headless untuk delapan daftar petugas/admin: urut kolom di server dan pilih baris [D-265, persetujuan user 23 Nov 2026]; hanya `rowSortingFeature` (`manualSorting`) dan `rowSelectionFeature` yang dipakai, paginasi tetap tautan server `ui/pagination` (`design/04` §7.1a) **[Diubah D-285/D-286 (keputusan user 25 Nov 2026, dicatat 30 Nov 2026): dipakai semua tabel daftar; `rowPaginationFeature` + `manualPagination` kini juga dipakai, paginasi `DataTablePagination` bernomor (D-294).]** | `^9.3.1` (terpasang 9.3.1) |
| `lottie-react` (npm) | Animasi Lottie dekoratif untuk keadaan kosong semua Data Table [D-305, persetujuan user 1 Des 2026]; membawa `lottie-web` 5.13.0; berkas animasi lokal `resources/js/assets/lottie/empty-table.json`, komponen dimuat lazy (`design/04` §7.1a). API 3.x: dipakai ekspor bernama `LottieLight` (renderer svg `lottie_light`; animasi tanpa expressions/aset gambar; keputusan orchestrator, user dapat mengubah), prop `src`; chunk lazy 227,89 kB (gzip 58,49); build masih menampilkan peringatan `[EVAL]` dari `lottie.js`/`lottie_svg.js` (barrel `lottie-react`), tetapi chunk akhir tanpa `eval`/`new Function` (diperiksa grep pada hasil build) | `^3.1.2` (terpasang 3.1.2) |
| `react-day-picker` (npm) | Kalender `ui/calendar` untuk pemilih tanggal filter daftar (`DateRangeFilter`, `DatePickerFilter`) [D-292, D-293; disetujui user 25 Nov 2026, dikonfirmasi 30 Nov 2026 tetap v10]; turunan yang ikut terpasang `date-fns` dan `@date-fns/tz` (bukan paket yang disetujui terpisah) | `^10.0.2` (terpasang 10.0.2) |
| `@radix-ui/react-popover` (npm) | Popover `ui/popover` pembungkus kalender pemilih tanggal [D-292, D-293; disetujui user 25 Nov 2026]; paket Radix pendukungnya sudah ada di lock | `^1.3.1` (terpasang 1.3.1) |
| `@radix-ui/react-tabs` (npm) | Tab bergaris `ui/tabs` untuk `staff/delegations` (Delegasi \| Permintaan) [D-333; disetujui user 2 Des 2026, satu-satunya paket baru W6]; paket Radix pendukungnya sudah ada di lock | `^1.2.1` (terpasang 1.2.1) |
| `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities` (npm) | Drag-and-drop kotak janji temu di kalender asisten v2: `core` untuk `DndContext`, sensor pointer/keyboard, `DragOverlay`, dan pengumuman `aria-live` bawaan (drag di pita sesi, urut ulang dan pindah sesi); `sortable` untuk urut ulang di panel daftar pasien sesi; `utilities` untuk `CSS.Transform`/`CSS.Translate` [D-316; izin paket dari keputusan user 1 Des 2026, `sortable`/`utilities` tercakup izin "@dnd-kit" menurut keputusan orchestrator turunan] **[diperbarui D-381 (keputusan user 3 Des 2026): disetujui user D-381 (sortable 10.0.0, utilities 3.2.2); D-316 hanya menyetujui `@dnd-kit/core` secara eksplisit, jadi dasar "tercakup izin" di atas digantikan persetujuan ini; ketiganya dipakai mode "Atur urutan" (`session-reorder-list.tsx`)]**; turunan yang ikut terpasang `@dnd-kit/accessibility` (bukan paket yang disetujui terpisah). Nilai `transform`/`transition` dari paket ini adalah satu-satunya pengecualian `style` di luar `--slot-*` di kalender (`06-code-style.md` §C2) | `^6.3.1`, `^10.0.0`, `^3.2.2` (terpasang 6.3.1, 10.0.0, 3.2.2; 1 Des 2026) |

Aturan instalasi: pasang satu per satu dengan `composer require <paket>` (tanpa constraint manual), jalankan test setelah tiap paket. Bila Composer menolak karena tidak kompatibel dengan Laravel 13/PHP 8.5, **berhenti dan laporkan**; jangan memaksa (`--ignore-platform-reqs`) [PRD §8.1 catatan kompatibilitas]. Versi final dikunci oleh `composer.lock` dan dicatat ulang di §2.4.

**Tidak boleh menambah paket lain** tanpa entri decision log (YAGNI).

### 2.3 Service WhatsApp (`whatsapp-service/`) [PRD OPS-01, D-03]

| Komponen | Pilihan |
|---|---|
| Runtime | Node.js 24 |
| Bahasa | TypeScript, dijalankan langsung oleh Node (type stripping) — hanya sintaks yang bisa di-*strip* (`erasableSyntaxOnly`: tanpa `enum`, `namespace`, parameter property) [DL-22]. Hasil VERIFIKASI (MT-T7.1-01, 12 Nov 2026): lihat di bawah tabel |
| Library WhatsApp | `@whiskeysockets/baileys` **`7.0.1` exact** (tanpa `^`) [D-03, diganti D-396; sebelumnya `7.0.0-rc14`]. Hasil VERIFIKASI (MT-T7.1-01, rc14): `engines` `node >=20.0.0` (cocok Node 24); hasil D-396: lihat di bawah tabel |
| HTTP server | Modul bawaan `node:http` (tanpa Express) — 4 endpoint (`send-otp`, `health`, `pairing-qr`, `pairing/reset` [D-202 c]) [DL-22, DL-23] |
| Alamat dan port | Env `HOST` (bawaan `127.0.0.1`; nilai kosong = bawaan) dan `PORT` (bawaan `3001`, 1–65535) [D-394]. Development memakai bawaan; di container staging `HOST=0.0.0.0` agar container `app`, `queue`, dan `scheduler` dapat memanggil `http://whatsapp:3001`, dan port itu **tidak** dipublikasikan ke laptop. Nilai `HOST` hanya mengatur alamat bind; kontrak HMAC [DL-23] tidak berubah |
| Gambar QR pairing | `qrcode` (npm) — mengubah string QR Baileys menjadi data URL PNG untuk halaman `admin/whatsapp` (T7.4) [D-36]. Terpasang `qrcode` **1.5.4** exact (engines `node >=10.13.0`); tanpa `@types/qrcode` — tipe fungsi yang dipakai (`toDataURL`) dideklarasikan lokal di `whatsapp-service/src/types/qrcode.d.ts` [D-196]; QR dibuat dengan `margin: 2`, `width: 320` |
| Type check | `tsc --noEmit` — paket dev `typescript` **5.9.3** (sama dengan root, bukan 7.x) + `@types/node` **24.19.2** (seri 24 = Node 24), exact [D-36, D-195] |
| Test | `node --test` (bawaan Node), script `test` di `package.json` |
| Penyimpanan sesi Baileys | Folder `whatsapp-service/storage/auth/` (gitignored, permission 700) |

Hasil VERIFIKASI MT-T7.1-01 (12 Nov 2026, Node v24.19.0, npm 11.17.0; dibaca dari `whatsapp-service/package-lock.json` dan perintah yang dijalankan; keputusan D-195):

- **Paket terpasang** (semua `--save-exact`, tanpa `^`/`~`): `@whiskeysockets/baileys` 7.0.0-rc14, `qrcode` 1.5.4 (dependencies); `typescript` 5.9.3, `@types/node` 24.19.2 (devDependencies). `npm install` menghasilkan 99 + 1 paket tambahan di pohon (126 entri lock), `found 0 vulnerabilities`, tanpa pesan `deprecated`. Versi terbaru di npm pada hari itu: `typescript` **7.0.2** (major baru; sengaja tidak dipakai agar sama dengan root 5.9.3 dan TRD §2.4), `@types/node` 26.6.6 (sengaja seri 24 mengikuti Node 24; root memakai 22.20.5), `qrcode` 1.5.4 (sama).
- **`engines` Baileys:** `node >=20.0.0`. Dependensi langsung: `ws`, `pino`, `p-queue`, `libsignal`, `lru-cache`, `@hapi/boom`, `protobufjs`, `music-metadata`, `whatsapp-rust-bridge`, `async-mutex`, `@cacheable/node-cache`. Peer dependency `jimp`, `audio-decode`, `link-preview-js` ditandai opsional; `sharp` (`*`) tanpa penanda opsional tetapi tidak menimbulkan peringatan; tidak ada yang dipasang (tidak dibutuhkan untuk kirim teks OTP).
- **Peringatan npm 11.17 `allow-scripts`:** dua paket punya skrip install yang tidak otomatis dijalankan — `@whiskeysockets/baileys@7.0.0-rc14` (`preinstall: node ./engine-requirements.js`, hanya pemeriksa versi Node) dan `protobufjs@7.6.6` (`postinstall`). Tidak disetujui/diubah di MT-T7.1-01 (butuh izin; `package.json` tidak memuat `allowScripts`). Hasil pemeriksaan MT-T7.1-02: lihat bullet "Hasil VERIFIKASI MT-T7.1-02" di bawah — **tidak menghalangi** Baileys.
- **Type stripping Node 24.19.0:** aktif **tanpa flag** (stabil; dokumentasi <https://nodejs.org/docs/latest-v24.x/api/typescript.html>). File `.ts` dijalankan langsung; `enum` ditolak dengan `ERR_UNSUPPORTED_TYPESCRIPT_SYNTAX: TypeScript enum is not supported in strip-only mode`. Node mengabaikan `tsconfig.json`; opsinya hanya dipakai `tsc`. Impor relatif wajib berekstensi `.ts`.
- **`tsconfig.json`** = rekomendasi resmi Node untuk type stripping (`noEmit`, `target: esnext`, `module: nodenext`, `rewriteRelativeImportExtensions`, `erasableSyntaxOnly`, `verbatimModuleSyntax`) + `strict` dan `skipLibCheck`; `include`: `src`, `test`.
- **Perintah:** `start` = `node --env-file-if-exists=.env src/server.ts` (bawaan Node, tanpa `dotenv`; berkas `server.ts` dibuat di MT-T7.1-02), `typecheck` = `tsc --noEmit`, `test` = `node --test "test/**/*.test.ts"` (glob dikutip; Node 24.19 mengembangkan glob sendiri). `engines`: `node >=24`.
- **Dampak ke pemeriksaan root:** `npm run check` (Vite+) **ikut memeriksa** `whatsapp-service/**/*.ts` dan `package.json`/`tsconfig.json` di sana (format: gaya root 4 spasi, kutip tunggal, titik koma, lebar 80; lint typeAware lulus); `whatsapp-service/node_modules` **tidak** ikut tersapu. `npm run types:check` (include `resources/js`) dan `npm run test` (Vitest, include `resources/js/**/*.test.tsx`) tidak menyentuh folder ini. Konfigurasi root tidak diubah.

Hasil VERIFIKASI MT-T7.1-02 (13 Nov 2026, Node v24.19.0, npm 11.17.0; keputusan D-196):

- **Skrip install (allow-scripts) tidak menghalangi Baileys.** `.npmrc` root proyek berisi `ignore-scripts=true`; `npm config ls -l` di `whatsapp-service/` menampilkan `ignore-scripts = false ; overridden by project`, `allow-scripts = [""]`, `allow-scripts-pending = false`, `strict-allow-scripts = false`. Jadi **semua** skrip install (juga di root) memang tidak berjalan, bukan hanya dua paket di atas. Isi skripnya (dibaca dari `node_modules`): `@whiskeysockets/baileys` `preinstall` = `engine-requirements.js` → hanya `process.exit(1)` bila Node < 20; `protobufjs@7.6.6` `postinstall` = `scripts/postinstall.js` → hanya menulis peringatan ke stderr bila awalan versi dependen berbeda dari `versionScheme "~"`, tanpa menulis file. Tidak ada yang dibutuhkan saat runtime. Tindakan: **tidak ada** (skrip tidak disetujui, konfigurasi npm tidak diubah).
- **Runtime Baileys 7.0.0-rc14 di Node 24.19.0 terbukti:** `import makeWASocket, { useMultiFileAuthState, DisconnectReason } from '@whiskeysockets/baileys'` termuat tanpa skrip install (`DisconnectReason.loggedOut` = 401). `npm --prefix whatsapp-service run start` dengan secret uji dari environment shell, koneksi nyata ke server WhatsApp, tanpa scan QR, ±15 dtk: log `server_started`, lalu `connection_state` → `needs_pairing` (±1 dtk); `GET /internal/health` bertanda tangan → `{"connection":"needs_pairing"}`; `GET /internal/pairing-qr` → `data:image/png;base64,…` (7.550 karakter); tanpa signature → 401; SIGINT → proses berhenti normal (exit 0, port 3001 bebas). Folder `storage/auth/` terbentuk dengan permission 700 dan dihapus sesudah run (kosong, belum pernah dipairing). Pairing sungguhan (scan QR dengan ponsel) belum diuji — UAT manual.
- **API RC14 yang dipakai** (dibaca dari `lib/**/*.d.ts` terpasang): `makeWASocket(config)` (export default), `useMultiFileAuthState(folder)` → `{ state, saveCreds }`, event `connection.update` (`connection`, `lastDisconnect.error`, `qr`) dan `creds.update`, `sock.sendMessage(jid, { text })`, `sock.end(error)`, `DisconnectReason` (`loggedOut` 401, `forbidden` 403, `multideviceMismatch` 411, `connectionReplaced` 440, `badSession` 500, `restartRequired` 515). `printQRInTerminal` ditandai removed di tipe, jadi tidak dipakai.
- **Tipe `qrcode`:** tanpa tipe bawaan → `tsc` mengeluarkan TS7016 pada `import QRCode from 'qrcode'`; diatasi dengan deklarasi lokal (bukan `@types/qrcode`).
- **Lint root:** setelah `src/whatsapp-connection.ts` ada, lint tipe-aware `npm run check` mulai me-resolve tipe Node untuk `whatsapp-service/**/*.ts`; pemanggilan `describe()`/`test()` `node:test` diberi awalan `void` agar lulus `no-floating-promises` (`denyWarnings`), konfigurasi root tidak diubah.

Hasil VERIFIKASI D-396 (4 Des 2026, Node v24.19.0, npm 11.17.0; keputusan D-396):

- **Versi:** `@whiskeysockets/baileys` diganti `7.0.0-rc14` → **`7.0.1` exact**; hanya baris Baileys di `package.json` yang berubah. `package-lock.json` service: hanya entri Baileys (versi, `resolved`, `integrity`) dan baris dependensi akar; **tidak ada paket transitif yang berubah**. `dependencies`, `peerDependencies`, `engines` (`node >=20.0.0`), dan `scripts.preinstall` di 7.0.1 sama persis dengan rc14 (`npm view`).
- **Versi WhatsApp Web bawaan** (`lib/Defaults/index.js`): rc14 `[2, 3000, 1043857760]` → 7.0.1 `[2, 3000, 1056491763]` (dibaca dari `node_modules`).
- **API yang dipakai** masih ada di tipe terpasang: `makeWASocket` (default), `useMultiFileAuthState`, `DisconnectReason` (`loggedOut`, `restartRequired`, `connectionReplaced`, `forbidden`, `badSession`, `multideviceMismatch`), `sendMessage`, `logout`, `end`, `user`. Kode `whatsapp-service/src/` dan test tidak diubah: typecheck lulus, 90 test service lulus.
- **Uji koneksi sungguhan di host (4 Des 2026, worker penguji, Node v24.19.0, port 3099, secret acak dari shell, tanpa scan QR): log `server_started` lalu `connection_state needs_pairing`, **tanpa `status_code 405`**; `/internal/health` bertanda tangan → `{"connection":"needs_pairing"}`; `/internal/pairing-qr` → data URL PNG (7.622 karakter); tanpa tanda tangan → 401; SIGINT → berhenti normal dan port bebas; folder `storage/auth` (700, belum dipairing) dihapus sesudah uji.
- **Uji container staging (image `toothfairy-staging-whatsapp:local` dibangun dari worktree ini, hanya container `whatsapp` dibuat ulang): Baileys di container `7.0.1`; log `needs_pairing` tanpa 405 (sebelum diganti: 405 kira-kira tiap 35 detik); `WhatsappServiceClient::health()` dari container `app` → `needs_pairing`. Penyebab 405 terbukti: sesudah versi diganti, 405 hilang.
- **Pairing dan OTP sungguhan, uji user 4 Des 2026:** superadmin memindai QR di halaman WhatsApp staging (`http://localhost:8080`, container `whatsapp` Baileys 7.0.1), status berubah menjadi tersambung, lalu "Lupa kata sandi" ke nomor WhatsApp asli user berhasil (OTP diterima dan dipakai). Hasil: **berhasil**.
- **Uji nginx staging (penguji, 4 Des 2026):** `web` dibuat ulang dari worktree ini (`nginx -t` lulus, `/login` 200); `app` dibuat ulang sampai IP-nya berganti (`172.22.0.4` → `172.22.0.8`); tanpa menyalakan ulang `web`, `/login` tetap 200 dan healthcheck `web` healthy; `whatsapp` tetap healthy tanpa 405. Hasil: **berhasil**.
- **F2 penuh** (penguji, 4 Des 2026, HEAD `95919bb`), semua exit 0: Vitest 2627, Pest paralel Unit+Feature+Browser 6466, Concurrency 9, WhatsApp typecheck + test 90; sama dengan pembanding `staging` `a94d892`.

Baileys 7.0.1 adalah rilis resmi (bukan lagi RC). Aturan tetap: upgrade Baileys hanya lewat entri decision log + uji kirim OTP ulang.

### 2.4 Versi terkunci (diisi setelah scaffold)

Setelah tahap scaffold (`09-implementation-plan.md` M0), isi tabel ini dari `composer.lock` / `package-lock.json`. Sebelum diisi, versi di §2.1–2.3 hanya acuan.

| Paket | Versi terkunci |
|---|---|
| laravel/framework | v13.40.0 |
| laravel/fortify | v1.41.0 |
| inertiajs/inertia-laravel | v3.7.0 |
| @inertiajs/react | 3.11.0 |
| react / react-dom | 19.3.1 |
| typescript | 5.9.3 |
| pestphp/pest | v5.3.5 |
| pestphp/pest-plugin-browser (dev) | v5.2.0 |
| playwright (npm, `devDependencies`; sebelumnya `dependencies`, dipindah D-278 butir 5e dengan versi yang sama) | 1.65.0 |
| spatie/laravel-permission | 8.5.0 |
| spatie/laravel-activitylog | 5.1.4 |
| spatie/laravel-medialibrary | 11.23.12 |
| maatwebsite/excel | 4.0.6 (menarik phpoffice/phpspreadsheet 5.10.0) |
| barryvdh/laravel-dompdf | v3.1.2 (menarik dompdf/dompdf v3.1.6) |
| laravel/chisel | v0.1.1 — masih tercantum di `composer.json` kit, tetapi tidak terpakai (skrip `chisel.php` sudah terhapus, lihat §3) |
| @whiskeysockets/baileys (`whatsapp-service`) | 7.0.1 [D-396] |
| qrcode (`whatsapp-service`) | 1.5.4 |
| typescript (dev, `whatsapp-service`) | 5.9.3 |
| @types/node (dev, `whatsapp-service`) | 24.19.2 |
| vitest (bawaan `vite-plus` 1.4.0, dipanggil lewat `vp test`; tidak dipasang langsung) [D-37] | 5.0.5 |
| @testing-library/react (dev) [D-37] | 16.3.3 |
| jsdom (dev) [D-37] | 31.0.0 |
| @fontsource-variable/plus-jakarta-sans [DL-46] | 5.3.0 |
| @tanstack/react-table (npm) [D-265] | 9.3.1 |
| lottie-react (npm) [D-305] | 3.1.2 (menarik lottie-web 5.13.0) |
| react-day-picker (npm) [D-293] | 10.0.2 (menarik date-fns 4.4.0 dan @date-fns/tz 1.5.0) |
| @radix-ui/react-popover (npm) [D-293] | 1.3.1 |
| @radix-ui/react-tabs (npm) [D-333] | 1.2.1 |
| @dnd-kit/core (npm) [D-316] | 6.3.1 (menarik @dnd-kit/accessibility 3.1.1) |
| @dnd-kit/sortable (npm) [D-381] | 10.0.0 |
| @dnd-kit/utilities (npm) [D-381] | 3.2.2 |

Dicek 7 Nov 2026 (MT-T0.8-01) dari `composer.lock` dan `package-lock.json`. Catatan:

- Perbedaan dengan "versi terbaru" di §2.2: `spatie/laravel-permission` 8.5.0 (bukan 8.4.0), `spatie/laravel-activitylog` 5.1.4 (bukan 5.1.3), dan `maatwebsite/excel` **4.0.6 — major baru**, bukan 3.1.x. Semua dipasang dengan `composer require <paket>` tanpa constraint manual (aturan §2.2); versi di atas adalah pilihan Composer sendiri (constraint yang tertulis di `composer.json`: `^8.5`, `^5.1`, `^4.0`).
- `@whiskeysockets/baileys`, `qrcode`, `typescript` dan `@types/node` di `whatsapp-service/` terpasang 12 Nov 2026 (MT-T7.1-01, D-195); nilainya dibaca dari `whatsapp-service/package-lock.json` (detail VERIFIKASI di §2.3). Tabel ini sebelumnya mencatat Baileys sebagai versi yang diputuskan [D-03], belum hasil lock file.
- `@fontsource-variable/plus-jakarta-sans` 5.3.0 dipasang 7 Nov 2026 (MT-T0.9-03), dibaca dari `package-lock.json`.
- `lottie-react` 3.1.2: paket disetujui user 1 Des 2026 (D-305); versi dibaca dari `package-lock.json` pada 1 Des 2026 (`package.json`: `^3.1.2`).
- `@dnd-kit/core` 6.3.1 (D-316), `@dnd-kit/sortable` 10.0.0 dan `@dnd-kit/utilities` 3.2.2 (disetujui user D-381, 3 Des 2026): versi dibaca dari `package-lock.json` di branch integrasi pada 3 Des 2026 (`package.json`: `^6.3.1`, `^10.0.0`, `^3.2.2`); `@dnd-kit/accessibility` 3.1.1 ikut terpasang sebagai turunan.
- `@tanstack/react-table` 9.3.1: paket disetujui user 23 Nov 2026 (D-265); versi dibaca dari `package-lock.json` pada 24 Nov 2026 (`package.json`: `^9.3.1`).
- `react-day-picker` 10.0.2 dan `@radix-ui/react-popover` 1.3.1: paket disetujui user 25 Nov 2026 dan dikonfirmasi 30 Nov 2026 (D-293); versi dibaca dari `package-lock.json` pada 30 Nov 2026 (`package.json`: `^10.0.2`, `^1.3.1`). Turunan `date-fns` 4.4.0 dan `@date-fns/tz` 1.5.0 ikut terpasang sebagai dependensi `react-day-picker`; paket Radix pendukung popover sudah ada di lock dengan versi sama. Komponen `ui/calendar`, `ui/popover`, `ui/pagination` disalin manual dari registry shadcn (D-293).

## 3. Penyesuaian starter kit [DL-01, DL-02]

| Fitur kit | Keputusan | Alasan |
|---|---|---|
| Registrasi Fortify (`Features::registration()`) | **Dipakai, diubah**: field `name`, `phone`, `password`, `password_confirmation`, `consent_accepted` | PRD AUTH-01, AUTH-15 |
| Login Fortify | **Dipakai, diubah**: `config/fortify.php` `'username' => 'phone'`, `'lowercase_usernames' => false`; nomor dinormalisasi sebelum autentikasi | PRD AUTH-02/03 |
| Reset password Fortify (link email) | **Dihapus**, diganti alur OTP WhatsApp | PRD §5.7 |
| Verifikasi email | **Dihapus** | Tidak ada email di PRD |
| Two-factor authentication | **Dihapus** | Tidak ada di PRD (YAGNI) |
| Passkeys | **Dihapus** | Tidak ada di PRD (YAGNI) |
| Hapus akun sendiri (`ProfileDeleteRequest`, `delete-user.tsx`) | **Dihapus** | Bertentangan dengan larangan hard delete data medis [PRD §9.3] |
| Confirm password | **Dipakai** untuk aksi sensitif (ubah nomor HP) | PRD AUTH-14 |
| Pengaturan profil & ubah password | **Dipakai, diubah** (tanpa email) | PRD §11.1 |
| Tampilan (appearance light/dark) | **Dihapus**: halaman `settings/appearance`, toggle tema, blok `.dark` dan kelas `dark:` | Hanya mode terang [D-17]; menggantikan keputusan awal "dipakai apa adanya" |
| Layout sidebar, komponen `ui/*` | **Dipakai**; M12 menambah `ui/table` dan `ui/pagination` yang ditulis di repo mengikuti pola shadcn (bukan paket baru) | D-255; tidak ada paket Composer/npm baru di M12 |

Penghapusan fitur kit dilakukan dengan menghapus kode & test terkait sampai bersih (tidak ada dead code). Kit menyertakan `laravel/chisel` dengan penanda `@chisel-2fa`, `@chisel-passkeys`, `@chisel-email-verification` [KIT]; gunakan alat itu bila tersedia, lalu verifikasi tidak ada sisa referensi dengan `grep`.

Hasil VERIFIKASI cara pakai chisel (MT-T0.5-01, 7 Nov 2026):

- Sumber: README resmi <https://github.com/laravel/chisel/blob/v0.1.1/README.md> (versi terpasang `laravel/chisel` v0.1.1) dan skrip resmi kit <https://github.com/laravel/react-starter-kit/blob/main/chisel.php> + `chisel-paths.php`.
- Chisel adalah pustaka untuk **skrip pasca-instal**: kit membawa `chisel.php` yang mendefinisikan pertanyaan fitur auth dan mutasi file. Skrip ini dijalankan oleh Laravel installer saat `laravel new` (lewat command kit `install:features`), bukan perintah artisan yang tersedia setelahnya. Penanda `/* @chisel-xxx */ … /* @end-chisel-xxx */` dibuang isinya (`removeSection`) bila fitur tidak dipilih, atau hanya penandanya (`removeSectionMarkers`) bila fitur dipilih; di akhir skrip, `chisel.php`, `chisel-paths.php`, dan `app/Console/Commands/InstallFeaturesCommand.php` dihapus.
- Di proyek ini skrip itu **sudah berjalan** saat scaffold T0.1 (non-interaktif → semua fitur default dipilih): `grep -rn "@chisel" app resources routes tests database config` kosong dan ketiga file skrip tidak ada. Jadi chisel **tidak bisa dipakai lagi** untuk menghapus fitur; tidak ada perintah chisel yang dijalankan.
- Penghapusan 2FA dan passkeys dikerjakan manual mengikuti daftar file dan mutasi cabang `else` di `chisel.php` resmi (fitur `2fa`, `passkeys`, `2fa-or-passkeys`), lalu `php artisan wayfinder:generate --with-form --no-interaction` (langkah akhir skrip resmi). Tambahan di luar daftar resmi: `resources/js/components/alert-error.tsx` dan `resources/js/hooks/use-clipboard.ts` dihapus karena hanya dipakai komponen 2FA (aturan dead code `06-code-style.md` A2).
- Paket yang dicopot: npm `@laravel/passkeys` dan `input-otp` (keduanya dicopot juga oleh skrip resmi). **[Ditambah D-251 butir 5, MT-T11.10-03:** npm `@radix-ui/react-collapsible` dan `@radix-ui/react-navigation-menu` dicopot karena tidak diimpor di `resources/`, `tests/`, maupun konfigurasi (bukti `rg`: `storage/logs/orca/mt-t11-10-03-rg-paket.txt`); pengurangan paket, bukan penambahan. Tiga entri lockfile hilang (kedua paket dan dependensi turunan `@radix-ui/react-use-previous`); `@radix-ui/react-toggle` dan `react-toggle-group` tetap dipakai.**]** Paket Composer `laravel/passkeys` **tetap terpasang** karena merupakan dependensi wajib `laravel/fortify` (`composer why laravel/passkeys` → `laravel/fortify v1.41.0 requires laravel/passkeys (^0.2.0)`); route dan migration-nya tidak aktif karena Fortify memanggil `Passkeys::ignoreRoutes()` dan migration paket hanya bisa di-publish. `laravel/chisel` masih tercantum di `composer.json` kit (`^0.1.0`, terkunci v0.1.1), tetapi **tidak terpakai** karena skrip yang memakainya sudah terhapus; paket tidak dicopot (dicek ulang MT-T0.8-01).
- Verifikasi email dan reset password lewat email (MT-T0.5-02, 7 Nov 2026): `@chisel-email-verification` juga tidak bisa dipakai (alasan sama). Verifikasi email dihapus manual mengikuti cabang `else` fitur `email-verification` di `chisel.php` resmi: `MustVerifyEmail` dicopot dari `User`; `Features::emailVerification()` dan `Fortify::verifyEmailView` dihapus; bagian verifikasi di `settings/profile.tsx` dibuang; `auth/verify-email.tsx`, `EmailVerificationTest.php`, `VerificationNotificationTest.php` dihapus (`app/Http/Responses/VerifyEmailResponse.php` di daftar resmi tidak ada di proyek). `chisel.php` **tidak punya** pilihan untuk reset password, jadi reset lewat email dihapus manual: `Features::resetPasswords()`, `Fortify::resetUserPasswordsUsing`, `resetPasswordView`, `requestPasswordResetLinkView`, `app/Actions/Fortify/ResetUserPassword.php`, `auth/forgot-password.tsx`, `auth/reset-password.tsx`, `PasswordResetTest.php`, link "Forgot your password?" dan prop `canResetPassword` di `auth/login` (link "Lupa password?" dipasang lagi di MT-T7.3-03). Tambahan di luar daftar resmi (aturan dead code `06-code-style.md` A2): kolom `email_verified_at` dan tabel `password_reset_tokens` dibuang dari migration `users` kit (schema §2, §3.1; proyek belum punya data); middleware `verified` dicopot dari route `dashboard` dan pengaturan (tanpa `MustVerifyEmail` middleware itu tidak berbuat apa-apa) sehingga dua grup route pengaturan bergabung menjadi satu grup `auth`; prop `mustVerifyEmail` dan `status` di `settings/profile`, serta prop `status` dan pesannya di `auth/login` (hanya diisi oleh alur reset/verifikasi Fortify), dihapus; state `unverified()` dan `email_verified_at` di `UserFactory` dihapus. Halaman `auth/forgot-password` dan `auth/reset-password` dibuat ulang untuk alur OTP/kode reset di M7. Konfigurasi broker `passwords` di `config/auth.php` dan `config/fortify.php` dibiarkan: Laravel menggabungkan `auth.passwords` dengan default framework (`LoadConfiguration::mergeableOptions`), jadi menghapusnya tidak membuang broker itu, dan tanpa route reset broker tidak dipakai. **Pembaruan MT-T10.0-01 [D-240]:** konfigurasi `auth.defaults.passwords`, `auth.passwords`, dan `fortify.passwords` dihapus setelah terbukti tidak dipakai; Laravel tetap dapat menggabungkan default framework, tetapi aplikasi tidak memakai broker reset. `password_timeout` tetap dipakai.
- Hapus akun sendiri (MT-T0.5-03, 7 Nov 2026): kit tidak punya penanda chisel untuk fitur ini, jadi dihapus manual: `ProfileDeleteRequest`, method `ProfileController::destroy`, route `profile.destroy` (`DELETE settings/profile`), komponen `delete-user.tsx` beserta pemakaiannya di `settings/profile.tsx`, dan dua test hapus akun di `ProfileUpdateTest.php`. `DELETE settings/profile` kini menjawab 405 karena alamat yang sama masih dipakai `GET`/`PATCH`. Grep akhir T0.5 (`grep -ri "two.factor\|passkey\|verify-email\|email_verified" app resources routes tests database config`) hanya menyisakan `tests/Feature/Auth/RemovedKitFeaturesTest.php` [D-44].

## 4. Kebutuhan runtime aplikasi

| Proses | Perintah lokal | Fungsi |
|---|---|---|
| Web server + Vite + queue + log + scheduler | `composer run dev` (menjalankan `php artisan dev`) [KIT, DL-56] — isi proses terverifikasi, lihat catatan di bawah tabel | Development |
| Queue worker | `php artisan queue:work --queue=otp,default` | Kirim OTP, ekspor |
| Scheduler | `php artisan schedule:work` | Tugas berkala (§6) |
| WhatsApp service | `npm --prefix whatsapp-service run start` | OTP |
| MySQL | `docker compose up -d` | Database development |
| Grup staging (Docker) [D-394] | `docker compose -f docker-compose.staging.yml up -d --build` | Enam container mirip produksi di laptop, terpisah dari development; cara pakai lengkap di bawah |
| Seeder uji jadwal & sesi dekat jam sekarang + minggu penuh (hanya local/testing/staging [D-394]) [D-233, D-235] | `php artisan db:seed --class=NearNowScheduleSeeder` | Alat uji visual: per dokter aktif jadwal + ~~4 sesi dekat jam sekarang (hari ini) dan jadwal penuh 08:00–16:00 + 16 sesi untuk 6 hari berikutnya~~ **[diganti D-393]** 5 sesi 60 menit kapasitas 1 dekat jam sekarang (hari ini) dan pola mingguan per dokter (pagi/sore/keduanya, hari libur, maksimal 5 sesi per hari) untuk 6 hari berikutnya; detail `08-testing.md` §2.3a. Bila ada akun pasien demo aktif (jalankan `DemoDataSeeder` dulu), perintah yang sama juga membuat pasien uji ~~"Uji Fiktif …"~~ (nama seperti asli, identitas lengkap, penanda nomor HP demo [D-393]), pendaftaran hari ini dengan status beragam, dan kunjungan riwayat untuk setiap dokter aktif [D-274] |

**Persiapan kunci WhatsApp sekali per lingkungan [DL-58, D-207]:** setelah `.env` root tersedia, jalankan `php artisan app:whatsapp-setup` sebelum menyalakan layanan. Perintah mengisi `WHATSAPP_SERVICE_SECRET` yang sama di `.env` dan `whatsapp-service/.env` tanpa menampilkan nilainya; file layanan dibuat dari `.env.example`-nya bila belum ada. Kunci yang sudah terisi ditolak kecuali memakai `--force`. Layanan WhatsApp tetap dinyalakan **manual di terminal kedua** dengan `npm --prefix whatsapp-service run start`, terpisah dari `composer run dev`. Setelah mengganti kunci, nyalakan ulang keduanya; bila konfigurasi di-cache, jalankan `php artisan config:clear` lebih dulu (perintah setup hanya memberi petunjuk, tidak menghapus cache otomatis).

Scheduler ikut dijalankan `composer run dev` dengan cara Laravel 13: `DevCommands::artisan('schedule:work', 'scheduler')` di `AppServiceProvider::boot()` [DL-56] (dokumentasi resmi <https://laravel.com/docs/13.x/artisan#customizing-dev-processes>). Skrip `dev` di `composer.json` tidak diubah. Daftar proses bisa dilihat dengan `php artisan dev:list`.

Hasil VERIFIKASI isi proses (MT-T0.8-01, 7 Nov 2026):

- Skrip `dev` di `composer.json`: `Composer\Config::disableProcessTimeout` lalu `@php artisan dev`.
- `php artisan dev` (Laravel 13, `Illuminate\Foundation\Console\DevCommand`) menjalankan perintah yang terdaftar di `Illuminate\Foundation\DevCommands`. Bawaan framework (`DevCommands::registerDefaults()`): `server` → `php artisan serve`; `queue` → `php artisan queue:listen --tries=1 --timeout=0`; `logs` → `php artisan pail --timeout=0` (hanya bila ekstensi `pcntl` ada dan Pail terpasang); `vite` → `npm run dev` (= `vp dev`). Sebelum DL-56 daftarnya persis empat itu (tanpa scheduler); tidak ada paket yang mendaftarkan perintah tambahan.
- Setelah DL-56, `php artisan dev:list` menampilkan lima proses: `scheduler` (`php artisan schedule:work`, dari `AppServiceProvider@boot`), `server`, `queue`, `logs`, `vite`. Test: `tests/Feature/AppServiceProviderTest.php` (DL-56).
- Proses `queue` bawaan semula belum memakai `--queue=otp,default`; sejak MT-T7.3-01 (13 Nov 2026, D-199) `AppServiceProvider::boot` mendaftarkan ulang proses bernama `queue` sebagai `php artisan queue:listen --queue=otp,default --tries=1 --timeout=0` (menimpa bawaan framework; `php artisan dev:list` menampilkan lima proses). Test: `tests/Feature/AppServiceProviderTest.php`.

### Staging dengan Docker (grup `toothfairy_staging`) [D-394]

Satu grup Compose `toothfairy_staging` (`docker-compose.staging.yml`, `name: toothfairy_staging`), terpisah dari development (`docker-compose.yml` dan `toothfairy-mysql` tidak berubah). Mode mirip produksi: `APP_ENV=staging`, `APP_DEBUG=false`, tanpa HTTPS (NFR-10: HTTP hanya untuk akses lokal).

| Container | Isi | Port laptop |
|---|---|---|
| `mysql` | `mysql:8.4`, utf8mb4, volume `toothfairy_staging-mysql-data`; kredensial dari `.env.staging` | `127.0.0.1:3307` |
| `app` | PHP-FPM (`php:8.5-fpm`), jalan sebagai `www-data`; menunggu MySQL sehat, lalu entrypoint menjalankan `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`; sehat setelah itu selesai dan PHP-FPM menerima koneksi | tidak dibuka |
| `web` | nginx; melayani `public/` dan meneruskan PHP ke `app:9000` | `127.0.0.1:8080` |
| `queue` | image `app`; `php artisan queue:work --queue=otp,default` | tidak dibuka |
| `scheduler` | image `app`; `php artisan schedule:work` | tidak dibuka |
| `whatsapp` | Node 24 (`node:24-slim`); `npm ci --omit=dev --ignore-scripts`; `HOST=0.0.0.0`, `PORT=3001`; volume sesi `storage/auth` (pemilik `node`, permission 700) | tidak dibuka |

`queue` dan `scheduler` menunggu `app` sehat (migrasi selesai), supaya tidak berebut migrasi. Volume bernama: data MySQL, `storage/app` (lampiran medis privat), `storage/logs`, dan sesi WhatsApp. Aplikasi tidak memakai disk `public` (`storage:link` tidak diperlukan; lampiran medis disk `medical` privat, `storage/app/private/medical`).

Berkas: `docker-compose.staging.yml`, `docker/staging/app.Dockerfile` (stage `php-base`, `vendor`, `assets`, target `app` dan `web`), `docker/staging/{nginx.conf,entrypoint.sh,php.ini}`, `whatsapp-service/Dockerfile`, `.dockerignore`, `.env.staging.example`. Gambar: `toothfairy-staging-app:local` (dipakai `app`, `queue`, `scheduler`), `toothfairy-staging-web:local`, `toothfairy-staging-whatsapp:local`; container bernama `toothfairy_staging-<service>-1`. Ekstensi PHP (`docker-php-ext-install`): `pdo_mysql intl zip gd bcmath exif pcntl sockets`; `zip`/`gd`/`exif` wajib untuk paket non-dev (`composer check-platform-reqs --no-dev`), `sockets` wajib karena paket dev `pestphp/pest-plugin-browser` ikut terpasang (image memasang paket Composer termasuk dev, karena seeder demo memakai Faker [D-394]); `opcache` tidak dipasang karena sejak PHP 8.5 sudah bagian inti (percobaan `docker-php-ext-install opcache` gagal). `php.ini` staging: unggahan 12M (lampiran 10 MB, NFR-13), `memory_limit` 256M, opcache tanpa cek waktu berkas. `nginx.conf`: `client_max_body_size 12m` dan buffer FastCGI 32k/16×16k karena header `Link` preload aset Vite lebih besar dari buffer bawaan (tanpa itu `/login` menjawab 502). `nginx.conf` juga memakai `resolver 127.0.0.11 valid=10s ipv6=off;` dan `fastcgi_pass $php_upstream;` (`set $php_upstream app:9000;`) agar nginx menanyakan ulang alamat `app` ke DNS internal Docker; tanpa itu, setelah Docker menyala ulang (container dibuat ulang dengan IP baru) nginx tetap memakai IP lama dan `/login` menjawab 502 sampai `web` dinyalakan ulang dengan tangan [D-396]. Teruji 4 Des 2026: setelah IP `app` berganti, `/login` tetap 200 dan `web` tetap healthy tanpa dinyalakan ulang. Build manual image WhatsApp: `docker build -t toothfairy-staging-whatsapp:local -f whatsapp-service/Dockerfile .` (konteks root repo). Konteks build = root repo; `.dockerignore` membuang `.env*`, `node_modules`, `vendor`, `storage/*`, `public/build`, `project_doc`, `tests`, `reference/`, dan folder hasil generate Wayfinder; folder `storage` yang dibutuhkan dibuat di Dockerfile (volume `storage/app` mewarisi pemilik `www-data`).

Perintah dari nol:

```bash
cp .env.staging.example .env.staging           # berkas ini di-gitignore
# isi rahasia tanpa menampilkannya (nilai acak langsung ditulis ke berkas):
for key in DB_PASSWORD DB_ROOT_PASSWORD WHATSAPP_SERVICE_SECRET; do
  sed -i.bak "s|^${key}=.*|${key}=$(openssl rand -hex 32)|" .env.staging
done
sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env.staging
rm .env.staging.bak
docker compose -f docker-compose.staging.yml up -d --build
docker compose -f docker-compose.staging.yml ps                # semua running, yang punya healthcheck "healthy"
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --force
docker compose -f docker-compose.staging.yml exec app php artisan db:seed --class=NearNowScheduleSeeder --force
```

Alamat: <http://localhost:8080>; akun demo dan sandi sementara sama seperti development (TRD §4 seeder, D-88; mis. dokter `6280000000101`). MySQL staging dari laptop: `127.0.0.1:3307`. Lihat log: `docker compose -f docker-compose.staging.yml logs -f <app|web|queue|scheduler|whatsapp|mysql>` (log aplikasi juga di volume `storage/logs`: `… exec app tail -f storage/logs/laravel.log`). Matikan tanpa menghapus data: `… down`. Hapus juga semua data staging (volume): `… down -v`. WhatsApp staging belum terhubung: login sebagai Superadmin, buka `admin/whatsapp`, scan QR (sesi development tidak dibawa).

Hasil VERIFIKASI uji jalan (4 Des 2026, Docker 28.0.4, memori Docker ±4 GB, `down -v` lalu `up -d --build` dari nol; seeder dijalankan dua kali seperti perintah di atas): keenam container berjalan, `mysql`/`app`/`web`/`whatsapp` `healthy`; `GET /login` = 200, berkas `/build/assets/*.js` dan `*.css` = 200, `/up` = 200; login dokter demo `6280000000101` diarahkan ke `/dashboard` lalu ke `/password/change-temporary` (gerbang sandi sementara [D-92]); `scheduler` menjalankan `app:cancel-undecided-appointments` dan `app:mark-late-appointments` tiap menit tanpa galat, `queue` menyala tanpa galat; `toothfairy-mysql` (development) tetap `healthy`. Memori total keenam container berjalan: puncak ±0,8 GB (MySQL ±0,5 GB). Status WhatsApp dari container `app` (`WhatsappServiceClient::health()`, permintaan bertanda tangan dijawab 200) = `disconnected`, **bukan** `needs_pairing`: Baileys 7.0.0-rc14 menerima `connection_closed` dengan `status_code 405` dari server WhatsApp berulang-ulang. Galat yang sama muncul bila service dijalankan langsung di host (`node src/server.ts`, tanpa Docker), jadi bukan akibat Docker; QR belum bisa dihasilkan sampai ini diperbaiki [TERBUKA: butuh keputusan user, lihat decision log D-394 butir catatan]. Perilaku `APP_ENV=staging` yang berbeda dari `production`, keputusan user [D-394 butir 5]: `DB::prohibitDestructiveCommands` hanya di production (di staging data demo boleh dikosongkan dan diisi ulang) dan `Model::preventLazyLoading` menyala di staging; aturan kata sandi sama di semua mode [D-395].

### CI GitHub Actions [D-397]

Berkas: `.github/workflows/tests.yml` (nama workflow `tests`). Menggantikan workflow bawaan kit (PHP 8.3, Node 22, `composer setup`, `composer ci:check`, tanpa MySQL dan tanpa Browser) yang tidak cocok dengan proyek ini. Isinya = pemeriksaan F2 (`06-code-style.md` §F2), tidak ada pemeriksaan lain; build aset dan pemasangan Chromium adalah prasyarat, bukan pemeriksaan F2.

| Hal | Nilai |
|---|---|
| Pemicu | `push` ke `main` dan `staging`; setiap `pull_request` |
| Izin dan konkurensi | `permissions: contents: read`; `concurrency` per ref dengan `cancel-in-progress: true` |
| Runner | `ubuntu-latest`, empat job yang berjalan bersamaan [D-403]: `cek`, `php`, `browser` (matrix 3 shard), dan `ci`; `timeout-minutes: 45` di tiap job (nilai awal, tidak dinaikkan) |
| MySQL | **job `php` dan tiap shard `browser`** (job `cek` tanpa MySQL [D-403]): service container `mysql:8.4`, akun `root` dengan password uji yang tertulis di workflow (bukan rahasia; container sementara di runner), database `toothfairy_poli_gigi_testing`, health check `mysqladmin ping`. Collation database disamakan dengan `docker/mysql/init` (`utf8mb4_unicode_ci`) lewat langkah `ALTER DATABASE`, karena service container tidak menerima argumen server |
| PHP | 8.5 (`shivammathur/setup-php`), ekstensi seperti image staging: `pdo_mysql, intl, zip, gd, bcmath, exif, pcntl, sockets`; `coverage: none`; `memory_limit=1G` |
| Node | 24 (`actions/setup-node`), cache npm untuk `package-lock.json` dan `whatsapp-service/package-lock.json` |
| Action | Dipin ke SHA commit dengan komentar versi: `actions/checkout` v7.0.1 (`3d3c42e5…`), `actions/setup-node` v7.1.0 (`949feb24…`), `shivammathur/setup-php` v2 (`eb7c497e…`). `dependabot.yml` tidak diubah |
| Koneksi database | Lewat `env:` job (`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_USERNAME=root`, `DB_PASSWORD`). Variabel environment mengalahkan `.env` karena repository dotenv Laravel dibuat `immutable` (`Illuminate\Support\Env::getRepository`); `phpunit.xml` hanya mengisi `DB_CONNECTION` dan `DB_DATABASE` (`<env>` tanpa `force`, jadi tidak mengalahkan variabel environment yang sudah ada; jangan set keduanya di `env:` job); proses anak test Concurrency mewarisi variabel ini |

**Struktur job [D-403, keputusan user 5 Des 2026; D-401: suite penuh hanya di GitHub].** Latar terukur (junit run `47496406665`, jumlah waktu per test): Browser 923 kasus = 2.767 dtk (±82%), Feature 5.204 kasus = 613 dtk, Unit 342 kasus = 4 dtk; satu langkah Pest paralel 4 proses ±14,7 menit dan seluruh job ±20 menit. Satu job `ci` dipecah menjadi:

| Job (nama tampil) | Isi | MySQL | Artifact |
|---|---|---|---|
| `cek` ("Pemeriksaan kode") | Pint, PHPStan, build, `npm run check`, `types:check`, Vitest, typecheck + test WhatsApp | tidak | — |
| `php` ("Unit, Feature, Concurrency") | build, `php artisan test --parallel --processes=4 --testsuite=Unit,Feature`, lalu Concurrency serial | ya | `pest-junit-php-<run_id>-<run_attempt>` (`junit-pest.xml` + `junit-concurrency.xml`, `if: always()`) |
| `browser` ("Browser i/3", `strategy.matrix.shard: [1, 2, 3]`, `fail-fast: false`) | build, Playwright, catat huruf [D-398], `vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=i/3` (Pest langsung, bukan `php artisan test`; lihat di bawah) | ya, satu per shard | `pest-junit-browser-<shard>-<run_id>-<run_attempt>` (`if: always()`); `browser-screenshots-<shard>-<run_id>-<run_attempt>` (`if: failure()`) |
| `ci` ("ci") | `needs: [cek, php, browser]`, `if: always()`; gagal bila ada job `failure` atau `cancelled`; tanpa checkout | tidak | — |

Job `ci` hanya satu nama status tetap untuk proteksi branch kelak (saat ini `main` dan `staging` tidak diproteksi, dicek orchestrator lewat API); shard atau job boleh berubah tanpa mengubah aturan proteksi. Pemicu, `permissions: contents: read`, `concurrency`, versi PHP/Node, ekstensi, dan semua pin SHA action **tidak berubah**. Tidak ada kenaikan batas waktu test, tidak ada retry otomatis, tidak ada test yang dikecualikan.

**Alasan N=3 dan P=4.** `--shard=i/N` membagi per **berkas test** (kelas), bukan per kasus: `vendor/pestphp/pest/src/Plugins/Shard.php` `allTests()` (baris 175-185) mengambil nama kelas unik dari `--list-tests`; tanpa `tests/.pest/shards.json` kelas ke-k masuk shard `(k mod N)+1` (baris 116-117). Plugin `Shard` berjalan sebelum `Parallel` (urutan di `composer.json` Pest) dan menambah `--filter`, jadi `--shard` dan `--parallel --processes=4` bisa digabung **bila dijalankan lewat `vendor/bin/pest` langsung**. Daftar shard Browser (`php vendor/bin/pest --testsuite=Browser --shard=i/N --list-tests`, tanpa database, tidak menjalankan test), total 923 kasus di 92 berkas, jumlah semua shard sama dengan total dan tidak ada test ganda: N=2 → 404 + 519; **N=3 → 336 + 302 + 285 (31 + 31 + 30 berkas)**; N=4 → 154 + 274 + 250 + 245. Perkiraan waktu test per shard dari junit (jumlah waktu per berkas pada daftar nyata itu; dibagi P=4 proses): N=2 ±320 dan ±372 dtk (±5,3-6,2 menit, melewati target ±5 menit); **N=3 ±245, ±202, ±245 dtk (±3,4-4,1 menit)**; N=4 ±103-217 dtk. N=3 dipilih karena N=2 melewati target dan N=3 sudah memberi tiap job ±4 menit test ditambah persiapan; P=4 = jumlah vCPU runner (satu Chromium per proses), sama dengan sebelum dipecah. Perkiraan ini belum diukur di GitHub: persiapan job (composer, `npm ci`, build, Playwright) ±3-5 menit tidak ada di junit.

**Mengapa Pest langsung, bukan `php artisan test` [D-403, run `47499183339`].** Lewat `php artisan test --parallel ... --shard=i/3` ketiga shard gagal dalam <1 detik dengan `ProcessFailedException` (`Unknown option "--runner"`). Akar: `nunomaduro/collision` `Adapters/Laravel/Commands/TestCommand.php` menjalankan `pest --parallel` dan menyisipkan `--runner=\Illuminate\Testing\ParallelRunner` (baris 160, 252-296, `--runner` di baris 273, `--cache-directory` baris 290-291) serta env `LARAVEL_PARALLEL_TESTING` (baris 324-331). `--runner` adalah opsi paratest. `Shard::allTests()` (`Shard.php` baris 175-185, `buildListTestsCommand` 204-209) menjalankan proses anak Pest biasa `--list-tests` dengan semua argumen kecuali `--parallel`/`--processes` (`removeParallelArguments` baris 191-198) dan Pest biasa menolak `--runner`; plugin `Shard` berjalan sebelum `Parallel` (`composer.json` Pest baris 130-132), jadi `--runner` dari artisan sudah ada saat itu. Terbukti lokal (hanya perintah daftar): semua argumen yang sama tanpa `--runner` (`--log-junit`, `--cache-directory`, `--no-output`, `--configuration`) berhasil dengan 923 baris; dengan `--runner` gagal dengan `Unknown option "--runner"`; perintah anak yang disusun artisan menghasilkan `ProcessFailedException` identik dengan log CI. Jalur langsung `vendor/bin/pest --parallel` tidak menyisipkan `--runner` sebelum `Shard` (handler `Parallel/Handlers/Laravel.php` baris 88-97 menambahkannya sesudah) dan tetap memakai mekanisme database paralel Laravel: `Handlers/Laravel.php` baris 30-36 dan 67-82 (`$_ENV['LARAVEL_PARALLEL_TESTING']=1`, `WrapperRunner` untuk `ParallelRunner`), `Process::getDefaultEnv()` meneruskan `$_ENV` (`vendor/symfony/process/Process.php` baris 1738-1742), paratest memberi `TEST_TOKEN` (`Options.php` baris 942-952), lalu `ParallelTesting::inParallel()` (`ParallelTesting.php` baris 322-325) dan `TestDatabases.php` baris 46-60 dan 198-209 membuat dan beralih ke `<db>_test_<token>`. Job `php` dan Concurrency tetap lewat artisan (tanpa `--shard`, jadi tidak kena). **Belum terbukti:** pembuatan database `_test_N` lewat jalur langsung ini baru dibuktikan oleh kode `vendor`, bukan oleh run; **hanya terbukti saat run CI berjalan di GitHub** (tidak ada test dijalankan di Mac). Daftar shard dengan argumen akhir CI (tanpa menjalankan test): `php vendor/bin/pest --testsuite=Browser --shard=i/3 --log-junit storage/logs/junit-pest.xml --list-tests` → 336, 302, 285 kasus (jumlah 923, unik 923); `vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=i/3 --log-junit ... --list-tests` mencetak "Shard: i of 3 — 31/31/30 files ran, out of 92" tanpa `ProcessFailedException`.

**Pembagian seimbang waktu (`--update-shards`, `tests/.pest/shards.json`) tidak dipakai sekarang.** Pest mendukungnya (baris 101-114 dan 469-499: greedy berkas terbesar dulu; berkas yang tidak ada di dalamnya dibagi bergilir dan hanya mencetak WARN "out of date", baris 333-335; `--update-shards` tidak boleh bersama `--shard` dan butuh satu run penuh yang lulus). Dengan junit yang sama N=3 menjadi ±920/924/924 dtk lawan ±980/809/978 dtk (maksimum turun ±6%), jadi tidak sepadan dengan berkas buatan tambahan yang cepat basi. Opsi lanjutan bila pembagian bergilir terbukti timpang di run nyata.

Urutan langkah **per job** (nomor di bawah dari satu job `ci` sebelum D-403; sekarang dibagi menurut tabel di atas, urutan relatifnya tetap):

1. checkout; PHP 8.5; Node 24;
2. `composer install --no-interaction --prefer-dist` (tanpa `--ignore-platform-reqs`); `npm ci`; `npm --prefix whatsapp-service ci --ignore-scripts`;
3. `.env` dari `.env.example` + `php artisan key:generate`; `ALTER DATABASE` collation;
4. F2 PHP dan JS: `vendor/bin/pint --test`; `vendor/bin/phpstan analyse --memory-limit=1G`; `npm run build`; `npm run check`; `npm run types:check`; `npm run test`;
5. `npx playwright install --with-deps chromium` (skrip install npm tidak jalan karena `.npmrc` `ignore-scripts=true`; Pest Browser memakai Chromium secara bawaan, dan tidak ada test yang memakai browser lain);
5a. "Catat huruf di runner" [D-398]: `fc-match sans-serif`, `fc-match system-ui`, jumlah font DejaVu (`fc-list | grep -ci dejavu`), dan 30 keluarga huruf pertama; diagnostik (bukan pemeriksaan F2), tiap perintah `|| true` sehingga tidak bisa menggagalkan job. Alasan: test Browser kartu gagal di run `47365742528` dan dugaan terkuat adalah huruf cadangan runner yang lebih lebar (DejaVu) saat huruf bundel belum termuat; log langkah ini membuktikannya;
6. `php artisan test --parallel --processes=4 --testsuite=Unit,Feature` (job `php`) dan `vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=i/3` (job `browser`, tiap shard; **Pest langsung, bukan artisan**) [D-403];
7. `php artisan test --testsuite=Concurrency` (serial; D-110);
8. `npm --prefix whatsapp-service run typecheck`; `npm --prefix whatsapp-service test`.
9. "Simpan tangkapan layar test Browser yang gagal" [D-400], hanya di job `browser`: `actions/upload-artifact` v7.0.2 (`cf430e03…`), `if: failure()` (jalan bila langkah mana pun di atas gagal), `path: tests/Browser/Screenshots/`, `if-no-files-found: ignore`, `retention-days: 14`, nama artifact `browser-screenshots-<shard>-<run_id>-<run_attempt>` [D-403]. Pest Browser menulis tangkapan layar ke folder itu saat assertion browser gagal; tanpa berkas, tidak ada artifact. `permissions` tetap `contents: read`. Unduh: `gh run download <run_id> -n browser-screenshots-<shard>-<run_id>-<run_attempt>`. Bukan pemeriksaan F2, hanya bukti untuk mencari akar test yang kadang gagal. Trace Pest (`--trace`, ke `tests/Browser/Traces/`) **tidak** diaktifkan.
10. "Simpan laporan junit waktu per test" [D-400]: `if: always()` (lulus maupun gagal), artifact per job [D-403]: `pest-junit-php-<run_id>-<run_attempt>` berisi `storage/logs/junit-pest.xml` (Pest paralel Unit+Feature, hasil semua proses digabung) dan `storage/logs/junit-concurrency.xml` (Concurrency, serial), serta `pest-junit-browser-<shard>-<run_id>-<run_attempt>` berisi `storage/logs/junit-pest.xml` shard itu; `if-no-files-found: warn`, `retention-days: 14`, action sama dengan langkah 9. Langkah 6 dan 7 menambah `--log-junit` ke perintahnya. Tujuannya data waktu per test dari runner GitHub untuk perampingan suite (shard test Browser, audit test Browser yang bisa turun ke Feature/Vitest). Unduh: `gh run download <run_id> -n <nama artifact>`. Bukan pemeriksaan F2.

Tiga penyimpangan urutan dari tulisan §F2, semuanya karena kebutuhan CI: (a) `npm run build` sebelum `npm run check` dan `types:check`, karena build membuat berkas Wayfinder yang di-gitignore dan dibutuhkan keduanya; (b) `npm --prefix whatsapp-service ci` sebelum `npm run check`; (c) Pest (paralel, lalu Concurrency) dijalankan sesudah langkah JS, karena test Browser butuh aset hasil build (manifest Vite) dan Chromium. Pemasangan Chromium (`npx playwright install`) adalah langkah prasyarat tambahan. Terbukti di worktree pekerja (4 Des 2026): tanpa `whatsapp-service/node_modules`, `npm run check` keluar dengan kode 1 (2 peringatan lint tipe-aware pada `whatsapp-service/src/*.ts` dan `denyWarnings`); sesudah `npm ci` service, kode 0. Di mesin developer ini tidak terlihat karena `node_modules` service sudah ada.

`--processes=4` = jumlah vCPU runner publik (4 vCPU, 16 GB); tiap proses membuat database `toothfairy_poli_gigi_testing_test_N` (akun `root` berhak) dan menjalankan satu Chromium. Skrip Composer `setup` dan `ci:check` bawaan kit tidak dipakai CI lagi tetapi dibiarkan di `composer.json`.

**Terbukti di run pertama** (4 Des 2026, `https://github.com/rezkym/toothfairy/actions/runs/47364826872`): `setup-php` v2 memasang PHP 8.5 dengan semua ekstensi; health check `mysqladmin ping` membuat service MySQL siap; klien `mysql` bawaan runner menjalankan `ALTER DATABASE` ke server 8.4; cache npm dengan dua lockfile; lalu `composer install`, Pint, PHPStan, `npm run build`, `npm run check`, dan `npm run types:check` lulus.

**Temuan run pertama (Vitest):** langkah "Test komponen React (Vitest)" gagal saat start dengan `You should not run the Vite HMR server in CI environments … set LARAVEL_BYPASS_ENV_CHECK=1`. Penyebab (dibaca di `node_modules/laravel-vite-plugin/dist/index.js`, `ensureCommandShouldRunInEnvironment`): `vp test` menyalakan server Vite, dan plugin menolak semua perintah selain `build` bila variabel `CI` ada, kecuali `LARAVEL_BYPASS_ENV_CHECK=1`. Direproduksi lokal: `CI=true npm run test` gagal, `CI=true LARAVEL_BYPASS_ENV_CHECK=1 npm run test` lulus. Perbaikan: `env: LARAVEL_BYPASS_ENV_CHECK: '1'` hanya di langkah Vitest; `vite.config.ts` dan `package.json` tidak diubah, dan langkah lain tidak ikut melonggarkan pemeriksaan. Langkah Vitest dengan perbaikan ini belum terbukti di GitHub.

**Hasil run 47365742528 dan perbaikan D-398 (5 Des 2026):** Pest paralel 6464 lulus dan 2 gagal; Vitest dan langkah sebelumnya lulus. Dua yang gagal sudah dicari akarnya dan diperbaiki di D-398 (test nama cabang D-53 dan test kartu NFR-01 390px; rincian `10-decision-log.md` D-398 dan `08-testing.md` §4). Perbaikan itu **belum terbukti di GitHub**.

**Terbukti di run terukur sesudah D-398..D-405 (5 Des 2026; run `47527226386` push `staging` `bb23313` dan `47527231577` PR yang sama, keduanya hijau; pembanding `47522165481`, `265403e`):**

| Job / langkah | Waktu (run `47527226386`) | Catatan |
|---|---|---|
| `cek` (Pint, PHPStan, build, `npm run check`, `types:check`, Vitest, typecheck + test WhatsApp) | 5m17s (`47522165481`: 4m32s; PR `47527231577`: 5m29s) | hijau **tanpa service MySQL** (D-403 (d) terbukti) |
| `php` (Unit+Feature paralel `--processes=4`, lalu Concurrency serial) | 3m12s; Unit+Feature 121,5 dtk (Duration Pest), Concurrency 11,2 dtk | 5.557 kasus, 9 kasus Concurrency; 0 gagal |
| `browser` shard 1/3, 2/3, 3/3 | 4m50s, 4m27s, 5m23s; Duration Pest 188,96 / 166,87 / 208,69 dtk | 189 / 177 / 186 kasus; pembagian bergilir per berkas cukup seimbang: terpanjang 5m23s berbanding terpendek 4m27s |
| `ci` penutup | 3 dtk | `needs` semua job; hijau |
| Seluruh workflow | 5m29s (push), 5m36s (PR `47527231577`) | sebelumnya ±20 menit satu job (D-401) |

Run PR dan push bisa saling berbeda ±1 menit (runner berbeda); angka di atas bukan batas. Rincian junit dan perbandingan sebelum/sesudah: `08-testing.md` §6 dan `10-decision-log.md` D-405.

Yang **sudah terbukti** dari run itu: (a) langkah "Catat huruf di runner" mencetak huruf cadangan `DejaVu Sans` (`fc-match sans-serif` dan `system-ui`) dan 22 berkas font DejaVu; (b) test D-53 dan test kartu NFR-01 lulus di runner; (c) preload huruf efektif di lingkungan sebenarnya (test Browser tampilan lulus); langkah Vitest dengan `LARAVEL_BYPASS_ENV_CHECK`; `npx playwright install --with-deps chromium`; Pest paralel Unit+Feature; Pest Concurrency; typecheck dan test service WhatsApp; kecukupan `timeout-minutes: 45` (terlama 5m37s); kecukupan `--processes=4` pada runner 4 vCPU (tidak ada `Timeout 5000ms` pada run itu).

**[VERIFIKASI] masih terbuka:** (1) run jangka panjang: `Timeout 5000ms exceeded` kadang muncul di run lama (`47402719754`, StaffQueueShow) dan belum bisa dijamin tidak kembali; perbaikannya masih **dugaan** (`10-decision-log.md` D-405) sampai banyak run hijau; (2) keseimbangan tiga shard hanya terukur pada beberapa run; jika bergeser, opsi `shards.json` (D-403 (c)) tetap terbuka; (3) varians waktu runner (jumlah waktu Unit+Feature 473 dtk pada `47527226386` berbanding 777 dtk pada `47522165481`) belum dijelaskan.

**Alat load test k6 [D-13, D-34]:** dipakai di T9.2 (`tests/Load/`). Per 7 Nov 2026 belum terpasang di mesin developer (`which k6` → `k6 not found`). Dipasang **setelah izin user** saat T9.2 [D-28]. Cara instal resmi untuk macOS: [VERIFIKASI] — ditulis di sini oleh MT-T9.2-01 setelah dicek.

## 5. Konfigurasi `.env`

Satu file `.env` di root repo dipakai bersama oleh Docker Compose dan Laravel [DL-06]. File `.env` saat ini (sebelum scaffold) hanya berisi variabel `DB_*`. Saat scaffold, variabel Laravel ditambahkan ke file yang sama tanpa mengubah nilai `DB_*`. Membaca `.env` boleh selama pengembangan; nilainya tidak disalin ke dokumen dan tidak di-commit [D-21].

`.env.example` digabung saat T0.1 [D-30]: file `.env.example` hasil scaffold menjadi dasar; nama dan nilai contoh `DB_*` mengikuti `.env.example` lama (`DB_DATABASE=toothfairy_poli_gigi`, `DB_USERNAME=toothfairy`, `DB_PASSWORD=` kosong, `DB_ROOT_PASSWORD=` kosong — ditambahkan, tanpa nilai rahasia); `DB_CONNECTION`, `DB_HOST`, `DB_PORT` mengikuti tabel di bawah. Baris komentar lama `# Salin ke .env lalu isi password. Jangan commit .env.` **dipertahankan** [D-35].

| Variabel | Nilai lokal | Sumber |
|---|---|---|
| `APP_NAME` | `Klinik Gigi Dr. Edrizal` — **terpasang** di `.env.example` (`APP_NAME="Klinik Gigi Dr. Edrizal"`, bertanda kutip karena ada spasi dan titik) dan sebagai nilai bawaan `config/app.php` (`env('APP_NAME', 'Klinik Gigi Dr. Edrizal')`) [D-278 butir 3; sebelumnya "Poli Gigi Dr. Edrizal", D-251 butir 3, MT-T11.10-02]. `phpunit.xml` memasang nilai yang sama (`<env name="APP_NAME" ...>`) agar test tidak bergantung `.env` mesin. **Dampak:** nama cookie sesi (`config/session.php:132`), prefix cache (`config/cache.php:121`), dan prefix Redis (`config/database.php:152`) diturunkan dari `APP_NAME` lewat `Str::slug` (hasil dicek dengan `php artisan tinker`), jadi menjadi `klinik-gigi-dr-edrizal-session`, `klinik-gigi-dr-edrizal-cache-`, dan `klinik-gigi-dr-edrizal-database-`; ketika `APP_NAME` di `.env` diganti, pengguna yang sedang masuk keluar satu kali dan cache lama tidak terbaca. **Satu sumber nama klinik di layar [D-278 butir 3]:** `APP_NAME` → `config('app.name')` → shared prop Inertia `name` (`HandleInertiaRequests`) dipakai judul tab (`resources/js/app.tsx`, argumen kedua callback `title`), merek kerangka publik (`AppLogo`, teks saja tanpa ikon [D-281]), merek halaman Masuk/Daftar dan bar atas aplikasi, kalimat persetujuan di halaman Daftar, dan pesan WhatsApp kode pemulihan (`lang/id/otp.php`, parameter `:clinic`); ditambah nama pengirim surel, cookie, dan prefix cache. Variabel `VITE_APP_NAME` **dihapus** dari `.env.example` (tidak dibaca kode mana pun; tidak ada SSR). Yang **tidak** berubah: teks persetujuan versi 1 (`ConsentTextSeeder`), nama klinik di database (`ClinicSeeder`, "Klinik Dr. Edrizal Anis"), dan judul dokumen proyek. Paket npm `@radix-ui/react-collapsible` dan `@radix-ui/react-navigation-menu` dihapus dari `package.json` karena tidak diimpor (D-251 butir 5, MT-T11.10-03; tidak terdaftar di §2) | 02-trd §5; D-251 |
| `APP_ENV` | `local` | PRD §8.5 |
| `APP_URL` | `http://localhost:8000` | PRD §8.5 |
| `APP_TIMEZONE` | — (tidak dipakai) | PRD §9.3. Hasil VERIFIKASI (MT-T0.3-01, 7 Nov 2026): Laravel 13 **tidak** membaca `APP_TIMEZONE` — `config/app.php` kit dan `vendor/laravel/framework/config/app.php` menulis `'timezone' => 'UTC'` langsung tanpa `env()`, dan `.env`/`.env.example` kit tidak memuat variabel ini. Timezone diatur di `config/app.php` (`UTC`); variabel tidak ditambahkan ke `.env` |
| `APP_LOCALE` | `id` | UI bahasa Indonesia; `config/app.php` `env('APP_LOCALE', 'id')`, `.env`/`.env.example` diubah dari `en` (MT-T0.3-01). `APP_FALLBACK_LOCALE` tetap `en` |
| `DB_CONNECTION` | `mysql` | |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3306` | D-06 |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | dari `.env` yang sudah ada | |
| `DB_ROOT_PASSWORD` | dari `.env` yang sudah ada | Dipakai Docker saja |
| `SESSION_DRIVER` | `database` | KIT default |
| `QUEUE_CONNECTION` | `database` | PRD §8.5 |
| `CACHE_STORE` | `database` | |
| `WHATSAPP_SERVICE_URL` | `http://127.0.0.1:3001` | PRD §8.5 |
| `WHATSAPP_SERVICE_SECRET` | acak 64 hex | Isi melalui `php artisan app:whatsapp-setup` (sekali per lingkungan; `--force` untuk mengganti kunci) [DL-58, D-207]. Kunci HMAC, sama di `whatsapp-service/.env` [DL-23]; kosong → klien melempar `not_configured`. Dibaca lewat `config('services.whatsapp.url'/'secret')`; timeout `connect_timeout`/`send_timeout`/`status_timeout` (2/25/5 dtk) konstanta di `config/services.php`, bukan env [D-198] |
| `CLINIC_PILOT_BRANCH_NAME` | `Cabang Utama` | Seeder melalui `config('clinic.pilot_branch_name')` [D-53] |

**Staging Docker [D-394]:** grup `toothfairy_staging` memakai berkas sendiri, `.env.staging` (di-gitignore; contoh tanpa rahasia: `.env.staging.example`, di-commit), bukan `.env` development. Compose membaca berkas ini lewat `env_file`; tidak ada interpolasi `${…}` di `docker-compose.staging.yml`, supaya `.env` development tidak ikut terbaca tanpa sengaja.

| Variabel | Nilai staging | Catatan |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `staging` / `false` | Mirip produksi; seeder demo berjalan di `local`, `testing`, `staging` [D-394] |
| `APP_URL` | `http://localhost:8080` | Tanpa HTTPS |
| `APP_KEY` | dibuat sendiri (`openssl rand -base64 32`, awalan `base64:`) | Rahasia; jangan ditampilkan |
| `DB_HOST` / `DB_PORT` | `mysql` / `3306` | Nama service di jaringan grup; port laptop 3307 hanya untuk alat di luar Docker |
| `DB_DATABASE` / `DB_USERNAME` | `toothfairy_poli_gigi_staging` / `toothfairy` (contoh) | |
| `DB_PASSWORD` / `DB_ROOT_PASSWORD` | acak, kosong di contoh | Container `mysql` memetakan `DB_*` ke `MYSQL_*` sendiri |
| `WHATSAPP_SERVICE_URL` | `http://whatsapp:3001` | |
| `WHATSAPP_SERVICE_SECRET` | acak 64 hex, kosong di contoh | Satu nilai untuk `app`, `queue`, dan `whatsapp` (satu berkas) |
| `LOG_STACK` | `single,stderr` | Log ke berkas (volume `storage/logs`) dan stderr (terlihat di `docker compose logs`, terutama `queue`/`scheduler`) |

Variabel lain mengikuti `.env.example`. `HOST=0.0.0.0` dan `PORT=3001` untuk `whatsapp` ditulis di `docker-compose.staging.yml`, bukan di `.env.staging`.

Test memakai database `toothfairy_poli_gigi_testing` (dibuat oleh `docker/mysql/init/01-create-testing-database.sql`) lewat `phpunit.xml` `<env name="DB_DATABASE" value="toothfairy_poli_gigi_testing"/>` — **bukan** SQLite, karena test konkurensi butuh `SELECT … FOR UPDATE` MySQL [DL-08].

## 6. Tugas terjadwal (Laravel Scheduler) [PRD §8.1, §7.5]

| Command | Jadwal | Fungsi | Requirement |
|---|---|---|---|
| `app:generate-sessions` | harian 01:00 waktu server | Terbitkan sesi dari `practice_schedules` aktif sampai 12 bulan ke depan, lewati `schedule_exceptions`; idempoten (unique `doctor_id, starts_at`) | SCHED-05, Q46 |
| `app:mark-late-appointments` | setiap menit | `registered` → `late` bila melewati batas terlambat; tulis `appointment_events` (actor `null`) | QUEUE-06, BR-18 |
| `app:cancel-undecided-appointments` | setiap menit | `pending_approval` pada sesi yang `ends_at` sudah lewat → `cancelled` + notifikasi | BOOK-16, Q51 |
| `activitylog:clean --force` (bawaan paket, Action proyek `App\Actions\Admin\CleanAuditLogs`) | harian 03:00 zona klinik (`config('clinic.timezone')`, = 20:00 UTC) | Hapus audit log (`activity_log`) lebih tua dari 365 hari, **kecuali** `log_name` `medical-records` dan `medical-files` (disimpan selamanya) [D-220 (4), D-226] | OPS-05, NFR-15; OQ-14 (durasi log) |

**Hasil verifikasi MT-T3.2-02 [D-99] (9 Nov 2026):** `GenerateSessionsCommand` memanggil `GenerateSessions::handle(): int` sekali dan mencetak **`Sesi baru yang diterbitkan: {jumlah}.`**, termasuk hasil 0, lalu exit sukses. Description **`Terbitkan sesi otomatis berdasarkan jadwal praktik.`**. `routes/console.php` mendaftarkan `Schedule::command(GenerateSessionsCommand::class)->dailyAt('01:00')`; zona server mengikuti `config('app.timezone')` (UTC), tanpa override zona, `withoutOverlapping` atau `onOneServer` sesuai D-99. `php artisan schedule:list` menampilkan `0 1 * * * php artisan app:generate-sessions`; hanya daftar jadwal yang dijalankan, bukan generator ke DB development. Rujukan: [scheduler Laravel 13](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands).

Status `late` juga dievaluasi saat endpoint antrean dipanggil agar tampilan tidak tertinggal [PRD §7.5 usul teknis, diadopsi].

**Hasil verifikasi MT-T5.2-01 [D-150] (11 Nov 2026):** `MarkLateAppointmentsCommand` memanggil `MarkLateAppointments::handle()` (semua sesi) dan mencetak **`Pendaftaran yang ditandai terlambat: {jumlah}.`**, termasuk 0, exit sukses; description **`Tandai pendaftaran yang terlambat setelah melewati toleransi dokter.`**. `routes/console.php`: `Schedule::command(MarkLateAppointmentsCommand::class)->everyMinute()` tanpa `withoutOverlapping`/`onOneServer` (kunci sesi + hitung ulang membuatnya idempoten, sama D-125). `php artisan schedule:list` (baca-saja) menampilkan `* * * * * php artisan app:mark-late-appointments`. Evaluasi saat baca = `Staff\QueueController::show` (03 §2.2). Dokter tanpa toleransi (`null`) tidak dievaluasi. Rujukan: [scheduler Laravel 13](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands).

**Hasil verifikasi MT-T8.6-04 [D-226] (14 Nov 2026):** pembersihan memakai command bawaan paket `activitylog:clean` (keluaran bawaan berbahasa Inggris, "Deleted N record(s) from the activity log."; tanpa command `app:` baru). `config/activitylog.php` (baru) mengatur `clean_after_days = 365` dan `actions.clean_log = CleanAuditLogs::class` (turunan `CleanActivityLogAction`; `actions` ditulis lengkap dengan `log_activity` bawaan karena config paket digabung hanya selevel atas, diuji). `CleanAuditLogs::RETAINED_LOG_NAMES = ['medical-records', 'medical-files']`; kondisi `log_name IS NULL OR log_name NOT IN (...)` (NOT IN saja melewatkan `log_name` NULL); tepat 365 hari belum dihapus (`created_at < batas`). Pengecualian berlaku untuk jadwal **dan** `activitylog:clean` manual (dengan argumen log atau `--days`). `routes/console.php`: `Schedule::command('activitylog:clean', ['--force'])->dailyAt('03:00')->timezone(config('clinic.timezone'))` tanpa `withoutOverlapping`/`onOneServer` (satu `DELETE` idempoten, sama D-99/D-125; `--force` agar tidak menunggu konfirmasi di production). `schedule:list` (baca-saja) menampilkan `0 20 * * * php artisan activitylog:clean --force` (03:00 WIB ditampilkan dalam zona app UTC). Rujukan: [scheduler Laravel 13](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands), [activitylog v5 clean](https://spatie.be/docs/laravel-activitylog).

## 7. Target non-fungsional teknis [PRD §13]

| ID PRD | Target | Implikasi teknis |
|---|---|---|
| NFR-04 | Halaman jadwal ≤ 3 dtk, 50 pengguna | Query sesi memakai index `(doctor_id, branch_id, starts_at, state)`; hitung sisa kuota dengan satu query agregat `withCount`, bukan N+1 |
| NFR-05 | 100% booking melebihi kuota ditolak | Kunci baris sesi (`05-backend-schema.md` §5.1) |
| NFR-06/07 | Kuota/antrean terlihat ≤ 3 dtk; polling 2 dtk, area lain ~10 dtk | Endpoint JSON ringan + hook `usePolling` (lihat system design §7); tanpa WebSocket |
| NFR-08 | Rekap dashboard ≤ 5 dtk | Agregasi SQL `GROUP BY`, bukan loop PHP |
| NFR-10 | HTTPS TLS ≥ 1.2 untuk akses non-lokal | Wajib sebelum ada pengguna nyata; lokal boleh HTTP |
| NFR-13 | File ≤ 10 MB, JPG/JPEG/PNG/PDF | Validasi `mimes:jpg,jpeg,png,pdf` + `mimetypes:` + `max:10240` |
| NFR-18 | Tidak ada data pasien nyata di lokal | Hanya `DemoDataSeeder` fiktif (local/testing/staging [D-394]; tidak pernah di production) |

## 8. Batasan teknis (tidak boleh dilanggar)

1. **Tanpa WebSocket**/Reverb/Pusher — polling HTTP saja [PRD §8.1].
2. WhatsApp **hanya** untuk OTP pemulihan akun; tidak ada notifikasi jadwal via WA/SMS/email [PRD LIVE-07].
3. Tidak ada integrasi SATUSEHAT/DICOM, layar TV antrean, pembayaran [PRD §3.2].
4. Bukan SPA terpisah; halaman dirender lewat Inertia [PRD Q21].
5. Single organisasi, multi cabang [PRD §3.2].
6. Tidak ada data pasien nyata sebelum persyaratan keamanan go-live terpenuhi [PRD §8.5].
