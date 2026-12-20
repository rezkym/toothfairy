<?php

use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, domains/09-notifications/backend.md §6.3 (job kirim, D-842), domains/12-whatsapp-service/spec.md §4.12 (kind=notification, coba ulang
| di service), domains/09-notifications/tests.md §3.2 "Pengirim", "Layanan mati". Jam dibeku; nomor dan teks tetap.
*/

const JOB_URL = 'http://whatsapp.test:3001';
const JOB_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const JOB_MESSAGE = 'pesan uji';

beforeEach(function () {
    config(['services.whatsapp.url' => JOB_URL, 'services.whatsapp.secret' => JOB_SECRET]);
    $this->travelTo(Carbon::parse('2036-11-09 08:00:00', 'UTC'));
    Http::preventStrayRequests();
});

/** @param list<string> $keys kunci sesi yang ada di layanan (semuanya terputus kecuali `main`) */
function jobSessionsResponse(array $keys): mixed
{
    return Http::response(['sessions' => array_map(fn (string $key): array => [
        'key' => $key, 'connection' => $key === 'main' ? 'connected' : 'disconnected', 'account' => null, 'last_connected_at' => null,
    ], $keys)]);
}

function jobQueueAccepts(): Closure
{
    return fn (Request $request) => Http::response(['request_id' => $request['request_id'], 'state' => 'queued', 'scheduled_at' => '2036-11-09T08:00:00.000Z'], 202);
}

function runJob(AppointmentWhatsappMessage $link, string $phone = WhatsappScenario::MEMBER_PHONE): void
{
    app()->call([new SendAppointmentWhatsapp($link->id, $phone, JOB_MESSAGE), 'handle']);
}

it('D-481, D-842: pesan dikirim ke POST /internal/messages dengan kind=notification dan sender cabang atau nomor utama menurut sessions()', function (bool $branchHasSession) {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $expectedSender = $branchHasSession ? 'branch:'.$scenario->branch->id : 'main';
    Http::fake([
        JOB_URL.'/internal/sessions' => jobSessionsResponse($branchHasSession ? ['main', 'branch:'.$scenario->branch->id] : ['main']),
        JOB_URL.'/internal/messages' => jobQueueAccepts(),
    ]);

    runJob($link);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === JOB_URL.'/internal/messages'
        && $request->data() === [
            'request_id' => $link->request_id, 'sender' => $expectedSender, 'kind' => 'notification',
            'phone' => WhatsappScenario::MEMBER_PHONE, 'message' => JOB_MESSAGE,
        ]);
})->with(['cabang punya sesi (terputus pun)' => [true], 'cabang belum diatur' => [false]]);

it('D-842: berhasil diantrekan → kolom sender terisi, tanpa lonceng, tanpa catatan pengiriman dari Laravel', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    Http::fake([
        JOB_URL.'/internal/sessions' => jobSessionsResponse(['main', 'branch:'.$scenario->branch->id]),
        JOB_URL.'/internal/messages' => jobQueueAccepts(),
    ]);

    runJob($link);

    expect($link->fresh()->sender)->toBe('branch:'.$scenario->branch->id)->and($link->fresh()->failure_notified_at)->toBeNull();
    Notification::assertNothingSent();
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
});

it('spec.md §4.8 butir 2–3, tests.md §3.2 "Layanan mati": antrean menolak → catatan gagal, lonceng ke peminta, job tidak melempar, pendaftaran tetap', function (string $failure, string $errorCode) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    Http::fake([
        JOB_URL.'/internal/sessions' => jobSessionsResponse(['main', 'branch:'.$scenario->branch->id]),
        JOB_URL.'/internal/messages' => $failure === 'connection' ? Http::failedConnection() : Http::response(['error_code' => 'queue_unavailable'], 503),
    ]);

    runJob($link);

    $this->assertDatabaseHas('whatsapp_delivery_attempts', [
        'kind' => 'notification', 'sender' => 'branch:'.$scenario->branch->id, 'destination_masked' => '0812••••7890',
        'request_id' => $link->request_id, 'attempt_number' => 1, 'delivery_state' => 'failed', 'error_code' => $errorCode,
    ]);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    expect($link->fresh()->sender)->toBeNull()
        ->and($link->fresh()->failure_notified_at)->not->toBeNull()
        ->and($scenario->appointment->fresh()->status)->toBe(AppointmentStatus::Registered);
})->with([
    'layanan tidak terjangkau' => ['connection', 'connection_failed'],
    'antrean layanan tidak tersedia' => ['queue', 'queue_unavailable'],
]);

