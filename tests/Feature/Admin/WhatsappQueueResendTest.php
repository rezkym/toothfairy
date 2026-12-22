<?php

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappMessage as Composer;
use App\Support\WhatsappSendChoice;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\ResendDelay;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 02:10:00 UTC'));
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

describe('Kirim ulang jadwal mundur', function () {
    beforeEach(function () {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-28 02:30 UTC'));
        $s = $this->scenario;
        $s->branch->update(['timezone' => 'Asia/Jakarta', 'contact_phone' => '0751 123456']);
        $s->session->update(['starts_at' => '2026-12-28 02:00', 'ends_at' => '2026-12-28 05:00']);
        $this->history = ResendDelay::save($s, $this->admin);
        $this->failed = fn (string $type = 'session_delayed') => ResendDelay::failed($s, $this->history, $type);
        $this->resend = fn (Link $link) => $this->actingAs($this->admin)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'));
    });

    it('menyusun ulang sesudah commit dengan menit asal dan status terbaru', function (string $case) {
        $s = $this->scenario;
        $link = ($this->failed)();
        match ($case) {
            'waiting' => app(CheckInAppointment::class)->handle($s->appointment, $this->admin),
            'late' => $s->appointment->update(['status' => 'late']),
            'reason' => ResendDelay::save($s, $this->admin, 40, SessionDelayReason::Other),
            'last' => $this->travelTo(Carbon::parse('2026-12-28 16:59:59 UTC')),
            'registered' => null,
        };
        DB::beginTransaction();
        ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'success', 'message' => 'Pesan WhatsApp untuk Budi Santoso disusun ulang dan dimasukkan ke antrean.']);
        Queue::assertNothingPushed();
        DB::commit();
        $new = Link::whereKeyNot($link->id)->sole();
        expect($new->type->value)->toBe('session_delayed')->and($new->recipient_role->value)->toBe('patient')->and($new->delay_minutes)->toBe(40)
            ->and($new->session_delay_history_id)->toBe($this->history)->and($new->requested_by_user_id)->toBe($this->admin->id)
            ->and($new->appointment_status->value)->toBe(in_array($case, ['waiting', 'late'], true) ? $case : 'registered');
        Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
        $message = Queue::pushed(SendAppointmentWhatsapp::class)->sole()->message;
        expect($message)->toBe('['.config('app.name')."]\nPendaftaran atas nama Budi Santoso\nJADWAL MUNDUR\nSenin, 28 Desember 2026\npukul 09.00–12.00, drg. Sari, Cabang Padang.\nPelayanan diperkirakan mundur sekitar 40 menit.\nTerima kasih atas kesabaran Anda.\n\nLihat rinciannya di website klinik\natau hubungi 0751 123456.");
        expect($message)->not->toContain('Dokter terlambat datang');
        expect($message)->not->toContain('Catatan pribadi');
        expect(Activity::where('log_name', 'whatsapp')->sole()->properties['result'])->toBe('success');
    })->with(['waiting', 'registered', 'late', 'reason', 'last']);

    it('menolak perubahan pendaftaran sebelum memeriksa tanda', function (string $case) {
        $s = $this->scenario;
        $link = ($this->failed)();
        if ($case === 'race' || $case === 'session') {
            $other = AppointmentSession::factory()->create();
            $move = fn () => DB::table('appointments')->where('id', $s->appointment->id)->update(['appointment_session_id' => $other->id]);
            if ($case === 'race') {
                Event::listen(TransactionBeginning::class, function () use ($move) {
                    static $once = false;
                    if (! $once) {
                        $once = true;
                        $move();
                    }
                });
            } else {
                $move();
            }
        } elseif (in_array($case, ['starts_at', 'ends_at'], true)) {
            $s->session->update([$case => $s->session->$case->copy()->addMinute()]);
        } else {
            $s->appointment->update(['status' => $case]);
        }
        ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'warning');
        expect(Activity::where('log_name', 'whatsapp')->sole()->properties->all())->toMatchArray(['result' => 'rejected', 'error_code' => 'appointment_changed']);
        expect(Link::count())->toBe(1);
        Queue::assertNothingPushed();
    })->with(['completed', 'in_service', 'no_show', 'cancelled', 'starts_at', 'ends_at', 'session', 'race']);

    it('menolak tanda yang tidak berlaku', function (string $case) {
        $s = $this->scenario;
        $link = ($this->failed)();
        if ($case === 'restore' || $case === 'reset') {
            $ani = TriggerData::ani($s, AppointmentStatus::Waiting);
            app(MarkAppointmentNoShow::class)->handle($s->appointment, $this->admin, new WhatsappSendChoice(false, null));
            app(StartAppointmentService::class)->handle($ani, $this->admin);
            app(CompleteAppointment::class)->handle($ani, $this->admin);
            expect($s->session->fresh()->delay_minutes)->toBeNull();
            app(RestoreAppointmentToQueue::class)->handle($s->appointment, $this->admin);
            if ($case === 'reset') {
                ResendDelay::save($s, $this->admin);
            }
        } elseif ($case === 'midnight') {
            $s->branch->update(['timezone' => 'Asia/Jayapura']);
            $this->travelTo(Carbon::parse('2026-12-28 15:00:00 UTC'));
        } elseif ($case === 'remove') {
            app(RemoveSessionDelay::class)->handle($s->session, $this->admin);
        } else {
            ResendDelay::save($s, $this->admin, 60);
        }
        ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena jadwal mundurnya sudah diubah atau tidak aktif lagi.']);
        expect(Activity::where('log_name', 'whatsapp')->sole()->properties->all())->toMatchArray(['result' => 'rejected', 'error_code' => 'delay_changed']);
        expect(Link::count())->toBe(1);
        Queue::assertNothingPushed();
    })->with(['restore', 'reset', 'midnight', 'remove', 'change']);

    it('memisahkan dua kelompok dalam kedua urutan kirim ulang', function (string $first, bool $reverse) {
        $second = $first === 'approved' ? 'session_delayed' : 'approved';
        $links = [($this->failed)($first), ($this->failed)($second)];
        foreach ($reverse ? array_reverse($links) : $links as $link) {
            ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'success');
        }
        Queue::assertPushed(SendAppointmentWhatsapp::class, 2);
    })->with(['approved', 'session_delayed'])->with([true, false]);

    it('menolak kaitan yang digantikan dalam kelompok sendiri', function (string $case) {
        $link = ($this->failed)($case === 'old' ? 'approved' : 'session_delayed');
        if ($case === 'old') {
            ($this->failed)('no_show');
        } elseif ($case === 'click') {
            ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'success');
        } else {
            ResendDelay::failed($this->scenario, ResendDelay::save($this->scenario, $this->admin, 60), 'session_delayed', 60);
        }
        ($this->resend)($link)->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'warning');
        expect(Activity::where('log_name', 'whatsapp')->latest('id')->firstOrFail()->properties['error_code'])->toBe('superseded');
        expect(Link::count())->toBe(2);
        Queue::assertPushed(SendAppointmentWhatsapp::class, $case === 'click' ? 1 : 0);
    })->with(['old', 'click', 'new']);
});

