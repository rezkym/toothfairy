<?php

use Tests\TestCase;

uses(TestCase::class);

// Nilai harapan dari dokumen pemilik tiap aturan (README.md §Pemilik topik; config/clinic.php).
dataset('aturan bisnis klinik', [
    'booking_horizon_months' => ['booking_horizon_months', 12],
    'self_cancellation_cutoff_minutes' => ['self_cancellation_cutoff_minutes', 60],
    'temporary_password_changes_per_minute' => ['temporary_password_changes_per_minute', 5],
    'settings_password_changes_per_minute' => ['settings_password_changes_per_minute', 6],
    'otp_valid_minutes' => ['otp_valid_minutes', 5],
    'otp_max_attempts' => ['otp_max_attempts', 5],
    'otp_delivery_reveal_seconds' => ['otp_delivery_reveal_seconds', 5],
    'otp_delivery_wait_seconds' => ['otp_delivery_wait_seconds', 60],
    'otp_requests_per_hour' => ['otp_requests_per_hour', 5],
    'otp_verify_attempts_per_minute' => ['otp_verify_attempts_per_minute', 5],
    'password_reset_attempts_per_minute' => ['password_reset_attempts_per_minute', 5],
    'otp_reset_token_valid_minutes' => ['otp_reset_token_valid_minutes', 15],
    'manual_reset_valid_minutes' => ['manual_reset_valid_minutes', 15],
    'manual_reset_max_attempts' => ['manual_reset_max_attempts', 5],
    'manual_reset_code_requests_per_minute' => ['manual_reset_code_requests_per_minute', 5],
    'medical_file_max_kilobytes' => ['medical_file_max_kilobytes', 10240],
    'invite_valid_days_default' => ['invite_valid_days_default', 7],
    'invite_valid_days_min' => ['invite_valid_days_min', 1],
    'invite_valid_days_max' => ['invite_valid_days_max', 30],
    'invite_max_uses' => ['invite_max_uses', 1],
    'alternative_sessions_max' => ['alternative_sessions_max', 5],
    'notification_panel_limit' => ['notification_panel_limit', 20],
    'polling_requests_per_minute' => ['polling_requests_per_minute', 120],
    'whatsapp_recipient_previews_per_minute' => ['whatsapp_recipient_previews_per_minute', 60],
    'assistant_invite_accepts_per_minute' => ['assistant_invite_accepts_per_minute', 5],
    'login_attempts_per_minute' => ['login_attempts_per_minute', 5],
    'family_member_saves_per_minute' => ['family_member_saves_per_minute', 10],
]);

it('menyediakan aturan bisnis tetap klinik', function (string $key, int $value) {
    expect(config("clinic.{$key}"))->toBe($value);
})->with('aturan bisnis klinik');

it('hanya berisi key yang dimiliki dokumen pemilik aturannya (README.md §Pemilik topik)', function () {
    expect(array_keys(config('clinic')))->toEqualCanonicalizing([
        'pilot_branch_name',
        'timezone',
        'session_quota',
        'booking_horizon_months',
        'self_cancellation_cutoff_minutes',
        'temporary_password_changes_per_minute',
        'settings_password_changes_per_minute',
        'otp_valid_minutes',
        'otp_max_attempts',
        'otp_delivery_reveal_seconds',
        'otp_delivery_wait_seconds',
        'otp_resend_seconds',
        'otp_requests_per_hour',
        'otp_verify_attempts_per_minute',
        'password_reset_attempts_per_minute',
        'otp_reset_token_valid_minutes',
        'manual_reset_valid_minutes',
        'manual_reset_max_attempts',
        'manual_reset_code_requests_per_minute',
        'medical_file_max_kilobytes',
        'invite_valid_days_default',
        'invite_valid_days_min',
        'invite_valid_days_max',
        'invite_max_uses',
        'alternative_sessions_max',
        'assistant_invite_accepts_per_minute',
        'login_attempts_per_minute',
        'family_member_saves_per_minute',
        'notification_panel_limit',
        'polling_requests_per_minute',
        'whatsapp_recipient_previews_per_minute',
    ]);
});

it('AUTH-11, D-654: jeda kirim ulang Kode OTP bertahap 30, 60, lalu 120 detik per nomor', function () {
    expect(config('clinic.otp_resend_seconds'))->toBe([30, 60, 120]);
});

it('D-624: bawaan kuota sesi per cabang: kuota awal 5 dan batas maksimal 10', function () {
    expect(config('clinic.session_quota'))->toBe(['initial_capacity' => 5, 'max_capacity' => 10]);
});

it('D-56: memakai zona waktu klinik Asia/Jakarta untuk tahun No. RM', function () {
    expect(config('clinic.timezone'))->toBe('Asia/Jakarta');
});

it('D-53: nama cabang pilot berasal dari env dengan default Cabang Utama', function () {
    // Pola AppNameConfigTest (D-278, D-398 butir 1b): Env::getRepository()->set/clear bersifat immutable dan diam-diam
    // ditolak bila kunci sudah ada di environment proses (diekspor, atau diwarisi pekerja paralel dari .env induk).
    // Karena itu ketiga sumber yang dibaca env() (putenv, $_ENV, $_SERVER) dikosongkan dan diisi langsung, lalu dipulihkan satu per satu.
    $previousEnv = array_key_exists('CLINIC_PILOT_BRANCH_NAME', $_ENV) ? $_ENV['CLINIC_PILOT_BRANCH_NAME'] : null;
    $previousServer = array_key_exists('CLINIC_PILOT_BRANCH_NAME', $_SERVER) ? $_SERVER['CLINIC_PILOT_BRANCH_NAME'] : null;
    $previousPutenv = getenv('CLINIC_PILOT_BRANCH_NAME');

    unset($_ENV['CLINIC_PILOT_BRANCH_NAME'], $_SERVER['CLINIC_PILOT_BRANCH_NAME']);
    putenv('CLINIC_PILOT_BRANCH_NAME');

    try {
        expect((require base_path('config/clinic.php'))['pilot_branch_name'])->toBe('Cabang Utama');

        $_ENV['CLINIC_PILOT_BRANCH_NAME'] = 'Cabang Uji';
        $_SERVER['CLINIC_PILOT_BRANCH_NAME'] = 'Cabang Uji';
        putenv('CLINIC_PILOT_BRANCH_NAME=Cabang Uji');
        expect((require base_path('config/clinic.php'))['pilot_branch_name'])->toBe('Cabang Uji');
    } finally {
        unset($_ENV['CLINIC_PILOT_BRANCH_NAME'], $_SERVER['CLINIC_PILOT_BRANCH_NAME']);
        putenv('CLINIC_PILOT_BRANCH_NAME');

        if ($previousEnv !== null) {
            $_ENV['CLINIC_PILOT_BRANCH_NAME'] = $previousEnv;
        }
        if ($previousServer !== null) {
            $_SERVER['CLINIC_PILOT_BRANCH_NAME'] = $previousServer;
        }
        if ($previousPutenv !== false) {
            putenv('CLINIC_PILOT_BRANCH_NAME='.$previousPutenv);
        }
    }
});
