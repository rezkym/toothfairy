<?php

return [
    'withdrawn' => 'Pendaftaran :name ditarik.',
    'cancelled' => 'Pendaftaran :name dibatalkan.',
    'withdrawal_closed' => 'Sesi ini sudah selesai. Pendaftaran tidak dapat ditarik.',
    'cancellation_cutoff' => 'Pembatalan mandiri paling lambat :minutes menit sebelum sesi dimulai. Silakan hubungi klinik.',
    'self_cancellation_status' => 'Pendaftaran hanya dapat ditarik saat menunggu persetujuan atau dibatalkan saat terdaftar.',
    'cancelled_by_staff_notification' => 'Pendaftaran :reference_number untuk :name dibatalkan oleh petugas. Alasan: :reason.',
    'temporary_account_message' => 'Minta pasien login dan mengganti password sekarang di klinik.',
    'cancelled_by_system_reason' => 'Sesi telah selesai sebelum pendaftaran diputuskan.',
    // D-846, D-855: galat petugas pada pilihan pop-up Kirim WhatsApp.
    'whatsapp_send_required' => 'Pilih Kirim atau Jangan kirim untuk pesan WhatsApp.',
    'whatsapp_recipient_required' => 'Pilih penerima pesan WhatsApp untuk :name.',
    'whatsapp_failed_notification' => 'Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien.',
    'cancelled_by_system_notification' => 'Pendaftaran :reference_number untuk :name dibatalkan otomatis karena sesi telah selesai. Silakan pilih sesi baru atau hubungi klinik.',
    'approved' => 'Pendaftaran :name disetujui. Nomor antrean :number.',
    'approved_selected' => [
        'all' => ':processed pendaftaran disetujui.',
        'some' => ':processed pendaftaran disetujui, :skipped dilewati. Alasan: :reasons',
        'none' => 'Tidak ada pendaftaran yang disetujui. :skipped dilewati. Alasan: :reasons',
    ],
    'selected_not_found' => 'Pendaftaran tidak ditemukan atau tidak dapat diproses.',
    'rejected' => 'Pendaftaran :name ditolak.',
    'approved_notification' => 'Pendaftaran :reference_number untuk :name disetujui. Nomor antrean :number.',
    'rejected_notification' => 'Pendaftaran :reference_number untuk :name ditolak. Alasan: :reason.',
    'patient_unavailable' => 'Pasien yang dipilih tidak tersedia dalam akun Anda. Silakan pilih pasien lain.',
    'session_closed' => 'Sesi ini sudah ditutup',
    'beyond_horizon' => 'Pendaftaran paling jauh :months bulan ke depan. Silakan pilih sesi lain.',
    'duplicate' => ':name sudah terdaftar di sesi ini (:status)',
    // D-632, domains/04-booking/spec.md §4.3 butir 7: jalur pasien (daring, pindah jadwal mandiri) tanpa nomor referensi; jalur petugas dengan nomor.
    'overlapping_booking' => ':name sudah punya pendaftaran lain di jam yang sama: :date :time di :branch. Pilih sesi lain.',
    'overlapping_booking_staff' => ':name sudah punya pendaftaran lain di jam yang sama: :reference_number, :date :time di :branch. Pilih sesi lain.',
    'capacity_full' => 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.',
    'reschedule_cancellation_reason' => 'Dipindahkan ke :reference_number',
    'reschedule_status' => 'Hanya pendaftaran berstatus Terdaftar yang dapat diubah jadwalnya.',
    // D-536, D-561, D-696: Batalkan oleh petugas tidak tersedia bagi pasien tersisa setelah sesi lewat (domains/04-booking/spec.md §4.6 butir 4).
    'cancel_remaining_after_passed' => 'Pendaftaran pada sesi yang sudah lewat tidak dapat dibatalkan. Pilih Tandai Tidak Hadir atau Pindah jadwal.',
    'reschedule_status_staff' => 'Pendaftaran ini tidak dapat dipindahkan karena pasien sudah check-in atau pendaftaran sudah selesai.',
    'reschedule_cutoff' => 'Ubah jadwal mandiri paling lambat :minutes menit sebelum sesi dimulai. Silakan hubungi klinik.',
    'reschedule_pending' => 'Permintaan ubah jadwal untuk pendaftaran ini masih menunggu persetujuan.',
    'reschedule_original_in_progress' => 'Pendaftaran tidak dapat disetujui karena jadwal lama :reference_number sudah berjalan.',
    // OQ-38, D-246: catatan di daftar persetujuan bila pendaftaran asal permintaan ubah jadwal sudah berakhir.
    'approval_origin_cancelled' => 'Pendaftaran asal sudah Dibatalkan.',
    'approval_origin_no_show' => 'Pasien tidak hadir di pendaftaran asal.',
    'rescheduled_notification' => 'Jadwal pendaftaran :previous_reference_number untuk :name dipindahkan ke :reference_number. Nomor antrean :number.',

    // D-309, domains/08-assistant-calendar/ui.md §4: alasan ruang kosong kalender asisten tidak bisa diklik untuk walk-in.
    'calendar' => [
        'walk_in' => [
            'full' => 'Kuota penuh.',
            'closed' => 'Sesi sudah ditutup.',
            'finished' => 'Sesi sudah selesai.',
            'forbidden' => 'Anda tidak punya izin mendaftarkan pasien langsung.',
        ],
        // D-316, domains/08-assistant-calendar/ui.md §4: alasan sesi tidak bisa menjadi tujuan pindah jadwal (`move_target.reason`).
        'move' => [
            'forbidden' => 'Anda tidak punya izin memindah jadwal.',
            'closed' => 'Sesi sudah ditutup.',
            'finished' => 'Sesi sudah selesai.',
            'full' => 'Kuota penuh.',
        ],
        // D-323, domains/08-assistant-calendar/ui.md §4: akibat persetujuan bagi jadwal lama yang masih Terdaftar/Terlambat (`reschedule_from.note`).
        'reschedule_from' => [
            'replaced' => 'Jadwal lama dibatalkan bila permintaan ini disetujui.',
        ],
    ],
    // D-646: alasan dan pemberitahuan pembatalan karena sesi dibatalkan petugas (teks dari user).
    'cancelled_with_session_reason' => 'Sesi dibatalkan oleh klinik.',
    'cancelled_with_session_notification' => 'Pendaftaran :reference_number untuk :name dibatalkan karena sesi :date :time dibatalkan klinik. Silakan pilih sesi lain atau hubungi klinik.',
];
