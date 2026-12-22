<?php

use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappMessage as Composer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00 UTC'));
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['services.whatsapp.url' => 'http://whatsapp.test', 'services.whatsapp.secret' => str_repeat('b', 64)]);
    $this->scenario = WhatsappScenario::make();
    $this->actor = User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin');
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->scenario->branch)->create(['name' => 'Rina']);
});

function wqrLink(WhatsappScenario $s, string $type = 'rejected', string $role = 'patient', string $case = 'failed'): Link
{
    $s->appointment->update(['status' => match ($type) {
        'approved' => 'registered','cancelled_by_staff' => 'cancelled',default => 'rejected'
    }]);
    $link = $s->link(['type' => $type, 'recipient_role' => $role, 'sender' => 'main', 'reason' => $type === 'approved' ? null : 'Dokter berhalangan']);
    if ($case !== 'none') {
        WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => null, 'kind' => 'notification', 'request_id' => $link->request_id, 'attempt_number' => 3, 'delivery_state' => $case === 'accepted' ? 'accepted_by_client' : 'failed']);
    }

    return $link;
}

function wqrAudit(User $actor, Link $link, string $result, ?string $error): void
{

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('whatsapp')->and($audit->description)->toBe('resend_whatsapp_message')
        ->and($audit->causer_id)->toBe($actor->id)->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull()
        ->and($audit->properties->all())->toEqual(['session' => $link->sender, 'result' => $result, 'error_code' => $error]);
}

it('D-900, D-901: susun ulang hanya untuk peran tujuan dengan nomor saat ini', function (string $type, string $role, string $case, string $phone, string $mask) {
    Queue::fake();
    $s = $this->scenario;
    $actor = $case === 'other' ? $this->admin : $this->actor;
    $link = wqrLink($s, $type, $role);
    if ($case === 'other') {
        $s->link(['recipient_role' => 'account']);
    }
    if ($case === 'phone') {
        $s->patient->update(['phone' => $phone]);
    }
    if ($case === 'offline') {
        $s->patient->update(['account_user_id' => null, 'relationship_to_account' => null]);
    }
    $count = Link::count();
    $text = app(Composer::class)->compose($link->type, $s->appointment->fresh(), $link->reason);
    $this->actingAs($actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'))
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'success', 'message' => 'Pesan WhatsApp untuk Budi Santoso disusun ulang dan dimasukkan ke antrean.']);
    $this->assertDatabaseCount('appointment_whatsapp_messages', $count + 1);
    $new = Link::query()->latest('id')->firstOrFail();
    expect(Str::isUuid($new->request_id))->toBeTrue()->and($new->request_id)->not->toBe($link->request_id)
        ->and($new->type)->toBe($link->type)->and($new->recipient_role)->toBe($link->recipient_role)->and($new->reason)->toBe($link->reason)
        ->and($new->requested_by_user_id)->toBe($actor->id)->and($new->destination_masked)->toBe($mask)
        ->and($new->appointment_id)->toBe($s->appointment->id)->and($new->appointment_status)->toBe($s->appointment->status)
        ->and($new->appointment_session_id)->toBe($s->session->id)->and($new->session_starts_at)->toEqual($s->session->starts_at)->and($new->session_ends_at)->toEqual($s->session->ends_at);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
    Queue::assertPushed(SendAppointmentWhatsapp::class, fn (SendAppointmentWhatsapp $job) => $job->linkId === $new->id && $job->phone === $phone && $job->message === $text);
    wqrAudit($actor, $link, 'success', null);
})->with([
    ['rejected', 'patient', 'normal', WhatsappScenario::MEMBER_PHONE, '0812••••7890'],
    ['approved', 'account', 'normal', WhatsappScenario::ACCOUNT_PHONE, '0812••••0000'],
    ['cancelled_by_staff', 'patient', 'phone', '6281398765432', '0813••••5432'],
    ['approved', 'patient', 'offline', WhatsappScenario::MEMBER_PHONE, '0812••••7890'],
    ['rejected', 'patient', 'other', WhatsappScenario::MEMBER_PHONE, '0812••••7890']]);

