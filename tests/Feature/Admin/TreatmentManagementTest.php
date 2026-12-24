<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Treatment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * Bank tindakan: domains/06-clinical-records/spec-bank-tindakan.md (siapa boleh apa, aturan nama, catatan aktivitas) dan backend.md §9.
 * Isi halaman `admin/treatments` diperiksa lewat `inertiaProps`; tampilannya lewat Vitest dan `TreatmentManagementFlowTest`.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC'));
    $this->timur = Branch::factory()->create(['name' => 'Cabang Timur']);
    $this->barat = Branch::factory()->create(['name' => 'Cabang Barat']);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->adminTimur = User::factory()->adminOf($this->timur)->withCurrentConsent()->create();
    $this->adminBarat = User::factory()->adminOf($this->barat)->withCurrentConsent()->create();
});

/** @return array{builtIn: Treatment, own: Treatment, timur: Treatment, barat: Treatment} */
function treatmentFixtures(): array
{
    return [
        'builtIn' => Treatment::factory()->builtIn()->create(['code' => 'scaling', 'name' => 'Scaling', 'sort_order' => 0]),
        'own' => Treatment::factory()->create(['name' => 'Paket keluarga', 'sort_order' => 1]),
        'timur' => Treatment::factory()->forBranch(test()->timur)->create(['name' => 'Paket scaling anak', 'sort_order' => 2]),
        'barat' => Treatment::factory()->forBranch(test()->barat)->create(['name' => 'Paket barat', 'sort_order' => 3]),
    ];
}

function treatmentRow(Treatment $treatment): array
{
    return (array) DB::table('treatments')->where('id', $treatment->id)->first();
}

function treatmentActor(string $who): User
{
    $practice = function (): DoctorBranch {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();

        return DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => test()->timur->id]);
    };

    return match ($who) {
        'superadmin' => test()->superadmin,
        'adminTimur' => test()->adminTimur,
        'adminBarat' => test()->adminBarat,
        'adminTanpaCabang' => User::factory()->adminOf()->withCurrentConsent()->create(),
        'dokter' => $practice()->doctor->user,
        'asisten' => User::factory()->assistantOf($practice()->doctor, test()->timur)->withCurrentConsent()->create(),
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'adminDokterTanpaCabang' => User::factory()->doctor()->adminOf()->withCurrentConsent()->create(),
        'superadminTanpaIzin' => tap(test()->superadmin, fn () => Role::findByName('superadmin')->revokePermissionTo('settings.manage')),
    };
}

/** @return list<string> */
function treatmentNames(User $user, string $query = ''): array
{
    return array_column(test()->actingAs($user)->get('/admin/treatments'.$query)->assertOk()->inertiaProps('treatments'), 'name');
}

it('D-996, backend.md §9.1: kontrak route; tidak ada route hapus', function () {
    $treatment = Treatment::factory()->create();

    expect(route('admin.treatments.index', absolute: false))->toBe('/admin/treatments')
        ->and(route('admin.treatments.store', absolute: false))->toBe('/admin/treatments')
        ->and(route('admin.treatments.update', 123, absolute: false))->toBe('/admin/treatments/123');
    $this->actingAs($this->superadmin)->delete('/admin/treatments/'.$treatment->id)->assertStatus(405);
    $this->delete('/admin/treatments')->assertStatus(405);
    expect(Treatment::query()->count())->toBe(1);
});

it('D-996: tamu diarahkan login pada setiap endpoint bank tindakan', function () {
    $treatment = Treatment::factory()->create();

    $this->get('/admin/treatments')->assertRedirect(route('login'));
    $this->post('/admin/treatments', ['name' => 'Baru'])->assertRedirect(route('login'));
    $this->patch('/admin/treatments/'.$treatment->id, ['name' => 'Baru'])->assertRedirect(route('login'));
});

