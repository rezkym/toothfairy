import { Link } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import {
    filledText,
    formatSessionTime,
    SESSION_STATE_TONE,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as schedules } from '@/routes/staff/schedules';
import { Card } from '@/components/ui/card';

/** Butir `todaySessions[]` props `staff/dashboard` (domains/04-booking/backend.md §5, D-161); waktu ISO-8601 UTC, tampil di zona cabang. */
export type DashboardSession = {
    id: number;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    state: string;
    state_label: string;
    is_running: boolean;
    capacity: number;
    filled_capacity: number;
    remaining_capacity: number;
    current_queue_number: number | null;
    queue_url: string | null;
};

type Props = {
    sessions: DashboardSession[];
    /** Izin `schedules.manage`: tanpa izin link "Lihat jadwal" tidak dirender agar tidak menuju 403 (D-162 Q6). */
    canManageSchedules: boolean;
};

/**
 * Seksi "Sesi hari ini" `staff/dashboard` (domains/04-booking/ui.md §2.7 butir (3), D-161, D-162): daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan urut
 * server — kotak ikon netral, "dokter · cabang", rentang jam + zona cabang · terisi/kapasitas · nomor dilayani ("—" bila
 * null) · "Sedang berjalan" (teks, satu badge per baris), badge `state_label` dan tombol outline "Buka antrean" ke
 * `queue_url` server. Kosong: bingkai + judul tetap, "Tidak ada sesi hari ini." + link "Lihat jadwal" (design/04-components/05-overlays-feedback.md §8).
 */
export function TodaySessionList({ sessions, canManageSchedules }: Props) {
    return (
        <Card
            role="region"
            data-test="dashboard-sessions"
            aria-labelledby="dashboard-sessions-title"
            className="gap-0"
        >
            <h2
                id="dashboard-sessions-title"
                className="text-base font-semibold"
            >
                Sesi hari ini
            </h2>

            {sessions.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Tidak ada sesi hari ini.{' '}
                    {canManageSchedules && (
                        <Button
                            asChild
                            variant="link"
                            className="h-auto p-0 text-base"
                        >
                            <Link
                                href={schedules()}
                                data-test="dashboard-schedules-link"
                            >
                                Lihat jadwal
                            </Link>
                        </Button>
                    )}
                </p>
            ) : (
                <ul className="mt-2 flex flex-col">
                    {sessions.map((session) => (
                        <SessionRow key={session.id} session={session} />
                    ))}
                </ul>
            )}
        </Card>
    );
}

function SessionRow({ session }: { session: DashboardSession }) {
    const title = `${session.doctor_name} · ${session.branch_name}`;
    const time = formatSessionTime(session);

    return (
        <li
            data-test={`dashboard-session-${session.id}`}
            className="group/row flex items-start gap-3"
        >
            <div className="mt-3 flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                <CalendarClock aria-hidden className="size-5" />
            </div>

            <div className="flex min-h-16 min-w-0 flex-1 flex-col gap-3 border-b border-rule py-3 group-last/row:border-b-0 md:flex-row md:items-center md:justify-between">
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <p className="min-w-0 text-base font-semibold break-words">
                            {title}
                        </p>
                        <Badge
                            tone={
                                SESSION_STATE_TONE[session.state] ?? 'neutral'
                            }
                        >
                            {session.state_label}
                        </Badge>
                    </div>
                    <p className="text-sm break-words text-muted-foreground tabular-nums">
                        <span className="whitespace-nowrap">{time}</span> ·{' '}
                        <span className="whitespace-nowrap">
                            Terisi {filledText(session)}
                        </span>{' '}
                        ·{' '}
                        <span className="whitespace-nowrap">
                            Dilayani {session.current_queue_number ?? '—'}
                        </span>
                        {session.is_running && (
                            <>
                                {' '}
                                ·{' '}
                                <span className="whitespace-nowrap">
                                    Sedang berjalan
                                </span>
                            </>
                        )}
                    </p>
                </div>

                {session.queue_url !== null && (
                    <Button
                        asChild
                        variant="outline"
                        className="h-11 w-full shrink-0 md:h-10 md:w-auto"
                    >
                        <Link
                            href={session.queue_url}
                            aria-label={`Buka antrean ${title} ${time}`}
                        >
                            Buka antrean
                        </Link>
                    </Button>
                )}
            </div>
        </li>
    );
}
