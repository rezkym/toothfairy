<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Nomor kontak cabang (PK-44.7): domains/02-access-organization/spec.md §6.1, data.md §1.2, spec-aturan-operasional.md §4.11
| butir 3, dan D-611/D-612 (domains/11-admin-settings/spec.md). Kolom opsional di branches; Superadmin mengisi semua cabang,
| Admin cabang cabangnya sendiri lewat hak update yang ada; nomor tidak pernah masuk audit.
*/

const BRANCH_PHONE_FORMAT_MESSAGE = 'Nomor kontak cabang hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.';

beforeEach(function () {
    $clinic = Clinic::factory()->create();
    $this->branchA = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'contact_phone' => null]);
    $this->branchB = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta', 'address' => 'Jl. Beta 2', 'contact_phone' => '0751 200200']);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

it('PK-44.7: BranchResource mengirim contact_phone (null bila belum diisi)', function () {
    $this->actingAs($this->superadmin)->get('/admin/branches')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('branches.data.0.id', $this->branchA->id)->where('branches.data.0.contact_phone', null)
        ->where('branches.data.1.id', $this->branchB->id)->where('branches.data.1.contact_phone', '0751 200200'));
});

it('PK-44.7, D-611: Superadmin menambah cabang dengan dan tanpa nomor kontak', function () {
    $this->actingAs($this->superadmin)->post('/admin/branches', ['name' => 'Cabang Gamma', 'contact_phone' => '  0751-300 300 '])
        ->assertSessionHasNoErrors();
    $this->post('/admin/branches', ['name' => 'Cabang Delta'])->assertSessionHasNoErrors();

    expect(Branch::query()->where('name', 'Cabang Gamma')->sole()->contact_phone)->toBe('0751-300 300')
        ->and(Branch::query()->where('name', 'Cabang Delta')->sole()->contact_phone)->toBeNull();
});

it('PK-44.7, D-611: Superadmin mengubah lalu mengosongkan nomor kontak cabang mana pun; kosong disimpan null', function () {
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchB->id, ['contact_phone' => '+62 751 400400'])
        ->assertSessionHasNoErrors();
    expect($this->branchB->refresh()->contact_phone)->toBe('+62 751 400400');

    $this->patch('/admin/branches/'.$this->branchB->id, ['contact_phone' => '   '])->assertSessionHasNoErrors();
    expect($this->branchB->refresh()->contact_phone)->toBeNull();
});

it('PK-44.7, D-611: Admin cabang mengisi nomor kontak cabangnya sendiri dan cabang lain 404', function () {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['contact_phone' => '0751 111222'])
        ->assertSessionHasNoErrors();
    expect($this->branchA->refresh()->contact_phone)->toBe('0751 111222');

    $this->patch('/admin/branches/'.$this->branchB->id, ['contact_phone' => '0751 999999'])->assertNotFound();
    expect($this->branchB->refresh()->contact_phone)->toBe('0751 200200');
});

it('PK-44.7, D-611: format salah ditolak dengan pesan yang tidak memuat nilai yang diketik, tanpa tulis dan tanpa audit', function (string $typed, string $message) {
    $response = $this->actingAs($this->superadmin)->patchJson('/admin/branches/'.$this->branchB->id, ['contact_phone' => $typed])
        ->assertUnprocessable()->assertJsonPath('errors.contact_phone.0', $message);
    $this->actingAs($this->adminA)->patchJson('/admin/branches/'.$this->branchA->id, ['contact_phone' => $typed])
        ->assertUnprocessable()->assertJsonPath('errors.contact_phone.0', $message);
    $this->postJson('/admin/branches', ['name' => 'Cabang Gamma', 'contact_phone' => $typed])->assertForbidden();
    $this->actingAs($this->superadmin)->postJson('/admin/branches', ['name' => 'Cabang Gamma', 'contact_phone' => $typed])
        ->assertUnprocessable()->assertJsonPath('errors.contact_phone.0', $message);

    expect($response->getContent())->not->toContain(trim($typed))
        ->and($this->branchB->refresh()->contact_phone)->toBe('0751 200200')
        ->and($this->branchA->refresh()->contact_phone)->toBeNull()
        ->and(Branch::query()->count())->toBe(2);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'ada huruf' => ['0751 ABCD 1234', BRANCH_PHONE_FORMAT_MESSAGE],
    'kurang dari 8 angka' => ['0751 12', BRANCH_PHONE_FORMAT_MESSAGE],
    'lebih dari 15 angka' => ['1234 5678 9012 3456', BRANCH_PHONE_FORMAT_MESSAGE],
    'plus di tengah' => ['0751+123456', BRANCH_PHONE_FORMAT_MESSAGE],
    'lebih dari 30 karakter' => ['0751'.str_repeat(' ', 27).'1234', 'Nomor kontak cabang maksimal 30 karakter.'],
]);

