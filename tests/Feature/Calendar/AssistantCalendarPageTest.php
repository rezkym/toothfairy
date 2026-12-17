<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\AssistantCalendarData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

// domains/08-assistant-calendar/backend.md §5 (props halaman) (D-306..D-312). Harapan diambil dari kontrak, bukan dari kode.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC')); // 08.00 WIB
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->makeSession = fn (array $attributes = [], ?Doctor $doctor = null, ?Branch $branch = null): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'branch_id' => ($branch ?? $this->branch)->id, 'capacity' => 5, ...$attributes,
    ]);
    // Praktik + penugasan asisten untuk dokter lain di cabang tertentu.
    $this->addPractice = function (?string $name = null, ?Branch $branch = null): Doctor {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        $doctor->update(['display_name' => $name ?? 'drg. Lain '.$doctor->id]);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => ($branch ?? $this->branch)->id]);
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $this->assistant->id, 'doctor_id' => $doctor->id, 'branch_id' => ($branch ?? $this->branch)->id,
            'status' => 'active', 'configured_at' => now(),
        ]);

        return $doctor;
    };
    $this->calendar = fn (string $query = '') => $this->actingAs($this->assistant)->get('/staff/dashboard'.$query)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/assistant-dashboard', false))->inertiaProps();
});

it('D-307: asisten murni melihat staff/assistant-dashboard dengan props kontrak', function () {
    $this->actingAs($this->assistant)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/assistant-dashboard', false)
        ->has('pendingApprovalsReminderCount')->has('calendarFilters')->has('calendarDoctors')->has('familyRelationships')->has('calendar')
        ->missing('dashboardCounts')->missing('todaySessions')->missing('handledDoctors')->missing('nextQueueSessionId'));
});

it('D-307: dokter, admin, superadmin, dan akun ganda tetap melihat staff/dashboard lama dengan props lama', function () {
    $adminUser = User::factory()->adminOf($this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $doctorAssistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant', 'doctor');
    $adminAssistant = User::factory()->adminOf($this->branch)->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()->assignRole('assistant');
    foreach ([$this->doctorUser, $adminUser, $superadmin, $doctorAssistant, $adminAssistant] as $user) {
        $this->actingAs($user)->get('/staff/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/dashboard', false)
            ->has('dashboardCounts')->has('todaySessions')->has('handledDoctors')->has('nextQueueSessionId')->has('pendingApprovalsReminderCount')
            ->missing('calendar')->missing('calendarFilters'));
    }
});

it('D-307: varian lama mengabaikan query kalender', function () {
    $this->actingAs($this->doctorUser)->get('/staff/dashboard?date=bukan-tanggal&view=bulan&doctor_id=abc')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/dashboard', false));
});

it('domains/08-assistant-calendar/backend.md §5: props bawaan, filter dokter, opsi hubungan keluarga tanpa self, dan sesi hari ini', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $props = ($this->calendar)();
    expect($props['calendarFilters'])->toBe(['date' => '2036-11-10', 'view' => 'day', 'doctor_id' => null])
        ->and($props['calendarDoctors'])->toBe([[
            'id' => $this->doctor->id, 'display_name' => 'drg. Rina',
            'branches' => [['id' => $this->branch->id, 'name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']],
        ]])
        ->and(array_column($props['familyRelationships'], 'value'))->not->toContain('self')->not->toBeEmpty()
        ->and($props['pendingApprovalsReminderCount'])->toBe(0)
        ->and($props['calendar']['timezone'])->toBe('Asia/Jakarta')
        ->and($props['calendar']['today'])->toBe('2036-11-10')
        ->and($props['calendar']['axis'])->toBe(['start_hour' => 9, 'end_hour' => 10])
        ->and($props['calendar']['appointment_count'])->toBe(0)
        ->and($props['calendar']['columns'])->toHaveCount(1);
    $column = $props['calendar']['columns'][0];
    expect($column)->toMatchArray(['key' => 'doctor-'.$this->doctor->id, 'date' => '2036-11-10', 'doctor' => ['id' => $this->doctor->id, 'display_name' => 'drg. Rina'], 'patient_count' => 0, 'exceptions' => []])
        ->and($column['sessions'])->toBe([[
            'id' => $session->id, 'doctor_name' => 'drg. Rina',
            'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T02:00:00.000000Z', 'ends_at' => '2036-11-10T03:00:00.000000Z',
            'start_minute' => 540, 'end_minute' => 600, 'continues_before' => false, 'continues_after' => false,
            'state' => 'open', 'state_label' => 'Dibuka', 'is_running' => false,
            'capacity' => 5, 'filled_capacity' => 0, 'remaining_capacity' => 5, 'delay_minutes' => null, 'past_hours_unserved_count' => null,
            'walk_in' => ['available' => true, 'reason' => null],
            // D-315/D-316 (v2): tujuan pindah, izin urut ulang sesi, dan daftar pending ikut dikirim.
            'move_target' => ['available' => true, 'reason' => null], 'can_reorder' => true,
            'appointments' => [], 'pending_appointments' => [],
        ]]);
});

