<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;

it('TC-50, ACCESS-11: dokter tanpa asisten membuat mengubah dan menonaktifkan jadwal sendiri', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->actingAs($owner)->post(route('staff.schedules.store'), [
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 7,
        'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 15, 'default_capacity' => 8,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $schedule = PracticeSchedule::query()->sole();
    $this->patch(route('staff.schedules.update', $schedule), ['default_capacity' => 10, 'is_active' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect($schedule->refresh()->default_capacity)->toBe(10)->and($schedule->is_active)->toBeFalse();
    $this->post(route('staff.schedule-exceptions.store'), ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10'])->assertRedirect()->assertSessionHasNoErrors();
    $this->patch(route('staff.schedule-exceptions.update', ScheduleException::query()->sole()), ['reason' => 'Cuti'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ScheduleException::query()->sole()->reason)->toBe('Cuti');
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('activity_log', 4);
});
