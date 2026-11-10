import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, CalendarX2, Plus, Timer } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import { ExceptionSheet } from '@/components/schedules/exception-sheet';
import { LateTolerancePanel } from '@/components/schedules/late-tolerance-panel';
import {
    DAY_NAMES,
    formatExceptionDate,
    scheduleTab,
    sortExceptions,
    sortSchedules,
} from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleDoctor,
    ScheduleException,
    ScheduleTab,
} from '@/components/schedules/schedule-options';
import { ScheduleSheet } from '@/components/schedules/schedule-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatTimeRange } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/schedules';

/** Props `staff/schedules/index` (03-system-design §2.2, D-90). */
type Props = {
    practiceSchedules: PracticeSchedule[];
    scheduleExceptions: ScheduleException[];
    doctors: ScheduleDoctor[];
    scheduleSettings: { default_session_capacity: number };
};

/** Tiga tab design/06 §4; "Toleransi keterlambatan" ditambahkan MT-T2.6-02 (D-96). */
const TABS: { value: ScheduleTab; label: string; icon: typeof CalendarDays }[] =
    [
        { value: 'routine', label: 'Jadwal rutin', icon: CalendarDays },
        { value: 'exceptions', label: 'Pengecualian', icon: CalendarX2 },
        {
            value: 'late-tolerance',
            label: 'Toleransi keterlambatan',
            icon: Timer,
        },
    ];

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';
const EMPTY = 'text-sm text-muted-foreground';
/** Cincin fokus design/07 §5 (2px `--ring` berjarak 2px), sama dengan tombol password D-73. */
const FOCUS_RING =
    'outline-hidden focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * `staff/schedules/index` (design/06 §4, SCHED-03/04, teks & pola D-91): tab ber-URL `?tab=` (design/03 §7)
 * "Jadwal rutin" (tabel hari, jam, durasi, cabang, kuota default, status) dan "Pengecualian" (daftar baris
 * tanggal + alasan), dan "Toleransi keterlambatan" (nilai aktif, pengubah terakhir, form per dokter, D-96).
 * Tombol utama berganti per tab dan membuka sheet (tanpa tombol utama di tab Toleransi); Ubah per baris membuka sheet yang sama.
 */
