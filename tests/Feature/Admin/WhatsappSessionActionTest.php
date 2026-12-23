<?php

use App\Models\Branch;
use App\Models\User;
use App\Support\WhatsappSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Harapan dari domains/12-whatsapp-service/backend.md §1 (rute sesi), §4 B (hak), §5 A (prop `pairing`), spec.md §2 dan §4.10, ui.md §2.B (toast),
| 04-security-privacy.md §Audit, dan keputusan D-881, D-882, D-885, D-888: halaman QR per sesi, sambung ulang, hubungkan, dan hapus sesi.
*/

const WSC_URL = 'http://whatsapp.test:3001';
const WSC_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const WSC_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA';
const WSC_PHONE = '6281300001111';

beforeEach(function () {
    config(['services.whatsapp.url' => WSC_URL, 'services.whatsapp.secret' => WSC_SECRET]);
    $this->travelTo(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $this->bukittinggi = Branch::factory()->create(['name' => 'Cabang Bukittinggi']);
    $this->solok = Branch::factory()->create(['name' => 'Cabang Solok']);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->adminPadang = User::factory()->withCurrentConsent()->adminOf($this->padang)->create();
});

/** @return array<string, mixed> */
function wscSession(string $key, string $connection, ?string $phone = null): array
{
    return ['key' => $key, 'connection' => $connection, 'account' => $phone === null ? null : ['phone' => $phone, 'name' => 'Klinik'], 'last_connected_at' => null];
}

/**
 * Daftar sesi bawaan: nomor utama tersambung, cabang 3 perlu scan QR, cabang 5 tersambung, cabang 7 belum diatur.
 *
 * @param  array<string, mixed>  $extra  jawaban tambahan menurut URL penuh
 * @param  list<array<string, mixed>>|null  $sessions
 */
function wscFake(mixed $test, array $extra = [], ?array $sessions = null): void
{
    Http::fake([
        ...$extra,
        WSC_URL.'/internal/sessions' => whatsappSessionsResponse($sessions ?? [wscSession('main', 'connected'), wscSession("branch:{$test->padang->id}", 'needs_pairing', WSC_PHONE), wscSession("branch:{$test->bukittinggi->id}", 'connected')]),
    ]);
}

/** Toast yang di-flash aksi sebelumnya terbaca pada permintaan halaman berikutnya. */
function wscAssertToast(mixed $test, string $type, string $message): void
{
    $test->get('/admin/whatsapp')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => $type, 'message' => $message]));
}

function wscRequests(string $method, string $path): int
{
    return Http::recorded(fn (Request $request) => $request->method() === $method && parse_url($request->url(), PHP_URL_PATH) === $path)->count();
}

/** @return array<string, mixed> */
function wscAudit(): array
{
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('whatsapp')->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull();

    return ['description' => $audit->description, 'properties' => $audit->properties->all(), 'causer_id' => $audit->causer_id];
}

it('D-881, D-882: GET branches/{cabang}/qr saat perlu scan QR — prop pairing, permintaan ke jalur ter-encode dengan tanda tangan atas jalur itu', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response(['qr' => WSC_QR])]);

    $response = $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();

    $response->assertInertia(fn (Assert $page) => $page->component('admin/whatsapp', false)
        ->where('pairing', ['session' => "branch:{$this->padang->id}", 'name' => 'Cabang Padang', 'state' => 'needs_pairing', 'qr' => WSC_QR])->where('serviceError', null));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr"
        && $request->header('X-Signature') === [WhatsappSignature::compute(WSC_SECRET, (string) now()->getTimestamp(), 'GET', "/internal/sessions/branch%3A{$this->padang->id}/pairing-qr", '')]);
    expect(wscAudit()['properties'])->toEqual(['session' => "branch:{$this->padang->id}", 'result' => 'success', 'device_unlinked' => null, 'error_code' => null]);
});

