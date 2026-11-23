import type { ReactNode } from 'react';
import type { BranchOption } from '@/components/doctors/branch-field';
import { DoctorRowMenu } from '@/components/doctors/doctor-row-menu';
import type { DoctorRowMenuProps } from '@/components/doctors/doctor-row-menu';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

/** Bentuk DoctorResource (03-system-design §2.2, D-78). */
export type Doctor = {
    id: number;
    name: string;
    display_name: string;
    /** Admin cabang: hanya cabangnya, dengan status praktik di cabang itu (D-244 P6). */
    branches: (BranchOption & { practice_active?: boolean })[];
    late_after_minutes: number | null;
    assistants_count: number;
    is_active: boolean;
};

const COLUMN_COUNT = 6;

type DoctorTableProps = Omit<DoctorRowMenuProps, 'doctor'> & {
    doctors: Doctor[];
    emptyState: ReactNode;
};

/**
 * Tabel dokter `admin/doctors` (design/06 §5, SCHED-02, OPS-07; teks D-79, D-231, D-255): nama tampil + nama akun, cabang
 * (chip), toleransi keterlambatan, jumlah asisten, status (badge), dan menu baris. Di ponsel menjadi daftar tiga baris
 * (design/03 §6): baris 1 nama + status + menu, baris 2 cabang + toleransi, baris 3 jumlah asisten. Tanpa baris tabel
 * tetap tampil dan `emptyState` berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function DoctorTable({
    doctors,
    emptyState,
    ...menu
}: DoctorTableProps) {
    return (
        <Table data-test="doctor-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Nama</TableHead>
                    <TableHead>Cabang</TableHead>
                    <TableHead>Toleransi keterlambatan</TableHead>
                    <TableHead className="md:text-right">Asisten</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {doctors.length === 0 && (
                    <TableEmpty columnCount={COLUMN_COUNT}>
                        {emptyState}
                    </TableEmpty>
                )}
                {doctors.map((doctor) => (
                    <TableRow
                        key={doctor.id}
                        data-test={`doctor-${doctor.id}`}
                        className="grid-cols-[minmax(0,1fr)_auto_auto]"
                    >
                        <TableCell className="col-start-1 row-start-1 min-w-0">
                            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                {doctor.display_name}
                            </p>
                            <p
                                data-test={`doctor-${doctor.id}-account`}
                                className="text-sm break-words text-muted-foreground"
                            >
                                {doctor.name}
                            </p>
                        </TableCell>
                        <TableCell
                            data-test={`doctor-${doctor.id}-branches`}
                            className="col-start-1 row-start-2 min-w-0"
                        >
                            {doctor.branches.length === 0 ? (
                                <span className="text-muted-foreground">—</span>
                            ) : (
                                <ul className="flex flex-wrap gap-1.5">
                                    {doctor.branches.map((branch) => (
                                        <li
                                            key={branch.id}
                                            className="max-w-full"
                                        >
                                            <Badge
                                                tone="neutral"
                                                className="max-w-full text-left break-words whitespace-normal"
                                            >
                                                {branch.practice_active ===
                                                false
                                                    ? `${branch.name} (nonaktif)`
                                                    : branch.name}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-2 text-sm text-muted-foreground">
                            {doctor.late_after_minutes === null
                                ? 'Belum diatur'
                                : `${doctor.late_after_minutes} menit`}
                        </TableCell>
                        <TableCell
                            data-test={`doctor-${doctor.id}-assistants`}
                            className="col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums md:text-right md:text-foreground"
                        >
                            <span className="md:hidden">Asisten </span>
                            {doctor.assistants_count}
                        </TableCell>
                        <TableCell
                            data-test={`doctor-${doctor.id}-status`}
                            className="col-start-2 row-start-1 text-right md:text-left"
                        >
                            <Badge
                                tone={doctor.is_active ? 'success' : 'neutral'}
                            >
                                {doctor.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </TableCell>
                        <TableCell className="col-start-3 row-span-2 row-start-1 self-center md:w-px">
                            <DoctorRowMenu doctor={doctor} {...menu} />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
