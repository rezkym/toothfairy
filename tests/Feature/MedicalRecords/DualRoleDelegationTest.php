<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/**
 * D-485, D-599 (domains/06-clinical-records/spec.md §4.4): akun dokter sekaligus asisten. Kunjungan miliknya → aturan dokter pemilik;
 * kunjungan di praktik tempat ia punya penugasan asisten aktif dan praktik sah → aturan asisten (izin edit, audit `method: delegation`);
 * di luar keduanya → aturan dokter lain. Perilaku dokter murni dan asisten murni dijaga test lama di folder ini.
 */
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->branch = Branch::factory()->create();
    $this->giver = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Pemberi']);
    $this->giverDoctor = $this->giver->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id]);
    $this->dual = User::factory()->doctor()->assistantOf($this->giverDoctor, $this->branch)->withCurrentConsent()->create(['name' => 'Dokter Ganda']);
    $this->dualDoctor = $this->dual->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $this->dualDoctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create();
    $this->visit = Visit::factory()->create([
        'patient_id' => $this->patient->id, 'doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-11-10 02:00:00',
    ]);
    $this->record = MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis awal', 'summary' => 'Ringkasan awal', 'internal_note' => 'Catatan internal pemberi', 'version' => 1,
    ]);
    $this->url = '/staff/visits/'.$this->visit->id;
    $this->delegate = fn (array $fields, array $attributes = []): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->giverDoctor->id, 'assistant_user_id' => $this->dual->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(), ...$attributes,
    ]);
    $this->crossLogs = fn () => Activity::query()->where('description', 'view_cross_doctor_history')->get();
    $this->revokeAssignment = fn () => DoctorAssistantAssignment::query()->where('assistant_user_id', $this->dual->id)
        ->update(['status' => AssignmentStatus::Revoked]);
    $this->handledPatient = fn () => Visit::factory()->create([
        'patient_id' => $this->patient->id, 'doctor_id' => $this->dualDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-01-01 03:00:00',
    ]);
});

it('D-485, D-599, 06 §4.2: akun ganda dengan penugasan aktif membuka kunjungan dokter pemberi sebagai asisten: catatan internal terbaca, tanpa log lintas dokter, tanpa kartu riwayat dokter lain', function () {
    ($this->delegate)(['diagnosis']);
    ($this->handledPatient)();

    $this->actingAs($this->dual)->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/visits/show')
        ->where('medicalRecord.internal_note', 'Catatan internal pemberi')
        ->where('can.update_medical_record', true)
        ->where('history', [])
        ->etc());
    expect(($this->crossLogs)())->toHaveCount(0);
});

it('D-599, 07 §5.4: kondisi terakhir odontogram bagi akun ganda di kunjungan dokter pemberi hanya dari dokter dan cabang yang sama, tanpa log', function () {
    $condition = ToothCondition::factory()->create();
    $third = User::factory()->doctor()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $third->id, 'branch_id' => $this->branch->id]);
    $sameDoctor = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-03-01 03:00:00']);
    $otherDoctor = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $third->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-04-01 03:00:00']);
    OdontogramEntry::factory()->create(['visit_id' => $sameDoctor->id, 'patient_id' => $this->patient->id, 'tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $condition->id]);
    OdontogramEntry::factory()->create(['visit_id' => $otherDoctor->id, 'patient_id' => $this->patient->id, 'tooth_number' => 21, 'surface' => null, 'tooth_condition_id' => $condition->id]);

    $latest = $this->actingAs($this->dual)->get($this->url)->assertOk()->inertiaProps('odontogram.latest');

    expect(array_column($latest, 'tooth_number'))->toBe([11])->and(($this->crossLogs)())->toHaveCount(0);
});

it('D-485, D-599, 06 §4.4, MED-06: akun ganda menyimpan field yang didelegasikan dengan audit jalur asisten', function () {
    $delegation = ($this->delegate)(['diagnosis']);

    $this->actingAs($this->dual)->patch($this->url.'/medical-record', ['diagnosis' => 'Diagnosis ganda', 'summary' => 'Ringkasan awal', 'base_version' => 1])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis ganda')->and($this->record->version)->toBe(2);
    expect(Activity::query()->where('description', 'save_medical_record')->sole()->properties->all())->toEqual([
        'old' => ['diagnosis' => 'Diagnosis awal'], 'new' => ['diagnosis' => 'Diagnosis ganda'], 'version' => 2,
        'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->giver->id,
    ]);
});

