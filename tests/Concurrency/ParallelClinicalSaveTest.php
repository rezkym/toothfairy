<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\OdontogramEntry;
use App\Models\PeriodontalMeasurement;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

// Cek versi simpanan klinis di bawah dua proses sungguhan (PK-40, domains/06-clinical-records/spec.md §4.18).

beforeEach(function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    $this->owner = User::factory()->doctor()->create();
    $doctor = $this->owner->doctor()->sole();
    $this->day = 0;
    // Satu sesi per hari, karena satu dokter tidak boleh punya dua sesi aktif pada jam mulai yang sama.
    $this->visit = function () use ($doctor): Visit {
        $startsAt = now('UTC')->addDays(++$this->day)->setTime(2, 0);
        $session = AppointmentSession::factory()->for($doctor)->create(['starts_at' => $startsAt, 'ends_at' => $startsAt->addHour()]);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    };

    /*
     * Menjalankan satu proses per tulisan. Baris kunjungan ditahan sampai semua proses siap, supaya mereka mulai bersamaan.
     * Tiap tulisan = [jenis, kunjungan, versi dasar, nilai]. Mengembalikan keluaran terakhir tiap proses, urut abjad.
     * $meetBeforeInsert: proses juga saling menunggu tepat sebelum INSERT ke tabel isi. Hanya untuk kunjungan yang berbeda; pada kunjungan
     * yang sama proses kedua menunggu kunci kunjungan sehingga tidak pernah sampai di titik itu selama proses pertama menunggunya.
     */
    $this->race = function (array $writes, bool $meetBeforeInsert = false): array {
        $barrierDirectory = $meetBeforeInsert ? sys_get_temp_dir().'/clinical-save-'.Str::uuid() : '';
        if ($meetBeforeInsert) {
            File::makeDirectory($barrierDirectory);
        }

        $processes = DB::transaction(function () use ($writes, $barrierDirectory) {
            foreach ($writes as [, $visit]) {
                Visit::query()->lockForUpdate()->findOrFail($visit->id);
            }
            $processes = Process::pool(function (Pool $pool) use ($writes, $barrierDirectory): void {
                foreach ($writes as $index => [$kind, $visit, $baseVersion, $value]) {
                    $pool->as((string) $index)->path(base_path())->timeout(30)->env([
                        'APP_ENV' => 'testing',
                        'APP_MAINTENANCE_DRIVER' => 'file',
                        'DB_CONNECTION' => 'mysql',
                        'DB_DATABASE' => 'toothfairy_poli_gigi_testing',
                        'DB_URL' => '',
                        'CACHE_STORE' => 'array',
                        'QUEUE_CONNECTION' => 'sync',
                        'SESSION_DRIVER' => 'array',
                    ])->command([
                        PHP_BINARY, base_path('tests/Support/save-clinical-record.php'), $kind, (string) $visit->id,
                        (string) $this->owner->id, (string) $baseVersion, (string) $value, $barrierDirectory, (string) count($writes),
                    ]);
                }
            })->start();

            foreach ($processes as $process) {
                $result = $process->waitUntil(fn (string $type, string $output): bool => $type === 'out' && str_contains($output, 'ready'));
                expect($result->output())->toContain('ready');
            }

            return $processes;
        });

        $outcomes = [];
        try {
            foreach ($processes->wait() as $result) {
                expect($result->exitCode())->toBe(0, $result->errorOutput());
                $outcomes[] = trim(str_replace('ready', '', $result->output()));
            }
        } finally {
            if ($meetBeforeInsert) {
                File::deleteDirectory($barrierDirectory);
            }
        }
        sort($outcomes);

        return $outcomes;
    };
});

it('PK-40: dua simpan pertama rekam medis dari versi nol, tepat satu berhasil', function () {
    $visit = ($this->visit)();

    expect(($this->race)([['medical_record', $visit, 0, 'Diagnosis A'], ['medical_record', $visit, 0, 'Diagnosis B']]))
        ->toBe(['rejected:base_version', 'saved']);

    expect(MedicalRecord::query()->sole()->version)->toBe(1)
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
});

