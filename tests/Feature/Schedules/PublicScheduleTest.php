<?php

use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->doctor = Doctor::factory()->create(['display_name' => 'drg. Dokter Publik']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
});

/** @param array<string, mixed> $attributes */
function publicScheduleSession(Doctor $doctor, Branch $branch, string $localStart, array $attributes = []): AppointmentSession
{
    $startsAt = CarbonImmutable::parse($localStart, $branch->timezone)->utc();

    return AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(30),
    ], $attributes));
}

it('BOOK-01, DL-43, D-105: tamu membuka jadwal dengan kontrak publik dan pilihan awal ID terkecil', function () {
    $session = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00', ['queue_version' => 4]);
    Branch::factory()->create();
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('public/schedule')
        ->where('filters', ['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-09'])
        ->where('branches.0', ['id' => $this->branch->id, 'name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta'])
        ->where('doctors', [['id' => $this->doctor->id, 'display_name' => 'drg. Dokter Publik', 'remaining_capacity' => 5]])
        ->where('bookingWindow', ['min_date' => '2036-11-09', 'max_date' => '2037-11-09', 'branch_timezone' => 'Asia/Jakarta', 'horizon_months' => 12])
        ->has('dates', 366)->where('dates.0', ['date' => '2036-11-09', 'has_sessions' => true, 'remaining_capacity' => 5])
        ->where('dates.365', ['date' => '2037-11-09', 'has_sessions' => false, 'remaining_capacity' => 0])
        ->where('sessions', [[
            'id' => $session->id, 'doctor_id' => $this->doctor->id, 'doctor_name' => 'drg. Dokter Publik',
            'branch_id' => $this->branch->id, 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-09T01:00:00.000000Z', 'ends_at' => '2036-11-09T01:30:00.000000Z',
            'capacity' => 5, 'remaining_capacity' => 5, 'is_full' => false,
            'state' => 'open', 'state_label' => 'Dibuka', 'is_running' => false, 'is_finished' => false,
            'can_book' => true, 'queue_version' => 4, 'delay_minutes' => null,
        ]])->where('server_time', '2036-11-09T00:00:00.000000Z'));
    expect(Route::getRoutes()->getByName('public.schedule')?->uri())->toBe('jadwal');
    $this->assertGuest();
});

// D-639: Tidak Hadir melepas kuota, jadi baris 'no show' bernilai 1.
it('BOOK-01, D-97/105, D-639: sisa kapasitas menghitung enam status pemakai kuota tanpa Tidak Hadir dan menandai penuh', function (AppointmentStatus $status, int $remaining) {
    $session = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00', ['capacity' => 1]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('sessions.0.remaining_capacity', $remaining)->where('sessions.0.is_full', $remaining === 0)
        ->where('sessions.0.can_book', $remaining > 0)->where('dates.0.remaining_capacity', $remaining)
        ->where('doctors.0.remaining_capacity', $remaining));
})->with([
    'pending' => [AppointmentStatus::PendingApproval, 0], 'registered' => [AppointmentStatus::Registered, 0],
    'waiting' => [AppointmentStatus::Waiting, 0], 'in service' => [AppointmentStatus::InService, 0],
    'completed' => [AppointmentStatus::Completed, 0], 'late' => [AppointmentStatus::Late, 0],
    'no show' => [AppointmentStatus::NoShow, 1], 'rejected' => [AppointmentStatus::Rejected, 1],
    'cancelled' => [AppointmentStatus::Cancelled, 1],
]);

it('BOOK-01, D-105: rumus sisa kapasitas tidak menyembunyikan data melebihi kuota', function () {
    $session = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00', ['capacity' => 1]);
    Appointment::factory()->count(2)->create(['appointment_session_id' => $session->id]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('sessions.0.remaining_capacity', -1)->where('sessions.0.is_full', true)->where('sessions.0.can_book', false));
});

it('BOOK-12, D-105: semua state tampil dan sesi berjalan boleh dipesan sampai batas selesai', function (SessionState $state, string $start, string $end, bool $running, bool $finished, bool $canBook) {
    publicScheduleSession($this->doctor, $this->branch, '2036-11-09 '.$start, [
        'ends_at' => CarbonImmutable::parse('2036-11-09 '.$end, 'Asia/Jakarta')->utc(), 'state' => $state,
    ]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->has('sessions', 1)->where('sessions.0.state', $state->value)->where('sessions.0.state_label', $state->label())
        ->where('sessions.0.is_running', $running)->where('sessions.0.is_finished', $finished)
        ->where('sessions.0.can_book', $canBook)->where('dates.0.has_sessions', true)
        ->where('dates.0.remaining_capacity', $canBook ? 5 : 0));
})->with([
    'future' => [SessionState::Open, '08:00', '08:30', false, false, true],
    'start equality' => [SessionState::Open, '07:00', '07:30', true, false, true],
    'running' => [SessionState::Open, '06:45', '07:15', true, false, true],
    'end equality' => [SessionState::Open, '06:30', '07:00', false, true, false],
    'finished' => [SessionState::Open, '06:00', '06:30', false, true, false],
    'closed' => [SessionState::Closed, '08:00', '08:30', false, false, false],
    'cancelled' => [SessionState::Cancelled, '08:00', '08:30', false, false, false],
    'running closed' => [SessionState::Closed, '06:45', '07:15', true, false, false],
]);

