import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { BranchOpeningHoursSheet } from '@/components/branches/branch-opening-hours-sheet';
import { BranchSheet } from '@/components/branches/branch-sheet';
import type { Branch } from '@/components/branches/branch-sheet';
import { BranchTable } from '@/components/branches/branch-table';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/branches';

/** Props kontrak D-76 (domains/02-access-organization/backend.md §5, D-255): daftar berpaginasi server dan bisa dicari (`q`). */
type Props = {
    branches: Paginated<Branch>;
    filters: SearchFilter;
    /** False untuk Admin cabang: tanpa "Tambah cabang", sheet ubah terbatas nama, alamat, dan nomor kontak (P2, D-244). */
    can_manage_all: boolean;
};

/**
 * `admin/branches` (domains/02-access-organization/ui.md §2.1, SCHED-01, OPS-07; teks D-77): tabel nama, alamat, zona waktu (+ status);
 * di ponsel menjadi daftar dua baris (design/03-layout-navigation.md §6): baris 1 nama + status, baris 2 alamat · zona waktu.
 */
export default function Branches({ branches, filters, can_manage_all }: Props) {
    const rows = branches.data;
    const [isAddOpen, setAddOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [isEditOpen, setEditOpen] = useState(false);
    const editBranch = rows.find((branch) => branch.id === editId) ?? null;
    const [hoursId, setHoursId] = useState<number | null>(null);
    const [isHoursOpen, setHoursOpen] = useState(false);
    const hoursBranch = rows.find((branch) => branch.id === hoursId) ?? null;

    return (
        <>
            <Head title="Cabang" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Cabang
                    </h1>
                    {can_manage_all && (
                        <Button
                            type="button"
                            data-test="add-branch-button"
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                            onClick={() => setAddOpen(true)}
                        >
                            <Plus aria-hidden />
                            Tambah cabang
                        </Button>
                    )}
                </header>

                <BranchTable
                    branches={branches}
                    q={filters.q}
                    onEdit={(id) => {
                        setEditId(id);
                        setEditOpen(true);
                    }}
                    onOpeningHours={(id) => {
                        setHoursId(id);
                        setHoursOpen(true);
                    }}
                />
            </div>

            {can_manage_all && (
                <BranchSheet
                    branch={null}
                    open={isAddOpen}
                    onOpenChange={setAddOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, 'add-branch-button')
                    }
                />
            )}

            <BranchSheet
                branch={editBranch}
                limited={!can_manage_all}
                open={isEditOpen && editBranch !== null}
                onOpenChange={setEditOpen}
                onCloseAutoFocus={(event) =>
                    editBranch &&
                    focusTrigger(event, `edit-branch-${editBranch.id}`)
                }
            />

            {hoursBranch !== null && (
                <BranchOpeningHoursSheet
                    branch={hoursBranch}
                    open={isHoursOpen}
                    onOpenChange={setHoursOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(
                            event,
                            `opening-hours-branch-${hoursBranch.id}`,
                        )
                    }
                />
            )}
        </>
    );
}

Branches.layout = {
    breadcrumbs: [
        {
            title: 'Cabang',
            href: index(),
        },
    ],
};
