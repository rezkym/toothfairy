<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;

/**
 * Baris hasil pencarian halaman Pasien petugas [D-132]: whitelist identitas walk-in [D-128] + penanda boleh buka detail.
 *
 * @mixin Patient
 */
class StaffPatientListResource extends WalkInPatientResource
{
    public function __construct(Patient $resource, private readonly bool $canViewDetail)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'can_view_detail' => $this->canViewDetail];
    }
}
