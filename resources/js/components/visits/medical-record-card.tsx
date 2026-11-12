import { Eye, EyeOff } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { MedicalRecordFieldVisibility } from '@/components/visits/staff-visit';
import { cn } from '@/lib/utils';

type MedicalRecordCardProps = {
    field: MedicalRecordFieldVisibility;
    value: string | null;
    editable?: boolean;
    error?: string;
};

/**
 * Satu kartu field catatan medis (design/06 §4 "form field medis per kartu", design/04 §2.1/§3, D-168 butir c): label dari
 * server (glossary §7) + badge "Terlihat pasien" (info, ikon Eye) / "Tersembunyi" (neutral, ikon EyeOff). Catatan internal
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
        <li
            data-test={`medical-record-${field.key}`}
            className={cn(
                'grid gap-2 rounded-2xl p-4 md:p-5',
                internal ? 'bg-muted' : 'border border-border bg-card',
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                {editable ? (
                    <Label htmlFor={field.key} className="leading-5">
                        {label}
                    </Label>
                ) : (
                    <h3 className="text-sm font-medium">{label}</h3>
                )}
                {!internal && <VisibilityBadge field={field} />}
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
        </li>
    );
}

function VisibilityBadge({ field }: { field: MedicalRecordFieldVisibility }) {
    return field.is_visible_to_patient ? (
        <Badge tone="info" data-test={`visibility-badge-${field.key}`}>
            <Eye aria-hidden />
            Terlihat pasien
        </Badge>
    ) : (
        <Badge tone="neutral" data-test={`visibility-badge-${field.key}`}>
            <EyeOff aria-hidden />
            Tersembunyi
        </Badge>
    );
}