it('D-599, 06 §4.4, D-36: akun ganda tidak dapat menyimpan field di luar delegasi maupun catatan internal (422 field_not_delegated)', function (array $payload, string $field, string $label) {
    ($this->delegate)(['diagnosis']);

    $this->actingAs($this->dual)->patch($this->url.'/medical-record', [...$payload, 'base_version' => 1])
        ->assertSessionHasErrors([$field => 'Anda tidak memiliki izin delegasi untuk mengubah '.$label.'.']);

    expect($this->record->refresh()->only(['diagnosis', 'summary', 'internal_note', 'version']))->toBe([
        'diagnosis' => 'Diagnosis awal', 'summary' => 'Ringkasan awal', 'internal_note' => 'Catatan internal pemberi', 'version' => 1,
    ])->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(0);
})->with([
    'field lain' => [['diagnosis' => 'Baru', 'summary' => 'Ringkasan lain'], 'summary', 'Ringkasan pemeriksaan'],
    'catatan internal' => [['internal_note' => 'Catatan ganda'], 'internal_note', 'Catatan internal'],
]);

it('D-599, 06 §4.4: akun ganda tanpa delegasi berlaku ditolak seperti asisten (403)', function (string $state) {
    if ($state === 'kedaluwarsa') {
        ($this->delegate)(['diagnosis'], ['valid_until' => now()->subMinute()]);
    }

    $this->actingAs($this->dual)->patch($this->url.'/medical-record', ['diagnosis' => 'Baru'])->assertForbidden();

    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis awal');
})->with(['tanpa delegasi', 'kedaluwarsa']);

it('D-599, 06 §4.6, MED-08: akun ganda mengatur visibilitas lewat delegasi izin tampilan dengan audit jalur asisten', function () {
    $delegation = ($this->delegate)([], ['can_manage_visibility' => true]);

    $this->actingAs($this->dual)->put($this->url.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Activity::query()->where('description', 'update_medical_record_visibility')->sole()->properties->all())->toEqual([
        'field' => 'diagnosis', 'old' => false, 'new' => true,
        'method' => 'delegation', 'delegation_ids' => [$delegation->id], 'giver_user_id' => $this->giver->id,
    ]);
});

it('D-599, 06 §4.6: akun ganda tanpa delegasi izin tampilan tidak dapat mengatur visibilitas (403)', function () {
    ($this->delegate)(['diagnosis']);

    $this->actingAs($this->dual)->put($this->url.'/medical-record/visibility', ['field' => 'diagnosis', 'is_visible_to_patient' => true])->assertForbidden();

    $this->assertDatabaseCount('medical_record_visibilities', 0);
});

it('D-599, 06 §4.12: akun ganda mencetak PDF kunjungan dokter pemberi seperti asisten: catatan internal ikut, tanpa log lintas dokter', function () {
    $captured = null;
    View::composer('pdf.visit-summary', function ($view) use (&$captured): void {
        $captured = $view->getData()['summary'] ?? null;
    });
    ($this->handledPatient)();

    $this->actingAs($this->dual)->get($this->url.'/summary.pdf')->assertOk();

    expect(array_column($captured['fields'], 'label'))->toContain('Catatan internal')
        ->and(($this->crossLogs)())->toHaveCount(0)
        ->and(Activity::query()->where('description', 'print_visit_summary')->count())->toBe(1);
});

