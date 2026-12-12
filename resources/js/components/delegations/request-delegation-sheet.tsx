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
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationRequestPrefill,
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
import { Textarea } from '@/components/ui/textarea';
import { zonedDateTimeToIso } from '@/lib/format-date';
import { store } from '@/routes/staff/delegation-requests';

/** `id` elemen sekaligus kunci galat tampilan, urut seperti tampilan (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
const FIELDS = [
    'doctor_option',
    'requested_fields',
    'can_manage_visibility',
    'requested_valid_until',
    'reason',
];

const optionKey = (option: { doctor_id: number; branch_id: number }) =>
    `${option.doctor_id}:${option.branch_id}`;

const optionLabel = (option: DelegationDoctorOption) =>
    `${option.doctor_name} · ${option.branch_name}`;

/** Kunci galat server (D-172) → field tampilan: dokter/cabang di pemilih gabungan, `requested_fields.N` di checklist. */
function displayErrors(errors: Errors): Errors {
    return {
        doctor_option: errors.doctor_id ?? errors.branch_id,
        requested_fields:
            errors.requested_fields ??
            fieldItemError(errors, 'requested_fields'),
        can_manage_visibility: errors.can_manage_visibility,
        requested_valid_until: errors.requested_valid_until,
        reason: errors.reason,
    };
}

/** Pilihan awal: pasangan prefill (D-173, hanya dari opsi aktif) atau satu-satunya opsi (pola D-171). */
function initialKey(
    doctorOptions: DelegationDoctorOption[],
    prefill: DelegationRequestPrefill | null,
): string {
    if (prefill !== null) {
        return optionKey(prefill);
    }

    return doctorOptions.length === 1 ? optionKey(doctorOptions[0]) : '';
}

function RequestDelegationForm({
    doctorOptions,
    fields,
    prefill,
    onOpenChange,
}: {
    doctorOptions: DelegationDoctorOption[];
    fields: DelegationFieldOption[];
    prefill: DelegationRequestPrefill | null;
    onOpenChange: (open: boolean) => void;
}) {
    const [selectedKey, setSelectedKey] = useState(() =>
        initialKey(doctorOptions, prefill),
    );
    const [checked, setChecked] = useState<string[]>([]);
    const [canManageVisibility, setCanManageVisibility] = useState(
        prefill?.can_manage_visibility ?? false,
    );
    const [validUntil, setValidUntil] = useState('');
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});
    const selected =
        doctorOptions.find((option) => optionKey(option) === selectedKey) ??
        null;

    function submit(event: FormEvent) {
        event.preventDefault();
        router.post(
            store.url(),
            {
                doctor_id: selected?.doctor_id ?? null,
                branch_id: selected?.branch_id ?? null,
                // Selalu hadir walau kosong (D-172); urut enum seperti props `fields`.
                requested_fields: orderedFieldValues(fields, checked),
                can_manage_visibility: canManageVisibility,
                // Jam setempat cabang → ISO ber-offset (helper D-171); server mengonversi ke UTC.
                requested_valid_until:
                    selected && validUntil !== ''
                        ? zonedDateTimeToIso(
                              validUntil,
                              selected.branch_timezone,
                          )
                        : validUntil,
                reason,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-172).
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
                    <Label htmlFor="doctor_option">Dokter dan cabang</Label>
                    <Select value={selectedKey} onValueChange={setSelectedKey}>
                        <SelectTrigger
                            id="doctor_option"
                            className={SELECT_TRIGGER}
                            {...errorProps(errors, 'doctor_option')}
                        >
                            <SelectValue>
                                {selected ? optionLabel(selected) : undefined}
                            </SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            {doctorOptions.map((option) => (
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
                        id="doctor_option-error"
                        message={errors.doctor_option}
                    />
                </div>

                <FieldChecklist
                    name="requested_fields"
                    legend="Field yang ingin diubah"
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
                    id="requested_valid_until"
                    value={validUntil}
                    onChange={setValidUntil}
                    timeZone={selected?.branch_timezone ?? null}
                    errors={errors}
                />

                <div className="grid gap-2">
                    <Label htmlFor="reason">Alasan</Label>
                    <Textarea
                        id="reason"
                        name="reason"
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        {...errorProps(errors, 'reason')}
                    />
                    <InputError id="reason-error" message={errors.reason} />
                </div>
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-delegation-request-button"
                cancelTestId="cancel-delegation-request-button"
                saveLabel="Ajukan permintaan"
            />
        </form>
    );
}

/**
 * Sheet "Minta izin edit" asisten (domains/06-clinical-records/ui.md §2.6, design/04-components/05-overlays-feedback.md §2, teks D-174): pemilih dokter dan cabang dari assignment aktif
 * (`doctorOptions` D-173), checklist field tanpa Catatan internal [D-36], centang izin tampilan [D-25], berlaku sampai wajib
 * [D-38] dalam jam setempat cabang, alasan wajib. Prefill (D-173) hanya mengisi dokter + cabang + centang. POST
 * `staff.delegation-requests.store` (D-172); galat 422 di bawah field, fokus ke galat pertama.
 */
export function RequestDelegationSheet({
    doctorOptions,
    fields,
    prefill,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    doctorOptions: DelegationDoctorOption[];
    fields: DelegationFieldOption[];
    prefill: DelegationRequestPrefill | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title="Minta izin edit"
            description="Dokter akan meninjau permintaan ini. Bila disetujui, Anda dapat mengubah field yang dipilih pada kunjungan dokter itu di cabang tersebut sampai waktu berakhir."
        >
            <RequestDelegationForm
                doctorOptions={doctorOptions}
                fields={fields}
                prefill={prefill}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
