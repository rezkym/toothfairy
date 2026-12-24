<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

// Pilihan tindakan rekam medis (domains/06-clinical-records/backend.md §3.1, spec.md §4.3, D-1025, D-1026).

const TREATMENT_UNAVAILABLE_MESSAGE = 'Tindakan yang dipilih tidak tersedia.';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 03:00:00', 'UTC'));
    $this->actor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->actor->doctor()->sole();
    $this->east = Branch::factory()->create(['name' => 'Cabang Timur']);
    $this->west = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->east->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->east->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record';
    // Scaling dibuat lebih dulu supaya urutan pilihan dokter berbeda dari urutan id tindakan.
    $this->scaling = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 0]);
    $this->filling = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => 1]);
    $this->foreign = Treatment::factory()->forBranch($this->west)->create(['name' => 'Paket scaling anak', 'sort_order' => 2]);

    $this->save = fn (array $payload, int $baseVersion) => $this->actingAs($this->actor)
        ->patchJson($this->url, [...$payload, 'base_version' => $baseVersion]);
    $this->ok = fn (array $payload, int $baseVersion) => ($this->save)($payload, $baseVersion)->assertRedirect();
    // Semua baris pilihan, termasuk yang sudah diganti, urut waktu ditulis.
    $this->rows = fn (): array => DB::table('medical_record_treatments')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
    $this->current = fn (): array => DB::table('medical_record_treatments')->whereNull('superseded_at')->orderBy('id')
        ->pluck('treatment_name', 'treatment_id')->all();
    $this->choice = fn (Treatment $treatment, ?string $name = null): array => ['treatment_id' => $treatment->id, 'treatment_name' => $name ?? $treatment->name];
    $this->state = fn (): array => [
        'record' => DB::table('medical_records')->get()->map(fn (object $row): array => (array) $row)->all(),
        'choices' => ($this->rows)(),
        'audits' => Activity::query()->count(),
    ];
});

it('D-1025, D-1026: simpan pertama menulis dua pilihan dengan salinan nama, pencatat, catatan, versi satu, dan satu audit', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id, $this->scaling->id], 'treatment' => 'gigi 16, komposit'], 0);

    $record = MedicalRecord::query()->sole();
    $now = '2036-11-10 03:00:00';
    expect($record->version)->toBe(1)->and($record->treatment)->toBe('gigi 16, komposit')
        ->and(($this->rows)())->toEqual(array_map(fn (int $id, Treatment $treatment): array => [
            'id' => $id, 'medical_record_id' => $record->id, 'treatment_id' => $treatment->id, 'treatment_name' => $treatment->name,
            'recorded_by_user_id' => $this->actor->id, 'superseded_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ], DB::table('medical_record_treatments')->orderBy('id')->pluck('id')->all(), [$this->filling, $this->scaling]));
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('save_medical_record')->and($audit->subject_id)->toBe($record->id)
        ->and($audit->properties->all())->toEqual([
            'old' => null,
            'new' => ['treatment' => 'gigi 16, komposit', 'treatment_choices' => [($this->choice)($this->filling), ($this->choice)($this->scaling)]],
            'version' => 1, 'method' => 'direct',
        ]);
});

it('D-1026: menambah, melepas satu, dan melepas semua menandai baris lama tanpa menghapus, dan tiap simpan naik satu versi', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id]], 0);
    $first = ($this->rows)()[0];

    $this->travel(1)->minute();
    ($this->ok)(['treatment_ids' => [$this->filling->id, $this->scaling->id]], 1);
    expect(($this->rows)())->toHaveCount(2)->and(($this->rows)()[0])->toEqual($first)
        ->and(($this->current)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling'])
        ->and(MedicalRecord::query()->sole()->version)->toBe(2)
        ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
            'old' => ['treatment_choices' => [($this->choice)($this->filling)]],
            'new' => ['treatment_choices' => [($this->choice)($this->filling), ($this->choice)($this->scaling)]],
            'version' => 2, 'method' => 'direct',
        ]);

    $this->travel(1)->minute();
    ($this->ok)(['treatment_ids' => [$this->filling->id]], 2);
    expect(($this->rows)())->toHaveCount(2)
        ->and(($this->rows)()[1])->toMatchArray(['superseded_at' => '2036-11-10 03:02:00', 'updated_at' => '2036-11-10 03:02:00', 'created_at' => '2036-11-10 03:01:00'])
        ->and(($this->rows)()[0])->toEqual($first)
        ->and(($this->current)())->toBe([$this->filling->id => 'Tambal gigi'])
        ->and(MedicalRecord::query()->sole()->version)->toBe(3);

    $this->travel(1)->minute();
    ($this->ok)(['treatment_ids' => []], 3);
    expect(($this->rows)())->toHaveCount(2)->and(($this->current)())->toBe([])
        ->and(($this->rows)()[0])->toMatchArray(['superseded_at' => '2036-11-10 03:03:00'])
        ->and(($this->rows)()[1])->toMatchArray(['superseded_at' => '2036-11-10 03:02:00'])
        ->and(MedicalRecord::query()->sole()->version)->toBe(4)
        ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
            'old' => ['treatment_choices' => [($this->choice)($this->filling)]], 'new' => ['treatment_choices' => []],
            'version' => 4, 'method' => 'direct',
        ]);
});

