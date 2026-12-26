<?php

use App\Actions\Whatsapp\CheckWhatsappConnections;
use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\Branch;
use App\Models\User;
use App\Notifications\AppointmentWhatsappFailed;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| D-947, domains/09-notifications/spec.md §4.2 butir 1 (pengecualian), backend.md §6.4 dan data.md §3: lonceng gagal kirim, sambungan bermasalah,
| dan sambungan pulih ditulis di dalam transaksi yang sama dengan tandanya (failure_notified_at, alerted_at, penghapusan baris peringatan).
| Bila penulisan lonceng gagal, tandanya ikut batal dan percobaan berikutnya membunyikan lonceng tepat sekali.
| Kegagalan penulisan dibuat dengan pendengar `creating` pada baris notifications; pendengar dilepas di afterEach.
*/

const BELL_CREATING_EVENT = 'eloquent.creating: '.DatabaseNotification::class;

beforeEach(function () {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => str_repeat('ab', 32), 'clinic.timezone' => 'Asia/Jakarta']);
    $this->travelTo(Carbon::parse('2026-12-21 03:02:00', 'UTC'));
    Http::preventStrayRequests();
    $this->padang = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $this->bukittinggi = Branch::factory()->create(['name' => 'Cabang Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    $this->adminPadang = User::factory()->adminOf($this->padang)->create(['name' => 'Admin Padang']);
    $this->adminBukittinggi = User::factory()->adminOf($this->bukittinggi)->create(['name' => 'Admin Bukittinggi']);
    $this->superadmin = User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin');
    $this->connection = 'disconnected';
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => function () {
        return whatsappSessionsResponse([
            ['key' => 'branch:'.$this->padang->id, 'connection' => $this->connection, 'account' => null, 'last_connected_at' => null],
            ['key' => 'branch:'.$this->bukittinggi->id, 'connection' => $this->connection, 'account' => null, 'last_connected_at' => null],
        ]);
    }]);
});

afterEach(function () {
    Event::forget(BELL_CREATING_EVENT);
});

/** Penulisan lonceng yang memuat kata ini gagal; kosong = semua lonceng gagal. */
function failBellWrites(string $containing = ''): void
{
    Event::listen(BELL_CREATING_EVENT, function (DatabaseNotification $bell) use ($containing): void {
        if ($containing === '' || str_contains(json_encode($bell->data, JSON_THROW_ON_ERROR), $containing)) {
            throw new RuntimeException('penulisan lonceng gagal');
        }
    });
}

function restoreBellWrites(): void
{
    Event::forget(BELL_CREATING_EVENT);
}

function atomicBellCount(string $type): int
{
    return DatabaseNotification::query()->where('type', $type)->count();
}

it('D-947: kelas lonceng bukan ShouldQueue dan hanya berkanal database, supaya barisnya ikut batal bersama transaksi', function (string $class) {
    expect(class_exists($class))->toBeTrue();
    $scenario = WhatsappScenario::make();
    $notification = match ($class) {
        AppointmentWhatsappFailed::class => new AppointmentWhatsappFailed($scenario->appointment),
        WhatsappConnectionProblem::class => new WhatsappConnectionProblem($scenario->branch, Carbon::parse('2026-12-21 03:00:00', 'UTC')->toImmutable()),
        WhatsappConnectionRestored::class => new WhatsappConnectionRestored($scenario->branch),
        'App\\Notifications\\WhatsappServiceProblem' => new $class(Carbon::parse('2026-12-21 03:00:00', 'UTC')->toImmutable()),
        'App\\Notifications\\WhatsappServiceRestored' => new $class,
    };

    expect($notification)->not->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via($scenario->assistant))->toBe(['database']);
})->with([
    AppointmentWhatsappFailed::class,
    WhatsappConnectionProblem::class,
    WhatsappConnectionRestored::class,
    'App\\Notifications\\WhatsappServiceProblem',
    'App\\Notifications\\WhatsappServiceRestored',
]);

it('D-947: lonceng gagal kirim gagal ditulis → failure_notified_at tetap kosong; percobaan berikutnya membunyikan lonceng tepat sekali', function () {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    failBellWrites();

    expect(fn () => app(NotifyAppointmentWhatsappFailed::class)->handle($link))->toThrow(RuntimeException::class);

    expect($link->fresh()->failure_notified_at)->toBeNull();
    expect(atomicBellCount(AppointmentWhatsappFailed::class))->toBe(0);

    restoreBellWrites();
    app(NotifyAppointmentWhatsappFailed::class)->handle($link);
    app(NotifyAppointmentWhatsappFailed::class)->handle($link);

    expect($link->fresh()->failure_notified_at)->not->toBeNull();
    expect(DatabaseNotification::query()->where('type', AppointmentWhatsappFailed::class)->pluck('notifiable_id')->all())->toBe([$scenario->assistant->id]);
});

it('D-947: rollback transaksi luar membuang tanda dan lonceng gagal kirim bersama', function () {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    DB::beginTransaction();
    app(NotifyAppointmentWhatsappFailed::class)->handle($link);
    DB::rollBack();

    expect($link->fresh()->failure_notified_at)->toBeNull();
    expect(atomicBellCount(AppointmentWhatsappFailed::class))->toBe(0);
});

