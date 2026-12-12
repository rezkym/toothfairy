import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { StaffPatientFollowUpTable } from '@/components/follow-ups/staff-patient-follow-up-table';
import { NoFilePermissionAlert } from '@/components/medical-files/medical-file-list';
import type { StaffPatientMedicalFile } from '@/components/medical-files/medical-file';
import { PatientMedicalFileTable } from '@/components/medical-files/patient-medical-file-table';
import {
    PATIENT_LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MIN_LENGTH,
} from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import type { PatientTab } from '@/components/patients/patient-tabs';
import { sentenceEndingWithName } from '@/components/patients/patient-options';
import type { StaffPatient } from '@/components/patients/patient-options';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { StaffVisitHistoryTable } from '@/components/visits-history/staff-visit-history-table';
import { show } from '@/routes/staff/patients';

type Props = {
    tab: PatientTab;
    patient: StaffPatient;
    /** Kata cari yang berlaku di tab aktif (`filters.q`); `null` bila tidak mencari. */
    q: string | null;
    visits: Paginated<StaffVisitHistoryItem> | null;
    files: Paginated<StaffPatientMedicalFile> | null;
    followUps: Paginated<StaffPatientFollowUp> | null;
    canManageFiles: boolean;
};

/**
 * Kolom cari tab aktif (cari otomatis, minimal 2 huruf, D-255): `?tab=` dan `per_page` ikut terbawa dari URL, halaman kembali
 * ke 1. Satu kunci halaman (`page`) dan satu `per_page` untuk ketiga tab, karena hanya tab aktif yang dimuat server.
 */
function TabSearch({
    patient,
    tab,
    label,
    placeholder,
    children,
}: {
    patient: StaffPatient;
    tab: PatientTab;
    label: string;
    placeholder: string;
    /** Tabel berpaginasi tab ini: kolom cari tampil di baris atasnya (D-331). */
    children: ReactNode;
}) {
    const { errors } = usePage().props;

    return (
        <DataTableToolbar
            url={show(patient.id).url}
            search={{
                id: `patient-${tab}-search`,
                label,
                placeholder,
                maxLength: PATIENT_LIST_SEARCH_MAX_LENGTH,
                minLength: PATIENT_LIST_SEARCH_MIN_LENGTH,
                error: errors.q,
            }}
        >
            {children}
        </DataTableToolbar>
    );
}

/**
 * Isi tab `staff/patients/show` (domains/06-clinical-records/ui.md §2.8, D-255, D-265): salah satu daftar riwayat
 * (Kunjungan, Lampiran, Kontrol) berupa Data Table dengan kolom cari otomatis `q` dan paginasi bawaan TanStack (`per_page`).
 * Hanya tab aktif yang dimuat server; tab klinis tanpa hak tidak pernah sampai ke sini (D-244 butir 4). Tanpa teks jumlah.
 */
export function PatientTabContent({
    tab,
    patient,
    q,
    visits,
    files,
    followUps,
    canManageFiles,
}: Props) {
    if (tab === 'visits' && visits !== null) {
        return (
            <StaffVisitHistoryTable
                patientId={patient.id}
                visits={visits}
                emptyState={
                    q === null
                        ? sentenceEndingWithName(
                              'Belum ada kunjungan untuk',
                              patient.name,
                          )
                        : 'Kunjungan tidak ditemukan. Periksa ejaan kata kunci.'
                }
                withToolbar={(dataTable) => (
                    <TabSearch
                        patient={patient}
                        tab={tab}
                        label="Cari kunjungan"
                        placeholder="Dokter atau cabang"
                    >
                        {dataTable}
                    </TabSearch>
                )}
            />
        );
    }

    if (tab === 'files') {
        return files !== null && canManageFiles ? (
            <PatientMedicalFileTable
                patientId={patient.id}
                files={files}
                emptyState={
                    q === null
                        ? sentenceEndingWithName(
                              'Belum ada lampiran untuk',
                              patient.name,
                          )
                        : 'Lampiran tidak ditemukan. Periksa ejaan kata kunci.'
                }
                withToolbar={(dataTable) => (
                    <TabSearch
                        patient={patient}
                        tab={tab}
                        label="Cari lampiran"
                        placeholder="Nama berkas atau dokter"
                    >
                        {dataTable}
                    </TabSearch>
                )}
            />
        ) : (
            <NoFilePermissionAlert />
        );
    }

    if (tab === 'follow-ups' && followUps !== null) {
        return (
            <StaffPatientFollowUpTable
                patientId={patient.id}
                followUps={followUps}
                emptyState={
                    q === null
                        ? sentenceEndingWithName(
                              'Belum ada jadwal kontrol untuk',
                              patient.name,
                          )
                        : 'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.'
                }
                withToolbar={(dataTable) => (
                    <TabSearch
                        patient={patient}
                        tab={tab}
                        label="Cari jadwal kontrol"
                        placeholder="Nama dokter"
                    >
                        {dataTable}
                    </TabSearch>
                )}
            />
        );
    }

    // Ringkasan dirender halaman sendiri (`PatientSummary`, D-341); tidak ada daftar untuk tab ini.
    return null;
}
