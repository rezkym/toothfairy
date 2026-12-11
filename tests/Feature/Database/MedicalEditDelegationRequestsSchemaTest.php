<?php

use App\Enums\DelegationRequestStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('D-32/D-38, domains/06-clinical-records/data.md §1.6: kolom medical_edit_delegation_requests persis kontrak', function () {
    $columns = collect(Schema::getColumns('medical_edit_delegation_requests'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();
    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'assistant_user_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'requested_fields' => ['json', false, null, false],
        'requested_valid_until' => ['datetime', false, null, false],
        'can_manage_visibility' => ['tinyint(1)', false, '0', false],
        'reason' => ['text', false, null, false],
        'status' => ['varchar(20)', false, 'pending', false],
        'reviewed_by_user_id' => ['bigint unsigned', true, null, false],
        'review_note' => ['text', true, null, false],
        'reviewed_at' => ['datetime', true, null, false],
        'medical_edit_delegation_id' => ['bigint unsigned', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('D-32, 03-data-model.md §1 dan domains/06-clinical-records/data.md §1.6: index non unique dan lima FK restrict persis kontrak', function () {
    $indexes = collect(Schema::getIndexes('medical_edit_delegation_requests'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['assistant_user_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['reviewed_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['medical_edit_delegation_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $foreignKeys = collect(Schema::getForeignKeys('medical_edit_delegation_requests'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['assistant_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['reviewed_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['medical_edit_delegation_id'], 'foreign_table' => 'medical_edit_delegations', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('D-32, 03-data-model.md §1: FK permintaan delegasi menolak referensi hilang', function (string $column, string $table) {
    $attributes = MedicalEditDelegationRequest::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1000;
    expect(fn () => MedicalEditDelegationRequest::query()->create($attributes))->toThrow(QueryException::class);
})->with([
    ['doctor_id', 'doctors'], ['assistant_user_id', 'users'], ['branch_id', 'branches'],
    ['reviewed_by_user_id', 'users'], ['medical_edit_delegation_id', 'medical_edit_delegations'],
]);

it('D-32/D-38: factory cast relasi dan default permintaan cocok domains/06-clinical-records/data.md §1.6 dan domains/06-clinical-records/spec.md §6', function () {
    $request = MedicalEditDelegationRequest::factory()->create()->refresh();
    expect($request->doctor()->sole())->toBeInstanceOf(Doctor::class)
        ->and($request->assistantUser()->sole()->hasRole('assistant'))->toBeTrue()
        ->and($request->branch()->sole())->toBeInstanceOf(Branch::class)
        ->and($request->requested_fields)->toBe(['diagnosis'])->and($request->can_manage_visibility)->toBeFalse()
        ->and($request->requested_valid_until)->toBeInstanceOf(CarbonImmutable::class)
        ->and($request->requested_valid_until->isFuture())->toBeTrue()
        ->and($request->status)->toBe(DelegationRequestStatus::Pending)
        ->and($request->reviewedByUser()->first())->toBeNull()->and($request->medicalEditDelegation()->first())->toBeNull()
        ->and($request->review_note)->toBeNull()->and($request->reviewed_at)->toBeNull();
    $attributes = $request->getAttributes();
    unset($attributes['id'], $attributes['created_at'], $attributes['updated_at'], $attributes['status'], $attributes['can_manage_visibility']);
    $default = MedicalEditDelegationRequest::query()->create($attributes)->refresh();
    expect($default->status)->toBe(DelegationRequestStatus::Pending)->and($default->can_manage_visibility)->toBeFalse();
    $delegation = MedicalEditDelegation::factory()->create();
    $reviewer = User::factory()->create();
    $request->update([
        'requested_fields' => [], 'can_manage_visibility' => true, 'status' => DelegationRequestStatus::Approved,
        'reviewed_by_user_id' => $reviewer->id, 'review_note' => 'Catatan fiktif',
        'reviewed_at' => '2026-11-12 01:00:00', 'medical_edit_delegation_id' => $delegation->id,
    ]);
    expect($request->refresh()->requested_fields)->toBe([])->and($request->can_manage_visibility)->toBeTrue()
        ->and($request->reviewed_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($request->reviewedByUser()->sole()->id)->toBe($reviewer->id)
        ->and($request->medicalEditDelegation()->sole()->id)->toBe($delegation->id)
        ->and(array_map(fn (DelegationRequestStatus $status): array => [$status->value, $status->label()], DelegationRequestStatus::cases()))
        ->toBe([['pending', 'Menunggu'], ['approved', 'Disetujui'], ['rejected', 'Ditolak']]);
});

it('D-32/D-38, domains/06-clinical-records/data.md §1.6: kolom wajib menolak null', function (string $column) {
    expect(fn () => MedicalEditDelegationRequest::factory()->create([$column => null]))->toThrow(QueryException::class);
})->with(['doctor_id', 'assistant_user_id', 'branch_id', 'requested_fields', 'requested_valid_until', 'can_manage_visibility', 'reason', 'status']);

it('D-32, 03-data-model.md §1: FK permintaan melindungi induknya', function (string $relation) {
    $request = MedicalEditDelegationRequest::factory()->create([
        'reviewed_by_user_id' => User::factory()->create()->id, 'medical_edit_delegation_id' => MedicalEditDelegation::factory()->create()->id,
    ]);
    expect(fn () => $request->{$relation}()->sole()->delete())->toThrow(QueryException::class);
    $this->assertModelExists($request);
})->with(['doctor', 'assistantUser', 'branch', 'reviewedByUser', 'medicalEditDelegation']);
