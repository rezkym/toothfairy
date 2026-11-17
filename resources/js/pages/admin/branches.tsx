import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { BranchSheet } from '@/components/branches/branch-sheet';
import type { Branch } from '@/components/branches/branch-sheet';
import { focusTrigger } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/branches';

/** Props kontrak D-76 (03-system-design §2.2). */
type Props = {
    branches: Branch[];
    /** False untuk Admin cabang: tanpa "Tambah cabang", sheet ubah terbatas nama dan alamat (P2, D-244). */
    can_manage_all: boolean;
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';

/**
 * `admin/branches` (design/06 §5, SCHED-01, OPS-07; teks D-77): tabel nama, alamat, zona waktu (+ status);
 * di ponsel menjadi daftar dua baris (design/03 §6): baris 1 nama + status, baris 2 alamat · zona waktu.
 */
export default function Branches({ branches, can_manage_all }: Props) {
    const [isAddOpen, setAddOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [isEditOpen, setEditOpen] = useState(false);
    const editBranch = branches.find((branch) => branch.id === editId) ?? null;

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

                {branches.length === 0 ? (
                    <p className="text-muted-foreground">
                        Belum ada cabang. Tambah cabang untuk mulai mengatur
                        dokter dan jadwal.
                    </p>
                ) : (
                    <table
                        data-test="branch-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className="h-10 px-3 text-left font-medium text-muted-foreground">
                                    Nama
                                </th>
                                <th className="h-10 px-3 text-left font-medium text-muted-foreground">
                                    Alamat
                                </th>
                                <th className="h-10 px-3 text-left font-medium text-muted-foreground">
                                    Zona waktu
                                </th>
                                <th className="h-10 px-3 text-left font-medium text-muted-foreground">
                                    Status
                                </th>
                                <th className="h-10 px-3 text-left font-medium text-muted-foreground">
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {branches.map((branch) => (
                                <tr
                                    key={branch.id}
                                    data-test={`branch-${branch.id}`}
                                    className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto_auto] items-start gap-x-3 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
                                >
                                    <td
                                        className={`col-start-1 row-start-1 min-w-0 ${CELL}`}
                                    >
                                        <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                            {branch.name}
                                        </p>
                                    </td>
                                    <td
                                        className={`col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
                                    >
                                        {branch.address ?? '—'}
                                    </td>
                                    <td
                                        className={`col-start-2 row-start-2 text-sm text-muted-foreground ${CELL}`}
                                    >
                                        {branch.timezone}
                                    </td>
                                    <td
                                        className={`col-start-2 row-start-1 ${CELL}`}
                                    >
                                        <Badge
                                            tone={
                                                branch.is_active
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {branch.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </Badge>
                                    </td>
                                    <td
                                        className={`col-start-3 row-span-2 row-start-1 self-center md:text-right ${CELL}`}
                                    >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            aria-label={`Ubah ${branch.name}`}
                                            data-test={`edit-branch-${branch.id}`}
                                            className="h-11 md:h-8"
                                            onClick={() => {
                                                setEditId(branch.id);
                                                setEditOpen(true);
                                            }}
                                        >
                                            Ubah
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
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
