import { Head, Link, usePage } from '@inertiajs/react';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import type { Paginated } from '@/components/paginated';
import { PatientList } from '@/components/patients/patient-list';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import {
    PATIENT_LIST_SEARCH_MAX_LENGTH,
    PATIENT_LIST_SEARCH_MIN_LENGTH,
} from '@/components/list-search';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/staff/patients';
import { create as walkIn } from '@/routes/staff/walk-in';

/** Props `staff/patients/index` (domains/01-auth-account/backend.md §5, D-132, D-255): paginator Resource; `filters.q === null` = tanpa kata kunci. */
type Props = {
    filters: { q: string | null };
    /** Kolom "Kunjungan terakhir" hanya bagi petugas berhak baca klinis (D-255, jawaban orchestrator Q2). */
    can_view_clinical: boolean;
    patients: Paginated<StaffPatientListItem>;
};

/**
 * `staff/patients/index` (domains/01-auth-account/ui.md §2, AUTH-18, D-132, D-255): tabel seluruh pasien klinik langsung tampil, berpaginasi di
 * server, kolom cari `q` (nama, HP, No. RM, NIK). Tombol "Daftar walk-in" di kepala halaman bagi yang berhak membukanya.
 */
export default function PatientsIndex({
    filters,
    can_view_clinical,
    patients,
}: Props) {
    const { errors, auth } = usePage().props;
    // Pintasan walk-in hanya bagi yang boleh membukanya; kemampuan dihitung server (D-266).
    const canWalkIn = auth.user.can_walk_in;

    return (
        <>
            <Head title="Pasien" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Pasien
                    </h1>
                    {canWalkIn && (
                        <Button
                            asChild
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        >
                            <Link
                                href={walkIn()}
                                data-test="patient-walk-in-button"
                            >
                                Daftar walk-in
                            </Link>
                        </Button>
                    )}
                </header>

                <DataTableToolbar
                    url={index().url}
                    data-test="patient-toolbar"
                    search={{
                        id: 'patient-search',
                        label: 'Cari pasien',
                        placeholder: 'Nama, nomor HP, No. RM, atau NIK',
                        maxLength: PATIENT_LIST_SEARCH_MAX_LENGTH,
                        minLength: PATIENT_LIST_SEARCH_MIN_LENGTH,
                        error: errors.q,
                    }}
                >
                    <section className="space-y-3">
                        <PatientList
                            patients={patients}
                            searched={filters.q !== null}
                            canWalkIn={canWalkIn}
                            showLastVisit={can_view_clinical}
                        />
                    </section>
                </DataTableToolbar>
            </div>
        </>
    );
}

PatientsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Pasien',
            href: index(),
        },
    ],
};
