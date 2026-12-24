import type { OdontogramPayloadEntry } from '@/components/odontogram/odontogram-options';

/** Props `staff/visits/show` (domains/06-clinical-records/backend.md §5, D-167). */
export type StaffVisit = {
    id: number;
    patient_name: string;
    medical_record_number: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    started_at: string;
};

/** Kunci field catatan medis tanpa odontogram, urut domains/06-clinical-records/spec.md §6. */
export type MedicalRecordFieldKey =
    | 'complaint'
    | 'findings'
    | 'diagnosis'
    | 'treatment'
    | 'medication'
    | 'summary'
    | 'recommendation'
    | 'internal_note';

/** Satu tindakan dari bank: id dan nama (pilihan tersimpan memakai salinan nama saat dipilih). */
export type TreatmentChoice = { id: number; name: string };

export type StaffMedicalRecord = Record<
    MedicalRecordFieldKey,
    string | null
> & {
    treatment_choices: TreatmentChoice[];
    version: number | null;
};

/** Label dari server (domains/06-clinical-records/spec.md §6); `internal_note` selalu `false` (D-167). */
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

/** Field yang dapat diajukan: delapan field teks + `odontogram` (daftar entri lengkap, D-178). */
export type ChangeRequestFieldKey = MedicalRecordFieldKey | 'odontogram';

/**
 * Field yang diubah + nilainya (body `proposed_values` D-175), urut `fields`. Tab Pemeriksaan mengisi field teks; tab
 * Odontogram mengisi `odontogram` = daftar entri lengkap pengganti (D-178, D-180 f).
 */
export type MedicalRecordChanges = {
    fields: { key: ChangeRequestFieldKey; label: string }[];
    proposedValues: Partial<Record<MedicalRecordFieldKey, string>> & {
        odontogram?: OdontogramPayloadEntry[];
        treatment_ids?: number[];
    };
};

/** Kunci switch tab Visibilitas: tujuh field teks + `odontogram`, tanpa `internal_note` (D-182). */
export type VisibilityFieldKey =
    | Exclude<MedicalRecordFieldKey, 'internal_note'>
    | 'odontogram';

/** Props `visibility` tab Visibilitas (domains/06-clinical-records/backend.md §5, D-182). */
export type StaffVisibility = {
    fields: {
        key: VisibilityFieldKey;
        label: string;
        is_visible_to_patient: boolean;
    }[];
    can_update: boolean;
    record_exists: boolean;
    request_permission_url: string | null;
    /** Pembaca semua rekam medis (Superadmin): status tampil tanpa switch. */
    is_read_only_viewer: boolean;
};
