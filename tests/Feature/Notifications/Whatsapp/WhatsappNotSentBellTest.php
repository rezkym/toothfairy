<?php

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Notifications\AppointmentWhatsappFailed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-69, domains/09-notifications/spec.md §4.8 butir 3 dan domains/12-whatsapp-service/spec.md §4.20 (lonceng untuk pesan yang ditutup layanan karena
| jawaban "tidak boleh"), D-843 (satu lonceng per request_id), D-968 (P3: nomor kosong atau berganti tetap melonceng, kabar yang sudah tidak berlaku
| tidak; Y1: DISETUJUI atau DIPINDAHKAN yang ditutup appointment_changed melonceng bila tidak ada pesan pengganti, pasien belum check-in, dan perubahan
| bukan oleh pasien sendiri; Y2: session_passed tanpa lonceng). Data tetap; jam 2036-11-10 01.00 UTC.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->staff = $this->scenario->assistant;
});

/** Laporan gagal final dari layanan untuk pesan yang ditutup tanpa dikirim (percobaan 0) dengan kode alasan. @param array<string, mixed> $overrides */
function bellClose(string $requestId, ?string $code = 'appointment_changed', array $overrides = []): void
{
    app(RecordWhatsappFinalResult::class)->handle([
        'request_id' => $requestId, 'kind' => 'notification', 'sender' => 'main', 'phone' => WhatsappScenario::MEMBER_PHONE,
        'state' => 'failed', 'attempts' => 0, 'error_code' => $code, 'final_at' => '2036-11-10T01:00:00.000Z', ...$overrides,
    ]);
}

function bellCount(): int
{
    $total = 0;
    foreach (app(NotificationDispatcher::class)->sentNotifications() as $byId) {
        foreach ($byId as $byClass) {
            $total += count($byClass[AppointmentWhatsappFailed::class] ?? []);
        }
    }

    return $total;
}

/** Pendaftaran online Budi (dari akun Siti) di sesi 12 Nov, disetujui petugas dengan Kirim: pesan DISETUJUI pertama. @return array{0: Appointment, 1: Link} */
function bellApproved(object $t, string $day = '2036-11-12'): array
{
    $session = TriggerData::laterSession($t->scenario, "{$day} 06:00:00", "{$day} 06:30:00");
    $a1 = Appointment::factory()->pendingApproval()->create([
        'patient_id' => $t->scenario->patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => $t->scenario->account->id,
    ]);
    $t->actingAs($t->staff)->postJson(route('staff.appointments.approve', $a1), ['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertRedirect();

    return [$a1->refresh(), Link::query()->where('appointment_id', $a1->id)->sole()];
}

/** Petugas memindahkan pendaftaran ke sesi lain; `send` menentukan pilihan di pop-up. */
function bellMove(object $t, Appointment $from, string $day, bool $send): Appointment
{
    $target = TriggerData::laterSession($t->scenario, "{$day} 06:00:00", "{$day} 06:30:00");
    $payload = ['appointment_session_id' => $target->id, 'reason' => 'Dokter berhalangan', 'whatsapp_send' => $send];
    $t->actingAs($t->staff)->postJson(route('staff.appointments.reschedule', $from), $send ? [...$payload, 'whatsapp_recipient' => 'member'] : $payload)->assertCreated();

    return Appointment::query()->where('rescheduled_from_appointment_id', $from->id)->latest('id')->firstOrFail();
}

/** Menambah `$count` pendaftaran pengganti (disetujui, offline) di belakang `$previous`; semua yang digantikan Dibatalkan petugas, yang terakhir tetap Terdaftar. */
function bellAppend(object $t, WhatsappScenario $s, Appointment $previous, int $count): Appointment
{
    $offset = Appointment::query()->where('patient_id', $s->patient->id)->count();
    for ($i = 1; $i <= $count; $i++) {
        $previous->update(['status' => 'cancelled', 'cancelled_by_user_id' => $t->staff->id]);
        $day = $offset + $i;
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $s->doctor->id, 'branch_id' => $s->branch->id,
            'starts_at' => CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC')->addDays($day), 'ends_at' => CarbonImmutable::parse('2036-12-01 03:30:00', 'UTC')->addDays($day),
        ]);
        $previous = Appointment::factory()->registered()->create([
            'patient_id' => $s->patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => $t->staff->id,
            'rescheduled_from_appointment_id' => $previous->id,
        ]);
    }

    return $previous;
}

