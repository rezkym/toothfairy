<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\AssistantCalendarData;
use App\Support\RemainingPatientsAfterPassed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

// PK-38, D-536, D-539, D-561, D-635, D-698: kartu "perlu ditangani" jenis kedua (pasien Terdaftar, Terlambat, atau Menunggu yang tersisa
// setelah sesi lewat) di prop `needsAttention.appointments` dashboard petugas dan kalender asisten. Kontrak:
// project_doc/domains/04-booking/spec.md §4.13 butir 6 dan ui.md §2.7; aturan sesi lewat: project_doc/domains/05-queue/spec.md §Sisa pasien
// setelah sesi lewat. Harapan dari dokumen. Contoh tetap: sesi Senin, 10 November 2036 09.00–10.00 WIB; sekarang Rabu, 12 November 2036 08.00 WIB.
const REMAINING_NOTICE = 'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-12 01:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Sari']);
    $this->branch = Branch::factory()->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->makeSession = fn (array $attributes = [], ?Doctor $doctor = null, ?Branch $branch = null): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id, 'capacity' => 10,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00', ...$attributes,
    ]);
    $this->session = ($this->makeSession)();
    $this->queue = 0;
    $this->make = fn (AppointmentStatus $status = AppointmentStatus::Waiting, ?AppointmentSession $session = null, array $attributes = []): Appointment => Appointment::factory()->registered()
        ->for($session ?? $this->session, 'session')->create(['status' => $status, 'queue_number' => ++$this->queue, 'sort_order' => $this->queue, ...$attributes]);
    $this->card = fn (?User $user = null): array => $this->actingAs($user ?? $this->doctorUser)->get('/staff/dashboard')->assertOk()->inertiaProps()['needsAttention']['appointments'];
    $this->revoke = function (string $permission): void {
        $this->assistant->roles->each(fn ($assigned) => $assigned->revokePermissionTo($permission));
        $this->doctorUser->roles->each(fn ($assigned) => $assigned->revokePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assistant = $this->assistant->fresh();
        $this->doctorUser = $this->doctorUser->fresh();
    };
});

it('PK-38, D-698: baris pasien tersisa berisi persis kolom whitelist, dan teks Tidak Hadir dari server', function () {
    $patient = Patient::factory()->create(['name' => 'Budi Santoso', 'nik' => '3201010101010009', 'phone' => '6281234567890', 'address' => 'Jl. Rahasia 1']);
    $appointment = ($this->make)(AppointmentStatus::Waiting, null, ['patient_id' => $patient->id]);

    $card = ($this->card)($this->assistant);

    expect($card['total'])->toBe(1)->and($card['no_show_notice'])->toBe(REMAINING_NOTICE)
        ->and($card['rows'])->toBe([[
            'appointment_id' => $appointment->id, 'session_id' => $this->session->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'patient_name' => 'Budi Santoso', 'queue_number' => 1, 'status' => 'waiting', 'status_label' => 'Menunggu',
            'date' => '2036-11-10', 'date_label' => 'Senin, 10 November 2036', 'time_label' => '09.00–10.00 WIB',
            'doctor_name' => 'drg. Sari', 'branch_name' => 'Padang', 'can_reschedule' => true,
        ]]);
    $json = json_encode($card);
    expect($json)->not->toContain('3201010101010009')->not->toContain('6281234567890')->not->toContain('Jl. Rahasia')->not->toContain($patient->medical_record_number);
});

it('PK-38, D-561: hanya Terdaftar, Terlambat, dan Menunggu yang tampil', function (AppointmentStatus $status, bool $shown) {
    ($this->make)($status);

    expect(($this->card)()['total'])->toBe($shown ? 1 : 0);
})->with([
    'terdaftar' => [AppointmentStatus::Registered, true], 'terlambat' => [AppointmentStatus::Late, true], 'menunggu' => [AppointmentStatus::Waiting, true],
    'menunggu persetujuan' => [AppointmentStatus::PendingApproval, false], 'sedang diperiksa' => [AppointmentStatus::InService, false],
    'selesai' => [AppointmentStatus::Completed, false], 'tidak hadir' => [AppointmentStatus::NoShow, false],
    'dibatalkan' => [AppointmentStatus::Cancelled, false], 'ditolak' => [AppointmentStatus::Rejected, false],
]);

