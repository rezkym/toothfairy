<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\AssignmentStatus;
use App\Enums\DelegationStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

const TEXT_FIELDS = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->saveUrl = '/staff/visits/'.$this->visit->id.'/medical-record';
    $this->validUntil = now('UTC')->addDays(3);
    $this->payload = fn (array $overrides = []): array => [
        'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => ['diagnosis', 'medication'], 'can_manage_visibility' => false,
        'valid_until' => $this->validUntil->toISOString(), ...$overrides,
    ];
    $this->grant = fn (array $overrides = [], ?User $actor = null) => $this->actingAs($actor ?? $this->owner)
        ->postJson('/staff/delegations', ($this->payload)($overrides));
    $this->delegate = fn (array $fields, array $attributes = []): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'valid_until' => $this->validUntil, ...$attributes,
    ]);
    $this->assertNothingChanged = function (): void {
        $this->assertDatabaseCount('medical_edit_delegations', 0);
        $this->assertDatabaseCount('activity_log', 0);
    };
});

it('ACCESS-10, TC-28, D-169: dokter memberi delegasi dengan audit access dan toast, dokter dari profil aktor', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/delegations', ($this->payload)([
        'doctor_id' => 999999, 'status' => 'revoked', 'revoked_at' => '2000-01-01',
    ]))->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $delegation = MedicalEditDelegation::query()->sole();
    expect($delegation->doctor_id)->toBe($this->doctor->id)->and($delegation->assistant_user_id)->toBe($this->assistant->id)
        ->and($delegation->branch_id)->toBe($this->branch->id)->and($delegation->allowed_fields)->toBe(['diagnosis', 'medication'])
        ->and($delegation->can_manage_visibility)->toBeFalse()->and($delegation->status)->toBe(DelegationStatus::Active)
        ->and($delegation->revoked_at)->toBeNull()->and($delegation->valid_until->equalTo($this->validUntil))->toBeTrue();
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->description)->toBe('grant_medical_edit_delegation')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_type)->toBe(MedicalEditDelegation::class)
        ->and($audit->subject_id)->toBe($delegation->id)->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->owner->id, 'receiver_user_id' => $this->assistant->id,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'delegation_id' => $delegation->id],
            'before' => ['status' => null],
            'after' => [
                'status' => 'active', 'allowed_fields' => ['diagnosis', 'medication'], 'can_manage_visibility' => false,
                'valid_until' => $this->validUntil->toISOString(),
            ],
        ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Delegasi edit untuk '.$this->assistant->name.' berhasil diberikan.',
    ]));
    $this->assertDatabaseCount('notifications', 0);
});

it('D-36: delegasi tanpa field hanya sah bila can_manage_visibility true', function (array $overrides, bool $valid) {
    $response = ($this->grant)($overrides);
    if ($valid) {
        $response->assertRedirect()->assertSessionHasNoErrors();
        expect(MedicalEditDelegation::query()->sole()->only(['allowed_fields', 'can_manage_visibility']))
            ->toBe(['allowed_fields' => $overrides['allowed_fields'], 'can_manage_visibility' => $overrides['can_manage_visibility'] ?? false]);

        return;
    }
    $response->assertUnprocessable()->assertJsonValidationErrors('allowed_fields');
    ($this->assertNothingChanged)();
})->with([
    'kosong tanpa izin tampilan' => [['allowed_fields' => [], 'can_manage_visibility' => false], false],
    'kosong dengan izin tampilan' => [['allowed_fields' => [], 'can_manage_visibility' => true], true],
    'odontogram' => [['allowed_fields' => ['odontogram'], 'can_manage_visibility' => false], true],
    'semua field teks dan izin tampilan' => [['allowed_fields' => array_values(array_diff(TEXT_FIELDS, ['internal_note'])), 'can_manage_visibility' => true], true],
]);

