<?php

use App\Actions\Auth\IssueManualPasswordReset;
use App\Enums\AccountStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\ManualPasswordReset;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\ManualPasswordResetIssued;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Reset password manual (MT-T7.5-01). Harapan dari: domains/01-auth-account/spec.md §Pemulihan dengan kode reset dari klinik + AUTH-14, domains/01-auth-account/backend.md §3 (Reset manual 1-4) dan domains/09-notifications/backend.md §6.2,
| domains/01-auth-account/data.md §1, 04-security-privacy.md §Aksi sensitif akun, §Privasi (OTP), §Audit, domains/01-auth-account/tests.md §1 TC-34, keputusan D-24, D-36, D-37 dan D-204.
*/

const MR_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const MR_PHONE = '6281234567890';
const MR_CODE = 'K7M2QX9P';
const MR_NEW_PASSWORD = 'SandiBaru!927';
const MR_NEUTRAL = 'Kode tidak valid atau sudah tidak berlaku. Minta kode baru ke petugas klinik.';
const MR_ISSUE_BODY = ['verification_method' => 'Menunjukkan KTP asli di loket', 'reason' => 'Pasien lupa password dan WhatsApp tidak aktif'];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-13 10:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'drg. Rina']);
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->practice->branch_id]);
    $this->assistantUser = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create();
    $this->superadmin->assignRole('superadmin');
    $this->owner = User::factory()->withCurrentConsent()->create(['phone' => MR_PHONE]);
    $this->owner->assignRole('patient');
    $this->patient = mrPatientInScope($this->owner);
});

function mrPatientInScope(?User $owner): Patient
{
    $session = test()->session;
    $patient = Patient::factory()->create(['account_user_id' => $owner?->id, 'relationship_to_account' => $owner === null ? null : 'self']);
    Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id]);

    return $patient;
}

function mrIssueForPatient(User $actor, Patient $patient, array $body = MR_ISSUE_BODY): TestResponse
{
    return test()->actingAs($actor)->postJson(route('staff.patients.password-reset.store', $patient), $body);
}

function mrIssueForUser(User $actor, User $target, array $body = MR_ISSUE_BODY): TestResponse
{
    return test()->actingAs($actor)->postJson(route('admin.users.password-reset.store', $target), $body);
}

function mrActive(User $owner, string $code = MR_CODE, array $state = []): ManualPasswordReset
{
    return ManualPasswordReset::factory()->create(array_merge([
        'user_id' => $owner->id, 'code_hash' => hash('sha256', $code),
        'expires_at' => now()->addMinutes(15),
    ], $state));
}

function mrVerify(string $phone, string $code, string $ip = '10.0.0.1'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->from(route('password.manual-code'))
        ->post(route('password.manual-code.store'), ['phone' => $phone, 'code' => $code]);
}

function mrResetPost(?int $resetId, array $body = []): TestResponse
{
    return test()->withSession($resetId === null ? [] : ['password_reset' => ['manual_id' => $resetId]])
        ->from(route('password.new'))
        ->post(route('password.new.store'), $body + ['password' => MR_NEW_PASSWORD, 'password_confirmation' => MR_NEW_PASSWORD]);
}

function mrAssertNothingWritten(): void
{
    test()->assertDatabaseCount('manual_password_resets', 0);
    test()->assertDatabaseCount('activity_log', 0);
    test()->assertDatabaseCount('notifications', 0);
}

// ---------------------------------------------------------------- membuat kode: siapa boleh untuk siapa

it('AUTH-14, D-24, TC-34: dokter dalam scope membuat kode untuk akun pemilik pasien — respons JSON 201 sekali, no-store, baris tersimpan SHA-256', function () {
    $response = mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $code = $response->json('code');

    expect($response->json())->toEqual([
        'code' => $code, 'valid_minutes' => 15,
        'toast' => ['type' => 'success', 'message' => 'Kode reset password berhasil dibuat.'],
    ])->and($code)->toMatch('/^['.MR_ALPHABET.']{8}$/D');
    $row = ManualPasswordReset::query()->sole();
    expect($row->user_id)->toBe($this->owner->id)->and($row->issued_by_user_id)->toBe($this->doctorUser->id)
        ->and($row->code_hash)->toBe(hash('sha256', $code))->and($row->attempt_count)->toBe(0)
        ->and($row->expires_at->equalTo(now()->addMinutes(15)))->toBeTrue()
        ->and($row->used_at)->toBeNull()->and($row->revoked_at)->toBeNull();
});

it('AUTH-14, D-24: asisten dalam scope praktik dan Superadmin juga bisa membuat kode untuk akun pasien', function (string $actorKey) {
    $actor = ['assistant' => $this->assistantUser, 'superadmin' => $this->superadmin][$actorKey];
    mrIssueForPatient($actor, $this->patient)->assertCreated();
    expect(ManualPasswordReset::query()->sole()->issued_by_user_id)->toBe($actor->id);
})->with(['assistant', 'superadmin']);

