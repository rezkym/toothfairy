import type { PatientVisitField } from '@/components/visits-history/patient-visit';

/**
 * Kartu per field catatan medis yang terlihat pasien (design/06 §3 `patient/visits/show`, MED-07, D-181, D-192 d): urutan
 * dan label dari server (glossary §7), isi utuh (baris baru dipertahankan), kosong "—". Field tersembunyi tidak dikirim server
 * dan tidak disebut sama sekali; tanpa field terlihat komponen tidak merender apa pun.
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
                <section
                    key={field.key}
                    data-test={`patient-visit-field-${field.key}`}
                    aria-labelledby={`patient-visit-field-${field.key}-title`}
                    className="rounded-2xl border border-border bg-card p-4 md:p-5"
                >
                    <h2
                        id={`patient-visit-field-${field.key}-title`}
                        className="text-base font-semibold"
                    >
                        {field.label}
                    </h2>
                    <p className="mt-2 max-w-prose text-base break-words whitespace-pre-line text-foreground">
                        {field.value ?? '—'}
                    </p>
                </section>
            ))}
        </div>
    );
}
