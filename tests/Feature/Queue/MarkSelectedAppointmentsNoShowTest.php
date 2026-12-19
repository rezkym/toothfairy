<?php

use App\Actions\Queue\MarkAppointmentNoShow;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\WhatsappSendChoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-271 (1)-(3), T13.8 (MT-T13.8-01): "Tandai tidak hadir" memanggil MarkAppointmentNoShow satu-satu per baris;
 * sebagian gagal = baris lain tetap diproses dan sisanya dilaporkan.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->queueNumber = 0;
    $this->row = function (AppointmentStatus $status = AppointmentStatus::Registered): Appointment {
        $this->queueNumber++;

        return Appointment::factory()->registered()->create([
            'appointment_session_id' => $this->session->id, 'status' => $status,
            'queue_number' => $this->queueNumber, 'sort_order' => $this->queueNumber,
        ]);
    };
    $this->markSelected = fn (array $ids) => $this->actingAs($this->staff)->from(route('staff.queue.show'))
        ->post(route('staff.appointments.no-show-selected'), ['whatsapp_send' => false, 'ids' => $ids]);
    $this->toast = function () {
        $toast = null;
        $this->get(route('staff.queue.show'))->assertInertia(function (Assert $page) use (&$toast): void {
            $toast = $page->toArray()['flash']['toast'] ?? null;
        });

        return $toast;
    };
});

it('D-271 (1), QUEUE-05: menandai semua baris terpilih tidak hadir dengan efek yang sama seperti satu-satu', function () {
    $rows = collect([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting])->map(fn ($status) => ($this->row)($status));

    ($this->markSelected)($rows->pluck('id')->all())->assertRedirect(route('staff.queue.show'))->assertSessionHasNoErrors();

    foreach ($rows as $row) {
        expect($row->refresh()->status)->toBe(AppointmentStatus::NoShow);
    }
    expect(AppointmentEvent::query()->count())->toBe(3)
        ->and(AppointmentEvent::query()->where('actor_user_id', $this->staff->id)->where('to_status', AppointmentStatus::NoShow)->count())->toBe(3)
        ->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('activity_log', 0);
    expect(($this->toast)())->toBe(['type' => 'success', 'message' => '3 pasien ditandai tidak hadir.']);
});

it('D-271 (2): sebagian gagal, baris yang bisa diproses tetap ditandai dan alasan dilaporkan', function () {
    $registered = ($this->row)();
    $completed = ($this->row)(AppointmentStatus::Completed);
    $alreadyNoShow = ($this->row)(AppointmentStatus::NoShow);

    ($this->markSelected)([$registered->id, $completed->id, $alreadyNoShow->id])->assertSessionHasNoErrors();

    expect($registered->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($completed->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(AppointmentEvent::query()->count())->toBe(1)
        ->and($this->session->refresh()->queue_version)->toBe(5);
    expect(($this->toast)())->toBe(['type' => 'warning', 'message' => '1 pasien ditandai tidak hadir, 2 dilewati. Alasan: '
        .'Status pendaftaran tidak dapat diubah dari "Selesai" ke "Tidak Hadir". (1); '
        .'Status pendaftaran tidak dapat diubah dari "Tidak Hadir" ke "Tidak Hadir". (1)']);
});

it('D-271 (2): tidak ada yang berhasil dilaporkan sebagai peringatan tanpa error 500', function () {
    $completed = ($this->row)(AppointmentStatus::Completed);

    ($this->markSelected)([$completed->id])->assertSessionHasNoErrors();

    expect(($this->toast)())->toBe(['type' => 'warning', 'message' => 'Tidak ada pasien yang ditandai tidak hadir. 1 dilewati. Alasan: '
        .'Status pendaftaran tidak dapat diubah dari "Selesai" ke "Tidak Hadir". (1)']);
});

it('D-255, D-271: jumlah query massal naik persis sebesar biaya satu Action per baris tambahan (tanpa N+1)', function () {
    // Metode ukur: A = query satu MarkAppointmentNoShow->handle() langsung (setelah pemanasan); q(6 id) - q(2 id) harus 4 × A.
    $countQueries = function (callable $run): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    app(MarkAppointmentNoShow::class)->handle(($this->row)(), $this->staff, new WhatsappSendChoice(false, null));
    $measured = ($this->row)();
    $perRow = $countQueries(fn () => app(MarkAppointmentNoShow::class)->handle($measured, $this->staff, new WhatsappSendChoice(false, null)));
    $two = collect(range(1, 2))->map(fn () => ($this->row)())->pluck('id')->all();
    $six = collect(range(1, 6))->map(fn () => ($this->row)())->pluck('id')->all();

    $queriesForTwo = $countQueries(fn () => ($this->markSelected)($two)->assertSessionHasNoErrors());
    $queriesForSix = $countQueries(fn () => ($this->markSelected)($six)->assertSessionHasNoErrors());

    expect($perRow)->toBeGreaterThan(0)->and($queriesForSix - $queriesForTwo)->toBe(4 * $perRow);
});

it('D-556, D-639: menandai banyak pasien Tidak Hadir sekaligus mengembalikan semua tempatnya ke kuota', function () {
    $this->session->update(['capacity' => 3]);
    $rows = collect([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting])->map(fn ($status) => ($this->row)($status));
    $remaining = fn (): int => $this->session->capacity - Appointment::query()->consumingCapacity()->where('appointment_session_id', $this->session->id)->count();
    expect($remaining())->toBe(0);

    ($this->markSelected)($rows->pluck('id')->all())->assertSessionHasNoErrors();

    expect($remaining())->toBe(3)
        ->and($this->getJson(route('polling.sessions.summary', $this->session))->assertOk()->json('remaining_capacity'))->toBe(3);
});
