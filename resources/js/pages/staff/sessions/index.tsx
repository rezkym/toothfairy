import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import {
    SessionFilters,
    visitFilters,
} from '@/components/sessions/session-filters';
import {
    filledText,
    formatSessionDate,
    formatSessionTime,
    isAffected,
    SESSION_STATE_TONE,
    sessionsCountText,
} from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
    SessionFilters as Filters,
    SessionStateOption,
} from '@/components/sessions/session-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/sessions';

/** Props `staff/sessions/index` (03-system-design §2.2, D-100). */
type Props = {
    sessions: Session[];
    doctors: SessionDoctor[];
    filters: Filters;
    sessionSettings: { default_session_capacity: number };
    sessionStates: SessionStateOption[];
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';

/**
 * `staff/sessions/index` (design/06 §4, SCHED-06/08/09, teks & pola D-102): filter tanggal/dokter/cabang yang
 * langsung diterapkan, total, tabel tanggal/jam/dokter/cabang/terisi/status (ponsel: daftar dua baris, design/03 §6),
 * tombol utama "Buat sesi manual" dan "Ubah" per baris yang membuka sheet. Badge warning "Terdampak" di sel Status bila
 * daftar terdampak tidak kosong; daftarnya tampil di sheet Ubah sesi (SCHED-12, D-103, D-104).
 */
export default function Sessions({
    sessions,
    doctors,
    filters,
    sessionSettings,
    sessionStates,
}: Props) {
    const { errors } = usePage().props;
    const [sheet, setSheet] = useState<{ open: boolean; id: number | null }>({
        open: false,
        id: null,
    });
    // Disimpan sebagai ID: nilai diambil dari props terbaru agar tetap benar setelah props disegarkan.
    const editedSession =
        sessions.find((session) => session.id === sheet.id) ?? null;
    const hasPractice = doctors.length > 0;
    const doctorName = (id: number) =>
        doctors.find((doctor) => doctor.id === id)?.display_name ?? '—';
    const branchName = (doctorId: number, branchId: number) =>
        doctors
            .find((doctor) => doctor.id === doctorId)
            ?.branches.find((branch) => branch.id === branchId)?.name ?? '—';

    return (
        <>
            <Head title="Sesi" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Sesi
                    </h1>
                    <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                        <Button
                            type="button"
                            data-test="add-session-button"
                            disabled={!hasPractice}
                            className="h-11 w-full md:h-10 md:w-auto"
                            onClick={() => setSheet({ open: true, id: null })}
                        >
                            <Plus aria-hidden />
                            Buat sesi manual
                        </Button>
                        {!hasPractice && (
                            <p
                                data-test="no-practice-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Belum ada praktik aktif yang dapat Anda atur.
                            </p>
                        )}
                    </div>
                </header>

                <SessionFilters
                    filters={filters}
                    doctors={doctors}
                    errors={errors}
                />

                <section className="space-y-3">
                    <p
                        data-test="session-count"
                        className="text-sm text-muted-foreground tabular-nums"
                    >
                        {sessionsCountText(sessions.length)}
                    </p>
                    <table
                        data-test="session-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className={HEAD}>Tanggal</th>
                                <th className={HEAD}>Jam</th>
                                <th className={HEAD}>Dokter</th>
                                <th className={HEAD}>Cabang</th>
                                <th className={cn(HEAD, 'text-right')}>
                                    Terisi
                                </th>
                                <th className={HEAD}>Status</th>
                                <th className={HEAD}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {sessions.map((session) => {
                                const date = formatSessionDate(
                                    session.starts_at,
                                    session.branch_timezone,
                                );
                                const time = formatSessionTime(session);

                                return (
                                    <tr
                                        key={session.id}
                                        data-test={`session-${session.id}`}
                                        className={ROW}
                                    >
                                        <td
                                            className={`col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium md:whitespace-nowrap ${CELL}`}
                                        >
                                            {date}
                                        </td>
                                        <td
                                            className={`col-start-1 row-start-2 text-sm tabular-nums md:whitespace-nowrap ${CELL}`}
                                        >
                                            {time}
                                        </td>
                                        <td
                                            className={`col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
                                        >
                                            {doctorName(session.doctor_id)}
                                        </td>
                                        <td
                                            className={`col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
                                        >
                                            {branchName(
                                                session.doctor_id,
                                                session.branch_id,
                                            )}
                                        </td>
                                        <td
                                            data-test={`session-${session.id}-filled`}
                                            className={`col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium ${CELL}`}
                                        >
                                            <span className="text-muted-foreground md:hidden">
                                                Terisi:{' '}
                                            </span>
                                            {filledText(session)}
                                        </td>
                                        <td
                                            className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                        >
                                            <div className="flex flex-wrap justify-end gap-1 md:justify-start">
                                                <Badge
                                                    tone={
                                                        SESSION_STATE_TONE[
                                                            session.state
                                                        ] ?? 'neutral'
                                                    }
                                                >
                                                    {session.state_label}
                                                </Badge>
                                                {isAffected(session) && (
                                                    <Badge
                                                        tone="warning"
                                                        data-test={`session-${session.id}-affected`}
                                                    >
                                                        Terdampak
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td
                                            className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
                                        >
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Ubah sesi ${date} ${time}`}
                                                data-test={`edit-session-${session.id}`}
                                                className="h-11 md:h-8"
                                                onClick={() =>
                                                    setSheet({
                                                        open: true,
                                                        id: session.id,
                                                    })
                                                }
                                            >
                                                Ubah
                                            </Button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    {sessions.length === 0 && (
                        <p
                            data-test="session-empty"
                            className="text-sm text-muted-foreground"
                        >
                            Belum ada sesi pada tanggal ini.
                        </p>
                    )}
                </section>
            </div>

            <SessionSheet
                session={editedSession}
                doctors={doctors}
                states={sessionStates}
                defaultDate={filters.date}
                defaultCapacity={sessionSettings.default_session_capacity}
                open={sheet.open}
                onOpenChange={(open) =>
                    setSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTrigger(
                        event,
                        sheet.id === null
                            ? 'add-session-button'
                            : `edit-session-${sheet.id}`,
                    )
                }
                // Server mengalihkan ke `staff.sessions.index` tanpa query (D-100): kembali ke filter aktif (D-102 butir 9).
                onSaved={() => visitFilters(filters)}
            />
        </>
    );
}

Sessions.layout = {
    breadcrumbs: [
        {
            title: 'Sesi',
            href: index(),
        },
    ],
};