it('D-36, D-169: internal_note ditolak 422 pada key allowed_fields dengan pesan Indonesia', function () {
    ($this->grant)(['allowed_fields' => ['diagnosis', 'internal_note']])->assertUnprocessable()
        ->assertJsonValidationErrors('allowed_fields')
        ->assertJsonPath('errors.allowed_fields.0', 'Catatan internal tidak dapat didelegasikan.');
    ($this->assertNothingChanged)();
});

it('D-169: nilai di luar enum dan nilai ganda ditolak 422 per item', function (array $fields, string $key, string $message) {
    $response = ($this->grant)(['allowed_fields' => $fields])->assertUnprocessable()->assertJsonValidationErrors($key);
    expect($response->json('errors')[$key][0])->toBe($message);
    ($this->assertNothingChanged)();
})->with([
    'bukan enum' => [['diagnosis', 'tidak_ada'], 'allowed_fields.1', 'Field delegasi yang dipilih tidak valid.'],
    'ganda' => [['diagnosis', 'diagnosis'], 'allowed_fields.0', 'Field delegasi memiliki nilai ganda.'],
]);

it('D-169: allowed_fields wajib hadir dan bertipe daftar', function (array $overrides) {
    $payload = array_filter(($this->payload)(), fn ($value, $key) => $key !== 'allowed_fields', ARRAY_FILTER_USE_BOTH);
    $this->actingAs($this->owner)->postJson('/staff/delegations', [...$payload, ...$overrides])
        ->assertUnprocessable()->assertJsonValidationErrors('allowed_fields');
    ($this->assertNothingChanged)();
})->with(['absen' => [[]], 'string' => [['allowed_fields' => 'diagnosis']]]);

it('D-38, TC-28: valid_until wajib dan harus di masa depan, kosong, bukan tanggal, lampau, atau tepat sekarang ditolak 422', function (string $case) {
    $payload = ($this->payload)();
    $payload['valid_until'] = match ($case) {
        'null' => null, 'bukan tanggal' => 'bukan-tanggal', 'lampau' => now('UTC')->subSecond()->toISOString(),
        'sekarang' => now('UTC')->toISOString(), 'absen' => 'dihapus',
    };
    if ($case === 'absen') {
        unset($payload['valid_until']);
    }
    $this->actingAs($this->owner)->postJson('/staff/delegations', $payload)->assertUnprocessable()->assertJsonValidationErrors('valid_until');
    ($this->assertNothingChanged)();
})->with(['absen', 'null', 'bukan tanggal', 'lampau', 'sekarang']);

it('D-38, D-169: pesan valid_until di masa lampau berbahasa Indonesia tanpa kata now', function () {
    ($this->grant)(['valid_until' => now('UTC')->subDay()->toISOString()])
        ->assertJsonPath('errors.valid_until.0', 'Berlaku sampai harus di masa depan.');
    ($this->grant)(['valid_until' => now('UTC')->addSecond()->toISOString()])->assertRedirect();
});

it('D-502/D-597 §4.7: delegasi tepat 30 hari diterima', function () {
    ($this->grant)(['valid_until' => now()->addDays(30)->setTimezone('Asia/Makassar')->format('Y-m-d\TH:i:sP')])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalEditDelegation::query()->sole()->valid_until->equalTo(now()->addDays(30)))->toBeTrue();
});

it('D-502/D-597 §4.7: delegasi lebih dari 30 hari satu menit ditolak tanpa efek samping', function () {
    ($this->grant)(['valid_until' => now()->addDays(30)->addMinute()->toISOString()])
        ->assertUnprocessable()->assertJsonPath('errors.valid_until.0', 'Berlaku sampai paling lama 30 hari dari sekarang.');
    ($this->assertNothingChanged)();
    $this->assertDatabaseCount('notifications', 0);
});

it('D-597 §4.7: halaman delegasi menerima batas 30 hari dari server', function () {
    $this->actingAs($this->owner)->get('/staff/delegations')
        ->assertInertia(fn (Assert $page) => $page->where('maxDelegationValidUntil', now()->addDays(30)->toISOString()));
});

