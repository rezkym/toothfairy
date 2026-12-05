<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('AUTH-14, D-69: confirm password screen can be rendered', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this->actingAs($user)->get(route('password.confirm'));

    $response->assertOk();

    $response->assertInertia(fn (Assert $page) => $page
        ->component('auth/confirm-password'),
    );
});

test('AUTH-14: password confirmation requires authentication', function () {
    $response = $this->get(route('password.confirm'));

    $response->assertRedirect(route('login'));
});
