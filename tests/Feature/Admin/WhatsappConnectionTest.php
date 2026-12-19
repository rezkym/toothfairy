<?php

use App\Enums\AssignmentStatus;
use App\Enums\WhatsappDeliveryState;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\ListPagination;
use App\Support\WhatsappSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Harapan dari domains/11-admin-settings/ui.md §2 (halaman admin/whatsapp), domains/12-whatsapp-service/backend.md §1 (kontrak service, D-196, D-198),
| domains/02-access-organization/spec.md §6.3, domains/12-whatsapp-service/spec.md §6, design/05-ux-writing.md §15, PRD OPS-02/OPS-04, domains/12-whatsapp-service/backend.md §1 dan keputusan D-202 (props, otorisasi, tanpa audit,
| tanpa polling, no-store). Bagian status saja; bagian "Pairing ulang" ada di blok lain file ini.
*/

const WAC_URL = 'http://whatsapp.test:3001';
const WAC_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const WAC_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA';

beforeEach(function () {
    config(['services.whatsapp.url' => WAC_URL, 'services.whatsapp.secret' => WAC_SECRET]);
    $this->travelTo(Carbon::parse('2026-11-13 10:00:00', 'UTC'));
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Http::preventStrayRequests();
});

/** @param array{0: int, 1: mixed}|string $health 'gagal_koneksi' atau [status, body]; @param array{0: int, 1: mixed}|string $qr idem */
function wacFake(array|string $health, array|string $qr = [200, ['qr' => null]]): void
{
    Http::fake([
        WAC_URL.'/internal/sessions' => $health === 'gagal_koneksi' ? Http::failedConnection() : whatsappMainSessionResponse($health[1], $health[0]),
        WAC_URL.'/internal/sessions/main/pairing-qr' => $qr === 'gagal_koneksi' ? Http::failedConnection() : Http::response($qr[1], $qr[0]),
    ]);
}

function wacQrRequests(): int
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/internal/sessions/main/pairing-qr'))->count();
}

it('OPS-04, D-202: kontrak route GET /admin/whatsapp, nama admin.whatsapp.show, render admin/whatsapp', function () {
    wacFake([200, ['connection' => 'connected']]);

    expect(route('admin.whatsapp.show', absolute: false))->toBe('/admin/whatsapp');
    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/whatsapp', false)
            ->hasAll(['connection', 'qr', 'serviceError', 'checkedAt', 'deliveries', 'account', 'summary', 'deliveryFailures']));
});

it('OPS-02, OPS-04, D-202: status terhubung — label, tanpa QR, tanpa panggilan QR, checkedAt UTC, no-store', function () {
    wacFake([200, ['connection' => 'connected']]);

    $response = $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/whatsapp', false)
        ->where('connection', ['state' => 'connected', 'label' => 'Tersambung'])
        ->where('qr', null)->where('serviceError', null)
        ->where('checkedAt', '2026-11-13T10:00:00.000000Z')->where('deliveries.data', []));
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(wacQrRequests())->toBe(0);
});

it('OPS-04, D-202: status terputus — label Terputus, QR tidak diminta dan tidak dikirim', function () {
    wacFake([200, ['connection' => 'disconnected']], [200, ['qr' => WAC_QR]]);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection', ['state' => 'disconnected', 'label' => 'Terputus'])
            ->where('qr', null)->where('serviceError', null));
    expect(wacQrRequests())->toBe(0);
});

it('OPS-04, domains/12-whatsapp-service/backend.md §1, D-202: perlu pairing — QR data URL dikirim hanya ke halaman ini; belum ada QR → null', function (?string $serviceQr) {
    wacFake([200, ['connection' => 'needs_pairing']], [200, ['qr' => $serviceQr]]);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection', ['state' => 'needs_pairing', 'label' => 'Perlu scan QR'])
            ->where('qr', $serviceQr)->where('serviceError', null));
    expect(wacQrRequests())->toBe(1);
})->with(['ada QR' => [WAC_QR], 'belum ada QR' => [null]]);

