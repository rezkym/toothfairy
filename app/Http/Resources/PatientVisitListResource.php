<?php

namespace App\Http\Resources;

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris daftar riwayat kunjungan di portal pasien [D-191 (a), DL-32]: ringan, tanpa isi klinis (field catatan, odontogram) karena
 * isi hanya di detail (`PatientVisitResource`). Pemanggil memuat relasi `patient`, `doctor`, dan `branch`.
 *
 * @mixin Visit
 */
class PatientVisitListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'patient_name' => $this->patient->name, 'doctor_name' => $this->doctor->display_name,
            'branch_name' => $this->branch->name, 'branch_timezone' => $this->branch->timezone,
            'started_at' => $this->started_at->toISOString(),
        ];
    }
}