it('D-881: GET branches/{cabang}/qr saat tersambung — qr null, state connected, layanan QR tidak dipanggil, tanpa audit', function () {
    wscFake($this);

    $this->actingAs($this->superadmin)->get(route('admin.whatsapp.branches.qr', $this->bukittinggi))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pairing', ['session' => "branch:{$this->bukittinggi->id}", 'name' => 'Cabang Bukittinggi', 'state' => 'connected', 'qr' => null]));
    expect(wscRequests('GET', "/internal/sessions/branch%3A{$this->bukittinggi->id}/pairing-qr"))->toBe(0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-881, D-569: GET branches/{cabang}/qr saat cabang belum diatur — state not_configured, qr null, QR tidak diminta', function () {
    wscFake($this);

    $this->actingAs($this->superadmin)->get(route('admin.whatsapp.branches.qr', $this->solok))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pairing', ['session' => "branch:{$this->solok->id}", 'name' => 'Cabang Solok', 'state' => 'not_configured', 'qr' => null]));
    expect(wscRequests('GET', "/internal/sessions/branch%3A{$this->solok->id}/pairing-qr"))->toBe(0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-881: GET main/qr — pairing.session main dan nama Nomor utama (OTP)', function () {
    wscFake($this, [WSC_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => WSC_QR])], [wscSession('main', 'needs_pairing'), wscSession("branch:{$this->padang->id}", 'connected')]);

    $this->actingAs($this->superadmin)->get(route('admin.whatsapp.main.qr'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pairing', ['session' => 'main', 'name' => 'Nomor utama (OTP)', 'state' => 'needs_pairing', 'qr' => WSC_QR]));
    expect(wscRequests('GET', '/internal/sessions/main/pairing-qr'))->toBe(1);
    expect(wscAudit()['properties'])->toEqual(['session' => 'main', 'result' => 'success', 'device_unlinked' => null, 'error_code' => null]);
});

it('D-881, D-887: QR gagal diambil — halaman 200, qr null, serviceError terisi', function (array|string $qrAnswer, string $code) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => $qrAnswer === 'gagal_koneksi' ? Http::failedConnection() : Http::response($qrAnswer[1], $qrAnswer[0])]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pairing.qr', null)->where('pairing.session', "branch:{$this->padang->id}")->where('serviceError.code', $code));
})->with([
    'qr_render_failed' => [[500, ['error_code' => 'qr_render_failed']], 'unexpected_response'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-481: membuka QR cabang dicatat open_whatsapp_qr — QR diterima = success, layanan menjawab QR null = unavailable', function (array $answer, string $result) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response($answer)]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();

    $audit = wscAudit();
    expect($audit['description'])->toBe('open_whatsapp_qr')
        ->and($audit['causer_id'])->toBe($this->adminPadang->id)
        ->and($audit['properties'])->toEqual(['session' => "branch:{$this->padang->id}", 'result' => $result, 'device_unlinked' => null, 'error_code' => null]);
})->with([
    'QR diterima' => [['qr' => WSC_QR], 'success'],
    'QR belum siap' => [['qr' => null], 'unavailable'],
]);

it('D-481: QR galat di layanan — open_whatsapp_qr failed berisi error_code, halaman tetap 200 dengan serviceError', function (array|string $answer, string $code) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => $answer === 'gagal_koneksi' ? Http::failedConnection() : Http::response($answer[1], $answer[0])]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('serviceError.code', $code));

    $audit = wscAudit();
    expect($audit['description'])->toBe('open_whatsapp_qr')
        ->and($audit['properties'])->toEqual(['session' => "branch:{$this->padang->id}", 'result' => 'failed', 'device_unlinked' => null, 'error_code' => $code]);
})->with([
    'qr_render_failed' => [[500, ['error_code' => 'qr_render_failed']], 'unexpected_response'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-481: Superadmin melihat open_whatsapp_qr di Audit log dengan label Buka kode QR WhatsApp', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response(['qr' => WSC_QR])]);
    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();

    $props = json_encode($this->actingAs($this->superadmin)->get('/admin/audit-log')->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->toContain('open_whatsapp_qr')->toContain('Buka kode QR WhatsApp');
});

it('D-481: setiap pembukaan QR yang meminta QR ke layanan dicatat satu audit', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response(['qr' => WSC_QR])]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();
    $this->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();

    expect(Activity::query()->where('description', 'open_whatsapp_qr')->count())->toBe(2)->and(wscRequests('GET', "/internal/sessions/branch%3A{$this->padang->id}/pairing-qr"))->toBe(2);
});

