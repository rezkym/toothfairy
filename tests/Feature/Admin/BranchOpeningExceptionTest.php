<?php

use App\Actions\Admin\CreateBranchOpeningException;
use App\Actions\Admin\DeleteBranchOpeningException;
use App\Actions\Admin\UpdateBranchOpeningException;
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
| Pengecualian jam buka per tanggal (PK-15; D-619, D-620, D-622; spec-aturan-operasional.md §4.14): tambah/ubah/hapus, izin dan 404 lintas
| cabang, validasi (tanggal hari ini lokal atau sesudahnya, "buka lebih lama" harus mencakup jam mingguan dan lebih panjang, tanggal unik),
| tanggal yang sudah lewat tidak dapat diubah atau dihapus, audit tiga aksi dalam satu transaksi.
| Sekarang = Senin 14 Des 2026 11.00 WITA (Cabang Alpha, UTC 03.00). Rabu 16 Des: jam mingguan 08.00–17.00.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'timezone' => 'Asia/Makassar']);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    BranchOpeningHour::factory()->create(['branch_id' => $this->branchA->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);
});

function exceptionsUrl(Branch $branch, ?BranchOpeningException $exception = null): string
{
    return "/admin/branches/{$branch->id}/opening-exceptions".($exception === null ? '' : "/{$exception->id}");
}

/** @return array<string, mixed> */
function closedException(string $date, ?string $reason = null): array
{
    return ['date' => $date, 'is_closed' => true, 'opens_at' => null, 'closes_at' => null, 'reason' => $reason];
}

/** @return array<string, mixed> */
function longerException(string $date, string $opens, string $closes, ?string $reason = null): array
{
    return ['date' => $date, 'is_closed' => false, 'opens_at' => $opens, 'closes_at' => $closes, 'reason' => $reason];
}

// ---------------------------------------------------------------- tambah

it('D-619: Admin menambah pengecualian tutup untuk cabangnya; jam tersimpan null, pembuat tercatat, redirect kembali dengan toast', function () {
    $this->actingAs($this->adminA)->from('/admin/branches')
        ->post(exceptionsUrl($this->branchA), closedException('2026-12-25', 'Natal'))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengecualian jam buka 25 Des 2026 disimpan.']));

    $row = BranchOpeningException::query()->sole();
    expect($row->branch_id)->toBe($this->branchA->id)->and($row->date->toDateString())->toBe('2026-12-25')
        ->and($row->is_closed)->toBeTrue()->and($row->opens_at)->toBeNull()->and($row->closes_at)->toBeNull()
        ->and($row->reason)->toBe('Natal')->and($row->created_by_user_id)->toBe($this->adminA->id);
});

it('D-622: pengecualian tutup tetap menyimpan jam null walau jam ikut terkirim', function () {
    $this->actingAs($this->adminA)->postJson(exceptionsUrl($this->branchA), [...closedException('2026-12-25'), 'opens_at' => '10:00', 'closes_at' => '11:00'])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(BranchOpeningException::query()->sole())->is_closed->toBeTrue()->opens_at->toBeNull()->closes_at->toBeNull();
});

it('D-622: buka lebih lama yang mencakup jam mingguan dan lebih panjang diterima; Superadmin menambah untuk cabang mana pun', function (string $opens, string $closes) {
    $this->actingAs($this->superadmin)->postJson(exceptionsUrl($this->branchA), longerException('2026-12-16', $opens, $closes))->assertSessionHasNoErrors()->assertRedirect();

    $row = BranchOpeningException::query()->sole();
    expect($row->is_closed)->toBeFalse()->and($row->opens_at)->toBe($opens)->and($row->closes_at)->toBe($closes);
})->with([
    'lebih awal dan lebih akhir' => ['07:00', '20:00'],
    'hanya lebih awal' => ['07:00', '17:00'],
    'hanya lebih akhir' => ['08:00', '20:00'],
]);