it('D-612: audit create_branch tidak memuat nomor; penanda contact_phone_changed hanya bila nomor diisi', function () {
    $this->actingAs($this->superadmin)->post('/admin/branches', ['name' => 'Cabang Gamma', 'contact_phone' => '0751 300300'])
        ->assertSessionHasNoErrors();
    $branch = Branch::query()->where('name', 'Cabang Gamma')->sole();
    $log = Activity::query()->where('description', 'create_branch')->sole();

    expect($log->properties->all())->toEqual([
        'branch_id' => $branch->id, 'before' => null,
        'after' => ['name' => 'Cabang Gamma', 'address' => null, 'timezone' => 'Asia/Jakarta', 'is_active' => true],
        'contact_phone_changed' => true,
    ])->and(json_encode($log->properties))->not->toContain('0751 300300');

    $this->post('/admin/branches', ['name' => 'Cabang Delta'])->assertSessionHasNoErrors();
    $delta = Activity::query()->where('description', 'create_branch')->latest('id')->first();
    expect($delta->properties->has('contact_phone_changed'))->toBeFalse();
});

it('D-612: audit update_branch tidak memuat nomor; perubahan bersama nama memuat penanda dan before/after tanpa nomor', function () {
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchB->id, ['name' => 'Beta Baru', 'contact_phone' => '0751 555666'])
        ->assertSessionHasNoErrors();

    $log = Activity::query()->where('description', 'update_branch')->sole();
    expect($log->properties->all())->toEqual([
        'branch_id' => $this->branchB->id,
        'before' => ['name' => 'Cabang Beta', 'address' => 'Jl. Beta 2', 'timezone' => 'Asia/Jakarta', 'is_active' => true],
        'after' => ['name' => 'Beta Baru', 'address' => 'Jl. Beta 2', 'timezone' => 'Asia/Jakarta', 'is_active' => true],
        'contact_phone_changed' => true,
    ])->and(json_encode($log->properties))->not->toContain('200200')->and(json_encode($log->properties))->not->toContain('555666');
});

it('D-612: perubahan hanya nomor tetap menulis audit dengan penanda tanpa nilai; mengosongkan juga dicatat', function () {
    $this->actingAs($this->adminA)->patch('/admin/branches/'.$this->branchA->id, ['contact_phone' => '0751 111222'])
        ->assertSessionHasNoErrors();
    $log = Activity::query()->where('description', 'update_branch')->sole();
    $same = ['name' => 'Cabang Alpha', 'address' => 'Jl. Alpha 1', 'timezone' => 'Asia/Jakarta', 'is_active' => true];
    expect($log->causer_id)->toBe($this->adminA->id)
        ->and($log->properties->all())->toEqual([
            'branch_id' => $this->branchA->id, 'before' => $same, 'after' => $same, 'contact_phone_changed' => true,
        ])->and(json_encode($log->properties))->not->toContain('111222');

    Activity::query()->delete();
    $this->patch('/admin/branches/'.$this->branchA->id, ['contact_phone' => ''])->assertSessionHasNoErrors();
    expect(Activity::query()->sole()->properties->get('contact_phone_changed'))->toBeTrue();
});

it('D-612: nomor sama tidak menulis audit maupun mengubah updated_at', function () {
    $before = $this->branchB->refresh()->getRawOriginal();
    $this->travel(2)->minutes();
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchB->id, ['contact_phone' => ' 0751 200200 '])
        ->assertSessionHasNoErrors();

    expect($this->branchB->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-612: pesan galat validasi sesi tidak memuat nomor yang diketik', function () {
    $this->actingAs($this->superadmin)->patch('/admin/branches/'.$this->branchB->id, ['contact_phone' => '0751 ZZZZ 9999'])
        ->assertSessionHasErrors('contact_phone');

    expect(session('errors')->get('contact_phone'))->each->not->toContain('ZZZZ');
});