/*
| spec-bank-tindakan.md §3 untuk setiap pelaku: [lihat, tambah, ubah bawaan, ubah tambahan Superadmin, ubah tindakan Cabang Timur].
*/
dataset('pelaku bank tindakan', [
    'Superadmin' => ['superadmin', 200, 302, 302, 302, 302],
    'Admin Cabang Timur' => ['adminTimur', 200, 302, 403, 403, 302],
    'Admin Cabang Barat' => ['adminBarat', 200, 302, 403, 403, 404],
    'Admin tanpa cabang' => ['adminTanpaCabang', 403, 403, 403, 403, 403],
    'dokter' => ['dokter', 403, 403, 403, 403, 403],
    'asisten' => ['asisten', 403, 403, 403, 403, 403],
    'pasien' => ['pasien', 403, 403, 403, 403, 403],
    'admin sekaligus dokter tanpa cabang' => ['adminDokterTanpaCabang', 403, 403, 403, 403, 403],
    'Superadmin tanpa settings.manage' => ['superadminTanpaIzin', 403, 403, 403, 403, 403],
]);

it('D-996, spec-bank-tindakan.md §3: hak lihat tiap pelaku', function (string $who, int $index) {
    treatmentFixtures();
    $response = $this->actingAs(treatmentActor($who))->get('/admin/treatments')->assertStatus($index);

    if ($index === 200) {
        expect(array_column($response->inertiaProps('treatments'), 'name'))->toBe(match ($who) {
            'superadmin' => ['Scaling', 'Paket keluarga', 'Paket scaling anak', 'Paket barat'],
            'adminTimur' => ['Scaling', 'Paket keluarga', 'Paket scaling anak'],
            'adminBarat' => ['Scaling', 'Paket keluarga', 'Paket barat'],
        });
    }
})->with('pelaku bank tindakan');

it('D-996, spec-bank-tindakan.md §3: hak menambah tiap pelaku', function (string $who, int $index, int $store) {
    treatmentFixtures();
    $this->actingAs(treatmentActor($who))->post('/admin/treatments', ['name' => 'Paket baru'])->assertStatus($store);

    if ($store === 302) {
        expect(Treatment::query()->where('name', 'Paket baru')->sole()->branch_id)->toBe(match ($who) {
            'superadmin' => null,
            'adminTimur' => $this->timur->id,
            'adminBarat' => $this->barat->id,
        });
    } else {
        expect(Treatment::query()->count())->toBe(4);
        $this->assertDatabaseMissing('activity_log', ['log_name' => 'treatments']);
    }
})->with('pelaku bank tindakan');

it('D-996, spec-bank-tindakan.md §3: hak mengubah tiap pelaku untuk tiap asal tindakan', function (string $who, int $index, int $store, int $builtIn, int $own, int $timur) {
    $fixtures = treatmentFixtures();
    $this->actingAs(treatmentActor($who));

    foreach ([
        'builtIn' => [$builtIn, ['is_active' => false]],
        'own' => [$own, ['name' => 'Paket keluarga besar', 'is_active' => false]],
        'timur' => [$timur, ['name' => 'Paket scaling remaja', 'is_active' => false]],
    ] as $origin => [$status, $payload]) {
        $before = treatmentRow($fixtures[$origin]);
        $this->patch('/admin/treatments/'.$fixtures[$origin]->id, $payload)->assertStatus($status);

        if ($status === 302) {
            $fresh = $fixtures[$origin]->fresh();
            expect($fresh->is_active)->toBeFalse($origin)->and($fresh->name)->toBe($payload['name'] ?? $before['name']);
        } else {
            expect(treatmentRow($fixtures[$origin]))->toBe($before, $origin);
        }
    }
})->with('pelaku bank tindakan');

it('D-996: akun Superadmin yang juga Admin mengikuti kolom Superadmin', function () {
    $fixtures = treatmentFixtures();
    $both = User::factory()->adminOf($this->timur)->withCurrentConsent()->create()->assignRole('superadmin');

    expect(treatmentNames($both))->toBe(['Scaling', 'Paket keluarga', 'Paket scaling anak', 'Paket barat']);
    $this->post('/admin/treatments', ['name' => 'Paket baru'])->assertSessionHasNoErrors();
    $this->patch('/admin/treatments/'.$fixtures['barat']->id, ['name' => 'Paket barat dua'])->assertSessionHasNoErrors();
    $this->patch('/admin/treatments/'.$fixtures['builtIn']->id, ['is_active' => false])->assertSessionHasNoErrors();

    expect(Treatment::query()->where('name', 'Paket baru')->sole()->branch_id)->toBeNull();
});

