import { odontogramDiff } from '@/components/odontogram/odontogram-options';
import type { OdontogramDiffEntry } from '@/components/odontogram/odontogram-options';
import { cn } from '@/lib/utils';

function DiffColumn({
    testId,
    label,
    entries,
    tone,
}: {
    testId: string;
    label: 'Sebelum' | 'Sesudah';
    entries: OdontogramDiffEntry[];
    tone: 'danger' | 'success';
}) {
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
            {entries.length === 0 ? (
                <p className="text-sm text-muted-foreground">—</p>
            ) : (
                <ul className="grid gap-1.5">
                    {entries.map((entry) => (
                        <li
                            key={`${entry.tooth_number}-${entry.surface ?? 'whole'}`}
                            className="text-sm break-words text-foreground"
                        >
                            <p>
                                {`Gigi ${entry.tooth_number} · ${entry.surface_label} · ${entry.condition_label}`}
                            </p>
                            {entry.note !== null && <p>{entry.note}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Perbandingan odontogram di sheet permintaan perubahan (design/06 §4, D-178, D-180 g): hanya baris yang berbeda —
 * "Sebelum" `--danger-soft`, "Sesudah" `--success-soft`, dua kolom berdampingan (D-177 c); kosong "—"; jumlah baris yang
 * tidak berubah sebagai keterangan.
 */
export function OdontogramDiff({
    testId,
    before,
    after,
}: {
    testId: string;
    before: OdontogramDiffEntry[];
    after: OdontogramDiffEntry[];
}) {
    const diff = odontogramDiff(before, after);

    return (
        <div className="grid gap-2">
            <div className="grid grid-cols-2 gap-2">
                <DiffColumn
                    testId={`${testId}-before`}
                    label="Sebelum"
                    entries={diff.before}
                    tone="danger"
                />
                <DiffColumn
                    testId={`${testId}-after`}
                    label="Sesudah"
                    entries={diff.after}
                    tone="success"
                />
            </div>
            {diff.unchanged > 0 && (
                <p
                    data-test={`${testId}-unchanged`}
                    className="text-sm text-muted-foreground"
                >
                    {`${diff.unchanged} entri lain tidak berubah.`}
                </p>
            )}
        </div>
    );
}
