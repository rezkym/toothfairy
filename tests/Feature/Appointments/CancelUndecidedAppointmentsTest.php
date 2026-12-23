<?php

use App\Actions\Appointments\CancelUndecidedAppointments;
use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentCancelledBySystem;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Mockery\MockInterface;

beforeEach(function () {
    // Kiriman otomatis WhatsApp (PK-44.P) mendaftarkan job; di sini hanya notifikasi in-app yang diuji, jadi job tidak dijalankan.
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2036-11-11 03:00:00', 'UTC'));
    $this->session = AppointmentSession::factory()->finished()->create(['capacity' => 3, 'queue_version' => 7]);
    $this->account = User::factory()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->account->id, 'name' => 'Anak Nadia', 'relationship_to_account' => FamilyRelationship::Child]);
    $this->appointment = Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'patient_id' => $this->patient->id]);
});

it('BOOK-16, TC-42: membatalkan pending dengan aktor sistem, event, kuota dan notifikasi pemilik', function () {
    expect($this->session->appointments()->consumingCapacity()->count())->toBe(1);

    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(1);

    $appointment = $this->appointment->refresh();
    expect($appointment->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appointment->cancelled_at->equalTo(now()))->toBeTrue()
        ->and($appointment->cancelled_by_user_id)->toBeNull()
        ->and($appointment->cancellation_reason)->toBe('Sesi telah selesai sebelum pendaftaran diputuskan.')
        ->and($appointment->approved_at)->toBeNull()->and($appointment->approved_by_user_id)->toBeNull()
        ->and($appointment->queue_number)->toBeNull()->and($appointment->sort_order)->toBeNull()
        ->and($this->session->refresh()->capacity)->toBe(3)->and($this->session->queue_version)->toBe(8)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0);
    $event = $appointment->events()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->from_status)->toBe(AppointmentStatus::PendingApproval)->and($event->to_status)->toBe(AppointmentStatus::Cancelled)
        ->and($event->actor_user_id)->toBeNull()->and($event->reason)->toBe('Sesi telah selesai sebelum pendaftaran diputuskan.')
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $stored = $this->account->notifications()->sole();
    expect($stored->type)->toBe(AppointmentCancelledBySystem::class)->and($stored->read_at)->toBeNull()
        ->and($stored->data)->toBe([
            'appointment_id' => $appointment->id, 'appointment_session_id' => $this->session->id,
            'patient_id' => $this->patient->id, 'patient_name' => 'Anak Nadia', 'reference_number' => $appointment->reference_number,
            'message' => 'Pendaftaran '.$appointment->reference_number.' untuk Anak Nadia dibatalkan otomatis karena sesi telah selesai. Silakan pilih sesi baru atau hubungi klinik.',
            'cancellation_reason' => 'Sesi telah selesai sebelum pendaftaran diputuskan.',
        ]);
    $this->assertDatabaseCount('notifications', 1);
});

it('BOOK-16, D-125: batas sesi selesai tepat ends_at dalam UTC', function (string $endsAt, int $cancelledCount) {
    $this->session->update(['ends_at' => ClinicClock::toUtc(CarbonImmutable::parse($endsAt))]);
    $before = $this->appointment->refresh()->getRawOriginal();

    expect(app(CancelUndecidedAppointments::class)->handle())->toBe($cancelledCount);

    if ($cancelledCount === 0) {
        expect($this->appointment->refresh()->getRawOriginal())->toBe($before)
            ->and($this->session->refresh()->queue_version)->toBe(7);
    } else {
        expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    }
    $this->assertDatabaseCount('appointment_events', $cancelledCount);
    $this->assertDatabaseCount('notifications', $cancelledCount);
})->with([
    ['2036-11-11T03:00:01Z', 0], ['2036-11-11T03:00:00Z', 1],
    ['2036-11-11T02:59:59Z', 1], ['2036-11-11T10:00:00+07:00', 1],
]);

