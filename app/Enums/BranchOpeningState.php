<?php

namespace App\Enums;

/** Keadaan jam buka cabang pada satu tanggal lokal [D-515, D-618]. */
enum BranchOpeningState: string
{
    /** Cabang tidak punya baris jam buka mingguan sama sekali; pengecualian tidak mengubahnya. */
    case NotConfigured = 'not_configured';
    case Closed = 'closed';
    case Open = 'open';
}