it('ACCESS-10, ACCESS-07, D-169: asisten tanpa assignment aktif di cabang itu, user hilang atau cabang hilang ditolak 422 satu pesan generik', function (string $case) {
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $overrides = match ($case) {
        'cabang lain tanpa assignment' => ['branch_id' => $otherBranch->id],
        'assignment pending' => (function () use ($otherBranch) {
            DoctorAssistantAssignment::factory()->create([
                'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $otherBranch->id,
            ]);

            return ['branch_id' => $otherBranch->id];
        })(),
        'assignment dicabut' => (function () {
            DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]);

            return [];
        })(),
        'asisten dokter lain' => ['assistant_user_id' => User::factory()->assistantOf(
            User::factory()->doctor()->create()->doctor()->sole(), $this->branch)->create()->id],
        'user hilang' => ['assistant_user_id' => User::query()->max('id') + 1000],
        'cabang hilang' => ['branch_id' => Branch::query()->max('id') + 1000],
        'praktik nonaktif' => (function () {
            DoctorBranch::query()->where('doctor_id', $this->doctor->id)->where('branch_id', $this->branch->id)->update(['is_active' => false]);

            return [];
        })(),
        'cabang nonaktif' => (function () {
            $this->branch->update(['is_active' => false]);

            return [];
        })(),
    };
    ($this->grant)($overrides)->assertUnprocessable()->assertJsonValidationErrors('assistant_user_id')
        ->assertJsonPath('errors.assistant_user_id.0', 'Asisten ini tidak memiliki penugasan aktif di cabang tersebut.');
    ($this->assertNothingChanged)();
})->with(['cabang lain tanpa assignment', 'assignment pending', 'assignment dicabut', 'asisten dokter lain', 'user hilang', 'cabang hilang', 'praktik nonaktif', 'cabang nonaktif']);

it('ACCESS-10, ACCESS-07, 04-security-privacy.md §Otorisasi berlapis: hanya dokter ber-permission yang bisa memberi, Superadmin admin asisten pasien ditolak 403 walau diberi permission', function (string $role) {
    $actor = match ($role) {
        'asisten' => $this->assistant,
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        default => User::factory()->withCurrentConsent()->create()->assignRole($role),
    };
    foreach ([false, true] as $manual) {
        if ($manual) {
            $actor->givePermissionTo('assistants.manage');
        }
        ($this->grant)([], $actor)->assertForbidden();
    }
    ($this->assertNothingChanged)();
})->with(['asisten', 'pasien', 'superadmin', 'admin']);

it('ACCESS-07: dokter tanpa permission assistants.manage ditolak 403 dan tamu diarahkan ke login', function () {
    Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    ($this->grant)()->assertForbidden();
    auth()->logout();
    $this->postJson('/staff/delegations', ($this->payload)())->assertUnauthorized();
    ($this->assertNothingChanged)();
});

it('ACCESS-10, TC-28, D-86/D-169: dokter mencabut delegasi dengan audit access dan toast, delegasi kedaluwarsa tetap bisa dicabut', function (bool $expired) {
    $delegation = ($this->delegate)(['diagnosis'], $expired ? ['valid_until' => now('UTC')->subDay()] : []);
    $beforeFields = $delegation->allowed_fields;
    $this->actingAs($this->owner)->from('/staff/dashboard')->delete('/staff/delegations/'.$delegation->id, [
        'status' => 'active', 'allowed_fields' => ['complaint'], 'valid_until' => '2099-01-01',
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $delegation->refresh();
    expect($delegation->status)->toBe(DelegationStatus::Revoked)->and($delegation->revoked_at->equalTo(now('UTC')))->toBeTrue()
        ->and($delegation->allowed_fields)->toBe($beforeFields);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->description)->toBe('revoke_medical_edit_delegation')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_id)->toBe($delegation->id)
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->owner->id, 'receiver_user_id' => $this->assistant->id,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'delegation_id' => $delegation->id],
            'before' => ['status' => 'active', 'revoked_at' => null],
            'after' => ['status' => 'revoked', 'revoked_at' => now('UTC')->toISOString()],
        ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Delegasi edit untuk '.$this->assistant->name.' berhasil dicabut.',
    ]));
})->with([false, true]);

