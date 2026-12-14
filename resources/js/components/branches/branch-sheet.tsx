import { Form } from '@inertiajs/react';
import { useState } from 'react';
import BranchController from '@/actions/App/Http/Controllers/Admin/BranchController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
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
    BRANCH_TIMEZONES,
    DEFAULT_BRANCH_TIMEZONE,
} from '@/lib/branch-timezones';

/** Bentuk BranchResource (domains/02-access-organization/backend.md §5, D-76). */
export type Branch = {
    id: number;
    name: string;
    address: string | null;
    contact_phone: string | null;
    timezone: string;
    is_active: boolean;
    /** Server menentukan per baris apakah akun boleh mengatur jam buka cabang ini (D-619, D-621). */
    can_manage_opening_hours: boolean;
};

const FIELDS = ['name', 'address', 'contact_phone', 'timezone', 'is_active'];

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
 * Sheet tambah/ubah cabang (design/04-components/05-overlays-feedback.md §2, teks D-77): 440px dari kanan (radius 16 sisi dalam),
 * ponsel penuh layar dari bawah. `branch` kosong = tambah (POST), terisi = ubah (PATCH). Nomor kontak cabang opsional dan dapat
 * diisi di semua mode, termasuk Admin cabang (PK-44.7, D-611).
 */
export function BranchSheet({
    branch,
    open,
    onOpenChange,
    onCloseAutoFocus,
    limited = false,
}: {
    branch: Branch | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    /** Admin cabang (P2, D-244): hanya nama, alamat, dan nomor kontak yang dapat diubah; zona waktu dan status baca-saja. */
    limited?: boolean;
}) {
    const timezone = branch?.timezone ?? DEFAULT_BRANCH_TIMEZONE;
    const form = branch
        ? BranchController.update.form(branch.id)
        : BranchController.store.form();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={branch ? `Ubah cabang ${branch.name}` : 'Tambah cabang'}
        >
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
                            fields={FIELDS}
                        />
                        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama cabang</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    autoComplete="off"
                                    defaultValue={branch?.name ?? ''}
                                    className="bg-card"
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
                                    className="bg-card"
                                    {...errorProps(errors, 'address')}
                                />
                                <InputError
                                    id="address-error"
                                    message={errors.address}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="contact_phone">
                                    Nomor kontak cabang{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="contact_phone"
                                    name="contact_phone"
                                    inputMode="tel"
                                    autoComplete="off"
                                    defaultValue={branch?.contact_phone ?? ''}
                                    className="bg-card"
                                    {...errorProps(errors, 'contact_phone')}
                                    aria-describedby={
                                        errors.contact_phone
                                            ? 'contact_phone-error contact_phone-help'
                                            : 'contact_phone-help'
                                    }
                                />
                                <p
                                    id="contact_phone-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    Kosongkan bila cabang tidak punya nomor
                                    sendiri. Contoh: 0751 123456.
                                </p>
                                <InputError
                                    id="contact_phone-error"
                                    message={errors.contact_phone}
                                />
                            </div>

                            {limited && branch ? (
                                <div className="grid gap-2">
                                    <dl className="grid gap-1 text-sm">
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-muted-foreground">
                                                Zona waktu
                                            </dt>
                                            <dd>{branch.timezone}</dd>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <dt className="text-muted-foreground">
                                                Status
                                            </dt>
                                            <dd>
                                                {branch.is_active
                                                    ? 'Aktif'
                                                    : 'Nonaktif'}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p className="text-sm text-muted-foreground">
                                        Zona waktu dan status cabang hanya dapat
                                        diubah Superadmin.
                                    </p>
                                </div>
                            ) : (
                                <>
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
                                                {...errorProps(
                                                    errors,
                                                    'timezone',
                                                )}
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {BRANCH_TIMEZONES.map(
                                                    (option) => (
                                                        <SelectItem
                                                            key={option.value}
                                                            value={option.value}
                                                            className="min-h-11 text-base md:min-h-10"
                                                        >
                                                            {option.label}
                                                        </SelectItem>
                                                    ),
                                                )}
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
                                </>
                            )}
                        </div>

                        <SheetActions
                            processing={processing}
                            saveTestId="save-branch-button"
                            cancelTestId="cancel-branch-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
