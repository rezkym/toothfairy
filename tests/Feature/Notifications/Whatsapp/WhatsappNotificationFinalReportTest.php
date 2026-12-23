<?php

use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Models\WhatsappDeliveryAttempt;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Notifications\DatabaseNotification;
use App\Support\WhatsappSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, domains/09-notifications/spec.md §4.8 butir 3 dan backend.md §6.4 (D-843): gagal final dari layanan memicu lonceng gagal kirim
| satu kali per request_id; domains/12-whatsapp-service/backend.md §1 (penerima laporan) dan data.md §2 (perilaku catatan lama tidak berubah).
*/

const FINAL_SECRET = 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21';
const FINAL_OTHER_REQUEST_ID = '5d2a7c91-3b64-4e08-8f1a-9c6d0e2b7a35';

beforeEach(function () {
    config(['services.whatsapp.secret' => FINAL_SECRET]);
    $this->travelTo(Carbon::parse('2036-11-09 08:05:00', 'UTC'));
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array{request_id: string, kind: string, sender: string, phone: string, state: string, attempts: int, error_code: string|null, final_at: string}
 */
function finalReport(string $requestId, array $overrides = []): array
{
    return [
        'request_id' => $requestId, 'kind' => 'notification', 'sender' => 'branch:3', 'phone' => WhatsappScenario::MEMBER_PHONE,
        'state' => 'failed', 'attempts' => 3, 'error_code' => 'send_failed', 'final_at' => '2036-11-09T08:01:00.000Z', ...$overrides,
    ];
}

it('D-843, spec.md §4.8 butir 3: laporan gagal final untuk request_id kaitan → satu lonceng ke peminta', function (string $state) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    app(RecordWhatsappFinalResult::class)->handle(finalReport($link->request_id, ['state' => $state]));

    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    expect($link->fresh()->failure_notified_at)->not->toBeNull();
    expect(WhatsappDeliveryAttempt::query()->where('request_id', $link->request_id)->sole()->delivery_state->value)->toBe($state);
})->with(['gagal' => ['failed'], 'WhatsApp terputus' => ['connection_disconnected']]);

it('D-843: laporan yang sama dua kali, atau dengan nomor percobaan berbeda, tetap satu lonceng', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $action = app(RecordWhatsappFinalResult::class);

    $action->handle(finalReport($link->request_id));
    $action->handle(finalReport($link->request_id));
    $action->handle(finalReport($link->request_id, ['attempts' => 2]));

    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-843: gagal antrean di job (lonceng sudah berbunyi) lalu laporan gagal final untuk pesan yang sama tetap satu lonceng', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    app(NotifyAppointmentWhatsappFailed::class)->handle($link);
    app(RecordWhatsappFinalResult::class)->handle(finalReport($link->request_id));

    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-843: diterima klien WhatsApp (accepted_by_client) tidak membunyikan lonceng', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    app(RecordWhatsappFinalResult::class)->handle(finalReport($link->request_id, ['state' => 'accepted_by_client', 'attempts' => 1, 'error_code' => null]));

    Notification::assertNothingSent();
    expect($link->fresh()->failure_notified_at)->toBeNull();
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
});

it('D-843: kind=otp, atau request_id yang tidak ada di tabel kaitan, tidak membunyikan lonceng dan catatan pengiriman tetap ditulis', function (string $kind, bool $known) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $requestId = $known ? $link->request_id : FINAL_OTHER_REQUEST_ID;

    app(RecordWhatsappFinalResult::class)->handle(finalReport($requestId, ['kind' => $kind, 'sender' => $kind === 'otp' ? 'main' : 'branch:3']));

    Notification::assertNothingSent();
    $this->assertDatabaseHas('whatsapp_delivery_attempts', ['request_id' => $requestId, 'kind' => $kind, 'delivery_state' => 'failed']);
    expect($link->fresh()->failure_notified_at)->toBeNull();
})->with([
    'kind otp dengan request_id yang sama dengan kaitan' => ['otp', true],
    'notifikasi dengan request_id tak dikenal' => ['notification', false],
]);

it('D-843, 12/backend.md §1: laporan bertanda tangan ke POST /internal/whatsapp/events membunyikan lonceng gagal kirim lalu dijawab 204', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $body = json_encode(['event' => 'message.final', ...finalReport($link->request_id)], JSON_THROW_ON_ERROR);
    $timestamp = (string) now()->getTimestamp();

    $this->call('POST', '/internal/whatsapp/events', [], [], [], [
        'HTTP_X_TIMESTAMP' => $timestamp,
        'HTTP_X_SIGNATURE' => WhatsappSignature::compute(FINAL_SECRET, $timestamp, 'POST', '/internal/whatsapp/events', $body),
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertNoContent();

    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-947, 12/backend §1: lonceng gagal ditulis saat laporan akhir diproses → galat (penerima menjawab 500) dan tanda kosong; laporan yang sama diulang layanan → satu catatan dan satu lonceng', function () {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();
    $action = app(RecordWhatsappFinalResult::class);
    $event = 'eloquent.creating: '.DatabaseNotification::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('penulisan lonceng gagal');
    });

    try {
        expect(fn () => $action->handle(finalReport($link->request_id)))->toThrow(RuntimeException::class, 'penulisan lonceng gagal');
    } finally {
        Event::forget($event);
    }

    expect($link->fresh()->failure_notified_at)->toBeNull();
    expect(DatabaseNotification::query()->where('type', AppointmentWhatsappFailed::class)->count())->toBe(0);

    $action->handle(finalReport($link->request_id));
    $action->handle(finalReport($link->request_id));

    expect(WhatsappDeliveryAttempt::query()->where('request_id', $link->request_id)->count())->toBe(1);
    expect(DatabaseNotification::query()->where('type', AppointmentWhatsappFailed::class)->pluck('notifiable_id')->all())->toBe([$scenario->assistant->id]);
});
