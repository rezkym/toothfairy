<?php

use App\Actions\MedicalRecords\UpdateMedicalRecordVisibility;
use App\Enums\DelegationStatus;
use App\Enums\MedicalRecordField;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record/visibility';
    $this->body = fn (string $field, bool $visible): array => ['field' => $field, 'is_visible_to_patient' => $visible];
    $this->delegate = fn (array $attributes = []): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => [], 'can_manage_visibility' => true, 'valid_until' => now()->addDay(), ...$attributes,
    ]);
    $this->rows = fn () => MedicalRecordVisibility::query()->where('medical_record_id', $this->record->id)->get();
});

it('MED-08, D-25: dokter kunjungan menandai field terlihat, baris dibuat dengan pengubah, audit langsung, dan toast', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->put($this->url, [
        ...($this->body)('diagnosis', true), 'medical_record_id' => 999999, 'changed_by_user_id' => 999999,
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $row = ($this->rows)()->sole();
    expect($row->field_key)->toBe(MedicalRecordField::Diagnosis)->and($row->is_visible_to_patient)->toBeTrue()
        ->and($row->changed_by_user_id)->toBe($this->owner->id);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('update_medical_record_visibility')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_type)->toBe(MedicalRecord::class)
        ->and($audit->subject_id)->toBe($this->record->id)
        ->and($audit->properties->all())->toEqual(['field' => 'diagnosis', 'old' => false, 'new' => true, 'method' => 'direct']);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Bagian Diagnosis untuk '.$this->visit->patient->name.' sekarang terlihat oleh pasien.',
    ]));
});

it('MED-08, DL-26: menyembunyikan field yang terlihat secara default membuat baris tersembunyi dengan audit old true', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->put($this->url, ($this->body)('summary', false))->assertRedirect('/staff/dashboard');
    expect(($this->rows)()->sole()->is_visible_to_patient)->toBeFalse();
    expect(Activity::query()->sole()->properties->all())->toEqual(['field' => 'summary', 'old' => true, 'new' => false, 'method' => 'direct']);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Bagian Ringkasan pemeriksaan untuk '.$this->visit->patient->name.' disembunyikan dari pasien.',
    ]));
});

it('MED-08, 03-data-model.md §1: mengubah visibilitas berulang memperbarui baris yang sama tanpa menghapus atau menggandakan', function () {
    $this->actingAs($this->owner);
    $this->putJson($this->url, ($this->body)('diagnosis', true))->assertRedirect();
    $first = ($this->rows)()->sole();
    $this->putJson($this->url, ($this->body)('diagnosis', false))->assertRedirect();
    $this->putJson($this->url, ($this->body)('diagnosis', true))->assertRedirect();
    $rows = ($this->rows)();
    expect($rows)->toHaveCount(1)->and($rows->sole()->id)->toBe($first->id)->and($rows->sole()->is_visible_to_patient)->toBeTrue();
    expect(Activity::query()->orderBy('id')->get()->map(fn (Activity $log) => [$log->properties['old'], $log->properties['new']])->all())
        ->toBe([[false, true], [true, false], [false, true]]);
});

it('MED-08, ODONTO-07, D-36: switch odontogram disimpan sebagai baris field_key odontogram, default tersembunyi', function () {
    $this->actingAs($this->owner)->putJson($this->url, ($this->body)('odontogram', true))->assertRedirect();
    $row = ($this->rows)()->sole();
    expect($row->field_key)->toBe(MedicalRecordField::Odontogram)->and($row->is_visible_to_patient)->toBeTrue();
    expect(Activity::query()->sole()->properties->all())->toEqual(['field' => 'odontogram', 'old' => false, 'new' => true, 'method' => 'direct']);
});

