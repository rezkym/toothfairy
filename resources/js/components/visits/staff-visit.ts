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

/** Flag aksi `staff/visits/show` (D-167, D-169, D-176 f): simpan langsung dan/atau mengajukan perubahan. */
export type StaffVisitCan = {
    update_medical_record: boolean;
    request_change: boolean;
};

/** Permintaan terbaru asisten sesi pada catatan kunjungan ini (D-176); null untuk dokter/tanpa permintaan. */
export type LatestChangeRequest = {
    id: number;
    status: string;
    status_label: string;
};

/** Field yang diubah di form + nilainya (body `proposed_values` D-175), urut `fields`. */
export type MedicalRecordChanges = {
    fields: { key: MedicalRecordFieldKey; label: string }[];
    proposedValues: Partial<Record<MedicalRecordFieldKey, string>>;
};
