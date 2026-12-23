<?php

use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->practice = DoctorBranch::factory()->for($this->owner->doctor()->sole())->create();
    $session = AppointmentSession::factory()->for($this->practice->doctor)->for($this->practice->branch)->create();
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = fn (int $tooth): string => '/staff/visits/'.$this->visit->id.'/periodontal/'.$tooth;
});

it('D-253: Action mempertahankan riwayat dan mengganti situs aktif hanya untuk gigi yang disimpan', function () {
    $action = app(SavePeriodontalTooth::class);
    $original = PeriodontalMeasurement::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 23, 'probing_depth_mm' => 2]);
    $otherTooth = PeriodontalMeasurement::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 22]);
    $anotherVisit = PeriodontalMeasurement::factory()->create(['tooth_number' => 23]);
    $replacement = [['site' => 'mid_buccal', 'probing_depth_mm' => 5, 'plaque' => true]];

    expect($action->handle($this->visit, 23, ['base_version' => 0, 'sites' => $replacement], $this->owner))->toBe(1)
        ->and($action->handle($this->visit, 23, ['base_version' => 1, 'sites' => $replacement], $this->owner))->toBe(1)
        ->and($original->refresh()->superseded_at)->not->toBeNull()
        ->and($otherTooth->refresh()->superseded_at)->toBeNull()
        ->and($anotherVisit->refresh()->superseded_at)->toBeNull();

    $this->assertDatabaseCount('periodontal_measurements', 4);
    $this->assertDatabaseHas('periodontal_measurements', [
        'visit_id' => $this->visit->id, 'tooth_number' => 23, 'probing_depth_mm' => 5, 'plaque' => true, 'superseded_at' => null,
    ]);
    $audit = Activity::query()->where('description', 'save_periodontal')->sole();
    expect($audit->log_name)->toBe('medical-records')
        ->and($audit->subject_id)->toBe($this->visit->id)
        ->and($audit->properties->get('method'))->toBe('direct');
});

it('D-253: dokter menyimpan enam situs FDI dengan batas poket dan resesi serta pencatat yang benar', function (int $tooth) {
    $sites = [
        ['site' => 'disto_buccal', 'probing_depth_mm' => 0, 'recession_mm' => -5],
        ['site' => 'mid_buccal', 'probing_depth_mm' => 12, 'recession_mm' => 12, 'bleeding' => true],
        ['site' => 'mesio_buccal', 'probing_depth_mm' => 13, 'recession_mm' => 0],
        ['site' => 'disto_lingual', 'probing_depth_mm' => null, 'plaque' => true],
        ['site' => 'mid_lingual', 'pus' => true],
        ['site' => 'mesio_lingual', 'tartar' => true],
    ];

    $this->actingAs($this->owner)->from('/staff/visits/'.$this->visit->id)->putJson(($this->url)($tooth), [
        'sites' => $sites, 'base_version' => 0, 'recorded_by_user_id' => $this->visit->patient_id,
    ])->assertRedirect('/staff/visits/'.$this->visit->id)->assertSessionHasNoErrors();

    $this->assertDatabaseCount('periodontal_measurements', count($sites));
    foreach ($sites as $site) {
        $this->assertDatabaseHas('periodontal_measurements', [
            'visit_id' => $this->visit->id, 'patient_id' => $this->visit->patient_id, 'tooth_number' => $tooth,
            'recorded_by_user_id' => $this->owner->id, 'superseded_at' => null, ...$site,
        ]);
    }
})->with([23, 85]);

it('D-253: kiriman situs kosong mengakhiri ukuran aktif dan menyimpan baris riwayat', function () {
    $previous = PeriodontalMeasurement::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 23]);

    $this->actingAs($this->owner)->putJson(($this->url)(23), ['sites' => [], 'base_version' => 0])->assertRedirect();

    expect($previous->refresh()->superseded_at)->not->toBeNull();
    $this->assertDatabaseCount('periodontal_measurements', 1);
});

it('D-253: menolak situs, ukuran, dan tanda tidak sah tanpa tulis', function (array $sites, string $error) {
    $this->actingAs($this->owner)->putJson(($this->url)(23), ['sites' => $sites])->assertUnprocessable()->assertJsonValidationErrors($error);
    $this->assertDatabaseCount('periodontal_measurements', 0);
})->with([
    'poket kurang dari nol' => [[['site' => 'mid_buccal', 'probing_depth_mm' => -1]], 'sites.0.probing_depth_mm'],
    'poket lebih besar dari penanda >12' => [[['site' => 'mid_buccal', 'probing_depth_mm' => 14]], 'sites.0.probing_depth_mm'],
    'resesi kurang dari batas bawah' => [[['site' => 'mid_buccal', 'recession_mm' => -6]], 'sites.0.recession_mm'],
    'resesi lebih dari batas atas' => [[['site' => 'mid_buccal', 'recession_mm' => 13]], 'sites.0.recession_mm'],
    'situs asing' => [[['site' => 'root']], 'sites.0.site'],
    'situs berulang' => [[['site' => 'mid_lingual'], ['site' => 'mid_lingual']], 'sites.1.site'],
    'lebih dari enam situs' => [array_fill(0, 7, ['site' => 'mid_lingual']), 'sites'],
    'perdarahan bukan boolean' => [[['site' => 'mid_lingual', 'bleeding' => 'ya']], 'sites.0.bleeding'],
]);

it('ODONTO-01, D-253: nomor di luar FDI permanen atau susu tidak cocok dengan rute', function (int $tooth) {
    $this->actingAs($this->owner)->putJson(($this->url)($tooth), ['sites' => []])->assertNotFound();
    expect(DB::table('periodontal_measurements')->count())->toBe(0);
})->with([19, 56, 89]);

it('D-253: simpan periodontal hanya mengizinkan asisten dengan delegasi odontogram aktif', function () {
    $assistant = User::factory()->assistantOf($this->practice->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $payload = ['sites' => [['site' => 'mesio_buccal', 'probing_depth_mm' => 4]]];

    $this->actingAs($assistant)->putJson(($this->url)(23), $payload)->assertForbidden();
    $this->assertDatabaseCount('periodontal_measurements', 0);
    $delegation = MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id,
        'branch_id' => $this->visit->branch_id,
        'assistant_user_id' => $assistant->id,
        'allowed_fields' => ['odontogram'],
        'valid_until' => now()->addDay(),
    ]);
    $this->putJson(($this->url)(23), [...$payload, 'base_version' => 0])->assertRedirect();

    $this->assertDatabaseHas('periodontal_measurements', ['visit_id' => $this->visit->id, 'recorded_by_user_id' => $assistant->id]);
    expect(Activity::query()->where('description', 'save_periodontal')->sole()->properties->get('delegation_ids'))->toBe([$delegation->id]);
});
