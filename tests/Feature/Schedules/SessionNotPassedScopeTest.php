<?php

use App\Models\AppointmentSession;
use App\Models\Branch;
use Carbon\CarbonImmutable;

// PK-26 (D-635): `scopeNotPassed` adalah versi query dari `hasPassed()` (project_doc/domains/05-queue/spec.md §Hari sesi dan sesi
// Dibatalkan; project_doc/domains/04-booking/ui.md §2.7). Harapan: hasil query sama dengan `! hasPassed($now)` pada tiap sesi,
// pada kasus batas, dengan dua cabang beda zona dalam satu query.
beforeEach(function () {
    $this->jakarta = Branch::factory()->create(['timezone' => 'Asia/Jakarta']); // UTC+7
    $this->jayapura = Branch::factory()->create(['timezone' => 'Asia/Jayapura']); // UTC+9
    $make = fn (string $name, Branch $branch, string $startsAt, string $endsAt): AppointmentSession => tap(AppointmentSession::factory()->create([
        'branch_id' => $branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]), fn (AppointmentSession $session) => $this->sessions[$name] = $session);
    $this->sessions = [];
    // Senin, 10 November 2036 (lokal).
    $make('wib pagi', $this->jakarta, '2036-11-10 02:00:00', '2036-11-10 03:00:00'); // 09.00–10.00 WIB
    $make('wib malam lintas', $this->jakarta, '2036-11-10 15:00:00', '2036-11-10 18:00:00'); // 22.00 Senin–01.00 Selasa WIB
    $make('wit pagi', $this->jayapura, '2036-11-09 22:00:00', '2036-11-09 23:00:00'); // 07.00–08.00 WIT Senin
    $make('wit malam lintas', $this->jayapura, '2036-11-10 13:00:00', '2036-11-10 16:00:00'); // 22.00 Senin–01.00 Selasa WIT
    $make('wib kemarin', $this->jakarta, '2036-11-09 02:00:00', '2036-11-09 03:00:00');
    $make('wib besok', $this->jakarta, '2036-11-11 02:00:00', '2036-11-11 03:00:00');
});

it('PK-26, D-635: scopeNotPassed sama dengan ! hasPassed() pada kasus batas, dua cabang beda zona dalam satu query', function (string $now) {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

    $expected = collect($this->sessions)->reject(fn (AppointmentSession $session): bool => $session->hasPassed(now('UTC')))->map->id->sort()->values()->all();
    $actual = AppointmentSession::query()->notPassed()->whereKey(collect($this->sessions)->map->id->all())->pluck('id')->sort()->values()->all();

    expect($actual)->toBe($expected);
})->with([
    'tengah malam lokal WIB tepat (Selasa 00.00 WIB)' => '2036-11-10 17:00:00',
    'sedetik sebelum tengah malam lokal WIB' => '2036-11-10 16:59:59',
    'tengah malam lokal WIT tepat (Selasa 00.00 WIT)' => '2036-11-10 15:00:00',
    'sedetik sebelum tengah malam lokal WIT' => '2036-11-10 14:59:59',
    'sebelum ends_at sesi lintas malam WIB' => '2036-11-10 17:59:59',
    'tepat ends_at sesi lintas malam WIB' => '2036-11-10 18:00:00',
    'sebelum ends_at sesi lintas malam WIT' => '2036-11-10 15:59:59',
    'tepat ends_at sesi lintas malam WIT' => '2036-11-10 16:00:00',
    'siang hari sesi' => '2036-11-10 05:00:00',
    'awal hari berikutnya semua cabang' => '2036-11-11 01:00:00',
]);

it('PK-26, D-635: scopeNotPassed tidak melonggarkan syarat lain yang digabung dengannya', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 05:00:00', 'UTC'));
    $session = $this->sessions['wib pagi'];

    $ids = AppointmentSession::query()->where('id', $session->id)->notPassed()->pluck('id')->all();
    $none = AppointmentSession::query()->where('branch_id', $this->jayapura->id)->where('id', $session->id)->notPassed()->pluck('id')->all();

    expect($ids)->toBe([$session->id])->and($none)->toBe([]);
});
