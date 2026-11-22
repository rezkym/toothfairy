import type { ArchJaw } from '@/components/odontogram/odontogram-arch';
import { cn } from '@/lib/utils';

const JAWS: { value: ArchJaw; label: string; short: string }[] = [
    { value: 'upper', label: 'Rahang atas', short: 'Atas' },
    { value: 'both', label: 'Kedua rahang', short: 'Keduanya' },
    { value: 'lower', label: 'Rahang bawah', short: 'Bawah' },
];

export type JawSwitchProps = {
    jaw: ArchJaw;
    onChange: (jaw: ArchJaw) => void;
    className?: string;
};

/** Radio native mempertahankan navigasi panah dan fokus keyboard. */
export function JawSwitch({ jaw, onChange, className }: JawSwitchProps) {
    return (
        <div
            role="radiogroup"
            aria-label="Rahang yang ditampilkan"
            data-test="odontogram-jaw-switch"
            className={cn('flex shrink-0 items-center gap-1', className)}
        >
            <span
                aria-hidden="true"
                className="pr-1 text-(length:--odo-text-label) font-semibold"
            >
                Rahang
            </span>
            {JAWS.map(({ value, label, short }) => (
                <label
                    key={value}
                    title={label}
                    data-test={`odontogram-jaw-${value}`}
                    className={cn(
                        'relative flex h-11 cursor-pointer items-center rounded-full px-3 text-(length:--odo-text-label) transition-colors duration-300 md:h-10',
                        'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-focus-visible:outline-solid',
                        jaw === value
                            ? 'font-semibold text-foreground after:absolute after:inset-x-3 after:bottom-1.5 after:h-0.5 after:rounded-full after:bg-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <input
                        type="radio"
                        name="odontogram-jaw"
                        value={value}
                        checked={jaw === value}
                        onChange={() => onChange(value)}
                        className="sr-only"
                    />
                    <span className="sr-only">{label}</span>
                    <span aria-hidden="true">{short}</span>
                </label>
            ))}
        </div>
    );
}
