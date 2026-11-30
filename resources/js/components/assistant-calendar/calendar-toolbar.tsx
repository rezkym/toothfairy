import { router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import { DatePickerFilter } from '@/components/date-picker-filter';
import {
    CALENDAR_TEXT,
    nextLabel,
    previousLabel,
} from '@/components/assistant-calendar/calendar-text';
import {
    calendarUrl,
    shiftDate,
} from '@/components/assistant-calendar/calendar-url';
import { FreshnessIndicator } from '@/components/live/freshness-indicator';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type {
    AssistantCalendar,
    CalendarDoctor,
    CalendarFilters,
    CalendarView,
} from '@/types/assistant-calendar';

/** Segmen Hari/Minggu: item aktif `bg-tab-active` seperti filter periode laporan (design/04 §14.2, §1). */
const SEGMENT =
    'h-11 flex-1 rounded-full px-3 text-sm first:rounded-full last:rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

type CalendarToolbarProps = {
    calendar: AssistantCalendar;
    filters: CalendarFilters;
    doctors: CalendarDoctor[];
    lastUpdatedAt: string | null;
    isStale: boolean;
    onRetry: () => void;
};

/**
 * Toolbar kalender asisten (design/04 §14.2): "N janji temu" (live region), Hari ini, panah, tanggal, Hari/Minggu,
 * Dokter, kesegaran. Tiap perubahan = kunjungan Inertia ke `staff.dashboard` (`date`, `view`, `doctor_id`; nilai bawaan
 * tidak ditulis ke URL, D-286 (1), D-301) tanpa memindah scroll dan mengganti entri riwayat.
 */
export function CalendarToolbar({
    calendar,
    filters,
    doctors,
    lastUpdatedAt,
    isStale,
    onRetry,
}: CalendarToolbarProps) {
    const firstDoctorId = doctors[0]?.id ?? null;
    const isWeek = filters.view === 'week';

    function visit(changes: Partial<CalendarFilters>): void {
        router.get(
            calendarUrl(filters, changes, {
                today: calendar.today,
                firstDoctorId,
            }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="flex items-center gap-3">
                <span
                    data-test="calendar-count-icon"
                    className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary"
                >
                    <CalendarDays aria-hidden="true" className="size-5" />
                </span>
                <p
                    aria-live="polite"
                    aria-atomic="true"
                    data-test="calendar-count"
                    className="flex items-baseline gap-1.5"
                >
                    <span className="text-2xl font-bold tabular-nums">
                        {calendar.appointment_count}
                    </span>{' '}
                    <span className="text-sm text-muted-foreground">
                        {CALENDAR_TEXT.appointmentsUnit}
                    </span>
                </p>
            </div>

            <Button
                type="button"
                variant="outline"
                className="h-11 md:h-10"
                disabled={filters.date === calendar.today}
                onClick={() => visit({ date: calendar.today })}
            >
                {CALENDAR_TEXT.todayButton}
            </Button>

            <div className="flex items-center gap-1">
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 md:size-10"
                    aria-label={previousLabel(filters.view)}
                    onClick={() =>
                        visit({
                            date: shiftDate(filters.date, filters.view, -1),
                        })
                    }
                >
                    <ChevronLeft aria-hidden="true" className="size-4" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className="size-11 md:size-10"
                    aria-label={nextLabel(filters.view)}
                    onClick={() =>
                        visit({
                            date: shiftDate(filters.date, filters.view, 1),
                        })
                    }
                >
                    <ChevronRight aria-hidden="true" className="size-4" />
                </Button>
            </div>

            <DatePickerFilter
                id="calendar-date"
                data-test="calendar-filter-date"
                label={CALENDAR_TEXT.dateLabel}
                value={filters.date}
                timeZone={calendar.timezone}
                required
                onChange={(date) => date !== null && visit({ date })}
            />

            <ToggleGroup
                type="single"
                data-test="calendar-view"
                aria-label={CALENDAR_TEXT.viewGroupLabel}
                value={filters.view}
                onValueChange={(view) => {
                    if (view !== '') {
                        visit({ view: view as CalendarView });
                    }
                }}
                className="gap-1 rounded-full bg-muted"
            >
                <ToggleGroupItem value="day" className={SEGMENT}>
                    {CALENDAR_TEXT.viewDay}
                </ToggleGroupItem>
                <ToggleGroupItem value="week" className={SEGMENT}>
                    {CALENDAR_TEXT.viewWeek}
                </ToggleGroupItem>
            </ToggleGroup>

            <DataTableFilterSelect
                id="calendar-doctor"
                data-test="calendar-filter-doctor"
                label={CALENDAR_TEXT.doctorLabel}
                allLabel={CALENDAR_TEXT.allDoctors}
                value={
                    filters.doctor_id === null
                        ? null
                        : String(filters.doctor_id)
                }
                options={doctors.map((doctor) => ({
                    value: String(doctor.id),
                    label: doctor.display_name,
                }))}
                // Minggu wajib satu dokter: "Semua dokter" kembali ke dokter bawaan server (dokter pertama).
                onChange={(value) =>
                    visit({
                        doctor_id:
                            value === null
                                ? isWeek
                                    ? firstDoctorId
                                    : null
                                : Number(value),
                    })
                }
            />

            <FreshnessIndicator
                className="w-full md:ml-auto md:w-auto"
                lastUpdatedAt={lastUpdatedAt}
                isStale={isStale}
                timeZone={calendar.timezone}
                onRetry={onRetry}
            />
        </div>
    );
}
