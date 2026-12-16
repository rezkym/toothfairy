<?php

use App\Enums\BranchOpeningState;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Support\BranchOpeningHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| Pembaca jam buka cabang untuk G2-sesi (D-618, D-515; domains/02-access-organization/spec-aturan-operasional.md §4.14):
| satu metode (cabang + tanggal lokal) → tiga keadaan: belum diatur (tanpa baris mingguan sama sekali, walau ada pengecualian),
| tutup, atau buka dengan jam lokal dan rentang UTC. Pengecualian mengalahkan jam mingguan. Tanpa cache.
| 2026-12-16 = Rabu (ISO 3), 2026-12-17 = Kamis (ISO 4).
*/

function openingReader(): BranchOpeningHours
{
    return app(BranchOpeningHours::class);
}

it('D-618: hari yang punya baris mingguan = buka dengan jam lokal', function () {
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);

    $opening = openingReader()->forDate($branch, '2026-12-16');

    expect($opening->state)->toBe(BranchOpeningState::Open)
        ->and($opening->opensAt)->toBe('08:00')->and($opening->closesAt)->toBe('17:00')
        ->and($opening->isOpen())->toBeTrue()->and($opening->isConfigured())->toBeTrue();
});

it('D-515, D-618: hari tanpa baris mingguan = tutup bila cabang punya baris di hari lain', function () {
    $branch = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3]);

    $opening = openingReader()->forDate($branch, '2026-12-17');

    expect($opening->state)->toBe(BranchOpeningState::Closed)
        ->and($opening->opensAt)->toBeNull()->and($opening->closesAt)->toBeNull()
        ->and($opening->startsAtUtc)->toBeNull()->and($opening->endsAtUtc)->toBeNull()
        ->and($opening->isOpen())->toBeFalse()->and($opening->isConfigured())->toBeTrue();
});

it('D-515, D-618: cabang tanpa baris mingguan sama sekali = belum diatur, walau punya pengecualian', function () {
    $branch = Branch::factory()->create();
    BranchOpeningException::factory()->open('07:00', '20:00')->create(['branch_id' => $branch->id, 'date' => '2026-12-16']);

    $opening = openingReader()->forDate($branch, '2026-12-16');

    expect($opening->state)->toBe(BranchOpeningState::NotConfigured)
        ->and($opening->opensAt)->toBeNull()->and($opening->startsAtUtc)->toBeNull()
        ->and($opening->isOpen())->toBeFalse()->and($opening->isConfigured())->toBeFalse();
});

it('D-618: pengecualian tutup mengalahkan jam mingguan', function () {
    $branch = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);
    BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-12-16']);

    expect(openingReader()->forDate($branch, '2026-12-16')->state)->toBe(BranchOpeningState::Closed);
});

it('D-618: pengecualian buka lebih lama mengalahkan jam mingguan, juga pada hari yang tutup menurut jam mingguan', function () {
    $branch = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);
    BranchOpeningException::factory()->open('07:00', '20:00')->create(['branch_id' => $branch->id, 'date' => '2026-12-16']);
    BranchOpeningException::factory()->open('09:00', '12:00')->create(['branch_id' => $branch->id, 'date' => '2026-12-17']);

    $wednesday = openingReader()->forDate($branch, '2026-12-16');
    $thursday = openingReader()->forDate($branch, '2026-12-17');

    expect($wednesday->state)->toBe(BranchOpeningState::Open)->and($wednesday->opensAt)->toBe('07:00')->and($wednesday->closesAt)->toBe('20:00')
        ->and($thursday->state)->toBe(BranchOpeningState::Open)->and($thursday->opensAt)->toBe('09:00')->and($thursday->closesAt)->toBe('12:00');
});

it('D-618: pengecualian cabang lain atau tanggal lain tidak memengaruhi hasil', function () {
    $branch = Branch::factory()->create();
    $other = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);
    BranchOpeningException::factory()->create(['branch_id' => $other->id, 'date' => '2026-12-16']);
    BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2026-12-23']);

    expect(openingReader()->forDate($branch, '2026-12-16')->state)->toBe(BranchOpeningState::Open);
});

it('D-618: tanggal dibaca sebagai tanggal lokal cabang dengan rentang UTC sesuai zona WIB, WITA, dan WIT', function (string $timezone, string $startsUtc, string $endsUtc) {
    $branch = Branch::factory()->create(['timezone' => $timezone]);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);

    $opening = openingReader()->forDate($branch, CarbonImmutable::parse('2026-12-16', $timezone));

    expect($opening->state)->toBe(BranchOpeningState::Open)
        ->and($opening->startsAtUtc->format('Y-m-d H:i'))->toBe($startsUtc)->and($opening->startsAtUtc->timezoneName)->toBe('UTC')
        ->and($opening->endsAtUtc->format('Y-m-d H:i'))->toBe($endsUtc)->and($opening->endsAtUtc->timezoneName)->toBe('UTC');
})->with([
    'WIB' => ['Asia/Jakarta', '2026-12-16 01:00', '2026-12-16 10:00'],
    'WITA' => ['Asia/Makassar', '2026-12-16 00:00', '2026-12-16 09:00'],
    'WIT' => ['Asia/Jayapura', '2026-12-15 23:00', '2026-12-16 08:00'],
]);

it('D-618: hari dalam seminggu mengikuti tanggal lokal cabang yang diberikan (ISO 1 = Senin, 7 = Minggu)', function () {
    $branch = Branch::factory()->create();
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 7, 'opens_at' => '09:00', 'closes_at' => '12:00']);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 1, 'opens_at' => '10:00', 'closes_at' => '14:00']);

    expect(openingReader()->forDate($branch, '2026-12-20')->opensAt)->toBe('09:00')
        ->and(openingReader()->forDate($branch, '2026-12-21')->opensAt)->toBe('10:00');
});

it('D-618: tanpa cache, perubahan di basis data langsung terbaca pada pemanggilan berikutnya', function () {
    $branch = Branch::factory()->create();
    $hour = BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '17:00']);
    expect(openingReader()->forDate($branch, '2026-12-16')->closesAt)->toBe('17:00');

    $hour->update(['closes_at' => '15:00']);

    expect(openingReader()->forDate($branch, '2026-12-16')->closesAt)->toBe('15:00');
});
