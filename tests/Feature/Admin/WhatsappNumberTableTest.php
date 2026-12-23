<?php

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Models\Branch;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Harapan dari domains/12-whatsapp-service/backend.md §5 (prop `numbers`), spec.md §2 (hak per nomor), ui.md §1.B dan §4.B (kolom, urutan, "Belum diatur"),
| data.md (hitungan gagal 24 jam per pengirim) dan keputusan D-569, D-880, D-883, D-884, D-886, D-887, D-889: tabel nomor WhatsApp di `GET /admin/whatsapp`.
*/

const WNT_URL = 'http://whatsapp.test:3001';
const WNT_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const WNT_ROW_KEYS = ['session', 'name', 'branch', 'phone_masked', 'account_name', 'state', 'state_label', 'last_connected_at', 'failures_24h'];

beforeEach(function () {
    config(['services.whatsapp.url' => WNT_URL, 'services.whatsapp.secret' => WNT_SECRET]);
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
function wntSession(string $key, string $connection, ?string $phone = null, ?string $name = null, mixed $lastConnectedAt = null): array
{
    return [
        'key' => $key,
        'connection' => $connection,
        'account' => $phone === null ? null : ['phone' => $phone, 'name' => $name],
        'last_connected_at' => $lastConnectedAt,
    ];
}

/** @param list<array<string, mixed>> $sessions */
function wntFake(array $sessions): void
{
    Http::fake([
        WNT_URL.'/internal/sessions' => whatsappSessionsResponse($sessions),
        WNT_URL.'/internal/sessions/main/pairing-qr' => Http::response(['qr' => null]),
    ]);
}

/** @return list<array<string, mixed>> */
function wntRows(mixed $response): array
{
    return $response->inertiaProps('numbers');
}

function wntAttempt(string $sender, WhatsappDeliveryState $state, string $createdAt, WhatsappMessageKind $kind = WhatsappMessageKind::Notification): void
{
    WhatsappDeliveryAttempt::factory()->create([
        'otp_challenge_id' => $kind === WhatsappMessageKind::Otp ? OtpChallenge::factory() : null,
        'kind' => $kind, 'sender' => $sender, 'delivery_state' => $state, 'error_code' => 'send_failed',
        'created_at' => $createdAt, 'updated_at' => $createdAt,
    ]);
}

it('D-886, D-569: Superadmin menerima nomor utama lebih dulu, lalu semua cabang urut nama', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected'), wntSession("branch:{$this->bukittinggi->id}", 'connected'), wntSession("branch:{$this->solok->id}", 'connected')]);

    $rows = wntRows($this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk());

    expect(array_column($rows, 'session'))->toBe(['main', "branch:{$this->bukittinggi->id}", "branch:{$this->padang->id}", "branch:{$this->solok->id}"])
        ->and($rows[0]['branch'])->toBeNull()
        ->and($rows[0]['name'])->toBe('Nomor utama (OTP)')
        ->and($rows[1]['name'])->toBe('Cabang Bukittinggi')
        ->and($rows[2]['name'])->toBe('Cabang Padang')
        ->and($rows[1]['branch'])->toBe(['id' => $this->bukittinggi->id, 'name' => 'Cabang Bukittinggi'])
        ->and(trans('whatsapp.main_number_label'))->toBe('Nomor utama (OTP)');
});

it('D-880, D-886, D-889: Admin cabang hanya menerima baris cabang yang ia pegang, walau layanan mengirim sesi lain', function () {
    wntFake([wntSession('main', 'connected', '6281200009999', 'Klinik Utama'), wntSession("branch:{$this->padang->id}", 'needs_pairing'), wntSession("branch:{$this->bukittinggi->id}", 'connected'), wntSession("branch:{$this->solok->id}", 'connected')]);

    $rows = wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk());

    expect($rows)->toHaveCount(1)->and($rows[0]['session'])->toBe("branch:{$this->padang->id}")->and($rows[0]['branch'])->toBe(['id' => $this->padang->id, 'name' => 'Cabang Padang']);
});

