import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { MANAGE_VISIBILITY_LABEL } from '@/components/delegations/delegation-options';
import type {
    DelegationAssistantOption,
    DelegationFieldOption,
} from '@/components/delegations/delegation-options';
import {
    CONTROL_SIZE,
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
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
import { zonedDateTimeToIso, zoneAbbreviation } from '@/lib/format-date';
import { store } from '@/routes/staff/delegations';

/** `id` elemen sekaligus kunci galat tampilan, urut seperti tampilan (design/04 §2.1: fokus ke galat pertama). */
const FIELDS = [
    'assistant_option',
    'allowed_fields',
    'can_manage_visibility',
    'valid_until',
];

const optionKey = (option: DelegationAssistantOption) =>
    `${option.assistant_user_id}:${option.branch_id}`;

const optionLabel = (option: DelegationAssistantOption) =>
    `${option.name} · ${option.branch_name}`;

/** Kunci galat server (D-169) → field tampilan: asisten/cabang di pemilih gabungan, `allowed_fields.N` di checklist. */
function displayErrors(errors: Errors): Errors {
    const fieldItemError = Object.entries(errors).find(([key]) =>
        key.startsWith('allowed_fields.'),
    )?.[1];

    return {
        assistant_option: errors.assistant_user_id ?? errors.branch_id,
        allowed_fields: errors.allowed_fields ?? fieldItemError,
        can_manage_visibility: errors.can_manage_visibility,
        valid_until: errors.valid_until,
    };
}

/** `aria-describedby` dengan teks bantuan (bila ada) lebih dulu, lalu pesan galat. */
function describedBy(errors: Errors, field: string, hasHelp: boolean) {
    const ids = [
        hasHelp && `${field}-help`,
        errors[field] && `${field}-error`,
    ].filter(Boolean);

    return {
        'aria-invalid': errors[field] ? true : undefined,
        'aria-describedby': ids.length > 0 ? ids.join(' ') : undefined,
    } as const;
}

function GrantDelegationForm({
    assistants,
    fields,
    onOpenChange,
}: {
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const [selectedKey, setSelectedKey] = useState(() =>
        assistants.length === 1 ? optionKey(assistants[0]) : '',
    );
    const [checked, setChecked] = useState<string[]>([]);
    const [canManageVisibility, setCanManageVisibility] = useState(false);
    const [validUntil, setValidUntil] = useState('');
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});
    const selected =
        assistants.find((option) => optionKey(option) === selectedKey) ?? null;
    const abbreviation = selected
        ? zoneAbbreviation(selected.branch_timezone)
        : undefined;

    function toggleField(value: string, isChecked: boolean) {
        setChecked((current) =>
            isChecked
                ? [...current, value]
                : current.filter((item) => item !== value),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            store.url(),
            {
                assistant_user_id: selected?.assistant_user_id ?? null,
                branch_id: selected?.branch_id ?? null,
                // Selalu hadir walau kosong (`present`, D-169); urut enum seperti props `fields`.
                allowed_fields: fields
                    .map((field) => field.value)
                    .filter((value) => checked.includes(value)),
                can_manage_visibility: canManageVisibility,
                // Jam setempat cabang → ISO ber-offset; server mengonversi ke UTC (D-171 a).
                valid_until:
                    selected && validUntil !== ''
                        ? zonedDateTimeToIso(
                              validUntil,
                              selected.branch_timezone,
                          )
                        : validUntil,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-169).
                onSuccess: () => onOpenChange(false),
                onError: (received) => setErrors(displayErrors(received)),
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
                <div className="grid gap-2">
                    <Label htmlFor="assistant_option">Asisten dan cabang</Label>
                    <Select value={selectedKey} onValueChange={setSelectedKey}>
                        <SelectTrigger
                            id="assistant_option"
                            className={SELECT_TRIGGER}
                            {...errorProps(errors, 'assistant_option')}
                        >
                            <SelectValue>
                                {selected ? optionLabel(selected) : undefined}
                            </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            {assistants.map((option) => (
                                <SelectItem
                                    key={optionKey(option)}
                                    value={optionKey(option)}
                                    className={SELECT_ITEM}
                                >
                                    {optionLabel(option)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        id="assistant_option-error"
                        message={errors.assistant_option}
                    />
                </div>

                <fieldset className="grid gap-1">
                    <legend className="mb-2 text-sm leading-none font-medium">
                        Field yang boleh diubah
                    </legend>
                    {fields.map((field, index) => {
                        // Kotak pertama ber-id `allowed_fields` agar fokus galat mendarat di sana (pola doctor-sheet).
                        const id =
                            index === 0
                                ? 'allowed_fields'
                                : `allowed_fields-${field.value}`;

                        return (
                            <div
                                key={field.value}
                                className="flex min-h-11 items-center gap-3"
                            >
                                <Checkbox
                                    id={id}
                                    checked={checked.includes(field.value)}
                                    onCheckedChange={(state) =>
                                        toggleField(field.value, state === true)
                                    }
                                    data-test={`field-option-${field.value}`}
                                    className="size-5"
                                    {...errorProps(errors, 'allowed_fields')}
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
                    <InputError
                        id="allowed_fields-error"
                        message={errors.allowed_fields}
                    />
                </fieldset>

                <div className="grid gap-1">
                    <div className="flex min-h-11 items-center gap-3">
                        <Checkbox
                            id="can_manage_visibility"
                            checked={canManageVisibility}
                            onCheckedChange={(state) =>
                                setCanManageVisibility(state === true)
                            }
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

                <div className="grid gap-2">
                    <Label htmlFor="valid_until">Berlaku sampai</Label>
                    <Input
                        id="valid_until"
                        type="datetime-local"
                        value={validUntil}
                        onChange={(event) => setValidUntil(event.target.value)}
                        className={`${CONTROL_SIZE} bg-card tabular-nums`}
                        {...describedBy(
                            errors,
                            'valid_until',
                            selected !== null,
                        )}
                    />
                    {selected && (
                        <p
                            id="valid_until-help"
                            className="text-sm text-muted-foreground"
                        >
                            {abbreviation
                                ? `Waktu setempat cabang (${abbreviation}).`
                                : 'Waktu setempat cabang.'}
                        </p>
                    )}
                    <InputError
                        id="valid_until-error"
                        message={errors.valid_until}
                    />
                </div>
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-delegation-button"
                cancelTestId="cancel-delegation-button"
            />
        </form>
    );
}

/**
 * Sheet "Beri delegasi" (design/06 §4, design/04 §8.2, teks D-171): pemilih asisten dan cabang (satu opsi = pasangan,
 * D-170), checklist field tanpa Catatan internal [D-36], centang izin tampilan [D-25], berlaku sampai wajib [D-38] dalam
 * jam setempat cabang. POST `staff.delegations.store` (D-169); galat 422 di bawah field, fokus ke galat pertama.
 */
export function GrantDelegationSheet({
    assistants,
    fields,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Beri delegasi"
            description="Asisten dapat mengubah field yang dipilih pada kunjungan Anda di cabang itu sampai waktu berakhir."
        >
            <GrantDelegationForm
                assistants={assistants}
                fields={fields}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
