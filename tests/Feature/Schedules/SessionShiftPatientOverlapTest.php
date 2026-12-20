<?php

use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-31, domains/03-schedule-sessions/spec.md §Perubahan sesi dan pasien terdampak, domains/04-booking/spec.md §4.3 butir 3 (D-498, D-633):
 * menggeser jam atau tanggal sesi ditolak bila membuat pasien terdaftar di dalamnya beririsan dengan pendaftaran berjalan lain miliknya.
 *
 * Sesi yang digeser (`$this->session`): dokter A, cabang Bukittinggi Uji (WITA), 2036-11-20 05:00-06:00 UTC (13.00-14.00 WITA).
 * Janji lain pasien (`$this->other`): dokter B, cabang Padang Uji (WIB), Kamis 20 November 2036 09.00-11.00 WIB = 02:00-04:00 UTC.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['name' => 'Bukittinggi Uji', 'timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 3,
        'starts_at' => '2036-11-20 05:00:00', 'ends_at' => '2036-11-20 06:00:00',
    ]);

    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Siti Rahma']);
    $this->branchOther = Branch::factory()->withOpeningHours()->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    $doctorOther = User::factory()->doctor()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $doctorOther->id, 'branch_id' => $this->branchOther->id]);
    $this->sessionOther = AppointmentSession::factory()->create([
        'doctor_id' => $doctorOther->id, 'branch_id' => $this->branchOther->id,
        'starts_at' => '2036-11-20 02:00:00', 'ends_at' => '2036-11-20 04:00:00',
    ]);
    $this->book = fn (Patient $patient, AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment => Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'status' => $status, 'created_by_user_id' => $this->owner->id,
    ]);
    $this->mine = ($this->book)($this->patient, $this->session);
    $this->other = fn (AppointmentStatus $status = AppointmentStatus::Registered): Appointment => ($this->book)($this->patient, $this->sessionOther, $status);
    $this->shift = fn (string $start, string $end, string $date = '2036-11-20') => app(UpdateSession::class)
        ->handle($this->session, ['date' => $date, 'start_time' => $start, 'end_time' => $end], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));
});

it('D-498, D-633: geser jam ke jam yang beririsan dengan janji aktif lain pasien ditolak dengan pesan nama dan janji bentrok', function () {
    Notification::fake();
    $other = ($this->other)();
    $before = Activity::query()->count();

    $errors = [];
    try {
        ($this->shift)('11:30', '12:30');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    // 11.30-12.30 WITA = 03:30-04:30 UTC: beririsan 30 menit dengan janji lain (02:00-04:00 UTC).
    expect($errors)->toBe(['start_time' => ["Jam sesi tidak bisa diubah karena Siti Rahma sudah punya pendaftaran lain di jam itu: {$other->reference_number}, Kamis, 20 November 2036 09.00–11.00 WIB di Padang Uji."]])
        ->and($this->session->refresh()->starts_at->toISOString())->toBe('2036-11-20T05:00:00.000000Z')
        ->and($this->session->queue_version)->toBe(3)
        ->and(Activity::query()->count())->toBe($before);
    Notification::assertNothingSent();
});

it('D-633: geser jam atau tanggal yang bersambung tepat dengan janji lain pasien diterima', function (string $date, string $start, string $end) {
    ($this->other)();

    $session = ($this->shift)($start, $end, $date);

    expect($session->starts_at->toISOString())->not->toBe('2036-11-20T05:00:00.000000Z');
})->with([
    'bersambung sesudah (12.00 WITA = 04:00 UTC)' => ['2036-11-20', '12:00', '13:00'],
    'bersambung sebelum (selesai 10.00 WITA = 02:00 UTC)' => ['2036-11-20', '09:00', '10:00'],
    'pindah tanggal' => ['2036-11-21', '10:00', '11:00'],
]);

it('D-499, D-633: janji lain berstatus Selesai, Tidak Hadir, Dibatalkan, atau Ditolak tidak menolak; lima status berjalan menolak', function (AppointmentStatus $status, bool $blocks) {
    ($this->other)($status);

    $attempt = fn () => ($this->shift)('11:30', '12:30');

    $blocks ? expect($attempt)->toThrow(ValidationException::class) : expect($attempt())->toBeInstanceOf(AppointmentSession::class);
})->with(function () {
    $blocking = [AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService];
    foreach (AppointmentStatus::cases() as $status) {
        yield $status->value => [$status, in_array($status, $blocking, true)];
    }
});

it('D-633: pendaftaran milik pasien itu sendiri di sesi yang digeser tidak dihitung sebagai bentrok', function () {
    $session = ($this->shift)('14:00', '15:00');

    expect($session->starts_at->toISOString())->toBe('2036-11-20T06:00:00.000000Z');
});

it('D-633: pasien pertama menurut id yang bentrok yang disebut, dan pendaftaran yang tidak berjalan di sesi yang digeser tidak diperiksa', function () {
    $second = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Siti']);
    $finished = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Pasien Selesai']);
    ($this->book)($second, $this->session);
    ($this->book)($finished, $this->session, AppointmentStatus::Completed);
    ($this->book)($finished, $this->sessionOther);
    $secondOther = ($this->book)($second, $this->sessionOther);
    $firstOther = ($this->other)();

    $errors = [];
    try {
        ($this->shift)('11:30', '12:30');
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors['start_time'][0])->toContain('Siti Rahma')->toContain($firstOther->reference_number)->not->toContain($secondOther->reference_number)
        ->not->toContain('Pasien Selesai');
});

it('D-633: perubahan kuota saja dan sesi Dibatalkan tidak memeriksa irisan pasien', function () {
    ($this->other)();

    $capacityOnly = app(UpdateSession::class)->handle($this->session, ['capacity' => 8], $this->staff);
    $cancelled = app(UpdateSession::class)->handle($this->session, ['state' => SessionState::Cancelled->value], $this->staff, fn (): WhatsappSendChoice => new WhatsappSendChoice(false, null));

    expect($capacityOnly->capacity)->toBe(8)->and($cancelled->state)->toBe(SessionState::Cancelled);
});

it('D-631, D-633: urutan kunci dokter, sesi, lalu baris pasien urut id sebelum pemeriksaan irisan', function () {
    ($this->other)();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });

    ($this->shift)('12:00', '13:00');

    // Pembacaan id dokter sebelum transaksi (bukan penguncian) tidak ikut dihitung; yang diperiksa urutan bacaan mengunci di dalam transaksi.
    $locks = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'for update')));
    $lastLockIndex = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from `patients`') && str_contains($sql, 'for update'));
    $overlapIndex = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'join `appointment_sessions`') && str_contains($sql, '`appointments`.`patient_id`'));
    expect($locks[0])->toContain('from `doctors`')
        ->and($locks[1])->toContain('from `appointment_sessions`')
        ->and($locks[2])->toContain('from `patients`')->toContain('order by `id` asc')->and($locks)->toHaveCount(3)
        ->and($overlapIndex)->toBeInt()->toBeGreaterThan($lastLockIndex);
});
