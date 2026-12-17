<?php

return [
    'end_time_after_start' => 'Jam selesai harus setelah jam mulai.',
    // D-647: lama sesi tidak melebihi jam praktik jadwal.
    'duration_above_block' => 'Durasi sesi maksimal :minutes menit, sepanjang jam praktik jadwal ini.',
    // D-642, D-643: tanpa nama cabang, jam, atau rincian sesi lain.
    'overlap' => 'Jam praktik bertumpang tindih dengan sesi lain dokter ini pada :date. Silakan pilih jam lain.',
    'exception_overlap' => 'Tanggal pengecualian tidak dapat dipindah karena jadwal pada :date bertumpang tindih dengan sesi lain dokter ini.',
    // D-503, D-515, D-674, D-679: jadwal mingguan dan baris onboarding di dalam jam buka mingguan cabang pada hari itu.
    'outside_opening_hours' => 'Jam praktik berada di luar jam buka cabang pada hari :day (:hours). Silakan pilih jam lain.',
    'branch_closed_day' => 'Cabang tutup pada hari :day. Silakan pilih hari lain.',
    'opening_hours_not_configured' => 'Jam buka cabang ini belum diatur. Minta Admin mengisi jam buka cabang lebih dulu.',
    // D-507: sesi yang terkena perubahan masih dipegang simpanan lain sesudah semua percobaan.
    'sessions_busy' => 'Jadwal sedang dipakai petugas lain. Silakan simpan lagi.',
    'created' => 'Jadwal rutin berhasil ditambahkan.',
    'updated' => 'Jadwal rutin berhasil diperbarui.',
    'exception_created' => 'Pengecualian jadwal berhasil ditambahkan.',
    'exception_updated' => 'Pengecualian jadwal berhasil diperbarui.',
];
