<?php

namespace App\Enums;

/** Asal tindakan (domains/06-clinical-records/spec-bank-tindakan.md §2); diturunkan dari `code` dan `branch_id`, tidak disimpan. */
enum TreatmentOrigin: string
{
    case BuiltIn = 'built_in';
    case Superadmin = 'superadmin';
    case Branch = 'branch';
}
