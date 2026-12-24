<?php

use App\Actions\Audit\BackfillActivityLogPractices;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| Penulisan dan isi ulang tabel pemetaan `activity_log_practices` (MT-T11.8-01, D-250; rancangan disetujui orchestrator):
| tiap catatan jenis D-250 mendapat pasangan (dokter, cabang) di titik tulis yang sama dengan `activity_log_branches`; cabang NULL
| untuk toleransi keterlambatan; jenis di luar daftar tidak diberi baris; backfill idempoten (dua kali = jumlah baris sama,
| termasuk baris cabang NULL) dan hanya memproses catatan yang belum punya baris; tidak ada yang dihapus.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $this->docA = Doctor::factory()->create();
    $this->docB = Doctor::factory()->create();
    $this->actor = User::factory()->create()->assignRole('superadmin');
});

/** @return list<string> pasangan "dokter:cabang" (cabang NULL = "dokter:-"), terurut */
function practicePairsOf(int $logId): array
{
    return DB::table('activity_log_practices')->where('activity_log_id', $logId)->get()
        ->map(fn (object $row): string => $row->doctor_id.':'.($row->branch_id ?? '-'))->sort()->values()->all();
}

function practiceLogRow(string $logName, string $description, array $properties = [], ?Model $subject = null): Activity
{
    $logger = activity($logName)->causedBy(test()->actor)->withProperties($properties);
    if ($subject !== null) {
        $logger->performedOn($subject);
    }
    $logger->log($description);

    return Activity::query()->latest('id')->firstOrFail();
}

function practiceVisit(Doctor $doctor, Branch $branch): Visit
{
    static $n = 0;
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => CarbonImmutable::parse('2026-12-02 01:00:00', 'UTC')->addHours(++$n), 'ends_at' => CarbonImmutable::parse('2026-12-02 01:30:00', 'UTC')->addHours($n),
    ]);

    return Visit::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $session->id])->id]);
}

/**
 * Satu kasus per description pada tabel pemetaan: [log_name, description, properties(Closure|array), subject(Closure|null), pasangan yang diharapkan (Closure)].
 *
 * @return array<string, array{0: string, 1: string, 2: Closure, 3: Closure|null, 4: Closure}>
 */
dataset('pemetaan jenis log ke praktik', function () {
    $scope = fn ($t, array $extra = []) => ['scope' => ['doctor_id' => $t->docA->id, 'branch_id' => $t->a->id, ...$extra]];
    $pair = fn ($t) => [$t->docA->id.':'.$t->a->id];
    $sessionOf = fn ($t) => AppointmentSession::factory()->create(['doctor_id' => $t->docA->id, 'branch_id' => $t->a->id]);

    $cases = [];
    foreach (['update_practice_schedule', 'create_practice_schedule', 'create_schedule_exception', 'update_schedule_exception'] as $d) {
        $cases["schedules {$d}"] = ['schedules', $d, fn ($t) => ['doctor_id' => $t->docA->id, 'branch_id' => $t->a->id], null, $pair];
    }
    foreach (['create_manual_session', 'update_session'] as $d) {
        $cases["schedules {$d} (properti)"] = ['schedules', $d, fn ($t) => ['doctor_id' => $t->docA->id, 'branch_id' => $t->a->id], null, $pair];
    }
    $cases['schedules update_session (hanya subject sesi)'] = ['schedules', 'update_session', fn ($t) => [], fn ($t) => $sessionOf($t), $pair];
    $cases['appointments cancel_appointment'] = ['appointments', 'cancel_appointment', fn ($t) => ['appointment_session_id' => $sessionOf($t)->id], null, $pair];
    $cases['appointments reschedule_appointment (before/after)'] = ['appointments', 'reschedule_appointment', fn ($t) => ['before' => ['appointment_session_id' => $sessionOf($t)->id], 'after' => ['appointment_session_id' => null]], null, $pair];
    $cases['doctor-settings update_late_tolerance (cabang NULL)'] = ['doctor-settings', 'update_late_tolerance', fn ($t) => ['doctor_id' => $t->docA->id], null, fn ($t) => [$t->docA->id.':-']];
    foreach (['update_doctor_branch_status', 'create_assistant_invite', 'revoke_assistant_invite', 'accept_assistant_invite', 'complete_assignment_onboarding', 'revoke_assignment'] as $d) {
        $cases["access {$d}"] = ['access', $d, fn ($t) => $scope($t), null, $pair];
    }
    // D-600: lima aksi delegasi edit kini kelompok `medical-edit-rights` (pemetaan praktik sama dengan `access`).
    foreach (['grant_medical_edit_delegation', 'revoke_medical_edit_delegation', 'request_medical_edit_delegation', 'approve_medical_edit_delegation_request', 'reject_medical_edit_delegation_request'] as $d) {
        $cases["medical-edit-rights {$d}"] = ['medical-edit-rights', $d, fn ($t) => $scope($t), null, $pair];
    }
    $cases['access update_doctor_branches (before/after.branch_ids)'] = ['access', 'update_doctor_branches', fn ($t) => ['scope' => ['doctor_id' => $t->docA->id], 'before' => ['branch_ids' => [$t->a->id]], 'after' => ['branch_ids' => [$t->a->id, $t->b->id]]], null, fn ($t) => [$t->docA->id.':'.$t->a->id, $t->docA->id.':'.$t->b->id]];

    $visitCase = fn (string $log, string $d, ?Closure $props = null) => [$log, $d, $props ?? fn ($t) => [], fn ($t) => practiceVisit($t->docA, $t->a), $pair];
    foreach (['save_odontogram', 'print_visit_summary'] as $d) {
        $cases["medical-records {$d} (subject Visit)"] = $visitCase('medical-records', $d);
    }
    foreach (['save_medical_record', 'save_follow_up', 'update_medical_record_visibility'] as $d) {
        $cases["medical-records {$d} (subject MedicalRecord)"] = ['medical-records', $d, fn ($t) => [], fn ($t) => MedicalRecord::factory()->create(['visit_id' => practiceVisit($t->docA, $t->a)->id]), $pair];
    }
    foreach (['reject_medical_change_request', 'conflict_medical_change_request'] as $d) {
        $cases["medical-records {$d} (subject MedicalChangeRequest)"] = ['medical-records', $d, fn ($t) => [], fn ($t) => MedicalChangeRequest::factory()->create(['medical_record_id' => MedicalRecord::factory()->create(['visit_id' => practiceVisit($t->docA, $t->a)->id])->id]), $pair];
    }
    foreach (['upload_medical_file', 'download_medical_file', 'update_medical_file_visibility'] as $d) {
        $cases["medical-files {$d} (properties.visit_id)"] = ['medical-files', $d, fn ($t) => ['visit_id' => practiceVisit($t->docA, $t->a)->id], null, $pair];
    }
    $cases['medical-records view_cross_doctor_history (pembaca + pemilik data)'] = ['medical-records', 'view_cross_doctor_history', fn ($t) => ['doctor_ids' => [$t->docA->id, $t->docB->id]], fn ($t) => practiceVisit($t->docA, $t->a), fn ($t) => [$t->docA->id.':'.$t->a->id, $t->docB->id.':'.$t->a->id]];

    return $cases;
});

