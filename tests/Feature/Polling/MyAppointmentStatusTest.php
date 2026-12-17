<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 08:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->session = AppointmentSession::factory()->create(['queue_version' => 7]);
    $this->appointment = Appointment::factory()->registered()->for($this->session, 'session')->for($this->patient)->create(['queue_number' => 2]);
    $this->statusUrl = '/polling/my-appointments/'.$this->appointment->id;
});

it('QUEUE-03/09, D-155: pemilik menerima ringkasan dan status sendiri atau keluarga tanpa identitas pasien lain', function () {
    $serving = Appointment::factory()->registered()->for($this->session, 'session')
        ->for(Patient::factory()->state(['name' => 'Pasien lain rahasia', 'phone' => '6281234567800', 'nik' => '3201010101019999']))
        ->create(['status' => AppointmentStatus::InService, 'queue_number' => 8]);
    $this->session->update(['current_appointment_id' => $serving->id]);
    $child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'relationship_to_account' => 'child']);
    $family = Appointment::factory()->pendingApproval()->for($this->session, 'session')->for($child)->create();
    foreach ([[$this->appointment, 'registered', 'Terdaftar', 2], [$family, 'pending_approval', 'Menunggu Persetujuan', null]] as [$appointment, $status, $label, $number]) {
        $this->actingAs($this->owner)->getJson('/polling/my-appointments/'.$appointment->id)->assertOk()->assertExactJson([
            'session_id' => $this->session->id, 'queue_version' => 7, 'capacity' => 5, 'remaining_capacity' => 2,
            'current_queue_number' => 8, 'server_time' => '2036-11-11T08:00:00.000000Z', 'delay_minutes' => null,
            'status' => $status, 'status_label' => $label, 'queue_number' => $number,
        ])->assertDontSee('Pasien lain rahasia')->assertDontSee('6281234567800')->assertDontSee('3201010101019999')
            ->assertDontSee($serving->reference_number);
    }
    expect(route('polling.my-appointments.show', $this->appointment, false))->toBe($this->statusUrl);
});

it('D-138/155: semua status tetap terbaca dan label berasal dari enum termasuk selesai batal ditolak', function () {
    foreach (AppointmentStatus::cases() as $status) {
        $this->appointment->update(['status' => $status]);
        $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk()->assertJsonPath('status', $status->value)
            ->assertJsonPath('status_label', $status->label())->assertJsonPath('current_queue_number', null);
    }
});

it('D-138/155, TC-36: akun lain offline dan ID hilang mendapat 404 sebelum evaluasi Terlambat', function () {
    $this->session->doctor()->update(['late_after_minutes' => 0]);
    $this->session->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $this->appointment->update(['approved_at' => now()->subHour()]);
    $other = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($other)->getJson($this->statusUrl)->assertNotFound();
    $this->patient->update(['account_user_id' => null]);
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertNotFound();
    $this->getJson('/polling/my-appointments/'.($this->appointment->id + 1000))->assertNotFound();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), D-155: pemindahan pasien segera menutup akses akun asal dan membuka akun baru', function () {
    $newOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk();
    $this->patient->update(['account_user_id' => $newOwner->id]);
    $this->getJson($this->statusUrl)->assertNotFound();
    $this->actingAs($newOwner)->getJson($this->statusUrl)->assertOk();
});

it('D-138/155: tanpa role patient atau izin book-own mendapat 403', function () {
    $withoutRole = User::factory()->withCurrentConsent()->create();
    $withoutRole->givePermissionTo('appointments.book-own');
    $this->actingAs($withoutRole)->getJson($this->statusUrl)->assertForbidden();
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $this->actingAs($this->owner->fresh())->getJson($this->statusUrl)->assertForbidden();
});

it('D-62/64/155: tamu harus masuk dan gerbang password serta consent tetap berlaku', function () {
    $this->get($this->statusUrl)->assertRedirect(route('login'));
    $this->getJson($this->statusUrl)->assertUnauthorized();
    $this->owner->update(['must_change_password' => true]);
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertRedirect(route('temporary-password.edit'));
    $this->owner->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->owner->id)->delete();
    $this->getJson($this->statusUrl)->assertRedirect(route('consent.edit'));
});