it('D-622: hari yang tutup menurut jam mingguan atau cabang belum diatur menerima rentang sah apa pun', function () {
    $this->actingAs($this->adminA)->postJson(exceptionsUrl($this->branchA), longerException('2026-12-17', '10:00', '12:00'))->assertSessionHasNoErrors()->assertRedirect(); // Kamis tutup mingguan
    $this->actingAs($this->superadmin)->postJson(exceptionsUrl($this->branchB), longerException('2026-12-16', '10:00', '12:00'))->assertSessionHasNoErrors()->assertRedirect(); // belum diatur

    expect(BranchOpeningException::query()->count())->toBe(2);
});

it('D-622: tanggal hari ini menurut zona cabang boleh; kemarin menurut zona cabang ditolak (Makassar sudah 15 Des saat UTC 14 Des 17.00)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 17:30:00', 'UTC')); // WITA 15 Des 01.30

    $this->actingAs($this->adminA)->postJson(exceptionsUrl($this->branchA), closedException('2026-12-15'))->assertSessionHasNoErrors()->assertRedirect();
    $this->postJson(exceptionsUrl($this->branchA), closedException('2026-12-14'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date' => 'Tanggal pengecualian tidak boleh sebelum hari ini.']);

    expect(BranchOpeningException::query()->count())->toBe(1);
});

it('D-622: validasi tambah menolak payload tidak sah dengan 422 tanpa baris atau audit', function (array $payload, string $field, string $message) {
    $this->actingAs($this->adminA)->postJson(exceptionsUrl($this->branchA), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    $this->assertDatabaseCount('branch_opening_exceptions', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'tanggal wajib' => [[...closedException('2026-12-25'), 'date' => null], 'date', 'Tanggal wajib diisi.'],
    'format tanggal' => [[...closedException('25-12-2026')], 'date', 'Tanggal harus sesuai format Y-m-d.'],
    'tanggal sudah lewat' => [closedException('2026-12-13'), 'date', 'Tanggal pengecualian tidak boleh sebelum hari ini.'],
    'jenis wajib' => [[...closedException('2026-12-25'), 'is_closed' => null], 'is_closed', 'Jenis wajib diisi.'],
    'jam buka wajib untuk buka lebih lama' => [[...longerException('2026-12-16', '07:00', '20:00'), 'opens_at' => null], 'opens_at', 'Jam buka wajib diisi.'],
    'jam tutup wajib untuk buka lebih lama' => [[...longerException('2026-12-16', '07:00', '20:00'), 'closes_at' => null], 'closes_at', 'Jam tutup wajib diisi.'],
    'jam tutup setelah jam buka' => [longerException('2026-12-16', '07:00', '07:00'), 'closes_at', 'Jam tutup harus setelah jam buka.'],
    'tidak melewati tengah malam' => [longerException('2026-12-16', '07:00', '02:00'), 'closes_at', 'Jam tutup harus setelah jam buka.'],
    'keterangan maksimal 255' => [closedException('2026-12-25', str_repeat('a', 256)), 'reason', 'Keterangan tidak boleh lebih dari 255 karakter.'],
    'lebih pendek dari jam mingguan' => [longerException('2026-12-16', '09:00', '16:00'), 'opens_at', 'Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya.'],
    'sama dengan jam mingguan' => [longerException('2026-12-16', '08:00', '17:00'), 'opens_at', 'Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya.'],
    'lebih akhir tetapi mulai lebih lambat' => [longerException('2026-12-16', '09:00', '20:00'), 'opens_at', 'Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya.'],
]);

it('D-622: tanggal yang sama untuk cabang yang sama ditolak "Tanggal sudah dipakai."; cabang lain boleh', function () {
    BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25']);

    $this->actingAs($this->superadmin)->postJson(exceptionsUrl($this->branchA), closedException('2026-12-25'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date' => 'Tanggal sudah dipakai.']);
    $this->postJson(exceptionsUrl($this->branchB), closedException('2026-12-25'))->assertSessionHasNoErrors()->assertRedirect();

    expect(BranchOpeningException::query()->count())->toBe(2);
});

// ---------------------------------------------------------------- ubah

it('D-622: ubah boleh mengganti semua kolom selama tanggal lama dan baru belum lewat; PATCH', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25', 'reason' => 'Natal']);

    $this->actingAs($this->adminA)->from('/admin/branches')
        ->patch(exceptionsUrl($this->branchA, $exception), longerException('2026-12-16', '07:00', '20:00', 'Perpanjang'))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengecualian jam buka 16 Des 2026 diperbarui.']));

    $exception->refresh();
    expect($exception->date->toDateString())->toBe('2026-12-16')->and($exception->is_closed)->toBeFalse()
        ->and($exception->opens_at)->toBe('07:00')->and($exception->closes_at)->toBe('20:00')->and($exception->reason)->toBe('Perpanjang')
        ->and($exception->created_by_user_id)->not->toBe($this->adminA->id);
});

it('D-622: ubah ke jenis tutup mengosongkan jam; ubah dengan tanggal yang sama dengan dirinya sendiri tidak dianggap duplikat', function () {
    $exception = BranchOpeningException::factory()->open('07:00', '20:00')->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-16']);

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-16', 'Tutup'))->assertSessionHasNoErrors()->assertRedirect();

    expect($exception->refresh())->is_closed->toBeTrue()->opens_at->toBeNull()->closes_at->toBeNull();
});

it('D-622: ubah ke tanggal milik pengecualian lain ditolak "Tanggal sudah dipakai."', function () {
    BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25']);
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-30']);

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-25'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date' => 'Tanggal sudah dipakai.']);

    expect($exception->refresh()->date->toDateString())->toBe('2026-12-30');
});

it('D-622: pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus (422 pada date), baris dan audit tidak berubah', function () {
    $past = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-13', 'reason' => 'Lewat']);
    $message = 'Pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus.';

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $past), closedException('2026-12-20', 'Coba'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date' => $message]);
    $this->deleteJson(exceptionsUrl($this->branchA, $past))
        ->assertUnprocessable()->assertJsonValidationErrors(['date' => $message]);

    expect($past->refresh()->date->toDateString())->toBe('2026-12-13')->and($past->reason)->toBe('Lewat');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-622: pengecualian bertanggal hari ini menurut zona cabang masih dapat diubah dan dihapus', function () {
    $today = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-14']);

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $today), closedException('2026-12-14', 'Hari ini'))->assertSessionHasNoErrors()->assertRedirect();
    $this->deleteJson(exceptionsUrl($this->branchA, $today))->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseCount('branch_opening_exceptions', 0);
});

