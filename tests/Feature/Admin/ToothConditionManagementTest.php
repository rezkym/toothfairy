<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\ToothConditionSeeder;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * ODONTO-02 (pengaturan), D-12, D-215 (keputusan orchestrator + user untuk MT-T8.3-02), domains/07-odontogram/spec.md §6.7,
 * domains/07-odontogram/data.md §1.1, 04-security-privacy.md §Audit (`tooth-conditions`). Pola mengikuti BranchManagementTest/SystemSettingManagementTest.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

it('ODONTO-02, D-215: kontrak route dan daftar kosong halaman kondisi gigi', function () {
    $this->actingAs($this->admin)->get('/admin/tooth-conditions')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/tooth-conditions')->where('toothConditions', []));

    expect(route('admin.tooth-conditions.index', absolute: false))->toBe('/admin/tooth-conditions')
        ->and(route('admin.tooth-conditions.store', absolute: false))->toBe('/admin/tooth-conditions')
        ->and(route('admin.tooth-conditions.update', 123, absolute: false))->toBe('/admin/tooth-conditions/123');
});

it('ODONTO-02, domains/07-odontogram/spec.md §6.7, D-215: daftar memuat 15 kondisi bawaan urut sort_order dengan whitelist Resource', function () {
    $this->seed(ToothConditionSeeder::class);

    $this->actingAs($this->admin)->get('/admin/tooth-conditions')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/tooth-conditions')->has('toothConditions', 15)
        ->where('toothConditions.0.code', 'healthy')->where('toothConditions.0.label', 'Sehat/normal')
        ->where('toothConditions.0.symbol', null)->where('toothConditions.0.color', null)->where('toothConditions.0.is_active', true)
        ->where('toothConditions.14.code', 'fracture')
        ->where('toothConditions.0', fn ($row) => array_keys($row->toArray()) === ['id', 'code', 'label', 'symbol', 'color', 'is_active']));
});

it('ODONTO-02, D-215: daftar memuat kondisi nonaktif, urut sort_order lalu id', function () {
    $second = ToothCondition::factory()->create(['code' => 'dua', 'sort_order' => 1, 'is_active' => false]);
    $first = ToothCondition::factory()->create(['code' => 'satu', 'sort_order' => 0, 'symbol' => 'SAT', 'color' => '#D97706']);
    $tie = ToothCondition::factory()->create(['code' => 'seri', 'sort_order' => 1]);

    $this->actingAs($this->admin)->get('/admin/tooth-conditions')->assertInertia(fn (Assert $page) => $page
        ->where('toothConditions.0', fn ($row) => $row['id'] === $first->id && $row['symbol'] === 'SAT' && $row['color'] === '#D97706')
        ->where('toothConditions.1.id', $second->id)->where('toothConditions.1.is_active', false)
        ->where('toothConditions.2.id', $tie->id));
});

it('ODONTO-02, D-215: Superadmin menambah kondisi hanya dengan label; code otomatis, urutan di akhir, toast bernama kondisi, audit create', function () {
    ToothCondition::factory()->create(['code' => 'lama', 'sort_order' => 7]);

    $this->actingAs($this->admin)->post('/admin/tooth-conditions', ['label' => 'Karies Sekunder'])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/tooth-conditions');

    $condition = ToothCondition::query()->where('code', 'karies_sekunder')->sole();
    expect($condition->label)->toBe('Karies Sekunder')->and($condition->symbol)->toBeNull()->and($condition->color)->toBeNull()
        ->and($condition->is_active)->toBeTrue()->and($condition->sort_order)->toBe(8);

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('tooth-conditions')->and($audit->description)->toBe('create_tooth_condition')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->admin->id)
        ->and($audit->subject_type)->toBe(ToothCondition::class)->and($audit->subject_id)->toBe($condition->id)
        ->and($audit->properties->all())->toEqual([
            'code' => 'karies_sekunder', 'before' => null,
            'after' => ['label' => 'Karies Sekunder', 'symbol' => null, 'color' => null, 'is_active' => true],
        ]);

    $this->get('/admin/tooth-conditions')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Kondisi Karies Sekunder berhasil ditambahkan.',
    ]));
});