it('D-86, D-169: cabut ulang delegasi 422 tanpa perubahan atau audit baru, assignment tidak perlu aktif untuk mencabut', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]);
    $this->actingAs($this->owner)->delete('/staff/delegations/'.$delegation->id)->assertRedirect();
    $revokedAt = $delegation->refresh()->revoked_at;
    $this->travel(1)->minute();
    $this->actingAs($this->owner)->deleteJson('/staff/delegations/'.$delegation->id)->assertUnprocessable()
        ->assertJsonValidationErrors('delegation')->assertJsonPath('errors.delegation.0', 'Delegasi ini sudah dicabut.');
    expect($delegation->refresh()->revoked_at->equalTo($revokedAt))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 1);
});

it('ACCESS-10: hanya dokter pemilik yang mencabut; asisten Superadmin admin ditolak 403 walau diberi permission', function (string $role) {
    $delegation = ($this->delegate)(['diagnosis']);
    $actor = $role === 'asisten' ? $this->assistant : User::factory()->withCurrentConsent()->create()->assignRole($role);
    foreach ([false, true] as $manual) {
        if ($manual) {
            $actor->givePermissionTo('assistants.manage');
        }
        $this->actingAs($actor)->deleteJson('/staff/delegations/'.$delegation->id)->assertForbidden();
    }
    expect($delegation->refresh()->status)->toBe(DelegationStatus::Active);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['asisten', 'superadmin', 'admin']);

it('TC-28, MED-06: asisten berdelegasi menyimpan langsung field tercakup dengan audit method delegation dan rujukan delegasi', function () {
    $delegation = ($this->delegate)(['diagnosis', 'medication']);
    $this->actingAs($this->assistant)->from('/staff/dashboard')->patch($this->saveUrl, ['diagnosis' => 'Diagnosis asisten', 'medication' => 'Obat asisten', 'base_version' => 0])
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $record = MedicalRecord::query()->sole();
    expect($record->diagnosis)->toBe('Diagnosis asisten')->and($record->medication)->toBe('Obat asisten')
        ->and($record->version)->toBe(1)->and($record->updated_by_user_id)->toBe($this->assistant->id);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('save_medical_record')
        ->and($audit->causer_id)->toBe($this->assistant->id)->and($audit->subject_id)->toBe($record->id)
        ->and($audit->properties->all())->toEqual([
            'old' => null, 'new' => ['diagnosis' => 'Diagnosis asisten', 'medication' => 'Obat asisten'], 'version' => 1,
            'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
        ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Catatan medis '.$this->visit->patient->name.' berhasil disimpan.',
    ]));
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('MED-06, D-169: update berikutnya menaikkan versi dan audit hanya field berubah', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Awal', 'version' => 2]);
    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'Baru', 'base_version' => 2])->assertRedirect()->assertSessionHasNoErrors();
    expect($record->refresh()->diagnosis)->toBe('Baru')->and($record->version)->toBe(3)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Awal'], 'new' => ['diagnosis' => 'Baru'], 'version' => 3,
            'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
        ]);
});

