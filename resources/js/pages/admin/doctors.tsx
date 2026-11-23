import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { AdminListSection } from '@/components/admin/admin-list-section';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import type { BranchOption } from '@/components/doctors/branch-field';
import { DoctorPracticeDialog } from '@/components/doctors/doctor-practice-dialog';
import type { DoctorPracticeTarget } from '@/components/doctors/doctor-practice-dialog';
import { DoctorInvitesSheet } from '@/components/doctors/doctor-invites-sheet';
import { DoctorBranchesSheet } from '@/components/doctors/doctor-branches-sheet';
import { DoctorSheet } from '@/components/doctors/doctor-sheet';
import { DoctorStatusDialog } from '@/components/doctors/doctor-status-dialog';
import { DoctorTable } from '@/components/doctors/doctor-table';
import type { Doctor } from '@/components/doctors/doctor-table';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/doctors';

/** Props kontrak D-78 (03-system-design §2.2, D-255): daftar berpaginasi server dan bisa dicari (`q`). */
type Props = {
    doctors: Paginated<Doctor>;
    filters: SearchFilter;
    branches: BranchOption[];
    /** False untuk Admin cabang: tanpa tambah dokter, cabang praktik, dan status global (D-242 butir 3b). */
    can_manage_all: boolean;
};

/**
 * `admin/doctors` (design/06 §5, SCHED-02, OPS-07; teks D-79, D-231): tabel nama, cabang (chip), toleransi
 * keterlambatan, jumlah asisten, status (badge); di ponsel menjadi daftar tiga baris (design/03 §6): baris 1 nama +
 * status + menu, baris 2 cabang + toleransi, baris 3 jumlah asisten. Menu "Menu {nama tampil}" (pola `UserTable`, D-214):
 * "Ubah cabang praktik" (sheet) lalu "Nonaktifkan"/"Aktifkan kembali" (dialog); izin halaman = izin aksi (D-229).
 */
export default function Doctors({
    doctors,
    filters,
    branches,
    can_manage_all,
}: Props) {
    const rows = doctors.data;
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
        rows.find((doctor) => doctor.id === branchesId) ?? null;
    const invitesDoctor =
        rows.find((doctor) => doctor.id === invitesId) ?? null;
    const statusDoctor = rows.find((doctor) => doctor.id === statusId) ?? null;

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

                <AdminListSection
                    id="doctor"
                    noun="dokter"
                    search={{
                        label: 'Cari dokter',
                        placeholder: 'Nama dokter',
                    }}
                    url={index.url()}
                    q={filters.q}
                    meta={doctors.meta}
                    links={doctors.links}
                    emptyText="Belum ada dokter. Tambah dokter agar pasien bisa mendaftar ke jadwalnya."
                    paginationLabel="Halaman daftar dokter"
                >
                    {(emptyState) => (
                        <DoctorTable
                            doctors={rows}
                            emptyState={emptyState}
                            canManageAll={can_manage_all}
                            canSeeInvites={canSeeInvites}
                            onEditBranches={(id) => {
                                setBranchesId(id);
                                setBranchesOpen(true);
                            }}
                            onToggleStatus={(id) => {
                                setStatusId(id);
                                setStatusOpen(true);
                            }}
                            onPractice={(target) => {
                                setPractice(target);
                                setPracticeOpen(true);
                            }}
                            onInvites={(id) => {
                                setInvitesId(id);
                                setInvitesOpen(true);
                            }}
                        />
                    )}
                </AdminListSection>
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
