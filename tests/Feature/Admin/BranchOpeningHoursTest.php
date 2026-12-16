<?php

use App\Actions\Admin\UpdateBranchOpeningHours;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\Clinic;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Jam buka mingguan cabang (PK-15; D-618, D-619, D-620, D-622; domains/02-access-organization/spec-aturan-operasional.md §4.14,
| backend.md §1.4): JSON `show` untuk sheet, simpan tujuh hari sekaligus (hari tutup = tanpa baris), izin (Superadmin semua cabang,
| Admin cabang hanya cabangnya, cabang lain 404, dokter/asisten/pasien 403), audit `update_branch_opening_hours` satu transaksi.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

/**
 * Payload tujuh hari; `$open` berisi hari ISO (1..7) → [jam buka, jam tutup], hari lain tutup.
 *
 * @param  array<int, array{0: string, 1: string}>  $open
 * @return array{days: list<array<string, mixed>>}
 */
function weeklyPayload(array $open): array
{
    return ['days' => array_map(fn (int $day): array => isset($open[$day])
        ? ['day_of_week' => $day, 'is_open' => true, 'opens_at' => $open[$day][0], 'closes_at' => $open[$day][1]]
        : ['day_of_week' => $day, 'is_open' => false, 'opens_at' => null, 'closes_at' => null], range(1, 7))];
}

function openingUrl(Branch $branch): string
{
    return "/admin/branches/{$branch->id}/opening-hours";
}

// ---------------------------------------------------------------- JSON show

it('D-619: show mengembalikan timezone, configured=false, tujuh hari tutup, dan pengecualian kosong untuk cabang tanpa jam buka; tanpa cache', function () {
    $response = $this->actingAs($this->superadmin)->getJson(openingUrl($this->branchA))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json())->toBe([
            'timezone' => 'Asia/Makassar',
            'configured' => false,
            'days' => array_map(fn (int $day): array => ['day_of_week' => $day, 'is_open' => false, 'opens_at' => null, 'closes_at' => null], range(1, 7)),
            'exceptions' => [],
        ]);
});

it('D-619: show hanya memuat field whitelist; hari berbaris buka dengan HH:MM; pengecualian urut tanggal dengan is_past menurut tanggal lokal cabang', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 2, 'opens_at' => '08:00', 'closes_at' => '16:30']);
    $past = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-13', 'reason' => 'Lewat']);
    $today = BranchOpeningException::factory()->open('07:00', '20:00')->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-14']);
    $later = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25', 'reason' => 'Natal']);
    BranchOpeningException::factory()->create(['branch_id' => $this->branchB->id, 'date' => '2026-12-20']);

    $json = $this->actingAs($this->adminA)->getJson(openingUrl($this->branchA))->assertOk()->json();

    expect($json['configured'])->toBeTrue()
        ->and($json['days'][1])->toBe(['day_of_week' => 2, 'is_open' => true, 'opens_at' => '08:00', 'closes_at' => '16:30'])
        ->and($json['days'][0])->toBe(['day_of_week' => 1, 'is_open' => false, 'opens_at' => null, 'closes_at' => null])
        ->and(array_column($json['exceptions'], 'id'))->toBe([$past->id, $today->id, $later->id])
        ->and($json['exceptions'][0])->toBe(['id' => $past->id, 'date' => '2026-12-13', 'is_closed' => true, 'opens_at' => null, 'closes_at' => null, 'reason' => 'Lewat', 'is_past' => true])
        ->and($json['exceptions'][1])->toBe(['id' => $today->id, 'date' => '2026-12-14', 'is_closed' => false, 'opens_at' => '07:00', 'closes_at' => '20:00', 'reason' => null, 'is_past' => false])
        ->and($json['exceptions'][2]['is_past'])->toBeFalse();
});

