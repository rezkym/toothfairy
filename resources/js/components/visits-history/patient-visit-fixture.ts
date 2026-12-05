import type {
    PatientOdontogramEntry,
    PatientVisit,
    PatientVisitFile,
    PatientVisitListItem,
    StaffVisitHistoryItem,
} from '@/components/visits-history/patient-visit';

/** Data contoh fiktif riwayat kunjungan (D-191) untuk Vitest. 2036-11-10 03:00 UTC = Senin, 10 November 2036 10.00 WIB. */
export function patientVisitListItem(
    overrides: Partial<PatientVisitListItem> = {},
): PatientVisitListItem {
    return {
        id: 5,
        patient_name: 'Siti Aminah',
        doctor_name: 'drg. Rina',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        started_at: '2036-11-10T03:00:00.000Z',
        ...overrides,
    };
}

export function patientOdontogramEntry(
    overrides: Partial<PatientOdontogramEntry> = {},
): PatientOdontogramEntry {
    return {
        tooth_number: 16,
        surface: 'occlusal',
        surface_label: 'Oklusal/Insisal',
        condition_label: 'Karies (berlubang)',
        condition_code: 'caries',
        symbol: null,
        color: null,
        note: 'Lubang dalam',
        ...overrides,
    };
}

export function patientVisit(
    overrides: Partial<PatientVisit> = {},
): PatientVisit {
    return {
        ...patientVisitListItem(),
        fields: [
            {
                key: 'summary',
                label: 'Ringkasan pemeriksaan',
                value: 'Gigi geraham kiri berlubang.',
            },
            {
                key: 'recommendation',
                label: 'Rekomendasi perawatan',
                value: null,
            },
        ],
        odontogram: null,
        ...overrides,
    };
}

export function patientVisitFile(
    overrides: Partial<PatientVisitFile> = {},
): PatientVisitFile {
    return {
        id: 7,
        name: 'Rontgen panoramik',
        size: 2_621_440,
        mime_type: 'image/jpeg',
        created_at: '2036-11-10T03:30:00.000Z',
        download_url: '/files/7/download',
        ...overrides,
    };
}

export function staffVisitHistoryItem(
    overrides: Partial<StaffVisitHistoryItem> = {},
): StaffVisitHistoryItem {
    return {
        id: 11,
        started_at: '2036-11-10T03:00:00.000Z',
        doctor_name: 'drg. Budi',
        branch_name: 'Cabang Timur',
        branch_timezone: 'Asia/Makassar',
        ...overrides,
    };
}