it('D-622: ubah dengan jam yang tidak lagi mencakup jam mingguan ditolak', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-30']);

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $exception), longerException('2026-12-16', '09:00', '16:00'))
        ->assertUnprocessable()->assertJsonValidationErrors(['opens_at']);

    expect($exception->refresh()->date->toDateString())->toBe('2026-12-30');
});

// ---------------------------------------------------------------- hapus

it('D-619: hapus menghilangkan baris pengecualian; redirect kembali dengan toast; cabang lain tidak tersentuh', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25']);
    $other = BranchOpeningException::factory()->create(['branch_id' => $this->branchB->id, 'date' => '2026-12-25']);

    $this->actingAs($this->adminA)->from('/admin/branches')->delete(exceptionsUrl($this->branchA, $exception))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/branches');
    $this->get('/admin/branches')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengecualian jam buka 25 Des 2026 dihapus.']));

    expect(BranchOpeningException::query()->pluck('id')->all())->toBe([$other->id]);
});

// ---------------------------------------------------------------- izin dan 404

it('D-619: Admin cabang lain 404 pada tambah, ubah, dan hapus; pengecualian cabang lain lewat URL cabang sendiri juga 404', function () {
    $exceptionB = BranchOpeningException::factory()->create(['branch_id' => $this->branchB->id, 'date' => '2026-12-25', 'reason' => 'Beta']);
    $before = $exceptionB->refresh()->getRawOriginal();

    $this->actingAs($this->adminA)->postJson(exceptionsUrl($this->branchB), closedException('2026-12-26'))->assertNotFound();
    $this->patchJson(exceptionsUrl($this->branchB, $exceptionB), closedException('2026-12-27'))->assertNotFound();
    $this->deleteJson(exceptionsUrl($this->branchB, $exceptionB))->assertNotFound();
    $this->patchJson(exceptionsUrl($this->branchA, $exceptionB), closedException('2026-12-27'))->assertNotFound();
    $this->deleteJson(exceptionsUrl($this->branchA, $exceptionB))->assertNotFound();

    expect($exceptionB->refresh()->getRawOriginal())->toBe($before)->and(BranchOpeningException::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-619: dokter, asisten, dan pasien 403; tamu diarahkan masuk; Admin tanpa cabang 403; tanpa perubahan atau audit', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25']);
    $practice = DoctorBranch::factory()->create(['branch_id' => $this->branchA->id]);
    $actors = [
        User::factory()->doctor()->withCurrentConsent()->create(),
        User::factory()->assistantOf($practice->doctor, $this->branchA)->withCurrentConsent()->create(),
        User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        $this->adminNone,
    ];
    foreach ($actors as $actor) {
        $this->actingAs($actor)->postJson(exceptionsUrl($this->branchA), closedException('2026-12-26'))->assertForbidden();
        $this->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-27'))->assertForbidden();
        $this->deleteJson(exceptionsUrl($this->branchA, $exception))->assertForbidden();
    }
    auth()->forgetGuards();
    $this->post(exceptionsUrl($this->branchA), closedException('2026-12-26'))->assertRedirect('/login');

    expect(BranchOpeningException::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-244 (3): Superadmin tanpa izin branches.manage 403 pada tambah, ubah, dan hapus', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25']);
    Role::findByName('superadmin', 'web')->revokePermissionTo('branches.manage');
    $this->superadmin->unsetRelation('roles');

    $this->actingAs($this->superadmin)->postJson(exceptionsUrl($this->branchA), closedException('2026-12-26'))->assertForbidden();
    $this->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-27'))->assertForbidden();
    $this->deleteJson(exceptionsUrl($this->branchA, $exception))->assertForbidden();

    expect(BranchOpeningException::query()->count())->toBe(1);
});

