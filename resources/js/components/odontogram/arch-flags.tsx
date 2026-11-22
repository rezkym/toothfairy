import { toothFlags } from '@/components/odontogram/periodontal-data';
import type {
    PeriodontalFlag,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import { toothInfo } from '@/components/odontogram/tooth-anatomy';
import { cn } from '@/lib/utils';

/** Baris titik di bawah grafik, warna dari token status. */
const FLAG_ROWS: {
    flag: PeriodontalFlag;
    label: string;
    color: string;
}[] = [
    { flag: 'plaque', label: 'Plak', color: 'bg-info-solid' },
    { flag: 'bleeding', label: 'Perdarahan', color: 'bg-danger-solid' },
    { flag: 'pus', label: 'Pus', color: 'bg-warning-solid' },
];

/**
 * Tiga baris titik satu gigi: plak, perdarahan, pus × [distal, tengah, mesial] dalam urutan layar (mesial ke garis
 * tengah). Terisi warna bila tercatat, lingkaran abu-abu bila tidak. Dekoratif; arti dibacakan lewat teks tersembunyi.
 */
export function FlagDots({
    tooth,
    measurements,
}: {
    tooth: number;
    measurements: PeriodontalMeasurement[];
}) {
    const mesialLeft = toothInfo(tooth).side === 'left';
    const recorded = FLAG_ROWS.filter(({ flag }) =>
        toothFlags(measurements, tooth, flag).some(Boolean),
    );

    return (
        <span data-test={`perio-dots-${tooth}`} className="odo-flag-dots grid">
            {FLAG_ROWS.map(({ flag, color }) => {
                const values = toothFlags(measurements, tooth, flag);

                return (
                    <span
                        key={flag}
                        aria-hidden="true"
                        className="flex h-3 items-center justify-center gap-(--odo-flag-dot-gap)"
                    >
                        {(mesialLeft ? [...values].reverse() : values).map(
                            (on, index) => (
                                <span
                                    key={index}
                                    className={cn(
                                        'size-1.5 rounded-full transition-colors duration-500',
                                        on
                                            ? color
                                            : 'shadow-[inset_0_0_0_1px_var(--input)]',
                                    )}
                                />
                            ),
                        )}
                    </span>
                );
            })}
            {recorded.length > 0 && (
                <span className="sr-only">
                    {`Gigi ${tooth}: ${recorded.map((row) => row.label.toLowerCase()).join(', ')} tercatat`}
                </span>
            )}
        </span>
    );
}

/** Keterangan baris titik di kiri baris rahang (desktop): label berwarna teks penuh + titik warna, sejajar baris titik. */
export function FlagLegend({ jaw }: { jaw: 'upper' | 'lower' }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'pointer-events-none absolute right-full z-2 mr-3 hidden text-right text-xs leading-3 font-medium text-foreground md:grid',
                jaw === 'upper' ? 'top-0' : 'bottom-0',
            )}
        >
            {FLAG_ROWS.map(({ flag, label, color }) => (
                <span
                    key={flag}
                    className="flex h-3 items-center justify-end gap-1.5"
                >
                    {label}
                    <span className={cn('size-1.5 rounded-full', color)} />
                </span>
            ))}
        </span>
    );
}

/** Keterangan baris titik satu baris di judul baris ponsel: titik warna lalu label. */
export function FlagLegendInline() {
    return (
        <span className="flex items-center gap-2 text-muted-foreground">
            {FLAG_ROWS.map(({ flag, label, color }) => (
                <span key={flag} className="flex items-center gap-1">
                    <span className={cn('size-1.5 rounded-full', color)} />
                    {label}
                </span>
            ))}
        </span>
    );
}
