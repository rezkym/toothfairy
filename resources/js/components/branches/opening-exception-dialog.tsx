import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type {
    OpeningBranch,
    OpeningException,
} from '@/components/branches/opening-hours-types';
import { DateField } from '@/components/date-field';
import { errorProps, FocusFirstError } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { TimeInput } from '@/components/time-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { store, update } from '@/routes/admin/branches/opening-exceptions';

const FIELDS = ['date', 'is_closed', 'opens_at', 'closes_at', 'reason'];

/** Segmented control (design/04-components/01-buttons-forms.md §2): kelas yang sama dengan `account-transfer-dialog.tsx` dan `report-filters.tsx`. */
const SEGMENT =
    'h-11 flex-1 px-2 text-sm first:rounded-full last:rounded-full rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

/** Panjang maksimum keterangan = batas kolom `reason` (domains/02-access-organization/data.md §1.10, D-622). */
const MAX_REASON_LENGTH = 255;

type Kind = 'closed' | 'open';

/**
 * Isi dialog tambah/ubah pengecualian (D-621, D-622). Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu mulai dari nilai
 * baris dan tanpa galat lama. Galat per kolom tampil di bawah isian lewat `aria-describedby` berurutan galat lalu bantuan.
 */
function ExceptionBody({
    branch,
    timezone,
    exception,
    onOpenChange,
    onSaved,
}: {
    branch: OpeningBranch;
    timezone: string;
    exception: OpeningException | null;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
}) {
    const [date, setDate] = useState(exception?.date ?? '');
    const [kind, setKind] = useState<Kind>(
        exception !== null && !exception.is_closed ? 'open' : 'closed',
    );
    const [opensAt, setOpensAt] = useState(exception?.opens_at ?? '');
    const [closesAt, setClosesAt] = useState(exception?.closes_at ?? '');
    const [reason, setReason] = useState(exception?.reason ?? '');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const isOpenKind = kind === 'open';

    function submit(event: FormEvent) {
        event.preventDefault();

        const data = {
            date,
            is_closed: !isOpenKind,
            opens_at: isOpenKind ? opensAt : null,
            closes_at: isOpenKind ? closesAt : null,
            reason: reason === '' ? null : reason,
        };
        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            onSuccess: () => {
                onOpenChange(false);
                onSaved();
            },
            onError: (received: Errors) => setErrors(received),
            onFinish: () => setProcessing(false),
        };

        if (exception === null) {
            router.post(store.url(branch.id), data, options);
        } else {
            router.patch(
                update.url({
                    branch: branch.id,
                    opening_exception: exception.id,
                }),
                data,
                options,
            );
        }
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
                    {exception === null
                        ? 'Tambah pengecualian'
                        : 'Ubah pengecualian'}
                </DialogTitle>
            </DialogHeader>

            <div className="grid gap-2">
                <DateField
                    id="date"
                    label="Tanggal"
                    timeZone={timezone}
                    value={date}
                    onChange={setDate}
                    {...errorProps(errors, 'date')}
                />
                <InputError id="date-error" message={errors.date} />
            </div>

            <div className="grid gap-2">
                <Label id="is_closed-label">Jenis</Label>
                <ToggleGroup
                    id="is_closed"
                    type="single"
                    value={kind}
                    onValueChange={(value) => {
                        // Radix mengosongkan nilai saat item terpilih ditekan lagi; jenis selalu satu dari dua.
                        if (value === 'closed' || value === 'open') {
                            setKind(value);
                        }
                    }}
                    aria-labelledby="is_closed-label"
                    aria-invalid={errors.is_closed ? true : undefined}
                    aria-describedby={
                        errors.is_closed ? 'is_closed-error' : undefined
                    }
                    className="w-full gap-1 rounded-full bg-muted p-1"
                >
                    <ToggleGroupItem value="closed" className={SEGMENT}>
                        Tutup
                    </ToggleGroupItem>
                    <ToggleGroupItem value="open" className={SEGMENT}>
                        Buka lebih lama
                    </ToggleGroupItem>
                </ToggleGroup>
                <InputError id="is_closed-error" message={errors.is_closed} />
            </div>

            {isOpenKind && (
                <div className="grid grid-cols-2 gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="opens_at">Jam buka</Label>
                        <TimeInput
                            id="opens_at"
                            name="opens_at"
                            value={opensAt}
                            onChange={(event) => setOpensAt(event.target.value)}
                            className="bg-card tabular-nums"
                            {...errorProps(errors, 'opens_at', 'opens_at-help')}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="closes_at">Jam tutup</Label>
                        <TimeInput
                            id="closes_at"
                            name="closes_at"
                            value={closesAt}
                            onChange={(event) =>
                                setClosesAt(event.target.value)
                            }
                            className="bg-card tabular-nums"
                            {...errorProps(errors, 'closes_at')}
                        />
                    </div>
                    <div className="col-span-2 grid gap-2">
                        <InputError
                            id="opens_at-error"
                            message={errors.opens_at}
                        />
                        <InputError
                            id="closes_at-error"
                            message={errors.closes_at}
                        />
                        <p
                            id="opens_at-help"
                            className="text-sm text-muted-foreground"
                        >
                            Harus mencakup jam buka mingguan hari itu dan lebih
                            panjang darinya.
                        </p>
                    </div>
                </div>
            )}

            <div className="grid gap-2">
                <Label htmlFor="reason">
                    Keterangan{' '}
                    <span className="font-normal text-muted-foreground">
                        (opsional)
                    </span>
                </Label>
                <Input
                    id="reason"
                    name="reason"
                    maxLength={MAX_REASON_LENGTH}
                    autoComplete="off"
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className="bg-card"
                    {...errorProps(errors, 'reason', 'reason-hint')}
                />
                <InputError id="reason-error" message={errors.reason} />
                {/* Keterangan tampil di Audit log: petunjuk privasi baku (design/05-ux-writing.md §14.3). */}
                <p id="reason-hint" className="text-sm text-muted-foreground">
                    Jangan menulis NIK, alamat, atau data medis.
                </p>
            </div>

            <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="save-opening-exception-button"
                >
                    {processing && <Spinner />}
                    Simpan pengecualian
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="cancel-opening-exception-button"
                    >
                        Kembali
                    </Button>
                </DialogClose>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog tambah/ubah pengecualian jam buka (design/04-components/05-overlays-feedback.md §1, design/04-components/01-buttons-forms.md; D-621,
 * D-622): Tanggal, Jenis (Tutup / Buka lebih lama), Jam buka dan Jam tutup hanya untuk "Buka lebih lama", Keterangan opsional, satu tombol
 * utama. `exception` null = tambah. Fokus kembali ke pemicu lewat `onCloseAutoFocus` milik sheet.
 */
export function OpeningExceptionDialog({
    branch,
    timezone,
    exception,
    open,
    onOpenChange,
    onSaved,
    onCloseAutoFocus,
}: {
    branch: OpeningBranch;
    /** Zona waktu cabang (`branch.timezone` milik sheet jam buka): menentukan "hari ini" di kalender tanggal. */
    timezone: string;
    exception: OpeningException | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test="opening-exception-dialog"
                onCloseAutoFocus={onCloseAutoFocus}
                aria-describedby={undefined}
            >
                <ExceptionBody
                    branch={branch}
                    timezone={timezone}
                    exception={exception}
                    onOpenChange={onOpenChange}
                    onSaved={onSaved}
                />
            </DialogContent>
        </Dialog>
    );
}
