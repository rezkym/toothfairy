<?php

use App\Actions\Whatsapp\CheckWhatsappConnections;
use App\Enums\AccountStatus;
use App\Models\Branch;
use App\Models\User;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

// domains/12-whatsapp-service/spec.md §4.15 dan domains/09-notifications/spec.md §4.9, D-915..D-922.
const ALERT_PADANG = 'WhatsApp Cabang Padang terputus sejak 10.02 WIB. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp.';
const ALERT_MAIN = 'WhatsApp nomor utama terputus sejak 10.02 WIB. Kode OTP tidak terkirim. Buka halaman WhatsApp.';
const ALERT_COMMAND = 'app:check-whatsapp-connections';

beforeEach(function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => str_repeat('ab', 32), 'clinic.timezone' => 'Asia/Jakarta']);
    $this->travelTo(Carbon::parse('2026-12-21 03:02:00', 'UTC'));
    Http::preventStrayRequests();
    $this->padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $other = Branch::factory()->create(['name' => 'Cabang Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    $this->makassar = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    $this->admin = User::factory()->adminOf($this->padang)->create();
    User::factory()->adminOf($other)->create();
    foreach (['admin', 'doctor', 'assistant', 'patient'] as $role) {
        User::factory()->create()->assignRole($role);
    }
    $this->dual = User::factory()->adminOf($this->padang)->create()->assignRole('superadmin');
    $this->superIds = [$this->dual->id, User::factory()->create()->assignRole('superadmin')->id, User::factory()->create()->assignRole('superadmin')->id];
    $this->padangIds = [...$this->superIds, $this->admin->id];
    $this->alerts = DB::table('whatsapp_connection_alerts');
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => function ($request) {
        if ($this->reading === 'offline') {
            return Http::failedConnection()($request);
        }
        if (is_int($this->reading)) {
            return Http::response(['account' => 'Akun Rahasia Padang 6281234567890@s.whatsapp.net'], $this->reading);
        }
        $sessions = [];
        foreach ($this->reading as $key => $connection) {
            $sessions[] = ['key' => $key, 'connection' => $connection, 'account' => ['phone' => '6281234567890', 'name' => 'Akun Rahasia Padang'], 'last_connected_at' => null];
        }

        return whatsappSessionsResponse($sessions);
    }]);
});

/** @param array<string,string>|string|int $reading */
function checkAlertAt(string $time, array|string|int $reading = 'disconnected'): void
{
    test()->travelTo(Carbon::parse('2026-12-21 03:'.$time, 'UTC'));
    $failed = is_int($reading) || $reading === 'offline';
    test()->reading = is_string($reading) && ! $failed ? ['branch:'.test()->padang->id => $reading] : $reading;
    test()->artisan(ALERT_COMMAND)->assertExitCode($failed ? 1 : 0);
}

/** @param list<int> $ids */
function assertAlertRecipients(array $ids, string $type = WhatsappConnectionProblem::class): void
{
    expect(DatabaseNotification::where('type', $type)->pluck('notifiable_id')->all())->toEqualCanonicalizing($ids);
}

it('D-916: catat awal gangguan dalam UTC', function () {
    checkAlertAt('02:00');
    $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'branch:'.$this->padang->id, 'problem_since' => '2026-12-21 03:02:00', 'alerted_at' => null]);
    expect($this->alerts->count())->toBe(1);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-916: belum berbunyi tepat tiga menit', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:00');
    $this->assertDatabaseCount('notifications', 0);
});

it('D-916: berbunyi setelah tiga menit satu detik', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    assertAlertRecipients($this->padangIds);
    expect($this->alerts->value('alerted_at'))->toBe('2026-12-21 03:05:01');
});

