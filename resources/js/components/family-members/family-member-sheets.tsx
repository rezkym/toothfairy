import { Form, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import FamilyMemberController from '@/actions/App/Http/Controllers/Patient/FamilyMemberController';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import { BIRTH_DATE_EARLIEST_YEAR, DateField } from '@/components/date-field';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatPhone } from '@/lib/format-phone';

/** Bentuk PatientResource (domains/01-auth-account/backend.md §5, D-70). */
export type FamilyMember = {
    id: number;
    name: string;
    medical_record_number: string;
    relationship_to_account: string | null;
    relationship_label: string | null;
    nik: string | null;
    birth_date: string | null;
    gender: string | null;
    gender_label: string | null;
    address: string | null;
    /** Hanya anggota keluarga; "Diri sendiri" memakai HP akun dan tidak membawa kunci ini (D-667). */
    phone?: string | null;
};

/** Bentuk EnumOptionResource: `{ value, label }` dari server. */
export type EnumOption = { value: string; label: string };

export function OptionalLabel({
    htmlFor,
    children,
}: {
    htmlFor: string;
    children: ReactNode;
}) {
    return (
        <Label htmlFor={htmlFor}>
            {children}{' '}
            <span className="font-normal text-muted-foreground">
                (opsional)
            </span>
        </Label>
    );
}

function SelectField({
    id,
    label,
    options,
    defaultValue,
    errors,
}: {
    id: string;
    label: string;
    options: EnumOption[];
    defaultValue?: string | null;
    errors: Errors;
}) {
    return (
        <div className="grid gap-2">
            <OptionalLabel htmlFor={id}>{label}</OptionalLabel>
            <Select name={id} defaultValue={defaultValue ?? undefined}>
                <SelectTrigger
                    id={id}
                    className="w-full bg-card text-base data-[size=default]:h-11 md:data-[size=default]:h-10"
                    {...errorProps(errors, id)}
                >
                    <SelectValue placeholder="" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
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
            <InputError id={`${id}-error`} message={errors[id]} />
        </div>
    );
}

/**
 * Field identitas opsional (domains/01-auth-account/spec.md §Identitas, penautan, dan pemindahan, D-70): NIK, tanggal lahir, jenis kelamin,
 * alamat. `withPhone` menambah Nomor HP anggota di paling atas (D-659); tidak dipakai untuk "Diri sendiri" dan pasien tanpa akun (D-667).
 */
export function IdentityFields({
    errors,
    genders,
    patient,
    withPhone = false,
    onBirthDateChange,
}: {
    errors: Errors;
    genders: EnumOption[];
    patient?: Pick<
        FamilyMember,
        'nik' | 'birth_date' | 'gender' | 'address' | 'phone'
    >;
    withPhone?: boolean;
    /** Isian tersembunyi `DateField` tidak memicu `change` di formulir; pemanggil yang bereaksi pada perubahan isian memakai ini. */
    onBirthDateChange?: () => void;
}) {
    const { clinicTimezone } = usePage().props;

    return (
        <>
            {withPhone && (
                <div className="grid gap-2">
                    <OptionalLabel htmlFor="phone">Nomor HP</OptionalLabel>
                    <Input
                        id="phone"
                        name="phone"
                        type="tel"
                        inputMode="tel"
                        autoComplete="off"
                        defaultValue={
                            patient?.phone ? formatPhone(patient.phone) : ''
                        }
                        className="bg-card tabular-nums"
                        {...errorProps(errors, 'phone', 'phone-help')}
                    />
                    <InputError id="phone-error" message={errors.phone} />
                    <p
                        id="phone-help"
                        className="text-sm text-muted-foreground"
                    >
                        Tidak dipakai untuk masuk ke akun. Contoh:{' '}
                        <span className="whitespace-nowrap">
                            0812 3456 7890
                        </span>
                    </p>
                </div>
            )}

            <div className="grid gap-2">
                <OptionalLabel htmlFor="nik">NIK</OptionalLabel>
                <Input
                    id="nik"
                    name="nik"
                    inputMode="numeric"
                    autoComplete="off"
                    defaultValue={patient?.nik ?? ''}
                    className="bg-card tabular-nums"
                    {...errorProps(errors, 'nik')}
                />
                <InputError id="nik-error" message={errors.nik} />
            </div>

            <div className="grid gap-2">
                <DateField
                    id="birth_date"
                    name="birth_date"
                    label={
                        <>
                            Tanggal lahir{' '}
                            <span className="font-normal text-muted-foreground">
                                (opsional)
                            </span>
                        </>
                    }
                    timeZone={clinicTimezone}
                    defaultValue={patient?.birth_date ?? ''}
                    onChange={() => onBirthDateChange?.()}
                    optional
                    yearNavigation={{ fromYear: BIRTH_DATE_EARLIEST_YEAR }}
                    {...errorProps(errors, 'birth_date')}
                />
                <InputError id="birth_date-error" message={errors.birth_date} />
            </div>

            <SelectField
                id="gender"
                label="Jenis kelamin"
                options={genders}
                defaultValue={patient?.gender}
                errors={errors}
            />

            <div className="grid gap-2">
                <OptionalLabel htmlFor="address">Alamat</OptionalLabel>
                <Input
                    id="address"
                    name="address"
                    autoComplete="street-address"
                    defaultValue={patient?.address ?? ''}
                    className="bg-card"
                    {...errorProps(errors, 'address')}
                />
                <InputError id="address-error" message={errors.address} />
            </div>
        </>
    );
}

