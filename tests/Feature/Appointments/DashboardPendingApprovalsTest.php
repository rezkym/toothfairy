<?php

use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => now(), 'ends_at' => now()->addHour(),
    ]);
});

it('D-123: tamu diarahkan ke login dari kedua pintu dashboard', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/dashboard', '/staff/dashboard']);

it('D-62/64/123: gerbang password dan consent tetap pada dashboard', function (string $gate, string $url) {
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->get($url)->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent'])->with(['/dashboard', '/staff/dashboard']);

it('D-123: izin appointments.manage wajib termasuk superadmin', function (string $role) {
    Role::findByName($role)->revokePermissionTo('appointments.manage');
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $this->actingAs($user)->get('/staff/dashboard')->assertForbidden();
})->with(['patient', 'admin', 'doctor', 'superadmin']);

it('BOOK-17, D-123: pengingat hanya pending hari ini atau berjalan dan count sidebar tetap seluruh pending', function () {
    foreach (AppointmentStatus::cases() as $status) {
        Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'status' => $status]);
    }
    foreach ([[-1, -1], [1, 1], [-1, 1]] as $index => [$startDay, $endDay]) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => now()->addDays($startDay)->addMinutes($index), 'ends_at' => now()->addDays($endDay)->addHour(),
        ]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
    }
    Appointment::factory()->create(); // Praktik lain tidak masuk scope dokter.
    $this->actingAs($this->staff)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 2)->where('pendingApprovalsCount', 4)
        ->missing('appointments')->missing('sessions')->missing('doctors'));
    expect(route('staff.dashboard', absolute: false))->toBe('/staff/dashboard');
});

it('BOOK-17, D-123: sesi hari ini tetap dihitung tanpa syarat state atau selesai', function (string $state) {
    $this->session->update(['state' => $state, 'starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($this->staff)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 1));
})->with(['open', 'closed', 'cancelled']);

it('BOOK-17, D-123: batas tanggal lokal inklusif awal dan eksklusif tengah malam berikutnya', function (string $timezone) {
    $this->branch->update(['timezone' => $timezone]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:30:00', 'UTC'));
    $midnight = now()->setTimezone($timezone)->startOfDay()->utc();
    foreach ([$midnight->subSecond(), $midnight, $midnight->addDay()->subSecond(), $midnight->addDay()] as $start) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => $start, 'ends_at' => $start->addSecond(),
        ]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
    }
    $this->actingAs($this->staff)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 2)->where('pendingApprovalsCount', 4));
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']);

it('BOOK-17, D-123: awal berjalan inklusif dan akhir eksklusif pada sesi mulai kemarin', function (string $instant, int $expected) {
    $this->session->update(['starts_at' => '2036-11-09 16:50:00', 'ends_at' => '2036-11-09 17:30:00']);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->travelTo(CarbonImmutable::parse($instant, 'UTC'));
    $this->actingAs($this->staff)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', $expected));
})->with([['2036-11-09 16:50:00', 1], ['2036-11-09 17:00:00', 1], ['2036-11-09 17:29:59', 1], ['2036-11-09 17:30:00', 0]]);

it('BOOK-17, D-123: satu waktu UTC dihitung berbeda sesuai tanggal tiap cabang', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:30:00', 'UTC'));
    foreach (['Asia/Jakarta', 'Asia/Jayapura'] as $timezone) {
        $branch = Branch::factory()->create(['timezone' => $timezone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => Doctor::factory()->create()->id, 'branch_id' => $branch->id,
            'starts_at' => '2036-11-10 17:00:00', 'ends_at' => '2036-11-10 18:00:00',
        ]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
    }
    $this->actingAs($user)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 1)->where('pendingApprovalsCount', 2));
});

it('TC-36, BOOK-17, D-123, D-307: scope pasangan tepat untuk asisten (kalender) dan akun ganda (dashboard lama), pencabutan langsung tercermin', function () {
    $otherDoctor = Doctor::factory()->create();
    $otherBranch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $otherDoctor->id,
        'branch_id' => $otherBranch->id, 'status' => AssignmentStatus::Active]);
    foreach ([[$this->doctor, $this->branch], [$otherDoctor, $otherBranch], [$this->doctor, $otherBranch], [$otherDoctor, $this->branch]] as $index => [$doctor, $branch]) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'starts_at' => now()->addMinutes($index + 1), 'ends_at' => now()->addHour()]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
    }
    $dual = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()->assignRole('doctor');
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $dual->id, 'doctor_id' => $otherDoctor->id,
        'branch_id' => $otherBranch->id, 'status' => AssignmentStatus::Active]);
    $this->actingAs($dual)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 2));
    $this->actingAs($assistant)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistant-dashboard')->where('pendingApprovalsReminderCount', 2));
    DoctorAssistantAssignment::query()->whereIn('assistant_user_id', [$assistant->id, $dual->id])->where('doctor_id', $this->doctor->id)
        ->update(['status' => AssignmentStatus::Revoked]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistant-dashboard')->where('pendingApprovalsReminderCount', 1));
    $this->actingAs($dual)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 1));
});

it('D-123: praktik nonaktif dikeluarkan dari pengingat dokter', function (string $inactive) {
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->{$inactive}->update(['is_active' => false]);
    $this->actingAs($this->staff)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 0));
})->with(['doctor', 'branch', 'practice']);

it('D-123: user berizin tanpa scope mendapat nol tanpa memerlukan izin jadwal', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('appointments.manage');
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($user)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 0));
});

it('D-123: superadmin berizin menghitung praktik nonaktif dan sesi tanpa pasangan', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->doctor->update(['is_active' => false]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $session = AppointmentSession::factory()->create(['starts_at' => now(), 'ends_at' => now()->addHour()]);
    Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $this->actingAs($user)->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page
        ->component('staff/dashboard')->where('pendingApprovalsReminderCount', 2));
});

it('D-123: gerbang onboarding asisten tetap mendahului dashboard', function () {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id]);
    $this->actingAs($user)->get('/staff/dashboard')->assertRedirect(route('staff.onboarding.show', $assignment));
});
