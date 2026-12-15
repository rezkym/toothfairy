<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PK-25, D-508, D-644 (domains/03-schedule-sessions/data.md §appointment_sessions): migration ingatan slot mengisi data lama dari jam
| tersimpan tanpa mengubah `updated_at` atau menghapus baris, dan pembalikannya berhenti sebelum mengubah skema bila indeks unik lama
| tidak bisa dipasang lagi.
|
| Berada di tests/Concurrency karena perintah ubah tabel MySQL langsung commit, sehingga tidak bisa memakai transaksi RefreshDatabase.
*/

function slotMemoryMigration(): Migration
{
    return require database_path('migrations/2026_12_16_100000_add_issued_slot_to_appointment_sessions_table.php');
}

/** @return list<string> */
function slotMemoryUniqueIndexes(): array
{
    return collect(Schema::getIndexes('appointment_sessions'))->where('unique', true)->where('primary', false)
        ->map(fn (array $index): string => implode(',', $index['columns']))->sort()->values()->all();
}

afterEach(function () {
    // Skema dipulihkan walau test gagal di tengah, agar proses test ini tetap memakai skema terbaru.
    if (! Schema::hasColumn('appointment_sessions', 'issued_starts_at')) {
        slotMemoryMigration()->up();
    }
});

it('PK-25, D-508, D-644: up mengisi ingatan sesi hasil jadwal dari jam tersimpan, sesi manual kosong, baris dan updated_at tetap', function () {
    $schedule = PracticeSchedule::factory()->create();
    $attributes = ['doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id, 'updated_at' => '2026-01-02 03:04:05'];
    $issued = AppointmentSession::factory()->create([...$attributes, 'practice_schedule_id' => $schedule->id, 'state' => SessionState::Cancelled,
        'starts_at' => '2026-12-21 01:00:00', 'ends_at' => '2026-12-21 02:00:00']);
    $manual = AppointmentSession::factory()->create([...$attributes, 'starts_at' => '2026-12-21 03:00:00', 'ends_at' => '2026-12-21 04:00:00']);

    slotMemoryMigration()->down();
    expect(slotMemoryUniqueIndexes())->toBe(['doctor_id,starts_at'])
        ->and(array_intersect(['issued_starts_at', 'issued_ends_at', 'active_starts_at'], Schema::getColumnListing('appointment_sessions')))->toBe([]);
    $before = DB::table('appointment_sessions')->orderBy('id')->get()->map(fn (stdClass $row): array => (array) $row)->all();

    slotMemoryMigration()->up();

    $after = DB::table('appointment_sessions')->orderBy('id')->get()->map(fn (stdClass $row): array => (array) $row);
    expect($after->map(fn (array $row): array => array_intersect_key($row, $before[0]))->all())->toBe($before)
        ->and($after->map(fn (array $row): array => [$row['id'], $row['issued_starts_at'], $row['issued_ends_at']])->all())->toBe([
            [$issued->id, '2026-12-21 01:00:00', '2026-12-21 02:00:00'], [$manual->id, null, null],
        ])
        ->and(slotMemoryUniqueIndexes())->toBe(['doctor_id,active_starts_at', 'issued_starts_at,issued_ends_at,practice_schedule_id']);
});

it('PK-25, D-644: down berhenti dengan galat jelas sebelum mengubah skema bila satu dokter punya dua sesi berjam mulai sama', function () {
    $cancelled = AppointmentSession::factory()->create(['state' => SessionState::Cancelled]);
    AppointmentSession::factory()->create(['doctor_id' => $cancelled->doctor_id, 'starts_at' => $cancelled->starts_at, 'ends_at' => $cancelled->ends_at]);
    $columns = Schema::getColumnListing('appointment_sessions');
    $indexes = slotMemoryUniqueIndexes();

    expect(fn () => slotMemoryMigration()->down())->toThrow(RuntimeException::class, 'dua sesi dengan jam mulai yang sama');

    expect(Schema::getColumnListing('appointment_sessions'))->toBe($columns)->and(slotMemoryUniqueIndexes())->toBe($indexes);
    $this->assertDatabaseCount('appointment_sessions', 2);
});