// ---------------------------------------------------------------- audit

it('D-620: tambah menulis create_branch_opening_exception (before null, after lengkap), ubah menulis update_branch_opening_exception, hapus menulis delete_branch_opening_exception (after null)', function () {
    $this->actingAs($this->adminA);
    $this->postJson(exceptionsUrl($this->branchA), longerException('2026-12-16', '07:00', '20:00', 'Perpanjang'))->assertSessionHasNoErrors()->assertRedirect();
    $exception = BranchOpeningException::query()->sole();
    $this->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-16', 'Libur'))->assertSessionHasNoErrors()->assertRedirect();
    $this->deleteJson(exceptionsUrl($this->branchA, $exception))->assertSessionHasNoErrors()->assertRedirect();

    $logs = Activity::query()->where('log_name', 'branches')->orderBy('id')->get();
    $open = ['date' => '2026-12-16', 'is_closed' => false, 'opens_at' => '07:00', 'closes_at' => '20:00', 'reason' => 'Perpanjang'];
    $closed = ['date' => '2026-12-16', 'is_closed' => true, 'opens_at' => null, 'closes_at' => null, 'reason' => 'Libur'];
    expect($logs->pluck('description')->all())->toBe(['create_branch_opening_exception', 'update_branch_opening_exception', 'delete_branch_opening_exception'])
        ->and($logs->every(fn (Activity $log): bool => $log->causer_id === $this->adminA->id && $log->subject_id === $this->branchA->id && $log->subject_type === Branch::class))->toBeTrue()
        ->and($logs[0]->properties->all())->toEqual(['branch_id' => $this->branchA->id, 'before' => null, 'after' => $open])
        ->and($logs[1]->properties->all())->toEqual(['branch_id' => $this->branchA->id, 'before' => $open, 'after' => $closed])
        ->and($logs[2]->properties->all())->toEqual(['branch_id' => $this->branchA->id, 'before' => $closed, 'after' => null]);
});

