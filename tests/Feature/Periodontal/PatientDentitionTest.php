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
use Illuminate\Support\Facades\DB;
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

it('D-601, spec 10 §4.4: riwayat jenis gigi ditulis ke kelompok medical-records (kelompok yang tidak pernah dibersihkan), bukan patients', function () {
    app(SetPatientDentition::class)->handle($this->visit, Dentition::Primary, $this->owner);

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('update_patient_dentition')
        ->and($audit->subject_type)->toBe(Patient::class)->and($audit->subject_id)->toBe($this->patient->id)
        ->and($audit->properties->all())->toEqual(['old' => null, 'new' => 'primary', 'visit_id' => $this->visit->id]);
    $this->assertDatabaseMissing('activity_log', ['log_name' => 'patients']);
});

it('D-601, D-250, D-242: isi riwayat jenis gigi tetap tersembunyi penuh; Admin, dokter, dan asisten tetap tidak melihatnya, Superadmin hanya metadata', function () {
    $branch = $this->practice->branch;
    $admin = User::factory()->adminOf($branch)->withCurrentConsent()->create();
    $assistant = User::factory()->assistantOf($this->practice->doctor, $branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    app(SetPatientDentition::class)->handle($this->visit, Dentition::Mixed, $this->owner);
    $log = Activity::query()->sole();
    $ids = fn (User $viewer): array => collect($this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();

    // Keadaan nyata: subjeknya Pasien, jadi tidak ada baris cabang maupun praktik; tak satu pun dari ketiganya melihat catatan ini.
    expect(DB::table('activity_log_branches')->where('activity_log_id', $log->id)->exists())->toBeFalse()
        ->and(DB::table('activity_log_practices')->where('activity_log_id', $log->id)->exists())->toBeFalse()
        ->and($ids($admin))->toBe([])->and($ids($assistant))->toBe([])->and($ids($this->owner))->toBe([]);
    // Pertahanan lapis kedua: walau ada baris penghubung, Admin dan asisten tidak pernah melihat `medical-*`.
    DB::table('activity_log_branches')->insert(['activity_log_id' => $log->id, 'branch_id' => $branch->id]);
    DB::table('activity_log_practices')->insert(['activity_log_id' => $log->id, 'doctor_id' => $this->practice->doctor_id, 'branch_id' => $branch->id]);
    expect($ids($admin))->toBe([])->and($ids($assistant))->toBe([]);
    $response = $this->actingAs($superadmin)->get('/admin/audit-log')->assertOk();
    expect($response->inertiaProps('logs.data.0.detail'))->toBe(['restricted' => true, 'info' => [], 'before' => null, 'after' => null, 'changed_fields' => null])
        ->and($response->inertiaProps('logs.data.0.log_name'))->toBe('medical-records')
        ->and(json_encode($response->inertiaProps('logs.data')))->not->toContain('mixed')->not->toContain('"old"')->not->toContain('"new"');
    foreach ([$admin, $assistant] as $viewer) {
        $this->actingAs($viewer)->getJson('/admin/audit-log?log_name=medical-records')->assertUnprocessable();
    }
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
