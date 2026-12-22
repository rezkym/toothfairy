<?php

use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Whatsapp\CheckWhatsappMessage;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\ResendDelay;
use Tests\Support\WhatsappCheck;

/*
| PK-69, domains/12-whatsapp-service/backend.md §1 (`message.check`: bentuk pertanyaan, jawaban, "hanya membaca"), domains/12-whatsapp-service/spec.md §4.20, D-960 sampai D-967.
| Kontrak persis dikunci whatsapp-service/test/fixtures/message-check-contract.json yang dibaca dari disk. Sesi tetap 2026-12-28 02.00-05.00 UTC.
*/

const MC_UNKNOWN_ID = '9a6e1d34-2c85-4f07-b3d9-5e8a0c7f4b12';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 02:30:00', 'UTC'));
    $this->scenario = WhatsappScenario::make();
    $this->scenario->branch->update(['timezone' => 'Asia/Jakarta']);
    $this->scenario->session->update(['starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 05:00:00']);
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->scenario->branch)->create(['name' => 'Rina']);
    $this->contract = json_decode((string) file_get_contents(base_path('whatsapp-service/test/fixtures/message-check-contract.json')), true, flags: JSON_THROW_ON_ERROR);
});

/** @param array<string, mixed> $overrides */
function mcLink(WhatsappScenario $s, string $type = 'approved', array $overrides = []): Link
{
    return $s->link(['type' => $type, 'sender' => 'main', ...$overrides]);
}

/** Satu keadaan database per kode jawaban; hasilnya pertanyaan yang akan dikirim layanan. @return array<string, mixed> */
function mcSetUp(string $case, object $test): array
{
    $s = $test->scenario;
    $link = mcLink($s);
    $question = fn (Link $of): array => WhatsappCheck::question($of->request_id);

    return match ($case) {
        'send' => $question($link),
        'superseded' => (function () use ($s, $link, $question): array {
            mcLink($s);

            return $question($link);
        })(),
        'appointment_changed' => (function () use ($s, $link, $question): array {
            $s->appointment->update(['status' => 'waiting']);

            return $question($link);
        })(),
        'session_passed' => (function () use ($test, $link, $question): array {
            $test->travelTo(Carbon::parse('2026-12-28 05:00:00', 'UTC'));

            return $question($link);
        })(),
        'delay_changed' => (function () use ($s, $test, $question): array {
            $delay = mcLink($s, 'session_delayed', ['delay_minutes' => 40, 'session_delay_history_id' => ResendDelay::save($s, $test->admin)]);
            app(RemoveSessionDelay::class)->handle($s->session, $test->admin);

            return $question($delay);
        })(),
        'recipient_missing' => (function () use ($s, $link, $question): array {
            $s->patient->update(['phone' => null]);

            return $question($link);
        })(),
        'recipient_changed' => (function () use ($s, $link, $question): array {
            $s->patient->update(['phone' => '6281398765432']);

            return $question($link);
        })(),
        'message_unknown' => WhatsappCheck::question(MC_UNKNOWN_ID),
    };
}

/** @return list<string> */
function mcWrites(array $queries): array
{
    return array_values(array_filter(array_map(fn (array $query): string => strtolower($query['query']), $queries), fn (string $sql): bool => ! str_starts_with($sql, 'select')));
}

it('D-960: pertanyaan di berkas kontrak, bertanda tangan, diterima (bukan 422) dan dijawab 200', function () {
    $response = WhatsappCheck::post($this, $this->contract['request']);

    $response->assertOk()->assertExactJson(['send' => false, 'reason' => 'message_unknown']);
});

it('D-960, D-965: jawaban aplikasi sama persis dengan salah satu entri send atau reject berkas kontrak, untuk ketujuh kode dan boleh', function (string $case) {
    $question = mcSetUp($case, $this);
    $answers = [$this->contract['send'], ...$this->contract['reject']];

    $response = WhatsappCheck::post($this, $question)->assertOk();

    expect($answers)->toContain($response->json())
        ->and($response->getContent())->toBe(json_encode($case === 'send' ? ['send' => true] : ['send' => false, 'reason' => $case], JSON_THROW_ON_ERROR));
})->with(['send', 'superseded', 'appointment_changed', 'session_passed', 'delay_changed', 'recipient_missing', 'recipient_changed', 'message_unknown']);

it('D-960: kunci lain di body pertanyaan diabaikan', function () {
    $link = mcLink($this->scenario);

    WhatsappCheck::post($this, [...WhatsappCheck::question($link->request_id), 'kind' => 'notification', 'message' => 'Isi rahasia'])->assertOk()->assertExactJson(['send' => true]);
});

it('D-960: jawaban memakai Cache-Control no-store dan tanpa nama, nomor, atau isi pesan', function () {
    $link = mcLink($this->scenario);

    $response = WhatsappCheck::post($this, WhatsappCheck::question($link->request_id))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    foreach (['Budi', WhatsappScenario::MEMBER_PHONE, 'Siti'] as $secret) {
        $response->assertDontSee($secret, false);
    }
});

it('D-960: tanpa tanda tangan dijawab 401 invalid_signature dan tidak menilai apa pun', function () {
    $this->mock(CheckWhatsappMessage::class)->shouldNotReceive('handle');

    WhatsappCheck::post($this, WhatsappCheck::question(MC_UNKNOWN_ID), signed: false)->assertUnauthorized()->assertExactJson(['error_code' => 'invalid_signature']);
});