it('D-622: is_past memakai tanggal lokal cabang, bukan tanggal UTC (WIT sudah 15 Des saat UTC masih 14 Des 17.00+)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 17:30:00', 'UTC')); // WIT 15 Des 02.30; WIB 15 Des 00.30; Jakarta tetap
    $wit = Branch::factory()->create(['timezone' => 'Asia/Jayapura']);
    BranchOpeningException::factory()->create(['branch_id' => $wit->id, 'date' => '2026-12-14']);

    $json = $this->actingAs($this->superadmin)->getJson(openingUrl($wit))->assertOk()->json();

    expect($json['exceptions'][0]['is_past'])->toBeTrue();
});

// ---------------------------------------------------------------- izin

it('D-619, D-244: Superadmin membaca dan menyimpan semua cabang; Admin cabangnya sendiri', function () {
    foreach ([$this->branchA, $this->branchB] as $branch) {
        $this->actingAs($this->superadmin)->getJson(openingUrl($branch))->assertOk();
        $this->putJson(openingUrl($branch), weeklyPayload([1 => ['08:00', '16:00']]))->assertSessionHasNoErrors();
    }
    $this->actingAs($this->adminA)->getJson(openingUrl($this->branchA))->assertOk();
    $this->putJson(openingUrl($this->branchA), weeklyPayload([2 => ['09:00', '15:00']]))->assertSessionHasNoErrors();

    expect(BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->pluck('day_of_week')->all())->toBe([2])
        ->and(BranchOpeningHour::query()->where('branch_id', $this->branchB->id)->pluck('day_of_week')->all())->toBe([1]);
});

it('D-619, D-244: Admin cabang lain mendapat 404 pada baca dan simpan, tanpa perubahan atau audit', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchB->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->actingAs($this->adminA)->getJson(openingUrl($this->branchB))->assertNotFound();
    $this->putJson(openingUrl($this->branchB), weeklyPayload([3 => ['09:00', '15:00']]))->assertNotFound();

    expect(BranchOpeningHour::query()->where('branch_id', $this->branchB->id)->pluck('day_of_week')->all())->toBe([1]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-619: dokter, asisten, dan pasien 403; tamu diarahkan masuk; tanpa perubahan', function () {
    $practice = DoctorBranch::factory()->create(['branch_id' => $this->branchA->id]);
    $actors = [
        User::factory()->doctor()->withCurrentConsent()->create(),
        User::factory()->assistantOf($practice->doctor, $this->branchA)->withCurrentConsent()->create(),
        User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
    ];
    foreach ($actors as $actor) {
        $this->actingAs($actor)->getJson(openingUrl($this->branchA))->assertForbidden();
        $this->putJson(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertForbidden();
    }
    auth()->forgetGuards();
    $this->get(openingUrl($this->branchA))->assertRedirect('/login');

    $this->assertDatabaseCount('branch_opening_hours', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-244 (3): Admin tanpa cabang 403; Superadmin tanpa izin branches.manage 403', function () {
    $this->actingAs($this->adminNone)->getJson(openingUrl($this->branchA))->assertForbidden();
    $this->putJson(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertForbidden();

    Role::findByName('superadmin', 'web')->revokePermissionTo('branches.manage');
    $this->superadmin->unsetRelation('roles');
    $this->actingAs($this->superadmin)->getJson(openingUrl($this->branchA))->assertForbidden();
    $this->putJson(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertForbidden();

    $this->assertDatabaseCount('branch_opening_hours', 0);
});

it('D-619: pemegang izin langsung branches.manage non-Admin ditolak 403', function () {
    $holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('branches.manage');

    $this->actingAs($holder)->getJson(openingUrl($this->branchA))->assertForbidden();
});

// ---------------------------------------------------------------- simpan

it('D-619: simpan tujuh hari sekaligus; hari tutup = tanpa baris; redirect kembali dengan toast', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 7, 'opens_at' => '09:00', 'closes_at' => '12:00']);

    $this->actingAs($this->adminA)->from('/admin/branches')
        ->put(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00'], 2 => ['08:00', '16:00'], 6 => ['09:00', '13:30']]))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Jam buka Cabang Alpha berhasil disimpan.']));

    $rows = BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->orderBy('day_of_week')->get();
    expect($rows->pluck('day_of_week')->all())->toBe([1, 2, 6])
        ->and($rows->last()->opens_at)->toBe('09:00')->and($rows->last()->closes_at)->toBe('13:30');
});