/** Rantai tetap lewat pabrik: pesan DISETUJUI di pendaftaran awal (bawaan skenario, atau `$first`), lalu `$hops` pendaftaran pengganti. */
function bellChain(object $t, WhatsappScenario $s, int $hops, ?Appointment $first = null): Link
{
    $link = $first === null
        ? $s->link(['type' => 'approved', 'sender' => 'main'])
        : Link::factory()->create([
            'appointment_id' => $first->id, 'appointment_session_id' => $first->appointment_session_id, 'requested_by_user_id' => $s->assistant->id,
            'appointment_status' => $first->status, 'session_starts_at' => $first->session->starts_at, 'session_ends_at' => $first->session->ends_at,
            'type' => 'approved', 'sender' => 'main',
        ]);
    bellAppend($t, $s, $first ?? $s->appointment, $hops);

    return $link;
}

/** Pendaftaran awal tambahan untuk pasien yang sama di sesi tersendiri, supaya beberapa rantai dapat diukur dalam satu test. */
function bellFirst(WhatsappScenario $s, string $day): Appointment
{
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $s->doctor->id, 'branch_id' => $s->branch->id,
        'starts_at' => CarbonImmutable::parse("{$day} 03:00:00", 'UTC'), 'ends_at' => CarbonImmutable::parse("{$day} 03:30:00", 'UTC'),
    ]);

    return Appointment::factory()->registered()->create(['patient_id' => $s->patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => $s->assistant->id]);
}

describe('P3: lonceng menurut kode alasan', function () {
    it('D-968: kabar yang sudah tidak berlaku (superseded, session_passed, delay_changed) ditutup tanpa lonceng dan failure_notified_at tetap kosong', function (string $type, string $code) {
        $link = $this->scenario->link(['type' => $type, 'sender' => 'main']);

        bellClose($link->request_id, $code);

        expect(bellCount())->toBe(0)->and($link->fresh()->failure_notified_at)->toBeNull();
        $this->assertDatabaseHas('whatsapp_delivery_attempts', ['request_id' => $link->request_id, 'delivery_state' => 'failed', 'error_code' => $code, 'attempt_number' => 0]);
    })->with([
        'DISETUJUI digantikan' => ['approved', 'superseded'],
        'DITOLAK digantikan' => ['rejected', 'superseded'],
        'DISETUJUI sesinya lewat' => ['approved', 'session_passed'],
        'DIPINDAHKAN sesinya lewat' => ['rescheduled', 'session_passed'],
        'JADWAL MUNDUR tidak berlaku' => ['session_delayed', 'delay_changed'],
    ]);

    it('D-968: nomor tujuan kosong atau berganti tetap membunyikan satu lonceng, untuk jenis apa pun', function (string $type, string $code) {
        $link = $this->scenario->link(['type' => $type, 'sender' => 'main']);

        bellClose($link->request_id, $code);

        expect(bellCount())->toBe(1)->and($link->fresh()->failure_notified_at)->not->toBeNull();
        Notification::assertSentTo($this->staff, AppointmentWhatsappFailed::class);
    })->with(['approved', 'rejected', 'no_show'])->with(['recipient_missing', 'recipient_changed']);

    it('D-843, D-968: laporan ganda atau dengan nomor percobaan lain untuk kode nomor tetap satu lonceng', function () {
        $link = $this->scenario->link(['type' => 'approved', 'sender' => 'main']);

        bellClose($link->request_id, 'recipient_changed');
        bellClose($link->request_id, 'recipient_changed');
        bellClose($link->request_id, 'recipient_changed', ['attempts' => 1]);

        expect(bellCount())->toBe(1);
    });

    it('D-968: gagal kirim biasa (kode galat lain atau tanpa kode) tetap membunyikan lonceng seperti sebelumnya', function (?string $code) {
        $link = $this->scenario->link(['type' => 'approved', 'sender' => 'main']);

        bellClose($link->request_id, $code, ['attempts' => 3]);

        expect(bellCount())->toBe(1);
    })->with(['send_failed', 'session_deleted', null]);

    it('D-968: appointment_changed untuk jenis selain DISETUJUI dan DIPINDAHKAN tidak melonceng', function (string $type) {
        $link = $this->scenario->link(['type' => $type, 'sender' => 'main']);

        bellClose($link->request_id, 'appointment_changed');

        expect(bellCount())->toBe(0)->and($link->fresh()->failure_notified_at)->toBeNull();
    })->with(['rejected', 'cancelled_by_staff', 'cancelled_by_system', 'cancelled_with_session', 'no_show', 'session_delayed']);
});

