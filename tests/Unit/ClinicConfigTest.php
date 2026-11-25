<?php

use Illuminate\Support\Env;
use Tests\TestCase;

uses(TestCase::class);

// Nilai harapan dari tabel 05-backend-schema.md §4.12 (config/clinic.php).
dataset('aturan bisnis klinik', [
    'booking_horizon_months' => ['booking_horizon_months', 12],
    'self_cancellation_cutoff_minutes' => ['self_cancellation_cutoff_minutes', 60],
    'temporary_password_changes_per_minute' => ['temporary_password_changes_per_minute', 5],
    'settings_password_changes_per_minute' => ['settings_password_changes_per_minute', 6],
    'otp_valid_minutes' => ['otp_valid_minutes', 5],
    'otp_max_attempts' => ['otp_max_attempts', 5],
    'otp_resend_seconds' => ['otp_resend_seconds', 60],
    'otp_requests_per_hour' => ['otp_requests_per_hour', 5],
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
    'assistant_invite_accepts_per_minute' => ['assistant_invite_accepts_per_minute', 5],
    'login_attempts_per_minute' => ['login_attempts_per_minute', 5],
]);

it('menyediakan aturan bisnis tetap klinik', function (string $key, int $value) {
    expect(config("clinic.{$key}"))->toBe($value);
})->with('aturan bisnis klinik');

it('hanya berisi key yang tercantum di tabel schema', function () {
    expect(array_keys(config('clinic')))->toEqualCanonicalizing([
        'pilot_branch_name',
        'timezone',
        'booking_horizon_months',
        'self_cancellation_cutoff_minutes',
        'temporary_password_changes_per_minute',
        'settings_password_changes_per_minute',
        'otp_valid_minutes',
        'otp_max_attempts',
        'otp_resend_seconds',
        'otp_requests_per_hour',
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
        'notification_panel_limit',
        'polling_requests_per_minute',
    ]);
});

it('D-56: memakai zona waktu klinik Asia/Jakarta untuk tahun No. RM', function () {
    expect(config('clinic.timezone'))->toBe('Asia/Jakarta');
});

it('D-53: nama cabang pilot berasal dari env dengan default Cabang Utama', function () {
    $environment = Env::getRepository();
    $previousName = $environment->get('CLINIC_PILOT_BRANCH_NAME');

    try {
        $environment->clear('CLINIC_PILOT_BRANCH_NAME');
        expect((require base_path('config/clinic.php'))['pilot_branch_name'])->toBe('Cabang Utama');

        $environment->set('CLINIC_PILOT_BRANCH_NAME', 'Cabang Uji');
        expect((require base_path('config/clinic.php'))['pilot_branch_name'])->toBe('Cabang Uji');
    } finally {
        if ($previousName === null) {
            $environment->clear('CLINIC_PILOT_BRANCH_NAME');
        } else {
            $environment->set('CLINIC_PILOT_BRANCH_NAME', $previousName);
        }
    }
});