it('D-1025: treatment_ids tidak dikirim membiarkan pilihan sementara catatan berubah', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id], 'treatment' => 'gigi 16'], 0);
    $rows = ($this->rows)();

    $this->travel(1)->minute();
    ($this->ok)(['treatment' => 'gigi 16, komposit'], 1);

    expect(($this->rows)())->toEqual($rows)->and(MedicalRecord::query()->sole()->version)->toBe(2)
        ->and(Activity::query()->latest('id')->firstOrFail()->properties->all())->toEqual([
            'old' => ['treatment' => 'gigi 16'], 'new' => ['treatment' => 'gigi 16, komposit'], 'version' => 2, 'method' => 'direct',
        ]);
});

it('D-1025: himpunan yang sama dengan urutan berbeda bukan perubahan', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id, $this->scaling->id], 'treatment' => 'gigi 16'], 0);
    $state = ($this->state)();

    $this->travel(1)->minute();
    ($this->save)(['treatment_ids' => [$this->scaling->id, $this->filling->id], 'treatment' => 'gigi 16'], 1)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->state)())->toBe($state);
});

it('D-1026: yang tetap terpilih memakai nama lama; dilepas lalu dipilih lagi memakai nama saat itu', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id]], 0);
    $this->filling->update(['name' => 'Tambal gigi komposit']);

    ($this->ok)(['treatment_ids' => [$this->filling->id, $this->scaling->id]], 1);
    expect(($this->current)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling']);

    ($this->ok)(['treatment_ids' => [$this->scaling->id]], 2);
    ($this->ok)(['treatment_ids' => [$this->scaling->id, $this->filling->id]], 3);
    expect(($this->current)())->toBe([$this->scaling->id => 'Scaling', $this->filling->id => 'Tambal gigi komposit'])
        ->and(($this->rows)())->toHaveCount(3)
        ->and(($this->rows)()[0])->toMatchArray(['treatment_name' => 'Tambal gigi']);
});

it('D-1026: tindakan nonaktif yang ditambahkan ditolak dengan namanya dan tidak ada yang tertulis', function () {
    MedicalRecord::factory()->for($this->visit)->create(['version' => 2]);
    $this->filling->update(['is_active' => false]);
    $this->scaling->update(['is_active' => false]);
    $state = ($this->state)();

    ($this->save)(['treatment_ids' => [$this->filling->id, $this->scaling->id], 'treatment' => 'gigi 16'], 2)
        ->assertUnprocessable()->assertJsonValidationErrors('treatment_ids')
        ->assertJsonPath('errors.treatment_ids.0', 'Tindakan Tambal gigi, Scaling sudah tidak aktif. Lepas pilihan itu, lalu simpan lagi.');

    expect(($this->state)())->toBe($state);
});

it('D-1026: tindakan nonaktif yang sudah terpilih boleh dikirim ulang bersama pilihan baru', function () {
    ($this->ok)(['treatment_ids' => [$this->filling->id]], 0);
    $kept = ($this->rows)()[0];
    $this->filling->update(['is_active' => false]);

    ($this->save)(['treatment_ids' => [$this->filling->id, $this->scaling->id]], 1)->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->rows)()[0])->toEqual($kept)
        ->and(($this->current)())->toBe([$this->filling->id => 'Tambal gigi', $this->scaling->id => 'Scaling']);
});

