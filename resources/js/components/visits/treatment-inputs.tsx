import InputError from '@/components/input-error';
import { MultiCombobox } from '@/components/multi-combobox';
import type { ComboboxOption } from '@/components/multi-combobox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { TreatmentChoice } from '@/components/visits/staff-visit';

/** Isian pilihan tindakan: daftar yang boleh dipilih, perubahan pilihan, dan galatnya. */
export type TreatmentPicker = {
    options: TreatmentChoice[];
    onChange: (choices: TreatmentChoice[]) => void;
    error?: string;
};

const toOption = ({ id, name }: TreatmentChoice): ComboboxOption => ({
    value: String(id),
    label: name,
});

/**
 * Dua isian bagian Tindakan (domains/06-clinical-records/ui.md §2.1, D-1032): "Pilihan tindakan" dari bank dan "Catatan
 * tindakan" (teks `treatment`). Pilihan tanpa input tersembunyi: formulir pemakai yang mengirimnya.
 */
export function TreatmentInputs({
    choices,
    picker: { options, onChange, error },
    note,
    noteError,
}: {
    choices: TreatmentChoice[];
    picker: TreatmentPicker;
    note: string | null;
    noteError?: string;
}) {
    return (
        <>
            <div className="grid gap-2">
                <MultiCombobox
                    id="treatment_ids"
                    data-test="treatment-choices-trigger"
                    label="Pilihan tindakan"
                    name="Tindakan"
                    placeholder="Pilih tindakan"
                    searchLabel="Cari tindakan"
                    emptyText="Tindakan tidak ditemukan. Tulis di Catatan tindakan."
                    options={options.map(toOption)}
                    value={choices.map(toOption)}
                    onChange={(selected) =>
                        onChange(
                            selected.map(({ value, label }) => ({
                                id: Number(value),
                                name: label,
                            })),
                        )
                    }
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? 'treatment_ids-error' : undefined}
                />
                <InputError id="treatment_ids-error" message={error} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="treatment">Catatan tindakan</Label>
                <Textarea
                    id="treatment"
                    name="treatment"
                    defaultValue={note ?? ''}
                    aria-invalid={noteError ? true : undefined}
                    aria-describedby={noteError ? 'treatment-error' : undefined}
                />
                <InputError id="treatment-error" message={noteError} />
            </div>
        </>
    );
}
