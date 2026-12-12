import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    FieldChecklist,
    fieldItemError,
    orderedFieldValues,
    toggleValue,
    ValidUntilField,
    VisibilityCheckbox,
} from '@/components/delegations/delegation-form-fields';
import type {
    DelegationAssistantOption,
    DelegationFieldOption,
} from '@/components/delegations/delegation-options';
import {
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { zonedDateTimeToIso } from '@/lib/format-date';
import { store } from '@/routes/staff/delegations';

/** `id` elemen sekaligus kunci galat tampilan, urut seperti tampilan (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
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
    return {
        assistant_option: errors.assistant_user_id ?? errors.branch_id,
        allowed_fields:
            errors.allowed_fields ?? fieldItemError(errors, 'allowed_fields'),
        can_manage_visibility: errors.can_manage_visibility,
        valid_until: errors.valid_until,
    };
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

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            store.url(),
            {
                assistant_user_id: selected?.assistant_user_id ?? null,
                branch_id: selected?.branch_id ?? null,
                // Selalu hadir walau kosong (`present`, D-169); urut enum seperti props `fields`.
                allowed_fields: orderedFieldValues(fields, checked),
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

                <FieldChecklist
                    name="allowed_fields"
                    legend="Field yang boleh diubah"
                    fields={fields}
                    checked={checked}
                    onToggle={(value, isChecked) =>
                        setChecked((current) =>
                            toggleValue(current, value, isChecked),
                        )
                    }
                    errors={errors}
                />

                <VisibilityCheckbox
                    checked={canManageVisibility}
                    onCheckedChange={setCanManageVisibility}
                    errors={errors}
                />

                <ValidUntilField
                    id="valid_until"
                    value={validUntil}
                    onChange={setValidUntil}
                    timeZone={selected?.branch_timezone ?? null}
                    errors={errors}
                />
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
 * Sheet "Beri delegasi" (domains/06-clinical-records/ui.md §2.6, design/04-components/05-overlays-feedback.md §2, teks D-171): pemilih asisten dan cabang (satu opsi = pasangan,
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