it('ODONTO-02, D-215: tambah menyimpan simbol, warna huruf besar, dan status nonaktif; field sisipan diabaikan', function () {
    $this->actingAs($this->admin)->post('/admin/tooth-conditions', [
        'label' => 'Karies Akar', 'symbol' => 'KAK', 'color' => '#d97706', 'is_active' => false,
        'code' => 'diretas', 'id' => 999999, 'sort_order' => 500, 'created_at' => '2000-01-01 00:00:00',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/tooth-conditions');

    $condition = ToothCondition::query()->sole();
    expect($condition->code)->toBe('karies_akar')->and($condition->symbol)->toBe('KAK')->and($condition->color)->toBe('#D97706')
        ->and($condition->is_active)->toBeFalse()->and($condition->id)->not->toBe(999999)
        ->and($condition->sort_order)->toBe(0)->and($condition->created_at->year)->not->toBe(2000);
    expect(Activity::query()->sole()->properties['after'])->toEqual([
        'label' => 'Karies Akar', 'symbol' => 'KAK', 'color' => '#D97706', 'is_active' => false,
    ]);
});

it('ODONTO-02, D-215: code dibentuk dari label (slug underscore, maks 40, dasar "kondisi" bila kosong)', function (string $label, string $code) {
    $this->actingAs($this->admin)->post('/admin/tooth-conditions', ['label' => $label])->assertSessionHasNoErrors();

    expect(ToothCondition::query()->sole()->code)->toBe($code);
})->with([
    'huruf besar dan spasi' => ['Karies Sekunder', 'karies_sekunder'],
    'tanda baca dibuang' => ['Tambalan (baru)!', 'tambalan_baru'],
    'garis miring' => ['Sehat/normal 2', 'sehat_normal_2'],
    'hanya tanda baca' => ['???', 'kondisi'],
    'dipotong 40' => [str_repeat('a', 60), str_repeat('a', 40)],
]);

it('ODONTO-02, D-215: code bentrok diberi akhiran _2, _3 tanpa melewati 40 karakter', function () {
    ToothCondition::factory()->create(['code' => 'karies_sekunder', 'label' => 'Kode lama']);
    ToothCondition::factory()->create(['code' => str_repeat('a', 40), 'label' => 'Kode panjang']);

    $this->actingAs($this->admin);
    $this->post('/admin/tooth-conditions', ['label' => 'Karies Sekunder'])->assertSessionHasNoErrors();
    $this->post('/admin/tooth-conditions', ['label' => 'Karies-Sekunder'])->assertSessionHasNoErrors();
    $this->post('/admin/tooth-conditions', ['label' => str_repeat('a', 45)])->assertSessionHasNoErrors();

    expect(ToothCondition::query()->orderBy('id')->pluck('code')->all())->toBe([
        'karies_sekunder', str_repeat('a', 40), 'karies_sekunder_2', 'karies_sekunder_3', str_repeat('a', 38).'_2',
    ]);
});

it('ODONTO-02, D-12, D-215: Superadmin mengubah label, simbol, warna, status; code, urutan, dan kondisi lain tetap', function () {
    $condition = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)', 'sort_order' => 3]);
    $other = ToothCondition::factory()->create(['sort_order' => 4]);
    $otherBefore = $other->refresh()->getRawOriginal();

    $this->actingAs($this->admin)->patch('/admin/tooth-conditions/'.$condition->id, [
        'label' => 'Karies Gigi', 'symbol' => 'KRS', 'color' => '#0f766e', 'is_active' => false,
        'code' => 'diretas', 'id' => $other->id, 'sort_order' => 99, 'created_at' => '2000-01-01 00:00:00',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/tooth-conditions');

    $condition->refresh();
    expect($condition->code)->toBe('caries')->and($condition->label)->toBe('Karies Gigi')->and($condition->symbol)->toBe('KRS')
        ->and($condition->color)->toBe('#0F766E')->and($condition->is_active)->toBeFalse()->and($condition->sort_order)->toBe(3)
        ->and($condition->created_at->year)->not->toBe(2000)
        ->and($other->refresh()->getRawOriginal())->toBe($otherBefore);

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('tooth-conditions')->and($audit->description)->toBe('update_tooth_condition')
        ->and($audit->causer_id)->toBe($this->admin->id)->and($audit->subject_type)->toBe(ToothCondition::class)
        ->and($audit->subject_id)->toBe($condition->id)->and($audit->properties->all())->toEqual([
            'code' => 'caries',
            'before' => ['label' => 'Karies (berlubang)', 'symbol' => null, 'color' => null, 'is_active' => true],
            'after' => ['label' => 'Karies Gigi', 'symbol' => 'KRS', 'color' => '#0F766E', 'is_active' => false],
        ]);

    $this->get('/admin/tooth-conditions')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Kondisi Karies Gigi berhasil diperbarui.',
    ]));
});

