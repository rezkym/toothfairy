import type {
    MedicalRecordFieldVisibility,
    StaffMedicalRecord,
    StaffVisibility,
    StaffVisit,
    TreatmentChoice,
} from '@/components/visits/staff-visit';

/** Data contoh fiktif props `staff/visits/show` (domains/06-clinical-records/backend.md §5, D-167) untuk Vitest. */
export function staffVisit(overrides: Partial<StaffVisit> = {}): StaffVisit {
    return {
        id: 12,
        patient_name: 'Siti Aminah',
        medical_record_number: 'RM-2036-00001',
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        started_at: '2036-11-10T03:00:00.000000Z',
        ...overrides,
    };
}

export function staffMedicalRecord(
    overrides: Partial<StaffMedicalRecord> = {},
): StaffMedicalRecord {
    return {
        complaint: 'Gigi geraham kiri nyeri',
        findings: null,
        diagnosis: null,
        treatment: null,
        medication: null,
        summary: null,
        recommendation: null,
        internal_note: 'Catatan privat fiktif',
        treatment_choices: [],
        version: 1,
        ...overrides,
    };
}

/** Daftar yang boleh dipilih (prop `treatmentOptions`), nama dari bank tindakan bawaan. */
export function treatmentOptions(): TreatmentChoice[] {
    return [
        { id: 4, name: 'Scaling' },
        { id: 7, name: 'Tambal gigi' },
        { id: 8, name: 'Tambal sementara' },
    ];
}

/** Urutan dan label domains/06-clinical-records/spec.md §6 tanpa odontogram; default DL-26 (terlihat: summary, recommendation). */
export function medicalRecordFields(): MedicalRecordFieldVisibility[] {
    return [
        ['complaint', 'Keluhan', false],
        ['findings', 'Hasil pemeriksaan', false],
        ['diagnosis', 'Diagnosis', false],
        ['treatment', 'Tindakan', false],
        ['medication', 'Obat/resep', false],
        ['summary', 'Ringkasan pemeriksaan', true],
        ['recommendation', 'Rekomendasi perawatan', true],
        ['internal_note', 'Catatan internal', false],
    ].map(([key, label, visible]) => ({
        key: key as MedicalRecordFieldVisibility['key'],
        label: label as string,
        is_visible_to_patient: visible as boolean,
    }));
}

/** Props `visibility` dokter dengan catatan medis (D-182): delapan field urut enum, default DL-26, odontogram tersembunyi. */
export function staffVisibility(
    overrides: Partial<StaffVisibility> = {},
): StaffVisibility {
    return {
        fields: [
            ['complaint', 'Keluhan', false],
            ['findings', 'Hasil pemeriksaan', false],
            ['diagnosis', 'Diagnosis', false],
            ['treatment', 'Tindakan', false],
            ['medication', 'Obat/resep', false],
            ['summary', 'Ringkasan pemeriksaan', true],
            ['recommendation', 'Rekomendasi perawatan', true],
            ['odontogram', 'Odontogram', false],
        ].map(([key, label, visible]) => ({
            key: key as StaffVisibility['fields'][number]['key'],
            label: label as string,
            is_visible_to_patient: visible as boolean,
        })),
        can_update: true,
        record_exists: true,
        request_permission_url: null,
        is_read_only_viewer: false,
        ...overrides,
    };
}
