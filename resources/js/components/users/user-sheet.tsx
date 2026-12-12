import { Form } from '@inertiajs/react';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const FIELDS = ['name', 'phone'];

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
 * Sheet "Tambah pengguna" (design/04-components/05-overlays-feedback.md §2, teks D-81): POST /admin/users membuat akun ber-role Asisten
 * (D-80). Password sementara tidak ditampilkan di sini maupun di mana pun di UI (04-security-privacy.md §Sandi awal bersama).
 */
export function UserSheet({
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Tambah pengguna"
        >
            <Form
                {...UserController.store.form()}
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
                                    className="bg-card"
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
                                    className="bg-card tabular-nums"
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

                            <p className="text-sm text-muted-foreground">
                                Pengguna baru akan berperan sebagai Asisten.
                            </p>
                        </div>
                        <SheetActions
                            processing={processing}
                            saveTestId="save-user-button"
                            cancelTestId="cancel-user-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
