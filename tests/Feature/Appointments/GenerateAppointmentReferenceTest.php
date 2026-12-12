<?php

use App\Actions\Appointments\GenerateAppointmentReference;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
});

it('BOOK-06, domains/04-booking/data.md §2 butir 5: memakai tanggal sesi zona cabang dan urut global per tanggal', function () {
    $jakarta = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $jayapura = Branch::factory()->create(['timezone' => 'Asia/Jayapura']);
    $sessions = [
        AppointmentSession::factory()->for($jakarta)->create(['starts_at' => '2026-11-20 16:59:59', 'ends_at' => '2026-11-20 17:30:00']),
        AppointmentSession::factory()->for($jayapura)->create(['starts_at' => '2026-11-20 14:59:59', 'ends_at' => '2026-11-20 15:30:00']),
        AppointmentSession::factory()->for($jakarta)->create(['starts_at' => '2026-11-20 17:00:00', 'ends_at' => '2026-11-20 17:30:00']),
        AppointmentSession::factory()->for($jayapura)->create(['starts_at' => '2026-11-20 15:00:00', 'ends_at' => '2026-11-20 15:30:00']),
    ];
    $references = DB::transaction(fn (): array => array_map(
        fn (AppointmentSession $session): string => app(GenerateAppointmentReference::class)->handle($session), $sessions,
    ));

    expect($references)->toBe(['BK-20261120-0001', 'BK-20261120-0002', 'BK-20261121-0001', 'BK-20261121-0002']);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => 2]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261121', 'last_number' => 2]);
});

it('BOOK-06, domains/04-booking/data.md §2 butir 5: mempertahankan empat digit dan bertambah digit setelah 9.999', function (int $lastNumber, string $expected) {
    $session = AppointmentSession::factory()->for(Branch::factory()->state(['timezone' => 'Asia/Jakarta']))
        ->create(['starts_at' => '2026-11-20 08:00:00']);
    NumberSequence::factory()->create(['key' => 'appointment_reference:20261120', 'last_number' => $lastNumber]);

    $reference = DB::transaction(fn (): string => app(GenerateAppointmentReference::class)->handle($session));

    expect($reference)->toBe($expected);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => $lastNumber + 1]);
})->with([
    'empat digit terakhir' => [9998, 'BK-20261120-9999'],
    'lima digit pertama' => [9999, 'BK-20261120-10000'],
]);

it('03-data-model.md §5, D-115: reservasi dan insert memakai transaksi pemanggil tanpa transaksi tambahan', function () {
    $session = AppointmentSession::factory()->create();
    $session->load('branch');
    $callerLevel = DB::transactionLevel() + 1;
    $levels = [];
    DB::listen(function (QueryExecuted $query) use (&$levels): void {
        $levels[] = $query->connection->transactionLevel();
    });

    $appointment = DB::transaction(function () use ($session): Appointment {
        $reference = app(GenerateAppointmentReference::class)->handle($session);

        return Appointment::factory()->for($session, 'session')->create(['reference_number' => $reference]);
    });

    expect($levels)->not->toBeEmpty();
    foreach ($levels as $level) {
        expect($level)->toBe($callerLevel);
    }
    $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'reference_number' => $appointment->reference_number]);
});

it('03-data-model.md §5: rollback membatalkan insert dan reservasi referensi', function () {
    $session = AppointmentSession::factory()->for(Branch::factory()->state(['timezone' => 'Asia/Jakarta']))
        ->create(['starts_at' => '2026-11-20 08:00:00']);

    expect(fn () => DB::transaction(function () use ($session): void {
        $reference = app(GenerateAppointmentReference::class)->handle($session);
        Appointment::factory()->for($session, 'session')->create(['reference_number' => $reference]);

        throw new RuntimeException('Batalkan pendaftaran.');
    }))->toThrow(RuntimeException::class, 'Batalkan pendaftaran.');

    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseMissing('number_sequences', ['key' => 'appointment_reference:20261120']);
    expect(DB::transaction(fn (): string => app(GenerateAppointmentReference::class)->handle($session)))
        ->toBe('BK-20261120-0001');
});

it('03-data-model.md §5, D-115: menolak pemanggilan di luar transaksi', function () {
    $session = AppointmentSession::factory()->make(['starts_at' => '2026-11-20 08:00:00']);
    $session->setRelation('branch', Branch::factory()->make(['timezone' => 'Asia/Jakarta']));
    DB::rollBack();

    try {
        expect(fn () => app(GenerateAppointmentReference::class)->handle($session))
            ->toThrow(LogicException::class, 'ReserveNextNumber must be called within a transaction.');
    } finally {
        DB::beginTransaction();
    }
});
