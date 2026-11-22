import {
    depthText,
    PERIODONTAL_FLAGS,
} from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import { PeriodontalFlagDot } from '@/components/odontogram/periodontal-flag-dots';
import { FOCUS_RING_WITHIN } from '@/components/odontogram/odontogram-style';
import type { ProbingTab } from '@/components/odontogram/use-probing-entry';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const TABS: { value: ProbingTab; label: string }[] = [
    { value: 'depth', label: 'Kedalaman poket' },
    { value: 'recession', label: 'Resesi' },
];

type Limits = OdontogramDetail['periodontal']['limits'];

/** Nilai angka tab: poket 0..over (over = ">12"), resesi min..max. */
function tabValues(tab: ProbingTab, limits: Limits): number[] {
    if (tab === 'depth') {
        return Array.from(
            { length: limits.probing_depth_over + 1 },
            (_, index) => index,
        );
    }

    return Array.from(
        { length: limits.recession_max - limits.recession_min + 1 },
        (_, index) => limits.recession_min + index,
    );
}

/** Pilihan jenis angka (radio native: kit belum punya radio-group, D-261). */
export function ProbingTabSwitch({
    tab,
    onChange,
}: {
    tab: ProbingTab;
    onChange: (tab: ProbingTab) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label="Jenis angka"
            className="grid grid-cols-2 gap-1"
        >
            {TABS.map(({ value, label }) => (
                <label
                    key={value}
                    className={cn(
                        'flex min-h-11 cursor-pointer items-center justify-center rounded-full text-sm font-semibold transition-colors duration-300 md:min-h-9',
                        FOCUS_RING_WITHIN,
                        tab === value
                            ? 'bg-secondary text-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <input
                        type="radio"
                        name="probing-tab"
                        value={value}
                        checked={tab === value}
                        onChange={() => onChange(value)}
                        className="sr-only"
                    />
                    {label}
                </label>
            ))}
        </div>
    );
}

/** Grid angka: poket 5 kolom, resesi 6 kolom × 3 baris (tinggi panel sama dengan tab poket). */
export function ProbingValueGrid({
    tab,
    limits,
    ariaLabel,
    chosen,
    onPick,
}: {
    tab: ProbingTab;
    limits: Limits;
    ariaLabel: string;
    chosen: number | null;
    onPick: (value: number) => void;
}) {
    return (
        <div
            key={tab}
            role="group"
            aria-label={ariaLabel}
            className={cn(
                'odo-probe-grid grid gap-1.5',
                tab === 'depth' ? 'grid-cols-5' : 'grid-cols-6',
            )}
        >
            {tabValues(tab, limits).map((value) => (
                <Button
                    key={value}
                    type="button"
                    variant={chosen === value ? 'default' : 'outline'}
                    data-test={`probing-value-${value}`}
                    aria-pressed={chosen === value}
                    onClick={() => onPick(value)}
                    className="h-11 rounded-xl px-0 text-base tabular-nums shadow-none active:scale-95 md:h-10 lg:h-9"
                >
                    {tab === 'depth' ? depthText(value, limits) : value}
                </Button>
            ))}
        </div>
    );
}

/** Penanda Perdarahan/Plak/Pus/Karang gigi untuk situs aktif. */
export function ProbingFlagToggles({
    active,
    onToggle,
}: {
    active: PeriodontalMeasurement;
    onToggle: (flag: (typeof PERIODONTAL_FLAGS)[number]['key']) => void;
}) {
    return (
        <>
            {PERIODONTAL_FLAGS.map(({ key, label }) => (
                <Button
                    key={key}
                    type="button"
                    variant={active[key] ? 'default' : 'outline'}
                    data-test={`probing-flag-${key}`}
                    aria-pressed={active[key]}
                    onClick={() => onToggle(key)}
                    className="h-auto min-h-11 gap-1.5 rounded-xl px-1.5 shadow-none md:h-auto md:min-h-10 lg:min-h-9"
                >
                    <PeriodontalFlagDot
                        flag={key}
                        onPrimary={active[key]}
                        className="size-2"
                    />
                    {label}
                </Button>
            ))}
        </>
    );
}
