<?php

use App\Actions\Schedules\UpdateDoctorLateTolerance;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\LateToleranceLimit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

// PK-24 (domains/03-schedule-sessions/spec.md §4 "Toleransi pasien terlambat"; D-648): batas toleransi = menit terpanjang di antara jadwal
// mingguan aktif dan sesi bukan Dibatalkan dokter itu di semua cabang; satu sumber untuk server dan props.

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->url = route('staff.doctors.late-tolerance.update', $this->doctor);
    $this->block = fn (string $start, string $end, array $changes = []) => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'start_time' => $start, 'end_time' => $end,
    ], $changes));
    $this->session = fn (string $startsAt, string $endsAt, array $changes = []) => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ], $changes));
    $this->actingAs($this->owner);
});

// ------------------------------------------------------------------ sumber batas

it('PK-24, D-648: batas null bila dokter tidak punya jadwal aktif maupun sesi bukan Dibatalkan', function () {
    ($this->block)('08:00:00', '12:00:00', ['is_active' => false]);
    ($this->session)('2036-11-10 01:00:00', '2036-11-10 05:00:00', ['state' => SessionState::Cancelled]);

    expect(app(LateToleranceLimit::class)->forDoctor($this->doctor->id))->toBeNull();
});

it('PK-24, D-648: batas = yang terpanjang dari jadwal aktif dan sesi bukan Dibatalkan di semua cabang dokter', function () {
    $other = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $other->id]);
    ($this->block)('08:00:00', '10:00:00'); // 120
    ($this->block)('13:00:00', '16:30:00', ['branch_id' => $other->id, 'day_of_week' => 2]); // 210, cabang lain
    ($this->block)('06:00:00', '23:00:00', ['is_active' => false, 'day_of_week' => 3]); // tidak dihitung
    ($this->session)('2036-11-10 01:00:00', '2036-11-10 04:00:00', ['state' => SessionState::Closed]); // 180
    ($this->session)('2036-11-11 01:00:00', '2036-11-11 08:00:00', ['state' => SessionState::Cancelled]); // tidak dihitung

    expect(app(LateToleranceLimit::class)->forDoctor($this->doctor->id))->toBe(210);

    ($this->session)('2036-11-12 01:00:00', '2036-11-12 06:00:00'); // 300, Dibuka

    expect(app(LateToleranceLimit::class)->forDoctor($this->doctor->id))->toBe(300);
});

it('PK-24, D-648: batas beberapa dokter dihitung per dokter dan dokter tanpa jadwal bernilai null', function () {
    $second = User::factory()->doctor()->create()->doctor()->sole();
    $third = User::factory()->doctor()->create()->doctor()->sole();
    ($this->block)('08:00:00', '10:00:00');
    PracticeSchedule::factory()->create(['doctor_id' => $second->id, 'branch_id' => $this->branch->id, 'start_time' => '08:00:00', 'end_time' => '09:30:00']);

    expect(app(LateToleranceLimit::class)->forDoctors([$this->doctor->id, $second->id, $third->id]))
        ->toBe([$this->doctor->id => 120, $second->id => 90, $third->id => null]);
});

// ------------------------------------------------------------------ PATCH toleransi

