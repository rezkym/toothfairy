<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\OdontogramEntry;
use App\Models\PatientDentitionPreference;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Spatie\Activitylog\Models\Activity;

/**
 * D-485, D-599 (domains/06-clinical-records/spec.md §4.4; domains/07-odontogram/spec.md §4.3): akun dokter sekaligus asisten menyimpan
 * odontogram, periodontal, dan jenis gigi di kunjungan dokter pemberi lewat delegasi `odontogram`, dengan audit jalur asisten.
 */
beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->branch = Branch::factory()->create();
    $this->giver = User::factory()->doctor()->withCurrentConsent()->create();
    $this->giverDoctor = $this->giver->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id]);
    $this->dual = User::factory()->doctor()->assistantOf($this->giverDoctor, $this->branch)->withCurrentConsent()->create();
    $this->visit = Visit::factory()->create(['doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id]);
    $this->url = '/staff/visits/'.$this->visit->id;
    $this->condition = ToothCondition::factory()->create();
    $this->delegate = fn (array $fields): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->giverDoctor->id, 'assistant_user_id' => $this->dual->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(),
    ]);
});

it('D-599, D-178, ODONTO-06: akun ganda menyimpan odontogram kunjungan dokter pemberi lewat delegasi dengan audit jalur asisten', function () {
    $delegation = ($this->delegate)(['odontogram']);

    $this->actingAs($this->dual)->put($this->url.'/odontogram', ['entries' => [
        ['tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => $this->condition->id, 'note' => null],
    ], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();

    expect(OdontogramEntry::query()->active()->where('visit_id', $this->visit->id)->pluck('tooth_number')->all())->toBe([16]);
    $properties = Activity::query()->where('description', 'save_odontogram')->sole()->properties;
    expect($properties->get('method'))->toBe('delegation')->and($properties->get('delegation_ids'))->toBe([$delegation->id])
        ->and($properties->get('giver_user_id'))->toBe($this->giver->id);
});

it('D-599, ODONTO-10, D-253: akun ganda menyimpan data periodontal lewat delegasi odontogram dengan audit jalur asisten', function () {
    $delegation = ($this->delegate)(['odontogram']);

    $this->actingAs($this->dual)->put($this->url.'/periodontal/16', ['sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]], 'base_version' => 0])
        ->assertRedirect()->assertSessionHasNoErrors();

    $properties = Activity::query()->where('description', 'save_periodontal')->sole()->properties;
    expect($properties->get('method'))->toBe('delegation')->and($properties->get('delegation_ids'))->toBe([$delegation->id])
        ->and($properties->get('giver_user_id'))->toBe($this->giver->id);
});

it('D-599, ODONTO-01, D-258: akun ganda memilih jenis gigi lewat delegasi odontogram', function () {
    ($this->delegate)(['odontogram']);

    $this->actingAs($this->dual)->put($this->url.'/dentition', ['dentition' => 'mixed'])->assertRedirect()->assertSessionHasNoErrors();

    expect(PatientDentitionPreference::query()->where('patient_id', $this->visit->patient_id)->sole()->dentition->value)->toBe('mixed');
});

it('D-599, 07 §4.3: akun ganda tanpa delegasi odontogram tidak dapat menyimpan odontogram, periodontal, atau jenis gigi (403)', function (string $path, array $payload) {
    ($this->delegate)(['diagnosis']);

    $this->actingAs($this->dual)->put($this->url.$path, $payload)->assertForbidden();

    expect(Activity::query()->count())->toBe(0);
})->with([
    'odontogram' => ['/odontogram', ['entries' => []]],
    'periodontal' => ['/periodontal/16', ['sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]]]],
    'jenis gigi' => ['/dentition', ['dentition' => 'mixed']],
]);

it('D-599 butir 1: odontogram kunjungan milik akun ganda sendiri tetap disimpan langsung', function () {
    $own = Visit::factory()->create(['doctor_id' => $this->dual->doctor()->sole()->id, 'branch_id' => $this->branch->id]);

    $this->actingAs($this->dual)->put('/staff/visits/'.$own->id.'/odontogram', ['entries' => [
        ['tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $this->condition->id, 'note' => null],
    ], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();

    expect(Activity::query()->where('description', 'save_odontogram')->sole()->properties->get('method'))->toBe('direct');
});
