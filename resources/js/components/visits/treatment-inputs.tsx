import InputError from '@/components/input-error';
import {
    TREATMENT_NOTE_LABEL,
    TreatmentChoicesField,
} from '@/components/treatment-choices-field';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { TreatmentChoice } from '@/components/visits/staff-visit';

/** Isian pilihan tindakan: daftar yang boleh dipilih, perubahan pilihan, dan galatnya. */
export type TreatmentPicker = {
    options: TreatmentChoice[];
    onChange: (choices: TreatmentChoice[]) => void;
    error?: string;
};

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
            <TreatmentChoicesField
                id="treatment_ids"
                options={options}
                choices={choices}
                onChange={onChange}
                error={error}
            />
            <div className="grid gap-2">
                <Label htmlFor="treatment">{TREATMENT_NOTE_LABEL}</Label>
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
