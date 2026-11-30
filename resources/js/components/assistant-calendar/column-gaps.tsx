import { slotStyle } from '@/components/assistant-calendar/calendar-geometry';
import type { ColumnGap } from '@/components/assistant-calendar/calendar-geometry';
import {
    CALENDAR_TEXT,
    leaveChipText,
    leaveLabel,
} from '@/components/assistant-calendar/calendar-text';

/** Cabang dan alasan dari Cuti yang beririsan dengan celah (nama unik, urutan data). */
function leaveSummary(gap: ColumnGap): {
    branches: string;
    reason: string | null;
} {
    const branches = [
        ...new Set(gap.exceptions.map((exception) => exception.branch_name)),
    ].join(', ');
    const reason =
        gap.exceptions.find((exception) => exception.reason)?.reason ?? null;

    return { branches, reason };
}

function GapChip({ children }: { children: React.ReactNode }) {
    return (
        <span className="rounded-full bg-muted px-2 py-0.5 text-center text-xs font-medium text-muted-foreground">
            {children}
        </span>
    );
}

/**
 * Celah di luar blok sesi (design/04 §14.6): pola `bg-unavailable` dengan chip "Tidak tersedia" / "Tidak ada sesi" /
 * "Cuti · {cabang}" + alasan. Bukan kontrol; arti ada pada teks chip dan `aria-label`, pola dekoratif.
 */
export function ColumnGaps({
    gaps,
    axisStartHour,
}: {
    gaps: ColumnGap[];
    axisStartHour: number;
}) {
    return gaps.map((gap) => {
        const { branches, reason } = leaveSummary(gap);
        const isLeave = gap.kind === 'leave';
        const label = isLeave
            ? leaveLabel(branches, reason)
            : gap.kind === 'no-session'
              ? CALENDAR_TEXT.noSession
              : CALENDAR_TEXT.unavailable;

        return (
            <div
                key={`${gap.kind}-${gap.start_minute}`}
                data-test={`calendar-gap-${gap.kind}`}
                role={gap.showChip ? 'group' : undefined}
                aria-label={gap.showChip ? label : undefined}
                aria-hidden={gap.showChip ? undefined : true}
                style={slotStyle(
                    gap.start_minute,
                    gap.end_minute,
                    axisStartHour,
                )}
                className="absolute inset-x-1 top-(--slot-top) flex h-(--slot-height) items-center justify-center overflow-hidden rounded-lg bg-unavailable"
            >
                {gap.showChip && (
                    <div className="flex max-w-full flex-col items-center gap-1 px-2">
                        <GapChip>
                            {isLeave
                                ? leaveChipText(branches)
                                : gap.kind === 'no-session'
                                  ? CALENDAR_TEXT.noSession
                                  : CALENDAR_TEXT.unavailable}
                        </GapChip>
                        {isLeave && reason !== null && (
                            <span className="line-clamp-2 text-center text-xs text-muted-foreground">
                                {reason}
                            </span>
                        )}
                    </div>
                )}
            </div>
        );
    });
}
