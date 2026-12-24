import InputError from '@/components/input-error';
import { MultiCombobox } from '@/components/multi-combobox';
import type { ComboboxOption } from '@/components/multi-combobox';
import type { TreatmentChoice } from '@/components/visits/staff-visit';

/** Label isian teks `treatment`, satu sumber untuk halaman kunjungan dan wizard kalender. */
export const TREATMENT_NOTE_LABEL = 'Catatan tindakan';

const toOption = ({ id, name }: TreatmentChoice): ComboboxOption => ({
    value: String(id),
    label: name,
});

/**
 * Isian "Pilihan tindakan" dari bank beserta galatnya (domains/06-clinical-records/ui.md §2.1, domains/08-assistant-calendar/ui-panels.md
 * §3.11). Tanpa input tersembunyi: formulir pemakai yang mengirimnya.
 */
export function TreatmentChoicesField({
    id,
    options,
    choices,
    onChange,
    error,
    disabled,
    'aria-describedby': describedBy,
}: {
    id: string;
    options: TreatmentChoice[];
    choices: TreatmentChoice[];
    onChange: (choices: TreatmentChoice[]) => void;
    error?: string;
    disabled?: boolean;
    'aria-describedby'?: string;
}) {
    const errorId = `${id}-error`;

    return (
        <div className="grid gap-2">
            <MultiCombobox
                id={id}
                data-test="treatment-choices-trigger"
                label="Pilihan tindakan"
                name="Tindakan"
                placeholder="Pilih tindakan"
                searchLabel="Cari tindakan"
                emptyText="Tindakan tidak ditemukan. Tulis di Catatan tindakan."
                options={options.map(toOption)}
                value={choices.map(toOption)}
                disabled={disabled}
                onChange={(selected) =>
                    onChange(
                        selected.map(({ value, label }) => ({
                            id: Number(value),
                            name: label,
                        })),
                    )
                }
                aria-invalid={error ? true : undefined}
                aria-describedby={
                    [error ? errorId : null, describedBy]
                        .filter(Boolean)
                        .join(' ') || undefined
                }
            />
            <InputError id={errorId} message={error} />
        </div>
    );
}
