<?php

use App\Actions\Consents\AcceptConsent;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\ConsentText;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 10:00:00', 'UTC'));
    ConsentText::factory()->create(['version' => 1, 'is_active' => false]);
    $this->consentText = ConsentText::factory()->create(['version' => 2, 'is_active' => true]);
    ConsentText::factory()->create(['version' => 3, 'is_active' => false]);
    $this->registrationInput = [
        'name' => 'Pasien Fiktif',
        'phone' => '0812 3456-7890',
        'password' => 'SandiFiktif!927',
        'password_confirmation' => 'SandiFiktif!927',
        'consent_accepted' => true,
    ];
});

it('TC-06: menampilkan halaman registrasi Fortify', function () {
    $this->get(route('register'))->assertOk();
});

it('TC-06, AUTH-01, AUTH-04, AUTH-17: membuat akun pasien dan profil self dengan No. RM tanpa data tambahan atau OTP', function () {
    Http::fake();
    Notification::fake();

    $response = $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::41'])
        ->post(route('register.store'), $this->registrationInput);

    $response->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseCount('users', 1);
    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Pasien Fiktif')
        ->and($user->phone)->toBe('6281234567890')
        ->and($user->account_status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->getRoleNames()->all())->toBe(['patient']);
    expect($user->last_login_at)->toBeNull();
    expect(Activity::query()->where('log_name', 'auth')->count())->toBe(0);
    $this->assertDatabaseCount('patients', 1);
    $this->assertDatabaseHas('patients', [
        'account_user_id' => $user->id,
        'name' => 'Pasien Fiktif',
        'phone' => '6281234567890',
        'relationship_to_account' => FamilyRelationship::Self->value,
        'medical_record_number' => 'RM-2026-00001',
        'nik' => null,
        'birth_date' => null,
        'gender' => null,
        'address' => null,
        'created_by_user_id' => null,
    ]);
    $this->assertDatabaseCount('consents', 1);
    $this->assertDatabaseHas('consents', [
        'user_id' => $user->id,
        'consent_text_id' => $this->consentText->id,
        'accepted_at' => '2026-11-07 10:00:00',
        'ip_address' => '2001:db8::41',
    ]);
    Http::assertNothingSent();
    Notification::assertNothingSent();
});

it('TC-47, AUTH-15: menolak registrasi tanpa persetujuan yang diterima', function (mixed $accepted) {
    $input = [...$this->registrationInput, 'consent_accepted' => $accepted];
    if ($accepted === null) {
        unset($input['consent_accepted']);
    }

    $this->post(route('register.store'), $input)
        ->assertSessionHasErrors(['consent_accepted' => 'Persetujuan penyimpanan dan pemrosesan data wajib disetujui.']);

    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('consents', 0);
    $this->assertDatabaseCount('number_sequences', 0);
})->with(['tidak dikirim' => [null], 'tidak dicentang' => [false], 'nilai nol' => ['0']]);

it('TC-07, AUTH-03: menolak variasi nomor yang sama termasuk milik akun nonaktif', function (string $phone, AccountStatus $status) {
    $owner = User::factory()->create(['phone' => '6281234567890', 'account_status' => $status]);
    $original = $owner->refresh()->getAttributes();

    $this->post(route('register.store'), [...$this->registrationInput, 'phone' => $phone])
        ->assertSessionHasErrors(['phone' => 'Nomor HP sudah dipakai.']);

    $this->assertGuest();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('consents', 0);
    expect($owner->refresh()->getAttributes())->toBe($original);
})->with(['0812 3456-7890', '+62 (812) 3456 7890', '81234567890', '6281234567890'])
    ->with([AccountStatus::Active, AccountStatus::Inactive]);

