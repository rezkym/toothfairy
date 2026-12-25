# 07-odontogram — tests

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test apa yang membuktikan kebutuhan domain odontogram, di berkas mana, dan pola test khusus domain ini (golden geometri, kunci token TS ↔ CSS, Concurrency, seeder). |
| Sumber kebenaran | `tests/Feature/Odontogram/`, `tests/Feature/Periodontal/`, `tests/Feature/Admin/ToothConditionManagementTest.php`, `tests/Feature/Database/{OdontogramEntriesSchema,ToothConditionsSchema,ToothConditionSeeder,PeriodontalMeasurementsSchema}Test.php`, `tests/Concurrency/ParallelPatientDentitionTest.php`, `tests/Browser/{StaffVisitOdontogram,ToothConditionManagementFlow}Test.php`, `resources/js/components/odontogram/*.test.tsx`, `resources/js/components/admin/tooth-condition-*.test.tsx`, `resources/js/components/visits-history/patient-visit-odontogram.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) §3 Kebutuhan · [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · aturan test umum: [06-testing.md](../../06-testing.md) (TDD, harapan dari dokumen, tidak ada test dimatikan) · tes kunjungan dan catatan medis: [06-clinical-records/tests.md](../06-clinical-records/tests.md) |

Aturan umum test (TDD, harapan berasal dari dokumen, larangan mengubah harapan agar cocok dengan kode, suite penuh hanya di GitHub Actions) dimiliki [06-testing.md](../../06-testing.md); berkas ini tidak mengulanginya.

## 1. Kasus uji PRD → berkas test

### 1.1 Kasus uji PRD
| TC | Skenario | Level | Berkas test |
|---|---|---|---|
| TC-30 (bagian odontogram) | Pasien meminta catatan tersembunyi: odontogram tersembunyi secara bawaan dan tampil di portal hanya bila ditandai terlihat | Feature | `Feature/Patient/VisitHistoryPrivacyTest.php` (bagian Resource: `odontogram` null bila tersembunyi atau tidak ditandai); `Feature/Periodontal/OdontogramDetailPropsTest.php` (data periodontal portal mewarisi visibilitas odontogram). Bagian berkas medis dan visibilitas umum: [06-clinical-records/tests.md](../06-clinical-records/tests.md) §1. |
| TC-48 | Odontogram per gigi dan permukaan, kondisi terakhir, tersembunyi secara bawaan | Unit + Feature | `Unit/Support/FdiToothTest.php`; `Feature/Odontogram/SaveOdontogramTest.php`; `Feature/Odontogram/LatestOdontogramTest.php`; `Feature/Odontogram/OdontogramChangeRequestTest.php` (jalur permintaan perubahan); bagian tersembunyi dari pasien: `Feature/Patient/VisitHistoryPrivacyTest.php` |
| TC-51 | Dokter membaca riwayat dokter lain, tidak dapat mengubah, tercatat | Feature | `Feature/MedicalRecords/CrossDoctorHistoryTest.php` (milik 06); bagian odontogram: `Feature/Odontogram/LatestOdontogramTest.php` (kondisi terakhir lintas dokter dan cabang + log; asisten tetap dokter + cabang sama tanpa log); dataset `Feature/Access/IdorTest.php` dan `Feature/Access/SuperadminMedicalAccessTest.php` ("simpan odontogram") |

TC lain yang menyentuh odontogram dimiliki domain lain: TC-25/TC-26 (permintaan perubahan dan persetujuan, odontogram sebagai salah satu bagian) dan TC-36 di [06-clinical-records/tests.md](../06-clinical-records/tests.md); tes odontogram yang ikut dalam TC itu tercantum di §1.2.

### 1.2 Kebutuhan → test
| Kebutuhan | Test pembuktian |
|---|---|
| ODONTO-01 (FDI, jenis gigi) | `SaveOdontogramTest` (nomor FDI sah dan bilangan bulat, 52 gigi); `Unit/Support/FdiToothTest.php`; `PatientDentitionTest` (saran umur kalender di zona cabang, preferensi lintas kunjungan, nilai asing ditolak, asisten hanya dengan delegasi); `Unit/Enums/PeriodontalSiteTest` (nilai dan label enum jenis gigi); Vitest `dentition.test.tsx` (pilihan manual > saran + gigi tercatat > Permanen), `odontogram-options.test.tsx` (urutan baris Permanen/Susu/Campuran), `odontogram-panel-dentition.test.tsx` (simpan per pasien, "Kembali otomatis" mengirim null, tanpa hak = hanya tampilan) |
| ODONTO-02 (kondisi dari daftar baku, dapat diatur) | `Feature/Admin/ToothConditionManagementTest.php` (route, 15 kondisi urut, tambah/ubah, kode otomatis dan bentrok, label unik tanpa beda huruf, nilai sama tanpa tulis dan audit, audit gagal membatalkan, tanpa route hapus, nonaktif + label berlaku surut, simbol tepat 4 karakter); `Feature/Database/ToothConditionSeederTest.php`; `ToothConditionsSchemaTest.php`; Browser `ToothConditionManagementFlowTest.php` |
| ODONTO-03 (permukaan) | `SaveOdontogramTest` (permukaan salah ditolak, pasangan ganda ditolak, pasangan beda boleh); `AdditionalToothSurfaceSaveTest` (permukaan tambahan, kelas 4 pada gigi belakang ditolak seluruh set); Vitest `odontogram-panel-tooth-detail.test.tsx` (kelas 4 tidak ditawarkan untuk gigi belakang, satu entri per permukaan) |
| ODONTO-04 (kondisi terakhir sebagai titik awal) | `LatestOdontogramTest` (per pasangan gigi-permukaan, tanpa entri kunjungan sendiri atau yang lebih baru, urutan `started_at` lalu id terbesar, hanya entri aktif, lintas dokter dan cabang bagi dokter, jumlah query tidak bertambah); Vitest `odontogram-panel.test.tsx` (titik awal + alert info + label asal). Riwayat satu gigi: jalur baca server di `Feature/Odontogram/ToothHistoryTest.php` (isi dan urutan daftar, "Tidak berubah", bertahap, lingkup per peran, catatan pembacaan, jumlah query); layarnya di Vitest `odontogram-panel-tooth-history.test.tsx` dan Browser `StaffVisitOdontogramTest.php`. Ketiadaan di portal pasien ([spec.md](spec.md) §4.12) tidak punya test khusus. |
| ODONTO-05 (catatan per entri, bersama kunjungan) | `SaveOdontogramTest` (catatan tersimpan; catatan terlalu panjang ditolak; simpan tidak menyentuh catatan medis atau versi) |
| ODONTO-06 (hak edit dan audit) | `SaveOdontogramTest` (dokter pemilik, dokter bukan pemilik 404, tanpa izin edit 403, Superadmin dan role lain 403, asisten berdelegasi langsung dengan audit `delegation`, asisten tanpa delegasi 403, batas `valid_until`, delegasi dibaca ulang setelah kunci, asisten tanpa penugasan aktif 403); `OdontogramChangeRequestTest` (pengajuan, cakupan delegasi, persetujuan atomik, konflik, validasi ulang kondisi aktif, diff odontogram di daftar, pengaju melihat diff miliknya); `SavePeriodontalToothTest` dan `PatientDentitionTest` (hanya delegasi odontogram aktif) |
| ODONTO-07 (tersembunyi bagi pasien secara bawaan) | `VisitHistoryPrivacyTest` (odontogram null bila tersembunyi, tidak ditandai, atau tanpa catatan medis); `OdontogramDetailPropsTest` (portal mewarisi visibilitas); Vitest `patient-visit-odontogram.test.tsx`; Browser `PatientVisitsTest` (kontrol halaman pasien) |
| ODONTO-08 (desktop, tablet, ponsel) | Browser `StaffVisitOdontogramTest` (390/768/1440 px: gulir di bingkai sendiri, target ≥ 44 px di ponsel, tanpa gulir halaman); Browser `ToothConditionManagementFlowTest` (tanpa gulir horizontal; "daftar dua baris di ponsel" adalah judul test, tata letak sekarang empat baris: [ui.md](ui.md) §6) |
| ODONTO-09 (cetak) | Dimiliki 06: `Feature/MedicalRecords/PrintVisitSummaryTest.php` (odontogram hanya entri aktif kunjungan itu, urut gigi lalu permukaan, label lengkap, kosong menampilkan pesan, cetak baca-saja) ([06-clinical-records/tests.md](../06-clinical-records/tests.md)) |
| ODONTO-10 (periodontal) | `SavePeriodontalToothTest` (enam situs FDI, batas poket dan resesi, kiriman kosong mengakhiri ukuran aktif, riwayat dipertahankan, nilai tidak sah ditolak tanpa tulis, nomor di luar FDI tidak cocok dengan route); `OdontogramDetailPropsTest` (hanya ukuran aktif, bentuk tetap, jumlah query tetap); `PeriodontalMeasurementsSchemaTest`; Vitest `periodontal-data.test.tsx`, `odontogram-panel-periodontal.test.tsx` |

### 1.3 Test per keputusan penting
| Keputusan | Test |
|---|---|
| Tanpa hard delete, simpan menandai `superseded_at` | `SaveOdontogramTest` (simpan ulang tidak mengurangi baris, set kosong menandai semua, kiriman sama = tanpa tulis, audit `old` hanya entri aktif, audit gagal membatalkan penandaan); `OdontogramChangeRequestTest` (persetujuan menandai diganti, konflik hanya memakai entri aktif); `OdontogramEntriesSchemaTest` (`superseded_at` bawaan kosong, factory `superseded()`) |
| FK `restrictOnDelete` | `OdontogramEntriesSchemaTest`, `ToothConditionsSchemaTest`, `PeriodontalMeasurementsSchemaTest` (indeks dan FK restrict; setiap FK menolak penghapusan baris induk) |
| Kondisi nonaktif tetap tampil, label surut | `ToothConditionManagementTest`; `SaveOdontogramTest`; Vitest `odontogram-panel.test.tsx` (badge "Tidak tersedia" + alert warning); Browser `StaffVisitOdontogramTest` |
| Simbol ≤ 4 karakter, warna klinik, kolom legenda 48 px | `ToothConditionManagementTest` (simbol 4 karakter); Vitest `odontogram-legend.test.tsx` (`w-12`, kotak warna, slot kosong); Browser `StaffVisitOdontogramTest` (warna = satu penanda di tombol gigi + kotak legenda; kolom singkatan memuat simbol 4 karakter tanpa meluap) |
| Preferensi jenis gigi lintas kunjungan | `PatientDentitionTest`; `Concurrency/ParallelPatientDentitionTest.php` (§3.3) |
| Simpanan dari layar lama ditolak ([spec.md](spec.md) §4.11) | `Feature/MedicalRecords/ClinicalVersionTest.php` (odontogram dan periodontal: versi lama, simpan pertama ganda, gigi berbeda, gigi dikosongkan, persetujuan permintaan perubahan, data berversi 0, bentuk flash); `LatestOdontogramTest` dan `OdontogramDetailPropsTest` (props `version` dan `versions`, portal tanpa `versions`); `Feature/Database/{VisitsSchemaTest,PeriodontalToothVersionsSchemaTest}.php`; `Concurrency/ParallelClinicalSaveTest.php` (§3.3) |

## 2. Test wajib keamanan dan tampilan

### 2.1 Akses dan privasi
| Hal | Test |
|---|---|
| Admin, Superadmin, role lain ditolak 403 pada tiga jalur tulis; dokter bukan pemilik 404 | `SaveOdontogramTest`; `Access/SuperadminMedicalAccessTest.php` dan `Access/IdorTest.php` (route `staff.visits.odontogram.update`); `SavePeriodontalToothTest`; `PatientDentitionTest` |
| Katalog kondisi: tamu diarahkan login, role selain Superadmin ditolak, gerbang password sementara dan persetujuan | `ToothConditionManagementTest` |
| Katalog kondisi — aturan hanya-Superadmin: pemegang `settings.manage` selain Superadmin ditolak 403, dan Superadmin tanpa izin itu tidak mendapat bypass | `ToothConditionManagementTest` |
| Props staf dan pasien tidak membocorkan ID kunjungan, dokter, atau pasien; tanpa tulis saat halaman dibuka | `LatestOdontogramTest`; `VisitHistoryPrivacyTest` (kunci portal hanya `id`, `patient_name`, `doctor_name`, `branch_name`, `branch_timezone`, `started_at`, `fields`, `odontogram`) |
| Audit: ubah odontogram menyembunyikan seluruh entri (tanpa nama field), pembacaan lintas dokter tercantum | `Feature/Admin/AuditLogTest.php` (tampilan terbatas `save_odontogram` dan sumber `odontogram_latest`) |
| TC-30 (bagian odontogram): odontogram tersembunyi secara bawaan, tampil di portal hanya bila ditandai terlihat; data periodontal portal mewarisi visibilitas | `VisitHistoryPrivacyTest`; `OdontogramDetailPropsTest` (rincian: §1.1) |
| Riwayat satu gigi: lingkup per peran tanpa membocorkan kunjungan tersembunyi, dan pembacaan dicatat sebelum dijawab ([spec.md](spec.md) §4.12); jawaban berisi maupun kosong membawa `Cache-Control: private, no-store` ([backend.md](backend.md) §5.6) | `Feature/Odontogram/ToothHistoryTest.php`; dataset `Access/IdorTest.php` ("riwayat satu gigi") |
| TC-51 (bagian odontogram): dokter membaca kondisi terakhir lintas dokter dan cabang, tercatat; asisten tetap dokter + cabang sama tanpa log | `LatestOdontogramTest`; dataset `Access/IdorTest.php` dan `Access/SuperadminMedicalAccessTest.php` ("simpan odontogram") (rincian: §1.1) |
| Audit gagal membatalkan perubahan (satu transaksi) | `SaveOdontogramTest`; `ToothConditionManagementTest` |
| Riwayat jenis gigi di jejak medis permanen | `PatientDentitionTest` (aksi `update_patient_dentition` ditulis ke kelompok `medical-records`, isinya tersembunyi penuh); `Database/AuditLogGroupMigrationTest` (catatan lama dipindah dari `patients`); `Admin/AuditLogTest` (tampilan tersembunyi penuh) ([spec.md](spec.md) §4.8) |

### 2.2 Test tampilan (Browser, Pest)
| Hal | Test | Lebar |
|---|---|---|
| Tab "Odontogram" ber-URL, empat kuadran, pengalih Permanen/Susu/Campuran, legenda | `StaffVisitOdontogramTest` | desktop |
| Dokter: kondisi terakhir sebagai titik awal, hover = teks lengkap, layar detail gigi, "Simpan" → toast dan entri tersimpan | `StaffVisitOdontogramTest` | desktop |
| Kondisi nonaktif → alert warning + badge; "Simpan" → galat 422 di baris tanpa toast | `StaffVisitOdontogramTest` | desktop |
| Asisten tanpa delegasi: alert info, "Ajukan perubahan" (tanpa perubahan → alert), dialog alasan; asisten berdelegasi: "Simpan" tanpa "Ajukan perubahan" | `StaffVisitOdontogramTest` | desktop |
| Keyboard: Tab ke gigi pertama, panah kanan/kiri berpindah gigi, fokus = teks lengkap, Enter membuka layar detail, Esc kembali dan fokus kembali ke gigi asal | `StaffVisitOdontogramTest` | desktop |
| Responsif: 390 px grafik bergulir di bingkainya tanpa gulir halaman, gigi ≥ 44×44; 768 dan 1440 px tinggi ≥ 40 px, lebar ≥ 24 px, tanpa gulir | `StaffVisitOdontogramTest` | 390 / 768 / 1440 |
| Warna klinik: satu penanda di tombol gigi + kotak legenda, tanpa gulir | `StaffVisitOdontogramTest` | 390 / 768 / 1440 |
| Kolom singkatan legenda memuat simbol 4 karakter tanpa meluap dan tidak menempel ke label | `StaffVisitOdontogramTest` | 390 / 768 / 1440 |
| Tab "Riwayat" layar detail gigi: pindah tab dengan keyboard dan cincin fokus, isi dari server, isi "Kondisi" tidak terlihat, pindah gigi tetap di Riwayat, tinggi tab 44 px di ponsel dan 40 px mulai 768 px, catatan panjang membungkus, tanpa gulir halaman | `StaffVisitOdontogramTest` | 390 / 768 / 1440 |
| Admin kondisi gigi: pratinjau warna, tambah, ubah (sheet berisi nilai saat ini + peringatan berlaku surut, kode tetap), kotak centang "Kondisi aktif", sheet mengurung fokus + Esc + fokus kembali ke "Ubah", Enter membuka sheet, tanpa gulir horizontal, satu h1, kotak warna 16 px, daftar di ponsel (judul test "daftar dua baris"; tata letak sekarang empat baris, [ui.md](ui.md) §6), menu "Kondisi gigi" membuka halaman | `ToothConditionManagementFlowTest` | 390 / 768 / 1440 |
| Halaman pasien: kontrol "Jenis gigi" dan urutan Tab | `PatientVisitsTest` | 390 / 768 / 1440 |
| Simpan atas catatan yang sudah diubah orang lain (odontogram dan periodontal): pesan terlihat, isian tetap, data orang lain utuh, "Muat ulang" lalu simpan berhasil; pindah halaman saat antrean belum kosong tetap menyimpan kedua gigi | `ClinicalVersionConflictTest` | 390 / 768 / 1440 |

Target sentuh dan ketiadaan gulir horizontal untuk odontogram dikunci di test tampilan di atas (acuan: [design/06-accessibility.md](../../design/06-accessibility.md) §Keterbacaan, reflow, dan target sentuh).

### 2.3 Test komponen (Vitest)
| Berkas | Yang dikunci |
|---|---|
| `odontogram-panel-save.test.tsx` | Satu antrean panel, nilai dan versi saat berangkat, antrean sesudah gagal jaringan dan sesudah panel dilepas, gigi ditolak atau belum pasti berhenti tersimpan, "Muat ulang" menunggu simpanan gigi lain, gigi yang gagal terkirim tetap berstatus gagal dan dikirim ulang oleh "Coba lagi" dan "Muat ulang", pindah gigi lewat grafik sebelum jeda habis ([spec.md](spec.md) §4.11) |
| `odontogram-panel.test.tsx` | Pengalih "Jenis gigi", legenda "Keterangan", teks kosong; titik awal + alert info + label asal; entri kunjungan menang atas kondisi terakhir; "Simpan" → PUT set lengkap; galat 422 tampil di baris + alert; kondisi nonaktif |
| `odontogram-panel-dentition.test.tsx` | Dua kelompok pil; pilihan jenis gigi tersimpan per pasien; "Kembali otomatis"; tanpa hak simpan |
| `odontogram-panel-periodontal.test.tsx` | Garis gusi pudar tanpa data; pil tampilan dan lapisan; lapisan Perio/Dental; area biru hanya gigi berdata; panel probing dari pil, simpan otomatis; hanya-baca |
| `odontogram-panel-tooth-detail.test.tsx` | Banyak permukaan → satu entri per permukaan; Esc kembali; skala nomor gigi; tingkat panel; kelas 4 tidak untuk gigi belakang |
| `odontogram-panel-tooth-history.test.tsx` | Tab "Kondisi" dan "Riwayat": permintaan hanya saat dibuka, tiap keadaan dan teksnya, tanggal per zona cabang, jawaban terlambat dibuang, isian kondisi utuh, ambil ulang sesudah simpan, bagian berikutnya dan fokusnya, hanya-baca |
| `tooth-detail.test.tsx`, `tooth-detail-lines.test.tsx`, `tooth-detail-line-guide.test.tsx` | Skala nomor kedalaman, ruang puncak per tampak, garis dan legenda garis |
| `tooth-inspector.test.tsx` | Penanda periodontal di kartu situs, nama aksesibel, label yang boleh pindah baris, kartu kategori 2 kolom bila panel sempit dan 3 kolom bila lebar isi ≥ 17,5 rem (container query) |
| `odontogram-legend.test.tsx` | Kotak warna, slot kosong, kolom singkatan `w-12` |
| `odontogram-options.test.tsx`, `odontogram-marks.test.tsx`, `dentition.test.tsx`, `periodontal-data.test.tsx` | Urutan baris tiap jenis gigi, singkatan 15 kondisi, simbol klinik menang, kelompok kartu kondisi, warna per kondisi, urutan klinis probing |
| `arch-layout.test.tsx`, `arch-gum-lines.test.tsx`, `tooth-anatomy.test.tsx` | Konstanta layout, garis gusi, geometri anatomi |
| `arch-layout.test.tsx`, `odontogram-panel-tokens.test.tsx` | Kunci token TS ↔ CSS dan larangan ukuran arbitrer pada kelas panel (rincian: §3.2) |
| `patient-visit-odontogram.test.tsx` | Grafik hanya-baca, singkatan simbol klinik menang, warna dari server, data periodontal hanya-baca, kontrol "Jenis gigi" tanpa tombol aksi |
| `tooth-condition-table.test.tsx`, `tooth-condition-sheet.test.tsx`, `tooth-condition-color.test.tsx` | Tabel admin (kolom, "Belum diatur", keadaan kosong tetap berbentuk tabel), sheet tambah/ubah, pratinjau warna |

## 3. Pola test khusus domain

### 3.1 Golden geometri
`odontogram-geometry-golden.test.tsx` membandingkan keluaran fungsi geometri murni (52 gigi × 3 tampak × 2 arah, pasangan path detail garis gusi dan dasar poket, rangkaian path garis gusi grafik, `periodontalChart`, kombinasi `archScale`) dengan berkas data `odontogram-geometry.golden.ndjson.gz` (letak berkas: §3.6), direkam sekali dari kode yang disetujui user. Ini pengecualian atas aturan "harapan bukan dari perilaku kode" ([06-testing.md](../../06-testing.md) §Strategi) dan hanya untuk refaktor murni fungsi geometri tanpa perubahan perilaku: berkas golden tidak diperbarui agar cocok dengan kode. Perubahan geometri yang sungguhan membutuhkan keputusan dan test baru yang bersumber dari dokumen.

### 3.2 Kunci token TS ↔ CSS
- `arch-layout.test.tsx` membaca `resources/css/odontogram.css` dan memastikan konstanta TypeScript sama dengan token CSS: `ARCH_STACK_GAP_MM` = `--odo-stack-gap`, `ARCH_MIDLINE_PAD_MM` = `--odo-midline-pad`, `CHIP_SLOT_PX` = `--odo-chip-slot`, `FLAG_LEGEND_PX` = `--odo-flag-legend`, `INNER_PAD_PX / 2` = `--odo-inner-pad`, dan `EASE_ENTER` = `--odo-ease-enter`. Berkas yang sama memastikan rumus jarak gigi ditulis di kelas `.odo-tooth-stack`, `.odo-midline-end`, dan `.odo-midline-start`, tidak ada token `:root` yang memakai `--odo-mm`, dan komponen grafik memakai kelas itu. Nilainya: [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §13; konstanta: [ui.md](ui.md) §3.10.
- `odontogram-panel-tokens.test.tsx` memastikan token judul dan tata letak odontogram bernilai persis dan tidak ada ukuran arbitrer (`[…px/rem/svh]`) pada kelas komponen panel. Berkas yang sama memastikan transisi tinggi panel detail gigi memakai `--odo-duration-panel` (300 ms) dan `--odo-ease-enter` serta tetap mati bila gerak dikurangi. Berkas yang sama memastikan tidak ada komponen odontogram yang menulis satu kolom sebagai `grid-cols-[minmax(0,1fr)]`. Test memeriksa bahwa `tooth-detail.tsx` memakai `grid-cols-1` dan `lg:grid-cols-(--odo-detail-columns)` serta bahwa `cn()` mempertahankan kedua kelas saat digabung. Kelas grid arbitrer lain yang tidak punya kelas setara ([ui.md](ui.md) §3.10) berada di luar jangkauan pemeriksaan ini.

### 3.3 Concurrency
`tests/Concurrency/ParallelPatientDentitionTest.php`: dua proses menyimpan jenis gigi pertama untuk pasien yang sama dari kunjungan berbeda; hasilnya satu baris preferensi dan dua audit `update_patient_dentition` berurutan. Proses anak memakai `tests/Support/set-patient-dentition.php` dan hanya berjalan pada database `toothfairy_poli_gigi_testing` (penjaga di skrip).

`tests/Concurrency/ParallelClinicalSaveTest.php` (skrip `tests/Support/save-clinical-record.php`): dua simpan serentak pada odontogram atau gigi yang sama dengan versi sama menghasilkan tepat satu simpan; dua gigi berbeda, dan isian pertama odontogram serta gigi di dua kunjungan berbeda, sama-sama berhasil. Pada dua kunjungan berbeda, tiap proses menunggu yang lain tepat sebelum `INSERT` pertamanya, tanpa jeda waktu. Pola umum test Concurrency: [06-testing.md](../../06-testing.md).

### 3.4 Seeder dan factory
- `ToothConditionSeeder` adalah salah satu dari sedikit seeder yang dipakai test (bersama `RoleAndPermissionSeeder`); Browser `StaffVisitOdontogramTest` menyemainya di awal. `ToothConditionSeederTest` mengunci 15 kondisi persis daftar baku tanpa simbol dan warna, idempoten, dan seed ulang mempertahankan pengaturan klinik ([spec.md](spec.md) §6.7).
- Factory (`OdontogramEntry`, `ToothCondition`, `PeriodontalMeasurement`) memakai nomor FDI sah dan `surface` nullable; tidak ada ID dan simbol rekaan ([data.md](data.md) §5).
- Data demo kunjungan selesai berodontogram: [03-schedule-sessions/data.md](../03-schedule-sessions/data.md) §5 dan `DatabaseSeederTest`/`NearNowScheduleSeederAppointmentDataTest`.

### 3.5 Bukti tanpa N+1
Test props staf dan portal mengunci jumlah query yang tidak bertambah menurut jumlah entri, kunjungan sebelumnya, atau permintaan berodontogram (`LatestOdontogramTest`, `OdontogramChangeRequestTest`, `OdontogramDetailPropsTest`), begitu juga riwayat satu gigi menurut jumlah kunjungan, dokter, cabang, dan entri (`ToothHistoryTest`). Pola umumnya (`preventLazyLoading`, perbandingan `DB::getQueryLog()`): [06-testing.md](../../06-testing.md) §Konvensi (bukti N+1).

### 3.6 Berkas pendukung test di folder komponen
- **Aturan yang disetujui:** berkas pendukung test yang masih dipakai (fixture, harness, data golden) dipindah ke folder fixture khusus test dan tetap di git. Aturan umumnya dimiliki [06-testing.md](../../06-testing.md) §Konvensi.
- **Keadaan sekarang:** dua berkas pendukung odontogram berada di folder komponen produksi `resources/js/components/odontogram/`: `odontogram-fixture.ts` (15 kondisi seed dan baris contoh untuk test Vitest; diimpor 11 berkas test di folder itu dan di `resources/js/pages/staff/visits/show.test.tsx`) dan `odontogram-geometry.golden.ndjson.gz` (data golden, §3.1; jalurnya ditulis di `odontogram-geometry-golden.test.tsx:154`).
- Belum diterapkan di kode; pemindahan adalah pekerjaan kode terpisah, lihat [09-open-items.md](../../09-open-items.md).

### 3.7 Celah yang diketahui

| Celah | Keterangan |
|---|---|
| Pengajuan perubahan periodontal oleh asisten | Belum ada jalur dan test ([spec.md](spec.md) §8). |
| Collation per lingkungan | Pemeriksaan per lingkungan dimiliki [07-environments.md](../../07-environments.md); test keunikan label tanpa beda huruf besar/kecil ada di `ToothConditionManagementTest`. |
