import { TreatmentSummary } from '@/components/treatment-summary';
import type { PatientVisitField } from '@/components/visits-history/patient-visit';
import { Card } from '@/components/ui/card';

/**
 * Kartu per field catatan medis yang terlihat pasien (domains/06-clinical-records/ui.md §2.7 `patient/visits/show`, MED-07, D-181, D-192 d): urutan
 * dan label dari server (domains/06-clinical-records/spec.md §6), isi utuh (baris baru dipertahankan), kosong "—". Field tersembunyi tidak dikirim server
 * dan tidak disebut sama sekali; tanpa field terlihat komponen tidak merender apa pun. Butir Tindakan memuat nama
 * pilihan lalu catatannya (`TreatmentSummary`, D-1032).
 */
export function PatientVisitFields({
    fields,
}: {
    fields: PatientVisitField[];
}) {
    if (fields.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-4">
            {fields.map((field) => (
                <Card
                    role="region"
                    key={field.key}
                    data-test={`patient-visit-field-${field.key}`}
                    aria-labelledby={`patient-visit-field-${field.key}-title`}
                >
                    <h2
                        id={`patient-visit-field-${field.key}-title`}
                        className="text-base font-semibold"
                    >
                        {field.label}
                    </h2>
                    {field.treatment_choices === undefined ? (
                        <p className="max-w-prose text-base break-words whitespace-pre-line text-foreground">
                            {field.value ?? '—'}
                        </p>
                    ) : (
                        <div className="max-w-prose text-base text-foreground">
                            <TreatmentSummary
                                names={field.treatment_choices}
                                note={
                                    field.value ? (
                                        <p className="whitespace-pre-line">
                                            {field.value}
                                        </p>
                                    ) : null
                                }
                            />
                        </div>
                    )}
                </Card>
            ))}
        </div>
    );
}