it('D-481: halaman status tanpa membuka rute QR tidak menulis audit walau nomor utama perlu scan QR', function () {
    wscFake($this, [WSC_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => WSC_QR])], [wscSession('main', 'needs_pairing'), wscSession("branch:{$this->padang->id}", 'connected')]);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    $this->assertDatabaseCount('activity_log', 0);
});

it('D-887: daftar sesi tidak terjangkau saat membuka QR — halaman 200, qr null, serviceError terisi', function () {
    Http::fake([WSC_URL.'/internal/sessions' => Http::failedConnection()]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pairing.qr', null)->where('serviceError.code', 'connection_failed'));
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-885: reset cabang — toast menurut device_unlinked, redirect ke QR cabang, audit dengan properti persis', function (bool $unlinked, string $type, string $message) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" => Http::response(['key' => "branch:{$this->padang->id}", 'connection' => 'needs_pairing', 'device_unlinked' => $unlinked])]);

    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.reset', $this->padang))
        ->assertRedirect(route('admin.whatsapp.branches.qr', $this->padang));

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" && $request->body() === ''
        && $request->header('X-Signature') === [WhatsappSignature::compute(WSC_SECRET, (string) now()->getTimestamp(), 'POST', "/internal/sessions/branch%3A{$this->padang->id}/reset", '')]);
    expect(wscAudit())->toEqual(['description' => 'reset_whatsapp_pairing', 'properties' => ['session' => "branch:{$this->padang->id}", 'result' => 'success', 'device_unlinked' => $unlinked, 'error_code' => null], 'causer_id' => $this->adminPadang->id]);
    wscAssertToast($this, $type, $message);
})->with([
    'perangkat terputus' => [true, 'success', 'Sambung ulang WhatsApp Cabang Padang dimulai. Pindai kode QR baru.'],
    'perangkat belum terputus' => [false, 'warning', 'Sambung ulang WhatsApp Cabang Padang dimulai, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel, lalu pindai kode QR baru.'],
]);

it('D-885, D-887: reset cabang gagal — toast error, redirect ke halaman status, audit failed berisi error_code', function (array|string $answer, string $code) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" => $answer === 'gagal_koneksi' ? Http::failedConnection() : Http::response($answer[1], $answer[0])]);

    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.reset', $this->padang))->assertRedirect(route('admin.whatsapp.show'));

    expect(wscAudit()['properties'])->toEqual(['session' => "branch:{$this->padang->id}", 'result' => 'failed', 'device_unlinked' => null, 'error_code' => $code]);
    wscAssertToast($this, 'error', 'Sambung ulang WhatsApp Cabang Padang gagal dimulai. Periksa status layanan lalu coba lagi.');
})->with([
    'reset_failed' => [[500, ['error_code' => 'reset_failed']], 'reset_failed'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-885: reset nomor utama setara — session main, redirect ke QR nomor utama, nama nomor utama di toast', function () {
    wscFake($this, [WSC_URL.'/internal/sessions/main/reset' => Http::response(['key' => 'main', 'connection' => 'needs_pairing', 'device_unlinked' => true])]);

    $this->actingAs($this->superadmin)->post(route('admin.whatsapp.main.reset'))->assertRedirect(route('admin.whatsapp.main.qr'));

    expect(wscAudit()['properties'])->toEqual(['session' => 'main', 'result' => 'success', 'device_unlinked' => true, 'error_code' => null]);
    wscAssertToast($this, 'success', 'Sambung ulang WhatsApp nomor utama dimulai. Pindai kode QR baru.');
});

it('D-885, D-888: hubungkan cabang yang belum diatur — reset dipanggil, toast sukses, redirect ke QR, audit connect_whatsapp_session', function (bool $unlinked) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->solok->id}/reset" => Http::response(['key' => "branch:{$this->solok->id}", 'connection' => 'needs_pairing', 'device_unlinked' => $unlinked])]);

    $this->actingAs($this->superadmin)->post(route('admin.whatsapp.branches.connect', $this->solok))->assertRedirect(route('admin.whatsapp.branches.qr', $this->solok));

    expect(wscRequests('POST', "/internal/sessions/branch%3A{$this->solok->id}/reset"))->toBe(1);
    expect(wscAudit())->toEqual(['description' => 'connect_whatsapp_session', 'properties' => ['session' => "branch:{$this->solok->id}", 'result' => 'success', 'device_unlinked' => $unlinked, 'error_code' => null], 'causer_id' => $this->superadmin->id]);
    wscAssertToast($this, 'success', 'WhatsApp Cabang Solok siap dihubungkan. Pindai kode QR dengan WhatsApp cabang.');
})->with([true, false]);

