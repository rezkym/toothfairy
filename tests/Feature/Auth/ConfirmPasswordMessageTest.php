<?php

use App\Models\User;

/**
 * AUTH-14, D-69: galat konfirmasi password kit memakai terjemahan Indonesia yang sama dengan
 * `validation.current_password` ("Password salah.", lang/id/validation.php).
 */
it('AUTH-14, D-69: password salah di konfirmasi kit mengembalikan galat berbahasa Indonesia', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => 'bukan-password-saya'])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors(['password' => 'Password salah.']);
});

it('AUTH-14, D-69: password salah di konfirmasi kit via JSON 422 berbahasa Indonesia', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $this->actingAs($user)->postJson(route('password.confirm.store'), ['password' => 'bukan-password-saya'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password' => 'Password salah.']);
});
