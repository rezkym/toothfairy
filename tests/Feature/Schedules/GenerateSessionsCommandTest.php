<?php

use App\Actions\Schedules\GenerateSessions;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Mockery\MockInterface;

it('SCHED-05, D-99: memanggil Action sekali dan mencetak jumlah sesi baru', function (int $createdCount) {
    $this->mock(GenerateSessions::class, function (MockInterface $mock) use ($createdCount): void {
        $mock->shouldReceive('handle')->once()->withNoArgs()->andReturn($createdCount);
    });

    $this->artisan('app:generate-sessions')
        ->expectsOutput("Sesi baru yang diterbitkan: {$createdCount}.")
        ->assertSuccessful();
})->with([7, 0]);

it('SCHED-05, D-99: mendaftarkan satu command harian pukul 01:00 zona server', function () {
    $events = collect(Schedule::events())
        ->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'app:generate-sessions'))
        ->values();

    expect($events)->toHaveCount(1);

    $event = $events->sole();

    expect($event->expression)->toBe('0 1 * * *')
        ->and($event->timezone)->toBe(config('app.timezone'))
        ->and($event->withoutOverlapping)->toBeFalse()
        ->and($event->onOneServer)->toBeFalse();

    foreach ([
        '2026-11-09 00:59:00' => false,
        '2026-11-09 01:00:00' => true,
        '2026-11-09 01:01:00' => false,
        '2026-11-10 01:00:00' => true,
    ] as $serverTime => $isDue) {
        $this->travelTo(CarbonImmutable::parse($serverTime, config('app.timezone')));

        expect($event->isDue(app()))->toBe($isDue);
    }
});

it('SCHED-05: menampilkan jadwal generator pada schedule:list tanpa menjalankan Action', function () {
    $this->mock(GenerateSessions::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('handle');
    });

    expect(Artisan::call('schedule:list'))->toBe(0)
        ->and(preg_replace('/\s+/', ' ', Artisan::output()))->toContain('0 1 * * *', 'app:generate-sessions');
});
