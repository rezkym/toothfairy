<?php

use App\Enums\AppointmentStatus;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\WhatsappCheck;

/*
| PK-69, domains/12-whatsapp-service/spec.md §4.20 (tabel status potret per pemicu): setiap pemicu nyata (Action aslinya lewat route atau perintah,
| bukan baris kaitan buatan pabrik) menghasilkan pesan yang segar dijawab "boleh" oleh pemeriksaan sebelum kirim, dan Kirim ulang atasnya (bila dicatat
| gagal) tidak ditolak. Menangkap aturan "masih berlaku" yang keliru menolak pesan yang baru dibuat.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    config(['services.whatsapp.url' => 'http://whatsapp.test', 'services.whatsapp.secret' => WhatsappCheck::SECRET]);
    $this->scenario = WhatsappScenario::make();
    $this->scenario->branch->update(['contact_phone' => '0751 123456']);
    TriggerData::consent($this->scenario->assistant);
    $this->staff = $this->scenario->assistant;
    $this->budi = $this->scenario->appointment;
    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin');
});

/** Setiap kaitan yang baru dibuat pemicu: dijawab boleh oleh pemeriksaan, dan Kirim ulang atasnya (dicatat gagal) berhasil. */
function fmcVerify(object $test, int $expectedLinks): void
{
    $links = Link::query()->with('appointment.patient.accountUser')->orderBy('id')->get();
    expect($links)->toHaveCount($expectedLinks);
    foreach ($links as $link) {
        $patient = $link->appointment->patient;
        $phone = $link->recipient_role->value === 'patient' ? $patient->phone : $patient->accountUser->phone;

        WhatsappCheck::ask($test, $link->request_id, $phone)->assertOk()->assertExactJson(['send' => true]);
    }
    foreach ($links as $link) {
        WhatsappDeliveryAttempt::factory()->create([
            'otp_challenge_id' => null, 'kind' => 'notification', 'request_id' => $link->request_id, 'attempt_number' => 3, 'delivery_state' => 'failed',
        ]);
        $test->actingAs($test->superadmin)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'));
        $audit = Activity::query()->where('description', 'resend_whatsapp_message')->latest('id')->firstOrFail();
        expect($audit->properties['result'])->toBe('success')->and($audit->properties['error_code'])->toBeNull();
    }
}

it('D-965: DISETUJUI (setujui satu pendaftaran) segar boleh dikirim dan boleh dikirim ulang', function () {
    TriggerData::asPending($this->scenario);

    $this->actingAs($this->staff)->postJson(route('staff.appointments.approve', $this->budi), ['whatsapp_send' => true, 'whatsapp_recipient' => 'member_and_account'])->assertRedirect();

    fmcVerify($this, 2);
});

it('D-965: DITOLAK segar boleh dikirim dan boleh dikirim ulang', function () {
    TriggerData::asPending($this->scenario);

    $this->actingAs($this->staff)->postJson(route('staff.appointments.reject', $this->budi), ['rejection_reason' => 'Dokter berhalangan', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertRedirect();

    fmcVerify($this, 1);
});

it('D-965: DIPINDAHKAN (pindah jadwal oleh petugas) segar boleh dikirim dan boleh dikirim ulang', function () {
    $target = TriggerData::laterSession($this->scenario, '2036-11-11 03:00:00', '2036-11-11 03:30:00');

    $this->actingAs($this->staff)->postJson(route('staff.appointments.reschedule', $this->budi), [
        'appointment_session_id' => $target->id, 'reason' => 'Dokter berhalangan', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member',
    ])->assertCreated();

    fmcVerify($this, 1);
});

it('D-850, D-965: DIPINDAHKAN (geser jam sesi) segar boleh dikirim dan boleh dikirim ulang untuk setiap status potret', function (string $status) {
    if ($status === 'pending_approval') {
        TriggerData::asPending($this->scenario);
    } else {
        $this->budi->update(['status' => $status]);
    }

    $this->actingAs($this->staff)->patch(route('staff.sessions.update', $this->scenario->session), [
        'start_time' => '10:00', 'end_time' => '10:30', 'whatsapp_send' => true, 'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertSessionHasNoErrors();

    expect(Link::query()->sole()->appointment_status->value)->toBe($status);
    fmcVerify($this, 1);
})->with(['pending_approval', 'registered', 'late', 'waiting', 'in_service', 'completed']);

it('D-965: DIBATALKAN OLEH PETUGAS segar boleh dikirim dan boleh dikirim ulang', function () {
    $this->actingAs($this->staff)->postJson(route('staff.appointments.cancel', $this->budi), [
        'cancellation_reason' => 'Dokter berhalangan', 'whatsapp_send' => true, 'whatsapp_recipient' => 'member',
    ])->assertRedirect();

    fmcVerify($this, 1);
});

it('D-965: DIBATALKAN OTOMATIS segar boleh dikirim dan boleh dikirim ulang, juga setelah sesi selesai', function () {
    TriggerData::asPending($this->scenario);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC'));

    Artisan::call('app:cancel-undecided-appointments');

    fmcVerify($this, 2);
});

it('D-965: DIBATALKAN KARENA SESI DIBATALKAN segar boleh dikirim dan boleh dikirim ulang (potret memakai jadwal sebelum simpanan)', function () {
    $this->actingAs($this->staff)->patch(route('staff.sessions.update', $this->scenario->session), [
        'state' => 'cancelled', 'whatsapp_send' => true, 'whatsapp_reason' => 'Dokter berhalangan hadir', 'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertSessionHasNoErrors();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    fmcVerify($this, 1);
});

it('D-965: TIDAK HADIR segar boleh dikirim dan boleh dikirim ulang', function () {
    $this->actingAs($this->staff)->postJson(route('staff.appointments.no-show', $this->budi), ['whatsapp_send' => true, 'whatsapp_recipient' => 'member'])->assertRedirect();

    fmcVerify($this, 1);
});

it('D-965: JADWAL MUNDUR segar boleh dikirim dan boleh dikirim ulang', function () {
    $s = $this->scenario;
    $this->travelTo(CarbonImmutable::parse('2026-12-28 02:10:00', 'UTC'));
    $s->branch->update(['timezone' => 'Asia/Jakarta']);
    $s->session->update(['starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 05:00:00']);
    $admin = User::factory()->adminOf($s->branch)->withCurrentConsent()->create();
    $this->actingAs($admin)->put(route('staff.queue.delay.update', $s->session), ['minutes' => 40, 'reason' => 'doctor_late', 'note' => 'Catatan pribadi', 'apply_to_following' => false])->assertSessionHasNoErrors();
    $history = $s->session->delayHistories()->max('id');

    $this->postJson(route('staff.queue.delay.whatsapp', $s->session), ['history_ids' => [$history]])->assertRedirect();

    fmcVerify($this, 2);
});
