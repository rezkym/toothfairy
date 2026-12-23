<?php

use App\Actions\Auth\ChangePhone;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Consent;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

it('AUTH-14, D-68: tamu tidak dapat membuka atau mengubah nomor HP', function () {
    $this->get('/settings/phone')->assertRedirect(route('login'));
    $this->patch('/settings/phone', ['phone' => '081234567890'])->assertRedirect(route('login'));
});

it('AUTH-14, D-68: GET dan PATCH tanpa konfirmasi atau dengan konfirmasi basi diarahkan ke kit', function (string $method, bool $expired) {
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $this->actingAs($user);
    if ($expired) {
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp - config('auth.password_timeout') - 1]);
    }
    $this->{$method}('/settings/phone', ['phone' => '081234567890'])
        ->assertRedirect(route('password.confirm'));
    expect($user->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['GET belum konfirmasi' => ['get', false], 'PATCH belum konfirmasi' => ['patch', false],
    'GET basi' => ['get', true], 'PATCH basi' => ['patch', true]]);

it('AUTH-14, D-68: JSON tanpa konfirmasi memakai penolakan 423 bawaan kit', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->patchJson('/settings/phone', ['phone' => '081234567890'])->assertStatus(423);
    expect($user->refresh()->phone)->not->toBe('6281234567890');
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-14, D-68: halaman phone memberi nomor akun sesi tanpa kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get('/settings/phone')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/phone')->where('auth.user.phone', $user->phone)
        ->missing('auth.user.email')->missing('auth.user.password')->missing('auth.user.remember_token'));
    expect(route('phone.edit'))->toBe(url('/settings/phone'))
        ->and(route('phone.update'))->toBe(url('/settings/phone'));
});

it('AUTH-14, D-68: konfirmasi kit yang salah tetap menolak perubahan nomor', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $previousPhone = $user->phone;
    $this->actingAs($user)->get('/settings/phone')->assertRedirect(route('password.confirm'));
    $this->from(route('password.confirm'))->post(route('password.confirm.store'), ['password' => 'salah'])
        ->assertSessionHasErrors('password');
    $this->patch('/settings/phone', ['phone' => '081234567890'])->assertRedirect(route('password.confirm'));
    expect($user->refresh()->phone)->toBe($previousPhone);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-14, D-68: konfirmasi kit yang benar kembali ke form dan membuka perubahan nomor', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->get('/settings/phone')->assertRedirect(route('password.confirm'));
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors()
        ->assertRedirect(url('/settings/phone'));
    $this->patch('/settings/phone', ['phone' => '081234567890'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->phone)->toBe('6281234567890');
});

it('AUTH-14, D-68: nomor baru dinormalisasi dan disimpan dengan flash bahasa Indonesia', function (string $phone) {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->from('/settings/phone')->patch('/settings/phone', ['phone' => $phone])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->phone)->toBe('6281234567890');
    $this->assertAuthenticatedAs($user);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.phone', '6281234567890')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Nomor HP Anda berhasil diubah.',
        ]));
})->with([
    'lokal' => '0812 3456 7890',
    'internasional' => '+62 (812) 3456-7890',
    'D-282 +62 dengan tanda hubung' => '+62 812-3456-7890',
    'D-282 sudah 62' => '6281234567890',
    'D-282 tanpa awalan' => '81234567890',
]);

