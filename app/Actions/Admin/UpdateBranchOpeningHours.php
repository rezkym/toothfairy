<?php

namespace App\Actions\Admin;

use App\Enums\IsoWeekday;
use App\Models\Branch;
use App\Models\BranchOpeningHour;
use App\Models\User;

/** Menyimpan jam buka mingguan satu cabang sekaligus: hari tutup = tanpa baris; audit hanya bila ada perubahan [D-619, D-620]. */
class UpdateBranchOpeningHours
{
    public function __construct(private readonly ChangeBranchOpening $changeBranchOpening) {}

    /**
     * @param  array<int, array{0: string, 1: string}>  $openDays  hari ISO → [jam buka, jam tutup] lokal cabang; hari yang tidak ada = tutup
     */
    public function handle(Branch $branch, array $openDays, User $actor): void
    {
        $this->changeBranchOpening->handle($branch, $actor, 'days', function (Branch $locked) use ($openDays, $actor): void {
            $existing = BranchOpeningHour::query()->where('branch_id', $locked->id)->get()->keyBy('day_of_week');
            $before = $this->auditMap($existing->map(fn (BranchOpeningHour $hour): array => [$hour->opens_at, $hour->closes_at])->all());
            $after = $this->auditMap($openDays);

            if ($before === $after) {
                return;
            }

            BranchOpeningHour::query()->where('branch_id', $locked->id)->whereNotIn('day_of_week', array_keys($openDays))->delete();
            foreach ($openDays as $day => [$opensAt, $closesAt]) {
                BranchOpeningHour::query()->updateOrCreate(
                    ['branch_id' => $locked->id, 'day_of_week' => $day],
                    ['opens_at' => $opensAt, 'closes_at' => $closesAt],
                );
            }

            activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                'branch_id' => $locked->id, 'before' => $before, 'after' => $after,
            ])->log('update_branch_opening_hours');
        });
    }

    /**
     * Peta tujuh hari untuk audit: `HH:MM-HH:MM` jam lokal cabang, atau null bila tutup.
     *
     * @param  array<int, array{0: string, 1: string}>  $openDays
     * @return array<string, string|null>
     */
    private function auditMap(array $openDays): array
    {
        $map = [];
        foreach (IsoWeekday::cases() as $weekday) {
            $map[$weekday->key()] = isset($openDays[$weekday->value]) ? $openDays[$weekday->value][0].'-'.$openDays[$weekday->value][1] : null;
        }

        return $map;
    }
}
