<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 08:00:00', 'UTC'));
    $this->session = AppointmentSession::factory()->create(['queue_version' => 7]);
    $this->summaryUrl = '/polling/sessions/'.$this->session->id.'/summary';
});

it('LIVE-02, QUEUE-03, D-155: tamu menerima JSON datar persis whitelist dan nomor pointer tanpa identitas pasien', function () {
    $patient = Patient::factory()->create(['name' => 'Identitas pasien rahasia', 'phone' => '6281234567800', 'nik' => '3201010101019999']);
    $serving = Appointment::factory()->registered()->for($this->session, 'session')->for($patient)->create([
        'status' => AppointmentStatus::InService, 'queue_number' => 8,
    ]);
    $this->session->update(['current_appointment_id' => $serving->id]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $response = $this->getJson($this->summaryUrl)->assertOk()->assertExactJson([
        'session_id' => $this->session->id, 'queue_version' => 7, 'capacity' => 5,
        'remaining_capacity' => 4, 'current_queue_number' => 8, 'server_time' => '2036-11-11T08:00:00.000000Z', 'delay_minutes' => null,
    ])->assertDontSee($patient->name)->assertDontSee($patient->phone)->assertDontSee($patient->nik)
        ->assertDontSee($patient->medical_record_number)->assertDontSee($serving->reference_number);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn (string $query): bool => str_contains($query, 'from `patients`')))->toHaveCount(0);
    expect($queries->contains(fn (string $query): bool => str_contains($query, 'count(*)') && str_contains($query, 'from `appointments`')))->toBeTrue();
    expect($response->json('current_queue_number'))->toBeInt();
    expect(route('polling.sessions.summary', $this->session, false))->toBe($this->summaryUrl);
    $this->assertGuest();
});

