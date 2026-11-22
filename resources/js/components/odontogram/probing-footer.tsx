import { ChevronLeft, ChevronRight } from 'lucide-react';

import { PANEL_BORDER } from '@/components/odontogram/odontogram-style';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Footer navigasi: gigi sebelumnya (sekunder, kiri) dan berikutnya/selesai (utama, kanan). Urutan klinis, gigi hilang dilewati. */
export function ProbingFooter({
    previousTooth,
    nextTooth,
    onPrevious,
    onNext,
}: {
    /** Nomor gigi tujuan; null = tidak ada. */
    previousTooth: number | null;
    nextTooth: number | null;
    onPrevious: () => void;
    onNext: () => void;
}) {
    return (
        <div
            className={cn(
                PANEL_BORDER,
                'flex items-center gap-2 border-x-0 border-b-0 bg-card px-4 py-3 lg:bg-secondary',
            )}
        >
            <Button
                type="button"
                variant="outline"
                data-test="probing-previous"
                aria-label={
                    previousTooth === null
                        ? 'Gigi sebelumnya'
                        : `Gigi sebelumnya: ${previousTooth}`
                }
                disabled={previousTooth === null}
                onClick={onPrevious}
                className="rounded-full px-3 tabular-nums shadow-none"
            >
                <ChevronLeft aria-hidden />
                {previousTooth === null
                    ? 'Sebelumnya'
                    : `Gigi ${previousTooth}`}
            </Button>
            <Button
                type="button"
                data-test="probing-next"
                aria-label={
                    nextTooth === null
                        ? 'Gigi berikutnya'
                        : `Gigi berikutnya: ${nextTooth}`
                }
                disabled={nextTooth === null}
                onClick={onNext}
                className="ml-auto rounded-full px-4 font-semibold tabular-nums has-[>svg]:px-4"
            >
                {nextTooth === null ? 'Selesai' : `Gigi ${nextTooth}`}
                <ChevronRight aria-hidden />
            </Button>
        </div>
    );
}
