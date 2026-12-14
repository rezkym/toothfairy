import { usePage } from '@inertiajs/react';
import { MANAGE_VISIBILITY_LABEL } from '@/components/delegations/delegation-options';
import type { DelegationFieldOption } from '@/components/delegations/delegation-options';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isoToZonedDateTimeLocal, zoneAbbreviation } from '@/lib/format-date';

/**
 * Blok form bersama sheet "Beri delegasi" (D-171) dan "Minta izin edit" (D-174): checklist field tanpa Catatan internal
 * [D-36], centang izin tampilan [D-25], "Berlaku sampai" dalam jam setempat cabang [D-38]. Galat di bawah field (design/04-components/01-buttons-forms.md §5).
 */

/** Galat item array (`name.N`, mis. `allowed_fields.0`) dari server, ditampilkan di checklist. */
export function fieldItemError(
    errors: Errors,
    name: string,
): string | undefined {
    return Object.entries(errors).find(([key]) =>
        key.startsWith(`${name}.`),
    )?.[1];
}

/** Nilai tercentang diurutkan seperti props `fields` (urutan enum `MedicalRecordField`). */
export function orderedFieldValues(
    fields: DelegationFieldOption[],
    checked: string[],
): string[] {
    return fields
        .map((field) => field.value)
        .filter((value) => checked.includes(value));
}

/** Item ditambah/dihapus dari daftar centang. */
export function toggleValue(
    current: string[],
    value: string,
    isChecked: boolean,
): string[] {
    return isChecked
        ? [...current, value]
        : current.filter((item) => item !== value);
}

/** `aria-describedby` dengan teks bantuan (bila ada) lebih dulu, lalu pesan galat. */
export function describedBy(errors: Errors, field: string, hasHelp: boolean) {
    const ids = [
        hasHelp && `${field}-help`,
        errors[field] && `${field}-error`,
    ].filter(Boolean);

    return {
        'aria-invalid': errors[field] ? true : undefined,
        'aria-describedby': ids.length > 0 ? ids.join(' ') : undefined,
    } as const;
}

export function FieldChecklist({
    name,
    legend,
    fields,
    checked,
    onToggle,
    errors,
}: {
    name: string;
    legend: string;
    fields: DelegationFieldOption[];
    checked: string[];
    onToggle: (value: string, isChecked: boolean) => void;
    errors: Errors;
}) {
    return (
        <fieldset className="grid gap-1">
            <legend className="mb-2 text-sm leading-none font-medium">
                {legend}
            </legend>
            {fields.map((field, index) => {
                // Kotak pertama ber-id `name` agar fokus galat mendarat di sana (pola doctor-sheet).
                const id = index === 0 ? name : `${name}-${field.value}`;

                return (
                    <div
                        key={field.value}
                        className="flex min-h-11 items-center gap-3"
                    >
                        <Checkbox
                            id={id}
                            checked={checked.includes(field.value)}
                            onCheckedChange={(state) =>
                                onToggle(field.value, state === true)
                            }
                            data-test={`field-option-${field.value}`}
                            className="size-5"
                            {...errorProps(errors, name)}
                        />
                        <Label
                            htmlFor={id}
                            className="flex min-h-11 flex-1 items-center text-base"
                        >
                            {field.label}
                        </Label>
                    </div>
                );
            })}
            <InputError id={`${name}-error`} message={errors[name]} />
        </fieldset>
    );
}

export function VisibilityCheckbox({
    checked,
    onCheckedChange,
    errors,
}: {
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    errors: Errors;
}) {
    return (
        <div className="grid gap-1">
            <div className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id="can_manage_visibility"
                    checked={checked}
                    onCheckedChange={(state) => onCheckedChange(state === true)}
                    className="size-5"
                    {...errorProps(errors, 'can_manage_visibility')}
                />
                <Label
                    htmlFor="can_manage_visibility"
                    className="flex min-h-11 flex-1 items-center text-base"
                >
                    {MANAGE_VISIBILITY_LABEL}
                </Label>
            </div>
            <InputError
                id="can_manage_visibility-error"
                message={errors.can_manage_visibility}
            />
        </div>
    );
}

/** `timeZone` null = belum ada pilihan: tanpa teks bantuan zona (D-171 a). */
export function ValidUntilField({
    id,
    value,
    onChange,
    timeZone,
    errors,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    timeZone: string | null;
    errors: Errors;
}) {
    const { maxDelegationValidUntil, clinicTimezone } = usePage<{
        maxDelegationValidUntil: string;
        clinicTimezone: string;
    }>().props;
    const abbreviation = timeZone ? zoneAbbreviation(timeZone) : undefined;
    // Batas 30 hari dari server (D-597), dibaca dalam jam setempat cabang; tanpa pilihan cabang memakai zona klinik.
    const max = isoToZonedDateTimeLocal(
        maxDelegationValidUntil,
        timeZone ?? clinicTimezone,
    );

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Berlaku sampai</Label>
            <Input
                id={id}
                type="datetime-local"
                value={value}
                max={max}
                onChange={(event) => onChange(event.target.value)}
                className="bg-card tabular-nums"
                {...describedBy(errors, id, timeZone !== null)}
            />
            {timeZone !== null && (
                <p id={`${id}-help`} className="text-sm text-muted-foreground">
                    {abbreviation
                        ? `Waktu setempat cabang (${abbreviation}).`
                        : 'Waktu setempat cabang.'}
                </p>
            )}
            <InputError id={`${id}-error`} message={errors[id]} />
        </div>
    );
}
