<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu-satunya rumus irisan di SQL, untuk bentrok dokter dan bentrok pasien (domains/03-schedule-sessions/data.md §2): jam UTC, interval
 * setengah terbuka [mulai, selesai), beririsan bila mulaiA < selesaiB dan mulaiB < selesaiA. Dipakai lewat `->tap(...)` pada query yang
 * memuat tabel `appointment_sessions`, langsung atau lewat join. Pasangannya di memori: `OccupiedTimes`.
 */
final readonly class OverlappingSessionTime
{
    public function __construct(private CarbonInterface $startsAt, private CarbonInterface $endsAt) {}

    /** @param Builder<covariant Model> $query */
    public function __invoke(Builder $query): void
    {
        $query->where('appointment_sessions.starts_at', '<', $this->endsAt->toImmutable()->utc())
            ->where('appointment_sessions.ends_at', '>', $this->startsAt->toImmutable()->utc());
    }
}
