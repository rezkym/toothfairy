<?php

use App\Models\User;

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});
