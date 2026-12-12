<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\NumberSequence;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

// D-547 (06-testing.md): nomor referensi factory memakai penomoran aplikasi yang sama (DL-15, 03-data-model §5:
// satu mekanisme number_sequences; 04-booking/data.md §2.5: urutan global per tanggal menurut zona cabang).
// Akar kegagalan acak CI TC-03: factory memberi empat digit acak, aplikasi memberi 0001, 0002, ...

function appointmentNumberSession(string $startsAt = '2026-11-20 08:00:00'): AppointmentSession
{
    return AppointmentSession::factory()->withPractice()->withCapacity(20)->for(Branch::factory()->state(['timezone' => 'Asia/Jakarta']))
        ->create(['starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addMinutes(30)]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
});

it('D-547, DL-15: pendaftaran factory dan pendaftaran aplikasi di tanggal yang sama memakai satu urutan tanpa bentrok', function () {
    $session = appointmentNumberSession();

    $fromFactory = Appointment::factory()->count(8)->for($session, 'session')->create();
    $fromApplication = collect(range(1, 2))->map(function () use ($session): Appointment {
        $owner = User::factory()->patientWithSelfProfile()->create();

        return app(CreateOnlineAppointment::class)->handle($owner, Patient::query()->where('account_user_id', $owner->id)->sole(), $session);
    });

    expect($fromFactory->pluck('reference_number')->all())->toBe(array_map(fn (int $number): string => sprintf('BK-20261120-%04d', $number), range(1, 8)))
        ->and($fromApplication->pluck('reference_number')->all())->toBe(['BK-20261120-0009', 'BK-20261120-0010']);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => 10]);
});

it('D-547, 04-booking/data.md §2.5: nomor factory mengikuti tanggal sesi menurut zona cabang', function () {
    // 2026-11-20 20:00 UTC = 2026-11-21 03:00 WIB.
    $appointment = Appointment::factory()->for(appointmentNumberSession('2026-11-20 20:00:00'), 'session')->create();

    expect($appointment->reference_number)->toBe('BK-20261121-0001');
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261121', 'last_number' => 1]);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'appointment_reference:20261120']);
});

it('D-547: nilai nomor eksplisit dari test dihormati, tidak memesan nomor, dan tidak memajukan urutan factory berikutnya', function () {
    $session = appointmentNumberSession();

    $explicit = Appointment::factory()->for($session, 'session')->create(['reference_number' => 'BK-20261120-0042']);
    $automatic = Appointment::factory()->for($session, 'session')->create();

    expect($explicit->reference_number)->toBe('BK-20261120-0042')
        ->and($automatic->reference_number)->toBe('BK-20261120-0001');
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => 1]);
});

it('D-547: make dan raw belum bernomor dan tidak memesan nomor sampai factory menyimpan', function () {
    $session = appointmentNumberSession();

    $made = Appointment::factory()->for($session, 'session')->make();
    $raw = Appointment::factory()->for($session, 'session')->raw();

    expect($made->reference_number)->toBeNull()->and($raw['reference_number'])->toBeNull();
    expect(NumberSequence::query()->where('key', 'like', 'appointment_reference:%')->count())->toBe(0);
});
