<?php

use App\Enums\AccountStatus;
use App\Models\Branch;
use App\Models\User;
use App\Models\WhatsappConnectionAlert;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const SERVICE_ALERT_COMMAND = 'app:check-whatsapp-connections';
const SERVICE_ALERT_PROBLEM_TYPE = 'App\\Notifications\\WhatsappServiceProblem';
const SERVICE_ALERT_RESTORED_TYPE = 'App\\Notifications\\WhatsappServiceRestored';
const SERVICE_ALERT_CREATING_EVENT = 'eloquent.creating: '.DatabaseNotification::class;

beforeEach(function () {
    config([
        'services.whatsapp.url' => 'http://whatsapp.test:3001',
        'services.whatsapp.secret' => str_repeat('ab', 32),
        'clinic.timezone' => 'Asia/Jakarta',
    ]);
    Http::preventStrayRequests();
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => function ($request) {
        return match ($this->serviceReading) {
            'offline' => Http::failedConnection()($request),
            'server_error' => Http::response([], 500),
            'malformed' => Http::response([]),
            'unauthorized' => Http::response([], 401),
            default => whatsappSessionsResponse($this->serviceReading),
        };
    }]);
});

afterEach(function () {
    Event::forget(SERVICE_ALERT_CREATING_EVENT);
});

/** @param list<array{key: string, connection: string}>|string $reading */
function setWhatsappServiceAlertReading(string $time, array|string $reading): void
{
    test()->travelTo(Carbon::parse('2026-12-26 '.$time, 'UTC'));
    test()->serviceReading = $reading;
}

/** @param list<array{key: string, connection: string}>|string $reading */
function checkWhatsappServiceAlertAt(string $time, array|string $reading = 'offline'): void
{
    setWhatsappServiceAlertReading($time, $reading);
    $command = test()->artisan(SERVICE_ALERT_COMMAND);

    if (is_string($reading)) {
        $command->expectsOutput('Status sambungan WhatsApp tidak dapat dibaca.')->assertExitCode(1);
    } else {
        $command->assertExitCode(0);
    }
}

function whatsappServiceOutageRow(): WhatsappConnectionAlert
{
    return WhatsappConnectionAlert::query()->where('session_key', 'service')->sole();
}

/** @return list<array{key: string, connection: string}> */
function whatsappServiceAlertBranchReading(Branch $branch, string $connection = 'disconnected'): array
{
    return [['key' => 'branch:'.$branch->id, 'connection' => $connection]];
}

/** @param list<int> $ids */
function assertWhatsappServiceAlertRecipients(string $type, array $ids): void
{
    expect(DatabaseNotification::query()->where('type', $type)->pluck('notifiable_id')->all())->toEqualCanonicalizing($ids);
}

function failWhatsappServiceAlertWrite(string $type, int $afterRecipientId): void
{
    Event::listen(SERVICE_ALERT_CREATING_EVENT, function (DatabaseNotification $notification) use ($type, $afterRecipientId): void {
        if ($notification->type === $type && $notification->notifiable_id === $afterRecipientId) {
            throw new RuntimeException('penulisan lonceng layanan gagal');
        }
    });
}

it('D-1141: mencatat gangguan pertama dalam UTC tanpa lonceng', function () {
    checkWhatsappServiceAlertAt('02:00:00');

    $this->assertDatabaseCount('whatsapp_connection_alerts', 1);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'service',
        'problem_since' => '2026-12-26 02:00:00',
        'alerted_at' => null,
        'recipient_ids' => null,
    ]);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-1140: berbunyi sekali setelah lewat tiga menit dan diam pada pemeriksaan berikutnya', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:03:00');
    $this->assertDatabaseCount('notifications', 0);
    checkWhatsappServiceAlertAt('02:03:01');
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, [$super->id]);
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'alerted_at' => '2026-12-26 02:03:01']);

    checkWhatsappServiceAlertAt('02:13:01');
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, [$super->id]);
});

it('D-1143: gangguan dua menit tidak membunyikan lonceng atau mengulang hitungan nomor', function () {
    User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:59:30', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:02:00', $reading);

    $this->assertDatabaseCount('notifications', 0);
    $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'service']);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'branch:'.$padang->id,
        'problem_since' => '2026-12-26 01:59:30',
    ]);
});

it('D-1143: tepat tiga menit tidak mengulang hitungan nomor yang sudah lewat ambang', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:59:00', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:03:00', $reading);

    $this->assertDatabaseCount('notifications', 1);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, [$super->id]);
    $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'service']);
});