it('D-620: ubah tanpa perubahan nyata tidak menulis audit', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25', 'reason' => 'Natal']);

    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $exception), closedException('2026-12-25', 'Natal'))->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseCount('activity_log', 0);
});

it('D-620: ubah tanpa perubahan nyata tidak menulis apa pun ke baris (updated_at dan nilai mentah tetap), untuk jenis tutup maupun buka lebih lama', function (bool $closed) {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-16', 'reason' => 'Sama']);
    if (! $closed) {
        $exception->forceFill(['is_closed' => false, 'opens_at' => '07:00', 'closes_at' => '20:00'])->save();
    }
    $before = $exception->refresh()->getRawOriginal();
    $this->travel(5)->minutes();

    $payload = $closed ? closedException('2026-12-16', 'Sama') : longerException('2026-12-16', '07:00', '20:00', 'Sama');
    $this->actingAs($this->adminA)->patchJson(exceptionsUrl($this->branchA, $exception), $payload)->assertSessionHasNoErrors()->assertRedirect();

    expect($exception->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tutup' => [true], 'buka lebih lama' => [false]]);

it('D-620: kegagalan audit membatalkan tambah, ubah, dan hapus (satu transaksi)', function () {
    $exception = BranchOpeningException::factory()->create(['branch_id' => $this->branchA->id, 'date' => '2026-12-25', 'reason' => 'Natal']);
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(CreateBranchOpeningException::class)->handle($this->branchA, closedException('2026-12-26'), $this->adminA))->toThrow(RuntimeException::class, 'Audit gagal.')
            ->and(fn () => app(UpdateBranchOpeningException::class)->handle($this->branchA, $exception, closedException('2026-12-27'), $this->adminA))->toThrow(RuntimeException::class, 'Audit gagal.')
            ->and(fn () => app(DeleteBranchOpeningException::class)->handle($this->branchA, $exception, $this->adminA))->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(BranchOpeningException::query()->count())->toBe(1)->and($exception->refresh()->date->toDateString())->toBe('2026-12-25')->and($exception->reason)->toBe('Natal');
});

it('D-620: baris activity_log_branches terisi untuk ketiga aksi dan Admin cabang melihatnya dengan properti tampil', function () {
    $this->actingAs($this->adminA);
    $this->postJson(exceptionsUrl($this->branchA), closedException('2026-12-25', 'Natal'))->assertSessionHasNoErrors()->assertRedirect();
    $log = Activity::query()->where('log_name', 'branches')->sole();

    expect(DB::table('activity_log_branches')->where('activity_log_id', $log->id)->pluck('branch_id')->all())->toBe([$this->branchA->id]);

    $this->get('/admin/audit-log?log_name=branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('logs.data.0.action_label', 'Tambah pengecualian jam buka cabang')
        ->where('logs.data.0.detail.info.branch_id', $this->branchA->id)
        ->where('logs.data.0.detail.after.date', '2026-12-25')->where('logs.data.0.detail.after.is_closed', true)
        ->where('logs.data.0.detail.after.reason', 'Natal')->where('logs.data.0.detail.before', null)
        ->where('property_labels.date', 'Tanggal')->where('property_labels.is_closed', 'Tutup')
        ->where('property_labels.opens_at', 'Jam buka')->where('property_labels.closes_at', 'Jam tutup'));
});

it('D-620: label aksi ubah dan hapus pengecualian ada di audit-log.php', function () {
    expect(trans('audit-log.actions.update_branch_opening_hours'))->toBe('Ubah jam buka cabang')
        ->and(trans('audit-log.actions.create_branch_opening_exception'))->toBe('Tambah pengecualian jam buka cabang')
        ->and(trans('audit-log.actions.update_branch_opening_exception'))->toBe('Ubah pengecualian jam buka cabang')
        ->and(trans('audit-log.actions.delete_branch_opening_exception'))->toBe('Hapus pengecualian jam buka cabang');
});
