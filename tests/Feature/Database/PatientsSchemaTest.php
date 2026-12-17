<?php

use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

it('AUTH-16..18: menyimpan kolom patients persis domains/01-auth-account/data.md §1', function () {
    $columns = collect(Schema::getColumns('patients'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'account_user_id' => ['bigint unsigned', true, null, false],
        'medical_record_number' => ['varchar(20)', false, null, false],
        'name' => ['varchar(150)', false, null, false],
        'phone' => ['varchar(20)', true, null, false],
        'relationship_to_account' => ['varchar(20)', true, null, false],
        'nik' => ['char(16)', true, null, false],
        'birth_date' => ['date', true, null, false],
        'gender' => ['varchar(10)', true, null, false],
        'address' => ['text', true, null, false],
        'created_by_user_id' => ['bigint unsigned', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('AUTH-17, DL-41, D-517: patients memiliki unique No. RM dan NIK, indeks pencarian, dan FK restrict ke users', function () {
    $indexes = collect(Schema::getIndexes('patients'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('patients'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'],
        'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'],
        'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['medical_record_number'], 'unique' => true, 'primary' => false],
        ['columns' => ['account_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['phone'], 'unique' => false, 'primary' => false],
        ['columns' => ['nik'], 'unique' => true, 'primary' => false],
        ['columns' => ['name'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_by_user_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect(Schema::hasIndex('patients', 'patients_nik_unique', 'unique'))->toBeTrue();
    $this->assertEqualsCanonicalizing([
        ['columns' => ['account_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
        ['columns' => ['created_by_user_id'], 'foreign_table' => 'users', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('AUTH-18, domains/01-auth-account/data.md §1: menyimpan pasien tanpa akun dan tanpa identitas opsional', function () {
    $patient = Patient::query()->create(['medical_record_number' => 'RM-2026-00001', 'name' => 'Pasien Uji'])->refresh();

    foreach (['account_user_id', 'phone', 'relationship_to_account', 'nik', 'birth_date', 'gender', 'address', 'created_by_user_id'] as $column) {
        expect($patient->getAttribute($column))->toBeNull();
    }
    expect($patient->accountUser()->first())->toBeNull()
        ->and($patient->created_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($patient->updated_at)->toBeInstanceOf(CarbonImmutable::class);
    $this->assertDatabaseHas('patients', ['id' => $patient->id, 'medical_record_number' => 'RM-2026-00001']);
});

it('AUTH-16: beberapa pasien memiliki pemilik akun yang sama melalui accountUser', function () {
    $owner = User::factory()->create();
    $patients = Patient::factory()->count(2)->for($owner, 'accountUser')->create();

    foreach ($patients as $patient) {
        expect($patient->accountUser()->firstOrFail()->is($owner))->toBeTrue();
        $this->assertDatabaseHas('patients', ['id' => $patient->id, 'account_user_id' => $owner->id]);
    }
});

it('AUTH-18, domains/01-auth-account/spec.md §6: melakukan cast gender dan tanggal lahir tanpa kehilangan identitas', function (Gender $gender) {
    $creator = User::factory()->create();
    $patient = Patient::factory()->create([
        'nik' => '1301010101900001',
        'birth_date' => '1990-01-01',
        'gender' => $gender,
        'address' => 'Jalan Uji 10',
        'created_by_user_id' => $creator->id,
    ])->refresh();

    expect($patient->gender)->toBe($gender)
        ->and($patient->birth_date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($patient->birth_date->format('Y-m-d'))->toBe('1990-01-01')
        ->and($patient->nik)->toBe('1301010101900001')
        ->and($patient->address)->toBe('Jalan Uji 10');
    $this->assertDatabaseHas('patients', ['id' => $patient->id, 'gender' => $gender->value, 'created_by_user_id' => $creator->id]);
})->with([Gender::Male, Gender::Female]);

it('AUTH-16, domains/01-auth-account/spec.md §6: melakukan cast hubungan keluarga', function (FamilyRelationship $relationship) {
    $patient = Patient::factory()->create(['account_user_id' => User::factory(), 'relationship_to_account' => $relationship])->refresh();

    expect($patient->relationship_to_account)->toBe($relationship);
    $this->assertDatabaseHas('patients', ['id' => $patient->id, 'relationship_to_account' => $relationship->value]);
})->with([FamilyRelationship::Self, FamilyRelationship::Child, FamilyRelationship::Spouse, FamilyRelationship::Parent, FamilyRelationship::Other]);

it('AUTH-17: menolak No. RM yang sama', function () {
    Patient::factory()->create(['medical_record_number' => 'RM-2026-00001']);

    expect(fn () => Patient::factory()->create(['medical_record_number' => 'RM-2026-00001']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('DL-41: mengizinkan nama dan kontak yang sama pada pasien berbeda', function () {
    $patients = Patient::factory()->count(2)->create(['name' => 'Pasien Uji', 'phone' => '6281234567890']);

    expect($patients)->toHaveCount(2)
        ->and($patients->pluck('medical_record_number')->unique())->toHaveCount(2);
    $this->assertDatabaseCount('patients', 2);
});

it('D-517, domains/01-auth-account/data.md §1: menolak NIK yang sama pada pasien berbeda', function () {
    $patient = Patient::factory()->create(['nik' => '1301010101900001']);

    expect(fn () => Patient::factory()->create(['nik' => '1301010101900001']))
        ->toThrow(UniqueConstraintViolationException::class, 'patients_nik_unique');
    expect(Patient::query()->where('nik', '1301010101900001')->pluck('id')->all())->toBe([$patient->id]);
});

it('D-517, domains/01-auth-account/data.md §1: mengizinkan banyak pasien tanpa NIK', function () {
    Patient::factory()->count(3)->create(['nik' => null]);

    expect(Patient::query()->whereNull('nik')->count())->toBe(3);
});

it('03-data-model.md §1 dan domains/01-auth-account/data.md §1: menolak FK pasien ke akun yang tidak ada', function (string $column) {
    $user = User::factory()->create();
    $userId = $user->id;
    $user->delete();

    expect(fn () => Patient::factory()->create([$column => $userId]))->toThrow(QueryException::class);
})->with(['account_user_id', 'created_by_user_id']);

it('03-data-model.md §1 dan domains/01-auth-account/data.md §1: menolak penghapusan akun yang masih dirujuk pasien', function (string $column) {
    $user = User::factory()->create();
    $patient = Patient::factory()->create([$column => $user->id]);

    expect(fn () => $user->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('patients', ['id' => $patient->id, $column => $user->id]);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
})->with(['account_user_id', 'created_by_user_id']);

it('AUTH-17, domains/06-clinical-records/spec.md §4.13, domains/01-auth-account/data.md §5: factory membuat pasien valid dengan No. RM unik berformat benar', function () {
    $patients = Patient::factory()->count(2)->create();

    expect($patients->pluck('medical_record_number')->unique())->toHaveCount(2);
    foreach ($patients as $patient) {
        expect($patient->medical_record_number)->toMatch('/^RM-\d{4}-\d{5,}$/')
            ->and(mb_strlen($patient->medical_record_number))->toBeLessThanOrEqual(20)
            ->and($patient->name)->toBeString()->not->toBeEmpty()
            ->and(mb_strlen($patient->name))->toBeLessThanOrEqual(150);
        $this->assertDatabaseHas('patients', ['id' => $patient->id, 'medical_record_number' => $patient->medical_record_number]);
    }
});