it('D-1026: tindakan cabang lain atau yang tidak ada ditolak tanpa menyebut nama', function (string $case) {
    $inactiveLocal = Treatment::factory()->forBranch($this->east)->inactive()->create(['name' => 'Aplikasi fluor']);
    $ids = match ($case) {
        'cabang lain' => [$this->foreign->id],
        'cabang lain nonaktif' => [tap($this->foreign)->update(['is_active' => false])->id],
        'id tidak ada' => [$this->foreign->id + 1000],
        'cabang lain bersama nonaktif setempat' => [$inactiveLocal->id, $this->foreign->id],
    };

    $response = ($this->save)(['treatment_ids' => [$this->scaling->id, ...$ids]], 0)
        ->assertUnprocessable()->assertJsonPath('errors.treatment_ids', [TREATMENT_UNAVAILABLE_MESSAGE]);

    expect($response->getContent())->not->toContain('Paket scaling anak')->not->toContain('Aplikasi fluor');
    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('medical_record_treatments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['cabang lain', 'cabang lain nonaktif', 'id tidak ada', 'cabang lain bersama nonaktif setempat']);

it('D-1026: tindakan milik cabang kunjungan boleh dipilih', function () {
    $local = Treatment::factory()->forBranch($this->east)->create(['name' => 'Paket scaling anak']);

    ($this->save)(['treatment_ids' => [$local->id]], 0)->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->current)())->toBe([$local->id => 'Paket scaling anak']);
});

it('D-1025: bentuk kiriman yang salah ditolak dengan pesan Indonesia', function (Closure $ids, string $key, string $message) {
    $response = ($this->save)(['treatment_ids' => $ids($this->filling->id)], 0)->assertUnprocessable()->assertJsonValidationErrors($key);
    expect($response->json('errors')[$key][0])->toBe($message);

    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('medical_record_treatments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'null' => [fn (int $id) => null, 'treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'teks' => [fn (int $id) => 'Scaling', 'treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'larik berkunci' => [fn (int $id) => ['pertama' => $id], 'treatment_ids', 'Pilihan tindakan harus berupa daftar.'],
    'id ganda' => [fn (int $id) => [$id, $id], 'treatment_ids.0', 'Tindakan memiliki nilai ganda.'],
    'isi bukan bilangan' => [fn (int $id) => ['Scaling'], 'treatment_ids.0', 'Tindakan harus berupa bilangan bulat.'],
    'null di dalam daftar' => [fn (int $id) => [null], 'treatment_ids.0', 'Tindakan harus berupa bilangan bulat.'],
]);

it('D-1025, PK-40: versi lama ditolak di base_version, dengan pilihan berbeda maupun sama', function (bool $sameChoices) {
    ($this->ok)(['treatment_ids' => [$this->filling->id]], 0);
    ($this->ok)(['treatment' => 'gigi 16'], 1);
    $state = ($this->state)();

    ($this->save)(['treatment_ids' => [$sameChoices ? $this->filling->id : $this->scaling->id]], 1)
        ->assertUnprocessable()->assertJsonValidationErrors('base_version')->assertJsonMissingValidationErrors('treatment_ids');

    expect(($this->state)())->toBe($state);
})->with(['pilihan berbeda' => false, 'pilihan sama' => true]);

it('D-1027: cek versi mendahului cek ketersediaan', function () {
    MedicalRecord::factory()->for($this->visit)->create(['version' => 2]);

    ($this->save)(['treatment_ids' => [$this->foreign->id]], 1)->assertUnprocessable()
        ->assertJsonValidationErrors('base_version')->assertJsonMissingValidationErrors('treatment_ids');
});

it('D-165, D-1025: hanya yang berhak menyimpan; Superadmin, Admin cabang, dan pasien 403, dokter lain 404, tanpa baris tertulis', function (string $role, int $status) {
    $actor = match ($role) {
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        'admin' => User::factory()->adminOf($this->east)->withCurrentConsent()->create(),
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'dokter lain' => User::factory()->doctor()->withCurrentConsent()->create(),
    };

    $this->actingAs($actor)->patchJson($this->url, ['treatment_ids' => [$this->filling->id], 'base_version' => 0])->assertStatus($status);

    $this->assertDatabaseCount('medical_records', 0);
    $this->assertDatabaseCount('medical_record_treatments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([['superadmin', 403], ['admin', 403], ['pasien', 403], ['dokter lain', 404]]);

it('D-986, D-1027: kunjungan tetap query pertama, tanpa kunci baris pada catatan, pilihan, atau tindakan, dan tanpa UPDATE bila tidak ada yang dilepas', function () {
    app(SaveMedicalRecord::class)->handle($this->visit, ['treatment_ids' => [$this->filling->id]], $this->actor, 0);
    DB::enableQueryLog();
    try {
        app(SaveMedicalRecord::class)->handle($this->visit, ['treatment_ids' => [$this->filling->id, $this->scaling->id]], $this->actor, 1);
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn (string $query): string => strtolower($query));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($queries->first())->toContain('from `visits`', 'for update')
        ->and($queries->filter(fn (string $query): bool => str_contains($query, 'for update')
            && preg_match('/`(medical_records|medical_record_treatments|treatments)`/', $query) === 1)->all())->toBe([])
        ->and($queries->filter(fn (string $query): bool => str_starts_with($query, 'update `medical_record_treatments`'))->all())->toBe([])
        ->and($queries->filter(fn (string $query): bool => str_starts_with($query, 'insert into `medical_record_treatments`')))->toHaveCount(1);
});

it('D-1027: audit gagal membatalkan pilihan, catatan, dan versi', function (bool $exists) {
    if ($exists) {
        app(SaveMedicalRecord::class)->handle($this->visit, ['treatment_ids' => [$this->filling->id]], $this->actor, 0);
    }
    $state = ($this->state)();
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));

    try {
        expect(fn () => app(SaveMedicalRecord::class)->handle($this->visit, ['treatment_ids' => [$this->scaling->id], 'treatment' => 'Batal'], $this->actor, $exists ? 1 : 0))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(($this->state)())->toBe($state);
})->with(['baru' => false, 'lama' => true]);
