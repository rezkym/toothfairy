<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDateTime(2036, 11, 9, 3, 0));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actingAs($this->owner);
});

it('R-03, D-95: nilai aktif dan riwayat kosong memiliki kontrak whitelist per dokter', function (?int $minutes) {
    $this->doctor->update(['late_after_minutes' => $minutes]);

    $this->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/schedules/index')
        ->where('doctors', [[
            'id' => $this->doctor->id,
            'display_name' => $this->doctor->display_name,
            'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => $this->branch->timezone]],
            'late_after_minutes' => $minutes,
            'late_tolerance_last_change' => null,
            'late_tolerance_applies_to_other_branches' => false, // D-244 P5: kunci baru
            'late_tolerance_limit_minutes' => null, // PK-24, D-648: belum ada jadwal atau sesi
        ]]));
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 15]);

it('TC-14, R-03, D-95: perubahan oleh dokter asisten atau Superadmin tampil dengan nama akun dan waktu UTC', function (string $role) {
    $actor = match ($role) {
        'doctor' => $this->owner,
        'assistant' => User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
    };
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]); // PK-24, D-648: toleransi perlu batas
    $actor->update(['name' => 'Nama akun pengubah']);
    $this->actingAs($actor)->patch(route('staff.doctors.late-tolerance.update', $this->doctor), ['late_after_minutes' => 30])
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_after_minutes', 30)
        ->where('doctors.0.late_tolerance_last_change', ['causer_name' => 'Nama akun pengubah', 'changed_at' => '2036-11-09T03:00:00.000000Z']));

    $actor->update(['name' => 'Nama akun terbaru']);
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_tolerance_last_change.causer_name', 'Nama akun terbaru'));
})->with(['doctor', 'assistant', 'superadmin']);

it('R-03, D-95: aktor null terhapus atau bukan User tetap menampilkan waktu dan nama null', function (string $causer) {
    $actor = User::factory()->create();
    $audit = activity('doctor-settings')->performedOn($this->doctor)->causedBy($actor)->log('update_late_tolerance');
    match ($causer) {
        'null' => $audit->update(['causer_type' => null, 'causer_id' => null]),
        'deleted' => $actor->delete(),
        'non_user' => $audit->update(['causer_type' => Branch::class, 'causer_id' => $this->branch->id]),
    };

    $this->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_tolerance_last_change', ['causer_name' => null, 'changed_at' => '2036-11-09T03:00:00.000000Z']));
})->with(['null', 'deleted', 'non_user']);

it('R-03, D-95: terakhir memakai created_at dahulu lalu id dan mengabaikan audit log deskripsi serta subject lain', function () {
    $earlierActor = User::factory()->create(['name' => 'Pengubah awal']);
    $latestActor = User::factory()->create(['name' => 'Pengubah terakhir']);
    activity('doctor-settings')->performedOn($this->doctor)->causedBy($earlierActor)->log('update_late_tolerance');
    activity('doctor-settings')->performedOn($this->doctor)->causedBy($latestActor)->log('update_late_tolerance');
    $older = activity('doctor-settings')->performedOn($this->doctor)->causedBy($earlierActor)->log('update_late_tolerance');
    $older->update(['created_at' => now()->subDay()]);
    $this->travel(1)->minutes();
    activity('access')->performedOn($this->doctor)->causedBy($earlierActor)->log('update_late_tolerance');
    activity('doctor-settings')->performedOn($this->doctor)->causedBy($earlierActor)->log('other_setting');
    $wrongSubject = activity('doctor-settings')->performedOn($this->branch)->causedBy($earlierActor)->log('update_late_tolerance');
    $wrongSubject->update(['subject_id' => $this->doctor->id]);
    activity('doctor-settings')->performedOn(Doctor::factory()->create())->causedBy($earlierActor)->log('update_late_tolerance');
    $this->doctor->update(['late_after_minutes' => 45]);

    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_after_minutes', 45)
        ->where('doctors.0.late_tolerance_last_change', ['causer_name' => 'Pengubah terakhir', 'changed_at' => '2036-11-09T03:00:00.000000Z']));
});