it('D-996, backend.md §9.5: isi halaman Superadmin memakai whitelist Resource, asal, cabang, dan hak per baris', function () {
    $fixtures = treatmentFixtures();
    $response = $this->actingAs($this->superadmin)->get('/admin/treatments')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/treatments'));
    $branches = [['id' => $this->timur->id, 'name' => 'Cabang Timur'], ['id' => $this->barat->id, 'name' => 'Cabang Barat']];
    $row = fn (string $key, string $origin, ?array $branch, bool $canRename): array => [
        'id' => $fixtures[$key]->id, 'name' => $fixtures[$key]->name, 'origin' => $origin, 'branch' => $branch,
        'is_active' => true, 'can_rename' => $canRename, 'can_update' => true,
    ];

    expect($response->inertiaProps('treatments'))->toBe([
        $row('builtIn', 'built_in', null, false),
        $row('own', 'superadmin', null, true),
        $row('timur', 'branch', $branches[0], true),
        $row('barat', 'branch', $branches[1], true),
    ])
        ->and($response->inertiaProps('filters'))->toBe(['branch_id' => null])
        ->and($response->inertiaProps('filter_branches'))->toBe($branches)
        ->and($response->inertiaProps('create_branches'))->toBe([])
        ->and($response->inertiaProps('can_create'))->toBeTrue();
});

it('D-996, backend.md §9.5: Admin cabang melihat cabang yang ia pegang termasuk yang nonaktif; pilihan tambah hanya cabang aktif', function () {
    treatmentFixtures();
    $closed = Branch::factory()->create(['name' => 'Cabang Tutup', 'is_active' => false]);
    Treatment::factory()->forBranch($closed)->create(['name' => 'Paket lama', 'sort_order' => 4]);
    $admin = User::factory()->adminOf($this->timur, $closed)->withCurrentConsent()->create();

    $response = $this->actingAs($admin)->get('/admin/treatments')->assertOk();

    expect(collect($response->inertiaProps('treatments'))->map(fn (array $row): array => [$row['name'], $row['can_rename'], $row['can_update']])->all())->toBe([
        ['Scaling', false, false],
        ['Paket keluarga', false, false],
        ['Paket scaling anak', true, true],
        ['Paket lama', true, true],
    ])
        ->and($response->inertiaProps('filters'))->toBe(['branch_id' => null])
        ->and($response->inertiaProps('filter_branches'))->toBe([])
        ->and($response->inertiaProps('create_branches'))->toBe([['id' => $this->timur->id, 'name' => 'Cabang Timur']])
        ->and($response->inertiaProps('can_create'))->toBeTrue();
});

it('backend.md §9.5: daftar urut sort_order lalu id dan memuat tindakan nonaktif', function () {
    Treatment::factory()->create(['name' => 'Kedua', 'sort_order' => 1]);
    Treatment::factory()->create(['name' => 'Pertama', 'sort_order' => 0]);
    Treatment::factory()->inactive()->create(['name' => 'Seri', 'sort_order' => 1]);

    expect(treatmentNames($this->superadmin))->toBe(['Pertama', 'Kedua', 'Seri']);
});

it('D-996, backend.md §9.2: Superadmin menyaring per cabang: tindakan semua cabang ditambah cabang itu', function () {
    treatmentFixtures();

    expect(treatmentNames($this->superadmin, '?branch_id='.$this->barat->id))->toBe(['Scaling', 'Paket keluarga', 'Paket barat']);
    $this->get('/admin/treatments?branch_id='.$this->barat->id)
        ->assertInertia(fn (Assert $page) => $page->where('filters.branch_id', $this->barat->id));
});

it('D-996, backend.md §9.2: saring cabang yang tidak ada ditolak, dan Admin cabang tidak boleh menyaring', function () {
    $this->actingAs($this->superadmin)->getJson('/admin/treatments?branch_id=999999')
        ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
    $this->actingAs($this->adminTimur)->getJson('/admin/treatments?branch_id='.$this->timur->id)
        ->assertUnprocessable()->assertJsonValidationErrors('branch_id');
});

