import { Head, usePage } from '@inertiajs/react';
import { EllipsisVertical, Plus } from 'lucide-react';
import { useState } from 'react';
import type { BranchOption } from '@/components/doctors/branch-field';
import { DoctorPracticeDialog } from '@/components/doctors/doctor-practice-dialog';
import type { DoctorPracticeTarget } from '@/components/doctors/doctor-practice-dialog';
import { DoctorInvitesSheet } from '@/components/doctors/doctor-invites-sheet';
import { DoctorBranchesSheet } from '@/components/doctors/doctor-branches-sheet';
import { DoctorSheet } from '@/components/doctors/doctor-sheet';
import { DoctorStatusDialog } from '@/components/doctors/doctor-status-dialog';
import { focusTrigger } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { index } from '@/routes/admin/doctors';

/** Bentuk DoctorResource (03-system-design §2.2, D-78). */
type Doctor = {
    id: number;
    name: string;
    display_name: string;
    /** Admin cabang: hanya cabangnya, dengan status praktik di cabang itu (D-244 P6). */
    branches: (BranchOption & { practice_active?: boolean })[];
    late_after_minutes: number | null;
    assistants_count: number;
    is_active: boolean;
};

type Props = {
    doctors: Doctor[];
    branches: BranchOption[];
    /** False untuk Admin cabang: tanpa tambah dokter, cabang praktik, dan status global (D-242 butir 3b). */
    can_manage_all: boolean;
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * `admin/doctors` (design/06 §5, SCHED-02, OPS-07; teks D-79, D-231): tabel nama, cabang (chip), toleransi
 * keterlambatan, jumlah asisten, status (badge); di ponsel menjadi daftar tiga baris (design/03 §6): baris 1 nama +
 * status + menu, baris 2 cabang + toleransi, baris 3 jumlah asisten. Menu "Menu {nama tampil}" (pola `UserTable`, D-214):
 * "Ubah cabang praktik" (sheet) lalu "Nonaktifkan"/"Aktifkan kembali" (dialog); izin halaman = izin aksi (D-229).
 */
export default function Doctors({ doctors, branches, can_manage_all }: Props) {
    const [practice, setPractice] = useState<DoctorPracticeTarget | null>(null);
    const [isPracticeOpen, setPracticeOpen] = useState(false);
    const [isAddOpen, setAddOpen] = useState(false);
    const [branchesId, setBranchesId] = useState<number | null>(null);
    const [isBranchesOpen, setBranchesOpen] = useState(false);
    const [invitesId, setInvitesId] = useState<number | null>(null);
    const [isInvitesOpen, setInvitesOpen] = useState(false);
    // Visibilitas saja (pola sidebar); otorisasi tetap di server: `viewAnyForDoctor` (D-241 butir 1, D-242 butir 5).
    const roles = usePage().props.auth.user.roles;
    const canSeeInvites =
        roles.includes('superadmin') || roles.includes('admin');
    const [statusId, setStatusId] = useState<number | null>(null);
    const [isStatusOpen, setStatusOpen] = useState(false);
    const branchesDoctor =
        doctors.find((doctor) => doctor.id === branchesId) ?? null;
    const invitesDoctor =
        doctors.find((doctor) => doctor.id === invitesId) ?? null;
    const statusDoctor =
        doctors.find((doctor) => doctor.id === statusId) ?? null;

    return (
        <>
            <Head title="Dokter" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Dokter
                    </h1>
                    {can_manage_all && (
                        <Button
                            type="button"
                            data-test="add-doctor-button"
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                            onClick={() => setAddOpen(true)}
                        >
                            <Plus aria-hidden />
                            Tambah dokter
                        </Button>
                    )}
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
                                <th className={HEAD}>Status</th>
                                <th className={HEAD}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {doctors.map((doctor) => (
                                <tr
                                    key={doctor.id}
                                    data-test={`doctor-${doctor.id}`}
                                    className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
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
                                                                {branch.practice_active ===
                                                                false
                                                                    ? `${branch.name} (nonaktif)`
                                                                    : branch.name}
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
                                        className={`col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums md:text-right md:text-foreground ${CELL}`}
                                    >
                                        <span className="md:hidden">
                                            Asisten{' '}
                                        </span>
                                        {doctor.assistants_count}
                                    </td>
                                    <td
                                        data-test={`doctor-${doctor.id}-status`}
                                        className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                    >
                                        <Badge
                                            tone={
                                                doctor.is_active
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {doctor.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </Badge>
                                    </td>
                                    <td
                                        className={`col-start-3 row-span-2 row-start-1 self-center ${CELL} md:w-px`}
                                    >
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Menu ${doctor.display_name}`}
                                                    data-test={`doctor-${doctor.id}-menu`}
                                                    className="size-11 md:size-8"
                                                >
                                                    <EllipsisVertical
                                                        aria-hidden
                                                        className="size-5"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {can_manage_all ? (
                                                    <>
                                                        <DropdownMenuItem
                                                            data-test={`doctor-${doctor.id}-edit-branches`}
                                                            className={
                                                                MENU_ITEM
                                                            }
                                                            onSelect={() => {
                                                                setBranchesId(
                                                                    doctor.id,
                                                                );
                                                                setBranchesOpen(
                                                                    true,
                                                                );
                                                            }}
                                                        >
                                                            Ubah cabang praktik
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            data-test={`doctor-${doctor.id}-toggle-status`}
                                                            className={
                                                                MENU_ITEM
                                                            }
                                                            onSelect={() => {
                                                                setStatusId(
                                                                    doctor.id,
                                                                );
                                                                setStatusOpen(
                                                                    true,
                                                                );
                                                            }}
                                                        >
                                                            {doctor.is_active
                                                                ? 'Nonaktifkan'
                                                                : 'Aktifkan kembali'}
                                                        </DropdownMenuItem>
                                                    </>
                                                ) : (
                                                    doctor.branches.map(
                                                        (branch) => (
                                                            <DropdownMenuItem
                                                                key={branch.id}
                                                                data-test={`doctor-${doctor.id}-practice-${branch.id}`}
                                                                className={
                                                                    MENU_ITEM
                                                                }
                                                                onSelect={() => {
                                                                    setPractice(
                                                                        {
                                                                            doctorId:
                                                                                doctor.id,
                                                                            doctorName:
                                                                                doctor.display_name,
                                                                            branchId:
                                                                                branch.id,
                                                                            branchName:
                                                                                branch.name,
                                                                            active:
                                                                                branch.practice_active !==
                                                                                false,
                                                                        },
                                                                    );
                                                                    setPracticeOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                            >
                                                                {branch.practice_active ===
                                                                false
                                                                    ? `Aktifkan kembali di ${branch.name}`
                                                                    : `Nonaktifkan di ${branch.name}`}
                                                            </DropdownMenuItem>
                                                        ),
                                                    )
                                                )}
                                                {canSeeInvites &&
                                                    doctor.branches.length >
                                                        0 && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                data-test={`doctor-${doctor.id}-invites`}
                                                                className={
                                                                    MENU_ITEM
                                                                }
                                                                onSelect={() => {
                                                                    setInvitesId(
                                                                        doctor.id,
                                                                    );
                                                                    setInvitesOpen(
                                                                        true,
                                                                    );
                                                                }}
                                                            >
                                                                Undangan asisten
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            {can_manage_all && (
                <DoctorSheet
                    branches={branches}
                    open={isAddOpen}
                    onOpenChange={setAddOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, 'add-doctor-button')
                    }
                />
            )}

            <DoctorPracticeDialog
                target={practice}
                open={isPracticeOpen}
                onOpenChange={setPracticeOpen}
                onCloseAutoFocus={(event) =>
                    practice &&
                    focusTrigger(event, `doctor-${practice.doctorId}-menu`)
                }
            />

            {branchesDoctor !== null && (
                <DoctorBranchesSheet
                    doctor={branchesDoctor}
                    branches={branches}
                    open={isBranchesOpen}
                    onOpenChange={setBranchesOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, `doctor-${branchesDoctor.id}-menu`)
                    }
                />
            )}

            {invitesDoctor !== null && (
                <DoctorInvitesSheet
                    doctor={invitesDoctor}
                    open={isInvitesOpen}
                    onOpenChange={setInvitesOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, `doctor-${invitesDoctor.id}-menu`)
                    }
                />
            )}

            <DoctorStatusDialog
                target={statusDoctor}
                open={isStatusOpen}
                onOpenChange={setStatusOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, `doctor-${statusDoctor?.id}-menu`)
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
