<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// OPS-02, D-883, D-884, D-890. Data akun dan kegagalan hanya ada di baris nomor.
const WHS_URL = 'http://whatsapp.test:3001';

beforeEach(function () {
    config(['services.whatsapp.url' => WHS_URL, 'services.whatsapp.secret' => 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21']);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    $this->withoutVite();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Http::preventStrayRequests();
});

function whsFake(array|string $health): void
{
    Http::fake([
        WHS_URL.'/internal/sessions' => $health === 'gagal_koneksi' ? Http::failedConnection() : whatsappMainSessionResponse($health),
        WHS_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null], 200),
    ]);
}

function whsPage(object $test): TestResponse
{
    return $test->actingAs($test->superadmin)->get('/admin/whatsapp')->assertOk();
}

function whsFailure(WhatsappDeliveryState $state, string $createdAt): WhatsappDeliveryAttempt
{
    return WhatsappDeliveryAttempt::factory()->create(['delivery_state' => $state, 'error_code' => 'send_failed', 'created_at' => $createdAt, 'updated_at' => $createdAt]);
}

it('D-883: akun tersambung hanya mengirim nomor tersamar dan nama', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal']]);
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('account')->missing('summary')
        ->where('numbers.0.phone_masked', '0898••••3210')->where('numbers.0.account_name', 'Klinik Edrizal'));
});

it('D-198, D-890: jawaban tanpa akun tetap tersambung dengan dua nilai kosong', function () {
    whsFake(['connection' => 'connected']);
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('account')->missing('summary')
        ->where('numbers.0.state', 'connected')->where('numbers.0.phone_masked', null)->where('numbers.0.account_name', null));
});

it('D-883: akun LID tetap tersambung dan membawa nama tanpa nomor', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => null, 'name' => 'Klinik Edrizal']]);
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('summary')->where('numbers.0.state', 'connected')
        ->where('numbers.0.phone_masked', null)->where('numbers.0.account_name', 'Klinik Edrizal'));
});

it('D-569, D-890: label pada baris menggantikan alasan ringkasan', function (string $state, string $label) {
    whsFake(['connection' => $state]);
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('summary')->missing('account')
        ->where('numbers.0.state', $state)->where('numbers.0.state_label', $label));
})->with([['disconnected', 'Terputus'], ['needs_pairing', 'Perlu scan QR']]);

it('D-887: layanan atau jawaban gagal tidak menghasilkan baris tebakan', function (array|string $health, string $code) {
    whsFake($health);
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('summary')->missing('account')
        ->where('numbers', null)->where('serviceError.code', $code));
})->with([['gagal_koneksi', 'connection_failed'], [['connection' => 'aneh'], 'unexpected_response']]);

it('D-890: saat terputus akun mentah tidak diteruskan walau dikirim layanan', function () {
    whsFake(['connection' => 'disconnected', 'account' => ['phone' => '6289876543210', 'name' => 'Lama']]);
    $response = whsPage($this);
    $response->assertInertia(fn (Assert $page) => $page->missing('account')->missing('summary'));
    expect(json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR))->not->toContain('6289876543210');
});

it('OQ-29, D-884: gagal 24 jam terakhir = failed + connection_disconnected, batas tepat 24 jam ikut', function () {
    whsFake(['connection' => 'connected']);
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-12 10:00:00'); // tepat 24 jam: ikut
    whsFailure(WhatsappDeliveryState::ConnectionDisconnected, '2026-11-13 08:30:00');
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:15:00'); // terbaru
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-12 09:59:59'); // lewat 24 jam: tidak
    foreach ([WhatsappDeliveryState::AcceptedByClient, WhatsappDeliveryState::Queued, WhatsappDeliveryState::Attempted] as $state) {
        whsFailure($state, '2026-11-13 09:50:00'); // state lain tidak terhitung
    }

    whsPage($this)->assertInertia(fn (Assert $page) => $page
        ->missing('deliveryFailures')->where('numbers.0.failures_24h', 3));
});

it('OQ-29: tanpa kegagalan → angka nol; kegagalan lama saja juga 0', function () {
    whsFake(['connection' => 'connected']);

    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('deliveryFailures')->where('numbers.0.failures_24h', 0));

    whsFailure(WhatsappDeliveryState::Failed, '2026-11-01 00:00:00');
    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('deliveryFailures')->where('numbers.0.failures_24h', 0));
});

it('D-887: saat layanan tidak terjangkau pengiriman gagal tetap terlihat di tabel OTP', function () {
    whsFake('gagal_koneksi');
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:00:00');

    whsPage($this)->assertInertia(fn (Assert $page) => $page->missing('deliveryFailures')->missing('summary')->where('numbers', null)->where('serviceError.code', 'connection_failed')->where('deliveries.data.0.delivery_state', 'failed'));
});

it('DL-32, D-890: props whitelist — enam kunci halaman, bentuk persis, tanpa data pasien atau bidang mentah service', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal'], 'secret' => 'RAHASIA-LAIN']);
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:00:00');

    $response = whsPage($this);
    $props = $response->viewData('page')['props'];

    $shared = ['errors', 'name', 'clinicTimezone', 'notifications', 'pendingApprovalsCount', 'pendingDelegationRequestsCount', 'pendingMedicalChangeRequestsCount', 'auth', 'sidebarOpen'];
    expect(array_values(array_diff(array_keys($props), $shared)))->toEqualCanonicalizing(['numbers', 'pairing', 'serviceError', 'checkedAt', 'deliveries', 'filters'])
        ->and(array_keys($props['numbers'][0]))->toEqualCanonicalizing(['session', 'name', 'branch', 'phone_masked', 'account_name', 'state', 'state_label', 'last_connected_at', 'failures_24h'])
        ->and(json_encode($props, JSON_THROW_ON_ERROR))->not->toContain('RAHASIA-LAIN')->not->toContain('6289876543210');
});