it('D-311: bookingRules identik dengan WalkInController::create (batas pembatalan mandiri dari config)', function () {
    config(['clinic.self_cancellation_cutoff_minutes' => 45]);
    $props = ($this->calendar)();
    expect($props['bookingRules'])->toBe(['self_cancellation_cutoff_minutes' => 45]);
    $walkIn = $this->get('/staff/walk-in/create')->assertOk()->inertiaProps();
    expect($props['bookingRules'])->toBe($walkIn['bookingRules']);
});

it('domains/08-assistant-calendar/backend.md §5: tanpa sesi sumbu bawaan 8–17, kolom per dokter urut doctor_id tetap ada, tanpa dokter kolom kosong', function () {
    $second = ($this->addPractice)('drg. Budi');
    $props = ($this->calendar)();
    expect($props['calendar']['axis'])->toBe(['start_hour' => 8, 'end_hour' => 17])
        ->and(array_column($props['calendar']['columns'], 'key'))->toBe(['doctor-'.$this->doctor->id, 'doctor-'.$second->id])
        ->and(array_column($props['calendarDoctors'], 'id'))->toBe([$this->doctor->id, $second->id])
        ->and($props['calendar']['columns'][0]['sessions'])->toBe([]);
    // Semua praktik asisten ini nonaktif: penugasan masih aktif (tanpa pindah ke onboarding), tetapi tidak ada dokter dalam scope.
    Doctor::query()->update(['is_active' => false]);
    $props = ($this->calendar)();
    expect($props['calendar']['columns'])->toBe([])->and($props['calendarDoctors'])->toBe([])
        ->and($props['calendar']['timezone'])->toBe(config('clinic.timezone'))
        ->and($props['calendar']['axis'])->toBe(['start_hour' => 8, 'end_hour' => 17]);
});

it('domains/08-assistant-calendar/backend.md §5: sumbu mengikuti floor sesi paling awal dan ceil sesi paling akhir di semua kolom', function () {
    ($this->makeSession)(['starts_at' => '2036-11-10 01:30:00', 'ends_at' => '2036-11-10 02:15:00']); // 08.30–09.15
    $second = ($this->addPractice)();
    ($this->makeSession)(['starts_at' => '2036-11-10 06:00:00', 'ends_at' => '2036-11-10 09:10:00'], $second); // 13.00–16.10
    expect(($this->calendar)()['calendar']['axis'])->toBe(['start_hour' => 8, 'end_hour' => 17]);
    ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00']);
    AppointmentSession::query()->where('starts_at', '2036-11-10 01:30:00')->update(['starts_at' => '2036-11-10 03:20:00']); // 10.20
    AppointmentSession::query()->where('ends_at', '2036-11-10 09:10:00')->update(['ends_at' => '2036-11-10 07:30:00']); // 14.30
    expect(($this->calendar)()['calendar']['axis'])->toBe(['start_hour' => 10, 'end_hour' => 15]);
});

