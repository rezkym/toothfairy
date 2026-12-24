<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\MedicalRecordField;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->actor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->actor->doctor()->sole();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record';
});

it('TC-27, MED-01/02/03, D-165: dokter membuat catatan versi satu dengan seluruh field termasuk catatan internal dan audit langsung', function () {
    $payload = [
        'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Resep fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif',
    ];
    $visitBefore = $this->visit->refresh()->getRawOriginal();
    $this->actingAs($this->actor)->from('/staff/dashboard')->patch($this->url, [...$payload, 'base_version' => 0])
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors()->assertDontSee('Catatan privat fiktif');
    $record = MedicalRecord::query()->sole();
    expect($record->only(array_keys($payload)))->toBe($payload)
        ->and($record->visit_id)->toBe($this->visit->id)->and($record->version)->toBe(1)
        ->and($record->updated_by_user_id)->toBe($this->actor->id)
        ->and($this->visit->refresh()->getRawOriginal())->toBe($visitBefore);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('save_medical_record')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->actor->id)
        ->and($audit->subject_type)->toBe(MedicalRecord::class)->and($audit->subject_id)->toBe($record->id)
        ->and($audit->created_at->equalTo(now('UTC')))->toBeTrue()
        ->and($audit->properties->all())->toEqual(['old' => null, 'new' => $payload, 'version' => 1, 'method' => 'direct']);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Catatan medis '.$this->visit->patient->name.' berhasil disimpan.',
    ]));
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('MED-02, D-165: simpan pertama boleh tanpa isian atau semua null dan kosong dengan audit aktor', function (string $kind) {
    $fields = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];
    $payload = $kind === 'absen' ? [] : array_fill_keys($fields, $kind === 'null' ? null : '');
    $this->actingAs($this->actor)->patch($this->url, [...$payload, 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $record = MedicalRecord::query()->sole();
    expect($record->only($fields))->toEqual(array_fill_keys($fields, null))
        ->and($record->version)->toBe(1)->and($record->updated_by_user_id)->toBe($this->actor->id)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => null, 'new' => $kind === 'absen' ? [] : array_fill_keys($fields, null), 'version' => 1, 'method' => 'direct',
        ]);
})->with(['absen', 'null', 'kosong']);

it('TC-27, DL-24, D-165: setiap perubahan naik satu versi dan audit hanya field berubah dengan nilai lama terbaru', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Awal', 'summary' => 'Tetap', 'version' => 4]);
    foreach ([['Baru', 5, 'Awal'], ['Terbaru', 6, 'Baru']] as [$diagnosis, $version, $old]) {
        $this->actingAs($this->actor)->patch($this->url, ['diagnosis' => $diagnosis, 'summary' => 'Tetap', 'base_version' => $version - 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        expect($record->refresh()->diagnosis)->toBe($diagnosis)->and($record->version)->toBe($version)
            ->and($record->summary)->toBe('Tetap')->and($record->updated_by_user_id)->toBe($this->actor->id)
            ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
                'old' => ['diagnosis' => $old], 'new' => ['diagnosis' => $diagnosis], 'version' => $version, 'method' => 'direct',
            ]);
    }
    $this->assertDatabaseCount('medical_records', 1);
    $this->assertDatabaseCount('activity_log', 2);
});

it('MED-02, D-165: PATCH mempertahankan field absen dan null atau teks kosong membersihkan field yang dikirim', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['complaint' => 'Keluhan', 'diagnosis' => 'Diagnosis', 'summary' => 'Ringkasan']);
    $this->actingAs($this->actor)->patch($this->url, ['diagnosis' => null, 'summary' => '', 'base_version' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($record->refresh()->complaint)->toBe('Keluhan')->and($record->diagnosis)->toBeNull()
        ->and($record->summary)->toBeNull()->and($record->version)->toBe(2)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Diagnosis', 'summary' => 'Ringkasan'],
            'new' => ['diagnosis' => null, 'summary' => null], 'version' => 2, 'method' => 'direct',
        ]);
});

