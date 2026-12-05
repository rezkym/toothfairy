<?php

use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
});

it('D-121: GET persetujuan mewajibkan login', function () {
    $this->get('/staff/approvals')->assertRedirect(route('login'));
});

it('D-62/64/121: gerbang password dan consent berlaku pada daftar', function (string $gate) {
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->get('/staff/approvals')->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent']);

it('D-121: permission appointments.manage wajib termasuk superadmin', function (string $role) {
    Role::findByName($role)->revokePermissionTo('appointments.manage');
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $this->actingAs($user)->get('/staff/approvals')->assertForbidden();
})->with(['patient', 'admin', 'superadmin']);

it('BOOK-14/17, DL-32, D-121, D-286: props daftar dan sheet hanya whitelist dengan kuota dan riwayat', function () {
    $appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Cancelled]);
    $later = AppointmentEvent::factory()->create([
        'appointment_id' => $appointment->id, 'event_type' => 'reordered', 'from_status' => null, 'to_status' => null,
        'from_sort_order' => 2, 'to_sort_order' => 1, 'reason' => 'Koreksi urutan', 'occurred_at' => now()->subMinute(),
    ]);
    $event = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'occurred_at' => now()->subMinutes(2)]);
    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/approvals/index')
        ->where('filters', ['doctor_id' => null, 'branch_id' => null, 'date' => null, 'q' => null])
        ->where('doctors', [['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name,
            'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => 'Asia/Jakarta']]]])
        ->where('approvals.data', [[
            'id' => $appointment->id, 'reference_number' => $appointment->reference_number,
            'source' => 'online', 'source_label' => 'Online', 'status' => 'pending_approval', 'status_label' => 'Menunggu Persetujuan',
            'created_at' => '2036-11-10T01:00:00.000000Z', 'is_priority' => true, 'original_ended' => null,
            'patient' => ['id' => $appointment->patient_id, 'name' => $appointment->patient->name, 'medical_record_number' => $appointment->patient->medical_record_number],
            'session' => ['id' => $this->session->id, 'doctor_id' => $this->doctor->id, 'doctor_name' => $this->doctor->display_name,
                'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'branch_timezone' => 'Asia/Jakarta',
                'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
                'state' => 'open', 'state_label' => 'Dibuka', 'capacity' => 5, 'filled_capacity' => 2, 'remaining_capacity' => 3,
                'is_running' => true, 'is_finished' => false],
            'events' => [
                ['id' => $event->id, 'event_type' => 'status_changed', 'event_type_label' => 'Status berubah',
                    'from_status' => null, 'from_status_label' => null, 'to_status' => 'pending_approval', 'to_status_label' => 'Menunggu Persetujuan',
                    'from_sort_order' => null, 'to_sort_order' => null, 'reason' => null, 'occurred_at' => '2036-11-10T00:58:00.000000Z'],
                ['id' => $later->id, 'event_type' => 'reordered', 'event_type_label' => 'Urutan diubah',
                    'from_status' => null, 'from_status_label' => null, 'to_status' => null, 'to_status_label' => null,
                    'from_sort_order' => 2, 'to_sort_order' => 1, 'reason' => 'Koreksi urutan', 'occurred_at' => '2036-11-10T00:59:00.000000Z'],
            ],
        ]])->where('approvals.meta.total', 1)->where('approvals.meta.per_page', ListPagination::PER_PAGE)
        ->has('approvals.links')->where('pendingApprovalsCount', 1));
    expect(route('staff.approvals.index', absolute: false))->toBe('/staff/approvals');
});

it('D-121: daftar hanya pending tanpa mensyaratkan permission jadwal', function () {
    Role::findByName('doctor')->revokePermissionTo('schedules.manage');
    $pending = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    foreach (AppointmentStatus::cases() as $status) {
        if ($status !== AppointmentStatus::PendingApproval) {
            Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'status' => $status]);
        }
    }
    $this->actingAs($this->staff)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('doctors', 1)->has('approvals.data', 1)->where('approvals.data.0.id', $pending->id)->where('pendingApprovalsCount', 1));
});

