<?php

/*
| Aturan bisnis tetap klinik (bukan setting UI). Daftar dan nilainya mengikuti
| dokumen pemilik tiap aturan (peta: README.md); menambah key wajib update dokumen pemilik itu.
*/

return [

    'pilot_branch_name' => env('CLINIC_PILOT_BRANCH_NAME', 'Cabang Utama'),

    'timezone' => 'Asia/Jakarta',

    // Bawaan kuota sesi per cabang bila cabang belum punya baris kuota [D-624]; aturannya dimiliki domains/03-schedule-sessions/spec.md §4.
    'session_quota' => [
        'initial_capacity' => 5,
        'max_capacity' => 10,
    ],

    'booking_horizon_months' => 12,

    'self_cancellation_cutoff_minutes' => 60,

    'temporary_password_changes_per_minute' => 5,

    'settings_password_changes_per_minute' => 6,

    // Per akun asisten, POST staff/assistant-invites/accept [D-238 butir 1].
    'assistant_invite_accepts_per_minute' => 5,

    // Per nomor + IP, POST login [AUTH-13, D-60, D-278 (5c)].
    'login_attempts_per_minute' => 5,

    'otp_valid_minutes' => 5,

    'otp_max_attempts' => 5,

    // Hasil kirim OTP baru diungkap setelah sekian detik untuk semua nomor agar waktu tampil seragam (D-809).
    'otp_delivery_reveal_seconds' => 5,

    // Batas menunggu pesan OTP yang masih antre atau dicoba di layanan sebelum ditampilkan gagal (D-809).
    'otp_delivery_wait_seconds' => 60,

    // Jeda kirim ulang per nomor menurut urutan permintaan yang diterima dalam satu jam; tahap terakhir berlaku seterusnya (AUTH-11, D-654).
    'otp_resend_seconds' => [30, 60, 120],

    // Berlaku per nomor dan per IP.
    'otp_requests_per_hour' => 5,

    // Per IP, terpisah dari batas kesalahan per Kode OTP [D-506, D-591].
    'otp_verify_attempts_per_minute' => 5,

    // Per IP untuk kedua jalur pemulihan password [D-506, D-591].
    'password_reset_attempts_per_minute' => 5,

    'otp_reset_token_valid_minutes' => 15,

    'manual_reset_valid_minutes' => 15,

    'manual_reset_max_attempts' => 5,

    // Per IP + nomor, halaman auth/reset-code.
    'manual_reset_code_requests_per_minute' => 5,

    // Per akun, satu hitungan untuk menambah anggota dan melengkapi identitas (AUTH-16, D-660).
    'family_member_saves_per_minute' => 10,

    'medical_file_max_kilobytes' => 10240,

    'invite_valid_days_default' => 7,

    'invite_valid_days_min' => 1,

    'invite_valid_days_max' => 30,

    'invite_max_uses' => 1,

    'alternative_sessions_max' => 5,

    'notification_panel_limit' => 20,

    'polling_requests_per_minute' => 120,

    // D-853: batas pratinjau penerima WhatsApp per pengguna per menit (limiter `whatsapp-recipient-preview`).
    'whatsapp_recipient_previews_per_minute' => 60,

];