it('AUTH-14, D-24: Superadmin membuat kode untuk semua akun lewat admin/users', function (array $roles) {
    $target = User::factory()->create();
    $target->assignRole($roles);

    mrIssueForUser($this->superadmin, $target)->assertCreated();
    expect(ManualPasswordReset::query()->sole()->user_id)->toBe($target->id);
})->with([[['patient']], [['doctor']], [['assistant']], [['admin']], [['superadmin']], [[]]]);

it('AUTH-14, D-24, D-204, D-220 (1): akun staf (dokter, asisten, admin, superadmin, atau staf yang juga pasien) tidak direset dokter dan asisten — 403 tanpa tulis; Superadmin boleh (Admin ber-users.manage juga, D-220 (1))', function (array $roles) {
    $staffOwner = User::factory()->create();
    $staffOwner->assignRole($roles);
    $patient = mrPatientInScope($staffOwner);

    foreach ([$this->doctorUser, $this->assistantUser] as $actor) {
        mrIssueForPatient($actor, $patient)->assertForbidden();
    }
    mrAssertNothingWritten();
    mrIssueForPatient($this->superadmin, $patient)->assertCreated();
})->with([[['doctor']], [['assistant']], [['admin']], [['superadmin']], [['patient', 'assistant']]]);

it('AUTH-14, D-24, TC-36: admin/users hanya untuk Superadmin — dokter, asisten, pasien 403, ID hilang 404', function () {
    foreach ([$this->doctorUser, $this->assistantUser, $this->owner] as $actor) {
        mrIssueForUser($actor, $this->owner)->assertForbidden();
    }
    mrAssertNothingWritten();
    $this->actingAs($this->superadmin)->postJson(route('admin.users.password-reset.store', User::query()->max('id') + 1000), MR_ISSUE_BODY)->assertNotFound();
    mrAssertNothingWritten();
});

it('AUTH-14, D-24: tamu tidak bisa membuat kode reset (401) di kedua route', function () {
    $this->postJson(route('admin.users.password-reset.store', $this->owner), MR_ISSUE_BODY)->assertUnauthorized();
    $this->postJson(route('staff.patients.password-reset.store', $this->patient), MR_ISSUE_BODY)->assertUnauthorized();
    mrAssertNothingWritten();
});

it('AUTH-14, D-204 (keputusan user): reset akun sendiri ditolak 403 untuk semua pelaku', function () {
    mrIssueForUser($this->superadmin, $this->superadmin)->assertForbidden();
    $ownPatient = mrPatientInScope($this->doctorUser);
    mrIssueForPatient($this->doctorUser, $ownPatient)->assertForbidden();
    $ownPatientOfSuperadmin = mrPatientInScope($this->superadmin);
    mrIssueForPatient($this->superadmin, $ownPatientOfSuperadmin)->assertForbidden();
    mrAssertNothingWritten();
});