it('D-1140, D-1143: gangguan panjang tanpa peringatan mengulang hitungan nomor dan tidak mengirim lonceng pulih', function () {
    User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:59:00', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:20:00', $reading);

    $this->assertDatabaseCount('notifications', 0);
    $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'service']);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'branch:'.$padang->id,
        'problem_since' => '2026-12-26 02:20:00',
        'alerted_at' => null,
    ]);
});

it('D-1140: pulih sekali untuk setiap penerima peringatan', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $admin = User::factory()->adminOf($padang)->create(['name' => 'Admin Padang']);

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:20:00', []);

    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$super->id, $admin->id]);
    $this->assertDatabaseCount('whatsapp_connection_alerts', 0);
    checkWhatsappServiceAlertAt('02:21:00', []);
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$super->id, $admin->id]);
});

it('D-1140: kejadian kedua memiliki jam awal dan dua lonceng sendiri', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:20:00', []);
    checkWhatsappServiceAlertAt('02:30:00');
    checkWhatsappServiceAlertAt('02:34:00');
    checkWhatsappServiceAlertAt('02:40:00', []);

    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$super->id, $super->id]);
    expect(DatabaseNotification::query()->where('type', SERVICE_ALERT_PROBLEM_TYPE)->pluck('data')->all())->toEqualCanonicalizing([
        ['message' => 'Layanan WhatsApp tidak menjawab sejak 09.00 WIB. Kode OTP dan pemberitahuan tidak terkirim.'],
        ['message' => 'Layanan WhatsApp tidak menjawab sejak 09.30 WIB. Kode OTP dan pemberitahuan tidak terkirim.'],
    ]);
});

it('D-1144: memilih semua Superadmin dan Admin cabang berhak yang aktif tanpa duplikat', function () {
    $padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $makassar = Branch::factory()->create(['name' => 'Cabang Makassar']);
    $inactiveBranch = Branch::factory()->create(['name' => 'Cabang Lama', 'is_active' => false]);
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padangAdmin = User::factory()->adminOf($padang)->create(['name' => 'Admin Padang']);
    $makassarAdmin = User::factory()->adminOf($makassar)->create(['name' => 'Admin Makassar']);
    $dual = User::factory()->adminOf($padang)->create(['name' => 'Admin dengan Peran Ganda'])->assignRole('superadmin');
    $inactiveBranchAdmin = User::factory()->adminOf($inactiveBranch)->create(['name' => 'Admin Cabang Lama']);
    User::factory()->create(['name' => 'Superadmin Nonaktif', 'account_status' => AccountStatus::Inactive])->assignRole('superadmin');
    User::factory()->adminOf($padang)->create(['name' => 'Admin Nonaktif', 'account_status' => AccountStatus::Inactive]);
    foreach (['admin' => 'Admin Tanpa Cabang', 'doctor' => 'Dokter Klinik', 'assistant' => 'Asisten Klinik', 'patient' => 'Pasien Klinik'] as $role => $name) {
        User::factory()->create(['name' => $name])->assignRole($role);
    }

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');

    $ids = [$super->id, $padangAdmin->id, $makassarAdmin->id, $dual->id, $inactiveBranchAdmin->id];
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, $ids);
    expect(whatsappServiceOutageRow()->recipient_ids)->toEqualCanonicalizing($ids);
});

it('D-1144: mencatat peringatan tanpa penerima', function () {
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');

    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'alerted_at' => '2026-12-26 02:04:00']);
    expect(whatsappServiceOutageRow()->recipient_ids)->toBe([]);
    $this->assertDatabaseCount('notifications', 0);

    checkWhatsappServiceAlertAt('02:20:00', []);
    $this->assertDatabaseCount('whatsapp_connection_alerts', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-1144: pulih hanya kepada penerima awal dengan akun aktif dan hak yang masih berlaku', function () {
    $padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $admin = User::factory()->adminOf($padang)->create(['name' => 'Admin Padang']);
    $revokedBranch = User::factory()->adminOf($padang)->create(['name' => 'Admin Dicabut Cabang']);
    $revokedRole = User::factory()->create(['name' => 'Superadmin Dicabut Peran'])->assignRole('superadmin');
    $deactivated = User::factory()->create(['name' => 'Superadmin Dinonaktifkan'])->assignRole('superadmin');
    $deleted = User::factory()->create(['name' => 'Superadmin Dihapus'])->assignRole('superadmin');

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, [$admin->id, $revokedBranch->id, $revokedRole->id, $deactivated->id, $deleted->id]);

    $revokedBranch->adminBranches()->detach();
    $revokedRole->removeRole('superadmin');
    $deactivated->forceFill(['account_status' => AccountStatus::Inactive])->save();
    $deleted->delete();
    User::factory()->create(['name' => 'Superadmin Baru'])->assignRole('superadmin');

    checkWhatsappServiceAlertAt('02:20:00', []);

    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$admin->id]);
});

