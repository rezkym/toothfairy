import {
    axisStyle,
    hourLabelTopPx,
    nowCoversHourLabel,
    sessionHeightPx,
    slotStyle,
} from '@/components/assistant-calendar/calendar-geometry';
import { zoneAbbreviation } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type { NowTime } from '@/components/assistant-calendar/use-now-time';
import type { CalendarAxis } from '@/types/assistant-calendar';

/** Tinggi baris header kolom; sama di sudut sumbu dan semua kolom agar sejajar. */
export const HEADER_HEIGHT = 'h-16';

type HourAxisProps = {
    axis: CalendarAxis;
    timezone: string;
    /** Jam sekarang bila garis waktu tampil; null = tanpa penanda. */
    now: NowTime | null;
};

/**
 * Label jam disembunyikan (tetap di DOM) bila gelembung jam sekarang menimpa TEKS label, bukan garisnya (R5 temuan 2, D-379;
 * A1 #15, domains/08-assistant-calendar/ui.md §2.5): teks label jam biasa 4–20px di bawah garis, label penutup 4–20px di atas garis akhir.
 */
function nearNow(
    hour: number,
    axis: CalendarAxis,
    now: NowTime | null,
): boolean {
    return (
        now !== null &&
        nowCoversHourLabel(
            hourLabelTopPx(hour, axis),
            sessionHeightPx(now.minute - axis.start_hour * 60),
        )
    );
}

/** "08.00" dari jam penuh. */
function hourLabel(hour: number): string {
    return `${String(hour).padStart(2, '0')}.00`;
}

/**
 * Sumbu jam (domains/08-assistant-calendar/ui.md §2.5): kolom `w-14` yang menempel di kiri bingkai; sudut atas berisi singkatan zona sumbu,
 * lalu label jam penuh tiap `--calendar-hour-height` (skala tetap 80px, D-314). Penanda jam sekarang (titik + bubble) bila `now` ada.
 */
export function HourAxis({ axis, timezone, now }: HourAxisProps) {
    const hours = Array.from(
        { length: axis.end_hour - axis.start_hour },
        (_, index) => axis.start_hour + index,
    );

    return (
        <div
            data-test="calendar-axis"
            className="sticky left-0 z-30 w-14 shrink-0 border-r bg-card"
        >
            <div
                className={`${HEADER_HEIGHT} flex items-end justify-end border-b px-2 pb-2`}
            >
                <span
                    data-test="calendar-axis-zone"
                    className="text-xs text-muted-foreground"
                >
                    {zoneAbbreviation(timezone)}
                </span>
            </div>
            <div className="relative h-(--slot-height)" style={axisStyle(axis)}>
                {hours.map((hour) => (
                    <div
                        key={hour}
                        className="h-(--calendar-hour-height) border-t border-border first:border-t-0"
                    >
                        <span
                            data-test="calendar-hour-label"
                            className={cn(
                                'block px-2 pt-1 text-right text-xs text-muted-foreground tabular-nums',
                                nearNow(hour, axis, now) && 'invisible',
                            )}
                        >
                            {hourLabel(hour)}
                        </span>
                    </div>
                ))}
                {/* Label penutup di akhir sumbu (keputusan orchestrator K #5): di dalam kolom agar tidak menambah gulir. */}
                <span
                    data-test="calendar-hour-label"
                    className={cn(
                        'absolute inset-x-0 bottom-0 block px-2 pb-1 text-right text-xs text-muted-foreground tabular-nums',
                        nearNow(axis.end_hour, axis, now) && 'invisible',
                    )}
                >
                    {hourLabel(axis.end_hour)}
                </span>
                {now !== null && (
                    <div
                        data-test="calendar-now-marker"
                        aria-hidden="true"
                        style={slotStyle(
                            now.minute,
                            now.minute,
                            axis.start_hour,
                        )}
                        className="pointer-events-none absolute inset-x-0 top-(--slot-top) z-10 flex -translate-y-1/2 items-center justify-end gap-1 pr-0"
                    >
                        <span
                            data-test="calendar-now-bubble"
                            className="rounded-full bg-now-line px-2 text-xs font-medium text-primary-foreground tabular-nums"
                        >
                            {now.label}
                        </span>
                        <span className="size-2 shrink-0 rounded-full bg-now-line" />
                    </div>
                )}
            </div>
        </div>
    );
}
