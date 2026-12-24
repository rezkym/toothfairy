<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

// Persetujuan usulan pilihan tindakan (domains/06-clinical-records/spec.md §4.5, data.md §3, D-1028, D-1035).

const REQUEST_TREATMENT_UNAVAILABLE = 'Tindakan pada permintaan ini sudah tidak tersedia. Minta asisten mengajukan ulang.';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->owner->doctor()->sole()->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    $this->record = MedicalRecord::factory()->for($this->visit)->create(['treatment' => 'gigi 16', 'version' => 4]);

    $this->filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $this->fluor = Treatment::factory()->create(['name' => 'Aplikasi fluor']);
    $this->scaling = Treatment::factory()->create(['name' => 'Scaling']);
    foreach ([$this->filling, $this->fluor] as $treatment) {
        MedicalRecordTreatment::factory()->create([
            'medical_record_id' => $this->record->id, 'treatment_id' => $treatment->id, 'recorded_by_user_id' => $this->owner->id,
        ]);
    }
    $this->choice = fn (Treatment $treatment): array => ['treatment_id' => $treatment->id, 'treatment_name' => $treatment->name];
    $this->current = [($this->choice)($this->filling), ($this->choice)($this->fluor)];
    $this->proposed = [($this->choice)($this->filling), ($this->choice)($this->scaling)];

    $this->pending = fn (array $before = [], array $proposed = []) => MedicalChangeRequest::factory()->create([
        'medical_record_id' => $this->record->id, 'requested_by_user_id' => $this->assistant->id, 'base_version' => 4,
        'before_values' => ['treatment_choices' => $this->current, ...$before],
        'proposed_values' => ['treatment_choices' => $this->proposed, ...$proposed],
    ]);
    $this->rows = fn (): array => DB::table('medical_record_treatments')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    $this->chosen = fn (): array => DB::table('medical_record_treatments')->whereNull('superseded_at')->orderBy('id')
        ->pluck('treatment_name', 'treatment_id')->all();
    $this->state = fn (): array => [
        'record' => (array) DB::table('medical_records')->sole(),
        'choices' => ($this->rows)(),
        'requests' => DB::table('medical_change_requests')->get()->map(fn (object $row): array => (array) $row)->all(),
        'entries' => DB::table('odontogram_entries')->count(),
        'audits' => Activity::query()->count(),
        'notifications' => DB::table('notifications')->count(),
    ];
    $this->approve = fn (MedicalChangeRequest $request, ?User $actor = null) => $this->actingAs($actor ?? $this->owner)
        ->postJson('/staff/change-requests/'.$request->id.'/approve');
});

it('D-1028: menyetujui usulan pilihan saja menandai yang dilepas, menambah yang baru, menaikkan versi sekali dengan satu audit', function () {
    $request = ($this->pending)();
    $kept = ($this->rows)()[0];

    ($this->approve)($request)->assertRedirect()->assertSessionHasNoErrors();

    $rows = ($this->rows)();
    expect($rows)->toHaveCount(3)->and($rows[0])->toBe($kept)
        ->and($rows[1]['superseded_at'])->toBe('2036-11-10 03:00:00')
        ->and($rows[2])->toMatchArray(['treatment_id' => $this->scaling->id, 'treatment_name' => 'Scaling', 'recorded_by_user_id' => $this->owner->id, 'superseded_at' => null])
        ->and($this->record->refresh()->only(['version', 'treatment', 'updated_by_user_id']))
        ->toBe(['version' => 5, 'treatment' => 'gigi 16', 'updated_by_user_id' => $this->owner->id])
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved);
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('save_medical_record')->and($audit->subject_id)->toBe($this->record->id)
        ->and($audit->properties->all())->toEqual([
            'old' => ['treatment_choices' => $this->current], 'new' => ['treatment_choices' => $this->proposed],
            'version' => 5, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
    expect($this->assistant->notifications()->count())->toBe(1);
});

it('D-1028: catatan dan pilihan yang disetujui bersama tetap satu versi dan satu audit', function () {
    $request = ($this->pending)(['treatment' => 'gigi 16'], ['treatment' => 'gigi 16, komposit']);

    ($this->approve)($request)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->record->refresh()->only(['version', 'treatment']))->toBe(['version' => 5, 'treatment' => 'gigi 16, komposit'])
        ->and(($this->chosen)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling'])
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => ['treatment' => 'gigi 16', 'treatment_choices' => $this->current],
            'new' => ['treatment' => 'gigi 16, komposit', 'treatment_choices' => $this->proposed],
            'version' => 5, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
});

it('D-1028: nama yang ditulis adalah nama di permintaan walau nama di bank sudah diganti', function () {
    $request = ($this->pending)();
    $this->scaling->update(['name' => 'Scaling gigi']);

    ($this->approve)($request)->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->chosen)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling'])
        ->and(Activity::query()->sole()->properties['new']['treatment_choices'][1]['treatment_name'])->toBe('Scaling');
});