function wqrFailedLink(WhatsappScenario $s, string $type, string $status): Link
{
    $s->appointment->update(['status' => $status]);
    $link = $s->link(['type' => $type, 'recipient_role' => 'patient', 'sender' => 'main', 'reason' => 'Dokter berhalangan']);
    WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => null, 'kind' => 'notification', 'request_id' => $link->request_id, 'attempt_number' => 3, 'delivery_state' => 'failed']);

    return $link;
}

it('D-970: DISETUJUI dan DIPINDAHKAN yang kemudian Terlambat (belum check-in) tetap boleh dikirim ulang', function (string $type) {
    Queue::fake();
    $s = $this->scenario;
    $link = wqrFailedLink($s, $type, 'registered');
    $s->appointment->update(['status' => 'late']);

    $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'))
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'success', 'message' => 'Pesan WhatsApp untuk Budi Santoso disusun ulang dan dimasukkan ke antrean.']);

    $new = Link::query()->whereKeyNot($link->id)->sole();
    expect($new->type->value)->toBe($type)->and($new->appointment_status->value)->toBe('late');
    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
    wqrAudit($this->actor, $link, 'success', null);
})->with(['approved', 'rescheduled']);

it('D-966: DISETUJUI dan DIPINDAHKAN ditolak setelah sesinya selesai (tepat saat selesai); satu detik sebelumnya masih boleh', function (string $type, string $clock, bool $allowed) {
    Queue::fake();
    $s = $this->scenario;
    $link = wqrFailedLink($s, $type, 'registered');
    $this->travelTo(Carbon::parse($clock, 'UTC'));

    $response = $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'));

    if ($allowed) {
        $response->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'success');
        Queue::assertPushed(SendAppointmentWhatsapp::class, 1);

        return;
    }
    $response->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena sesinya sudah lewat.']);
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
    Queue::assertNothingPushed();
    wqrAudit($this->actor, $link, 'rejected', 'session_passed');
})->with(['approved', 'rescheduled'])->with([
    'satu detik sebelum selesai' => ['2036-11-10 02:29:59', true],
    'tepat selesai' => ['2036-11-10 02:30:00', false],
]);

it('D-965: lima jenis hasil dengan jam sesi digeser ditolak appointment_changed oleh Kirim ulang (teks disusun ulang dari jam sekarang)', function (string $type, string $status) {
    Queue::fake();
    $s = $this->scenario;
    $link = wqrFailedLink($s, $type, $status);
    $s->session->update(['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 03:30:00']);

    $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'))
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena pendaftarannya sudah berubah sejak pesan itu dibuat.']);

    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
    Queue::assertNothingPushed();
    wqrAudit($this->actor, $link, 'rejected', 'appointment_changed');
})->with([
    'ditolak' => ['rejected', 'rejected'],
    'dibatalkan petugas' => ['cancelled_by_staff', 'cancelled'],
    'dibatalkan otomatis' => ['cancelled_by_system', 'cancelled'],
    'dibatalkan karena sesi dibatalkan' => ['cancelled_with_session', 'cancelled'],
    'tidak hadir' => ['no_show', 'no_show'],
]);

it('D-965: Tidak Hadir lalu Pulihkan ke Menunggu ditolak appointment_changed oleh Kirim ulang', function () {
    Queue::fake();
    $s = $this->scenario;
    $link = wqrFailedLink($s, 'no_show', 'no_show');
    $s->appointment->update(['status' => 'waiting']);

    $this->actingAs($this->actor)->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect(route('admin.whatsapp.queue'))
        ->assertSessionHas(SessionKey::FLASH_DATA.'.toast.type', 'warning');

    wqrAudit($this->actor, $link, 'rejected', 'appointment_changed');
    Queue::assertNothingPushed();
});
