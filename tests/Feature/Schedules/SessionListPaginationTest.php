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

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = tap($this->owner->doctor()->sole(), fn (Doctor $doctor) => $doctor->update(['display_name' => 'drg. Pemilik Uji'])); // nama eksplisit: nama Faker acak bisa memuat 'Melati'
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->makeSessions = fn (int $count, ?Doctor $doctor = null, ?Branch $branch = null) => collect(range(0, $count - 1))
        ->map(fn (int $index) => AppointmentSession::factory()->create([
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id,
            'starts_at' => now()->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($index * 10),
            'ends_at' => now()->setDate(2036, 11, 10)->setTime(0, 0)->addMinutes($index * 10 + 10),
        ]));
});

it('D-255, D-286: daftar sesi berpaginasi ListPagination::PER_PAGE, urut awal lalu id, tautan membawa filter', function () {
    $sessions = ($this->makeSessions)(ListPagination::PER_PAGE + 1);
    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', ListPagination::PER_PAGE)->where('sessions.meta.per_page', ListPagination::PER_PAGE)
        ->where('sessions.meta.total', ListPagination::PER_PAGE + 1)
        ->where('sessions.data.0.id', $sessions[0]->id)->where('sessions.data.'.(ListPagination::PER_PAGE - 1).'.id', $sessions[ListPagination::PER_PAGE - 1]->id)
        ->where('sessions.links.next', fn (string $url) => str_contains($url, 'date=2036-11-10') && str_contains($url, 'page=2')));
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10', 'page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 1)->where('sessions.data.0.id', $sessions[ListPagination::PER_PAGE]->id));
});

it('D-286: per_page pilihan dipakai (tautan membawanya); di luar pilihan jatuh ke bawaan tanpa galat; bukan bilangan bulat ditolak validasi', function () {
    ($this->makeSessions)(ListPagination::PER_PAGE + 11);
    $url = fn (array $query) => route('staff.sessions.index', ['date' => '2036-11-10', ...$query]);

    $this->actingAs($this->owner)->get($url(['per_page' => 20]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 20)->where('sessions.meta.per_page', 20)->where('sessions.meta.total', ListPagination::PER_PAGE + 11)
        ->where('sessions.links.next', fn (string $link) => str_contains($link, 'per_page=20') && str_contains($link, 'page=2')));
    foreach ([3, 51, 0, -1] as $outside) {
        $this->get($url(['per_page' => $outside]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('sessions.data', ListPagination::PER_PAGE)->where('sessions.meta.per_page', ListPagination::PER_PAGE), "per_page={$outside}");
    }
    $this->from($url([]))->get($url(['per_page' => 'abc']))->assertRedirect($url([]))->assertSessionHasErrors('per_page');
});

it('D-255: q mencari nama dokter dan nama cabang saja, wildcard % dan _ tidak menjadi pola', function () {
    $otherDoctor = Doctor::factory()->create(['display_name' => 'drg. Melati Kusuma']);
    $otherBranch = Branch::factory()->create(['name' => 'Cabang Anggrek', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);
    $mine = ($this->makeSessions)(2);
    $theirs = ($this->makeSessions)(2, $otherDoctor, $otherBranch);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $list = fn (string $q) => $this->actingAs($superadmin)->get(route('staff.sessions.index', ['date' => '2036-11-10', 'q' => $q]));

    $list('Melati')->assertInertia(fn (Assert $page) => $page->where('sessions.data', fn ($rows) => collect($rows)->pluck('id')->all() === $theirs->pluck('id')->all())
        ->where('filters.q', 'Melati'));
    $list('Anggrek')->assertInertia(fn (Assert $page) => $page->has('sessions.data', 2)->where('sessions.data.0.id', $theirs[0]->id));
    $list($this->doctor->display_name)->assertInertia(fn (Assert $page) => $page->where('sessions.data.0.id', $mine[0]->id)->has('sessions.data', 2));
    $list('%')->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));
    $list('_')->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));
});

it('D-255: q lebih dari 100 karakter ditolak server', function () {
    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10', 'q' => str_repeat('a', 101)]))
        ->assertSessionHasErrors('q');
});

it('D-255: jumlah query halaman sesi tidak tumbuh seiring jumlah baris (tanpa N+1)', function () {
    ($this->makeSessions)(ListPagination::PER_PAGE + 1);
    $countQueries = function (int $page): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('staff.sessions.index', ['date' => '2036-11-10', 'page' => $page]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
});