it('D-317 (i), D-315: kotak urut sort_order lalu id, hanya status baris antrean, pending terpisah, label sumber pendek, tanpa data pribadi', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $make = fn (AppointmentStatus $status, ?int $queue, string $name, ?int $sort = null): Appointment => Appointment::factory()->registered()->for($session, 'session')->create([
        'status' => $status, 'queue_number' => $queue, 'sort_order' => $sort,
        'patient_id' => Patient::factory()->create(['name' => $name, 'nik' => sprintf('32010101010100%02d', Patient::query()->count() + 1), 'address' => 'Jl. Rahasia 1', 'birth_date' => '1990-01-01'])->id,
    ]);
    // D-317 (i): sort_order berbeda dari queue_number agar urutan terbukti mengikuti sort_order; nomor yang tampil tetap queue_number.
    $third = $make(AppointmentStatus::Waiting, 3, 'Pasien C', 1);
    $first = $make(AppointmentStatus::Completed, 1, 'Pasien A', 2);
    $second = $make(AppointmentStatus::Late, 2, 'Pasien B', 3);
    $fourth = $make(AppointmentStatus::NoShow, 4, 'Pasien D', 4);
    $inService = $make(AppointmentStatus::InService, 5, 'Pasien F', 5);
    $pending = $make(AppointmentStatus::PendingApproval, null, 'Menunggu');
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled] as $hidden) {
        $make($hidden, null, 'Disembunyikan '.$hidden->value);
    }
    $props = ($this->calendar)();
    $cards = $props['calendar']['columns'][0]['sessions'][0]['appointments'];
    expect(array_column($cards, 'id'))->toBe([$third->id, $first->id, $second->id, $fourth->id, $inService->id])
        ->and(array_column($cards, 'status'))->toBe(['waiting', 'completed', 'late', 'no_show', 'in_service'])
        ->and(array_column($cards, 'queue_number'))->toBe([3, 1, 2, 4, 5])
        ->and($cards[1])->toBe([
            'id' => $first->id, 'is_pending' => false, 'queue_number' => 1, 'sort_order' => 2,
            'patient_name' => 'Pasien A', 'medical_record_number' => $first->patient->medical_record_number,
            'status' => 'completed', 'status_label' => 'Selesai', 'source' => 'offline', 'source_label' => 'Langsung (petugas)', 'source_short_label' => 'Langsung',
            'can_reorder' => false, 'can_reschedule' => false, 'can_drag' => false,
        ])
        // D-315: pending_approval kini dikirim, tetapi hanya di pending_appointments; rejected/cancelled tetap tidak dikirim.
        ->and(array_column($props['calendar']['columns'][0]['sessions'][0]['pending_appointments'], 'id'))->toBe([$pending->id])
        ->and($props['calendar']['appointment_count'])->toBe(5)->and($props['calendar']['columns'][0]['patient_count'])->toBe(5)
        // filled_capacity memakai scope consumingCapacity: pending_approval ikut; rejected, cancelled, dan (D-639) no_show tidak (domains/08-assistant-calendar/backend.md §5; domains/04-booking/spec.md §4.3 butir 5). Kartu no_show tetap tampil.
        ->and($props['calendar']['columns'][0]['sessions'][0]['filled_capacity'])->toBe(5)
        ->and($props['calendar']['columns'][0]['sessions'][0]['remaining_capacity'])->toBe(0);
    $online = Appointment::factory()->pendingApproval()->for($session, 'session')->create(['status' => AppointmentStatus::Registered, 'queue_number' => 6, 'sort_order' => 6]);
    $card = collect(($this->calendar)()['calendar']['columns'][0]['sessions'][0]['appointments'])->firstWhere('id', $online->id);
    expect($card['source'])->toBe('online')->and($card['source_label'])->toBe('Online')->and($card['source_short_label'])->toBe('Online');
});

it('D-128, D-132: respons kalender tidak memuat NIK, HP, e-mail, alamat, tanggal lahir, atau akun', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $patient = Patient::factory()->create(['nik' => '3201010101010001', 'address' => 'Jl. Rahasia 1', 'birth_date' => '1990-01-01']);
    Appointment::factory()->registered()->for($session, 'session')->create(['patient_id' => $patient->id]);
    $json = json_encode(($this->calendar)()['calendar']);
    $keys = [];
    $decoded = json_decode($json, true);
    array_walk_recursive($decoded, function ($value, $key) use (&$keys): void {
        $keys[] = $key;
    });
    foreach (['nik', 'phone', 'email', 'address', 'birth_date', 'account_user_id', 'reference_number', 'cancellation_reason', 'rejection_reason'] as $forbidden) {
        expect($keys)->not->toContain($forbidden);
    }
    expect($json)->not->toContain($patient->phone)->not->toContain('3201010101010001')->not->toContain('Jl. Rahasia')->not->toContain('1990-01-01');
});

it('D-311 (2): dokter, cabang, dan sesi di luar scope atau sesi cancelled tidak terlihat', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00', 'state' => SessionState::Cancelled]);
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]); // praktik tanpa penugasan asisten ini
    ($this->makeSession)(['starts_at' => '2036-11-10 06:00:00', 'ends_at' => '2036-11-10 07:00:00'], null, $otherBranch);
    $foreign = DoctorBranch::factory()->create();
    AppointmentSession::factory()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id, 'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $props = ($this->calendar)();
    expect(array_column($props['calendar']['columns'], 'key'))->toBe(['doctor-'.$this->doctor->id])
        ->and(array_column($props['calendar']['columns'][0]['sessions'], 'id'))->toBe([$session->id])
        ->and(array_column($props['calendarDoctors'], 'id'))->toBe([$this->doctor->id]);
});