it('AUTH-01, D-49, D-58: menolak field registrasi tidak valid dengan pesan bahasa Indonesia', function (string $field, mixed $value, string $message) {
    $errorField = $field === 'password_confirmation' ? 'password' : $field;
    $this->post(route('register.store'), [...$this->registrationInput, $field => $value])
        ->assertSessionHasErrors([$errorField => $message]);

    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('consents', 0);
})->with([
    'nama kosong' => ['name', '', 'Nama lengkap wajib diisi.'],
    'nama bukan teks' => ['name', ['Pasien'], 'Nama lengkap harus berupa teks.'],
    'nama terlalu panjang' => ['name', str_repeat('A', 151), 'Nama lengkap tidak boleh lebih dari 150 karakter.'],
    'nomor kosong' => ['phone', '', 'Nomor HP wajib diisi.'],
    'nomor bukan teks' => ['phone', ['081234567890'], 'Nomor HP harus berupa teks.'],
    'nomor tidak valid' => ['phone', 'nomor', 'Nomor HP tidak valid. Contoh: 0812 3456 7890.'],
    'password kosong' => ['password', '', 'Password wajib diisi.'],
    'password pendek' => ['password', 'Sandi!2', 'Password minimal 8 karakter.'],
    'konfirmasi berbeda' => ['password_confirmation', 'Berbeda!29', 'Konfirmasi password tidak sama.'],
    'konfirmasi kosong' => ['password_confirmation', '', 'Konfirmasi password tidak sama.'],
]);

it('AUTH-01, D-58: menerima batas nama 150 karakter dan password 8 karakter', function () {
    $this->post(route('register.store'), [
        ...$this->registrationInput,
        'name' => str_repeat('A', 150),
        'password' => 'Sandi!29',
        'password_confirmation' => 'Sandi!29',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

    expect(User::query()->sole()->name)->toBe(str_repeat('A', 150));
    $this->assertDatabaseCount('patients', 1);
});

it('D-58, AUTH-15: menolak tanpa membuat akun ketika tidak ada teks persetujuan aktif', function () {
    $this->consentText->update(['is_active' => false]);

    $this->post(route('register.store'), $this->registrationInput)->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('consents', 0);
    $this->assertDatabaseCount('number_sequences', 0);
});

it('D-58, code style B4: membatalkan akun role pasien dan reservasi No. RM bila penyimpanan persetujuan gagal', function () {
    $this->mock(AcceptConsent::class, function (MockInterface $mock) {
        $mock->shouldReceive('handle')->once()->andThrow(new RuntimeException('Penyimpanan persetujuan gagal.'));
    });
    $this->withoutExceptionHandling();

    expect(fn () => $this->post(route('register.store'), $this->registrationInput))
        ->toThrow(RuntimeException::class, 'Penyimpanan persetujuan gagal.');

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('model_has_roles', 0);
    $this->assertDatabaseCount('consents', 0);
    $this->assertDatabaseCount('number_sequences', 0);
});

it('D-58, AUTH-15: penerimaan ulang versi yang sama mempertahankan bukti waktu dan IP awal', function () {
    $user = User::factory()->create();
    $consent = app(AcceptConsent::class)->handle($user, $this->consentText, '192.0.2.41');
    $this->travelTo(CarbonImmutable::parse('2026-11-08 10:00:00', 'UTC'));

    $repeated = app(AcceptConsent::class)->handle($user, $this->consentText, '192.0.2.42');

    expect($repeated->id)->toBe($consent->id);
    $this->assertDatabaseCount('consents', 1);
    $this->assertDatabaseHas('consents', [
        'user_id' => $user->id,
        'consent_text_id' => $this->consentText->id,
        'accepted_at' => '2026-11-07 10:00:00',
        'ip_address' => '192.0.2.41',
    ]);
});

it('D-58, 08-testing §2.3: factory pemilik akun membuat role patient dan profil self dengan No. RM sendiri', function () {
    $owners = User::factory()->count(2)->patientWithSelfProfile()->create();

    foreach ($owners as $owner) {
        expect($owner->getRoleNames()->all())->toBe(['patient']);
        $this->assertDatabaseHas('patients', [
            'account_user_id' => $owner->id,
            'name' => $owner->name,
            'phone' => $owner->phone,
            'relationship_to_account' => FamilyRelationship::Self->value,
            'created_by_user_id' => null,
        ]);
    }
    expect(Patient::query()->orderBy('id')->pluck('medical_record_number')->all())
        ->toBe(['RM-2026-00001', 'RM-2026-00002']);
    $this->assertDatabaseCount('consents', 0);
});
