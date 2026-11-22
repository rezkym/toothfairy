import { Head, usePage } from '@inertiajs/react';

import type { Paginated } from '@/components/paginated';
import { PATIENT_LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import { SearchField } from '@/components/search-field';
import { Pagination } from '@/components/ui/pagination';
import { FamilyMemberChips } from '@/components/visits-history/family-member-chips';
import { PatientHistoryTabs } from '@/components/visits-history/patient-history-tabs';
import type {
    PatientVisitListItem,
    PatientVisitMember,
} from '@/components/visits-history/patient-visit';
import { PatientVisitList } from '@/components/visits-history/patient-visit-list';
import { index } from '@/routes/patient/visits';

/** Props `patient/visits/index` (03-system-design §2.2 "Riwayat kunjungan", D-191 a). */
type Props = {
    visits: Paginated<PatientVisitListItem>;
    members: PatientVisitMember[];
    /** `patient` = anggota yang disaring (D-191 a), `q` = kata cari (D-255). */
    filters: { patient: number | null; q: string | null };
};

/**
 * `patient/visits/index` (Riwayat, design/06 §3, MED-11, PRD §11.1; teks D-192 f): h1 "Riwayat kunjungan", tab tautan
 * `Kunjungan | Kontrol`, chip anggota keluarga (>1 anggota), kolom cari (anggota, dokter, cabang), daftar baris seluruh
 * keluarga berpaginasi (D-255), kosong. Tanpa tombol utama.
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

                <SearchField
                    id="visit-search"
                    label="Cari riwayat kunjungan"
                    placeholder="Anggota keluarga, dokter, atau cabang"
                    url={index().url}
                    value={filters.q}
                    params={
                        filters.patient === null
                            ? {}
                            : { patient: filters.patient }
                    }
                    maxLength={PATIENT_LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                <PatientVisitList
                    visits={visits.data}
                    emptyText={
                        filters.q === null
                            ? undefined
                            : 'Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci.'
                    }
                />

                <Pagination
                    meta={visits.meta}
                    links={visits.links}
                    label="Halaman riwayat kunjungan"
                />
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
