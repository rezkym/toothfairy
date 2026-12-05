<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Support\ListPagination;

/**
 * Query halaman `staff/schedules`: satu kata cari `q` untuk dua daftar dan jumlah baris per halaman tiap daftar dengan kunci
 * sendiri (`schedules_per_page`, `exceptions_per_page`, D-286). Halamannya `schedules_page` dan `exceptions_page` (nama paginator).
 * Kedua daftar tidak punya urut kolom. Izin tetap diperiksa controller.
 */
class ScheduleIndexRequest extends SearchListRequest
{
    public const string SCHEDULES_PER_PAGE_KEY = 'schedules_per_page';

    public const string EXCEPTIONS_PER_PAGE_KEY = 'exceptions_per_page';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...ListPagination::rules(self::SCHEDULES_PER_PAGE_KEY),
            ...ListPagination::rules(self::EXCEPTIONS_PER_PAGE_KEY),
        ];
    }
}
