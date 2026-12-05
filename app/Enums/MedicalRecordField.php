<?php

namespace App\Enums;

enum MedicalRecordField: string
{
    case Complaint = 'complaint';
    case Findings = 'findings';
    case Diagnosis = 'diagnosis';
    case Treatment = 'treatment';
    case Medication = 'medication';
    case Summary = 'summary';
    case Recommendation = 'recommendation';
    case Odontogram = 'odontogram';
    case InternalNote = 'internal_note';

    public function label(): string
    {
        return match ($this) {
            self::Complaint => 'Keluhan',
            self::Findings => 'Hasil pemeriksaan',
            self::Diagnosis => 'Diagnosis',
            self::Treatment => 'Tindakan',
            self::Medication => 'Obat/resep',
            self::Summary => 'Ringkasan pemeriksaan',
            self::Recommendation => 'Rekomendasi perawatan',
            self::Odontogram => 'Odontogram',
            self::InternalNote => 'Catatan internal',
        };
    }

    /**
     * Dipakai bila tidak ada baris di medical_record_visibilities (DL-26).
     */
    public function isVisibleToPatientByDefault(): bool
    {
        return in_array($this, [self::Summary, self::Recommendation], true);
    }
}
