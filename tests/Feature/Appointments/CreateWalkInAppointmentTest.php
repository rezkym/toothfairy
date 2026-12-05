<?php

use App\Actions\Appointments\CreateWalkInAppointment;
use App\Enums\AccountStatus;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->actor = User::factory()->doctor()->create();
    $doctor = $this->actor->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'capacity' => 3,
    ]);
});

it('D-126/128: empat mode membuat pendaftaran offline terdaftar setelah mengunci sesi lebih dulu', function (string $mode) {
    $owner = User::factory()->patientWithSelfProfile()->create();
    $patient = Patient::factory()->create();
    $attributes = match ($mode) {
        'existing' => ['patient_id' => $patient->id],
        'family_member' => ['account_user_id' => $owner->id, 'name' => 'Anggota Baru'],
        default => ['name' => 'Pasien Baru', 'phone' => '081255551111'],
    };
    $action = app(CreateWalkInAppointment::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $appointment = $action->handle($this->actor, $this->session, $mode, $attributes);
        $firstSelect = collect(DB::getQueryLog())->pluck('query')->first(fn (string $query): bool => str_starts_with($query, 'select'));
    } finally {
        DB::disableQueryLog();
    }
    expect($firstSelect)->toContain('from `appointment_sessions`', 'for update')
        ->and($appointment->status)->toBe(AppointmentStatus::Registered)
        ->and($appointment->source)->toBe(AppointmentSource::Offline)
        ->and($appointment->queue_number)->toBe(1)->and($appointment->sort_order)->toBe(1)
        ->and($this->session->refresh()->queue_version)->toBe(1);
    $this->assertDatabaseHas('appointment_events', ['appointment_id' => $appointment->id, 'actor_user_id' => $this->actor->id]);
    if ($mode === 'existing') {
        expect($appointment->patient_id)->toBe($patient->id);
    } elseif ($mode === 'family_member') {
        expect($appointment->patient->account_user_id)->toBe($owner->id);
    } elseif ($mode === 'offline') {
        expect($appointment->patient->account_user_id)->toBeNull();
    } else {
        expect($appointment->patient->accountUser->must_change_password)->toBeTrue();
    }
})->with(['existing', 'temporary_account', 'offline', 'family_member']);

it('D-128: pasien hilang tidak membuat pendaftaran', function () {
    $action = app(CreateWalkInAppointment::class);
    expect(fn () => $action->handle($this->actor, $this->session, 'existing', ['patient_id' => PHP_INT_MAX]))
        ->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseCount('appointments', 0);
    expect($this->session->refresh()->queue_version)->toBe(0);
});

it('D-128: pemilik keluarga harus akun pasien aktif', function (string $kind) {
    $owner = User::factory()->create(['account_status' => $kind === 'inactive' ? AccountStatus::Inactive : AccountStatus::Active]);
    if ($kind === 'inactive') {
        $owner->assignRole('patient');
    }
    $action = app(CreateWalkInAppointment::class);
    expect(fn () => $action->handle($this->actor, $this->session, 'family_member', ['account_user_id' => $owner->id, 'name' => 'Anggota Baru']))
        ->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseCount('appointments', 0);
})->with(['inactive', 'staff']);

it('D-126/128: kuota penuh membatalkan pasien akun nomor RM dan audit baru', function (string $mode) {
    $owner = User::factory()->patientWithSelfProfile()->create();
    $this->session->update(['capacity' => 0]);
    $before = [];
    foreach (['patients', 'users', 'number_sequences', 'activity_log'] as $table) {
        $before[$table] = DB::table($table)->orderBy($table === 'number_sequences' ? 'key' : 'id')->get()->toJson();
    }
    $action = app(CreateWalkInAppointment::class);
    expect(fn () => $action->handle($this->actor, $this->session, $mode, [
        'name' => 'Pasien Baru', 'phone' => '081255551111', 'account_user_id' => $owner->id,
    ]))->toThrow(AppointmentCapacityExceeded::class);
    foreach ($before as $table => $rows) {
        expect(DB::table($table)->orderBy($table === 'number_sequences' ? 'key' : 'id')->get()->toJson())->toBe($rows);
    }
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->refresh()->queue_version)->toBe(0);
})->with(['temporary_account', 'offline', 'family_member']);