it('D-311 (1): sesi lintas tengah malam tampil di dua hari dengan blok terpotong dan penanda berlanjut', function () {
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 15:00:00', 'ends_at' => '2036-11-10 19:00:00']); // 22.00–02.00 WIB
    Appointment::factory()->registered()->for($session, 'session')->create();
    $day10 = ($this->calendar)('?date=2036-11-10')['calendar'];
    $day11 = ($this->calendar)('?date=2036-11-11')['calendar'];
    $day12 = ($this->calendar)('?date=2036-11-12')['calendar'];
    $day9 = ($this->calendar)('?date=2036-11-09')['calendar'];
    expect($day10['columns'][0]['sessions'][0])->toMatchArray(['id' => $session->id, 'start_minute' => 1320, 'end_minute' => 1440, 'continues_before' => false, 'continues_after' => true])
        ->and($day11['columns'][0]['sessions'][0])->toMatchArray(['id' => $session->id, 'start_minute' => 0, 'end_minute' => 120, 'continues_before' => true, 'continues_after' => false])
        ->and($day10['axis'])->toBe(['start_hour' => 22, 'end_hour' => 24])->and($day11['axis'])->toBe(['start_hour' => 0, 'end_hour' => 2])
        ->and($day10['appointment_count'])->toBe(1)->and($day11['appointment_count'])->toBe(1)
        ->and($day12['columns'][0]['sessions'])->toBe([])->and($day9['columns'][0]['sessions'])->toBe([]);
    // Batas: awal hari inklusif, tengah malam berikutnya eksklusif.
    AppointmentSession::query()->whereKey($session->id)->update(['starts_at' => '2036-11-10 17:00:00', 'ends_at' => '2036-11-10 18:00:00']); // 00.00–01.00 WIB tanggal 11
    expect(($this->calendar)('?date=2036-11-10')['calendar']['columns'][0]['sessions'])->toBe([])
        ->and(($this->calendar)('?date=2036-11-11')['calendar']['columns'][0]['sessions'][0])->toMatchArray(['start_minute' => 0, 'end_minute' => 60, 'continues_before' => false]);
    AppointmentSession::query()->whereKey($session->id)->update(['starts_at' => '2036-11-10 16:00:00', 'ends_at' => '2036-11-10 17:00:00']); // berakhir tepat 00.00 WIB
    expect(($this->calendar)('?date=2036-11-10')['calendar']['columns'][0]['sessions'][0])->toMatchArray(['start_minute' => 1380, 'end_minute' => 1440, 'continues_after' => false])
        ->and(($this->calendar)('?date=2036-11-11')['calendar']['columns'][0]['sessions'])->toBe([]);
});

it('D-311 (1): zona sumbu = cabang pertama menurut branch_id; sesi cabang lain diposisikan di zona sumbu dan membawa zona sendiri', function () {
    $east = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Jayapura']); // WIT, UTC+9; id lebih besar dari cabang Jakarta
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $east->id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $east->id, 'status' => 'active', 'configured_at' => now()]);
    $morning = ($this->makeSession)(['starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00'], null, $east); // 10.00 WIT = 08.00 WIB
    $late = ($this->makeSession)(['starts_at' => '2036-11-10 16:00:00', 'ends_at' => '2036-11-10 17:00:00'], null, $east); // 01.00 WIT tgl 11 = 23.00 WIB tgl 10
    $props = ($this->calendar)('?date=2036-11-10');
    $sessions = collect($props['calendar']['columns'][0]['sessions'])->keyBy('id');
    expect($props['calendar']['timezone'])->toBe('Asia/Jakarta')
        ->and($sessions[$morning->id])->toMatchArray(['start_minute' => 480, 'end_minute' => 540, 'branch_timezone' => 'Asia/Jayapura', 'branch_name' => 'Cabang Timur'])
        ->and($sessions[$late->id])->toMatchArray(['start_minute' => 1380, 'end_minute' => 1440]);
});

it('D-311 (1): hari ini mengikuti zona sumbu, bukan UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 20:00:00', 'UTC')); // sudah 11 Nov di WIB
    $props = ($this->calendar)();
    expect($props['calendar']['today'])->toBe('2036-11-11')->and($props['calendarFilters']['date'])->toBe('2036-11-11');
});

it('R0 W3: Cuti dipetakan ke irisan hari kolom; zona sama = seluruh hari; zona beda terpotong; sesi manual tetap dikirim', function () {
    $east = Branch::factory()->create(['name' => 'Cabang Timur', 'timezone' => 'Asia/Jayapura']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $east->id]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $east->id, 'status' => 'active', 'configured_at' => now()]);
    $same = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10', 'reason' => 'Seminar']);
    $far = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $east->id, 'date' => '2036-11-10', 'reason' => null]);
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00'], null, $east); // Cuti dan sesi sekaligus, cabang lain
    $day10 = collect(($this->calendar)('?date=2036-11-10')['calendar']['columns'][0]);
    // 10 Nov WIT = 09 Nov 22.00 WIB s.d. 10 Nov 22.00 WIB.
    expect($day10['exceptions'])->toBe([
        ['branch_name' => 'Cabang Utama', 'reason' => 'Seminar', 'start_minute' => 0, 'end_minute' => 1440],
        ['branch_name' => 'Cabang Timur', 'reason' => null, 'start_minute' => 0, 'end_minute' => 1320],
    ])->and(array_column($day10['sessions'], 'id'))->toBe([$session->id]);
    $day9 = ($this->calendar)('?date=2036-11-09')['calendar']['columns'][0]['exceptions'];
    expect($day9)->toBe([['branch_name' => 'Cabang Timur', 'reason' => null, 'start_minute' => 1320, 'end_minute' => 1440]])
        ->and(($this->calendar)('?date=2036-11-11')['calendar']['columns'][0]['exceptions'])->toBe([])
        ->and($same->id)->not->toBe($far->id);
});

