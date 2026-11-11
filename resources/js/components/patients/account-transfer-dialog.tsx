import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { AccountPicker } from '@/components/booking/walk-in-patient-field';
import type { EnumOption } from '@/components/family-members/family-member-sheets';
import { CONTROL_SIZE, errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

/** Bagian pasien yang dipakai dialog pindah/tautkan. */
export type AccountTransferPatient = { id: number; name: string };

/** Isian tambahan di luar akun + hubungan: `reason` (pindah) atau `identity_verified` (tautkan). */
type Extra = Record<string, string | boolean>;

const ACCOUNT_FIELD = 'account_user_id';
const RELATIONSHIP_FIELD = 'relationship_to_account';

/** Fokus ke field galat: pemilih akun tidak punya `id`, jadi kontrol pertama di dalamnya (kolom cari / "Ganti akun"). */
function focusField(field: string): void {
    const target =
        field === ACCOUNT_FIELD
            ? document.querySelector<HTMLElement>(
                  '[data-test="account-target"] input, [data-test="account-target"] button',
              )
            : document.getElementById(field);

    target?.focus();
}

type BodyProps<T extends Extra> = {
    title: string;
    description: string;
    submitLabel: string;
    url: string;
    relationships: EnumOption[];
    initialExtra: T;
    /** `id` field tambahan sesuai urutan tampilan (urutan fokus galat). */
    extraFields: string[];
    renderExtra: (context: {
        extra: T;
        patch: (change: Partial<T>) => void;
        errors: Errors;
    }) => ReactNode;
    onOpenChange: (open: boolean) => void;
};

/**
 * Isi dialog. Radix membuang isi saat dialog tertutup, jadi membuka lagi selalu tanpa pilihan/galat lama.
 * Pemilih akun (komponen walk-in D-129) memiliki `<form>` pencarian sendiri, maka ia berada di luar `<form>` kirim
 * agar submit pencarian tidak ikut mengirim dialog.
 */
function AccountTransferBody<T extends Extra>({
    title,
    description,
    submitLabel,
    url,
    relationships,
    initialExtra,
    extraFields,
    renderExtra,
    onOpenChange,
}: BodyProps<T>) {
    const [accountId, setAccountId] = useState<number | null>(null);
    const [relationship, setRelationship] = useState('');
    const [extra, setExtra] = useState<T>(initialExtra);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    const fields = [ACCOUNT_FIELD, RELATIONSHIP_FIELD, ...extraFields];

    function submit(event: FormEvent): void {
        event.preventDefault();
        router.post(
            url,
            {
                [ACCOUNT_FIELD]: accountId,
                [RELATIONSHIP_FIELD]: relationship,
                ...extra,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-134).
                onSuccess: () => onOpenChange(false),
                onError: (received) => {
                    setErrors(received);

                    const first = fields.find((field) => received[field]);

                    if (first) {
                        focusField(first);
                    }
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Galat selain field (mis. pasien sudah/belum punya akun, izin) tampil sebagai alert danger (design/04 §9.4).
    const otherError = Object.entries(errors).find(
        ([key]) => !fields.includes(key),
    )?.[1];

    return (
        <div className="grid gap-4">
            <DialogHeader>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
            </DialogHeader>

            {otherError !== undefined && (
                <Alert variant="danger" data-test="account-transfer-error">
                    <AlertDescription>{otherError}</AlertDescription>
                </Alert>
            )}

            {/* Galat akun ditampilkan di sini, bukan lewat prop `error` pemilih: pemilih menyembunyikannya begitu akun
                terpilih, padahal galat seperti "sudah berada di akun ini" muncul justru setelah akun dipilih. */}
            <div data-test="account-target" className="grid gap-2">
                <AccountPicker
                    onSelect={(account) => setAccountId(account?.id ?? null)}
                />
                <InputError
                    id={`${ACCOUNT_FIELD}-error`}
                    message={errors[ACCOUNT_FIELD]}
                />
            </div>

            <form onSubmit={submit} className="grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor={RELATIONSHIP_FIELD}>
                        Hubungan dengan pemilik akun
                    </Label>
                    <Select
                        value={relationship}
                        onValueChange={setRelationship}
                    >
                        <SelectTrigger
                            id={RELATIONSHIP_FIELD}
                            className={SELECT_TRIGGER}
                            {...errorProps(errors, RELATIONSHIP_FIELD)}
                        >
                            <SelectValue placeholder="Pilih hubungan" />
                        </SelectTrigger>
                        <SelectContent>
                            {relationships.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                    className={SELECT_ITEM}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        id={`${RELATIONSHIP_FIELD}-error`}
                        message={errors[RELATIONSHIP_FIELD]}
                    />
                </div>

                {renderExtra({
                    extra,
                    patch: (change) => setExtra({ ...extra, ...change }),
                    errors,
                })}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="cancel-account-button"
                        className={CONTROL_SIZE}
                        onClick={() => onOpenChange(false)}
                    >
                        Kembali
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing}
                        data-test="confirm-account-button"
                        className={CONTROL_SIZE}
                    >
                        {processing && <Spinner />}
                        {submitLabel}
                    </Button>
                </DialogFooter>
            </form>
        </div>
    );
}

type DialogProps<T extends Extra> = Omit<BodyProps<T>, 'onOpenChange'> & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    testId: string;
};

/**
 * Kerangka dialog pindah/tautkan akun pasien (design/04 §8.1, design/07 §4, D-135): judul menyebut pasien, satu kalimat
 * akibat, pemilih akun tujuan (`staff.walk-in.accounts`, D-128/D-129), hubungan, isian tambahan, "Kembali" + aksi.
 * Fokus awal di kolom cari akun (aksi bukan merusak); tidak ada saran akun dari kesamaan HP [OQ-12].
 */
export function AccountTransferDialog<T extends Extra>({
    open,
    onOpenChange,
    onCloseAutoFocus,
    testId,
    ...body
}: DialogProps<T>) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-test={testId}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    document.getElementById('walk-in-account-search')?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
            >
                <AccountTransferBody {...body} onOpenChange={onOpenChange} />
            </DialogContent>
        </Dialog>
    );
}
