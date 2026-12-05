<?php

namespace App\Enums;

/** Hasil satu baris pada aksi massal pendaftaran terpilih [D-271]. */
enum SelectedAppointmentOutcome: string
{
    case Processed = 'processed';
    case Skipped = 'skipped';
}