it('PK-38, D-635: sesi belum lewat (hari ini, besok, lintas tengah malam sebelum ends_at) atau Dibatalkan tidak tampil', function (string $case) {
    $session = match ($case) {
        'hari ini' => ($this->makeSession)(['starts_at' => '2036-11-11 17:00:00', 'ends_at' => '2036-11-11 18:00:00']), // Rabu 00.00–01.00 WIB
        'besok' => ($this->makeSession)(['starts_at' => '2036-11-13 02:00:00', 'ends_at' => '2036-11-13 03:00:00']),
        'lintas tengah malam' => ($this->makeSession)(['starts_at' => '2036-11-11 15:00:00', 'ends_at' => '2036-11-12 02:00:00']), // Selasa 22.00–Rabu 09.00 WIB
        'dibatalkan' => ($this->makeSession)(['state' => SessionState::Cancelled]),
    };
    ($this->make)(AppointmentStatus::Waiting, $session);

    expect(($this->card)()['rows'])->toBe([]);
})->with(['hari ini', 'besok', 'lintas tengah malam', 'dibatalkan']);

it('PK-38, D-635: baris keluar tepat saat hari sesi berakhir dan masuk tepat saat berakhir, di zona WITA dan WIT', function (string $zone) {
    $branch = Branch::factory()->create(['name' => 'Cabang '.$zone, 'timezone' => $zone]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    $session = ($this->makeSession)([
        'starts_at' => CarbonImmutable::parse('2036-11-10 08:00:00', $zone)->utc(), 'ends_at' => CarbonImmutable::parse('2036-11-10 09:00:00', $zone)->utc(),
    ], null, $branch);
    ($this->make)(AppointmentStatus::Registered, $session);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 23:59:59', $zone)->utc());
    expect(array_column(($this->card)()['rows'], 'session_id'))->not->toContain($session->id);
    $this->travelTo(CarbonImmutable::parse('2036-11-11 00:00:00', $zone)->utc());
    expect(array_column(($this->card)()['rows'], 'session_id'))->toContain($session->id);
})->with(['Asia/Makassar', 'Asia/Jayapura']);

it('PK-38, D-535: urut mulai sesi, lalu urutan antrean (sort_order), lalu id; paling banyak lima baris dan total menghitung semua', function () {
    $earlier = ($this->makeSession)(['starts_at' => '2036-11-09 02:00:00', 'ends_at' => '2036-11-09 03:00:00']);
    ($this->make)(AppointmentStatus::Registered, $this->session, ['queue_number' => 1, 'sort_order' => 5]);
    $b = ($this->make)(AppointmentStatus::Waiting, $this->session, ['queue_number' => 2, 'sort_order' => 1]);
    ($this->make)(AppointmentStatus::Late, $this->session, ['queue_number' => 3, 'sort_order' => 1]);
    $first = ($this->make)(AppointmentStatus::Waiting, $earlier, ['queue_number' => 1, 'sort_order' => 9]);
    ($this->make)(AppointmentStatus::Registered, $earlier, ['queue_number' => 2, 'sort_order' => 10]);
    ($this->make)(AppointmentStatus::Registered, $earlier, ['queue_number' => 3, 'sort_order' => 11]);
    ($this->make)(AppointmentStatus::Registered, $earlier, ['queue_number' => 4, 'sort_order' => 12]);

    $card = ($this->card)();

    expect(RemainingPatientsAfterPassed::LIMIT)->toBe(5)->and($card['total'])->toBe(7)->and(count($card['rows']))->toBe(5)
        ->and($card['rows'][0]['appointment_id'])->toBe($first->id)
        ->and(array_column(array_slice($card['rows'], 4), 'appointment_id'))->toBe([$b->id]);
});

it('PK-38, D-535: dalam satu sesi urut sort_order lalu id', function () {
    $a = ($this->make)(AppointmentStatus::Registered, null, ['queue_number' => 1, 'sort_order' => 3]);
    $b = ($this->make)(AppointmentStatus::Waiting, null, ['queue_number' => 2, 'sort_order' => 1]);
    $c = ($this->make)(AppointmentStatus::Late, null, ['queue_number' => 3, 'sort_order' => 1]);

    expect(array_column(($this->card)()['rows'], 'appointment_id'))->toBe([$b->id, $c->id, $a->id]);
});

it('PK-38, D-561: baris keluar setelah pasien ditandai Tidak Hadir', function () {
    $appointment = ($this->make)(AppointmentStatus::Registered);
    $keep = ($this->make)(AppointmentStatus::Waiting);

    $this->actingAs($this->assistant)->post(route('staff.appointments.no-show', $appointment), ['whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();

    expect(array_column(($this->card)($this->assistant)['rows'], 'appointment_id'))->toBe([$keep->id]);
});

it('PK-38, D-561: baris keluar setelah pasien dipindah jadwal', function () {
    $appointment = ($this->make)(AppointmentStatus::Waiting);
    $target = ($this->makeSession)(['starts_at' => '2036-11-14 02:00:00', 'ends_at' => '2036-11-14 03:00:00']);

    $this->actingAs($this->assistant)->postJson(route('staff.appointments.reschedule', $appointment), ['whatsapp_send' => false, 'appointment_session_id' => $target->id, 'reason' => 'Sesi sudah lewat'])->assertCreated();

    expect(($this->card)($this->assistant)['rows'])->toBe([])->and(($this->card)($this->assistant)['total'])->toBe(0);
});

it('PK-38, D-698: lingkup antrean: praktik dokter lain tidak tampil; asisten tanpa penugasan ke dokter itu tidak melihat barisnya', function () {
    $other = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $other->id, 'branch_id' => $this->branch->id]);
    $foreign = ($this->makeSession)(doctor: $other);
    $foreignAppointment = ($this->make)(AppointmentStatus::Waiting, $foreign, ['patient_id' => Patient::factory()->create(['name' => 'Pasien Dokter Lain'])->id]);
    $own = ($this->make)(AppointmentStatus::Waiting);

    $card = ($this->card)($this->assistant);

    expect(array_column($card['rows'], 'appointment_id'))->toBe([$own->id])->and($card['total'])->toBe(1)
        ->and(json_encode($card))->not->toContain('Pasien Dokter Lain')->not->toContain((string) $foreignAppointment->reference_number);
});

it('PK-38, D-698: tanpa queue.manage kunci appointments tidak dikirim dan nama pasien tidak ada di prop; sessions tetap bila punya schedules.manage', function () {
    $patient = Patient::factory()->create(['name' => 'Rahasia Pasien']);
    ($this->make)(AppointmentStatus::Waiting, null, ['patient_id' => $patient->id]);
    ($this->revoke)('queue.manage');

    $props = $this->actingAs($this->assistant)->get('/staff/dashboard')->assertOk()->inertiaProps();

    expect($props['needsAttention'])->not->toHaveKey('appointments')->toHaveKey('sessions')
        ->and(json_encode($props['needsAttention']))->not->toContain('Rahasia Pasien');
});

it('PK-38, D-698: tanpa queue.manage dan tanpa schedules.manage kunci needsAttention tidak ada', function () {
    ($this->make)(AppointmentStatus::Waiting);
    ($this->revoke)('queue.manage');
    ($this->revoke)('schedules.manage');

    expect($this->actingAs($this->assistant)->get('/staff/dashboard')->assertOk()->inertiaProps())->not->toHaveKey('needsAttention');
});

// Dashboard petugas (dokter): jenis pasien tersisa tetap bagi pemegang queue.manage walau tanpa schedules.manage. Di kalender asisten kartu
// hanya bagi pemegang schedules.manage (project_doc/domains/08-assistant-calendar/spec.md §4.14 butir 4; Calendar/AssistantCalendarNeedsAttentionTest.php).
it('PK-38, D-698: pemegang queue.manage tanpa schedules.manage hanya menerima needsAttention.appointments di dashboard petugas', function () {
    ($this->make)(AppointmentStatus::Waiting);
    ($this->revoke)('schedules.manage');

    $needsAttention = $this->actingAs($this->doctorUser)->get('/staff/dashboard')->assertOk()->inertiaProps()['needsAttention'];

    expect(array_keys($needsAttention))->toBe(['appointments'])->and($needsAttention['appointments']['total'])->toBe(1);
});

it('PK-38, D-266, D-698: baris hanya untuk yang boleh menjalankan antrean praktik itu, dan can_reschedule sama dengan Policy rescheduleForStaff', function () {
    $appointment = ($this->make)(AppointmentStatus::Waiting);
    $otherBranch = Branch::factory()->create();
    $users = [
        'asisten' => $this->assistant, 'dokter murni' => $this->doctorUser,
        'admin cabang sendiri' => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
        'admin cabang lain' => User::factory()->adminOf($otherBranch)->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        'asisten dokter lain' => User::factory()->assistantOf(User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole(), $this->branch)->withCurrentConsent()->create(),
    ];

    foreach ($users as $label => $user) {
        $rows = ($this->card)($user)['rows'];
        $visible = Gate::forUser($user)->allows('markNoShow', $appointment);
        expect(count($rows))->toBe($visible ? 1 : 0, $label);
        if ($visible) {
            expect($rows[0]['can_reschedule'])->toBe(Gate::forUser($user)->allows('rescheduleForStaff', $appointment), $label);
        }
    }
    expect(($this->card)($this->doctorUser)['rows'][0]['can_reschedule'])->toBeFalse()->and(($this->card)($this->assistant)['rows'][0]['can_reschedule'])->toBeTrue();
});

it('PK-38, D-698: pasien dengan pengganti menunggu persetujuan tampil tanpa Pindah jadwal', function () {
    $waiting = ($this->make)(AppointmentStatus::Waiting);
    $target = ($this->makeSession)(['starts_at' => '2036-11-14 02:00:00', 'ends_at' => '2036-11-14 03:00:00']);
    Appointment::factory()->pendingApproval()->for($target, 'session')->create(['patient_id' => $waiting->patient_id, 'rescheduled_from_appointment_id' => $waiting->id]);

    $row = ($this->card)($this->assistant)['rows'][0];

    expect($row['appointment_id'])->toBe($waiting->id)->and($row['can_reschedule'])->toBeFalse();
});

it('PK-38, NFR-08: jenis kedua memakai satu query (baris dan total sekaligus) berapa pun jumlah pasien', function () {
    $admin = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    ($this->make)(AppointmentStatus::Waiting);
    foreach (range(1, 8) as $index) {
        ($this->make)(AppointmentStatus::Registered, ($this->makeSession)(['starts_at' => CarbonImmutable::parse('2036-11-01 02:00:00', 'UTC')->addDays($index), 'ends_at' => CarbonImmutable::parse('2036-11-01 03:00:00', 'UTC')->addDays($index)]));
    }
    ($this->card)($admin); // hangatkan izin dan middleware

    DB::enableQueryLog();
    DB::flushQueryLog();
    $built = app(RemainingPatientsAfterPassed::class)->build($admin);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(count($queries))->toBe(1)->and($built['total'])->toBe(9)->and(count($built['rows']))->toBe(5);
});

it('PK-38, NFR-08, D-311: anggaran query kalender asisten tetap (halaman paling banyak 14, data 12) dengan kedua jenis kartu terisi lebih dari lima baris', function () {
    $assistant = $this->assistant;
    foreach (range(1, 7) as $index) {
        ($this->make)(AppointmentStatus::Waiting, ($this->makeSession)(['starts_at' => CarbonImmutable::parse('2036-11-01 02:00:00', 'UTC')->addDays($index), 'ends_at' => CarbonImmutable::parse('2036-11-01 03:00:00', 'UTC')->addDays($index)]));
    }
    $this->actingAs($assistant)->get('/staff/dashboard')->assertOk(); // hangatkan izin dan middleware

    DB::enableQueryLog();
    DB::flushQueryLog();
    $props = $this->get('/staff/dashboard')->assertOk()->inertiaProps();
    $page = count(DB::getQueryLog());
    DB::flushQueryLog();
    $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
    $request->setUserResolver(fn () => $assistant)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
    app(AssistantCalendarData::class)->build($assistant, $request);
    $data = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($props['needsAttention']['appointments']['total'])->toBe(7)->and($page)->toBeLessThanOrEqual(14)->and($data)->toBeLessThanOrEqual(12);
});

it('PK-38, D-698: kalender asisten dan dashboard petugas memuat isi baris yang sama', function () {
    ($this->make)(AppointmentStatus::Late);

    $viaCalendar = ($this->card)($this->assistant);
    $viaDashboard = ($this->card)($this->doctorUser);

    expect(array_diff_key($viaCalendar['rows'][0], ['can_reschedule' => 1]))->toBe(array_diff_key($viaDashboard['rows'][0], ['can_reschedule' => 1]))
        ->and($viaCalendar['no_show_notice'])->toBe($viaDashboard['no_show_notice']);
});
