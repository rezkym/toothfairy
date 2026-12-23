<?php

use App\Actions\Patients\CreateTemporaryAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDate(2036, 11, 11)->setTime(10, 0));
    $this->staff = User::factory()->doctor()->create();
    $doctor = $this->staff->doctor()->sole();
    $practice = DoctorBranch::factory()->create(['doctor_id' => $doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $practice->branch_id]);
    $this->attributes = ['name' => 'Pasien Sementara Fiktif', 'phone' => '0812 4000 9876'];
});

it('AUTH-06, TC-08, D-127: membuat akun patient aktif dengan hash konstanta dan profil self bernomor RM', function () {
    Notification::fake();
    $user = app(CreateTemporaryAccount::class)->handle([
        ...$this->attributes, 'password' => 'PasswordSisipan', 'must_change_password' => false,
        'account_status' => 'inactive', 'account_user_id' => $this->staff->id,
        'created_by_user_id' => null, 'medical_record_number' => 'RM-2000-99999',
        'relationship_to_account' => 'child', 'nik' => '0012345678901234',
    ], $this->staff, $this->session);

    expect(TemporaryPassword::VALUE)->toBe('12345678')
        ->and($user)->toBeInstanceOf(User::class)
        ->and($user->phone)->toBe('6281240009876')->and($user->name)->toBe($this->attributes['name'])
        ->and($user->must_change_password)->toBeTrue()->and($user->account_status)->toBe(AccountStatus::Active)
        ->and($user->password)->not->toBe(TemporaryPassword::VALUE)
        ->and(Hash::check(TemporaryPassword::VALUE, $user->password))->toBeTrue()
        ->and($user->getRoleNames()->all())->toBe(['patient'])->and($user->last_login_at)->toBeNull();
    $patient = Patient::query()->where('account_user_id', $user->id)->sole();
    expect($patient->name)->toBe($user->name)->and($patient->phone)->toBe($user->phone)
        ->and($patient->relationship_to_account)->toBe(FamilyRelationship::Self)
        ->and($patient->created_by_user_id)->toBe($this->staff->id)->and($patient->nik)->toBeNull()
        ->and($patient->medical_record_number)->toBe('RM-2036-00001');
    expect(Consent::query()->where('user_id', $user->id)->exists())->toBeFalse();
    $this->assertGuest();
    Notification::assertNothingSent();
});

it('TC-08, 04-security-privacy.md §Audit, D-127: mencatat pelaku auth dan pemberian role tanpa rahasia di audit serialisasi atau log', function () {
    Log::spy();
    $user = app(CreateTemporaryAccount::class)->handle($this->attributes, $this->staff, $this->session);
    $auth = Activity::query()->where('log_name', 'auth')->sole();
    expect($auth->description)->toBe('create_temporary_account')
        ->and($auth->causer_id)->toBe($this->staff->id)->and($auth->causer_type)->toBe(User::class)
        ->and($auth->subject_id)->toBe($user->id)->and($auth->subject_type)->toBe(User::class)
        ->and($auth->properties->all())->toEqual(['user_id' => $user->id, 'result' => 'success', 'method' => 'staff_patient']);
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect($access->description)->toBe('assign_role')->and($access->causer_id)->toBe($this->staff->id)
        ->and($access->subject_id)->toBe($user->id)->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->staff->id, 'receiver_user_id' => $user->id,
            'scope' => ['account_user_id' => $user->id], 'before' => ['roles' => []], 'after' => ['roles' => ['patient']],
        ]);
    expect(Activity::query()->count())->toBe(2);
    foreach ([TemporaryPassword::VALUE, $user->password, 'PasswordSisipan'] as $secret) {
        expect($user->toJson())->not->toContain($secret);
        expect(Activity::query()->get()->toJson())->not->toContain($secret);
    }
    expect(Activity::query()->get()->toJson())->not->toContain($user->phone)
        ->not->toContain($user->name);
    expect($user->toArray())->not->toHaveKeys(['password', 'remember_token']);
    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $method) {
        Log::shouldNotHaveReceived($method);
    }
});