it('MED-06, D-169: field di luar delegasi yang berubah menolak seluruh simpan 422 per field tanpa tulis atau audit', function () {
    ($this->delegate)(['diagnosis']);
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Awal', 'treatment' => 'Tindakan awal', 'version' => 4]);
    $before = $record->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, [
        'diagnosis' => 'Diubah sah', 'treatment' => 'Diubah tanpa izin', 'complaint' => 'Keluhan tanpa izin', 'base_version' => 4,
    ])->assertUnprocessable()->assertJsonValidationErrors(['treatment', 'complaint'])
        ->assertJsonMissingValidationErrors('diagnosis')
        ->assertJsonPath('errors.treatment.0', 'Anda tidak memiliki izin delegasi untuk mengubah Tindakan.')
        ->assertJsonPath('errors.complaint.0', 'Anda tidak memiliki izin delegasi untuk mengubah Keluhan.');
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-06, domains/06-clinical-records/backend.md §3.1, D-169: field tak berubah di luar delegasi diabaikan sehingga form penuh tetap sukses', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    $record = MedicalRecord::factory()->for($this->visit)->create([
        'complaint' => 'Keluhan', 'summary' => 'Ringkasan', 'internal_note' => 'Catatan privat', 'diagnosis' => 'Awal',
    ]);
    $payload = array_fill_keys(TEXT_FIELDS, null);
    foreach (['complaint', 'summary', 'internal_note'] as $field) {
        $payload[$field] = $record->{$field};
    }
    $payload['diagnosis'] = 'Berubah';
    $this->actingAs($this->assistant)->patch($this->saveUrl, [...$payload, 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($record->refresh()->diagnosis)->toBe('Berubah')->and($record->complaint)->toBe('Keluhan')
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Awal'], 'new' => ['diagnosis' => 'Berubah'], 'version' => 2,
            'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
        ]);
});

it('D-36, D-169: asisten tidak pernah mengubah catatan internal, nilai sama diabaikan', function () {
    ($this->delegate)(['diagnosis']);
    $record = MedicalRecord::factory()->for($this->visit)->create(['internal_note' => 'Catatan privat']);
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['internal_note' => 'Diubah', 'base_version' => 1])->assertUnprocessable()
        ->assertJsonValidationErrors('internal_note');
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['internal_note' => 'Catatan privat', 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($record->refresh()->internal_note)->toBe('Catatan privat')->and($record->version)->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-169: gabungan field beberapa delegasi efektif berlaku dan audit menyebut delegasi yang dipakai', function () {
    $first = ($this->delegate)(['diagnosis']);
    $second = ($this->delegate)(['medication']);
    $unused = ($this->delegate)(['summary']);
    $revoked = ($this->delegate)(['treatment'], ['status' => DelegationStatus::Revoked, 'revoked_at' => now('UTC')]);
    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'A', 'medication' => 'B', 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    expect(Activity::query()->sole()->properties->get('delegation_ids'))->toBe([$first->id, $second->id]);
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['treatment' => 'C', 'base_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('treatment');
    expect($unused->refresh()->status)->toBe(DelegationStatus::Active)->and($revoked->id)->toBeInt();
});

it('ACCESS-10, TC-28: delegasi dokter lain, cabang lain, dicabut, kedaluwarsa atau assignment tidak aktif tidak berlaku 403', function (string $case) {
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $otherBranch->id,
        'status' => AssignmentStatus::Active, 'configured_at' => now('UTC'),
    ]);
    match ($case) {
        'dokter lain' => ($this->delegate)(['diagnosis'], ['doctor_id' => $otherDoctor->id]),
        'cabang lain' => ($this->delegate)(['diagnosis'], ['branch_id' => $otherBranch->id]),
        'dicabut' => ($this->delegate)(['diagnosis'], ['status' => DelegationStatus::Revoked, 'revoked_at' => now('UTC')]),
        'kedaluwarsa' => ($this->delegate)(['diagnosis'], ['valid_until' => now('UTC')->subSecond()]),
        'assignment dicabut' => (function () {
            DoctorAssistantAssignment::query()->where('branch_id', $this->branch->id)->update(['status' => AssignmentStatus::Revoked]);

            return ($this->delegate)(['diagnosis']);
        })(),
        'asisten lain' => ($this->delegate)(['diagnosis'], ['assistant_user_id' => User::factory()->assistantOf($this->doctor, $this->branch)->create()->id]),
        'hanya izin tampilan' => ($this->delegate)([], ['can_manage_visibility' => true]),
        'hanya odontogram' => ($this->delegate)(['odontogram']),
        'praktik nonaktif' => (function () {
            DoctorBranch::query()->where('doctor_id', $this->doctor->id)->where('branch_id', $this->branch->id)->update(['is_active' => false]);

            return ($this->delegate)(['diagnosis']);
        })(),
    };
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['diagnosis' => 'Ditolak'])->assertForbidden();
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter lain', 'cabang lain', 'dicabut', 'kedaluwarsa', 'assignment dicabut', 'asisten lain', 'hanya izin tampilan', 'hanya odontogram', 'praktik nonaktif']);

