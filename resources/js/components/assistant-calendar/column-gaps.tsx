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

/** Teks kecil celah: "Cuti · {cabang}", "Tidak ada sesi", atau "Tidak tersedia". */
function gapText(gap: ColumnGap, branches: string): string {
    if (gap.kind === 'leave') {
        return leaveChipText(branches);
    }

    return gap.kind === 'no-session'
        ? CALENDAR_TEXT.noSession
        : CALENDAR_TEXT.unavailable;
}

/**
 * Celah di luar sesi (domains/08-assistant-calendar/ui.md §2.7, D-370): blok `bg-unavailable` selebar kolom tanpa radius, label teks kecil 12/500
 * `--muted-foreground` di tengah atas tanpa chip berlatar, alasan Cuti di bawahnya. Bukan kontrol; arti ada pada teks dan
 * `aria-label`, pola dekoratif.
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
            : gapText(gap, branches);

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
                className="absolute inset-x-0 top-(--slot-top) flex h-(--slot-height) justify-center overflow-hidden bg-unavailable"
            >
                {gap.showChip && (
                    <div className="flex max-w-full flex-col items-center gap-1 px-2 pt-2">
                        <span
                            data-test="calendar-gap-label"
                            className="text-center text-xs font-medium text-muted-foreground"
                        >
                            {gapText(gap, branches)}
                        </span>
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