it('D-150/155: status dan versi dibaca ulang setelah evaluasi Terlambat pada sesi sendiri', function () {
    $this->session->doctor()->update(['late_after_minutes' => 5]);
    $this->session->update(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20)]);
    $this->appointment->update(['approved_at' => now()->subMinutes(10)]);
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk()->assertJsonPath('status', 'late')
        ->assertJsonPath('status_label', 'Terlambat')->assertJsonPath('queue_version', 8)->assertJsonPath('queue_number', 2);
    $this->getJson($this->statusUrl)->assertOk()->assertJsonPath('queue_version', 8);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Late);
    $this->assertDatabaseCount('appointment_events', 1);
});

it('DL-33, D-155: status saya membatasi 120 request per menit per akun', function () {
    $this->actingAs($this->owner);
    for ($attempt = 0; $attempt < 120; $attempt++) {
        $this->getJson($this->statusUrl)->assertOk();
    }
    $this->getJson($this->statusUrl)->assertTooManyRequests()->assertHeader('Retry-After', '60');
    $this->travel(60)->seconds();
    $this->getJson($this->statusUrl)->assertOk();
});

it('D-155: bucket user sama lintas endpoint sesi IP dan sesi login tetapi akun berbeda terpisah', function () {
    config(['clinic.polling_requests_per_minute' => 2]);
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk();
    $this->getJson('/polling/sessions/'.$this->session->id.'/summary')->assertOk();
    $this->getJson($this->statusUrl)->assertTooManyRequests();
    session()->regenerate();
    $otherSession = AppointmentSession::factory()->create();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])
        ->withCookie(config('session.cookie'), session()->getId())
        ->getJson('/polling/sessions/'.$otherSession->id.'/summary')->assertTooManyRequests();
    $other = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $otherPatient = Patient::query()->where('account_user_id', $other->id)->sole();
    $appointment = Appointment::factory()->for($otherPatient)->create();
    $this->actingAs($other)->getJson('/polling/my-appointments/'.$appointment->id)->assertOk();
});

/*
| Jadwal mundur pada status pendaftaran pasien (domains/05-queue/spec.md §Jadwal mundur di antrean; domains/05-queue/backend.md §5;
| domains/04-booking/backend.md §5): hanya angka menit, sama dengan ringkasan publik; query tidak bertambah tanpa tanda aktif.
*/
function markStatusDelay(AppointmentSession $session): void
{
    $session->forceFill([
        'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHours(2),
        'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::Other, 'delay_note' => 'Catatan internal rahasia',
        'delay_set_by_user_id' => User::factory()->create(['name' => 'Rina Pemasang'])->id, 'delay_set_at' => now()->subMinutes(5),
    ])->save();
}

it('domains/05-queue/backend.md §5: status pasien membawa menit jadwal mundur aktif tanpa alasan, catatan, pelaku, atau pasien lain', function () {
    markStatusDelay($this->session);
    Appointment::factory()->registered()->for($this->session, 'session')->for(Patient::factory()->state(['name' => 'Pasien lain rahasia']))->create(['queue_number' => 3]);

    $response = $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk()->assertJsonPath('delay_minutes', 40);

    foreach (['Lainnya', 'other', 'Catatan internal rahasia', 'Rina Pemasang', 'Pasien lain rahasia'] as $hidden) {
        expect($response->getContent())->not->toContain($hidden);
    }
});

it('D-707: status pasien membawa null saat tanda tidak aktif', function () {
    markStatusDelay($this->session);
    $this->appointment->update(['status' => AppointmentStatus::Completed]);

    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk()->assertJsonPath('delay_minutes', null);
});

it('domains/05-queue/backend.md §5: jumlah query status pasien sama tanpa tanda aktif dan paling banyak satu query cabang dengan tanda aktif', function () {
    $this->session->update(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHours(2)]);
    $measure = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson($this->statusUrl)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $this->actingAs($this->owner)->getJson($this->statusUrl)->assertOk();

    expect($measure())->toBe(11);
    markStatusDelay($this->session);
    expect($measure())->toBe(12);
});
