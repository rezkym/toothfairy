<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create();
    $this->caries = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)', 'sort_order' => 2]);
    $this->filling = ToothCondition::factory()->create(['code' => 'filling', 'label' => 'Tambalan', 'sort_order' => 1, 'symbol' => 'T', 'color' => 'biru']);
    $this->visitAt = fn (string $startedAt, array $attributes = []): Visit => Visit::factory()->create([
        'patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'started_at' => $startedAt, ...$attributes,
    ]);
    $this->record = fn (Visit $visit, int $tooth, ?string $surface, ?ToothCondition $condition = null, ?string $note = null): OdontogramEntry => OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'tooth_number' => $tooth, 'surface' => $surface,
        'tooth_condition_id' => ($condition ?? $this->caries)->id, 'note' => $note,
    ]);
    $this->props = fn (Visit $visit, ?User $actor = null): array => $this->actingAs($actor ?? $this->owner)->get('/staff/visits/'.$visit->id)
        ->assertOk()->inertiaProps()['odontogram'];
    $this->row = fn (int $tooth, ?string $surface, ToothCondition $condition, ?string $note, string $label): array => [
        'tooth_number' => $tooth, 'surface' => $surface, 'surface_label' => $label,
        'tooth_condition_id' => $condition->id, 'condition_label' => $condition->label, 'note' => $note,
    ];
});

it('TC-48, ODONTO-04, D-178: kunjungan berikutnya mendapat kondisi terakhir per gigi dan permukaan dari kunjungan terbaru yang memiliki entri', function () {
    $first = ($this->visitAt)('2036-01-01 03:00:00');
    $second = ($this->visitAt)('2036-02-01 03:00:00');
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    ($this->record)($first, 16, null, $this->caries, 'Lama');
    ($this->record)($first, 26, 'mesial', $this->caries);
    ($this->record)($first, 36, 'distal', $this->caries);
    ($this->record)($second, 16, null, $this->filling, 'Baru');
    ($this->record)($second, 36, 'occlusal', $this->filling);
    $props = ($this->props)($current);
    expect($props['entries'])->toBe([])
        ->and($props['latest'])->toBe([
            [...($this->row)(16, null, $this->filling, 'Baru', 'Seluruh gigi'), 'recorded_on' => '2036-02-01T03:00:00.000000Z'],
            [...($this->row)(26, 'mesial', $this->caries, null, 'Mesial'), 'recorded_on' => '2036-01-01T03:00:00.000000Z'],
            [...($this->row)(36, 'distal', $this->caries, null, 'Distal'), 'recorded_on' => '2036-01-01T03:00:00.000000Z'],
            [...($this->row)(36, 'occlusal', $this->filling, null, 'Oklusal/Insisal'), 'recorded_on' => '2036-02-01T03:00:00.000000Z'],
        ]);
});

it('ODONTO-04, D-178: pasangan gigi dan permukaan dihitung terpisah, seluruh gigi tidak menimpa permukaan', function () {
    $first = ($this->visitAt)('2036-01-01 03:00:00');
    $second = ($this->visitAt)('2036-02-01 03:00:00');
    ($this->record)($first, 16, 'occlusal', $this->caries);
    ($this->record)($second, 16, null, $this->filling);
    $latest = ($this->props)(($this->visitAt)('2036-03-01 03:00:00'))['latest'];
    expect(collect($latest)->map(fn (array $row): array => [$row['tooth_number'], $row['surface'], $row['tooth_condition_id']])->all())
        ->toBe([[16, null, $this->filling->id], [16, 'occlusal', $this->caries->id]]);
});

it('ODONTO-04, D-178: entri kunjungan ini dan kunjungan yang sama atau lebih baru tidak masuk kondisi terakhir', function () {
    $earlier = ($this->visitAt)('2036-01-01 03:00:00');
    $current = ($this->visitAt)('2036-02-01 03:00:00');
    $sameTime = ($this->visitAt)('2036-02-01 03:00:00');
    $later = ($this->visitAt)('2036-03-01 03:00:00');
    ($this->record)($earlier, 11, null, $this->caries);
    ($this->record)($current, 12, null, $this->filling, 'Entri sendiri');
    ($this->record)($sameTime, 13, null, $this->filling);
    ($this->record)($later, 14, null, $this->filling);
    $props = ($this->props)($current);
    expect(collect($props['latest'])->pluck('tooth_number')->all())->toBe([11])
        ->and($props['entries'])->toBe([($this->row)(12, null, $this->filling, 'Entri sendiri', 'Seluruh gigi')]);
});

