import type { PatientAppointmentEvent } from '@/components/appointments/appointment-detail';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { Card } from '@/components/ui/card';

/**
 * Seksi "Riwayat status" `patient/appointments/show` (domains/04-booking/ui.md §2.3, design/04-components/03-tables-lists.md §Daftar baris dan ringkasan, teks D-139 butir 4):
 * satu baris per perubahan status dalam urutan server (terlama di atas), badge `to_status_label`, alasan bila ada,
 * waktu di zona cabang (design/05-ux-writing.md §15.1). Aktor tidak ditampilkan (D-138). Kosong: bingkai dan judul tetap + satu kalimat
 * (design/04-components/05-overlays-feedback.md §8).
 */
export function AppointmentStatusHistory({
    events,
    timezone,
}: {
    events: PatientAppointmentEvent[];
    timezone: string;
}) {
    return (
        <Card
            role="region"
            data-test="appointment-history"
            aria-labelledby="appointment-history-title"
            className="gap-0"
        >
            <h2
                id="appointment-history-title"
                className="text-lg font-semibold"
            >
                Riwayat status
            </h2>

            {events.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Belum ada riwayat status.
                </p>
            ) : (
                <ol className="mt-2 flex flex-col">
                    {events.map((event) => (
                        <li
                            key={event.id}
                            data-test={`appointment-event-${event.id}`}
                            className="grid min-h-16 grid-cols-1 gap-x-3 gap-y-1 border-b border-rule py-3 last:border-b-0 md:grid-cols-[minmax(0,1fr)_auto]"
                        >
                            <div className="min-w-0 space-y-1">
                                <Badge
                                    tone={appointmentStatusTone(
                                        event.to_status,
                                    )}
                                >
                                    {event.to_status_label}
                                </Badge>
                                {event.reason !== null && (
                                    <p
                                        data-test="appointment-event-reason"
                                        className="text-sm break-words text-muted-foreground"
                                    >
                                        {event.reason}
                                    </p>
                                )}
                            </div>
                            <time
                                dateTime={event.occurred_at}
                                className="text-sm whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {formatDateTimeWithZone(
                                    event.occurred_at,
                                    timezone,
                                )}
                            </time>
                        </li>
                    ))}
                </ol>
            )}
        </Card>
    );
}