it('AUTH-14, D-68: nomor akun lain termasuk nonaktif ditolak setelah normalisasi', function (string $phone, AccountStatus $status) {
    $user = User::factory()->withCurrentConsent()->create();
    User::factory()->create(['phone' => '6281234567890', 'account_status' => $status]);
    $before = $user->refresh()->getRawOriginal();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->from('/settings/phone')->patch('/settings/phone', ['phone' => $phone])
        ->assertRedirect(url('/settings/phone'))->assertSessionHasErrors(['phone' => 'Nomor HP sudah dipakai.']);
    expect($user->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['lokal aktif' => ['0812 3456 7890', AccountStatus::Active],
    'tanpa awalan nonaktif' => ['81234567890', AccountStatus::Inactive]]);

it('AUTH-14, D-49, D-68: input tidak valid ditolak tanpa perubahan akun pasien atau audit', function (mixed $phone, string $message) {
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->get()->toArray();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->patchJson('/settings/phone', ['phone' => $phone])->assertUnprocessable()
        ->assertJsonValidationErrors(['phone' => $message]);
    expect($user->refresh()->getRawOriginal())->toBe($before)
        ->and(Patient::query()->get()->toArray())->toBe($patientsBefore);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['kosong' => ['', 'Nomor HP wajib diisi.'], 'null' => [null, 'Nomor HP wajib diisi.'],
    'array' => [[], 'Nomor HP wajib diisi.'], 'bukan string' => [1234567890, 'Nomor HP harus berupa teks.'],
    'format salah' => ['abc', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'],
    'terlalu panjang' => ['08123456789012345', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.']]);

it('D-68: hanya nomor akun sesi dan pasien self berubah anggota keluarga akun lain dan persetujuan tetap', function () {
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $other = User::factory()->patientWithSelfProfile()->create();
    $self = Patient::query()->where('account_user_id', $user->id)->sole();
    $family = Patient::factory()->create(['account_user_id' => $user->id, 'relationship_to_account' => FamilyRelationship::Child]);
    $offline = Patient::factory()->create();
    $before = $user->refresh()->getRawOriginal();
    $selfBefore = $self->getRawOriginal();
    $otherBefore = $other->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->whereKeyNot($self->id)->orderBy('id')->get()->toArray();
    $consentsBefore = Consent::query()->get()->toArray();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->patch('/settings/phone', ['phone' => '0812 3456 7890', 'name' => 'Sisipan', 'password' => 'Sisipan!927',
            'id' => $other->id, 'account_user_id' => $other->id, 'patient_id' => $family->id,
            'must_change_password' => true, 'account_status' => 'inactive'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->phone)->toBe('6281234567890')->and($self->refresh()->phone)->toBe('6281234567890')
        ->and(collect($user->getRawOriginal())->except(['phone', 'updated_at'])->all())
        ->toBe(collect($before)->except(['phone', 'updated_at'])->all())
        ->and(collect($self->getRawOriginal())->except(['phone', 'updated_at'])->all())
        ->toBe(collect($selfBefore)->except(['phone', 'updated_at'])->all())
        ->and($other->refresh()->getRawOriginal())->toBe($otherBefore)
        ->and(Patient::query()->whereKeyNot($self->id)->orderBy('id')->get()->toArray())->toBe($patientsBefore)
        ->and(Consent::query()->get()->toArray())->toBe($consentsBefore);
    $this->assertDatabaseHas('patients', ['id' => $offline->id, 'account_user_id' => null]);
});

it('D-68: nomor akun sendiri boleh dikirim ulang dan tetap diaudit tanpa nomor atau kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->patch('/settings/phone', ['phone' => '+62 812-3456-7890'])->assertSessionHasNoErrors();
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('change_phone')->and($activity->causer_id)->toBe($user->id)
        ->and($activity->causer_type)->toBe($user->getMorphClass())
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'settings_phone', 'result' => 'success', 'user_id' => $user->id,
        ])->and($activity->toJson())->not->toContain($user->phone)
        ->not->toContain($user->password)
        ->not->toContain('password');
    $this->assertDatabaseCount('patients', 0);
});

it('D-282: nomor sendiri dikirim dalam bentuk tampil 0812 3456 7890 diterima tanpa galat dan tetap tersimpan 62…', function () {
    $user = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->from('/settings/phone')->patch('/settings/phone', ['phone' => '0812 3456 7890'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->phone)->toBe('6281234567890');
});

it('AUTH-14, D-68: perubahan ke nomor baru diaudit tanpa nomor lama atau baru', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $previousPhone = $user->phone;
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->patch('/settings/phone', ['phone' => '081234567890'])->assertSessionHasNoErrors();
    $activity = Activity::query()->where('log_name', 'auth')->sole();
    expect($activity->description)->toBe('change_phone')->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties->sortKeys()->all())->toBe([
            'method' => 'settings_phone', 'result' => 'success', 'user_id' => $user->id,
        ])->and($activity->toJson())->not->toContain($previousPhone)
        ->not->toContain('6281234567890')
        ->not->toContain($user->password)
        ->not->toContain('password');
});

it('D-68: kegagalan audit membatalkan perubahan nomor akun dan pasien self', function () {
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->get()->toArray();
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): never {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(ChangePhone::class)->handle($user, '6281234567890'))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }
    expect($user->refresh()->getRawOriginal())->toBe($before)
        ->and(Patient::query()->get()->toArray())->toBe($patientsBefore);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-14, D-68: login berikutnya menerima nomor baru dan menolak nomor lama', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $previousPhone = $user->phone;
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->patch('/settings/phone', ['phone' => '081234567890'])->assertSessionHasNoErrors();
    $this->post(route('logout'))->assertRedirect();
    $this->post(route('login.store'), ['phone' => $previousPhone, 'password' => 'password'])->assertSessionHasErrors('credentials');
    $this->assertGuest();
    $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user->refresh());
});
