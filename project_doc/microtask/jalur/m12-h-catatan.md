# M12 — Catatan jalur H (T12.4b: menu bersarang + Pengaturan akun pasien berkerangka pasien)

| Metadata | Nilai |
|---|---|
| Worker | Jalur H, 22 November 2026; branch jalur `feature-m12h`, branch microtask `feat/t12-4b-01-menu-bersarang` |
| Dasar keputusan | D-259, D-260, D-262, D-250, D-252, D-254 butir (c); jawaban orchestrator atas `ask` (Q1–Q8; Q7 = kerjakan Opsi 1b, "D-264" menurut orchestrator) |
| Status | Selesai (lihat bukti di laporan `worker_done`) |

## 1. Yang dikerjakan (MT-T12.4b-01)

- **Menu bersarang** di sidebar (`nav-main.tsx`, `nav-groups.ts`, `nav-items.ts`, `app-sidebar.tsx`): induk = tautan ke halamannya + tombol chevron `aria-expanded`; anak dirender hanya saat induk terbuka. Tanpa paket baru (state React + `SidebarMenuSub*`/`SidebarMenuAction` bawaan kit).
- **Tombol bawah sidebar dihapus** ("Pengaturan akun", "Keluar"); `nav-account.tsx` dihapus. "Keluar" dan "Pengaturan akun" hanya lewat menu avatar (`user-menu-content.tsx`, sudah ada di semua kerangka; di onboarding hanya "Keluar").
- **Judul grup** berisi satu item tingkat atas disembunyikan; daftarnya tetap berlabel nama grup (`aria-label`).
- **Badge gabungan** dihitung di frontend (jumlah badge anak) saat induk tertutup; saat terbuka badge ada di anak. `HandleInertiaRequests` dan `DashboardController` **tidak diubah**.
- **Opsi 1b** (jawaban orchestrator): menu avatar pasien di ponsel (`PatientTopBar`) hanya nama + "Keluar" (`UserMenuContent` prop `showSettings`, bawaan `true`); kerangka lain tetap lengkap.
- **D-260:** `resources/js/layouts/resolve-layout.ts` (berkas baru, dipakai `app.tsx`) memilih kerangka; `settings/*` memakai `PatientLayout` hanya bila role memuat `patient` **tanpa** role petugas (doctor/assistant/admin/superadmin) [jawaban Q8].
- **Kit** `ui/sidebar.tsx` diubah minimal untuk sub-menu: `SidebarMenuAction` (chevron lingkaran 32px, posisi di baris induk, `top-5.5`/`lg:top-5`), `SidebarMenuSub` (`ml-4`, `pl-2`), `SidebarMenuSubButton` (tinggi 44px/40px di ≥1024px, `rounded-full`, aktif = pil `--card` seperti item tingkat atas, `px-2` agar "Permintaan perubahan" muat di 248px). Tidak ada pemakai lain komponen itu sebelumnya.

## 2. Pohon menu akhir (item tingkat atas; ▸ = anak)

| Peran | Item tingkat atas | Judul grup yang tampil |
|---|---|---|
| Pasien (4) | Beranda, Daftar, Keluarga, Riwayat ▸ Kontrol | Pasien |
| Asisten (9) | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Delegasi, Audit log | Hari ini, Praktik |
| Dokter (9) | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Asisten ▸ Delegasi, Audit log | Hari ini, Praktik |
| Admin cabang (10) | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Jadwal ▸ Sesi, Laporan, Pengguna, Cabang ▸ Dokter, Audit log | Hari ini, Praktik, Administrasi |
| Superadmin (6) | Dashboard, Laporan, Pengguna, Cabang ▸ Dokter, Pengaturan sistem ▸ (Kondisi gigi, Teks persetujuan, WhatsApp), Audit log | Administrasi |
| Admin tanpa cabang / tanpa role / onboarding | tidak berubah (Dashboard; onboarding: hanya "Onboarding") | tanpa judul |

Aturan perilaku (disetujui orchestrator): rail diciutkan → anak disembunyikan, induk tetap tautan + tooltip, badge tidak tampil; menu ponsel (sheet) = sidebar terbuka; hanya **satu** item `data-active` (induk "terbuka", bukan "aktif", saat anak aktif); induk tanpa izin halamannya tetapi punya anak berizin = tombol pembuka tanpa tautan; judul grup dihitung dari item tingkat atas.