it('BOOK-01, D-105: filter memilih cabang dokter tanggal dan ringkasan strip seluruh horizon tanpa mencampur praktik', function () {
    $otherDoctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id]);
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    publicScheduleSession($otherDoctor, $this->branch, '2036-11-10 10:00', ['capacity' => 9]);
    publicScheduleSession($this->doctor, $otherBranch, '2036-11-10 10:00', ['capacity' => 20]);
    publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00');
    $later = publicScheduleSession($this->doctor, $this->branch, '2036-11-10 09:00', ['capacity' => 4]);
    $earlier = publicScheduleSession($this->doctor, $this->branch, '2036-11-10 08:00', ['capacity' => 3]);
    Appointment::factory()->count(2)->create(['appointment_session_id' => $earlier->id]);
    publicScheduleSession($this->doctor, $this->branch, '2036-11-10 11:00', ['capacity' => 30, 'state' => SessionState::Closed]);
    $this->get('/jadwal?'.http_build_query(['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-10']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.date', '2036-11-10')->has('sessions', 3)
        ->where('sessions.0.id', $earlier->id)->where('sessions.1.id', $later->id)
        ->where('dates.0.remaining_capacity', 5)->where('dates.1.remaining_capacity', 5)
        ->where('dates.2', ['date' => '2036-11-11', 'has_sessions' => false, 'remaining_capacity' => 0])
        ->where('doctors.0.remaining_capacity', 5)->where('doctors.1.remaining_capacity', 9));
    $this->get('/jadwal?'.http_build_query(['branch_id' => $otherBranch->id, 'date' => '2036-11-10']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.doctor_id', $this->doctor->id)->has('doctors', 1)->has('sessions', 1)
        ->where('sessions.0.capacity', 20));
});

it('D-98/105: pilihan dan sesi hanya dari cabang dokter pasangan aktif tanpa filter status akun tambahan', function () {
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    $inactiveDoctor = Doctor::factory()->create(['is_active' => false]);
    $inactivePracticeDoctor = Doctor::factory()->create();
    $unpairedDoctor = Doctor::factory()->create();
    foreach ([$inactiveDoctor, $inactivePracticeDoctor] as $doctor) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id, 'is_active' => $doctor->id !== $inactivePracticeDoctor->id]);
    }
    foreach ([$inactiveDoctor, $inactivePracticeDoctor, $unpairedDoctor] as $doctor) {
        publicScheduleSession($doctor, $this->branch, '2036-11-09 08:00');
    }
    publicScheduleSession($this->doctor, $inactiveBranch, '2036-11-09 09:00');
    $this->doctor->user()->update(['account_status' => AccountStatus::Inactive]);
    $visible = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00');
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->has('branches', 1)->has('doctors', 1)->has('sessions', 1)->where('sessions.0.id', $visible->id));
    foreach ([$inactiveDoctor, $inactivePracticeDoctor, $unpairedDoctor] as $doctor) {
        $this->get('/jadwal?doctor_id='.$doctor->id)->assertNotFound();
    }
    $this->get('/jadwal?branch_id='.$inactiveBranch->id)->assertNotFound();
});

