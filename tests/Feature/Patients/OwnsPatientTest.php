<?php

use App\Models\Patient;
use App\Models\User;

it('D-29, AUTH-16: ownsPatient hanya menerima pasien dengan account_user_id yang sama', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);

    expect($owner->ownsPatient($patient))->toBeTrue()
        ->and($other->ownsPatient($patient))->toBeFalse()
        ->and($owner->ownsPatient(Patient::factory()->create()))->toBeFalse();
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): ownsPatient mengikuti perpindahan akun tanpa menyimpan izin lama', function () {
    $owner = User::factory()->create();
    $newOwner = User::factory()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);

    expect($owner->ownsPatient($patient))->toBeTrue();
    $patient->update(['account_user_id' => $newOwner->id]);

    expect($owner->ownsPatient($patient))->toBeFalse()
        ->and($newOwner->ownsPatient($patient))->toBeTrue();
});

it('D-29, 04-security-privacy.md §Otorisasi berlapis: ownsPatient membandingkan ID secara ketat', function () {
    $owner = User::factory()->create();
    $patient = new Patient(['account_user_id' => (string) $owner->id]);

    expect($owner->ownsPatient($patient))->toBeFalse();
});