it('BOOK-16: sesi berjalan dan sesi mendatang tidak disentuh', function (string $startsAt, string $endsAt) {
    $this->session->update(['starts_at' => $startsAt, 'ends_at' => $endsAt]);
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(0)
        ->and($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->session->refresh()->queue_version)->toBe(7)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(1);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([
    ['2036-11-11 02:30:00', '2036-11-11 03:30:00'],
    ['2036-11-12 02:30:00', '2036-11-12 03:30:00'],
]);

it('D-125: semua state sesi selesai diproses meskipun dokter dan cabang nonaktif', function (string $state) {
    $this->session->update(['state' => $state]);
    $this->session->doctor()->update(['is_active' => false]);
    $this->session->branch()->update(['is_active' => false]);
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(1)
        ->and($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['open', 'closed', 'cancelled']);

it('BOOK-16: status selain pending tidak berubah dan kuotanya tetap mengikuti enum', function (AppointmentStatus $status) {
    $this->appointment->update(['status' => $status]);
    $before = $this->appointment->refresh()->getRawOriginal();
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(0)
        ->and($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(7)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe($status->consumesCapacity() ? 1 : 0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(array_values(array_filter(AppointmentStatus::cases(), fn (AppointmentStatus $status): bool => $status !== AppointmentStatus::PendingApproval)));

it('BOOK-16, D-125: dua kali berjalan tidak menggandakan event, versi atau notifikasi', function () {
    $action = app(CancelUndecidedAppointments::class);
    expect($action->handle())->toBe(1);
    $before = $this->appointment->refresh()->getRawOriginal();
    $this->travel(1)->minutes();
    expect($action->handle())->toBe(0)->and($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(8);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('notifications', 1);
});

it('D-125: satu batch sesi menaikkan versi dan memberi notifikasi per pasien termasuk keluarga satu akun', function () {
    $sibling = Patient::factory()->create(['account_user_id' => $this->account->id, 'name' => 'Kakak Nadia', 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'patient_id' => $sibling->id]);
    $otherSession = AppointmentSession::factory()->finished()->create();
    Appointment::factory()->create(['appointment_session_id' => $otherSession->id]);

    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(3)
        ->and($this->session->refresh()->queue_version)->toBe(9)->and($otherSession->refresh()->queue_version)->toBe(1)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(0)
        ->and($this->account->notifications()->count())->toBe(2);
    $this->assertDatabaseCount('appointment_events', 3);
    $this->assertDatabaseCount('notifications', 3);
});

it('LIVE-01, D-125: penerima adalah pemilik terkini tanpa fallback pembuat untuk pasien offline', function () {
    $currentAccount = User::factory()->create();
    $this->patient->update(['account_user_id' => $currentAccount->id]);
    $offline = Patient::factory()->create(['account_user_id' => null]);
    Appointment::factory()->create(['patient_id' => $offline->id, 'appointment_session_id' => $this->session->id]);

    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(2)
        ->and($currentAccount->notifications()->count())->toBe(1)->and($this->account->notifications()->count())->toBe(0);
    $this->assertDatabaseCount('notifications', 1);
});

it('D-103/125: notifikasi menunggu commit terluar dan membekukan payload serta penerima', function () {
    Notification::fake();
    $newAccount = User::factory()->create();
    $referenceNumber = $this->appointment->reference_number;
    DB::beginTransaction();
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(1);
    $this->patient->update(['name' => 'Nama berubah', 'account_user_id' => $newAccount->id]);
    $this->appointment->update(['reference_number' => 'BK-20361111-9999', 'cancellation_reason' => 'Alasan berubah']);
    Notification::assertNothingSent();
    DB::commit();

    Notification::assertSentToTimes($this->account, AppointmentCancelledBySystem::class, 1);
    Notification::assertNotSentTo($newAccount, AppointmentCancelledBySystem::class);
    $sent = Notification::sent($this->account, AppointmentCancelledBySystem::class)->sole();
    expect($sent->via($this->account))->toBe(['database'])->and($sent->toArray($this->account))->toBe([
        'appointment_id' => $this->appointment->id, 'appointment_session_id' => $this->session->id,
        'patient_id' => $this->patient->id, 'patient_name' => 'Anak Nadia', 'reference_number' => $referenceNumber,
        'message' => 'Pendaftaran '.$referenceNumber.' untuk Anak Nadia dibatalkan otomatis karena sesi telah selesai. Silakan pilih sesi baru atau hubungi klinik.',
        'cancellation_reason' => 'Sesi telah selesai sebelum pendaftaran diputuskan.',
    ]);
});

it('D-103/125: rollback luar membuang pembatalan, event, versi dan callback', function () {
    Notification::fake();
    DB::beginTransaction();
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(1);
    Notification::assertNothingSent();
    DB::rollBack();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(1);
    Notification::assertSentTimes(AppointmentCancelledBySystem::class, 1);
});

it('D-125: kegagalan event kedua membatalkan seluruh batch sesi beserta callback pertama', function () {
    Notification::fake();
    $second = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    Event::listen('eloquent.creating: '.AppointmentEvent::class, function (AppointmentEvent $event) use ($second): void {
        if ($event->appointment_id === $second->id) {
            throw new RuntimeException('Event gagal');
        }
    });
    expect(fn () => app(CancelUndecidedAppointments::class)->handle())->toThrow(RuntimeException::class, 'Event gagal');
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($second->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->session->refresh()->queue_version)->toBe(7)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe(2);
    $this->assertDatabaseCount('appointment_events', 0);
    Notification::assertNothingSent();
});

it('domains/04-booking/data.md §3, D-125: SELECT pertama setiap transaksi mengunci sesi sebelum membaca appointment', function () {
    $baseLevel = DB::transactionLevel();
    $queries = [];
    DB::listen(function (QueryExecuted $query) use ($baseLevel, &$queries): void {
        if (DB::transactionLevel() > $baseLevel && str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    app(CancelUndecidedAppointments::class)->handle();
    expect($queries)->not->toBeEmpty();
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
});

it('D-125: memeriksa ulang sesi dan pending terkini setelah pemilihan calon sesi', function (string $change) {
    $changed = false;
    $sessionId = $this->session->id;
    $appointmentId = $this->appointment->id;
    DB::listen(function (QueryExecuted $query) use (&$changed, $change, $sessionId, $appointmentId): void {
        if ($changed || ! str_starts_with(strtolower($query->sql), 'select') || ! str_contains($query->sql, 'appointment_sessions')) {
            return;
        }
        $changed = true;
        if ($change === 'ends_at') {
            AppointmentSession::query()->whereKey($sessionId)->update(['ends_at' => now()->addHour()]);
        } else {
            Appointment::query()->whereKey($appointmentId)->update(['status' => AppointmentStatus::Rejected]);
        }
    });
    expect(app(CancelUndecidedAppointments::class)->handle())->toBe(0)
        ->and($this->appointment->refresh()->status)->toBe($change === 'ends_at' ? AppointmentStatus::PendingApproval : AppointmentStatus::Rejected)
        ->and($this->session->refresh()->queue_version)->toBe(7);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['ends_at', 'status']);

it('D-125: command memanggil Action sekali dan melaporkan jumlah termasuk nol', function (int $count) {
    $this->mock(CancelUndecidedAppointments::class, function (MockInterface $mock) use ($count): void {
        $mock->shouldReceive('handle')->once()->withNoArgs()->andReturn($count);
    });
    $this->artisan('app:cancel-undecided-appointments')
        ->expectsOutput("Pendaftaran yang dibatalkan otomatis: {$count}.")->assertSuccessful();
})->with([3, 0]);

it('BOOK-16: command menjalankan pembatalan nyata pada database test', function () {
    $this->artisan('app:cancel-undecided-appointments')->expectsOutput('Pendaftaran yang dibatalkan otomatis: 1.')->assertSuccessful();
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
    $this->assertDatabaseCount('appointment_events', 1);
    $this->assertDatabaseCount('notifications', 1);
});

it('D-125: scheduler mendaftarkan tepat satu command tiap menit tanpa mutex tambahan', function () {
    $events = collect(Schedule::events())->filter(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', 'app:cancel-undecided-appointments'));
    expect($events)->toHaveCount(1);
    $event = $events->sole();
    expect($event->expression)->toBe('* * * * *')->and($event->timezone)->toBe(config('app.timezone'))
        ->and($event->withoutOverlapping)->toBeFalse()->and($event->onOneServer)->toBeFalse();
    foreach (['2036-11-11 02:59:00', '2036-11-11 03:00:00', '2036-11-11 03:01:00'] as $time) {
        $this->travelTo(CarbonImmutable::parse($time, config('app.timezone')));
        expect($event->isDue(app()))->toBeTrue();
    }
});

it('BOOK-16: schedule:list menampilkan cron tiap menit tanpa menjalankan Action', function () {
    $this->mock(CancelUndecidedAppointments::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));
    expect(Artisan::call('schedule:list'))->toBe(0)->and(preg_replace('/\s+/', ' ', Artisan::output()))->toContain('* * * * *', 'app:cancel-undecided-appointments');
});
