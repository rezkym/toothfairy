import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type {
    SessionQuotaRow,
    SessionQuotaValues,
} from '@/components/admin/session-quota-types';
import { FocusFirstError } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update, updateAll } from '@/routes/admin/settings/session-quotas';

const FIELDS = ['initial_capacity', 'max_capacity'];

/** Satu isian angka: galat lalu bantuan di `aria-describedby` (design/04-components/01-buttons-forms.md §5). */
function QuotaField({
    id,
    label,
    help,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    help: string;
    value: string;
    error: string | undefined;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={id}
                inputMode="numeric"
                autoComplete="off"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="bg-card tabular-nums md:max-w-xs"
                aria-invalid={error ? true : undefined}
                aria-describedby={
                    error ? `${id}-error ${id}-help` : `${id}-help`
                }
            />
            <InputError id={`${id}-error`} message={error} />
            <p id={`${id}-help`} className="text-sm text-muted-foreground">
                {help}
            </p>
        </div>
    );
}

/**
 * Isi dialog Ubah kuota satu cabang atau Terapkan ke semua cabang (domains/11-admin-settings/ui.md §1.B, D-623, D-625). Radix membuang isi saat
 * dialog tertutup, jadi membuka lagi selalu mulai dari nilai awal dan tanpa galat lama.
 */
function QuotaBody({
    target,
    defaults,
    onOpenChange,
}: {
    target: SessionQuotaRow | 'all';
    defaults: SessionQuotaValues;
    onOpenChange: (open: boolean) => void;
}) {
    const start = target === 'all' ? defaults : target;
    const [initial, setInitial] = useState(String(start.initial_capacity));
    const [max, setMax] = useState(String(start.max_capacity));
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const applyAll = target === 'all';

    function submit(event: FormEvent) {
        event.preventDefault();

        const url = applyAll ? updateAll.url() : update.url(target.branch_id);

        router.patch(
            url,
            { initial_capacity: initial, max_capacity: max },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onSuccess: () => onOpenChange(false),
                onError: (received: Errors) => setErrors(received),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <DialogHeader>
                <DialogTitle>
                    {applyAll
                        ? 'Terapkan kuota ke semua cabang'
                        : `Ubah kuota ${target.branch_name}`}
                </DialogTitle>
                {applyAll && (
                    <DialogDescription>
                        Kuota awal dan batas maksimal semua cabang diganti
                        dengan nilai ini. Sesi dan jadwal yang sudah ada tidak
                        berubah.
                    </DialogDescription>
                )}
            </DialogHeader>

            <QuotaField
                id="initial_capacity"
                label="Kuota awal"
                help="Terisi otomatis di form sesi dan jadwal baru. Tidak boleh melebihi batas maksimal."
                value={initial}
                error={errors.initial_capacity}
                onChange={setInitial}
            />
            <QuotaField
                id="max_capacity"
                label="Batas maksimal"
                help="Kuota terbesar untuk satu sesi."
                value={max}
                error={errors.max_capacity}
                onChange={setMax}
            />

            <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="save-session-quota-button"
                >
                    {processing && <Spinner />}
                    {applyAll ? 'Terapkan ke semua cabang' : 'Simpan kuota'}
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="cancel-session-quota-button"
                    >
                        Kembali
                    </Button>
                </DialogClose>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog kuota (design/04-components/05-overlays-feedback.md §1; D-623, D-625): `target` = baris cabang untuk "Ubah kuota {cabang}", atau `'all'`
 * untuk "Terapkan kuota ke semua cabang" (nilai awal dari bawaan). Fokus kembali ke pemicu lewat `onCloseAutoFocus` milik seksi.
 */
export function SessionQuotaDialog({
    target,
    defaults,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    target: SessionQuotaRow | 'all' | null;
    defaults: SessionQuotaValues;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <Dialog open={open && target !== null} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="session-quota-dialog"
                onCloseAutoFocus={onCloseAutoFocus}
                {...(target === 'all' ? {} : { 'aria-describedby': undefined })}
            >
                {target !== null && (
                    <QuotaBody
                        target={target}
                        defaults={defaults}
                        onOpenChange={onOpenChange}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
