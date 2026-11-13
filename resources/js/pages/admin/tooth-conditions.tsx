import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { ToothConditionSheet } from '@/components/admin/tooth-condition-sheet';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';
import { ToothConditionTable } from '@/components/admin/tooth-condition-table';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/admin/tooth-conditions';

/** Props kontrak D-215 (03-system-design §2.2). */
type Props = {
    toothConditions: ToothCondition[];
};

/**
 * `admin/tooth-conditions` (design/06 §5, ODONTO-02, D-12; teks D-215): tabel kondisi gigi, tambah/ubah di sheet.
 * Kondisi tidak pernah dihapus: nonaktif = `is_active` false.
 */
export default function ToothConditions({ toothConditions }: Props) {
    const [isAddOpen, setAddOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [isEditOpen, setEditOpen] = useState(false);
    const editCondition =
        toothConditions.find((condition) => condition.id === editId) ?? null;

    return (
        <>
            <Head title="Kondisi gigi" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Kondisi gigi
                    </h1>
                    <Button
                        type="button"
                        data-test="add-tooth-condition-button"
                        className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        onClick={() => setAddOpen(true)}
                    >
                        <Plus aria-hidden />
                        Tambah kondisi
                    </Button>
                </header>

                {toothConditions.length === 0 ? (
                    <p className="text-muted-foreground">
                        Belum ada kondisi gigi. Tambah kondisi agar dokter bisa
                        mengisi odontogram.
                    </p>
                ) : (
                    <ToothConditionTable
                        conditions={toothConditions}
                        onEdit={(id) => {
                            setEditId(id);
                            setEditOpen(true);
                        }}
                    />
                )}
            </div>

            <ToothConditionSheet
                condition={null}
                open={isAddOpen}
                onOpenChange={setAddOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'add-tooth-condition-button')
                }
            />

            <ToothConditionSheet
                condition={editCondition}
                open={isEditOpen && editCondition !== null}
                onOpenChange={setEditOpen}
                onCloseAutoFocus={(event) =>
                    editCondition &&
                    focusTrigger(
                        event,
                        `edit-tooth-condition-${editCondition.id}`,
                    )
                }
            />
        </>
    );
}

ToothConditions.layout = {
    breadcrumbs: [
        {
            title: 'Kondisi gigi',
            href: index(),
        },
    ],
};
