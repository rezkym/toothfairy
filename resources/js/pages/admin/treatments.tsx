import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { TreatmentFilters } from '@/components/admin/treatment-filters';
import { TreatmentSheet } from '@/components/admin/treatment-sheet';
import type { Treatment } from '@/components/admin/treatment-sheet';
import { TreatmentTable } from '@/components/admin/treatment-table';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/treatments';

/** Props kontrak domains/06-clinical-records/backend.md §9.5. */
type Props = {
    treatments: Treatment[];
    filters: { branch_id: number | null };
    filter_branches: { id: number; name: string }[];
    create_branches: { id: number; name: string }[];
    can_create: boolean;
};

/**
 * `admin/treatments` (domains/06-clinical-records/ui.md §7): bank tindakan, tambah/ubah di sheet. Tindakan tidak pernah
 * dihapus: nonaktif = `is_active` false.
 */
export default function Treatments({
    treatments,
    filters,
    filter_branches: filterBranches,
    create_branches: createBranches,
    can_create: canCreate,
}: Props) {
    const { auth } = usePage().props;
    const isSuperadmin = auth.user.roles.includes('superadmin');
    const [isAddOpen, setAddOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [isEditOpen, setEditOpen] = useState(false);
    const editTreatment =
        treatments.find((treatment) => treatment.id === editId) ?? null;

    return (
        <>
            <Head title="Bank tindakan" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Bank tindakan
                    </h1>
                    {canCreate && (
                        <Button
                            type="button"
                            data-test="add-treatment-button"
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                            onClick={() => setAddOpen(true)}
                        >
                            <Plus aria-hidden />
                            Tambah tindakan
                        </Button>
                    )}
                </header>

                <p className="max-w-prose text-muted-foreground">
                    {isSuperadmin
                        ? 'Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan berlaku di semua cabang.'
                        : 'Tindakan yang bisa dipilih dokter. Tindakan yang Anda tambahkan hanya berlaku di cabang Anda.'}
                </p>

                {isSuperadmin && (
                    <TreatmentFilters
                        branchId={filters.branch_id}
                        branches={filterBranches}
                    />
                )}

                <TreatmentTable
                    treatments={treatments}
                    emptyState={
                        <p data-test="treatment-empty">
                            Belum ada tindakan. Tambah tindakan agar dokter bisa
                            memilihnya.
                        </p>
                    }
                    onEdit={(id) => {
                        setEditId(id);
                        setEditOpen(true);
                    }}
                />
            </div>

            <TreatmentSheet
                treatment={null}
                createBranches={createBranches}
                open={isAddOpen}
                onOpenChange={setAddOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'add-treatment-button')
                }
            />

            <TreatmentSheet
                treatment={editTreatment}
                createBranches={createBranches}
                open={isEditOpen && editTreatment !== null}
                onOpenChange={setEditOpen}
                onCloseAutoFocus={(event) =>
                    editTreatment &&
                    focusTrigger(event, `edit-treatment-${editTreatment.id}`)
                }
            />
        </>
    );
}

Treatments.layout = {
    breadcrumbs: [
        {
            title: 'Bank tindakan',
            href: index(),
        },
    ],
};
