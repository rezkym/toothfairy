import { asSurface } from '@/components/odontogram/odontogram-marks';
import { odontogramDiff } from '@/components/odontogram/odontogram-options';
import type { OdontogramDiffEntry } from '@/components/odontogram/odontogram-options';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import { ToothArt } from '@/components/odontogram/tooth-art';
import { cn } from '@/lib/utils';

type Tone = 'danger' | 'success';

/** Warna permukaan yang berubah pada gigi kecil: merah untuk "Sebelum", hijau untuk "Sesudah" (token status). */
const TONE_COLOR: Record<Tone, string> = {
    danger: 'var(--danger-solid)',
    success: 'var(--success-solid)',
};

/** Satu baris perbedaan: gigi kecil tampak oklusal dengan permukaan berwarna + teks "Gigi n · permukaan · kondisi". */
function DiffRow({ entry, tone }: { entry: OdontogramDiffEntry; tone: Tone }) {
    return (
        <li className="flex items-start gap-2 text-sm break-words text-foreground">
            <ToothArt
                number={entry.tooth_number}
                view="occlusal"
                flipY={toothInfo(entry.tooth_number).jaw === 'lower'}
                marks={[
                    {
                        key: 'diff',
                        surface: asSurface(entry.surface),
                        color: TONE_COLOR[tone],
                        tone: 'recorded',
                    },
                ]}
                className="mt-0.5 w-8 shrink-0"
            />
            <div className="min-w-0">
                <p>
                    {`Gigi ${entry.tooth_number} · ${entry.surface_label} · ${entry.condition_label}`}
                </p>
                {entry.note !== null && <p>{entry.note}</p>}
            </div>
        </li>
    );
}

function DiffColumn({
    testId,
    label,
    entries,
    tone,
}: {
    testId: string;
    label: 'Sebelum' | 'Sesudah';
    entries: OdontogramDiffEntry[];
    tone: Tone;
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
                        <DiffRow
                            key={`${entry.tooth_number}-${entry.surface ?? 'whole'}`}
                            entry={entry}
                            tone={tone}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Perbandingan odontogram di sheet permintaan perubahan (domains/07-odontogram/ui.md §3.7, D-178, D-180 g): hanya baris yang berbeda —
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
