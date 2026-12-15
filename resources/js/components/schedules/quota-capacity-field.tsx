import type { ReactNode } from 'react';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { maxCapacityHelp } from '@/lib/branch-quota';

/**
 * Isian kuota form petugas (domains/03-schedule-sessions/ui.md §2, D-626): angka terkendali (nilai berganti ke kuota awal cabang saat
 * pilihan cabang berubah), `max` = batas maksimal cabang terpilih, dan teks bantu "Maksimal {n} pasien per sesi di cabang ini." Urutan
 * `aria-describedby`: galat, bantuan tambahan pemanggil (`hint`), lalu bantuan batas. Galat server tampil di bawah isian.
 */
export function QuotaCapacityField({
    id,
    label,
    value,
    onChange,
    max,
    hint,
    hintId,
    errors,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** Batas maksimal cabang terpilih; undefined bila cabang belum dipilih. */
    max?: number;
    hint?: ReactNode;
    hintId?: string;
    errors: Errors;
}) {
    const describedBy = [
        errors[id] && `${id}-error`,
        hint !== undefined && hintId,
        max !== undefined && `${id}-max-help`,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={id}
                type="number"
                inputMode="numeric"
                max={max}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="bg-card tabular-nums"
                aria-invalid={errors[id] ? true : undefined}
                aria-describedby={describedBy || undefined}
            />
            <InputError id={`${id}-error`} message={errors[id]} />
            {hint !== undefined && (
                <p
                    id={hintId}
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {hint}
                </p>
            )}
            {max !== undefined && (
                <p
                    id={`${id}-max-help`}
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {maxCapacityHelp(max)}
                </p>
            )}
        </div>
    );
}