it('D-916, D-947: lonceng ditulis di transaksi yang sama dengan tanda peringatan, jadi sudah ada sebelum commit transaksi terluar dan tetap ada sesudahnya', function () {
    checkAlertAt('02:00');
    $this->travelTo(Carbon::parse('2026-12-21 03:05:01', 'UTC'));
    $this->reading = ['branch:'.$this->padang->id => 'disconnected'];
    DB::beginTransaction();
    app(CheckWhatsappConnections::class)->handle();
    assertAlertRecipients($this->padangIds);
    DB::commit();
    assertAlertRecipients($this->padangIds);
});

it('D-916: tidak mengulang selama putus', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('06:00');
    checkAlertAt('07:00');
    checkAlertAt('19:00');
    assertAlertRecipients($this->padangIds);
});

it('D-916: gangguan pendek selesai tanpa lonceng', function () {
    checkAlertAt('02:00');
    checkAlertAt('03:00', 'connected');
    expect($this->alerts->count())->toBe(0);
    $this->assertDatabaseCount('notifications', 0);
    checkAlertAt('10:00');
    expect($this->alerts->value('problem_since'))->toBe('2026-12-21 03:10:00');
    $this->assertDatabaseCount('notifications', 0);
});

it('D-916: pulih sekali', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('20:00', 'connected');
    checkAlertAt('21:00', 'connected');
    expect($this->alerts->count())->toBe(0);
    assertAlertRecipients($this->padangIds, WhatsappConnectionRestored::class);
});

it('D-916: kejadian kedua punya dua lonceng sendiri', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('20:00', 'connected');
    checkAlertAt('21:00');
    checkAlertAt('25:00');
    checkAlertAt('26:00', 'connected');
    $ids = [...$this->padangIds, ...$this->padangIds];
    assertAlertRecipients($ids);
    assertAlertRecipients($ids, WhatsappConnectionRestored::class);
});

it('D-917: perlu QR meneruskan waktu putus', function () {
    checkAlertAt('02:00');
    checkAlertAt('04:00', 'needs_pairing');
    checkAlertAt('05:01', 'needs_pairing');
    assertAlertRecipients($this->padangIds);
    expect(DatabaseNotification::all()->pluck('data')->unique()->values()->all())->toBe([['message' => ALERT_PADANG]]);
});

it('D-916, D-920: dua nomor terpisah', function () {
    checkAlertAt('02:00', ['branch:'.$this->padang->id => 'disconnected', 'main' => 'disconnected']);
    checkAlertAt('05:01', ['branch:'.$this->padang->id => 'disconnected', 'main' => 'disconnected']);
    expect($this->alerts->count())->toBe(2);
    assertAlertRecipients([...$this->superIds, ...$this->padangIds]);
});

it('D-920: hanya Superadmin untuk utama', function () {
    checkAlertAt('02:00', ['main' => 'disconnected']);
    checkAlertAt('05:01', ['main' => 'disconnected']);
    assertAlertRecipients($this->superIds);
});

it('OPS-04, D-920: mencatat gangguan dan pemulihan tanpa penerima', function () {
    foreach (['superadmin', 'admin'] as $role) {
        foreach (User::role($role)->get() as $user) {
            $user->removeRole($role);
        }
    }

    checkAlertAt('02:00', ['main' => 'disconnected']);
    checkAlertAt('05:01', ['main' => 'disconnected']);
    $this->assertDatabaseHas('whatsapp_connection_alerts', [
        'session_key' => 'main',
        'alerted_at' => '2026-12-21 03:05:01',
    ]);
    $recipientIds = $this->alerts->where('session_key', 'main')->value('recipient_ids');
    expect(json_decode($recipientIds, true, flags: JSON_THROW_ON_ERROR))->toBe([]);
    $this->assertDatabaseCount('notifications', 0);

    checkAlertAt('20:00', ['main' => 'connected']);
    $this->assertDatabaseMissing('whatsapp_connection_alerts', ['session_key' => 'main']);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-920: hanya pengelola Padang dan Superadmin', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    assertAlertRecipients($this->padangIds);
});

it('D-920: peran ganda sekali', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    expect($this->dual->notifications()->count())->toBe(1);
});

