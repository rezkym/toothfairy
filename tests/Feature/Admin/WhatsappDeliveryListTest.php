<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\ListPagination;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-255, MT-T12.7b-01: tabel pengiriman `admin/whatsapp` berpaginasi di server (`{data, links, meta}`, terbaru dulu, ID sebagai
 * penentu akhir) dan bisa dicari lewat `q`: HANYA kode galat dan label status (D-20) yang tampil di tabel; nomor tujuan OTP
 * (tersamar) tidak dicari dan data yang tampil tidak bertambah (04-security-privacy.md §Privasi, D-202). Tanpa N+1 (`otpChallenge`).
 */
beforeEach(function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => str_repeat('s', 40)]);
    Http::preventStrayRequests();
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => whatsappMainSessionResponse(['connection' => 'connected'])]);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

function deliveryAttempt(array $attributes = []): WhatsappDeliveryAttempt
{
    return WhatsappDeliveryAttempt::factory()->create($attributes);
}

function deliveryListQueryCount(User $viewer, string $url = '/admin/whatsapp'): int
{
    test()->actingAs($viewer)->get($url)->assertOk(); // pemanasan cache izin
    DB::enableQueryLog();
    test()->actingAs($viewer)->get($url)->assertOk();
    $count = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    return $count;
}

it('D-255, D-286: pengiriman berpaginasi per ListPagination::PER_PAGE, terbaru dulu, dengan links, meta, dan filters', function () {
    $rows = collect(range(1, ListPagination::PER_PAGE + 5))->map(fn (int $minute) => deliveryAttempt(['created_at' => Carbon::parse('2026-11-13 08:00:00', 'UTC')->addMinutes($minute)]));

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', ListPagination::PER_PAGE)
            ->where('deliveries.data.0.id', $rows[ListPagination::PER_PAGE + 4]->id)->where('deliveries.data.'.(ListPagination::PER_PAGE - 1).'.id', $rows[5]->id)
            ->where('deliveries.meta.total', ListPagination::PER_PAGE + 5)->where('deliveries.links.prev', null)
            ->where('deliveries.links.next', fn (string $url) => str_contains($url, 'page=2'))->where('filters', ['q' => null]));
    $this->get('/admin/whatsapp?page=2')->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 5)->where('deliveries.data.0.id', $rows[4]->id));
});

it('D-255: urutan deterministik: waktu sama diurut ID turun', function () {
    $same = collect(range(1, 3))->map(fn () => deliveryAttempt(['created_at' => '2026-11-13 09:00:00']));

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->where('deliveries.data.0.id', $same[2]->id)->where('deliveries.data.2.id', $same[0]->id));
});

it('D-255: q mencocokkan kode galat (potongan) dan label status D-20, tanpa membedakan huruf besar kecil', function () {
    $byCode = deliveryAttempt(['delivery_state' => WhatsappDeliveryState::AcceptedByClient, 'error_code' => 'rate_limited']);
    $failed = deliveryAttempt(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed']);
    $disconnected = deliveryAttempt(['delivery_state' => WhatsappDeliveryState::ConnectionDisconnected, 'error_code' => 'needs_pairing']);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp?q=LIMIT')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $byCode->id)->where('filters', ['q' => 'LIMIT']));
    $this->get('/admin/whatsapp?q=gagal')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $failed->id));
    $this->get('/admin/whatsapp?q=terputus')
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $disconnected->id));
    foreach (['%', 'r_te', '%limit'] as $wildcard) { // wildcard LIKE dicari apa adanya: 'r_te' bukan potongan 'rate_limited'
        $this->get('/admin/whatsapp?'.http_build_query(['q' => $wildcard]))->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 0));
    }
});

it('D-255, 04-security-privacy.md §Privasi: q tidak mencari nomor tujuan OTP (nomor penuh maupun potongan tersamar)', function (string $keyword) {
    $challenge = OtpChallenge::factory()->create(['phone' => '6281234567890']);
    deliveryAttempt(['otp_challenge_id' => $challenge->id]);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp?'.http_build_query(['q' => $keyword]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 0)->where('deliveries.meta.total', 0));
})->with(['nomor penuh' => ['6281234567890'], 'format lokal' => ['081234567890'], 'empat digit akhir' => ['7890'], 'tersamar' => ['0812']]);

it('D-255: q lebih dari 100 karakter atau larik ditolak 422', function (mixed $value) {
    $this->actingAs($this->superadmin)->getJson('/admin/whatsapp?'.http_build_query(['q' => $value]))
        ->assertUnprocessable()->assertJsonValidationErrors('q');
})->with(['terlalu panjang' => [str_repeat('a', 101)], 'larik' => [['a']]]);

it('D-255, D-202: tanpa N+1 pada otpChallenge: jumlah query tidak tumbuh seiring jumlah baris', function () {
    foreach (range(1, 2) as $ignored) {
        deliveryAttempt();
    }
    $few = deliveryListQueryCount($this->superadmin);
    foreach (range(1, 25) as $ignored) {
        deliveryAttempt();
    }

    expect(deliveryListQueryCount($this->superadmin))->toBe($few);
});

it('D-255: otorisasi halaman tidak berubah: tanpa izin whatsapp.manage 403', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('patient');

    $this->actingAs($user)->get('/admin/whatsapp?q=gagal')->assertForbidden();
});

it('D-255, 04-security-privacy.md §Privasi (WhatsApp): baris hasil cari tetap memuat nomor tersamar saja, tanpa nomor penuh', function () {
    $challenge = OtpChallenge::factory()->create(['phone' => '6281234567890']);
    deliveryAttempt(['otp_challenge_id' => $challenge->id, 'error_code' => 'send_failed']);

    $response = $this->actingAs($this->superadmin)->get('/admin/whatsapp?q=send_failed')->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.phone_masked', '0812••••7890'));

    expect(json_encode($response->viewData('page')['props']['deliveries']['data'], JSON_THROW_ON_ERROR))
        ->not->toContain('6281234567890')->not->toContain('81234567890');
});
