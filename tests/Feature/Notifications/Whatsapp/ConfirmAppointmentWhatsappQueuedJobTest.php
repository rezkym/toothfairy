<?php

use App\Actions\Admin\ListFailedWhatsappMessages;
use App\Actions\Admin\ResendAppointmentWhatsapp;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappResendRejection;
use App\Jobs\ConfirmAppointmentWhatsappQueued;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentWhatsappMessage;
use App\Models\WhatsappDeliveryAttempt;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| domains/09-notifications/spec.md §4.8 butir 3 dan 6 (D-976), backend.md §6.3: jawaban antrean yang tetap tidak diketahui sesudah pengulangan langsung
| dicek lagi oleh job lanjutan pada +1 menit dan +5 menit sebelum pesan dicatat gagal dan dilonceng. Jam dibeku; nomor, teks, dan nama tetap.
*/

const CONFIRM_URL = 'http://whatsapp.test:3001';
const CONFIRM_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const CONFIRM_MESSAGE = 'pesan uji';
const CONFIRM_START = '2036-11-09 08:00:00';

beforeEach(function () {
    config(['services.whatsapp.url' => CONFIRM_URL, 'services.whatsapp.secret' => CONFIRM_SECRET]);
    $this->travelTo(Carbon::parse(CONFIRM_START, 'UTC'));
    Http::preventStrayRequests();
});

/** @return array{request_id: string, state: string, scheduled_at: string} */
function confirmAcceptedBody(string $requestId): array
{
    return ['request_id' => $requestId, 'state' => 'queued', 'scheduled_at' => '2036-11-09T08:00:00.000Z'];
}

function confirmLost(): Closure
{
    return fn (ResponseSequence $sequence): ResponseSequence => $sequence->pushFailedConnection();
}

function confirmAccepted(): Closure
{
    return fn (ResponseSequence $sequence, string $id): ResponseSequence => $sequence->push(confirmAcceptedBody($id), 202);
}

function confirmAnswer(array $body, int $status): Closure
{
    return fn (ResponseSequence $sequence): ResponseSequence => $sequence->push($body, $status);
}

/**
 * Menyiapkan skenario, antrean palsu, dan jawaban berurutan untuk POST /internal/messages (percobaan pertama, pengulangan langsung, lalu tiap pengecekan).
 *
 * @param  list<Closure>|Closure  $answers  daftar jawaban berurutan, atau satu closure yang menjawab tiap POST
 * @return array{0: WhatsappScenario, 1: AppointmentWhatsappMessage}
 */
function confirmStart(array|Closure $answers): array
{
    Notification::fake();
    Queue::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $sequence = $answers;
    if (is_array($answers)) {
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $answer($sequence, $link->request_id);
        }
    }
    Http::fake([
        CONFIRM_URL.'/internal/sessions' => Http::response(['sessions' => array_map(fn (string $key): array => [
            'key' => $key, 'connection' => $key === 'main' ? 'connected' : 'disconnected', 'account' => null, 'last_connected_at' => null,
        ], ['main', 'branch:'.$scenario->branch->id])]),
        CONFIRM_URL.'/internal/messages' => $sequence,
    ]);

    return [$scenario, $link];
}

function confirmSend(AppointmentWhatsappMessage $link): void
{
    app()->call([new SendAppointmentWhatsapp($link->id, WhatsappScenario::MEMBER_PHONE, CONFIRM_MESSAGE), 'handle']);
}

/** Pengecekan ke-`$index` (mulai 0) yang sudah terdaftar. */
function confirmJob(int $index): ConfirmAppointmentWhatsappQueued
{
    return Queue::pushed(ConfirmAppointmentWhatsappQueued::class)->values()->get($index);
}

/** Menjalankan pengecekan pada jam tundaannya. */
function confirmRun(ConfirmAppointmentWhatsappQueued $job): void
{
    test()->travelTo($job->delay);
    app()->call([$job, 'handle']);
}

/** @return list<Request> */
function confirmEnqueueRequests(): array
{
    return Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === CONFIRM_URL.'/internal/messages')
        ->map(fn (array $pair): Request => $pair[0])->values()->all();
}

/** @return array<string, mixed> */
function confirmFinalReport(string $requestId, string $state, int $attempts, ?string $errorCode): array
{
    return [
        'request_id' => $requestId, 'kind' => 'notification', 'sender' => 'branch:3', 'phone' => WhatsappScenario::MEMBER_PHONE,
        'state' => $state, 'attempts' => $attempts, 'error_code' => $errorCode, 'final_at' => '2036-11-09T08:00:30.000Z',
    ];
}

function confirmAssertNothingRecorded(): void
{
    test()->assertDatabaseCount('whatsapp_delivery_attempts', 0);
    Notification::assertNothingSent();
}

