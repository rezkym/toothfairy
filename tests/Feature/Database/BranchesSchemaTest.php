<?php

use App\Models\Branch;
use App\Models\Clinic;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('SCHED-01: menyimpan kolom branches persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.2', function () {
    $columns = collect(Schema::getColumns('branches'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'clinic_id' => ['bigint unsigned', false, null, false],
        'name' => ['varchar(150)', false, null, false],
        'address' => ['text', true, null, false],
        'contact_phone' => ['varchar(30)', true, null, false],
        'timezone' => ['varchar(64)', false, 'Asia/Jakarta', false],
        'is_active' => ['tinyint(1)', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('SCHED-01, domains/02-access-organization/data.md §4: branches memiliki indeks clinic_id dan foreign key restrict ke clinics', function () {
    $indexes = collect(Schema::getIndexes('branches'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('branches'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'],
        'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'],
        'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['clinic_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toBe([
        ['columns' => ['clinic_id'], 'foreign_table' => 'clinics', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('SCHED-01: membuat cabang tanpa alamat dengan default zona Jakarta dan aktif', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::query()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Uji'])->refresh();

    expect($branch->address)->toBeNull()
        ->and($branch->timezone)->toBe('Asia/Jakarta')
        ->and($branch->is_active)->toBeTrue()
        ->and($branch->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($branch->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('branches', ['id' => $branch->id, 'clinic_id' => $clinic->id]);
});

it('SCHED-01, domains/02-access-organization/data.md §5: factory membuat cabang valid beserta kliniknya', function () {
    $branch = Branch::factory()->create()->refresh();

    expect($branch->clinic()->firstOrFail())->toBeInstanceOf(Clinic::class)
        ->and($branch->name)->toBeString()->not->toBeEmpty()
        ->and(mb_strlen($branch->name))->toBeLessThanOrEqual(150)
        ->and($branch->timezone)->toBe('Asia/Jakarta')
        ->and($branch->is_active)->toBeTrue();
    $this->assertDatabaseHas('branches', ['id' => $branch->id, 'clinic_id' => $branch->clinic_id]);
});

it('SCHED-01: model menyimpan alamat, zona cabang, dan cast boolean nonaktif', function () {
    $clinic = Clinic::factory()->create();
    $branch = Branch::query()->create([
        'clinic_id' => $clinic->id,
        'name' => 'Cabang Uji',
        'address' => 'Jalan Uji 10',
        'timezone' => 'Asia/Makassar',
        'is_active' => false,
    ])->refresh();

    expect($branch->address)->toBe('Jalan Uji 10')
        ->and($branch->timezone)->toBe('Asia/Makassar')
        ->and($branch->is_active)->toBeFalse()
        ->and($branch->clinic()->firstOrFail()->is($clinic))->toBeTrue();
});

it('SCHED-01, 03-data-model.md §1: menolak cabang yang mengacu ke klinik yang tidak ada', function () {
    $clinic = Clinic::factory()->create();
    $clinicId = $clinic->id;
    $clinic->delete();

    expect(fn () => Branch::factory()->create(['clinic_id' => $clinicId]))->toThrow(QueryException::class);
});

it('SCHED-01, 03-data-model.md §1: menolak penghapusan klinik yang masih memiliki cabang', function () {
    $branch = Branch::factory()->create();
    $clinic = $branch->clinic()->firstOrFail();

    expect(fn () => $clinic->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('clinics', ['id' => $clinic->id]);
    $this->assertDatabaseHas('branches', ['id' => $branch->id]);
});
