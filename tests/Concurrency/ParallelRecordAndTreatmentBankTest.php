<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/*
| Dokter menyimpan pilihan tindakan saat pengelola mengubah bank tindakan (domains/06-clinical-records/data.md §3).
| Pemeriksaan FK dokter mengunci tindakan menurut urutan pilihan, sedangkan pengelola memindai menurut id, sehingga keduanya
| bisa saling menunggu. MySQL membatalkan transaksi yang paling ringan: pengelola pada bank kecil, dokter pada bank besar
| (pemindaian memegang lebih banyak kunci). Yang dibatalkan diulang, jadi keduanya berhasil (D-1035).
*/

// Isi bank sebelum tiga tindakan uji, dengan percobaan yang diharapkan dari tiap pihak: korban deadlock mencoba dua kali.
dataset('ukuran bank', [
    'bank kecil, pengelola yang diulang' => [0, 1, 2],
    'bank besar, dokter yang diulang' => [2000, 2, 1],
]);

beforeEach(function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    $this->travelTo(CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->create();
    $session = AppointmentSession::factory()->for($this->doctorUser->doctor()->sole())->create();
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->superadmin = User::factory()->create()->assignRole('superadmin');
    // Tiga tindakan uji ber-id terbesar, sesudah `$filler` tindakan lain.
    $this->seedBank = function (int $filler): void {
        foreach (array_chunk($filler === 0 ? [] : range(1, $filler), 200) as $chunk) {
            DB::table('treatments')->insert(array_map(fn (int $number): array => [
                'name' => str_pad(sprintf('Tindakan uji %04d ', $number), 100, 'x'), 'sort_order' => $number, 'is_active' => true,
            ], $chunk));
        }
        $this->small = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => $filler + 1]);
        $this->middle = Treatment::factory()->create(['name' => 'Aplikasi fluor', 'sort_order' => $filler + 2]);
        $this->large = Treatment::factory()->create(['name' => 'Tambal gigi', 'sort_order' => $filler + 3]);
        DB::select('analyze table treatments');
    };
    $this->markers = sys_get_temp_dir().'/record-bank-'.Str::uuid();
    File::makeDirectory($this->markers);

    $this->start = fn (string $mode, User $actor, int|string $target, string $value): InvokedProcess => Process::path(base_path())->timeout(60)->env([
        'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
    ])->start([PHP_BINARY, base_path('tests/Support/save-record-against-treatment-bank.php'), now()->toIso8601String(),
        $mode, (string) $actor->id, (string) $target, $value, $this->markers]);

    $this->waitFor = function (string $marker, InvokedProcess $process): void {
        for ($deadline = microtime(true) + 20; ! is_file($this->markers.'/'.$marker); usleep(5_000)) {
            clearstatcache();
            if (microtime(true) > $deadline || (! $process->running() && ! is_file($this->markers.'/'.$marker))) {
                throw new RuntimeException("Penanda {$marker} tidak tercapai: ".$process->latestOutput().$process->latestErrorOutput());
            }
        }
    };

    $this->outcome = function (InvokedProcess $process): array {
        $result = $process->wait();
        expect($result->exitCode())->toBe(0, $result->errorOutput());

        return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    };

    // Keduanya berhasil, dan simpanan dokter utuh: satu catatan versi satu, pilihan lengkap tanpa ganda, tepat satu audit.
    $this->expectSaved = function (array $doctor, array $manager, array $treatmentIds, int $doctorAttempts, int $managerAttempts): void {
        expect(['dokter' => $doctor['error'], 'pengelola' => $manager['error']])->toBe(['dokter' => null, 'pengelola' => null])
            // Jumlah percobaan membuktikan deadlock-nya terjadi dan siapa korbannya; satu dan satu berarti titik temunya meleset.
            ->and(['dokter' => $doctor['attempts'], 'pengelola' => $manager['attempts']])->toBe(['dokter' => $doctorAttempts, 'pengelola' => $managerAttempts]);
        $record = MedicalRecord::query()->sole();
        expect($record->version)->toBe(1)
            ->and(DB::table('medical_record_treatments')->where('medical_record_id', $record->id)->whereNull('superseded_at')
                ->orderBy('id')->pluck('treatment_id')->all())->toBe($treatmentIds)
            ->and(DB::table('medical_record_treatments')->count())->toBe(count($treatmentIds))
            ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
    };
});

