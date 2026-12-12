import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDoctorActions } from '@/components/doctors/doctor-actions-context';
import { DoctorRowMenu } from '@/components/doctors/doctor-row-menu';
import type { Doctor } from '@/components/doctors/doctor-table';
import { Badge } from '@/components/ui/badge';

function DoctorBranchesCell({ doctor }: { doctor: Doctor }) {
    return doctor.branches.length === 0 ? (
        <span className="text-muted-foreground">—</span>
    ) : (
        <ul className="flex flex-wrap gap-1.5">
            {doctor.branches.map((branch) => (
                <li key={branch.id} className="max-w-full">
                    <Badge
                        tone="neutral"
                        className="max-w-full text-left break-words whitespace-normal"
                    >
                        {branch.practice_active === false
                            ? `${branch.name} (nonaktif)`
                            : branch.name}
                    </Badge>
                </li>
            ))}
        </ul>
    );
}

function DoctorMenuCell({ doctor }: { doctor: Doctor }) {
    return <DoctorRowMenu doctor={doctor} {...useDoctorActions()} />;
}

const columnHelper = createDataTableColumnHelper<Doctor>();

/**
 * Kolom tabel dokter `admin/doctors` (domains/02-access-organization/ui.md §2.2, SCHED-02, OPS-07; teks D-79, D-231, D-255, D-265): nama tampil + nama
 * akun, cabang (chip), toleransi keterlambatan, jumlah asisten, status (badge), dan menu baris. Tanpa urut kolom. Ponsel:
 * daftar tiga baris (design/03-layout-navigation.md §6): baris 1 nama + status + menu, baris 2 cabang + toleransi, baris 3 jumlah asisten.
 */
export const doctorColumns = columnHelper.columns([
    columnHelper.accessor('display_name', {
        id: 'name',
        header: 'Nama',
        cell: ({ row }) => (
            <>
                <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                    {row.original.display_name}
                </p>
                <p
                    data-test={`doctor-${row.original.id}-account`}
                    className="text-sm break-words text-muted-foreground"
                >
                    {row.original.name}
                </p>
            </>
        ),
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.display({
        id: 'branches',
        header: 'Cabang',
        cell: ({ row }) => <DoctorBranchesCell doctor={row.original} />,
        meta: { testId: 'branches', cell: 'col-start-1 row-start-2 min-w-0' },
    }),
    columnHelper.accessor('late_after_minutes', {
        id: 'late_tolerance',
        header: 'Toleransi keterlambatan',
        cell: ({ row }) =>
            row.original.late_after_minutes === null
                ? 'Belum diatur'
                : `${row.original.late_after_minutes} menit`,
        meta: {
            cell: 'col-start-2 row-start-2 text-sm text-muted-foreground',
        },
    }),
    columnHelper.accessor('assistants_count', {
        id: 'assistants',
        header: 'Asisten',
        cell: ({ row }) => (
            <>
                <span className="md:hidden">Asisten </span>
                {row.original.assistants_count}
            </>
        ),
        meta: {
            head: 'md:text-right',
            testId: 'assistants',
            cell: 'col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums md:text-right md:text-foreground',
        },
    }),
    columnHelper.accessor('is_active', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={row.original.is_active ? 'success' : 'neutral'}>
                {row.original.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
        ),
        meta: {
            testId: 'status',
            cell: 'col-start-2 row-start-1 text-right md:text-left',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <DoctorMenuCell doctor={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-2 row-start-1 self-center md:w-px',
        },
    }),
]);