const ADD_FIELDS = [
    'throttle',
    'similar_patient',
    'name',
    'relationship_to_account',
    'phone',
    'nik',
    'birth_date',
    'gender',
    'address',
];
const IDENTITY_FIELDS = [
    'throttle',
    'phone',
    'nik',
    'birth_date',
    'gender',
    'address',
];

/** Isian yang menentukan kemiripan; mengubahnya membatalkan peringatan dan penegasannya. */
const SIMILARITY_FIELDS = ['name', 'phone', 'nik', 'birth_date'];

/**
 * Galat yang tidak terikat satu isian (batas laju, pasien mirip) di atas isian. `id` = kunci galat agar `FocusFirstError` memindahkan
 * fokus ke sini, karena tombol simpan menempel di bawah sheet yang bergulir.
 */
function SheetAlert({ errors, field }: { errors: Errors; field: string }) {
    return (
        errors[field] && (
            <Alert id={field} tabIndex={-1} variant="warning">
                <AlertDescription>{errors[field]}</AlertDescription>
            </Alert>
        )
    );
}

/**
 * POST /family-members (D-70): nama wajib, sisanya opsional. Teks D-71. Pasien mirip (domains/01-auth-account/ui.md §4, D-664): galat
 * `similar_patient` + flash `can_confirm_similar`; bila boleh lanjut, simpan berikutnya membawa penegasan.
 */
export function AddFamilyMemberSheet({
    open,
    onOpenChange,
    onCloseAutoFocus,
    familyRelationships,
    genders,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    familyRelationships: EnumOption[];
    genders: EnumOption[];
}) {
    const [canConfirm, setCanConfirm] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Tambah anggota keluarga"
        >
            <Form
                {...FamilyMemberController.store.form()}
                options={{ preserveScroll: true, preserveState: true }}
                onFlash={(flash) =>
                    setCanConfirm(flash.can_confirm_similar === true)
                }
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors, clearErrors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={ADD_FIELDS}
                        />
                        <div
                            className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6"
                            onChange={(event: FormEvent<HTMLDivElement>) => {
                                const { name } =
                                    event.target as HTMLInputElement;

                                if (SIMILARITY_FIELDS.includes(name)) {
                                    clearErrors('similar_patient');
                                }
                            }}
                        >
                            <SheetAlert errors={errors} field="throttle" />
                            <SheetAlert
                                errors={errors}
                                field="similar_patient"
                            />
                            {canConfirm && errors.similar_patient && (
                                <input
                                    type="hidden"
                                    name="confirm_new_patient"
                                    value="1"
                                />
                            )}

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

                            <SelectField
                                id="relationship_to_account"
                                label="Hubungan keluarga"
                                options={familyRelationships}
                                errors={errors}
                            />

                            <IdentityFields
                                errors={errors}
                                genders={genders}
                                withPhone
                                onBirthDateChange={() =>
                                    clearErrors('similar_patient')
                                }
                            />
                        </div>
                        <SheetActions
                            processing={processing}
                            saveTestId="save-family-member-button"
                            saveLabel={
                                canConfirm && errors.similar_patient
                                    ? 'Tetap tambah anggota'
                                    : undefined
                            }
                            cancelTestId="cancel-family-member-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}

/** PATCH /family-members/{patient} (D-70): empat field identitas, ditambah Nomor HP untuk anggota keluarga (D-659). Teks D-71. */
export function CompleteIdentitySheet({
    patient,
    open,
    onOpenChange,
    onCloseAutoFocus,
    genders,
}: {
    patient: FamilyMember | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    genders: EnumOption[];
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={patient ? `Lengkapi identitas ${patient.name}` : ''}
            description={
                patient ? `No. RM ${patient.medical_record_number}` : undefined
            }
        >
            {patient && (
                <Form
                    key={patient.id}
                    {...FamilyMemberController.update.form(patient.id)}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => onOpenChange(false)}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError
                                errors={errors}
                                processing={processing}
                                fields={IDENTITY_FIELDS}
                            />
                            <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                                <SheetAlert errors={errors} field="throttle" />
                                <IdentityFields
                                    errors={errors}
                                    genders={genders}
                                    patient={patient}
                                    withPhone={
                                        patient.relationship_to_account !==
                                        'self'
                                    }
                                />
                            </div>
                            <SheetActions
                                processing={processing}
                                saveTestId="save-identity-button"
                                cancelTestId="cancel-identity-button"
                            />
                        </>
                    )}
                </Form>
            )}
        </FormSheet>
    );
}