it('R0 W3: Cuti dokter lain, pasangan di luar scope, dan view week per hari', function () {
    $second = ($this->addPractice)('drg. Budi');
    ScheduleException::factory()->create(['doctor_id' => $second->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10']);
    $outside = DoctorBranch::factory()->create();
    ScheduleException::factory()->create(['doctor_id' => $outside->doctor_id, 'branch_id' => $outside->branch_id, 'date' => '2036-11-10']);
    $columns = ($this->calendar)('?date=2036-11-10')['calendar']['columns'];
    expect($columns[0]['exceptions'])->toBe([])->and($columns[1]['exceptions'])->toHaveCount(1);
    $week = ($this->calendar)('?date=2036-11-10&view=week&doctor_id='.$second->id)['calendar']['columns'];
    $exceptionDays = collect($week)->filter(fn (array $column): bool => $column['exceptions'] !== [])->pluck('date')->all();
    expect($exceptionDays)->toBe(['2036-11-10']);
});

it('domains/08-assistant-calendar/backend.md §2 dan §5: Week view = tujuh kolom Senin–Minggu untuk satu dokter; bawaan dokter pertama; sesi hanya milik dokter itu', function () {
    $second = ($this->addPractice)('drg. Budi');
    $monday = CarbonImmutable::parse('2036-11-10', 'Asia/Jakarta')->startOfWeek();
    $mine = ($this->makeSession)(['starts_at' => $monday->addDays(2)->setTime(9, 0)->utc(), 'ends_at' => $monday->addDays(2)->setTime(10, 0)->utc()]);
    $theirs = ($this->makeSession)(['starts_at' => $monday->addDays(2)->setTime(9, 0)->utc(), 'ends_at' => $monday->addDays(2)->setTime(10, 0)->utc()], $second);
    ($this->makeSession)(['starts_at' => $monday->addDays(8)->setTime(9, 0)->utc(), 'ends_at' => $monday->addDays(8)->setTime(10, 0)->utc()]); // pekan depan
    $props = ($this->calendar)('?date=2036-11-12&view=week');
    $columns = $props['calendar']['columns'];
    expect($props['calendarFilters'])->toBe(['date' => '2036-11-12', 'view' => 'week', 'doctor_id' => $this->doctor->id])
        ->and(array_column($columns, 'key'))->toBe(array_map(fn (int $i): string => 'day-'.$monday->addDays($i)->toDateString(), range(0, 6)))
        ->and(array_column(array_column($columns, 'doctor'), 'id'))->toBe(array_fill(0, 7, $this->doctor->id))
        ->and($columns[2]['sessions'])->toHaveCount(1)->and($columns[2]['sessions'][0]['id'])->toBe($mine->id)
        ->and($columns[2]['patient_count'])->toBe(0)
        ->and(array_sum(array_map(fn (array $column): int => count($column['sessions']), $columns)))->toBe(1);
    $other = ($this->calendar)('?date=2036-11-12&view=week&doctor_id='.$second->id);
    expect($other['calendarFilters']['doctor_id'])->toBe($second->id)->and($other['calendar']['columns'][2]['sessions'][0]['id'])->toBe($theirs->id);
    // Sesi lintas tengah malam: satu id, dua kolom.
    AppointmentSession::query()->whereKey($mine->id)->update(['starts_at' => $monday->addDays(2)->setTime(22, 0)->utc(), 'ends_at' => $monday->addDays(3)->setTime(2, 0)->utc()]);
    $columns = ($this->calendar)('?date=2036-11-12&view=week')['calendar']['columns'];
    expect($columns[2]['sessions'][0]['id'])->toBe($mine->id)->and($columns[3]['sessions'][0]['id'])->toBe($mine->id);
});

it('domains/08-assistant-calendar/backend.md §2 dan §5: day dengan doctor_id hanya satu kolom; week tanpa dokter = kolom kosong', function () {
    ($this->addPractice)('drg. Budi');
    $props = ($this->calendar)('?doctor_id='.$this->doctor->id);
    expect(array_column($props['calendar']['columns'], 'key'))->toBe(['doctor-'.$this->doctor->id])
        ->and($props['calendarFilters']['doctor_id'])->toBe($this->doctor->id);
    // Semua praktik asisten ini nonaktif: penugasan masih aktif (tanpa pindah ke onboarding), tetapi tidak ada dokter dalam scope.
    Doctor::query()->update(['is_active' => false]);
    $props = ($this->calendar)('?view=week');
    expect($props['calendar']['columns'])->toBe([])->and($props['calendarFilters'])->toBe(['date' => '2036-11-10', 'view' => 'week', 'doctor_id' => null]);
});

it('domains/08-assistant-calendar/backend.md §2: validasi date, view, doctor_id', function () {
    $this->actingAs($this->assistant);
    $this->getJson('/staff/dashboard?date=10-11-2036')->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->getJson('/staff/dashboard?date=2036-02-31')->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->getJson('/staff/dashboard?date=')->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->getJson('/staff/dashboard?view=month')->assertUnprocessable()->assertJsonValidationErrors('view');
    $this->getJson('/staff/dashboard?doctor_id=abc')->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    $foreign = DoctorBranch::factory()->create();
    $this->getJson('/staff/dashboard?doctor_id='.$foreign->doctor_id)->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    $this->getJson('/staff/dashboard?doctor_id=99999999')->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    $this->getJson('/staff/dashboard?view=week&doctor_id='.$foreign->doctor_id)->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
    // Tanggal apa pun yang valid diterima (tanpa batas 12 bulan); doctor_id kosong = semua dokter.
    foreach (['1999-01-01', '2099-12-31', '2036-11-10'] as $date) {
        $this->get("/staff/dashboard?date={$date}&doctor_id=")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/assistant-dashboard', false)->where('calendarFilters.date', $date)->where('calendarFilters.doctor_id', null));
    }
    // Dokter pasangan nonaktif tidak boleh dipilih.
    $this->doctor->update(['is_active' => false]);
    $this->getJson('/staff/dashboard?doctor_id='.$this->doctor->id)->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
});

it('BOOK-17, D-123: pengingat menghitung pendaftaran menunggu persetujuan pada sesi hari ini atau berjalan dalam scope', function () {
    $today = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $later = ($this->makeSession)(['starts_at' => '2036-11-12 02:00:00', 'ends_at' => '2036-11-12 03:00:00']);
    Appointment::factory()->pendingApproval()->for($today, 'session')->create();
    Appointment::factory()->pendingApproval()->for($later, 'session')->create();
    Appointment::factory()->registered()->for($today, 'session')->create();
    $foreign = DoctorBranch::factory()->create();
    Appointment::factory()->pendingApproval()->for(AppointmentSession::factory()->running()->create(['doctor_id' => $foreign->doctor_id, 'branch_id' => $foreign->branch_id]), 'session')->create();
    expect(($this->calendar)()['pendingApprovalsReminderCount'])->toBe(1);
});

it('D-309: walk_in tersedia hanya bila open, belum selesai, ada sisa kuota, dan pengguna boleh; alasan dari lang', function () {
    $open = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $full = ($this->makeSession)(['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00', 'capacity' => 1]);
    Appointment::factory()->registered()->for($full, 'session')->create();
    $closed = ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00', 'state' => SessionState::Closed]);
    $finished = ($this->makeSession)(['starts_at' => '2036-11-09 23:00:00', 'ends_at' => '2036-11-10 00:30:00']);
    $running = ($this->makeSession)(['starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 02:00:00']);
    $walkIn = fn () => collect(($this->calendar)()['calendar']['columns'][0]['sessions'])->mapWithKeys(fn (array $session): array => [$session['id'] => $session['walk_in']]);
    $result = $walkIn();
    expect($result[$open->id])->toBe(['available' => true, 'reason' => null])
        ->and($result[$running->id])->toBe(['available' => true, 'reason' => null])
        ->and($result[$full->id])->toBe(['available' => false, 'reason' => 'Kuota penuh.'])
        ->and($result[$closed->id])->toBe(['available' => false, 'reason' => 'Sesi sudah ditutup.'])
        ->and($result[$finished->id])->toBe(['available' => false, 'reason' => 'Sesi sudah selesai.']);
    // Tanpa izin walk-in (PatientPolicy::viewWalkIn) semua ruang kosong diperlakukan seperti di luar sesi.
    $this->assistant->givePermissionTo([]);
    $this->assistant->revokePermissionTo('patients.manage');
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('patients.manage'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->assistant = $this->assistant->fresh();
    $forbidden = $walkIn();
    expect($forbidden->every(fn (array $value): bool => $value === ['available' => false, 'reason' => 'Anda tidak punya izin mendaftarkan pasien langsung.']))->toBeTrue();
});

it('NFR-08, D-311: jumlah query konstan terhadap jumlah dokter, sesi, dan pendaftaran', function () {
    $user = $this->assistant;
    $session = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    Appointment::factory()->registered()->for($session, 'session')->create();
    $this->actingAs($user)->get('/staff/dashboard')->assertOk(); // hangatkan izin/middleware
    $measure = function () use ($user): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $props = $this->get('/staff/dashboard')->assertOk()->inertiaProps();
        $page = count(DB::getQueryLog());
        DB::flushQueryLog();
        $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
        $request->setUserResolver(fn () => $user)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
        app(AssistantCalendarData::class)->build($user, $request);
        $data = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$props, $page, $data];
    };
    [$small, $smallPage, $smallData] = $measure();
    foreach (range(1, 4) as $index) {
        $doctor = ($this->addPractice)();
        ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10']);
        foreach (range(1, 3) as $slot) {
            $extra = ($this->makeSession)(['starts_at' => CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC')->addHours($slot), 'ends_at' => CarbonImmutable::parse('2036-11-10 03:00:00', 'UTC')->addHours($slot)], $doctor);
            $queued = Appointment::factory()->count(3)->registered()->sequence(fn ($sequence) => ['queue_number' => $sequence->index + 1, 'sort_order' => 3 - $sequence->index])->for($extra, 'session')->create();
            Appointment::factory()->pendingApproval()->for($extra, 'session')->create();
            // v2 (D-315, D-316, D-323): pending permintaan ubah jadwal dan pengganti tertunda tidak boleh menambah query per kotak.
            Appointment::factory()->pendingApproval()->for($session, 'session')->create(['patient_id' => $queued[0]->patient_id, 'rescheduled_from_appointment_id' => $queued[0]->id]);
        }
    }
    [$large, $largePage, $largeData] = $measure();
    expect(count($small['calendar']['columns']))->toBe(1)->and(count($large['calendar']['columns']))->toBe(5)
        ->and($large['calendar']['appointment_count'])->toBe(37)
        ->and(collect($large['calendar']['columns'])->flatMap(fn (array $column): array => $column['sessions'])->sum(fn (array $session): int => count($session['pending_appointments'])))->toBe(24)
        ->and($largePage)->toBe($smallPage)->and($largeData)->toBe($smallData)
        ->and($largeData)->toBeLessThanOrEqual(12)->and($largePage)->toBeLessThanOrEqual(14);
});

/*
| Menit jadwal mundur pada kotak sesi kalender (domains/08-assistant-calendar/backend.md §5; domains/05-queue/spec.md §Jadwal mundur di antrean):
| angka atau null menurut penentu tanda aktif yang sama; dibaca dari baris yang sudah dimuat.
*/
it('domains/08-assistant-calendar/backend.md §5: kotak sesi membawa delay_minutes bila aktif dan null bila tidak aktif', function () {
    $active = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $empty = ($this->makeSession)(['starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 05:00:00']);
    Appointment::factory()->registered()->for($active, 'session')->create();
    Appointment::factory()->registered()->for($empty, 'session')->create(['status' => AppointmentStatus::Completed]);
    foreach ([$active, $empty] as $session) {
        $session->forceFill(['delay_minutes' => 40, 'delay_reason' => 'doctor_late', 'delay_set_by_user_id' => $this->assistant->id, 'delay_set_at' => now()])->save();
    }

    $sessions = collect(($this->calendar)()['calendar']['columns'][0]['sessions'])->keyBy('id');

    expect($sessions[$active->id]['delay_minutes'])->toBe(40)->and($sessions[$empty->id]['delay_minutes'])->toBeNull();
});

it('NFR-08, domains/08-assistant-calendar/data.md §2: banyak sesi bertanda jadwal mundur tidak menambah query kalender', function () {
    $user = $this->assistant;
    $sessions = collect(range(2, 6))->map(fn (int $hour) => ($this->makeSession)([
        'starts_at' => CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC')->addHours($hour), 'ends_at' => CarbonImmutable::parse('2036-11-10 00:30:00', 'UTC')->addHours($hour),
    ]));
    $sessions->each(fn (AppointmentSession $session) => Appointment::factory()->registered()->for($session, 'session')->create());
    $this->actingAs($user)->get('/staff/dashboard')->assertOk(); // hangatkan izin/middleware
    $measure = function () use ($user): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/staff/dashboard')->assertOk();
        $page = count(DB::getQueryLog());
        DB::flushQueryLog();
        $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
        $request->setUserResolver(fn () => $user)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
        app(AssistantCalendarData::class)->build($user, $request);
        $data = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$page, $data];
    };
    [$plainPage, $plainData] = $measure();
    $sessions->each(fn (AppointmentSession $session) => $session->forceFill([
        'delay_minutes' => 15, 'delay_reason' => 'other', 'delay_note' => 'Listrik padam', 'delay_set_by_user_id' => $user->id, 'delay_set_at' => now(),
    ])->save());
    [$delayedPage, $delayedData] = $measure();

    expect(collect(($this->calendar)()['calendar']['columns'][0]['sessions'])->pluck('delay_minutes')->all())->toBe([15, 15, 15, 15, 15])
        ->and($delayedPage)->toBe($plainPage)->and($delayedData)->toBe($plainData)
        ->and($delayedData)->toBeLessThanOrEqual(12)->and($delayedPage)->toBeLessThanOrEqual(14);
});

/*
| Penanda lewat jam praktik pada kotak sesi kalender (domains/08-assistant-calendar/backend.md §5; domains/05-queue/spec.md §Lewat jam praktik, D-781):
| angka pasien Terdaftar, Terlambat, atau Menunggu mulai tepat `ends_at` sampai hari sesi berakhir, selain itu null; dibaca dari baris yang sudah dimuat.
*/
it('domains/08-assistant-calendar/backend.md §5, D-781: kotak sesi membawa past_hours_unserved_count; berjalan, belum selesai dilayani semua, dan sesi hanya Selesai null; sesi Ditutup tetap menghitung', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 06:00:00', 'UTC')); // 13.00 WIB
    $passed = ($this->makeSession)(['starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00']);
    $running = ($this->makeSession)(['starts_at' => '2036-11-10 05:00:00', 'ends_at' => '2036-11-10 08:00:00']);
    $onlyCompleted = ($this->makeSession)(['starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 01:30:00']);
    $closed = ($this->makeSession)(['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00', 'state' => SessionState::Closed]);
    $make = fn (AppointmentSession $session, AppointmentStatus $status, int $number): Appointment => Appointment::factory()->registered()->for($session, 'session')
        ->create(['status' => $status, 'queue_number' => $number, 'sort_order' => $number]);
    $make($passed, AppointmentStatus::Waiting, 1);
    $make($passed, AppointmentStatus::Registered, 2);
    $make($passed, AppointmentStatus::InService, 3);
    $make($running, AppointmentStatus::Waiting, 1);
    $make($onlyCompleted, AppointmentStatus::Completed, 1);
    $make($closed, AppointmentStatus::Late, 1);

    $sessions = collect(($this->calendar)()['calendar']['columns'][0]['sessions'])->keyBy('id');

    expect($sessions[$passed->id]['past_hours_unserved_count'])->toBe(2)
        ->and($sessions[$running->id]['past_hours_unserved_count'])->toBeNull()
        ->and($sessions[$onlyCompleted->id]['past_hours_unserved_count'])->toBeNull()
        ->and($sessions[$closed->id]['past_hours_unserved_count'])->toBe(1);
});

