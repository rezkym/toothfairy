<?php

use App\Actions\Appointments\ApproveAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Support\WhatsappSendChoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-271 (1)-(3), T13.8 (MT-T13.8-01): "Setujui yang dipilih" memanggil ApproveAppointment satu-satu per baris;
 * sebagian gagal = baris lain tetap diproses dan sisanya dilaporkan.
 */
beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 10)->startOfDay());
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->pending = fn (?AppointmentSession $session = null, array $attributes = []): Appointment => Appointment::factory()
        ->create(['appointment_session_id' => ($session ?? $this->session)->id, ...$attributes]);
    $this->registered = fn (int $queueNumber): Appointment => Appointment::factory()->registered()
        ->create(['appointment_session_id' => $this->session->id, 'queue_number' => $queueNumber, 'sort_order' => $queueNumber]);
    $this->approveSelected = fn (array $ids) => $this->actingAs($this->staff)->from(route('staff.approvals.index'))
        ->post(route('staff.appointments.approve-selected'), ['whatsapp_send' => false, 'ids' => $ids]);
    $this->toast = function () {
        $toast = null;
        $this->get(route('staff.approvals.index'))->assertInertia(function (Assert $page) use (&$toast): void {
            $toast = $page->toArray()['flash']['toast'] ?? null;
        });

        return $toast;
    };
});

it('D-271 (1): menyetujui semua baris terpilih dengan efek yang sama seperti satu-satu (event, notifikasi, aktor, versi)', function () {
    Notification::fake();
    $appointments = collect(range(1, 3))->map(fn () => ($this->pending)());

    ($this->approveSelected)($appointments->pluck('id')->all())->assertRedirect(route('staff.approvals.index'))->assertSessionHasNoErrors();

    foreach ($appointments as $appointment) {
        $approved = $appointment->refresh();
        expect($approved->status)->toBe(AppointmentStatus::Registered)
            ->and($approved->approved_by_user_id)->toBe($this->staff->id)
            ->and($approved->approved_at->equalTo(now()))->toBeTrue();
        Notification::assertSentTo($approved->patient->accountUser, AppointmentApproved::class);
    }
    expect(AppointmentEvent::query()->count())->toBe(3)
        ->and(AppointmentEvent::query()->where('actor_user_id', $this->staff->id)->where('to_status', AppointmentStatus::Registered)->count())->toBe(3)
        ->and($this->session->refresh()->queue_version)->toBe(3);
    Notification::assertCount(3);
    expect(($this->toast)())->toBe(['type' => 'success', 'message' => '3 pendaftaran disetujui.']);
});

it('D-272, domains/04-booking/spec.md §4.11 (dulu Q61): diproses menurut created_at lalu id menaik, bukan menurut urutan id yang dikirim', function () {
    $latest = ($this->pending)(attributes: ['created_at' => '2036-11-09 03:00:00']);
    $earliest = ($this->pending)(attributes: ['created_at' => '2036-11-09 01:00:00']);
    $sameTimeLowerId = ($this->pending)(attributes: ['created_at' => '2036-11-09 02:00:00']);
    $sameTimeHigherId = ($this->pending)(attributes: ['created_at' => '2036-11-09 02:00:00']);

    ($this->approveSelected)([$sameTimeHigherId->id, $latest->id, $earliest->id, $sameTimeLowerId->id])->assertSessionHasNoErrors();

    expect($earliest->refresh()->queue_number)->toBe(1)
        ->and($sameTimeLowerId->refresh()->queue_number)->toBe(2)
        ->and($sameTimeHigherId->refresh()->queue_number)->toBe(3)
        ->and($latest->refresh()->queue_number)->toBe(4);
});