it('D-599, 06 §4.5: akun ganda mengajukan permintaan perubahan di kunjungan dokter pemberi dan melihat status permintaannya', function () {
    $this->actingAs($this->dual)->post($this->url.'/medical-record/change-requests', [
        'proposed_values' => ['diagnosis' => 'Usulan ganda'], 'reason' => 'Alasan klinis',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $request = MedicalChangeRequest::query()->sole();
    expect($request->requested_by_user_id)->toBe($this->dual->id);
    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('latestChangeRequest.id', $request->id)->where('can.request_change', true)->etc());
});

it('D-599, D-188, 06 §2: akun ganda tidak membuat tindak lanjut di kunjungan dokter pemberi (403 seperti asisten)', function () {
    ($this->delegate)(['diagnosis']);

    $this->actingAs($this->dual)->post($this->url.'/follow-ups', ['due_on' => '2036-11-20', 'note' => 'Kontrol'])->assertForbidden();

    $this->assertDatabaseCount('follow_ups', 0);
});

it('D-599, ACCESS-12: penugasan dicabut → akun ganda yang pernah menangani pasien kembali ke aturan dokter lain (hanya baca, catatan internal tersembunyi, pembacaan dicatat)', function () {
    ($this->delegate)(['diagnosis']);
    ($this->handledPatient)();
    ($this->revokeAssignment)();

    $this->actingAs($this->dual)->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('medicalRecord.internal_note', null)->where('can.update_medical_record', false)->etc());
    expect(($this->crossLogs)())->toHaveCount(1);
    $this->patch($this->url.'/medical-record', ['diagnosis' => 'Baru'])->assertNotFound();
    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis awal');
});

it('D-599, D-444: penugasan dicabut → akun ganda yang tidak pernah menangani pasien mendapat 404 tanpa log', function () {
    ($this->delegate)(['diagnosis']);
    ($this->revokeAssignment)();

    $this->actingAs($this->dual)->get($this->url)->assertNotFound();

    expect(($this->crossLogs)())->toHaveCount(0);
});

it('D-599, D-511, D-582: praktik dokter pemberi tidak sah (dokter, cabang, atau pasangan nonaktif) → akun ganda tidak dapat menyunting', function (string $inactive) {
    ($this->delegate)(['diagnosis']);
    match ($inactive) {
        'dokter' => $this->giverDoctor->update(['is_active' => false]),
        'cabang' => $this->branch->update(['is_active' => false]),
        'pasangan' => $this->practice->update(['is_active' => false]),
    };

    $this->actingAs($this->dual)->patch($this->url.'/medical-record', ['diagnosis' => 'Baru'])->assertNotFound();

    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis awal');
})->with(['dokter', 'cabang', 'pasangan']);

it('D-599 butir 1, D-165: kunjungan milik akun ganda sendiri tetap aturan dokter pemilik (simpan langsung termasuk catatan internal, tindak lanjut boleh)', function () {
    $own = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dualDoctor->id, 'branch_id' => $this->branch->id]);

    $this->actingAs($this->dual)->patch('/staff/visits/'.$own->id.'/medical-record', ['internal_note' => 'Catatan sendiri', 'base_version' => 0])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->post('/staff/visits/'.$own->id.'/follow-ups', ['due_on' => '2036-11-20', 'note' => 'Kontrol'])->assertRedirect()->assertSessionHasNoErrors();

    expect(MedicalRecord::query()->where('visit_id', $own->id)->sole()->internal_note)->toBe('Catatan sendiri')
        ->and(Activity::query()->where('description', 'save_medical_record')->sole()->properties->get('method'))->toBe('direct');
    $this->assertDatabaseCount('follow_ups', 1);
});

it('D-599 butir 1, 06 §2: akun ganda tidak mengajukan permintaan perubahan atas kunjungannya sendiri (403)', function () {
    $own = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dualDoctor->id, 'branch_id' => $this->branch->id]);
    MedicalRecord::factory()->create(['visit_id' => $own->id, 'diagnosis' => 'Awal']);

    $this->actingAs($this->dual)->get('/staff/visits/'.$own->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.request_change', false)->where('latestChangeRequest', null)->etc());
    $this->post('/staff/visits/'.$own->id.'/medical-record/change-requests', [
        'proposed_values' => ['diagnosis' => 'Usulan'], 'reason' => 'Alasan',
    ])->assertForbidden();

    $this->assertDatabaseCount('medical_change_requests', 0);
});
