<?php

namespace App\Support;

use App\Enums\BranchOpeningState;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Pembaca jam buka cabang untuk aturan sesi [D-515, D-618; domains/02-access-organization/spec-aturan-operasional.md §4.14]. Pengecualian
 * tanggal mengalahkan jam mingguan; cabang tanpa baris mingguan sama sekali "belum diatur" walau punya pengecualian. Tanpa cache.
 *
 * Tiga cara baca dengan logika yang sama: `forDate` (query per panggilan), `forLoadedDate` (dari relasi `openingHours` dan `openingExceptions`
 * yang sudah dimuat, tanpa query, untuk banyak tanggal) dan `weeklyForDay` (jam mingguan satu hari tanpa pengecualian, untuk jadwal mingguan [D-674]).
 */
class BranchOpeningHours
{
    /** @param CarbonImmutable|string $date tanggal lokal cabang (`Y-m-d` atau objek tanggal) */
    public function forDate(Branch $branch, CarbonImmutable|string $date): BranchOpening
    {
        $day = $this->dayOf($date);
        $weekly = BranchOpeningHour::query()->where('branch_id', $branch->id)->get();
        $exception = $weekly->isEmpty() ? null : BranchOpeningException::query()->where('branch_id', $branch->id)->where('date', $day)->first();

        return $this->resolve($branch, $day, $weekly, $exception);
    }

    /**
     * Sama dengan `forDate` tanpa query: `$branch` wajib sudah memuat relasi `openingHours` dan `openingExceptions` [D-680].
     *
     * @param  CarbonImmutable|string  $date  tanggal lokal cabang
     */
    public function forLoadedDate(Branch $branch, CarbonImmutable|string $date): BranchOpening
    {
        $day = $this->dayOf($date);

        return $this->resolve(
            $branch,
            $day,
            $branch->openingHours,
            $branch->openingExceptions->first(fn (BranchOpeningException $exception): bool => $exception->date->toDateString() === $day),
        );
    }

    /**
     * Jam buka pada tanggal itu menyempit: rentang lama tidak seluruhnya tercakup rentang baru, atau cabang menjadi tutup [D-682]. Kedua
     * cabang wajib sudah memuat relasi yang sama dengan `forLoadedDate`.
     *
     * @param  CarbonImmutable|string  $date  tanggal lokal cabang
     */
    public function isNarrowedOn(Branch $before, Branch $after, CarbonImmutable|string $date): bool
    {
        $old = $this->forLoadedDate($before, $date);
        $new = $this->forLoadedDate($after, $date);

        return match ($old->state) {
            // Cabang yang baru pertama kali diatur diperlakukan seperti jam buka yang diperpendek [D-684].
            BranchOpeningState::NotConfigured => $new->isConfigured(),
            // Tanggal yang sudah tutup hanya berubah bila seluruh jam mingguan dihapus [D-683].
            BranchOpeningState::Closed => ! $new->isConfigured(),
            BranchOpeningState::Open => ! $new->contains((string) $old->opensAt, (string) $old->closesAt),
        };
    }

    /** Jam buka mingguan satu hari ISO (1 = Senin … 7 = Minggu), tanpa pengecualian tanggal: dasar penilaian jadwal mingguan [D-674]. */
    public function weeklyForDay(Branch $branch, int $isoWeekday): BranchOpening
    {
        return $this->weekly(BranchOpeningHour::query()->where('branch_id', $branch->id)->get(), $isoWeekday);
    }

    /**
     * @param  Collection<int, BranchOpeningHour>  $weekly
     */
    private function resolve(Branch $branch, string $day, Collection $weekly, ?BranchOpeningException $exception): BranchOpening
    {
        if ($weekly->isEmpty()) {
            return new BranchOpening(BranchOpeningState::NotConfigured);
        }

        if ($exception !== null) {
            return $exception->is_closed
                ? new BranchOpening(BranchOpeningState::Closed)
                : $this->open($branch, $day, (string) $exception->opens_at, (string) $exception->closes_at);
        }

        $opening = $this->weekly($weekly, CarbonImmutable::parse($day, $branch->timezone)->dayOfWeekIso);

        return $opening->isOpen() ? $this->open($branch, $day, (string) $opening->opensAt, (string) $opening->closesAt) : $opening;
    }

    /**
     * @param  Collection<int, BranchOpeningHour>  $weekly
     */
    private function weekly(Collection $weekly, int $isoWeekday): BranchOpening
    {
        if ($weekly->isEmpty()) {
            return new BranchOpening(BranchOpeningState::NotConfigured);
        }

        $hour = $weekly->firstWhere('day_of_week', $isoWeekday);

        return $hour === null ? new BranchOpening(BranchOpeningState::Closed) : new BranchOpening(BranchOpeningState::Open, $hour->opens_at, $hour->closes_at);
    }

    private function open(Branch $branch, string $day, string $opensAt, string $closesAt): BranchOpening
    {
        return new BranchOpening(
            BranchOpeningState::Open,
            $opensAt,
            $closesAt,
            ClinicClock::toUtc(CarbonImmutable::parse("{$day} {$opensAt}", $branch->timezone)),
            ClinicClock::toUtc(CarbonImmutable::parse("{$day} {$closesAt}", $branch->timezone)),
        );
    }

    private function dayOf(CarbonImmutable|string $date): string
    {
        return $date instanceof CarbonImmutable ? $date->toDateString() : $date;
    }
}