it('D-105: pilihan kosong tetap dapat dibuka tanpa memilih tanggal bersesi secara diam-diam', function () {
    publicScheduleSession($this->doctor, $this->branch, '2036-11-10 08:00');
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.date', '2036-11-09')->where('sessions', [])->where('dates.0.has_sessions', false));
    $this->practice->update(['is_active' => false]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.doctor_id', null)->where('doctors', [])->where('sessions', [])->where('dates', []));
    $this->branch->update(['is_active' => false]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.branch_id', null)->where('filters.doctor_id', null)->where('branches', [])->where('dates', []));
});

it('D-105: query filter salah ditolak dengan galat validasi atau 404 sesuai kontrak', function (array $query, int $status, ?string $field) {
    $response = $this->getJson('/jadwal?'.http_build_query($query))->assertStatus($status);
    if ($field !== null) {
        $response->assertJsonValidationErrors($field);
    }
})->with([
    'branch text' => [['branch_id' => 'abc'], 422, 'branch_id'],
    'doctor array' => [['doctor_id' => [1]], 422, 'doctor_id'],
    'doctor decimal' => [['doctor_id' => '1.5'], 422, 'doctor_id'],
    'missing branch' => [['branch_id' => PHP_INT_MAX], 404, null],
    'missing doctor' => [['doctor_id' => PHP_INT_MAX], 404, null],
    'invalid date' => [['date' => '2036-02-30'], 422, 'date'],
    'wrong format' => [['date' => '09-11-2036'], 422, 'date'],
    'past date' => [['date' => '2036-11-08'], 422, 'date'],
    'beyond horizon' => [['date' => '2037-11-10'], 422, 'date'],
]);

it('D-105: galat filter Inertia dikembalikan pada field tanpa mengubah pilihan', function () {
    $this->from('/jadwal')->get('/jadwal?date=2037-11-10')->assertRedirect('/jadwal')->assertSessionHasErrors('date');
});

it('domains/04-booking/spec.md §4.1 (dulu Q46), D-98/105: horizon lokal inklusif memakai config dan menjepit akhir bulan serta tahun kabisat', function (string $utcNow, string $minDate, string $maxDate, int $months) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    config(['clinic.booking_horizon_months' => $months]);
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    publicScheduleSession($this->doctor, $this->branch, CarbonImmutable::parse($minDate)->subDay()->toDateString().' 23:59');
    $first = publicScheduleSession($this->doctor, $this->branch, $minDate.' 00:00');
    $last = publicScheduleSession($this->doctor, $this->branch, $maxDate.' 23:30');
    publicScheduleSession($this->doctor, $this->branch, CarbonImmutable::parse($maxDate)->addDay()->toDateString().' 00:00');
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('filters.date', $minDate)->where('bookingWindow', ['min_date' => $minDate, 'max_date' => $maxDate, 'branch_timezone' => 'Asia/Jayapura', 'horizon_months' => $months])
        ->has('sessions', 1)->where('sessions.0.id', $first->id)->where('dates.0.has_sessions', true)
        ->where('dates', function ($dates) use ($maxDate): bool {
            expect($dates->last()['date'])->toBe($maxDate)->and($dates->last()['has_sessions'])->toBeTrue();

            return true;
        }));
    $this->get('/jadwal?date='.$maxDate)->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->has('sessions', 1)->where('sessions.0.id', $last->id));
})->with([
    'twelve months' => ['2036-11-08 15:30:00', '2036-11-09', '2037-11-09', 12],
    'leap day' => ['2036-02-28 15:30:00', '2036-02-29', '2037-02-28', 12],
    'month end config' => ['2036-12-30 15:30:00', '2036-12-31', '2037-02-28', 2],
]);

it('DL-43, D-105: Resource publik tidak membocorkan data pasien atau metadata internal meski sesi berpendaftar', function () {
    $session = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00');
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $session->update(['current_appointment_id' => $appointment->id]);
    $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule')
        ->where('sessions.0.remaining_capacity', 4)->where('sessions.0', function ($session): bool {
            expect($session->keys()->all())->toEqualCanonicalizing([
                'id', 'doctor_id', 'doctor_name', 'branch_id', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at',
                'capacity', 'remaining_capacity', 'is_full', 'state', 'state_label', 'is_running', 'is_finished', 'can_book', 'queue_version', 'delay_minutes',
            ]);

            return true;
        })->missing('patients')->missing('appointments')->missing('affected_appointments')
        ->where('branches.0', ['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => 'Asia/Jakarta'])
        ->where('doctors.0', ['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name, 'remaining_capacity' => 4]));
});

it('NFR-04, D-105: satu SELECT agregat withCount tanpa query pasien atau N+1 saat jumlah sesi bertambah', function () {
    Model::preventLazyLoading();
    $session = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00');
    Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $measure = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/schedule'));
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $sessionQueries = $queries->filter(fn (string $sql): bool => str_contains($sql, 'from `appointment_sessions`'));
        expect($sessionQueries)->toHaveCount(1);
        expect($sessionQueries->first())->toContain('count(*)', 'from `appointments`', 'filled_capacity');
        expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'from `patients`') || str_starts_with($sql, 'select * from `appointments`')))->toHaveCount(0);

        return $queries->all();
    };
    $before = $measure();
    for ($day = 10; $day <= 29; $day++) {
        publicScheduleSession($this->doctor, $this->branch, '2036-11-'.$day.' 08:00');
    }
    expect($measure())->toHaveCount(count($before));
});

/*
| Menit jadwal mundur pada kartu jadwal publik (domains/05-queue/spec.md §Jadwal mundur di antrean; domains/03-schedule-sessions/backend.md §5
| Jadwal publik): angka atau null, tanpa alasan, catatan, atau pelaku; tetap satu SELECT agregat sesi.
*/
it('domains/03-schedule-sessions/backend.md §5: jadwal publik membawa delay_minutes bila aktif dan null bila tidak, tanpa alasan atau pelaku', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 01:10:00', 'UTC'));
    $active = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 08:00');
    $empty = publicScheduleSession($this->doctor, $this->branch, '2036-11-09 09:00');
    Appointment::factory()->registered()->for($active, 'session')->create();
    $installer = User::factory()->create(['name' => 'Rina Pemasang']);
    foreach ([$active, $empty] as $session) {
        $session->forceFill(['delay_minutes' => 40, 'delay_reason' => 'other', 'delay_note' => 'Catatan internal rahasia', 'delay_set_by_user_id' => $installer->id, 'delay_set_at' => now()])->save();
    }

    $response = $this->get('/jadwal')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sessions.0.delay_minutes', 40)->where('sessions.1.delay_minutes', null));

    foreach (['Catatan internal rahasia', 'Rina Pemasang', 'Lainnya'] as $hidden) {
        expect($response->getContent())->not->toContain($hidden);
    }
});