it('D-880, D-889: Admin cabang tidak menerima prop nomor utama dan OTP, daftar pengiriman tidak dibaca, QR nomor utama tidak diminta', function () {
    wntFake([wntSession('main', 'needs_pairing', '6281200009999', 'Klinik Utama'), wntSession("branch:{$this->padang->id}", 'connected')]);
    wntAttempt('main', WhatsappDeliveryState::Failed, '2026-12-19 09:00:00', WhatsappMessageKind::Otp);

    $response = $this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->missing('connection')->missing('qr')->missing('account')
        ->missing('summary')->missing('deliveryFailures')->where('deliveries', null)
        ->where('serviceError', null));
    expect(json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR))->not->toContain('6281200009999')->not->toContain('Klinik Utama');
    expect(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/pairing-qr'))->count())->toBe(0);
});

it('D-886: Admin yang memegang dua cabang menerima dua baris urut nama', function () {
    $admin = User::factory()->withCurrentConsent()->adminOf($this->padang, $this->solok)->create();
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->solok->id}", 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);

    expect(array_column(wntRows($this->actingAs($admin)->get('/admin/whatsapp')->assertOk()), 'session'))->toBe(["branch:{$this->padang->id}", "branch:{$this->solok->id}"]);
});

it('D-886: cabang nonaktif tetap tampil', function () {
    $this->solok->update(['is_active' => false]);
    $admin = User::factory()->withCurrentConsent()->adminOf($this->solok)->create();
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->solok->id}", 'connected')]);

    expect(array_column(wntRows($this->actingAs($admin)->get('/admin/whatsapp')->assertOk()), 'session'))->toBe(["branch:{$this->solok->id}"])
        ->and(array_column(wntRows($this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()), 'session'))->toContain("branch:{$this->solok->id}");
});

it('D-569: cabang tanpa sesi di layanan tampil Belum diatur dengan nilai kosong', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);

    $row = collect(wntRows($this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()))->firstWhere('session', "branch:{$this->solok->id}");

    expect($row['state'])->toBe('not_configured')->and($row['state_label'])->toBe('Belum diatur')
        ->and($row['phone_masked'])->toBeNull()->and($row['account_name'])->toBeNull()
        ->and($row['last_connected_at'])->toBeNull()->and($row['failures_24h'])->toBeNull();
});

it('D-569: label status Tersambung, Terputus, Perlu scan QR', function (string $connection, string $label) {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", $connection, '6281300001111', 'Klinik Padang')]);

    $row = wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk())[0];

    expect($row['state'])->toBe($connection)->and($row['state_label'])->toBe($label);
})->with([
    'tersambung' => ['connected', 'Tersambung'],
    'terputus' => ['disconnected', 'Terputus'],
    'perlu scan QR' => ['needs_pairing', 'Perlu scan QR'],
]);

it('D-883: nomor tersamar 0813••••1111 dan nomor penuh tidak ada di halaman', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected', '6281300001111', 'Klinik Padang')]);

    $response = $this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk();
    $row = wntRows($response)[0];
    $props = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($row['phone_masked'])->toBe('0813••••1111')->and($row['account_name'])->toBe('Klinik Padang');
    expect($props)->not->toContain('6281300001111');
    expect($props)->not->toContain('081300001111');
});

it('D-882: last_connected_at dari layanan diteruskan sebagai ISO UTC; null tetap null; nilai rusak menjadi null', function (mixed $fromService, ?string $expected) {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected', null, null, $fromService)]);

    expect(wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk())[0]['last_connected_at'])->toBe($expected);
})->with([
    'ISO' => ['2026-12-18T08:30:00.000Z', '2026-12-18T08:30:00.000000Z'],
    'null' => [null, null],
    'bukan tanggal' => ['kemarin sore', null],
    'bukan teks' => [12345, null],
]);

it('D-884: gagal kirim 24 jam per pengirim — failed dan connection_disconnected, semua jenis pesan, status lain dan pengirim lain tidak tercampur', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected'), wntSession("branch:{$this->bukittinggi->id}", 'connected')]);
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, '2026-12-19 09:00:00');
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, '2026-12-19 06:00:00');
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::ConnectionDisconnected, '2026-12-18 12:00:00');
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::AcceptedByClient, '2026-12-19 09:30:00');
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Queued, '2026-12-19 09:31:00');
    wntAttempt('main', WhatsappDeliveryState::Failed, '2026-12-19 08:00:00', WhatsappMessageKind::Otp);
    wntAttempt('main', WhatsappDeliveryState::ConnectionDisconnected, '2026-12-19 08:10:00', WhatsappMessageKind::Notification);

    $rows = collect(wntRows($this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()))->keyBy('session');

    expect($rows["branch:{$this->padang->id}"]['failures_24h'])->toBe(3)
        ->and($rows['main']['failures_24h'])->toBe(2)
        ->and($rows["branch:{$this->bukittinggi->id}"]['failures_24h'])->toBe(0)
        ->and($rows["branch:{$this->solok->id}"]['failures_24h'])->toBeNull();
});

