<?php

use App\Actions\Numbering\ReserveNextNumber;
use App\Models\NumberSequence;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

it('DL-15, D-55: membuat urutan baru dan mengembalikan angka pertama', function () {
    $this->travelTo(now()->setDate(2026, 11, 7)->setTime(10, 0));

    $number = DB::transaction(fn (): int => app(ReserveNextNumber::class)->handle('medical_record:2026'));

    expect($number)->toBe(1);
    $this->assertDatabaseHas('number_sequences', [
        'key' => 'medical_record:2026',
        'last_number' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('DL-15: melanjutkan angka terakhir tanpa mengganti waktu pembuatan', function () {
    $this->travelTo(now()->setDate(2026, 11, 7)->setTime(10, 0));
    $sequence = NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => 41]);
    $createdAt = $sequence->created_at;
    $this->travel(1)->minute();

    $number = DB::transaction(fn (): int => app(ReserveNextNumber::class)->handle($sequence->key));

    expect($number)->toBe(42);
    $this->assertDatabaseHas('number_sequences', [
        'key' => $sequence->key,
        'last_number' => 42,
        'created_at' => $createdAt,
        'updated_at' => now(),
    ]);
    $this->assertDatabaseCount('number_sequences', 1);
});

it('DL-15: menaikkan angka pada setiap pemanggilan untuk key yang sama', function () {
    $numbers = DB::transaction(function (): array {
        $reserveNextNumber = app(ReserveNextNumber::class);

        return [
            $reserveNextNumber->handle('medical_record:2026'),
            $reserveNextNumber->handle('medical_record:2026'),
            $reserveNextNumber->handle('medical_record:2026'),
        ];
    });

    expect($numbers)->toBe([1, 2, 3]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 3]);
    $this->assertDatabaseCount('number_sequences', 1);
});

it('DL-15: memisahkan urutan menurut key', function () {
    $numbers = DB::transaction(function (): array {
        $reserveNextNumber = app(ReserveNextNumber::class);

        return [
            $reserveNextNumber->handle('medical_record:2026'),
            $reserveNextNumber->handle('medical_record:2027'),
            $reserveNextNumber->handle('appointment_reference:20261120'),
            $reserveNextNumber->handle('medical_record:2026'),
        ];
    });

    expect($numbers)->toBe([1, 1, 1, 2]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 2]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2027', 'last_number' => 1]);
    $this->assertDatabaseHas('number_sequences', ['key' => 'appointment_reference:20261120', 'last_number' => 1]);
    $this->assertDatabaseCount('number_sequences', 3);
});

it('DL-15, D-57: mengunci lewat upsert pada level transaksi pemanggil', function () {
    $queries = [];
    $callerLevel = DB::transactionLevel() + 1;
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = [$query->sql, $query->connection->transactionLevel()];
    });

    DB::transaction(function () use ($callerLevel): void {
        app(ReserveNextNumber::class)->handle('medical_record:2026');

        expect(DB::transactionLevel())->toBe($callerLevel);
    });

    $lockingQueries = array_filter($queries, fn (array $query): bool => str_contains($query[0], 'on duplicate key update'));
    expect($lockingQueries)->not->toBeEmpty();
    foreach ($queries as [$sql, $level]) {
        expect($level)->toBe($callerLevel);
    }
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 1]);
});

it('DL-15, 03-data-model.md §5: membatalkan baris baru saat transaksi pemanggil gagal', function () {
    expect(fn () => DB::transaction(function (): void {
        app(ReserveNextNumber::class)->handle('medical_record:2026');

        throw new RuntimeException('Batalkan pembuatan pasien.');
    }))->toThrow(RuntimeException::class, 'Batalkan pembuatan pasien.');

    $this->assertDatabaseMissing('number_sequences', ['key' => 'medical_record:2026']);
});

it('DL-15, 03-data-model.md §5: membatalkan kenaikan angka saat transaksi pemanggil gagal', function () {
    NumberSequence::factory()->create(['key' => 'medical_record:2026', 'last_number' => 41]);

    expect(fn () => DB::transaction(function (): void {
        app(ReserveNextNumber::class)->handle('medical_record:2026');

        throw new RuntimeException('Batalkan pembuatan pasien.');
    }))->toThrow(RuntimeException::class, 'Batalkan pembuatan pasien.');

    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:2026', 'last_number' => 41]);
});

it('D-55: menolak pemanggilan tanpa transaksi sebelum menjalankan query', function () {
    $reserveNextNumber = app(ReserveNextNumber::class);
    // RefreshDatabase membuka transaksi; rollback dahulu untuk menguji kontrak tanpa transaksi.
    DB::rollBack();
    DB::enableQueryLog();
    DB::flushQueryLog();

    try {
        expect(DB::transactionLevel())->toBe(0);
        expect(fn () => $reserveNextNumber->handle('medical_record:2026'))
            ->toThrow(LogicException::class, 'ReserveNextNumber must be called within a transaction.');
        expect(DB::getQueryLog())->toBe([]);
        $this->assertDatabaseMissing('number_sequences', ['key' => 'medical_record:2026']);
    } finally {
        DB::disableQueryLog();
        DB::beginTransaction();
    }
});