it('D-250: penulisan catatan mengisi pasangan (dokter, cabang) yang benar untuk tiap description pada tabel pemetaan', function (string $logName, string $description, Closure $properties, ?Closure $subject, Closure $expected) {
    $log = practiceLogRow($logName, $description, $properties($this), $subject === null ? null : $subject($this));

    expect(practicePairsOf($log->id))->toBe(collect($expected($this))->sort()->values()->all());
})->with('pemetaan jenis log ke praktik');

it('D-250: jenis di luar daftar tidak pernah diberi baris pasangan', function () {
    $user = $this->docA->user;
    $props = ['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id, 'scope' => ['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id]];
    foreach ([['auth', 'login'], ['auth', 'issue_manual_password_reset'], ['system-settings', 'update_system_setting'], ['whatsapp', 'reset_whatsapp_pairing'], ['reports', 'export_operational_report'],
        ['patients', 'update_patient_identity'], ['tooth-conditions', 'update_tooth_condition'], ['treatments', 'update_treatment'], ['consents', 'publish_consent_text'], ['branches', 'update_branch'],
        ['access', 'update_user_access'], ['access', 'update_account_status'], ['access', 'assign_role'], ['access', 'update_doctor_status']] as [$logName, $description]) {
        $log = practiceLogRow($logName, $description, $props, $user);

        expect(practicePairsOf($log->id))->toBe([], "{$logName}/{$description}");
    }
});

it('D-250: baris pasangan ikut transaksi penulis dan hilang bersama catatannya (cascade, retensi)', function () {
    $log = practiceLogRow('doctor-settings', 'update_late_tolerance', ['doctor_id' => $this->docA->id]);
    expect(practicePairsOf($log->id))->toHaveCount(1);

    try {
        DB::transaction(function () {
            practiceLogRow('schedules', 'update_practice_schedule', ['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id]);
            throw new RuntimeException('batal');
        });
    } catch (RuntimeException) {
    }
    expect(DB::table('activity_log_practices')->count())->toBe(1);

    $log->delete();
    expect(DB::table('activity_log_practices')->count())->toBe(0);
});

it('D-250: backfill mengisi catatan lama, idempoten (dua kali = jumlah baris sama, termasuk cabang NULL), dan tidak menyentuh yang sudah punya baris', function () {
    $tolerance = practiceLogRow('doctor-settings', 'update_late_tolerance', ['doctor_id' => $this->docA->id]);
    $schedule = practiceLogRow('schedules', 'update_practice_schedule', ['doctor_id' => $this->docA->id, 'branch_id' => $this->a->id]);
    $medical = practiceLogRow('medical-files', 'download_medical_file', ['visit_id' => practiceVisit($this->docB, $this->b)->id]);
    $outside = practiceLogRow('auth', 'login', ['user_id' => 1]);
    $untouched = practiceLogRow('schedules', 'update_practice_schedule', ['doctor_id' => $this->docB->id, 'branch_id' => $this->b->id]);
    $before = DB::table('activity_log_practices')->where('activity_log_id', $untouched->id)->pluck('id')->all();
    DB::table('activity_log_practices')->whereIn('activity_log_id', [$tolerance->id, $schedule->id, $medical->id])->delete();

    $added = app(BackfillActivityLogPractices::class)->handle();
    $total = DB::table('activity_log_practices')->count();
    $second = app(BackfillActivityLogPractices::class)->handle();

    expect($added)->toBe(3)->and($second)->toBe(0)->and(DB::table('activity_log_practices')->count())->toBe($total);
    expect(practicePairsOf($tolerance->id))->toBe([$this->docA->id.':-'])
        ->and(practicePairsOf($schedule->id))->toBe([$this->docA->id.':'.$this->a->id])
        ->and(practicePairsOf($medical->id))->toBe([$this->docB->id.':'.$this->b->id])
        ->and(practicePairsOf($outside->id))->toBe([])
        ->and(DB::table('activity_log_practices')->where('activity_log_id', $untouched->id)->pluck('id')->all())->toBe($before);
});
