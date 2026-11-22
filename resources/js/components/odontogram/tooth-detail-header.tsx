import { ChevronLeft } from 'lucide-react';

import type { ToothInfo } from '@/components/odontogram/tooth-anatomy';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Menempel tepat di bawah top bar (4rem di ponsel, 4,75rem di desktop). */
const STICKY_BELOW_TOP_BAR = 'sticky top-16 lg:top-(--odo-detail-sticky-top)';

const KEY_CAP = 'rounded border border-border bg-card px-1.5 py-0.5 font-sans';

/** Bar atas layar detail: tombol "Grafik", nomor dan nama gigi, dan petunjuk papan ketik (desktop). */
export function ToothDetailHeader({
    tooth,
    info,
    onClose,
}: {
    tooth: number;
    info: ToothInfo;
    onClose: () => void;
}) {
    return (
        <div
            className={cn(
                STICKY_BELOW_TOP_BAR,
                'odo-detail-header z-20 flex items-center gap-3 rounded-full border border-glass-border bg-glass-hover py-1.5 pr-3 pl-1.5 shadow-glass backdrop-blur-md',
            )}
        >
            <Button
                type="button"
                variant="outline"
                data-test="tooth-detail-back"
                onClick={onClose}
                className="shrink-0 gap-1 rounded-full border-0 pr-4 pl-3 shadow-soft hover:bg-glass-hover has-[>svg]:pr-4"
            >
                <ChevronLeft aria-hidden />
                Grafik
            </Button>
            <p className="min-w-0 truncate text-sm text-muted-foreground">
                <span className="font-semibold text-foreground tabular-nums">
                    Gigi {tooth}
                </span>
                {` · ${info.name}`}
            </p>
            <p className="ml-auto hidden text-xs text-muted-foreground lg:block">
                <kbd className={KEY_CAP}>Esc</kbd> kembali ·{' '}
                <kbd className={KEY_CAP}>↑</kbd>
                <kbd className={`ml-0.5 ${KEY_CAP}`}>↓</kbd> pindah gigi
            </p>
        </div>
    );
}
