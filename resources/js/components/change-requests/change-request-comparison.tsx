import { comparisonValueText } from '@/components/change-requests/change-request-options';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { OdontogramDiff } from '@/components/odontogram/odontogram-diff';
import { cn } from '@/lib/utils';

/** Satu kolom nilai: label teks + isi; latar token status (domains/06-clinical-records/ui.md §2.5), teks `--foreground` (kontras ≥ 16:1). */
function ValueColumn({
    testId,
    label,
    value,
    tone,
}: {
    testId: string;
    label: 'Sebelum' | 'Sesudah';
    value: string | null | undefined;
    tone: 'danger' | 'success';
}) {
    const text = comparisonValueText(value);

    return (
        <div
            data-test={testId}
            className={cn(
                'grid min-w-0 content-start gap-1 rounded-lg p-3',
                tone === 'danger' ? 'bg-danger-soft' : 'bg-success-soft',
            )}
        >
            <span
                className={cn(
                    'text-xs font-medium',
                    tone === 'danger'
                        ? 'text-danger-foreground'
                        : 'text-success-foreground',
                )}
            >
                {label}
            </span>
            <p
                data-test={`${testId}-value`}
                className={cn(
                    'text-sm break-words whitespace-pre-wrap',
                    text === '—' ? 'text-muted-foreground' : 'text-foreground',
                )}
            >
                {text}
            </p>
        </div>
    );
}

/** Sepasang kolom "Sebelum" dan "Sesudah". */
function ValuePair({
    prefix,
    before,
    after,
}: {
    prefix: string;
    before: string | null | undefined;
    after: string | null | undefined;
}) {
    return (
        <div className="grid grid-cols-2 gap-2">
            <ValueColumn
                testId={`${prefix}-before`}
                label="Sebelum"
                value={before}
                tone="danger"
            />
            <ValueColumn
                testId={`${prefix}-after`}
                label="Sesudah"
                value={after}
                tone="success"
            />
        </div>
    );
}

/** Bagian Tindakan: satu pasang per isian yang diusulkan, masing-masing berlabel (D-1032). */
function TreatmentComparison({
    changeRequest,
}: {
    changeRequest: ChangeRequest;
}) {
    const choices = changeRequest.treatment_choices;

    return (
        <>
            {choices !== null && (
                <div className="grid gap-1">
                    <p className="text-sm text-muted-foreground">
                        Pilihan tindakan
                    </p>
                    <ValuePair
                        prefix="change-request-comparison-treatment_choices"
                        before={choices.before.join('\n')}
                        after={choices.after.join('\n')}
                    />
                </div>
            )}
            {'treatment' in changeRequest.proposed_values && (
                <div className="grid gap-1">
                    <p className="text-sm text-muted-foreground">
                        Catatan tindakan
                    </p>
                    <ValuePair
                        prefix="change-request-comparison-treatment"
                        before={changeRequest.before_values.treatment}
                        after={changeRequest.proposed_values.treatment}
                    />
                </div>
            )}
        </>
    );
}

/** Isi perbandingan satu field menurut jenisnya. */
function FieldComparison({
    changeRequest,
    field,
    prefix,
}: {
    changeRequest: ChangeRequest;
    field: ChangeRequest['fields'][number]['value'];
    prefix: string;
}) {
    if (field === 'odontogram') {
        return (
            <OdontogramDiff
                testId={prefix}
                before={changeRequest.odontogram?.before ?? []}
                after={changeRequest.odontogram?.after ?? []}
            />
        );
    }

    if (field === 'treatment') {
        return <TreatmentComparison changeRequest={changeRequest} />;
    }

    return (
        <ValuePair
            prefix={prefix}
            before={changeRequest.before_values[field]}
            after={changeRequest.proposed_values[field]}
        />
    );
}

/**
 * Perbandingan sebelum/sesudah per field yang diubah (domains/06-clinical-records/ui.md §2.5, D-176, D-177 c): label field dari server, dua kolom
 * berdampingan di semua lebar — "Sebelum" `--danger-soft`, "Sesudah" `--success-soft`; nilai kosong "—" abu. Field
 * `odontogram` memakai `OdontogramDiff` (hanya baris berbeda, D-180 g); field `treatment` memakai `TreatmentComparison`.
 */
export function ChangeRequestComparison({
    changeRequest,
}: {
    changeRequest: ChangeRequest;
}) {
    return (
        <ul data-test="change-request-comparison" className="grid gap-4">
            {changeRequest.fields.map((field) => {
                const prefix = `change-request-comparison-${field.value}`;

                return (
                    <li
                        key={field.value}
                        data-test={prefix}
                        data-field={field.value}
                        className="grid gap-2"
                    >
                        <h4 className="text-sm font-medium">{field.label}</h4>
                        <FieldComparison
                            changeRequest={changeRequest}
                            field={field.value}
                            prefix={prefix}
                        />
                    </li>
                );
            })}
        </ul>
    );
}
