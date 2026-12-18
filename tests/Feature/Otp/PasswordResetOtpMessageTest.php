<?php

use App\Actions\Otp\RequestPasswordResetOtp;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

it('D-278, AUTH-11: pesan yang diantrekan memuat nama klinik dan masa berlaku dari konfigurasi serta kode yang sah', function () {
    $url = 'http://whatsapp.test:3001';
    config([
        'app.name' => 'Klinik Uji Nama',
        'clinic.otp_valid_minutes' => 7,
        'services.whatsapp.url' => $url,
        'services.whatsapp.secret' => 'rahasia-uji-pesan',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        $url.'/internal/sessions' => fn () => whatsappMainSessionResponse(['connection' => 'connected']),
        $url.'/internal/messages' => fn (Request $request) => whatsappEnqueueAccepted($request),
    ]);
    User::factory()->create(['phone' => '6281234567890']);

    $this->post(route('password.otp.request'), ['phone' => '081234567890'])
        ->assertRedirect(route('password.otp.verify'));

    $code = whatsappLastEnqueuedOtp();
    $messages = whatsappEnqueuedMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['message'])->toBe("Kode pemulihan akun Klinik Uji Nama: {$code}. Berlaku 7 menit. Jangan berikan kode ini kepada siapa pun.")
        ->and(Hash::check($code, OtpChallenge::query()->sole()->otp_hash))->toBeTrue();
});

it('A6: galat tak terduga saat mengantrekan OTP diteruskan tanpa mencatat hasil kirim', function () {
    $url = 'http://whatsapp.test:3001';
    config(['services.whatsapp.url' => $url, 'services.whatsapp.secret' => 'rahasia-uji-pesan']);
    Http::preventStrayRequests();
    Http::fake([
        $url.'/internal/sessions' => fn () => whatsappMainSessionResponse(['connection' => 'connected']),
        $url.'/internal/messages' => fn () => throw new RuntimeException('bug'),
    ]);
    User::factory()->create(['phone' => '6281234567890']);

    expect(fn () => app(RequestPasswordResetOtp::class)->handle('6281234567890', '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40'))
        ->toThrow(RuntimeException::class, 'bug');
    expect(WhatsappDeliveryAttempt::query()->count())->toBe(0);
});