it('D-976: tak terjawab dua kali → belum gagal, belum lonceng, pengecekan 1 tertunda 1 menit; terjawab pada +1 menit → berhasil seperti biasa dengan permintaan yang sama', function () {
    [$scenario, $link] = confirmStart([confirmLost(), confirmLost(), confirmAccepted()]);

    confirmSend($link);

    expect(confirmEnqueueRequests())->toHaveCount(2)->and($link->fresh()->sender)->toBeNull();
    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 1);
    $check = confirmJob(0);
    expect($check->check)->toBe(1)->and($check->delay->equalTo(Carbon::parse('2036-11-09 08:01:00', 'UTC')))->toBeTrue();

    confirmRun($check);

    $requests = confirmEnqueueRequests();
    expect($requests)->toHaveCount(3)
        ->and($requests[2]->body())->toBe($requests[0]->body())
        ->and($requests[2]->data())->toBe([
            'request_id' => $link->request_id, 'sender' => 'branch:'.$scenario->branch->id, 'kind' => 'notification',
            'phone' => WhatsappScenario::MEMBER_PHONE, 'message' => CONFIRM_MESSAGE,
        ])
        ->and($link->fresh()->sender)->toBe('branch:'.$scenario->branch->id)
        ->and($link->fresh()->failure_notified_at)->toBeNull();
    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 1);
});

it('D-976: pengecekan 1 tak terjawab → pengecekan 2 tertunda 5 menit sesudah pengecekan 1; terjawab pada +5 menit → berhasil, sessions() dibaca sekali saja', function () {
    [$scenario, $link] = confirmStart([confirmLost(), confirmLost(), confirmLost(), confirmAccepted()]);

    confirmSend($link);
    confirmRun(confirmJob(0));

    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 2);
    $second = confirmJob(1);
    expect($second->check)->toBe(2)->and($second->delay->equalTo(Carbon::parse('2036-11-09 08:06:00', 'UTC')))->toBeTrue();

    confirmRun($second);

    $bodies = array_map(fn (Request $request): string => $request->body(), confirmEnqueueRequests());
    expect($bodies)->toHaveCount(4)->and(array_unique($bodies))->toHaveCount(1)
        ->and($link->fresh()->sender)->toBe('branch:'.$scenario->branch->id);
    expect(Http::recorded(fn (Request $request): bool => $request->url() === CONFIRM_URL.'/internal/sessions'))->toHaveCount(1);
    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 2);
});

it('D-976: tidak pernah terjawab → tepat satu catatan berkode percobaan PERTAMA dan satu lonceng, tidak lebih awal dari 6 menit, tanpa jalur kirim lain', function (Closure $first, string $errorCode) {
    [$scenario, $link] = confirmStart([$first, confirmLost(), confirmLost(), confirmLost()]);

    confirmSend($link);
    confirmAssertNothingRecorded();
    confirmRun(confirmJob(0));
    confirmAssertNothingRecorded();
    expect(now()->toDateTimeString())->toBe('2036-11-09 08:01:00');
    confirmRun(confirmJob(1));

    expect(now()->toDateTimeString())->toBe('2036-11-09 08:06:00');
    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->request_id)->toBe($link->request_id)->and($row->attempt_number)->toBe(1)->and($row->delivery_state->value)->toBe('failed')
        ->and($row->error_code)->toBe($errorCode)->and($row->sender)->toBe('branch:'.$scenario->branch->id)->and($row->destination_masked)->toBe('0812••••7890')
        ->and($row->created_at->toDateTimeString())->toBe('2036-11-09 08:06:00');
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    expect($link->fresh()->failure_notified_at)->not->toBeNull()->and($link->fresh()->sender)->toBeNull();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 2);
    expect(confirmEnqueueRequests())->toHaveCount(4);
    $urls = Http::recorded()->map(fn (array $pair): string => $pair[0]->method().' '.$pair[0]->url())->values()->all();
    expect(array_unique($urls))->toEqualCanonicalizing(['GET '.CONFIRM_URL.'/internal/sessions', 'POST '.CONFIRM_URL.'/internal/messages']);
})->with([
    'percobaan pertama sambungan gagal' => [confirmLost(), 'connection_failed'],
    'percobaan pertama 500' => [confirmAnswer(['error_code' => 'internal_error'], 500), 'unexpected_response'],
]);

it('D-976: sambungan gagal lalu 503 pada pengulangan langsung → belum gagal dan belum lonceng, pengecekan 1 terdaftar', function () {
    [, $link] = confirmStart([confirmLost(), confirmAnswer(['error_code' => 'queue_unavailable'], 503)]);

    confirmSend($link);

    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 1);
    expect(confirmEnqueueRequests())->toHaveCount(2);
});

