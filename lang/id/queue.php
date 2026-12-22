<?php

return [
    'another_in_service' => 'Pasien nomor :number masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.',
    'no_waiting' => 'Belum ada pasien yang menunggu di sesi ini.',
    // D-635: penjaga sesi (domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan); :date = tanggal mulai sesi di zona cabang.
    'session_cancelled' => 'Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan.',
    'outside_session_day' => 'Aksi ini hanya bisa dilakukan pada hari sesi, :date.',
    // D-638 (domains/05-queue/spec.md §Satu pemeriksaan aktif per dokter dan per pasien): :date dan :time = sesi pasien yang tertinggal di zona cabangnya.
    'doctor_in_service_elsewhere' => ':name (nomor :number) di sesi :date :time masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya.',
    'patient_in_service_elsewhere' => ':name sedang diperiksa di :branch. Tunggu sampai pemeriksaan itu selesai.',
    'checked_in' => 'Pasien :name (nomor :number) sudah check-in.',
    'called' => 'Memanggil pasien :name (nomor :number).',
    'completed' => 'Pemeriksaan pasien :name (nomor :number) selesai.',
    // D-536, D-699: kalimat kedua dialog Tandai Tidak Hadir bagi pasien tersisa setelah sesi lewat (domains/05-queue/ui.md); dikirim server
    // bersama data pasien tersisa (kartu, panel detail kalender, halaman detail pendaftaran) agar klien tidak menghitung sendiri.
    'no_show_remaining_notice' => 'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.',
    'marked_no_show' => 'Pasien :name (nomor :number) ditandai tidak hadir.',
    'marked_no_show_selected' => [
        'all' => ':processed pasien ditandai tidak hadir.',
        'some' => ':processed pasien ditandai tidak hadir, :skipped dilewati. Alasan: :reasons',
        'none' => 'Tidak ada pasien yang ditandai tidak hadir. :skipped dilewati. Alasan: :reasons',
    ],
    'restored' => 'Pasien :name (nomor :number) dikembalikan ke antrean.',
    // D-640: peringatan pulihkan pasien Tidak Hadir ke sesi yang sudah penuh lagi; kunci galat `confirm_full_session`.
    'restore_session_full' => 'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan :name ke antrean.',
    'invalid_position' => 'Pilih pasien lain yang masih ada di antrean sesi ini.',
    'restored_reorder_reason' => 'Pasien nomor :number dipulihkan ke antrean.',
    'reordered' => 'Urutan antrean diperbarui.',
    'invalid_order' => 'Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.',
    'order_unavailable' => 'Urutan antrean tidak dapat disimpan. Silakan hubungi petugas klinik.',
    'order_attribute' => 'urutan antrean',
    'appointment_attribute' => 'pendaftaran',

    // D-714, domains/05-queue/backend.md §7: pesan tolak dan toast jadwal mundur (petugas).
    'delay' => [
        'whatsapp_queued' => 'Pemberitahuan jadwal mundur dimasukkan ke antrean untuk :count pasien.',
        'whatsapp_missing' => ' :missing pasien tidak dikirimi karena nomor HP belum ada.',
        'whatsapp_all_missing' => 'Pemberitahuan jadwal mundur tidak dikirim karena nomor HP :count pasien belum ada.',
        'whatsapp_no_recipient' => 'Tidak ada lagi pasien Terdaftar, Terlambat, atau Menunggu, jadi pemberitahuan jadwal mundur tidak dikirim.',
        'whatsapp_stale' => 'Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.',
        'whatsapp_already_sent' => 'Pemberitahuan untuk jadwal mundur ini sudah dikirim.',
        'minutes' => 'Jadwal mundur diisi dengan bilangan bulat, sedikitnya 1 menit.',
        'minutes_max' => 'Jadwal mundur maksimal :max menit, sepanjang jam praktik hari itu.',
        'reason' => 'Pilih alasan jadwal mundur.',
        'note_required' => 'Catatan wajib diisi bila alasannya Lainnya.',
        'no_patient' => 'Belum ada pasien di sesi ini.',
        'outside_session_day' => 'Jadwal mundur hanya dapat dipasang pada hari sesi.',
        'inactive' => 'Jadwal mundur sesi ini sudah tidak aktif.',
        'saved' => 'Jadwal mundur disimpan.',
        'saved_with_following' => 'Jadwal mundur disimpan untuk sesi ini dan :count sesi berikutnya.',
        'following_skipped' => ' :skipped sesi berikutnya dilewati karena belum ada pasien atau :minutes menit melebihi jam praktiknya.',
        'removed' => 'Jadwal mundur dihapus.',
    ],

    // D-312 U3 (3), domains/08-assistant-calendar/backend.md §7: alasan tombol "Selesai" nonaktif di panel detail kalender asisten.
    'calendar' => [
        // domains/08-assistant-calendar/backend.md §7: alasan wizard pemeriksaan tidak aktif.
        'wizard_reason' => [
            'no_visit' => 'Catatan pemeriksaan bisa diisi setelah pasien dipanggil.',
            'forbidden' => 'Anda tidak punya akses ke kunjungan ini.',
        ],
        'complete_reason' => [
            'forbidden' => 'Anda tidak punya izin menyelesaikan pemeriksaan.',
            'waiting' => 'Pasien belum dipanggil.',
            'not_checked_in' => 'Pasien belum check-in.',
            'completed' => 'Pemeriksaan sudah selesai.',
            'no_show' => 'Pasien ditandai tidak hadir.',
            'pending_approval' => 'Pendaftaran belum disetujui.',
            'rejected' => 'Pendaftaran ditolak.',
            'cancelled' => 'Pendaftaran dibatalkan.',
            'session_cancelled' => 'Sesi ini sudah dibatalkan.',
        ],
    ],
];