it('D-888: hubungkan cabang yang sudah punya sesi ditolak — tanpa reset, toast warning, tanpa audit', function () {
    wscFake($this);

    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.connect', $this->padang))->assertRedirect(route('admin.whatsapp.show'));

    expect(wscRequests('POST', "/internal/sessions/branch%3A{$this->padang->id}/reset"))->toBe(0);
    $this->assertDatabaseCount('activity_log', 0);
    wscAssertToast($this, 'warning', 'Cabang Padang sudah punya sesi WhatsApp. Muat ulang halaman untuk melihat statusnya.');
});

it('D-888: hubungkan saat daftar sesi tidak terjangkau — toast error, tanpa reset, tanpa audit, redirect ke halaman status', function () {
    Http::fake([WSC_URL.'/internal/sessions' => Http::failedConnection()]);

    $this->actingAs($this->superadmin)->post(route('admin.whatsapp.branches.connect', $this->solok))->assertRedirect(route('admin.whatsapp.show'));

    Http::assertSentCount(1);
    $this->assertDatabaseCount('activity_log', 0);
    wscAssertToast($this, 'error', 'WhatsApp Cabang Solok gagal dihubungkan. Periksa status layanan lalu coba lagi.');
});

it('D-885: hubungkan gagal di layanan — toast error dan audit failed', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->solok->id}/reset" => Http::response(['error_code' => 'reset_failed'], 500)]);

    $this->actingAs($this->superadmin)->post(route('admin.whatsapp.branches.connect', $this->solok))->assertRedirect(route('admin.whatsapp.show'));

    expect(wscAudit())->toEqual(['description' => 'connect_whatsapp_session', 'properties' => ['session' => "branch:{$this->solok->id}", 'result' => 'failed', 'device_unlinked' => null, 'error_code' => 'reset_failed'], 'causer_id' => $this->superadmin->id]);
    wscAssertToast($this, 'error', 'WhatsApp Cabang Solok gagal dihubungkan. Periksa status layanan lalu coba lagi.');
});

