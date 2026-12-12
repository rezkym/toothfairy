<?php

use App\Actions\Patients\CreatePatient;
use App\Models\NumberSequence;
use App\Models\Patient;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

// D-547: No. RM buatan factory memakai penomoran aplikasi yang sama (DL-15, 03-data-model §5: satu mekanisme number_sequences;
// 06-clinical-records/spec.md §4.13: format RM-{tahun}-{5 digit}, kunci medical_record:{tahun}, tahun menurut zona klinik).

it('D-547: No. RM factory berformat RM-{tahun}-{5 digit} unik dan mengikuti urutan aplikasi dari 00001', function () {
    $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;

    $numbers = Patient::factory()->count(200)->create()->pluck('medical_record_number');

    expect($numbers->unique())->toHaveCount(200);
    foreach ($numbers as $number) {
        expect($number)->toMatch('/^RM-'.$year.'-\d{5}$/');
    }
    expect($numbers->all())->toBe(array_map(fn (int $sequence): string => sprintf('RM-%d-%05d', $year, $sequence), range(1, 200)));
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:'.$year, 'last_number' => 200]);
});

it('D-547: pasien factory lalu pasien dari CreatePatient tidak bentrok No. RM', function () {
    Patient::factory()->count(50)->create();

    $created = collect(range(1, 5))->map(fn (): Patient => app(CreatePatient::class)->handle([
        'name' => fake('id_ID')->name(),
        'phone' => '628'.fake('id_ID')->numerify('#########'),
    ]));

    expect($created->pluck('medical_record_number')->unique())->toHaveCount(5)
        ->and(Patient::query()->count())->toBe(55);
});

it('D-547, DL-15: pasien factory dan pasien aplikasi memakai satu urutan', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 10:00:00', 'UTC'));

    $fromFactory = Patient::factory()->count(3)->create()->pluck('medical_record_number')->all();
    $fromApplication = app(CreatePatient::class)->handle(['name' => 'Pasien Fiktif', 'phone' => '6281234567890']);

    expect($fromFactory)->toBe(['RM-2026-00001', 'RM-2026-00002', 'RM-2026-00003'])
        ->and($fromApplication->medical_record_number)->toBe('RM-2026-00004');
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 4]);
});

it('D-547, 06-clinical-records/spec.md §4.13: tahun No. RM factory menurut zona klinik, bukan zona server', function () {
    // 2026-12-31 20:00 UTC = 2027-01-01 03:00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 20:00:00', 'UTC'));

    $patient = Patient::factory()->create();

    expect($patient->medical_record_number)->toBe('RM-2027-00001');
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2027', 'last_number' => 1]);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'medical_record:2026']);
});

it('D-547: nomor eksplisit dari test dihormati, tidak memesan nomor, dan tidak memajukan urutan factory berikutnya', function () {
    $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;

    $explicit = Patient::factory()->create(['medical_record_number' => 'RM-2099-00007']);
    $automatic = Patient::factory()->create();

    expect($explicit->medical_record_number)->toBe('RM-2099-00007')
        ->and($automatic->medical_record_number)->toBe(sprintf('RM-%d-00001', $year));
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:'.$year, 'last_number' => 1]);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'medical_record:2099']);
});

it('D-547: make dan raw belum bernomor dan tidak memesan nomor sampai factory menyimpan', function () {
    $made = Patient::factory()->make();
    $raw = Patient::factory()->raw();

    expect($made->medical_record_number)->toBeNull()->and($raw['medical_record_number'])->toBeNull();
    expect(NumberSequence::query()->count())->toBe(0);
});