it('D-38, TC-28: delegasi masih berlaku tepat di valid_until dan tidak berlaku sesudahnya', function () {
    ($this->delegate)(['diagnosis']);
    $this->travelTo($this->validUntil);
    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'Tepat batas', 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->travelTo($this->validUntil->addSecond());
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['diagnosis' => 'Lewat batas'])->assertForbidden();
    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Tepat batas');
});

it('ACCESS-06, D-86: pencabutan delegasi langsung menutup akses simpan pada request berikutnya', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'Sebelum cabut', 'base_version' => 0])->assertRedirect();
    $this->actingAs($this->owner)->delete('/staff/delegations/'.$delegation->id)->assertRedirect();
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['diagnosis' => 'Setelah cabut'])->assertForbidden();
    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Sebelum cabut');
});

it('ACCESS-10, domains/06-clinical-records/backend.md §4.1: asisten berdelegasi wajib punya role assistant dan medical-records.view', function () {
    ($this->delegate)(['diagnosis']);
    Role::findByName('assistant')->revokePermissionTo('medical-records.view');
    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['diagnosis' => 'Ditolak'])->assertForbidden();
    $this->assertDatabaseCount('medical_records', 0);
});

it('MED-06, D-165: Action memeriksa ulang delegasi dari DB setelah kunci dan menolak model lama', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    $this->assistant->load('roles');
    expect(app(SaveMedicalRecord::class)->handle($this->visit, ['diagnosis' => 'Sah'], $this->assistant, 0)->version)->toBe(1);
    $delegation->update(['status' => DelegationStatus::Revoked, 'revoked_at' => now('UTC')]);
    expect(fn () => app(SaveMedicalRecord::class)->handle($this->visit, ['diagnosis' => 'Ditolak'], $this->assistant, 1))
        ->toThrow(AuthorizationException::class);
    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Sah');
});

it('MED-06, D-165: sisipan method delegation_ids atau giver_user_id dari input tidak diterapkan pada audit dokter', function () {
    $this->actingAs($this->owner)->patch($this->saveUrl, [
        'diagnosis' => 'Dokter', 'method' => 'delegation', 'delegation_ids' => [1], 'giver_user_id' => 1, 'base_version' => 0,
    ])->assertRedirect();
    expect(Activity::query()->sole()->properties->all())->toEqual([
        'old' => null, 'new' => ['diagnosis' => 'Dokter'], 'version' => 1, 'method' => 'direct',
    ]);
});

it('MED-06, D-165, D-169: record belum ada, form penuh asisten dengan field kosong lain tetap sukses dan field kosong bukan perubahan', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    $payload = array_fill_keys(TEXT_FIELDS, null);
    $payload['diagnosis'] = 'Hanya diagnosis';
    $this->actingAs($this->assistant)->patch($this->saveUrl, [...$payload, 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Hanya diagnosis')
        ->and(Activity::query()->sole()->properties->get('delegation_ids'))->toBe([$delegation->id]);
});

it('D-38, D-169: valid_until dengan offset zona disimpan sebagai UTC', function () {
    $local = $this->validUntil->setTimezone('Asia/Jakarta');
    ($this->grant)(['valid_until' => $local->format('Y-m-d\TH:i:sP')])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalEditDelegation::query()->sole()->valid_until->equalTo($this->validUntil))->toBeTrue();
});

