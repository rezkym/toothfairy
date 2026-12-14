<?php

namespace App\Http\Resources;

use App\Enums\IsoWeekday;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Keadaan jam buka satu cabang untuk sheet "Jam buka": zona waktu, `configured` (ada minimal satu baris mingguan), tujuh hari Senin–Minggu,
 * dan pengecualian urut tanggal [D-619].
 *
 * @mixin Branch
 */
class BranchOpeningHoursResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $hours = $this->openingHours()->get()->keyBy('day_of_week');
        $exceptions = $this->openingExceptions()->with('branch')->orderBy('date')->get();

        return [
            'timezone' => $this->timezone,
            'configured' => $hours->isNotEmpty(),
            'days' => array_map(fn (int $day): array => [
                'day_of_week' => $day,
                'is_open' => $hours->has($day),
                'opens_at' => $hours->get($day)?->opens_at,
                'closes_at' => $hours->get($day)?->closes_at,
            ], IsoWeekday::values()),
            'exceptions' => BranchOpeningExceptionResource::collection($exceptions)->resolve($request),
        ];
    }
}