it('D-1000, spec-bank-tindakan.md §5 dan §8: Superadmin menambah untuk semua cabang di urutan akhir, dengan toast dan catatan', function () {
    Treatment::factory()->create(['name' => 'Lama', 'sort_order' => 7]);

    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => 'Paket keluarga'])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/treatments');

    $treatment = Treatment::query()->where('name', 'Paket keluarga')->sole();
    expect([$treatment->code, $treatment->branch_id, $treatment->is_active, $treatment->sort_order])->toBe([null, null, true, 8]);

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('treatments')->and($audit->description)->toBe('create_treatment')
        ->and($audit->causer_id)->toBe($this->superadmin->id)->and($audit->subject_type)->toBe(Treatment::class)
        ->and($audit->subject_id)->toBe($treatment->id)
        ->and($audit->properties->all())->toEqual([
            'code' => null, 'branch_id' => null, 'before' => null, 'after' => ['name' => 'Paket keluarga', 'is_active' => true],
        ]);

    $this->get('/admin/treatments')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Tindakan Paket keluarga berhasil ditambahkan.',
    ]));
});

it('D-996, spec-bank-tindakan.md §5: code, status, urutan, dan id sisipan diabaikan saat menambah', function () {
    $this->actingAs($this->superadmin)->post('/admin/treatments', [
        'name' => 'Paket keluarga', 'code' => 'diretas', 'is_active' => false, 'sort_order' => 500, 'id' => 999999, 'branch_id' => null,
    ])->assertSessionHasNoErrors();

    $treatment = Treatment::query()->sole();
    expect([$treatment->code, $treatment->is_active, $treatment->sort_order, $treatment->branch_id])->toBe([null, true, 0, null])
        ->and($treatment->id)->not->toBe(999999);
});

it('D-996: Superadmin yang mengirim cabang saat menambah ditolak tanpa simpanan', function () {
    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => 'Paket', 'branch_id' => $this->timur->id])
        ->assertSessionHasErrors('branch_id');

    $this->assertDatabaseCount('treatments', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-996, backend.md §9.2: cabang lain, cabang nonaktif, dan id tidak ada mendapat galat yang sama', function (string $case) {
    $closed = Branch::factory()->create(['is_active' => false]);
    $admin = User::factory()->adminOf($this->timur, $closed)->withCurrentConsent()->create();
    $branchId = match ($case) {
        'cabang lain' => $this->barat->id,
        'cabang nonaktif' => $closed->id,
        'tidak ada' => 999999,
    };

    $this->actingAs($admin)->post('/admin/treatments', ['name' => 'Paket', 'branch_id' => $branchId])
        ->assertSessionHasErrors(['branch_id' => 'Cabang tidak tersedia. Pilih cabang lain.']);

    $this->assertDatabaseCount('treatments', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['cabang lain', 'cabang nonaktif', 'tidak ada']);

it('D-996, spec-bank-tindakan.md §5: satu cabang aktif terisi otomatis', function () {
    $closed = Branch::factory()->create(['is_active' => false]);
    $admin = User::factory()->adminOf($this->timur, $closed)->withCurrentConsent()->create();

    $this->actingAs($admin)->post('/admin/treatments', ['name' => 'Paket scaling anak'])->assertSessionHasNoErrors();

    expect(Treatment::query()->sole()->branch_id)->toBe($this->timur->id);
});

it('D-996, spec-bank-tindakan.md §5: pemegang dua cabang aktif wajib memilih', function () {
    $admin = User::factory()->adminOf($this->timur, $this->barat)->withCurrentConsent()->create();

    $this->actingAs($admin)->post('/admin/treatments', ['name' => 'Paket'])
        ->assertSessionHasErrors(['branch_id' => 'Cabang wajib dipilih.']);
    $this->assertDatabaseCount('treatments', 0);
    $this->post('/admin/treatments', ['name' => 'Paket', 'branch_id' => $this->barat->id])->assertSessionHasNoErrors();

    expect(Treatment::query()->sole()->branch_id)->toBe($this->barat->id);
});

it('D-996, spec-bank-tindakan.md §3: Admin yang semua cabangnya nonaktif melihat dan mengubah, tidak menambah', function () {
    $closed = Branch::factory()->create(['is_active' => false]);
    $treatment = Treatment::factory()->forBranch($closed)->create(['name' => 'Paket lama']);
    $admin = User::factory()->adminOf($closed)->withCurrentConsent()->create();

    $response = $this->actingAs($admin)->get('/admin/treatments')->assertOk();
    expect($response->inertiaProps('can_create'))->toBeFalse()->and($response->inertiaProps('create_branches'))->toBe([])
        ->and($response->inertiaProps('treatments')[0]['can_update'])->toBeTrue();
    $this->post('/admin/treatments', ['name' => 'Paket', 'branch_id' => $closed->id])->assertForbidden();
    $this->patch('/admin/treatments/'.$treatment->id, ['is_active' => false])->assertSessionHasNoErrors();

    expect($treatment->fresh()->is_active)->toBeFalse()->and(Treatment::query()->count())->toBe(1);
});

it('D-1003, spec-bank-tindakan.md §4: spasi berlebih dirapikan saat menambah dan mengubah', function () {
    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => '  Paket   keluarga '])->assertSessionHasNoErrors();
    $treatment = Treatment::query()->sole();
    expect($treatment->name)->toBe('Paket keluarga');

    $this->patch('/admin/treatments/'.$treatment->id, ['name' => " Paket \t besar  "])->assertSessionHasNoErrors();
    expect($treatment->fresh()->name)->toBe('Paket besar');
});

