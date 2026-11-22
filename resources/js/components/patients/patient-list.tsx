import { PatientTable } from '@/components/patients/patient-table';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import TextLink from '@/components/text-link';
import { Pagination } from '@/components/ui/pagination';
import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';
import { create as walkIn } from '@/routes/staff/walk-in';

export type StaffPatientPage = {
    data: StaffPatientListItem[];
    meta: PaginationMeta;
    links: PaginationLinks;
};

/** Kalimat kosong (design/04 §10): tanpa kata kunci = klinik belum punya pasien yang boleh dicari; dengan kata kunci = tidak ditemukan (D-133 butir 4). */
function EmptyState({
    searched,
    canWalkIn,
}: {
    searched: boolean;
    canWalkIn: boolean;
}) {
    if (!searched) {
        return (
            <p data-test="patient-empty" className="text-muted-foreground">
                Belum ada pasien.
            </p>
        );
    }

    return (
        <p data-test="patient-empty" className="text-muted-foreground">
            {canWalkIn ? (
                <>
                    Pasien tidak ditemukan. Periksa ejaan atau{' '}
                    <TextLink
                        href={walkIn()}
                        data-test="patient-empty-walk-in-link"
                    >
                        Daftarkan walk-in
                    </TextLink>
                </>
            ) : (
                'Pasien tidak ditemukan. Periksa ejaan kata kunci.'
            )}
        </p>
    );
}

/**
 * Isi halaman pasien petugas (D-255): total di atas tabel, tabel, paginasi di bawah (design/04 §7.1); catatan detail
 * terbatas (D-132) bila ada baris yang tidak bisa dibuka.
 */
export function PatientList({
    patients,
    searched,
    canWalkIn,
    showLastVisit,
}: {
    patients: StaffPatientPage;
    searched: boolean;
    canWalkIn: boolean;
    showLastVisit: boolean;
}) {
    if (patients.data.length === 0) {
        return <EmptyState searched={searched} canWalkIn={canWalkIn} />;
    }

    return (
        <>
            <p
                data-test="patient-count"
                className="text-sm text-muted-foreground tabular-nums"
            >
                {patients.meta.total} pasien
            </p>
            {patients.data.some((patient) => !patient.can_view_detail) && (
                <p
                    data-test="patient-no-detail-note"
                    className="text-sm text-muted-foreground"
                >
                    Detail hanya tersedia untuk pasien dari praktik Anda atau
                    yang Anda daftarkan.
                </p>
            )}
            <PatientTable
                patients={patients.data}
                showLastVisit={showLastVisit}
            />
            <Pagination
                meta={patients.meta}
                links={patients.links}
                label="Halaman daftar pasien"
            />
        </>
    );
}