it('TC-08, D-62/64/127: akun nyata login lalu terkunci password dan persetujuan tanpa membocorkan password di respons', function () {
    ConsentText::factory()->create(['is_active' => true]);
    $user = app(CreateTemporaryAccount::class)->handle($this->attributes, $this->staff, $this->session);
    $this->post(route('login.store'), ['phone' => $user->phone, 'password' => TemporaryPassword::VALUE])->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('patient.family-members.index'))->assertRedirect(route('temporary-password.edit'));
    $this->get(route('temporary-password.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/change-temporary-password')->missing('auth.user.password')->missing('auth.user.remember_token'))
        ->assertDontSee(TemporaryPassword::VALUE)->assertDontSee($user->password);
    $this->post(route('temporary-password.update'), ['password' => 'PasswordBaruAman9', 'password_confirmation' => 'PasswordBaruAman9'])
        ->assertSessionHasNoErrors();
    $this->get(route('patient.family-members.index'))->assertRedirect(route('consent.edit'));
    expect($user->fresh()->must_change_password)->toBeFalse();
    expect(Activity::query()->where('description', 'login')->sole()->causer_id)->toBe($user->id);
    expect(Activity::query()->where('description', 'change_password')->sole()->causer_id)->toBe($user->id);
});

it('AUTH-06, D-127: menolak nama atau HP tidak valid sebelum menulis akun profil nomor dan audit', function (string $field, mixed $value) {
    $count = User::query()->count();
    try {
        app(CreateTemporaryAccount::class)->handle([...$this->attributes, $field => $value], $this->staff, $this->session);
        $this->fail('Input tidak valid harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
    $this->assertDatabaseCount('users', $count);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('number_sequences', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'nama kosong' => ['name', ''], 'nama spasi' => ['name', '  '], 'nama null' => ['name', null],
    'nama bukan teks' => ['name', []], 'nama panjang' => ['name', str_repeat('a', 151)],
    'HP kosong' => ['phone', ''], 'HP null' => ['phone', null], 'HP bukan teks' => ['phone', []], 'HP invalid' => ['phone', 'abc'],
]);

it('AUTH-09, D-127: bentrok HP ternormalisasi termasuk akun nonaktif tidak mengubah akun atau password lama', function (bool $isActive) {
    $owner = User::factory()->patientWithSelfProfile()->create([
        'phone' => '6281240009876', 'account_status' => $isActive ? AccountStatus::Active : AccountStatus::Inactive,
    ]);
    $before = $owner->refresh()->getRawOriginal();
    $patientCount = Patient::query()->count();
    try {
        app(CreateTemporaryAccount::class)->handle($this->attributes, $this->staff, $this->session);
        $this->fail('HP ganda harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['phone' => ['Nomor HP sudah dipakai.']]);
    }
    expect($owner->fresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('patients', $patientCount);
    $this->assertDatabaseCount('activity_log', 0);
})->with([true, false]);

it('AUTH-06, D-127: bentrok unique DB sesudah validasi juga menjadi galat HP tanpa SQL atau rahasia', function () {
    $event = 'eloquent.creating: '.User::class;
    Event::listen($event, function (User $user): void {
        DB::table('users')->insert([
            'name' => 'Pemilik Berbarengan', 'phone' => $user->phone, 'password' => Hash::make('PasswordLain9'),
            'must_change_password' => false, 'account_status' => 'active',
        ]);
    });
    try {
        app(CreateTemporaryAccount::class)->handle($this->attributes, $this->staff, $this->session);
        $this->fail('Bentrok DB harus menjadi galat validasi.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['phone' => ['Nomor HP sudah dipakai.']]);
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-08, 03-data-model.md §5, D-127: kegagalan pasien atau salah satu audit membatalkan akun role profil dan nomor', function (string $failure) {
    $count = User::query()->count();
    $roles = DB::table('model_has_roles')->count();
    $event = $failure === 'pasien' ? 'eloquent.created: '.Patient::class : 'eloquent.created: '.Activity::class;
    Event::listen($event, function ($model) use ($failure): void {
        if ($failure === 'pasien' || $model->log_name === $failure) {
            throw new RuntimeException('Penyimpanan gagal.');
        }
    });
    try {
        expect(fn () => app(CreateTemporaryAccount::class)->handle($this->attributes, $this->staff, $this->session))
            ->toThrow(RuntimeException::class, 'Penyimpanan gagal.');
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('users', $count);
    $this->assertDatabaseCount('patients', 0);
    $this->assertDatabaseCount('number_sequences', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect(DB::table('model_has_roles')->count())->toBe($roles);
})->with(['pasien', 'auth', 'access']);