it('D-960: bentuk pertanyaan yang salah dijawab 422 invalid_event tanpa memantulkan nilai', function (array $payload) {
    $this->mock(CheckWhatsappMessage::class)->shouldNotReceive('handle');

    WhatsappCheck::post($this, $payload)->assertUnprocessable()->assertExactJson(['error_code' => 'invalid_event']);
})->with([
    'tanpa request_id' => [['event' => 'message.check', 'phone' => WhatsappScenario::MEMBER_PHONE]],
    'request_id bukan uuid' => [['event' => 'message.check', 'request_id' => 'bukan-uuid', 'phone' => WhatsappScenario::MEMBER_PHONE]],
    'tanpa phone' => [['event' => 'message.check', 'request_id' => MC_UNKNOWN_ID]],
    'phone bukan 62' => [['event' => 'message.check', 'request_id' => MC_UNKNOWN_ID, 'phone' => '081234567890']],
    'phone terlalu pendek' => [['event' => 'message.check', 'request_id' => MC_UNKNOWN_ID, 'phone' => '62123']],
    'phone memuat huruf' => [['event' => 'message.check', 'request_id' => MC_UNKNOWN_ID, 'phone' => '62812345678ab']],
    'event lain' => [['event' => 'message.unknown', 'request_id' => MC_UNKNOWN_ID, 'phone' => WhatsappScenario::MEMBER_PHONE]],
]);

it('D-965: message.check tidak pernah masuk ke penyimpan laporan akhir, dan message.final tidak pernah masuk ke pemeriksa', function () {
    $this->mock(RecordWhatsappFinalResult::class)->shouldNotReceive('handle');
    WhatsappCheck::post($this, WhatsappCheck::question(MC_UNKNOWN_ID))->assertOk();

    $this->mock(CheckWhatsappMessage::class)->shouldNotReceive('handle');
    $this->mock(RecordWhatsappFinalResult::class)->shouldReceive('handle')->once();
    WhatsappCheck::post($this, [
        'event' => 'message.final', 'request_id' => MC_UNKNOWN_ID, 'kind' => 'notification', 'sender' => 'main', 'phone' => WhatsappScenario::MEMBER_PHONE,
        'state' => 'failed', 'attempts' => 1, 'error_code' => 'send_failed', 'final_at' => '2026-12-28T02:29:00.000Z',
    ])->assertNoContent();
});

it('D-965: request_id tanpa baris kaitan dijawab message_unknown dengan satu log peringatan berisi request_id saja', function () {
    $records = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$records): void {
        if ($event->level === 'warning') {
            $records[] = $event;
        }
    });

    WhatsappCheck::post($this, WhatsappCheck::question(MC_UNKNOWN_ID))->assertOk()->assertExactJson(['send' => false, 'reason' => 'message_unknown']);

    expect($records)->toHaveCount(1)
        ->and($records[0]->message)->toBe('whatsapp.message_check_unknown')
        ->and($records[0]->context)->toBe(['request_id' => MC_UNKNOWN_ID])
        ->and($records[0]->message.json_encode($records[0]->context))->not->toContain(WhatsappScenario::MEMBER_PHONE);
});

it('D-965: pemeriksaan hanya membaca: tanpa baris baru, tanpa audit, tanpa failure_notified_at, tanpa kunci atau tulisan', function (string $case) {
    $question = mcSetUp($case, $this);
    $tables = ['appointment_whatsapp_messages', 'whatsapp_delivery_attempts', 'activity_log', 'appointments', 'appointment_events', 'notifications'];
    $before = array_map(fn (string $table): int => DB::table($table)->count(), $tables);
    $statuses = DB::table('appointments')->pluck('status', 'id')->all();
    DB::flushQueryLog();
    DB::enableQueryLog();

    WhatsappCheck::post($this, $question)->assertOk();

    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(array_map(fn (string $table): int => DB::table($table)->count(), $tables))->toBe($before)
        ->and(DB::table('appointments')->pluck('status', 'id')->all())->toBe($statuses)
        ->and(DB::table('appointment_whatsapp_messages')->whereNotNull('failure_notified_at')->count())->toBe(0)
        ->and(mcWrites($queries))->toBe([])
        ->and(array_filter($queries, fn (array $query): bool => str_contains(strtolower($query['query']), 'for update')))->toBe([]);
})->with(['send', 'superseded', 'appointment_changed', 'session_passed', 'delay_changed', 'recipient_missing', 'recipient_changed', 'message_unknown']);

it('D-965: jumlah query tetap per jenis untuk dua pesan berjenis sama dengan data berbeda', function (string $type) {
    $s = $this->scenario;
    $joko = TriggerData::joko($s);
    $history = $type === 'session_delayed' ? ResendDelay::save($s, $this->admin) : null;
    $extra = $history === null ? [] : ['delay_minutes' => 40, 'session_delay_history_id' => $history];
    $budi = mcLink($s, $type, $extra);
    $joko->update(['status' => 'waiting']);
    $jokoLink = mcLinkFor($joko, $s, $type, $extra);
    WhatsappCheck::post($this, WhatsappCheck::question($budi->request_id))->assertOk();

    $measure = function (Link $link, string $phone): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        WhatsappCheck::post($this, WhatsappCheck::question($link->request_id, $phone))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($measure($jokoLink, TriggerData::JOKO_PHONE))->toBe($measure($budi, WhatsappScenario::MEMBER_PHONE));
})->with(['approved', 'session_delayed']);

/** @param array<string, mixed> $extra */
function mcLinkFor(Appointment $appointment, WhatsappScenario $s, string $type, array $extra): Link
{
    return Link::factory()->create([
        'appointment_id' => $appointment->id, 'appointment_session_id' => $s->session->id, 'requested_by_user_id' => $s->assistant->id,
        'appointment_status' => $appointment->status, 'session_starts_at' => $s->session->starts_at, 'session_ends_at' => $s->session->ends_at,
        'type' => $type, 'sender' => 'main', ...$extra,
    ]);
}
