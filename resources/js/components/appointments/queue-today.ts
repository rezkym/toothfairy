/** Respons `polling.my-appointments.show` (domains/04-booking/backend.md §1.3, D-155): sembilan field datar, tanpa identitas pasien lain. */
export type MyAppointmentStatus = {
    session_id: number;
    queue_version: number;
    capacity: number;
    remaining_capacity: number;
    current_queue_number: number | null;
    server_time: string;
    status: string;
    status_label: string;
    queue_number: number | null;
};

/** Status yang punya nomor antrean aktif (domains/04-booking/spec.md §5); kartu/blok antrean hanya untuk status ini [D-158 butir 1]. */
const QUEUE_TODAY_STATUSES = ['registered', 'waiting', 'in_service', 'late'];

/** Tanggal kalender `Y-m-d` di zona yang diberikan. */
function calendarDate(date: Date, timeZone: string): string {
    return new Intl.DateTimeFormat('en-CA', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        timeZone,
    }).format(date);
}

/**
 * Kartu "Antrean hari ini" / blok antrean detail (domains/05-queue/ui.md §3) tampil bila sesi berlangsung hari ini di zona cabang dan
 * status props bernomor aktif. Hanya penyaring tampilan (jam perangkat); nilai kartu tetap dari endpoint polling [D-158].
 */
export function isQueueToday(
    appointment: { starts_at: string; branch_timezone: string; status: string },
    now: Date = new Date(),
): boolean {
    const zone = appointment.branch_timezone;

    return (
        QUEUE_TODAY_STATUSES.includes(appointment.status) &&
        calendarDate(new Date(appointment.starts_at), zone) ===
            calendarDate(now, zone)
    );
}