it('D-920: pulih ke penerima awal yang masih ada', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    User::factory()->create()->assignRole('superadmin');
    $this->admin->adminBranches()->detach();
    User::findOrFail($this->superIds[2])->delete();
    checkAlertAt('20:00', 'connected');
    assertAlertRecipients([$this->dual->id, $this->superIds[1]], WhatsappConnectionRestored::class);
});

it('D-975: akses cabang dicabut di antara dua kejadian → mantan pengelola tidak menerima lonceng pulih, penerima lain tetap', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    $this->admin->adminBranches()->detach();
    checkAlertAt('20:00', 'connected');
    assertAlertRecipients($this->padangIds);
    assertAlertRecipients($this->superIds, WhatsappConnectionRestored::class);
    expect($this->admin->notifications()->where('type', WhatsappConnectionRestored::class)->count())->toBe(0);
    expect($this->alerts->count())->toBe(0);
});

it('D-975: akun dinonaktifkan di antara dua kejadian → tidak menerima lonceng pulih', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    $this->admin->forceFill(['account_status' => AccountStatus::Inactive])->save();
    User::findOrFail($this->superIds[1])->forceFill(['account_status' => AccountStatus::Inactive])->save();
    checkAlertAt('20:00', 'connected');
    assertAlertRecipients([$this->dual->id, $this->superIds[2]], WhatsappConnectionRestored::class);
});

it('D-975: nomor utama dengan peran Superadmin dicabut di antara dua kejadian → tidak menerima lonceng pulih', function () {
    checkAlertAt('02:00', ['main' => 'disconnected']);
    checkAlertAt('05:01', ['main' => 'disconnected']);
    User::findOrFail($this->superIds[1])->removeRole('superadmin');
    checkAlertAt('20:00', ['main' => 'connected']);
    assertAlertRecipients($this->superIds);
    assertAlertRecipients([$this->dual->id, $this->superIds[2]], WhatsappConnectionRestored::class);
});

it('D-975: semua penerima awal gugur saat pulih → tanpa lonceng pulih, tanpa galat, baris kejadian tetap ditutup', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    $this->admin->adminBranches()->detach();
    User::findOrFail($this->superIds[2])->forceFill(['account_status' => AccountStatus::Inactive])->save();
    User::findOrFail($this->superIds[1])->delete();
    $this->dual->removeRole('superadmin');
    $this->dual->adminBranches()->detach();
    checkAlertAt('20:00', 'connected');
    expect($this->alerts->count())->toBe(0);
    assertAlertRecipients([], WhatsappConnectionRestored::class);
    assertAlertRecipients($this->padangIds);
});

it('D-922: teks utama', function () {
    checkAlertAt('02:00', ['main' => 'disconnected']);
    checkAlertAt('05:01', ['main' => 'disconnected']);
    expect(DatabaseNotification::all()->pluck('data')->unique()->values()->all())->toBe([['message' => ALERT_MAIN]]);
});

it('D-922: teks Padang', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    expect(DatabaseNotification::all()->pluck('data')->unique()->values()->all())->toBe([['message' => ALERT_PADANG]]);
});

it('D-922: teks Makassar', function () {
    checkAlertAt('02:00', ['branch:'.$this->makassar->id => 'disconnected']);
    checkAlertAt('05:01', ['branch:'.$this->makassar->id => 'disconnected']);
    expect(DatabaseNotification::all()->pluck('data')->unique()->values()->all())->toBe([['message' => 'WhatsApp Cabang Makassar terputus sejak 11.02 WITA. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp.']]);
});

it('D-922: teks pulih dua nomor', function () {
    checkAlertAt('02:00', ['branch:'.$this->padang->id => 'disconnected', 'main' => 'disconnected']);
    checkAlertAt('05:01', ['branch:'.$this->padang->id => 'disconnected', 'main' => 'disconnected']);
    checkAlertAt('20:00', ['branch:'.$this->padang->id => 'connected', 'main' => 'connected']);
    expect(DatabaseNotification::where('type', WhatsappConnectionRestored::class)->get()->pluck('data')->unique()->values()->all())->toEqualCanonicalizing([['message' => 'WhatsApp nomor utama tersambung kembali.'], ['message' => 'WhatsApp Cabang Padang tersambung kembali.']]);
});