it('D-971: catatan yang ditutup karena jawaban tidak boleh tidak dihitung; baris tanpa error_code dan kode galat biasa tetap dihitung', function (string $closedCode) {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, '2026-12-19 09:00:00');
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, '2026-12-19 09:10:00');
    WhatsappDeliveryAttempt::query()->latest('id')->first()->update(['error_code' => null]);
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, '2026-12-19 09:20:00');
    WhatsappDeliveryAttempt::query()->latest('id')->first()->update(['error_code' => $closedCode]);

    expect(wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk())[0]['failures_24h'])->toBe(2);
})->with(['superseded', 'appointment_changed', 'session_passed', 'delay_changed', 'recipient_missing', 'recipient_changed', 'message_unknown']);

it('D-884: batas 24 jam — tepat 24 jam dihitung, 24 jam lebih satu detik tidak', function (string $createdAt, int $expected) {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);
    wntAttempt("branch:{$this->padang->id}", WhatsappDeliveryState::Failed, $createdAt);

    expect(wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk())[0]['failures_24h'])->toBe($expected);
})->with([
    'tepat 24 jam' => ['2026-12-18 10:00:00', 1],
    '24 jam lebih satu detik' => ['2026-12-18 09:59:59', 0],
]);

it('D-884: tabel pengiriman kosong menghasilkan nol untuk cabang yang tersambung', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);

    expect(wntRows($this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk())[0]['failures_24h'])->toBe(0);
});

it('D-886: jumlah query halaman tidak tumbuh menurut jumlah cabang', function () {
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected')]);
    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    DB::enableQueryLog();
    $this->get('/admin/whatsapp')->assertOk();
    $threeBranches = count(DB::getQueryLog());

    foreach (['Cabang Uji Satu', 'Cabang Uji Dua', 'Cabang Uji Tiga'] as $name) {
        $extra = Branch::factory()->create(['name' => $name]);
        wntAttempt("branch:{$extra->id}", WhatsappDeliveryState::Failed, '2026-12-19 09:00:00');
    }
    DB::flushQueryLog();
    $this->get('/admin/whatsapp')->assertOk();

    expect(count(DB::getQueryLog()))->toBe($threeBranches);
});

it('D-887: layanan tidak terjangkau — numbers null dan serviceError terisi', function (string $kind, string $code, string $message) {
    Http::fake([WNT_URL.'/internal/sessions' => $kind === 'koneksi' ? Http::failedConnection() : Http::response(['error_code' => 'internal_error'], 500)]);

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('numbers', null)->where('serviceError', ['code' => $code, 'message' => $message]));
})->with([
    'koneksi gagal' => ['koneksi', 'connection_failed', 'Layanan WhatsApp tidak dapat dihubungi.'],
    'status 500' => ['500', 'unexpected_response', 'Layanan WhatsApp memberi jawaban yang tidak dikenal.'],
]);

it('D-886: kunci ganda dari layanan memakai entri pertama; kunci cabang yang tidak ada di database diabaikan', function () {
    $unknownKey = 'branch:'.(Branch::query()->max('id') + 1);
    wntFake([wntSession('main', 'connected'), wntSession("branch:{$this->padang->id}", 'connected'), wntSession("branch:{$this->padang->id}", 'needs_pairing'), wntSession($unknownKey, 'connected')]);

    $rows = wntRows($this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk());

    expect(array_column($rows, 'session'))->not->toContain($unknownKey)
        ->and(collect($rows)->firstWhere('session', "branch:{$this->padang->id}")['state'])->toBe('connected');
});

it('D-889: baris nomor berupa whitelist persis dan halaman tidak di-cache', function () {
    wntFake([wntSession('main', 'connected', '6281200009999', 'Klinik Utama'), wntSession("branch:{$this->padang->id}", 'connected', '6281300001111', 'Klinik Padang')]);

    $response = $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertOk();

    foreach (wntRows($response) as $row) {
        expect(array_keys($row))->toBe(WNT_ROW_KEYS);
        if ($row['branch'] !== null) {
            expect(array_keys($row['branch']))->toBe(['id', 'name']);
        }
    }
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
