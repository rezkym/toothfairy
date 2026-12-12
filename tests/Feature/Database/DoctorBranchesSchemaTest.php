<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('SCHED-02: menyimpan kolom doctor_branches persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.4', function () {
    $columns = collect(Schema::getColumns('doctor_branches'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'is_active' => ['tinyint(1)', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('SCHED-02, domains/02-access-organization/data.md §4: doctor_branches memiliki unique pasangan dan foreign key restrict', function () {
    $indexes = collect(Schema::getIndexes('doctor_branches'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('doctor_branches'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'],
        'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'],
        'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'branch_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('SCHED-02: praktik dokter pada cabang aktif secara default', function () {
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    $doctorBranch = DoctorBranch::query()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id])->refresh();

    expect($doctorBranch->is_active)->toBeTrue()
        ->and($doctorBranch->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($doctorBranch->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('doctor_branches', ['id' => $doctorBranch->id, 'doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
});

it('domains/02-access-organization/data.md §5, D-74: factory membuat praktik dokter valid beserta dokter dan cabangnya', function () {
    $doctorBranch = DoctorBranch::factory()->create()->refresh();

    expect($doctorBranch->doctor()->firstOrFail())->toBeInstanceOf(Doctor::class)
        ->and($doctorBranch->branch()->firstOrFail())->toBeInstanceOf(Branch::class)
        ->and($doctorBranch->is_active)->toBeTrue();
    $this->assertDatabaseHas('doctor_branches', ['id' => $doctorBranch->id]);
});

it('SCHED-02, D-74: model melakukan cast boolean praktik nonaktif', function () {
    $doctorBranch = DoctorBranch::factory()->create(['is_active' => false])->refresh();

    expect($doctorBranch->is_active)->toBeFalse();
});

it('SCHED-02, D-74: relasi dokter cabang dua arah memuat pivot dan tidak menyaring praktik nonaktif', function () {
    $doctor = Doctor::factory()->create();
    $active = DoctorBranch::factory()->for($doctor)->create();
    $inactive = DoctorBranch::factory()->for($doctor)->create(['is_active' => false]);

    expect($doctor->branches()->pluck('branches.id')->all())
        ->toEqualCanonicalizing([$active->branch_id, $inactive->branch_id]);

    foreach ([$active, $inactive] as $doctorBranch) {
        $branch = $doctor->branches()->whereKey($doctorBranch->branch_id)->sole();
        $relatedDoctor = $branch->doctors()->sole();

        expect($relatedDoctor->is($doctor))->toBeTrue();
        foreach ([$branch->getRelation('pivot'), $relatedDoctor->getRelation('pivot')] as $pivot) {
            expect($pivot->getAttribute('id'))->toBe($doctorBranch->id)
                ->and((bool) $pivot->getAttribute('is_active'))->toBe($doctorBranch->is_active)
                ->and($pivot->getAttribute('created_at'))->toBeInstanceOf(CarbonImmutable::class)
                ->and($pivot->getAttribute('updated_at'))->toBeInstanceOf(CarbonImmutable::class);
        }
    }
});

it('SCHED-02, D-74: relasi many-to-many menulis timestamp pivot dari kedua arah', function () {
    $doctor = Doctor::factory()->create();
    $branches = Branch::factory()->count(2)->create();

    $doctor->branches()->attach($branches[0], ['is_active' => true]);
    $branches[1]->doctors()->attach($doctor, ['is_active' => false]);

    foreach (DoctorBranch::query()->get() as $doctorBranch) {
        expect($doctorBranch->created_at)->toBeInstanceOf(CarbonImmutable::class)
            ->and($doctorBranch->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    }
    $this->assertDatabaseCount('doctor_branches', 2);
    $this->assertDatabaseHas('doctor_branches', ['doctor_id' => $doctor->id, 'branch_id' => $branches[0]->id, 'is_active' => true]);
    $this->assertDatabaseHas('doctor_branches', ['doctor_id' => $doctor->id, 'branch_id' => $branches[1]->id, 'is_active' => false]);
});

it('domains/02-access-organization/data.md §1.4: menolak pasangan dokter dan cabang yang sama termasuk praktik nonaktif', function (bool $isActive) {
    $doctorBranch = DoctorBranch::factory()->create(['is_active' => $isActive]);

    expect(fn () => DoctorBranch::factory()->create([
        'doctor_id' => $doctorBranch->doctor_id,
        'branch_id' => $doctorBranch->branch_id,
    ]))->toThrow(UniqueConstraintViolationException::class);
})->with([true, false]);

it('SCHED-02, domains/02-access-organization/data.md §4: mengizinkan banyak cabang per dokter dan banyak dokter per cabang', function () {
    $doctorBranch = DoctorBranch::factory()->create();
    $otherBranch = DoctorBranch::factory()->create(['doctor_id' => $doctorBranch->doctor_id]);
    $otherDoctor = DoctorBranch::factory()->create(['branch_id' => $doctorBranch->branch_id]);

    expect($doctorBranch->doctor()->sole()->branches()->pluck('branches.id')->all())
        ->toEqualCanonicalizing([$doctorBranch->branch_id, $otherBranch->branch_id])
        ->and($doctorBranch->branch()->sole()->doctors()->pluck('doctors.id')->all())
        ->toEqualCanonicalizing([$doctorBranch->doctor_id, $otherDoctor->doctor_id]);
    $this->assertDatabaseCount('doctor_branches', 3);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.4: menolak praktik dengan dokter yang tidak ada', function () {
    $doctor = Doctor::factory()->create();
    $doctorId = $doctor->id;
    $doctor->delete();

    expect(fn () => DoctorBranch::factory()->create(['doctor_id' => $doctorId]))->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.4: menolak praktik dengan cabang yang tidak ada', function () {
    $branch = Branch::factory()->create();
    $branchId = $branch->id;
    $branch->delete();

    expect(fn () => DoctorBranch::factory()->create(['branch_id' => $branchId]))->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.4: menolak penghapusan dokter yang masih memiliki praktik di cabang', function () {
    $doctorBranch = DoctorBranch::factory()->create();
    $doctor = $doctorBranch->doctor()->firstOrFail();

    expect(fn () => $doctor->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('doctors', ['id' => $doctor->id]);
    $this->assertDatabaseHas('doctor_branches', ['id' => $doctorBranch->id]);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.4: menolak penghapusan cabang yang masih memiliki praktik dokter', function () {
    $doctorBranch = DoctorBranch::factory()->create();
    $branch = $doctorBranch->branch()->firstOrFail();

    expect(fn () => $branch->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    $this->assertDatabaseHas('doctor_branches', ['id' => $doctorBranch->id]);
});
