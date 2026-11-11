import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

/** Bagian pasien yang dipakai dialog pindah/tautkan. */
export type AccountTransferPatient = { id: number; name: string };

/** Isian tambahan di luar akun + hubungan: `reason` (pindah) atau `identity_verified` (tautkan). */
type Extra = Record<string, string | boolean>;

const ACCOUNT_FIELD = 'account_user_id';
const RELATIONSHIP_FIELD = 'relationship_to_account';
const NAME_FIELD = 'name';
const PHONE_FIELD = 'phone';

/** Akun tujuan: akun yang sudah ada (pemilih akun) atau akun baru (nama + HP pemilik, butir tambahan D-145 AUTH19-B). */
type Target = 'existing' | 'new';

/** Segmented control (design/04 §12): trek `muted`, pilihan aktif = warna tab aktif (pola tab pill design/03 §7). */
const SEGMENT =
    'h-11 flex-1 px-2 text-sm first:rounded-full last:rounded-full rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

/** Fokus ke field galat: pemilih akun tidak punya `id`, jadi kontrol pertama di dalamnya (kolom cari / "Ganti akun"). */
function focusField(field: string): void {
    const control =
        field === ACCOUNT_FIELD
            ? document.querySelector<HTMLElement>(
                  '[data-test="account-target"] input, [data-test="account-target"] button',
              )
            : document.getElementById(field);

    control?.focus();
}

type BodyProps<T extends Extra> = {
    title: string;
    description: string;
    submitLabel: string;
    url: string;
    /** Bila ada, dialog menawarkan "Buat akun baru" yang dikirim ke URL ini (body `name`, `phone`, hubungan, isian tambahan). */
    newAccountUrl?: string;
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
    newAccountUrl,
    relationships,
    initialExtra,
    extraFields,
    renderExtra,
    onOpenChange,
}: BodyProps<T>) {
    const [target, setTarget] = useState<Target>('existing');
    const [accountId, setAccountId] = useState<number | null>(null);
    const [ownerName, setOwnerName] = useState('');
    const [ownerPhone, setOwnerPhone] = useState('');
    const [relationship, setRelationship] = useState('');
    const [extra, setExtra] = useState<T>(initialExtra);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const focusAfterSwitch = useRef(false);

    const creating = target === 'new' && newAccountUrl !== undefined;
    const fields = [
        ...(creating ? [NAME_FIELD, PHONE_FIELD] : [ACCOUNT_FIELD]),
        RELATIONSHIP_FIELD,
        ...extraFields,
    ];

    // Setelah beralih pilihan, fokus ke field pertama mode itu (setelah DOM-nya terpasang).
    useEffect(() => {
        if (!focusAfterSwitch.current) {
            return;
        }

        focusAfterSwitch.current = false;
        focusField(target === 'new' ? NAME_FIELD : ACCOUNT_FIELD);
    }, [target]);

    /** Ganti tujuan: galat dikosongkan, hubungan + isian tambahan dipertahankan, akun terpilih/nama/HP tidak dibawa. */
    function changeTarget(next: string): void {
        // Radix mengirim '' bila pilihan aktif ditekan lagi: tetap di pilihan sekarang.
        if ((next !== 'existing' && next !== 'new') || next === target) {
            return;
        }

        setTarget(next);
        setErrors({});
        setAccountId(null);
        setOwnerName('');
        setOwnerPhone('');
        focusAfterSwitch.current = true;
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        router.post(
            creating ? newAccountUrl : url,
            {
                ...(creating
                    ? { [NAME_FIELD]: ownerName, [PHONE_FIELD]: ownerPhone }
                    : { [ACCOUNT_FIELD]: accountId }),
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

            {newAccountUrl !== undefined && (
                <div className="grid gap-2">
                    <p
                        id="account-target-label"
                        className="text-sm font-medium"
                    >
                        Akun tujuan
                    </p>
                    <ToggleGroup
                        type="single"
                        value={target}
                        onValueChange={changeTarget}
                        aria-labelledby="account-target-label"
                        className="gap-1 rounded-full bg-muted p-1"
                    >
                        <ToggleGroupItem
                            value="existing"
                            data-test="account-target-existing"
                            className={SEGMENT}
                        >
                            Akun yang sudah ada
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="new"
                            data-test="account-target-new"
                            className={SEGMENT}
                        >
                            Buat akun baru
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>
            )}

            {/* Galat akun ditampilkan di sini, bukan lewat prop `error` pemilih: pemilih menyembunyikannya begitu akun
                terpilih, padahal galat seperti "sudah berada di akun ini" muncul justru setelah akun dipilih. */}
            {!creating && (
                <div data-test="account-target" className="grid gap-2">
                    <AccountPicker
                        onSelect={(account) =>
                            setAccountId(account?.id ?? null)
                        }
                    />
                    <InputError
                        id={`${ACCOUNT_FIELD}-error`}
                        message={errors[ACCOUNT_FIELD]}
                    />
                </div>
            )}

            <form onSubmit={submit} className="grid gap-4">
                {creating && (
                    <div data-test="new-account-owner" className="grid gap-4">
                        <p className="text-sm font-medium">Pemilik akun baru</p>
                        <div className="grid gap-2">
                            <Label htmlFor={NAME_FIELD}>Nama lengkap</Label>
                            <Input
                                id={NAME_FIELD}
                                name={NAME_FIELD}
                                maxLength={150}
                                autoComplete="off"
                                value={ownerName}
                                onChange={(event) =>
                                    setOwnerName(event.target.value)
                                }
                                className={`${CONTROL_SIZE} bg-card`}
                                {...errorProps(errors, NAME_FIELD)}
                            />
                            <InputError
                                id={`${NAME_FIELD}-error`}
                                message={errors[NAME_FIELD]}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={PHONE_FIELD}>Nomor HP</Label>
                            <Input
                                id={PHONE_FIELD}
                                name={PHONE_FIELD}
                                inputMode="tel"
                                autoComplete="off"
                                value={ownerPhone}
                                onChange={(event) =>
                                    setOwnerPhone(event.target.value)
                                }
                                className={`${CONTROL_SIZE} bg-card`}
                                {...errorProps(errors, PHONE_FIELD)}
                            />
                            <InputError
                                id={`${PHONE_FIELD}-error`}
                                message={errors[PHONE_FIELD]}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Akun sementara dibuat otomatis. Pasien diminta
                            mengganti password saat login pertama.
                        </p>
                    </div>
                )}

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