`data-test`: semua `data-test` lama dipertahankan (induk dan anak); baru: toggle `<testId-induk>-toggle`, badge gabungan induk `<testId-induk>-badge` (hanya saat tertutup); badge anak `<testId-anak>-badge` (hanya saat terbuka).

## 3. Test yang harapannya berubah (lama → baru + dasar)

Dasar semuanya D-262 (pohon, tombol bawah, judul grup) / D-254 butir (c); kecuali dicatat lain.

| Berkas | Lama | Baru |
|---|---|---|
| `components/app-sidebar.test.tsx` | semua item langsung tampil | `renderSidebar` membuka semua induk dulu (helper `openAllParents`); keadaan tertutup dan buka-tutup dikunci di berkas baru |
| idem | `getByText('<judul grup>')` | `hasGroup(nama)` (judul ATAU daftar berlabel) |
| idem | "Audit log sebelum WhatsApp" | WhatsApp anak Pengaturan sistem → Audit log sesudah Teks persetujuan dan sesudah WhatsApp |
| idem | judul "Pasien" + item = dua elemen; urutan grup memakai judul "Praktik"/"Dokter" | judul tersembunyi (grup satu item) → satu elemen; urutan memakai daftar `aria-label` |
| idem | onboarding: "Onboarding" lalu "Keluar"; di luar onboarding ada "Pengaturan akun" | hanya "Onboarding"; tanpa "Keluar" dan tanpa "Pengaturan akun" di sidebar |
| idem | matriks "daftar menu persis per peran (audit menu)" | dihapus; digantikan matriks tertutup dan terbuka di `app-sidebar-nested.test.tsx` |
| `tests/Browser/AppShellTest.php` | judul "Hari ini" + "Pengaturan akun" + "Keluar" di sidebar; aria-label `nav-account-settings`/`nav-logout` saat diciut; "Keluar" di sheet | tanpa semuanya (grup satu item tanpa judul, tombol bawah tidak ada) |
| `AssignmentOnboardingFlowTest` | sidebar onboarding `['Onboarding', 'Keluar']` | `['Onboarding']`; "Keluar" tetap diuji lewat avatar (tidak berubah) |
| `PatientSidebarTest`, `PatientFollowUpsTest` | Kontrol langsung tampil; selector `[data-sidebar="menu-button"][data-active]` | Kontrol muncul setelah Riwayat dibuka; selector aktif `[data-active="true"][data-test^="nav-"]` (anak memakai `menu-sub-button`) |
| `AdminBranchWorkAreasFlowTest` | `nav-practice-sessions`, `nav-admin-doctors` langsung ada | tersembunyi; ada setelah induk dibuka |
| `AssistantInviteFlowTest` | judul grup "Dokter" tampil | tanpa judul; `ul[aria-label="Dokter"]` ada |
| `AuditLogFlowTest`, `BranchManagementFlowTest` | judul "Administrasi" tampil (grup satu item); Kondisi gigi/WhatsApp langsung tampil; judul test "Audit log sebelum WhatsApp" | tanpa judul bila satu item; Kondisi gigi/WhatsApp setelah Pengaturan sistem dibuka; Audit log item tingkat atas terakhir |
| `UserManagement`, `AuditLog`, `DoctorManagement`, `ConsentTextManagement`, `SystemSettingFlowTest` (urutan `nav-admin-*`) | `[users, branches, doctors, settings, tooth-conditions, consent-texts, audit-log, whatsapp]` | induk tertutup dibuka dulu, lalu `[..., consent-texts, whatsapp, audit-log]` |
| `SessionManagement`, `StaffDelegationsIndex`, `ConsentTextManagement`, `DoctorManagement`, `ToothConditionManagementFlowTest` | mengklik anak dari dashboard langsung; selector aktif `menu-button` | klik toggle induk dulu; selector aktif tidak bergantung jenis tombol |
| `WhatsappConnectionFlowTest` | selector aktif `menu-button` | selector aktif tidak bergantung jenis tombol |