// D-639: Tidak Hadir melepas kuota, sehingga sisanya 4 dan 0.
it('D-97/105/155, D-639: sisa kuota memakai enam status pemakai kuota tanpa Tidak Hadir dan tanpa clamp', function () {
    foreach (AppointmentStatus::cases() as $status) {
        Appointment::factory()->for($this->session, 'session')->create(['status' => $status]);
    }
    $this->session->update(['capacity' => 10]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('remaining_capacity', 4);
    $this->session->update(['capacity' => 6]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('remaining_capacity', 0);
});

it('QUEUE-03, D-155: nomor dilayani null tanpa pointer atau saat pointer bukan in_service di sesi yang sama', function () {
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('current_queue_number', null);
    $completed = Appointment::factory()->registered()->for($this->session, 'session')->create(['status' => AppointmentStatus::Completed]);
    $this->session->update(['current_appointment_id' => $completed->id]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('current_queue_number', null);
    $foreign = Appointment::factory()->registered()->create(['status' => AppointmentStatus::InService]);
    $this->session->update(['current_appointment_id' => $foreign->id]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('current_queue_number', null);
});

it('DL-43, D-155: ringkasan tersedia dengan tujuh field untuk sesi yang sudah Ditutup atau Dibatalkan', function (SessionState $state) {
    $this->session->update(['state' => $state]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonCount(7)->assertJsonPath('session_id', $this->session->id);
})->with([SessionState::Closed, SessionState::Cancelled]);

it('DL-43, D-155: ringkasan tersedia dengan tujuh field untuk sesi lampau dan sesi di luar horizon pendaftaran', function (int $yearsFromNow) {
    $this->session->update(['starts_at' => now()->addYears($yearsFromNow), 'ends_at' => now()->addYears($yearsFromNow)->addHour()]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonCount(7)->assertJsonPath('session_id', $this->session->id);
})->with([-2, 2]);

it('DL-43, D-155: ringkasan tersedia dengan tujuh field saat dokter atau cabang sesi nonaktif', function (string $relation) {
    $this->session->{$relation}()->update(['is_active' => false]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonCount(7)->assertJsonPath('session_id', $this->session->id);
})->with(['doctor', 'branch']);

it('DL-43, D-155: id sesi yang tidak ada tetap 404', function () {
    $this->getJson('/polling/sessions/'.($this->session->id + 1000).'/summary')->assertNotFound();
});

// D-452: ringkasan sesi publik hanya membaca; tamu tidak menandai Terlambat dan tidak menaikkan versi.
it('D-150/155, D-452: ringkasan publik hanya membaca dan tidak menandai Terlambat atau menaikkan versi', function () {
    $this->session->doctor()->update(['late_after_minutes' => 5]);
    $this->session->update(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20)]);
    $appointment = Appointment::factory()->registered()->for($this->session, 'session')->create(['approved_at' => now()->subMinutes(10)]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('queue_version', 7)->assertJsonPath('remaining_capacity', 4);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('queue_version', 7);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    expect($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($queries->contains(fn (string $query): bool => str_contains($query, 'for update')))->toBeFalse();
});

it('DL-33, D-155: summary membatasi 120 request per menit per IP dan pulih tepat detik ke-60', function () {
    expect(config('clinic.polling_requests_per_minute'))->toBe(120);
    for ($attempt = 0; $attempt < 120; $attempt++) {
        $this->getJson($this->summaryUrl)->assertOk();
    }
    $this->getJson($this->summaryUrl)->assertTooManyRequests()->assertHeader('Retry-After', '60');
    $this->travel(59)->seconds();
    $this->getJson($this->summaryUrl)->assertTooManyRequests()->assertHeader('Retry-After', '1');
    $this->travel(1)->seconds();
    $this->getJson($this->summaryUrl)->assertOk();
});

it('D-155: limiter memakai config dengan IP berbeda terpisah dan akun login tidak memakai bucket tamu', function () {
    config(['clinic.polling_requests_per_minute' => 2]);
    $otherSession = AppointmentSession::factory()->create();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
    $this->getJson($this->summaryUrl)->assertOk();
    $this->getJson('/polling/sessions/'.$otherSession->id.'/summary')->assertOk();
    $this->getJson($this->summaryUrl)->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->getJson($this->summaryUrl)->assertOk();
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->actingAs($owner)->getJson($this->summaryUrl)->assertOk();
});

it('D-62/64/155: gerbang web tetap mengunci summary bagi akun login', function () {
    $temporary = User::factory()->temporaryAccount()->withCurrentConsent()->create();
    $this->actingAs($temporary)->getJson($this->summaryUrl)->assertRedirect(route('temporary-password.edit'));
    $noConsent = User::factory()->create();
    $this->actingAs($noConsent)->getJson($this->summaryUrl)->assertRedirect(route('consent.edit'));
    $doctor = Doctor::factory()->create();
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $doctor->id]);
    $this->actingAs($assistant)->getJson($this->summaryUrl)->assertRedirect(route('staff.onboarding.show', $assignment));
});

/*
| Jadwal mundur pada ringkasan publik (domains/05-queue/spec.md §Jadwal mundur di antrean; domains/05-queue/backend.md §5; 04-security-privacy.md
| §Polling): hanya angka menit; alasan, catatan, pelaku, dan identitas pasien tidak keluar; tetap hanya membaca; query tidak bertambah tanpa tanda aktif.
*/
function markSummaryDelay(AppointmentSession $session, ?User $actor = null): void
{
    $actor ??= User::factory()->create(['name' => 'Rina Pemasang']);
    $session->forceFill([
        'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHours(2),
        'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::Other, 'delay_note' => 'Catatan internal rahasia',
        'delay_set_by_user_id' => $actor->id, 'delay_set_at' => now()->subMinutes(5),
    ])->save();
}

it('domains/05-queue/backend.md §5: jadwal mundur aktif tampil hanya sebagai menit tanpa alasan, catatan, pelaku, atau pasien lain', function () {
    markSummaryDelay($this->session);
    Appointment::factory()->registered()->for($this->session, 'session')->for(Patient::factory()->state(['name' => 'Pasien lain rahasia']))->create();

    $response = $this->getJson($this->summaryUrl)->assertOk()->assertJsonCount(7)->assertJsonPath('delay_minutes', 40);

    foreach (['Lainnya', 'other', 'Catatan internal rahasia', 'Rina Pemasang', 'Pasien lain rahasia'] as $hidden) {
        expect($response->getContent())->not->toContain($hidden);
    }
});

it('D-707: ringkasan membawa null saat tanda tidak aktif (tanpa pasien belum dilayani, sesi Dibatalkan, atau hari sesi sudah lewat)', function () {
    markSummaryDelay($this->session);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('delay_minutes', null);

    $appointment = Appointment::factory()->registered()->for($this->session, 'session')->create();
    $this->session->update(['state' => SessionState::Cancelled]);
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('delay_minutes', null);

    $this->session->update(['state' => SessionState::Open]);
    $this->travel(2)->days();
    $this->getJson($this->summaryUrl)->assertOk()->assertJsonPath('delay_minutes', null);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('domains/05-queue/backend.md §5: jumlah query ringkasan sama tanpa tanda aktif, paling banyak satu query cabang dengan tanda aktif, tanpa mengunci', function () {
    $this->session->update(['starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHours(2)]);
    Appointment::factory()->registered()->for($this->session, 'session')->create();
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson($this->summaryUrl)->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return [$queries->count(), $queries->contains(fn (string $query): bool => str_contains($query, 'for update') || str_contains($query, 'lock in share mode'))];
    };
    $this->getJson($this->summaryUrl)->assertOk();

    expect($measure())->toBe([2, false]);
    markSummaryDelay($this->session);
    expect($measure())->toBe([3, false]);
    Appointment::query()->update(['status' => AppointmentStatus::Completed]);
    expect($measure())->toBe([2, false]);
});
