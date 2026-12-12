import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { MedicalRecordFieldVisibility } from '@/components/visits/staff-visit';
import { VisibilityBadge } from '@/components/visits/visibility-badge';
import { cn } from '@/lib/utils';
import { Card } from '@/components/ui/card';

type MedicalRecordCardProps = {
    field: MedicalRecordFieldVisibility;
    value: string | null;
    editable?: boolean;
    error?: string;
};

/**
 * Satu kartu field catatan medis (domains/06-clinical-records/ui.md §2.1 "form field medis per kartu", design/04-components/01-buttons-forms.md §3, design/04-components/02-cards-alerts-badges.md §1, D-168 butir c): label dari
 * server (domains/06-clinical-records/spec.md §6) + badge "Terlihat pasien" (info, ikon Eye) / "Tersembunyi" (neutral, ikon EyeOff). Catatan internal
 * berlatar `--muted` dengan label "<label> — tidak pernah terlihat pasien", tanpa badge. Dokter: textarea bernama `key`
 * (tanpa placeholder), galat di bawah field. Hanya-baca: teks, kosong "—".
 */
export function MedicalRecordCard({
    field,
    value,
    editable = false,
    error,
}: MedicalRecordCardProps) {
    const internal = field.key === 'internal_note';
    const label = internal
        ? `${field.label} — tidak pernah terlihat pasien`
        : field.label;

    return (
        <li>
            <Card
                data-test={`medical-record-${field.key}`}
                className={cn('gap-2', internal && 'border-0 bg-muted')}
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {editable ? (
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

                {editable ? (
                    <>
                        <Textarea
                            id={field.key}
                            name={field.key}
                            defaultValue={value ?? ''}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={
                                error ? `${field.key}-error` : undefined
                            }
                        />
                        <InputError id={`${field.key}-error`} message={error} />
                    </>
                ) : (
                    <p
                        data-test={`medical-record-value-${field.key}`}
                        className="text-base break-words whitespace-pre-wrap text-foreground"
                    >
                        {value ?? '—'}
                    </p>
                )}
            </Card>
        </li>
    );
}
