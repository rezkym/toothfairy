<?php

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\MarkAppointmentNoShow;
use App\Actions\Queue\RestoreAppointmentToQueue;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    // Tandai Tidak Hadir menerima pilihan WhatsApp sebagai argumen terakhir; aksi antrean lain tidak.
    $this->extraArguments = fn (string $action): array => $action === MarkAppointmentNoShow::class ? [new WhatsappSendChoice(false, null)] : [];
    $this->prepare = function (AppointmentSession $session, AppointmentStatus $status): Appointment {
        $appointment = Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'status' => $status]);
        if ($status === AppointmentStatus::InService) {
            Visit::factory()->create([
                'appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id,
                'doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id, 'started_at' => now(), 'finished_at' => null,
            ]);
            $session->update(['current_appointment_id' => $appointment->id]);
        }

        return $appointment;
    };
});

dataset('aksi antrean', [
    'check-in' => ['checkIn', CheckInAppointment::class, AppointmentStatus::Registered, AppointmentStatus::Waiting],
    'panggil' => ['startService', StartAppointmentService::class, AppointmentStatus::Waiting, AppointmentStatus::InService],
    'selesai' => ['complete', CompleteAppointment::class, AppointmentStatus::InService, AppointmentStatus::Completed],
    'tidak hadir' => ['markNoShow', MarkAppointmentNoShow::class, AppointmentStatus::Waiting, AppointmentStatus::NoShow],
    'pulihkan' => ['restore', RestoreAppointmentToQueue::class, AppointmentStatus::NoShow, AppointmentStatus::Waiting],
]);

it('domains/02-access-organization/spec.md §6.3, D-147: permission queue.manage wajib, termasuk Superadmin, dan appointments.manage tidak menggantikannya', function (string $ability, string $action, AppointmentStatus $from) {
    $appointment = ($this->prepare)($this->session, $from);
    Role::findByName('doctor')->revokePermissionTo('queue.manage');
    try {
        app($action)->handle($appointment, $this->staff, ...($this->extraArguments)($action));
        $this->fail('Tanpa queue.manage harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBeNull();
    }
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    Role::findByName('superadmin')->revokePermissionTo('queue.manage');
    expect(Gate::forUser($superadmin)->inspect($ability, $appointment)->allowed())->toBeFalse();
    expect(fn () => app($action)->handle($appointment, $superadmin, ...($this->extraArguments)($action)))->toThrow(AuthorizationException::class);
    expect($appointment->refresh()->status)->toBe($from);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi antrean');

it('D-147: queue.manage tanpa appointments.manage tetap boleh', function (string $ability, string $action, AppointmentStatus $from, AppointmentStatus $to) {
    $appointment = ($this->prepare)($this->session, $from);
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');
    app($action)->handle($appointment, $this->staff, ...($this->extraArguments)($action));
    expect($appointment->refresh()->status)->toBe($to);
})->with('aksi antrean');

it('TC-36, D-90/147: asisten hanya pada pasangan dokter dan cabang aktifnya; luar scope 404', function (string $ability, string $action, AppointmentStatus $from, AppointmentStatus $to) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $foreign = ($this->prepare)(AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]), $from);
    $own = ($this->prepare)($this->session, $from);

    try {
        app($action)->handle($foreign, $assistant, ...($this->extraArguments)($action));
        $this->fail('Luar scope harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    app($action)->handle($own, $assistant, ...($this->extraArguments)($action));

    expect($foreign->refresh()->status)->toBe($from)->and($own->refresh()->status)->toBe($to);
    expect(AppointmentEvent::query()->sole()->appointment_id)->toBe($own->id);
})->with('aksi antrean');

it('D-120/147: Action memeriksa ulang scope setelah assignment dicabut', function (string $ability, string $action, AppointmentStatus $from) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    $appointment = ($this->prepare)($this->session, $from);
    expect(Gate::forUser($assistant)->inspect($ability, $appointment)->allowed())->toBeTrue();
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'revoked']);

    try {
        app($action)->handle($appointment, $assistant, ...($this->extraArguments)($action));
        $this->fail('Scope yang dicabut harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    expect($appointment->refresh()->status)->toBe($from)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi antrean');

it('D-120/147: dokter nonaktif ditolak 404 tetapi Superadmin berizin tetap boleh', function (string $ability, string $action, AppointmentStatus $from, AppointmentStatus $to) {
    $appointment = ($this->prepare)($this->session, $from);
    $this->doctor->update(['is_active' => false]);
    try {
        app($action)->handle($appointment, $this->staff, ...($this->extraArguments)($action));
        $this->fail('Dokter nonaktif harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    app($action)->handle($appointment, $superadmin, ...($this->extraArguments)($action));
    expect($appointment->refresh()->status)->toBe($to);
})->with('aksi antrean');

it('domains/05-queue/data.md §3, D-147: SELECT pertama Action mengunci baris sesi', function (string $ability, string $action, AppointmentStatus $from) {
    $appointment = ($this->prepare)($this->session, $from);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    app($action)->handle($appointment, $this->staff, ...($this->extraArguments)($action));
    if ($action === StartAppointmentService::class) {
        // D-638 (c): Panggil membaca id dokter dari `appointment_sessions` sebelum transaksi (bacaan biasa, tanpa kunci), lalu kunci
        // pertama `doctors` dan kedua `appointment_sessions`; tanpa SELECT biasa dari appointments, patients, atau branches sebelum keduanya.
        $locks = array_keys(array_filter($queries, fn (string $query): bool => str_contains($query, 'for update')));
        expect($queries[0])->toContain('select `doctor_id` from `appointment_sessions`')->not->toContain('for update')
            ->and($queries[$locks[0]])->toContain('from `doctors`')
            ->and($queries[$locks[1]])->toContain('from `appointment_sessions`');
        foreach (array_slice($queries, 0, $locks[1]) as $query) {
            expect($query)->not->toContain('from `appointments`')->not->toContain('from `patients`')->not->toContain('from `branches`');
        }

        return;
    }
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
})->with('aksi antrean');

it('QUEUE-10, D-147: event gagal membatalkan status, visit, pointer, dan versi sekaligus', function (string $ability, string $action, AppointmentStatus $from) {
    $appointment = ($this->prepare)($this->session, $from);
    $appointmentBefore = $appointment->refresh()->getRawOriginal();
    $sessionBefore = $this->session->refresh()->getRawOriginal();
    $visitsBefore = Visit::query()->get()->map->getRawOriginal()->all();
    Event::listen('eloquent.creating: '.AppointmentEvent::class, fn () => throw new RuntimeException('Event gagal'));

    expect(fn () => app($action)->handle($appointment, $this->staff, ...($this->extraArguments)($action)))->toThrow(RuntimeException::class, 'Event gagal');

    expect($appointment->refresh()->getRawOriginal())->toBe($appointmentBefore)
        ->and($this->session->refresh()->getRawOriginal())->toBe($sessionBefore)
        ->and(Visit::query()->get()->map->getRawOriginal()->all())->toBe($visitsBefore);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('aksi antrean');
