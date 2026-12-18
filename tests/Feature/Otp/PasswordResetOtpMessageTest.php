<?php

use App\Models\OtpChallenge;
use App\Models\User;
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