Test baru (merah dulu, bukti `storage/logs/orca/m12-h/red-nested-sidebar.log`): `components/app-sidebar-nested.test.tsx` (matriks, judul grup, tanpa tombol bawah, buka-tutup, aktif, badge, izin), `layouts/resolve-layout.test.tsx`, tambahan di `user-menu-content.test.tsx` dan `patient-top-bar.test.tsx`, Browser `NestedMenuTest.php` + satu test badge gabungan di `StaffChangeRequestsIndexTest.php`.

## 4. Jumlah klik sebelum → sesudah (D = ≥1024px, P = <1024px; petugas P = + "Buka menu")

| Alur | D | P |
|---|---|---|
| Sesi, Permintaan perubahan, Delegasi (dokter), Dokter (Admin cabang/Superadmin), Kondisi gigi, Teks persetujuan, WhatsApp | 1 → 2 (1 bila induknya sudah terbuka) | 2 → 3 (petugas) |
| Delegasi (asisten) | 1 → 1 | 2 → 2 |
| Kontrol dari sidebar pasien | 1 → 2 (Beranda dan tab Riwayat tidak berubah) | bottom nav tidak memuat Kontrol: tidak berubah |
| Pengaturan akun / Keluar (petugas, Admin, Superadmin) | 1 → 2 (avatar) | 2 → 2 |
| Pengaturan akun / Keluar (pasien) | 1 → 2 | Akun 1 → 1; Keluar 2 → 2 |

**Catatan:** brief meminta maks. 2 klik; di ponsel petugas anak = 3 klik (Buka menu → induk/chevron → anak) karena sheet tertutup saat tautan induk diklik. Perilaku ini sesuai prediksi usulan Opsi 2 (P 2 → 3).

## 5. Kebutuhan perubahan dokumen (dituangkan T12.8)

- `design/03` §2.1: ganti daftar per peran, urutan grup, judul grup satu item, menu bersarang (induk tautan + chevron, anak muncul saat terbuka, rail menyembunyikan anak, badge gabungan, satu item aktif), hapus "Bawah sidebar: Pengaturan akun dan Keluar" dan diagram baris bawah di §2; tandai **Diganti**: D-112 (kalimat penutup), D-242 butir 2–3 dan D-250 butir 3 (hanya daftar menu), D-122/D-174/D-177 (letak badge), D-203 c, D-215 f, D-217 (WhatsApp, Kondisi gigi, Teks persetujuan menjadi anak), D-190/D-192 (Kontrol anak Riwayat), D-94 A2.
- `design/03` §2.2 butir 2 (avatar pasien ponsel hanya "Keluar"), §3.1 (D-260 menjawab "masih menunggu"; `resolve-layout.ts`; bottom nav "Akun" tetap), §8 (onboarding: "Keluar" lewat avatar).
- `design/03` §7 "Tab tidak dipakai untuk menggantikan menu": **tidak perlu pengecualian** (D-259 memakai menu bersarang, bukan tab).
- `design/04` (sidebar/menu bersarang: `SidebarMenuSub*`, `SidebarMenuAction`) dan `design/07` §5 (induk bertombol `aria-expanded` + `aria-label` "Buka/Tutup submenu …", daftar berlabel saat judul disembunyikan, cincin fokus D-114).
- `design/06` baris halaman bila menyebut menu di tab; `11-glossary` (istilah "induk menu"/"anak menu"/"menu bersarang"); `08-testing` bagian menu; `03-system-design` tidak berubah.
- `DESIGN.md` aturan 10: tidak berubah.
- Usulan: D-264 (Opsi 1b diputuskan orchestrator) dicatat di decision log oleh orchestrator.

## 6. Usulan untuk user (tidak dikodekan)

1. Induk yang ditutup manual tidak otomatis terbuka lagi bila pengguna kemudian menuju anaknya lewat tautan di dalam halaman (bukan lewat menu); item aktif tetap tersorot tetapi tersembunyi. Kasus tepi; bila dianggap mengganggu, state manual direset saat alamat berubah.
2. Di ponsel petugas anak menu butuh 3 klik; bila ingin 2, tautan induk tidak menutup sheet.
3. `npm run check` menampilkan 2 peringatan di `whatsapp-service/src/*` (dependensi service belum dipasang di worktree ini); tidak terkait jalur H dan tidak diubah.
