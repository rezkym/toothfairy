<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Patient */
class PatientResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'medical_record_number' => $this->medical_record_number,
            'relationship_to_account' => $this->relationship_to_account?->value,
            'relationship_label' => $this->relationship_to_account?->label(),
            'nik' => $this->nik,
            'birth_date' => $this->birth_date?->format('Y-m-d'),
            'gender' => $this->gender?->value,
            'gender_label' => $this->gender?->label(),
            'address' => $this->address,
            // HP milik anggota sendiri untuk pemilik akun; "Diri sendiri" memakai HP akun dan tidak mengirim kunci ini (D-667).
            ...($this->isFamilyMember() ? ['phone' => $this->phone] : []),
        ];
    }
}
