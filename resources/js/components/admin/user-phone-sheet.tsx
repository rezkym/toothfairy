import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type { AdminUser } from '@/components/admin/user-options';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatPhone } from '@/lib/format-phone';
import { update } from '@/routes/admin/users/phone';

/** `id` elemen sekaligus kunci galat, urut seperti tampilan (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
const FIELDS = ['phone', 'reason'];

/** Bagian AdminUserResource yang dipakai sheet. */
type PhoneTarget = Pick<AdminUser, 'id' | 'name' | 'phone'>;

function PhoneForm({
    user,
    onOpenChange,
}: {
    user: PhoneTarget;
    onOpenChange: (open: boolean) => void;
}) {
    const [phone, setPhone] = useState('');
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});

    function submit(event: FormEvent) {
        event.preventDefault();

        router.patch(
            update.url(user.id),
            { phone, reason },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, MT-T10.7-01).
                onSuccess: () => onOpenChange(false),
                onError: (received) =>
                    setErrors({
                        phone: received.phone,
                        reason: received.reason,
                        account_status: received.account_status,
                    }),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="flex min-h-0 flex-1 flex-col"
        >
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                <p className="text-sm text-muted-foreground">
                    Nomor HP sekarang{' '}
                    <span className="tabular-nums">
                        {formatPhone(user.phone)}
                    </span>
                    . Nomor lama akan bebas dipakai mendaftar.
                </p>

                {errors.account_status && (
                    <Alert variant="danger" data-test="phone-account-error">
                        <AlertDescription>
                            {errors.account_status}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="phone">Nomor HP baru</Label>
                    <Input
                        id="phone"
                        name="phone"
                        inputMode="tel"
                        autoComplete="off"
                        value={phone}
                        onChange={(event) => setPhone(event.target.value)}
                        className="bg-card tabular-nums"
                        aria-invalid={errors.phone ? true : undefined}
                        aria-describedby={
                            errors.phone
                                ? 'phone-help phone-error'
                                : 'phone-help'
                        }
                    />
                    <p
                        id="phone-help"
                        className="text-sm text-muted-foreground"
                    >
                        Contoh: 0812 3456 7890
                    </p>
                    <InputError id="phone-error" message={errors.phone} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="reason">Alasan</Label>
                    <Input
                        id="reason"
                        name="reason"
                        autoComplete="off"
                        maxLength={255}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        className="bg-card"
                        {...errorProps(errors, 'reason')}
                        aria-describedby={
                            errors.reason
                                ? 'reason-hint reason-error'
                                : 'reason-hint'
                        }
                    />
                    <InputError id="reason-error" message={errors.reason} />
                    {/* D-220 (3): teks alasan tampil di audit log (D-218). */}
                    <p
                        id="reason-hint"
                        className="text-sm text-muted-foreground"
                    >
                        Jangan menulis NIK, alamat, atau data medis.
                    </p>
                </div>
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-phone-button"
                cancelTestId="cancel-phone-button"
            />
        </form>
    );
}

/**
 * Sheet "Ganti nomor HP {nama}" (design/04-components/05-overlays-feedback.md §2, D-237 butir 2, D-220 butir 3, D-248): `PATCH /admin/users/{user}/phone` body
 * {phone, reason}; galat 422 key `phone`/`reason` di bawah field, `account_status` sebagai alert di dalam sheet.
 */
export function UserPhoneSheet({
    user,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    user: PhoneTarget;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Ganti nomor HP ${user.name}`}
        >
            <PhoneForm key={user.id} user={user} onOpenChange={onOpenChange} />
        </FormSheet>
    );
}
