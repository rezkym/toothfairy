<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
| MT-T11.2-02 (OPS-02, D-241 butir 2–3, D-202 butir d diganti): props `admin/whatsapp` bertambah `account`, `summary`,
| `deliveryFailures` (kontrak: m11-catatan). Lima props lama tidak berubah (dibuktikan WhatsappConnectionTest).
*/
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

it('D-241 butir 2: tersambung dengan akun → Sehat dan account {phone, name} lengkap', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal']]);

    whsPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('account', ['phone' => '6289876543210', 'name' => 'Klinik Edrizal'])
        ->where('summary', ['status' => 'healthy', 'label' => 'Sehat', 'reason' => null, 'reason_label' => null]));
});

it('D-198: jawaban lama tanpa account → account null, tetap Sehat bila Terhubung', function () {
    whsFake(['connection' => 'connected']);

    whsPage($this)->assertInertia(fn (Assert $page) => $page->where('account', null)->where('summary.status', 'healthy'));
});

it('MT-T11.2-01: tersambung tetapi phone null (akun LID) tetap Sehat; account membawa phone null', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => null, 'name' => 'Klinik Edrizal']]);

    whsPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('account', ['phone' => null, 'name' => 'Klinik Edrizal'])->where('summary.status', 'healthy')->where('summary.reason', null));
});

it('D-241: tiap alasan Bermasalah memakai kode mesin dan label dari lang/id/whatsapp.php', function (array|string $health, string $reason, string $label) {
    whsFake($health);

    whsPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('summary', ['status' => 'problem', 'label' => 'Bermasalah', 'reason' => $reason, 'reason_label' => $label])
        ->where('account', null));
    expect(trans('whatsapp.summary_problem_label'))->toBe('Bermasalah')->and(trans("whatsapp.summary_reason_{$reason}"))->toBe($label);
})->with([
    'terputus' => [['connection' => 'disconnected'], 'disconnected', 'Terputus'],
    'perlu pairing' => [['connection' => 'needs_pairing'], 'needs_pairing', 'Perlu pairing'],
    'layanan tidak dapat dihubungi' => ['gagal_koneksi', 'unreachable', 'Layanan tidak dapat dihubungi'],
    'jawaban tidak dikenal' => [['connection' => 'aneh'], 'unreachable', 'Layanan tidak dapat dihubungi'],
]);

it('D-241: account tidak diteruskan bila tidak Terhubung walau service mengirimnya', function () {
    whsFake(['connection' => 'disconnected', 'account' => ['phone' => '6289876543210', 'name' => 'Lama']]);

    whsPage($this)->assertInertia(fn (Assert $page) => $page->where('account', null));
});

it('OQ-29, D-241 butir 3: gagal 24 jam terakhir = failed + connection_disconnected, batas tepat 24 jam ikut, waktu terakhir ISO UTC', function () {
    whsFake(['connection' => 'connected']);
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-12 10:00:00'); // tepat 24 jam: ikut
    whsFailure(WhatsappDeliveryState::ConnectionDisconnected, '2026-11-13 08:30:00');
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:15:00'); // terbaru
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-12 09:59:59'); // lewat 24 jam: tidak
    foreach ([WhatsappDeliveryState::AcceptedByClient, WhatsappDeliveryState::Queued, WhatsappDeliveryState::Attempted] as $state) {
        whsFailure($state, '2026-11-13 09:50:00'); // state lain tidak terhitung
    }

    whsPage($this)->assertInertia(fn (Assert $page) => $page
        ->where('deliveryFailures', ['count' => 3, 'last_failed_at' => '2026-11-13T09:15:00.000000Z']));
});

it('OQ-29: tanpa kegagalan → count 0 dan last_failed_at null; kegagalan lama saja juga 0', function () {
    whsFake(['connection' => 'connected']);

    whsPage($this)->assertInertia(fn (Assert $page) => $page->where('deliveryFailures', ['count' => 0, 'last_failed_at' => null]));

    whsFailure(WhatsappDeliveryState::Failed, '2026-11-01 00:00:00');
    whsPage($this)->assertInertia(fn (Assert $page) => $page->where('deliveryFailures', ['count' => 0, 'last_failed_at' => null]));
});

it('D-241: kegagalan tetap dihitung saat layanan tak terjangkau (hanya dari database)', function () {
    whsFake('gagal_koneksi');
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:00:00');

    whsPage($this)->assertInertia(fn (Assert $page) => $page->where('deliveryFailures.count', 1)->where('summary.reason', 'unreachable'));
});

it('DL-32, D-202: props whitelist — delapan key, bentuk persis, tanpa data pasien atau bidang mentah service', function () {
    whsFake(['connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal'], 'secret' => 'RAHASIA-LAIN']);
    whsFailure(WhatsappDeliveryState::Failed, '2026-11-13 09:00:00');

    $response = whsPage($this);
    $props = $response->viewData('page')['props'];

    expect(array_keys($props))->toContain('connection', 'qr', 'serviceError', 'checkedAt', 'deliveries', 'account', 'summary', 'deliveryFailures')
        ->and(array_keys($props['account']))->toBe(['phone', 'name'])
        ->and(array_keys($props['summary']))->toBe(['status', 'label', 'reason', 'reason_label'])
        ->and(array_keys($props['deliveryFailures']))->toBe(['count', 'last_failed_at'])
        ->and(json_encode($props))->not->toContain('RAHASIA-LAIN');
});
