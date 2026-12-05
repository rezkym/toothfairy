<?php

use App\Actions\Patients\CreatePatient;
use App\Models\Patient;
use App\Support\ClinicClock;

// FIX-RM-FACTORY (D-146): No. RM buatan factory tidak boleh bentrok dengan nomor urut produksi
// (05 §4.7: unik; format RM-{tahun}-{5 digit}; CreatePatient memakai key medical_record:{tahun}).

it('D-146: No. RM factory berformat RM-{tahun}-{5 digit} dan berada di ruang angka tinggi (>= 50000)', function () {
    $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;

    $numbers = Patient::factory()->count(200)->create()->pluck('medical_record_number');

    expect($numbers->unique())->toHaveCount(200);
    foreach ($numbers as $number) {
        expect($number)->toMatch('/^RM-'.$year.'-\d{5}$/');
        expect((int) substr($number, -5))->toBeGreaterThanOrEqual(50000, "No. RM {$number} masuk ruang nomor urut produksi");
    }
});

it('D-146: pasien factory lalu pasien dari CreatePatient tidak bentrok No. RM', function () {
    Patient::factory()->count(50)->create();

    $created = collect(range(1, 5))->map(fn (): Patient => app(CreatePatient::class)->handle([
        'name' => fake('id_ID')->name(),
        'phone' => '628'.fake('id_ID')->numerify('#########'),
    ]));

    expect($created->pluck('medical_record_number')->unique())->toHaveCount(5)
        ->and(Patient::query()->count())->toBe(55);
});
