import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FamilyMemberController from '@/actions/App/Http/Controllers/Patient/FamilyMemberController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** Bentuk PatientResource (03-system-design §2.2, D-70). */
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
};

/** Bentuk EnumOptionResource: `{ value, label }` dari server. */
export type EnumOption = { value: string; label: string };

function OptionalLabel({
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

/** Field identitas opsional (PRD §9.4, D-70): NIK, tanggal lahir, jenis kelamin, alamat. */
export function IdentityFields({
    errors,
    genders,
    patient,
}: {
    errors: Errors;
    genders: EnumOption[];
    patient?: FamilyMember;
}) {
    return (
        <>
            <div className="grid gap-2">
                <OptionalLabel htmlFor="nik">NIK</OptionalLabel>
                <Input
                    id="nik"
                    name="nik"
                    inputMode="numeric"
                    autoComplete="off"
                    defaultValue={patient?.nik ?? ''}
                    className={`${CONTROL_SIZE} bg-card tabular-nums`}
                    {...errorProps(errors, 'nik')}
                />
                <InputError id="nik-error" message={errors.nik} />
            </div>

            <div className="grid gap-2">
                <OptionalLabel htmlFor="birth_date">
                    Tanggal lahir
                </OptionalLabel>
                <Input
                    id="birth_date"
                    name="birth_date"
                    type="date"
                    defaultValue={patient?.birth_date ?? ''}
                    className={`${CONTROL_SIZE} bg-card`}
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
                    className={`${CONTROL_SIZE} bg-card`}
                    {...errorProps(errors, 'address')}
                />
                <InputError id="address-error" message={errors.address} />
            </div>
        </>
    );
}

const ADD_FIELDS = [
    'name',
    'relationship_to_account',
    'nik',
    'birth_date',
    'gender',
    'address',
];
const IDENTITY_FIELDS = ['nik', 'birth_date', 'gender', 'address'];

/** POST /family-members (D-70): nama wajib, sisanya opsional. Teks D-71. */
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
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={ADD_FIELDS}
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

                            <SelectField
                                id="relationship_to_account"
                                label="Hubungan keluarga"
                                options={familyRelationships}
                                errors={errors}
                            />

                            <IdentityFields errors={errors} genders={genders} />
                        </div>
                        <SheetActions
                            processing={processing}
                            saveTestId="save-family-member-button"
                            cancelTestId="cancel-family-member-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}

/** PATCH /family-members/{patient} (D-70): hanya empat field identitas. Teks D-71. */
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
                                <IdentityFields
                                    errors={errors}
                                    genders={genders}
                                    patient={patient}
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
