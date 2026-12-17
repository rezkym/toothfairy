<?php

namespace App\Enums;

/** Jenis baris riwayat jadwal mundur (domains/03-schedule-sessions/data.md §session_delay_histories). */
enum SessionDelayAction: string
{
    case Set = 'set';
    case Changed = 'changed';
    case Removed = 'removed';
}