it('D-885: hapus sesi cabang — DELETE bertanda tangan atas jalur ter-encode, toast menurut device_unlinked, redirect ke halaman status, audit delete_whatsapp_session', function (bool $unlinked, string $type, string $message) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->bukittinggi->id}" => Http::response(['key' => "branch:{$this->bukittinggi->id}", 'device_unlinked' => $unlinked])]);

    $this->actingAs($this->superadmin)->delete(route('admin.whatsapp.branches.destroy', $this->bukittinggi))->assertRedirect(route('admin.whatsapp.show'));

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && $request->url() === WSC_URL."/internal/sessions/branch%3A{$this->bukittinggi->id}" && $request->body() === ''
        && $request->header('X-Signature') === [WhatsappSignature::compute(WSC_SECRET, (string) now()->getTimestamp(), 'DELETE', "/internal/sessions/branch%3A{$this->bukittinggi->id}", '')]);
    expect(wscAudit())->toEqual(['description' => 'delete_whatsapp_session', 'properties' => ['session' => "branch:{$this->bukittinggi->id}", 'result' => 'success', 'device_unlinked' => $unlinked, 'error_code' => null], 'causer_id' => $this->superadmin->id]);
    wscAssertToast($this, $type, $message);
})->with([
    'perangkat terputus' => [true, 'success', 'Sesi WhatsApp Cabang Bukittinggi dihapus. Cabang kembali memakai nomor utama.'],
    'perangkat belum terputus' => [false, 'warning', 'Sesi WhatsApp Cabang Bukittinggi dihapus, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel.'],
]);

it('D-885: hapus sesi cabang yang sudah tidak ada — toast info dan audit failed session_not_found', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->bukittinggi->id}" => Http::response(['error_code' => 'session_not_found'], 404)]);

    $this->actingAs($this->superadmin)->delete(route('admin.whatsapp.branches.destroy', $this->bukittinggi))->assertRedirect(route('admin.whatsapp.show'));

    expect(wscAudit()['properties'])->toEqual(['session' => "branch:{$this->bukittinggi->id}", 'result' => 'failed', 'device_unlinked' => null, 'error_code' => 'session_not_found']);
    wscAssertToast($this, 'info', 'Sesi WhatsApp Cabang Bukittinggi sudah tidak ada.');
});

it('D-885, D-887: hapus sesi gagal — toast error dan audit failed berisi error_code', function (array|string $answer, string $code) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->bukittinggi->id}" => $answer === 'gagal_koneksi' ? Http::failedConnection() : Http::response($answer[1], $answer[0])]);

    $this->actingAs($this->superadmin)->delete(route('admin.whatsapp.branches.destroy', $this->bukittinggi))->assertRedirect(route('admin.whatsapp.show'));

    expect(wscAudit()['properties'])->toEqual(['session' => "branch:{$this->bukittinggi->id}", 'result' => 'failed', 'device_unlinked' => null, 'error_code' => $code]);
    wscAssertToast($this, 'error', 'Sesi WhatsApp Cabang Bukittinggi gagal dihapus. Periksa status layanan lalu coba lagi.');
})->with([
    'delete_failed' => [[500, ['error_code' => 'delete_failed']], 'delete_failed'],
    'gagal koneksi' => ['gagal_koneksi', 'connection_failed'],
]);

it('D-885: hapus nomor utama — toast QR baru disiapkan, redirect ke QR nomor utama; perangkat belum terputus memakai teks peringatan', function (bool $unlinked, string $type, string $message) {
    wscFake($this, [WSC_URL.'/internal/sessions/main' => Http::response(['key' => 'main', 'device_unlinked' => $unlinked])]);

    $this->actingAs($this->superadmin)->delete(route('admin.whatsapp.main.destroy'))->assertRedirect(route('admin.whatsapp.main.qr'));

    expect(wscAudit()['properties'])->toEqual(['session' => 'main', 'result' => 'success', 'device_unlinked' => $unlinked, 'error_code' => null]);
    wscAssertToast($this, $type, $message);
})->with([
    'perangkat terputus' => [true, 'success', 'Sesi WhatsApp nomor utama dihapus. Pindai kode QR baru.'],
    'perangkat belum terputus' => [false, 'warning', 'Sesi WhatsApp nomor utama dihapus, tetapi perangkat lama belum terputus. Hapus perangkat tertaut lama di ponsel.'],
]);