it('spec-bank-tindakan.md §4: nama 100 karakter diterima', function () {
    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => str_repeat('é', 100)])->assertSessionHasNoErrors();

    expect(Treatment::query()->sole()->name)->toBe(str_repeat('é', 100));
});

it('spec-bank-tindakan.md §4: nama tidak sah ditolak saat menambah dan mengubah, tanpa simpanan', function (mixed $name, ?string $message) {
    $treatment = Treatment::factory()->create(['name' => 'Asli']);
    $before = treatmentRow($treatment);
    $expected = $message === null ? ['name'] : ['name' => $message];

    $this->actingAs($this->superadmin)->postJson('/admin/treatments', ['name' => $name])
        ->assertUnprocessable()->assertJsonValidationErrors($expected);
    $this->patchJson('/admin/treatments/'.$treatment->id, ['name' => $name])
        ->assertUnprocessable()->assertJsonValidationErrors($expected);

    expect(Treatment::query()->count())->toBe(1)->and(treatmentRow($treatment))->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'kosong' => ['', 'Nama tindakan wajib diisi.'],
    'null' => [null, 'Nama tindakan wajib diisi.'],
    'hanya spasi' => ['    ', 'Nama tindakan wajib diisi.'],
    '101 karakter' => [str_repeat('a', 101), 'Nama tindakan tidak boleh lebih dari 100 karakter.'],
    'bukan teks' => [['a'], null],
]);

it('spec-bank-tindakan.md §5: status harus boolean bila dikirim', function (mixed $value) {
    $treatment = Treatment::factory()->create();
    $before = treatmentRow($treatment);

    $this->actingAs($this->superadmin)->patchJson('/admin/treatments/'.$treatment->id, ['is_active' => $value])
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');

    expect(treatmentRow($treatment))->toBe($before);
})->with([null, '', 'aktif', 2]);

