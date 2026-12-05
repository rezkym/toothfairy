<?php

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Http\Resources\AuditLogResource;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| MT-T10.7-01 (jalur M11, D-248; D-237 butir 2, DL-20, AUTH-14, D-218, D-220): Superadmin mengganti nomor HP akun NONAKTIF.
| Pelaku × target (D-220 butir 1 + hanya role superadmin), nomor baru (normalisasi seperti pendaftaran, unik global, alasan
| wajib), satu transaksi (`users.phone` + profil pasien Self), audit `auth`/`change_phone`, nomor lama bebas, flag `can_change_phone`.
*/
const UPC_PHONE = '6281300001111';
const UPC_BODY = ['phone' => '0813 0000 2222', 'reason' => 'Pasien kehilangan nomor lama dan meminta nomor baru'];

function upcUser(array $roles = [], array $permissions = [], ?AccountStatus $status = null): User
{
    $user = User::factory()->withCurrentConsent()->create(['account_status' => $status ?? AccountStatus::Active]);
    $user->assignRole($roles);
    $user->givePermissionTo($permissions);

    return $user;
}

function upcActor(string $key): User
{
    return match ($key) {
        'primary' => User::factory()->withCurrentConsent()->primarySuperadmin()->create(),
        'other' => upcUser(['superadmin']),
        'admin-cabang' => User::factory()->adminOf(Branch::factory()->create())->withCurrentConsent()->create(),
        'admin-users-manage' => upcUser(['admin'], ['users.manage']),
        'holder-doctor' => upcUser(['doctor'], ['users.manage']),
        'holder-patient' => upcUser(['patient'], ['users.manage']),
        'doctor' => upcUser(['doctor']),
    };
}

/** Target nonaktif bernomor UPC_PHONE; pasien memiliki profil Self. */
function upcTarget(string $key = 'patient'): User
{
    $target = match ($key) {
        'patient' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['phone' => UPC_PHONE, 'account_status' => AccountStatus::Inactive]),
        'superadmin' => upcUser(['superadmin'], [], AccountStatus::Inactive),
        'primary' => User::factory()->withCurrentConsent()->primarySuperadmin()->create(['account_status' => AccountStatus::Inactive]),
        default => upcUser([$key], [], AccountStatus::Inactive),
    };
    if ($key !== 'patient') {
        $target->update(['phone' => '62813'.random_int(10000000, 99999999)]);
    }

    return $target;
}

function upcPatch(object $test, User $actor, User $target, array $body = UPC_BODY)
{
    return $test->actingAs($actor)->patchJson(route('admin.users.phone.update', $target), $body);
}

it('D-237 butir 2: route PATCH admin/users/{user}/phone bernama admin.users.phone.update', function () {
    expect(route('admin.users.phone.update', 5, false))->toBe('/admin/users/5/phone');
});

it('D-220 butir 1, D-237: hanya Superadmin yang boleh — utama dan lain berhasil pada target nonaktif non-utama', function (string $actorKey, string $targetKey) {
    $target = upcTarget($targetKey);

    upcPatch($this, upcActor($actorKey), $target)->assertRedirect();

    expect($target->refresh()->phone)->toBe('6281300002222');
})->with([
    'utama → pasien' => ['primary', 'patient'], 'lain → pasien' => ['other', 'patient'],
    'utama → dokter' => ['primary', 'doctor'], 'lain → asisten' => ['other', 'assistant'], 'lain → admin' => ['other', 'admin'],
    'utama → superadmin lain' => ['primary', 'superadmin'], 'lain → superadmin lain' => ['other', 'superadmin'],
]);

it('D-220, D-244: pelaku non-Superadmin ditolak 403 tanpa perubahan atau audit (Admin cabang, Admin + users.manage, pemegang users.manage non-Admin, dokter, pasien)', function (string $actorKey) {
    $target = upcTarget();

    upcPatch($this, upcActor($actorKey), $target)->assertForbidden();

    expect($target->refresh()->phone)->toBe(UPC_PHONE);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['admin-cabang', 'admin-users-manage', 'holder-doctor', 'holder-patient', 'doctor']);

it('AUTH-14, D-237 butir 2 [dipindah dari Browser, D-402]: nomor tidak sah ditolak dengan kalimat UX persis di field phone', function () {
    $target = upcTarget();

    upcPatch($this, upcActor('primary'), $target, ['phone' => '12345', 'reason' => 'Uji'])->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.');
});

it('D-220 butir 1: Superadmin utama tidak bisa disentuh siapa pun, akun sendiri ditolak, dan target aktif ditolak', function () {
    $other = upcActor('other');
    upcPatch($this, $other, upcTarget('primary'))->assertForbidden();

    $self = upcUser(['superadmin'], [], AccountStatus::Inactive);
    upcPatch($this, upcActor('primary'), $self)->assertRedirect();
    $this->actingAs($self)->patchJson(route('admin.users.phone.update', $self), UPC_BODY)->assertForbidden();

    $active = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['phone' => '6281300008888']);
    upcPatch($this, upcActor('primary'), $active)->assertForbidden();
    expect($active->refresh()->phone)->toBe('6281300008888');
});

it('D-237 butir 2: Superadmin tanpa izin users.manage (dicabut) ditolak 403 (tanpa bypass role)', function () {
    $actor = upcActor('other');
    Role::findByName('superadmin')->revokePermissionTo('users.manage');

    upcPatch($this, $actor, upcTarget())->assertForbidden();
});

