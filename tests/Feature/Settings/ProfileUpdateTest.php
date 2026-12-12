<?php

use App\Models\Consent;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('AUTH-05, D-66: profil mengirim nama dan HP tanpa email atau kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('settings/profile')
        ->where('auth.user.name', $user->name)->where('auth.user.phone', $user->phone)
        ->missing('auth.user.email')->missing('auth.user.password')->missing('auth.user.remember_token'));
});

it('AUTH-05, D-66: simpan nama saja lalu kirim toast bahasa Indonesia', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Profil Anda berhasil diperbarui.',
    ]));
});

it('AUTH-05, domains/01-auth-account/data.md §1: nama 150 karakter diterima', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $name = str_repeat('a', 150);
    $this->actingAs($user)->patch(route('profile.update'), ['name' => $name])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe($name);
});

it('AUTH-05, D-66, design/04-components/01-buttons-forms.md §5: nama 151 karakter ditolak dengan pesan galat bahasa Indonesia di kunci name', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => str_repeat('a', 151)])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['name' => 'Nama lengkap tidak boleh lebih dari 150 karakter.']);
});

it('AUTH-05, D-66: nama tidak valid ditolak tanpa perubahan data', function (mixed $name) {
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => $name])
        ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('name');
    expect($user->refresh()->getRawOriginal())->toBe($before);
})->with(['kosong' => [''], 'null' => [null], 'bukan string' => [[]], '151 karakter' => [str_repeat('a', 151)]]);

it('AUTH-05, D-66: profil tidak mengubah HP kredensial pasien persetujuan atau akun lain', function () {
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $otherUser = User::factory()->create();
    Patient::factory()->create(['account_user_id' => $user->id]);
    $before = $user->refresh()->getRawOriginal();
    $otherBefore = $otherUser->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->orderBy('id')->get()->toArray();
    $consentsBefore = Consent::query()->orderBy('id')->get()->toArray();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Nama Pemilik Baru', 'phone' => $otherUser->phone, 'email' => 'ignored@example.test',
        'password' => 'SandiSisipan!927', 'account_status' => 'inactive', 'must_change_password' => true,
        'id' => $otherUser->id, 'account_user_id' => $otherUser->id,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe('Nama Pemilik Baru')
        ->and(collect($user->getRawOriginal())->except(['name', 'updated_at'])->all())
        ->toBe(collect($before)->except(['name', 'updated_at'])->all())
        ->and($otherUser->refresh()->getRawOriginal())->toBe($otherBefore)
        ->and(Patient::query()->orderBy('id')->get()->toArray())->toBe($patientsBefore)
        ->and(Consent::query()->orderBy('id')->get()->toArray())->toBe($consentsBefore);
});

it('AUTH-05: tamu tidak dapat membaca atau mengubah profil', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->patch(route('profile.update'), ['name' => 'Nama Baru'])->assertRedirect(route('login'));
});
