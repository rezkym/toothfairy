<?php

use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Sumber harapan: D-265 (urut kolom di server: whitelist per daftar, kolom di luar whitelist ditolak, urutan bawaan tetap
// kunci terakhir), D-255 (urutan deterministik, tanpa N+1), spec jalur E MT-T13.5-02 (dua daftar, dua kumpulan kunci:
// `assistants_*` dan `invites_*`; asisten: name, branch, since; undangan: branch, expires).

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->west = Branch::factory()->create(['name' => 'Cabang Barat']);
    $this->east = Branch::factory()->create(['name' => 'Cabang Timur']);
    foreach ([$this->west, $this->east] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    $this->assignment = fn (string $name, Branch $branch, string $createdAt = '2036-11-01 08:00:00'): DoctorAssistantAssignment => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'created_at' => $createdAt,
        'assistant_user_id' => User::factory()->create(['name' => $name])->id,
    ]);
    $this->invite = fn (Branch $branch, string $expiresAt = '2036-12-01 08:00:00'): DoctorAssistantInvite => DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'expires_at' => $expiresAt,
    ]);
    $this->ids = fn (string $list, array $query = []) => collect(
        $this->actingAs($this->owner)->get('/staff/assistants?'.http_build_query($query))->assertOk()->inertiaProps("{$list}.data"),
    )->pluck('id')->all();
});

it('D-265: tanpa sort asisten urut nama lalu id, undangan terbaru dulu (urutan lama)', function () {
    $budi = ($this->assignment)('Budi', $this->west);
    $andi = ($this->assignment)('Andi', $this->east);
    $first = ($this->invite)($this->west);
    $second = ($this->invite)($this->east);

    expect(($this->ids)('assistants'))->toBe([$andi->id, $budi->id])
        ->and(($this->ids)('invites'))->toBe([$second->id, $first->id]);
});

it('D-265: asisten — sort=name, branch, since naik dan turun; arah bawaan naik; seri jatuh ke nama lalu id', function () {
    $budi = ($this->assignment)('Budi', $this->west, '2036-11-03 08:00:00');
    $andi = ($this->assignment)('Andi', $this->east, '2036-11-02 08:00:00');
    $citra = ($this->assignment)('Citra', $this->west, '2036-11-01 08:00:00');
    $sort = fn (string $column, string $direction) => ($this->ids)('assistants', ['assistants_sort' => $column, 'assistants_direction' => $direction]);

    expect($sort('name', 'desc'))->toBe([$citra->id, $budi->id, $andi->id])
        ->and($sort('name', 'asc'))->toBe([$andi->id, $budi->id, $citra->id])
        ->and($sort('branch', 'asc'))->toBe([$budi->id, $citra->id, $andi->id])
        ->and($sort('branch', 'desc'))->toBe([$andi->id, $budi->id, $citra->id])
        ->and($sort('since', 'asc'))->toBe([$citra->id, $andi->id, $budi->id])
        ->and($sort('since', 'desc'))->toBe([$budi->id, $andi->id, $citra->id])
        ->and(($this->ids)('assistants', ['assistants_sort' => 'since']))->toBe([$citra->id, $andi->id, $budi->id]);
});

it('D-265: undangan — sort=branch dan expires naik dan turun; seri jatuh ke id turun', function () {
    $westLate = ($this->invite)($this->west, '2036-12-03 08:00:00');
    $eastEarly = ($this->invite)($this->east, '2036-12-01 08:00:00');
    $westMid = ($this->invite)($this->west, '2036-12-02 08:00:00');
    $sort = fn (string $column, string $direction) => ($this->ids)('invites', ['invites_sort' => $column, 'invites_direction' => $direction]);

    expect($sort('branch', 'asc'))->toBe([$westMid->id, $westLate->id, $eastEarly->id])
        ->and($sort('branch', 'desc'))->toBe([$eastEarly->id, $westMid->id, $westLate->id])
        ->and($sort('expires', 'asc'))->toBe([$eastEarly->id, $westMid->id, $westLate->id])
        ->and($sort('expires', 'desc'))->toBe([$westLate->id, $westMid->id, $eastEarly->id]);
});