it('TC-36, D-121: scope asisten memakai pasangan tepat bukan silang dokter cabang', function () {
    $otherDoctor = Doctor::factory()->create();
    $otherBranch = Branch::factory()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $otherDoctor->id,
        'branch_id' => $otherBranch->id, 'status' => AssignmentStatus::Active]);
    $ids = [];
    foreach ([[$this->doctor, $this->branch], [$otherDoctor, $otherBranch], [$this->doctor, $otherBranch], [$otherDoctor, $this->branch]] as $index => [$doctor, $branch]) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'starts_at' => now()->addHours($index + 1), 'ends_at' => now()->addHours($index + 2)]);
        $ids[] = Appointment::factory()->create(['appointment_session_id' => $session->id])->id;
    }
    $this->actingAs($assistant)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->where('approvals.data', fn ($rows) => $rows->pluck('id')->all() === array_slice($ids, 0, 2))
        ->where('pendingApprovalsCount', 2)->has('doctors', 2));
});

it('D-121: praktik nonaktif tidak masuk daftar opsi atau count', function (string $inactive) {
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->{$inactive}->update(['is_active' => false]);
    $this->actingAs($this->staff)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 0)->has('doctors', 0)->where('pendingApprovalsCount', 0));
})->with(['doctor', 'branch', 'practice']);

it('D-121: pencabutan assignment langsung menghilangkan data dan count tanpa merusak scope lain', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($assistant)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 1));
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->where('doctor_id', $this->doctor->id)
        ->update(['status' => AssignmentStatus::Revoked]);
    $this->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page->has('approvals.data', 0)->where('pendingApprovalsCount', 0));
});

it('D-121: user berizin tanpa scope mendapat daftar kosong', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('appointments.manage');
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($user)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 0)->has('doctors', 0)->where('pendingApprovalsCount', 0));
});

it('D-120/121: superadmin melihat pending pada praktik nonaktif dan sesi tanpa pasangan', function () {
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('superadmin');
    $this->doctor->update(['is_active' => false]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $other = Appointment::factory()->create();
    $this->actingAs($admin)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 2)->where('pendingApprovalsCount', 2)->has('doctors', 1));
    $this->get('/staff/approvals?doctor_id='.$other->session->doctor_id)->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 1)->where('approvals.data.0.id', $other->id)->where('pendingApprovalsCount', 2));
});

it('D-121: filter doctor branch di luar scope atau tidak ada mendapat 404', function (string $field) {
    $id = $field === 'doctor_id' ? Doctor::factory()->create()->id : Branch::factory()->create()->id;
    $this->actingAs($this->staff)->get('/staff/approvals?'.$field.'='.$id)->assertNotFound();
    $this->get('/staff/approvals?'.$field.'=99999999')->assertNotFound();
})->with(['doctor_id', 'branch_id']);

it('D-121: format filter tidak sah mendapat 422', function (array $filters, string $field) {
    $this->actingAs($this->staff)->getJson('/staff/approvals?'.http_build_query($filters))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    [['date' => '2036-02-30'], 'date'], [['date' => '10/11/2036'], 'date'],
    [['doctor_id' => 'abc'], 'doctor_id'], [['branch_id' => '1.5'], 'branch_id'],
]);

