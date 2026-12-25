<?php

use App\Enums\AssignmentStatus;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * PK-22, SCHED-10, D-489, D-642 (domains/03-schedule-sessions/spec.md §4, domains/02-access-organization/spec-aturan-operasional.md §4.10
 * butir 6): larangan bentrok sesi dokter berlaku pada onboarding, termasuk antarbaris. Minggu 2036-11-09 07.00 WIB.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    $this->assistant = User::factory()->withCurrentConsent()->create();
    $this->doctor = Doctor::factory()->create(['late_after_minutes' => null]);
    [$this->branch, $this->otherBranch] = [Branch::factory()->withOpeningHours()->create(['name' => 'Padang Uji']), Branch::factory()->withOpeningHours()->create(['name' => 'Bukittinggi Uji'])];
    foreach ([$this->branch, $this->otherBranch] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
    ]);
    $this->saved = fn (string $start, string $end, array $changes = []): PracticeSchedule => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60,
    ], $changes));
    $this->row = fn (string $start, string $end, array $changes = []): array => array_replace([
        'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes);
    $this->complete = fn (array $rows) => $this->actingAs($this->assistant)->postJson(route('staff.onboarding.complete', $this->assignment), [
        'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true, 'practice_schedules' => $rows,
    ]);
    $this->message = fn (string $date): array => ["Jam praktik bertumpang tindih dengan sesi lain dokter ini pada {$date}. Silakan pilih jam lain."];
    $this->assertNothingSaved = function (int $schedules): void {
        expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
            ->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
        $this->assertDatabaseCount('practice_schedules', $schedules);
        $this->assertDatabaseCount('activity_log', 0);
    };
});

it('PK-22, D-642: baris yang beririsan dengan jadwal atau sesi dokter di cabang lain ditolak di baris itu tanpa menyimpan apa pun', function (string $source) {
    $source === 'jadwal' ? ($this->saved)('11:00:00', '13:00:00', ['branch_id' => $this->otherBranch->id])
        : AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->otherBranch->id, 'starts_at' => '2036-11-10 04:30:00', 'ends_at' => '2036-11-10 05:00:00']);

    $response = ($this->complete)([($this->row)('08:00', '10:00', ['day_of_week' => 2]), ($this->row)('08:00', '12:00')]);

    $response->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.1.start_time' => ($this->message)('Senin, 10 November 2036')]);
    expect($response->getContent())->not->toContain('Bukittinggi');
    ($this->assertNothingSaved)($source === 'jadwal' ? 1 : 0);
})->with(['jadwal', 'sesi']);

it('PK-22, D-642: baris yang tepat bersambung dengan jadwal cabang lain dan dengan baris lain diterima', function () {
    ($this->saved)('12:00:00', '14:00:00', ['branch_id' => $this->otherBranch->id]);

    ($this->complete)([($this->row)('08:00', '10:00'), ($this->row)('10:00', '12:00')])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('practice_schedules', 3);
});

it('PK-22, D-642: dua baris baru yang saling bentrok ditolak di kedua baris', function () {
    ($this->complete)([($this->row)('08:00', '10:00'), ($this->row)('08:00', '09:00', ['day_of_week' => 3]), ($this->row)('09:30', '11:30')])
        ->assertUnprocessable()->assertJsonPath('errors', [
            'practice_schedules.0.start_time' => ($this->message)('Senin, 10 November 2036'),
            'practice_schedules.2.start_time' => ($this->message)('Senin, 10 November 2036'),
        ]);
    ($this->assertNothingSaved)(0);
});

it('PK-22, D-642: dua baris yang bertukar jam diterima', function () {
    [$first, $second] = [($this->saved)('08:00:00', '10:00:00'), ($this->saved)('10:00:00', '12:00:00')];

    ($this->complete)([($this->row)('10:00', '12:00', ['id' => $first->id]), ($this->row)('08:00', '10:00', ['id' => $second->id])])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($first->refresh()->start_time)->toBe('10:00:00')->and($second->refresh()->start_time)->toBe('08:00:00');
});

it('PK-22, D-642: baris lama yang slotnya tidak berubah tidak ditandai walau bentrok, baris barunya ditandai', function () {
    $schedule = ($this->saved)('08:00:00', '10:00:00');

    ($this->complete)([($this->row)('08:00', '10:00', ['id' => $schedule->id, 'default_capacity' => 7]), ($this->row)('09:00', '11:00')])
        ->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.1.start_time' => ($this->message)('Senin, 10 November 2036')]);
    ($this->assertNothingSaved)(1);
});

it('PK-22, D-642: baris yang diaktifkan kembali diperiksa, baris nonaktif tidak', function (bool $isActive) {
    ($this->saved)('08:00:00', '10:00:00', ['branch_id' => $this->otherBranch->id]);
    $inactive = ($this->saved)('08:00:00', '10:00:00', ['is_active' => false]);
    ($this->saved)('13:00:00', '14:00:00');

    $response = ($this->complete)([($this->row)('08:00', '10:00', ['id' => $inactive->id, 'is_active' => $isActive])]);

    $isActive ? $response->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.0.start_time' => ($this->message)('Senin, 10 November 2036')])
        : $response->assertRedirect()->assertSessionHasNoErrors();
})->with([true, false]);

it('PK-22, D-100: onboarding tidak melakukan bacaan biasa di dalam transaksi sebelum kunci dokter', function () {
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    ($this->complete)([($this->row)('08:00', '10:00')])->assertRedirect()->assertSessionHasNoErrors();

    expect($reads[0])->toContain('from `doctors`')->toContain('for update')
        ->and($reads[1])->toContain('from `branches`')->toContain('lock in share mode')
        ->and($reads[2])->toContain('from `doctor_branches`')->toContain('for update')
        ->and($reads[3])->toContain('from `doctor_assistant_assignments`')->toContain('for update');
});