it('D-1142: hanya galat tanpa jawaban status yang sah dihitung sebagai gangguan', function (string $reading, string $code, bool $counts) {
    if ($code === 'not_configured') {
        config(['services.whatsapp.secret' => null]);
    }
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    Log::spy();

    checkWhatsappServiceAlertAt('02:00:00', $reading);
    checkWhatsappServiceAlertAt('02:04:00', $reading);

    Log::shouldHaveReceived('warning')->twice()->with($code);
    Log::shouldHaveReceived('warning')->twice();
    $this->assertDatabaseCount('whatsapp_connection_alerts', $counts ? 1 : 0);
    $this->assertDatabaseCount('notifications', $counts ? 1 : 0);
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, $counts ? [$super->id] : []);
})->with([
    'gagal sambung' => ['offline', 'connection_failed', true],
    'HTTP 500' => ['server_error', 'unexpected_response', true],
    'jawaban tanpa sessions' => ['malformed', 'unexpected_response', true],
    'HTTP 401' => ['unauthorized', 'invalid_signature', false],
    'tanpa kunci layanan' => ['offline', 'not_configured', false],
]);

it('D-1142: HTTP 401 dan konfigurasi kosong membiarkan kejadian terbuka apa adanya', function () {
    User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    checkWhatsappServiceAlertAt('02:00:00');
    $before = whatsappServiceOutageRow()->getAttributes();

    checkWhatsappServiceAlertAt('02:04:00', 'unauthorized');
    expect(whatsappServiceOutageRow()->getAttributes())->toBe($before);

    config(['services.whatsapp.secret' => null]);
    checkWhatsappServiceAlertAt('02:05:00', 'offline');
    expect(whatsappServiceOutageRow()->getAttributes())->toBe($before);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-1143: nomor diam selama layanan mati dan baru berbunyi lewat tiga menit dari pemulihan', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:59:00', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:19:00');
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, []);
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'branch:'.$padang->id, 'alerted_at' => null]);

    checkWhatsappServiceAlertAt('02:20:00', $reading);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, []);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'branch:'.$padang->id,
        'problem_since' => '2026-12-26 02:20:00',
        'alerted_at' => null,
    ]);
    checkWhatsappServiceAlertAt('02:23:00', $reading);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, []);
    checkWhatsappServiceAlertAt('02:23:01', $reading);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, [$super->id]);
    expect(DatabaseNotification::query()->where('type', WhatsappConnectionProblem::class)->sole()->data)->toBe([
        'message' => 'WhatsApp Cabang Padang terputus sejak 09.20 WIB. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp.',
    ]);
});

it('D-1143: nomor yang sudah diperingatkan tidak diperingatkan ulang dan mendapat lonceng pulih', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:46:00', $reading);
    checkWhatsappServiceAlertAt('01:50:00', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:20:00', $reading);
    checkWhatsappServiceAlertAt('02:24:00', $reading);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, [$super->id]);

    checkWhatsappServiceAlertAt('02:25:00', whatsappServiceAlertBranchReading($padang, 'connected'));
    assertWhatsappServiceAlertRecipients(WhatsappConnectionRestored::class, [$super->id]);
});

it('D-1140: menyimpan hanya teks persis kedua lonceng dalam zona klinik', function (string $zone, string $expected) {
    config(['clinic.timezone' => $zone]);
    User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:20:00', []);

    expect(DatabaseNotification::query()->where('type', SERVICE_ALERT_PROBLEM_TYPE)->sole()->data)->toBe([
        'message' => $expected,
    ]);
    expect(DatabaseNotification::query()->where('type', SERVICE_ALERT_RESTORED_TYPE)->sole()->data)->toBe([
        'message' => 'Layanan WhatsApp sudah berjalan kembali.',
    ]);
})->with([
    'Jakarta' => ['Asia/Jakarta', 'Layanan WhatsApp tidak menjawab sejak 09.00 WIB. Kode OTP dan pemberitahuan tidak terkirim.'],
    'Makassar' => ['Asia/Makassar', 'Layanan WhatsApp tidak menjawab sejak 10.00 WITA. Kode OTP dan pemberitahuan tidak terkirim.'],
]);

