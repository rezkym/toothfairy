<?php

use App\Actions\Admin\CreateTreatment;
use App\Actions\Admin\SyncBuiltInTreatments;
use App\Actions\Admin\UpdateTreatment;
use App\Actions\MedicalRecords\ApproveMedicalChangeRequest;
use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Enums\ChangeRequestStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Clinic;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/*
| Transaksi yang dibatalkan deadlock diulang tanpa sisa percobaan sebelumnya (domains/06-clinical-records/data.md §3, D-1035).
| Ada di folder ini karena Laravel hanya mengulang transaksi terluar, sedangkan test Feature dibungkus transaksi.
*/

beforeEach(function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    Clinic::factory()->create();
    $this->superadmin = User::factory()->create()->assignRole('superadmin');

    // Sesudah data awal: hitung percobaan, lalu gagalkan sekali tepat sesudah query yang memuat `$needle`.
    $this->attempts = 0;
    $this->failOnce = function (string $needle): void {
        Event::listen(TransactionBeginning::class, function (): void {
            $this->attempts++;
        });
        $isFailed = false;
        DB::listen(function (QueryExecuted $query) use ($needle, &$isFailed): void {
            if (! $isFailed && str_starts_with($query->sql, $needle)) {
                $isFailed = true;

                // Pesan yang sama dengan galat 1213 MySQL, sehingga Laravel memperlakukannya sebagai deadlock.
                throw new RuntimeException('Deadlock found when trying to get lock');
            }
        });
    };
});

it('D-1035: simpan rekam medis yang diulang menulis pilihan, versi, dan audit tepat sekali', function () {
    $doctorUser = User::factory()->doctor()->create();
    $session = AppointmentSession::factory()->for($doctorUser->doctor()->sole())->create();
    $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $old = Treatment::factory()->create(['name' => 'Scaling']);
    $new = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 1, 'treatment' => 'Lama']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $old->id]);
    ($this->failOnce)('insert into `activity_log`');

    app(SaveMedicalRecord::class)->handle($visit, ['treatment' => 'Baru', 'treatment_ids' => [$new->id]], $doctorUser, 1);

    expect($this->attempts)->toBe(2)
        ->and($record->refresh()->only(['version', 'treatment']))->toBe(['version' => 2, 'treatment' => 'Baru'])
        ->and(MedicalRecordTreatment::query()->whereNull('superseded_at')->pluck('treatment_id')->all())->toBe([$new->id])
        ->and(MedicalRecordTreatment::query()->count())->toBe(2);
    $audit = Activity::query()->where('description', 'save_medical_record')->sole();
    expect($audit->properties['old']['treatment_choices'])->toBe([['treatment_id' => $old->id, 'treatment_name' => 'Scaling']])
        ->and($audit->properties['new']['treatment_choices'])->toBe([['treatment_id' => $new->id, 'treatment_name' => 'Tambal gigi']]);
});

it('D-1035: persetujuan permintaan yang diulang menulis pilihan, versi, audit, dan notifikasi tepat sekali', function () {
    $doctorUser = User::factory()->doctor()->create();
    $session = AppointmentSession::factory()->for($doctorUser->doctor()->sole())->create();
    $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $old = Treatment::factory()->create(['name' => 'Scaling']);
    $new = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 1, 'treatment' => 'Lama']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $old->id]);
    $assistant = User::factory()->create();
    $choice = fn (Treatment $treatment): array => ['treatment_id' => $treatment->id, 'treatment_name' => $treatment->name];
    $request = MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $assistant->id,
        'before_values' => ['treatment' => 'Lama', 'treatment_choices' => [$choice($old)]],
        'proposed_values' => ['treatment' => 'Baru', 'treatment_choices' => [$choice($new)]],
    ]);
    ($this->failOnce)('insert into `activity_log`');

    app(ApproveMedicalChangeRequest::class)->handle($request, $doctorUser);

    expect($this->attempts)->toBe(2)
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)
        ->and($record->refresh()->only(['version', 'treatment']))->toBe(['version' => 2, 'treatment' => 'Baru'])
        ->and(MedicalRecordTreatment::query()->whereNull('superseded_at')->pluck('treatment_id')->all())->toBe([$new->id])
        ->and(MedicalRecordTreatment::query()->count())->toBe(2)
        ->and(Activity::query()->where('description', 'save_medical_record')->count())->toBe(1)
        ->and($assistant->notifications()->count())->toBe(1);
});

it('D-1035: tambah tindakan yang diulang membuat satu tindakan dan satu audit', function () {
    Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 4]);
    ($this->failOnce)('insert into `activity_log`');

    $created = app(CreateTreatment::class)->handle(['name' => 'Tambal gigi'], $this->superadmin);

    expect($this->attempts)->toBe(2)
        ->and(Treatment::query()->where('name', 'Tambal gigi')->sole()->only(['id', 'sort_order']))->toBe(['id' => $created->id, 'sort_order' => 5])
        ->and(Activity::query()->where('description', 'create_treatment')->count())->toBe(1);
});

it('D-1035: ubah tindakan yang diulang tetap menulis nama baru dan satu audit berisi nilai lama', function () {
    $treatment = Treatment::factory()->create(['name' => 'Tambal gigi']);
    ($this->failOnce)('insert into `activity_log`');

    app(UpdateTreatment::class)->handle($treatment, ['name' => 'Tambal gigi komposit'], $this->superadmin);

    expect($this->attempts)->toBe(2)
        ->and($treatment->refresh()->name)->toBe('Tambal gigi komposit')
        ->and(Activity::query()->where('description', 'update_treatment')->sole()->properties['before']['name'])->toBe('Tambal gigi');
});

it('D-1035: tambah tindakan bawaan yang diulang tidak menggandakan tindakan maupun daftar bentrok', function () {
    Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 0]);
    ($this->failOnce)('insert into `treatments`');

    $clashes = app(SyncBuiltInTreatments::class)->handle([
        ['code' => 'scaling', 'name' => 'Scaling'],
        ['code' => 'tooth_filling', 'name' => 'Tambal gigi'],
    ]);

    expect($this->attempts)->toBe(2)
        ->and($clashes)->toBe([['name' => 'Scaling', 'branchNames' => null]])
        ->and(Treatment::query()->whereNotNull('code')->orderBy('sort_order')->pluck('sort_order', 'code')->all())->toBe(['scaling' => 1, 'tooth_filling' => 2]);
});