it('MED-08, D-25: nilai yang sudah sama dengan default atau override sukses tanpa baris baru, tulis, atau audit', function () {
    $this->actingAs($this->owner)->putJson($this->url, ($this->body)('diagnosis', false))->assertRedirect();
    $this->putJson($this->url, ($this->body)('summary', true))->assertRedirect();
    expect(($this->rows)())->toHaveCount(0);
    $this->assertDatabaseCount('activity_log', 0);
    $override = MedicalRecordVisibility::factory()->create(['medical_record_id' => $this->record->id, 'field_key' => 'findings', 'is_visible_to_patient' => true]);
    $before = $override->refresh()->getRawOriginal();
    $this->putJson($this->url, ($this->body)('findings', true))->assertRedirect();
    expect($override->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, D-25: baris visibilitas record lain tidak tersentuh', function () {
    $other = MedicalRecordVisibility::factory()->create(['field_key' => 'diagnosis', 'is_visible_to_patient' => false]);
    $this->actingAs($this->owner)->putJson($this->url, ($this->body)('diagnosis', true))->assertRedirect();
    expect($other->refresh()->is_visible_to_patient)->toBeFalse();
    $this->assertDatabaseCount('medical_record_visibilities', 2);
});

it('MED-09, D-25: internal_note ditolak 422 tanpa baris atau audit, walau dari dokter', function () {
    $this->actingAs($this->owner)->putJson($this->url, ($this->body)('internal_note', true))->assertUnprocessable()
        ->assertJsonValidationErrors(['field' => 'Catatan internal tidak pernah dapat ditampilkan kepada pasien.']);
    $this->putJson($this->url, ($this->body)('internal_note', false))->assertUnprocessable()->assertJsonValidationErrors('field');
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, D-25: validasi field di luar enum, kosong, dan nilai bukan boolean 422 tanpa tulis', function (array $payload, string $key, ?string $message) {
    $response = $this->actingAs($this->owner)->putJson($this->url, $payload)->assertUnprocessable();
    $message === null ? $response->assertJsonValidationErrors($key) : $response->assertJsonValidationErrors([$key => $message]);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'field asing' => [['field' => 'bukan_field', 'is_visible_to_patient' => true], 'field', 'Bagian catatan yang dipilih tidak valid.'],
    'field kosong' => [['is_visible_to_patient' => true], 'field', null],
    'nilai kosong' => [['field' => 'diagnosis'], 'is_visible_to_patient', null],
    'nilai bukan boolean' => [['field' => 'diagnosis', 'is_visible_to_patient' => 'mungkin'], 'is_visible_to_patient', null],
]);

it('MED-08, D-181: catatan medis belum ada 422 tanpa membuat record, baris, atau audit', function () {
    $visit = Visit::factory()->create(['patient_id' => $this->visit->patient_id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actingAs($this->owner)->putJson('/staff/visits/'.$visit->id.'/medical-record/visibility', ($this->body)('odontogram', true))
        ->assertUnprocessable()->assertJsonValidationErrors([
            'field' => 'Catatan medis kunjungan ini belum tersedia. Simpan catatan medis terlebih dahulu agar pengaturan tampilan dapat disimpan.',
        ]);
    $this->assertDatabaseCount('medical_records', 1);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, ODONTO-07, D-25: asisten dengan delegasi can_manage_visibility boleh mengatur semua field kecuali internal_note, audit delegasi', function (string $field) {
    $delegation = ($this->delegate)();
    $default = MedicalRecordField::from($field)->isVisibleToPatientByDefault();
    $this->actingAs($this->assistant)->putJson($this->url, ($this->body)($field, ! $default))->assertRedirect();
    $row = ($this->rows)()->sole();
    expect($row->field_key->value)->toBe($field)->and($row->is_visible_to_patient)->toBe(! $default)
        ->and($row->changed_by_user_id)->toBe($this->assistant->id);
    $audit = Activity::query()->sole();
    expect($audit->properties->all())->toEqual([
        'field' => $field, 'old' => $default, 'new' => ! $default, 'method' => 'delegation',
        'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
    ])->and($audit->causer_id)->toBe($this->assistant->id);
})->with(['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram']);

it('MED-08, D-25: asisten dengan delegasi boleh tepat di valid_until, hanya delegasi ber-izin tampilan tercatat di audit', function () {
    $withVisibility = ($this->delegate)(['valid_until' => now()]);
    ($this->delegate)(['can_manage_visibility' => false, 'allowed_fields' => ['diagnosis']]);
    $second = ($this->delegate)(['valid_until' => now()->addHour()]);
    $this->actingAs($this->assistant)->putJson($this->url, ($this->body)('diagnosis', true))->assertRedirect();
    expect(Activity::query()->sole()->properties['delegation_ids'])->toBe([$withVisibility->id, $second->id]);
});

it('MED-08, D-25: asisten dengan delegasi tidak bisa mengatur internal_note', function () {
    ($this->delegate)();
    $this->actingAs($this->assistant)->putJson($this->url, ($this->body)('internal_note', true))->assertUnprocessable();
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, D-25: asisten tanpa izin, delegasi dicabut, lewat valid_until, tanpa izin tampilan, atau dokter/cabang lain ditolak 403 tanpa tulis', function (string $case) {
    match ($case) {
        'tanpa delegasi' => null,
        'hanya izin edit tanpa izin tampilan' => ($this->delegate)(['can_manage_visibility' => false, 'allowed_fields' => ['diagnosis', 'odontogram']]),
        'dicabut' => ($this->delegate)(['status' => DelegationStatus::Revoked, 'revoked_at' => now()]),
        'lewat valid_until' => ($this->delegate)(['valid_until' => now()->subSecond()]),
        'dokter lain' => ($this->delegate)(['doctor_id' => User::factory()->doctor()->create()->doctor()->sole()->id]),
        'cabang lain' => ($this->delegate)(['branch_id' => Branch::factory()->create()->id]),
    };
    $this->actingAs($this->assistant)->putJson($this->url, ($this->body)('diagnosis', true))->assertForbidden();
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tanpa delegasi', 'hanya izin edit tanpa izin tampilan', 'dicabut', 'lewat valid_until', 'dokter lain', 'cabang lain']);

it('MED-08, D-25: asisten di luar scope praktik dengan delegasi dokter lain tetap 403', function () {
    $outside = User::factory()->assistantOf($this->doctor, Branch::factory()->create())->withCurrentConsent()->create();
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $outside->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => [], 'can_manage_visibility' => true, 'valid_until' => now()->addDay(),
    ]);
    $this->actingAs($outside)->putJson($this->url, ($this->body)('diagnosis', true))->assertForbidden();
    $this->assertDatabaseCount('medical_record_visibilities', 0);
});

it('MED-08, D-25, D-165: dokter lain 404, pasien 403, dokter tanpa medical-records.edit 403, tamu ke login; tanpa tulis', function () {
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($other)->putJson($this->url, ($this->body)('diagnosis', true))->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->putJson($this->url, ($this->body)('diagnosis', true))->assertForbidden();
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->owner)->putJson($this->url, ($this->body)('diagnosis', true))->assertForbidden();
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, D-25: tamu diarahkan ke login', function () {
    $this->put($this->url, ($this->body)('diagnosis', true))->assertRedirect('/login');
});

it('MED-08, D-25: audit gagal membatalkan perubahan baris visibilitas', function () {
    Activity::creating(function (): never {
        throw new RuntimeException('audit gagal');
    });
    expect(fn () => app(UpdateMedicalRecordVisibility::class)->handle($this->visit, MedicalRecordField::Diagnosis, true, $this->owner))
        ->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-08, D-25: Action sendiri menolak asisten yang delegasinya dicabut (otorisasi ulang setelah kunci)', function () {
    $delegation = ($this->delegate)();
    $delegation->update(['status' => DelegationStatus::Revoked, 'revoked_at' => now()]);
    expect(fn () => app(UpdateMedicalRecordVisibility::class)->handle($this->visit, MedicalRecordField::Diagnosis, true, $this->assistant))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
});