it('ODONTO-02, D-215: PATCH parsial mempertahankan field absen, mengosongkan simbol/warna, dan mengaktifkan kembali', function () {
    $condition = ToothCondition::factory()->create(['label' => 'Tetap', 'symbol' => 'TTP', 'color' => '#112233', 'is_active' => false]);

    $this->actingAs($this->admin)->patch('/admin/tooth-conditions/'.$condition->id, ['symbol' => null, 'color' => null])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/tooth-conditions');
    expect($condition->refresh()->symbol)->toBeNull()->and($condition->color)->toBeNull()
        ->and($condition->label)->toBe('Tetap')->and($condition->is_active)->toBeFalse();

    $this->patch('/admin/tooth-conditions/'.$condition->id, ['is_active' => true])->assertSessionHasNoErrors();
    expect($condition->refresh()->is_active)->toBeTrue()->and(ToothCondition::query()->count())->toBe(1);
});

it('ODONTO-02, D-215, pola system-settings: nilai sama (termasuk huruf warna) tanpa tulis, waktu berubah, atau audit', function () {
    $condition = ToothCondition::factory()->create(['label' => 'Stabil', 'symbol' => 'STB', 'color' => '#D97706']);
    $before = $condition->refresh()->getRawOriginal();
    $this->travel(2)->minutes();

    $this->actingAs($this->admin)->patch('/admin/tooth-conditions/'.$condition->id, [
        'label' => 'Stabil', 'symbol' => 'STB', 'color' => '#d97706', 'is_active' => true,
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/tooth-conditions');

    expect($condition->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

dataset('input kondisi gigi invalid', [
    'label kosong' => ['label', ''], 'label null' => ['label', null], 'label bukan teks' => ['label', []],
    'label 101 karakter' => ['label', str_repeat('a', 101)],
    'simbol bukan teks' => ['symbol', []], 'simbol 5 karakter' => ['symbol', str_repeat('a', 5)],
    'warna nama' => ['color', 'merah'], 'warna tiga digit' => ['color', '#FFF'], 'warna tanpa #' => ['color', 'FF0000'],
    'warna bukan heksa' => ['color', '#GGGGGG'], 'warna tujuh digit' => ['color', '#FF00001'],
    'warna rgb' => ['color', 'rgb(1,2,3)'], 'warna sisipan css' => ['color', '#FF0000;background:red'],
    'warna bukan teks' => ['color', []],
    'status null' => ['is_active', null], 'status bukan boolean' => ['is_active', 'aktif'], 'status angka lain' => ['is_active', 2],
]);

it('ODONTO-02, D-215: tambah menolak input invalid tanpa menyimpan atau mengaudit', function (string $field, mixed $value) {
    $this->actingAs($this->admin)->postJson('/admin/tooth-conditions', ['label' => 'Kondisi Baru', $field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(ToothCondition::query()->count())->toBe(0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('input kondisi gigi invalid');

it('ODONTO-02, D-215: ubah menolak input invalid tanpa mengubah atau mengaudit', function (string $field, mixed $value) {
    $condition = ToothCondition::factory()->create();
    $before = $condition->refresh()->getRawOriginal();

    $this->actingAs($this->admin)->patchJson('/admin/tooth-conditions/'.$condition->id, [$field => $value])
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($condition->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('input kondisi gigi invalid');

it('ODONTO-02, D-215: label wajib dan batas simbol/warna memakai pesan Indonesia', function () {
    $this->actingAs($this->admin)->postJson('/admin/tooth-conditions', [])
        ->assertUnprocessable()->assertJsonValidationErrors(['label' => 'Label wajib diisi.']);
    $this->postJson('/admin/tooth-conditions', ['label' => 'Baru', 'symbol' => str_repeat('a', 5)])
        ->assertUnprocessable()->assertJsonValidationErrors(['symbol' => 'Simbol tidak boleh lebih dari 4 karakter.']);
    $this->postJson('/admin/tooth-conditions', ['label' => 'Baru', 'color' => 'merah'])
        ->assertUnprocessable()->assertJsonValidationErrors(['color' => 'Warna harus berformat #RRGGBB, contoh #D97706.']);
});

it('ODONTO-02, D-215: label unik tanpa membedakan huruf besar/kecil; kondisi sendiri boleh mengubah huruf labelnya', function () {
    $existing = ToothCondition::factory()->create(['label' => 'Tambalan']);
    $mine = ToothCondition::factory()->create(['label' => 'Mahkota']);

    $this->actingAs($this->admin)->postJson('/admin/tooth-conditions', ['label' => 'tambalan'])
        ->assertUnprocessable()->assertJsonValidationErrors(['label' => 'Label sudah dipakai kondisi lain.']);
    $this->patchJson('/admin/tooth-conditions/'.$mine->id, ['label' => 'TAMBALAN'])
        ->assertUnprocessable()->assertJsonValidationErrors(['label' => 'Label sudah dipakai kondisi lain.']);
    expect(ToothCondition::query()->count())->toBe(2)->and($existing->refresh()->label)->toBe('Tambalan');

    $this->patch('/admin/tooth-conditions/'.$mine->id, ['label' => 'MAHKOTA'])->assertSessionHasNoErrors();
    expect($mine->refresh()->label)->toBe('MAHKOTA');
});

it('ODONTO-02, D-215: tidak ada route hapus; kondisi tidak pernah dihapus', function () {
    $condition = ToothCondition::factory()->create();

    $this->actingAs($this->admin)->delete('/admin/tooth-conditions/'.$condition->id)->assertStatus(405);
    $this->delete('/admin/tooth-conditions')->assertStatus(405);

    expect(ToothCondition::query()->count())->toBe(1);
});

it('ACCESS-08, D-215: tamu diarahkan login pada setiap endpoint kondisi gigi', function () {
    $condition = ToothCondition::factory()->create();

    $this->get('/admin/tooth-conditions')->assertRedirect(route('login'));
    $this->post('/admin/tooth-conditions', ['label' => 'Baru'])->assertRedirect(route('login'));
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Baru'])->assertRedirect(route('login'));
});

it('ACCESS-08, D-215: role bawaan selain superadmin ditolak tanpa perubahan atau audit', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $condition = ToothCondition::factory()->create();
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => Doctor::factory()->for($this->admin), 'branch_id' => Branch::factory(),
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    $before = $condition->refresh()->getRawOriginal();

    $this->actingAs($user)->get('/admin/tooth-conditions')->assertForbidden();
    $this->post('/admin/tooth-conditions', ['label' => 'Baru'])->assertForbidden();
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Baru'])->assertForbidden();

    expect($condition->refresh()->getRawOriginal())->toBe($before)->and(ToothCondition::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-215, D-244 (P4), D-439, D-555: pemegang settings.manage eksplisit non-Admin ditolak mengelola kondisi gigi (403)', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439, D-577: izin langsung tanpa role Superadmin tidak membuka kondisi gigi.
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('settings.manage');
    $condition = ToothCondition::factory()->create(['label' => 'Kondisi Awal']);

    $this->actingAs($user)->get('/admin/tooth-conditions')->assertForbidden();
    $this->post('/admin/tooth-conditions', ['label' => 'Kondisi Admin'])->assertForbidden();
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Kondisi Admin Baru'])->assertForbidden();

    expect($condition->refresh()->label)->toBe('Kondisi Awal')->and(ToothCondition::query()->count())->toBe(1)
        ->and(Activity::query()->where('causer_id', $user->id)->count())->toBe(0);
    $this->assertDatabaseMissing('tooth_conditions', ['label' => 'Kondisi Admin']);
});

it('ACCESS-08, D-215: superadmin tanpa settings.manage tidak mendapat bypass', function () {
    Role::findByName('superadmin')->revokePermissionTo('settings.manage');
    $condition = ToothCondition::factory()->create();

    $this->actingAs($this->admin)->get('/admin/tooth-conditions')->assertForbidden();
    $this->post('/admin/tooth-conditions', ['label' => 'Ditolak'])->assertForbidden();
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Ditolak'])->assertForbidden();
    expect(ToothCondition::query()->count())->toBe(1);
});

it('AUTH-07, AUTH-15, D-215: gerbang password sementara dan persetujuan melindungi kondisi gigi', function () {
    $condition = ToothCondition::factory()->create(['label' => 'Asli']);
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/tooth-conditions')->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/tooth-conditions', ['label' => 'Ditunda'])->assertRedirect(route('temporary-password.edit'));
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Ditunda'])->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/tooth-conditions')->assertRedirect(route('consent.edit'));
    $this->post('/admin/tooth-conditions', ['label' => 'Ditunda'])->assertRedirect(route('consent.edit'));
    $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Ditunda'])->assertRedirect(route('consent.edit'));

    expect($condition->refresh()->label)->toBe('Asli')->and(ToothCondition::query()->count())->toBe(1);
});

it('OPS-05, D-215: audit gagal membatalkan penambahan dan perubahan (satu transaksi)', function () {
    $condition = ToothCondition::factory()->create(['label' => 'Asli']);
    $before = $condition->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->actingAs($this->admin)->post('/admin/tooth-conditions', ['label' => 'Baru']))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
        expect(fn () => $this->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Diubah']))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    expect(ToothCondition::query()->count())->toBe(1)->and($condition->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ODONTO-02, D-12, D-215: nonaktif menutup pilihan baru tetapi entri lama tetap tampil; label baru berlaku surut', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $visit = Visit::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $condition = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)']);
    OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'tooth_number' => 16, 'surface' => null,
        'tooth_condition_id' => $condition->id,
    ]);

    $this->actingAs($this->admin)->patch('/admin/tooth-conditions/'.$condition->id, ['label' => 'Karies Gigi', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)->get('/staff/visits/'.$visit->id)->assertInertia(fn (Assert $page) => $page
        ->where('odontogram.entries.0.condition_label', 'Karies Gigi')
        ->where('odontogram.conditions', []));
    $this->putJson('/staff/visits/'.$visit->id.'/odontogram', ['entries' => [
        ['tooth_number' => 17, 'surface' => null, 'tooth_condition_id' => $condition->id, 'note' => null],
    ]])->assertUnprocessable()->assertJsonValidationErrors('entries.0.tooth_condition_id');
    expect(OdontogramEntry::query()->active()->where('visit_id', $visit->id)->pluck('tooth_number')->all())->toBe([16]);
});

it('ODONTO-02, D-220 (6): simbol tepat 4 karakter diterima saat tambah dan ubah', function () {
    $this->actingAs($this->admin)->post('/admin/tooth-conditions', ['label' => 'Empat Huruf', 'symbol' => 'ABCD'])
        ->assertRedirect(route('admin.tooth-conditions.index'));
    $condition = ToothCondition::query()->where('label', 'Empat Huruf')->firstOrFail();
    expect($condition->symbol)->toBe('ABCD');

    $this->patch('/admin/tooth-conditions/'.$condition->id, ['symbol' => 'WXYZ'])
        ->assertRedirect(route('admin.tooth-conditions.index'));
    expect($condition->refresh()->symbol)->toBe('WXYZ');
});
