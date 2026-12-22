<?php

use Illuminate\Support\Arr;

/** Alasan sebuah pesan pemberitahuan "tidak dikirim"; dipakai kolom Status dan keterangan Kirim ulang (domains/12-whatsapp-service/spec.md §4.20, D-969). */
$reasons = [
    'superseded' => 'Sudah ada pesan yang lebih baru',
    'appointment_changed' => 'Pendaftaran sudah berubah',
    'session_passed' => 'Sesi sudah lewat',
    'delay_changed' => 'Jadwal mundur sudah berubah',
    'recipient_missing' => 'Nomor tujuan sudah tidak ada',
    'recipient_changed' => 'Nomor tujuan sudah berubah',
];

return [
    'queue_kind' => [
        'otp' => 'Kode OTP',
        'notification' => 'Pemberitahuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'rescheduled' => 'Dipindahkan',
        'cancelled_by_staff' => 'Dibatalkan oleh petugas',
        'cancelled_by_system' => 'Dibatalkan otomatis',
        'cancelled_with_session' => 'Dibatalkan karena sesi dibatalkan',
        'no_show' => 'Tidak Hadir',
        'session_delayed' => 'Jadwal mundur',
    ],
    'send_now' => [
        'success' => 'Pesan WhatsApp untuk :name dimajukan ke depan antrean.',
        'not_waiting' => 'Pesan WhatsApp untuk :name sedang dikirim atau sudah selesai. Muat ulang untuk melihat statusnya.',
        'not_found' => 'Pesan WhatsApp untuk :name tidak ada di antrean. Muat ulang untuk melihat statusnya.',
        'failed' => 'Pesan WhatsApp untuk :name gagal dimajukan. Periksa status layanan lalu coba lagi.',
    ],
    'resend' => [
        'success' => 'Pesan WhatsApp untuk :name disusun ulang dan dimasukkan ke antrean.',
        'not_failed' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena pesan itu tidak gagal. Muat ulang untuk melihat statusnya.',
        'superseded' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena sudah ada pesan yang lebih baru untuk pendaftaran ini.',
        'appointment_changed' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena pendaftarannya sudah berubah sejak pesan itu dibuat.',
        'delay_changed' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena jadwal mundurnya sudah diubah atau tidak aktif lagi.',
        'recipient_missing' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena nomor tujuannya sudah tidak ada.',
        'session_passed' => 'Pesan WhatsApp untuk :name tidak dikirim ulang karena sesinya sudah lewat.',
    ],
    'resend_blocked' => Arr::only($reasons, ['superseded', 'appointment_changed', 'session_passed', 'delay_changed', 'recipient_missing']),
    'not_sent' => 'Tidak dikirim',
    'not_sent_reason' => $reasons,
    'main_number_label' => 'Nomor utama (OTP)',
    'main_number_name' => 'nomor utama',
    'state_not_configured' => 'Belum diatur',
    'session_reset_started' => 'Sambung ulang WhatsApp :name dimulai. Pindai kode QR baru.',
    'session_reset_device_not_unlinked' => 'Sambung ulang WhatsApp :name dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel, lalu pindai kode QR baru.',
    'session_reset_failed' => 'Sambung ulang WhatsApp :name gagal dimulai. Periksa status layanan lalu coba lagi.',
    'branch_connect_started' => 'WhatsApp :name siap dihubungkan. Pindai kode QR dengan WhatsApp cabang.',
    'branch_connect_already_set' => ':name sudah punya sesi WhatsApp. Muat ulang halaman untuk melihat statusnya.',
    'branch_connect_failed' => 'WhatsApp :name gagal dihubungkan. Periksa status layanan lalu coba lagi.',
    'branch_session_deleted' => 'Sesi WhatsApp :name dihapus. Cabang kembali memakai nomor utama.',
    'main_session_deleted' => 'Sesi WhatsApp nomor utama dihapus. Pindai kode QR baru.',
    'session_delete_device_not_unlinked' => 'Sesi WhatsApp :name dihapus, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel.',
    'session_delete_not_found' => 'Sesi WhatsApp :name sudah tidak ada.',
    'session_delete_failed' => 'Sesi WhatsApp :name gagal dihapus. Periksa status layanan lalu coba lagi.',
];
