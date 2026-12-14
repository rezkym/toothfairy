<?php

use App\Enums\AppointmentStatus;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki sembilan status dengan nilai sesuai domains/04-booking/spec.md §6', function () {
    expect(array_map(fn (AppointmentStatus $status) => $status->value, AppointmentStatus::cases()))
        ->toEqualCanonicalizing([
            'pending_approval',
            'rejected',
            'registered',
            'waiting',
            'in_service',
            'completed',
            'late',
            'no_show',
            'cancelled',
        ]);
});

it('menampilkan label UI sesuai domains/04-booking/spec.md §6', function (AppointmentStatus $status, string $label) {
    expect($status->label())->toBe($label);
})->with([
    [AppointmentStatus::PendingApproval, 'Menunggu Persetujuan'],
    [AppointmentStatus::Rejected, 'Ditolak'],
    [AppointmentStatus::Registered, 'Terdaftar'],
    [AppointmentStatus::Waiting, 'Menunggu'],
    [AppointmentStatus::InService, 'Sedang Diperiksa'],
    [AppointmentStatus::Completed, 'Selesai'],
    [AppointmentStatus::Late, 'Terlambat'],
    [AppointmentStatus::NoShow, 'Tidak Hadir'],
    [AppointmentStatus::Cancelled, 'Dibatalkan'],
]);

// D-639 (domains/04-booking/spec.md §4.3 butir 5 tabel, domains/05-queue/spec.md §Tidak Hadir dan pemulihan): harapan lama "Tidak Hadir
// memakai kuota" diganti; Tidak Hadir melepas kuota tetapi tetap dihitung BOOK-03 dan "disetujui".
it('menentukan status yang memakai kuota sesuai domains/04-booking/spec.md §4.3 butir 5 tabel (Tidak Hadir tidak)', function (AppointmentStatus $status, bool $consumesCapacity) {
    expect($status->consumesCapacity())->toBe($consumesCapacity);
})->with([
    [AppointmentStatus::PendingApproval, true],
    [AppointmentStatus::Rejected, false],
    [AppointmentStatus::Registered, true],
    [AppointmentStatus::Waiting, true],
    [AppointmentStatus::InService, true],
    [AppointmentStatus::Completed, true],
    [AppointmentStatus::Late, true],
    [AppointmentStatus::NoShow, false],
    [AppointmentStatus::Cancelled, false],
]);

it('mengembalikan daftar nilai status yang memakai kuota tanpa Tidak Hadir', function () {
    expect(AppointmentStatus::capacityConsumingValues())->toEqualCanonicalizing([
        'pending_approval',
        'registered',
        'waiting',
        'in_service',
        'completed',
        'late',
    ]);
});

it('D-639, BOOK-03: pendaftaran aktif sesi yang sama semua status kecuali Ditolak dan Dibatalkan (Selesai dan Tidak Hadir tetap dihitung)', function (AppointmentStatus $status, bool $occupies) {
    expect($status->occupiesSameSession())->toBe($occupies);
})->with([
    [AppointmentStatus::PendingApproval, true],
    [AppointmentStatus::Rejected, false],
    [AppointmentStatus::Registered, true],
    [AppointmentStatus::Waiting, true],
    [AppointmentStatus::InService, true],
    [AppointmentStatus::Completed, true],
    [AppointmentStatus::Late, true],
    [AppointmentStatus::NoShow, true],
    [AppointmentStatus::Cancelled, false],
]);

it('D-639, BOOK-03: sameSessionActiveValues memuat tujuh nilai', function () {
    expect(AppointmentStatus::sameSessionActiveValues())->toEqualCanonicalizing([
        'pending_approval', 'registered', 'waiting', 'in_service', 'completed', 'late', 'no_show',
    ]);
});

it('D-641, domains/04-booking/spec.md §4.13: status disetujui enam, termasuk Tidak Hadir, tanpa Menunggu Persetujuan', function () {
    expect(AppointmentStatus::approvedValues())->toEqualCanonicalizing([
        'registered', 'waiting', 'in_service', 'completed', 'late', 'no_show',
    ]);
});

it('QUEUE-04: transisi sah persis tabel transisi domains/04-booking/spec.md §5', function (AppointmentStatus $from, array $targets) {
    expect($from->allowedTransitions())->toEqualCanonicalizing($targets);
})->with([
    'pending_approval' => [AppointmentStatus::PendingApproval, [
        AppointmentStatus::Registered,
        AppointmentStatus::Rejected,
        AppointmentStatus::Cancelled,
    ]],
    'registered' => [AppointmentStatus::Registered, [
        AppointmentStatus::Waiting,
        AppointmentStatus::Late,
        AppointmentStatus::NoShow,
        AppointmentStatus::Cancelled,
    ]],
    'late' => [AppointmentStatus::Late, [
        AppointmentStatus::Waiting,
        AppointmentStatus::NoShow,
        AppointmentStatus::Cancelled,
    ]],
    'waiting' => [AppointmentStatus::Waiting, [
        AppointmentStatus::InService,
        AppointmentStatus::NoShow,
        AppointmentStatus::Cancelled,
    ]],
    'no_show' => [AppointmentStatus::NoShow, [AppointmentStatus::Waiting]],
    'in_service' => [AppointmentStatus::InService, [AppointmentStatus::Completed]],
    'rejected' => [AppointmentStatus::Rejected, []],
    'cancelled' => [AppointmentStatus::Cancelled, []],
    'completed' => [AppointmentStatus::Completed, []],
]);

it('QUEUE-04: mengizinkan setiap transisi sah tanpa exception', function () {
    $allowedCount = 0;

    foreach (AppointmentStatus::cases() as $from) {
        foreach ($from->allowedTransitions() as $target) {
            $from->ensureCanTransitionTo($target);
            $allowedCount++;
        }
    }

    expect($allowedCount)->toBe(15);
});

it('QUEUE-04: menolak setiap transisi ilegal dengan ValidationException', function () {
    $illegalCount = 0;

    foreach (AppointmentStatus::cases() as $from) {
        foreach (AppointmentStatus::cases() as $target) {
            if (in_array($target, $from->allowedTransitions(), true)) {
                continue;
            }

            expect(fn () => $from->ensureCanTransitionTo($target))
                ->toThrow(ValidationException::class);
            $illegalCount++;
        }
    }

    // 81 pasangan - 15 transisi sah di tabel transisi domains/04-booking/spec.md §5.
    expect($illegalCount)->toBe(66);
});

it('QUEUE-04: pesan transisi ilegal memakai key status dan label asal-tujuan (D-48)', function () {
    try {
        AppointmentStatus::Completed->ensureCanTransitionTo(AppointmentStatus::Waiting);
        $this->fail('ValidationException tidak dilempar.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'status' => ['Status pendaftaran tidak dapat diubah dari "Selesai" ke "Menunggu".'],
        ]);
    }
});

// D-341 Q10: "Pendaftaran mendatang" di Ringkasan pasien memuat status yang belum final saja; Ditolak, Selesai, Tidak Hadir,
// dan Dibatalkan tidak (no_show mengikuti daftar Q10 walau domains/04-booking/spec.md §6 tidak menyebutnya status akhir).
it('D-341 Q10: upcomingValues memuat tepat lima status belum final untuk pendaftaran mendatang', function () {
    expect(AppointmentStatus::upcomingValues())->toEqualCanonicalizing([
        'pending_approval',
        'registered',
        'waiting',
        'in_service',
        'late',
    ]);
});
