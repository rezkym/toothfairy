<?php

use App\Models\Doctor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('SCHED-02, SCHED-14: menyimpan kolom doctors persis 03-data-model.md §1 dan domains/02-access-organization/data.md §1.3', function () {
    $columns = collect(Schema::getColumns('doctors'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'user_id' => ['bigint unsigned', false, null, false],
        'display_name' => ['varchar(150)', false, null, false],
        'speciality' => ['varchar(100)', true, null, false],
        'late_after_minutes' => ['smallint unsigned', true, null, false],
        'is_active' => ['tinyint(1)', false, '1', false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('SCHED-02, domains/02-access-organization/data.md §4: doctors memiliki unique user_id dan foreign key restrict ke users', function () {
    $indexes = collect(Schema::getIndexes('doctors'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('doctors'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'],
        'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'],
        'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['user_id'], 'unique' => true, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toBe([
        ['columns' => ['user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('SCHED-14: dokter baru aktif tanpa spesialisasi dan tanpa default toleransi', function () {
    $user = User::factory()->create();
    $doctor = Doctor::query()->create(['user_id' => $user->id, 'display_name' => 'drg. Dokter Uji'])->refresh();

    expect($doctor->speciality)->toBeNull()
        ->and($doctor->late_after_minutes)->toBeNull()
        ->and($doctor->is_active)->toBeTrue()
        ->and($doctor->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($doctor->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'user_id' => $user->id, 'late_after_minutes' => null]);
});

it('SCHED-02, SCHED-14: menyimpan spesialisasi toleransi dan cast dokter nonaktif', function () {
    $doctor = Doctor::factory()->create([
        'speciality' => 'Konservasi Gigi',
        'late_after_minutes' => 1,
        'is_active' => false,
    ])->refresh();

    expect($doctor->speciality)->toBe('Konservasi Gigi')
        ->and($doctor->late_after_minutes)->toBe(1)
        ->and($doctor->is_active)->toBeFalse();
});

it('SCHED-14: toleransi dapat dikembalikan menjadi belum dikonfigurasi', function () {
    $doctor = Doctor::factory()->create(['late_after_minutes' => 15]);

    $doctor->update(['late_after_minutes' => null]);

    expect($doctor->refresh()->late_after_minutes)->toBeNull();
});

it('domains/02-access-organization/data.md §4 dan §1.3, D-74: profil dokter terhubung dua arah dengan satu user', function () {
    $doctor = Doctor::factory()->create();
    $otherDoctor = Doctor::factory()->create();
    $user = $doctor->user()->firstOrFail();

    expect($user->doctor()->sole()->is($doctor))->toBeTrue()
        ->and($otherDoctor->user()->firstOrFail()->is($user))->toBeFalse()
        ->and(User::factory()->create()->doctor()->first())->toBeNull();
});

it('domains/02-access-organization/data.md §1.3: menolak profil dokter kedua untuk user yang sama', function () {
    $doctor = Doctor::factory()->create();

    expect(fn () => Doctor::factory()->create(['user_id' => $doctor->user_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.3: menolak profil dokter dengan user yang tidak ada', function () {
    $user = User::factory()->create();
    $userId = $user->id;
    $user->delete();

    expect(fn () => Doctor::factory()->create(['user_id' => $userId]))->toThrow(QueryException::class);
});

it('03-data-model.md §1 dan domains/02-access-organization/data.md §1.3: menolak penghapusan user yang masih memiliki profil dokter', function () {
    $doctor = Doctor::factory()->create();
    $user = $doctor->user()->firstOrFail();

    expect(fn () => $user->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
    $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'user_id' => $user->id]);
});

it('domains/02-access-organization/data.md §5, D-74: DoctorFactory membuat dokter valid dan user ber-role doctor tanpa profil ganda', function () {
    $doctors = Doctor::factory()->count(2)->create();

    foreach ($doctors as $doctor) {
        $user = $doctor->user()->firstOrFail();

        expect($user->hasRole('doctor'))->toBeTrue()
            ->and($user->doctor()->sole()->is($doctor))->toBeTrue()
            ->and($doctor->display_name)->toBeString()->not->toBeEmpty()
            ->and(mb_strlen($doctor->display_name))->toBeLessThanOrEqual(150)
            ->and($doctor->speciality)->toBeNull()
            ->and($doctor->late_after_minutes)->toBeNull()
            ->and($doctor->is_active)->toBeTrue();
    }
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('doctors', 2);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('consents', 0);
});

it('domains/02-access-organization/data.md §5, D-74: state doctor membuat satu profil dan role tanpa cabang atau persetujuan otomatis', function () {
    $user = User::factory()->doctor()->create();
    $doctor = $user->doctor()->sole();

    expect($user->hasRole('doctor'))->toBeTrue()
        ->and($doctor->user()->sole()->is($user))->toBeTrue()
        ->and($doctor->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('branches', 0);
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('consents', 0);
});

it('domains/02-access-organization/data.md §5, D-74: state doctor dapat digabung dengan akun sementara dan persetujuan terkini', function () {
    $user = User::factory()->doctor()->temporaryAccount()->withCurrentConsent()->create();

    expect($user->hasRole('doctor'))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->doctor()->count())->toBe(1);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('doctors', 1);
    $this->assertDatabaseCount('consents', 1);
});
