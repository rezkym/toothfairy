import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { StaffFollowUpList } from '@/components/follow-ups/staff-follow-up-list';
import type { StaffPatientMedicalFile } from '@/components/medical-files/medical-file';
import {
    MedicalFileList,
    NoFilePermissionAlert,
} from '@/components/medical-files/medical-file-list';
import type { Paginated } from '@/components/paginated';
import { PatientInfoCards } from '@/components/patients/patient-info-cards';
import type { PatientTab } from '@/components/patients/patient-tabs';
import type { StaffPatient } from '@/components/patients/patient-options';
import { PATIENT_LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import { SearchField } from '@/components/search-field';
import { Pagination } from '@/components/ui/pagination';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { StaffVisitHistoryList } from '@/components/visits-history/staff-visit-history-list';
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
    /** Zona tanggal item tanpa zona cabang (D-73, pola D-187 f). */
    timeZone: string;
};

/** Kolom cari tab aktif: `?tab=` ikut terbawa, halaman kembali ke 1 (D-255, desain parameter tab Q5). */
function TabSearch({
    patient,
    tab,
    q,
    label,
    placeholder,
}: {
    patient: StaffPatient;
    tab: PatientTab;
    q: string | null;
    label: string;
    placeholder: string;
}) {
    const { errors } = usePage().props;

    return (
        <SearchField
            id={`patient-${tab}-search`}
            label={label}
            placeholder={placeholder}
            url={show(patient.id).url}
            value={q}
            params={{ tab }}
            maxLength={PATIENT_LIST_SEARCH_MAX_LENGTH}
            error={errors.q}
        />
    );
}

function Summary({ patient }: { patient: StaffPatient }) {
    return (
        <section className="space-y-3">
            <h2
                data-test="patient-info-heading"
                className="text-base font-semibold"
            >
                Identitas
            </h2>
            <PatientInfoCards patient={patient} />
        </section>
    );
}

function Paged({
    search,
    page,
    label,
    children,
}: {
    search: ReactNode;
    page: Paginated<unknown>;
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-4">
            {search}
            {children}
            <Pagination meta={page.meta} links={page.links} label={label} />
        </div>
    );
}

/**
 * Isi tab `staff/patients/show` (design/06 §4, D-255): Ringkasan (kartu identitas) atau salah satu daftar riwayat
 * (Kunjungan, Lampiran, Kontrol) — daftar baris `design/04` §7.2 + kolom cari `q` + paginasi bersama. Hanya tab aktif yang
 * dimuat server; tab klinis tanpa hak tidak pernah sampai ke sini (D-244 butir 4).
 */
export function PatientTabContent({
    tab,
    patient,
    q,
    visits,
    files,
    followUps,
    canManageFiles,
    timeZone,
}: Props) {
    const search = (label: string, placeholder: string) => (
        <TabSearch
            patient={patient}
            tab={tab}
            q={q}
            label={label}
            placeholder={placeholder}
        />
    );

    if (tab === 'visits' && visits !== null) {
        return (
            <Paged
                search={search('Cari kunjungan', 'Dokter atau cabang')}
                page={visits}
                label="Halaman kunjungan pasien"
            >
                <StaffVisitHistoryList
                    testId="patient-visit-history"
                    heading="Kunjungan"
                    emptyText={
                        q === null
                            ? `Belum ada kunjungan untuk ${patient.name}.`
                            : 'Kunjungan tidak ditemukan. Periksa ejaan kata kunci.'
                    }
                    visits={visits.data}
                    total={visits.meta.total}
                />
            </Paged>
        );
    }

    if (tab === 'files') {
        return files !== null && canManageFiles ? (
            <Paged
                search={search('Cari lampiran', 'Nama berkas atau dokter')}
                page={files}
                label="Halaman lampiran pasien"
            >
                <MedicalFileList
                    variant="patient"
                    heading="Lampiran"
                    emptyText={
                        q === null
                            ? `Belum ada lampiran untuk ${patient.name}.`
                            : 'Lampiran tidak ditemukan. Periksa ejaan kata kunci.'
                    }
                    timeZone={timeZone}
                    files={files.data}
                    total={files.meta.total}
                />
            </Paged>
        ) : (
            <NoFilePermissionAlert />
        );
    }

    if (tab === 'follow-ups' && followUps !== null) {
        return (
            <Paged
                search={search('Cari jadwal kontrol', 'Nama dokter')}
                page={followUps}
                label="Halaman jadwal kontrol pasien"
            >
                <StaffFollowUpList
                    variant="patient"
                    emptyText={
                        q === null
                            ? `Belum ada jadwal kontrol untuk ${patient.name}.`
                            : 'Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci.'
                    }
                    timeZone={timeZone}
                    followUps={followUps.data}
                    total={followUps.meta.total}
                />
            </Paged>
        );
    }

    return <Summary patient={patient} />;
}
