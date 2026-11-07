<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Date;

it('DL-40: melempar exception ketika relasi dimuat secara lazy di environment testing', function () {
    User::factory()->count(2)->create();
    $user = User::query()->get()->first();

    expect(fn () => $user->notifications)->toThrow(LazyLoadingViolationException::class);
});

it('DL-40: memakai CarbonImmutable sebagai kelas tanggal bawaan', function () {
    expect(now())->toBeInstanceOf(CarbonImmutable::class)
        ->and(Date::now())->toBeInstanceOf(CarbonImmutable::class);
});