it('D-265: kunci dua daftar berdiri sendiri; urut satu daftar tidak mengubah daftar lain', function () {
    $budi = ($this->assignment)('Budi', $this->west);
    $andi = ($this->assignment)('Andi', $this->east);
    $first = ($this->invite)($this->west, '2036-12-01 08:00:00');
    $second = ($this->invite)($this->east, '2036-12-02 08:00:00');

    $query = ['assistants_sort' => 'name', 'assistants_direction' => 'desc'];
    expect(($this->ids)('assistants', $query))->toBe([$budi->id, $andi->id])
        ->and(($this->ids)('invites', $query))->toBe([$second->id, $first->id]);

    $query = ['invites_sort' => 'expires', 'invites_direction' => 'asc'];
    expect(($this->ids)('invites', $query))->toBe([$first->id, $second->id])
        ->and(($this->ids)('assistants', $query))->toBe([$andi->id, $budi->id]);
});

it('D-265: kolom di luar whitelist dan arah tidak dikenal ditolak 422 per daftar', function (array $query, string $field) {
    $this->actingAs($this->owner)->get('/staff/assistants?'.http_build_query($query))->assertSessionHasErrors($field);
})->with([
    'asisten status' => [['assistants_sort' => 'status'], 'assistants_sort'],
    'asisten kolom undangan' => [['assistants_sort' => 'expires'], 'assistants_sort'],
    'asisten arah' => [['assistants_sort' => 'name', 'assistants_direction' => 'sideways'], 'assistants_direction'],
    'undangan kode' => [['invites_sort' => 'code'], 'invites_sort'],
    'undangan kolom asisten' => [['invites_sort' => 'name'], 'invites_sort'],
    'undangan arah' => [['invites_sort' => 'branch', 'invites_direction' => 'sideways'], 'invites_direction'],
]);

it('D-265: tautan paginasi tiap daftar membawa urutan kedua daftar dan q', function () {
    ($this->assignment)('Budi', $this->west);
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        ($this->assignment)(sprintf('Asisten %02d', $number), $this->west);
        ($this->invite)($this->west);
    }
    $query = ['assistants_sort' => 'name', 'assistants_direction' => 'desc', 'invites_sort' => 'expires', 'invites_direction' => 'asc', 'q' => 'Cabang'];

    $this->actingAs($this->owner)->get('/staff/assistants?'.http_build_query($query))->assertInertia(fn (Assert $page) => $page
        ->where('assistants.links.next', fn (string $url) => collect(['assistants_page=2', 'assistants_sort=name', 'assistants_direction=desc', 'invites_sort=expires', 'q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part)))
        ->where('invites.links.next', fn (string $url) => collect(['invites_page=2', 'invites_sort=expires', 'invites_direction=asc', 'assistants_sort=name', 'q=Cabang'])
            ->every(fn (string $part) => str_contains($url, $part))));
});

it('D-265: sort tidak memperluas cakupan; asisten dan undangan dokter lain tidak muncul', function () {
    $mine = ($this->assignment)('Budi', $this->west);
    $other = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->west->id]);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->west->id]);
    DoctorAssistantInvite::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->west->id]);
    $myInvite = ($this->invite)($this->west);

    expect(($this->ids)('assistants', ['assistants_sort' => 'branch']))->toBe([$mine->id])
        ->and(($this->ids)('invites', ['invites_sort' => 'branch']))->toBe([$myInvite->id]);
});

it('D-265, D-255: jumlah query dengan kedua urutan aktif tidak tumbuh seiring jumlah baris (tanpa N+1)', function (string $assistantSort, string $inviteSort) {
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        ($this->assignment)(sprintf('Asisten %02d', $number), $number % 2 === 0 ? $this->west : $this->east);
        ($this->invite)($number % 2 === 0 ? $this->west : $this->east);
    }
    $countQueries = function (int $page) use ($assistantSort, $inviteSort): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/assistants?'.http_build_query([
            'assistants_sort' => $assistantSort, 'assistants_direction' => 'desc', 'assistants_page' => $page,
            'invites_sort' => $inviteSort, 'invites_direction' => 'desc', 'invites_page' => $page,
        ]))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs($this->owner);

    $countQueries(1); // pemanasan: cache izin dimuat sekali per proses, bukan per baris

    expect($countQueries(1))->toBe($countQueries(2));
})->with([['name', 'branch'], ['branch', 'expires'], ['since', 'branch']]);