it('PK-40: dua simpan rekam medis yang sudah ada dari versi sama, tepat satu berhasil', function () {
    $visit = ($this->visit)();
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 3]);

    expect(($this->race)([['medical_record', $visit, 3, 'Diagnosis A'], ['medical_record', $visit, 3, 'Diagnosis B']]))
        ->toBe(['rejected:base_version', 'saved']);

    expect(MedicalRecord::query()->sole()->version)->toBe(4)
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
});

it('PK-40: dua simpan odontogram dari versi sama, tepat satu berhasil', function () {
    $visit = ($this->visit)();
    [$caries, $filling] = ToothCondition::factory()->count(2)->create()->all();

    expect(($this->race)([['odontogram', $visit, 0, $caries->id], ['odontogram', $visit, 0, $filling->id]]))
        ->toBe(['rejected:base_version', 'saved']);

    expect((int) DB::table('visits')->where('id', $visit->id)->value('odontogram_version'))->toBe(1)
        ->and(Activity::query()->where('description', 'save_odontogram')->count())->toBe(1);
});

it('PK-40: dua simpan gigi periodontal yang sama dari versi sama, tepat satu berhasil', function () {
    $visit = ($this->visit)();

    expect(($this->race)([['periodontal', $visit, 0, 16], ['periodontal', $visit, 0, 16]]))
        ->toBe(['rejected:base_version', 'saved']);

    expect((int) DB::table('periodontal_tooth_versions')->where('visit_id', $visit->id)->sole()->version)->toBe(1)
        ->and(Activity::query()->where('description', 'save_periodontal')->count())->toBe(1);
});

it('PK-40: dua simpan tindak lanjut dari versi sama, tepat satu berhasil', function () {
    $visit = ($this->visit)();
    FollowUp::factory()->create(['visit_id' => $visit->id, 'note' => 'Kontrol awal', 'created_by_user_id' => $this->owner->id]);

    expect(($this->race)([['follow_up', $visit, 1, 'Kontrol A'], ['follow_up', $visit, 1, 'Kontrol B']]))
        ->toBe(['rejected:base_version', 'saved']);

    expect((int) DB::table('follow_ups')->value('version'))->toBe(2)
        ->and(Activity::query()->where('description', 'save_follow_up')->count())->toBe(1);
});

it('PK-40: dua gigi periodontal berbeda pada satu kunjungan, keduanya berhasil', function () {
    $visit = ($this->visit)();

    expect(($this->race)([['periodontal', $visit, 0, 16], ['periodontal', $visit, 0, 17]]))->toBe(['saved', 'saved']);

    expect(DB::table('periodontal_tooth_versions')->orderBy('tooth_number')->pluck('version', 'tooth_number')->all())->toBe([16 => 1, 17 => 1])
        ->and(PeriodontalMeasurement::query()->active()->count())->toBe(2);
});

it('PK-40: rekam medis pertama pada dua kunjungan berbeda disimpan bersamaan, keduanya berhasil tanpa deadlock', function () {
    [$first, $second] = [($this->visit)(), ($this->visit)()];

    expect(($this->race)([['medical_record', $first, 0, 'Diagnosis A'], ['medical_record', $second, 0, 'Diagnosis B']], meetBeforeInsert: true))
        ->toBe(['saved', 'saved']);

    expect(MedicalRecord::query()->orderBy('visit_id')->pluck('diagnosis', 'visit_id')->all())->toBe([$first->id => 'Diagnosis A', $second->id => 'Diagnosis B'])
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(2);
});

it('PK-40: odontogram pertama pada dua kunjungan berbeda disimpan bersamaan, keduanya berhasil tanpa deadlock', function () {
    [$first, $second] = [($this->visit)(), ($this->visit)()];
    $caries = ToothCondition::factory()->create();

    expect(($this->race)([['odontogram', $first, 0, $caries->id], ['odontogram', $second, 0, $caries->id]], meetBeforeInsert: true))
        ->toBe(['saved', 'saved']);

    expect(OdontogramEntry::query()->active()->orderBy('visit_id')->pluck('visit_id')->all())->toBe([$first->id, $second->id])
        ->and(Activity::query()->where('description', 'save_odontogram')->count())->toBe(2);
});

