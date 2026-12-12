<?php

use App\Enums\DelegationStatus;
use App\Enums\MedicalRecordField;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('ACCESS-10, D-25, D-38: menyimpan kolom medical_edit_delegations persis domains/06-clinical-records/data.md §1.5', function () {
    $columns = collect(Schema::getColumns('medical_edit_delegations'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'assistant_user_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'allowed_fields' => ['json', false, null, false],
        'can_manage_visibility' => ['tinyint(1)', false, '0', false],
        'valid_until' => ['datetime', false, null, false],
        'status' => ['varchar(20)', false, 'active', false],
        'revoked_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('ACCESS-10: delegasi memiliki index assistant doctor status dan foreign key restrict', function () {
    $indexes = collect(Schema::getIndexes('medical_edit_delegations'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('medical_edit_delegations'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['assistant_user_id', 'doctor_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['assistant_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('D-25, domains/06-clinical-records/data.md §1.5: delegasi baru aktif tanpa izin visibilitas dari default database', function () {
    $validUntil = CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC');
    $delegation = MedicalEditDelegation::query()->create([
        'doctor_id' => Doctor::factory()->create()->id, 'assistant_user_id' => User::factory()->create()->id,
        'branch_id' => Branch::factory()->create()->id, 'allowed_fields' => [MedicalRecordField::Diagnosis->value],
        'valid_until' => $validUntil,
    ])->refresh();

    expect($delegation->status)->toBe(DelegationStatus::Active)
        ->and($delegation->can_manage_visibility)->toBeFalse()
        ->and($delegation->revoked_at)->toBeNull()
        ->and($delegation->valid_until)->toBeInstanceOf(CarbonImmutable::class)->toEqual($validUntil)
        ->and($delegation->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($delegation->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('D-75, domains/06-clinical-records/data.md §5: factory delegasi menghasilkan diagnosis besok dan asisten tanpa assignment otomatis', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    $delegation = MedicalEditDelegation::factory()->create()->refresh();

    expect($delegation->doctor()->sole())->toBeInstanceOf(Doctor::class)
        ->and($delegation->branch()->sole())->toBeInstanceOf(Branch::class)
        ->and($delegation->assistantUser()->sole()->hasRole('assistant'))->toBeTrue()
        ->and($delegation->allowed_fields)->toBe([MedicalRecordField::Diagnosis->value])
        ->and($delegation->valid_until)->toEqual(now()->addDay())
        ->and($delegation->status)->toBe(DelegationStatus::Active)
        ->and($delegation->can_manage_visibility)->toBeFalse()
        ->and($delegation->revoked_at)->toBeNull();
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
});

it('domains/06-clinical-records/spec.md §6, D-25: cast semua status delegasi tanggal pencabutan dan boolean', function (DelegationStatus $status) {
    $revokedAt = CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC');
    $delegation = MedicalEditDelegation::factory()->create([
        'status' => $status, 'can_manage_visibility' => true, 'revoked_at' => $revokedAt,
    ])->refresh();

    expect($delegation->status)->toBe($status)
        ->and($delegation->can_manage_visibility)->toBeTrue()
        ->and($delegation->revoked_at)->toBeInstanceOf(CarbonImmutable::class)->toEqual($revokedAt);
    $this->assertDatabaseHas('medical_edit_delegations', ['id' => $delegation->id, 'status' => $status->value]);
})->with(DelegationStatus::cases());

it('D-36, domains/06-clinical-records/data.md §1.5: cast allowed_fields sebagai array JSON termasuk odontogram dan izin tampilan saja', function (array $fields, bool $canManageVisibility) {
    $delegation = MedicalEditDelegation::factory()->create([
        'allowed_fields' => $fields, 'can_manage_visibility' => $canManageVisibility,
    ])->refresh();

    expect($delegation->allowed_fields)->toBe($fields)
        ->and($delegation->can_manage_visibility)->toBe($canManageVisibility);
})->with([
    'semua field delegasi' => [['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram'], false],
    'izin tampilan saja' => [[], true],
]);

it('D-38, domains/06-clinical-records/data.md §1.5: menolak delegasi tanpa tanggal berakhir', function () {
    expect(fn () => MedicalEditDelegation::factory()->create(['valid_until' => null]))->toThrow(QueryException::class);
});

it('domains/06-clinical-records/data.md §1.5: delegasi pada scope yang sama tidak diberi unique tambahan', function () {
    $delegation = MedicalEditDelegation::factory()->create();
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $delegation->doctor_id, 'assistant_user_id' => $delegation->assistant_user_id, 'branch_id' => $delegation->branch_id,
    ]);

    $this->assertDatabaseCount('medical_edit_delegations', 2);
});

it('03-data-model.md §1 dan domains/06-clinical-records/data.md §1.5: menolak foreign key delegasi yang tidak ada', function (string $column) {
    $parent = match ($column) {
        'doctor_id' => Doctor::factory()->create(),
        'branch_id' => Branch::factory()->create(),
        'assistant_user_id' => User::factory()->create(),
    };
    $parentId = $parent->id;
    $parent->delete();

    expect(fn () => MedicalEditDelegation::factory()->create([$column => $parentId]))->toThrow(QueryException::class);
})->with(['doctor_id', 'branch_id', 'assistant_user_id']);

it('03-data-model.md §1 dan domains/06-clinical-records/data.md §1.5: mencegah penghapusan induk delegasi', function (string $relation) {
    $delegation = MedicalEditDelegation::factory()->create();
    $parent = $delegation->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('medical_edit_delegations', ['id' => $delegation->id]);
})->with(['doctor', 'branch', 'assistantUser']);
