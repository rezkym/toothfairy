<?php

use App\Models\User;
use App\Notifications\ManualPasswordResetIssued;
use Carbon\CarbonImmutable;

it('D-56/204: waktu notifikasi reset mengikuti zona klinik termasuk pergantian tanggal', function (string $timezone, string $time) {
    config(['clinic.timezone' => $timezone]);
    $this->travelTo(CarbonImmutable::parse('2026-11-13 18:00:00', 'UTC'));
    $issuer = User::factory()->create()->assignRole('superadmin');
    $notification = new ManualPasswordResetIssued($issuer);
    expect($notification->toArray($issuer))->toBe([
        'issued_by_role' => 'superadmin', 'issued_at' => '2026-11-13T18:00:00.000000Z',
        'message' => 'Kode reset password akun Anda dibuat oleh Superadmin pada '.$time.'. Jika Anda tidak memintanya, segera hubungi klinik.',
    ]);
})->with([['Asia/Jakarta', '14 Nov 2026, 01.00'], ['Asia/Jayapura', '14 Nov 2026, 03.00']]);