it('OPS-08, D-198, D-202: layanan tidak bisa dipakai → 200 dengan serviceError jujur, tanpa status/QR, tabel tetap tampil', function (array|string $health, string $code, string $message) {
    $attempt = WhatsappDeliveryAttempt::factory()->create(['delivery_state' => WhatsappDeliveryState::Failed, 'error_code' => 'send_failed']);
    wacFake($health);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection', null)->where('qr', null)
            ->where('serviceError', ['code' => $code, 'message' => $message])
            ->has('deliveries.data', 1)->where('deliveries.data.0.id', $attempt->id));
    expect(wacQrRequests())->toBe(0);
})->with([
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed', 'Layanan WhatsApp tidak dapat dihubungi.'],
    'secret ditolak 401' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature', 'Layanan WhatsApp menolak tanda tangan permintaan.'],
    'jawaban tidak dikenal' => [[200, ['connection' => 'aneh']], 'unexpected_response', 'Layanan WhatsApp memberi jawaban yang tidak dikenal.'],
    'status 500' => [[500, ['error_code' => 'internal_error']], 'unexpected_response', 'Layanan WhatsApp memberi jawaban yang tidak dikenal.'],
]);

it('OPS-08, D-198, D-202: secret kosong → not_configured tanpa mengirim request apa pun', function (string $key) {
    config([$key => '']);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('connection', null)->where('qr', null)
            ->where('serviceError', ['code' => 'not_configured', 'message' => 'Layanan WhatsApp belum dikonfigurasi.']));
    Http::assertNothingSent();
})->with(['services.whatsapp.secret', 'services.whatsapp.url']);

it('OPS-04, D-202: perlu pairing tetapi QR gagal diambil → status tetap tampil, qr null, serviceError terisi', function () {
    wacFake([200, ['connection' => 'needs_pairing']], 'gagal_koneksi');

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('connection', ['state' => 'needs_pairing', 'label' => 'Perlu scan QR'])->where('qr', null)
            ->where('serviceError', ['code' => 'connection_failed', 'message' => 'Layanan WhatsApp tidak dapat dihubungi.']));
});

it('OPS-03, D-20, D-202, D-255, D-286: tabel pengiriman — terbaru dulu (10 per halaman, bawaan D-286; baris ke-11 di halaman 2), label D-20, nomor tersamar, kolom whitelist', function () {
    wacFake([200, ['connection' => 'connected']]);
    $first = WhatsappDeliveryAttempt::factory()->create([
        'otp_challenge_id' => OtpChallenge::factory()->create(['phone' => '6281234567890'])->id,
        'attempt_number' => 2, 'delivery_state' => WhatsappDeliveryState::AcceptedByClient,
        'created_at' => '2026-11-13 09:00:00',
    ]);
    $rows = [];

    foreach (range(1, 10) as $minute) {
        $rows[] = WhatsappDeliveryAttempt::factory()->create([
            'delivery_state' => WhatsappDeliveryState::ConnectionDisconnected, 'error_code' => 'needs_pairing',
            'created_at' => Carbon::parse('2026-11-13 09:30:00', 'UTC')->addMinutes($minute),
        ]);
    }

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('deliveries.data', ListPagination::PER_PAGE)->where('deliveries.meta.total', 11)
            ->where('deliveries.data.0.id', $rows[9]->id)->where('deliveries.data.9.id', $rows[0]->id)
            ->where('deliveries.data.0.delivery_state', 'connection_disconnected')
            ->where('deliveries.data.0.delivery_state_label', 'WhatsApp terputus')
            ->where('deliveries.data.0.error_code', 'needs_pairing')
            ->where('deliveries.data.0.attempted_at', '2026-11-13T09:40:00.000000Z'));
    expect(WhatsappDeliveryAttempt::query()->count())->toBe(11);
    $this->get('/admin/whatsapp?page=2')->assertInertia(fn (Assert $page) => $page->has('deliveries.data', 1)->where('deliveries.data.0.id', $first->id));

    $first->forceFill(['created_at' => '2026-11-13 09:50:00'])->save();
    $this->get('/admin/whatsapp')->assertInertia(fn (Assert $page) => $page
        ->where('deliveries.data.0', [
            'id' => $first->id,
            'attempted_at' => '2026-11-13T09:50:00.000000Z',
            'phone_masked' => '0812••••7890',
            'attempt_number' => 2,
            'delivery_state' => 'accepted_by_client',
            'delivery_state_label' => 'Diterima layanan WhatsApp',
            'error_code' => null,
        ]));
});

it('OPS-03, D-20, D-202: label seluruh WhatsappDeliveryState tampil tanpa kata Terkirim/Sampai', function (WhatsappDeliveryState $state, string $label) {
    wacFake([200, ['connection' => 'connected']]);
    WhatsappDeliveryAttempt::factory()->create(['delivery_state' => $state]);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')
        ->assertInertia(fn (Assert $page) => $page->where('deliveries.data.0.delivery_state_label', $label));
    expect($label)->not->toContain('Terkirim')->not->toContain('Sampai');
})->with([
    [WhatsappDeliveryState::Queued, 'Dalam antrean'],
    [WhatsappDeliveryState::Attempted, 'Sedang dikirim'],
    [WhatsappDeliveryState::AcceptedByClient, 'Diterima layanan WhatsApp'],
    [WhatsappDeliveryState::Failed, 'Gagal'],
    [WhatsappDeliveryState::ConnectionDisconnected, 'WhatsApp terputus'],
]);

