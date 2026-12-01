import {
    AlarmClock,
    Check,
    Clock,
    Hourglass,
    Stethoscope,
    UserX,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import type { CalendarAppointmentStatus } from '@/types/assistant-calendar';

/**
 * Warna kotak janji temu per tone (design/04 §14.5 v2, D-318 (2)): latar `-soft` tanpa border, ikon berwarna teks tone, titik
 * status `-solid`. Kelas ditulis utuh agar terdeteksi Tailwind.
 */
type ToneClasses = { card: string; iconColor: string; dot: string };

const TONE_CLASSES: Record<string, ToneClasses> = {
    info: {
        card: 'bg-info-soft',
        iconColor: 'text-info-foreground',
        dot: 'bg-info-solid',
    },
    brand: {
        card: 'bg-primary-soft',
        iconColor: 'text-primary-active',
        dot: 'bg-primary',
    },
    'brand-solid': {
        card: 'bg-primary-soft',
        iconColor: 'text-primary-active',
        dot: 'bg-primary',
    },
    warning: {
        card: 'bg-warning-soft',
        iconColor: 'text-warning-foreground',
        dot: 'bg-warning-solid',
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
};

/** Ikon status (design/04 §14.5). Tidak ada `Ban`: pendaftaran `cancelled` tidak dikirim ke kalender. */
const STATUS_ICON: Record<CalendarAppointmentStatus, LucideIcon> = {
    registered: Clock,
    waiting: Hourglass,
    in_service: Stethoscope,
    late: AlarmClock,
    completed: Check,
    no_show: UserX,
};

/** Warna dari `APPOINTMENT_STATUS_TONE` (satu sumber, tanpa peta warna kedua). */
export function statusStyle(status: CalendarAppointmentStatus): {
    icon: LucideIcon;
    tone: ReturnType<typeof appointmentStatusTone>;
} & ToneClasses {
    const tone = appointmentStatusTone(status);

    return { icon: STATUS_ICON[status], tone, ...TONE_CLASSES[tone] };
}
