import InputError from '@/components/input-error';
import { TreatmentSummary } from '@/components/treatment-summary';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type {
    MedicalRecordFieldVisibility,
    TreatmentChoice,
} from '@/components/visits/staff-visit';
import { TreatmentInputs } from '@/components/visits/treatment-inputs';
import type { TreatmentPicker } from '@/components/visits/treatment-inputs';
import { VisibilityBadge } from '@/components/visits/visibility-badge';
import { cn } from '@/lib/utils';
import { Card } from '@/components/ui/card';

type MedicalRecordCardProps = {
    field: MedicalRecordFieldVisibility;
    value: string | null;
    editable?: boolean;
    error?: string;
    /** Hanya kartu Tindakan: pilihan yang berlaku atau yang sedang dipilih. */
    choices?: TreatmentChoice[];
    /** Hanya kartu Tindakan yang dapat diubah. */
    picker?: TreatmentPicker;
};

/**
 * Satu kartu field catatan medis (domains/06-clinical-records/ui.md §2.1 "form field medis per kartu", design/04-components/01-buttons-forms.md §3, design/04-components/02-cards-alerts-badges.md §1, D-168 butir c): label dari
 * server (domains/06-clinical-records/spec.md §6) + badge "Terlihat pasien" (info, ikon Eye) / "Tersembunyi" (neutral, ikon EyeOff). Catatan internal
 * berlatar `--muted` dengan label "<label> — tidak pernah terlihat pasien", tanpa badge. Dokter: textarea bernama `key`
 * (tanpa placeholder), galat di bawah field. Hanya-baca: teks, kosong "—". Kartu Tindakan (D-1032) berjudul `h3` dengan
 * satu badge, berisi `TreatmentInputs` atau `TreatmentSummary`.
 */
export function MedicalRecordCard({
    field,
    value,
    editable = false,
    error,
    choices = [],
    picker,
}: MedicalRecordCardProps) {
    const internal = field.key === 'internal_note';
    const treatment = field.key === 'treatment';
    const label = internal
        ? `${field.label} — tidak pernah terlihat pasien`
        : field.label;

    return (
        <li>
            <Card
                data-test={`medical-record-${field.key}`}
                className={cn(
                    'gap-2',
                    // Dua isian berlabel: jaraknya dibuat lebih lebar dari jarak label ke isiannya.
                    treatment && editable && 'gap-4',
                    internal && 'border-0 bg-muted',
                )}
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {editable && !treatment ? (
                        <Label htmlFor={field.key} className="leading-5">
                            {label}
                        </Label>
                    ) : (
                        <h3 className="text-sm font-medium">{label}</h3>
                    )}
                    {!internal && (
                        <VisibilityBadge
                            visible={field.is_visible_to_patient}
                            data-test={`visibility-badge-${field.key}`}
                        />
                    )}
                </div>

                <MedicalRecordCardBody
                    field={field}
                    value={value}
                    editable={editable}
                    error={error}
                    choices={choices}
                    picker={picker}
                />
            </Card>
        </li>
    );
}

/** Isi kartu: isian bila dapat diubah, selain itu teks hanya-baca. */
function MedicalRecordCardBody({
    field,
    value,
    editable,
    error,
    choices,
    picker,
}: MedicalRecordCardProps & {
    editable: boolean;
    choices: TreatmentChoice[];
}) {
    if (field.key === 'treatment') {
        if (editable && picker) {
            return (
                <TreatmentInputs
                    choices={choices}
                    picker={picker}
                    note={value}
                    noteError={error}
                />
            );
        }

        return (
            <div
                data-test="medical-record-value-treatment"
                className="text-base text-foreground"
            >
                <TreatmentSummary
                    names={choices.map((choice) => choice.name)}
                    note={
                        value ? (
                            <p className="whitespace-pre-wrap">{value}</p>
                        ) : null
                    }
                />
            </div>
        );
    }

    if (editable) {
        return (
            <>
                <Textarea
                    id={field.key}
                    name={field.key}
                    defaultValue={value ?? ''}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${field.key}-error` : undefined}
                />
                <InputError id={`${field.key}-error`} message={error} />
            </>
        );
    }

    return (
        <p
            data-test={`medical-record-value-${field.key}`}
            className="text-base break-words whitespace-pre-wrap text-foreground"
        >
            {value ?? '—'}
        </p>
    );
}
