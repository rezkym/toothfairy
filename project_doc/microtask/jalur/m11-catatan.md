# Catatan jalur M11 [D-243]

Diisi **hanya** oleh worker jalur M11, satu bagian per microtask, segera setelah microtask itu di-merge ke branch jalur `feature-m11`. Isinya dituangkan ke dokumen bersama saat microtask penyelarasan dokumen (lihat [`../README.md`](../README.md) §5A).

Format satu bagian:

```markdown
## MT-Txx.x-xx — <judul>

- **Branch / commit:** <branch microtask>, <hash merge ke feature-m11>
- **Test merah lebih dulu:** <file test + ringkasan gagal awal>
- **F2:** <perintah dan hasil, jumlah test sebelum → sesudah, lokasi log>
- **Test lama yang harapannya berubah:** <file:baris, "lama → baru", dasar D-xx> (atau "tidak ada")
- **Kebutuhan perubahan dokumen bersama:** <dokumen §bagian: isi singkat> (atau "tidak ada")
- **Catatan lain untuk orchestrator:** <...>
```

---

## MT-T11.1-01 — Backend: data pintasan ke halaman kunjungan dan halaman pasien

- **Branch / commit:** `feat/t11-1-01-data-pintasan-kunjungan`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `tests/Feature/Appointments/StaffShortcutLinksTest.php` (9 test awal; 6 gagal, mis. "Property [appointments.0.visit_url] does not exist", "Property [appointment.visit_url] does not exist", "array has the key [visit_url]"; 1 lulus = penjaga jumlah query; log `storage/logs/orca/mt-t11-1-01-merah.log`). Ditambah 1 test (semua baris berkunjungan mendapat `visit_url`) = 10 test.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-1-01-*.log`.
- **Test lama yang harapannya berubah (aditif saja, dasar D-241 butir 2 + pola D-153):**
  - `tests/Feature/Appointments/StaffAppointmentShowTest.php` (props lengkap, ~baris 65): menambah `'visit_url' => null, 'patient_url' => route('staff.patients.show', $patient, absolute: false)`.
  - `StaffAppointmentShowTest.php` (whitelist `hasAll`, ~baris 79): menambah key `visit_url`, `patient_url`.
  - `tests/Feature/Queue/QueuePageTest.php` (closure `$row`, ~baris 72): menambah `'visit_url' => null` sebelum `actions`.
  - `tests/Feature/Polling/StaffQueuePollingTest.php` (JSON baris antrean persis, ~baris 54): menambah `'visit_url' => null` sebelum `actions` (ditemukan saat F2 penuh).
- **Kebutuhan perubahan dokumen bersama:** `03-system-design.md` §2.2: baris antrean `staff/queue/show` mendapat `visit_url: string|null` (relatif; hanya bila kunjungan ada dan `VisitPolicy::view` mengizinkan; diperiksa sekali per halaman karena satu sesi = satu dokter × cabang, D-147); `staff/appointments/show` mendapat `visit_url: string|null` dan `patient_url: string|null` (`PatientPolicy::viewForStaff`); antrean tetap tanpa ID/URL pasien. Daftar key `staff/appointments/show` di D-141 bertambah dua (dicatat orchestrator).
- **Catatan lain untuk orchestrator:** uji HTTP Admin cabang untuk `visit_url`/`patient_url` menyusul di uji gabungan setelah M10 masuk staging (Admin kini diuji lewat Resource langsung). `QueueAppointmentResource` mendapat argumen konstruktor ketiga `bool $canOpenVisits` (default `false`). Pemeriksaan policy antrean dilakukan sekali per halaman di `StaffQueueData::canOpenVisits`.
