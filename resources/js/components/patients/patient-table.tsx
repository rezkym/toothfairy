import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { accountText } from '@/components/patients/patient-options';
import type { StaffPatientListItem } from '@/components/patients/patient-options';
import { Button } from '@/components/ui/button';
import { formatLongDate } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';
import { index, show } from '@/routes/staff/patients';

function lastVisitText(patient: StaffPatientListItem): string {
    return patient.last_visit
        ? formatLongDate(
              patient.last_visit.started_at,
              patient.last_visit.timezone,
          )
        : '—';
}

function PatientNameCell({ patient }: { patient: StaffPatientListItem }) {
    return (
        <>
            {patient.can_view_detail ? (
                <Button
                    asChild
                    variant="link"
                    className="h-auto min-h-11 justify-start p-0 text-left text-base font-semibold break-words whitespace-normal md:h-auto md:min-h-6 md:text-sm md:font-medium"
                >
                    <Link
                        href={show(patient.id)}
                        data-test={`patient-name-link-${patient.id}`}
                    >
                        {patient.name}
                    </Link>
                </Button>
            ) : (
                <span className="text-base font-semibold break-words md:text-sm md:font-medium">
                    {patient.name}
                </span>
            )}
            <p className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                {patient.medical_record_number}
            </p>
        </>
    );
}

function PatientAccountCell({ patient }: { patient: StaffPatientListItem }) {
    return (
        <>
            <p className="break-words">{accountText(patient)}</p>
            {patient.account_phone !== null && (
                <p className="text-muted-foreground tabular-nums">
                    {formatPhone(patient.account_phone)}
                </p>
            )}
        </>
    );
}

function PatientActionCell({ patient }: { patient: StaffPatientListItem }) {
    return patient.can_view_detail ? (
        <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
            <Link
                href={show(patient.id)}
                aria-label={`Lihat ${patient.name}`}
                data-test={`view-patient-${patient.id}`}
            >
                Lihat
            </Link>
        </Button>
    ) : (
        <span
            data-test={`patient-no-detail-${patient.id}`}
            className="text-sm text-muted-foreground"
        >
            Detail tidak tersedia
        </span>
    );
}

const columnHelper = createDataTableColumnHelper<StaffPatientListItem>();

// Hanya identitas yang dapat diurutkan: urutan menurut "Kunjungan terakhir" akan membocorkan data klinis (D-128, D-132).
const nameColumn = columnHelper.accessor('name', {
    id: 'name',
    header: 'Pasien',
    enableSorting: true,
    cell: ({ row }) => <PatientNameCell patient={row.original} />,
    meta: { cell: 'col-start-1 row-start-1 min-w-0 md:w-1/3' },
});

const phoneColumn = columnHelper.accessor('phone', {
    id: 'phone',
    header: 'Nomor HP',
    cell: ({ row: { original: patient } }) => (
        <>
            <span className="md:hidden">HP </span>
            {patient.phone === null ? '—' : formatPhone(patient.phone)}
        </>
    ),
    meta: {
        cell: 'col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:whitespace-nowrap',
    },
});

const accountColumn = columnHelper.display({
    id: 'account',
    header: 'Akun',
    cell: ({ row }) => <PatientAccountCell patient={row.original} />,
    meta: { cell: 'col-span-2 col-start-1 min-w-0 text-sm' },
});

const lastVisitColumn = columnHelper.display({
    id: 'last_visit',
    header: 'Kunjungan terakhir',
    cell: ({ row }) => (
        <>
            <span className="md:hidden">Kunjungan terakhir </span>
            {lastVisitText(row.original)}
        </>
    ),
    meta: { cell: 'col-span-2 col-start-1 text-sm text-muted-foreground' },
});

const actionsColumn = columnHelper.display({
    id: 'actions',
    header: 'Aksi',
    cell: ({ row }) => <PatientActionCell patient={row.original} />,
    meta: {
        hideHeader: true,
        cell: 'col-start-2 row-span-2 row-start-1 self-center text-right',
    },
});

// Dua susunan kolom dengan referensi tetap (TanStack butuh kolom stabil); dipilih menurut hak baca klinis petugas.
const PATIENT_COLUMNS = columnHelper.columns([
    nameColumn,
    phoneColumn,
    accountColumn,
    actionsColumn,
]);

const PATIENT_COLUMNS_WITH_LAST_VISIT = columnHelper.columns([
    nameColumn,
    phoneColumn,
    accountColumn,
    lastVisitColumn,
    actionsColumn,
]);

/**
 * Tabel pasien petugas (D-265, design/04-components/04-data-table.md §Pemakaian dan fitur, domains/01-auth-account/ui.md §2, D-255): Pasien (nama + No. RM), Nomor HP, Akun, Kunjungan
 * terakhir (hanya bila `showLastVisit`), Aksi. Hanya kolom Pasien yang dapat diurutkan di server. Ponsel: daftar baris
 * (design/03-layout-navigation.md §6). Baris `can_view_detail=false` tanpa tautan/tombol (D-132).
 */
export function PatientTable({
    patients,
    showLastVisit,
    emptyState,
}: {
    patients: Paginated<StaffPatientListItem>;
    showLastVisit: boolean;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: showLastVisit
            ? PATIENT_COLUMNS_WITH_LAST_VISIT
            : PATIENT_COLUMNS,
        rows: patients.data,
        paginator: patients,
        getRowId: (patient) => String(patient.id),
        selectable: false,
        url: index().url,
    });

    return (
        <DataTable
            table={table}
            data-test="patient-table"
            emptyState={emptyState}
            pagination={{ label: 'Halaman daftar pasien' }}
            rowProps={(patient) => ({ 'data-test': `patient-${patient.id}` })}
        />
    );
}
