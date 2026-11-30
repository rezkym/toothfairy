<?php

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = tap($this->owner->doctor()->sole(), fn (Doctor $doctor) => $doctor->update(['display_name' => 'drg. Pemilik Uji'])); // nama eksplisit: nama Faker acak bisa memuat 'Melati'
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->schedules = fn (int $count, ?Doctor $doctor = null, ?Branch $branch = null) => collect(range(0, $count - 1))
        ->map(fn (int $index) => PracticeSchedule::factory()->create([
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id,
            'day_of_week' => intdiv($index, 4) + 1, 'start_time' => sprintf('%02d:00:00', 8 + $index % 4), 'end_time' => sprintf('%02d:30:00', 8 + $index % 4),
        ]));
    $this->exceptions = fn (int $count, array $attributes = []) => collect(range(1, $count))
        ->map(fn (int $day) => ScheduleException::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => now()->addDays($day)->toDateString(), ...$attributes,
        ]));
});

it('D-255, D-91, D-286: jadwal rutin dan pengecualian dipaginasi sendiri; urut hari-jam-id dan tanggal naik-id dari SQL', function () {
    $schedules = ($this->schedules)(ListPagination::PER_PAGE + 1);
    $exceptions = ($this->exceptions)(ListPagination::PER_PAGE + 1);
    $this->actingAs($this->owner)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->has('practiceSchedules.data', ListPagination::PER_PAGE)->where('practiceSchedules.meta.total', ListPagination::PER_PAGE + 1)
        ->where('practiceSchedules.data', fn ($rows) => collect($rows)->pluck('id')->all() === $schedules->take(ListPagination::PER_PAGE)->pluck('id')->all())
        ->has('scheduleExceptions.data', ListPagination::PER_PAGE)->where('scheduleExceptions.data.0.id', $exceptions[0]->id)
        ->where('practiceSchedules.links.next', fn (string $url) => str_contains($url, 'schedules_page=2'))
        ->where('scheduleExceptions.links.next', fn (string $url) => str_contains($url, 'exceptions_page=2')));
    $this->get(route('staff.schedules.index', ['exceptions_page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('scheduleExceptions.data', 1)->where('scheduleExceptions.data.0.id', $exceptions[ListPagination::PER_PAGE]->id)
        ->where('practiceSchedules.meta.current_page', 1)->has('practiceSchedules.data', ListPagination::PER_PAGE));
});

it('D-286: jadwal rutin dan pengecualian punya kunci jumlah baris sendiri (schedules_per_page, exceptions_per_page) yang tidak saling memengaruhi', function () {
    ($this->schedules)(25);
    ($this->exceptions)(25);

    $this->actingAs($this->owner)->get(route('staff.schedules.index', ['schedules_per_page' => 20]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('practiceSchedules.data', 20)->where('practiceSchedules.meta.per_page', 20)->where('practiceSchedules.meta.total', 25)
        ->has('scheduleExceptions.data', ListPagination::PER_PAGE)->where('scheduleExceptions.meta.per_page', ListPagination::PER_PAGE)->where('scheduleExceptions.meta.total', 25));
    $this->get(route('staff.schedules.index', ['exceptions_per_page' => 25]))->assertInertia(fn (Assert $page) => $page
        ->has('scheduleExceptions.data', 25)->where('scheduleExceptions.meta.per_page', 25)->where('scheduleExceptions.meta.last_page', 1)
        ->has('practiceSchedules.data', ListPagination::PER_PAGE)->where('practiceSchedules.meta.per_page', ListPagination::PER_PAGE));
    $this->get(route('staff.schedules.index', ['schedules_per_page' => 20, 'exceptions_per_page' => 40]))->assertInertia(fn (Assert $page) => $page
        ->where('practiceSchedules.meta.per_page', 20)->where('scheduleExceptions.meta.per_page', 40)
        ->where('practiceSchedules.links.next', fn (string $url) => str_contains($url, 'schedules_per_page=20') && str_contains($url, 'exceptions_per_page=40')));
});

it('D-286: schedules_per_page dan exceptions_per_page di luar pilihan jatuh ke bawaan tanpa galat; bukan bilangan bulat ditolak validasi', function (string $key, string $prop) {
    ($this->schedules)(ListPagination::PER_PAGE + 1);
    ($this->exceptions)(ListPagination::PER_PAGE + 1);

    foreach ([3, 51, 0] as $outside) {
        $this->actingAs($this->owner)->get(route('staff.schedules.index', [$key => $outside]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where("{$prop}.meta.per_page", ListPagination::PER_PAGE)->has("{$prop}.data", ListPagination::PER_PAGE), "{$key}={$outside}");
    }
    $this->from(route('staff.schedules.index'))->get(route('staff.schedules.index', [$key => 'abc']))
        ->assertRedirect(route('staff.schedules.index'))->assertSessionHasErrors($key);
})->with([['schedules_per_page', 'practiceSchedules'], ['exceptions_per_page', 'scheduleExceptions']]);

it('D-255: urutan hari lalu jam mulai lalu id walau dibuat acak', function () {
    $late = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 2, 'start_time' => '08:00:00']);
    $sundayEarly = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 7, 'start_time' => '07:00:00']);
    $mondayAfternoon = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'start_time' => '14:00:00']);
    $mondayMorning = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1, 'start_time' => '08:00:00']);
    $this->actingAs($this->owner)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('practiceSchedules.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$mondayMorning->id, $mondayAfternoon->id, $late->id, $sundayEarly->id]));
});

it('D-255: q mencari dokter dan cabang pada jadwal rutin; alasan, dokter, dan cabang pada pengecualian', function () {
    $otherDoctor = Doctor::factory()->create(['display_name' => 'drg. Melati Kusuma']);
    $west = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $west->id]);
    ($this->schedules)(2);
    $theirs = ($this->schedules)(2, $otherDoctor, $west);
    ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'reason' => 'Cuti bersama']);
    $theirException = ScheduleException::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $west->id, 'reason' => null]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $get = fn (string $q) => $this->actingAs($superadmin)->get(route('staff.schedules.index', ['q' => $q]));

    $get('Melati')->assertInertia(fn (Assert $page) => $page
        ->where('practiceSchedules.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === $theirs->pluck('id')->sort()->values()->all())
        ->where('scheduleExceptions.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$theirException->id])->where('filters.q', 'Melati'));
    $get('Barat')->assertInertia(fn (Assert $page) => $page->has('practiceSchedules.data', 2)->has('scheduleExceptions.data', 1));
    $get('Cuti')->assertInertia(fn (Assert $page) => $page->has('practiceSchedules.data', 0)->has('scheduleExceptions.data', 1));
});

it('D-255: q lebih dari 100 karakter ditolak', function () {
    $this->actingAs($this->owner)->get(route('staff.schedules.index', ['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
});

it('D-255: jumlah query halaman jadwal tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    ($this->schedules)(ListPagination::PER_PAGE + 1);
    ($this->exceptions)(ListPagination::PER_PAGE + 1);
    $countQueries = function (int $page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('staff.schedules.index', ['schedules_page' => $page, 'exceptions_page' => $page]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
});
