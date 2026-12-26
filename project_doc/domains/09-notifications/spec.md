# 09-notifications · spec

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: notifikasi apa yang dilihat pengguna di lonceng, kapan dan ke siapa pemberitahuan WhatsApp perubahan pendaftaran dikirim, apa isinya, dan apa yang terjadi bila gagal. |
| Sumber kebenaran | `app/Notifications/`, `app/Actions/Notifications/`, `app/Http/Controllers/NotificationController.php`, `app/Http/Resources/NotificationResource.php`, `resources/js/components/notifications/notification-bell.tsx`; pemberitahuan WhatsApp melalui `app/Actions/Whatsapp/`, `app/Support/AppointmentWhatsappMessage.php` dan `app/Jobs/SendAppointmentWhatsapp.php` (§4.4) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [01-auth-account/spec.md](../01-auth-account/spec.md) (aturan penerima), [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md), [02-architecture.md](../../02-architecture.md) §Polling, [../../09-open-items.md](../../09-open-items.md) |

## 1. Batas domain

**Termasuk**

| Hal | Bagian |
|---|---|
| Notifikasi in-app: 18 jenis, isi, penerima, tandai dibaca, hitungan belum dibaca | §4.1, §4.2 |
| Lonceng dan panel notifikasi (aturan perilaku; susunan di [ui.md](ui.md)) | §4.3 |
| Pemberitahuan WhatsApp untuk perubahan pendaftaran: pemicu, pop-up petugas, isi pesan, pengirim, coba ulang, perilaku gagal | §4.4–§4.8, §4.10 |
| Notifikasi lonceng untuk gangguan dan pemulihan sambungan nomor atau layanan WhatsApp | §4.9 |

**Tidak termasuk (milik domain lain; di sini hanya ditautkan)**

