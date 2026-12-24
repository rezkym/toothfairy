<?php

use App\Models\Branch;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tabel `treatments`: domains/06-clinical-records/data.md §6.1 dan §6.2. Baris disisipkan langsung agar yang diuji hanya penjaga database.
*/

function insertTreatmentRow(string $name, ?int $branchId = null, bool $active = true): void
{
    DB::table('treatments')->insert([
        'code' => null, 'branch_id' => $branchId, 'name' => $name, 'sort_order' => 0, 'is_active' => $active,
    ]);
}

it('D-997, data.md §6.1: kolom treatments persis', function () {
    $columns = collect(Schema::getColumns('treatments'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect(array_keys($columns))->toBe(['id', 'code', 'branch_id', 'name', 'sort_order', 'is_active', 'active_scope', 'created_at', 'updated_at'])
        ->and($columns)->toMatchArray([
            'id' => ['bigint unsigned', false, null, true],
            'code' => ['varchar(40)', true, null, false],
            'branch_id' => ['bigint unsigned', true, null, false],
            'name' => ['varchar(100)', false, null, false],
            'sort_order' => ['smallint unsigned', false, null, false],
            'is_active' => ['tinyint(1)', false, '1', false],
            'created_at' => ['timestamp', true, null, false],
            'updated_at' => ['timestamp', true, null, false],
        ])
        ->and(array_slice($columns['active_scope'], 0, 2))->toBe(['bigint unsigned', true]);

    expect(collect(Schema::getColumns('treatments'))->firstWhere('name', 'active_scope')['generation'])->toMatchArray(['type' => 'virtual']);
    expect(collect(Schema::getColumns('treatments'))->firstWhere('name', 'name')['collation'])->toBe('utf8mb4_unicode_ci');
});

it('D-997, D-1000, data.md §6.1: indeks unik code dan (active_scope, name); FK branch menolak hapus', function () {
    $unique = collect(Schema::getIndexes('treatments'))->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'])
        ->pluck('columns')->all();
    $foreignKeys = collect(Schema::getForeignKeys('treatments'))->map(fn (array $key): array => [
        $key['columns'], $key['foreign_table'], $key['foreign_columns'], $key['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([['code'], ['active_scope', 'name']], $unique);
    expect($foreignKeys)->toBe([[['branch_id'], 'branches', ['id'], 'restrict']]);
});

it('data.md §6.2: cabang yang punya tindakan tidak dapat dihapus', function () {
    $branch = Branch::factory()->create();
    insertTreatmentRow('Paket scaling anak', $branch->id);

    expect(fn () => DB::table('branches')->where('id', $branch->id)->delete())->toThrow(QueryException::class);
});

it('D-997, data.md §6.2: dua tindakan aktif semua cabang bernama sama ditolak database, juga bila beda huruf', function (string $second) {
    insertTreatmentRow('Paket keluarga');

    expect(fn () => insertTreatmentRow($second))->toThrow(UniqueConstraintViolationException::class);
})->with(['Paket keluarga', 'PAKET KELUARGA']);

it('D-997, data.md §6.2: dua tindakan aktif satu cabang bernama sama ditolak database, juga bila beda huruf', function (string $second) {
    $branch = Branch::factory()->create();
    insertTreatmentRow('Paket scaling anak', $branch->id);

    expect(fn () => insertTreatmentRow($second, $branch->id))->toThrow(UniqueConstraintViolationException::class);
})->with(['Paket scaling anak', 'paket SCALING anak']);

it('data.md §6.2: baris nonaktif boleh bernama sama dan dua cabang boleh memakai nama sama', function () {
    [$timur, $barat] = Branch::factory()->count(2)->create()->all();

    insertTreatmentRow('Paket keluarga');
    insertTreatmentRow('Paket keluarga', null, false);
    insertTreatmentRow('paket keluarga', null, false);
    insertTreatmentRow('Paket anak', $timur->id);
    insertTreatmentRow('Paket anak', $barat->id);
    insertTreatmentRow('Paket anak', $timur->id, false);

    expect(DB::table('treatments')->count())->toBe(6);
});
