import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, CalendarX2, Plus, Timer } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import { ExceptionList } from '@/components/schedules/exception-list';
import { ExceptionSheet } from '@/components/schedules/exception-sheet';
import { LateTolerancePanel } from '@/components/schedules/late-tolerance-panel';
import { scheduleTab } from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleDoctor,
    ScheduleException,
    ScheduleTab,
} from '@/components/schedules/schedule-options';
import { ScheduleSheet } from '@/components/schedules/schedule-sheet';
import { ScheduleTable } from '@/components/schedules/schedule-table';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/schedules';

/** Props `staff/schedules/index` (03-system-design §2.2, D-90). */
type Props = {
    practiceSchedules: Paginated<PracticeSchedule>;
    scheduleExceptions: Paginated<ScheduleException>;
    filters: { q: string | null };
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
    filters,
    doctors,
    scheduleSettings,
}: Props) {
    const { url, props } = usePage();
    const { errors } = props;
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
        practiceSchedules.data.find((item) => item.id === scheduleSheet.id) ??
        null;
    const editedException =
        scheduleExceptions.data.find((item) => item.id === exceptionSheet.id) ??
        null;
    const hasPractice = doctors.length > 0;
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
                ) : (
                    <>
                        <SearchField
                            id="schedule-search"
                            label="Cari"
                            placeholder={
                                isRoutine
                                    ? 'Cari nama dokter atau cabang'
                                    : 'Cari alasan, nama dokter, atau cabang'
                            }
                            url={index().url}
                            value={filters.q}
                            params={{ tab }}
                            maxLength={LIST_SEARCH_MAX_LENGTH}
                            error={errors.q}
                        />
                        {isRoutine ? (
                            <section className="space-y-3">
                                <ScheduleTable
                                    schedules={practiceSchedules.data}
                                    doctors={doctors}
                                    onEdit={(id) =>
                                        setScheduleSheet({ open: true, id })
                                    }
                                />
                                {practiceSchedules.data.length === 0 && (
                                    <p
                                        data-test="schedule-empty"
                                        className={EMPTY}
                                    >
                                        {filters.q === null
                                            ? 'Belum ada jadwal rutin. Tambah jadwal agar pasien dapat mendaftar.'
                                            : 'Tidak ada jadwal yang cocok. Periksa kata kunci.'}
                                    </p>
                                )}
                                <Pagination
                                    meta={practiceSchedules.meta}
                                    links={practiceSchedules.links}
                                    label="Halaman daftar jadwal rutin"
                                />
                            </section>
                        ) : (
                            <section className="space-y-3">
                                {scheduleExceptions.data.length === 0 ? (
                                    <p
                                        data-test="exception-empty"
                                        className={EMPTY}
                                    >
                                        {filters.q === null
                                            ? 'Belum ada pengecualian jadwal.'
                                            : 'Tidak ada pengecualian yang cocok. Periksa kata kunci.'}
                                    </p>
                                ) : (
                                    <ExceptionList
                                        exceptions={scheduleExceptions.data}
                                        doctors={doctors}
                                        onEdit={(id) =>
                                            setExceptionSheet({
                                                open: true,
                                                id,
                                            })
                                        }
                                    />
                                )}
                                <Pagination
                                    meta={scheduleExceptions.meta}
                                    links={scheduleExceptions.links}
                                    label="Halaman daftar pengecualian"
                                />
                            </section>
                        )}
                    </>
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
