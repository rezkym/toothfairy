<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\Patient;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->practice = DoctorBranch::factory()->for($this->owner->doctor()->sole())->create();
    $this->session = AppointmentSession::factory()->for($this->practice->doctor)->for($this->practice->branch)->create();
    $this->withoutVite();
});

it('D-253: detail staf mengirim hanya ukuran aktif dengan bentuk tetap dan jumlah query tetap', function () {
    $visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session'))->create();
    $url = route('staff.visits.show', $visit);
    expect(Model::preventsLazyLoading())->toBeTrue();
    $this->actingAs($this->owner)->get($url)->assertOk();

    $read = function () use ($url): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $props = $this->get($url)->assertInertia(fn (Assert $page) => $page->has('odontogram_detail')->etc())
                ->inertiaProps('odontogram_detail');

            return [$props, count(DB::getQueryLog())];
        } finally {
            DB::disableQueryLog();
        }
    };

    [$before, $queriesBefore] = $read();
    expect($before['periodontal']['measurements'])->toBe([]);

    foreach ([16, 17, 18, 26, 27, 28, 51, 52] as $tooth) {
        PeriodontalMeasurement::factory()->create([
            'visit_id' => $visit->id, 'tooth_number' => $tooth, 'site' => 'mid_buccal',
            'probing_depth_mm' => 3, 'recession_mm' => -1, 'bleeding' => true,
        ]);
    }
    PeriodontalMeasurement::factory()->superseded()->create(['visit_id' => $visit->id, 'tooth_number' => 15]);

    [$after, $queriesAfter] = $read();
    expect($queriesAfter)->toBe($queriesBefore)
        ->and(array_column($after['additional_surfaces'], 'value'))->toBe(['root', 'cervical_buccal', 'cervical_lingual', 'class_four_mesial', 'class_four_distal'])
        ->and($after['additional_surfaces'][3])->toBe(['value' => 'class_four_mesial', 'label' => 'Kelas 4 mesial', 'anterior_only' => true])
        ->and($after['periodontal']['sites'][3])->toBe(['value' => 'disto_lingual', 'label_upper' => 'Distopalatal', 'label_lower' => 'Distolingual'])
        ->and($after['periodontal']['measurements'])->toHaveCount(8)
        ->and($after['periodontal']['measurements'][0])->toBe([
            'tooth_number' => 16, 'site' => 'mid_buccal', 'probing_depth_mm' => 3, 'recession_mm' => -1,
            'bleeding' => true, 'plaque' => false, 'pus' => false, 'tartar' => false,
        ])
        ->and($after['periodontal']['limits'])->toBe(['probing_depth_max' => 12, 'probing_depth_over' => 13, 'recession_min' => -5, 'recession_max' => 12])
        ->and($after['periodontal']['can'])->toBe(['update' => true])
        ->and($after['periodontal']['versions'])->toBe([]);
});

it('PK-40: detail staf yang boleh mengubah membawa versi per gigi, termasuk gigi yang sudah dikosongkan', function () {
    $visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session'))->create();
    DB::table('periodontal_tooth_versions')->insert([
        ['visit_id' => $visit->id, 'tooth_number' => 17, 'version' => 2],
        ['visit_id' => $visit->id, 'tooth_number' => 16, 'version' => 1],
    ]);

    $this->actingAs($this->owner)->get(route('staff.visits.show', $visit))->assertInertia(fn (Assert $page) => $page
        ->where('odontogram_detail.periodontal.versions', [['tooth_number' => 16, 'version' => 1], ['tooth_number' => 17, 'version' => 2]]));
});

it('PK-40: asisten tanpa delegasi odontogram hanya membaca, tanpa versi per gigi', function () {
    $assistant = User::factory()->assistantOf($this->practice->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session'))->create();

    $this->actingAs($assistant)->get(route('staff.visits.show', $visit))->assertInertia(fn (Assert $page) => $page
        ->where('odontogram_detail.periodontal.can.update', false)->missing('odontogram_detail.periodontal.versions')->etc());
});

it('ODONTO-07, D-253: portal pasien mewarisi visibilitas odontogram untuk data periodontal', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::query()->whereBelongsTo($owner, 'accountUser')->sole();
    $visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session')->for($patient))->create();
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    PeriodontalMeasurement::factory()->create(['visit_id' => $visit->id, 'tooth_number' => 16, 'probing_depth_mm' => 5]);

    $url = '/visits/'.$visit->id;
    $this->actingAs($owner)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('odontogram_detail', null)->missing('odontogram_dentition')->etc());
    MedicalRecordVisibility::factory()->create([
        'medical_record_id' => $record->id, 'field_key' => 'odontogram', 'is_visible_to_patient' => true,
    ]);

    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('odontogram_detail.periodontal.measurements.0.probing_depth_mm', 5)
        ->where('odontogram_detail.periodontal.can.update', false)
        ->missing('odontogram_detail.periodontal.versions')
        ->missing('odontogram_dentition')->etc());
});