it('PK-40: gigi pertama pada dua kunjungan berbeda disimpan bersamaan, keduanya berhasil tanpa deadlock', function () {
    [$first, $second] = [($this->visit)(), ($this->visit)()];

    expect(($this->race)([['periodontal', $first, 0, 16], ['periodontal', $second, 0, 16]], meetBeforeInsert: true))->toBe(['saved', 'saved']);

    expect(DB::table('periodontal_tooth_versions')->count())->toBe(2)
        ->and(PeriodontalMeasurement::query()->active()->count())->toBe(2);
});

/** Id tindakan per catatan yang masih berlaku, urut waktu dipilih. */
function currentTreatmentIds(int $medicalRecordId): array
{
    return DB::table('medical_record_treatments')->where('medical_record_id', $medicalRecordId)->whereNull('superseded_at')
        ->orderBy('id')->pluck('treatment_id')->all();
}

it('D-1027: dua simpan pilihan tindakan dari versi nol pada catatan baru, tepat satu berhasil tanpa pilihan ganda', function () {
    $visit = ($this->visit)();
    [$filling, $scaling] = [Treatment::factory()->create(['name' => 'Tambal gigi']), Treatment::factory()->create(['name' => 'Scaling'])];
    $ids = $filling->id.','.$scaling->id;

    expect(($this->race)([['treatment_choices', $visit, 0, $ids], ['treatment_choices', $visit, 0, $ids]]))
        ->toBe(['rejected:base_version', 'saved']);

    $record = MedicalRecord::query()->sole();
    expect($record->version)->toBe(1)->and(currentTreatmentIds($record->id))->toBe([$filling->id, $scaling->id])
        ->and(DB::table('medical_record_treatments')->count())->toBe(2)
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
});

it('D-1027: dua simpan pilihan tindakan pada catatan yang sudah ada dari versi sama, tepat satu berhasil tanpa pilihan ganda', function () {
    $visit = ($this->visit)();
    [$filling, $scaling, $package] = [
        Treatment::factory()->create(['name' => 'Tambal gigi']), Treatment::factory()->create(['name' => 'Scaling']),
        Treatment::factory()->create(['name' => 'Paket scaling anak']),
    ];
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 3]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $filling->id, 'treatment_name' => 'Tambal gigi']);

    expect(($this->race)([
        ['treatment_choices', $visit, 3, $filling->id.','.$scaling->id], ['treatment_choices', $visit, 3, $filling->id.','.$package->id],
    ]))->toBe(['rejected:base_version', 'saved']);

    expect($record->refresh()->version)->toBe(4)
        ->and(currentTreatmentIds($record->id))->toBeIn([[$filling->id, $scaling->id], [$filling->id, $package->id]])
        ->and(DB::table('medical_record_treatments')->count())->toBe(2)
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
});

it('D-1027: simpan pertama dengan pilihan yang sama pada dua kunjungan berbeda, keduanya berhasil tanpa deadlock', function () {
    [$first, $second] = [($this->visit)(), ($this->visit)()];
    [$filling, $scaling] = [Treatment::factory()->create(['name' => 'Tambal gigi']), Treatment::factory()->create(['name' => 'Scaling'])];
    $ids = $filling->id.','.$scaling->id;

    expect(($this->race)([['treatment_choices', $first, 0, $ids], ['treatment_choices', $second, 0, $ids]], meetBeforeInsert: true))
        ->toBe(['saved', 'saved']);

    foreach (MedicalRecord::query()->get() as $record) {
        expect(currentTreatmentIds($record->id))->toBe([$filling->id, $scaling->id]);
    }
    expect(MedicalRecord::query()->count())->toBe(2)->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(2);
});
