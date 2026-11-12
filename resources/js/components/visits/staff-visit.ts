/** Props `staff/visits/show` (03-system-design §2.2, D-167). */
export type StaffVisit = {
    id: number;
    patient_name: string;
    medical_record_number: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    started_at: string;
};

/** Kunci field catatan medis tanpa odontogram, urut glossary §7. */
export type MedicalRecordFieldKey =
    | 'complaint'
    | 'findings'
    | 'diagnosis'
    | 'treatment'
    | 'medication'
    | 'summary'
    | 'recommendation'
    | 'internal_note';

export type StaffMedicalRecord = Record<
    MedicalRecordFieldKey,
    string | null
> & {
    version: number | null;
};

/** Label dari server (glossary §7); `internal_note` selalu `false` (D-167). */
export type MedicalRecordFieldVisibility = {
    key: MedicalRecordFieldKey;
    label: string;
    is_visible_to_patient: boolean;
};
