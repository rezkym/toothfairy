import { HEADER_HEIGHT } from '@/components/assistant-calendar/hour-axis';
import {
    dayHeaderPatients,
    weekHeaderPatients,
} from '@/components/assistant-calendar/calendar-text';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { formatDayOfMonth, formatWeekdayShort } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import type { CalendarColumn, CalendarView } from '@/types/assistant-calendar';

/**
 * Lima gradien avatar dokter (design/02-design-tokens.md §8, D-312 U4 (b)), dipilih deterministik `doctor_id % 5`. Kelas ditulis utuh agar
 * terdeteksi Tailwind; semua dari token yang ada, inisial `--foreground` di atasnya (kontras ≥14:1).
 */
const AVATAR_GRADIENTS = [
    'from-primary-soft to-brand-pink-soft',
    'from-info-soft to-success-soft',
    'from-success-soft to-warning-soft',
    'from-warning-soft to-brand-pink-soft',
    'from-info-soft to-brand-pink-soft',
] as const;

export function avatarGradient(doctorId: number): string {
    return AVATAR_GRADIENTS[doctorId % AVATAR_GRADIENTS.length];
}

type ColumnHeaderProps = {
    column: CalendarColumn;
    view: CalendarView;
    /** `calendar.today`; kolom hari ini di Week ditandai. */
    today: string;
};

/**
 * Header kolom (domains/08-assistant-calendar/ui.md §2.4): Day = avatar gradien + nama dokter + "Pasien hari ini: N"; Week = hari + tanggal + "N
 * pasien", hari ini berisian `--brand-pink-soft` bertuliskan `--foreground` (bukan teks pink).
 */
export function ColumnHeader({ column, view, today }: ColumnHeaderProps) {
    const getInitials = useInitials();
    const isWeek = view === 'week';
    const isToday = isWeek && column.date === today;

    return (
        <div
            data-test={`calendar-column-header-${column.key}`}
            className={cn(
                HEADER_HEIGHT,
                // Ponsel `px-4`: teks 16px dari tepi layar (inspector edge-text, D-361).
                'flex items-center gap-2 border-b px-4 md:px-3',
                isToday && 'bg-brand-pink-soft text-foreground',
            )}
        >
            {isWeek ? (
                <div className="min-w-0">
                    <p className="truncate text-sm font-semibold">
                        {`${formatWeekdayShort(column.date)} ${formatDayOfMonth(column.date)}`}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {weekHeaderPatients(column.patient_count)}
                    </p>
                </div>
            ) : (
                <>
                    <Avatar className="size-10 shrink-0">
                        <AvatarFallback
                            data-test="doctor-avatar-fallback"
                            className={cn(
                                'bg-linear-to-br text-sm font-bold text-foreground',
                                avatarGradient(column.doctor.id),
                            )}
                        >
                            {getInitials(column.doctor.display_name)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0">
                        <p
                            title={column.doctor.display_name}
                            className="truncate text-sm font-semibold"
                        >
                            {column.doctor.display_name}
                        </p>
                        <p className="text-xs text-muted-foreground tabular-nums">
                            {dayHeaderPatients(column.patient_count)}
                        </p>
                    </div>
                </>
            )}
        </div>
    );
}
