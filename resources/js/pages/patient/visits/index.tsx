import { Head } from '@inertiajs/react';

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
    visits: PatientVisitListItem[];
    members: PatientVisitMember[];
    filters: { patient: number | null };
};

/**
 * `patient/visits/index` (Riwayat, design/06 §3, MED-11, PRD §11.1; teks D-192 f): h1 "Riwayat kunjungan", tab tautan
 * `Kunjungan | Kontrol`, chip anggota keluarga (>1 anggota), daftar baris seluruh keluarga, kosong. Tanpa tombol utama.
 */
export default function VisitIndex({ visits, members, filters }: Props) {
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

                <PatientVisitList visits={visits} />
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
