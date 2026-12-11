<?php

use App\Models\Branch;
use App\Models\Clinic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

it('SCHED-01, DL-27: menyimpan kolom clinics persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.1 tanpa status', function () {
    $columns = collect(Schema::getColumns('clinics'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'name' => ['varchar(150)', false, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('SCHED-01: clinics hanya memiliki primary key tanpa foreign key sesuai domains/02-access-organization/data.md §1.1', function () {
    $indexes = collect(Schema::getIndexes('clinics'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();

    expect($indexes)->toBe([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
    ])->and(Schema::getForeignKeys('clinics'))->toBe([]);
});

it('SCHED-01, domains/02-access-organization/data.md §5: factory dan model menyimpan klinik valid', function () {
    $clinic = Clinic::factory()->create()->refresh();

    expect($clinic->name)->toBeString()->not->toBeEmpty()
        ->and(mb_strlen($clinic->name))->toBeLessThanOrEqual(150)
        ->and($clinic->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($clinic->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('clinics', ['id' => $clinic->id, 'name' => $clinic->name]);

    $namedClinic = Clinic::query()->create(['name' => 'Klinik Uji']);
    $this->assertDatabaseHas('clinics', ['id' => $namedClinic->id, 'name' => 'Klinik Uji']);
});

it('SCHED-01, domains/02-access-organization/data.md §4: satu klinik memiliki banyak cabang melalui relasi branches', function () {
    $clinic = Clinic::factory()->create();
    $branches = Branch::factory()->count(2)->for($clinic)->create();
    Branch::factory()->create();

    expect($clinic->branches()->pluck('id')->all())->toEqualCanonicalizing($branches->modelKeys());
});
