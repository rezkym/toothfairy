<?php

use App\Actions\Patients\CreatePatient;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\NumberSequence;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 10:00:00', 'UTC'));
});

it('AUTH-17: memberi No. RM pertama berformat RM-YYYY-NNNNN pada pasien offline', function () {
    $patient = app(CreatePatient::class)->handle([
        'name' => 'Pasien Fiktif',
        'phone' => '6281234567890',
    ]);

    expect($patient)->toBeInstanceOf(Patient::class)
        ->medical_record_number->toBe('RM-2026-00001');
    $this->assertDatabaseHas('patients', [
        'id' => $patient->id,
        'medical_record_number' => 'RM-2026-00001',
        'name' => 'Pasien Fiktif',
        'phone' => '6281234567890',
        'account_user_id' => null,
        'relationship_to_account' => null,
        'created_by_user_id' => null,
    ]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 1]);
});

it('domains/06-clinical-records/spec.md §4.13: mempertahankan lima digit dan menambah digit setelah 99.999', function (int $lastNumber, string $expectedNumber) {
    NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => $lastNumber]);

    $patient = app(CreatePatient::class)->handle(['name' => 'Pasien Fiktif']);

    expect($patient->medical_record_number)->toBe($expectedNumber);
    $this->assertDatabaseHas('patients', ['id' => $patient->id, 'medical_record_number' => $expectedNumber]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => $lastNumber + 1]);
})->with([
    'nomor lima digit terakhir' => [99998, 'RM-2026-99999'],
    'nomor enam digit pertama' => [99999, 'RM-2026-100000'],
]);

it('D-56, domains/06-clinical-records/spec.md §4.13: mengganti tahun tepat pukul 00.00 WIB tanpa mengubah No. RM lama', function () {
    NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => 41]);
    $this->travelTo(CarbonImmutable::parse('2026-12-31 16:59:59', 'UTC'));
    $previousPatient = app(CreatePatient::class)->handle(['name' => 'Pasien Sebelum Tahun Baru']);

    $this->travelTo(CarbonImmutable::parse('2026-12-31 17:00:00', 'UTC'));
    $newPatient = app(CreatePatient::class)->handle(['name' => 'Pasien Tahun Baru']);

    expect($previousPatient->refresh()->medical_record_number)->toBe('RM-2026-00042')
        ->and($newPatient->medical_record_number)->toBe('RM-2027-00001');
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 42]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2027', 'last_number' => 1]);
});

it('AUTH-17, domains/01-auth-account/data.md §1: menyimpan identitas pasien dari nilai tervalidasi', function () {
    $owner = User::factory()->create();
    $creator = User::factory()->create();
    $attributes = [
        'account_user_id' => $owner->id,
        'name' => 'Pasien Keluarga Fiktif',
        'phone' => '6281234567890',
        'relationship_to_account' => FamilyRelationship::Child,
        'nik' => '1234567890123456',
        'birth_date' => '2015-03-20',
        'gender' => Gender::Female,
        'address' => 'Alamat Uji',
        'created_by_user_id' => $creator->id,
    ];

    $patient = app(CreatePatient::class)->handle($attributes);

    $this->assertDatabaseHas('patients', [
        ...$attributes,
        'id' => $patient->id,
        'medical_record_number' => 'RM-2026-00001',
        'relationship_to_account' => FamilyRelationship::Child->value,
        'gender' => Gender::Female->value,
    ]);
    expect($patient->relationship_to_account)->toBe(FamilyRelationship::Child)
        ->and($patient->gender)->toBe(Gender::Female);
});

it('AUTH-17: selalu memakai No. RM otomatis meskipun ada nomor dalam masukan', function () {
    $patient = app(CreatePatient::class)->handle([
        'name' => 'Pasien Fiktif',
        'medical_record_number' => 'RM-2026-54321',
    ]);

    expect($patient->medical_record_number)->toBe('RM-2026-00001');
    $this->assertDatabaseMissing('patients', ['medical_record_number' => 'RM-2026-54321']);
});

it('domains/06-clinical-records/data.md §2: membatalkan reservasi nomor ketika insert pasien gagal', function (?int $lastNumber) {
    if ($lastNumber !== null) {
        NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => $lastNumber]);
    }

    expect(fn () => app(CreatePatient::class)->handle(['name' => null]))->toThrow(QueryException::class);

    $this->assertDatabaseCount('patients', 0);
    if ($lastNumber === null) {
        $this->assertDatabaseMissing('number_sequences', ['key' => 'medical_record:2026']);

        return;
    }

    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => $lastNumber]);
})->with([
    'urutan baru' => [null],
    'urutan sudah ada' => [41],
]);