it('D-885, 04-security-privacy.md §Audit: audit tidak memuat QR, nomor (lengkap atau tersamar), URL layanan, atau secret', function (string $forbidden) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" => Http::response(['key' => "branch:{$this->padang->id}", 'connection' => 'needs_pairing', 'device_unlinked' => true, 'qr' => WSC_QR])]);

    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.reset', $this->padang));

    expect(json_encode(Activity::query()->sole()->toArray(), JSON_THROW_ON_ERROR))->not->toContain($forbidden);
})->with([
    'QR' => [WSC_QR],
    'awal data URL' => ['data:image'],
    'nomor lengkap' => [WSC_PHONE],
    'nomor lokal' => ['081300001111'],
    'nomor tersamar' => ['0813••••1111'],
    'host layanan' => ['whatsapp.test'],
    'secret' => [WSC_SECRET],
]);

it('D-481, 04-security-privacy.md §Audit: audit open_whatsapp_qr tidak memuat QR, nomor, URL layanan, atau secret', function (string $forbidden) {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response(['qr' => WSC_QR])]);

    $this->actingAs($this->adminPadang)->get(route('admin.whatsapp.branches.qr', $this->padang))->assertOk();

    expect(json_encode(Activity::query()->sole()->toArray(), JSON_THROW_ON_ERROR))->not->toContain($forbidden);
})->with([
    'QR' => [WSC_QR],
    'awal data URL' => ['data:image'],
    'nomor lengkap' => [WSC_PHONE],
    'nomor lokal' => ['081300001111'],
    'nomor tersamar' => ['0813••••1111'],
    'host layanan' => ['whatsapp.test'],
    'secret' => [WSC_SECRET],
]);

it('OQ-123, D-885: aksi WhatsApp tidak muncul di Audit log Admin cabang', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" => Http::response(['key' => "branch:{$this->padang->id}", 'connection' => 'needs_pairing', 'device_unlinked' => true])]);
    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.reset', $this->padang));
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->bukittinggi->id}" => Http::response(['key' => "branch:{$this->bukittinggi->id}", 'device_unlinked' => true])]);
    $this->actingAs($this->superadmin)->delete(route('admin.whatsapp.branches.destroy', $this->bukittinggi));
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/pairing-qr" => Http::response(['qr' => WSC_QR])]);
    $this->actingAs($this->superadmin)->get(route('admin.whatsapp.branches.qr', $this->padang));

    $page = json_encode($this->actingAs($this->adminPadang)->get('/admin/audit-log')->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($page)->not->toContain('delete_whatsapp_session');
    expect($page)->not->toContain('reset_whatsapp_pairing');
    expect($page)->not->toContain('Hapus sesi WhatsApp');
    expect($page)->not->toContain('open_whatsapp_qr');
    expect($page)->not->toContain('Buka kode QR WhatsApp');
});

it('D-885: dua reset berurutan menghasilkan dua panggilan layanan dan dua audit (aplikasi tidak menambah kunci)', function () {
    wscFake($this, [WSC_URL."/internal/sessions/branch%3A{$this->padang->id}/reset" => Http::response(['key' => "branch:{$this->padang->id}", 'connection' => 'needs_pairing', 'device_unlinked' => true])]);

    $this->actingAs($this->adminPadang)->post(route('admin.whatsapp.branches.reset', $this->padang));
    $this->post(route('admin.whatsapp.branches.reset', $this->padang));

    expect(wscRequests('POST', "/internal/sessions/branch%3A{$this->padang->id}/reset"))->toBe(2)
        ->and(Activity::query()->where('description', 'reset_whatsapp_pairing')->count())->toBe(2);
});

it('D-905: Superadmin melihat label aksi antrean di Audit log', function (string $action, string $label) {
    activity('whatsapp')->causedBy($this->superadmin)->withProperties(['session' => 'main', 'result' => 'success', 'error_code' => null])->log($action);
    $props = json_encode($this->actingAs($this->superadmin)->get('/admin/audit-log')->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);
    expect($props)->toContain($action)->toContain($label);
})->with([
    ['send_whatsapp_message_now', 'Kirim sekarang pesan WhatsApp'],
    ['resend_whatsapp_message', 'Kirim ulang pesan WhatsApp'],
]);