it('D-165: nilai sama dan body kosong sukses tanpa mengubah versi updater timestamp atau audit', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Tetap', 'updated_by_user_id' => User::factory()]);
    $before = $record->refresh()->getRawOriginal();
    $this->travel(1)->minute();
    foreach ([['diagnosis' => 'Tetap'], []] as $payload) {
        $this->actingAs($this->actor)->patch($this->url, [...$payload, 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
        expect($record->refresh()->getRawOriginal())->toBe($before);
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-02, D-165: setiap field hanya menerima teks atau null dengan label validasi Indonesia', function () {
    $fields = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];
    $payload = array_fill_keys($fields, ['tidak valid']);
    $response = $this->actingAs($this->actor)->patchJson($this->url, $payload)->assertUnprocessable()->assertJsonValidationErrors($fields);
    foreach ($fields as $field) {
        $response->assertJsonPath('errors.'.$field.'.0', MedicalRecordField::from($field)->label().' harus berupa teks.');
    }
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-165: sisipan identitas versi aktor metode odontogram dan kontrol tidak diterapkan melalui HTTP maupun Action', function () {
    $payload = ['diagnosis' => 'Sah', 'version' => 999, 'updated_by_user_id' => 999999, 'visit_id' => 999999,
        'method' => 'delegation', 'odontogram' => [], 'due_on' => '2036-01-01', 'is_visible_to_patient' => true];
    $this->actingAs($this->actor)->patch($this->url, [...$payload, 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $record = app(SaveMedicalRecord::class)->handle($this->visit, [...$payload, 'diagnosis' => 'Kedua'], $this->actor, 1);
    expect($record->version)->toBe(2)->and($record->visit_id)->toBe($this->visit->id)
        ->and($record->updated_by_user_id)->toBe($this->actor->id)
        ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Sah'], 'new' => ['diagnosis' => 'Kedua'], 'version' => 2, 'method' => 'direct',
        ]);
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('follow_ups', 0);
});

it('MED-03, D-165: dokter kunjungan tetap boleh mengedit kunjungan selesai dan praktik atau dokter nonaktif', function () {
    $this->visit->update(['finished_at' => now('UTC')]);
    $this->doctor->update(['is_active' => false]);
    $this->visit->branch()->update(['is_active' => false]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->visit->branch_id, 'is_active' => false]);
    $this->actingAs($this->actor)->patch($this->url, ['diagnosis' => 'Catatan susulan', 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Catatan susulan');
});

it('MED-03, D-165: permission edit tetap wajib untuk dokter pemilik tanpa efek samping', function () {
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $this->actingAs($this->actor)->patchJson($this->url, ['diagnosis' => 'Ditolak'])->assertForbidden();
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-03/04, D-165: asisten superadmin dan admin ditolak walaupun diberi permission edit manual', function (string $role) {
    $actor = $role === 'assistant'
        ? User::factory()->assistantOf($this->doctor, $this->visit->branch)->withCurrentConsent()->create()
        : User::factory()->withCurrentConsent()->create();
    $actor->assignRole($role);
    foreach ([false, true] as $manualPermission) {
        if ($manualPermission) {
            $actor->givePermissionTo('medical-records.edit');
        }
        $this->actingAs($actor)->patchJson($this->url, ['internal_note' => 'Ditolak'])->assertForbidden();
    }
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['assistant', 'superadmin', 'admin']);

it('D-165: tamu password sementara dan consent tetap melewati gerbang global', function (string $gate) {
    if ($gate !== 'guest') {
        $actor = User::factory()->doctor()->create(['must_change_password' => $gate === 'password']);
        $this->actingAs($actor);
    }
    $this->patch($this->url, ['diagnosis' => 'Ditolak'])->assertRedirect(match ($gate) {
        'guest' => route('login'), 'password' => route('temporary-password.edit'), 'consent' => route('consent.edit'),
    });
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['guest', 'password', 'consent']);

it('TC-27, D-165: Action mengunci visit sebelum membaca record dan memakai versi serta nilai DB terbaru', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Model lama', 'version' => 2]);
    $this->visit->setRelation('medicalRecord', $record);
    MedicalRecord::query()->whereKey($record->id)->update(['diagnosis' => 'Nilai DB terbaru', 'version' => 8]);
    DB::enableQueryLog();
    try {
        $updated = app(SaveMedicalRecord::class)->handle($this->visit, ['diagnosis' => 'Tersimpan'], $this->actor, 8);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with(strtolower($query), 'select'))->values();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect(strtolower($queries[0]))->toContain('from `visits`', 'for update');
    $recordQuery = $queries->first(fn (string $query): bool => str_contains($query, 'from `medical_records`'));
    // D-986 (domains/06-clinical-records/data.md §3): simpan langsung membaca catatan tanpa kunci baris; kunci kunjungan yang melindunginya.
    expect(strtolower($recordQuery))->not->toContain('for update')
        ->and($updated->version)->toBe(9)->and($record->refresh()->version)->toBe(9)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Nilai DB terbaru'], 'new' => ['diagnosis' => 'Tersimpan'], 'version' => 9, 'method' => 'direct',
        ]);
});

it('MED-03, D-165: Action memeriksa ulang dokter kunjungan dari DB dan menolak model scope lama', function () {
    $this->visit->load('doctor');
    $other = User::factory()->doctor()->create()->doctor()->sole();
    Visit::query()->whereKey($this->visit->id)->update(['doctor_id' => $other->id]);
    expect(fn () => app(SaveMedicalRecord::class)->handle($this->visit, ['diagnosis' => 'Ditolak'], $this->actor, 0))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('DL-24, D-165: audit gagal membatalkan pembuatan atau perubahan record versi dan updater', function (bool $exists) {
    $record = $exists ? MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Awal', 'version' => 4]) : null;
    $before = $record?->refresh()->getRawOriginal();
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        expect(fn () => app(SaveMedicalRecord::class)->handle($this->visit, ['diagnosis' => 'Batal'], $this->actor, $exists ? 4 : 0))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    expect($record?->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_records', $exists ? 1 : 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['baru' => false, 'lama' => true]);
