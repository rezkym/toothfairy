<?php

use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('03-data-model.md §Waktu, D-50: mengonversi UTC ke zona cabang tanpa mengubah input', function (string $utcTime, string $timezone, string $expected) {
    $utc = CarbonImmutable::parse($utcTime, 'UTC');

    $local = ClinicClock::toBranchTimezone($utc, $timezone);

    expect($local)->toBeInstanceOf(CarbonImmutable::class)
        ->and($local->format('Y-m-d H:i:s.u'))->toBe($expected)
        ->and($local->timezoneName)->toBe($timezone)
        ->and($local->equalTo($utc))->toBeTrue()
        ->and($utc->format('Y-m-d H:i:s.u'))->toBe($utcTime)
        ->and($utc->timezoneName)->toBe('UTC');
})->with([
    'zona pilot cabang' => ['2026-11-07 03:15:00.123456', 'Asia/Jakarta', '2026-11-07 10:15:00.123456'],
    'berganti tanggal di cabang' => ['2026-11-07 18:00:00.000000', 'Asia/Jakarta', '2026-11-08 01:00:00.000000'],
    'zona eksplisit UTC' => ['2026-11-07 03:15:00.123456', 'UTC', '2026-11-07 03:15:00.123456'],
]);

it('03-data-model.md §Waktu, D-50: mengonversi waktu cabang ke UTC tanpa mengubah input', function (string $localTime, string $timezone, string $expected) {
    $local = CarbonImmutable::parse($localTime, $timezone);

    $utc = ClinicClock::toUtc($local);

    expect($utc)->toBeInstanceOf(CarbonImmutable::class)
        ->and($utc->format('Y-m-d H:i:s.u'))->toBe($expected)
        ->and($utc->timezoneName)->toBe('UTC')
        ->and($utc->equalTo($local))->toBeTrue()
        ->and($local->format('Y-m-d H:i:s.u'))->toBe($localTime)
        ->and($local->timezoneName)->toBe($timezone);
})->with([
    'zona pilot cabang' => ['2026-11-07 10:15:00.123456', 'Asia/Jakarta', '2026-11-07 03:15:00.123456'],
    'berganti tanggal di UTC' => ['2026-11-08 01:00:00.000000', 'Asia/Jakarta', '2026-11-07 18:00:00.000000'],
    'input sudah UTC' => ['2026-11-07 03:15:00.123456', 'UTC', '2026-11-07 03:15:00.123456'],
]);

dataset('batas waktu sesi', [
    'sebelum mulai' => ['2026-11-07 16:29:59.999999', false, false],
    'tepat mulai' => ['2026-11-07 16:30:00.000000', true, false],
    'sedang berjalan melewati tengah malam cabang' => ['2026-11-07 17:00:00.000000', true, false],
    'sesaat sebelum selesai' => ['2026-11-07 17:29:59.999999', true, false],
    'tepat selesai' => ['2026-11-07 17:30:00.000000', false, true],
    'sesudah selesai' => ['2026-11-07 17:30:00.000001', false, true],
]);

it('DL-11/D-50: sesi berjalan ketika starts_at ≤ now < ends_at', function (string $now, bool $isRunning, bool $isFinished, string $timezone) {
    $startsAt = CarbonImmutable::parse('2026-11-07 23:30:00', 'Asia/Jakarta');
    $endsAt = CarbonImmutable::parse('2026-11-08 00:30:00', 'Asia/Jakarta');
    $this->travelTo(CarbonImmutable::parse($now, 'UTC')->setTimezone($timezone));

    expect(ClinicClock::isSessionRunning($startsAt, $endsAt))->toBe($isRunning)
        ->and($startsAt->format('Y-m-d H:i:s e'))->toBe('2026-11-07 23:30:00 Asia/Jakarta')
        ->and($endsAt->format('Y-m-d H:i:s e'))->toBe('2026-11-08 00:30:00 Asia/Jakarta');
})->with('batas waktu sesi')->with(['UTC', 'Asia/Jakarta']);

it('DL-11/D-50: sesi selesai ketika now ≥ ends_at', function (string $now, bool $isRunning, bool $isFinished, string $timezone) {
    $endsAt = CarbonImmutable::parse('2026-11-08 00:30:00', 'Asia/Jakarta');
    $this->travelTo(CarbonImmutable::parse($now, 'UTC')->setTimezone($timezone));

    expect(ClinicClock::isSessionFinished($endsAt))->toBe($isFinished)
        ->and($endsAt->format('Y-m-d H:i:s e'))->toBe('2026-11-08 00:30:00 Asia/Jakarta');
})->with('batas waktu sesi')->with(['UTC', 'Asia/Jakarta']);
