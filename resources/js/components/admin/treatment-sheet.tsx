import { Form } from '@inertiajs/react';
import { useState } from 'react';
import TreatmentController from '@/actions/App/Http/Controllers/Admin/TreatmentController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type BranchOption = { id: number; name: string };

/** Bentuk TreatmentResource (domains/06-clinical-records/backend.md §9.5). */
export type Treatment = {
    id: number;
    name: string;
    origin: 'built_in' | 'superadmin' | 'branch';
    branch: BranchOption | null;
    is_active: boolean;
    can_rename: boolean;
    can_update: boolean;
};

const FIELDS = ['name', 'branch_id', 'is_active'];

const HELP = 'text-sm text-muted-foreground';

/**
 * Nama tindakan. Nama bawaan hanya-baca dan sengaja tanpa atribut `name`: server menolak `name` pada tindakan bawaan,
 * termasuk yang kosong (backend.md §9.2).
 */
function NameField({
    treatment,
    errors,
}: {
    treatment: Treatment | null;
    errors: Errors;
}) {
    const readOnly = treatment !== null && !treatment.can_rename;

    return (
        <div className="grid gap-2">
            <Label htmlFor="name">Nama tindakan</Label>
            {readOnly ? (
                <>
                    <Input
                        id="name"
                        value={treatment.name}
                        readOnly
                        className="bg-muted text-foreground"
                        {...errorProps(errors, 'name', 'name-help')}
                    />
                    <p id="name-help" className={HELP}>
                        Nama tindakan bawaan tidak bisa diganti.
                    </p>
                </>
            ) : (
                <Input
                    id="name"
                    name="name"
                    maxLength={100}
                    autoComplete="off"
                    defaultValue={treatment?.name ?? ''}
                    className="bg-card"
                    {...errorProps(errors, 'name')}
                />
            )}
            <InputError id="name-error" message={errors.name} />
        </div>
    );
}

/** Pilihan cabang Admin yang memegang lebih dari satu cabang aktif; tanpa pilihan awal. */
function BranchField({
    branches,
    errors,
}: {
    branches: BranchOption[];
    errors: Errors;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="branch_id">Cabang</Label>
            <Select name="branch_id">
                <SelectTrigger
                    id="branch_id"
                    className={SELECT_TRIGGER}
                    {...errorProps(errors, 'branch_id')}
                >
                    <SelectValue placeholder="Pilih cabang" />
                </SelectTrigger>
                <SelectContent>
                    {branches.map((branch) => (
                        <SelectItem
                            key={branch.id}
                            value={String(branch.id)}
                            className={SELECT_ITEM}
                        >
                            {branch.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError id="branch_id-error" message={errors.branch_id} />
        </div>
    );
}

/** Kotak centang "Tindakan aktif": Radix Checkbox bukan input native, jadi nilainya dikirim lewat input tersembunyi. */
function ActiveField({
    initial,
    errors,
}: {
    initial: boolean;
    errors: Errors;
}) {
    const [checked, setChecked] = useState(initial);

    return (
        <div className="grid gap-2">
            <div className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id="is_active"
                    className="size-5"
                    checked={checked}
                    onCheckedChange={(value) => setChecked(value === true)}
                    {...errorProps(errors, 'is_active', 'is_active-help')}
                />
                <Label
                    htmlFor="is_active"
                    className="min-h-11 flex-1 text-base"
                >
                    Tindakan aktif
                </Label>
                <input
                    type="hidden"
                    name="is_active"
                    value={checked ? '1' : '0'}
                />
            </div>
            <p id="is_active-help" className={HELP}>
                Tindakan nonaktif tidak bisa dipilih lagi, tetapi tetap tampil
                di rekam medis yang sudah memakainya.
            </p>
            <InputError id="is_active-error" message={errors.is_active} />
        </div>
    );
}

/**
 * Sheet tambah/ubah tindakan (domains/06-clinical-records/ui.md §7.3). `treatment` kosong = tambah (POST), terisi = ubah
 * (PATCH). Cabang hanya dipilih saat menambah oleh pemegang lebih dari satu cabang aktif.
 */
export function TreatmentSheet({
    treatment,
    createBranches,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    treatment: Treatment | null;
    createBranches: BranchOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const form = treatment
        ? TreatmentController.update.form(treatment.id)
        : TreatmentController.store.form();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={
                treatment
                    ? `Ubah tindakan ${treatment.name}`
                    : 'Tambah tindakan'
            }
        >
            <Form
                key={treatment?.id ?? 'new'}
                {...form}
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={FIELDS}
                        />
                        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                            <NameField treatment={treatment} errors={errors} />

                            {treatment ? (
                                <ActiveField
                                    initial={treatment.is_active}
                                    errors={errors}
                                />
                            ) : (
                                createBranches.length > 1 && (
                                    <BranchField
                                        branches={createBranches}
                                        errors={errors}
                                    />
                                )
                            )}
                        </div>

                        <SheetActions
                            processing={processing}
                            saveTestId="save-treatment-button"
                            cancelTestId="cancel-treatment-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