it('R-03, D-95: konfirmasi nilai sama tidak mengganti info perubahan terakhir', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]); // PK-24, D-648: toleransi perlu batas
    $this->patch(route('staff.doctors.late-tolerance.update', $this->doctor), ['late_after_minutes' => 15])->assertRedirect();
    $this->travel(1)->hours();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->actingAs($assistant)->patch(route('staff.doctors.late-tolerance.update', $this->doctor), ['late_after_minutes' => 15])->assertRedirect();

    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_tolerance_last_change', ['causer_name' => $this->owner->name, 'changed_at' => '2036-11-09T03:00:00.000000Z']));
    $this->assertDatabaseCount('activity_log', 1);
});

it('TC-13, R-03, D-92/95: perubahan lewat onboarding tampil sesudah assignment aktif', function () {
    $assistant = User::factory()->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $assistant->id,
    ]);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actingAs($assistant)->post(route('staff.onboarding.complete', $assignment), [
        'late_after_minutes' => 25, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
    ])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_after_minutes', 25)
        ->where('doctors.0.late_tolerance_last_change', ['causer_name' => $assistant->name, 'changed_at' => '2036-11-09T03:00:00.000000Z']));
});

it('ACCESS-07, R-03, D-95: dokter dan cabang di luar scope tidak masuk props toleransi', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreignDoctor = Doctor::factory()->create(['late_after_minutes' => 55]);
    DoctorBranch::factory()->create(['doctor_id' => $foreignDoctor->id, 'branch_id' => $this->branch->id]);
    activity('doctor-settings')->performedOn($foreignDoctor)->causedBy($foreignDoctor->user()->sole())->log('update_late_tolerance');
    $this->doctor->update(['late_after_minutes' => 20]);

    $this->actingAs($assistant)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('doctors', [[
            'id' => $this->doctor->id, 'display_name' => $this->doctor->display_name,
            'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => $this->branch->timezone]],
            'late_after_minutes' => 20, 'late_tolerance_last_change' => null,
            // D-244 P5: dokter juga praktik di cabang lain di luar scope asisten → true (tanpa menyebut cabangnya, P6).
            'late_tolerance_applies_to_other_branches' => true,
            'late_tolerance_limit_minutes' => null, // PK-24, D-648: belum ada jadwal atau sesi
        ]]));
});

it('R-03, D-95: query tidak bertambah dari satu ke empat dokter dan lazy loading dilarang', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]); // PK-24: toleransi perlu batas
    $this->patch(route('staff.doctors.late-tolerance.update', $this->doctor), ['late_after_minutes' => 15])->assertRedirect();
    $this->actingAs($assistant)->get(route('staff.schedules.index'))->assertOk();
    $queryCounts = [];
    $wasPreventingLazyLoading = Model::preventsLazyLoading();
    Model::preventLazyLoading();
    try {
        foreach ([1, 4] as $doctorCount) {
            if ($doctorCount === 4) {
                foreach (range(1, 3) as $index) {
                    $doctor = Doctor::factory()->create(['late_after_minutes' => 15 + $index]);
                    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
                    DoctorAssistantAssignment::factory()->create([
                        'doctor_id' => $doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $assistant->id,
                        'status' => AssignmentStatus::Active, 'configured_at' => now(),
                    ]);
                    activity('doctor-settings')->performedOn($doctor)->causedBy($doctor->user()->sole())->log('update_late_tolerance');
                }
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('doctors', $doctorCount)
                ->where('doctors.0.late_tolerance_last_change.causer_name', $this->owner->name));
            $queries = collect(DB::getQueryLog());
            DB::disableQueryLog();
            $queryCounts[] = $queries->count();
            expect($queries->filter(fn (array $query): bool => str_contains($query['query'], 'from `activity_log`')))->toHaveCount(1);
        }
        expect($queryCounts[1])->toBe($queryCounts[0]);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
        Model::preventLazyLoading($wasPreventingLazyLoading);
    }
});