it('NFR-08, domains/08-assistant-calendar/data.md §2: lima sesi lewat jam praktik dengan pasien tersisa tidak menambah query kalender dibanding sebelum ends_at', function () {
    $user = $this->assistant;
    $sessions = collect(range(2, 6))->map(fn (int $hour) => ($this->makeSession)([
        'starts_at' => CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC')->addHours($hour), 'ends_at' => CarbonImmutable::parse('2036-11-10 00:30:00', 'UTC')->addHours($hour),
    ]));
    $sessions->each(fn (AppointmentSession $session) => Appointment::factory()->registered()->for($session, 'session')->create());
    $this->actingAs($user)->get('/staff/dashboard')->assertOk(); // hangatkan izin/middleware
    $measure = function () use ($user): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/staff/dashboard')->assertOk();
        $page = count(DB::getQueryLog());
        DB::flushQueryLog();
        $request = AssistantCalendarRequest::create('/staff/dashboard', 'GET');
        $request->setUserResolver(fn () => $user)->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
        app(AssistantCalendarData::class)->build($user, $request);
        $data = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$page, $data];
    };
    [$beforePage, $beforeData] = $measure();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 07:00:00', 'UTC')); // 14.00 WIB: semua sesi sudah lewat ends_at
    [$afterPage, $afterData] = $measure();

    expect(collect(($this->calendar)()['calendar']['columns'][0]['sessions'])->pluck('past_hours_unserved_count')->all())->toBe([1, 1, 1, 1, 1])
        ->and($afterPage)->toBe($beforePage)->and($afterData)->toBe($beforeData)
        ->and($afterData)->toBeLessThanOrEqual(12)->and($afterPage)->toBeLessThanOrEqual(14);
});
