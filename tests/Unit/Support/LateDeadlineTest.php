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

/** domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi, D-521, D-780: batas = max(starts_at, approved_at) + menit jadwal mundur + toleransi. */
it('D-521, D-780: disetujui sebelum sesi → batas = mulai sesi + menit jadwal mundur + toleransi (09.00 WIB + 40 + 15 = 09.55 WIB)', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC');
    $approvedAt = CarbonImmutable::parse('2036-11-09 10:00:00', 'UTC');

    expect(ClinicClock::lateDeadline($startsAt, $approvedAt, 15, 40)->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:55:00');
});

it('D-521, D-780: disetujui saat sesi berjalan → batas = waktu persetujuan + menit jadwal mundur + toleransi (09.20 WIB + 40 + 15 = 10.15 WIB)', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC');
    $approvedAt = CarbonImmutable::parse('2036-11-10 02:20:00', 'UTC');

    expect(ClinicClock::lateDeadline($startsAt, $approvedAt, 15, 40)->format('Y-m-d H:i:s'))->toBe('2036-11-10 03:15:00');
});

it('D-780: menit jadwal mundur 0 sama dengan tanpa argumen keempat', function () {
    $startsAt = CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC');
    $approvedAt = CarbonImmutable::parse('2036-11-09 10:00:00', 'UTC');

    expect(ClinicClock::lateDeadline($startsAt, $approvedAt, 15, 0)->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:15:00')
        ->and(ClinicClock::lateDeadline($startsAt, $approvedAt, 15)->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:15:00');
});
