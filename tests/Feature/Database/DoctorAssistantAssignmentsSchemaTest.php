<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('ACCESS-04: menyimpan kolom doctor_assistant_assignments persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.7', function () {
    $columns = collect(Schema::getColumns('doctor_assistant_assignments'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'doctor_id' => ['bigint unsigned', false, null, false],
        'assistant_user_id' => ['bigint unsigned', false, null, false],
        'branch_id' => ['bigint unsigned', false, null, false],
        'doctor_assistant_invite_id' => ['bigint unsigned', true, null, false],
        'status' => ['varchar(30)', false, 'pending_configuration', false],
        'configured_at' => ['timestamp', true, null, false],
        'revoked_at' => ['timestamp', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('ACCESS-04: assignment memiliki unique tiga kolom dan semua foreign key restrict', function () {
    $indexes = collect(Schema::getIndexes('doctor_assistant_assignments'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('doctor_assistant_assignments'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['doctor_id', 'assistant_user_id', 'branch_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['assistant_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['branch_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['doctor_assistant_invite_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['doctor_id'], 'foreign_table' => 'doctors', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['assistant_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['branch_id'], 'foreign_table' => 'branches', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['doctor_assistant_invite_id'], 'foreign_table' => 'doctor_assistant_invites', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('domains/02-access-organization/data.md §1.7: assignment baru pending_configuration tanpa undangan dan waktu konfigurasi atau pencabutan', function () {
    $assignment = DoctorAssistantAssignment::query()->create([
        'doctor_id' => Doctor::factory()->create()->id,
        'assistant_user_id' => User::factory()->create()->id,
        'branch_id' => Branch::factory()->create()->id,
    ])->refresh();

    expect($assignment->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($assignment->doctor_assistant_invite_id)->toBeNull()
        ->and($assignment->invite()->first())->toBeNull()
        ->and($assignment->configured_at)->toBeNull()
        ->and($assignment->revoked_at)->toBeNull()
        ->and($assignment->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($assignment->updated_at)->toBeInstanceOf(CarbonImmutable::class);
});

it('domains/02-access-organization/spec.md §6.4, domains/02-access-organization/data.md §1.7: cast semua status assignment dan tanggal', function (AssignmentStatus $status) {
    $configuredAt = CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC');
    $revokedAt = $configuredAt->addDay();
    $assignment = DoctorAssistantAssignment::factory()->create([
        'status' => $status, 'configured_at' => $configuredAt, 'revoked_at' => $revokedAt,
    ])->refresh();

    expect($assignment->status)->toBe($status)
        ->and($assignment->configured_at)->toBeInstanceOf(CarbonImmutable::class)->toEqual($configuredAt)
        ->and($assignment->revoked_at)->toBeInstanceOf(CarbonImmutable::class)->toEqual($revokedAt);
    $this->assertDatabaseHas('doctor_assistant_assignments', ['id' => $assignment->id, 'status' => $status->value]);
})->with(AssignmentStatus::cases());

it('D-75: factory assignment menghasilkan asisten dan relasi induk valid tanpa undangan otomatis', function () {
    $assignment = DoctorAssistantAssignment::factory()->create()->refresh();

    expect($assignment->doctor()->sole())->toBeInstanceOf(Doctor::class)
        ->and($assignment->branch()->sole())->toBeInstanceOf(Branch::class)
        ->and($assignment->assistantUser()->sole()->hasRole('assistant'))->toBeTrue()
        ->and($assignment->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($assignment->configured_at)->toBeNull()
        ->and($assignment->revoked_at)->toBeNull()
        ->and($assignment->doctor_assistant_invite_id)->toBeNull();
    $this->assertDatabaseCount('doctor_assistant_invites', 0);
});

it('D-75, domains/02-access-organization/data.md §4: assignment dapat menunjuk undangan yang dipakai', function () {
    $invite = DoctorAssistantInvite::factory()->create();
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $invite->doctor_id, 'branch_id' => $invite->branch_id,
        'doctor_assistant_invite_id' => $invite->id,
    ]);

    expect($assignment->invite()->sole()->is($invite))->toBeTrue();
});

it('D-75, domains/02-access-organization/data.md §5: assistantOf membuat satu assignment aktif tanpa konfigurasi praktik otomatis', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    $assistant = User::factory()->assistantOf($doctor, $branch)->create();
    $assignment = DoctorAssistantAssignment::query()->sole();

    expect($assistant->hasRole('assistant'))->toBeTrue()
        ->and($assignment->assistant_user_id)->toBe($assistant->id)
        ->and($assignment->doctor_id)->toBe($doctor->id)
        ->and($assignment->branch_id)->toBe($branch->id)
        ->and($assignment->status)->toBe(AssignmentStatus::Active)
        ->and($assignment->configured_at)->toEqual(now())
        ->and($assignment->doctor_assistant_invite_id)->toBeNull()
        ->and($assignment->revoked_at)->toBeNull()
        ->and($doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('consents', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('branches', 1);
    $this->assertDatabaseCount('users', 2);
});

it('D-75: assistantOf dapat digabung dengan akun sementara dan persetujuan terkini', function () {
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    $assistant = User::factory()->assistantOf($doctor, $branch)->temporaryAccount()->withCurrentConsent()->create();

    expect($assistant->must_change_password)->toBeTrue()->and($assistant->hasRole('assistant'))->toBeTrue();
    $this->assertDatabaseCount('doctor_assistant_assignments', 1);
    $this->assertDatabaseCount('consents', 1);
});

it('ACCESS-04: mengizinkan banyak dokter dan asisten serta cabang berbeda', function () {
    $assignment = DoctorAssistantAssignment::factory()->create();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assignment->assistant_user_id, 'branch_id' => $assignment->branch_id]);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $assignment->doctor_id, 'assistant_user_id' => $assignment->assistant_user_id]);

    $this->assertDatabaseCount('doctor_assistant_assignments', 4);
});

it('ACCESS-04, domains/02-access-organization/data.md §1.7: menolak duplikat assignment termasuk yang dicabut', function (AssignmentStatus $status) {
    $assignment = DoctorAssistantAssignment::factory()->create(['status' => $status]);

    expect(fn () => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $assignment->doctor_id, 'assistant_user_id' => $assignment->assistant_user_id, 'branch_id' => $assignment->branch_id,
    ]))->toThrow(UniqueConstraintViolationException::class);
})->with(AssignmentStatus::cases());

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.7: menolak foreign key assignment yang tidak ada', function (string $column) {
    $parent = match ($column) {
        'doctor_id' => Doctor::factory()->create(),
        'branch_id' => Branch::factory()->create(),
        'assistant_user_id' => User::factory()->create(),
        'doctor_assistant_invite_id' => DoctorAssistantInvite::factory()->create(),
    };
    $parentId = $parent->id;
    $parent->delete();

    expect(fn () => DoctorAssistantAssignment::factory()->create([$column => $parentId]))->toThrow(QueryException::class);
})->with(['doctor_id', 'branch_id', 'assistant_user_id', 'doctor_assistant_invite_id']);

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.7: mencegah penghapusan induk assignment', function (string $relation) {
    $invite = DoctorAssistantInvite::factory()->create();
    $assignment = DoctorAssistantAssignment::factory()->create(['doctor_assistant_invite_id' => $invite->id]);
    $parent = $assignment->{$relation}()->sole();

    expect(fn () => $parent->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('doctor_assistant_assignments', ['id' => $assignment->id]);
})->with(['doctor', 'branch', 'assistantUser', 'invite']);
