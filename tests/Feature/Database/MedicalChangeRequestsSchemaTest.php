<?php

use App\Enums\ChangeRequestStatus;
use App\Models\MedicalChangeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('MED-04: kolom medical_change_requests persis domains/06-clinical-records/data.md §1.4 dan 03-data-model.md §1', function () {
    $columns = collect(Schema::getColumns('medical_change_requests'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'medical_record_id' => ['bigint unsigned', false, null, false],
        'requested_by_user_id' => ['bigint unsigned', false, null, false],
        'reviewed_by_user_id' => ['bigint unsigned', true, null, false],
        'base_version' => ['int unsigned', false, null, false],
        'before_values' => ['json', false, null, false],
        'proposed_values' => ['json', false, null, false],
        'reason' => ['text', false, null, false],
        'status' => ['varchar(20)', false, 'pending', false],
        'review_note' => ['text', true, null, false],
        'reviewed_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('MED-04: indeks dan FK restrict medical_change_requests persis domains/06-clinical-records/data.md §1.4', function () {
    $indexes = collect(Schema::getIndexes('medical_change_requests'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('medical_change_requests'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['medical_record_id', 'status'], 'unique' => false, 'primary' => false],
        ['columns' => ['requested_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['reviewed_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['medical_record_id'], 'foreign_table' => 'medical_records', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['requested_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['reviewed_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('03-data-model.md §1: FK MedicalChangeRequest menolak referensi yang tidak ada', function (string $column, string $table) {
    $attributes = MedicalChangeRequest::factory()->raw();
    $attributes[$column] = (int) DB::table($table)->max('id') + 1;

    expect(fn () => MedicalChangeRequest::query()->create($attributes))->toThrow(QueryException::class);
})->with([['medical_record_id', 'medical_records'], ['requested_by_user_id', 'users'], ['reviewed_by_user_id', 'users']]);

it('MED-04, D-164: factory request valid, default pending, JSON array dan reviewer opsional', function () {
    $request = MedicalChangeRequest::factory()->create()->refresh();
    $record = $request->medicalRecord()->sole();
    expect($request->base_version)->toBe($record->version)
        ->and($request->requestedByUser()->sole())->toBeInstanceOf(User::class)
        ->and($request->reviewedByUser()->first())->toBeNull()
        ->and($request->review_note)->toBeNull()
        ->and($request->reviewed_at)->toBeNull()
        ->and($request->before_values)->toBe(['diagnosis' => 'Diagnosis awal fiktif'])
        ->and($request->proposed_values)->toBe(['diagnosis' => 'Diagnosis usulan fiktif']);
    $attributes = $request->getAttributes();
    unset($attributes['id'], $attributes['created_at'], $attributes['updated_at'], $attributes['status']);
    $defaultRequest = MedicalChangeRequest::query()->create($attributes)->refresh();
    expect($defaultRequest->status)->toBe(ChangeRequestStatus::Pending);

    foreach (ChangeRequestStatus::cases() as $status) {
        $request->update(['status' => $status, 'reviewed_by_user_id' => $request->requested_by_user_id,
            'review_note' => 'Ulasan fiktif', 'reviewed_at' => '2026-11-12 01:00:00']);
        expect($request->refresh()->status)->toBe($status)
            ->and($request->reviewed_at)->toBeInstanceOf(CarbonImmutable::class)
            ->and($request->reviewedByUser()->sole()->id)->toBe($request->requested_by_user_id);
    }
});

it('MED-04: base_version JSON dan alasan wajib diisi', function (string $column) {
    expect(fn () => MedicalChangeRequest::factory()->create([$column => null]))->toThrow(QueryException::class);
})->with(['base_version', 'before_values', 'proposed_values', 'reason', 'status']);

it('03-data-model.md §1: FK MedicalChangeRequest melindungi induknya', function (string $relation) {
    $record = MedicalChangeRequest::factory()->create(['reviewed_by_user_id' => User::factory()->create()->id]);
    $parent = $record->{$relation}()->sole();
    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertModelExists($record);
})->with(['medicalRecord', 'requestedByUser', 'reviewedByUser']);
