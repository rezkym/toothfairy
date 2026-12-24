# 06 Rekam medis — UI

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: halaman dan komponen rekam medis (kunjungan, permintaan perubahan, delegasi, lampiran, kontrol, riwayat pasien), teks UI khusus domain, keadaan kosong/galat, dan perilaku responsif. |
| Sumber kebenaran | `resources/js/pages/staff/{visits/show,change-requests/index,delegations/index}.tsx`, `resources/js/pages/patient/{visits/index,visits/show,follow-ups/index}.tsx`, `resources/js/components/{visits,change-requests,delegations,follow-ups,medical-files,visits-history}/`, `resources/js/components/patients/patient-tabs.tsx`, `resources/js/components/form-sheet.tsx`, `resources/js/pages/admin/treatments.tsx`, `resources/js/components/admin/treatment-{table,sheet,filters,actions-context}.tsx`, `resources/js/components/multi-combobox.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) · [data.md](data.md) · [tests.md](tests.md) · [../07-odontogram/ui.md](../07-odontogram/ui.md) · [../08-assistant-calendar/ui.md](../08-assistant-calendar/ui.md) · [../../design/04-components/README.md](../../design/04-components/README.md) · [../../design/05-ux-writing.md](../../design/05-ux-writing.md) |

Token warna, ukuran, bentuk komponen dasar (tombol, kartu, alert, tab pill, Data Table, sheet, dialog), kontras, dan fokus keyboard ada di [design/04-components](../../design/04-components/README.md) dan [design/05-ux-writing](../../design/05-ux-writing.md). Dokumen ini hanya memuat susunan dan teks yang khusus domain. Isi tab Odontogram di kunjungan dimiliki [../07-odontogram/ui.md](../07-odontogram/ui.md).

## 1. Halaman

| Route (nama) | Berkas page | Judul tab browser | Pengguna |
|---|---|---|---|
| `staff.visits.show` | `pages/staff/visits/show.tsx` | `Kunjungan {nama pasien}` | Dokter (pemilik dan dokter yang pernah menangani pasien), asisten dalam lingkup, Superadmin (hanya membaca); Admin: 403 |
| `staff.change-requests.index` | `pages/staff/change-requests/index.tsx` | `Permintaan perubahan` | Dokter (meninjau), Superadmin (hanya membaca) |
| `staff.delegations.index` | `pages/staff/delegations/index.tsx` | `Delegasi` | Dokter (memberi) dan asisten (meminta) |
| `patient.visits.index` | `pages/patient/visits/index.tsx` | `Riwayat kunjungan` | Pasien |
| `patient.visits.show` | `pages/patient/visits/show.tsx` | `Kunjungan {tanggal}` | Pasien |
| `patient.follow-ups.index` | `pages/patient/follow-ups/index.tsx` | `Jadwal kontrol` | Pasien |
| `staff.patients.show` (tab klinis) | `pages/staff/patients/show.tsx` dengan `components/patients/patient-tabs.tsx` | milik halaman pasien | Petugas dengan izin klinis |
| `admin.treatments.index` | `pages/admin/treatments.tsx` | `Bank tindakan` | Superadmin dan Admin cabang; dokter, asisten, pasien, dan Admin tanpa cabang: 403 |

Nama route, gerbang, dan props tiap halaman ada di [backend.md](backend.md). Halaman profil pasien dan layoutnya dimiliki domain pasien; domain ini hanya memiliki isi tab Kunjungan, Lampiran, dan Kontrol (bagian 2.7). Kartu "Kontrol berikutnya" di Beranda pasien memakai komponen `components/follow-ups/next-follow-up-card.tsx` (bagian 3).

Semua halaman memakai layout aplikasi bersama. Pada lebar di bawah 1024px judul h1 ada di top bar (judul terakhir breadcrumb); h1 di dalam halaman hanya tampil mulai 1024px.

## 2. Susunan per halaman

### 2.1 Kunjungan petugas (`staff/visits/show`)

Breadcrumb: `Beranda › Kunjungan`. Dari atas ke bawah:

1. **Header kunjungan** (`VisitDetailHeader`): kotak ikon `ClipboardList`, nama pasien (h1 mulai 1024px; di ponsel paragraf tebal), badge netral berisi No. RM, baris meta `tanggal lengkap · dokter · cabang`, dan tombol outline "Cetak PDF" (ikon `Printer`, tautan `<a target="_blank" rel="noopener" data-test="visit-print-button">` ke `staff.visits.summary-pdf`; di ponsel penuh lebar).
2. **Tab pill ber-URL** (`<nav aria-label="Bagian kunjungan" data-test="visit-tabs">`): Pemeriksaan, Odontogram, Lampiran, Kontrol, Visibilitas. Tab aktif ditentukan query `?tab=`: `odontogram`, `files`, `follow-ups`, `visibility`; tanpa query atau nilai tak dikenal berarti Pemeriksaan (URL Pemeriksaan tanpa `tab`). Tab adalah tautan Inertia dengan `preserveScroll` dan `aria-current="page"` pada tab aktif. Tinggi pill `h-11` di ponsel, `h-10` mulai 768px; strip bergulir mendatar di lebar sempit.
3. **Alert permintaan perubahan** (`ChangeRequestAlerts`): alert info "Perubahan perlu persetujuan dokter." hanya bila pengguna dapat mengajukan perubahan (`can.request_change`), tidak dapat menyimpan langsung di tab aktif, dan tab aktif adalah Pemeriksaan atau Odontogram. Alert bahaya "Permintaan perubahan konflik" bila permintaan terakhir pengguna berstatus `conflict`.
4. **Isi tab aktif**. Hanya satu isi yang dirender sekaligus.

**Tab Pemeriksaan.** Bila pengguna boleh menyimpan (`can.update_medical_record`) atau mengajukan perubahan (`can.request_change`): `MedicalRecordForm`, berupa satu kartu per field catatan medis (`MedicalRecordCard`). Selain itu: `MedicalRecordReadonly` (teks hanya-baca, field kosong ditulis "—", tanpa tombol simpan). Tombol di form:

| Pengguna | Tombol |
|---|---|
| Dokter pemilik atau asisten berdelegasi | "Simpan" (utama) |
| Asisten tanpa delegasi | "Ajukan perubahan" (utama) |
| Asisten berdelegasi untuk sebagian field | "Simpan" (utama) dan "Ajukan perubahan" (outline sekunder) |

**Kartu Tindakan** (`data-test="medical-record-treatment"`) berjudul "Tindakan" dengan satu badge visibilitas. Bila dapat diubah, isinya dua isian, masing-masing dengan galatnya sendiri di bawahnya:

- "Pilihan tindakan": [Kotak pilihan banyak](../../design/04-components/01-buttons-forms.md#12-kotak-pilihan-banyak-multicombobox) (`id` `treatment_ids`) berisi daftar dari `treatmentOptions`. Tindakan terpilih yang sudah nonaktif tetap tampil dan dapat dilepas.
- "Catatan tindakan": isian teks `treatment`.

Pilihan yang belum disentuh mengikuti data server (juga sesudah simpanan ditolak) dan tidak ikut dikirim. Pilihan yang sudah disentuh tetap seperti yang dipilih dan dikirim sebagai `treatment_ids`; semua dilepas dikirim sebagai daftar kosong. Galat `treatment_ids` tampil di bawah kotak pilihan, dan bila menjadi galat pertama, fokus pindah ke pemicunya.

Bila hanya-baca (juga bagi Superadmin), kartu memuat nama pilihan satu per baris lalu catatannya tanpa label tambahan; "—" hanya bila keduanya kosong. Nama adalah daftar berbobot medium, catatan berbobot biasa (`TreatmentSummary`).

"Ajukan perubahan" membuka dialog "Ajukan perubahan catatan medis {nama}?" berisi daftar "Field yang diubah" (hanya field yang berubah), kolom "Alasan perubahan", tombol "Kembali" dan "Ajukan perubahan". Pilihan tindakan dibandingkan sebagai himpunan, sehingga urutan berbeda bukan perubahan; hanya isian yang berubah yang diajukan, dan dialog memuat satu "Tindakan" walau pilihan dan catatannya sama-sama berubah. Bila tidak ada field yang berubah, dialog tidak dibuka; yang tampil alert bahaya "Tidak ada perubahan catatan medis yang diajukan." Setelah berhasil, form kembali menampilkan catatan aktif (perubahan berlaku setelah dokter menyetujui). Galat 422 tampil di bawah field dan fokus pindah ke field galat pertama.

**Simpan atas catatan yang sudah berubah** ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)). Bila "Simpan" ditolak karena versinya lama, atau jawabannya berhasil tetapi belum pasti, pesan dengan tombol "Muat ulang" tampil di atas tombol form (`data-test="medical-record-conflict"`, komponen di [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md) §8) dan fokus pindah ke pesan itu. Isian yang sudah diketik tetap ada dan dapat disalin; isian yang tidak disentuh mengikuti isi terbaru yang ikut dimuat, dan "Simpan" tetap ditolak sampai dimuat ulang. "Muat ulang" membuka ulang halaman pada tab yang sama, lalu fokus ke tab aktif. Sesudah "Ajukan perubahan" berhasil, form dipasang ulang sehingga isi dan versinya sama-sama terbaru.

Di bawah isi Pemeriksaan, bila `history` berisi, tampil kartu "Riwayat kunjungan dari dokter lain" (`StaffVisitHistoryList`, `data-test="visit-history"`): tabel kunjungan pasien yang sama dari dokter lain, untuk dokter yang berhak dan untuk Superadmin; bagi Superadmin "dokter lain" berarti selain dokter kunjungan yang dibuka (aturan di [spec.md](spec.md)). Tidak tampil bila kosong.

**Tab Odontogram.** `OdontogramPanel`; susunan dan teksnya milik [../07-odontogram/ui.md](../07-odontogram/ui.md). Domain ini hanya meneruskan `visitId`, `patientName`, `branchTimezone`, odontogram, detail, jenis gigi, dan `canRequestChange`.

**Tab Lampiran** (`VisitFilesPanel`): kartu "Unggah lampiran" (hanya bila `can_manage_files`) lalu kartu "Lampiran kunjungan" berisi daftar lampiran (hanya bila `can_view_files`; bagian 2.2).

**Tab Kontrol** (`VisitFollowUpsPanel`): tombol "Tambah jadwal kontrol" lalu daftar jadwal (bagian 2.3).

**Tab Visibilitas** (`VisibilityPanel`): kartu "Yang terlihat pasien" (bagian 2.4).

### 2.2 Lampiran kunjungan

- **Kartu "Unggah lampiran"** (`MedicalFileUpload`, `data-test="medical-file-upload"`): input berkas ganda (`accept=".jpg,.jpeg,.png,.pdf"`), teks bantu "JPG, JPEG, PNG, atau PDF. Maksimal 10 MB per file. Bisa memilih beberapa file sekaligus.", tombol "Unggah lampiran" (`data-test="medical-file-upload-button"`, memuat spinner selama proses). Galat unggah tampil di `data-test="medical-file-upload-error"`. Batas ukuran dan tipe diatur server; angkanya di [spec.md](spec.md) dan [backend.md](backend.md). Tidak ada aksi hapus; teks penjelas di bawah kartu (`medical-file-upload.tsx`): "Lampiran tidak dapat dihapus. Untuk mengganti, unggah file baru lalu sembunyikan yang lama."
- **Kartu "Lampiran kunjungan"** (`MedicalFileList`, Data Table): kolom Berkas, Status, Diunggah, Aksi. Status berisi "Terlihat pasien" atau "Tersembunyi". Aksi per baris: sakelar "Tampilkan {nama} ke pasien" (hanya bila pengguna boleh mengatur visibilitas) dan tautan "Unduh {nama}" (ke `files.download`).
- Tanpa `can_view_files`: alert info "Anda belum punya izin melihat atau mengelola lampiran medis." sebagai pengganti daftar.
- `can_view_files` tanpa `can_manage_files` (Superadmin): daftar dengan status dan "Unduh", tanpa kartu "Unggah lampiran" dan tanpa sakelar.

### 2.3 Jadwal kontrol kunjungan

- Tombol "Tambah jadwal kontrol" hanya untuk dokter kunjungan (`can_update_follow_ups`). Pengguna lain melihat keterangan "Hanya dokter kunjungan yang dapat menambah atau mengubah".
- Daftar (`StaffFollowUpList`, Data Table): kolom Tanggal kontrol, Status, Saran kontrol, Aksi. Jadwal tanpa tanggal menampilkan "Tanpa tanggal kontrol". Status memakai `FollowUpStatusBadge` (nilai, label, dan tone di [spec.md §6](spec.md#6-istilah--enum)).
- Menu aksi per baris (hanya bila `can_update_follow_ups` dan status masih `scheduled`): "Ubah", "Tandai selesai", "Batalkan jadwal kontrol".
- **Sheet tambah/ubah** (`FollowUpSheet`, judul "Tambah jadwal kontrol {nama}" atau "Ubah jadwal kontrol {nama}"): field "Tanggal kontrol (opsional)" (isian tanggal berkalender `DateField`, [design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §9; "hari ini" mengikuti zona cabang; "Hapus tanggal" mengosongkannya; tanpa batas di browser, tanggal yang sudah lewat ditolak server) dan "Saran kontrol (opsional)", keterangan "Isi tanggal kontrol, saran kontrol, atau keduanya. Tanggal mengikuti waktu setempat cabang ({singkatan zona})." Tombol "Simpan".
- **Versi baris** ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)): sheet ubah dan dialog status memegang versi baris yang disalin saat dibuka; menambah jadwal tidak memakai versi. Penolakan atau jawaban yang belum pasti tampil dengan "Muat ulang" (`data-test="follow-up-status-error"`), dan sheet atau dialog tetap terbuka.
- **Dialog status** (`FollowUpStatusDialog`): "Tandai jadwal kontrol {nama} selesai?" dengan isi "Jadwal yang sudah selesai tidak dapat diubah lagi."; "Batalkan jadwal kontrol {nama}?" dengan isi "Pasien akan menerima notifikasi. Jadwal yang dibatalkan tidak dapat diubah lagi."

### 2.4 Visibilitas

Kartu bertajuk "Yang terlihat pasien" dengan keterangan "Atur bagian catatan medis kunjungan ini yang dapat dilihat {nama} di portal pasien. Catatan internal tidak pernah terlihat pasien." Satu baris per field catatan medis berisi nama field, `VisibilityBadge` ("Terlihat pasien" atau "Tersembunyi"), dan sakelar. Field yang tidak pernah terlihat pasien (catatan internal) ditulis "{label} — tidak pernah terlihat pasien" tanpa sakelar.

- Sakelar tidak optimistis: perubahan dikirim per field (PUT, `preserveScroll`), sakelar menampilkan spinner selama proses dan seluruh sakelar terkunci sampai selesai. Galat server tampil di alert bahaya (`data-test="visibility-error"`).
- Tanpa izin mengatur visibilitas: semua sakelar nonaktif dan alert info (`data-test="visibility-no-permission"`) "Anda belum punya izin mengatur apa yang dilihat pasien." dengan tombol "Minta izin ke dokter" (membuka sheet permintaan delegasi, bagian 2.6).
- Pembaca hanya-baca (`is_read_only_viewer`, Superadmin): tiap baris berisi nama field dan `VisibilityBadge` tanpa sakelar (nama sebagai teks biasa, bukan `label`), dan alert info (`data-test="visibility-no-permission"`) "Hanya dokter kunjungan atau asisten yang diberi izin yang dapat mengatur tampilan ini." tanpa tombol.
- Catatan medis belum ada: alert info (`data-test="visibility-no-record"`) "Catatan medis kunjungan ini belum tersedia. Simpan catatan medis di tab Pemeriksaan terlebih dahulu agar pengaturan tampilan dapat disimpan."

### 2.5 Permintaan perubahan (`staff/change-requests/index`)

- Judul "Permintaan perubahan". Tab status "Menunggu" dan "Selesai" (`aria-label="Status permintaan perubahan"`, `ChangeRequestStatusTabs`), kolom cari "Cari nama pasien, No. RM, atau pengaju".
- Tabel (`ChangeRequestTable`, Data Table): kolom Pasien, Field, Pengaju, Waktu, Status. Klik baris membuka sheet detail.
- **Sheet detail** (`ChangeRequestSheet`): No. RM, Dokter, Cabang, Pengaju, Diajukan, Diputuskan; perbandingan "Sebelum" dan "Sesudah" per field (`ChangeRequestComparison`; di bawah "Tindakan" satu pasang berlabel untuk tiap isian yang diusulkan, "Pilihan tindakan" dengan nama satu per baris atau "—" bila kosong, dan "Catatan tindakan"); "Alasan"; "Catatan penolakan" bila ditolak; tautan "Buka kunjungan". Permintaan berstatus `pending` menampilkan tombol "Setujui" (utama) dan "Tolak" (outline merah).
- **Dialog tolak** (`RejectChangeRequestDialog`): kolom "Catatan penolakan", tombol "Kembali" dan "Tolak".
- Galat 422 saat menyetujui (misalnya `conflict`) tampil sebagai alert bahaya di dalam sheet.

### 2.6 Delegasi (`staff/delegations/index`)

Satu halaman, dua tab bergaris di semua lebar layar, dikendalikan URL: "Delegasi" (tanpa `?tab`) dan "Permintaan" (`?tab=permintaan`). Judul tab memuat penanda perhatian bila ada: pada "Delegasi" angka delegasi "segera berakhir", pada "Permintaan" angka permintaan "menunggu" (pil merah `aria-hidden`; angkanya ada di nama aksesibel tab). Angka tidak ikut hasil pencarian. Pindah tab membawa kata cari, halaman, jumlah baris, dan urutan tiap tab; tiap tab punya cari dan paginasinya sendiri (kunci cari: `delegations_q`, `requests_q`, `my_delegations_q`, `my_requests_q`).

**Dokter** (`DoctorDelegations`):

- Tombol utama "Beri delegasi" (nonaktif dengan keterangan "Belum ada asisten aktif. Undang asisten di…" bila tidak ada asisten aktif; tautan ke halaman asisten milik [../02-access-organization/ui.md](../02-access-organization/ui.md)).
- Tab Delegasi: kolom Asisten, Field, Cabang, Berlaku sampai, Status, Aksi. Aksi "Cabut delegasi" membuka `RevokeDelegationDialog`. Cari "Cari nama asisten atau cabang".
- Tab Permintaan: kolom Asisten, Field, Cabang, Berlaku sampai, Alasan, Status. Klik baris membuka sheet "Permintaan delegasi edit · {cabang}" berisi Cabang, Berlaku sampai, Field, Izin tampilan, Alasan, serta "Setujui" dan "Tolak" (dialog tolak dengan "Catatan penolakan").
- **Sheet "Beri delegasi"** (`GrantDelegationSheet`): pilihan "Asisten dan cabang" (opsi `{nama} · {cabang}`), daftar centang "Field yang boleh diubah", kotak centang "Boleh mengatur apa yang dilihat pasien", "Berlaku sampai" (kelompok isian tanggal berkalender "Berlaku sampai" lalu isian jam "Jam", [design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md) §9; wajib, keterangan "Waktu setempat cabang ({singkatan zona})."), dan keterangan "Asisten dapat mengubah field yang dipilih pada kunjungan Anda di cabang itu sampai waktu berakhir."
- Kosong tab Delegasi: "Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu."

**Asisten** (`AssistantDelegations`):

- Tombol utama "Minta izin edit" (nonaktif dengan keterangan "Belum ada penugasan aktif dengan dokter." bila tidak ada penugasan aktif).
- Tab Delegasi: kolom Dokter, Field, Cabang, Berlaku sampai, Status; cari "Cari nama dokter atau cabang". Kosong: "Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu."
- Tab Permintaan (`MyDelegationRequestList`): kolom Dokter, Field, Cabang, Berlaku sampai, Alasan, Status; baris ditolak menampilkan "Catatan penolakan: {…}". Kosong: "Belum ada permintaan delegasi."
- **Sheet "Minta izin edit"** (`RequestDelegationSheet`): "Dokter dan cabang", "Field yang ingin diubah", "Berlaku sampai" (kelompok tanggal berkalender dan "Jam", sama dengan sheet "Beri delegasi"), "Alasan", tombol "Ajukan permintaan", dan keterangan "Dokter akan meninjau permintaan ini. Bila disetujui, Anda dapat mengubah field yang dipilih pada kunjungan dokter itu di cabang tersebut sampai waktu berakhir."

Pencarian tanpa hasil di semua tab: "Tidak ada delegasi yang cocok. Periksa kata kunci."

Kolom "Berlaku sampai" pada sheet "Beri delegasi" dan "Minta izin edit" menerima paling lama 30 hari dari saat dibuat ([spec.md §4.7](spec.md#47-delegasi-edit-medis)): `ValidUntilField` (`components/delegations/delegation-form-fields.tsx`) menonaktifkan di kalender hari sesudah hari batas dari prop `maxDelegationValidUntil` (batas dari server, dibaca dalam jam setempat cabang terpilih; tanpa pilihan memakai zona klinik; hari batas sendiri tetap bisa dipilih); isian jam tanpa batas di browser. Nilai yang dikirim tetap satu waktu setempat cabang; bila tanggal atau jam kosong, nilai kosong dikirim dan server menolaknya. Isian di atas batas tetap ditolak server dan galatnya tampil di bawah field ("Berlaku sampai paling lama 30 hari dari sekarang."). Teks galat ikut [design/05-ux-writing](../../design/05-ux-writing.md).

### 2.7 Portal pasien

- **Riwayat kunjungan** (`patient/visits/index`): judul "Riwayat kunjungan"; tab `patient-history-tabs` (`<nav aria-label="Riwayat">`) "Kunjungan" dan "Kontrol" yang menaut ke halaman `patient.visits.index` dan `patient.follow-ups.index`; chip "Saring anggota keluarga" hanya bila pasien punya lebih dari satu anggota keluarga; kolom cari "Cari riwayat kunjungan" dengan placeholder "Anggota keluarga, dokter, atau cabang". Tabel: Pasien, Tanggal, Dokter, Cabang, Aksi (tombol "Lihat kunjungan {nama} {tanggal}"). Kosong: "Belum ada riwayat kunjungan." Pencarian tanpa hasil: "Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci."
- **Detail kunjungan** (`patient/visits/show`): judul "Kunjungan {tanggal}"; alert info "Untuk informasi medis lengkap, silakan minta ke petugas klinik."; bagian field catatan medis yang terlihat pasien (`PatientVisitFields`, hanya field berstatus terlihat; bagian Tindakan memuat nama pilihan satu per baris lalu catatannya); bagian "Lampiran" dengan "{n} lampiran" dan daftar lampiran yang terlihat (`PatientVisitFileList`); bagian "Jadwal kontrol" (kosong: "Belum ada jadwal kontrol untuk kunjungan ini."); bagian "Odontogram" hanya-baca dengan "Jenis gigi" (`PatientVisitOdontogram`, isi milik [../07-odontogram/ui.md](../07-odontogram/ui.md)).
- **Jadwal kontrol** (`patient/follow-ups/index`): judul "Jadwal kontrol"; tombol "Daftar ke dokter"; kolom cari "Cari jadwal kontrol"; tabel Pasien, Kontrol, Dokter, Cabang, Saran kontrol, Status. Jadwal tanpa tanggal ditulis "Tanggal kontrol belum ditentukan"; tombol baris "Kontrol {tanggal}". Kosong: "Belum ada jadwal kontrol." Pencarian tanpa hasil: "Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci."
- **Beranda pasien**: kartu "Kontrol berikutnya" (`NextFollowUpCard`) dengan tautan "Lihat jadwal kontrol"; kosong: "Belum ada jadwal kontrol berikutnya."

### 2.8 Tab klinis di profil pasien petugas

`PatientTabs` (`<nav aria-label="Bagian pasien">`) memiliki tab Ringkasan, Kunjungan, Lampiran, Kontrol. Tab Kunjungan, Lampiran, dan Kontrol hanya ada bila `can_view_clinical`. Kunci query `tab` bernilai `summary`, `visits`, `files`, `follow-ups`. Tab Kunjungan: tabel kunjungan pasien dengan tautan "Lihat kunjungan" (nama aksesibel "Kunjungan {tanggal} · {dokter}") ke `staff.visits.show`. Isi tab dirakit `components/patients/patient-tab-content.tsx`: tab Kunjungan memakai `StaffVisitHistoryTable`, tab Lampiran memakai `PatientMedicalFileTable`, tab Kontrol memakai `StaffPatientFollowUpTable`. Ketiganya Data Table hanya-baca dengan kolom cari `q` dan paginasi, tanpa aksi tulis. Superadmin melihat ketiga tab klinis; isi tab Lampiran mengikuti `can_view_files`. Kartu "Kunjungan terakhir" di tab Ringkasan (`components/patients/patient-summary.tsx`) milik [01-auth-account](../01-auth-account/ui.md); datanya (`summary.recent_visits`) dari lingkup baca klinis, lihat [backend.md](backend.md).

## 3. Komponen domain

| Komponen | Berkas | Dipakai di |
|---|---|---|
| `VisitDetailHeader` | `components/visits/visit-detail-header.tsx` | Kunjungan petugas |
| `MedicalRecordForm`, `MedicalRecordCard` | `components/visits/` | Tab Pemeriksaan |
| `MedicalRecordReadonly` | `components/visits/medical-record-readonly.tsx` | Tab Pemeriksaan (tanpa hak ubah) |
| `TreatmentInputs` | `components/visits/treatment-inputs.tsx` | Kartu Tindakan yang dapat diubah |
| `TreatmentChoicesField` | `components/treatment-choices-field.tsx` | Isian "Pilihan tindakan" di halaman kunjungan dan wizard kalender |
| `TreatmentSummary` | `components/treatment-summary.tsx` | Bagian Tindakan hanya-baca: kartu kunjungan petugas, detail kunjungan pasien, dan riwayat kunjungan di kalender |
| `RequestChangeDialog` | `components/visits/request-change-dialog.tsx` | Form Pemeriksaan dan odontogram |
| `ChangeRequestAlerts` | `components/visits/change-request-alerts.tsx` | Atas isi tab |
| `VisibilityPanel`, `VisibilityBadge` | `components/visits/` | Tab Visibilitas, lampiran |
| `VisitFilesPanel`, `MedicalFileUpload`, `MedicalFileList` | `components/medical-files/` | Tab Lampiran |
| `PatientMedicalFileTable` | `components/medical-files/patient-medical-file-table.tsx` | Profil pasien petugas |
| `VisitFollowUpsPanel`, `StaffFollowUpList`, `FollowUpSheet`, `FollowUpStatusDialog`, `FollowUpStatusBadge` | `components/follow-ups/` | Tab Kontrol |
| `PatientFollowUpList`, `PatientFollowUpTable`, `NextFollowUpCard` | `components/follow-ups/` | Portal pasien |
| `StaffPatientFollowUpTable` | `components/follow-ups/staff-patient-follow-up-table.tsx` | Profil pasien petugas |
| `PatientTabContent` | `components/patients/patient-tab-content.tsx` | Tab klinis profil pasien petugas |
| `ChangeRequestTable`, `ChangeRequestSheet`, `ChangeRequestComparison`, `ChangeRequestStatusTabs`, `RejectChangeRequestDialog` | `components/change-requests/` | Permintaan perubahan |
| `DelegationsLayout`, `DoctorDelegations`, `AssistantDelegations`, `DelegationTable`, `DelegationRequestTable`, `AssistantDelegationTable`, `MyDelegationRequestList`, `GrantDelegationSheet`, `RequestDelegationSheet`, `DelegationRequestSheet`, `RevokeDelegationDialog`, `RejectDelegationRequestDialog` | `components/delegations/` | Delegasi |
| `PatientHistoryTabs`, `FamilyMemberChips`, `PatientVisitTable`, `PatientVisitFields`, `PatientVisitFileList`, `PatientVisitFollowUps`, `PatientVisitOdontogram`, `StaffVisitHistoryList`, `StaffVisitHistoryTable` | `components/visits-history/` | Portal pasien, riwayat dokter lain |

Aturan pemakaian:

- **Data Table.** Semua daftar di atas memakai Data Table bersama (`useDataTable` dan `DataTable`) dengan paginasi, kolom cari, dan pilihan "Baris per halaman" menurut [design/04-components](../../design/04-components/README.md). Nilai paginasi di luar pilihan jatuh ke bawaan (aturan di [backend.md](backend.md)).
- **Sheet form.** Semua sheet tambah/ubah (jadwal kontrol, beri delegasi, minta izin edit, permintaan delegasi, detail permintaan perubahan) memakai `FormSheet`: dari kanan lebar 440px mulai 768px, penuh layar dari bawah di ponsel; judul 20px/600; isi bergulir dan footer tombol menempel di bawah (`SheetActions`; utama di atas dan penuh lebar di ponsel, rata kanan di desktop). Sheet dibuka lewat state, maka fokus dikembalikan ke tombol pemicu (`data-test`) saat sheet ditutup (`focusTrigger`). Setelah submit gagal, fokus pindah ke field galat pertama (`id` field sama dengan kunci galat).
- **Fokus setelah aksi.** Pada halaman delegasi, bila pemicu hilang setelah baris berubah atau permintaan diputuskan, fokus jatuh ke elemen `data-test` berikutnya yang masih ada, lalu ke pemicu tab.
- **Kunci `tab`.** Pada kunjungan petugas dan profil pasien, `tab` ada di query URL. Aksi yang memuat ulang halaman (simpan, unggah, ubah visibilitas, aksi kontrol) mempertahankan `tab` sehingga pengguna tetap di tab yang sama. Pada halaman delegasi, `tab` hanya ada untuk "Permintaan"; aksi di satu tab tidak boleh memindahkan pengguna ke tab lain.
- **Waktu.** Semua tanggal dan jam yang terkait kunjungan ditampilkan menurut zona waktu cabang kunjungan (`branchTimezone`) dengan singkatan zona; format tanggal mengikuti [design/05-ux-writing](../../design/05-ux-writing.md).
- **Nama aksesibel.** Tombol ikon dan tombol baris memuat nama sasaran (contoh "Unduh {nama}", "Lihat kunjungan {nama} {tanggal}"). Pil perhatian tab tidak dibaca ulang (`aria-hidden`).

## 4. Teks UI khusus domain

Teks umum (tombol "Simpan", "Batal", "Kembali", label kolom bersama) ada di [design/05-ux-writing](../../design/05-ux-writing.md). Teks khusus domain tertulis pada bagian 2 dan dirangkum di bawah. Pesan galat validasi dan otorisasi berasal dari `lang/id/{medical-records,medical-files,follow-ups,delegations}.php` dan dicantumkan per aturan di [backend.md](backend.md) bagian 7.

| Konteks | Teks |
|---|---|
| Tab kunjungan | Pemeriksaan · Odontogram · Lampiran · Kontrol · Visibilitas |
| Nama bagian navigasi | "Bagian kunjungan", "Bagian pasien", "Riwayat", "Status permintaan perubahan" |
| Info asisten tanpa hak simpan | Perubahan perlu persetujuan dokter. |
| Konflik permintaan | Judul "Permintaan perubahan konflik"; isi "Permintaan perubahan catatan medis untuk {nama} mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru." |
| Tanpa perubahan | Tidak ada perubahan catatan medis yang diajukan. |
| Isian Tindakan | Pilihan tindakan · Catatan tindakan · "Pilih tindakan" · "Cari tindakan" · "Tindakan tidak ditemukan. Tulis di Catatan tindakan." |
| Visibilitas field | Terlihat pasien · Tersembunyi · {label} — tidak pernah terlihat pasien |
| Tanpa izin lampiran | Anda belum punya izin melihat atau mengelola lampiran medis. |
| Tanpa lampiran | Belum ada lampiran untuk kunjungan ini. |
| Tanpa kontrol | Belum ada jadwal kontrol untuk kunjungan ini. |
| Batas kontrol dokter | Hanya dokter kunjungan yang dapat menambah atau mengubah |
| Info medis lengkap (pasien) | Untuk informasi medis lengkap, silakan minta ke petugas klinik. |
| Tanpa izin visibilitas | Anda belum punya izin mengatur apa yang dilihat |
| Simpanan klinis ditolak atau belum pasti ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) | Teks tolakan dari server ([design/05-ux-writing-galat.md](../../design/05-ux-writing-galat.md) §10) · "Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya." · tombol "Muat ulang" |
| Permintaan izin edit ganda ([spec.md §4.8](spec.md#48-permintaan-delegasi-asisten)) | Permintaan Anda masih menunggu jawaban dokter. |
| Masa berlaku izin edit lebih dari 30 hari ([spec.md §4.7](spec.md#47-delegasi-edit-medis)) | Berlaku sampai paling lama 30 hari dari sekarang. |
| Tanpa catatan untuk visibilitas | Catatan medis kunjungan ini belum tersedia. Simpan catatan medis di tab Pemeriksaan terlebih dahulu agar pengaturan tampilan dapat disimpan. |

## 5. Keadaan memuat, kosong, dan galat

| Keadaan | Perilaku |
|---|---|
| Memuat | Halaman diisi lewat Inertia sehingga tidak ada skeleton halaman. Aksi yang sedang berjalan ditandai spinner di tombolnya (simpan, unggah, sakelar visibilitas) dan tombol/sakelar terkait nonaktif selama proses. Pindah tab delegasi bersifat optimistis: tab terpilih berpindah seketika dan dilepas saat kunjungan selesai. |
| Kosong | Tiap daftar punya teks kosong sendiri (bagian 2): satu teks untuk "belum ada data" dan satu untuk "pencarian tanpa hasil" yang mengajak memeriksa kata kunci. Permintaan perubahan juga membedakan tab Menunggu ("Tidak ada permintaan perubahan yang menunggu persetujuan.") dan Selesai ("Belum ada permintaan perubahan yang selesai."); pencarian tanpa hasil: "Tidak ada permintaan perubahan yang cocok. Periksa kata kunci." |
| Galat validasi (422) | Pesan di bawah field terkait (`aria-invalid` dan `aria-describedby`), fokus ke field galat pertama. Galat yang tidak terikat field tampil sebagai alert bahaya di atas aksi (sheet, panel visibilitas, kartu unggah). |
| Tanpa izin (403) | Halaman galat 403 bersama. Elemen yang tidak boleh dipakai pengguna tidak ditampilkan atau ditampilkan nonaktif dengan penjelasan (contoh "Hanya dokter kunjungan yang dapat menambah atau mengubah"); gerbang yang sebenarnya ada di server ([backend.md](backend.md) bagian 4). |
| Di luar lingkup (404) | Halaman galat 404 bersama; keberadaan data tidak dibocorkan. |
| Berhasil | Toast dari flash server; teksnya milik [backend.md](backend.md) bagian 7. |

## 6. Responsif

Dicek pada lebar 390, 768, dan 1440px.

| Lebar | Perilaku |
|---|---|
| 390px (ponsel) | h1 di top bar; tombol "Cetak PDF" dan tombol footer sheet penuh lebar dan bertumpuk; tab pill kunjungan bergulir mendatar dengan tinggi sentuh 44px (`h-11`); sheet penuh layar dari bawah; tabel berada di kontainer gulir mendatar (`overflow-x-auto`); dua tab bergaris delegasi tetap tampil dengan penanda perhatian; chip anggota keluarga bergulir. |
| 768px (tablet) | Tinggi kontrol 40px (`md:h-10`); sheet dari kanan lebar 440px; tombol footer sheet rata kanan; toolbar tabel (Baris per halaman dan Cari) satu baris. |
| 1440px (desktop) | h1 di dalam halaman (mulai 1024px); header kunjungan satu baris dengan tombol "Cetak PDF" di kanan; isi tab dalam lebar konten maksimum layout aplikasi. |

Kontras dan fokus keyboard mengikuti [design/04-components](../../design/04-components/README.md): cincin fokus 2px `--ring` berjarak 2px pada tab pill dan semua kontrol; urutan tab keyboard mengikuti urutan visual.

## 7. Bank tindakan (`admin/treatments`)

Halaman pengelolaan daftar tindakan. Aturan hak dan nama ada di [spec-bank-tindakan.md](spec-bank-tindakan.md); route dan props di [backend.md §9](backend.md#9-bank-tindakan). Item menunya ada di [design/03-layout-navigation-sidebar.md](../../design/03-layout-navigation-sidebar.md) §2.1.

### 7.1 Susunan

Dari atas ke bawah:

1. **Header:** h1 "Bank tindakan" (mulai 1024px) dan tombol utama "Tambah tindakan" di kanan (ikon `Plus`; penuh lebar dan 44px di ponsel, 40px mulai 768px). Tombol hanya ada bila pengguna boleh menambah (`can_create`).
2. **Kalimat penjelas** (teks abu, selebar bacaan), menurut role pengguna. Akun dengan role Superadmin dan Admin memakai kalimat Superadmin.
3. **Saringan "Cabang"** (hanya Superadmin): "Semua cabang" atau satu cabang, ditulis ke URL sebagai `branch_id`, dengan tombol "Reset" bila tersaring. Memilih cabang menampilkan semua tindakan yang berlaku di sana: tindakan semua cabang ditambah tindakan cabang itu. Galat `branch_id` dari server tampil di bawah pilihan.
4. **Tabel** (Data Table tanpa cari, urut, paginasi, dan pilih baris).

Sesudah menambah atau mengubah, halaman kembali ke daftar tanpa saringan.

Di ponsel, bila paling sedikit satu baris di daftar bisa diubah, kolom tombol berlebar tetap di semua baris sehingga badge status lurus; bila tidak ada, kolom itu tidak memakan ruang.

### 7.2 Kolom

| Kolom | Isi | Ponsel |
|---|---|---|
| Nama | nama tindakan; nama panjang membungkus | baris 1 kiri |
| Asal | "Bawaan", "Tambahan Superadmin", atau "Tambahan cabang" (teks abu, bukan badge) | baris 2 |
| Berlaku di | "Semua cabang" atau nama cabang | baris 3, didahului "Berlaku di:" |
| Status | badge success "Aktif" atau neutral "Nonaktif" | baris 1 kanan |
| Aksi (judul hanya untuk pembaca layar) | tombol "Ubah" bernama "Ubah {nama}" (44px di ponsel, 32px mulai 768px); tidak ada bila baris tidak boleh diubah | kolom kanan, tiga baris |

### 7.3 Panel

`FormSheet` dengan tombol "Simpan" dan "Kembali". Setelah ditutup, fokus kembali ke tombol pembukanya. Setelah simpan gagal, fokus pindah ke isian galat pertama.

| Keadaan panel | Isian |
|---|---|
| Tambah tindakan | "Nama tindakan" (paling panjang 100 karakter). "Cabang" hanya bila pengguna memegang lebih dari satu cabang aktif: tanpa pilihan awal, placeholder "Pilih cabang". Dengan satu cabang, server memakainya tanpa isian. Superadmin tidak memilih cabang. Tindakan baru selalu aktif, jadi tidak ada kotak centang. |
| Ubah tindakan {nama} | "Nama tindakan" dan kotak centang "Tindakan aktif" |
| Ubah tindakan bawaan | "Nama tindakan" hanya-baca dengan bantuan "Nama tindakan bawaan tidak bisa diganti." (nilainya tidak dikirim) dan kotak centang "Tindakan aktif" |

Menonaktifkan tidak memakai dialog konfirmasi. Tidak ada aksi hapus. Galat nama bentrok tampil di bawah "Nama tindakan"; saat mengaktifkan kembali nama yang sudah dipakai, galatnya tampil di bawah kotak centang.

### 7.4 Teks

| Tempat | Teks |
|---|---|
| Judul halaman, judul tab, menu | Bank tindakan |
| Penjelas, Superadmin | Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan berlaku di semua cabang. |
| Penjelas, Admin cabang | Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan hanya berlaku di cabang Anda. |
| Tombol dan judul panel tambah | Tambah tindakan |
| Judul panel ubah | Ubah tindakan {nama} |
| Label isian | Nama tindakan; Cabang; Tindakan aktif |
| Placeholder cabang | Pilih cabang |
| Bantuan status | Tindakan nonaktif tidak bisa dipilih lagi, tetapi tetap tampil di rekam medis yang sudah memakainya. |
| Bantuan nama bawaan | Nama tindakan bawaan tidak bisa diganti. |
| Daftar kosong | Belum ada tindakan. Tambah tindakan agar dokter bisa memilihnya. |
| Tombol panel | Simpan; Kembali |

Pesan galat dan toast datang dari server ([backend.md §9](backend.md#9-bank-tindakan)).

### 7.5 Keadaan

- **Memuat:** daftar datang bersama halaman; tombol "Simpan" menunjukkan proses saat menyimpan.
- **Kosong:** tabel dan judul kolom tetap tampil dengan satu baris berisi teks daftar kosong.
- **Galat validasi:** di bawah isian terkait (`aria-invalid` dan `aria-describedby`).
- **Tanpa izin:** halaman galat 403 bersama.

### 7.6 Responsif

Dicek pada 390, 768, dan 1440px: tanpa gulir mendatar halaman. Di ponsel tabel menjadi daftar tiga baris, tombol utama penuh lebar, dan panel penuh layar dari bawah; mulai 768px panel dari kanan.

