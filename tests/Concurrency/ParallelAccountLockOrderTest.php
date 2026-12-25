<?php

use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\Dentition;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PatientDentitionPreference;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\PairedSaves;

/**
 * D-1066, D-1067. Pendaftaran online memegang pasien lalu meminta akun (kunci asing `created_by_user_id`), sehingga simpanan yang
 * memegang akun lebih dulu lalu meminta pasien membuat keduanya saling menunggu dan MySQL membatalkan salah satunya. Penanda
 * mempertemukan kedua proses tepat sesudah kunci diambil.
 *
 * Sekarang Senin 21 Desember 2026 pukul 07.30 WIB. Cabang Padang buka setiap hari 07.00-21.00; drg. Sari punya sesi Senin 09.00-10.00.
 */
const ACCOUNT_OLD_PHONE = '6281200000001';
const ACCOUNT_NEW_PHONE = '6281200000002';
const ACCOUNT_UPDATED = '/^update `users`/';
const ACCOUNT_LOCKED = '/from `users` .*for update$/';
const ACCOUNT_PATIENT_LOCKED = '/from `patients` .*for update$/';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    expect(app()->environment())->toBe('testing')->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->sari = User::factory()->create(['name' => 'Sari']);
    $doctor = Doctor::factory()->create(['user_id' => $this->sari->id, 'display_name' => 'drg. Sari']);
    $padang = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $padang->id]);
    $this->admin = User::factory()->primarySuperadmin()->create(['name' => 'Superadmin']);
    $this->budi = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Budi', 'phone' => ACCOUNT_OLD_PHONE]);
    $this->self = Patient::query()->where('account_user_id', $this->budi->id)->sole();
    $this->sessionAt = fn (string $startsAt, string $endsAt): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $padang->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]);
    $this->session = ($this->sessionAt)('2026-12-21 02:00:00', '2026-12-21 03:00:00');
    $this->book = ['online-booking', $this->budi->id, ['patient_id' => $this->self->id, 'session_id' => $this->session->id]];
});

/** @return array{holder: array<string, mixed>, rival: array<string, mixed>} */
function runAccountSaves(array $holder, array $rival, string $holderQuery, string $rivalQuery): array
{
    $results = (new PairedSaves)->run($holder, $rival, $holderQuery, $rivalQuery);
    expect($results['holder']['accepted'])->toBeTrue()->and($results['rival']['accepted'])->toBeTrue();

    return $results;
}