it('OPS-03, 04-security-privacy.md §Privasi (di layar), D-202: props tidak memuat OTP, hash, nomor penuh, request_id, atau id challenge', function () {
    wacFake([200, ['connection' => 'needs_pairing']], [200, ['qr' => WAC_QR]]);
    $challenge = OtpChallenge::factory()->create(['phone' => '6281234567890', 'reset_token_hash' => str_repeat('a', 64)]);
    $attempt = WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => $challenge->id]);

    $response = $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();
    $props = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->not->toContain('6281234567890')->not->toContain('081234567890')->not->toContain('81234567890')
        ->not->toContain($attempt->request_id)->not->toContain($challenge->otp_hash)->not->toContain(str_repeat('a', 64))
        ->not->toContain('otp_hash')->not->toContain('request_id')->not->toContain('otp_challenge_id')
        ->not->toContain('message')->not->toContain(WAC_SECRET);
    $response->assertInertia(fn (Assert $page) => $page->has('deliveries.data.0', fn (Assert $row) => $row
        ->hasAll(['id', 'attempted_at', 'phone_masked', 'attempt_number', 'delivery_state', 'delivery_state_label', 'error_code'])));
});

it('OPS-04, D-202: halaman hanya-baca — tidak menulis database maupun audit', function () {
    wacFake([200, ['connection' => 'connected']]);
    WhatsappDeliveryAttempt::factory()->create();
    $before = WhatsappDeliveryAttempt::query()->count();

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    expect(WhatsappDeliveryAttempt::query()->count())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-04, ACCESS-09, D-202: role lain tanpa permission ditolak 403 dan service tidak dihubungi', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }

    $this->actingAs($user)->get('/admin/whatsapp')->assertForbidden();
    Http::assertNothingSent();
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('OPS-04, D-202, D-244 (P4), D-439, D-555: pemegang permission eksplisit whatsapp.manage non-Admin ditolak 403 dan service tidak dihubungi', function () {
    wacFake([200, ['connection' => 'connected']]);
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439, D-577: izin langsung tanpa role Superadmin tidak membuka halaman WhatsApp.
    $user = User::factory()->withCurrentConsent()->create()->givePermissionTo('whatsapp.manage');

    $this->withoutVite()->actingAs($user)->get('/admin/whatsapp')->assertForbidden();
    Http::assertNothingSent();
});

it('OPS-04, D-202: Superadmin tanpa permission tidak mendapat bypass role', function () {
    Role::findByName('superadmin')->revokePermissionTo('whatsapp.manage');

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertForbidden();
    Http::assertNothingSent();
});

it('AUTH-07, AUTH-15, D-202: tamu, password sementara, dan consent tetap digerbang', function () {
    $this->get('/admin/whatsapp')->assertRedirect(route('login'));
    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->get('/admin/whatsapp')->assertRedirect(route('consent.edit'));
    Http::assertNothingSent();
});

/*
| "Paksa pairing ulang" [D-202]: POST /admin/whatsapp/pairing-reset memanggil service (sesi lama dipindah, QR baru),
| redirect ke halaman status + toast, audit `whatsapp/reset_whatsapp_pairing` (sukses dan gagal).
*/

function wacFakeReset(array|string $reset): void
{
    Http::fake([
        WAC_URL.'/internal/sessions/main/reset' => $reset === 'gagal_koneksi' ? Http::failedConnection() : Http::response($reset[1], $reset[0]),
    ]);
}

it('OPS-04, D-202: kontrak route POST /admin/whatsapp/pairing-reset, nama admin.whatsapp.pairing-reset', function () {
    expect(route('admin.whatsapp.pairing-reset', absolute: false))->toBe('/admin/whatsapp/pairing-reset');
});

it('OPS-04, D-202: reset sukses — POST bertanda tangan ke service, redirect, toast success, audit persis', function () {
    wacFakeReset([200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]]);

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')
        ->assertRedirect('/admin/whatsapp')->assertSessionHasNoErrors();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WAC_URL.'/internal/sessions/main/reset'
        && $request->body() === ''
        && $request->header('X-Signature') === [WhatsappSignature::compute(WAC_SECRET, (string) now()->getTimestamp(), 'POST', '/internal/sessions/main/reset', '')]);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('whatsapp')->and($audit->description)->toBe('reset_whatsapp_pairing')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->superadmin->id)
        ->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull()
        ->and($audit->properties->all())->toEqual(['session' => 'main', 'result' => 'success', 'device_unlinked' => true, 'error_code' => null]);

    wacFake([200, ['connection' => 'needs_pairing']], [200, ['qr' => WAC_QR]]);
    $this->withoutVite()->get('/admin/whatsapp')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pairing ulang dimulai. Pindai kode QR baru dengan WhatsApp klinik.']));
});

