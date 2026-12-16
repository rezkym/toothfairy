<?php

use App\Actions\Assistants\CompleteAssignmentOnboarding;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-23, PK-24, D-647, D-648 (domains/03-schedule-sessions/spec.md §4; domains/02-access-organization/spec-aturan-operasional.md §4.10):
 * onboarding menolak durasi sesi di atas jam praktik per baris, dan toleransi dinilai sesudah baris jadwal permintaan tersimpan
 * (dalam transaksi yang sama).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    $this->assistant = User::factory()->withCurrentConsent()->create();
    $this->doctor = Doctor::factory()->create(['late_after_minutes' => null]);
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->otherBranch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Rahasia Seberang']);
    foreach ([$this->branch, $this->otherBranch] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 7, 'max_capacity' => 10]);
    $this->assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
    ]);
    $this->row = fn (string $start, string $end, int $duration, array $changes = []): array => array_replace([
        'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => $duration, 'default_capacity' => 5,
    ], $changes);
    $this->payload = fn (array $rows, int $tolerance = 15) => [
        'late_after_minutes' => $tolerance, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true, 'practice_schedules' => $rows,
    ];
    $this->complete = fn (array $rows, int $tolerance = 15) => $this->actingAs($this->assistant)
        ->postJson(route('staff.onboarding.complete', $this->assignment), ($this->payload)($rows, $tolerance));
    $this->assertNothingSaved = function (int $schedules = 0): void {
        expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)->and($this->assignment->configured_at)->toBeNull();
        $this->assertDatabaseCount('practice_schedules', $schedules);
        $this->assertDatabaseCount('activity_log', 0);
    };
});

it('PK-23, D-647: baris onboarding 09.00–12.00 menerima durasi 180 dan menolak 181 pada baris itu, tanpa menyimpan apa pun', function (int $duration, bool $accepted) {
    $response = ($this->complete)([($this->row)('09:00', '12:00', $duration)]);

    if ($accepted) {
        $response->assertRedirect();
        expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::Active)
            ->and(PracticeSchedule::query()->sole()->session_duration_minutes)->toBe($duration);

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors', [
        'practice_schedules.0.session_duration_minutes' => ['Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.'],
    ]);
    ($this->assertNothingSaved)();
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
})->with([[180, true], [181, false]]);

it('PK-23, D-647: tiap baris dinilai sendiri dan galat memakai indeks barisnya', function () {
    $response = ($this->complete)([
        ($this->row)('08:00', '10:00', 120), ($this->row)('08:00', '09:00', 61, ['day_of_week' => 2]), ($this->row)('08:00', '11:00', 181, ['day_of_week' => 3]),
    ]);

    $response->assertUnprocessable()->assertJsonPath('errors', [
        'practice_schedules.1.session_duration_minutes' => ['Durasi sesi maksimal 60 menit, sepanjang jam praktik jadwal ini.'],
        'practice_schedules.2.session_duration_minutes' => ['Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.'],
    ]);
    ($this->assertNothingSaved)();
});

it('PK-23, D-647: baris jadwal tersimpan yang hanya jamnya diubah dinilai dari nilai akhir', function () {
    $schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 240,
    ]);

    ($this->complete)([($this->row)('08:00', '11:00', 240, ['id' => $schedule->id])])->assertUnprocessable()
        ->assertJsonPath('errors', ['practice_schedules.0.session_duration_minutes' => ['Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.']]);

    expect($schedule->refresh()->getRawOriginal('end_time'))->toBe('12:00:00');
    ($this->assertNothingSaved)(1);
});

it('PK-23, D-647: Action onboarding melempar galat durasi dengan kunci berindeks dan membatalkan transaksi', function () {
    $run = fn () => app(CompleteAssignmentOnboarding::class)->handle($this->assignment, ($this->payload)([($this->row)('09:00', '12:00', 181)]), $this->assistant);

    expect($run)->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toBe(['practice_schedules.0.session_duration_minutes' => ['Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.']]);
    });
    ($this->assertNothingSaved)();
});

it('PK-24, D-648: toleransi dinilai sesudah baris permintaan tersimpan: 120 diterima dan 121 ditolak dengan jadwal dan penugasan dibatalkan', function (int $tolerance, bool $accepted) {
    $response = ($this->complete)([($this->row)('08:00', '10:00', 30)], $tolerance);

    if ($accepted) {
        $response->assertRedirect();
        expect($this->doctor->refresh()->late_after_minutes)->toBe($tolerance)->and($this->assignment->refresh()->status)->toBe(AssignmentStatus::Active);

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors', [
        'late_after_minutes' => ['Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.'],
    ]);
    ($this->assertNothingSaved)();
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
})->with([[120, true], [121, false]]);

it('PK-24, D-648: batas onboarding ikut jadwal dokter di cabang lain, pesan tidak menyebut nama cabang', function () {
    PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->otherBranch->id, 'day_of_week' => 2, 'start_time' => '08:00:00', 'end_time' => '13:00:00',
    ]); // 300 menit

    ($this->complete)([($this->row)('08:00', '10:00', 30)], 300)->assertRedirect();
    expect($this->doctor->refresh()->late_after_minutes)->toBe(300);
});

it('PK-24, D-648: toleransi tersimpan yang sama dengan kiriman tetap dinilai, jadwal yang diperpendek di permintaan menurunkan batas', function () {
    $schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'start_time' => '08:00:00', 'end_time' => '12:00:00',
    ]);
    $this->doctor->update(['late_after_minutes' => 200]);

    $response = ($this->complete)([($this->row)('08:00', '10:00', 30, ['id' => $schedule->id])], 200)->assertUnprocessable();

    expect($response->json('errors.late_after_minutes.0'))->toBe('Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');
    expect($schedule->refresh()->getRawOriginal('end_time'))->toBe('12:00:00')->and($this->doctor->refresh()->late_after_minutes)->toBe(200);
});

it('PK-24, D-648: onboarding yang lolos menulis audit update_late_tolerance sekali dengan nilai lama dan baru', function () {
    ($this->complete)([($this->row)('08:00', '10:00', 30)], 60)->assertRedirect();

    $audit = Activity::query()->where('description', 'update_late_tolerance')->sole();
    expect($audit->log_name)->toBe('doctor-settings')->and($audit->causer_id)->toBe($this->assistant->id)
        ->and($audit->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'before' => ['late_after_minutes' => null], 'after' => ['late_after_minutes' => 60],
        ]);
});

it('PK-24, D-648: tanpa jadwal aktif di cabang penugasan galat jadwal tetap yang muncul, bukan galat toleransi', function () {
    ($this->complete)([($this->row)('08:00', '10:00', 30, ['is_active' => false])])->assertUnprocessable()
        ->assertJsonPath('errors.practice_schedules.0', 'Tambahkan atau aktifkan minimal satu jadwal praktik untuk dokter di cabang ini.');
    ($this->assertNothingSaved)(0);
});