it('D-619: simpan mengubah jam hari yang sudah ada tanpa menggandakan baris dan tidak menyentuh cabang lain', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchB->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->actingAs($this->adminA)->put(openingUrl($this->branchA), weeklyPayload([1 => ['09:00', '14:00']]))->assertSessionHasNoErrors();

    $a = BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->sole();
    expect($a->opens_at)->toBe('09:00')->and($a->closes_at)->toBe('14:00')
        ->and(BranchOpeningHour::query()->where('branch_id', $this->branchB->id)->sole()->closes_at)->toBe('16:00');
});

it('D-619: semua hari tutup menghapus semua baris sehingga cabang kembali belum diatur', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 1]);

    $this->actingAs($this->adminA)->put(openingUrl($this->branchA), weeklyPayload([]))->assertSessionHasNoErrors();

    $this->assertDatabaseCount('branch_opening_hours', 0);
    expect($this->getJson(openingUrl($this->branchA))->json('configured'))->toBeFalse();
});

// ---------------------------------------------------------------- validasi

it('D-622: validasi mingguan menolak payload tidak sah dengan 422 tanpa perubahan atau audit', function (array $mutation, string $field, string $message) {
    $payload = weeklyPayload([1 => ['08:00', '16:00']]);
    $payload['days'][0] = [...$payload['days'][0], ...$mutation];
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 5, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->actingAs($this->adminA)->putJson(openingUrl($this->branchA), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect(BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->pluck('day_of_week')->all())->toBe([5]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'jam tutup sama dengan jam buka' => [['closes_at' => '08:00'], 'days.0.closes_at', 'Jam tutup harus setelah jam buka.'],
    'jam tutup sebelum jam buka (melewati tengah malam)' => [['opens_at' => '22:00', 'closes_at' => '02:00'], 'days.0.closes_at', 'Jam tutup harus setelah jam buka.'],
    'jam buka wajib saat hari buka' => [['opens_at' => null], 'days.0.opens_at', 'Jam buka wajib diisi.'],
    'jam tutup wajib saat hari buka' => [['closes_at' => null], 'days.0.closes_at', 'Jam tutup wajib diisi.'],
    'format jam buka salah' => [['opens_at' => '8 pagi'], 'days.0.opens_at', 'Jam buka harus sesuai format H:i.'],
    'hari di luar 1 sampai 7' => [['day_of_week' => 8], 'days.0.day_of_week', 'Hari yang dipilih tidak valid.'],
]);

it('D-622: harus tepat tujuh hari berbeda; hari ganda atau kurang ditolak', function (callable $mutate) {
    $payload = weeklyPayload([1 => ['08:00', '16:00']]);
    $payload = $mutate($payload);

    $this->actingAs($this->adminA)->putJson(openingUrl($this->branchA), $payload)->assertUnprocessable();

    $this->assertDatabaseCount('branch_opening_hours', 0);
})->with([
    'hari ganda' => [fn (array $payload): array => ['days' => [...array_slice($payload['days'], 0, 6), $payload['days'][0]]]],
    'kurang dari tujuh' => [fn (array $payload): array => ['days' => array_slice($payload['days'], 0, 6)]],
    'tanpa days' => [fn (array $payload): array => []],
]);

it('D-622: jam hari tutup diabaikan dan tidak disimpan', function () {
    $payload = weeklyPayload([1 => ['08:00', '16:00']]);
    $payload['days'][1] = ['day_of_week' => 2, 'is_open' => false, 'opens_at' => '23:00', 'closes_at' => '01:00'];

    $this->actingAs($this->adminA)->putJson(openingUrl($this->branchA), $payload)->assertSessionHasNoErrors()->assertRedirect();

    expect(BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->pluck('day_of_week')->all())->toBe([1]);
});

// ---------------------------------------------------------------- audit

it('D-620: simpan yang mengubah menulis satu audit update_branch_opening_hours dengan before dan after peta hari (jam lokal HH:MM-HH:MM atau null)', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->actingAs($this->adminA)->put(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '17:00'], 3 => ['09:00', '12:00']]))->assertSessionHasNoErrors();

    $log = Activity::query()->where('log_name', 'branches')->sole();
    expect($log->description)->toBe('update_branch_opening_hours')
        ->and($log->causer_id)->toBe($this->adminA->id)->and($log->subject_id)->toBe($this->branchA->id)->and($log->subject_type)->toBe(Branch::class)
        ->and($log->properties->all())->toEqual([
            'branch_id' => $this->branchA->id,
            'before' => ['monday' => '08:00-16:00', 'tuesday' => null, 'wednesday' => null, 'thursday' => null, 'friday' => null, 'saturday' => null, 'sunday' => null],
            'after' => ['monday' => '08:00-17:00', 'tuesday' => null, 'wednesday' => '09:00-12:00', 'thursday' => null, 'friday' => null, 'saturday' => null, 'sunday' => null],
        ]);
});