it('OPS-04, D-202: perangkat lama belum terputus — toast warning dan audit device_unlinked=false', function () {
    wacFakeReset([200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => false]]);

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')->assertRedirect('/admin/whatsapp');

    expect(Activity::query()->sole()->properties->all())->toEqual(['session' => 'main', 'result' => 'success', 'device_unlinked' => false, 'error_code' => null]);
    wacFake([200, ['connection' => 'needs_pairing']]);
    $this->withoutVite()->get('/admin/whatsapp')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'warning', 'message' => 'Pairing ulang dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel klinik, lalu pindai kode QR baru.']));
});

it('OPS-04, OPS-08, D-202: reset gagal — toast error, audit failed berisi error_code, tanpa 500', function (array|string $reset, string $code) {
    wacFakeReset($reset);

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')
        ->assertRedirect('/admin/whatsapp')->assertSessionHasNoErrors();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('whatsapp')->and($audit->description)->toBe('reset_whatsapp_pairing')
        ->and($audit->properties->all())->toEqual(['session' => 'main', 'result' => 'failed', 'device_unlinked' => null, 'error_code' => $code]);
    wacFake([200, ['connection' => 'connected']]);
    $this->withoutVite()->get('/admin/whatsapp')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'error', 'message' => 'Pairing ulang gagal dimulai. Periksa status layanan lalu coba lagi.']));
})->with([
    'reset_failed' => [[500, ['error_code' => 'reset_failed']], 'reset_failed'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
    '401' => [[401, ['error_code' => 'invalid_signature']], 'invalid_signature'],
    'jawaban tak dikenal' => [[200, ['connection' => 'connected']], 'unexpected_response'],
]);

it('OPS-04, D-202: secret kosong — not_configured, tanpa request, audit failed', function () {
    config(['services.whatsapp.secret' => '']);

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')->assertRedirect('/admin/whatsapp');

    Http::assertNothingSent();
    expect(Activity::query()->sole()->properties->all())->toEqual(['session' => 'main', 'result' => 'failed', 'device_unlinked' => null, 'error_code' => 'not_configured']);
});

it('domains/12-whatsapp-service/backend.md §1, 04-security-privacy.md §Audit, D-202: audit reset tidak memuat QR, nomor, URL, atau secret; tidak menulis tabel pengiriman', function () {
    wacFakeReset([200, ['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true]]);

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset');

    $audit = json_encode(Activity::query()->sole()->toArray(), JSON_THROW_ON_ERROR);
    expect($audit)->not->toContain(WAC_QR)->not->toContain('whatsapp.test')->not->toContain(WAC_SECRET)->not->toContain('data:image');
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
});

it('OPS-04, ACCESS-09, D-202: reset ditolak 403 untuk role lain dan service tidak dihubungi, tanpa audit', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }

    $this->actingAs($user)->post('/admin/whatsapp/pairing-reset')->assertForbidden();

    Http::assertNothingSent();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('OPS-04, D-202: Superadmin tanpa permission tidak mendapat bypass pada reset', function () {
    Role::findByName('superadmin')->revokePermissionTo('whatsapp.manage');

    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')->assertForbidden();

    Http::assertNothingSent();
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-07, AUTH-15, D-202: reset oleh tamu, password sementara, dan tanpa consent digerbang', function () {
    $this->post('/admin/whatsapp/pairing-reset')->assertRedirect(route('login'));
    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->post('/admin/whatsapp/pairing-reset')->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->post('/admin/whatsapp/pairing-reset')->assertRedirect(route('consent.edit'));

    Http::assertNothingSent();
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-04, D-202: GET status tidak pernah menulis audit (read-only)', function () {
    wacFake([200, ['connection' => 'connected']]);

    $this->withoutVite()->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    $this->assertDatabaseCount('activity_log', 0);
});
