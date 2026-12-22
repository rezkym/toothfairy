<?php

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappQueuedMessage;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceUnavailable;
use App\Support\WhatsappSignature;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const WQC_ID = '7d1c0000-0000-4000-8000-000000000001';
const WQC_OTHER = '7d1c0000-0000-4000-8000-000000000002';
const WQC_ROW = ['request_id' => WQC_ID, 'sender' => 'main', 'kind' => 'otp', 'state' => 'queued', 'attempt' => 0, 'scheduled_at' => '2036-11-10T10:00:12.000Z', 'phone' => '6281****1111'];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 10:00:00 UTC'));
    config(['services.whatsapp.url' => 'http://whatsapp.test', 'services.whatsapp.secret' => str_repeat('a', 64), 'services.whatsapp.status_timeout' => 7]);
    Http::preventStrayRequests();
});

it('D-904: tanda tangan mencakup jalur persis dan body kosong', function (string $sender, string $path) {
    Http::fake(function (Request $request, array $options) use ($path) {
        $method = $path === '/internal/messages/'.WQC_ID.'/send-now' ? 'POST' : 'GET';
        expect($request->url())->toBe('http://whatsapp.test'.$path)->and($request->method())->toBe($method)
            ->and($request->body())->toBe('')->and($options['timeout'])->toEqual(7)
            ->and($request->header('X-Signature'))->toBe([WhatsappSignature::compute(str_repeat('a', 64), (string) now()->timestamp, $method, $path, '')]);

        return Http::response(['messages' => [], 'request_id' => strtoupper(WQC_ID), 'state' => 'queued']);
    });
    $client = app(WhatsappServiceClient::class);
    if ($sender === '') {
        $client->sendNow(WQC_ID);
    } else {
        expect($client->queue($sender))->toBe([]);
    }
    Http::assertSentCount(1);
})->with([['main', '/internal/queue?sender=main'], ['branch:3', '/internal/queue?sender=branch%3A3'], ['', '/internal/messages/'.WQC_ID.'/send-now']]);

it('D-904: dua baris terpetakan tanpa nomor', function () {
    Http::fake(['*' => Http::response(['messages' => [WQC_ROW, [...WQC_ROW, 'request_id' => WQC_OTHER, 'kind' => 'notification', 'state' => 'attempted', 'attempt' => 2]]])]);
    $rows = app(WhatsappServiceClient::class)->queue('main');
    expect($rows)->toHaveCount(2);
    foreach ($rows as $i => $row) {
        expect($row)->toBeInstanceOf(WhatsappQueuedMessage::class)->and(get_object_vars($row))->toEqual([
            'requestId' => $i ? WQC_OTHER : WQC_ID, 'sender' => 'main', 'kind' => $i ? WhatsappMessageKind::Notification : WhatsappMessageKind::Otp,
            'state' => $i ? WhatsappDeliveryState::Attempted : WhatsappDeliveryState::Queued, 'attempt' => $i ? 2 : 0, 'scheduledAt' => CarbonImmutable::parse(WQC_ROW['scheduled_at'])]);
        expect($row->scheduledAt)->toBeInstanceOf(CarbonImmutable::class)->and(property_exists($row, 'phone'))->toBeFalse();
    }
});

it('D-904: satu butir rusak menggagalkan seluruh antrean', function (string $key, mixed $value) {
    Http::fake(['*' => Http::response(['messages' => [WQC_ROW, [...WQC_ROW, $key => $value]]])]);
    expect(fn () => app(WhatsappServiceClient::class)->queue('main'))->toThrow(function (WhatsappServiceUnavailable $e) {
        expect($e->errorCode)->toBe('unexpected_response');
    });
})->with([['state', 'failed'], ['kind', 'unknown'], ['sender', 'branch:3'], ['attempt', -1], ['attempt', '1'], ['scheduled_at', 'besok'], ['request_id', 'x']]);

it('D-904: sesi salah ditolak sebelum permintaan', function (string $sender) {
    Http::fake();
    expect(fn () => app(WhatsappServiceClient::class)->queue($sender))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with(['branch:03', '../x']);

it('D-904: petakan galat tanpa membocorkan data atau mencoba lagi', function (string $method, int $status, string $code, string $expected, ?string $message = null) {
    if ($status === -1) {
        config(['services.whatsapp.secret' => '']);
    }
    Http::fake(['*' => $status === 0 ? Http::failedConnection() : Http::response(['error_code' => $code, 'request_id' => WQC_OTHER, 'state' => 'queued', 'phone' => '6281234567890'], max(200, $status))]);
    expect(fn () => app(WhatsappServiceClient::class)->$method($method === 'queue' ? 'main' : WQC_ID))->toThrow(function (WhatsappServiceUnavailable $e) use ($expected, $message) {
        expect($e->errorCode)->toBe($expected)->and($e->getMessage())->not->toContain(WQC_ID, '6281234567890');
        if ($message !== null) {
            expect($e->getMessage())->toBe($message);
        }
    });
    if ($status === -1) {
        Http::assertNothingSent();
    } elseif ($status > 0) {
        Http::assertSentCount(1);
    }
})->with([
    ['queue', 401, 'invalid_signature', 'invalid_signature'], ['queue', 503, 'queue_unavailable', 'queue_unavailable'], ['queue', 422, 'invalid_sender', 'unexpected_response'], ['queue', 0, '', 'connection_failed'], ['queue', -1, '', 'not_configured'],
    ['sendNow', 404, 'message_not_found', 'message_not_found', 'Pesan tidak ada di antrean layanan WhatsApp.'], ['sendNow', 409, 'message_not_waiting', 'message_not_waiting', 'Pesan sedang dikirim atau sudah selesai.'], ['sendNow', 503, 'queue_unavailable', 'queue_unavailable'], ['sendNow', 401, 'invalid_signature', 'invalid_signature'], ['sendNow', 200, '', 'unexpected_response'], ['sendNow', 404, 'other', 'unexpected_response'], ['sendNow', -1, '', 'not_configured']]);
