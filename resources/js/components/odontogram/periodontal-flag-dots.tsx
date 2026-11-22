import type { PeriodontalFlag } from '@/components/odontogram/periodontal-data';
import { cn } from '@/lib/utils';

/** Warna titik penanda periodontal (token status), sama dengan baris titik grafik. */
const FLAG_DOT_CLASS: Record<PeriodontalFlag, string> = {
    bleeding: 'bg-danger-solid',
    plaque: 'bg-info-solid',
    pus: 'bg-warning-solid',
    tartar: 'border border-foreground/60 bg-card',
};

/** Satu titik penanda (perdarahan, plak, pus, karang gigi); ukuran dari `className`. */
export function PeriodontalFlagDot({
    flag,
    onPrimary = false,
    className,
}: {
    flag: PeriodontalFlag;
    /** Titik di atas latar aksi (`bg-primary`): warna kontras, bukan warna penanda. */
    onPrimary?: boolean;
    className?: string;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'shrink-0 rounded-full',
                onPrimary ? 'bg-primary-foreground' : FLAG_DOT_CLASS[flag],
                className,
            )}
        />
    );
}
