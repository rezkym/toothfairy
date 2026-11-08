import { Form } from '@inertiajs/react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import BranchController from '@/actions/App/Http/Controllers/Admin/BranchController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import {
    branchTimezoneOptions,
    DEFAULT_BRANCH_TIMEZONE,
} from '@/lib/branch-timezones';

/** Bentuk BranchResource (03-system-design §2.2, D-76). */
export type Branch = {
    id: number;
    name: string;
    address: string | null;
    timezone: string;
    is_active: boolean;
};

type Errors = Partial<Record<string, string>>;

/** Tinggi kontrol 44px di ponsel, 40px mulai tablet (design/04 §1, §2.1). */
const CONTROL_SIZE = 'h-11 md:h-10';

const FIELDS = ['name', 'address', 'timezone', 'is_active'];

// Ponsel (<768px, design/02 §11): sheet penuh layar dari bawah (design/04 §8.2).
const PHONE_QUERY = '(max-width: 767px)';

function subscribePhone(callback: () => void) {
    const mql = window.matchMedia(PHONE_QUERY);
    mql.addEventListener('change', callback);

    return () => mql.removeEventListener('change', callback);
}

function useIsPhone(): boolean {
    return useSyncExternalStore(
        subscribePhone,
        () => window.matchMedia(PHONE_QUERY).matches,
        () => false,
    );
}

/** Setelah submit gagal, fokus pindah ke field error pertama (design/04 §2.1). */
function FocusFirstError({
    errors,
    processing,
}: {
    errors: Errors;
    processing: boolean;
}) {
    useEffect(() => {
        if (processing) {
            return;
        }

        const field = FIELDS.find((name) => errors[name]);

        if (field) {
            document.getElementById(field)?.focus();
        }
    }, [errors, processing]);

    return null;
}

function errorProps(errors: Errors, field: string) {
    return {
        'aria-invalid': errors[field] ? true : undefined,
        'aria-describedby': errors[field] ? `${field}-error` : undefined,
    } as const;
}

/**
 * Kotak centang "Cabang aktif". Radix Checkbox bukan input native, jadi nilainya dikirim lewat
 * input tersembunyi `1`/`0` agar mematikan status benar-benar terkirim (D-76: boolean).
 */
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
                    {...errorProps(errors, 'is_active')}
                />
                <Label
                    htmlFor="is_active"
                    className="min-h-11 flex-1 text-base"
                >
                    Cabang aktif
                </Label>
                <input
                    type="hidden"
                    name="is_active"
                    value={checked ? '1' : '0'}
                />
            </div>
            <InputError id="is_active-error" message={errors.is_active} />
        </div>
    );
}

/**
 * Sheet tambah/ubah cabang (design/04 §8.2, teks D-77): 440px dari kanan (radius 16 sisi dalam),
 * ponsel penuh layar dari bawah. `branch` kosong = tambah (POST), terisi = ubah (PATCH).
 */
export function BranchSheet({
    branch,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    branch: Branch | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const isPhone = useIsPhone();
    const timezone = branch?.timezone ?? DEFAULT_BRANCH_TIMEZONE;
    const form = branch
        ? BranchController.update.form(branch.id)
        : BranchController.store.form();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                aria-describedby={undefined}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                    <SheetTitle className="text-xl font-semibold">
                        {branch
                            ? `Ubah cabang ${branch.name}`
                            : 'Tambah cabang'}
                    </SheetTitle>
                </SheetHeader>

                <Form
                    key={branch?.id ?? 'new'}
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
                            />
                            <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Nama cabang</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        autoComplete="off"
                                        defaultValue={branch?.name ?? ''}
                                        className={`${CONTROL_SIZE} bg-card`}
                                        {...errorProps(errors, 'name')}
                                    />
                                    <InputError
                                        id="name-error"
                                        message={errors.name}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="address">
                                        Alamat{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="address"
                                        name="address"
                                        autoComplete="off"
                                        defaultValue={branch?.address ?? ''}
                                        className={`${CONTROL_SIZE} bg-card`}
                                        {...errorProps(errors, 'address')}
                                    />
                                    <InputError
                                        id="address-error"
                                        message={errors.address}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="timezone">
                                        Zona waktu{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (opsional)
                                        </span>
                                    </Label>
                                    <Select
                                        name="timezone"
                                        defaultValue={timezone}
                                    >
                                        <SelectTrigger
                                            id="timezone"
                                            className="w-full bg-card text-base data-[size=default]:h-11 md:data-[size=default]:h-10"
                                            {...errorProps(errors, 'timezone')}
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {branchTimezoneOptions(
                                                timezone,
                                            ).map((option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={option.value}
                                                    className="min-h-11 text-base md:min-h-10"
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        id="timezone-error"
                                        message={errors.timezone}
                                    />
                                </div>

                                <ActiveField
                                    initial={branch?.is_active ?? true}
                                    errors={errors}
                                />
                            </div>

                            {/* Penuh lebar & bertumpuk di ponsel (utama di atas), rata kanan di desktop (design/04 §2.2). */}
                            <SheetFooter className="mt-0 border-t border-border p-4 md:flex-row-reverse md:justify-start md:p-6">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="save-branch-button"
                                    className={CONTROL_SIZE}
                                >
                                    {processing && <Spinner />}
                                    Simpan
                                </Button>
                                <SheetClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="cancel-branch-button"
                                        className={CONTROL_SIZE}
                                    >
                                        Kembali
                                    </Button>
                                </SheetClose>
                            </SheetFooter>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
