import { Form } from '@inertiajs/react';
import DoctorController from '@/actions/App/Http/Controllers/Admin/DoctorController';
import { BranchField } from '@/components/doctors/branch-field';
import type { BranchOption } from '@/components/doctors/branch-field';
import {
    CONTROL_SIZE,
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Urut seperti tampilan; `branch_ids` memfokuskan kotak centang cabang pertama (id `branch_ids`). */
const FIELDS = ['name', 'phone', 'display_name', 'speciality', 'branch_ids'];

/** `aria-describedby` field dengan teks bantuan: bantuan lebih dulu, lalu pesan error bila ada. */
function helpProps(errors: Errors, field: string) {
    return {
        'aria-invalid': errors[field] ? true : undefined,
        'aria-describedby': errors[field]
            ? `${field}-help ${field}-error`
            : `${field}-help`,
    } as const;
}

/**
 * Sheet "Tambah dokter" (design/04 §8.2, teks D-79): POST /admin/doctors (D-78). Password sementara
 * tidak ditampilkan di sini maupun di mana pun di UI (07-security §2.1).
 */
export function DoctorSheet({
    branches,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    branches: BranchOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Tambah dokter"
        >
            <Form
                {...DoctorController.store.form()}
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
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama lengkap</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    autoComplete="off"
                                    className={`${CONTROL_SIZE} bg-card`}
                                    {...errorProps(errors, 'name')}
                                />
                                <InputError
                                    id="name-error"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone">Nomor HP</Label>
                                <Input
                                    id="phone"
                                    name="phone"
                                    inputMode="tel"
                                    autoComplete="off"
                                    className={`${CONTROL_SIZE} bg-card tabular-nums`}
                                    {...helpProps(errors, 'phone')}
                                />
                                <p
                                    id="phone-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Contoh: 0812 3456 7890
                                </p>
                                <InputError
                                    id="phone-error"
                                    message={errors.phone}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="display_name">
                                    Nama tampil
                                </Label>
                                <Input
                                    id="display_name"
                                    name="display_name"
                                    autoComplete="off"
                                    className={`${CONTROL_SIZE} bg-card`}
                                    {...helpProps(errors, 'display_name')}
                                />
                                <p
                                    id="display_name-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Nama yang dilihat pasien, mis. drg. Heidi
                                    Mariska
                                </p>
                                <InputError
                                    id="display_name-error"
                                    message={errors.display_name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="speciality">
                                    Spesialisasi{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="speciality"
                                    name="speciality"
                                    autoComplete="off"
                                    className={`${CONTROL_SIZE} bg-card`}
                                    {...errorProps(errors, 'speciality')}
                                />
                                <InputError
                                    id="speciality-error"
                                    message={errors.speciality}
                                />
                            </div>

                            <BranchField branches={branches} errors={errors} />
                        </div>
                        <SheetActions
                            processing={processing}
                            saveTestId="save-doctor-button"
                            cancelTestId="cancel-doctor-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
