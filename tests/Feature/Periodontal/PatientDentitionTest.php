<?php

use App\Actions\Periodontal\SetPatientDentition;
use App\Enums\Dentition;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\Patient;
use App\Models\PatientDentitionPreference;
use App\Models\User;
use App\Models\Visit;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->practice = DoctorBranch::factory()->for($this->owner->doctor()->sole())->create();
    $this->practice->branch()->update(['timezone' => 'Asia/Jakarta']);
    $this->session = AppointmentSession::factory()->for($this->practice->doctor)->for($this->practice->branch)->create();
    $this->patient = Patient::factory()->create();
    $this->visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session')->for($this->patient))
        ->create(['started_at' => '2036-06-14 18:00:00']);
    $this->withoutVite();
});

it('D-253: Action mencatat satu preferensi pasien dan menyimpan baris yang sama ketika kembali otomatis', function () {
    $action = app(SetPatientDentition::class);
    $action->handle($this->visit, Dentition::Primary, $this->owner);
    $row = PatientDentitionPreference::query()->whereBelongsTo($this->patient)->sole();
    expect($row->dentition)->toBe(Dentition::Primary);

    $action->handle($this->visit, Dentition::Mixed, $this->owner);
    expect($row->refresh()->dentition)->toBe(Dentition::Mixed);
    $action->handle($this->visit, null, $this->owner);

    expect($row->refresh()->dentition)->toBeNull()
        ->and($row->set_by_user_id)->toBe($this->owner->id);
    $this->assertDatabaseCount('patient_dentition_preferences', 1);
    expect(Activity::query()->where('description', 'update_patient_dentition')->orderBy('id')->get()
        ->map(fn (Activity $activity): array => [$activity->properties->get('old'), $activity->properties->get('new')])->all())
        ->toBe([[null, 'primary'], ['primary', 'mixed'], ['mixed', null]]);
});

it('D-253: jenis gigi otomatis memakai umur kalender saat kunjungan di zona cabang', function (?string $birth, ?int $age, ?string $suggestion) {
    $this->patient->update(['birth_date' => $birth]);

    $props = $this->actingAs($this->owner)->get(route('staff.visits.show', $this->visit))
        ->assertOk()->inertiaProps('odontogram_dentition');

    expect($props)->toBe([
        'preference' => null, 'suggested' => $suggestion, 'age_years' => $age, 'can' => ['update' => true],
    ]);
    $this->assertDatabaseCount('patient_dentition_preferences', 0);
})->with([
    'sehari sebelum 6' => ['2030-06-16', 5, 'primary'],
    'tepat 6' => ['2030-06-15', 6, 'mixed'],
    'sehari sebelum 13' => ['2023-06-16', 12, 'mixed'],
    'tepat 13' => ['2023-06-15', 13, 'permanent'],
    'tanpa tanggal lahir' => [null, null, null],
]);

it('D-253: preferensi dari endpoint berlaku juga pada kunjungan berikutnya untuk pasien yang sama', function () {
    $nextSession = AppointmentSession::factory()->for($this->practice->doctor)->for($this->practice->branch)->create([
        'starts_at' => '2036-06-15 18:00:00',
        'ends_at' => '2036-06-15 18:30:00',
    ]);
    $next = Visit::factory()->for(Appointment::factory()->for($nextSession, 'session')->for($this->patient))
        ->create(['started_at' => $nextSession->starts_at]);

    $url = '/staff/visits/'.$this->visit->id.'/dentition';
    $this->actingAs($this->owner)->putJson($url, ['dentition' => 'mixed'])->assertRedirect();
    $props = $this->get(route('staff.visits.show', $next))->assertOk()->inertiaProps('odontogram_dentition');
    expect($props['preference'])->toBe('mixed');

    $this->putJson($url, ['dentition' => null])->assertRedirect();
    $props = $this->get(route('staff.visits.show', $next))->assertOk()->inertiaProps('odontogram_dentition');
    expect($props['preference'])->toBeNull();
    $this->assertDatabaseCount('patient_dentition_preferences', 1);
});

it('D-253: simpan jenis gigi menolak nilai asing dan key yang hilang', function (array $payload) {
    $this->actingAs($this->owner)->putJson('/staff/visits/'.$this->visit->id.'/dentition', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('dentition');
    $this->assertDatabaseCount('patient_dentition_preferences', 0);
})->with(['nilai asing' => [['dentition' => 'adult']], 'key hilang' => [[]]]);

it('D-253: asisten dapat menyimpan jenis gigi hanya dengan delegasi odontogram aktif', function () {
    $assistant = User::factory()->assistantOf($this->practice->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $url = '/staff/visits/'.$this->visit->id.'/dentition';
    $this->actingAs($assistant)->putJson($url, ['dentition' => 'mixed'])->assertForbidden();
    $this->assertDatabaseCount('patient_dentition_preferences', 0);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id,
        'branch_id' => $this->visit->branch_id,
        'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['odontogram'],
        'valid_until' => now()->addDay(),
    ]);

    $this->putJson($url, ['dentition' => 'mixed'])->assertRedirect();
    $this->assertDatabaseHas('patient_dentition_preferences', ['patient_id' => $this->patient->id, 'set_by_user_id' => $assistant->id, 'dentition' => 'mixed']);
});