it('D-1028: tindakan tambahan yang dinonaktifkan menolak persetujuan tanpa mengubah apa pun, dan dokter masih bisa menolak', function () {
    $request = ($this->pending)(['treatment' => 'gigi 16'], ['treatment' => 'gigi 16, komposit']);
    $this->scaling->update(['is_active' => false]);
    $state = ($this->state)();

    ($this->approve)($request)->assertUnprocessable()->assertJsonPath('errors.change_request', [REQUEST_TREATMENT_UNAVAILABLE]);

    expect(($this->state)())->toBe($state)->and($request->refresh()->status)->toBe(ChangeRequestStatus::Pending);

    $this->postJson('/staff/change-requests/'.$request->id.'/reject', ['review_note' => 'Ajukan ulang'])->assertRedirect()->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Rejected)->and(($this->rows)())->toBe($state['choices']);
});

it('D-1028: tindakan nonaktif yang sudah terpilih, dipertahankan atau dilepas, tidak menghalangi persetujuan', function () {
    $request = ($this->pending)();
    $this->filling->update(['is_active' => false]);
    $this->fluor->update(['is_active' => false]);

    ($this->approve)($request)->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->chosen)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling'])
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved);
});

it('D-1028: pilihan yang berubah lewat simpan langsung sesudah diajukan menghasilkan konflik tanpa menerapkan apa pun', function (bool $alsoDeactivated) {
    $request = ($this->pending)();
    app(SaveMedicalRecord::class)->handle($this->visit, ['treatment_ids' => [$this->fluor->id]], $this->owner, 4);
    if ($alsoDeactivated) {
        $this->scaling->update(['is_active' => false]);
    }
    $rows = ($this->rows)();

    ($this->approve)($request)->assertRedirect()->assertSessionHasNoErrors();

    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Conflict)
        ->and(($this->rows)())->toBe($rows)
        ->and($this->record->refresh()->version)->toBe(5)
        ->and(Activity::query()->orderBy('id')->pluck('description')->all())->toBe(['save_medical_record', 'conflict_medical_change_request']);
})->with(['tindakan masih aktif' => false, 'tindakan tambahan nonaktif' => true]);

it('D-1028, D-178: ketersediaan kondisi gigi dan tindakan selesai diperiksa sebelum ada yang ditulis', function (string $unavailable, string $message) {
    $condition = ToothCondition::factory()->create();
    $request = ($this->pending)(
        ['treatment' => 'gigi 16', 'odontogram' => []],
        ['treatment' => 'gigi 16, komposit', 'odontogram' => [['tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => $condition->id, 'note' => null]]],
    );
    ($unavailable === 'kondisi gigi' ? $condition : $this->scaling)->update(['is_active' => false]);
    $state = ($this->state)();

    ($this->approve)($request)->assertUnprocessable()->assertJsonPath('errors.change_request', [$message]);

    expect(($this->state)())->toBe($state);
})->with([
    ['kondisi gigi', 'Kondisi gigi pada permintaan ini sudah tidak tersedia. Minta asisten mengajukan ulang.'],
    ['tindakan', REQUEST_TREATMENT_UNAVAILABLE],
]);

it('D-1028, D-165: hanya dokter pemilik yang menyetujui usulan pilihan', function (string $role, int $status) {
    $request = ($this->pending)();
    $actor = match ($role) {
        'dokter lain' => User::factory()->doctor()->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        'asisten' => $this->assistant,
    };
    $state = ($this->state)();

    ($this->approve)($request, $actor)->assertStatus($status);

    expect(($this->state)())->toBe($state);
})->with([['dokter lain', 404], ['superadmin', 403], ['asisten', 403]]);
