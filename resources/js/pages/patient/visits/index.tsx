import { Head, usePage } from '@inertiajs/react';

import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import {
    PATIENT_LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MIN_LENGTH,
} from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { FamilyMemberChips } from '@/components/visits-history/family-member-chips';
import { PatientHistoryTabs } from '@/components/visits-history/patient-history-tabs';
import type {
    PatientVisitListItem,
    PatientVisitMember,
} from '@/components/visits-history/patient-visit';
import { PatientVisitTable } from '@/components/visits-history/patient-visit-table';
import { index } from '@/routes/patient/visits';

/** Props `patient/visits/index` (domains/06-clinical-records/backend.md §5.2 (`patient/visits/index`), D-191 a). */
type Props = {
    visits: Paginated<PatientVisitListItem>;
    members: PatientVisitMember[];
    /** `patient` = anggota yang disaring (D-191 a), `q` = kata cari (D-255). */
    filters: { patient: number | null; q: string | null };
};

/**
 * `patient/visits/index` (Riwayat, domains/06-clinical-records/ui.md §2.7, MED-11, domains/06-clinical-records/ui.md §1; teks D-192 f): h1 "Riwayat kunjungan", tab tautan
 * `Kunjungan | Kontrol`, chip anggota keluarga (>1 anggota), kolom cari (anggota, dokter, cabang), daftar baris seluruh
 * keluarga berupa Data Table (D-255, D-265) dengan cari otomatis dan paginasi bawaan TanStack, kosong. Tanpa tombol utama.
 */
export default function VisitIndex({ visits, members, filters }: Props) {
    const { errors } = usePage().props;

    return (
        <>
            <Head title="Riwayat kunjungan" />

            <div className="space-y-6">
                {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
                <h1 className="hidden text-2xl font-semibold lg:block">
                    Riwayat kunjungan
                </h1>

                <div className="space-y-3">
                    <PatientHistoryTabs active="visits" />
                    <FamilyMemberChips
                        members={members}
                        selected={filters.patient}
                    />
                </div>

                <DataTableToolbar
                    url={index().url}
                    search={{
                        id: 'visit-search',
                        label: 'Cari riwayat kunjungan',
                        placeholder: 'Anggota keluarga, dokter, atau cabang',
                        maxLength: PATIENT_LIST_SEARCH_MAX_LENGTH,
                        minLength: PATIENT_LIST_SEARCH_MIN_LENGTH,
                        error: errors.q,
                    }}
                >
                    <PatientVisitTable
                        visits={visits}
                        emptyState={
                            filters.q === null
                                ? 'Belum ada riwayat kunjungan.'
                                : 'Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci.'
                        }
                    />
                </DataTableToolbar>
            </div>
        </>
    );
}

VisitIndex.layout = {
    breadcrumbs: [
        {
            title: 'Riwayat kunjungan',
            href: index(),
        },
    ],
};