export default function Schedules({
    practiceSchedules,
    scheduleExceptions,
    doctors,
    scheduleSettings,
}: Props) {
    const { url } = usePage();
    const tab = scheduleTab(url);
    const [scheduleSheet, setScheduleSheet] = useState<{
        open: boolean;
        id: number | null;
    }>({ open: false, id: null });
    const [exceptionSheet, setExceptionSheet] = useState<{
        open: boolean;
        id: number | null;
    }>({ open: false, id: null });
    // Disimpan sebagai ID: nilai diambil dari props terbaru agar tetap benar setelah props disegarkan.
    const editedSchedule =
        practiceSchedules.find((item) => item.id === scheduleSheet.id) ?? null;
    const editedException =
        scheduleExceptions.find((item) => item.id === exceptionSheet.id) ??
        null;
    const hasPractice = doctors.length > 0;
    const showDoctor = doctors.length > 1;
    const doctorName = (id: number) =>
        doctors.find((doctor) => doctor.id === id)?.display_name ?? '—';
    const branchOf = (doctorId: number, branchId: number) =>
        doctors
            .find((doctor) => doctor.id === doctorId)
            ?.branches.find((branch) => branch.id === branchId);
    const isRoutine = tab === 'routine';
    const addTestId = isRoutine
        ? 'add-schedule-button'
        : 'add-exception-button';

    return (
        <>
            <Head title="Jadwal" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Jadwal
                    </h1>
                    <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                        {tab !== 'late-tolerance' && (
                            <Button
                                type="button"
                                data-test={addTestId}
                                disabled={!hasPractice}
                                className="h-11 w-full md:h-10 md:w-auto"
                                onClick={() =>
                                    isRoutine
                                        ? setScheduleSheet({
                                              open: true,
                                              id: null,
                                          })
                                        : setExceptionSheet({
                                              open: true,
                                              id: null,
                                          })
                                }
                            >
                                <Plus aria-hidden />
                                {isRoutine
                                    ? 'Tambah jadwal'
                                    : 'Tambah pengecualian'}
                            </Button>
                        )}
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

                {/* design/03 §7: tab pill berikon, tiap tab punya URL; di ponsel bergulir di barisnya sendiri. */}
                <nav
                    aria-label="Bagian jadwal"
                    className="-mx-1 overflow-x-auto"
                >
                    <ul className="flex w-max gap-1 p-1">
                        {TABS.map((item) => {
                            const active = item.value === tab;
                            const Icon = item.icon;

                            return (
                                <li key={item.value}>
                                    <Link
                                        href={index({
                                            query: { tab: item.value },
                                        })}
                                        preserveScroll
                                        data-test={`tab-${item.value}`}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium whitespace-nowrap',
                                            FOCUS_RING,
                                            active
                                                ? 'bg-tab-active text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-accent',
                                        )}
                                    >
                                        <Icon aria-hidden className="size-4" />
                                        {item.label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>

                {tab === 'late-tolerance' ? (
                    <LateTolerancePanel doctors={doctors} />
                ) : isRoutine ? (
                    <section className="space-y-3">
                        <table
                            data-test="schedule-table"
                            className="block w-full text-sm md:table"
                        >
                            <thead className="sr-only md:not-sr-only md:table-header-group">
                                <tr className="md:table-row">
                                    <th className={HEAD}>Hari</th>
                                    <th className={HEAD}>Jam</th>
                                    <th className={HEAD}>Durasi sesi</th>
                                    <th className={HEAD}>Cabang</th>
                                    {showDoctor && (
                                        <th className={HEAD}>Dokter</th>
                                    )}
                                    <th className={cn(HEAD, 'text-right')}>
                                        Kuota default
                                    </th>
                                    <th className={HEAD}>Status</th>
                                    <th className={HEAD}>
                                        <span className="sr-only">Aksi</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="block md:table-row-group">
                                {sortSchedules(practiceSchedules).map(
                                    (schedule) => {
                                        const branch = branchOf(
                                            schedule.doctor_id,
                                            schedule.branch_id,
                                        );
                                        const day =
                                            DAY_NAMES[schedule.day_of_week];
                                        const time = formatTimeRange(
                                            schedule.start_time,
                                            schedule.end_time,
                                            branch?.timezone ?? '',
                                        );

                                        return (
                                            <tr
                                                key={schedule.id}
                                                data-test={`schedule-${schedule.id}`}
                                                className={ROW}
                                            >
                                                <td
                                                    className={`col-start-1 row-start-1 min-w-0 text-base font-semibold md:text-sm md:font-medium ${CELL}`}
                                                >
                                                    {day}
                                                </td>
                                                <td
                                                    className={`col-start-1 row-start-2 text-sm tabular-nums ${CELL}`}
                                                >
                                                    {time}
                                                </td>
                                                <td
                                                    className={`col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums ${CELL}`}
                                                >
                                                    <span className="md:hidden">
                                                        Durasi sesi:{' '}
                                                    </span>
                                                    {`${schedule.session_duration_minutes} menit`}
                                                </td>
                                                <td
                                                    className={`col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
                                                >
                                                    {branch?.name ?? '—'}
                                                </td>
                                                {showDoctor && (
                                                    <td
                                                        className={`col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
                                                    >
                                                        {doctorName(
                                                            schedule.doctor_id,
                                                        )}
                                                    </td>
                                                )}
                                                <td
                                                    data-test={`schedule-${schedule.id}-capacity`}
                                                    className={`col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium ${CELL}`}
                                                >
                                                    <span className="text-muted-foreground md:hidden">
                                                        Kuota default:{' '}
                                                    </span>
                                                    {schedule.default_capacity}
                                                </td>
                                                <td
                                                    className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                                >
                                                    <Badge
                                                        tone={
                                                            schedule.is_active
                                                                ? 'success'
                                                                : 'neutral'
                                                        }
                                                    >
                                                        {schedule.is_active
                                                            ? 'Aktif'
                                                            : 'Nonaktif'}
                                                    </Badge>
                                                </td>
                                                <td
                                                    className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
                                                >
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        aria-label={`Ubah jadwal ${day} ${time}`}
                                                        data-test={`edit-schedule-${schedule.id}`}
                                                        className="h-11 md:h-8"
                                                        onClick={() =>
                                                            setScheduleSheet({
                                                                open: true,
                                                                id: schedule.id,
                                                            })
                                                        }
                                                    >
                                                        Ubah
                                                    </Button>
                                                </td>
                                            </tr>
                                        );
                                    },
                                )}
                            </tbody>
                        </table>
                        {practiceSchedules.length === 0 && (
                            <p data-test="schedule-empty" className={EMPTY}>
                                Belum ada jadwal rutin. Tambah jadwal agar
                                pasien dapat mendaftar.
                            </p>
                        )}
                    </section>
                ) : (
                    <section className="space-y-3">
                        {scheduleExceptions.length === 0 ? (
                            <p data-test="exception-empty" className={EMPTY}>
                                Belum ada pengecualian jadwal.
                            </p>
                        ) : (
                            <ul data-test="exception-list">
                                {sortExceptions(scheduleExceptions).map(
                                    (exception) => {
                                        const date = formatExceptionDate(
                                            exception.date,
                                        );
                                        const details = [
                                            exception.reason ?? 'Tanpa alasan',
                                            branchOf(
                                                exception.doctor_id,
                                                exception.branch_id,
                                            )?.name ?? '—',
                                            ...(showDoctor
                                                ? [
                                                      doctorName(
                                                          exception.doctor_id,
                                                      ),
                                                  ]
                                                : []),
                                        ].join(' · ');

                                        return (
                                            <li
                                                key={exception.id}
                                                data-test={`exception-${exception.id}`}
                                                className="flex min-h-16 items-center gap-3 border-b border-rule py-3"
                                            >
                                                <div className="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                    <CalendarX2
                                                        aria-hidden
                                                        className="size-5"
                                                    />
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <p className="text-base font-semibold break-words">
                                                        {date}
                                                    </p>
                                                    <p className="text-sm break-words text-muted-foreground">
                                                        {details}
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    aria-label={`Ubah pengecualian ${date}`}
                                                    data-test={`edit-exception-${exception.id}`}
                                                    className="h-11 md:h-10"
                                                    onClick={() =>
                                                        setExceptionSheet({
                                                            open: true,
                                                            id: exception.id,
                                                        })
                                                    }
                                                >
                                                    Ubah
                                                </Button>
                                            </li>
                                        );
                                    },
                                )}
                            </ul>
                        )}
                    </section>
                )}
            </div>

            <ScheduleSheet
                schedule={editedSchedule}
                doctors={doctors}
                defaultCapacity={scheduleSettings.default_session_capacity}
                open={scheduleSheet.open}
                onOpenChange={(open) =>
                    setScheduleSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTrigger(
                        event,
                        scheduleSheet.id === null
                            ? 'add-schedule-button'
                            : `edit-schedule-${scheduleSheet.id}`,
                    )
                }
            />

            <ExceptionSheet
                exception={editedException}
                doctors={doctors}
                open={exceptionSheet.open}
                onOpenChange={(open) =>
                    setExceptionSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusTrigger(
                        event,
                        exceptionSheet.id === null
                            ? 'add-exception-button'
                            : `edit-exception-${exceptionSheet.id}`,
                    )
                }
                // Server mengalihkan ke `staff.schedules.index` tanpa `?tab=` (D-90): pulihkan URL tab di sisi
                // klien tanpa permintaan ulang (router.replace, Inertia v3 "Manual visits").
                onSuccess={() =>
                    router.replace({
                        url: index({ query: { tab: 'exceptions' } }).url,
                        preserveScroll: true,
                        preserveState: true,
                    })
                }
            />
        </>
    );
}

Schedules.layout = {
    breadcrumbs: [
        {
            title: 'Jadwal',
            href: index(),
        },
    ],
};
