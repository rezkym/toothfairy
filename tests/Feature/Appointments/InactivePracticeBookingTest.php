<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// MT-T8.6-08, D-230 butir 1, D-232: pendaftaran BARU ke sesi dokter nonaktif / pasangan dokter–cabang terlepas /
// cabang nonaktif ditolak untuk semua pelaku (termasuk Superadmin) di keempat jalur; sesi normal tetap bisa.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->oldSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 3, 'queue_version' => 4,
        'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 2, 'queue_version' => 9,
        'starts_at' => '2036-11-11 03:00:00', 'ends_at' => '2036-11-11 04:00:00',
    ]);
    $this->old = Appointment::factory()->registered()->create([
        'patient_id' => $this->patient->id, 'appointment_session_id' => $this->oldSession->id,
        'created_by_user_id' => $this->owner->id, 'queue_number' => 1, 'sort_order' => 1,
    ]);
});

function makePracticeUnavailable(object $test, string $case): void
{
    match ($case) {
        'dokter nonaktif' => $test->doctor->update(['is_active' => false]),
        'pasangan terlepas' => $test->practice->update(['is_active' => false]),
        'cabang nonaktif' => $test->branch->update(['is_active' => false]),
    };
}

/** @return array<string, mixed> */
function practiceBookingSnapshot(): array
{
    return [
        'appointments' => DB::table('appointments')->orderBy('id')->get(['id', 'status', 'queue_number'])->map(fn (object $row): array => (array) $row)->all(),
        'events' => DB::table('appointment_events')->count(),
        'audits' => DB::table('activity_log')->count(),
        'patients' => DB::table('patients')->count(),
        'users' => DB::table('users')->count(),
        'queue_versions' => DB::table('appointment_sessions')->orderBy('id')->pluck('queue_version', 'id')->all(),
    ];
}

function attemptPracticeBooking(object $test, string $path): TestResponse
{
    $sessionId = $test->target->id;

    return match ($path) {
        'online' => $test->actingAs($test->owner)->postJson('/appointments', ['patient_id' => $test->patient->id, 'appointment_session_id' => $sessionId]),
        'walk-in pasien terpilih' => $test->actingAs($test->superadmin)->postJson('/staff/walk-in', [
            'patient_mode' => 'existing', 'patient_id' => $test->patient->id, 'appointment_session_id' => $sessionId, 'identity_verified' => true,
        ]),
        'walk-in pasien baru' => $test->actingAs($test->superadmin)->postJson('/staff/walk-in', [
            'patient_mode' => 'offline', 'name' => 'Pasien Offline', 'phone' => '081255551111', 'nik' => '1111222233334444',
            'birth_date' => '2001-01-02', 'gender' => 'female', 'address' => 'Alamat baru', 'appointment_session_id' => $sessionId, 'identity_verified' => true,
        ]),
        'pindah jadwal pasien' => $test->actingAs($test->owner)->postJson(route('patient.appointments.reschedule', $test->old), ['appointment_session_id' => $sessionId]),
        'pindah jadwal petugas' => $test->actingAs($test->superadmin)->postJson(route('staff.appointments.reschedule', $test->old), ['whatsapp_send' => false, 'appointment_session_id' => $sessionId, 'reason' => 'Alasan uji']),
    };
}

dataset('jalur pendaftaran baru', ['online', 'walk-in pasien terpilih', 'walk-in pasien baru', 'pindah jadwal pasien', 'pindah jadwal petugas']);
dataset('praktik tidak tersedia', ['dokter nonaktif', 'pasangan terlepas', 'cabang nonaktif']);

it('BOOK-09, D-230, D-232: pendaftaran baru ke sesi praktik tidak tersedia ditolak 422 tanpa mengubah data atau audit', function (string $path, string $case) {
    Notification::fake();
    makePracticeUnavailable($this, $case);
    $before = practiceBookingSnapshot();

    attemptPracticeBooking($this, $path)->assertUnprocessable()
        ->assertJsonValidationErrors(['appointment_session_id' => 'Sesi ini sudah ditutup']);

    expect(practiceBookingSnapshot())->toBe($before);
    expect($this->old->fresh()->status->value)->toBe('registered');
    Notification::assertNothingSent();
})->with('jalur pendaftaran baru')->with('praktik tidak tersedia');

it('BOOK-04, D-232: praktik tidak tersedia ditolak sebelum cek kuota sehingga tidak ada sesi alternatif', function () {
    makePracticeUnavailable($this, 'dokter nonaktif');
    foreach ([1, 2] as $number) {
        Appointment::factory()->registered()->create(['appointment_session_id' => $this->target->id, 'queue_number' => $number, 'sort_order' => $number]);
    }
    $other = Patient::factory()->create();

    $this->actingAs($this->superadmin)->postJson('/staff/walk-in', [
        'patient_mode' => 'existing', 'patient_id' => $other->id, 'appointment_session_id' => $this->target->id, 'identity_verified' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Sesi ini sudah ditutup'])->assertJsonMissingPath('alternativeSessions');
});

it('BOOK-01, BOOK-09, D-230, D-232: sesi praktik normal tetap dapat didaftari di keempat jalur', function (string $path) {
    Notification::fake();

    // Online dan pindah jadwal pasien mengalihkan ke halaman booking (302); jalur petugas membalas 201.
    attemptPracticeBooking($this, $path)->assertStatus(in_array($path, ['online', 'pindah jadwal pasien'], true) ? 302 : 201)->assertSessionHasNoErrors();
    expect(Appointment::query()->where('appointment_session_id', $this->target->id)->count())->toBe(1);
})->with('jalur pendaftaran baru');

it('D-232: pendaftaran lama pada praktik nonaktif tidak diubah dan tetap dikelola Superadmin', function () {
    makePracticeUnavailable($this, 'dokter nonaktif');
    makePracticeUnavailable($this, 'pasangan terlepas');

    $this->actingAs($this->superadmin)->postJson(route('staff.appointments.cancel', $this->old), ['whatsapp_send' => false, 'cancellation_reason' => 'Dokter tidak praktik'])->assertSessionHasNoErrors();

    expect($this->old->fresh()->status->value)->toBe('cancelled');
});

it('D-232, D-117: hasActivePractice sama dengan aturan sembunyi jadwal publik pada ketiga kasus', function (string $case) {
    expect($this->target->hasActivePractice())->toBeTrue();
    $this->get(route('public.schedule'))->assertInertia(fn (Assert $page) => $page->has('branches', 1)->has('doctors', 1));

    makePracticeUnavailable($this, $case);

    expect($this->target->fresh()->hasActivePractice())->toBeFalse();
    $this->get(route('public.schedule'))->assertInertia(fn (Assert $page) => $page
        ->where($case === 'cabang nonaktif' ? 'branches' : 'doctors', []));
})->with('praktik tidak tersedia');