it('D-271 (2): sebagian gagal, baris yang bisa diproses tetap disetujui dan alasan dilaporkan per kelompok', function () {
    $approvable = ($this->pending)();
    $alreadyRegistered = ($this->registered)(50);
    $closedSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => 'closed',
        'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00',
    ]);
    $inClosedSession = ($this->pending)($closedSession);

    ($this->approveSelected)([$approvable->id, $alreadyRegistered->id, $inClosedSession->id])->assertSessionHasNoErrors();

    expect($approvable->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($alreadyRegistered->refresh()->approved_by_user_id)->not->toBe($this->staff->id)
        ->and($inClosedSession->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    expect(AppointmentEvent::query()->count())->toBe(1);
    expect(($this->toast)())->toBe(['type' => 'warning', 'message' => '1 pendaftaran disetujui, 2 dilewati. Alasan: '
        .'Status pendaftaran tidak dapat diubah dari "Terdaftar" ke "Terdaftar". (1); Sesi ini sudah ditutup (1)']);
});

it('D-271 (2): tidak ada yang berhasil dilaporkan sebagai peringatan tanpa error 500', function () {
    $first = ($this->registered)(50);
    $second = ($this->registered)(51);

    ($this->approveSelected)([$first->id, $second->id])->assertSessionHasNoErrors();

    expect(($this->toast)())->toBe(['type' => 'warning', 'message' => 'Tidak ada pendaftaran yang disetujui. 2 dilewati. Alasan: '
        .'Status pendaftaran tidak dapat diubah dari "Terdaftar" ke "Terdaftar". (2)']);
    expect(AppointmentEvent::query()->count())->toBe(0);
});

it('D-271 (2): baris yang sudah diproses lebih dulu dilewati dengan alasan status, tanpa menggandakan efek', function () {
    $appointment = ($this->pending)();
    app(ApproveAppointment::class)->handle($appointment, $this->staff, new WhatsappSendChoice(false, null));
    $number = $appointment->refresh()->queue_number;

    ($this->approveSelected)([$appointment->id])->assertSessionHasNoErrors();

    expect($appointment->refresh()->queue_number)->toBe($number)
        ->and(AppointmentEvent::query()->count())->toBe(1)
        ->and($this->session->refresh()->queue_version)->toBe(1);
});

it('D-265, D-271: persetujuan massal tidak mengubah urutan daftar persetujuan (is_priority tetap lebih dulu)', function () {
    $priority = ($this->pending)(attributes: ['created_at' => '2036-11-09 05:00:00']);
    $laterSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-20 01:00:00', 'ends_at' => '2036-11-20 02:00:00',
    ]);
    $other = ($this->pending)($laterSession);
    $toApprove = ($this->pending)(attributes: ['created_at' => '2036-11-09 04:00:00']);

    ($this->approveSelected)([$toApprove->id])->assertSessionHasNoErrors();

    $this->actingAs($this->staff)->get(route('staff.approvals.index'))->assertInertia(function (Assert $page) use ($priority, $other): void {
        $rows = $page->toArray()['props']['approvals']['data'];
        expect(array_column($rows, 'id'))->toBe([$priority->id, $other->id])
            ->and(array_column($rows, 'is_priority'))->toBe([true, false]);
    });
});

it('D-255, D-271: jumlah query massal naik persis sebesar biaya satu Action per baris tambahan (tanpa N+1)', function () {
    // Metode ukur: A = query satu ApproveAppointment->handle() langsung (setelah pemanasan); lapisan massal tidak boleh
    // menambah query per baris, jadi q(6 id) - q(2 id) harus tepat 4 × A. preventLazyLoading aktif di testing (tanpa pengecualian).
    $countQueries = function (callable $run): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    app(ApproveAppointment::class)->handle(($this->pending)(), $this->staff, new WhatsappSendChoice(false, null)); // pemanasan cache izin dan Gate
    $measured = ($this->pending)();
    $perRow = $countQueries(fn () => app(ApproveAppointment::class)->handle($measured, $this->staff, new WhatsappSendChoice(false, null)));
    $two = collect(range(1, 2))->map(fn () => ($this->pending)())->pluck('id')->all();
    $six = collect(range(1, 6))->map(fn () => ($this->pending)())->pluck('id')->all();

    $queriesForTwo = $countQueries(fn () => ($this->approveSelected)($two)->assertSessionHasNoErrors());
    $queriesForSix = $countQueries(fn () => ($this->approveSelected)($six)->assertSessionHasNoErrors());

    expect($perRow)->toBeGreaterThan(0)->and($queriesForSix - $queriesForTwo)->toBe(4 * $perRow);
});
