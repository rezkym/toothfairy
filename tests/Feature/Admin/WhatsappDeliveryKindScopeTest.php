<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
| PK-44.5, domains/12-whatsapp-service/data.md §1 dan backend §2: catatan pemberitahuan dari laporan layanan tidak masuk tabel pengiriman OTP
| di `admin/whatsapp`. Gagal 24 jam dihitung per pengirim untuk semua jenis (D-884, D-890); nomor tampil dari `destination_masked`, atau dari tantangan
| OTP untuk baris lama; bentuk props tidak berubah dan tidak ada query per baris.
*/
beforeEach(function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => str_repeat('s', 40)]);
    Http::preventStrayRequests();
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => whatsappMainSessionResponse(['connection' => 'connected'])]);
    $this->travelTo(Carbon::parse('2026-12-18 10:00:00', 'UTC'));
    $this->withoutVite();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

function kindScopeAttempt(array $attributes = []): WhatsappDeliveryAttempt
{
    return WhatsappDeliveryAttempt::factory()->create($attributes);
}

function kindScopeNotification(array $attributes = []): WhatsappDeliveryAttempt
{
    return kindScopeAttempt([
        'otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'branch:3', 'destination_masked' => '0812••••7890', ...$attributes,
    ]);
}

function kindScopeQueryCount(User $viewer): int
{
    test()->actingAs($viewer)->get('/admin/whatsapp')->assertOk(); // pemanasan cache izin
    DB::enableQueryLog();
    test()->actingAs($viewer)->get('/admin/whatsapp')->assertOk();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    return $count;
}

it('PK-44.5, Contoh D: tabel pengiriman OTP hanya memuat baris kind otp, catatan pemberitahuan tidak tampil', function () {
    $otp = kindScopeAttempt(['created_at' => '2026-12-18 09:00:00']);
    kindScopeNotification(['created_at' => '2026-12-18 09:30:00']);
    kindScopeNotification(['created_at' => '2026-12-18 09:40:00', 'request_id' => '9d1f5c3e-7a24-4b80-8e6d-2c4a1f0b7e93']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $otp->id)->where('deliveries.meta.total', 1));
});

it('PK-44.5, Contoh D: D-884, D-890: kegagalan cabang tidak menambah hitungan nomor utama', function () {
    kindScopeAttempt(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed', 'created_at' => '2026-12-18 09:00:00']);
    kindScopeNotification(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed', 'created_at' => '2026-12-18 09:30:00']);
    kindScopeNotification([
        'delivery_state' => WhatsappDeliveryState::ConnectionDisconnected, 'error_code' => 'disconnected', 'created_at' => '2026-12-18 09:45:00',
        'request_id' => '9d1f5c3e-7a24-4b80-8e6d-2c4a1f0b7e93',
    ]);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->missing('deliveryFailures')->where('numbers.0.session', 'main')->where('numbers.0.failures_24h', 1)->has('deliveries.data', 1));
});

it('PK-44.5: D-884, D-890: pemberitahuan nomor utama dihitung tanpa masuk tabel OTP', function () {
    kindScopeNotification(['sender' => 'main', 'delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed', 'created_at' => '2026-12-18 09:30:00']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->missing('deliveryFailures')->where('numbers.0.session', 'main')->where('numbers.0.failures_24h', 1)->has('deliveries.data', 0));
});

it('PK-44.5: baris OTP dari laporan layanan (tanpa tantangan, dengan nomor tersamar) tampil dengan nomor dari destination_masked', function () {
    $reported = kindScopeNotification(['kind' => 'otp', 'sender' => 'main', 'destination_masked' => '0812••••7890']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $reported->id)
            ->where('deliveries.data.0.phone_masked', '0812••••7890'));
});

it('PK-44.5: baris lama tanpa destination_masked tetap menampilkan nomor tersamar dari tantangan OTP', function () {
    $challenge = OtpChallenge::factory()->create(['phone' => '6281234567890']);
    kindScopeAttempt(['otp_challenge_id' => $challenge->id]);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.phone_masked', '0812••••7890'));
});

it('PK-44.5: bentuk baris tabel tidak berubah: tujuh field yang sama, tanpa kind, sender, request_id, atau nomor penuh', function () {
    kindScopeNotification(['kind' => 'otp', 'sender' => 'main']);

    $response = $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    $row = $response->viewData('page')['props']['deliveries']['data'][0];
    expect(array_keys($row))->toBe(['id', 'attempted_at', 'phone_masked', 'attempt_number', 'delivery_state', 'delivery_state_label', 'error_code']);
});

it('PK-44.5: pencarian q tidak menemukan catatan pemberitahuan', function () {
    kindScopeNotification(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'rate_limited']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp?q=rate_limited')->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 0));
});

it('PK-44.5, 12/backend §2: tanpa query per baris: jumlah query tidak tumbuh seiring jumlah baris campuran', function () {
    foreach (range(1, 2) as $index) {
        kindScopeAttempt();
        kindScopeNotification(['kind' => 'otp', 'request_id' => sprintf('9d1f5c3e-7a24-4b80-8e6d-2c4a1f0b7e%02d', $index)]);
    }
    $few = kindScopeQueryCount($this->superadmin);
    foreach (range(3, 25) as $index) {
        kindScopeAttempt();
        kindScopeNotification(['kind' => 'otp', 'request_id' => sprintf('9d1f5c3e-7a24-4b80-8e6d-2c4a1f0b7e%02d', $index)]);
    }

    expect(kindScopeQueryCount($this->superadmin))->toBe($few);
});

it('D-971: catatan pemberitahuan yang ditutup appointment_changed tidak tampil di tabel pengiriman dan tidak ditemukan pencarian "appointment"', function () {
    kindScopeNotification(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'appointment_changed', 'created_at' => '2026-12-18 09:00:00']);
    $otp = kindScopeAttempt(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed', 'created_at' => '2026-12-18 09:30:00']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $otp->id));
    $this->actingAs($this->superadmin)->get('/admin/whatsapp?q=appointment')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 0)->where('deliveries.meta.total', 0));
});
