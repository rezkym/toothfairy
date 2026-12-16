<?php

use App\Actions\Queue\CallNextAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->actor = User::factory()->doctor()->create();
    $doctor = $this->actor->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour(),
    ]);
});

it('D-153: panggil berikutnya mengunci sesi lalu memilih waiting menurut sort_order dan id', function () {
    $first = Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 1, 'sort_order' => 2]);
    $second = Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 2, 'sort_order' => 1]);
    $third = Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 3, 'sort_order' => 1]);
    $action = app(CallNextAppointment::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $called = $action->handle($this->session, $this->actor);
        $queries = collect(DB::getQueryLog())->pluck('query');
    } finally {
        DB::disableQueryLog();
    }
    // D-153, D-638 (c): di dalam transaksi, kunci dokter lalu kunci sesi, keduanya `for update`, mendahului pemilihan waiting
    // (bacaan kandidat di luar transaksi mendahului keduanya dan tidak mengunci).
    $isLock = fn (string $table): Closure => fn (string $query): bool => str_contains($query, "from `{$table}`") && str_contains($query, 'for update');
    $doctorLock = $queries->search($isLock('doctors'));
    $sessionLock = $queries->search($isLock('appointment_sessions'));
    $picksInTransaction = $queries->keys()->filter(fn (int $index): bool => $index > $doctorLock
        && str_contains($queries[$index], 'from `appointments`') && str_contains($queries[$index], '`sort_order`'));
    expect($doctorLock)->toBeInt()->and($sessionLock)->toBeInt()->and($doctorLock)->toBeLessThan($sessionLock)
        ->and($picksInTransaction)->not->toBeEmpty()
        ->and($picksInTransaction->every(fn (int $index): bool => $index > $sessionLock))->toBeTrue()
        ->and($called->id)->toBe($second->id)->and($called->status)->toBe(AppointmentStatus::InService)
        ->and($first->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($third->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($this->session->refresh()->current_appointment_id)->toBe($second->id)
        ->and($this->session->queue_version)->toBe(1);
    $this->assertDatabaseHas('visits', ['appointment_id' => $second->id, 'finished_at' => null]);
    $this->assertDatabaseHas('appointment_events', ['appointment_id' => $second->id, 'actor_user_id' => $this->actor->id, 'to_status' => 'in_service']);
});

it('D-153: tanpa waiting memberi galat status yang sama tanpa perubahan', function () {
    $action = app(CallNextAppointment::class);
    try {
        $action->handle($this->session, $this->actor);
        test()->fail('Seharusnya tidak ada pasien menunggu.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => [trans('queue.no_waiting')]]);
    }
    expect($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('D-153: otorisasi diperiksa lagi di dalam Action sebelum perubahan', function () {
    $actor = User::factory()->create();
    $action = app(CallNextAppointment::class);
    expect(fn () => $action->handle($this->session, $actor))->toThrow(AuthorizationException::class);
    expect($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('appointment_events', 0);
});
