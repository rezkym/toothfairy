<?php

return [
    'created' => 'Sesi manual berhasil ditambahkan.',
    'updated' => 'Sesi berhasil diperbarui.',
    'changed_notification' => 'Sesi pendaftaran :reference_number untuk :patient_name berubah. Silakan periksa jadwal terbaru atau hubungi klinik.',
    'overlap' => 'Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.',
    // D-647: sesi di luar blok jadwal dokter tidak melebihi lama jam buka cabang pada tanggal itu.
    'length_above_opening_hours' => 'Lama sesi maksimal :minutes menit, sepanjang jam buka cabang pada :date.',
    'duplicate' => 'Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.',
    'capacity_below_bookings' => 'Kuota tidak boleh kurang dari :count pendaftar yang memakai kuota.',
    'capacity_above_branch_max' => 'Kuota maksimal :max pasien per sesi di cabang ini.',
    'end_time_after_start' => 'Jam selesai harus setelah jam mulai.',
    'not_future' => 'Sesi harus dimulai di masa depan.',
    'started' => 'Jam sesi yang sudah dimulai tidak dapat diubah.',
    'finished' => 'Sesi yang sudah selesai tidak dapat diubah.',
    'patient_in_service' => 'Sesi tidak dapat dibatalkan karena :name sedang diperiksa. Tandai pasien itu Selesai dulu, lalu batalkan sesi.',
    // D-633: geser jam atau tanggal sesi yang membuat pasien beririsan dengan pendaftaran aktif lain miliknya.
    'patient_overlap' => 'Jam sesi tidak bisa diubah karena :name sudah punya pendaftaran lain di jam itu: :reference_number, :date :time di :branch.',
];