it('D-976: pengecekan 1 ditolak pasti (4xx selain 401) → gagal saat itu juga dengan satu lonceng dan kode percobaan pertama, tanpa pengecekan 2', function (int $status, array $body) {
    [$scenario, $link] = confirmStart([confirmLost(), confirmLost(), confirmAnswer($body, $status)]);

    confirmSend($link);
    confirmRun(confirmJob(0));

    expect(now()->toDateTimeString())->toBe('2036-11-09 08:01:00');
    $this->assertDatabaseHas('whatsapp_delivery_attempts', [
        'request_id' => $link->request_id, 'attempt_number' => 1, 'delivery_state' => 'failed', 'error_code' => 'connection_failed',
        'sender' => 'branch:'.$scenario->branch->id,
    ]);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 1);
})->with([
    'sesi tidak ada' => [422, ['error_code' => 'session_not_found']],
    'isian tidak sah' => [400, ['error_code' => 'invalid_json']],
    'tidak dikenal' => [404, ['error_code' => 'not_found']],
]);

it('D-976: pengecekan 1 dijawab 503 atau 401 (dijawab layanan sebelum mencari request_id, bukan bukti pesan tidak ada) → belum gagal, pengecekan 2 terdaftar', function (int $status, array $body) {
    [, $link] = confirmStart([confirmLost(), confirmLost(), confirmAnswer($body, $status)]);

    confirmSend($link);
    confirmRun(confirmJob(0));

    confirmAssertNothingRecorded();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 2);
    expect(confirmJob(1)->check)->toBe(2);
})->with([
    'antrean layanan tidak tersedia' => [503, ['error_code' => 'queue_unavailable']],
    'tanda tangan ditolak' => [401, ['error_code' => 'invalid_signature']],
]);

it('D-976: pengecekan 2 ditolak pasti atau tidak tersedia → gagal dan satu lonceng', function (int $status, array $body) {
    [, $link] = confirmStart([confirmLost(), confirmLost(), confirmLost(), confirmAnswer($body, $status)]);

    confirmSend($link);
    confirmRun(confirmJob(0));
    confirmRun(confirmJob(1));

    $this->assertDatabaseHas('whatsapp_delivery_attempts', ['request_id' => $link->request_id, 'delivery_state' => 'failed', 'error_code' => 'connection_failed']);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 2);
})->with([
    'ditolak pasti' => [422, ['error_code' => 'session_not_found']],
    'antrean tidak tersedia' => [503, ['error_code' => 'queue_unavailable']],
]);

it('D-976: laporan akhir TERKIRIM tiba di tengah jeda → pengecekan berhenti tanpa POST baru, tanpa catatan gagal, tanpa lonceng', function () {
    [, $link] = confirmStart([confirmLost(), confirmLost()]);
    confirmSend($link);
    app(RecordWhatsappFinalResult::class)->handle(confirmFinalReport($link->request_id, 'accepted_by_client', 1, null));

    confirmRun(confirmJob(0));

    expect(confirmEnqueueRequests())->toHaveCount(2);
    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->delivery_state->value)->toBe('accepted_by_client');
    Notification::assertNothingSent();
    Queue::assertPushed(ConfirmAppointmentWhatsappQueued::class, 1);
    expect($link->fresh()->failure_notified_at)->toBeNull();
});

it('D-976: laporan akhir GAGAL tiba di tengah jeda → tepat satu lonceng (dari laporan), pengecekan berhenti tanpa POST baru dan tanpa lonceng tambahan', function () {
    [$scenario, $link] = confirmStart([confirmLost(), confirmLost()]);
    confirmSend($link);
    Notification::assertNothingSent();
    app(RecordWhatsappFinalResult::class)->handle(confirmFinalReport($link->request_id, 'failed', 3, 'send_failed'));
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);

    confirmRun(confirmJob(0));

    expect(confirmEnqueueRequests())->toHaveCount(2);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-976: laporan TERKIRIM percobaan 2 tiba saat pengecekan terakhir menunggu jawaban → tanpa baris gagal dan tanpa lonceng', function () {
    $calls = 0;
    [, $link] = confirmStart(function (Request $request) use (&$calls) {
        $calls++;
        if ($calls === 4) {
            app(RecordWhatsappFinalResult::class)->handle(confirmFinalReport($request['request_id'], 'accepted_by_client', 2, null));
        }

        return Http::failedConnection()($request);
    });

    confirmSend($link);
    confirmRun(confirmJob(0));
    confirmRun(confirmJob(1));

    expect($calls)->toBe(4);
    $row = WhatsappDeliveryAttempt::query()->sole();
    expect($row->delivery_state->value)->toBe('accepted_by_client')->and($row->attempt_number)->toBe(2);
    Notification::assertNothingSent();
    expect($link->fresh()->failure_notified_at)->toBeNull();
});

