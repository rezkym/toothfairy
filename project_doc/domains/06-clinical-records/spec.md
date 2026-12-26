# 06 Rekam medis — spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa saja yang dicatat dan dikerjakan pada kunjungan pasien (catatan medis, visibilitas, permintaan perubahan, delegasi edit, kontrol, lampiran, riwayat, PDF, No. RM), siapa boleh melakukannya, dan alasannya. |
| Sumber kebenaran | `app/Policies/VisitPolicy.php`, `app/Actions/MedicalRecords/`, `app/Actions/MedicalFiles/`, `app/Actions/Assistants/` (aksi delegasi edit), `app/Enums/MedicalRecordField.php`, `lang/id/medical-records.php`, `lang/id/medical-files.php`, `lang/id/follow-ups.php`, `lang/id/delegations.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [spec-bank-tindakan.md](spec-bank-tindakan.md) · [../07-odontogram/spec.md](../07-odontogram/spec.md) · [../02-access-organization/spec.md](../02-access-organization/spec.md) · [../05-queue/spec.md](../05-queue/spec.md) · [../09-notifications/spec.md](../09-notifications/spec.md) · [../../04-security-privacy.md](../../04-security-privacy.md) |

Bank tindakan (daftar nama tindakan yang dikelola klinik, hak, aturan nama, dan data bawaannya) ada di [spec-bank-tindakan.md](spec-bank-tindakan.md).

## 1. Batas domain

Termasuk:

- Kunjungan (`visits`) dan Nomor Rekam Medis (No. RM).
- Catatan medis (`medical_records`), versinya, dan visibilitas per bagian ke pasien.
- Permintaan perubahan catatan medis oleh asisten dan keputusan dokter.
- Delegasi edit medis dan permintaan delegasi dari asisten.
- Kontrol/tindak lanjut (`follow_ups`).
- Lampiran medis (unggah, unduh, visibilitas per berkas).
- Riwayat kunjungan: portal pasien, tab Kunjungan di profil pasien petugas, kartu riwayat dokter lain di halaman kunjungan.
- PDF ringkasan kunjungan.

Tidak termasuk (ditautkan, tidak disalin):

| Hal | Pemilik |
|---|---|
| Odontogram, data periodontal, jenis gigi (dentition), katalog kondisi gigi | [07-odontogram](../07-odontogram/spec.md) |
| Pembuatan kunjungan saat pasien dipanggil dan `finished_at` saat selesai | [05-queue](../05-queue/spec.md) |
| Identitas dan daftar pasien, akun keluarga, privasi identitas | [01-auth-account](../01-auth-account/spec.md) |
| Role, permission, undangan dan penugasan asisten, pencabutan penugasan | [02-access-organization](../02-access-organization/spec.md) |
| Isi dan penerima notifikasi, lonceng | [09-notifications](../09-notifications/spec.md) |
| Halaman audit log dan pembersihannya | [10-reports-audit](../10-reports-audit/spec.md) |
| Aturan masa simpan per kelompok audit, aturan umum 403/404, aturan berkas privat | [04-security-privacy](../../04-security-privacy.md) |
| Aturan `number_sequences` dan transaksi penomoran lintas domain | [03-data-model](../../03-data-model.md#5-transaksi--locking) |
| Prosedur cadangan lampiran saat produksi | [07-environments](../../07-environments.md) (bagian Produksi) |

## 2. Peran yang terlibat

Definisi role dan permission ada di [02 spec §6](../02-access-organization/spec.md). Ringkasan hak di domain ini:

| Aksi | Dokter pemilik kunjungan | Dokter lain yang pernah menangani pasien | Asisten (penugasan aktif di dokter+cabang kunjungan) | Admin | Superadmin (semua cabang) | Pasien (akun pemilik) |
|---|---|---|---|---|---|---|
| Membuka halaman kunjungan | ya | ya, hanya baca; catatan internal disembunyikan; pembukaan dicatat | ya, hanya baca; catatan internal terbaca | tidak (403) | ya, hanya baca; catatan internal terbaca; pembukaan dicatat | tidak (halaman petugas) |
| Simpan catatan medis langsung | ya (`medical-records.edit`) | tidak (404) | hanya bagian yang tercakup delegasi berlaku | tidak (403) | tidak (403) | tidak |
| Ajukan permintaan perubahan | tidak | tidak | ya (`medical-records.request-change`) | tidak | tidak | tidak |
| Setujui/tolak permintaan perubahan | ya | tidak | tidak | tidak | tidak (daftar permintaan hanya dibaca) | tidak |
| Atur visibilitas catatan | ya | tidak | hanya dengan delegasi `can_manage_visibility` | tidak | tidak | tidak |
| Beri/cabut delegasi, putuskan permintaan delegasi | ya (`assistants.manage`) | tidak | tidak | tidak | tidak | tidak |
| Ajukan permintaan delegasi | tidak | tidak | ya | tidak | tidak | tidak |
| Buat/ubah tindak lanjut | ya | tidak | tidak (tidak ada delegasi tindak lanjut) | tidak | tidak | tidak |
| Unggah, unduh, atur visibilitas lampiran | ya (`medical-files.manage`) | tidak (lampiran dokter lain belum dibuka) | ya (`medical-files.manage`) | tidak | hanya lihat daftar dan unduh | unduh hanya lampiran yang ditandai terlihat |
| Cetak PDF ringkasan | ya | ya (dicatat sebagai pembacaan lintas dokter) | ya | tidak | ya (dicatat sebagai cetak) | tidak |
| Lihat riwayat kunjungan dan kontrol sendiri | tidak berlaku | tidak berlaku | tidak berlaku | tidak berlaku | tidak berlaku | ya (`appointments.book-own`) |

Catatan hak:

- Admin tidak punya akses rekam medis dan tidak memegang permission `medical-records.*`.
- Superadmin membaca semua data medis di semua cabang dan tidak dapat mengubahnya. Aturannya satu tempat: `User::readsAllClinicalRecords` (role `superadmin` **dan** permission `medical-records.view`); tanpa permission itu 403. Role `superadmin` tidak memegang `medical-records.edit`, `medical-records.request-change`, atau `medical-files.manage`, dan semua aksi tulis menolaknya dengan 403 walau permission diberikan manual, juga bila akunnya sekaligus dokter atau asisten. Setiap pembukaan dicatat (§4.14).
- Izin klinis hanya berasal dari role (dokter/asisten); izin `medical-*` tidak dapat diberikan per akun. Model hak akses umum: [02 spec §4.1](../02-access-organization/spec.md#41-model-hak-akses). Daftar permission dan pemegangnya (`medical-records.view`: asisten, dokter, superadmin; `medical-records.edit`: dokter; `medical-records.request-change`: asisten; `medical-files.manage`: asisten, dokter; `assistants.manage`: dokter) ada di `database/seeders/RoleAndPermissionSeeder.php`.
- Akun yang berperan dokter sekaligus asisten: lihat §4.4.

## 3. Kebutuhan

Kolom "Diuji di" menautkan ke [tests.md §1](tests.md#1-tc-prd--berkas-test), yang memuat berkas test per ID, dan [tests.md §2](tests.md#2-test-wajib-keamanantampilan).

| ID | Kebutuhan | Diuji di |
|---|---|---|
| AUTH-17 | Setiap profil pasien memperoleh No. RM otomatis: unik, tidak berubah, terbentuk untuk pasien online maupun offline (walk-in). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-01 | Setiap kunjungan dapat memiliki satu catatan medis, tertaut ke kunjungan, pasien, dokter, cabang, dan waktu. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-02 | Form menyediakan delapan field teks (§6); semua boleh kosong. Tanggal dan saran kontrol dicatat di tindak lanjut (MED-07), bukan di catatan medis. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-03 | Dokter pemilik mengedit langsung; versi naik satu per perubahan nyata dan perubahan diaudit. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-04 | Asisten tanpa delegasi mengajukan permintaan perubahan (status `pending`); catatan aktif tidak berubah. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-05 | Dokter menyetujui atau menolak permintaan; persetujuan menerapkan perubahan sekali, penolakan menjaga catatan aktif. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-06 | Asisten dengan delegasi berlaku hanya dapat mengubah field yang didelegasikan; field lain ditolak; setiap perubahan diaudit. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-07 | Kontrol lanjutan (tanggal dan/atau saran) dicatat dokter dan tampil di akun pasien. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-08 | Visibilitas bagian catatan ke pasien diatur dokter, atau asisten dengan izin tampilan; portal hanya menampilkan bagian yang terlihat. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-09 | Catatan internal dipisah dari ringkasan pasien dan tidak pernah dikirim ke respons pasien. | [tests.md §2](tests.md#2-test-wajib-keamanantampilan) |
| MED-10 | Tindak lanjut dapat diperbarui dokter pemilik; riwayat versi (nilai lama/baru, pengubah, waktu) ada di audit. Delegasi tindak lanjut belum ada. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-11 | Riwayat kunjungan per pasien: pemilik akun hanya pasien akunnya; dokter dapat membaca riwayat lintas dokter (ACCESS-12); asisten hanya pasien dalam lingkupnya. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| MED-12 | Portal pasien menampilkan arahan meminta informasi medis lengkap ke petugas klinik. Prosedur formal hak pasien atas salinan rekam medis belum diputuskan ([OQ-10](../../09-open-items.md#oq-10)). | [tests.md §2](tests.md#2-test-wajib-keamanantampilan) |
| FILE-01 | Unggah JPG, JPEG, PNG, PDF, maksimal 10 MB per file; tipe lain ditolak server dengan pesan jelas. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-02 | Satu kunjungan dapat memiliki banyak lampiran; unggah tidak wajib; unggah berikutnya menambah. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-03 | Dokter dan asisten berizin (`medical-files.manage`) dapat mengunggah. Tanpa izin atau peran: 403. Kunjungan di luar lingkup: 404. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-04 | Berkas privat, tidak dapat dibaca dari URL publik; setiap permintaan lewat otorisasi. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-05 | Visibilitas ke pasien diatur per berkas; berkas tersembunyi tidak muncul dan tidak dapat diunduh pasien. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-06 | Metadata berkas mencatat pengunggah, kunjungan, nama, ukuran, MIME, dan waktu. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-07 | Lampiran tidak dihapus; penggantian = unggah berkas baru lalu sembunyikan yang lama; unggah, unduh, dan perubahan visibilitas diaudit. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| FILE-08 | Berkas berbahaya tidak dieksekusi server: tipe dinilai dari isi file, bukan ekstensi; nama di disk acak. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-10 | Dokter mendelegasikan aksi edit medis secara terbatas ke asisten terkait; hanya berlaku untuk field, waktu, dokter, dan cabang yang ditentukan. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ACCESS-12 | Dokter membaca riwayat kunjungan dan catatan medis pasien yang ditangani dokter lain; tidak dapat mengedit; akses tercatat. | [tests.md §1](tests.md#1-tc-prd--berkas-test) |
| ODONTO-09 | Ringkasan kunjungan dapat dicetak sebagai PDF internal beserta odontogram kunjungan itu (isi odontogram didefinisikan di [07](../07-odontogram/spec.md)). | [tests.md §1](tests.md#1-tc-prd--berkas-test) |

## 4. Aturan bisnis

### 4.1 Kunjungan

- Satu pendaftaran (`appointment`) menghasilkan paling banyak satu kunjungan (`visits.appointment_id` unik). Kunjungan dibuat saat pasien mulai dilayani dan `finished_at` diisi (UTC) saat pelayanan selesai; kedua langkah milik [05-queue](../05-queue/spec.md).
- Kunjungan mencatat pasien, dokter, cabang, `started_at`, dan `finished_at`. Waktu disimpan UTC dan ditampilkan di zona cabang kunjungan.
- Kepemilikan kunjungan oleh dokter tetap berlaku setelah kunjungan selesai dan setelah praktik atau dokter dinonaktifkan: dokter pemilik tetap dapat mengubah catatan, memutuskan permintaan perubahan, dan mengurus tindak lanjut kunjungan itu.

### 4.2 Hak membuka kunjungan (halaman petugas)

`VisitPolicy::view` memutuskan:

1. Dokter pemilik kunjungan: diizinkan.
2. Dokter lain: diizinkan hanya bila ia punya paling sedikit satu kunjungan dengan pasien yang sama (tanpa batas cabang, tanggal, atau status kunjungan). Selain itu 404.
3. Asisten: diizinkan bila penugasan aktif pada pasangan dokter+cabang kunjungan dan praktik aktif, yaitu pasangan, dokter, dan cabang aktif (`canOperatePractice`, lihat [02](../02-access-organization/spec.md)). Selain itu 404.
4. Superadmin: diizinkan untuk semua kunjungan, hanya baca. Role lain: 403.
5. Syarat tambahan: permission `medical-records.view`.
6. Akun dokter sekaligus asisten: pada kunjungan miliknya berlaku butir 1; pada kunjungan di praktik tempat ia punya penugasan asisten aktif dan praktik aktif berlaku butir 3 (dibaca sebagai asisten, tidak dicatat sebagai pembacaan lintas dokter, tanpa kartu riwayat dokter lain); di luar keduanya berlaku butir 2. Aturan lengkap: §4.4.

Pembacaan lintas dokter:

- Dokter yang membuka kunjungan milik dokter lain tidak melihat catatan internal (`internal_note` bernilai `null`, kuncinya tetap ada). Asisten dalam lingkup tetap membaca catatan internal.
- Setiap pembukaan data dokter lain dicatat satu baris audit `view_cross_doctor_history` sebelum halaman dirender atau jawaban dikirim, juga untuk riwayat satu gigi ([07](../07-odontogram/spec.md) §4.12). Pencatatan gagal berarti permintaan gagal. Tidak ada deduplikasi. Asisten tidak dicatat.
- Lampiran dan kontrol dokter lain tidak dibuka lewat hak lintas dokter (lihat §4.10 dan §4.9).
- Halaman kunjungan dokter memuat kartu "Riwayat kunjungan dari dokter lain": kunjungan lain pasien itu oleh dokter selain pembaca. Asisten tidak menerimanya.

Pembacaan Superadmin:

- Catatan internal terbaca, dan kondisi gigi terakhir memuat semua dokter dan cabang ([07](../07-odontogram/spec.md)).
- Kartu "Riwayat kunjungan dari dokter lain" berisi kunjungan lain pasien itu yang dokternya bukan dokter kunjungan yang sedang dibuka.
- Daftar lampiran terkirim dan dapat diunduh (`can_view_files`); `can_manage_files` salah, dan tidak ada tautan permintaan izin ke dokter.
- Pembukaan dicatat `view_medical_records`, bukan `view_cross_doctor_history`, juga bila akunnya sekaligus dokter.

### 4.3 Catatan medis

- Satu kunjungan memiliki paling banyak satu catatan (`medical_records.visit_id` unik) dengan delapan field teks (§6) dan `version`.
- Bagian Tindakan terdiri atas pilihan dari [bank tindakan](spec-bank-tindakan.md) (boleh kosong, tanpa batas jumlah) dan teks `treatment` sebagai rinciannya. Simpan yang tidak membawa pilihan tidak mengubahnya; daftar kosong melepas semua. Yang boleh ditambahkan hanya tindakan aktif yang berlaku di semua cabang atau di cabang kunjungan; yang sudah terpilih tetap boleh disimpan walau kemudian nonaktif.
- Tiap pilihan menyimpan salinan nama saat dipilih, sehingga mengganti nama di bank tidak mengubah catatan lama. Pilihan yang dilepas ditandai, tidak dihapus.
- Daftar tindakan untuk dipilih hanya diberikan kepada akun yang boleh mengisi catatan atau mengajukan perubahannya; pembaca lain melihat pilihan yang sudah tersimpan.
- Setiap field menerima teks atau `null`; tidak ada batas panjang bisnis; teks kosong atau `null` membersihkan field. Key lain dalam permintaan (identitas, `version`, odontogram, kontrol) diabaikan, kecuali `base_version` yang wajib untuk cek versi ([§4.18](#418-cek-versi-pada-simpanan-klinis)).
- Simpan pertama membuat catatan `version = 1` walau semua field kosong, dan diaudit. Setiap perubahan nyata sesudahnya menaikkan versi satu, termasuk bila hanya pilihan tindakan yang berubah (himpunan yang sama dengan urutan berbeda bukan perubahan). Nilai yang sama atau kiriman tanpa field catatan maupun pilihan sukses tanpa menulis, tanpa naik versi, tanpa audit, bila versinya cocok.
- Simpan bersifat atomik: setiap aksi yang mengubah catatan mengunci kunjungan lebih dulu. Simpan langsung lalu memeriksa ulang izin dan membaca catatan tanpa kunci baris; ajukan, setujui, tolak, dan atur visibilitas mengunci kunjungan lalu catatan. Urutan kunci lengkap: [data.md §3](data.md#3-transaksi--locking).
- Audit `medical-records` / `save_medical_record` memuat nilai lama dan baru hanya untuk field yang berubah (pilihan tindakan sebagai `treatment_choices`), `version`, dan `method` (`direct`, `delegation`, atau `approval`). Jalur delegasi menambah `delegation_ids` dan `giver_user_id`; jalur persetujuan menambah `change_request_id`.

### 4.4 Siapa boleh menyimpan langsung

- Dokter pemilik kunjungan dengan `medical-records.edit`. Dokter lain mendapat 404.
- Asisten dalam lingkup dengan `medical-records.view` dan minimal satu delegasi berlaku yang memuat salah satu field catatan. Hanya field yang nilainya benar-benar berbeda dari database yang harus tercakup (gabungan semua delegasi berlaku untuk asisten, dokter, dan cabang itu). Pada catatan baru, field kosong bukan perubahan. Perubahan pilihan tindakan adalah perubahan field `treatment`. Bila ada field berubah di luar delegasi, seluruh simpan ditolak (422, `field_not_delegated`).
- `internal_note` tidak pernah dapat didelegasikan.
- Superadmin: 403.

Akun dokter sekaligus asisten:

- Aturan yang diputuskan: akun itu boleh menyunting rekam medis pasien dokter lain melalui izin edit yang diberikan dokter itu kepada akun tersebut sebagai asisten. Catatan riwayat (audit) menulis jalur yang benar, yaitu jalur asisten (`method: delegation`).
- Peran akun untuk satu kunjungan ditentukan berurutan:
  1. Kunjungan miliknya sendiri (akun adalah dokter kunjungan itu): aturan dokter pemilik (simpan langsung `method: direct`, catatan internal, tindak lanjut, keputusan permintaan perubahan). Akun itu tidak mengajukan permintaan perubahan atas kunjungannya sendiri (403).
  2. Kunjungan di praktik (dokter + cabang) tempat akun punya penugasan asisten aktif dan praktik aktif (`canOperatePractice`: penugasan `Active`, pasangan dokter-cabang, dokter, dan cabang aktif; dokter pemberi nonaktif berarti praktiknya tertutup): aturan asisten pada tabel §2 sepenuhnya. Halaman kunjungan terbuka dengan catatan internal terbaca, pembukaan dan cetak PDF tidak dicatat sebagai pembacaan lintas dokter, kartu riwayat dokter lain tidak dikirim, dan kondisi terakhir odontogram hanya dari dokter dan cabang yang sama. Simpan catatan, odontogram, periodontal, jenis gigi, dan visibilitas hanya lewat izin edit berlaku dengan audit `method: delegation` (+ `delegation_ids`, `giver_user_id`); field di luar izin 422 `field_not_delegated`; tanpa izin berlaku 403. Mengajukan permintaan perubahan boleh; tindak lanjut 403. Lampiran (unggah, unduh, visibilitas) mengikuti baris asisten: `medical-files.manage` dan lingkup praktik, tanpa izin edit.
  3. Di luar dua keadaan itu: aturan dokter lain (hanya baca bila pernah menangani pasien, catatan internal disembunyikan, pembacaan dicatat; selain itu 404; simpan 404).
- Titik keputusan peran ada di satu tempat: `VisitPolicy::actsAsAssistant` (dipakai Policy, Action, Resource, `LatestOdontogram`, `Visit::scopeToothHistoryReadableBy`, dan `LogCrossDoctorHistoryRead`); `readsAsOtherDoctor` memakainya ([backend.md §4.1](backend.md#41-visitpolicy-apppoliciesvisitpolicyphp)).
- Batas: menyetujui atau menolak permintaan perubahan dan izin edit milik dokter pemberi tetap ditolak bagi akun itu dengan 404 (ia berperan dokter tetapi di luar lingkupnya), bukan 403 seperti asisten murni.
- Batas: daftar dan agregat belum memakai keputusan per kunjungan ini dan tetap memperlakukan akun itu sebagai dokter: tab Kunjungan, Lampiran, Kontrol, dan ringkasan di profil pasien (`Visit::restrictToClinicalScope`), riwayat di kalender asisten, daftar dan hitungan permintaan perubahan, dashboard, dan wizard kalender. Kalender dan dashboard akun ganda: [OQ-68](../../09-open-items.md#oq-68) di [09-open-items](../../09-open-items.md#oq).

### 4.5 Permintaan perubahan catatan medis

Pengajuan (asisten):

- Syarat: role asisten, `medical-records.request-change` dan `medical-records.view`, penugasan aktif pada pasangan dokter+cabang kunjungan (selain itu 404), dan catatan medis kunjungan sudah ada (selain itu 422 `change_request_record_unavailable`).
- Isi: `proposed_values` (key dari delapan field teks, termasuk `internal_note`, `odontogram` berupa daftar entri lengkap pengganti, dan `treatment_ids` berupa daftar pilihan tindakan lengkap pengganti, bentuknya sama dengan simpan langsung: `[]` mengusulkan lepas semua) dan `reason` wajib. Key di luar daftar ditolak (`change_request_invalid_field`). Tindakan yang ditambahkan diperiksa dengan aturan dan pesan simpan langsung, pada key `proposed_values.treatment_ids`.
- Hanya nilai yang berbeda dari catatan sekarang yang disimpan sebagai perubahan. Pilihan tindakan diusulkan hanya bila himpunannya berbeda dari pilihan berlaku (urutan tidak dihitung) dan termasuk bagian `treatment`. Tanpa perubahan nyata: 422 `change_request_no_changes`. Bila semua field yang berubah sudah tercakup delegasi berlaku asisten: 422 `change_request_delegated` (asisten diarahkan menyimpan langsung). `internal_note` boleh diusulkan, tetapi tidak pernah tercakup delegasi.
- Permintaan menyimpan `base_version` (versi catatan saat diajukan), `before_values`, dan `proposed_values`. Pilihan tindakan disimpan di keduanya sebagai `treatment_choices`, daftar lengkap id dan salinan nama. Untuk odontogram, `before_values.odontogram` adalah snapshot entri kunjungan saat diajukan, dan snapshot itu tetap menjadi dasar konflik jalur ini; versi odontogram per kunjungan dipakai untuk penguncian simpanan langsung ([§4.18](#418-cek-versi-pada-simpanan-klinis)); rincian entri di [07](../07-odontogram/spec.md).
- Beberapa permintaan `pending` untuk satu kunjungan diperbolehkan.
- Dokter pemilik menerima notifikasi pengajuan (lihat [09](../09-notifications/spec.md)); isinya tanpa nilai klinis.

Keputusan (dokter pemilik, `medical-records.edit`; kunjungan dokter lain 404; Superadmin 403):

- Hanya permintaan `pending` yang dapat diputuskan; permintaan berstatus terminal tidak dapat diputuskan ulang (422 `change_request_already_reviewed`).
- Setujui: dalam satu transaksi (kunci kunjungan, catatan, permintaan). Bila `medical_records.version` sama dengan `base_version` dan snapshot odontogram (bila ada) masih sama dengan entri kunjungan saat ini, status menjadi `approved` dan perubahan diterapkan atomik: field teks dan pilihan tindakan dengan versi naik satu kali dan satu audit `save_medical_record` (`method: approval`), odontogram lewat aksi milik 07. Nama tindakan yang dicatat adalah nama di permintaan, walau nama di bank sudah berubah. Bila tidak, status menjadi `conflict`, tidak ada perubahan klinis, audit `conflict_medical_change_request`, dan asisten perlu mengajukan ulang. Bila kondisi gigi pada usulan odontogram sudah tidak aktif (422 `change_request_condition_unavailable`), atau tindakan yang ditambahkan sudah tidak aktif (422 `change_request_treatment_unavailable`), tidak ada yang berubah, tanpa audit dan notifikasi, dan permintaan tetap `pending` sehingga masih bisa ditolak. Tindakan nonaktif yang memang sudah terpilih, dan pelepasannya, tidak menghalangi.
- Tolak: `review_note` wajib; status `rejected`; catatan aktif tidak berubah; audit `reject_medical_change_request`.
- `reviewed_by_user_id` dan `reviewed_at` diisi pada ketiga hasil. Pengaju menerima notifikasi keputusan (tanpa nilai klinis).
- Daftar permintaan: dokter melihat semua permintaan atas kunjungannya (riwayat tidak dibatasi praktik aktif); asisten melihat permintaan yang ia ajukan sendiri, hanya pada kunjungan yang masih dalam lingkup bacanya (penugasan aktif pada praktik sah: pasangan, dokter, dan cabang aktif); Superadmin melihat semua permintaan di semua cabang tanpa hak memutuskan; role lain tidak (403).

### 4.6 Visibilitas catatan ke pasien

- Bagian yang dapat diatur: tujuh field teks selain `internal_note`, ditambah `odontogram`. Bawaan terlihat hanya `summary` dan `recommendation`; lainnya, termasuk odontogram, tersembunyi. `internal_note` tidak pernah terlihat pasien dan menolak diatur (422 `visibility_internal_note`). Bagian `treatment` mencakup catatan tindakan dan pilihan tindakannya dari bank.
- Pengaturan satu field per permintaan. Nilai disimpan sebagai baris `medical_record_visibilities` yang menimpa bawaan; baris tidak pernah dihapus. Bila nilai efektif sudah sama: tanpa tulis dan tanpa audit.
- Syarat: catatan medis kunjungan sudah ada (selain itu 422 `visibility_record_unavailable`).
- Siapa: dokter pemilik, atau asisten dalam lingkup dengan delegasi berlaku yang `can_manage_visibility = true`. Superadmin 403.
- Audit `medical-records` / `update_medical_record_visibility` memuat `field`, `old`, `new`, `method`; jalur delegasi menambah `delegation_ids` (hanya delegasi ber-izin tampilan) dan `giver_user_id`.
- Visibilitas lampiran diatur per berkas dan mengikuti `medical-files.manage`, bukan delegasi (§4.10).

### 4.7 Delegasi edit medis

- Pemberi: dokter dengan `assistants.manage` dan profil dokter. Penerima: asisten dengan penugasan `Active` pada pasangan dokter+cabang yang dipilih dan praktik aktif; bila tidak: 422 generik `assistant_unavailable`.
- Isi delegasi: `allowed_fields` (nilai `MedicalRecordField` tanpa duplikat; `odontogram` boleh; `internal_note` ditolak), `can_manage_visibility`, `valid_until`, dan cabang. `allowed_fields` boleh kosong hanya bila `can_manage_visibility` benar (izin tampilan saja).
- `valid_until` wajib, harus di masa depan, dan paling lama 30 hari dari saat delegasi dibuat; perlu lebih lama berarti dokter memberi delegasi baru. Tepat pada `valid_until` delegasi masih berlaku; sesudahnya kedaluwarsa (dihitung, tidak disimpan sebagai status).
- Batas 30 hari dihitung dari waktu server saat permintaan diterima. Satu konstanta (`MedicalEditDelegation::MAX_VALIDITY_DAYS`, batas akhir dari `MedicalEditDelegation::maxValidUntil()`) dipakai `GrantMedicalEditDelegationRequest` (`before_or_equal`), `RequestMedicalEditDelegationRequest` (§4.8), dan prop `maxDelegationValidUntil` untuk sheet. Teks galat: "Berlaku sampai paling lama 30 hari dari sekarang." ([backend.md §7.5](backend.md#75-pesan-langiddelegationsphp)).
- Delegasi hanya berlaku untuk dokter pemberi dan cabangnya; tidak berlaku otomatis untuk dokter lain. Beberapa delegasi berlaku untuk (asisten, dokter, cabang) yang sama digabung.
- Cabut: hanya delegasi milik dokter itu, tanpa syarat penugasan atau praktik aktif, termasuk yang sudah kedaluwarsa. Mencabut delegasi yang sudah dicabut: 422 `already_revoked`. Pencabutan penugasan asisten mencabut semua delegasi aktif pada pasangan itu dalam transaksi yang sama (aksi milik 02).
- Audit lima aksi delegasi: lihat §4.14.
- Penanda "segera berakhir": delegasi aktif dengan `valid_until` dalam 24 jam ke depan (inklusif). Angka ini tidak ikut hasil pencarian daftar.

### 4.8 Permintaan delegasi (asisten)

- Pengaju: asisten dengan `medical-records.request-change` dan penugasan aktif pada dokter+cabang yang dipilih (selain itu 422 `request_assignment_unavailable`).
- Isi: dokter, cabang, `requested_fields` (aturan field sama dengan delegasi), `requested_valid_until` (wajib, di masa depan, paling lama 30 hari dari saat permintaan dibuat; batas sama dengan §4.7), `can_manage_visibility`, dan `reason` wajib.
- Permintaan baru ditolak bila masih ada permintaan `pending` untuk asisten, dokter, dan cabang yang sama, walau tanggal permintaan lama sudah lewat; pesannya "Permintaan Anda masih menunggu jawaban dokter." (422 pada `doctor_id`, kunci `delegations.request_pending_exists`). Pemeriksaan ada di `RequestMedicalEditDelegation` dalam transaksi, setelah penugasan dikunci, tanpa audit dan tanpa notifikasi. Dokter pemilik menerima notifikasi tiap permintaan yang diterima.
- Batas 30 hari pada `requested_valid_until` diperiksa `RequestMedicalEditDelegationRequest` saat pengajuan; persetujuan hanya memeriksa ulang bahwa masa berlaku masih di masa depan.
- Setujui (dokter yang diminta dengan `assistants.manage`): hanya `pending`; masa berlaku diperiksa lagi; delegasi dibentuk persis seperti isi permintaan lewat aksi pemberian delegasi dalam transaksi yang sama (termasuk audit pemberian); bila penugasan sudah tidak aktif: 422 `review_assignment_unavailable` dan semua perubahan dibatalkan. Dokter tidak dapat mengubah isi permintaan, hanya menyetujui apa adanya.
- Tolak: `review_note` wajib; status `rejected`.
- Keputusan hanya sekali (422 `request_already_reviewed`). Pengaju menerima notifikasi keputusan.
- Dokter melihat permintaan `pending` miliknya (termasuk yang tanggalnya sudah lewat atau penugasannya sudah dicabut, agar tetap dapat ditolak). Asisten melihat delegasi dan permintaan miliknya.

### 4.9 Kontrol/tindak lanjut

- Hanya dokter pemilik kunjungan (aturan hak edit §4.4, `medical-records.edit`) yang membuat atau mengubah tindak lanjut. Asisten (berdelegasi atau tidak), Superadmin, dan role lain: 403.
- Satu kunjungan boleh punya banyak tindak lanjut. Isi: `due_on` (tanggal `Y-m-d`, opsional) dan `note` (teks, opsional); paling sedikit salah satu terisi (422 `due_on_or_note_required`).
- Tanggal baru atau yang diubah tidak boleh sebelum hari ini menurut zona waktu cabang kunjungan (422 `due_on_past`); tanggal yang tidak diubah tidak diperiksa ulang.
- Status: `scheduled` saat dibuat; dokter dapat mengubahnya ke `completed` atau `cancelled`. Status itu final (422 `final`). Batal berarti status `cancelled`; baris tidak pernah dihapus.
- Mengubah tindak lanjut (isi atau status) memeriksa versi yang dibuka ([§4.18](#418-cek-versi-pada-simpanan-klinis)); membuat yang baru tidak. Perubahan tanpa beda nyata dengan versi cocok sukses tanpa menulis, tanpa naik versi, tanpa audit, dan tanpa notifikasi.
- Audit `medical-records` / `save_follow_up` memuat nilai lama/baru dan `method: direct`.
- Notifikasi `FollowUpScheduled` (database, setelah commit) dikirim ke pemilik akun pasien saat tindak lanjut dibuat, diubah, atau dibatalkan; tidak dikirim saat status menjadi selesai atau bila pasien tidak punya akun. Isi dan teks milik [09](../09-notifications/spec.md); pengingat tampil di website, bukan WhatsApp, SMS, atau email.
- Portal pasien: halaman Kontrol menampilkan tindak lanjut seluruh anggota akun, semua status; urutan `scheduled` lebih dulu (tanggal naik, tanpa tanggal terakhir, lalu `id` naik), lalu `completed` dan `cancelled` (id turun). Kartu "Kontrol berikutnya" di Beranda pasien = tindak lanjut `scheduled` bertanggal terdekat yang `due_on` tidak sebelum hari ini menurut zona cabang, lintas anggota keluarga.
- Petugas: tab Kontrol di halaman kunjungan terlihat bagi siapa pun yang boleh membuka kunjungan; hak ubah hanya dokter pemilik. Tab Kontrol di profil pasien berisi tindak lanjut kunjungan dalam lingkup baca klinis petugas, tanpa lintas dokter.

### 4.10 Lampiran medis

Unggah:

- Syarat: `medical-files.manage` dan kunjungan dalam lingkup (dokter pemilik atau asisten penugasan aktif). Tanpa izin atau peran: 403. Kunjungan di luar lingkup: 404. Delegasi tidak berlaku untuk lampiran. Superadmin: 403.
- Tipe JPG, JPEG, PNG, PDF; maksimal 10 MB per file (`config/clinic.php`, `medical_file_max_kilobytes = 10240`); lebih dari satu file per permintaan. Tipe dinilai dari isi file (`mimes` dan `mimetypes`), bukan dari ekstensi.
- Semua file diterima atau tidak sama sekali (satu transaksi untuk baris media dan audit per file). Bila gagal, file fisik yang sempat ditulis pada permintaan itu dibersihkan.
- Nama di disk: 40 karakter acak + ekstensi dari isi file. Nama asli (tanpa karakter kontrol, maksimal 255) hanya metadata `name`.
- Lampiran baru berstatus tersembunyi bagi pasien. Metadata: `uploaded_by_user_id` dan `visible_to_patient` di `custom_properties`; nama, ukuran, MIME, waktu di kolom media.
- Lampiran tidak dapat dihapus atau diganti; mengganti berarti mengunggah berkas baru dan menyembunyikan yang lama.

Unduh (`files.download`):

- Staf: `medical-files.manage` dan kunjungan dalam lingkup; selain itu mengikuti §4.2 untuk kode 403/404 (404 untuk di luar lingkup). Superadmin mengunduh lampiran kunjungan mana pun.
- Pasien: pemilik akun pasien kunjungan itu dan lampiran ditandai terlihat; selain itu 404 agar keberadaan berkas tidak bocor.
- Akun berperan pasien sekaligus staf: aturan staf diperiksa lebih dulu; bila staf tidak berhak, aturan pasien berlaku dan penolakan tetap 404.
- Gambar disajikan inline, PDF attachment; `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`; nama unduhan = nama asli + ekstensi dari berkas di disk.
- Berkas fisik hilang: 404 tanpa audit unduhan. Setiap unduhan staf dan pasien diaudit.

Visibilitas per berkas (`staff.files.visibility.update`): `medical-files.manage` dan kunjungan dalam lingkup; satu berkas per permintaan; nilai efektif yang sama tanpa tulis dan tanpa audit.

Penyimpanan: lampiran tetap di disk privat server (`medical`, `storage/app/private/medical`, tanpa URL publik, tidak ditautkan lewat `storage:link`, selalu diunduh lewat otorisasi). Cadangan (backup) lampiran wajib diatur saat produksi; prosedurnya di [07-environments](../../07-environments.md) (bagian Produksi).

Lampiran kunjungan dokter lain belum dibuka bagi dokter: pada kunjungan dokter lain daftar lampiran kosong dan `can_view_files` serta `can_manage_files` salah. Tab Lampiran di profil pasien berisi lampiran kunjungan yang boleh dilihat pengguna saja (Superadmin: semua kunjungan).

### 4.11 Riwayat kunjungan

- Portal pasien (`patient.visits.index` dan `patient.visits.show`): kunjungan seluruh anggota akun, terbaru lebih dulu, dapat dicari (nama anggota, dokter, cabang) dan disaring `?patient={id}` untuk satu anggota (ID di luar akun atau bukan angka: 404). Detail kunjungan memuat hanya field catatan yang terlihat (bagian Tindakan beserta nama pilihan tindakannya), odontogram bila terlihat, lampiran yang terlihat, dan tindak lanjut kunjungan itu. Kunjungan pasien di luar akun: 404.
- Detail kunjungan pasien menampilkan arahan MED-12 (teks di [ui.md §4](ui.md#4-teks-ui-khusus-domain)).
- Petugas: tab Kunjungan di profil pasien berisi kunjungan pasien dalam lingkup baca klinis petugas (tanpa lintas dokter; Superadmin: semua kunjungan); kartu riwayat dokter lain di halaman kunjungan (§4.2); panel riwayat di kalender asisten hanya menautkan data ini (milik [08-assistant-calendar](../08-assistant-calendar/spec.md)).
- Tab klinis di profil pasien (Kunjungan, Lampiran, Kontrol) hanya muncul bagi pengguna yang boleh membaca rekam medis (Superadmin, atau role dokter atau asisten, dengan `medical-records.view`). Admin tidak melihatnya dan datanya tidak dimuat.

### 4.12 PDF ringkasan kunjungan

- Pengguna yang boleh membuka kunjungan (§4.2) dapat mencetak PDF ringkasan; izinnya sama dengan halaman kunjungan.
- Isi: judul "Ringkasan Kunjungan", "Dokumen internal klinik", pasien dan No. RM, dokter, cabang, tanggal kunjungan, field catatan medis (tanpa odontogram dan, untuk dokter lain, tanpa catatan internal), tabel kondisi odontogram kunjungan itu, dan baris "Dicetak oleh … pada …". Bagian "Tindakan" memuat nama pilihan tindakan yang berlaku, satu per baris, lalu catatannya tanpa label tambahan; teks kosong tampil hanya bila keduanya kosong. Tanggal berformat Indonesia di zona cabang. Tidak memuat nama klinik.
- Nama berkas: `ringkasan-kunjungan-{No. RM}-{tanggal}.pdf` tanpa nama pasien. Disajikan inline dengan `nosniff` dan `Cache-Control: private, no-store`.
- Audit `print_visit_summary` (hanya `patient_id`, tanpa isi klinis, tanpa deduplikasi) ditulis bersama log pembacaan lintas dokter (bila pencetak dokter lain) dalam satu transaksi setelah PDF berhasil dibuat. Gagal log berarti tidak ada PDF yang keluar; gagal render berarti tidak ada log.
- Format PDF: A4 potret, monokrom, font DejaVu Sans.

### 4.13 Nomor Rekam Medis (No. RM)

- Format `RM-YYYY-NNNNN`, contoh `RM-2026-00001`: `YYYY` = tahun pembuatan profil pasien menurut zona klinik (`config('clinic.timezone')`), `NNNNN` = nomor urut dalam tahun itu, minimal lima digit (melebihi 99.999 digit bertambah tanpa mengubah nomor lama).
- Dibuat otomatis bersama pembuatan profil pasien (registrasi online, anggota keluarga baru, pasien walk-in) dalam transaksi yang sama, lewat `ReserveNextNumber` dengan kunci `medical_record:{tahun}`.
- Unik untuk seluruh klinik (semua cabang), tidak pernah berubah, dan tidak dipakai ulang walau pasien tidak aktif. Kolom `patients.medical_record_number` unik. Pemindahan pasien antar akun tidak mengubah No. RM.
- `GenerateMedicalRecordNumber` membentuk nomornya (tahun menurut zona klinik, `ReserveNextNumber` dengan kunci `medical_record:{tahun}`, format di atas) dan dipakai `CreatePatient` serta `PatientFactory`, sehingga data uji dan aplikasi berbagi satu urutan.
- Aturan `number_sequences` dan transaksi penomoran lintas domain: [03-data-model](../../03-data-model.md#5-transaksi--locking). Pemilik tabel `patients`: [01-auth-account](../01-auth-account/data.md).
- Peringatan "kemungkinan pasien yang sama" sebelum profil pasien (dan No. RM-nya) dibuat, serta NIK unik bila diisi, adalah aturan [01-auth-account](../01-auth-account/spec.md); aturannya tidak disalin di sini.

### 4.14 Audit dan jejak medis

Setiap aksi tulis dan pembacaan sensitif menulis audit (`activity()`), atomik dengan aksinya:

| Kelompok (`log_name`) | Aksi (`description`) |
|---|---|
| `medical-records` | `save_medical_record`, `update_medical_record_visibility`, `reject_medical_change_request`, `conflict_medical_change_request`, `save_follow_up`, `view_cross_doctor_history`, `view_medical_records`, `print_visit_summary` |
| `medical-files` | `upload_medical_file`, `update_medical_file_visibility`, `download_medical_file` |
| `medical-edit-rights` | `grant_medical_edit_delegation`, `revoke_medical_edit_delegation` (termasuk pencabutan berantai dari `revoke_assignment`), `request_medical_edit_delegation`, `approve_medical_edit_delegation_request`, `reject_medical_edit_delegation_request` |
| `medical-records` | `update_patient_dentition` (jenis gigi, milik [07](../07-odontogram/spec.md)) |

Aturan isi dan jejak:

- Perubahan pilihan tindakan dicatat pada `save_medical_record` sebagai `treatment_choices` (id dan salinan nama) di nilai lama dan baru, hanya bila pilihan berubah. Halaman audit log hanya menampilkan bahwa bagian itu berubah, tanpa nama tindakannya.
- Audit delegasi memuat `giver_user_id`, `receiver_user_id`, `scope` (dokter, cabang, ID delegasi atau permintaan), dan `before`/`after`. Alasan dan catatan bebas hanya di tabel permintaan, tidak disalin ke audit.
- Audit pembacaan tidak memuat isi klinis.
- `view_medical_records` ditulis setiap kali Superadmin membuka data medis: halaman kunjungan, tab Lampiran dan Kontrol di profil pasien, daftar permintaan perubahan, riwayat kunjungan di kalender, dan riwayat satu gigi ([07](../07-odontogram/spec.md) §4.12). Ditulis sebelum respons; gagal menulis berarti permintaan gagal; tanpa deduplikasi. Isi barisnya di [10 spec-audit-aksi](../10-reports-audit/spec-audit-aksi.md). Unduh lampiran dan cetak PDF hanya menulis `download_medical_file` dan `print_visit_summary`. Tab Kunjungan dan Ringkasan, daftar pasien, tautan ke kunjungan, dan angka laporan tidak dicatat.
- Muat ulang sebagian yang hanya meminta `notifications` (lonceng) tidak mengirim data medis dan tidak dicatat; bentuk permintaan lain apa pun dicatat.
- Detail pendaftaran di kalender tidak mengirim isi wizard pemeriksaan ke Superadmin (tautan ke kunjungan tetap ada), jadi tidak dicatat.
- Jejak medis (berlaku): jejak lima aksi delegasi edit medis disimpan selamanya di kelompok `medical-edit-rights` ("Hak ubah rekam medis"), yang terkunci, dan catatan lama dipindahkan ke kelompok itu satu kali (hanya nama kelompok). `revoke_assignment` sendiri tetap di `access`. Audit perubahan jenis gigi disimpan di kelompok `medical-records` yang tidak dibersihkan, termasuk jejak lama yang dipindah dari `patients`. Rincian: [10-reports-audit/spec.md](../10-reports-audit/spec.md) §4.4.
- Aturan masa simpan per kelompok ada di [04-security-privacy](../../04-security-privacy.md#audit). Halaman audit log: [10-reports-audit](../10-reports-audit/spec.md).

### 4.15 Privasi dan serialisasi

- Semua keluaran lewat Resource dengan whitelist field; model mentah tidak pernah dikirim ke halaman. `internal_note` tidak pernah masuk resource pasien dan tidak pernah terlihat pasien walau ada baris visibilitas.
- Resource tab Lampiran dan Visibilitas tidak memuat path disk, `file_name` acak, ID teknis, atau `custom_properties`.
- Pasien menerima pilihan tindakan hanya sebagai nama, di bagian Tindakan yang terlihat; bila bagian itu tersembunyi, nama tindakan tidak dikirim di mana pun, dan daftar tindakan bank tidak pernah dikirim ke pasien. Nama yang tampil selalu salinan yang tersimpan di catatan.
- Notifikasi (pengajuan, keputusan, kontrol) tidak memuat nilai klinis.
- Portal pasien hanya menampilkan data pasien dalam akunnya; pasien hanya mengakses lampiran yang terlihat.

### 4.16 Penghapusan data

- Rekam medis (kunjungan, catatan, versi, visibilitas, permintaan, delegasi, tindak lanjut, lampiran) tidak pernah dihapus permanen oleh aplikasi. Tidak ada route hapus untuk lampiran. Semua relasi tabel klinis memakai `restrictOnDelete` ([data.md](data.md)).
- Hapus permanen hanya berlaku untuk data bukan medis: catatan aktivitas sesuai masa simpan per kelompok, dan sesi login yang kedaluwarsa.

### 4.17 Angka tindakan

Kolom `treatment` adalah teks bebas. Angka tindakan di laporan sah bila berasal dari [bank tindakan](spec-bank-tindakan.md#1-batas): pilihan dihitung per nama, dan kunjungan yang hanya berisi teks bebas dihitung di satu baris terpisah bertanda "dari teks bebas, belum sah" (milik [10-reports-audit](../10-reports-audit/spec.md)).

### 4.18 Cek versi pada simpanan klinis

Setiap simpanan klinis memeriksa bahwa catatan yang dibuka pengguna masih sama dengan yang tersimpan, agar perubahan orang lain tidak tertimpa diam-diam.

- Berlaku untuk rekam medis langsung dan perubahan tindak lanjut (aturannya di domain ini), odontogram dan data periodontal ([07-odontogram §4.11](../07-odontogram/spec.md#411-simpanan-yang-tertimpa-penguncian-versi)), dan wizard pemeriksaan yang menyimpan lewat jalur rekam medis ([08-assistant-calendar](../08-assistant-calendar/spec.md)). Domain 07 dan 08 menautkan ke sini untuk prinsipnya dan memiliki aturan di jalur masing-masing.
- Klien mengirim versi yang dibuka sebagai `base_version` (bilangan bulat, 0 atau lebih). Kiriman tanpa `base_version`, bukan bilangan bulat, atau negatif ditolak. Versi yang berbeda dari versi tersimpan ditolak, lebih lama maupun lebih besar.
- Penolakan tidak menulis apa pun: tanpa perubahan data, tanpa naik versi, tanpa audit, tanpa notifikasi. Galatnya galat validasi pada kunci `base_version`; teksnya di [backend.md §7.2](backend.md#72-pesan-langidmedical-recordsphp).
- Urutan pemeriksaan: kunci kunjungan, izin, baca baris yang disimpan (kuncinya di [data.md §3](data.md#3-transaksi--locking)), versi, isi, lalu tulis dan audit. Karena itu tanpa hak tetap 403 dan di luar lingkup tetap 404 walau versi tidak sesuai, asisten berdelegasi dengan layar lama mendapat galat versi (bukan galat delegasi), dan tindak lanjut yang sudah final mendapat galat versi bila layarnya lama.
- Isi yang sama dengan versi lama tetap ditolak. Isi yang sama dengan versi cocok sukses tanpa naik versi.
- Versi rekam medis: `medical_records.version`, 0 bila catatan belum ada. Versi tindak lanjut: `follow_ups.version`, mulai 1 dan naik satu tiap perubahan isi atau status. Versi odontogram dan periodontal milik [07](../07-odontogram/spec.md#411-simpanan-yang-tertimpa-penguncian-versi).
- Sesudah simpan berhasil, server mengirim versi terbaru beserta identitas catatan yang disimpan ([backend.md §3.5](backend.md#35-cek-versi-simpanan-klinis)), agar pengguna yang sama dapat menyimpan lagi.
- Jalur permintaan perubahan memakai pembanding versi sendiri (`base_version` pada permintaan, hasil `conflict`; §4.5); untuk odontogram jalur itu memakai snapshot entri.
- Layar memegang versi yang dibukanya, bersama isi yang ditampilkan. Sesudah penolakan versi lama itu tetap dipakai, sehingga menekan Simpan lagi tetap ditolak sampai layar dimuat ulang. Versi hanya diganti oleh `saved_version` yang identitasnya cocok dengan catatan yang baru disimpan.
- Jawaban berhasil tanpa `saved_version` yang cocok diperlakukan sebagai belum pasti: versi lama tetap dipegang, layar tidak menyatakan tersimpan, dan pesan "belum pasti" tampil. Alasannya, flash dan galat dititipkan di sesi dan dapat terambil permintaan lain, sehingga simpanan yang ditolak pun dapat terlihat berhasil.
- Isian tetap ada di layar sesudah penolakan atau keadaan belum pasti. Muat ulang hanya terjadi dari tombol "Muat ulang".

## 5. Status & transisi

Permintaan perubahan (`ChangeRequestStatus`):

| Dari | Aksi | Ke | Syarat |
|---|---|---|---|
| (baru) | asisten mengajukan | `pending` | §4.5 |
| `pending` | dokter menyetujui, versi dan snapshot cocok | `approved` | perubahan diterapkan atomik |
| `pending` | dokter menyetujui, versi atau snapshot berbeda | `conflict` | tanpa perubahan klinis; asisten mengajukan ulang |
| `pending` | dokter menolak | `rejected` | `review_note` wajib |

`approved`, `rejected`, `conflict` bersifat terminal.

Delegasi (`DelegationStatus`):

| Dari | Aksi | Ke |
|---|---|---|
| (baru) | dokter memberi, atau menyetujui permintaan | `active` |
| `active` | dokter mencabut, atau penugasan asisten dicabut | `revoked` (`revoked_at` diisi) |

Kedaluwarsa bukan status tersimpan: delegasi `active` dengan `valid_until` lewat dari sekarang tampil berstatus "Kedaluwarsa" (kode tampilan `expired`) dan tidak berlaku. Delegasi kedaluwarsa tetap dapat dicabut.

Permintaan delegasi (`DelegationRequestStatus`): `pending` → `approved` (delegasi terbentuk, `medical_edit_delegation_id` terisi) atau `rejected` (`review_note` wajib). Keduanya terminal.

Tindak lanjut (`FollowUpStatus`): `scheduled` → `completed` atau `cancelled`. Keduanya terminal.

Kunjungan tidak punya status; keadaannya ditentukan `finished_at` (kosong = sedang berlangsung).

## 6. Istilah & enum

Istilah bank tindakan didefinisikan di berkas pecahan: "Bank tindakan" di pengantar [spec-bank-tindakan.md](spec-bank-tindakan.md), "Tindakan bawaan" di [§2](spec-bank-tindakan.md#2-tiga-asal-tindakan); enum `TreatmentOrigin` di [data.md §6](data.md#6-bank-tindakan).

Istilah (definisi milik domain ini):

| Istilah (UI) | Nama di kode | Arti |
|---|---|---|
| Kunjungan | `Visit`, `visits` | Pertemuan pasien dengan dokter di satu cabang; lahir dari satu pendaftaran. |
| Catatan medis | `MedicalRecord` | Catatan klinis satu kunjungan: delapan field teks dan versi. |
| Catatan internal | `internal_note` | Field catatan tenaga medis; tidak pernah terlihat pasien dan tidak pernah dapat didelegasikan. |
| Visibilitas | `MedicalRecordVisibility` | Pengaturan per bagian catatan: terlihat atau tersembunyi bagi pasien. |
| Permintaan perubahan | `MedicalChangeRequest` | Usulan perubahan catatan oleh asisten, menunggu keputusan dokter. |
| Delegasi (edit) | `MedicalEditDelegation` | Izin dokter kepada asisten untuk mengubah field tertentu di satu cabang sampai waktu tertentu. |
| Permintaan delegasi ("Minta izin edit") | `MedicalEditDelegationRequest` | Permintaan asisten kepada dokter untuk mendapat delegasi. |
| Izin tampilan | `can_manage_visibility` | Delegasi (atau permintaan delegasi) dengan `can_manage_visibility = true`: asisten boleh mengatur bagian catatan yang dilihat pasien, termasuk odontogram; diminta lewat tombol "Minta izin ke dokter" di tab Visibilitas. |
| Kontrol / tindak lanjut | `FollowUp` | Jadwal atau saran kontrol lanjutan dari dokter; di UI pasien disebut "Jadwal kontrol". |
| Lampiran | media koleksi `medical_files` | Berkas pendukung (JPG, JPEG, PNG, PDF) milik kunjungan. |
| Riwayat lintas dokter | `LogCrossDoctorHistoryRead` | Pembacaan kunjungan atau kondisi odontogram milik dokter lain oleh dokter yang pernah menangani pasien itu. |
| No. RM | `patients.medical_record_number` | Nomor rekam medis `RM-YYYY-NNNNN`. |

`MedicalRecordField` (`app/Enums/MedicalRecordField.php`):

| Nilai | Label UI | Terlihat pasien bawaan | Dapat didelegasikan |
|---|---|---|---|
| `complaint` | Keluhan | tidak | ya |
| `findings` | Hasil pemeriksaan | tidak | ya |
| `diagnosis` | Diagnosis | tidak | ya |
| `treatment` | Tindakan | tidak | ya |
| `medication` | Obat/resep | tidak | ya |
| `summary` | Ringkasan pemeriksaan | ya | ya |
| `recommendation` | Rekomendasi perawatan | ya | ya |
| `odontogram` | Odontogram | tidak | ya (hanya untuk simpan odontogram, milik 07) |
| `internal_note` | Catatan internal | tidak pernah | tidak pernah |

Status dan warna badge (tone). Nilai, label, dan tone di bawah milik domain ini; token warna dan bentuk badge ada di [design/04-components](../../design/04-components/README.md):

| Enum | Nilai | Label UI | Tone badge |
|---|---|---|---|
| `ChangeRequestStatus` | `pending` | Menunggu | `warning` |
| | `approved` | Disetujui | `success` |
| | `rejected` | Ditolak | `danger` |
| | `conflict` | Konflik | `danger` |
| `DelegationStatus` | `active` | Aktif | `success` |
| | `revoked` | Dicabut | `neutral` |
| (tampilan tambahan) | `expired` | Kedaluwarsa (`lang/id/delegations.php`, kunci `expired`) | `neutral` |
| `DelegationRequestStatus` | `pending` | Menunggu | `warning` |
| | `approved` | Disetujui | `success` |
| | `rejected` | Ditolak | `danger` |
| `FollowUpStatus` | `scheduled` | Terjadwal | `info` |
| | `completed` | Selesai | `success` |
| | `cancelled` | Dibatalkan | `neutral` |

Sumber tone: `resources/js/components/change-requests/change-request-options.ts`, `components/delegations/delegation-options.ts`, `components/follow-ups/follow-up.ts`. Aturan umum teks UI: [design/05-ux-writing](../../design/05-ux-writing.md).

## 7. Keputusan & alasan

Keputusan di bawah menjaga perilaku yang disengaja; jangan "memperbaiki balik" tanpa keputusan user.

Hak akses dan peran:

- D-439 — Izin klinis `medical-*` tidak dapat diberikan per akun; hak klinis hanya dari role dan penugasan, agar batas wewenang klinis jelas. Bagian "Superadmin tetap tanpa akses rekam medis" pada keputusan itu digantikan D-1010.
- D-1010 — Superadmin membaca semua data medis di semua cabang dan tidak dapat mengubahnya; alasan: keputusan user 23 Des 2026, Superadmin adalah pemilik klinik.
- D-1011 — Setiap pembukaan data medis oleh Superadmin dicatat `view_medical_records`, dan gagal mencatat berarti gagal membuka; alasan: hak baca seluruh klinik harus bisa ditelusuri.
- D-1012 — Muat ulang sebagian yang hanya meminta notifikasi bukan pembukaan; alasan: lonceng memuat ulang halaman yang sedang terbuka tanpa membawa isi klinis, sedangkan bentuk lain tetap dicatat sehingga salah tebak tidak menghilangkan catatan.
- D-1013 — Isi wizard pemeriksaan di kalender tidak dikirim ke Superadmin; alasan: wizard adalah alat mengisi, dan Superadmin membaca lewat halaman kunjungan yang dicatat.
- D-1014 — Superadmin membaca catatan internal dan kondisi gigi terakhir semua dokter dan cabang, dan kartu riwayatnya berisi kunjungan dokter selain dokter kunjungan yang dibuka; alasan: batas asisten akan menampilkan kondisi gigi yang tidak lengkap, dan judul kartu tetap benar.
- D-1015 — Hak melihat lampiran dipisah dari hak mengelolanya, sehingga Superadmin melihat dan mengunduh tanpa kartu unggah dan sakelar; tab Visibilitas menampilkan status tanpa sakelar bagi Superadmin beserta keterangan siapa yang dapat mengatur; alasan: hak baca tidak memberi hak ubah, dan sakelar mati dengan "belum punya izin" memberi kesan akun itu bisa diberi izin.
- D-25 — Dokter, atau asisten dengan delegasi izin tampilan, mengatur visibilitas catatan; lampiran memakai izin sendiri karena delegasi hanya untuk field catatan.
- D-36 — Catatan internal tidak pernah didelegasikan dan tersembunyi dari pasien; odontogram tersembunyi bawaan dan dapat ditampilkan lewat delegasi izin tampilan tanpa field edit.
- D-37 — Izin asisten menampilkan catatan atau odontogram adalah delegasi tetap yang mencakup dokter dan cabang, bukan izin umum.
- D-165 — Dokter pemilik kunjungan tetap boleh mengedit kunjungan selesai walau praktik nonaktif, supaya riwayat dapat dikoreksi pemiliknya.
- D-167 — Halaman kunjungan petugas memakai `VisitPolicy::view`; asisten dalam lingkup boleh membaca catatan internal tetapi tidak mengedit.
- D-169 — Asisten menyimpan hanya field yang berubah dan tercakup delegasi (gabungan), dicek ulang setelah kunci, agar delegasi tidak dapat dilewati.
- D-178 — Odontogram ikut jalur edit, delegasi, dan permintaan perubahan dengan snapshot entri sebagai dasar konflik karena odontogram tanpa versi; dasar "tanpa versi" dipersempit D-554 (snapshot tetap untuk jalur permintaan perubahan, versi dipakai untuk simpanan langsung).
- D-485 — Akun dokter sekaligus asisten boleh menyunting rekam medis pasien dokter lain lewat izin edit yang diberikan dokter itu sebagai asisten; riwayat menulis jalur asisten (diterapkan lewat D-599).
- D-599 — Peran akun dokter sekaligus asisten ditentukan per kunjungan: kunjungan sendiri aturan dokter pemilik, kunjungan di praktik penugasan asisten aktif dan praktik sah aturan asisten sepenuhnya (termasuk lampiran, tanpa log lintas dokter), selain itu aturan dokter lain; keputusan ada di satu tempat (`VisitPolicy::actsAsAssistant`), daftar dan agregat tidak berubah (OQ-68); alasan: D-485 menyebut "sebagai asisten" dan baris asisten tabel akses sudah disetujui; keputusan orchestrator 14 Des 2026.
- D-444 — Aturan umum aplikasi: tanpa izin atau peran 403, di luar lingkup 404; berlaku juga pada unggah lampiran (FILE-03).
- D-188 — Hanya dokter pemilik mengubah tindak lanjut; tanggal tidak boleh sebelum hari ini menurut zona cabang; selesai dan batal final.
- D-191 — Dokter yang pernah menangani pasien boleh membaca kunjungan dokter lain tanpa catatan internal, dengan audit tiap pembukaan (ACCESS-12); lampiran dokter lain belum dibuka; riwayat kunjungan terbaru dulu (`started_at` turun, lalu `id` turun), dengan `id` sebagai pemecah seri.
- D-186 — Tanpa izin kelola lampiran, daftar lampiran kosong dan hak false; nama dan ukuran berkas tidak dikirim; daftar lampiran terbaru dulu (`created_at` turun, lalu `id` turun).

Delegasi dan permintaan:

- D-32 — Asisten dapat meminta delegasi kepada dokter bertugas aktif; dokter menyetujui apa adanya atau menolak, dan semua langkah diaudit dan dinotifikasi.
- D-38 — Delegasi wajib punya tanggal berakhir, agar hak edit tidak berlaku selamanya; batas atasnya ditetapkan D-502.
- D-473 (butir 12.9) — Masa berlaku permintaan izin edit wajib dan harus di masa depan (`RequestMedicalEditDelegationRequest.php`, `required` dan `after:now`); batas atasnya ditetapkan D-502.
- D-175 — Asisten boleh mengusulkan perubahan catatan internal dengan persetujuan dokter per kunjungan; beberapa permintaan perubahan `pending` diperbolehkan, dan persetujuan kedua atas versi lama menjadi `conflict`.
- D-172 — Persetujuan permintaan delegasi memakai aksi pemberian delegasi apa adanya dalam transaksi luar; pengaju tidak bisa diintip lewat pesan 422 generik.
- D-502 — Masa berlaku izin edit (diberi maupun diminta) paling lama 30 hari dari saat dibuat dan perlu lebih lama berarti izin baru, karena hak mengubah data medis seharusnya sementara.
- D-505 — Permintaan izin edit baru ditolak bila masih ada permintaan Menunggu untuk asisten, dokter, dan cabang yang sama, agar dokter tidak menerima notifikasi dan baris ganda.
- D-597 — Batas 30 hari dihitung dari waktu server saat izin atau permintaan dibuat dan memakai satu konstanta untuk kedua FormRequest dan sheet; persetujuan tidak memeriksa batas itu lagi karena isi permintaan sudah dibatasi saat diajukan; alasan: satu sumber angka dan tidak ada penolakan ganda atas permintaan yang sudah sah.
- D-598 — Permintaan ganda ditolak di Action `RequestMedicalEditDelegation` dalam transaksi setelah penugasan dikunci, tanpa audit dan notifikasi; alasan: kunci penugasan yang sudah ada mencegah dua pengajuan bersamaan sama-sama lolos.
- D-333 — Halaman Delegasi memakai dua tab bergaris (Delegasi, Permintaan) dengan pencarian sendiri; penanda "segera berakhir" menghitung delegasi aktif yang berakhir dalam 24 jam ke depan dan tidak ikut pencarian.

Data, audit, dan penyimpanan:

- D-451 — Jejak lima aksi delegasi edit medis disimpan selamanya di kelompok "Hak ubah rekam medis" (terkunci), catatan lama dipindahkan; masa simpan per kelompok diatur di [04](../../04-security-privacy.md#audit). D-600: nama teknis `medical-edit-rights`; aplikasi sudah mengikuti.
- D-441 — Audit perubahan jenis gigi disimpan di kelompok jejak medis yang tidak dibersihkan, termasuk jejak lama, karena jenis gigi adalah bagian rekam medis; D-601: ditulis ke `medical-records`, aplikasi sudah mengikuti.
- D-443 — Aksi hapus FK ditulis langsung di setiap blok tabel klinis di [data.md](data.md); perilaku aplikasi tetap `restrictOnDelete`.
- D-477 — Lampiran tetap di disk privat server, bukan penyimpanan awan; cadangan wajib diatur saat produksi.
- D-473 (butir 12.22) — Hapus permanen hanya untuk data bukan medis; rekam medis tidak pernah dihapus permanen.
- D-28 — Riwayat versi tindak lanjut memakai audit `medical-records`, dan cetak PDF kunjungan tercatat di audit.
- D-495 — Semua simpanan klinis memeriksa versi yang dibuka pengguna dan ditolak bila berbeda, agar perubahan orang lain tidak tertimpa diam-diam (lost update).
- D-980 — Penanda versi: rekam medis memakai `medical_records.version`, odontogram kolom `visits.odontogram_version` (per kunjungan), periodontal tabel `periodontal_tooth_versions` (per kunjungan dan gigi), tindak lanjut kolom `follow_ups.version`; alasan: tiap satuan yang disimpan sendiri punya angkanya sendiri, sehingga dua orang yang mengisi gigi berbeda tidak saling menolak, dan angka tetap naik saat isian dikosongkan.
- D-981 — Versi dikirim sebagai `base_version`, dibandingkan setelah izin dan kunci dan sebelum pemeriksaan isi, dan isi yang sama dengan versi lama tetap ditolak; alasan: orang tanpa hak tidak memperoleh informasi dari galat versi, dan pengguna diberi tahu layarnya lama sebelum galat lain yang dihitung dari data yang tidak ia lihat.
- D-982 — Simpan berhasil mengirim flash `saved_version` berisi jenis, identitas catatan, dan versi hasil simpan, juga pada simpan tanpa perubahan; alasan: flash dititipkan di sesi dan bisa terambil jawaban permintaan lain (mis. pindah cepat dari gigi 16 ke 17), sehingga klien harus bisa memastikan versi itu milik catatan yang mana.
- D-983 — Teks galat versi: "Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang." dan "Versi catatan tidak ikut terkirim. Muat ulang halaman, lalu simpan lagi."; hanya dilihat petugas. User menyetujui teks dasar "Catatan sudah diubah orang lain, muat ulang" pada 23 Des 2026; bentuk akhir dan teks kedua ditetapkan saat paket dikerjakan.
- D-985 — Layar memegang versi yang dibukanya, menganggap jawaban berhasil tanpa `saved_version` yang cocok sebagai belum pasti, dan memuat ulang hanya dari klik (§4.18); alasan: props ikut dimuat ulang sesudah penolakan sehingga membacanya akan menimpa data orang lain, dan muat ulang otomatis akan membuang ketikan.
- D-986 — Simpan langsung rekam medis membaca catatan tanpa kunci baris sesudah kunci kunjungan, dan simpan odontogram serta periodontal menandai isi lama hanya bila ada ([data.md §3](data.md#3-transaksi--locking), [07 data.md §3](../07-odontogram/data.md#3-transaksi--locking)); alasan: `SELECT … FOR UPDATE` atau `UPDATE` yang tidak mengenai baris mengambil gap lock, sehingga simpan pertama serentak di dua kunjungan berbeda saling menunggu dan satu dibatalkan MySQL (galat 1213).
- D-1025 — Pilihan tindakan dan catatannya satu bagian (`treatment`), sehingga memakai satu versi dan satu izin edit; `treatment_ids` yang tidak dikirim tidak mengubah pilihan dan `[]` melepas semua; alasan: kiriman yang tidak membawa pilihan, misalnya layar yang hanya menyimpan teks, tidak boleh menghapusnya.
- D-1026 — Pilihan disimpan dengan salinan nama, dilepas dengan penanda `superseded_at`, tidak dihapus, dan yang tetap terpilih tidak ditulis ulang; alasan: catatan medis harus tetap terbaca seperti saat ditulis walau bank berubah, dan jejak siapa memilih kapan tidak boleh hilang.
- D-1027 — Simpan pilihan menulis menurut urutan tetap di bawah kunci kunjungan saja (catatan, penandaan baris yang dilepas menurut `id`, satu `INSERT`, audit), tanpa mengunci catatan, pilihan, bank, atau klinik; alasan: mengunci baris yang belum ada mengambil gap lock, dan mengunci klinik membuat semua dokter saling menunggu ([data.md §3](data.md#3-transaksi--locking)).
- D-1028 — Permintaan perubahan menyimpan salinan nama tindakan dan nama itu yang dicatat saat disetujui; tindakan yang ditambahkan tetapi sudah nonaktif menahan persetujuan; alasan: yang tercatat harus sama dengan yang dibaca dokter saat menyetujui, dan tindakan nonaktif tidak boleh masuk catatan sebagai pilihan baru.
- D-1029 — Daftar tindakan hanya dikirim kepada akun yang boleh mengisi atau mengajukan; alasan: pembaca tidak memerlukannya, dan data yang tidak dipakai layar tidak dikirim.
- D-1032 — Di layar, Tindakan satu kartu dengan satu badge berisi "Pilihan tindakan" dan "Catatan tindakan"; bacaan menampilkan nama lalu catatan tanpa label, sedangkan perbandingan permintaan perubahan memberi label tiap pasang ([ui.md §2.1](ui.md#21-kunjungan-petugas-staffvisitsshow), §2.5); alasan: keduanya satu bagian dengan satu izin tampil (D-1025), dan dokter yang menyetujui harus tahu mana yang berasal dari bank dan mana teks bebas.
- D-1034 — Menyimpan rekam medis dan memilih tindakan tanpa rate limit; alasan: keputusan user 24 Des 2026.
- D-1035 — Simpanan rekam medis, persetujuan permintaan perubahan, dan ketiga penulis bank tindakan mengulang transaksinya paling banyak tiga kali bila dibatalkan deadlock ([data.md §3](data.md#3-transaksi--locking), [§6.3](data.md#63-transaksi--locking)); alasan: keputusan orchestrator 24 Des 2026, karena MySQL memilih korban menurut berat transaksi saat itu, yang bisa penulis bank maupun simpanan dokter, dan tidak boleh ada simpanan yang gagal karena itu.
- D-493 — Pencegahan pasien ganda (peringatan pasien mirip dan NIK unik) dimiliki 01-auth-account; bagian No. RM hanya menautkannya agar aturannya tidak ditulis dua kali.
- D-56 — No. RM memakai tahun menurut zona klinik, dibuat dalam transaksi yang sama dengan pembuatan pasien, dan diuji dengan proses paralel.
- D-146 — Factory pasien memilih nomor dari rentang 50000–99999 agar tidak bentrok dengan nomor yang dialokasikan generator; diganti D-547.
- D-547 — Factory pasien memakai penomoran No. RM yang sama dengan aplikasi (`GenerateMedicalRecordNumber`), tanpa rentang terpisah, agar factory dan aplikasi berbagi satu urutan; keputusan user 10 Des 2026, alasan dan aturan test di [../../06-testing.md](../../06-testing.md).

Tampilan dan keluaran:

- D-193 — PDF ringkasan kunjungan internal: tanpa nama klinik, nama berkas tanpa nama pasien, audit cetak, format A4 monokrom.
- D-194 — Detail kunjungan pasien memuat arahan MED-12 sebagai alert info; prosedur formal tetap terbuka di [OQ-10](../../09-open-items.md#oq-10).
- D-476 — Angka tindakan sah bila berasal dari [bank tindakan](spec-bank-tindakan.md).
- D-168, D-182, D-183, D-187, D-190, D-192 — Susunan tab halaman kunjungan dan riwayat dibakukan di [ui.md](ui.md): Pemeriksaan, Odontogram, Lampiran, Kontrol, Visibilitas; profil pasien Ringkasan, Kunjungan, Lampiran, Kontrol.
- D-255, D-189 — Daftar tab Kunjungan, Lampiran, dan Kontrol pada profil pasien petugas berurutan tetap, dengan `id` sebagai pemecah seri dan Kontrol `id` turun, supaya paginasi stabil.
- D-1067 — Urutan kunci simpan jenis gigi dibiarkan; alasan: keputusan user 25 Des 2026, kode yang tidak rusak tidak diubah; test dua proses membuktikan tidak ada saling tunggu dengan geser jam sesi untuk pasien yang sama.
- D-1068 — Setujui dan tolak permintaan perubahan memakai `VisitPolicy::ownsVisit`, tanpa mengubah hasil bagi peran mana pun; alasan: kepemilikan kunjungan diputuskan di satu tempat (D-599).

## 8. Hal terbuka

| Hal | Tautan |
|---|---|
| Cakupan edit dan persetujuan klinis oleh asisten secara umum (masa berlaku sudah diwajibkan) | [09-open-items](../../09-open-items.md#oq) ([OQ-09](../../09-open-items.md#oq-09)) |
| Kebijakan retensi, hak pasien atas salinan rekam medis, dan prosedur penghapusan data nyata; prosedur formal MED-12 | [09-open-items](../../09-open-items.md#oq) ([OQ-10](../../09-open-items.md#oq-10)) |
| Akun dokter sekaligus asisten pada kalender dan dashboard | [09-open-items](../../09-open-items.md#oq) ([OQ-68](../../09-open-items.md#oq-68)) |
| Apakah asisten boleh mengajukan perubahan data periodontal, dan definisi klinis "resesi" (milik 07) | [07-odontogram](../07-odontogram/spec.md#8-hal-terbuka) |
