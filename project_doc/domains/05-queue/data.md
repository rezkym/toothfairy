# Antrean — data

| Kunci | Isi |
|---|---|
| Tujuan | Menunjukkan letak data antrean dan batas transaksi untuk perubahan status atau posisi. |
| Sumber kebenaran | `app/Models/AppointmentSession.php`, `app/Models/Appointment.php`, `app/Actions/Queue/`, `database/migrations/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [backend](backend.md), [model data lintas domain](../../03-data-model.md) |

## 1. Tabel milik domain

Tidak ada.

| Data yang dipakai antrean | Pemilik struktur |
|---|---|
| `appointment_sessions.current_appointment_id` dan `queue_version` | [Sesi](../03-schedule-sessions/data.md#1-tabel-milik-domain) |
| `appointments.queue_number`, `sort_order`, `checked_in_at`, `status`, `approved_at` dan `appointment_events` | [Pendaftaran](../04-booking/data.md#1-tabel-milik-domain) |
| `doctors.late_after_minutes` | [Akses organisasi](../02-access-organization/data.md#1-tabel-milik-domain) |
| `visits.started_at` dan `finished_at` | [Rekam medis](../06-clinical-records/data.md#1-tabel-milik-domain) |
| Jadwal mundur aktif per sesi, riwayat pasang/ubah/hapus dan jam mulai praktik sebenarnya (rancangan; belum ada di aplikasi; nama tabel dan kolom ditetapkan saat tiket) | [Sesi](../03-schedule-sessions/data.md#1-tabel-milik-domain) |

## 2. Invarian

- Paparan respons antrean memakai versi sesi `queue_version`. Simpan pointer, versi, event status atau posisi, dan perubahan pendaftaran sesuai transaksi di §3. Pointer yang dipakai untuk ringkasan publik harus cocok dengan sesi dan pemeriksaan aktif. Lihat [payload](backend.md#5-resource--props-inertia).
- Nomor antrean unik per sesi. `AppointmentSession::nextQueueNumber()` menghitung maksimum `queue_number` pada sesi + 1. Persetujuan dan pendaftaran petugas yang langsung disetujui mengisi `queue_number` dan `sort_order` dengan nilai ini dalam transaksi pemilik [pendaftaran](../04-booking/data.md#3-transaksi--locking). Pengurutan dan pemulihan hanya memindahkan posisi.
- Asal perubahan status dan posisi disimpan lewat `RecordAppointmentEvent`. Keterlambatan otomatis memakai aktor kosong. Pemulihan di tengah antrean memberi alasan pada event untuk baris yang bergeser.
- Perhitungan jumlah terisi berasal dari status yang memakai kuota; Tidak Hadir tidak termasuk (D-639). Aturan Tidak Hadir dan keputusan pemulihan tercatat di [spec §4](spec.md#tidak-hadir-dan-pemulihan).
- Pemulihan dari Tidak Hadir ditolak jika pasien memiliki pendaftaran aktif lain yang beririsan, sesuai [aturan pendaftaran](../04-booking/spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Himpunan status yang dihitung sebagai aktif didefinisikan di sana dan berbeda dari himpunan pemakai kuota. Pemulihan ke sesi yang kuotanya sudah penuh meminta `confirm_full_session` (D-640).
- Jam mulai praktik sebenarnya sebuah sesi diisi hanya oleh Panggil pertama pada sesi itu dan tidak diubah oleh Panggil berikutnya. Letak kolom dan aturan datanya dimiliki [data sesi](../03-schedule-sessions/data.md#2-invarian). Keadaan sekarang: kolom itu belum ada. Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
- Pada satu waktu, satu dokter punya paling banyak satu pendaftaran `in_service` di semua sesinya, dan satu pasien paling banyak satu pendaftaran `in_service` di semua sesi dan cabang. Aturan lengkap: [spec §4](spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien). Dijaga `StartAppointmentService` saat Panggil di bawah kunci dokter, sesi, dan pasien (§3), tanpa indeks atau kolom baru; pointer `current_appointment_id` dan `queue_version` tetap per sesi.

## 3. Transaksi & locking

- Aksi mutasi membuka `DB::transaction()` dan mengunci baris sesi dengan `lockForUpdate()` sebelum membaca data pendaftaran yang akan dipakai (Panggil mengunci dokter lebih dulu dan pasien sesudah sesi, lihat butir penserialan lintas sesi di bawah). Gate diperiksa terhadap konteks yang dibaca ulang. Transisi ilegal menghentikan aksi tanpa memperbarui status, versi, pointer atau event.
- Panggil berikutnya memilih baris Menunggu setelah kunci sesi didapat. Panggil satu pasien juga memeriksa keadaan pemeriksaan aktif terhadap pendaftaran sesi terkunci. Kunjungan yang dibuat dan pointer sesi ikut transaksi panggil. Penyelesaian mengubah status, waktu selesai dan pointer dalam satu transaksi, termasuk event dan versi.
- Setiap aksi check-in, panggil, selesai, Tidak Hadir, dan pemulihan yang berhasil menaikkan `queue_version` sekali. Urut ulang menaikkan versi sekali setelah memvalidasi himpunan ID dan menulis perubahan, termasuk bila urutan sah menghasilkan posisi yang sama. Evaluasi saat ini menaikkan versi satu kali per pendaftaran yang ditandai Terlambat dalam transaksi sesi. Aksi massal menjalankan transaksi aksi untuk setiap pendaftaran secara terpisah, dengan hasil parsial.
- Panggil yang pertama pada sesi mengisi jam mulai praktik sebenarnya dalam transaksi Panggil yang sama, di bawah kunci sesi (aturan yang diputuskan; belum ada di aplikasi). Pasang, ubah dan hapus jadwal mundur menaikkan `queue_version` sekali supaya perubahannya ikut polling; transaksinya dimiliki [domain 03](../03-schedule-sessions/data.md#3-transaksi--locking).
- Lock sesi menserialkan pengurutan dan pemulihan dengan panggil berikutnya. Panggilan membaca urutan yang sudah tersimpan saat lock didapat. Pemulihan di tengah sesi memindahkan baris setelah acuan dalam transaksi yang sama dengan perubahan pasien yang dipulihkan.
- **Penserialan lintas sesi (D-638).** Dua Panggil paralel untuk dokter yang sama, atau untuk pasien yang sama, di sesi berbeda tidak lolos bersamaan ([spec §4](spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien)). `StartAppointmentService` dan `CallNextAppointment` mengikuti urutan kunci global D-631 ([pendaftaran §3](../04-booking/data.md#3-transaksi--locking)): baris `doctors` lebih dulu, lalu sesi, lalu baris `patients` pasien yang dipanggil, lewat `StartAppointmentService::lockForCall`. Ketiganya dipasang sebelum bacaan biasa mana pun (eager load dan Gate termasuk), karena bacaan biasa pada MySQL REPEATABLE READ membuka snapshot yang tidak melihat Panggil paralel yang di-commit selama menunggu kunci; dua pemeriksaan lintas sesi dibaca sesudahnya. Id dokter dibaca dari sesi sebelum transaksi (bacaan biasa di luar transaksi tidak membuka snapshot). `CallNextAppointment` membaca pasien Menunggu pertama (kandidat) di luar transaksi karena baris pasien harus terkunci sebelum bacaan lain dan bacaan mengunci pada `appointments` tidak dipakai (gap lock, [pendaftaran §3](../04-booking/data.md#3-transaksi--locking)); setelah kunci, pilihan dibaca ulang dan putaran diulang bila berbeda dari kandidat. Pengecualian atas butir pertama §3: Panggil mengunci dokter sebelum sesi, sedangkan aksi antrean lain hanya mengunci sesi.
- Aturan umum [transaksi, locking dan FK sirkular](../../03-data-model.md) tetap berlaku.

## 4. ERD mermaid domain

Relasi yang dibaca atau ditulis oleh antrean. Definisi kolom dan FK lengkap ada di pemilik tabel pada §1. Tabel jadwal mundur (rancangan) belum ada di aplikasi dan tidak digambar di ERD ini; relasinya hanya ke `appointment_sessions` dan `users`, dan digambar di [domain 03](../03-schedule-sessions/data.md#4-erd-mermaid-domain) saat tabelnya ditetapkan.

```mermaid
erDiagram
    doctors ||--o{ appointment_sessions : menaungi
    appointment_sessions ||--o{ appointments : memuat
    appointments o|--o{ appointment_sessions : "pointer pemeriksaan aktif"
    appointments ||--o{ appointment_events : mencatat
    appointments ||--o| visits : membuka
```

## 5. Seeder/factory terkait

- `AppointmentSessionFactory` membuat sesi dengan `queue_version` awal 0. `AppointmentFactory` menyediakan state `registered()` untuk data pendaftaran bernomor. Untuk tes multi-pasien, berikan nomor dan posisi sesuai skenario serta indeks unik per sesi.
- `database/seeders/NearNow/NearNowAppointmentFlow.php` memakai aksi check-in, panggil, selesai dan tandai Tidak Hadir untuk data contoh. Lihat [lingkungan](../../07-environments.md) untuk batas pemakaian seeder.