it('D-976: selama jeda Kirim ulang ditolak karena belum gagal dan pesan tidak ada di daftar Gagal terkirim', function () {
    [$scenario, $link] = confirmStart([confirmLost(), confirmLost()]);
    $link->forceFill(['type' => AppointmentWhatsappType::Approved])->save();
    confirmSend($link);

    $rejection = app(ResendAppointmentWhatsapp::class)->handle($scenario->assistant, $link);
    $failed = app(ListFailedWhatsappMessages::class)->handle($scenario->assistant, true);

    expect($rejection)->toBe(WhatsappResendRejection::NotFailed)->and($failed->total())->toBe(0);
    Queue::assertNotPushed(SendAppointmentWhatsapp::class);
});

it('D-976, D-859: galat tak terduga pada pengecekan → satu catatan berkode pertama dan satu lonceng; failed() yang berulang tidak menggandakan', function () {
    $calls = 0;
    [$scenario, $link] = confirmStart(function (Request $request) use (&$calls) {
        if (++$calls > 2) {
            throw new RuntimeException('Galat pengecekan uji');
        }

        return Http::failedConnection()($request);
    });
    confirmSend($link);
    $check = confirmJob(0);
    test()->travelTo($check->delay);

    expect(fn () => app()->call([$check, 'handle']))->toThrow(RuntimeException::class, 'Galat pengecekan uji');
    $check->failed(new RuntimeException('Galat pengecekan uji'));
    $check->failed(new RuntimeException('Galat pengecekan uji'));

    $this->assertDatabaseHas('whatsapp_delivery_attempts', [
        'request_id' => $link->request_id, 'attempt_number' => 1, 'delivery_state' => 'failed', 'error_code' => 'connection_failed',
        'sender' => 'branch:'.$scenario->branch->id,
    ]);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-976, D-859: failed() pengecekan tanpa lonceng bila catatan hasil sudah ada, dan tanpa galat bila kaitan sudah tidak ada', function () {
    [, $link] = confirmStart([confirmLost(), confirmLost()]);
    confirmSend($link);
    app(RecordWhatsappFinalResult::class)->handle(confirmFinalReport($link->request_id, 'accepted_by_client', 1, null));

    confirmJob(0)->failed(new RuntimeException('Galat lanjutan'));
    (new ConfirmAppointmentWhatsappQueued(0, WhatsappScenario::MEMBER_PHONE, CONFIRM_MESSAGE, 'main', 'connection_failed', 1))->failed(new RuntimeException('Kaitan tidak ditemukan'));

    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    Notification::assertNothingSent();
});

it('D-976, D-948: penolakan pasti pada percobaan pertama tetap langsung gagal dan satu lonceng; bila laporan akhir sudah ada, tidak menulis dan tidak melonceng', function (bool $reportFirst) {
    [, $link] = confirmStart([confirmAnswer(['error_code' => 'session_not_found'], 422)]);
    if ($reportFirst) {
        app(RecordWhatsappFinalResult::class)->handle(confirmFinalReport($link->request_id, 'accepted_by_client', 1, null));
    }

    confirmSend($link);

    expect(confirmEnqueueRequests())->toHaveCount(1);
    Queue::assertNothingPushed();
    if ($reportFirst) {
        expect(WhatsappDeliveryAttempt::query()->sole()->delivery_state->value)->toBe('accepted_by_client');
        Notification::assertNothingSent();
    } else {
        $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
        Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    }
})->with(['tanpa laporan' => [false], 'laporan lebih dulu' => [true]]);

it('D-976, D-842: job lanjutan antre dengan payload terenkripsi dan tries = 1, dan konstruktor menyimpan pengirim dan kode percobaan pertama', function () {
    $job = new ConfirmAppointmentWhatsappQueued(1, WhatsappScenario::MEMBER_PHONE, CONFIRM_MESSAGE, 'branch:3', 'connection_failed', 1);

    expect($job)->toBeInstanceOf(ShouldQueue::class)->and($job)->toBeInstanceOf(ShouldBeEncrypted::class)->and($job->tries)->toBe(1);
    expect(array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getName().':'.$parameter->getType(),
        (new ReflectionMethod(ConfirmAppointmentWhatsappQueued::class, '__construct'))->getParameters(),
    ))->toBe(['linkId:int', 'phone:string', 'message:string', 'sender:string', 'firstErrorCode:string', 'check:int']);

    Queue::connection('database')->push($job);

    $payload = (string) DB::table('jobs')->value('payload');
    expect($payload)->not->toBe('')->and(str_contains($payload, WhatsappScenario::MEMBER_PHONE))->toBeFalse()
        ->and(str_contains($payload, CONFIRM_MESSAGE))->toBeFalse();
});