it('D-901: tolak pesan tanpa membuat kaitan atau job', function (string $case, string $error, string $reason) {
    Queue::fake();
    $s = $this->scenario;
    $link = wqrLink($s, case: $case);
    if ($case === 'both') {
        WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => null, 'kind' => 'notification', 'request_id' => $link->request_id, 'delivery_state' => 'accepted_by_client']);
    }

    match ($case) {
        'status' => $s->appointment->update(['status' => 'cancelled']),
        'session' => $s->appointment->update(['appointment_session_id' => AppointmentSession::factory()->create()->id]),
        'start' => $s->session->update(['starts_at' => '2036-11-10 02:05:00']),
        'end' => $s->session->update(['ends_at' => '2036-11-10 02:35:00']),
        'missing' => $s->patient->update(['phone' => null]),
        'newer' => $s->link(),
        default => null,
    };
    $count = Link::count();
    $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'))
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena '.$reason]);
    $this->assertDatabaseCount('appointment_whatsapp_messages', $count);
    Queue::assertNothingPushed();
    wqrAudit($this->actor, $link, 'rejected', $error);
})->with([
    ['status', 'appointment_changed', 'pendaftarannya sudah berubah sejak pesan itu dibuat.'],
    ['session', 'appointment_changed', 'pendaftarannya sudah berubah sejak pesan itu dibuat.'],
    ['start', 'appointment_changed', 'pendaftarannya sudah berubah sejak pesan itu dibuat.'],
    ['end', 'appointment_changed', 'pendaftarannya sudah berubah sejak pesan itu dibuat.'],
    ['newer', 'superseded', 'sudah ada pesan yang lebih baru untuk pendaftaran ini.'],
    ['missing', 'recipient_missing', 'nomor tujuannya sudah tidak ada.'],
    ['none', 'not_failed', 'pesan itu tidak gagal. Muat ulang untuk melihat statusnya.'],
    ['accepted', 'not_failed', 'pesan itu tidak gagal. Muat ulang untuk melihat statusnya.'],
    ['both', 'not_failed', 'pesan itu tidak gagal. Muat ulang untuk melihat statusnya.'],
]);

it('D-901: klik kedua ditolak karena sudah ada pesan baru', function () {
    Queue::fake();
    $link = wqrLink($this->scenario);
    $url = route('admin.whatsapp.queue.resend', $link->request_id);
    $this->actingAs($this->actor)->post($url)->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'success');
    $this->post($url)->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena sudah ada pesan yang lebih baru untuk pendaftaran ini.']);
    expect(Activity::query()->latest('id')->firstOrFail()->properties->get('error_code'))->toBe('superseded');
    $this->assertDatabaseCount('appointment_whatsapp_messages', 2);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
});

it('D-901: kegagalan penyusun membatalkan kaitan, audit dan job', function () {
    Queue::fake();
    $link = wqrLink($this->scenario);
    $this->withoutExceptionHandling();
    $this->mock(Composer::class)->shouldReceive('compose')->andThrow(new RuntimeException('Penyusunan gagal'));
    expect(fn () => $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id)))->toThrow(RuntimeException::class, 'Penyusunan gagal');
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
    $this->assertDatabaseCount('activity_log', 0);
    Queue::assertNothingPushed();
});

it('D-902: tolak akses tanpa efek samping', function (string $role) {
    Queue::fake();
    Http::fake();
    $link = $this->scenario->link();
    $id = $link->request_id;
    if ($role === 'otp') {
        $id = WhatsappDeliveryAttempt::factory()->create(['kind' => 'otp'])->request_id;
    }
    if ($role === 'unknown') {
        $id = (string) Str::uuid();
    }
    if ($role === 'invalid') {
        $id = 'bukan-uuid';
    }
    if ($role === 'foreign') {
        $this->actingAs(User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create(['name' => 'Cabang Solok']))->create());
    } elseif (in_array($role, ['doctor', 'assistant', 'patient', 'admin'], true)) {
        $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => 'active', 'configured_at' => now()]);
        }
        $this->actingAs($user);
    } elseif ($role !== 'guest') {
        $this->actingAs($this->actor);
    }
    $response = $this->post(route('admin.whatsapp.queue.resend', $id));
    if ($role === 'guest') {
        $response->assertRedirect(route('login'));
    } elseif (in_array($role, ['doctor', 'assistant', 'patient', 'admin'], true)) {
        $response->assertForbidden();
    } else {
        $response->assertNotFound();
    }
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
})->with(['guest', 'doctor', 'assistant', 'patient', 'admin', 'foreign', 'unknown', 'invalid', 'otp']);