it('ODONTO-04, D-178: started_at sama antar kunjungan lebih awal dipilih dengan id kunjungan terbesar', function () {
    $olderId = ($this->visitAt)('2036-01-01 03:00:00');
    $newerId = ($this->visitAt)('2036-01-01 03:00:00');
    ($this->record)($newerId, 16, null, $this->filling);
    ($this->record)($olderId, 16, null, $this->caries);
    $latest = ($this->props)(($this->visitAt)('2036-02-01 03:00:00'))['latest'];
    expect($latest)->toHaveCount(1)->and($latest[0]['tooth_condition_id'])->toBe($this->filling->id);
});

it('ODONTO-04, ACCESS-12, D-191 (d)2: untuk dokter, kondisi terakhir ikut lintas dokter dan cabang beserta log; pasien lain tidak ikut', function () {
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    $otherDoctorId = DoctorBranch::factory()->create(['branch_id' => $this->branch->id])->doctor_id;
    $otherDoctor = ($this->visitAt)('2036-01-01 03:00:00', ['doctor_id' => $otherDoctorId]);
    $otherBranch = ($this->visitAt)('2036-01-02 03:00:00', ['branch_id' => Branch::factory()->create()->id]);
    $otherPatient = ($this->visitAt)('2036-01-03 03:00:00', ['patient_id' => Patient::factory()->create()->id]);
    ($this->record)($otherDoctor, 11, null);
    ($this->record)($otherBranch, 12, null);
    ($this->record)($otherPatient, 13, null);
    ($this->record)(($this->visitAt)('2036-01-04 03:00:00'), 14, null);
    expect(collect(($this->props)($current)['latest'])->pluck('tooth_number')->all())->toBe([11, 12, 14]);
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('view_cross_doctor_history')
        ->and($audit->properties->toArray())->toEqual(['patient_id' => $this->patient->id, 'doctor_ids' => [$otherDoctorId], 'sources' => ['odontogram_latest']]);
});

it('ODONTO-04, D-191 (d)2: untuk asisten, aturan lama tetap: hanya dokter dan cabang sama, tanpa log', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    $otherDoctor = ($this->visitAt)('2036-01-01 03:00:00', ['doctor_id' => DoctorBranch::factory()->create(['branch_id' => $this->branch->id])->doctor_id]);
    $otherBranch = ($this->visitAt)('2036-01-02 03:00:00', ['branch_id' => Branch::factory()->create()->id]);
    ($this->record)($otherDoctor, 11, null);
    ($this->record)($otherBranch, 12, null);
    ($this->record)(($this->visitAt)('2036-01-04 03:00:00'), 14, null);
    expect(collect(($this->props)($current, $assistant)['latest'])->pluck('tooth_number')->all())->toBe([14]);
    expect(Activity::query()->count())->toBe(0);
});

it('ODONTO-04, D-178: kunjungan pertama tanpa riwayat mendapat daftar kosong', function () {
    $props = ($this->props)(($this->visitAt)('2036-03-01 03:00:00'));
    expect($props['entries'])->toBe([])->and($props['latest'])->toBe([]);
});

it('TC-48, D-178: jumlah query tidak bertambah menurut jumlah entri atau kunjungan sebelumnya', function () {
    $current = ($this->visitAt)('2036-12-01 03:00:00');
    ($this->record)(($this->visitAt)('2036-01-01 03:00:00'), 16, null);
    ($this->record)($current, 17, null);
    $queries = function () use ($current): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/visits/'.$current->id)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $this->actingAs($this->owner);
    $queries();
    $small = $queries();
    foreach (range(1, 8) as $month) {
        $visit = ($this->visitAt)('2036-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'-15 03:00:00');
        foreach ([11, 12, 13, 21, 22, 23] as $tooth) {
            ($this->record)($visit, $tooth, $month % 2 ? 'mesial' : null, $month % 2 ? $this->caries : $this->filling, 'Catatan');
        }
        ($this->record)($current, 30 + $month, null, $this->filling, 'Entri sendiri');
    }
    expect($queries())->toBe($small);
});

it('TC-48, D-178: props odontogram tepat lima key dengan kondisi aktif urut sort_order dan permukaan enum', function () {
    ToothCondition::factory()->create(['is_active' => false, 'label' => 'Nonaktif fiktif']);
    $props = ($this->props)(($this->visitAt)('2036-03-01 03:00:00'));
    expect(array_keys($props))->toBe(['entries', 'latest', 'conditions', 'surfaces', 'version', 'can'])
        ->and($props['conditions'])->toBe([
            ['id' => $this->filling->id, 'code' => 'filling', 'label' => 'Tambalan', 'symbol' => 'T', 'color' => 'biru'],
            ['id' => $this->caries->id, 'code' => 'caries', 'label' => 'Karies (berlubang)', 'symbol' => null, 'color' => null],
        ])
        ->and($props['surfaces'])->toBe([
            ['value' => 'mesial', 'label' => 'Mesial'], ['value' => 'distal', 'label' => 'Distal'],
            ['value' => 'occlusal', 'label' => 'Oklusal/Insisal'], ['value' => 'buccal', 'label' => 'Bukal/Labial'],
            ['value' => 'lingual', 'label' => 'Lingual/Palatal'],
        ])->and($props['can'])->toBe(['update' => true]);
});

it('ODONTO-06, D-178: can.update true untuk dokter dan asisten berdelegasi odontogram, false untuk asisten tanpa delegasi', function () {
    $visit = ($this->visitAt)('2036-03-01 03:00:00');
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    expect(($this->props)($visit, $assistant)['can'])->toBe(['update' => false]);
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => ['odontogram'], 'valid_until' => now()->addDay(),
    ]);
    expect(($this->props)($visit, $assistant)['can'])->toBe(['update' => true]);
});

