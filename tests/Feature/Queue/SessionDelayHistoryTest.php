<?php

use App\Actions\Queue\RemoveSessionDelay;
use App\Actions\Queue\SaveSessionDelay;
use App\Enums\SessionDelayReason;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/*
| Riwayat jadwal mundur = data domain sesi, bukan catatan aktivitas (D-544, D-706; domains/03-schedule-sessions/spec.md §Jadwal mundur;
| domains/03-schedule-sessions/data.md §1, §2; domains/10-reports-audit/data.md). Hanya ditambah; tidak ikut pembersihan otomatis.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:20', 'Asia/Jakarta')->utc());
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->actor = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 12:00', 'Asia/Jakarta')->utc(),
    ]);
    Appointment::factory()->registered()->create(['appointment_session_id' => $this->session->id]);
    $this->save = fn (int $minutes) => app(SaveSessionDelay::class)->handle($this->session, [
        'minutes' => $minutes, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false,
    ], $this->actor);
    $this->rows = fn (): array => SessionDelayHistory::query()->orderBy('id')->get()->map->getRawOriginal()->all();
});

it('domains/03-schedule-sessions/data.md §2: pasang, ubah, dan hapus menambah tiga baris tanpa mengubah baris lama', function () {
    ($this->save)(20);
    $afterSet = ($this->rows)();
    $this->travel(5)->minutes();
    ($this->save)(40);
    $afterChange = ($this->rows)();
    $this->travel(5)->minutes();
    app(RemoveSessionDelay::class)->handle($this->session, $this->actor);

    $rows = ($this->rows)();
    expect($rows)->toHaveCount(3)->and(array_slice($afterChange, 0, 1))->toBe($afterSet)->and(array_slice($rows, 0, 2))->toBe($afterChange)
        ->and(array_column($rows, 'action'))->toBe(['set', 'changed', 'removed'])
        ->and(array_column($rows, 'old_minutes'))->toBe([null, 20, 40])->and(array_column($rows, 'new_minutes'))->toBe([20, 40, null]);
});

it('D-544: pasang, ubah, dan hapus tidak menulis catatan aktivitas', function () {
    ($this->save)(20);
    ($this->save)(40);
    app(RemoveSessionDelay::class)->handle($this->session, $this->actor);

    $this->assertDatabaseCount('activity_log', 0);
});

it('D-544: pembersihan catatan aktivitas tidak menyentuh riwayat jadwal mundur', function () {
    ($this->save)(20);
    $rows = ($this->rows)();
    $this->travel(5)->years();

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    expect(($this->rows)())->toBe($rows);
});

it('domains/03-schedule-sessions/data.md §1: angka terbesar per sesi dibaca dari riwayat (20 lalu 40 = 40, 40 lalu 20 tetap 40)', function () {
    ($this->save)(20);
    ($this->save)(40);
    ($this->save)(20);

    expect((int) SessionDelayHistory::query()->where('appointment_session_id', $this->session->id)->max('new_minutes'))->toBe(40);
});

it('domains/03-schedule-sessions/data.md §session_delay_histories: kolom, FK restrict, dan tanpa updated_at', function () {
    $columns = collect(Schema::getColumns('session_delay_histories'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('session_delay_histories'))->map(fn (array $foreignKey): array => [
        $foreignKey['columns'], $foreignKey['foreign_table'], $foreignKey['foreign_columns'], $foreignKey['on_delete'],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'appointment_session_id' => ['bigint unsigned', false, null, false],
        'action' => ['varchar(20)', false, null, false],
        'old_minutes' => ['smallint unsigned', true, null, false],
        'new_minutes' => ['smallint unsigned', true, null, false],
        'reason' => ['varchar(40)', true, null, false],
        'note' => ['varchar(255)', true, null, false],
        'actor_user_id' => ['bigint unsigned', false, null, false],
        'applied_to_following_sessions' => ['tinyint(1)', false, null, false],
        'created_at' => ['timestamp', false, null, false],
    ]);
    $this->assertEqualsCanonicalizing([
        [['appointment_session_id'], 'appointment_sessions', ['id'], 'restrict'],
        [['actor_user_id'], 'users', ['id'], 'restrict'],
    ], $foreignKeys);
});