it('D-620: simpan identik (tanpa perubahan nyata) tidak menulis audit dan tidak mengubah updated_at', function () {
    $hour = BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    $stamp = $hour->refresh()->updated_at;
    $this->travelTo(CarbonImmutable::parse('2026-12-14 05:00:00', 'UTC'));

    $this->actingAs($this->adminA)->put(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertSessionHasNoErrors();

    $this->assertDatabaseCount('activity_log', 0);
    expect($hour->refresh()->updated_at->equalTo($stamp))->toBeTrue();
});

it('D-620: kegagalan audit membatalkan simpan jam buka (satu transaksi)', function () {
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateBranchOpeningHours::class)->handle($this->branchA, [2 => ['09:00', '12:00']], $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(BranchOpeningHour::query()->where('branch_id', $this->branchA->id)->pluck('day_of_week')->all())->toBe([1]);
});

it('D-620: baris activity_log_branches terisi dan Admin cabang melihat entri di halaman audit; Admin cabang lain tidak', function () {
    $this->actingAs($this->adminA)->put(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertSessionHasNoErrors();
    $log = Activity::query()->where('log_name', 'branches')->sole();

    expect(DB::table('activity_log_branches')->where('activity_log_id', $log->id)->pluck('branch_id')->all())->toBe([$this->branchA->id]);

    $this->get('/admin/audit-log?log_name=branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.id', $log->id)->where('logs.data.0.action_label', 'Ubah jam buka cabang'));

    $adminB = User::factory()->withCurrentConsent()->adminOf($this->branchB)->create();
    $this->actingAs($adminB)->get('/admin/audit-log?log_name=branches')->assertOk()->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
});

it('D-620: halaman audit menampilkan properti aksi jam buka (branch_id, sebelum, sesudah) lewat aturan branches', function () {
    $this->actingAs($this->superadmin)->put(openingUrl($this->branchA), weeklyPayload([1 => ['08:00', '16:00']]))->assertSessionHasNoErrors();

    $this->get('/admin/audit-log?log_name=branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.detail.info.branch_id', $this->branchA->id)
        ->where('logs.data.0.detail.before.monday', null)->where('logs.data.0.detail.after.monday', '08:00-16:00')
        ->where('property_labels.monday', 'Senin')->where('property_labels.sunday', 'Minggu'));
});

// ---------------------------------------------------------------- halaman Cabang

it('D-621: halaman Cabang mengirim can_manage_opening_hours per baris: Superadmin semua cabang, Admin cabangnya', function () {
    $this->actingAs($this->superadmin)->get('/admin/branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('branches.data', 2)->where('branches.data.0.can_manage_opening_hours', true)->where('branches.data.1.can_manage_opening_hours', true));

    $this->actingAs($this->adminA)->get('/admin/branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('branches.data', 1)->where('branches.data.0.id', $this->branchA->id)->where('branches.data.0.can_manage_opening_hours', true));
});