it('D-1140, D-947: galat penulisan peringatan membatalkan tanda dan lonceng lalu dicoba lagi', function () {
    $first = User::factory()->create(['name' => 'Superadmin Pertama'])->assignRole('superadmin');
    $second = User::factory()->create(['name' => 'Superadmin Kedua'])->assignRole('superadmin');
    checkWhatsappServiceAlertAt('02:00:00');

    Log::spy();
    failWhatsappServiceAlertWrite(SERVICE_ALERT_PROBLEM_TYPE, $second->id);
    setWhatsappServiceAlertReading('02:04:00', 'offline');
    expect(fn () => $this->artisan(SERVICE_ALERT_COMMAND)->run())
        ->toThrow(RuntimeException::class, 'penulisan lonceng layanan gagal');

    Log::shouldHaveReceived('warning')->with('connection_failed')->once();
    Log::shouldHaveReceived('warning')->with('whatsapp.connection_alert_failed', ['session' => 'service', 'error' => RuntimeException::class])->once();
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'alerted_at' => null, 'recipient_ids' => null]);
    $this->assertDatabaseCount('notifications', 0);

    Event::forget(SERVICE_ALERT_CREATING_EVENT);
    checkWhatsappServiceAlertAt('02:05:00');
    checkWhatsappServiceAlertAt('02:06:00');
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, [$first->id, $second->id]);
});

it('D-1145: galat penutupan menahan pemeriksaan nomor dan pemulihan dicoba lagi', function () {
    $first = User::factory()->create(['name' => 'Superadmin Pertama'])->assignRole('superadmin');
    $second = User::factory()->create(['name' => 'Superadmin Kedua'])->assignRole('superadmin');
    $padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $reading = whatsappServiceAlertBranchReading($padang);

    checkWhatsappServiceAlertAt('01:59:00', $reading);
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    Log::spy();
    failWhatsappServiceAlertWrite(SERVICE_ALERT_RESTORED_TYPE, $second->id);
    setWhatsappServiceAlertReading('02:20:00', $reading);
    expect(fn () => $this->artisan(SERVICE_ALERT_COMMAND)->run())
        ->toThrow(RuntimeException::class, 'penulisan lonceng layanan gagal');

    Log::shouldHaveReceived('warning')->once()->with('whatsapp.connection_alert_failed', ['session' => 'service', 'error' => RuntimeException::class]);
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'alerted_at' => '2026-12-26 02:04:00']);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'branch:'.$padang->id,
        'problem_since' => '2026-12-26 01:59:00',
        'alerted_at' => null,
    ]);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, []);
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, []);

    Event::forget(SERVICE_ALERT_CREATING_EVENT);
    checkWhatsappServiceAlertAt('02:21:00', $reading);
    checkWhatsappServiceAlertAt('02:22:00', $reading);
    $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'service']);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'branch:'.$padang->id,
        'problem_since' => '2026-12-26 02:21:00',
    ]);
    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$first->id, $second->id]);
    assertWhatsappServiceAlertRecipients(WhatsappConnectionProblem::class, []);
});

it('D-1140, D-947: rollback transaksi luar membatalkan peringatan layanan bersama tandanya', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    checkWhatsappServiceAlertAt('02:00:00');

    DB::beginTransaction();
    try {
        checkWhatsappServiceAlertAt('02:04:00');
        assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, [$super->id]);
        $this->assertDatabaseHas('whatsapp_connection_alerts', [
            'session_key' => 'service',
            'alerted_at' => '2026-12-26 02:04:00',
        ]);
    } finally {
        DB::rollBack();
    }

    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_PROBLEM_TYPE, []);
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'alerted_at' => null]);
});

it('D-1140, D-947: rollback transaksi luar membatalkan lonceng pulih dan mengembalikan baris layanan', function () {
    $super = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');

    DB::beginTransaction();
    try {
        checkWhatsappServiceAlertAt('02:20:00', []);
        assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, [$super->id]);
        $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'service']);
    } finally {
        DB::rollBack();
    }

    assertWhatsappServiceAlertRecipients(SERVICE_ALERT_RESTORED_TYPE, []);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'service',
        'alerted_at' => '2026-12-26 02:04:00',
    ]);
});

it('D-1140: gangguan dan pemulihan layanan tidak menambah audit', function () {
    User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $audit = DB::table('activity_log')->count();

    checkWhatsappServiceAlertAt('02:00:00');
    checkWhatsappServiceAlertAt('02:04:00');
    checkWhatsappServiceAlertAt('02:20:00', []);

    $this->assertDatabaseCount('notifications', 2);
    $this->assertDatabaseCount('activity_log', $audit);
});