it('AUTH-14, DL-20: nomor baru dinormalisasi seperti pendaftaran dan wajib sah', function (string $input, string $expected) {
    $target = upcTarget();

    upcPatch($this, upcActor('primary'), $target, ['phone' => $input, 'reason' => 'Alasan uji'])->assertRedirect();

    expect($target->refresh()->phone)->toBe($expected);
})->with(['lokal' => ['0813 0000 3333', '6281300003333'], 'plus 62' => ['+62 813-0000-4444', '6281300004444'], 'tanpa nol' => ['81300005555', '6281300005555']]);

it('AUTH-14: nomor tidak sah, sama dengan nomor sekarang, atau sudah dipakai akun lain (unik global) ditolak 422 tanpa perubahan', function (string $case) {
    $target = upcTarget();
    $taken = User::factory()->create(['phone' => '6281300009999']);
    $phone = match ($case) {
        'tidak sah' => '12345', 'sama' => UPC_PHONE, 'sama bentuk lokal D-282' => '0813 0000 1111', 'dipakai' => $taken->phone,
    };

    upcPatch($this, upcActor('primary'), $target, ['phone' => $phone, 'reason' => 'Alasan uji'])->assertUnprocessable()->assertJsonValidationErrors('phone');

    expect($target->refresh()->phone)->toBe(UPC_PHONE);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tidak sah', 'sama', 'sama bentuk lokal D-282', 'dipakai']);

it('D-237 butir 2: alasan wajib (kosong, hilang, lebih dari 255 karakter) → 422 tanpa perubahan', function (array $body) {
    $target = upcTarget();

    upcPatch($this, upcActor('primary'), $target, $body)->assertUnprocessable()->assertJsonValidationErrors('reason');

    expect($target->refresh()->phone)->toBe(UPC_PHONE);
})->with([[['phone' => '081300007777']], [['phone' => '081300007777', 'reason' => '']], [['phone' => '081300007777', 'reason' => str_repeat('a', 256)]]]);

it('D-237 butir 2: satu transaksi — users.phone dan profil pasien Self ikut berubah; anggota keluarga lain dan nomor lain tidak', function () {
    $target = upcTarget();
    $family = Patient::factory()->create(['account_user_id' => $target->id, 'relationship_to_account' => FamilyRelationship::Child, 'phone' => null]);

    upcPatch($this, upcActor('primary'), $target)->assertRedirect();

    expect($target->refresh()->phone)->toBe('6281300002222')
        ->and(Patient::query()->where('account_user_id', $target->id)->where('relationship_to_account', FamilyRelationship::Self)->sole()->phone)->toBe('6281300002222')
        ->and($family->refresh()->phone)->toBeNull();
});

it('D-218, D-237 butir 2: audit log auth/change_phone — pelaku Superadmin, subjek akun, alasan tersimpan, nomor tidak pernah dicatat', function () {
    $actor = upcActor('primary');
    $target = upcTarget();

    upcPatch($this, $actor, $target)->assertRedirect();

    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('auth')->and($log->description)->toBe('change_phone')
        ->and($log->causer_id)->toBe($actor->id)->and($log->subject_id)->toBe($target->id)
        ->and($log->properties->all())->toEqual(['user_id' => $target->id, 'result' => 'success', 'method' => 'admin_change', 'reason' => UPC_BODY['reason']]);
    expect(json_encode($log->properties))->not->toContain('6281300')->not->toContain('0813');

    $detail = (new AuditLogResource($log))->resolve(request())['detail'];
    expect($detail['info']['reason'])->toBe(UPC_BODY['reason'])->and($detail['info']['method'])->toBe('admin_change');
});

it('DL-20: nomor lama langsung bebas dipakai akun lain (mendaftar) setelah diganti', function () {
    $target = upcTarget();

    upcPatch($this, upcActor('primary'), $target)->assertRedirect();

    expect(Validator::make(['phone' => UPC_PHONE], ['phone' => ['unique:users,phone']])->passes())->toBeTrue()
        ->and(User::factory()->create(['phone' => UPC_PHONE])->phone)->toBe(UPC_PHONE);
});

it('D-237 butir 2: ganti nomor tidak mengaktifkan akun, tidak memberi sesi, dan tidak menyentuh data lain', function () {
    $target = upcTarget();
    $before = $target->refresh()->only(['name', 'account_status', 'must_change_password']);

    upcPatch($this, upcActor('primary'), $target)->assertRedirect();

    expect($target->refresh()->only(['name', 'account_status', 'must_change_password']))->toBe($before)
        ->and($target->account_status)->toBe(AccountStatus::Inactive);
});

it('D-220, D-237, D-289: flag can_change_phone di props admin/users mengikuti Policy (hanya Superadmin, target nonaktif non-utama, bukan akun sendiri)', function () {
    $actor = upcActor('other');
    $inactive = upcTarget();
    $active = User::factory()->create(['name' => 'Aktif Biasa']);
    $primary = upcTarget('primary');
    $this->withoutVite();

    $flag = fn (User $viewer, User $subject) => collect($this->actingAs($viewer)->get('/admin/users?q='.urlencode($subject->name))->assertOk()
        ->viewData('page')['props']['users']['data'])->firstWhere('id', $subject->id)['can_change_phone'] ?? null;

    expect($flag($actor, $inactive))->toBeTrue()->and($flag($actor, $active))->toBeFalse()->and($flag($actor, $primary))->toBeFalse()
        ->and(Gate::forUser(upcActor('admin-users-manage'))->allows('changePhone', $inactive))->toBeFalse();
});
