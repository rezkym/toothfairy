<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('D-255: jumlah query halaman antrean tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    $this->withoutVite();
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->running()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $countQueries = function () use ($owner, $session): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get('/staff/queue?session_id='.$session->id)->assertOk();

        return count(DB::getQueryLog());
    };
    $addRows = fn (int $count, int $offset) => Appointment::factory()->registered()->count($count)
        ->sequence(fn ($sequence) => ['queue_number' => $offset + $sequence->index + 1, 'sort_order' => $offset + $sequence->index + 1])
        ->create(['appointment_session_id' => $session->id]);
    $addRows(2, 0);
    $countQueries(); // pemanasan: cache izin dimuat sekali per proses, bukan per baris
    $few = $countQueries();
    $addRows(25, 2);

    expect($countQueries())->toBe($few);
});

it('domains/05-queue/backend.md §5: dengan jadwal mundur aktif jumlah query halaman antrean tetap saat baris bertambah', function () {
    $this->withoutVite();
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->running()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $countQueries = function () use ($owner, $session): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($owner)->get('/staff/queue?session_id='.$session->id)->assertOk();

        return count(DB::getQueryLog());
    };
    $addRows = fn (int $count, int $offset) => Appointment::factory()->registered()->count($count)
        ->sequence(fn ($sequence) => ['queue_number' => $offset + $sequence->index + 1, 'sort_order' => $offset + $sequence->index + 1])
        ->create(['appointment_session_id' => $session->id]);
    $addRows(2, 0);
    app(SaveSessionDelay::class)->handle($session, ['minutes' => 10, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false], $owner);
    $countQueries(); // pemanasan: cache izin dimuat sekali per proses, bukan per baris
    $few = $countQueries();
    $addRows(25, 2);

    expect($countQueries())->toBe($few);
});