/*
| spec-bank-tindakan.md §4 butir 3 dan 5. `$existing`: asal tindakan yang sudah memakai nama; `$actor`: penambah.
*/
dataset('bentrok saat menambah', [
    'bawaan vs Superadmin' => ['builtIn', 'superadmin', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'bawaan vs Admin cabang' => ['builtIn', 'adminTimur', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'tambahan Superadmin vs Superadmin' => ['own', 'superadmin', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'tambahan Superadmin vs Admin cabang' => ['own', 'adminTimur', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'cabang vs Superadmin' => ['timur', 'superadmin', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'cabang vs Admin cabang sama' => ['timur', 'adminTimur', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
]);

it('D-997, D-998: nama kembar aktif ditolak saat menambah, tanpa membedakan huruf', function (string $existing, string $actor, string $message) {
    $name = strtoupper(treatmentFixtures()[$existing]->name);

    $this->actingAs(treatmentActor($actor))->post('/admin/treatments', ['name' => $name])
        ->assertSessionHasErrors(['name' => $message]);

    expect(Treatment::query()->count())->toBe(4);
    $this->assertDatabaseCount('activity_log', 0);
})->with('bentrok saat menambah');

it('D-997, spec-bank-tindakan.md §4: dua cabang boleh memakai nama sama, dan nama tindakan nonaktif boleh dipakai lagi', function () {
    treatmentFixtures();
    Treatment::factory()->inactive()->create(['name' => 'Paket mati']);

    $this->actingAs($this->adminBarat)->post('/admin/treatments', ['name' => 'Paket scaling anak'])->assertSessionHasNoErrors();
    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => 'Paket mati'])->assertSessionHasNoErrors();

    expect(Treatment::query()->where('name', 'Paket scaling anak')->count())->toBe(2)
        ->and(Treatment::query()->where('name', 'Paket mati')->count())->toBe(2);
});

it('D-998: Superadmin mendapat nama semua cabang pemakai, urut id cabang', function () {
    Treatment::factory()->forBranch($this->barat)->create(['name' => 'Paket anak']);
    Treatment::factory()->forBranch($this->timur)->create(['name' => 'paket anak']);

    $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => 'Paket Anak'])
        ->assertSessionHasErrors(['name' => 'Nama ini sudah dipakai tindakan di Cabang Timur, Cabang Barat.']);
});

it('D-998: Admin cabang tidak pernah mendapat nama cabang lain', function () {
    Treatment::factory()->forBranch($this->barat)->create(['name' => 'Paket anak']);
    Treatment::factory()->forBranch($this->barat)->create(['name' => 'Paket ibu']);
    Treatment::factory()->forBranch($this->timur)->create(['name' => 'Paket ibu']);

    $this->actingAs($this->adminTimur)->post('/admin/treatments', ['name' => 'Paket anak'])->assertSessionHasNoErrors();
    $response = $this->postJson('/admin/treatments', ['name' => 'Paket ibu'])->assertUnprocessable();

    expect($response->json('errors.name'))->toBe(['Nama ini sudah dipakai tindakan di Cabang Timur.'])
        ->and($response->getContent())->not->toContain('Cabang Barat');
});

it('D-997, D-998: ganti nama ke nama yang sudah dipakai ditolak untuk setiap pasangan lingkup', function (string $actor, string $target, string $taken, ?string $message) {
    $fixtures = treatmentFixtures();
    $fixtures['timurDua'] = Treatment::factory()->forBranch($this->timur)->create(['name' => 'Paket timur dua']);
    $before = treatmentRow($fixtures[$target]);

    $response = $this->actingAs(treatmentActor($actor))->patch('/admin/treatments/'.$fixtures[$target]->id, ['name' => $fixtures[$taken]->name]);

    if ($message === null) {
        $response->assertSessionHasNoErrors();
        expect($fixtures[$target]->fresh()->name)->toBe($fixtures[$taken]->name);
    } else {
        $response->assertSessionHasErrors(['name' => $message]);
        expect(treatmentRow($fixtures[$target]))->toBe($before);
        $this->assertDatabaseCount('activity_log', 0);
    }
})->with([
    'tambahan vs bawaan' => ['superadmin', 'own', 'builtIn', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'tambahan vs cabang' => ['superadmin', 'own', 'timur', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'cabang vs semua cabang oleh Superadmin' => ['superadmin', 'timur', 'own', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'cabang vs semua cabang oleh Admin' => ['adminTimur', 'timur', 'builtIn', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'cabang vs cabang sama' => ['adminTimur', 'timur', 'timurDua', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'cabang vs cabang lain diterima' => ['adminTimur', 'timur', 'barat', null],
]);

it('D-997, D-998: mengaktifkan kembali nama yang sudah dipakai ditolak pada isian status', function (string $inactive, string $active, ?string $message) {
    $make = function (string $origin, bool $isActive): Treatment {
        $factory = match ($origin) {
            'builtIn' => Treatment::factory()->builtIn(),
            'own' => Treatment::factory(),
            'timur' => Treatment::factory()->forBranch($this->timur),
            'barat' => Treatment::factory()->forBranch($this->barat),
        };

        return $factory->create(['name' => 'Paket sama', 'is_active' => $isActive]);
    };
    $make($active, true);
    $target = $make($inactive, false);
    $before = treatmentRow($target);

    $response = $this->actingAs($this->superadmin)->patch('/admin/treatments/'.$target->id, ['is_active' => true]);

    if ($message === null) {
        $response->assertSessionHasNoErrors();
        expect($target->fresh()->is_active)->toBeTrue();
    } else {
        $response->assertSessionHasErrors(['is_active' => $message]);
        expect(treatmentRow($target))->toBe($before);
        $this->assertDatabaseCount('activity_log', 0);
    }
})->with([
    'bawaan vs cabang' => ['builtIn', 'timur', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'bawaan vs tambahan' => ['builtIn', 'own', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'tambahan vs bawaan' => ['own', 'builtIn', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'tambahan vs cabang' => ['own', 'timur', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'cabang vs semua cabang' => ['timur', 'own', 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.'],
    'cabang vs cabang sama' => ['timur', 'timur', 'Nama ini sudah dipakai tindakan di Cabang Timur.'],
    'cabang vs cabang lain diterima' => ['timur', 'barat', null],
]);

it('D-997: mengganti huruf besar nama sendiri diterima', function () {
    $treatment = Treatment::factory()->create(['name' => 'Paket keluarga']);

    $this->actingAs($this->superadmin)->patch('/admin/treatments/'.$treatment->id, ['name' => 'PAKET KELUARGA'])->assertSessionHasNoErrors();

    expect($treatment->fresh()->name)->toBe('PAKET KELUARGA');
});

it('D-997: tindakan nonaktif boleh berganti ke nama terpakai, lalu mengaktifkannya ditolak', function () {
    Treatment::factory()->create(['name' => 'Scaling dalam']);
    $inactive = Treatment::factory()->inactive()->create(['name' => 'Lain']);

    $this->actingAs($this->superadmin)->patch('/admin/treatments/'.$inactive->id, ['name' => 'Scaling dalam'])->assertSessionHasNoErrors();
    $this->patch('/admin/treatments/'.$inactive->id, ['is_active' => true])
        ->assertSessionHasErrors(['is_active' => 'Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.']);

    expect($inactive->fresh()->only(['name', 'is_active']))->toBe(['name' => 'Scaling dalam', 'is_active' => false]);
});

it('spec-bank-tindakan.md §5: nilai yang sama tidak menulis dan tidak mencatat', function () {
    $treatment = Treatment::factory()->create(['name' => 'Paket keluarga']);
    $before = treatmentRow($treatment);
    $this->travelTo(CarbonImmutable::parse('2036-12-02 03:00:00', 'UTC'));

    $this->actingAs($this->superadmin)->patch('/admin/treatments/'.$treatment->id, ['name' => ' Paket  keluarga ', 'is_active' => true])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/treatments');

    expect(treatmentRow($treatment))->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('spec-bank-tindakan.md §8: mengubah mencatat sebelum dan sesudah serta menampilkan toast', function () {
    $treatment = Treatment::factory()->forBranch($this->timur)->create(['name' => 'Paket anak']);

    $this->actingAs($this->adminTimur)->patch('/admin/treatments/'.$treatment->id, ['name' => 'Paket remaja', 'is_active' => false])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/treatments');

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('treatments')->and($audit->description)->toBe('update_treatment')
        ->and($audit->causer_id)->toBe($this->adminTimur->id)->and($audit->subject_id)->toBe($treatment->id)
        ->and($audit->properties->all())->toEqual([
            'code' => null, 'branch_id' => $this->timur->id,
            'before' => ['name' => 'Paket anak', 'is_active' => true],
            'after' => ['name' => 'Paket remaja', 'is_active' => false],
        ]);
    $this->get('/admin/treatments')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Tindakan Paket remaja berhasil diperbarui.',
    ]));
});

it('D-1002: nama bawaan, cabang, dan kode tidak boleh dikirim pada permintaan ubah, termasuk kosong', function (string $origin, string $field, mixed $value) {
    $target = treatmentFixtures()[$origin];
    $before = treatmentRow($target);

    $response = $this->actingAs($this->superadmin)->patchJson('/admin/treatments/'.$target->id, [$field => $value, 'is_active' => false])
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    if ($field === 'name') {
        expect($response->json('errors.name'))->toBe(['Nama tindakan bawaan tidak bisa diganti.']);
    }
    expect(treatmentRow($target))->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'nama bawaan' => ['builtIn', 'name', 'Scaling dalam'],
    'nama bawaan sama' => ['builtIn', 'name', 'Scaling'],
    'nama bawaan null' => ['builtIn', 'name', null],
    'nama bawaan kosong' => ['builtIn', 'name', ''],
    'cabang' => ['timur', 'branch_id', 999999],
    'cabang null' => ['timur', 'branch_id', null],
    'cabang kosong' => ['timur', 'branch_id', ''],
    'kode' => ['own', 'code', 'diretas'],
    'kode null' => ['builtIn', 'code', null],
    'kode kosong' => ['own', 'code', ''],
]);

it('D-996: tindakan yang tidak ada memberi 404 pada Superadmin', function () {
    $this->actingAs($this->superadmin)->patch('/admin/treatments/999999', ['is_active' => false])->assertNotFound();

    $this->assertDatabaseCount('activity_log', 0);
});

it('spec-bank-tindakan.md §8: catatan yang gagal membatalkan penambahan dan perubahan', function () {
    $treatment = Treatment::factory()->create(['name' => 'Asli']);
    $before = treatmentRow($treatment);
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->actingAs($this->superadmin)->post('/admin/treatments', ['name' => 'Baru']))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
        expect(fn () => $this->patch('/admin/treatments/'.$treatment->id, ['name' => 'Diubah']))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    expect(Treatment::query()->count())->toBe(1)->and(treatmentRow($treatment))->toBe($before);
});

it('D-1001: Superadmin melihat catatan bank tindakan di Audit log', function () {
    $this->actingAs($this->adminTimur)->post('/admin/treatments', ['name' => 'Paket anak'])->assertSessionHasNoErrors();

    $response = $this->actingAs($this->superadmin)->get('/admin/audit-log?log_name=treatments')->assertOk();
    $row = $response->inertiaProps('logs.data')[0];

    expect($row['log_label'])->toBe('Bank tindakan')->and($row['action_label'])->toBe('Tambah tindakan')
        ->and($row['subject']['type_label'])->toBe('Tindakan')
        ->and($row['detail']['info'])->toEqual(['code' => null, 'branch_id' => $this->timur->id])
        ->and($row['detail']['after'])->toEqual(['name' => 'Paket anak', 'is_active' => true])
        ->and(array_column($response->inertiaProps('options')['log_names'], 'value'))->toContain('treatments');
});

it('D-1001: Admin cabang, dokter, dan asisten tidak melihat catatan bank tindakan, termasuk catatan buatannya sendiri', function (string $who) {
    $this->actingAs($this->adminTimur)->post('/admin/treatments', ['name' => 'Paket anak'])->assertSessionHasNoErrors();
    $viewer = treatmentActor($who);

    $response = $this->actingAs($viewer)->get('/admin/audit-log')->assertOk();

    expect(array_column($response->inertiaProps('logs.data'), 'log_name'))->not->toContain('treatments')
        ->and(array_column($response->inertiaProps('options')['log_names'], 'value'))->not->toContain('treatments');
    $this->getJson('/admin/audit-log?log_name=treatments')->assertUnprocessable()->assertJsonValidationErrors('log_name');
})->with(['adminTimur', 'dokter', 'asisten']);

it('D-996, backend.md §9.5: jumlah query daftar tidak bertambah mengikuti jumlah baris', function (string $who) {
    treatmentFixtures();
    $viewer = treatmentActor($who);
    $count = function () use ($viewer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($viewer->fresh())->get('/admin/treatments')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $count(); // pemanasan: cache izin/peran Spatie dimuat pada request pertama
    $few = $count();
    Treatment::factory()->count(10)->forBranch($this->timur)->sequence(fn ($sequence) => ['name' => 'Tambahan '.$sequence->index])->create();

    expect($count())->toBe($few);
})->with(['superadmin', 'adminTimur']);