afterEach(function () {
    File::deleteDirectory($this->markers);
});

it('D-1035: pengelola mengganti nama tindakan saat dokter memilihnya, keduanya berhasil', function (int $filler, int $doctorAttempts, int $managerAttempts) {
    ($this->seedBank)($filler);
    $manager = ($this->start)('rename', $this->superadmin, $this->large->id, 'Tambal gigi komposit');
    ($this->waitFor)('manager-holding', $manager);
    $doctor = ($this->start)('save', $this->doctorUser, $this->visit->id, $this->small->id.','.$this->large->id);

    ($this->expectSaved)(($this->outcome)($doctor), ($this->outcome)($manager), [$this->small->id, $this->large->id], $doctorAttempts, $managerAttempts);

    expect($this->large->refresh()->name)->toBe('Tambal gigi komposit')
        ->and(Activity::query()->where('description', 'update_treatment')->count())->toBe(1);
})->with('ukuran bank');

it('D-1035: pengelola menambah tindakan saat dokter memilih, keduanya berhasil', function (int $filler, int $doctorAttempts, int $managerAttempts) {
    ($this->seedBank)($filler);
    $manager = null;
    $doctor = DB::transaction(function () use (&$manager): InvokedProcess {
        Treatment::query()->lockForUpdate()->findOrFail($this->middle->id);
        $manager = ($this->start)('create', $this->superadmin, 0, 'Paket scaling anak');
        ($this->waitFor)('manager-scanning', $manager);
        // Penanda ditulis tepat sebelum query berjalan; jeda ini memberi waktu query itu sampai pada baris yang ditahan.
        usleep(500_000);
        $doctor = ($this->start)('save', $this->doctorUser, $this->visit->id, $this->large->id.','.$this->small->id);
        ($this->waitFor)('doctor-inserting', $doctor);
        usleep(500_000);

        return $doctor;
    });

    ($this->expectSaved)(($this->outcome)($doctor), ($this->outcome)($manager), [$this->large->id, $this->small->id], $doctorAttempts, $managerAttempts);

    expect(Treatment::query()->where('name', 'Paket scaling anak')->count())->toBe(1)
        ->and(Activity::query()->where('description', 'create_treatment')->count())->toBe(1);
})->with('ukuran bank');

it('D-1035: dokter yang mengulang sesudah simpanan lain masuk lebih dulu ditolak pada base_version, simpanan itu utuh', function () {
    ($this->seedBank)(0);
    $doctor = ($this->start)('save-deadlock-once', $this->doctorUser, $this->visit->id, $this->small->id.','.$this->large->id);
    ($this->waitFor)('doctor-rolled-back', $doctor);

    app(SaveMedicalRecord::class)->handle($this->visit, ['treatment' => 'Simpanan lain', 'treatment_ids' => [$this->middle->id]], $this->doctorUser, 0);
    touch($this->markers.'/other-saved');
    $result = ($this->outcome)($doctor);

    expect($result['error_fields'])->toBe(['base_version'])
        ->and($result['attempts'])->toBe(2);
    $record = MedicalRecord::query()->sole();
    expect($record->only(['version', 'treatment']))->toBe(['version' => 1, 'treatment' => 'Simpanan lain'])
        ->and(DB::table('medical_record_treatments')->get(['treatment_id', 'superseded_at'])->map(fn (object $row): array => (array) $row)->all())
        ->toBe([['treatment_id' => $this->middle->id, 'superseded_at' => null]])
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1);
});