it('tests.md §3.2 "Layanan mati": sessions() gagal → tercatat gagal dengan sender main dan lonceng; tidak ada panggilan POST /internal/messages', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    Http::fake([JOB_URL.'/internal/sessions' => Http::failedConnection()]);

    runJob($link);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/internal/messages'));
    $this->assertDatabaseHas('whatsapp_delivery_attempts', [
        'kind' => 'notification', 'sender' => 'main', 'destination_masked' => '0812••••7890', 'request_id' => $link->request_id,
        'attempt_number' => 1, 'delivery_state' => 'failed', 'error_code' => 'connection_failed',
    ]);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
});

it('D-842, 12/spec.md §4.12: job tidak lolos Laravel mencoba ulang (tries=1) dan payload terenkripsi di tabel jobs', function () {
    $job = new SendAppointmentWhatsapp(1, WhatsappScenario::MEMBER_PHONE, JOB_MESSAGE);

    expect($job)->toBeInstanceOf(ShouldQueue::class)->and($job)->toBeInstanceOf(ShouldBeEncrypted::class)->and($job->tries)->toBe(1);
});

it('D-843: lonceng gagal kirim untuk baris kaitan yang sama dibunyikan satu kali walau dipanggil dua kali', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    app(NotifyAppointmentWhatsappFailed::class)->handle($link);
    app(NotifyAppointmentWhatsappFailed::class)->handle($link->fresh());

    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-859, D-843: galat job tetap dilempar dan lonceng hanya memuat data pendaftaran untuk penerima yang tepat', function (bool $automatic) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link([
        'requested_by_user_id' => $automatic ? null : $scenario->assistant->id,
        'reason' => $automatic ? null : 'Dokter berhalangan',
    ]);
    Http::fake([
        JOB_URL.'/internal/sessions' => jobSessionsResponse(['main']),
        JOB_URL.'/internal/messages' => fn () => throw new RuntimeException('Galat pengiriman uji'),
    ]);
    $job = new SendAppointmentWhatsapp($link->id, WhatsappScenario::MEMBER_PHONE, JOB_MESSAGE);

    expect(fn () => Queue::connection('sync')->push($job))->toThrow(RuntimeException::class, 'Galat pengiriman uji');

    $recipients = $automatic ? [$scenario->doctor->user, $scenario->assistant] : [$scenario->assistant];
    foreach ($recipients as $recipient) {
        $notification = Notification::sent($recipient, AppointmentWhatsappFailed::class)->sole();
        expect($notification->toArray($recipient))->toBe([
            'appointment_id' => $scenario->appointment->id,
            'patient_name' => 'Budi Santoso',
            'message' => 'Pesan WhatsApp ke Budi Santoso gagal terkirim. Silakan hubungi pasien.',
        ]);
    }
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, count($recipients));
    expect($link->fresh()->failure_notified_at)->not->toBeNull();
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
})->with(['peminta saja' => [false], 'otomatis ke dokter dan asisten cabang' => [true]]);

it('D-859: failed tidak menggandakan lonceng yang sudah dikirim saat layanan tidak terjangkau', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    Http::fake([JOB_URL.'/internal/sessions' => Http::failedConnection()]);
    runJob($link);
    expect($link->fresh()->failure_notified_at)->not->toBeNull();

    $job = new SendAppointmentWhatsapp($link->id, WhatsappScenario::MEMBER_PHONE, JOB_MESSAGE);
    $job->failed(new RuntimeException('Galat lanjutan'));

    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
});

it('D-859: failed tanpa baris kaitan selesai tanpa galat baru dan tanpa lonceng', function () {
    Notification::fake();
    $job = new SendAppointmentWhatsapp(1, WhatsappScenario::MEMBER_PHONE, JOB_MESSAGE);

    $job->failed(new RuntimeException('Kaitan tidak ditemukan'));

    Notification::assertNothingSent();
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
});
