<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Urut kolom `admin/audit-log` (MT-T13.6-02). Harapan dari D-265 (urut kolom di server, whitelist, urutan bawaan = kunci terakhir),
| D-255 (tanpa N+1), D-242/D-244/D-250 (lingkup pemirsa tidak berubah oleh urutan) dan jawaban orchestrator jalur F
| (kolom dapat diurutkan: `time` dan `causer`; filter dan urutan saling terbawa; kolom di luar whitelist = 422).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-23 03:00:00', 'UTC'));
    $this->viewer = User::factory()->withCurrentConsent()->create(['name' => 'Penampil Superadmin'])->assignRole('superadmin');
});

function sortLogRow(string $at, ?User $causer = null, string $logName = 'auth', string $description = 'login'): int
{
    return Activity::query()->create([
        'log_name' => $logName, 'description' => $description, 'properties' => ['result' => 'success'],
        'causer_type' => $causer?->getMorphClass(), 'causer_id' => $causer?->id,
        'created_at' => $at, 'updated_at' => $at,
    ])->id;
}

/** @return list<int> */
function sortedLogIds(string $query, ?User $viewer = null): array
{
    $response = test()->actingAs($viewer ?? test()->viewer)->get('/admin/audit-log'.$query)->assertOk();

    return collect($response->inertiaProps('logs.data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

it('D-265: urut Waktu menaik dan menurun; waktu kembar berakhir pada urutan bawaan (id menurun)', function () {
    $newest = sortLogRow('2026-11-22 05:00:00');
    $twinA = sortLogRow('2026-11-21 05:00:00');
    $twinB = sortLogRow('2026-11-21 05:00:00');
    $oldest = sortLogRow('2026-11-20 05:00:00');

    expect(sortedLogIds('?sort=time&direction=asc'))->toBe([$oldest, $twinB, $twinA, $newest])
        ->and(sortedLogIds('?sort=time&direction=desc'))->toBe([$newest, $twinB, $twinA, $oldest])
        ->and(sortedLogIds('?sort=time'))->toBe([$oldest, $twinB, $twinA, $newest]);
});

it('D-265: urut Pengguna menurut nama pelaku; tamu (tanpa pelaku) paling awal saat menaik dan paling akhir saat menurun', function () {
    $budi = User::factory()->create(['name' => 'Budi']);
    $citra = User::factory()->create(['name' => 'Citra']);
    $ayu = User::factory()->create(['name' => 'Ayu']);
    $byCitra = sortLogRow('2026-11-22 05:00:00', $citra);
    $byAyu = sortLogRow('2026-11-21 05:00:00', $ayu);
    $guest = sortLogRow('2026-11-20 05:00:00');
    $byBudiNew = sortLogRow('2026-11-19 06:00:00', $budi);
    $byBudiOld = sortLogRow('2026-11-19 05:00:00', $budi);

    expect(sortedLogIds('?sort=causer&direction=asc'))->toBe([$guest, $byAyu, $byBudiNew, $byBudiOld, $byCitra])
        ->and(sortedLogIds('?sort=causer&direction=desc'))->toBe([$byCitra, $byBudiNew, $byBudiOld, $byAyu, $guest]);
});

it('D-265: tanpa sort urutannya tetap terbaru dulu lalu id menurun; direction tanpa sort diabaikan', function () {
    $old = sortLogRow('2026-11-20 05:00:00');
    $twinA = sortLogRow('2026-11-21 05:00:00');
    $twinB = sortLogRow('2026-11-21 05:00:00');

    expect(sortedLogIds(''))->toBe([$twinB, $twinA, $old])
        ->and(sortedLogIds('?direction=asc'))->toBe([$twinB, $twinA, $old]);
});

dataset('urutan yang ditolak', [
    'kolom turunan Aksi' => [['sort' => 'action', 'direction' => 'asc'], 'sort'],
    'kolom Objek' => [['sort' => 'subject', 'direction' => 'asc'], 'sort'],
    'kolom basis data' => [['sort' => 'properties'], 'sort'],
    'arah tidak valid' => [['sort' => 'time', 'direction' => 'up'], 'direction'],
]);

it('D-265: kolom di luar whitelist dan arah tidak valid ditolak 422', function (array $query, string $field) {
    sortLogRow('2026-11-20 05:00:00');

    $this->actingAs($this->viewer)->getJson('/admin/audit-log?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with('urutan yang ditolak');

it('D-265, D-250: urutan tidak membuka baris lintas cabang; Admin cabang hanya mengurutkan catatan cabangnya', function () {
    $clinic = Clinic::factory()->create();
    $alpha = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $beta = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $adminAlpha = User::factory()->withCurrentConsent()->adminOf($alpha)->create();
    $zainal = User::factory()->create(['name' => 'Zainal']);
    $aldo = User::factory()->create(['name' => 'Aldo']);
    $log = fn (Branch $branch, User $causer, int $day): int => (function () use ($branch, $causer, $day): int {
        activity('schedules')->causedBy($causer)->withProperties(['branch_id' => $branch->id])->log('create_manual_session');
        $id = (int) Activity::query()->latest('id')->value('id');
        Activity::query()->whereKey($id)->update(['created_at' => "2026-11-{$day} 05:00:00"]);

        return $id;
    })();
    $alphaZainal = $log($alpha, $zainal, 20);
    $alphaAldo = $log($alpha, $aldo, 21);
    $betaAldo = $log($beta, $aldo, 22);
    $betaZainal = $log($beta, $zainal, 23);

    foreach (['?sort=causer&direction=asc', '?sort=causer&direction=desc', '?sort=time&direction=asc'] as $query) {
        expect(sortedLogIds($query, $adminAlpha))->toEqualCanonicalizing([$alphaZainal, $alphaAldo])
            ->not->toContain($betaAldo)->not->toContain($betaZainal);
    }
    expect(sortedLogIds('?sort=causer&direction=asc', $adminAlpha))->toBe([$alphaAldo, $alphaZainal])
        ->and(sortedLogIds('?sort=causer&direction=asc'))->toBe([$betaAldo, $alphaAldo, $betaZainal, $alphaZainal]);
});

it('D-265, D-286: tautan halaman membawa filter, urutan, dan arah; halaman berikutnya melanjutkan urutan tanpa baris ganda', function () {
    $names = ['Ayu', 'Budi', 'Citra', 'Dewi', 'Eka'];
    foreach (range(1, 15) as $number) {
        $causer = User::factory()->create(['name' => $names[$number % 5].' '.$number]);
        sortLogRow(CarbonImmutable::parse('2026-11-01 00:00:00', 'UTC')->addMinutes($number)->toDateTimeString(), $causer);
    }
    sortLogRow('2026-11-02 00:00:00', null, 'access', 'assign_role');
    $query = '?log_name=auth&sort=causer&direction=desc';

    $this->actingAs($this->viewer)->get('/admin/audit-log'.$query)->assertInertia(fn (Assert $page) => $page
        ->has('logs.data', 10)->where('logs.links.next', fn (string $url) => collect(['log_name=auth', 'sort=causer', 'direction=desc', 'page=2'])
        ->every(fn (string $part) => str_contains($url, $part))));

    $first = sortedLogIds($query);
    $second = sortedLogIds($query.'&page=2');
    $expected = Activity::query()->where('log_name', 'auth')->with('causer')->get()
        ->sortByDesc(fn (Activity $row) => $row->causer->name)->pluck('id')->map(fn ($id): int => (int) $id)->all();

    expect([...$first, ...$second])->toBe($expected)->and($second)->toHaveCount(5);
});

it('D-255, 05-code-style.md §7.3: jumlah query halaman tidak tumbuh seiring jumlah baris, dengan atau tanpa urut Pengguna (preventLazyLoading aktif)', function () {
    $this->actingAs($this->viewer)->get('/admin/audit-log')->assertOk(); // pemanasan: cache izin/role dimuat sekali
    $countQueries = function (string $query): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->viewer)->get('/admin/audit-log'.$query)->assertOk();

        return count(DB::getQueryLog());
    };
    $seed = function (int $count): void {
        foreach (range(1, $count) as $number) {
            sortLogRow('2026-11-20 05:00:00', User::factory()->create(), $number % 2 === 0 ? 'auth' : 'access', $number % 2 === 0 ? 'login' : 'assign_role');
        }
    };

    $seed(2);
    $few = [$countQueries(''), $countQueries('?sort=causer&direction=asc'), $countQueries('?sort=time&direction=desc')];
    $seed(20);
    $many = [$countQueries(''), $countQueries('?sort=causer&direction=asc'), $countQueries('?sort=time&direction=desc')];

    expect($many)->toBe($few);
});
