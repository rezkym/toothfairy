# Indeks istilah

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: istilah, enum, nilai enum, role, permission, dan istilah komponen mana yang didefinisikan di berkas dan bagian mana. |
| Sumber kebenaran | Definisi ada di berkas tujuan tiap baris (bukan di sini); kode utama tiap istilah tercatat di header berkas itu |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) (peta baca, aturan dokumen, label sumber) · [05-code-style.md](05-code-style.md) (aturan bahasa dan penamaan) · [design/05-ux-writing.md](design/05-ux-writing.md) (label UI baku) |

Berkas tambahan dari [README.md](README.md) (pola pemecahan berkas melewati sekitar 50 KB). Berkas ini hanya menunjuk tempat definisi; **definisi tidak ditulis di sini**. Satu baris per istilah, urut abjad (tanda kutip balik diabaikan saat mengurutkan). Istilah yang memiliki dua arti di dua domain muncul dua kali, masing-masing menunjuk definisinya. Aturan menambah atau memindahkan istilah ada di [README.md](README.md) §Aturan dokumen.

## Daftar istilah

Jumlah baris: 324.

| Istilah | Jenis | Definisi di |
|---|---|---|
| `AccountStatus` | enum | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| `AdditionalToothSurface` | enum | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `admin` | role | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| Admin cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Admin tanpa cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Aksi massal | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Akun | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Akun di cabangnya | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Akun ganda | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Akun keluarga | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Anak menu | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Antrean pesan | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| `AppointmentEventType` | enum | [04-booking/spec `AppointmentEventType`](domains/04-booking/spec.md#appointmenteventtype-appointment_eventsevent_type) |
| `appointments.book-own` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `appointments.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `AppointmentSource` | enum | [04-booking/spec `AppointmentSource`](domains/04-booking/spec.md#appointmentsource-appointmentssource) |
| `AppointmentStatus` | enum | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `AppointmentWhatsappFailed` | kelas notifikasi | [09-notifications/backend §6.4](domains/09-notifications/backend.md) |
| `appointment_whatsapp_messages` (kaitan pesan WhatsApp) | tabel | [09-notifications/data §1.2](domains/09-notifications/data.md) |
| Asisten (asisten dokter) | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| `AssignmentStatus` | enum | [02-access-organization/spec 6.4 Enum](domains/02-access-organization/spec.md#64-enum) |
| `assistant` | role | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| `assistants.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Aturan bahasa (dokumen, kode, teks layar, komentar) | penamaan | [05-code-style 2.1 Bahasa](05-code-style.md#21-bahasa) |
| `audit-log.view` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Badge gabungan | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Badge hitungan | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Bank tindakan | istilah | [06-clinical-records/spec-bank-tindakan](domains/06-clinical-records/spec-bank-tindakan.md) |
| Bar atas | istilah komponen | [design/04/04-data-table Bar atas, pencarian, dan Reset](design/04-components/04-data-table.md#bar-atas-pencarian-dan-reset) |
| Baris kosong tabel | istilah komponen | [design/04/03-tables-lists Tabel dan bingkai gulir](design/04-components/03-tables-lists.md#tabel-dan-bingkai-gulir) |
| Baris per halaman | istilah komponen | [design/04/04-data-table Baris per halaman](design/04-components/04-data-table.md#baris-per-halaman) |
| Batas maksimal kuota | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Batas gusi (garis merah) | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Bilah aksi pilihan | istilah komponen | [design/04/04-data-table Aksi massal](design/04-components/04-data-table.md#aksi-massal) |
| Bingkai tabel | istilah komponen | [design/04/03-tables-lists Tabel dan bingkai gulir](design/04-components/03-tables-lists.md#tabel-dan-bingkai-gulir) |
| Bottom nav pasien | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| `branches.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `bridge` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `buccal` | nilai `ToothSurface` | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| Cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Cabang praktik | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| `cancelled` | nilai `SessionState` | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| `cancelled` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `caries` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Catatan internal | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Catatan medis | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `cervical_buccal` | nilai `AdditionalToothSurface` | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `cervical_lingual` | nilai `AdditionalToothSurface` | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `ChangeRequestStatus` | enum | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Chip singkatan | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| `class_four_distal` | nilai `AdditionalToothSurface` | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `class_four_mesial` | nilai `AdditionalToothSurface` | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `closed` | nilai `SessionState` | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| `complaint` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `completed` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `consent-texts.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `ConsentType` | enum | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| `crown` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Daftar label–nilai | istilah komponen | [design/04/02-cards-alerts-badges Daftar label–nilai](design/04-components/02-cards-alerts-badges.md#daftar-labelnilai) |
| Dasar poket (garis biru), area biru "Kedalaman poket" | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Delegasi (edit) | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `DelegationRequestStatus` | enum | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `DelegationStatus` | enum | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `Dentition` | enum | [07-odontogram/spec 6.6 Jenis gigi](domains/07-odontogram/spec.md#66-jenis-gigi--dentition-appenumsdentitionphp) |
| `denture` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `diagnosis` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `distal` | nilai `ToothSurface` | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| `disto_buccal` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `disto_lingual` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `doctor` | role | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| Dokter | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Dokter murni | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Ekspor | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Entri | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| `error_code` | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| `extracted` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `failure_notified_at` | kolom | [09-notifications/data §1.2](domains/09-notifications/data.md) |
| `FamilyRelationship` | enum | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| `filling` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Filter pilihan | istilah komponen | [design/04/04-data-table Filter pilihan](design/04-components/04-data-table.md#filter-pilihan) |
| `findings` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `FollowUpStatus` | enum | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Format ekspor | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Format nomor (No. RM, nomor referensi) | label UI | [design/05-ux-writing 15.3 Angka, nomor antrean, nomor HP](design/05-ux-writing.md#153-angka-nomor-antrean-nomor-hp) |
| `fracture` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Gagal final | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Garis waktu sekarang | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| `Gender` | enum | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Grafik rahang | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| Grup menu / judul grup | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Hari sesi | istilah | [05-queue/spec 4. Aturan bisnis, Hari sesi dan sesi Dibatalkan](domains/05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan) |
| `healthy` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `implant` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `in_service` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| Induk menu | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| `internal_note` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `InviteStatus` | enum | [02-access-organization/spec 6.4 Enum](domains/02-access-organization/spec.md#64-enum) |
| Item tingkat atas | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Izin tampilan | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Jadwal khusus | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Jadwal mundur | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Jadwal praktik (rutin) | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Jam buka cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Jam mulai praktik sebenarnya | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Jam praktik hari itu | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Jenis gigi (pilihan) | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| Jenis notifikasi in-app | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Jenis panel | enum | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Jenis pesan WhatsApp | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Kalender sesi (asisten) | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Kartu angka | istilah komponen | [design/04/02-cards-alerts-badges 5. Kartu angka](design/04-components/02-cards-alerts-badges.md#5-kartu-angka) |
| Kartu info | istilah komponen | [design/04/02-cards-alerts-badges 4. Kartu info](design/04-components/02-cards-alerts-badges.md#4-kartu-info) |
| Kata baku tindakan | label UI | [design/05-ux-writing 4. Kata baku tindakan](design/05-ux-writing.md#4-kata-baku-tindakan) |
| Kedalaman poket | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Kelompok audit | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Kelompok audit (`log_name`) | enum | [10-reports-audit/spec 6.1 Kelompok audit](domains/10-reports-audit/spec.md#61-kelompok-audit-log_name) |
| Kelompok terkunci | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Kemampuan walk-in (`can_walk_in`) | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Kiriman otomatis | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Klinik | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Kode OTP | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Kode reset dari klinik | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Kolom cari / `q` | istilah komponen | [design/04/04-data-table Bar atas, pencarian, dan Reset](design/04-components/04-data-table.md#bar-atas-pencarian-dan-reset) |
| Kondisi gigi | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| Kondisi terakhir | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| Kontak bantuan | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Kontrol / tindak lanjut | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Konvensi nama | penamaan | [05-code-style 2.2 Konvensi nama](05-code-style.md#22-konvensi-nama) |
| Kotak janji temu | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Kotak menunggu | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Kotak pilihan banyak (MultiCombobox) | istilah komponen | [design/04/01-buttons-forms 12. Kotak pilihan banyak](design/04-components/01-buttons-forms.md#12-kotak-pilihan-banyak-multicombobox) |
| Kunjungan | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Kunjungan terakhir | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Kuota / kapasitas | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Kuota awal cabang | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Kuota per cabang | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Label kiri sesi | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Label status | label UI | [design/05-ux-writing 13. Label status](design/05-ux-writing.md#13-label-status) |
| Lampiran | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Langkah wizard | enum | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| `late` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| Layar detail gigi | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| Layout container | istilah komponen | [design/04/04-data-table Layout container](design/04-components/04-data-table.md#layout-container) |
| Lembar konten | istilah komponen | [design/03-layout-navigation 2.3 Lembar konten](design/03-layout-navigation.md#23-lembar-konten) |
| Lingkup cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Lingkup lihat (`scope`) | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Lingkup praktik | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| `lingual` | nilai `ToothSurface` | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| Lonceng | istilah komponen | [design/04/05-overlays-feedback 6. Lonceng dan Panel notifikasi](design/04-components/05-overlays-feedback.md#6-lonceng-dan-panel-notifikasi) |
| Masa simpan | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| `medical-files.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `medical-records.edit` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `medical-records.request-change` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `medical-records.view` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `MedicalRecordField` | enum | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `medication` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Melewati jam praktik | istilah | [05-queue/spec 6. Istilah & enum](domains/05-queue/spec.md#6-istilah--enum) |
| Menu avatar | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Menu bagian | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Menu bersarang | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| `mesial` | nilai `ToothSurface` | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| `mesio_buccal` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `mesio_lingual` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `mid_buccal` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `mid_lingual` | nilai `PeriodontalSite` | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `missing` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `mixed` | nilai `Dentition` | [07-odontogram/spec 6.6 Jenis gigi](domains/07-odontogram/spec.md#66-jenis-gigi--dentition-appenumsdentitionphp) |
| `mobile` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Mode wizard (`wizard.mode`) | enum | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Nama baris | istilah komponen | [design/04/04-data-table Pilih baris](design/04-components/04-data-table.md#pilih-baris) |
| No. RM | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `no_show` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| Nomor antrean | istilah | [05-queue/spec 6. Istilah & enum](domains/05-queue/spec.md#6-istilah--enum) |
| Nomor cabang | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Nomor gigi FDI | istilah | [07-odontogram/spec 6.2 Nomor gigi FDI](domains/07-odontogram/spec.md#62-nomor-gigi-fdi) |
| Nomor HP | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Nomor HP tampil | label UI | [design/05-ux-writing 15.3 Angka, nomor antrean, nomor HP](design/05-ux-writing.md#153-angka-nomor-antrean-nomor-hp) |
| Nomor HP tersamar (OTP) | label UI | [design/05-ux-writing 15.3 Angka, nomor antrean, nomor HP](design/05-ux-writing.md#153-angka-nomor-antrean-nomor-hp) |
| Nomor kontak cabang | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Nomor pengirim | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Nomor referensi | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Nomor sedang dilayani | istilah | [05-queue/spec 6. Istilah & enum](domains/05-queue/spec.md#6-istilah--enum) |
| Nomor utama | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Notifikasi | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| `occlusal` | nilai `ToothSurface` | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| `odontogram` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Odontogram | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| `offline` | nilai `AppointmentSource` | [04-booking/spec `AppointmentSource`](domains/04-booking/spec.md#appointmentsource-appointmentssource) |
| Onboarding | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| `online` | nilai `AppointmentSource` | [04-booking/spec `AppointmentSource`](domains/04-booking/spec.md#appointmentsource-appointmentssource) |
| `open` | nilai `SessionState` | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| `OtpDeliveryState` | enum | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| `OtpStatus` | enum | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Paginasi (baris bawah) | istilah komponen | [design/04/04-data-table Paginasi](design/04-components/04-data-table.md#paginasi) |
| Panel bertumpuk | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Panel daftar pasien sesi | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Panel detail | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Panel notifikasi | istilah komponen | [design/04/05-overlays-feedback 6. Lonceng dan Panel notifikasi](design/04-components/05-overlays-feedback.md#6-lonceng-dan-panel-notifikasi) |
| Panel probing / Pemeriksaan periodontal | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| Panel profil | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Panel riwayat kunjungan | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Panel walk-in | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Pasien | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Pasien offline | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Password sementara | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| `patient` | role | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| `patients.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `patients.move-account` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Pemberitahuan WhatsApp | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Pemeriksaan sebelum kirim | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Pemicu Select membungkus | istilah komponen | [design/04/01-buttons-forms 4. Select](design/04-components/01-buttons-forms.md#4-select) |
| Pemilih tanggal | istilah komponen | [design/04/04-data-table Pemilih tanggal](design/04-components/04-data-table.md#pemilih-tanggal) |
| Pemilik akun atau akun induk | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Penanda pengganti menunggu | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Penanda warna kondisi | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| Pendaftaran / booking | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Pendaftaran aktif (BOOK-03, satu sesi) | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Pendaftaran aktif untuk jam beririsan | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Pendaftaran mendatang | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| `pending_approval` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| Pengecualian jadwal / libur | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Pengecualian jam buka | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Pengganti menunggu persetujuan | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Pengingat | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Penugasan (assignment) | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Penyusun pesan WhatsApp | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Perdarahan, Plak, Pus, Karang gigi | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Peringatan sambungan WhatsApp | istilah | [12-whatsapp-service/spec 4.15 Pemantauan dan peringatan](domains/12-whatsapp-service/spec.md#415-pemantauan-dan-peringatan) |
| Periode (`period`) | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| `PeriodontalSite` | enum | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| `permanent` | nilai `Dentition` | [07-odontogram/spec 6.6 Jenis gigi](domains/07-odontogram/spec.md#66-jenis-gigi--dentition-appenumsdentitionphp) |
| Permintaan delegasi ("Minta izin edit") | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Permintaan perubahan | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Permission (Spatie) | istilah | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Persetujuan data | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Pesan validasi | penamaan | [05-code-style 2.4 Pesan validasi](05-code-style.md#24-pesan-validasi) |
| Petugas | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Pil perhatian | istilah komponen | [design/04/02-cards-alerts-badges 10. Pil perhatian](design/04-components/02-cards-alerts-badges.md#10-pil-perhatian) |
| Pilih baris | istilah komponen | [design/04/04-data-table Pilih baris](design/04-components/04-data-table.md#pilih-baris) |
| Pilihan cepat | istilah komponen | [design/04/04-data-table Pemilih tanggal](design/04-components/04-data-table.md#pemilih-tanggal) |
| Pindahkan (kalender) | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Pita sesi | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Pola nama kelas, berkas, route, dan test | penamaan | [05-code-style 2.3 Nama kelas, berkas, route, dan test per jenis](05-code-style.md#23-nama-kelas-berkas-route-dan-test-per-jenis) |
| Pop-up petugas | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Pratinjau penerima WhatsApp | istilah | [09-notifications/spec 6. Istilah & enum](domains/09-notifications/spec.md#6-istilah--enum) |
| Praktik | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| `primary` | nilai `Dentition` | [07-odontogram/spec 6.6 Jenis gigi](domains/07-odontogram/spec.md#66-jenis-gigi--dentition-appenumsdentitionphp) |
| `queue.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Rail | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| `recommendation` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `registered` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `rejected` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `reordered` | nilai `AppointmentEventType` | [04-booking/spec `AppointmentEventType`](domains/04-booking/spec.md#appointmenteventtype-appointment_eventsevent_type) |
| `reports.export` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `reports.view` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `request_id` | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Resesi (`recession_mm`) | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Reset | istilah komponen | [design/04/04-data-table Bar atas, pencarian, dan Reset](design/04-components/04-data-table.md#bar-atas-pencarian-dan-reset) |
| Ringkasan | istilah | [01-auth-account/spec 6. Istilah & enum](domains/01-auth-account/spec.md#6-istilah--enum) |
| Ringkasan status WhatsApp | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Riwayat (baris diganti) | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| Riwayat lintas dokter | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| Riwayat perubahan per cabang | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Riwayat perubahan praktik | istilah | [10-reports-audit/spec 6.2 Istilah](domains/10-reports-audit/spec.md#62-istilah) |
| Riwayat satu gigi | istilah | [07-odontogram/spec 4.12 Riwayat satu gigi](domains/07-odontogram/spec.md#412-riwayat-satu-gigi) |
| Role (Spatie) | istilah | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| Rollback | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| `root` | nilai `AdditionalToothSurface` | [07-odontogram/spec 6.4 Permukaan tambahan](domains/07-odontogram/spec.md#64-permukaan-tambahan--additionaltoothsurface-appenumsadditionaltoothsurfacephp) |
| `root_canal_treatment` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| `root_remnant` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Ruang tetap (antrean) | istilah | [05-queue/spec 6. Istilah & enum](domains/05-queue/spec.md#6-istilah--enum) |
| `schedules.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Segmen daftar | istilah komponen | [design/04/04-data-table Segmen daftar](design/04-components/04-data-table.md#segmen-daftar) |
| `SelectedAppointmentOutcome` | enum | [04-booking/spec `SelectedAppointmentOutcome`](domains/04-booking/spec.md#selectedappointmentoutcome) |
| Service WhatsApp | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Sesi | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Sesi alternatif | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Sesi sejak awal hari ini (zona cabang) | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| `SessionState` | enum | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| `settings.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Sheet menu | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Singkatan yang boleh | penamaan | [05-code-style 2.2 Konvensi nama](05-code-style.md#22-konvensi-nama) |
| Sisa kuota | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Situs (probing) | istilah | [07-odontogram/spec 6.5 Situs periodontal](domains/07-odontogram/spec.md#65-situs-periodontal--periodontalsite-appenumsperiodontalsitephp) |
| Status boleh dipindah petugas | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| `status_changed` | nilai `AppointmentEventType` | [04-booking/spec `AppointmentEventType`](domains/04-booking/spec.md#appointmenteventtype-appointment_eventsevent_type) |
| Sumbu jam / zona sumbu | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| `summary` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `superadmin` | role | [02-access-organization/spec 6.2 Role](domains/02-access-organization/spec.md#62-role-spatie-guard-web) |
| Superadmin utama | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| Syarat menyetujui sesi | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| `SystemSettingKey` | enum | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Tab bergaris | istilah navigasi | [design/03-layout-navigation-tab Tab bergaris](design/03-layout-navigation-tab.md#tab-bergaris) |
| Tabel data (Data Table) | istilah komponen | [design/04/04-data-table Pemakaian dan fitur](design/04-components/04-data-table.md#pemakaian-dan-fitur) |
| Tampak bukal / oklusal / lingual | istilah | [07-odontogram/spec 6.9 Istilah tampilan odontogram](domains/07-odontogram/spec.md#69-istilah-tampilan-odontogram) |
| Tampilan kalender (`view`) | enum | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Tanpa akun | istilah | [04-booking/spec 6. Istilah & enum](domains/04-booking/spec.md#6-istilah--enum) |
| Teks persetujuan | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| `temporary_filling` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Tidak dikirim | istilah | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Tidak tersedia / Cuti | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| Tindakan bawaan | istilah | [06-clinical-records/spec-bank-tindakan 2. Tiga asal tindakan](domains/06-clinical-records/spec-bank-tindakan.md#2-tiga-asal-tindakan) |
| Toleransi pasien terlambat (pengaturan dokter) | istilah | [03-schedule-sessions/spec 6. Istilah & enum](domains/03-schedule-sessions/spec.md#6-istilah--enum) |
| Tombol pembuka submenu | istilah navigasi | [design/03-layout-navigation Istilah navigasi](design/03-layout-navigation.md#istilah-navigasi) |
| Tombol teks "+N lainnya" | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
| `ToothSurface` | enum | [07-odontogram/spec 6.3 Permukaan gigi](domains/07-odontogram/spec.md#63-permukaan-gigi--toothsurface-appenumstoothsurfacephp) |
| `treatment` | nilai `MedicalRecordField` | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `TreatmentOrigin` | enum | [06-clinical-records/data 6. Bank tindakan](domains/06-clinical-records/data.md#6-bank-tindakan) |
| Ukuran aktif | istilah | [07-odontogram/spec 6.8 Istilah periodontal](domains/07-odontogram/spec.md#68-istilah-periodontal) |
| Ukuran periodontal | istilah | [07-odontogram/spec 6.1 Istilah umum](domains/07-odontogram/spec.md#61-istilah-umum) |
| Undangan / kode join | istilah | [02-access-organization/spec 6.1 Istilah](domains/02-access-organization/spec.md#61-istilah) |
| `unerupted_impacted` | nilai kondisi gigi bawaan | [07-odontogram/spec 6.7 Kondisi gigi bawaan](domains/07-odontogram/spec.md#67-kondisi-gigi-bawaan-seed-tooth_conditions) |
| Urut kolom | istilah komponen | [design/04/04-data-table Urut kolom](design/04-components/04-data-table.md#urut-kolom) |
| Urutan antrean | istilah | [05-queue/spec 6. Istilah & enum](domains/05-queue/spec.md#6-istilah--enum) |
| `users.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| Versi | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Versi aktif | istilah | [11-admin-settings/spec 6. Istilah & enum](domains/11-admin-settings/spec.md#6-istilah--enum) |
| Visibilitas | istilah | [06-clinical-records/spec 6. Istilah & enum](domains/06-clinical-records/spec.md#6-istilah--enum) |
| `waiting` | nilai `AppointmentStatus` | [04-booking/spec `AppointmentStatus`](domains/04-booking/spec.md#appointmentstatus-appointmentsstatus) |
| `whatsapp.manage` | izin | [02-access-organization/spec 6.3 Permission](domains/02-access-organization/spec.md#63-permission-19-roleandpermissionseeder) |
| `WhatsappConnectionState` | enum | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| `WhatsappDeliveryState` | enum | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| `WhatsappNotSentReason` | enum | [12-whatsapp-service/spec 6. Istilah & enum](domains/12-whatsapp-service/spec.md#6-istilah--enum) |
| Wizard pemeriksaan | istilah | [08-assistant-calendar/spec 6. Istilah & enum](domains/08-assistant-calendar/spec.md#6-istilah--enum) |