it('D-178, D-167: halaman tidak menambah tulis dan tidak membocorkan ID kunjungan, dokter, atau pasien pada props odontogram', function () {
    $first = ($this->visitAt)('2036-01-01 03:00:00');
    ($this->record)($first, 16, null);
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    $before = DB::table('odontogram_entries')->get()->all();
    $this->actingAs($this->owner)->get('/staff/visits/'.$current->id)->assertInertia(fn (Assert $page) => $page->has('odontogram.latest.0', fn (Assert $row) => $row
        ->hasAll(['tooth_number', 'surface', 'surface_label', 'tooth_condition_id', 'condition_label', 'note', 'recorded_on'])));
    expect(DB::table('odontogram_entries')->get()->all())->toEqual($before);
    $json = json_encode(($this->props)($current));
    expect($json)->not->toContain('visit_id')->not->toContain('patient_id')->not->toContain('doctor_id')->not->toContain('recorded_by');
});

it('D-178: asisten dalam scope melihat entri dan kondisi terakhir hanya dari praktiknya sendiri', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    ($this->record)(($this->visitAt)('2036-01-01 03:00:00'), 16, null);
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    ($this->record)(($this->visitAt)('2036-01-02 03:00:00', ['branch_id' => $otherBranch->id]), 17, null);
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    expect(collect(($this->props)($current, $assistant)['latest'])->pluck('tooth_number')->all())->toBe([16]);
});

it('ODONTO-04, D-178: sesi dan appointment lain tidak mempengaruhi hasil query kondisi terakhir', function () {
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session')->state(['patient_id' => $this->patient->id]))
        ->create(['started_at' => '2036-01-01 03:00:00']);
    ($this->record)($visit, 16, null, $this->filling);
    expect(($this->props)(($this->visitAt)('2036-02-01 03:00:00'))['latest'])->toHaveCount(1);
});

it('D-179, ODONTO-04: entri yang sudah diganti tidak tampil di entries dan tidak ikut kondisi terakhir, kondisi kunjungan sebelumnya yang jadi dasar', function () {
    $first = ($this->visitAt)('2036-01-01 03:00:00');
    $second = ($this->visitAt)('2036-02-01 03:00:00');
    $current = ($this->visitAt)('2036-03-01 03:00:00');
    ($this->record)($first, 16, null, $this->caries, 'Dasar');
    OdontogramEntry::factory()->superseded()->create([
        'visit_id' => $second->id, 'patient_id' => $second->patient_id, 'tooth_number' => 16, 'surface' => null,
        'tooth_condition_id' => $this->filling->id, 'note' => 'Sudah diganti',
    ]);
    OdontogramEntry::factory()->superseded()->create([
        'visit_id' => $current->id, 'patient_id' => $current->patient_id, 'tooth_number' => 26, 'tooth_condition_id' => $this->filling->id,
    ]);
    ($this->record)($current, 36, null, $this->filling, 'Aktif');
    $props = ($this->props)($current);
    expect($props['latest'])->toBe([[...($this->row)(16, null, $this->caries, 'Dasar', 'Seluruh gigi'), 'recorded_on' => '2036-01-01T03:00:00.000000Z']])
        ->and($props['entries'])->toBe([($this->row)(36, null, $this->filling, 'Aktif', 'Seluruh gigi')]);
});

it('D-179: kunjungan yang seluruh entrinya sudah diganti tidak menjadi sumber kondisi terakhir', function () {
    $first = ($this->visitAt)('2036-01-01 03:00:00');
    $second = ($this->visitAt)('2036-02-01 03:00:00');
    ($this->record)($first, 11, null, $this->caries);
    OdontogramEntry::factory()->superseded()->create([
        'visit_id' => $second->id, 'patient_id' => $second->patient_id, 'tooth_number' => 12, 'tooth_condition_id' => $this->filling->id,
    ]);
    $latest = ($this->props)(($this->visitAt)('2036-03-01 03:00:00'))['latest'];
    expect(collect($latest)->pluck('tooth_number')->all())->toBe([11]);
});