it('AUTH-14, D-132, TC-36: pasien di luar scope praktik petugas 404 dan tanpa patients.manage 403, tanpa tulis', function () {
    $foreign = Patient::factory()->create(['account_user_id' => $this->owner->id]);
    Appointment::factory()->create(['patient_id' => $foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);

    mrIssueForPatient($this->doctorUser, $foreign)->assertNotFound();
    mrIssueForPatient($this->assistantUser, $foreign)->assertNotFound();
    $this->actingAs($this->doctorUser)->postJson(route('staff.patients.password-reset.store', Patient::query()->max('id') + 1000), MR_ISSUE_BODY)->assertNotFound();
    mrIssueForPatient($this->owner, $this->patient)->assertForbidden();
    mrAssertNothingWritten();
});

it('AUTH-14, D-204: pasien tanpa akun dan akun nonaktif ditolak 422 key account dengan pesan tertulis, tanpa tulis', function () {
    $offline = mrPatientInScope(null);
    mrIssueForPatient($this->doctorUser, $offline)->assertUnprocessable()
        ->assertJsonValidationErrors(['account' => 'Pasien ini belum memiliki akun, sehingga tidak ada password yang bisa direset.']);

    $this->owner->update(['account_status' => AccountStatus::Inactive]);
    mrIssueForPatient($this->doctorUser, $this->patient)->assertUnprocessable()
        ->assertJsonValidationErrors(['account' => 'Akun ini nonaktif, password tidak dapat direset.']);
    mrIssueForUser($this->superadmin, $this->owner)->assertUnprocessable()
        ->assertJsonValidationErrors(['account' => 'Akun ini nonaktif, password tidak dapat direset.']);
    mrAssertNothingWritten();
});

// ---------------------------------------------------------------- isian cara verifikasi + alasan

it('AUTH-14, D-24: cara verifikasi dan alasan wajib (kosong 422) untuk semua pelaku, teks bebas maks 255, tanpa tulis', function (string $actorKey, string $route) {
    $actor = ['doctor' => $this->doctorUser, 'assistant' => $this->assistantUser, 'superadmin' => $this->superadmin][$actorKey];
    $send = fn (array $body) => $route === 'patient' ? mrIssueForPatient($actor, $this->patient, $body) : mrIssueForUser($actor, $this->owner, $body);

    $send([])->assertUnprocessable()->assertJsonValidationErrors(['verification_method', 'reason']);
    $send(['verification_method' => '', 'reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['verification_method', 'reason']);
    $send(['verification_method' => 'KTP'])->assertUnprocessable()->assertJsonValidationErrors(['reason'])->assertJsonMissingValidationErrors(['verification_method']);
    $send(['reason' => 'Lupa password'])->assertUnprocessable()->assertJsonValidationErrors(['verification_method'])->assertJsonMissingValidationErrors(['reason']);
    $send(['verification_method' => str_repeat('a', 256), 'reason' => str_repeat('b', 256)])->assertUnprocessable()
        ->assertJsonValidationErrors(['verification_method', 'reason']);
    $send(['verification_method' => ['KTP'], 'reason' => 123])->assertUnprocessable()->assertJsonValidationErrors(['verification_method', 'reason']);
    mrAssertNothingWritten();

    $send(['verification_method' => str_repeat('a', 255), 'reason' => str_repeat('b', 255)])->assertCreated();
})->with([
    ['doctor', 'patient'], ['assistant', 'patient'], ['superadmin', 'patient'], ['superadmin', 'user'],
]);

it('AUTH-14, D-24, 04-security-privacy.md §Audit: activitylog auth mencatat pelaku, target, cara verifikasi, alasan — tanpa kode, hash, nomor, IP', function () {
    $response = mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated();
    $code = $response->json('code');

    $activity = Activity::query()->sole();
    expect($activity->log_name)->toBe('auth')->and($activity->description)->toBe('issue_manual_password_reset')
        ->and($activity->causer->is($this->doctorUser))->toBeTrue()->and($activity->subject->is($this->owner))->toBeTrue()
        ->and($activity->properties->toArray())->toEqual([
            'user_id' => $this->owner->id, 'result' => 'issued', 'method' => 'manual_code',
            'verification_method' => MR_ISSUE_BODY['verification_method'], 'reason' => MR_ISSUE_BODY['reason'],
        ]);

    // Baris mentah dari database: toJson() ikut memuat relasi pelaku dan target (model User berisi nomor HP) yang dimuat asersi di atas.
    $row = json_encode(DB::table($activity->getTable())->where('id', $activity->id)->first(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    expect($row)->not->toContain($code)
        ->not->toContain(hash('sha256', $code))
        ->not->toContain(MR_PHONE)
        ->not->toContain('127.0.0.1');
});

it('AUTH-14, D-36, 04-security-privacy.md §Privasi (OTP): kode asli hanya di respons pembuatan — tidak di DB, log, activitylog, notifikasi, session', function () {
    Log::spy();
    $response = mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated();
    $code = $response->json('code');

    foreach ([
        DB::table('manual_password_resets')->get()->toJson(), Activity::query()->get()->toJson(),
        DatabaseNotification::query()->get()->toJson(), json_encode(session()->all()),
    ] as $stored) {
        expect($stored)->not->toContain($code);
    }
    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('AUTH-14, D-36: kode berbeda tiap pembuatan, 8 karakter dari alfabet tanpa 0/O/1/I/L', function () {
    $codes = collect(range(1, 40))->map(fn () => mrIssueForUser($this->superadmin, $this->owner)->json('code'));

    expect($codes->unique()->count())->toBeGreaterThan(35);
    foreach ($codes as $code) {
        expect($code)->toMatch('/^['.MR_ALPHABET.']{8}$/D')->not->toMatch('/[01OIL]/');
    }
});

it('AUTH-14, D-36: kode baru membatalkan kode lama yang belum dipakai (revoked_at, tanpa hapus); yang sudah dipakai dan milik akun lain tidak disentuh', function () {
    $old = mrActive($this->owner, 'AAAAAAAA');
    $used = mrActive($this->owner, 'BBBBBBBB', ['used_at' => now()->subHour()]);
    $other = mrActive(User::factory()->create(), 'CCCCCCCC');

    $new = mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated()->json('code');

    expect($old->refresh()->revoked_at?->equalTo(now()))->toBeTrue()
        ->and($used->refresh()->revoked_at)->toBeNull()->and($other->refresh()->revoked_at)->toBeNull()
        ->and(ManualPasswordReset::query()->count())->toBe(4)
        ->and(ManualPasswordReset::query()->whereNull('revoked_at')->whereNull('used_at')->where('user_id', $this->owner->id)->sole()->code_hash)
        ->toBe(hash('sha256', $new));
});

it('AUTH-14, D-204: kegagalan audit membatalkan kode baru, pembatalan kode lama dan notifikasi', function () {
    $old = mrActive($this->owner, 'AAAAAAAA');
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        expect(fn () => app(IssueManualPasswordReset::class)->handle($this->owner, $this->doctorUser, 'KTP', 'Lupa'))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect($old->refresh()->revoked_at)->toBeNull();
    $this->assertDatabaseCount('manual_password_resets', 1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

// ---------------------------------------------------------------- notifikasi

it('AUTH-14, D-36, domains/09-notifications/backend.md §6.2: notifikasi ManualPasswordResetIssued ke pemilik akun — waktu dan peran pembuat, tanpa kode, nama, nomor, URL', function (string $actorKey, string $roleLabel, string $role) {
    // D-439: izin langsung `users.manage` tanpa role Superadmin/Admin tidak lagi membuat kode (lihat test penolakan di bawah); petugas membuat lewat halaman pasien.
    $actor = ['doctor' => $this->doctorUser, 'assistant' => $this->assistantUser, 'superadmin' => $this->superadmin][$actorKey];
    $response = mrIssueForPatient($actor, $this->patient);
    $code = $response->assertCreated()->json('code');

    $notification = $this->owner->notifications()->sole();
    expect($notification->type)->toBe(ManualPasswordResetIssued::class)->and($notification->read_at)->toBeNull()
        ->and($notification->data)->toEqual([
            'issued_by_role' => $role,
            'issued_at' => '2026-11-13T10:00:00.000000Z',
            'message' => 'Kode reset password akun Anda dibuat oleh '.$roleLabel.' pada 13 Nov 2026, 17.00. Jika Anda tidak memintanya, segera hubungi klinik.',
        ])->and(json_encode($notification->data))->not->toContain($code)
        ->not->toContain($actor->name)
        ->not->toContain($actor->phone)
        ->not->toContain(MR_PHONE);
    $this->assertDatabaseCount('notifications', 1);
    $this->assertDatabaseMissing('notifications', ['notifiable_id' => $actor->id]);

    $item = NotificationResource::make($notification)->resolve(request());
    expect(array_keys($item))->toBe(['id', 'patient_name', 'message', 'created_at', 'read_at', 'url'])
        ->and($item['patient_name'])->toBeNull()->and($item['url'])->toBeNull()->and($item['message'])->toBe($notification->data['message']);
})->with([
    ['doctor', 'Dokter', 'doctor'], ['assistant', 'Asisten', 'assistant'], ['superadmin', 'Superadmin', 'superadmin'],
]);

it('AUTH-14, D-36, D-221, D-439, D-555: pemegang users.manage non-Admin tanpa role ditolak membuat kode lewat admin/users; tanpa kode dan notifikasi', function () {
    // Sebelumnya (D-221) pemegang izin langsung diberi label peran `admin`; sejak D-439 izin langsung tidak membuka admin/users.
    $holder = User::factory()->withCurrentConsent()->create();
    $holder->givePermissionTo('users.manage');

    mrIssueForUser($holder, $this->owner)->assertForbidden();

    expect($this->owner->notifications()->count())->toBe(0);
    $this->assertDatabaseCount('manual_password_resets', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-14, D-36: tiap kode baru satu notifikasi; penolakan (403/422) tidak mengirim notifikasi', function () {
    mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated();
    mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated();
    mrIssueForPatient($this->doctorUser, $this->patient, [])->assertUnprocessable();
    mrIssueForUser($this->doctorUser, $this->owner)->assertForbidden();

    expect($this->owner->notifications()->count())->toBe(2);
});

// ---------------------------------------------------------------- halaman auth/reset-code

it('AUTH-14, D-36: GET /reset-code untuk tamu menampilkan auth/reset-code tanpa props; pengguna login diarahkan ke dashboard', function () {
    $this->get(route('password.manual-code'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/reset-code'));
    expect(route('password.manual-code', absolute: false))->toBe('/reset-code')
        ->and(route('password.manual-code.store', absolute: false))->toBe('/reset-code');

    $this->actingAs($this->owner)->get(route('password.manual-code'))->assertRedirect(route('dashboard'));
    $this->post(route('password.manual-code.store'), ['phone' => MR_PHONE, 'code' => MR_CODE])->assertRedirect(route('dashboard'));
});

// ---------------------------------------------------------------- memakai kode

it('AUTH-14, D-36, TC-34: HP + kode benar mengarahkan ke auth/reset-password; id reset di session, props hanya passwordRules', function () {
    $reset = mrActive($this->owner);

    mrVerify(MR_PHONE, MR_CODE)->assertSessionHasNoErrors()->assertRedirect(route('password.new'))
        ->assertSessionHas('password_reset', ['manual_id' => $reset->id]);

    $response = $this->get(route('password.new'))->assertOk()->assertInertia(function (Assert $page): void {
        $props = $page->component('auth/reset-password')->toArray()['props'];
        expect($props['passwordRules'])->toBe(Password::defaults()->toPasswordRulesString())
            ->and(array_keys($props))->not->toContain('code')
            ->not->toContain('manual_id')
            ->not->toContain('phone')
            ->not->toContain('token')
            ->not->toContain('otp');
    });
    expect($response->getContent())->not->toContain(MR_CODE)
        ->not->toContain(MR_PHONE);
    expect($reset->refresh()->attempt_count)->toBe(0)->and($reset->used_at)->toBeNull();
});

it('AUTH-14, D-36: nomor HP dinormalisasi dan kode diterima huruf kecil atau dengan spasi; sumber OTP di session dibuang', function (string $phone, string $code) {
    $reset = mrActive($this->owner);

    $this->withSession(['password_reset' => ['phone' => MR_PHONE, 'requested_at' => now()->getTimestamp(), 'token' => 'token-otp']]);
    mrVerify($phone, $code)->assertSessionHasNoErrors()->assertRedirect(route('password.new'))
        ->assertSessionHas('password_reset', ['manual_id' => $reset->id]);
})->with([
    'bentuk lokal' => ['0812 3456 7890', MR_CODE],
    'plus 62' => ['+62 812-3456-7890', MR_CODE],
    'huruf kecil' => [MR_PHONE, 'k7m2qx9p'],
    'dengan spasi' => [MR_PHONE, ' k7m2 qx9p '],
]);

it('AUTH-14, D-36, TC-34: semua kegagalan memakai pesan netral yang sama (nomor tak terdaftar, nonaktif, kode salah, format salah, kedaluwarsa, dipakai, dibatalkan)', function () {
    $reset = mrActive($this->owner);
    $inactive = User::factory()->create(['phone' => '6281200000001', 'account_status' => AccountStatus::Inactive]);
    mrActive($inactive, 'MMMMMMMM');
    $usedOwner = User::factory()->create(['phone' => '6281200000002']);
    mrActive($usedOwner, 'NNNNNNNN', ['used_at' => now()->subMinute()]);
    $revokedOwner = User::factory()->create(['phone' => '6281200000003']);
    mrActive($revokedOwner, 'PPPPPPPP', ['revoked_at' => now()->subMinute()]);
    $expiredOwner = User::factory()->create(['phone' => '6281200000004']);
    mrActive($expiredOwner, 'QQQQQQQQ', ['expires_at' => now()]);
    $noCodeOwner = User::factory()->create(['phone' => '6281200000005']);

    $cases = [
        ['6281299999999', MR_CODE], [MR_PHONE, 'ZZZZZZZZ'], [MR_PHONE, 'abc'], [MR_PHONE, ''], [MR_PHONE, 'K7M2QX90'], [MR_PHONE, 'K7M2QX9Q'],
        [$inactive->phone, 'MMMMMMMM'], [$usedOwner->phone, 'NNNNNNNN'], [$revokedOwner->phone, 'PPPPPPPP'],
        [$expiredOwner->phone, 'QQQQQQQQ'], [$noCodeOwner->phone, MR_CODE],
    ];
    foreach ($cases as $index => [$phone, $code]) {
        // IP berbeda tiap kasus agar pembatas laju tidak ikut menolak.
        mrVerify($phone, $code, '10.1.0.'.($index + 1))->assertSessionHasErrors(['code' => MR_NEUTRAL])->assertSessionMissing('password_reset');
    }
    // Hanya kode berformat benar yang sungguh dibandingkan yang menaikkan attempt_count; format salah (abc, kosong, memuat 0) tidak.
    expect($reset->refresh()->attempt_count)->toBe(2);
});

it('AUTH-14, D-36, TC-34: format nomor HP salah memakai pesan normalisasi key phone, bukan pesan kode', function () {
    mrVerify('12345', MR_CODE)->assertSessionHasErrors(['phone' => 'Nomor HP tidak valid. Contoh: 0812 3456 7890.']);
});

it('AUTH-14, D-36, D-204: kode salah menaikkan attempt_count, kesalahan ke-5 mengunci, percobaan ke-6 ditolak walau kode benar', function () {
    $reset = mrActive($this->owner);

    foreach (range(1, 5) as $attempt) {
        mrVerify(MR_PHONE, 'ZZZZZZZZ')->assertSessionHasErrors(['code' => MR_NEUTRAL]);
        expect($reset->refresh()->attempt_count)->toBe($attempt);
    }
    // Menit berikutnya: pembatas laju sudah pulih, yang diuji adalah attempt_count pada kode.
    $this->travel(61)->seconds();
    mrVerify(MR_PHONE, MR_CODE)->assertSessionHasErrors(['code' => MR_NEUTRAL])->assertSessionMissing('password_reset');
    expect($reset->refresh()->attempt_count)->toBe(5)->and($reset->used_at)->toBeNull();
    mrResetPost($reset->id)->assertRedirect(route('password.manual-code'))->assertInertiaFlash('resetExpired', true);
    $this->assertGuest();
});

it('AUTH-14, D-36: kode benar tidak menaikkan attempt_count dan boleh diverifikasi setelah salah sebelumnya', function () {
    $reset = mrActive($this->owner);
    mrVerify(MR_PHONE, 'ZZZZZZZZ')->assertSessionHasErrors('code');
    mrVerify(MR_PHONE, MR_CODE)->assertRedirect(route('password.new'));
    expect($reset->refresh()->attempt_count)->toBe(1);
});

it('AUTH-14, D-36: kode berlaku tepat sampai 15 menit — pada batas ditolak', function () {
    $reset = mrActive($this->owner);

    $this->travel(15)->minutes();
    $this->travel(-1)->seconds();
    mrVerify(MR_PHONE, MR_CODE)->assertRedirect(route('password.new'));

    $this->travel(1)->seconds();
    mrVerify(MR_PHONE, MR_CODE, '10.0.0.2')->assertSessionHasErrors(['code' => MR_NEUTRAL]);
    expect($reset->refresh()->attempt_count)->toBe(0);
});

it('AUTH-14, D-36: hanya kode aktif terbaru yang berlaku — kode lama yang dibatalkan ditolak, kode baru diterima', function () {
    $first = mrIssueForPatient($this->doctorUser, $this->patient)->json('code');
    $second = mrIssueForPatient($this->doctorUser, $this->patient)->json('code');
    $this->app['auth']->forgetGuards();

    mrVerify(MR_PHONE, $first)->assertSessionHasErrors(['code' => MR_NEUTRAL]);
    mrVerify(MR_PHONE, $second, '10.0.0.2')->assertRedirect(route('password.new'));
});

it('AUTH-14, D-37, TC-34: lebih dari 5 percobaan per menit per IP + nomor ditolak pembatas laju (key throttle), bucket terpisah per IP dan nomor, pulih setelah 60 detik', function () {
    $limit = config('clinic.manual_reset_code_requests_per_minute');
    expect($limit)->toBe(5);
    $unknown = '6281299999999';

    foreach (range(1, $limit) as $ignored) {
        mrVerify($unknown, 'ZZZZZZZZ')->assertSessionHasErrors(['code' => MR_NEUTRAL])->assertSessionDoesntHaveErrors('throttle');
    }
    $this->travel(17)->seconds();
    mrVerify($unknown, 'ZZZZZZZZ')->assertSessionHasErrors(['throttle' => 'Terlalu banyak percobaan. Coba lagi dalam 43 detik.']);
    // Nomor lain dan IP lain memakai bucket sendiri.
    mrVerify('6281299999998', 'ZZZZZZZZ')->assertSessionDoesntHaveErrors('throttle');
    mrVerify($unknown, 'ZZZZZZZZ', '10.0.0.9')->assertSessionDoesntHaveErrors('throttle');
    // Varian penulisan nomor yang sama berbagi bucket.
    mrVerify('0812 9999 9999', 'ZZZZZZZZ')->assertSessionHasErrors('throttle');

    $this->travel(43)->seconds();
    mrVerify($unknown, 'ZZZZZZZZ')->assertSessionDoesntHaveErrors('throttle');
});

it('AUTH-14, D-37: percobaan ke-6 dalam semenit ditolak throttle walau kode benar dan tidak memberi akses', function () {
    $reset = mrActive($this->owner);
    foreach (range(1, 5) as $ignored) {
        mrVerify(MR_PHONE, 'ZZZZZZZZ')->assertSessionHasErrors('code');
    }
    mrVerify(MR_PHONE, MR_CODE)->assertSessionHasErrors('throttle')->assertSessionMissing('password_reset');
    expect($reset->refresh()->attempt_count)->toBe(5);
});

it('AUTH-14, D-204 (keputusan user): audit auth verify_manual_reset_code — success, failed, locked (satu baris), expired; tanpa kode, hash, nomor; nomor tak terdaftar/nonaktif tanpa audit', function () {
    $reset = mrActive($this->owner);
    mrVerify('6281299999999', MR_CODE, '10.0.1.1');
    $inactive = User::factory()->create(['phone' => '6281200000001', 'account_status' => AccountStatus::Inactive]);
    mrActive($inactive, 'MMMMMMMM');
    mrVerify($inactive->phone, 'MMMMMMMM', '10.0.1.2');
    $this->assertDatabaseCount('activity_log', 0);

    foreach (range(1, 5) as $ignored) {
        mrVerify(MR_PHONE, 'ZZZZZZZZ');
    }
    $this->travel(61)->seconds();
    mrVerify(MR_PHONE, MR_CODE); // sudah terkunci → ditolak tanpa baris audit tambahan
    ManualPasswordReset::query()->whereKey($reset->id)->update(['attempt_count' => 0]);
    mrVerify(MR_PHONE, MR_CODE);
    $this->travel(15)->minutes();
    mrVerify(MR_PHONE, MR_CODE);

    $results = Activity::query()->orderBy('id')->get()->map(fn (Activity $activity): array => [
        $activity->log_name, $activity->description, $activity->causer_id, $activity->subject_id, $activity->properties->toArray(),
    ])->all();
    $row = fn (string $result): array => ['auth', 'verify_manual_reset_code', null, $this->owner->id,
        ['user_id' => $this->owner->id, 'result' => $result, 'method' => 'manual_code']];
    expect($results)->toEqual([$row('failed'), $row('failed'), $row('failed'), $row('failed'), $row('locked'), $row('success'), $row('expired')])
        ->and(Activity::query()->get()->toJson())->not->toContain(MR_CODE)
        ->not->toContain(hash('sha256', MR_CODE))
        ->not->toContain(MR_PHONE)
        ->not->toContain('10.0.0.1');
});

// ---------------------------------------------------------------- password baru

it('AUTH-14, D-36, TC-34: password baru — hash, must_change_password false, used_at, remember_token dirotasi, sesi lain dihapus, login otomatis, audit reset_password', function () {
    $this->owner->forceFill(['password' => Hash::make('SandiLama!111'), 'must_change_password' => true, 'remember_token' => 'token-ingat-lama'])->save();
    $reset = mrActive($this->owner);
    $other = User::factory()->create();
    foreach ([['sesi-lain', $this->owner->id], ['sesi-orang-lain', $other->id]] as [$id, $userId]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
    $sessionIdBefore = session()->getId();

    mrResetPost($reset->id)->assertRedirect(route('dashboard'))->assertSessionHasNoErrors()->assertSessionMissing('password_reset')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Password Anda berhasil diubah.']);

    $this->owner->refresh();
    $reset->refresh();
    expect(Hash::check(MR_NEW_PASSWORD, $this->owner->password))->toBeTrue()->and($this->owner->password)->not->toBe(MR_NEW_PASSWORD)
        ->and($this->owner->must_change_password)->toBeFalse()
        ->and($this->owner->remember_token)->not->toBe('token-ingat-lama')->and(strlen((string) $this->owner->remember_token))->toBe(60)
        ->and($this->owner->last_login_at)->toBeNull()
        ->and($reset->used_at?->equalTo(now()))->toBeTrue()->and($reset->revoked_at)->toBeNull()
        ->and(session()->getId())->not->toBe($sessionIdBefore);
    $this->assertAuthenticatedAs($this->owner);
    $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain']);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-orang-lain', 'user_id' => $other->id]);

    $activity = Activity::query()->where('description', 'reset_password')->sole();
    expect($activity->log_name)->toBe('auth')->and($activity->causer_id)->toBe($this->owner->id)->and($activity->subject_id)->toBe($this->owner->id)
        ->and($activity->properties->toArray())->toEqual(['user_id' => $this->owner->id, 'result' => 'success', 'method' => 'manual_code'])
        ->and($activity->toJson())->not->toContain(MR_CODE)
        ->not->toContain(hash('sha256', MR_CODE))
        ->not->toContain(MR_NEW_PASSWORD)
        ->not->toContain(MR_PHONE);
    $this->assertDatabaseCount('manual_password_resets', 1);
});

it('AUTH-14, D-36, TC-34: alur lengkap — petugas membuat kode, pemilik akun memasukkan HP + kode, membuat password, lalu login dengan password baru; kode tidak bisa dipakai lagi', function () {
    $this->owner->forceFill(['password' => Hash::make('SandiLama!111')])->save();
    $code = mrIssueForPatient($this->doctorUser, $this->patient)->assertCreated()->json('code');
    $this->app['auth']->forgetGuards();
    $this->flushSession();

    $verify = mrVerify('0812 3456 7890', $code)->assertRedirect(route('password.new'));
    $this->get(route('password.new'))->assertOk();
    $reset = $this->post(route('password.new.store'), ['password' => MR_NEW_PASSWORD, 'password_confirmation' => MR_NEW_PASSWORD])
        ->assertRedirect(route('dashboard'));
    foreach ([$verify->getContent(), $reset->getContent()] as $body) {
        expect($body)->not->toContain($code);
    }
    $this->assertAuthenticatedAs($this->owner);
    $this->app['auth']->forgetGuards();
    $this->flushSession();

    $this->post(route('login.store'), ['phone' => MR_PHONE, 'password' => MR_NEW_PASSWORD])->assertSessionHasNoErrors();
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    mrVerify(MR_PHONE, $code, '10.0.0.2')->assertSessionHasErrors(['code' => MR_NEUTRAL]);
    expect(ManualPasswordReset::query()->sole()->used_at)->not->toBeNull();
});

it('AUTH-14, D-62: password 12345678 dan password yang melanggar aturan ditolak (key password), kode tetap berlaku untuk mencoba lagi', function () {
    $reset = mrActive($this->owner);
    $oldHash = $this->owner->password;

    mrResetPost($reset->id, ['password' => '12345678', 'password_confirmation' => '12345678'])
        ->assertSessionHasErrors(['password' => 'Buat password baru yang berbeda dari password sementara.']);
    mrResetPost($reset->id, ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
    mrResetPost($reset->id, ['password' => MR_NEW_PASSWORD, 'password_confirmation' => 'berbeda'])->assertSessionHasErrors('password');

    expect($reset->refresh()->used_at)->toBeNull()->and($this->owner->refresh()->password)->toBe($oldHash);
    $this->assertGuest();
    $this->assertDatabaseCount('activity_log', 0);
    mrResetPost($reset->id)->assertRedirect(route('dashboard'));
});

it('AUTH-14, D-36, D-204: kode sudah dipakai, dibatalkan, kedaluwarsa, terkunci, atau akun nonaktif saat password disimpan → ditolak netral (resetExpired) tanpa tulis', function (string $condition) {
    $reset = mrActive($this->owner);
    $oldHash = $this->owner->password;
    match ($condition) {
        'dipakai' => $reset->update(['used_at' => now()]),
        'dibatalkan' => $reset->update(['revoked_at' => now()]),
        'kedaluwarsa' => $this->travel(15)->minutes(),
        'terkunci' => $reset->update(['attempt_count' => 5]),
        'nonaktif' => $this->owner->update(['account_status' => AccountStatus::Inactive]),
    };

    mrResetPost($reset->id)->assertRedirect(route('password.manual-code'))->assertSessionMissing('password_reset')->assertSessionHasNoErrors()
        ->assertInertiaFlash('resetExpired', true);

    expect($this->owner->refresh()->password)->toBe($oldHash);
    $this->assertGuest();
    $this->assertDatabaseCount('activity_log', 0);
    expect($reset->refresh()->used_at?->toIso8601String())->toBe($condition === 'dipakai' ? now()->toIso8601String() : null);
})->with(['dipakai', 'dibatalkan', 'kedaluwarsa', 'terkunci', 'nonaktif']);

it('AUTH-14, D-36: kode baru dibuat setelah verifikasi membatalkan kode yang sudah diverifikasi — password tidak bisa disimpan dengan id lama', function () {
    $reset = mrActive($this->owner);
    mrVerify(MR_PHONE, MR_CODE)->assertRedirect(route('password.new'));
    $reset->update(['revoked_at' => now()]);
    mrActive($this->owner, 'BBBBBBBB');

    mrResetPost($reset->id)->assertRedirect(route('password.manual-code'))->assertInertiaFlash('resetExpired', true);
    $this->assertGuest();
});

it('AUTH-14, D-200: tanpa sumber di session GET/POST /reset-password tetap ke password.request; alur OTP tidak berubah', function () {
    $this->get(route('password.new'))->assertRedirect(route('password.request'));
    $this->from(route('password.new'))->post(route('password.new.store'), ['password' => MR_NEW_PASSWORD, 'password_confirmation' => MR_NEW_PASSWORD])
        ->assertRedirect(route('password.request'));
    mrActive($this->owner);
    $this->withSession(['password_reset' => ['phone' => MR_PHONE, 'requested_at' => now()->getTimestamp()]])
        ->get(route('password.new'))->assertRedirect(route('password.request'));
});

it('AUTH-14, D-36: id reset milik akun lain di session tidak mengubah akun pemilik kode; sumber hanya dari session server', function () {
    $victim = User::factory()->create(['phone' => '6281200000009']);
    $victimHash = $victim->password;
    $reset = mrActive($this->owner);

    mrResetPost($reset->id, ['user_id' => $victim->id, 'manual_id' => 999999])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->owner);
    expect($victim->refresh()->password)->toBe($victimHash);
});
