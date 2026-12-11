<?php

use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/** domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43, BR-18), TC-24, TC-43, D-150: batas terlambat = max(starts_at, approved_at) + late_after_minutes. */
it('domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43): disetujui sebelum sesi dimulai → batas dihitung dari waktu mulai sesi', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC');
    $approvedAt = CarbonImmutable::parse('2036-11-09 10:00:00', 'UTC');

    $deadline = ClinicClock::lateDeadline($startsAt, $approvedAt, 15);

    expect($deadline->format('Y-m-d H:i:s'))->toBe('2036-11-10 01:15:00');
});

it('domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43), TC-43: disetujui saat sesi sudah berjalan → batas dihitung dari waktu persetujuan', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC');
    $approvedAt = CarbonImmutable::parse('2036-11-10 01:40:00', 'UTC');

    $deadline = ClinicClock::lateDeadline($startsAt, $approvedAt, 15);

    expect($deadline->format('Y-m-d H:i:s'))->toBe('2036-11-10 01:55:00');
});

it('domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43): disetujui tepat saat sesi dimulai → batas sama dengan mulai sesi + toleransi', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC');

    expect(ClinicClock::lateDeadline($startsAt, $startsAt, 10)->format('Y-m-d H:i:s'))->toBe('2036-11-10 01:10:00');
});

it('domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43): tanpa waktu persetujuan → batas dihitung dari waktu mulai sesi', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC');

    expect(ClinicClock::lateDeadline($startsAt, null, 30)->format('Y-m-d H:i:s'))->toBe('2036-11-10 01:30:00');
});

it('D-50/D-150: hasil selalu UTC walau input memakai zona cabang, tanpa mengubah input', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 08:00:00', 'Asia/Jakarta');
    $approvedAt = CarbonImmutable::parse('2036-11-10 08:20:00', 'Asia/Jakarta');

    $deadline = ClinicClock::lateDeadline($startsAt, $approvedAt, 15);

    expect($deadline->timezoneName)->toBe('UTC')
        ->and($deadline->format('Y-m-d H:i:s'))->toBe('2036-11-10 01:35:00')
        ->and($startsAt->timezoneName)->toBe('Asia/Jakarta')
        ->and($approvedAt->format('H:i:s'))->toBe('08:20:00');
});
