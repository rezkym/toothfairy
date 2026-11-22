import { PeriodontalFlagDot } from '@/components/odontogram/periodontal-flag-dots';
import {
    depthText,
    recessionText,
} from '@/components/odontogram/periodontal-data';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import { activeFlags } from '@/components/odontogram/periodontal-site-rows';
import type { SiteRow } from '@/components/odontogram/periodontal-site-rows';
import { enterDelay } from '@/components/odontogram/odontogram-style';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Jeda masuk kartu situs pertama dan selisih antarkartu (ms). */
const ENTER_BASE_MS = 120;
const ENTER_STEP_MS = 40;

/** Kartu aktif: batas aksi 2px (batas 1px + cincin dalam 1px). */
const ACTIVE_CARD = 'border-primary shadow-[inset_0_0_0_1px_var(--primary)]';

function accessibleName(
    entry: SiteRow,
    limits: OdontogramDetail['periodontal']['limits'],
): string {
    const flags = activeFlags(entry.row);
    const flagText =
        flags.length === 0
            ? ''
            : `, ${flags.map((flag) => flag.label.toLowerCase()).join(', ')}`;

    return `${entry.label}: poket ${depthText(entry.row.probing_depth_mm, limits)}, resesi ${recessionText(entry.row.recession_mm)}${flagText}`;
}

/** Kartu situs: titik penanda, poket | resesi, nama situs; kartu aktif ditandai batas aksi. */
export function ProbingSiteCard({
    entry,
    index,
    active,
    disabled,
    limits,
    onSelect,
}: {
    entry: SiteRow;
    index: number;
    active: boolean;
    disabled: boolean;
    limits: OdontogramDetail['periodontal']['limits'];
    onSelect: () => void;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            data-test={`probing-site-${entry.site}`}
            aria-pressed={active}
            aria-label={accessibleName(entry, limits)}
            disabled={disabled}
            onClick={onSelect}
            style={enterDelay(ENTER_BASE_MS + index * ENTER_STEP_MS)}
            className={cn(
                'odo-enter odo-probe-card grid h-auto min-h-14 gap-0 overflow-hidden rounded-2xl p-0 text-center whitespace-normal shadow-none hover:bg-card disabled:cursor-default disabled:opacity-100 md:h-auto',
                active ? ACTIVE_CARD : 'border-input',
            )}
        >
            <span className="relative flex items-center justify-center gap-3 px-2 pt-1.5 pb-0.5 tabular-nums">
                <span
                    aria-hidden="true"
                    className="absolute top-2.5 left-2 grid gap-0.5"
                >
                    {activeFlags(entry.row).map(({ key }) => (
                        <PeriodontalFlagDot
                            key={key}
                            flag={key}
                            className="size-1.5"
                        />
                    ))}
                </span>
                <span className="text-base font-semibold text-foreground">
                    {depthText(entry.row.probing_depth_mm, limits)}
                </span>
                <span aria-hidden="true" className="h-4 w-px bg-border" />
                <span className="text-base text-muted-foreground">
                    {recessionText(entry.row.recession_mm)}
                </span>
            </span>
            <span
                className={cn(
                    'border-t border-border/70 px-1 py-1 text-xs',
                    active
                        ? 'font-semibold text-primary'
                        : 'text-muted-foreground',
                )}
            >
                {entry.label}
            </span>
        </Button>
    );
}
