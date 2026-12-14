<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Gagal-tertutup lingkup riwayat perubahan (perbaikan MT-T11.8-01, D-250, D-244 P4): pemirsa yang lingkupnya terbatas tetapi tidak
| punya satu pun klausul pembatas (mis. role dokter tanpa profil dokter, asisten tanpa assignment Active) tidak boleh melihat
| apa pun. Closure `where` kosong diabaikan Laravel, sehingga tanpa penjaga query tidak dibatasi sama sekali.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->alpha = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $this->beta = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $this->doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->alpha->id]);
    $this->actor = User::factory()->create()->assignRole('superadmin');
    $this->branchLog = fn (Branch $branch) => failClosedLog('schedules', 'update_practice_schedule', ['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->alpha->id]);
    $visit = Visit::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $session->id])->id]);
    failClosedLog('medical-records', 'save_odontogram', ['method' => 'direct'], $visit);
    failClosedLog('medical-files', 'download_medical_file', ['visit_id' => $visit->id]);
    failClosedLog('auth', 'login', ['user_id' => 1]);
    failClosedLog('system-settings', 'update_system_setting', ['key' => 'x']);
    ($this->branchLog)($this->alpha);
    ($this->branchLog)($this->beta);
});

function failClosedLog(string $logName, string $description, array $properties = [], $subject = null): int
{
    $logger = activity($logName)->causedBy(test()->actor)->withProperties($properties);
    if ($subject !== null) {
        $logger->performedOn($subject);
    }
    $logger->log($description);

    return (int) Activity::query()->latest('id')->value('id');
}

function failClosedViewer(array $roles): User
{
    $user = User::factory()->withCurrentConsent()->create();
    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

it('gagal-tertutup: role dokter tanpa profil dokter tidak melihat catatan apa pun, tanpa akses medis, filter tetap terbatas', function () {
    $viewer = failClosedViewer(['doctor']);

    $this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data', [])->where('scope', 'practice')->where('practice_roles', ['doctor'])->where('can_view_medical_logs', false)
        ->where('options.log_names', fn ($names) => collect($names)->pluck('value')->sort()->values()->all() === ['access', 'appointments', 'doctor-settings', 'medical-edit-rights', 'schedules']));
    $this->actingAs($viewer)->get('/admin/audit-log?log_name=medical-records')->assertSessionHasErrors('log_name');
    $this->actingAs($viewer)->get('/admin/audit-log?log_name=schedules')->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.data', []));
});

it('gagal-tertutup: dokter tanpa profil + asisten tanpa assignment Active melihat kosong', function () {
    $viewer = failClosedViewer(['doctor', 'assistant']);

    $this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data', [])->where('can_view_medical_logs', false)->where('practice_roles', ['doctor', 'assistant']));
});

it('gagal-tertutup: Admin cabang + dokter tanpa profil hanya melihat catatan cabangnya, tanpa medical-*', function () {
    $viewer = failClosedViewer(['admin', 'doctor']);
    $viewer->adminBranches()->attach($this->alpha->id);

    $this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->assertInertia(function (Assert $page) {
        $logs = collect($page->toArray()['props']['logs']['data']);
        expect($logs)->toHaveCount(1)->and($logs->first()['log_name'])->toBe('schedules');
        $page->where('scope', 'branches_practice')->where('can_view_medical_logs', false);
    });
});

it('gagal-tertutup: asisten tanpa assignment Active dan Admin tanpa cabang yang juga dokter tanpa profil melihat kosong', function () {
    $assistant = failClosedViewer(['assistant']);
    $response = $this->actingAs($assistant)->get('/admin/audit-log'); // tanpa assignment Active: dialihkan atau kosong
    expect($response->status() === 302 || $response->inertiaProps('logs.data') === [])->toBeTrue();

    $adminNoBranchDoctorNoProfile = failClosedViewer(['admin', 'doctor']);
    $this->actingAs($adminNoBranchDoctorNoProfile)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.data', []));
});
