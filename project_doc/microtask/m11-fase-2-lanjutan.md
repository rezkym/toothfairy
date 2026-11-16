# M11 — Fase 2 lanjutan (microtask)

Sumber: keputusan user D-239 (16 Nov 2026). Aturan umum dan format: [`README.md`](README.md). M11 dikerjakan setelah M10 ([`m10-fase-2.md`](m10-fase-2.md)).

Catatan milestone:

- M11 hanya berisi pekerjaan yang sudah disetujui user. Tidak ada fitur di luar keputusan tercatat.
- Microtask M11 ditulis setelah M10. Pekerjaan yang sudah disetujui user:
  - audit log untuk dokter (riwayat perubahan klinis pasien/kunjungan yang ia tangani) dan asisten (riwayat tugasnya sendiri); rincian izin, cakupan data, dan tampilan diputuskan bersama user sebelum microtask ditulis; aturan isi klinis D-218 tetap berlaku (D-238 butir 2, D-239);
  - halaman galat 403/404/500/503 berbahasa Indonesia dengan tombol kembali ke beranda (`design/03-layout-navigation.md` §8, `design/07-ux-writing-accessibility.md` §4; OQ-35, D-239);
  - alert "permintaan ubah jadwal menunggu persetujuan" tidak lagi tampil bila pendaftaran asalnya sudah Dibatalkan/Tidak Hadir (`app/Http/Resources/PatientAppointmentDetailResource.php`; OQ-36, D-239).