| Hal | Pemilik |
|---|---|
| Arsitektur polling (interval, hook, penanganan data basi, batas laju) | [02-architecture.md](../../02-architecture.md) §Polling |
| Aturan **penerima** pemberitahuan WhatsApp (pasien tanpa akun, diri sendiri, anggota tanpa HP, anggota ber-HP, kiriman otomatis, nomor sama dikirim sekali) dan kolom HP opsional anggota keluarga | [01-auth-account/spec.md](../01-auth-account/spec.md) §4 |
| Service Node, kontrak HTTP + HMAC, idempotensi, antrean dan jeda per nomor, sesi per nomor, halaman tabel WhatsApp dan "Antrean pesan WhatsApp", catatan pengiriman | [12-whatsapp-service](../12-whatsapp-service/spec.md) |
| Pengaturan "Nomor bantuan klinik" (kontak bantuan) dan masa simpan "Pengiriman WhatsApp" | [11-admin-settings/spec.md](../11-admin-settings/spec.md) |
| Kolom cabang "Nomor kontak cabang" | [02-access-organization/data.md](../02-access-organization/data.md) |
| Aturan persetujuan, penolakan, pembatalan, ubah jadwal, nomor antrean, kuota | [04-booking/spec.md](../04-booking/spec.md) §4, §5 |
| Perubahan sesi dan pembatalan otomatis pendaftaran aktif saat sesi dibatalkan | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) §4 dan [04-booking/spec.md](../04-booking/spec.md) §5 |
| Tanda Terlambat, Tidak Hadir, urutan antrean | [05-queue/spec.md](../05-queue/spec.md) |
| Pengingat pendaftaran belum diputuskan dan hitungan sidebar (bukan notifikasi): hitungan persetujuan pendaftaran | [04-booking/ui.md](../04-booking/ui.md) §3 |
| Hitungan sidebar permintaan delegasi dan permintaan perubahan medis (bukan notifikasi) | [06-clinical-records/ui.md](../06-clinical-records/ui.md) |
| Pola test "notifikasi setelah commit" | [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3 |
| OTP lupa sandi dan kode reset manual (penerbitan kode) | [01-auth-account](../01-auth-account/spec.md) dan [12-whatsapp-service](../12-whatsapp-service/spec.md) |

## 2. Peran yang terlibat

| Peran | Hubungan dengan domain ini |
|---|---|
| Pasien / pemilik akun (`patient`) | Menerima notifikasi pendaftaran (untuk dirinya dan anggota keluarga di akun yang sama), sesi berubah, kontrol, dan penerbitan kode reset. Notifikasi menyebut nama pasien yang bersangkutan |
| Pasien tanpa akun | Tidak punya lonceng. Pemberitahuan hanya lewat WhatsApp; penerimanya mengikuti aturan di [01-auth-account/spec.md](../01-auth-account/spec.md) §4 |
| Asisten dokter | Menerima keputusan permintaan perubahan medis dan permintaan delegasi; menekan pop-up "Kirim" pada aksi pendaftaran; menerima lonceng gagal kirim untuk kiriman otomatis di praktik dokternya |
| Dokter | Menerima permintaan perubahan medis dan permintaan delegasi dari asisten; menerima lonceng gagal kirim untuk kiriman otomatis di cabang praktiknya |
| Admin cabang | Menerima lonceng sambungan WhatsApp nomor cabangnya dan lonceng layanan WhatsApp (§4.9) |
| Superadmin | Menerima lonceng sambungan WhatsApp nomor utama dan semua nomor cabang serta lonceng layanan WhatsApp (§4.9) |

Semua pengguna yang login memiliki lonceng; tidak ada permission khusus notifikasi ([backend.md](backend.md) §4).

## 3. Kebutuhan

Kolom "diuji di" menautkan ke [tests.md](tests.md) §1.

| ID | Kebutuhan | Diuji di |
|---|---|---|
| LIVE-01 | Notifikasi in-app untuk pendaftaran (disetujui, ditolak, dibatalkan petugas, batal otomatis, dipindah), perubahan sesi, kontrol, permintaan perubahan medis, permintaan delegasi, dan kode reset; notifikasi anggota keluarga tampil di akun pemilik dengan nama pasien. Keadaan sekarang: tidak ada kelas Notification untuk "status antrean" (check-in, panggil, selesai, Terlambat, Tidak Hadir); status itu hanya terlihat lewat polling halaman ([05-queue/spec.md](../05-queue/spec.md)); lihat §8 butir 1 | [tests.md](tests.md) §1 |
| LIVE-02 | Polling 2 detik untuk antrean aktif, nomor dilayani, dan sisa kuota | Milik [02-architecture.md](../../02-architecture.md) §Polling dan [05-queue/tests.md](../05-queue/tests.md); bukan domain ini |
| LIVE-03 | Polling sekitar 10 detik untuk jumlah belum dibaca di lonceng, tanpa me-reload halaman | [tests.md](tests.md) §1, §2 |
| LIVE-04 | Setelah tandai dibaca, jumlah di lonceng diperbarui langsung dari respons server | [tests.md](tests.md) §1, §2 |
| LIVE-05 | Polling menangani koneksi lambat, duplikasi, cache, dan galat tanpa merusak state | Milik [02-architecture.md](../../02-architecture.md) §Polling |
| LIVE-06 | Data tidak segar atau server gagal: indikator jujur | Milik [02-architecture.md](../../02-architecture.md) §Polling; di panel lonceng: keadaan galat, [ui.md](ui.md) §5 |
| LIVE-07, BR-16 | Pemberitahuan WhatsApp untuk perubahan pendaftaran (§4.4); selain itu WhatsApp hanya OTP. Notifikasi non-OTP lain tetap tampil di website. Pengingat jadwal sebelum hari-H lewat WhatsApp, SMS, atau email tidak ada | [tests.md](tests.md) §1 |
| SCHED-12 (bagian notifikasi) | Perubahan jadwal sesi yang punya pendaftar menghasilkan notifikasi `SessionChanged` per pendaftaran terdampak, dan pembatalan sesi menghasilkan `AppointmentCancelledWithSession` per pendaftaran yang ikut batal; aturan perubahan sesi milik [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) | [tests.md](tests.md) §1 |
| BOOK-16 (bagian notifikasi), TC-42 | Pendaftaran yang masih menunggu saat sesi selesai dibatalkan otomatis dan pasien diberi tahu | [tests.md](tests.md) §1 |
| TC-41 | Ditolak: pasien menerima notifikasi; disetujui: nomor antrean terbit dan pasien menerima notifikasi | [tests.md](tests.md) §1 |
| MED-07, MED-10 (bagian notifikasi) | Jadwal kontrol dibuat, diubah nyata, atau dibatalkan: pemilik akun pasien menerima notifikasi `FollowUpScheduled` | [tests.md](tests.md) §1 |
| PRD §5.6 butir 6 (bagian notifikasi) | Pengajuan dan keputusan perubahan medis serta permintaan delegasi memberi notifikasi kepada dokter atau asisten | [tests.md](tests.md) §1 |
| PRD §12.3 butir 5 (reset manual) | Penerbitan kode reset manual membuat satu notifikasi `ManualPasswordResetIssued` untuk pemilik akun, tanpa kode; penerbitan kode milik [01-auth-account/spec.md](../01-auth-account/spec.md) | [tests.md](tests.md) §1 |
| TC-36 (bagian notifikasi) | Notifikasi milik pengguna lain tidak dapat ditandai dibaca (404) | [tests.md](tests.md) §1, §2 |

Pemberitahuan WhatsApp belum memiliki ID kebutuhan sendiri; ID LIVE-07 dipakai sebagai rujukan, dan aturan rincinya di §4.4–§4.10.

## 4. Aturan bisnis

### 4.1 Kepemilikan dan akses (in-app)

1. Notifikasi hanya milik pengguna yang login. Pengguna hanya dapat membaca dan menandai notifikasi miliknya; ID milik pengguna lain, ID yang tidak ada, dan baris bertipe morph lain menghasilkan 404 (aturan 403/404 umum: [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis).
2. Tidak ada halaman notifikasi dan tidak ada endpoint daftar; panel lonceng membawa daftar lewat prop Inertia opsional ([backend.md](backend.md) §5.3).
3. Hitungan belum dibaca hanya menghitung notifikasi pengguna sesi dan tidak membaca isi atau mengubah status baca ([backend.md](backend.md) §5.4).

### 4.2 Isi, jenis, pemicu, dan penerima (in-app)

1. Setiap notifikasi in-app berkanal `database` saja, sinkron, dibuat **setelah commit** transaksi terluar aksi bisnis ([backend.md](backend.md) §6.1; pola test: [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) §3). **Pengecualian:** lonceng gagal kirim (`failure_notified_at`) serta lonceng gangguan (`alerted_at`) dan pemulihan (baris kejadian yang dihapus) untuk sambungan nomor dan layanan WhatsApp ditulis langsung di transaksi yang sama dengan tandanya agar tanda dan lonceng tersimpan atau batal bersama ([backend.md](backend.md) §6.4).
2. Isi dibekukan saat aksi bisnis (nama pasien, nomor pendaftaran, alasan, dan sebagainya); perubahan data sesudahnya tidak mengubah notifikasi yang sudah dibuat ([data.md](data.md) §2).
3. Notifikasi tidak memuat isi klinis, nomor HP, ID akun, kode OTP atau kode reset, dan tidak menyimpan URL. Tujuan klik dihitung server saat membaca (§4.3 butir 6).
4. Notifikasi menyebut nama pasien yang bersangkutan agar anggota keluarga tidak tertukar (PRD §11.5). Satu notifikasi per pendaftaran: dua pasien satu akun menerima dua notifikasi.
5. Daftar jenis (rincian pemicu, penerima, teks, dan sumber kode: [backend.md](backend.md) §6.2):

| Kelompok | Kelas | Dikirim saat | Ke |
|---|---|---|---|
| Keputusan pendaftaran | `AppointmentApproved`, `AppointmentRejected` | disetujui, ditolak | pemilik akun pasien |
| Pembatalan dan pindah | `AppointmentCancelledByStaff`, `AppointmentCancelledBySystem`, `AppointmentCancelledWithSession`, `AppointmentRescheduled` | dibatalkan petugas; dibatalkan otomatis saat sesi selesai; ikut batal karena sesinya dibatalkan; jadwal dipindah | pemilik akun pasien |
| Perubahan sesi | `SessionChanged` | jam, tanggal, atau status sesi berubah (selain menjadi Dibatalkan) pada sesi yang punya pendaftaran berkuota | pemilik akun tiap pendaftaran terdampak |
| Kontrol | `FollowUpScheduled` | jadwal kontrol dibuat, diubah nyata, atau dibatalkan | pemilik akun pasien |
| Perubahan catatan medis | `MedicalChangeRequestSubmitted`, `MedicalChangeRequestReviewed` | asisten mengajukan; dokter memutuskan | dokter kunjungan; asisten pengaju |
| Delegasi edit | `DelegationRequestSubmitted`, `DelegationRequestReviewed` | asisten meminta; dokter memutuskan | dokter yang diminta; asisten pengaju |
| Akun | `ManualPasswordResetIssued` | kode reset manual dibuat | pemilik akun target |
| Gagal kirim WhatsApp | `AppointmentWhatsappFailed` | Pemberitahuan WhatsApp gagal final, termasuk karena galat job | Petugas yang menekan "Kirim" atau, untuk kiriman otomatis, dokter sesi dan asisten dengan penugasan aktif untuk pasangan dokter dan cabang itu |
| Gangguan sambungan | `WhatsappConnectionProblem` | Gangguan lebih dari 3 menit | Pengelola nomor (§4.9) |
| Pemulihan sambungan | `WhatsappConnectionRestored` | Nomor yang sudah diperingatkan kembali tersambung | Penerima awal yang masih memenuhi syarat (§4.9) |
| Gangguan layanan | `WhatsappServiceProblem` | Layanan WhatsApp tidak menjawab lebih dari 3 menit | Superadmin dan Admin cabang yang memenuhi syarat (§4.9) |
| Pemulihan layanan | `WhatsappServiceRestored` | Layanan WhatsApp kembali menjawab setelah diperingatkan | Penerima awal yang masih memenuhi syarat (§4.9) |

6. Tidak ada notifikasi in-app untuk: pembatalan atau penarikan oleh pasien sendiri, check-in, panggil, selesai, Terlambat, Tidak Hadir, dan persetujuan oleh pasien baru yang mengajukan ubah jadwal ([backend.md](backend.md) §6.2).
7. Pasien tanpa akun tidak menerima notifikasi in-app dan tidak ada penerima pengganti. Pemberitahuan mereka hanya lewat WhatsApp (§4.4).
8. Penerbitan kode reset manual tidak memuat kode ataupun nama penerbit; hanya peran penerbit, waktu terbit, dan kalimat ([data.md](data.md) §2).
9. Tidak ada pembersihan terjadwal untuk notifikasi in-app ([data.md](data.md) §1.1).

### 4.3 Lonceng dan panel

1. Lonceng ada di top bar semua peran yang login (aplikasi dan top bar pasien), tidak di halaman publik atau halaman auth. Klik membuka **panel di tempat** di bawah lonceng; tidak ada halaman notifikasi dan tidak ada tautan "Lihat semua".
2. Jumlah belum dibaca diambil dari polling sekitar 10 detik (`POLLING_INTERVAL_SLOW_MS` = 10000, `resources/js/hooks/use-polling.ts:5`); setelah tandai dibaca, jumlah langsung dari flash respons. Nilai yang diterima paling akhir yang ditampilkan.
3. Panel memuat paling banyak 20 notifikasi terbaru, sudah maupun belum dibaca, tanpa paginasi (`config/clinic.php:74`).
4. Tandai dibaca: satu per satu (klik baris) atau semua (tombol "Tandai semua dibaca", tampil hanya bila ada yang belum dibaca). Klik ulang tidak mengubah waktu baca pertama.
5. Notifikasi baru tidak memunculkan toast; hanya titik dan jumlah di lonceng, agar layar kerja petugas tidak terganggu.
6. Klik baris yang punya tujuan: tandai dibaca, tutup panel, buka halaman objek. Baris tanpa tujuan hanya ditandai dibaca dan panel tetap terbuka. Tujuan dihitung server dari jenis dan izin pengguna ([backend.md](backend.md) §5.2):
   - pendaftaran dan sesi berubah → detail pendaftaran (pasien: `/appointments/{id}`; petugas berizin `appointments.manage`: detail pendaftaran petugas);
   - kontrol → `/follow-ups` (pasien saja);
   - permintaan perubahan medis → `/staff/change-requests` bagi yang lolos `viewAny`;
   - permintaan delegasi → `/staff/delegations?tab=permintaan` bagi yang lolos `viewAny` pada `MedicalEditDelegation`; yang tidak lolos tidak mendapat tujuan;
   - kode reset dan kelas lain → tanpa tujuan.
7. Keadaan panel (memuat, kosong, gagal) dan susunan: [ui.md](ui.md) §5.

### 4.4 Pemberitahuan WhatsApp perubahan pendaftaran: pemicu dan pop-up petugas

**Aturan yang disetujui.** Keadaan kode sekarang di akhir bagian ini.

1. Sistem mengirim pesan WhatsApp kepada pasien saat pendaftaran:
   - disetujui;
   - ditolak;
   - dipindah (termasuk jam sesi berubah);
   - dibatalkan, oleh petugas, oleh sistem (belum disetujui sampai sesi selesai), atau karena sesi dibatalkan;
   - ditandai Tidak Hadir.
2. Tidak dikirim untuk: check-in, sedang dilayani, selesai, Terlambat, dan pembatalan oleh pasien sendiri (cukup terlihat di layar). Terlambat tidak **memicu** pesan; kabar DISETUJUI atau DIPINDAHKAN yang sudah antre tetap dikirim, dan tetap boleh Kirim ulang, bila pasien kemudian ditandai Terlambat dan belum check-in ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.20).
3. **Pop-up petugas.** Pada setiap aksi petugas yang memicu pesan (setujui, tolak, pindah jadwal atau ubah jam sesi, batalkan, tandai Tidak Hadir, batalkan sesi), saat petugas menyimpan tampil pop-up yang menanyakan apakah perubahan diberitahukan ke pasien lewat WhatsApp:
   - pilihan bawaan "Kirim";
   - pop-up menampilkan nama dan nomor tujuan;
   - petugas dapat memilih "Jangan kirim";
   - aksi yang mengenai banyak pasien (setujui terpilih, Tandai Tidak Hadir terpilih, ubah jam sesi, dan batalkan sesi) menampilkan pop-up **sekali**, berisi daftar nama dan nomor semua pasien terdampak dengan satu pilihan Kirim atau Jangan kirim; petugas dapat **mengecualikan pasien tertentu** dari pengiriman, dan pasien yang dikecualikan tidak mendapat pesan WhatsApp.
4. "Jangan kirim" berarti tidak ada pesan WhatsApp, dan itu berlaku juga untuk pasien yang dikecualikan petugas; notifikasi in-app (§4.2) tetap dibuat untuk semua pasien terdampak.
5. Bila penerima memiliki lebih dari satu kemungkinan nomor (anggota keluarga ber-HP pada aksi petugas), pop-up juga memuat pilihan penerima "anggota saja" atau "anggota dan akun induk"; aturannya milik [01-auth-account/spec.md](../01-auth-account/spec.md) §4.
6. **Kiriman otomatis sistem tanpa pop-up:** pendaftaran Menunggu Persetujuan yang dibatalkan otomatis karena belum diputuskan sampai sesi selesai dikirim otomatis tanpa pop-up. Penerimanya mengikuti aturan kiriman otomatis di [01-auth-account/spec.md](../01-auth-account/spec.md) §4.
7. **Sesi dibatalkan:** pendaftaran yang masih aktif dibatalkan otomatis, kuota kembali, dan pasien diberi tahu lewat notifikasi in-app dan WhatsApp; aturan pembatalan otomatisnya dan syarat sesi boleh dibatalkan milik [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) dan [04-booking/spec.md](../04-booking/spec.md). Pesan WhatsApp mengikuti pilihan pop-up petugas yang membatalkan sesi dan tidak dikirim ke pasien yang dikecualikan (butir 3). Penjelasan jalur teknis: §4.10.
8. Pop-up dan pilihannya dikirim petugas bersama aksi yang sudah ada; tidak ada route aksi baru di domain ini ([backend.md](backend.md) §1). Nama, daftar nomor, dan pilihan penerima di pop-up diambil dari dua route baca pratinjau penerima milik domain pemilik aksi (D-853): [04-booking/backend.md](../04-booking/backend.md) untuk pendaftaran dan [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md) untuk sesi.
9. Teks persetujuan data (consent) tidak diubah oleh fitur ini dan tidak ada pengaturan berhenti berlangganan. Dampak privasinya ada di [04-security-privacy.md](../../04-security-privacy.md) §Privasi.
10. **Penerima dihitung ulang di server saat Simpan (disengaja).** Pada aksi ubah jam sesi dan batalkan sesi, daftar di pop-up hanyalah pratinjau. Yang dikirim halaman hanyalah pilihan Kirim atau Jangan kirim, id pasien yang **dikecualikan** petugas, pilihan penerima, dan alasan; server menghitung ulang pendaftaran terdampak saat Simpan dan mengirim ke semuanya kecuali yang dikecualikan. Akibatnya pendaftaran yang disetujui di antara pratinjau pop-up dan Simpan ikut dikabari, karena pasiennya ikut berubah jam atau batal dan harus tahu. Bila di antara mereka ada anggota keluarga ber-HP tanpa pilihan penerima, simpanan ditolak dengan galat pada pilihan penerima dan tidak ada yang berubah (transaksi aksi dibatalkan, termasuk jam atau status sesi); petugas membuka ulang pop-up, yang memuat daftar terbaru termasuk nama itu, lalu memilih penerimanya.

**Keadaan kode sekarang.** Pemicu di sisi server dan pop-up petugas tersedia untuk perubahan pendaftaran, termasuk batal sesi. Keadaan pemberitahuan jadwal mundur dijelaskan di §4.11.

- Layanan WhatsApp punya rute antrean dan rute sesi (`whatsapp-service/src/queue-routes.ts`, `whatsapp-service/src/session-routes.ts`). Klien Laravel `app/Integrations/WhatsappServiceClient.php` memakai rute sesi untuk status, QR, dan reset. Untuk OTP, `enqueueMessage` memasukkan pesan ke antrean layanan dan `messageStatus` membaca hasil kirim.
- Pemicu di sisi server ada untuk setujui, tolak, batal oleh petugas, pindah jadwal oleh petugas, Tidak Hadir (tunggal dan terpilih), setujui terpilih, ubah tanggal atau jam sesi, batal sesi (D-857), dan pembatalan otomatis karena belum diputuskan. Aksi membuat pesan lewat `QueueAppointmentWhatsapp` di dalam transaksinya bila `whatsapp_send` benar ([backend.md](backend.md) §2 dan §6.3). Dua route pratinjau penerima tersedia (D-853).
- Pop-up pilihan Kirim ada di halaman petugas untuk aksi di atas ([ui.md](ui.md) §3.3); halaman petugas mengirim `whatsapp_send` bersama aksinya.
- `whatsapp_reason` berlaku untuk ubah jam sesi dan batal sesi. Batal sesi mewajibkan `whatsapp_send` bila ada pendaftaran yang ikut batal; jam dan status berubah bersamaan hanya mengirim pesan batal sesi dengan jam lama (§4.10 butir 2); membuka kembali sesi tidak mengirim pesan.
- Notifikasi in-app perubahan dan pembatalan sesi melewati pasien tanpa akun; WhatsApp-nya (ubah tanggal atau jam sesi D-850, batal sesi D-857) dikirim sesuai pilihan petugas, termasuk ke pasien tanpa akun yang ber-HP (`app/Actions/Schedules/SaveSession.php:388-389`, `app/Actions/Appointments/CancelSessionAppointments.php:68-69`).

### 4.5 Penerima pesan WhatsApp

Seluruh aturan penerima pesan WhatsApp dimiliki [01-auth-account/spec.md](../01-auth-account/spec.md) §4 dan tidak diulang di sini. Pemakaian di domain ini:

- pop-up petugas menampilkan nama dan nomor tujuan hasil aturan itu (§4.4 butir 3 dan 5);
- satu `request_id` per kombinasi perubahan dan nomor tujuan ([backend.md](backend.md) §6.3).

### 4.6 Isi pesan WhatsApp

**Aturan yang disetujui.** Pola teks dan dua contoh disetujui; kata boleh dirapikan tanpa mengubah isi. Teks persis kedelapan jenis ada di butir 6.

1. Pola, baris demi baris: `[<nama aplikasi>]`; "Pendaftaran atas nama <nama pasien>"; jenis perubahan dengan huruf besar; hari dan tanggal, jam sesi, nama dokter, cabang; "Alasan: <alasan petugas>" bila ada; ajakan "Lihat rinciannya di website klinik atau hubungi <kontak cabang / kontak bantuan>".
2. Tanpa emoji. Tanpa data klinis: keluhan, diagnosis, tindakan, dan catatan medis tidak pernah dikirim.
3. **Alasan petugas ikut dikirim.** Akibatnya alasan yang berisi hal medis dapat terbaca orang lain di HP penerima, sehingga petugas wajib menulis alasan tanpa hal medis. Pada ubah jam sesi dan batalkan sesi isian Alasan **opsional**: bila diisi, alasan ikut ke pesan DIPINDAHKAN atau DIBATALKAN karena sesi dibatalkan; bila kosong, pesan tanpa baris Alasan. Pengaman: di bawah kolom Alasan, hanya bila pesan akan dikirim, tampil petunjuk "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." ([ui.md](ui.md) §4).
4. Gunakan [nomor kontak cabang](../02-access-organization/data.md) bila terisi. Bila kosong, gunakan [kontak bantuan aplikasi](../11-admin-settings/spec.md) yang diatur Superadmin. Bila kontak bantuan juga kosong, baris penutup menjadi `atau hubungi petugas klinik.`
5. Jenis perubahan dan ada tidaknya alasan: §6 tabel "Jenis perubahan pesan WhatsApp". Contoh pesan (data fiktif) dan teks pendukung: [backend.md](backend.md) §7.2.
6. **Teks persis per jenis.** Berkas bahasa `lang/id/whatsapp-notifications.php` dan penyusun `AppointmentWhatsappMessage` memuat kedelapan jenis pesan. Teks disusun dari pola butir 1. Contoh ada di [backend.md](backend.md) §7.2. Teks DIPINDAHKAN dan DIBATALKAN karena belum disetujui sebelum batas waktu mengikuti contoh masing-masing persis. Lima jenis perubahan pendaftaran lainnya mengikuti pola dan menaruh jadwal pada dua baris di bawah jenis, dengan bentuk baris jadwal seperti contoh DIPINDAHKAN dan tanpa kata sambung antara jenis dan tanggal. Jenis kedelapan, JADWAL MUNDUR (§4.11), mengikuti pola yang sama dengan kalimat inti sendiri sebagai pengganti baris "Alasan".

   Isian (placeholder bernama, satu isian per kurung sudut):

   | Isian | Isi | Format |
   |---|---|---|
   | `<APP_NAME>` | Nama aplikasi dari konfigurasi | Apa adanya |
   | `<nama_pasien>` | Nama pasien yang didaftarkan | Apa adanya |
   | `<hari_tanggal>` | Hari dan tanggal sesi di zona cabang (untuk DIPINDAHKAN: sesi baru) | `Kamis, 10 Desember 2026` |
   | `<jam_mulai>`, `<jam_selesai>` | Jam sesi di zona cabang (untuk DIPINDAHKAN: sesi baru) | `09.00–12.00` (titik pemisah jam dan menit, tanda – di antara jam, tanpa singkatan zona) |
   | `<nama_dokter>` | Nama dokter sesi | `drg. Sari` |
   | `<nama_cabang>` | Cabang sesi | `Cabang Padang` |
   | `<alasan_petugas>` | Alasan yang diisi petugas | Pangkas spasi tepi dan hapus satu titik terakhir bila ada sebelum menambahkan titik pada akhir baris. Alasan yang hanya berisi spasi dianggap kosong. |
   | `<nomor_kontak>` | Nomor kontak cabang atau kontak bantuan aplikasi (butir 4) | Pertahankan bentuk nomor setelah memangkas spasi tepi. Bila keduanya kosong, baris penutup menjadi `atau hubungi petugas klinik.` |
   | `<menit_mundur>` | Perkiraan mundur dari jadwal, hanya untuk JADWAL MUNDUR | Bilangan bulat, satuan menit |

   Kata jenis (DISETUJUI, DITOLAK, DIPINDAHKAN, DIBATALKAN, TIDAK HADIR, JADWAL MUNDUR) ditulis huruf besar; keterangan sesudahnya ("oleh petugas", "karena sesi dibatalkan", "ke <hari_tanggal>") huruf kecil seperti pada contoh. Baris "Alasan" hanya ada bila ada alasan (§6 kolom "Alasan petugas ikut"). Baris kosong sebelum ajakan sama dengan contoh.

   **DISETUJUI**

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   DISETUJUI
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **DITOLAK** (alasan wajib)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   DITOLAK
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.
   Alasan: <alasan_petugas>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **DIPINDAHKAN** (jadwal dipindah, termasuk jam sesi berubah; `<hari_tanggal>` dan jam adalah jadwal baru; baris "Alasan" hanya bila petugas mengisi alasan)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   DIPINDAHKAN ke <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.
   Alasan: <alasan_petugas>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **DIBATALKAN oleh petugas** (alasan wajib)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   DIBATALKAN oleh petugas
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.
   Alasan: <alasan_petugas>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **DIBATALKAN karena belum disetujui sebelum batas waktu** (kiriman otomatis sistem, tanpa alasan; sama dengan contoh disetujui: tanpa baris nama aplikasi, tanpa dokter dan cabang, dan ajakannya hanya "Silakan pilih jadwal lain di website klinik")

   ```
   Pendaftaran atas nama <nama_pasien> untuk
   <hari_tanggal> pukul <jam_mulai>–<jam_selesai>
   DIBATALKAN karena belum disetujui
   sebelum batas waktu. Silakan pilih jadwal
   lain di website klinik.
   ```

   **DIBATALKAN karena sesi dibatalkan** (baris "Alasan" hanya bila petugas mengisi alasan)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   DIBATALKAN karena sesi dibatalkan
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.
   Alasan: <alasan_petugas>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **TIDAK HADIR** (tanpa alasan)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   TIDAK HADIR
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

   **JADWAL MUNDUR** (tanpa alasan dan tanpa data medis; penerima dan pemicu: §4.11; jadwal pada dua baris seperti jenis lain, kalimat inti memakai nada contoh yang disepakati user)

   ```
   [<APP_NAME>]
   Pendaftaran atas nama <nama_pasien>
   JADWAL MUNDUR
   <hari_tanggal>
   pukul <jam_mulai>–<jam_selesai>, <nama_dokter>, <nama_cabang>.
   Pelayanan diperkirakan mundur sekitar <menit_mundur> menit.
   Terima kasih atas kesabaran Anda.

   Lihat rinciannya di website klinik
   atau hubungi <nomor_kontak>.
   ```

### 4.7 Pengirim pesan

**Aturan yang disetujui.**

1. Pesan pemberitahuan dikirim dari nomor WhatsApp cabang pendaftaran.
2. Cabang yang belum mengatur nomor memakai nomor utama aplikasi.
3. Cabang yang punya nomor tetapi sedang terputus tetap mengantre di nomor cabang itu (tidak pindah ke nomor utama) dan peringatan sambungan berjalan (§4.9).
4. Nomor utama dipakai untuk OTP dan hanya dikelola Superadmin. Sisi service, sesi banyak nomor, dan jeda antarpesan: [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md).

### 4.8 Gagal kirim dan coba ulang

**Aturan yang disetujui.**

1. Coba ulang bila gagal: langsung, lalu +1 menit, lalu +5 menit. Gagal pada percobaan terakhir adalah **gagal final**.
2. Perubahan pendaftaran tetap tersimpan walau pesan gagal; kegagalan tidak membatalkan aksi petugas atau sistem.
3. Gagal final menghasilkan notifikasi lonceng "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien." dan pesan muncul di daftar "Antrean pesan WhatsApp" dengan aksi "Kirim ulang" ([12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md)). Selama jawaban layanan atas permintaan memasukkan pesan ke antrean masih belum pasti (butir 6), pesan belum gagal final: belum ada lonceng, belum ada di daftar "Gagal terkirim", dan Kirim ulang ditolak karena pesan belum gagal. Pengecualian: pesan yang ditutup layanan karena aplikasi menjawab "tidak boleh" tidak selalu membunyikan lonceng; sebagian kasus tetap melonceng. Aturan lengkapnya ada di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.20.
4. Penerima lonceng gagal kirim (lonceng memuat nama pasien): petugas yang menekan "Kirim" di pop-up **hanya bila saat lonceng dibuat ia masih berhak**; selain itu, dan untuk kiriman otomatis sistem, dokter dan asisten praktik pendaftaran itu di cabang itu, hanya yang akunnya aktif. Peminta masih berhak bila SEMUA ini benar: akunnya masih ada; statusnya aktif; dan ia boleh melihat pendaftaran itu sebagai petugas (hak yang sama dengan tautan lonceng) ATAU boleh mengelola WhatsApp cabang sesi pesan itu (hak yang sama dengan Kirim ulang). Contoh: asisten Rina menekan "Kirim" saat menyetujui pendaftaran Budi Santoso, lalu penugasannya di praktik dokter itu dicabut sebelum pesan gagal final; lonceng tidak sampai ke Rina, melainkan ke dokter dan asisten aktif praktik itu. Tetap satu lonceng per `request_id`. **Batas:** bila peminta tidak berhak dan dokter serta asisten aktif praktik itu juga tidak ada, tidak ada lonceng dan tidak ada galat; tanda `failure_notified_at` tetap terisi dan pesannya tetap terlihat di halaman Antrean pesan WhatsApp. Aturan hak tidak ditulis ulang di sini; ia memakai gate dan policy yang sudah ada ([backend.md](backend.md) §6.4).
5. Catatan pengiriman (waktu, jenis, nomor pengirim, nomor tujuan tersamar, status, percobaan, kode galat; tanpa isi pesan dan tanpa kode OTP) dan masa simpannya ("Pengiriman WhatsApp", bawaan 1 tahun): [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) dan [11-admin-settings/spec.md](../11-admin-settings/spec.md).
6. Jawaban layanan atas permintaan memasukkan pesan ke antrean yang hilang (waktu habis atau jawaban tidak dikenal) tidak boleh menghasilkan lonceng palsu atau kiriman ganda. Job mengulang permintaan sekali dengan `request_id` yang sama. Bila hasilnya masih tidak diketahui, pesan **belum** dicatat gagal dan **belum** dilonceng, dan tidak muncul di "Gagal terkirim" (jadi Kirim ulang tidak bisa); job lanjutan menanyakan lagi dengan `request_id`, pengirim, nomor, dan teks yang sama sesudah 1 menit, dan bila masih tidak diketahui sekali lagi 5 menit kemudian. Jawaban "diterima antrean" pada pengecekan sama dengan berhasil biasa (tanpa catatan gagal, tanpa lonceng). Penolakan pasti pada pengecekan pertama, atau pengecekan terakhir yang tidak berhasil (tidak diketahui atau ditolak), dicatat gagal dengan satu lonceng, dengan kode percobaan pertama supaya laporan akhir masih dapat mengoreksinya. Sebelum tiap pengecekan, bila catatan hasil apa pun untuk `request_id` itu sudah ada (laporan akhir layanan sudah tiba), pengecekan berhenti tanpa mengirim apa pun dan tanpa lonceng tambahan. Laporan akhir layanan adalah hasil yang sebenarnya bila ia berbeda dari catatan yang ditulis job karena jawaban tidak diketahui; baris lain tidak pernah diubah laporan apa pun ([backend.md](backend.md) §6.3 dan [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §2). **Batas:** bila gangguan layanan berlangsung lebih lama dari sekitar 6 menit padahal pesan sebenarnya sudah tersimpan, lonceng gagal kirim yang keliru masih mungkin; begitu pula bila galat tak terduga atau proses mati pada job lanjutan menutupnya lebih awal lewat `failed()`; statusnya dikoreksi laporan akhir, lonceng yang sudah berbunyi tidak ditarik.

### 4.9 Lonceng gangguan dan pemulihan sambungan nomor atau layanan WhatsApp

**Aturan yang disetujui.**

1. Sambungan satu sesi WhatsApp yang bermasalah lebih dari 3 menit berturut-turut menghasilkan satu notifikasi lonceng per kejadian: "WhatsApp <nomor utama / Cabang X> terputus sejak <jam>. <Kode OTP / Pemberitahuan cabang> tidak terkirim. Buka halaman WhatsApp."
2. Saat sambungan yang bermasalah tersambung kembali, satu notifikasi lonceng: "WhatsApp <nomor utama / Cabang X> tersambung kembali."
3. Penerima: nomor utama → semua Superadmin; nomor cabang → Admin cabang itu dan semua Superadmin. Pemulihan dikirim hanya ke penerima pemberitahuan masalahnya yang, saat pulih, akunnya masih ada dan aktif serta masih berhak mengelola nomor itu. Orang yang baru berhak sesudah pemberitahuan masalahnya tidak menerima pemulihan, dan penerima awal yang haknya sudah dicabut atau akunnya nonaktif atau dihapus juga tidak.
4. Payload tidak memuat nomor lengkap, isi pesan, atau kode OTP.
5. Laravel membaca status semua sesi setiap menit sesuai [12-whatsapp-service](../12-whatsapp-service/spec.md) §4.15. Saat peringatan dibuat, penerima ditentukan lewat `manage-whatsapp-main` atau `manage-whatsapp-branch` tanpa duplikat. Saat pulih, ID penerima awal diiris dengan akun yang masih ada dan aktif, lalu dengan hak yang sama (`manage-whatsapp-main` atau `manage-whatsapp-branch`) yang diperiksa saat itu; tidak ada aturan hak baru. Bila tidak ada penerima tersisa, tidak ada lonceng dan tidak ada galat, dan baris kejadian tetap ditutup. Tautan halaman WhatsApp mengikuti hak saat panel dibuka.
6. Layanan WhatsApp yang tidak menjawab lebih dari 3 menit berturut-turut menghasilkan satu lonceng per kejadian: "Layanan WhatsApp tidak menjawab sejak :jam. Kode OTP dan pemberitahuan tidak terkirim." Jam awal gangguan memakai zona klinik dengan format yang sama dengan nomor utama, yaitu `HH.mm` dan singkatan zona, misalnya `09.00 WIB`.
7. Penerima lonceng gangguan layanan adalah semua Superadmin dan Admin cabang berakun aktif yang lolos `view-whatsapp`, tanpa duplikat. Admin yang semua cabangnya nonaktif tetap menerima bila punya hak tersebut.
8. Saat layanan kembali menjawab, kirim satu lonceng "Layanan WhatsApp sudah berjalan kembali." hanya kepada penerima peringatan awal yang akunnya masih ada, aktif, dan lolos `view-whatsapp` pada saat pulih. Bila peringatan belum dibuat atau tidak ada penerima yang memenuhi syarat, gangguan ditutup tanpa lonceng pulih. Kedua lonceng layanan hanya menyimpan `message`. Tautannya mengikuti hak membuka halaman WhatsApp saat panel dibuka.

**Keadaan kode sekarang.** Lonceng sambungan dan lonceng layanan sudah ada di kode dan teruji.

### 4.10 Sesi dibatalkan atau berubah: saluran pemberitahuan

1. Perubahan jam, tanggal, atau status sesi selain menjadi Dibatalkan memberi notifikasi in-app `SessionChanged` kepada pemilik akun tiap pendaftaran terdampak (keadaan sekarang, [backend.md](backend.md) §6.2).
2. Pembatalan sesi memakai notifikasi tersendiri, `AppointmentCancelledWithSession`, satu per pendaftaran yang ikut batal; `SessionChanged` tidak ikut terkirim. Teksnya: "Pendaftaran {nomor} untuk {nama} dibatalkan karena sesi {hari, tanggal} {jam mulai}–{jam selesai} {zona} dibatalkan klinik. Silakan pilih sesi lain atau hubungi klinik." Contoh: "Pendaftaran BK-20261221-0003 untuk Siti Aminah dibatalkan karena sesi Senin, 21 Desember 2026 08.00–12.00 WIB dibatalkan klinik. Silakan pilih sesi lain atau hubungi klinik." Tanggal, jam, dan zona mengikuti zona cabang sesi. Bila jam dan status diubah dalam satu simpanan, yang disebut jam lama. Pendaftaran Selesai di sesi itu tidak diberi tahu. Membuka kembali sesi tidak memberi tahu pasien yang pendaftarannya sudah batal.
3. Daftar "pasien terdampak" di halaman sesi petugas menjadi cadangan untuk menghubungi pasien: tetap memuat pendaftaran yang batal karena sesi dibatalkan, dengan nomor HP dan tanda "tanpa akun", serta satu kalimat keterangan: "Pasien tanpa akun tidak mendapat notifikasi di website. Bila pesan WhatsApp tidak dikirim, hubungi lewat nomor HP." (D-858). Layar menampilkan semuanya. Aturan isi daftar milik [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak), tampilannya milik [03-schedule-sessions/ui.md](../03-schedule-sessions/ui.md).
4. WhatsApp untuk pembatalan dan perubahan sesi mengikuti pilihan pop-up petugas (§4.4 butir 3 dan 7, D-850, D-857): pasien yang dipilih Kirim, termasuk pasien tanpa akun yang ber-HP, mendapat pesan; pasien tanpa akun tidak mendapat notifikasi website. Petugas yang memilih Jangan kirim, atau mengecualikan pasien, memakai daftar terdampak untuk menghubungi pasien lewat nomor HP.

### 4.11 Pemberitahuan jadwal mundur

Kirim ulang pesan jadwal mundur mengikuti [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.19.

**Aturan yang disetujui.** Aturan jadwal mundur itu sendiri (siapa yang memasang, isian menit dan alasan, batas menit, hilang sendiri) dimiliki [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); tampilan di halaman antrean dan layar pasien dimiliki [05-queue/spec.md](../05-queue/spec.md) dan [04-booking/spec.md](../04-booking/spec.md). Tidak diulang di sini. Keadaan kode sekarang di akhir bagian ini.

1. **Website:** tanda jadwal mundur muncul otomatis lewat polling yang ada ([02-architecture.md](../../02-architecture.md) §Polling) saat tanda dipasang, diubah, atau dihapus.
2. **WhatsApp:** "jadwal mundur" adalah **jenis pemberitahuan WhatsApp baru** dalam rancangan WhatsApp yang sama dengan §4.4–§4.9, tanpa jalur kirim terpisah:
   - antrean pesan, jeda antarpesan, dan coba ulang langsung, +1 menit, +5 menit (§4.8 butir 1);
   - lonceng gagal kirim dan daftar "Antrean pesan WhatsApp" (§4.8 butir 3 dan 4);
   - nomor pengirim cabang, dan nomor utama bila cabang belum mengatur nomor (§4.7);
   - penerima mengikuti aturan penerima di §4.5.
3. **Pop-up petugas.** Setelah petugas menyimpan tanda jadwal mundur, tampil pop-up "Kirim pemberitahuan ke N pasien yang belum dilayani?":
   - pilihan bawaan "Kirim", diwujudkan sebagai tombol utama; fokus awal di judul pop-up, bukan di tombol;
   - petugas boleh memilih tidak mengirim ("Jangan kirim", Esc, atau tombol ×), dan bila memilih tidak mengirim tidak ada pesan WhatsApp;
   - klik di luar pop-up tidak menutupnya;
   - pop-up hanya memuat jumlah N dan pilihan kirim atau tidak, tanpa daftar pasien, pilihan penerima, atau kolom alasan;
   - bila Kirim gagal karena jaringan atau galat server, pop-up tetap terbuka dan bisa dicoba lagi;
   - pop-up muncul lagi saat petugas mengubah angka menit, sehingga petugas yang memutuskan agar pasien tidak dibanjiri pesan.
   Tampilan: [ui.md](ui.md) §3.3.
4. **Penerima:** pendaftaran pada sesi yang diberi tanda (dan pada sesi berikutnya dokter itu hari itu bila tanda diterapkan ke sana) yang berstatus Terdaftar, Terlambat, atau Menunggu.
5. **Isi pesan:** nama pasien, dokter, cabang, tanggal, perkiraan mundur N menit, dan kontak cabang. **Tanpa data medis dan tanpa alasan jadwal mundur.** Teks persis: §4.6 butir 6, "JADWAL MUNDUR".
6. Status Terlambat tetap tidak mengirim pesan (§4.4 butir 2); butir ini hanya untuk jadwal mundur.

7. Simpan dan Kirim adalah dua permintaan. Sesudah simpan, hanya sesi yang baru dipasangi tanda atau berubah menit yang ikut. Sesi yang dilewati, di luar hak petugas, disimpan dengan isi sama atau hanya berubah alasan atau catatan tidak ikut. N menghitung pendaftaran pada butir 4 termasuk pasien tanpa nomor. Bila N nol, pop-up tidak muncul.
8. Saat Kirim, server menghitung ulang penerima dan menit dari riwayat simpanan. Tanda harus masih aktif pada hari sesi dengan menit yang sama, tanpa penghapusan, pemasangan ulang atau perubahan menit sesudah riwayat itu. Perubahan alasan atau catatan saja tidak membatalkan riwayat. Sesi yang sudah tidak berlaku dilewati. Bila semuanya tidak berlaku, Kirim ditolak.
9. Anggota ber-HP dan akun induk menerima pesan tanpa ditanya. Nomor yang sama untuk satu pasien menerima satu pesan. Tiap peran penerima hanya dikirimi sekali per pendaftaran dan riwayat. Kirim berikutnya dapat menjangkau pasien baru atau peran yang belum dikirimi.

**Keadaan kode sekarang:**

- Tidak ada pemberitahuan keterlambatan dalam bentuk apa pun: `app/Actions/Queue/MarkLateAppointments.php` tidak memanggil `notify()` dan tidak ada kelas Notification untuk keterlambatan.
- Ringkasan polling membawa nomor sedang dilayani, sisa kuota, waktu server, dan menit jadwal mundur aktif (`app/Http/Resources/SessionSummaryResource.php:24-33`; `MyAppointmentStatusResource.php:20-25` menambah status dan nomor sendiri). Tandanya sudah tampil di layar (PK-30): halaman antrean petugas, kalender asisten, kartu "Antrean hari ini" dan detail pendaftaran pasien, jadwal publik, dan kartu sesi halaman mendaftar pasien; layar yang sudah ter-poll memakai polling yang ada, tanpa endpoint baru, dan tampilannya dimiliki [05-queue/ui.md](../05-queue/ui.md), [08-assistant-calendar/ui.md](../08-assistant-calendar/ui.md), dan [04-booking/ui.md](../04-booking/ui.md).
- Jenis pesan JADWAL MUNDUR dan penyusun teksnya tersedia. Tabel kaitan menyimpan menit yang dikirim dan riwayat pemicunya ([data.md](data.md) §1.2). Daftar Antrean pesan memberi label "Jadwal mundur" pada baris menunggu dan gagal. Server menyediakan hasil simpan dan aksi Kirim, dan halaman Antrean petugas menampilkan pop-up Kirim sesudah simpan ([ui.md](ui.md) §3.3). Pop-up teruji di Vitest, Feature, dan Browser ([tests.md](tests.md)).

## 5. Status & transisi

**Notifikasi in-app** (kolom `read_at`, [data.md](data.md) §1.1):

| Dari | Aksi | Ke | Catatan |
|---|---|---|---|
| (belum ada) | aksi bisnis pemicu (setelah commit) | Belum dibaca (`read_at` kosong) | §4.2 |
| Belum dibaca | tandai satu atau semua | Dibaca (`read_at` terisi) | tanpa toast |
| Dibaca | tandai lagi | Dibaca | `read_at` pertama tidak berubah |

Tidak ada transisi hapus atau arsip.

**Pemberitahuan WhatsApp** (aturan disetujui; status dan labelnya dimiliki [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §6, tidak diulang di sini):

| Dari | Peristiwa | Ke |
|---|---|---|
| Aksi pemicu selesai (atau kiriman otomatis) | pop-up "Kirim" atau kiriman otomatis | Antre di nomor pengirim |
| Antre | terkirim | Selesai |
| Antre | gagal | Coba ulang: langsung, +1 menit, +5 menit |
| Coba ulang | gagal pada percobaan terakhir | Gagal final → lonceng gagal kirim (§4.8) dan muncul di daftar antrean pesan |
| Gagal final | petugas berwenang memilih "Kirim ulang" | Antre |
| Pop-up | "Jangan kirim" | Tidak ada pesan |

## 6. Istilah & enum

| Istilah | Arti |
|---|---|
| Notifikasi | Pesan in-app per pengguna di tabel `notifications`; dilihat lewat lonceng |
| Lonceng | Definisi istilah komponen: [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md) §6 Lonceng dan Panel notifikasi. Perilaku domain: §4.3 |
| Panel notifikasi | Definisi istilah komponen: [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md) §6 Lonceng dan Panel notifikasi. Perilaku domain: §4.3 |
| Pemberitahuan WhatsApp | Pesan WhatsApp yang memberi tahu pasien perubahan pendaftaran (§4.4); berbeda dari OTP |
| Pop-up petugas | Pertanyaan saat petugas menyimpan aksi: kirim atau jangan kirim pesan WhatsApp (§4.4 butir 3) |
| Pratinjau penerima WhatsApp | Route baca yang memberi pop-up daftar nama pasien dan nomor tujuan sebelum petugas menyimpan (§4.4 butir 3 dan 8, D-853); pemilik route: [04-booking/backend.md](../04-booking/backend.md) dan [03-schedule-sessions/backend.md](../03-schedule-sessions/backend.md) |
| Penyusun pesan WhatsApp | Kelas yang mengisi teks sesuai jenis perubahan, data pendaftaran dan alasan petugas yang berlaku (§4.6). Cara pemakaian ada di [backend.md](backend.md) §6.3. |
| Kiriman otomatis | Pemberitahuan WhatsApp yang dikirim sistem tanpa pop-up (batal otomatis karena belum disetujui) |
| Gagal final | Pesan yang gagal pada percobaan terakhir (§4.8) |
| Jadwal mundur | Keterangan bahwa pelayanan sesi diperkirakan mundur sekitar N menit; definisi dan aturan: [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Pemberitahuan ke pasien: §4.11 |

Istilah "akun induk", "anggota keluarga": [01-auth-account/spec.md](../01-auth-account/spec.md). "Nomor utama", "nomor cabang", "antrean pesan": [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md). "Kontak bantuan": [11-admin-settings/spec.md](../11-admin-settings/spec.md).

**Jenis notifikasi in-app.** Nilainya adalah nama kelas lengkap yang tersimpan di kolom `type` (bukan enum PHP); daftar 18 kelas di §4.2 dan label teksnya di [backend.md](backend.md) §6.2.

**Jenis pesan WhatsApp.** Enum PHP `AppointmentWhatsappType` memuat delapan jenis pesan ([data.md](data.md) §1.2). Nilai JADWAL MUNDUR adalah `session_delayed`.

| Jenis di pesan | Dikirim saat | Alasan petugas ikut |
|---|---|---|
| DISETUJUI | Pendaftaran disetujui | Tidak (persetujuan tanpa isian alasan) |
| DITOLAK | Pendaftaran ditolak | Ya (alasan wajib) |
| DIPINDAHKAN | Jadwal dipindah, atau jam sesi berubah | Ya untuk pindah jadwal petugas (alasan wajib di semua jalur, [04-booking/spec.md](../04-booking/spec.md) §4); perubahan jam sesi: ya bila petugas mengisi Alasan (opsional) |
| DIBATALKAN (oleh petugas) | Petugas membatalkan | Ya (alasan wajib) |
| DIBATALKAN karena belum disetujui sebelum batas waktu | Pembatalan otomatis sistem | Tidak (tanpa petugas) |
| DIBATALKAN karena sesi dibatalkan | Sesi dibatalkan, pendaftaran aktif dibatalkan | Ya bila petugas mengisi Alasan (opsional) |
| TIDAK HADIR | Petugas menandai Tidak Hadir | Tidak (tanpa isian alasan) |
| JADWAL MUNDUR | Petugas menyimpan tanda jadwal mundur dan memilih "Kirim" di pop-up (§4.11) | Tidak (alasan jadwal mundur tidak dikirim) |

Sumber kolom "Alasan petugas ikut": [backend.md](backend.md) §7.2.

## 7. Keputusan & alasan

| Keputusan | Alasan |
|---|---|
| D-19 | Lonceng semua peran membuka panel di tempat dan halaman notifikasi pasien terpisah dihapus (jawaban user); alasan lain tidak tertulis di sumber. |
| D-28 (1) | Tabel `notifications` dibuat lewat migrasi bawaan Laravel di tiket jadwal; alasan tidak tertulis di sumber. |
| D-31 | Panel menempel di bawah lonceng, tetap di dalam layar, dan diperiksa pada 390, 768, dan 1440 piksel. Catatan user: tampilan panel (padding, jarak, posisi terhadap lonceng) harus benar-benar rapi. |
| DL-53 | Panel memakai prop Inertia opsional 20 terbaru dan POST untuk tandai dibaca, tanpa paginasi, agar tidak butuh API daftar tambahan dan panel tetap ringan. |
| D-103 | Perubahan sesi memberi notifikasi database kepada pendaftar terdampak. |
| D-125 | Pendaftaran Menunggu Persetujuan yang sesinya selesai dibatalkan otomatis dengan kunci dan pemeriksaan ulang per sesi, dengan event dan notifikasi. |
| D-156 | Hitungan belum dibaca memakai satu agregat SQL milik pengguna sesi (tanpa membaca isi) dan gerbang yang sama dengan halaman. |
| D-159 | Penandaan dibaca mencari notifikasi lewat relasi pemilik (UUID asing menghasilkan 404), prop panel opsional, redirect `back()` dengan flash `unread_count`, tanpa toast. |
| D-160 | Panel dibangun dari Radix Dialog dan lonceng memakai titik plus angka di `aria-label` karena design/03 lebih spesifik dan sejalan dengan aturan tanpa badge saturasi berteks putih. |
| D-32, DL-54 | Asisten meminta delegasi kepada dokter dan dokter diberi notifikasi lalu memutuskan, karena asisten membutuhkan cara resmi meminta izin (aturan alur delegasi milik [06-clinical-records/spec.md](../06-clinical-records/spec.md)). |
| D-172, D-173 | Notifikasi delegasi membawa nama asisten dan status, tanpa nama pasien; tujuan klik dihitung server dan hanya diberikan bila `viewAny` lolos. |
| D-175 (e), D-176 (e) | Keputusan perubahan medis memakai catatan keputusan wajib saat menolak, dan notifikasi pengajuan menuju daftar permintaan petugas. |
| D-188 (e), D-189 (e) | Notifikasi kontrol dikirim hanya saat ada perubahan nyata, tanpa tanggal atau catatan, dan tujuan klik hanya untuk pasien. |
| D-204 (h) | Notifikasi penerbitan kode reset dikirim setelah commit tanpa kode dan tanpa nama penerbit. |
| D-436 | Sesi dibatalkan membatalkan otomatis pendaftaran aktif, kuota kembali, dan pasien diberi tahu; alasan tidak tertulis di sumber. |
| D-453 | Semua perubahan status pendaftaran penting dikirim lewat WhatsApp; mengubah PRD "WhatsApp hanya OTP". Kutipan user: "seharusnya semua perubahan status terkait appointment pasien dikirimkan ke notifikasi whatsapp ...". Bagian pilihan pop-up untuk banyak pasien dipersempit D-567. |
| D-460 | Notifikasi permintaan delegasi membuka tab Permintaan; alasan tidak tertulis di sumber. |
| D-471 | Pola test "notifikasi setelah commit" ditulis di domain 03 dengan tautan dari domain 09; alasan tidak tertulis di sumber. |
| D-479 | Nomor kontak cabang yang kosong memakai kontak bantuan aplikasi. Kutipan user (permintaan fitur kontak bantuan): "tambahkan 1 fitur lagi untuk menghubungi superadmin deh, di halaman superadmin tambahkan kontak support". |
| D-480 | Pola teks pesan disetujui; alasan petugas ikut dikirim (pilihan user, bukan rekomendasi) dengan petunjuk di kolom Alasan; kegagalan memunculkan lonceng dan daftar; coba ulang langsung, +1, +5 menit. |
| D-481 | Pesan pemberitahuan dikirim dari nomor cabang; cabang belum diatur memakai nomor utama. Kutipan user: "saya mau setiap cabang bisa setup nomor nya sendiri juga". |
| D-482 | Lonceng otomatis bila sambungan bermasalah lebih dari 3 menit dan saat pulih; alasan tidak tertulis di sumber. |
| D-566 | Susunan lima jenis pesan tanpa contoh asli (DISETUJUI, DITOLAK, DIBATALKAN oleh petugas, DIBATALKAN karena sesi dibatalkan, TIDAK HADIR) dan teks JADWAL MUNDUR seperti di §4.6 butir 6 disetujui user, dengan jadwal pada dua baris di bawah jenis; alasan: keputusan user 13 Des 2026 (pola sama dengan contoh yang sudah disetujui, sehingga pesan seragam). |
| D-567 | Pop-up untuk aksi yang mengenai banyak pasien (setujui terpilih, Tandai Tidak Hadir terpilih, ubah jam sesi, dan batalkan sesi) muncul sekali dengan satu pilihan Kirim atau Jangan kirim dan petugas dapat mengecualikan pasien tertentu, mempersempit D-453: pada batalkan sesi pilihan tidak lagi berlaku sama untuk semua pasien terdampak (§4.4 butir 3); alasan: keputusan user 13 Des 2026 (satu pertanyaan cukup, tetapi petugas perlu bisa menahan pesan untuk pasien tertentu, mis. yang sudah dihubungi langsung). |
| D-568 | Isian Alasan pada ubah jam sesi dan batalkan sesi opsional; bila diisi ikut ke WhatsApp dengan petunjuk "jangan tulis hal medis", bila kosong pesan tanpa baris Alasan; alasan: keputusan user 13 Des 2026 (alasan membantu pasien memahami perubahan, tetapi tidak boleh memaksa petugas menulis saat keadaan mendesak). |
| D-646 | Alasan pembatalan karena sesi berbunyi "Sesi dibatalkan oleh klinik." dan teks notifikasi website pembatalan sesi seperti di §4.10 butir 2; alasan: keputusan user 16 Des 2026 (pasien langsung tahu sesi mana yang batal dan apa yang bisa dilakukan). |
| D-525 | Jadwal mundur diberitahukan ke website lewat polling yang ada dan ke WhatsApp sebagai jenis pemberitahuan baru dalam rancangan WhatsApp yang sama (disetujui tim dokumen A), ditawarkan lewat pop-up bawaan "Kirim" yang muncul lagi saat angka diubah, agar petugas yang memutuskan dan pasien tidak dibanjiri pesan; isi tanpa data medis dan tanpa alasan. Aturan jadwal mundur: D-520 di [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). |
| D-840 | Bila kedua nomor kontak kosong, pesan ditutup dengan “atau hubungi petugas klinik.” agar pasien tetap tahu siapa yang dapat dihubungi, selaras dengan pesan OTP (keputusan user 18 Des 2026, melengkapi D-479). |
| D-841 | Setiap pesan WhatsApp pemberitahuan dicatat di tabel kaitan `appointment_whatsapp_messages` (`request_id`, pendaftaran, jenis perubahan, peran penerima, nomor tersamar, peminta, potret status dan jadwal; tanpa isi pesan dan nomor lengkap); kolom dan aturan di [data.md](data.md) §1.2; alasan: "Kirim ulang" menyusun ulang pesan dari data pendaftaran dan menolaknya bila pendaftaran sudah berubah (keputusan user 18 Des 2026), dan lonceng gagal kirim perlu tahu pendaftaran dan penerimanya; kolom `failure_notified_at` untuk satu lonceng per pesan. |
| D-842 | Pesan dikirim lewat job `SendAppointmentWhatsapp` (terdaftar sesudah commit, payload terenkripsi, `tries = 1`); coba ulang langsung, +1, +5 menit dikerjakan layanan WhatsApp, bukan Laravel; layanan yang menolak antrean dicatat gagal dan dilonceng tanpa melempar ulang, agar tidak ada failed job yang dicoba lagi tanpa batas (jawaban antrean yang tetap tidak pasti dicek lagi lewat job lanjutan terjadwal, bukan lewat pengulangan Laravel, D-976); jalur teknis di [backend.md](backend.md) §6.3; alasan: kegagalan harus tercatat jujur dan perubahan pendaftaran tetap tersimpan (D-480). |
| D-843 | Lonceng gagal kirim memakai kelas `AppointmentWhatsappFailed` dengan tautan `staff.appointments.show`, dibunyikan sekali per `request_id` lewat penanda di baris kaitan dan satu jalur bersama untuk job dan laporan gagal final (kait di `RecordWhatsappFinalResult`, izin orchestrator); petugas peminta yang akunnya sudah dihapus membuat lonceng jatuh ke dokter dan asisten aktif cabang itu; rincian di [backend.md](backend.md) §6.4. |
| D-844 | Teks tujuh jenis perubahan pendaftaran disimpan di `lang/id/whatsapp-notifications.php` dan disusun oleh `AppointmentWhatsappMessage` agar pemicu dan Kirim ulang dapat memakai pola yang sama dari data pendaftaran tersimpan. |
| D-845 | Petunjuk "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." tampil sebagai teks bantu kedua di kolom Alasan (tolak, batal oleh petugas, pindah jadwal oleh petugas, ubah jam sesi) hanya bila Kirim terpilih dan sedikitnya satu penerima punya nomor; petunjuk privasi lama di dialog itu tetap tampil dan `aria-describedby` berurutan galat, petunjuk lama, petunjuk WhatsApp; teksnya satu konstanta; rincian di [ui.md](ui.md) §3.3. Alasan: petugas hanya diingatkan saat alasan benar-benar akan sampai ke pasien. |
| D-846 | Field pop-up WhatsApp pada FormRequest: aksi satu pendaftaran memakai `whatsapp_send` (wajib) dan `whatsapp_recipient` (opsional); aksi banyak pasien menambah `whatsapp_excluded_ids` dan `whatsapp_recipients` (kunci id pendaftaran); ubah jam sesi memakai `whatsapp_send` (wajib hanya bila ada pendaftaran terdampak, D-856), dua field itu tanpa batas `in:ids`, dan `whatsapp_reason`. Pilihan dibawa nilai `WhatsappSendChoice` yang menjadi argumen terakhir Action dan menyusun serta mendaftarkan pesan lewat `queueFor`. Pembatalan dan pindah jadwal oleh pasien tidak menerima pilihan (pilihan kosong, tidak mengirim); memanggil jalur petugas tanpa pilihan, atau jalur pasien dengan pilihan, adalah kesalahan program (`LogicException`), bukan galat isian. Tujuan: nama field tidak bisa berbeda antara halaman dan server. |
| D-847 | Pilihan Kirim / Jangan kirim dipasang sebagai fieldset "Pesan WhatsApp ke pasien" di dalam dialog konfirmasi aksi yang sudah ada (satu tombol utama), dan dialog baru `WhatsappSendDialog` dipakai untuk aksi yang belum punya dialog (Setujui satu pendaftaran, ubah tanggal/jam sesi); daftar penerima dari route pratinjau D-853, mode banyak pasien dengan kotak centang "Kirim ke {nama}", tombol utama nonaktif selama pratinjau memuat atau gagal bila Kirim terpilih; kata layar petugas ditetapkan mandor (keputusan orchestrator G5 butir 4) dan tercatat di [ui.md](ui.md) §4. Alasan: petugas melihat siapa yang dikirimi sebelum menyimpan, tanpa pop-up bertumpuk. |
| D-848 | Untuk anggota keluarga ber-HP, pilihan penerima "Anggota saja" / "Anggota dan akun induk" berbawaan "Anggota dan akun induk" (`member_and_account`). Bawaan ini sama dengan penerima kiriman otomatis (`AppointmentWhatsappRecipients`: anggota lalu akun induk); ditetapkan mandor di spec paket, alasan lain tidak tertulis di sumber. |
| D-849 | Setujui pendaftaran pengganti dari ubah jadwal oleh pasien mengirim satu pesan DISETUJUI untuk pendaftaran pengganti; pendaftaran asal yang digantikan tidak mendapat pesan. Alasan: pasien hanya menunggu keputusan atas jadwal barunya. |
| D-850 | Ubah tanggal atau jam sesi mengirim pesan DIPINDAHKAN ke setiap pemakai kuota terdampak (kelompok yang sama dengan penerima notifikasi `SessionChanged`, D-639: Tidak Hadir dan Dibatalkan tidak ikut), ke jadwal sesi yang sudah berubah, kecuali pasien yang dikecualikan petugas; `whatsapp_reason` ikut sebagai Alasan bila terisi. Perubahan yang hanya mengubah kuota atau status (selain Dibatalkan) tidak mengirim pesan. |
| D-851 | Tabel kaitan `appointment_whatsapp_messages` disimpan selamanya beserta isinya (alasan petugas dan nomor tersamar) dan tidak ikut pembersihan masa simpan; alasan: keputusan user 19 Des 2026. Aturan masa simpan: [04-security-privacy.md](../../04-security-privacy.md) §Kelompok dan masa simpan. |
| D-852 | Penyusun menghapus satu titik di akhir alasan setelah memangkas spasi tepi agar titik dari petugas dan titik dari pola pesan tidak muncul berurutan. |
| D-853 | Dua route baca pratinjau penerima untuk pop-up: `POST /staff/appointments/whatsapp-recipients` (`staff.appointments.whatsapp-recipients`, id 1 sampai batas halaman terbesar, `action` setujui/tolak/batal/pindah/Tidak Hadir; izin `queue.manage` untuk Tidak Hadir, selain itu `appointments.manage`; id di luar lingkup dibuang dan hanya dihitung sebagai `not_found_count`) dan `GET /staff/sessions/{session}/whatsapp-recipients?change=time\|cancel` (`staff.sessions.whatsapp-recipients`, otorisasi sama dengan ubah sesi). Isi tanpa data klinis; nomor utuh dalam bentuk tersimpan dan dibentuk tampilannya oleh halaman. Memakai limiter bernama sendiri `whatsapp-recipient-preview` (60 per menit per pengguna, `clinic.whatsapp_recipient_previews_per_minute`) agar tidak memakan jatah polling; route baca staf lain tidak dibatasi. |
| D-854 | Alasan petugas (tolak, batal oleh petugas, pindah jadwal, ubah jam sesi) disimpan di kolom `reason` tabel kaitan agar pesan dapat disusun ulang dari data tersimpan. |
| D-855 | Aksi petugas yang memilih Kirim untuk anggota keluarga ber-HP tanpa pilihan penerima gagal dengan galat pada `whatsapp_recipient` dan seluruh transaksi aksi dibatalkan; di aksi banyak pasien baris itu dilewati dengan alasannya dan baris lain tetap diproses. Teks galat: "Pilih penerima pesan WhatsApp untuk :name." |
| D-856 | Simpanan sesi yang mengubah tanggal atau jam dan punya pendaftaran terdampak tetapi tanpa `whatsapp_send` ditolak dengan galat pada `whatsapp_send`: "Pilih Kirim atau Jangan kirim untuk pesan WhatsApp." Sesi tanpa pendaftaran terdampak, atau simpanan yang tidak mengubah tanggal atau jam, tidak mewajibkannya. |
| D-857 | Batalkan sesi yang masih punya pendaftaran aktif memakai pop-up Kirim WhatsApp yang sama dengan ubah jam sesi: satu pop-up "Beri tahu {N} pasien tentang pembatalan sesi?" berisi semua pasien yang ikut batal (status Menunggu Persetujuan, Terdaftar, Terlambat, Menunggu), satu pilihan Kirim atau Jangan kirim, kotak per pasien untuk mengecualikan, dan Alasan opsional (`whatsapp_reason`, maksimal 255) yang hanya ikut ke WhatsApp dan tersimpan di kolom `reason` kaitan; alasan pembatalan di website tetap "Sesi dibatalkan oleh klinik." (D-646) dan notifikasi website tidak berubah. `SaveSession` mewajibkan `whatsapp_send` (galat `appointments.whatsapp_send_required`) bila sesi dibatalkan dan ada pendaftaran yang ikut batal, dan membuat pesan DIBATALKAN karena sesi dibatalkan per pendaftaran yang dipilih dengan jadwal sebelum simpanan (jam lama bila jam dan status diubah bersamaan, sama dengan notifikasi website, §4.10 butir 2); perubahan jam yang menyertai pembatalan tidak membuat pesan DIPINDAHKAN, dan membuka kembali sesi tidak membuat pesan. Anggota ber-HP tanpa pilihan penerima menggagalkan seluruh simpanan (D-855). Alasan: keputusan orchestrator G5 butir 3 dan 20 Des 2026 (petugas memutuskan kirim atau tidak untuk tiap pasien, dan pasien yang sesinya batal harus tahu jadwal yang mereka kenal). Rincian di [backend.md](backend.md) §6.3 dan [ui.md](ui.md) §3.3. |
| D-858 | Mengubah sebagian D-645: kalimat keterangan di daftar pasien terdampak sesi petugas berbunyi "Pasien tanpa akun tidak mendapat notifikasi di website. Bila pesan WhatsApp tidak dikirim, hubungi lewat nomor HP." (syarat tampil tetap: sedikitnya satu baris tanpa akun); §4.10 butir 3 dan 4 diselaraskan. Alasan: keputusan orchestrator 20 Des 2026; pembatalan dan perubahan sesi kini dikirim lewat WhatsApp sesuai pilihan petugas, sehingga kalimat "belum diberi tahu otomatis" tidak benar lagi. Teks petugas milik [03-schedule-sessions/ui.md](../03-schedule-sessions/ui.md) §4. |
| D-859 | Galat tak terduga yang menggagalkan job `SendAppointmentWhatsapp` juga memicu lonceng melalui jalur D-843 bila kaitan pesan masih ada. Job tetap tercatat gagal. Alasannya, galat tak terduga juga dapat membuat pesan tidak terkirim dan §4.8 mengharuskan petugas diberi tahu. |
| D-920 | Gunakan gate pengelolaan nomor sebagai satu sumber hak. Simpan ID penerima peringatan agar pemulihan hanya mencapai orang yang sama sesuai §4.9; haknya diperiksa lagi saat pulih (D-975). |
| D-921 | `WhatsappConnectionProblem` dan `WhatsappConnectionRestored` hanya menyimpan `message` agar data akun tidak tersebar. Tautan ke halaman WhatsApp mengikuti `view-whatsapp` agar sesuai hak saat ini. |
| D-922 | Jam mengikuti format jam dan zona di [panduan teks](../../design/05-ux-writing.md) §15, zona cabang atau zona klinik untuk nomor utama. Gunakan istilah “nomor utama” dan nama cabang apa adanya karena sudah memuat “Cabang”. Teks ditempatkan di `lang/id/whatsapp-connection-alerts.php` agar terpisah dari perubahan antrean. |
| D-930 | Simpan dan Kirim terpisah agar pilihan tidak mengirim tetap mempertahankan tanda. Flash membawa sesi asal, id riwayat dan jumlah. Server memeriksa sendiri data Kirim. Riwayat yang tidak pernah ditawarkan untuk sesi asal atau sesi berikutnya yang berhak dikelola ditolak 404, termasuk sesi lebih awal dan riwayat tanpa perubahan menit. |
| D-931 | Periksa ulang tanda aktif dan riwayat pengubah menit terakhir agar kabar basi tidak dikirim, termasuk bila angka yang sama dipasang ulang. |
| D-932 | Jumlah pada tawaran mencakup semua pendaftaran Terdaftar, Terlambat dan Menunggu karena nomor baru diperiksa saat Kirim. Tanpa calon penerima tidak ada tawaran. |
| D-933 | Batasi tawaran pada sesi yang berubah menit agar pasien tidak dibanjiri pemberitahuan saat alasan saja berubah atau tanda diterapkan ke sesi berikutnya. |
| D-934 | Kunci dokter lalu sesi menurut id sebelum bacaan biasa. Periksa kaitan per pendaftaran, riwayat dan peran agar dua petugas yang menekan Kirim bersamaan tidak menggandakan pesan. |
| D-935 | Sesuai keputusan pengguna 18 Desember 2026, anggota ber-HP dan akun induk menerima pesan tanpa pilihan tambahan agar pop-up hanya meminta keputusan Kirim. |
| D-936 | Jenis pesan WhatsApp kedelapan bernilai `session_delayed` (`AppointmentWhatsappType::SessionDelayed`), dengan label "Jadwal mundur" di halaman Antrean pesan. Baris kaitan menyimpan menit yang dikirim (`delay_minutes`) dan riwayat jadwal mundur yang memicunya (`session_delay_history_id`). Keduanya kosong untuk tujuh jenis lain. Penyusun menerima menit sebagai argumen dan melempar galat bila jenis ini disusun tanpa menit positif atau bila jenis lain menerima menit. Teks §4.6 butir 6 memuat `<menit_mundur>`. Kirim ulang dan pencegah kiriman ganda membutuhkan menit dan riwayat asal tanpa menyimpan alasan jadwal mundur (§4.11 butir 5). |
| D-938 | Pop-up pemberitahuan jadwal mundur hanya memuat jumlah N dan pilihan Kirim atau Jangan kirim, tanpa daftar pasien (keputusan user 18 Desember 2026). Fokus awal di judul, bukan di "Kirim" atau "Jangan kirim", karena pop-up terbuka tepat sesudah petugas menekan Simpan: bila Enter tertekan dua kali dan fokus di "Kirim", pesan terkirim ke pasien dan tidak bisa ditarik, sedangkan fokus di "Jangan kirim" menghilangkan kesempatan mengirim. "Kirim" dipilih sebagai tombol utama untuk mewujudkan pilihan bawaan. Klik di luar tidak menutup pop-up; Esc dan tombol × menutup dan berarti tidak mengirim, kecuali selama Kirim berjalan: saat itu "Jangan kirim" nonaktif dan Esc serta × tidak menutup, supaya pop-up tidak hilang di tengah permintaan yang tidak bisa ditarik dan petugas tidak keliru mengira pesan tidak jadi dikirim. Sesudah Kirim selesai atau gagal, termasuk jaringan putus, semuanya normal lagi. Bila Kirim gagal karena jaringan atau galat server, pop-up tetap terbuka dan bisa dicoba lagi, karena server menolak kiriman ganda sehingga percobaan kedua aman; fokus kembali ke judul, sama dengan fokus awal, sehingga Enter berulang tidak langsung mengirim lagi. Sesudah menutup, apa pun pilihannya, fokus kembali ke "Ubah" seperti sesudah simpan biasa. |
| D-939 | [Teks petugas](../05-queue/backend.md#7-kode-galat--pesan) membedakan jumlah pasien yang mendapat pesan, nomor yang belum ada, riwayat basi dan kiriman ganda. Bila semua calon penerima telah dipanggil tetapi tanda masih aktif, peringatan menjelaskan mengapa tidak ada pesan yang dikirim. Di dalam pop-up, kalimat akibat berbunyi "Pasien menerima perkiraan menit mundur lewat WhatsApp, tanpa alasan." (sejalan dengan kalimat dialog jadwal mundur untuk pasien) dan galat jaringan atau server berbunyi "Gagal mengirim pemberitahuan. Periksa koneksi lalu coba lagi." (pola teks galat jaringan yang sudah dipakai halaman lain). |
| D-968 | Lonceng gagal kirim (§4.8 butir 3) dipersempit untuk pesan yang ditutup karena aplikasi menjawab "tidak boleh": tanpa lonceng bila kabarnya sudah tidak berlaku, tetap satu lonceng untuk nomor kosong atau berganti dan untuk DISETUJUI atau DIPINDAHKAN yang pasiennya tidak pernah menerima kabar yang benar; aturan dan alasan di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §7. |
| D-970 | Kalimat §4.4 butir 2 selaras dengan D-970 di [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §7: Terlambat tidak memicu pesan, tetapi tidak membatalkan kabar DISETUJUI atau DIPINDAHKAN yang sudah antre. |
| D-946 | Lonceng gagal kirim (§4.8 butir 4) hanya sampai ke peminta yang saat lonceng dibuat masih ada, aktif, dan masih berhak (boleh melihat pendaftaran itu sebagai petugas, atau boleh mengelola WhatsApp cabang sesi pesan); selain itu lonceng dialihkan ke dokter dan asisten praktik itu yang akunnya aktif (penugasan aktif dan akun aktif; akun nonaktif tidak menerima), dan bila tidak ada penerima sama sekali tidak ada lonceng dan tanpa galat. Alasan: keputusan user 23 Des 2026; lonceng memuat nama pasien. |
| D-947 | Pengecualian atas §4.2 butir 1: lonceng gagal kirim serta lonceng gangguan dan pemulihan sambungan nomor dan layanan WhatsApp ditulis langsung di dalam transaksi yang menyimpan tandanya, bukan lewat `DB::afterCommit`; notifikasi lain tetap sesudah commit. Alasan: tujuan aturan "sesudah commit" (tidak ada lonceng untuk perubahan yang batal) tetap terpenuhi karena salurannya hanya `database` pada koneksi yang sama, sehingga baris lonceng ikut batal bila transaksi batal; sedangkan dengan `afterCommit` tanda bisa tersimpan sementara lonceng tidak pernah ada (proses mati sesudah commit) dan tidak ada yang mengulang. Diputuskan orchestrator 23 Des 2026. |
| D-948 | Job `SendAppointmentWhatsapp` mengulang `enqueueMessage` satu kali dengan `request_id`, pengirim, nomor, dan teks yang sama bila jawaban pertama tidak diketahui (waktu habis, atau jawaban yang tidak dikenal); penolakan pasti dicatat gagal langsung. Laporan akhir layanan adalah sumber kebenaran hanya atas catatan yang ditulis job karena jawaban tidak diketahui (`failed` dengan `error_code` `connection_failed` atau `unexpected_response`, kode yang tidak pernah dipakai layanan): ia memperbarui kolom hasil catatan itu; baris lain tidak pernah diubah laporan apa pun. Bila pengulangan juga gagal, pesan belum dicatat gagal; pengecekan lanjutan (D-976) yang menulis catatan, dengan kode percobaan pertama (yang tidak diketahui) supaya catatan itu tetap bisa dikoreksi. Alasan: jawaban layanan yang hilang tidak boleh menghasilkan lonceng palsu atau kiriman ganda; laporan akhir layanan adalah hasil yang sebenarnya. Diputuskan orchestrator 23 Des 2026. |
| D-975 | Lonceng sambungan pulih hanya dikirim ke penerima peringatan yang saat pulih akunnya aktif dan masih berhak mengelola nomor itu (§4.9 butir 3 dan 5); orang yang baru berhak sesudah peringatan tidak menerimanya, dan tanpa penerima tersisa tidak ada lonceng dan tidak ada galat. Mengganti D-920 pada kalimat "meski pengelola berubah". Alasan: keputusan user 23 Des 2026 atas temuan tinjauan PR #80; lonceng memuat nama cabang dan keadaan sambungannya, sehingga mantan pengelola yang aksesnya sudah dicabut tidak boleh terus menerimanya. |
| D-976 | Jawaban antrean yang masih tidak diketahui sesudah pengulangan langsung (D-948) tidak lagi langsung menjadi gagal dan lonceng: job lanjutan `ConfirmAppointmentWhatsappQueued` (tanpa `release()`, tanpa `sleep`, `$tries = 1` seperti D-842, payload terenkripsi) menanyakan lagi dengan `request_id`, pengirim, nomor, dan teks yang sama sesudah 1 menit, lalu sekali lagi sesudah 5 menit; gagal dan satu lonceng baru dicatat bila pengecekan terakhir tidak berhasil (tidak diketahui atau ditolak) atau bila pengecekan pertama ditolak pasti (4xx selain 401). Catatan gagal dan lonceng lewat satu pembantu bersama yang menulis hanya bila belum ada catatan hasil apa pun untuk `request_id` itu. Penolakan pasti dan kegagalan `sessions()` pada percobaan pertama, serta OTP, tidak berubah. Alasan: keputusan user 23 Des 2026 atas temuan tinjauan PR #80; sebelum ini pesan yang mungkin sudah tersimpan langsung masuk "Gagal terkirim" dan Kirim ulang diterima, sehingga pasien bisa menerima dua kali (§4.8 butir 6). Rincian di [backend.md](backend.md) §6.3. |
| D-953 | Pada ubah jam sesi dan batalkan sesi, server menghitung ulang penerima saat Simpan dan mengirim ke semua pendaftaran terdampak kecuali yang dikecualikan petugas (§4.4 butir 10); simpanan ditolak tanpa mengubah apa pun bila ada anggota keluarga ber-HP tanpa pilihan penerima, dan petugas membuka ulang pop-up. | Pasien yang disetujui di antara pratinjau dan Simpan ikut berubah jam atau batal sehingga harus dikabari, dan melewatinya membuat pasien datang di jam lama; keputusan orchestrator atas temuan tinjauan gabungan 23 Des 2026. |
| D-1140 | Keputusan user 26 Des 2026 menetapkan ambang lebih dari 3 menit, satu lonceng gangguan dan satu lonceng pulih per kejadian layanan, penerima Superadmin dan Admin cabang berakun aktif, serta teks pada §4.9. |
| D-1144 | Gunakan `view-whatsapp` dan status akun aktif saat menentukan penerima gangguan dan pemulihan layanan agar lonceng mengikuti hak membuka halaman WhatsApp, termasuk untuk Admin yang memegang cabang nonaktif. |

## 8. Hal terbuka

Nomor OQ dan teks resminya di [../../09-open-items.md](../../09-open-items.md) §OQ; butir bernomor ditautkan di tiap butir.

1. **LIVE-01 "status antrean":** PRD menyebut notifikasi status antrean; kode tidak punya kelas Notification untuk check-in, panggil, selesai, atau Terlambat (§4.2 butir 6). Belum diputuskan apakah kebutuhan itu dipertahankan sebagai notifikasi atau cukup lewat polling. [OQ-131](../../09-open-items.md#oq-131).
2. **Dampak privasi pengiriman nama pasien, jadwal, dokter, cabang, dan alasan petugas lewat WhatsApp** dari nomor klinik atau cabang: dicatat di [04-security-privacy.md](../../04-security-privacy.md) §Privasi (milik domain B); teks persetujuan data tidak diubah (§4.4 butir 9).
3. Mekanisme deteksi sambungan mengikuti §4.9 butir 5. Angka jeda antarpesan per nomor: keputusan teknis saat tiket ([12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §8).
4. **Ukuran titik lonceng belum dibaca:** kode memakai 10 px (`size-2.5`, `resources/js/components/notifications/notification-bell.tsx:157`), sedangkan aturan yang diputuskan menyebut 8 px (lihat §7); judul test Vitest `notification-bell.test.tsx:149` juga menyebut "8px" padahal hanya memeriksa substring `size-2`. Belum diputuskan ukuran yang berlaku. [OQ-132](../../09-open-items.md#oq-132).
