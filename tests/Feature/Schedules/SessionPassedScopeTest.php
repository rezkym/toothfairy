<?php

use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use Carbon\CarbonImmutable;

// PK-38 (D-635, D-696): `scopePassed` adalah versi query dari `hasPassed()` dan kebalikan tepat `scopeNotPassed`; predikat
// `isRemainingAfterPassed` (pasien Terdaftar, Terlambat, atau Menunggu pada sesi lewat yang tidak Dibatalkan) dipakai satu tempat oleh
// penolakan Batalkan, flag kalender, kartu, dan halaman detail. Dokumen: project_doc/domains/05-queue/spec.md §Hari sesi dan sesi
// Dibatalkan, §Sisa pasien setelah sesi lewat. Sesi yang sama dengan SessionNotPassedScopeTest (dua cabang beda zona).
beforeEach(function () {
    $this->jakarta = Branch::factory()->create(['timezone' => 'Asia/Jakarta']); // UTC+7
    $this->jayapura = Branch::factory()->create(['timezone' => 'Asia/Jayapura']); // UTC+9
    $make = fn (string $name, Branch $branch, string $startsAt, string $endsAt): AppointmentSession => tap(AppointmentSession::factory()->create([
        'branch_id' => $branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]), fn (AppointmentSession $session) => $this->sessions[$name] = $session);
    $this->sessions = [];
    $make('wib pagi', $this->jakarta, '2036-11-10 02:00:00', '2036-11-10 03:00:00');
    $make('wib malam lintas', $this->jakarta, '2036-11-10 15:00:00', '2036-11-10 18:00:00');
    $make('wit pagi', $this->jayapura, '2036-11-09 22:00:00', '2036-11-09 23:00:00');
    $make('wit malam lintas', $this->jayapura, '2036-11-10 13:00:00', '2036-11-10 16:00:00');
    $make('wib kemarin', $this->jakarta, '2036-11-09 02:00:00', '2036-11-09 03:00:00');
    $make('wib besok', $this->jakarta, '2036-11-11 02:00:00', '2036-11-11 03:00:00');
    $this->ids = collect($this->sessions)->map->id->all();
});

it('PK-38, D-635: scopePassed sama dengan hasPassed() dan menjadi pasangan tepat scopeNotPassed pada kasus batas', function (string $now) {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

    $expected = collect($this->sessions)->filter(fn (AppointmentSession $session): bool => $session->hasPassed(now('UTC')))->map->id->sort()->values()->all();
    $passed = AppointmentSession::query()->passed()->whereKey($this->ids)->pluck('id')->sort()->values()->all();
    $notPassed = AppointmentSession::query()->notPassed()->whereKey($this->ids)->pluck('id')->all();

    expect($passed)->toBe($expected)->and(array_merge($passed, $notPassed))->toHaveCount(count($this->ids))
        ->and(array_intersect($passed, $notPassed))->toBe([]);
})->with([
    'tengah malam lokal WIB tepat' => '2036-11-10 17:00:00',
    'sedetik sebelum tengah malam lokal WIB' => '2036-11-10 16:59:59',
    'tengah malam lokal WIT tepat' => '2036-11-10 15:00:00',
    'sedetik sebelum tengah malam lokal WIT' => '2036-11-10 14:59:59',
    'sebelum ends_at sesi lintas malam WIB' => '2036-11-10 17:59:59',
    'tepat ends_at sesi lintas malam WIB' => '2036-11-10 18:00:00',
    'sebelum ends_at sesi lintas malam WIT' => '2036-11-10 15:59:59',
    'tepat ends_at sesi lintas malam WIT' => '2036-11-10 16:00:00',
    'siang hari sesi' => '2036-11-10 05:00:00',
    'awal hari berikutnya semua cabang' => '2036-11-11 01:00:00',
]);

it('PK-38, D-635: scopePassed tidak melonggarkan syarat lain yang digabung dengannya', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 01:00:00', 'UTC'));
    $session = $this->sessions['wib pagi'];

    expect(AppointmentSession::query()->where('id', $session->id)->passed()->pluck('id')->all())->toBe([$session->id])
        ->and(AppointmentSession::query()->where('branch_id', $this->jayapura->id)->where('id', $session->id)->passed()->pluck('id')->all())->toBe([]);
});

it('PK-38, D-696: isRemainingAfterPassed hanya benar untuk Terdaftar, Terlambat, Menunggu pada sesi lewat yang tidak Dibatalkan', function (AppointmentStatus $status, string $now, SessionState $state, bool $expected) {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    $session = $this->sessions['wib pagi'];
    $session->update(['state' => $state]);

    expect(app(EnsureSessionAllowsQueueAction::class)->isRemainingAfterPassed($session->refresh(), $status))->toBe($expected);
})->with([
    'terdaftar lewat' => [AppointmentStatus::Registered, '2036-11-10 17:00:00', SessionState::Open, true],
    'terlambat lewat' => [AppointmentStatus::Late, '2036-11-10 17:00:00', SessionState::Closed, true],
    'menunggu lewat' => [AppointmentStatus::Waiting, '2036-11-11 05:00:00', SessionState::Open, true],
    'terdaftar sedetik sebelum lewat' => [AppointmentStatus::Registered, '2036-11-10 16:59:59', SessionState::Open, false],
    'sesi dibatalkan' => [AppointmentStatus::Registered, '2036-11-11 05:00:00', SessionState::Cancelled, false],
    'menunggu persetujuan' => [AppointmentStatus::PendingApproval, '2036-11-11 05:00:00', SessionState::Open, false],
    'sedang diperiksa' => [AppointmentStatus::InService, '2036-11-11 05:00:00', SessionState::Open, false],
    'selesai' => [AppointmentStatus::Completed, '2036-11-11 05:00:00', SessionState::Open, false],
    'tidak hadir' => [AppointmentStatus::NoShow, '2036-11-11 05:00:00', SessionState::Open, false],
    'dibatalkan' => [AppointmentStatus::Cancelled, '2036-11-11 05:00:00', SessionState::Open, false],
    'ditolak' => [AppointmentStatus::Rejected, '2036-11-11 05:00:00', SessionState::Open, false],
]);