it('D-947, D-859: failed() job tidak menelan galat penulisan lonceng: galat keluar dan tanda ikut batal', function () {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    failBellWrites();

    expect(fn () => (new SendAppointmentWhatsapp($link->id, WhatsappScenario::MEMBER_PHONE, 'Teks pesan'))->failed(new RuntimeException('job gagal')))
        ->toThrow(RuntimeException::class, 'penulisan lonceng gagal');

    expect($link->fresh()->failure_notified_at)->toBeNull();
});

it('D-947: lonceng sambungan bermasalah gagal ditulis → alerted_at kosong; percobaan berikutnya membunyikan lonceng tepat sekali per penerima', function () {
    $padangKey = 'branch:'.$this->padang->id;
    app(CheckWhatsappConnections::class)->handle();
    $this->travelTo(Carbon::parse('2026-12-21 03:05:01', 'UTC'));
    failBellWrites('Padang');

    expect(fn () => app(CheckWhatsappConnections::class)->handle())->toThrow(RuntimeException::class);

    expect(DB::table('whatsapp_connection_alerts')->where('session_key', $padangKey)->value('alerted_at'))->toBeNull();
    expect(atomicBellCount(WhatsappConnectionProblem::class))->toBe(2); // hanya Cabang Bukittinggi: Admin Bukittinggi dan Superadmin

    restoreBellWrites();
    app(CheckWhatsappConnections::class)->handle();
    app(CheckWhatsappConnections::class)->handle();

    expect(DB::table('whatsapp_connection_alerts')->where('session_key', $padangKey)->value('alerted_at'))->not->toBeNull();
    expect(DatabaseNotification::query()->where('type', WhatsappConnectionProblem::class)->where('data->message', 'like', '%Padang%')->pluck('notifiable_id')->all())
        ->toEqualCanonicalizing([$this->adminPadang->id, $this->superadmin->id]);
    expect(atomicBellCount(WhatsappConnectionProblem::class))->toBe(4);
});

it('D-947: satu sesi yang gagal tidak menahan sesi lain; galat dicatat tanpa nomor atau nama, lalu dilempar ulang sesudah semua sesi diproses', function () {
    Log::spy();
    app(CheckWhatsappConnections::class)->handle();
    $this->travelTo(Carbon::parse('2026-12-21 03:05:01', 'UTC'));
    failBellWrites('Padang');

    expect(fn () => app(CheckWhatsappConnections::class)->handle())->toThrow(RuntimeException::class);

    expect(DB::table('whatsapp_connection_alerts')->where('session_key', 'branch:'.$this->bukittinggi->id)->value('alerted_at'))->toBe('2026-12-21 03:05:01');
    Log::shouldHaveReceived('warning')->once()->with('whatsapp.connection_alert_failed', ['session' => 'branch:'.$this->padang->id, 'error' => RuntimeException::class]);
});

it('D-947: lonceng sambungan pulih gagal ditulis → baris peringatan tetap ada; percobaan berikutnya menghapusnya dan membunyikan lonceng pulih tepat sekali', function () {
    $padangKey = 'branch:'.$this->padang->id;
    app(CheckWhatsappConnections::class)->handle();
    $this->travelTo(Carbon::parse('2026-12-21 03:05:01', 'UTC'));
    app(CheckWhatsappConnections::class)->handle();
    $problemBells = atomicBellCount(WhatsappConnectionProblem::class);
    $this->connection = 'connected';
    $this->travelTo(Carbon::parse('2026-12-21 03:09:00', 'UTC'));
    failBellWrites('Padang');

    expect(fn () => app(CheckWhatsappConnections::class)->handle())->toThrow(RuntimeException::class);

    expect(DB::table('whatsapp_connection_alerts')->where('session_key', $padangKey)->exists())->toBeTrue();
    expect(atomicBellCount(WhatsappConnectionRestored::class))->toBe(2); // hanya Bukittinggi pulih lebih dulu

    restoreBellWrites();
    app(CheckWhatsappConnections::class)->handle();
    app(CheckWhatsappConnections::class)->handle();

    expect(DB::table('whatsapp_connection_alerts')->where('session_key', $padangKey)->exists())->toBeFalse();
    expect(DatabaseNotification::query()->where('type', WhatsappConnectionRestored::class)->where('data->message', 'like', '%Padang%')->pluck('notifiable_id')->all())
        ->toEqualCanonicalizing([$this->adminPadang->id, $this->superadmin->id]);
    expect(atomicBellCount(WhatsappConnectionProblem::class))->toBe($problemBells);
});

it('D-947: rollback transaksi luar membuang tanda dan lonceng sambungan bersama', function () {
    app(CheckWhatsappConnections::class)->handle();
    $this->travelTo(Carbon::parse('2026-12-21 03:05:01', 'UTC'));

    DB::beginTransaction();
    app(CheckWhatsappConnections::class)->handle();
    DB::rollBack();

    expect(DB::table('whatsapp_connection_alerts')->whereNotNull('alerted_at')->count())->toBe(0);
    expect(atomicBellCount(WhatsappConnectionProblem::class))->toBe(0);
});
