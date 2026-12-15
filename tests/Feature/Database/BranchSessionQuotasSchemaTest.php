<?php

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

/*
| Skema kuota sesi per cabang (PK-29, D-624; domains/11-admin-settings/data.md §1.B): kolom, tipe, null, indeks unik, FK restrict,
| relasi Branch::sessionQuota dan factory.
*/

it('D-624: branch_session_quotas memuat kolom, tipe, dan null persis data.md', function () {
    $columns = collect(Schema::getColumns('branch_session_quotas'))->keyBy('name')->all();

    expect(array_keys($columns))->toBe(['id', 'branch_id', 'initial_capacity', 'max_capacity', 'updated_by_user_id', 'created_at', 'updated_at'])
        ->and($columns['branch_id']['nullable'])->toBeFalse()
        ->and($columns['initial_capacity']['type'])->toBe('smallint unsigned')
        ->and($columns['initial_capacity']['nullable'])->toBeFalse()
        ->and($columns['max_capacity']['type'])->toBe('smallint unsigned')
        ->and($columns['max_capacity']['nullable'])->toBeFalse()
        ->and($columns['updated_by_user_id']['nullable'])->toBeTrue()
        ->and($columns['created_at']['nullable'])->toBeTrue()
        ->and($columns['updated_at']['nullable'])->toBeTrue();
});

it('D-624: satu baris per cabang lewat indeks unik branch_id', function () {
    $unique = collect(Schema::getIndexes('branch_session_quotas'))->first(fn (array $index): bool => $index['unique'] && ! $index['primary']);
    expect($unique['columns'])->toBe(['branch_id']);

    $branch = Branch::factory()->create();
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id]);

    expect(fn () => BranchSessionQuota::factory()->create(['branch_id' => $branch->id]))->toThrow(QueryException::class);
});

it('D-624: semua FK memakai aksi hapus restrict', function () {
    $foreignKeys = collect(Schema::getForeignKeys('branch_session_quotas'))
        ->mapWithKeys(fn (array $fk): array => [$fk['columns'][0] => [$fk['foreign_table'], $fk['on_delete']]])->all();

    expect($foreignKeys)->toBe(['branch_id' => ['branches', 'restrict'], 'updated_by_user_id' => ['users', 'restrict']]);

    $quota = BranchSessionQuota::factory()->create(['updated_by_user_id' => User::factory()->create()->id]);
    expect(fn () => Branch::query()->whereKey($quota->branch_id)->delete())->toThrow(QueryException::class)
        ->and(fn () => User::query()->whereKey($quota->updated_by_user_id)->delete())->toThrow(QueryException::class);
});

it('D-624: relasi Branch::sessionQuota dan updatedBy; factory membuat baris valid tanpa pengubah', function () {
    $quota = BranchSessionQuota::factory()->create()->refresh();

    expect($quota->branch->sessionQuota->is($quota))->toBeTrue()
        ->and($quota->initial_capacity)->toBeInt()->toBeGreaterThanOrEqual(1)
        ->and($quota->max_capacity)->toBeInt()->toBeGreaterThanOrEqual($quota->initial_capacity)
        ->and($quota->updated_by_user_id)->toBeNull()
        ->and($quota->updatedBy)->toBeNull();

    $editor = User::factory()->create();
    $quota->update(['updated_by_user_id' => $editor->id]);
    expect($quota->refresh()->updatedBy->is($editor))->toBeTrue();
});
