<?php

use App\Enums\DelegationStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->visibility = fn (User $user): array => $this->actingAs($user)->get('/staff/visits/'.$this->visit->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/visits/show', false)->has('visibility'))
        ->inertiaProps()['visibility'];
    $this->permissionUrl = '/staff/delegations?'.http_build_query([
        'request_doctor_id' => $this->doctor->id, 'request_branch_id' => $this->branch->id, 'request_can_manage_visibility' => 1,
    ]);
    $this->delegate = fn (array $attributes = []) => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'valid_until' => now()->addDay(), ...$attributes,
    ]);
});

it('MED-08, ODONTO-07, D-182: dokter kunjungan mendapat delapan switch berlabel termasuk odontogram tanpa internal_note', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $props = ($this->visibility)($this->owner);
    expect(array_keys($props))->toBe(['fields', 'can_update', 'record_exists', 'request_permission_url', 'is_read_only_viewer'])
        ->and($props['is_read_only_viewer'])->toBeFalse()
        ->and($props['can_update'])->toBeTrue()->and($props['record_exists'])->toBeTrue()->and($props['request_permission_url'])->toBeNull()
        ->and($props['fields'])->toBe([
            ['key' => 'complaint', 'label' => 'Keluhan', 'is_visible_to_patient' => false],
            ['key' => 'findings', 'label' => 'Hasil pemeriksaan', 'is_visible_to_patient' => false],
            ['key' => 'diagnosis', 'label' => 'Diagnosis', 'is_visible_to_patient' => false],
            ['key' => 'treatment', 'label' => 'Tindakan', 'is_visible_to_patient' => false],
            ['key' => 'medication', 'label' => 'Obat/resep', 'is_visible_to_patient' => false],
            ['key' => 'summary', 'label' => 'Ringkasan pemeriksaan', 'is_visible_to_patient' => true],
            ['key' => 'recommendation', 'label' => 'Rekomendasi perawatan', 'is_visible_to_patient' => true],
            ['key' => 'odontogram', 'label' => 'Odontogram', 'is_visible_to_patient' => false],
        ]);
});

it('ODONTO-07, D-36, D-182: odontogram ikut terlihat bila ditandai, override tabel menang, internal_note tidak pernah muncul', function () {
    $record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'odontogram', 'is_visible_to_patient' => true]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'summary', 'is_visible_to_patient' => false]);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'internal_note', 'is_visible_to_patient' => true]);
    $fields = collect(($this->visibility)($this->owner)['fields'])->pluck('is_visible_to_patient', 'key');
    expect($fields['odontogram'])->toBeTrue()->and($fields['summary'])->toBeFalse()->and($fields->has('internal_note'))->toBeFalse();
});

it('D-181, D-182: kunjungan tanpa catatan medis menandai record_exists false dengan nilai default', function () {
    $props = ($this->visibility)($this->owner);
    expect($props['record_exists'])->toBeFalse()->and($props['can_update'])->toBeTrue()
        ->and(collect($props['fields'])->pluck('is_visible_to_patient', 'key')->all())->toBe([
            'complaint' => false, 'findings' => false, 'diagnosis' => false, 'treatment' => false, 'medication' => false,
            'summary' => true, 'recommendation' => true, 'odontogram' => false,
        ]);
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('medical_record_visibilities', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-25, D-182: asisten dengan delegasi izin tampilan berlaku boleh ubah dan tanpa tombol permintaan', function () {
    ($this->delegate)(['allowed_fields' => [], 'can_manage_visibility' => true]);
    $props = ($this->visibility)($this->assistant);
    expect($props['can_update'])->toBeTrue()->and($props['request_permission_url'])->toBeNull()
        ->and($props['is_read_only_viewer'])->toBeFalse();
});

it('D-25, D-173, D-182: asisten tanpa izin tampilan hanya-baca dan mendapat URL permintaan dengan dokter + cabang kunjungan', function (string $case) {
    match ($case) {
        'tanpa delegasi' => null,
        'kedaluwarsa' => ($this->delegate)(['can_manage_visibility' => true, 'valid_until' => now()->subSecond()]),
        'dicabut' => ($this->delegate)(['can_manage_visibility' => true, 'status' => DelegationStatus::Revoked, 'revoked_at' => now()]),
        'izin edit tanpa izin tampilan' => ($this->delegate)(['can_manage_visibility' => false]),
    };
    $props = ($this->visibility)($this->assistant);
    expect($props['can_update'])->toBeFalse()->and($props['request_permission_url'])->toBe($this->permissionUrl)
        ->and($props['fields'])->toHaveCount(8);
})->with(['tanpa delegasi', 'kedaluwarsa', 'dicabut', 'izin edit tanpa izin tampilan']);

it('D-1015: Superadmin ditandai pembaca hanya-baca, tanpa hak ubah dan tanpa URL permintaan', function () {
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $props = ($this->visibility)($superadmin);
    expect($props['is_read_only_viewer'])->toBeTrue()->and($props['can_update'])->toBeFalse()
        ->and($props['request_permission_url'])->toBeNull()->and($props['fields'])->toHaveCount(8);
});

it('D-173, D-182: URL permintaan null bila asisten tidak punya medical-records.request-change', function () {
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    $props = ($this->visibility)($this->assistant);
    expect($props['can_update'])->toBeFalse()->and($props['request_permission_url'])->toBeNull();
});

it('D-173, D-182: URL yang dikirim benar-benar membuka prefill dokter + cabang + izin tampilan', function () {
    $url = ($this->visibility)($this->assistant)['request_permission_url'];
    $this->actingAs($this->assistant)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('prefill', ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'can_manage_visibility' => true]));
});

it('D-182: jumlah query tab Visibilitas konstan dan GET tidak menulis apa pun', function () {
    $record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id]);
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->visibility)($this->assistant);
        $queries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'medical_record_visibilities'))->count();
        DB::disableQueryLog();

        return $queries;
    };
    $before = $count();
    foreach (['complaint', 'findings', 'diagnosis', 'odontogram'] as $key) {
        MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => $key, 'is_visible_to_patient' => true]);
    }
    expect($count())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});