describe('Y1: DISETUJUI atau DIPINDAHKAN yang ditutup appointment_changed', function () {
    it('D-968: DISETUJUI lalu petugas memindahkan pasien dengan Jangan kirim melonceng satu kali; dengan Kirim tidak (pesan pengganti ada)', function (bool $send, int $bells) {
        [$a1, $link] = bellApproved($this);
        bellMove($this, $a1, '2036-11-13', $send);

        bellClose($link->request_id);

        expect(bellCount())->toBe($bells);
    })->with([
        'Jangan kirim' => [false, 1],
        'Kirim' => [true, 0],
    ]);

    it('D-968: jam sesi digeser petugas: Jangan kirim melonceng satu kali; Kirim tidak', function (bool $send, int $bells) {
        [$a1, $link] = bellApproved($this);
        $payload = ['start_time' => '10:00', 'end_time' => '10:30', 'whatsapp_send' => $send];
        $this->actingAs($this->staff)->patch(route('staff.sessions.update', $a1->session), $send ? [...$payload, 'whatsapp_recipients' => [(string) $a1->id => 'member']] : $payload)->assertSessionHasNoErrors();

        bellClose($link->request_id);

        expect(bellCount())->toBe($bells);
    })->with([
        'Jangan kirim' => [false, 1],
        'Kirim' => [true, 0],
    ]);

    it('D-968: pasien membatalkan sendiri tidak melonceng', function () {
        [$a1, $link] = bellApproved($this);
        TriggerData::consent($this->scenario->account)->assignRole('patient');
        $this->actingAs($this->scenario->account)->post(route('patient.appointments.cancel', $a1))->assertSessionHasNoErrors();

        bellClose($link->request_id);

        expect($a1->refresh()->cancelled_by_user_id)->toBe($this->scenario->account->id)->and(bellCount())->toBe(0);
    });

    it('D-968: pasien pindah jadwal sendiri lalu disetujui petugas tidak melonceng (pengganti berasal dari pendaftaran online)', function () {
        [$a1, $link] = bellApproved($this);
        $target = TriggerData::laterSession($this->scenario, '2036-11-13 06:00:00', '2036-11-13 06:30:00');
        $a2 = Appointment::factory()->pendingApproval()->create([
            'patient_id' => $this->scenario->patient->id, 'appointment_session_id' => $target->id, 'created_by_user_id' => $this->scenario->account->id,
            'rescheduled_from_appointment_id' => $a1->id,
        ]);
        $this->actingAs($this->staff)->postJson(route('staff.appointments.approve', $a2), ['whatsapp_send' => false])->assertRedirect();

        bellClose($link->request_id);

        expect($a2->refresh()->source)->toBe(AppointmentSource::Online)->and($a1->refresh()->cancelled_by_user_id)->toBe($this->staff->id)
            ->and(bellCount())->toBe(0);
    });

    it('D-968: pasien sudah check-in tidak melonceng', function () {
        [$a1, $link] = bellApproved($this);
        $this->travelTo(CarbonImmutable::parse('2036-11-12 06:05:00', 'UTC'));
        app(CheckInAppointment::class)->handle($a1, $this->staff);

        bellClose($link->request_id);

        expect(bellCount())->toBe(0);
    });

    it('D-968: DISETUJUI lalu dibatalkan petugas dengan Jangan kirim melonceng satu kali', function () {
        [$a1, $link] = bellApproved($this);
        $this->actingAs($this->staff)->postJson(route('staff.appointments.cancel', $a1), ['cancellation_reason' => 'Dokter berhalangan', 'whatsapp_send' => false])->assertRedirect();

        bellClose($link->request_id);

        expect(bellCount())->toBe(1);
    });

    it('D-968: satu rantai DISETUJUI A1 → DIPINDAHKAN A2 (Kirim) → A3 (Jangan kirim) berakhir dengan tepat satu lonceng, untuk pesan A2', function () {
        [$a1, $approved] = bellApproved($this);
        $a2 = bellMove($this, $a1, '2036-11-13', true);
        $rescheduled = Link::query()->where('appointment_id', $a2->id)->sole();
        bellMove($this, $a2, '2036-11-14', false);

        bellClose($approved->request_id);
        bellClose($rescheduled->request_id);

        expect(bellCount())->toBe(1)->and($approved->fresh()->failure_notified_at)->toBeNull()->and($rescheduled->fresh()->failure_notified_at)->not->toBeNull();
    });

    it('D-968: permintaan pindah mandiri yang ditolak petugas bukan pengganti: A1 dipindah petugas ke A3 dengan Jangan kirim melonceng satu kali', function () {
        [$a1, $link] = bellApproved($this);
        $target = TriggerData::laterSession($this->scenario, '2036-11-13 06:00:00', '2036-11-13 06:30:00');
        $a2 = Appointment::factory()->pendingApproval()->create([
            'patient_id' => $this->scenario->patient->id, 'appointment_session_id' => $target->id, 'created_by_user_id' => $this->scenario->account->id,
            'rescheduled_from_appointment_id' => $a1->id,
        ]);
        $this->actingAs($this->staff)->postJson(route('staff.appointments.reject', $a2), ['rejection_reason' => 'Penuh', 'whatsapp_send' => false])->assertRedirect();
        bellMove($this, $a1, '2036-11-14', false);

        bellClose($link->request_id);

        expect(bellCount())->toBe(1);
    });

    it('D-843, D-968: laporan ganda untuk pesan yang sama tetap satu lonceng', function () {
        [$a1, $link] = bellApproved($this);
        bellMove($this, $a1, '2036-11-13', false);

        bellClose($link->request_id);
        bellClose($link->request_id);
        bellClose($link->request_id, 'appointment_changed', ['attempts' => 1]);

        expect(bellCount())->toBe(1);
    });

    it('D-968: jumlah query rantai 1 tautan sama dengan rantai 3 tautan (satu WITH RECURSIVE dan satu exists)', function () {
        bellClose(bellChain($this, $this->scenario, 1)->request_id);
        $measure = function (Link $link): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            bellClose($link->request_id);
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $oneHop = bellChain($this, $this->scenario, 1, bellFirst($this->scenario, '2036-11-20'));
        $threeHops = bellChain($this, $this->scenario, 3, bellFirst($this->scenario, '2036-11-24'));

        $one = $measure($oneHop);

        expect($measure($threeHops))->toBe($one)->and(bellCount())->toBe(3);
    });

    it('D-968: rantai sampai 50 tautan dinilai; 51 tautan dianggap punya pengganti (tanpa lonceng, satu log peringatan tanpa nomor)', function (int $hops, int $bells, int $logs) {
        $records = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$records): void {
            if ($event->level === 'warning') {
                $records[] = $event;
            }
        });
        $link = bellChain($this, $this->scenario, $hops);

        bellClose($link->request_id);

        expect(bellCount())->toBe($bells)->and($records)->toHaveCount($logs);
        foreach ($records as $record) {
            expect($record->message.json_encode($record->context))->not->toContain(WhatsappScenario::MEMBER_PHONE);
        }
    })->with([
        'tepat 50 tautan' => [50, 1, 0],
        '51 tautan' => [51, 0, 1],
    ]);

    it('D-968: lebih dari satu pengganti yang disetujui dianggap tidak jelas: tanpa lonceng dan satu log peringatan tanpa nomor', function () {
        $records = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$records): void {
            if ($event->level === 'warning') {
                $records[] = $event;
            }
        });
        $s = $this->scenario;
        $link = $s->link(['type' => 'approved', 'sender' => 'main']);
        $s->appointment->update(['status' => 'cancelled', 'cancelled_by_user_id' => $this->staff->id]);
        foreach (['2036-12-02', '2036-12-03'] as $day) {
            $session = TriggerData::laterSession($s, "{$day} 03:00:00", "{$day} 03:30:00");
            Appointment::factory()->registered()->create([
                'patient_id' => $s->patient->id, 'appointment_session_id' => $session->id, 'created_by_user_id' => $this->staff->id,
                'rescheduled_from_appointment_id' => $s->appointment->id,
            ]);
        }

        bellClose($link->request_id);

        expect(bellCount())->toBe(0)->and($records)->toHaveCount(1)
            ->and($records[0]->message.json_encode($records[0]->context))->not->toContain(WhatsappScenario::MEMBER_PHONE);
    });

    it('D-968, Y2: DISETUJUI atau DIPINDAHKAN yang ditutup session_passed tidak melonceng walau tidak ada pengganti', function (string $type) {
        $link = $this->scenario->link(['type' => $type, 'sender' => 'main']);

        bellClose($link->request_id, 'session_passed');

        expect(bellCount())->toBe(0);
    })->with(['approved', 'rescheduled']);
});