it('PK-24, D-648: tanpa batas (belum ada jadwal atau sesi) toleransi ditolak 422 pada late_after_minutes dan tidak ada yang berubah', function () {
    $this->patchJson($this->url, ['late_after_minutes' => 15])->assertUnprocessable()
        ->assertJsonValidationErrors('late_after_minutes')
        ->assertJsonPath('errors.late_after_minutes.0', 'Buat jadwal praktik dulu');

    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('PK-24, D-648: dengan batas 240 menit nilai 240 diterima dan 241 ditolak dengan kalimat batas', function (int $minutes, bool $accepted) {
    ($this->block)('08:00:00', '12:00:00');

    $response = $this->patchJson($this->url, ['late_after_minutes' => $minutes]);

    if ($accepted) {
        $response->assertRedirect();
        expect($this->doctor->refresh()->late_after_minutes)->toBe($minutes);

        return;
    }
    $response->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan maksimal 240 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with([[1, true], [240, true], [241, false]]);

it('PK-24, D-648: batas lintas cabang: asisten cabang A dapat mengisi sepanjang jadwal cabang B, pesan tidak menyebut nama cabang', function () {
    $branchB = Branch::factory()->create(['name' => 'Cabang Rahasia Seberang']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branchB->id]);
    ($this->block)('08:00:00', '10:00:00');
    ($this->block)('08:00:00', '13:00:00', ['branch_id' => $branchB->id, 'day_of_week' => 2]); // 300
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();

    $this->actingAs($assistant)->patchJson($this->url, ['late_after_minutes' => 300])->assertRedirect();
    expect($this->doctor->refresh()->late_after_minutes)->toBe(300);

    $response = $this->patchJson($this->url, ['late_after_minutes' => 301])->assertUnprocessable();
    expect($response->getContent())->not->toContain('Rahasia')
        ->and($response->json('errors.late_after_minutes.0'))->toBe('Toleransi keterlambatan maksimal 300 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');
});

it('PK-24, D-648: jadwal nonaktif dan sesi Dibatalkan tidak dihitung, sesi Dibuka atau Ditutup dihitung', function (string $kind, int $limit) {
    ($this->block)('08:00:00', '09:00:00'); // 60
    match ($kind) {
        'jadwal nonaktif' => ($this->block)('08:00:00', '12:00:00', ['day_of_week' => 2, 'is_active' => false]),
        'sesi dibatalkan' => ($this->session)('2036-11-10 01:00:00', '2036-11-10 05:00:00', ['state' => SessionState::Cancelled]),
        'sesi ditutup' => ($this->session)('2036-11-10 01:00:00', '2036-11-10 03:00:00', ['state' => SessionState::Closed]),
        'sesi dibuka' => ($this->session)('2036-11-10 01:00:00', '2036-11-10 04:00:00', ['state' => SessionState::Open]),
    };

    $this->patchJson($this->url, ['late_after_minutes' => $limit + 1])->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', "Toleransi keterlambatan maksimal {$limit} menit, sepanjang jam praktik atau sesi terpanjang dokter ini.");
    $this->patchJson($this->url, ['late_after_minutes' => $limit])->assertRedirect();
})->with([['jadwal nonaktif', 60], ['sesi dibatalkan', 60], ['sesi ditutup', 120], ['sesi dibuka', 180]]);

it('PK-24, D-648: jadwal dipendekkan tidak mengubah nilai tersimpan, simpan berikutnya dinilai lagi walau nilainya sama', function () {
    $schedule = ($this->block)('08:00:00', '12:00:00');
    $this->patchJson($this->url, ['late_after_minutes' => 200])->assertRedirect();
    $schedule->update(['end_time' => '10:00:00']);

    expect($this->doctor->refresh()->late_after_minutes)->toBe(200);
    $this->patchJson($this->url, ['late_after_minutes' => 200])->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');
    expect($this->doctor->refresh()->late_after_minutes)->toBe(200);
    $this->patchJson($this->url, ['late_after_minutes' => 120])->assertRedirect();
    expect($this->doctor->refresh()->late_after_minutes)->toBe(120);
});

it('PK-24, D-648: batas bawah 1 dan batas simpan 65535 tetap berlaku; lewat 65535 ditolak validasi sebelum batas jadwal', function () {
    ($this->block)('00:00:00', '23:59:00');

    $this->patchJson($this->url, ['late_after_minutes' => 0])->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan minimal 1.');
    $this->patchJson($this->url, ['late_after_minutes' => 65536])->assertUnprocessable()->assertJsonValidationErrors('late_after_minutes');
});

it('PK-24, D-648, D-85: simpan yang lolos batas menulis audit update_late_tolerance seperti semula', function () {
    ($this->block)('08:00:00', '12:00:00');

    $this->patchJson($this->url, ['late_after_minutes' => 30])->assertRedirect();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('doctor-settings')->and($audit->description)->toBe('update_late_tolerance')
        ->and($audit->causer_id)->toBe($this->owner->id)
        ->and($audit->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'before' => ['late_after_minutes' => null], 'after' => ['late_after_minutes' => 30],
        ]);
});

it('PK-24, D-648: Action menolak nilai di atas batas tanpa menulis apa pun dan tanpa audit, termasuk nilai sama dengan yang tersimpan', function () {
    ($this->block)('08:00:00', '09:00:00');
    Doctor::query()->whereKey($this->doctor->id)->update(['late_after_minutes' => 90]);

    expect(fn () => app(UpdateDoctorLateTolerance::class)->handle($this->doctor, 90, $this->owner))
        ->toThrow(ValidationException::class);

    expect($this->doctor->refresh()->late_after_minutes)->toBe(90);
    $this->assertDatabaseCount('activity_log', 0);
});

// ------------------------------------------------------------------ props

it('PK-24, D-648: props halaman Jadwal membawa batas per dokter, null bila belum ada jadwal atau sesi', function (?int $expected) {
    if ($expected !== null) {
        ($this->block)('08:00:00', '10:00:00');
    }

    $this->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_tolerance_limit_minutes', $expected));
})->with([null, 120]);

it('PK-24, D-648: props halaman Sesi membawa toleransi dokter agar form sesi tahu isian toleransi perlu muncul', function (?int $minutes) {
    $this->doctor->update(['late_after_minutes' => $minutes]);

    $this->get(route('staff.sessions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('doctors.0.late_after_minutes', $minutes));
})->with([null, 15]);

it('PK-24, D-648: jumlah query halaman Jadwal dan Sesi sama untuk satu atau banyak dokter (tanpa N+1)', function (string $route) {
    $queriesWith = function (int $doctors) use ($route): int {
        for ($i = 0; $i < $doctors; $i++) {
            $doctor = User::factory()->doctor()->create()->doctor()->sole();
            DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
            PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
            AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id]);
        }
        $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
        $this->actingAs($superadmin)->get(route($route))->assertOk(); // memanaskan cache izin
        $count = 0;
        DB::listen(function (QueryExecuted $query) use (&$count): void {
            $count++;
        });
        $this->get(route($route))->assertOk();

        return $count;
    };

    $few = $queriesWith(1);
    $many = $queriesWith(4);

    expect($many)->toBe($few);
})->with(['staff.schedules.index', 'staff.sessions.index']);

it('PK-24, D-648: Action dan batas memakai kunci dokter sebagai query pertama transaksi', function () {
    ($this->block)('08:00:00', '12:00:00');
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    $this->patchJson($this->url, ['late_after_minutes' => 30])->assertRedirect();

    expect($reads[0])->toContain('`doctors`')->toContain('for update');
});