/** Pilihan berlaku pada seluruh catatan, urut waktu dipilih. */
function delegationTreatmentChoices(): array
{
    return DB::table('medical_record_treatments')->whereNull('superseded_at')->orderBy('id')->pluck('treatment_name')->all();
}

it('D-1025, D-169: asisten berizin Tindakan boleh mengubah pilihan saja lewat jalur delegasi', function () {
    $delegation = ($this->delegate)(['treatment']);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    MedicalRecord::factory()->for($this->visit)->create(['treatment' => 'gigi 16', 'version' => 1]);

    $this->actingAs($this->assistant)->patch($this->saveUrl, ['treatment' => 'gigi 16', 'treatment_ids' => [$filling->id], 'base_version' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(delegationTreatmentChoices())->toBe(['Tambal gigi'])
        ->and(MedicalRecord::query()->sole()->version)->toBe(2)
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['treatment_choices' => []], 'new' => ['treatment_choices' => [['treatment_id' => $filling->id, 'treatment_name' => 'Tambal gigi']]],
            'version' => 2, 'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
        ]);
});

it('D-1025, D-169: tanpa izin Tindakan perubahan pilihan menolak seluruh simpan di kunci treatment, sebelum ketersediaan diperiksa', function (bool $active) {
    ($this->delegate)(['diagnosis']);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'is_active' => $active]);
    $record = MedicalRecord::factory()->for($this->visit)->create(['treatment' => 'gigi 16', 'diagnosis' => 'Awal', 'version' => 1]);
    $before = $record->refresh()->getRawOriginal();

    $this->actingAs($this->assistant)->patchJson($this->saveUrl, ['diagnosis' => 'Diubah', 'treatment' => 'gigi 16', 'treatment_ids' => [$filling->id], 'base_version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('treatment')->assertJsonMissingValidationErrors(['diagnosis', 'treatment_ids'])
        ->assertJsonPath('errors.treatment.0', 'Anda tidak memiliki izin delegasi untuk mengubah Tindakan.');

    expect($record->refresh()->getRawOriginal())->toBe($before)->and(delegationTreatmentChoices())->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tindakan aktif' => true, 'tindakan nonaktif' => false]);

it('D-1025, D-169: pilihan yang sama di luar izin diabaikan sehingga form penuh tetap sukses', function () {
    $delegation = ($this->delegate)(['diagnosis']);
    [$scaling, $filling] = [Treatment::factory()->create(['name' => 'Scaling']), Treatment::factory()->create(['name' => 'Tambal gigi'])];
    $this->actingAs($this->owner)->patch($this->saveUrl, ['treatment_ids' => [$filling->id, $scaling->id], 'base_version' => 0])->assertSessionHasNoErrors();

    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'Baru', 'treatment_ids' => [$scaling->id, $filling->id], 'base_version' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(delegationTreatmentChoices())->toBe(['Tambal gigi', 'Scaling'])
        ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
            'old' => ['diagnosis' => null], 'new' => ['diagnosis' => 'Baru'], 'version' => 2,
            'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->owner->id,
        ]);
});

it('D-1025, D-169: pada catatan baru daftar pilihan kosong bukan perubahan', function () {
    ($this->delegate)(['diagnosis']);

    $this->actingAs($this->assistant)->patch($this->saveUrl, ['diagnosis' => 'Karies', 'treatment_ids' => [], 'base_version' => 0])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(MedicalRecord::query()->sole()->diagnosis)->toBe('Karies')
        ->and(Activity::query()->sole()->properties->get('new'))->toBe(['diagnosis' => 'Karies']);
    $this->assertDatabaseCount('medical_record_treatments', 0);
});
