<?php

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('ACCESS-03: menyimpan kolom doctor_assistant_invites persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.6', function () {
    $columns = collect(Schema::getColumns('doctor_assistant_invites'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'created_by_user_id' => ['bigint unsigned', false, null, false],
        'code_hash' => ['char(64)', false, null, false],
        'expires_at' => ['timestamp', false, null, false],
        'max_uses' => ['smallint unsigned', false, null, false],
        'used_count' => ['smallint unsigned', false, '0', false],
        'status' => ['varchar(20)', false, 'pending', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('ACCESS-03: undangan memiliki unique hash dan foreign key restrict sesuai domains/02-access-organization/data.md §1.6', function () {
    $indexes = collect(Schema::getIndexes('doctor_assistant_invites'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('doctor_assistant_invites'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['code_hash'], 'unique' => true, 'primary' => false],
        ['columns' => ['doctor_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['created_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/02-access-organization/data.md §1.6: undangan baru pending dengan used_count nol dari default database', function () {
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    $expiresAt = CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC');
    $invite = DoctorAssistantInvite::query()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'created_by_user_id' => $doctor->user_id,
        'code_hash' => hash('sha256', 'kode-uji'), 'expires_at' => $expiresAt,
        'max_uses' => config('clinic.invite_max_uses'),
    ])->refresh();

    expect($invite->status)->toBe(InviteStatus::Pending)
        ->and($invite->used_count)->toBe(0)
        ->and($invite->max_uses)->toBe(1)
        ->and($invite->expires_at)->toBeInstanceOf(CarbonImmutable::class)->toEqual($expiresAt)
        ->and($invite->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($invite->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('domains/02-access-organization/spec.md §6.4: cast semua status undangan dan jumlah pemakaian', function (InviteStatus $status) {
    $invite = DoctorAssistantInvite::factory()->create(['status' => $status, 'used_count' => 1])->refresh();

    expect($invite->status)->toBe($status)->and($invite->used_count)->toBe(1);
    $this->assertDatabaseHas('doctor_assistant_invites', ['id' => $invite->id, 'status' => $status->value]);
})->with(InviteStatus::cases());

it('D-23, D-75: factory undangan memakai config masa berlaku dan pembuat dokter pemilik', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    config(['clinic.invite_valid_days_default' => 12]);
    $invites = DoctorAssistantInvite::factory()->count(2)->create();

    foreach ($invites as $invite) {
        $invite->refresh();
        expect($invite->doctor()->sole())->toBeInstanceOf(Doctor::class)
            ->and($invite->branch()->sole())->toBeInstanceOf(Branch::class)
            ->and($invite->createdByUser()->sole()->id)->toBe($invite->doctor()->sole()->user_id)
            ->and($invite->createdByUser()->sole()->hasRole('doctor'))->toBeTrue()
            ->and($invite->expires_at)->toEqual(now()->addDays(12))
            ->and($invite->max_uses)->toBe(config('clinic.invite_max_uses'))
            ->and($invite->used_count)->toBe(0)
            ->and($invite->status)->toBe(InviteStatus::Pending)
            ->and($invite->code_hash)->toMatch('/^[a-f0-9]{64}$/');
    }
    expect($invites[0]->code_hash)->not->toBe($invites[1]->code_hash);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
});

it('domains/02-access-organization/data.md §1.6: menolak hash undangan duplikat', function () {
    $invite = DoctorAssistantInvite::factory()->create();

    expect(fn () => DoctorAssistantInvite::factory()->create(['code_hash' => $invite->code_hash]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.6: menolak foreign key undangan yang tidak ada', function (string $column) {
    $parent = match ($column) {
        'doctor_id' => Doctor::factory()->create(),
        'branch_id' => Branch::factory()->create(),
        'created_by_user_id' => User::factory()->create(),
    };
    $parentId = $parent->id;
    $parent->delete();

    $attributes = ['created_by_user_id' => User::factory()->create()->id, $column => $parentId];

    expect(fn () => DoctorAssistantInvite::factory()->create($attributes))->toThrow(QueryException::class);
})->with(['doctor_id', 'branch_id', 'created_by_user_id']);

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.6: mencegah penghapusan induk undangan', function (string $relation) {
    $invite = DoctorAssistantInvite::factory()->create();
    $parent = $invite->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('doctor_assistant_invites', ['id' => $invite->id]);
})->with(['doctor', 'branch', 'createdByUser']);
