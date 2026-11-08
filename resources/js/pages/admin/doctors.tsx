import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { DoctorSheet } from '@/components/doctors/doctor-sheet';
import type { BranchOption } from '@/components/doctors/doctor-sheet';
import { focusTrigger } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/doctors';

/** Bentuk DoctorResource (03-system-design §2.2, D-78). */
type Doctor = {
    id: number;
    name: string;
    display_name: string;
    branches: BranchOption[];
    late_after_minutes: number | null;
    assistants_count: number;
};

type Props = {
    doctors: Doctor[];
    branches: BranchOption[];
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

/**
 * `admin/doctors` (design/06 §5, SCHED-02; teks D-79): tabel nama, cabang (chip), toleransi
 * keterlambatan, jumlah asisten; di ponsel menjadi daftar dua baris (design/03 §6): baris 1 nama +
 * jumlah asisten, baris 2 cabang + toleransi. Hanya daftar + tambah (D-78).
 */
export default function Doctors({ doctors, branches }: Props) {
    const [isAddOpen, setAddOpen] = useState(false);

    return (
        <>
            <Head title="Dokter" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Dokter
                    </h1>
                    <Button
                        type="button"
                        data-test="add-doctor-button"
                        className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        onClick={() => setAddOpen(true)}
                    >
                        <Plus aria-hidden />
                        Tambah dokter
                    </Button>
                </header>

                {doctors.length === 0 ? (
                    <p className="text-muted-foreground">
                        Belum ada dokter. Tambah dokter agar pasien bisa
                        mendaftar ke jadwalnya.
                    </p>
                ) : (
                    <table
                        data-test="doctor-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className={HEAD}>Nama</th>
                                <th className={HEAD}>Cabang</th>
                                <th className={HEAD}>
                                    Toleransi keterlambatan
                                </th>
                                <th className={`${HEAD} md:text-right`}>
                                    Asisten
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {doctors.map((doctor) => (
                                <tr
                                    key={doctor.id}
                                    data-test={`doctor-${doctor.id}`}
                                    className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
                                >
                                    <td
                                        className={`col-start-1 row-start-1 min-w-0 ${CELL}`}
                                    >
                                        <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                            {doctor.display_name}
                                        </p>
                                        <p
                                            data-test={`doctor-${doctor.id}-account`}
                                            className="text-sm break-words text-muted-foreground"
                                        >
                                            {doctor.name}
                                        </p>
                                    </td>
                                    <td
                                        data-test={`doctor-${doctor.id}-branches`}
                                        className={`col-start-1 row-start-2 min-w-0 ${CELL}`}
                                    >
                                        {doctor.branches.length === 0 ? (
                                            <span className="text-muted-foreground">
                                                —
                                            </span>
                                        ) : (
                                            <ul className="flex flex-wrap gap-1.5">
                                                {doctor.branches.map(
                                                    (branch) => (
                                                        <li
                                                            key={branch.id}
                                                            className="max-w-full"
                                                        >
                                                            <Badge
                                                                tone="neutral"
                                                                className="max-w-full text-left break-words whitespace-normal"
                                                            >
                                                                {branch.name}
                                                            </Badge>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        )}
                                    </td>
                                    <td
                                        className={`col-start-2 row-start-2 text-sm text-muted-foreground ${CELL}`}
                                    >
                                        {doctor.late_after_minutes === null
                                            ? 'Belum diatur'
                                            : `${doctor.late_after_minutes} menit`}
                                    </td>
                                    <td
                                        data-test={`doctor-${doctor.id}-assistants`}
                                        className={`col-start-2 row-start-1 text-sm text-muted-foreground tabular-nums md:text-right md:text-foreground ${CELL}`}
                                    >
                                        <span className="md:hidden">
                                            Asisten{' '}
                                        </span>
                                        {doctor.assistants_count}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            <DoctorSheet
                branches={branches}
                open={isAddOpen}
                onOpenChange={setAddOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'add-doctor-button')
                }
            />
        </>
    );
}

Doctors.layout = {
    breadcrumbs: [
        {
            title: 'Dokter',
            href: index(),
        },
    ],
};