it('D-121: tanggal difilter menurut starts_at lokal cabang dengan batas tengah malam', function () {
    $ids = [];
    foreach (['Asia/Jakarta', 'Asia/Jayapura'] as $timezone) {
        $branch = Branch::factory()->create(['timezone' => $timezone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        $midnight = CarbonImmutable::parse('2036-11-11 00:00:00', $timezone)->utc();
        foreach ([$midnight->subSecond(), $midnight, $midnight->addDay()->subSecond(), $midnight->addDay()] as $index => $start) {
            $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id,
                'starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
            $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);
            if ($index === 1 || $index === 2) {
                $ids[] = $appointment->id;
            }
        }
    }
    $this->actingAs($this->staff)->get('/staff/approvals?date=2036-11-11')->assertInertia(fn (Assert $page) => $page
        ->where('filters.date', '2036-11-11')->has('approvals.data', 4)
        ->where('approvals.data', fn ($rows) => $rows->pluck('id')->sort()->values()->all() === collect($ids)->sort()->values()->all())
        ->where('pendingApprovalsCount', 8));
    $this->get('/staff/approvals?date=2036-11-11&doctor_id='.$this->doctor->id.'&branch_id='.$branch->id)
        ->assertInertia(fn (Assert $page) => $page->has('approvals.data', 2)->where('filters.branch_id', $branch->id)->where('filters.doctor_id', $this->doctor->id));
});

it('BOOK-17, D-121: prioritas hari ini atau berjalan lintas tengah malam di atas lalu awal sesi dan pengajuan', function () {
    $this->session->update(['starts_at' => '2036-11-15 01:00:00', 'ends_at' => '2036-11-15 02:00:00']);
    $this->travelTo(CarbonImmutable::parse('2036-11-09 17:10:00', 'UTC'));
    $ids = [];
    foreach ([['2036-11-08 01:00', '2036-11-08 02:00'], ['2036-11-11 01:00', '2036-11-11 02:00'],
        ['2036-11-10 01:00', '2036-11-10 02:00'], ['2036-11-09 16:50', '2036-11-09 17:30']] as $times) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => $times[0], 'ends_at' => $times[1]]);
        $ids[] = Appointment::factory()->create(['appointment_session_id' => $session->id])->id;
    }
    $earlier = Appointment::factory()->create(['appointment_session_id' => $session->id, 'created_at' => now()->subHour()]);
    $this->actingAs($this->staff)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->where('approvals.data', fn ($rows) => $rows->pluck('id')->all() === [$earlier->id, $ids[3], $ids[2], $ids[0], $ids[1]])
        ->where('approvals.data.0.is_priority', true)->where('approvals.data.0.session.is_running', true)
        ->where('approvals.data.2.is_priority', true)->where('approvals.data.3.is_priority', false));
});

it('D-121: pending pada sesi closed cancelled dan selesai tetap tampil', function () {
    foreach (['closed', 'cancelled', 'open'] as $index => $state) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => now()->subDays($index + 1), 'ends_at' => now()->subDays($index + 1)->addHour(), 'state' => $state]);
        Appointment::factory()->create(['appointment_session_id' => $session->id]);
    }
    $this->actingAs($this->staff)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 3)->where('pendingApprovalsCount', 3)->where('approvals.data.0.session.is_finished', true));
});

it('D-121, D-286: pagination 10 per halaman menyimpan filter dan count sidebar tidak mengikuti page', function () {
    Appointment::factory()->count(ListPagination::PER_PAGE + 1)->create(['appointment_session_id' => $this->session->id]);
    $this->actingAs($this->staff)->get('/staff/approvals?branch_id='.$this->branch->id)->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', ListPagination::PER_PAGE)->where('approvals.meta.total', ListPagination::PER_PAGE + 1)->where('approvals.meta.last_page', 2)
        ->where('approvals.links.next', fn ($url) => str_contains($url, 'branch_id='.$this->branch->id) && str_contains($url, 'page=2'))
        ->where('pendingApprovalsCount', ListPagination::PER_PAGE + 1));
    $this->get('/staff/approvals?branch_id='.$this->branch->id.'&page=2')->assertInertia(fn (Assert $page) => $page
        ->has('approvals.data', 1)->where('approvals.meta.current_page', 2)->where('pendingApprovalsCount', ListPagination::PER_PAGE + 1));
});

it('D-121, DL-40: relasi eager loaded dan jumlah query tetap saat baris sesi pasien dan event bertambah', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();
    AppointmentEvent::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $this->session->id])->id]);
    // Cache permission Spatie diisi sekali; yang dibandingkan adalah biaya per baris setelah inisialisasi.
    $this->actingAs($this->staff)->get('/staff/approvals')->assertOk();
    $measure = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($this->staff->fresh())->get('/staff/approvals')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $first = $measure();
    foreach (range(1, 4) as $index) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => now()->addHours($index), 'ends_at' => now()->addHours($index + 1)]);
        AppointmentEvent::factory()->create(['appointment_id' => Appointment::factory()->create(['appointment_session_id' => $session->id])->id]);
    }
    expect($measure())->toBe($first);
});
