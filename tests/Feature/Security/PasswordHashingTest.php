<?php

use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;

beforeEach(function () {
    ConsentText::factory()->create(['is_active' => true]);
    $this->registrationInput = [
        'name' => 'Pasien Fiktif',
        'phone' => '0812 3456 7890',
        'password' => 'SandiFiktif!927',
        'password_confirmation' => 'SandiFiktif!927',
        'consent_accepted' => true,
    ];
});

it('TC-05, NFR-11: menyimpan password registrasi sebagai hash yang cocok tanpa teks asli', function () {
    $this->post(route('register.store'), $this->registrationInput)->assertSessionHasNoErrors();

    $user = User::query()->sole();
    expect($user->password)->not->toBe('SandiFiktif!927')
        ->and(Hash::check('SandiFiktif!927', $user->password))->toBeTrue();
    $this->assertDatabaseMissing('users', ['password' => 'SandiFiktif!927']);
});

it('TC-05, 04-security-privacy.md §Auth dan §Privasi: tidak mengirim password dalam respons atau mencatatnya di log saat registrasi', function () {
    $handler = new TestHandler;
    Log::getLogger()->pushHandler($handler);

    $response = $this->post(route('register.store'), $this->registrationInput);
    $response->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $response->assertDontSee('SandiFiktif!927', escape: false);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('SandiFiktif!927', escape: false);
    expect(User::query()->sole()->toArray())->not->toHaveKey('password')
        ->and(json_encode($handler->getRecords(), JSON_THROW_ON_ERROR))->not->toContain('SandiFiktif!927');
});

it('TC-05, 04-security-privacy.md §Auth dan §Privasi: tidak mengembalikan atau mencatat password ketika validasi registrasi gagal', function () {
    $handler = new TestHandler;
    Log::getLogger()->pushHandler($handler);

    $response = $this->postJson(route('register.store'), [...$this->registrationInput, 'consent_accepted' => false]);

    $response->assertUnprocessable()->assertJsonValidationErrors('consent_accepted');
    $response->assertDontSee('SandiFiktif!927', escape: false);
    expect(json_encode($handler->getRecords(), JSON_THROW_ON_ERROR))->not->toContain('SandiFiktif!927');
    $this->assertDatabaseCount('users', 0);
});
