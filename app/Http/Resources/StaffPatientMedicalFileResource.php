<?php

namespace App\Http\Resources;

use App\Models\Visit;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Baris lampiran di `staff/patients/show` [D-186]: bentuk D-185 + info kunjungan (relasi `model` → `doctor` sudah dimuat pemanggil). */
class StaffPatientMedicalFileResource extends StaffMedicalFileResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Media $media */
        $media = $this->resource;
        $visit = $media->model;
        if (! $visit instanceof Visit) {
            return parent::toArray($request);
        }

        return [
            ...parent::toArray($request),
            'visit_id' => $visit->id, 'visit_started_at' => $visit->started_at->toISOString(), 'doctor_name' => $visit->doctor->display_name,
        ];
    }
}
