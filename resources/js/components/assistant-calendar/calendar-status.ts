import {
    AlarmClock,
    Check,
    Clock,
    Hourglass,
    Stethoscope,
    UserX,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { CalendarAppointmentStatus } from '@/types/assistant-calendar';

/**
 * Warna kotak janji temu (domains/08-assistant-calendar/ui-calendar-grid.md §3.4, D-360, D-363): latar `-soft` tanpa border, ikon dan teks status berwarna
 * `-foreground` senada, titik status `-solid`. Kelas ditulis utuh agar terdeteksi Tailwind.
 */
type ToneClasses = { card: string; iconColor: string; dot: string };

type CalendarTone =
    | 'info'
    | 'warning'
    | 'brand'
    | 'success'
    | 'danger'
    | 'neutral';

const TONE_CLASSES: Record<CalendarTone, ToneClasses> = {
    info: {
        card: 'bg-info-soft',
        iconColor: 'text-info-foreground',
        dot: 'bg-info-solid',
    },
    warning: {
        card: 'bg-warning-soft',
        iconColor: 'text-warning-foreground',
        dot: 'bg-warning-solid',
    },
    brand: {
        card: 'bg-primary-soft',
        iconColor: 'text-primary-active',
        dot: 'bg-primary',
    },
    success: {
        card: 'bg-success-soft',
        iconColor: 'text-success-foreground',
        dot: 'bg-success-solid',
    },
    danger: {
        card: 'bg-danger-soft',
        iconColor: 'text-danger-foreground',
        dot: 'bg-danger-solid',
    },
    neutral: {
        card: 'bg-muted',
        iconColor: 'text-neutral-foreground',
        dot: 'bg-muted-foreground',
    },
};

/**
 * Peta warna KHUSUS KALENDER (D-363, keputusan user D-360 "biru Terdaftar, hijau Selesai, kuning Menunggu"): menimpa tone
 * bersama `APPOINTMENT_STATUS_TONE` untuk `waiting`, `late`, dan `no_show` agar oranye `--primary` hanya menandai satu status
 * (Sedang Diperiksa). Badge di halaman lain tetap memakai peta bersama (design/04-components/02-cards-alerts-badges.md §8.1). Arti tetap dari ikon + teks status.
 */
const CALENDAR_STATUS_TONE: Record<CalendarAppointmentStatus, CalendarTone> = {
    registered: 'info',
    waiting: 'warning',
    in_service: 'brand',
    late: 'danger',
    completed: 'success',
    no_show: 'neutral',
};

/** Ikon status (domains/08-assistant-calendar/ui-calendar-grid.md §3.4). Tidak ada `Ban`: pendaftaran `cancelled` tidak dikirim ke kalender. */
const STATUS_ICON: Record<CalendarAppointmentStatus, LucideIcon> = {
    registered: Clock,
    waiting: Hourglass,
    in_service: Stethoscope,
    late: AlarmClock,
    completed: Check,
    no_show: UserX,
};

export function statusStyle(status: CalendarAppointmentStatus): {
    icon: LucideIcon;
    tone: CalendarTone;
} & ToneClasses {
    const tone = CALENDAR_STATUS_TONE[status];

    return { icon: STATUS_ICON[status], tone, ...TONE_CLASSES[tone] };
}