/** Nomor akun dan pasien sama dengan nomor baru, dan tepat satu catatan ganti nomor yang tidak memuat nomor. */
function assertPhoneChanged(User $account, Patient $self, string $method): void
{
    expect($account->refresh()->phone)->toBe(ACCOUNT_NEW_PHONE)
        ->and($self->refresh()->phone)->toBe(ACCOUNT_NEW_PHONE);
    $activity = Activity::query()->where('description', 'change_phone')->sole();
    $row = json_encode(DB::table('activity_log')->where('id', $activity->id)->first(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    expect($activity->properties->get('method'))->toBe($method)
        ->and($row)->not->toContain(ACCOUNT_OLD_PHONE)
        ->and($row)->not->toContain(ACCOUNT_NEW_PHONE);
}

it('D-1066 ganti nama Budi dan pendaftaran online untuk dirinya berhasil bersama', function () {
    runAccountSaves(['change-name', $this->budi->id, ['name' => 'Budi Santoso']], $this->book, ACCOUNT_UPDATED, ACCOUNT_PATIENT_LOCKED);

    expect($this->budi->refresh()->name)->toBe('Budi Santoso')
        ->and($this->self->refresh()->name)->toBe('Budi Santoso')
        ->and(Appointment::query()->where('patient_id', $this->self->id)->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(0);
})->repeat(3);

it('D-1066 ganti nomor HP Budi dan pendaftaran online untuk dirinya berhasil bersama', function () {
    runAccountSaves(['change-phone', $this->budi->id, ['phone' => ACCOUNT_NEW_PHONE]], $this->book, ACCOUNT_UPDATED, ACCOUNT_PATIENT_LOCKED);

    assertPhoneChanged($this->budi, $this->self, 'settings_phone');
    expect(Appointment::query()->where('patient_id', $this->self->id)->count())->toBe(1);
})->repeat(3);

it('D-1066 ganti nomor HP akun nonaktif Budi dan pendaftaran online yang sudah berjalan berhasil bersama', function () {
    // Pendaftaran Budi dikirim sebelum akunnya dinonaktifkan dan masih disimpan saat nomor diganti.
    $this->budi->update(['account_status' => AccountStatus::Inactive]);

    runAccountSaves(
        ['inactive-phone', $this->admin->id, ['user_id' => $this->budi->id, 'phone' => ACCOUNT_NEW_PHONE]],
        $this->book, ACCOUNT_UPDATED, ACCOUNT_PATIENT_LOCKED,
    );

    assertPhoneChanged($this->budi, $this->self, 'admin_change');
    expect(Appointment::query()->where('patient_id', $this->self->id)->count())->toBe(1);
})->repeat(3);

// Penjaga, sudah hijau pada kode lama: kunci pasien lewat syarat pemilik ikut mengunci celah indeks dan menahan sisipan anggota.
it('D-1066 penjaga ganti nomor HP Budi bersama tambah anggota keluarga lewat walk-in', function () {
    runAccountSaves(
        ['change-phone', $this->budi->id, ['phone' => ACCOUNT_NEW_PHONE]],
        ['add-family', $this->admin->id, ['user_id' => $this->budi->id, 'session_id' => $this->session->id, 'attributes' => [
            'name' => 'Citra', 'relationship_to_account' => 'child',
        ]]],
        '/(from `patients` .*for update$)|(^update `users`)/', ACCOUNT_LOCKED,
    );

    assertPhoneChanged($this->budi, $this->self, 'settings_phone');
    $member = Patient::query()->where('account_user_id', $this->budi->id)->whereKeyNot($this->self->id)->sole();
    expect($member->name)->toBe('Citra')->and($member->phone)->toBeNull();
})->repeat(3);

// Pembuktian, sudah hijau pada kode lama: simpan jenis gigi tidak meminta kunci dokter, jadi lawan memegang dokter selagi pasien terpegang.
it('D-1067 simpan jenis gigi Budi dan geser jam sesinya berhasil bersama', function () {
    $booking = ['patient_id' => $this->self->id, 'created_by_user_id' => $this->budi->id];
    // Kunjungan ada di sesi lain (07.00-08.00) supaya kedua simpanan hanya bertemu di baris pasien.
    $visit = Visit::factory()->create(['appointment_id' => Appointment::factory()->registered()->create($booking + [
        'appointment_session_id' => ($this->sessionAt)('2026-12-21 00:00:00', '2026-12-21 01:00:00')->id, 'status' => AppointmentStatus::InService,
    ])->id]);
    Appointment::factory()->registered()->create($booking + ['appointment_session_id' => $this->session->id]);

    $results = runAccountSaves(
        ['set-dentition', $this->sari->id, ['visit_id' => $visit->id, 'dentition' => Dentition::Mixed->value]],
        ['shift-session', $this->admin->id, ['session_id' => $this->session->id]],
        ACCOUNT_PATIENT_LOCKED, '/from `doctors` .*for update$/',
    );

    expect($results['holder']['rival_seen'])->toBeTrue()
        ->and(PatientDentitionPreference::query()->whereBelongsTo($this->self)->sole()->dentition)->toBe(Dentition::Mixed)
        ->and($this->session->refresh()->starts_at->toDateTimeString())->toBe('2026-12-21 08:00:00')
        ->and($this->session->ends_at->toDateTimeString())->toBe('2026-12-21 09:00:00');
})->repeat(3);
