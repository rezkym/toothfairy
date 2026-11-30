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

/** Warna kartu pasien per tone (design/04 §14.5): latar `-soft`, kotak ikon `-solid`; kelas ditulis utuh agar terdeteksi Tailwind. */
type ToneClasses = { card: string; box: string };

const TONE_CLASSES: Record<string, ToneClasses> = {
    info: {
        card: 'border-info-border bg-info-soft',
        box: 'bg-info-solid',
    },
    brand: { card: 'border-border bg-primary-soft', box: 'bg-primary' },
    'brand-solid': { card: 'border-border bg-primary-soft', box: 'bg-primary' },
    warning: {
        card: 'border-warning-border bg-warning-soft',
        box: 'bg-warning-solid',
    },
    success: {
        card: 'border-success-border bg-success-soft',
        box: 'bg-success-solid',
    },
    danger: {
        card: 'border-danger-border bg-danger-soft',
        box: 'bg-danger-solid',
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