it('D-921: data hanya pesan dan log tanpa akun', function () {
    Log::spy();
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('06:00', 500);
    checkAlertAt('20:00', 'connected');
    expect(DatabaseNotification::count())->toBe(8);
    foreach (DatabaseNotification::all() as $notification) {
        expect(array_keys($notification->data))->toBe(['message']);
        expect($notification->data['message'])->not->toContain('6281234567890');
        expect($notification->data['message'])->not->toContain('Akun Rahasia Padang');
        expect($notification->data['message'])->not->toContain('@s.whatsapp.net');
    }

    Log::shouldHaveReceived('warning')->once()->with('unexpected_response');
});

it('D-918: waktu awal bertahan selama layanan mati', function () {
    checkAlertAt('02:00');
    checkAlertAt('03:00', 'offline');
    checkAlertAt('04:00', 'offline');
    checkAlertAt('05:01');
    assertAlertRecipients($this->padangIds);
    expect(DatabaseNotification::all()->pluck('data')->unique()->values()->all())->toBe([['message' => ALERT_PADANG]]);
});

it('D-918: koneksi gagal HTTP 500 dan jawaban cacat mempertahankan keadaan', function () {
    checkAlertAt('02:00');
    Log::spy();
    $numberAlerts = fn () => $this->alerts->clone()->where('session_key', '!=', 'service')->get()->all();
    $before = $numberAlerts();
    foreach (['offline', 500, 200] as $failure) {
        checkAlertAt('04:00', $failure);
        expect($numberAlerts())->toEqual($before);
        $this->assertDatabaseHas('whatsapp_connection_alerts', ['session_key' => 'service', 'problem_since' => '2026-12-21 03:04:00']);
        $this->assertDatabaseCount('whatsapp_connection_alerts', count($before) + 1);
    }

    Log::shouldHaveReceived('warning')->times(3);
    Log::shouldHaveReceived('warning')->with('connection_failed')->once();
    Log::shouldHaveReceived('warning')->with('unexpected_response')->twice();
    $this->assertDatabaseCount('notifications', 0);
});

it('D-918: pulih sekali setelah restart', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('06:00', 'offline');
    checkAlertAt('07:00', 'offline');
    checkAlertAt('20:00', 'connected');
    assertAlertRecipients($this->padangIds, WhatsappConnectionRestored::class);
});

it('D-919: sesi hilang tanpa pulih', function () {
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('06:00', []);
    expect($this->alerts->count())->toBe(0);
    assertAlertRecipients([], WhatsappConnectionRestored::class);
});

it('D-919: abaikan cabang tak dikenal', function () {
    $unknown = 'branch:'.(Branch::query()->max('id') + 1);
    checkAlertAt('02:00', [$unknown => 'disconnected']);
    checkAlertAt('06:00', [$unknown => 'disconnected']);
    expect($this->alerts->count())->toBe(0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-919: pantau cabang nonaktif', function () {
    $this->padang->update(['is_active' => false]);
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    assertAlertRecipients($this->padangIds);
});

it('D-915, D-923: jadwal tiap menit tanpa tumpang tindih', function () {
    $events = collect(Schedule::events())->filter(fn ($event): bool => str_contains($event->command ?? '', ALERT_COMMAND));
    expect($events)->toHaveCount(1);
    expect($events->first()->expression)->toBe('* * * * *')->and($events->first()->withoutOverlapping)->toBeTrue();
    expect($events->first()->expiresAt)->toBe(5);
});

it('D-915: tanpa audit', function () {
    $count = DB::table('activity_log')->count();
    checkAlertAt('02:00');
    checkAlertAt('05:01');
    checkAlertAt('20:00', 'connected');
    $this->assertDatabaseCount('activity_log', $count);
});
