import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { AdminListSection } from '@/components/admin/admin-list-section';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { BranchSheet } from '@/components/branches/branch-sheet';
import type { Branch } from '@/components/branches/branch-sheet';
import { BranchTable } from '@/components/branches/branch-table';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/branches';

/** Props kontrak D-76 (03-system-design §2.2, D-255): daftar berpaginasi server dan bisa dicari (`q`). */
type Props = {
    branches: Paginated<Branch>;
    filters: SearchFilter;
    /** False untuk Admin cabang: tanpa "Tambah cabang", sheet ubah terbatas nama dan alamat (P2, D-244). */
    can_manage_all: boolean;
};

/**
 * `admin/branches` (design/06 §5, SCHED-01, OPS-07; teks D-77): tabel nama, alamat, zona waktu (+ status);
 * di ponsel menjadi daftar dua baris (design/03 §6): baris 1 nama + status, baris 2 alamat · zona waktu.
 */
export default function Branches({ branches, filters, can_manage_all }: Props) {
    const rows = branches.data;
    const [isAddOpen, setAddOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [isEditOpen, setEditOpen] = useState(false);
    const editBranch = rows.find((branch) => branch.id === editId) ?? null;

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

                <AdminListSection
                    id="branch"
                    noun="cabang"
                    search={{
                        label: 'Cari cabang',
                        placeholder: 'Nama atau alamat cabang',
                    }}
                    url={index.url()}
                    q={filters.q}
                    meta={branches.meta}
                    links={branches.links}
                    emptyText="Belum ada cabang. Tambah cabang untuk mulai mengatur dokter dan jadwal."
                    paginationLabel="Halaman daftar cabang"
                >
                    {(emptyState) => (
                        <BranchTable
                            branches={rows}
                            emptyState={emptyState}
                            onEdit={(id) => {
                                setEditId(id);
                                setEditOpen(true);
                            }}
                        />
                    )}
                </AdminListSection>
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
