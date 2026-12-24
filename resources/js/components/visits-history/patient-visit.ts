/**
 * Kontrak riwayat kunjungan (domains/06-clinical-records/backend.md §5, D-191; + `condition_code`/`symbol` D-192).
 * Waktu ISO-8601 UTC; tampilan memformat di zona `branch_timezone`.
 */

/** Baris `visits` `patient/visits/index` (`PatientVisitListResource`). */
export type PatientVisitListItem = {
    id: number;
    patient_name: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    started_at: string;
};

/** Anggota akun untuk chip filter (`members`). */
export type PatientVisitMember = { id: number; name: string };

/** Satu field catatan medis yang terlihat pasien (urutan server, domains/06-clinical-records/spec.md §6). */
export type PatientVisitField = {
    key: string;
    label: string;
    value: string | null;
    /** Hanya pada butir `treatment`: nama tindakan yang dipilih. */
    treatment_choices?: string[];
};

/** Entri odontogram terlihat pasien (D-181 + D-192: kode dan simbol kondisi untuk singkatan D-180 b; + D-228: warna klinik). */
export type PatientOdontogramEntry = {
    tooth_number: number;
    surface: string | null;
    surface_label: string;
    condition_label: string;
    condition_code: string;
    symbol: string | null;
    color: string | null;
    note: string | null;
};

/** Prop `visit` `patient/visits/show` (`PatientVisitResource`, D-181). */
export type PatientVisit = PatientVisitListItem & {
    fields: PatientVisitField[];
    odontogram: { entries: PatientOdontogramEntry[] } | null;
};

/** Item `files` `patient/visits/show` (`PatientMedicalFileResource`, D-191 a). */
export type PatientVisitFile = {
    id: number;
    name: string;
    size: number;
    mime_type: string;
    created_at: string;
    download_url: string;
};

/** Baris `history` (`staff/visits/show`) dan `visits` (`staff/patients/show`): `StaffVisitHistoryResource` (D-191 e). */
export type StaffVisitHistoryItem = {
    id: number;
    started_at: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
};
