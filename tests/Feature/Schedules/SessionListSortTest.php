<?php

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Sumber harapan: D-265 (urut kolom di server: whitelist kolom, kolom di luar whitelist ditolak, urutan bawaan tetap kunci
// terakhir), D-255 (urutan deterministik, tanpa N+1), spec jalur E MT-T13.5-01 (kolom dapat diurutkan: date, doctor, branch)
// dan jawaban orchestrator Q3 (sort/direction terbawa saat filter berubah).

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->practice = fn (string $doctorName, string $branchName): array => (function () use ($doctorName, $branchName): array {
        $doctor = Doctor::factory()->create(['display_name' => $doctorName]);
        $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return [$doctor, $branch];
    })();
    $this->sessionAt = fn (int $minute, Doctor $doctor, Branch $branch): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now()->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($minute),
        'ends_at' => now()->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($minute + 10),
    ]);
    $this->ids = fn (array $query, ?User $user = null) => collect(
        $this->actingAs($user ?? $this->superadmin)->get(route('staff.sessions.index', ['date' => '2036-11-10', ...$query]))
            ->assertOk()->inertiaProps('sessions.data'),
    )->pluck('id')->all();
});

it('D-265: tanpa sort urutan tetap starts_at lalu id (urutan lama)', function () {
    [$doctor, $branch] = ($this->practice)('drg. Zeta', 'Cabang Barat');
    [$other, $otherBranch] = ($this->practice)('drg. Alfa', 'Cabang Timur');
    $late = ($this->sessionAt)(60, $doctor, $branch);
    $early = ($this->sessionAt)(0, $doctor, $branch);
    $tie = ($this->sessionAt)(0, $other, $otherBranch);

    expect(($this->ids)([]))->toBe([$early->id, $tie->id, $late->id]);
});

it('D-265: sort=date mengurutkan menurut starts_at, naik dan turun; arah bawaan naik', function () {
    [$doctor, $branch] = ($this->practice)('drg. Zeta', 'Cabang Barat');
    $second = ($this->sessionAt)(30, $doctor, $branch);
    $third = ($this->sessionAt)(60, $doctor, $branch);
    $first = ($this->sessionAt)(0, $doctor, $branch);

    expect(($this->ids)(['sort' => 'date', 'direction' => 'desc']))->toBe([$third->id, $second->id, $first->id])
        ->and(($this->ids)(['sort' => 'date', 'direction' => 'asc']))->toBe([$first->id, $second->id, $third->id])
        ->and(($this->ids)(['sort' => 'date']))->toBe([$first->id, $second->id, $third->id]);
});

it('D-265: sort=doctor dan sort=branch mengurutkan menurut nama; seri jatuh ke urutan bawaan', function () {
    [$zeta, $west] = ($this->practice)('drg. Zeta', 'Cabang Barat');
    [$alfa, $east] = ($this->practice)('drg. Alfa', 'Cabang Timur');
    $zetaEarly = ($this->sessionAt)(0, $zeta, $west);
    $alfaMid = ($this->sessionAt)(30, $alfa, $east);
    $zetaLate = ($this->sessionAt)(60, $zeta, $west);
    $alfaLate = ($this->sessionAt)(90, $alfa, $east);

    expect(($this->ids)(['sort' => 'doctor', 'direction' => 'asc']))->toBe([$alfaMid->id, $alfaLate->id, $zetaEarly->id, $zetaLate->id])
        ->and(($this->ids)(['sort' => 'doctor', 'direction' => 'desc']))->toBe([$zetaEarly->id, $zetaLate->id, $alfaMid->id, $alfaLate->id])
        ->and(($this->ids)(['sort' => 'branch', 'direction' => 'asc']))->toBe([$zetaEarly->id, $zetaLate->id, $alfaMid->id, $alfaLate->id])
        ->and(($this->ids)(['sort' => 'branch', 'direction' => 'desc']))->toBe([$alfaMid->id, $alfaLate->id, $zetaEarly->id, $zetaLate->id]);
});

it('D-265: kolom di luar whitelist (jam, terisi, status) dan arah tidak dikenal ditolak 422', function (array $query, string $field) {
    $this->actingAs($this->superadmin)->get(route('staff.sessions.index', ['date' => '2036-11-10', ...$query]))
        ->assertSessionHasErrors($field);
})->with([
    'jam' => [['sort' => 'time'], 'sort'],
    'terisi' => [['sort' => 'filled'], 'sort'],
    'status' => [['sort' => 'status'], 'sort'],
    'kolom asal' => [['sort' => 'starts_at'], 'sort'],
    'arah' => [['sort' => 'date', 'direction' => 'sideways'], 'direction'],
]);

it('D-265: tautan paginasi membawa sort, direction, filter, dan q', function () {
    [$doctor, $branch] = ($this->practice)('drg. Zeta', 'Cabang Barat');
    foreach (range(0, ListPagination::PER_PAGE) as $index) {
        ($this->sessionAt)($index * 10, $doctor, $branch);
    }

    $this->actingAs($this->superadmin)->get(route('staff.sessions.index', [
        'date' => '2036-11-10', 'q' => 'Zeta', 'sort' => 'doctor', 'direction' => 'desc', 'branch_id' => $branch->id,
    ]))->assertInertia(fn (Assert $page) => $page->where('sessions.links.next', fn (string $url) => collect(['date=2036-11-10', 'q=Zeta', 'sort=doctor', 'direction=desc', "branch_id={$branch->id}", 'page=2'])
        ->every(fn (string $part) => str_contains($url, $part))));
});

it('D-265: sort tidak memperluas cakupan; dokter hanya melihat sesinya sendiri', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    [$other, $otherBranch] = ($this->practice)('drg. Alfa', 'Cabang Lain');
    $mine = ($this->sessionAt)(0, $owner->doctor, $branch);
    ($this->sessionAt)(10, $other, $otherBranch);

    expect(($this->ids)(['sort' => 'doctor', 'direction' => 'asc'], $owner))->toBe([$mine->id]);
});

it('D-265, D-255: jumlah query dengan sort aktif tidak tumbuh seiring jumlah baris (tanpa N+1)', function (string $sort) {
    [$doctor, $branch] = ($this->practice)('drg. Zeta', 'Cabang Barat');
    [$other, $otherBranch] = ($this->practice)('drg. Alfa', 'Cabang Timur');
    foreach (range(0, ListPagination::PER_PAGE) as $index) {
        ($this->sessionAt)($index * 10, $index % 2 === 0 ? $doctor : $other, $index % 2 === 0 ? $branch : $otherBranch);
    }
    $countQueries = function (int $page) use ($sort): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('staff.sessions.index', ['date' => '2036-11-10', 'sort' => $sort, 'direction' => 'desc', 'page' => $page]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->superadmin);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
})->with(['date', 'doctor', 'branch']);
